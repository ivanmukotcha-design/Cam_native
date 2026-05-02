<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_admin();

$pdo    = db();
$action = $_GET['action'] ?? 'liste';
$id     = (int)($_GET['id'] ?? 0);

// ── POST handlers ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['form_action'] ?? '';

    // Nouveau crédit
    if ($act === 'nouveau_credit') {
        $benefId  = (int)$_POST['beneficiaire_id'];
        $montant  = (float)$_POST['montant_principal'];
        $taux     = (float)$_POST['taux_interet'];
        $debut    = $_POST['date_debut'];
        $fin      = $_POST['date_fin_prevue'];
        $hypo     = trim($_POST['hypotheque'] ?? '');
        $notes    = trim($_POST['notes'] ?? '');

        if ($benefId && $montant > 0 && $taux >= 0 && $debut && $fin && $fin > $debut) {
            $jours   = (strtotime($fin) - strtotime($debut)) / 86400;
            $totalDu = round($montant + ($montant * ($taux/100) * ($jours/365)), 2);
            $ref     = 'CRD-' . date('Ymd') . '-' . str_pad(rand(1,999),3,'0',STR_PAD_LEFT);

            $pdo->prepare("INSERT INTO credits (beneficiaire_id,reference,montant_principal,taux_interet,montant_total_du,montant_rembourse,date_debut,date_fin_prevue,hypotheque,statut,attribue_par,notes)
                VALUES (?,?,?,?,?,0,?,?,?,'actif',?,?)")
                ->execute([$benefId,$ref,$montant,$taux,$totalDu,$debut,$fin,$hypo?:null,$_SESSION['user_id'],$notes?:null]);
            $creditId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO transactions (type,categorie,montant,description,reference_externe,table_reference,effectue_par,date_transaction) VALUES ('sortie','credit_octroi',?,?,?,'credits',?,CURDATE())")
                ->execute([$montant,"Octroi crédit {$ref}",$creditId,$_SESSION['user_id']]);

            log_action('nouveau_credit', 'credits', $creditId);
            flash('success', "Crédit {$ref} enregistré.");
            redirect(APP_URL . '/pages/admin/credits.php');
        } else {
            flash('error', 'Données invalides. Vérifiez les champs.');
            redirect(APP_URL . '/pages/admin/credits.php?action=nouveau');
        }
    }

    // Remboursement
    if ($act === 'remboursement') {
        $creditId  = (int)$_POST['credit_id'];
        $montant   = (float)$_POST['montant'];
        $mode      = $_POST['mode_paiement'];
        $refPay    = trim($_POST['reference_paiement'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM credits WHERE id = ? AND statut = 'actif'");
        $stmt->execute([$creditId]); $credit = $stmt->fetch();

        if ($credit && $montant > 0 && $montant <= ($credit['montant_total_du'] - $credit['montant_rembourse'])) {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO remboursements (credit_id,montant,date_remboursement,mode_paiement,reference_paiement,enregistre_par) VALUES (?,?,CURDATE(),?,?,?)")
                ->execute([$creditId,$montant,$mode,$refPay?:null,$_SESSION['user_id']]);

            $nouveauTotal = $credit['montant_rembourse'] + $montant;
            $statut = $nouveauTotal >= $credit['montant_total_du'] ? 'rembourse' : 'actif';
            $pdo->prepare("UPDATE credits SET montant_rembourse = ?, statut = ?, date_fin_reelle = ? WHERE id = ?")
                ->execute([$nouveauTotal, $statut, $statut==='rembourse' ? date('Y-m-d') : null, $creditId]);

            $pdo->prepare("INSERT INTO transactions (type,categorie,montant,description,reference_externe,table_reference,effectue_par,date_transaction) VALUES ('entree','remboursement',?,?,?,'credits',?,CURDATE())")
                ->execute([$montant,"Remboursement crédit {$credit['reference']}",$creditId,$_SESSION['user_id']]);

            $pdo->commit();
            flash('success', number_format($montant,0,',',' ') . ' FC remboursé.' . ($statut==='rembourse' ? ' Crédit entièrement remboursé !' : ''));
        } else {
            flash('error', 'Montant invalide ou supérieur au reste dû.');
        }
        redirect(APP_URL . '/pages/admin/credits.php?action=detail&id=' . $creditId);
    }
}

// ── Affichage détail ──────────────────────────────────────────────
if ($action === 'detail' && $id) {
    $stmt = $pdo->prepare("SELECT c.*, u.nom, u.prenom, u.post_nom, u.username FROM credits c JOIN users u ON c.beneficiaire_id=u.id WHERE c.id=?");
    $stmt->execute([$id]); $credit = $stmt->fetch();
    if (!$credit) { flash('error','Crédit introuvable.'); redirect(APP_URL.'/pages/admin/credits.php'); }

    $rembs = $pdo->prepare("SELECT r.*, u.prenom, u.nom FROM remboursements r JOIN users u ON r.enregistre_par=u.id WHERE r.credit_id=? ORDER BY r.date_remboursement DESC");
    $rembs->execute([$id]); $remboursements = $rembs->fetchAll();

    $montantRestant = $credit['montant_total_du'] - $credit['montant_rembourse'];
    $pct = $credit['montant_total_du'] > 0 ? round(($credit['montant_rembourse']/$credit['montant_total_du'])*100) : 0;
}

// ── Liste ─────────────────────────────────────────────────────────
$statut = $_GET['statut'] ?? '';
$search = trim($_GET['search'] ?? '');
$page   = max(1,(int)($_GET['page']??1));
$where  = "WHERE 1=1";
$params = [];
if ($statut) { $where .= " AND c.statut = ?"; $params[] = $statut; }
if ($search) { $where .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.username LIKE ?)"; $s="%{$search}%"; $params=array_merge($params,[$s,$s,$s]); }
$sql = "SELECT c.*, u.nom, u.prenom, u.post_nom, u.username FROM credits c JOIN users u ON c.beneficiaire_id=u.id {$where} ORDER BY c.created_at DESC";
$paged = paginate($sql, $params, $page, 20);

$totaux = $pdo->query("SELECT COALESCE(SUM(montant_principal),0) AS octroye, COALESCE(SUM(montant_total_du-montant_rembourse),0) AS restant, SUM(CASE WHEN statut='actif' THEN 1 ELSE 0 END) AS nb_actif FROM credits")->fetch();
$totaux['nb_actif'] = (int)($totaux['nb_actif'] ?? 0);
$totaux['octroye']  = (float)($totaux['octroye'] ?? 0);
$totaux['restant']  = (float)($totaux['restant'] ?? 0);
$membres = $pdo->query("SELECT id,nom,prenom,post_nom,username FROM users WHERE role='membre' AND statut='actif' AND deleted_at IS NULL ORDER BY nom")->fetchAll();

layout_admin_header('Crédits', $action==='nouveau'?'Nouveau crédit':($action==='detail'?'Détail crédit':'Gestion des crédits'));
?>

<?php if ($action === 'nouveau'): ?>
<div class="d-flex gap-2 mb-3"><a href="<?= APP_URL ?>/pages/admin/credits.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a></div>
<div class="card border-0 shadow-sm" style="max-width:640px">
  <div class="card-header bg-white fw-semibold"><i class="fas fa-credit-card text-primary"></i> Attribuer un crédit</div>
  <div class="card-body">
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="nouveau_credit">
        <div class="mb-3">
            <label class="form-label fw-medium">Bénéficiaire <span class="text-danger">*</span></label>
            <select name="beneficiaire_id" class="form-select" required>
                <option value="">— Choisir un membre —</option>
                <?php foreach ($membres as $m): ?>
                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['prenom'].' '.$m['nom'].' '.$m['post_nom']) ?> — @<?= htmlspecialchars($m['username']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label fw-medium">Montant principal (FC) <span class="text-danger">*</span></label>
                <input type="number" name="montant_principal" class="form-control" min="1" step="0.01" required oninput="calcInt()"></div>
            <div class="col-md-6"><label class="form-label fw-medium">Taux d'intérêt annuel (%)</label>
                <input type="number" name="taux_interet" class="form-control" value="12" min="0" max="100" step="0.01" oninput="calcInt()"></div>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label fw-medium">Date de début <span class="text-danger">*</span></label>
                <input type="date" name="date_debut" class="form-control" value="<?= date('Y-m-d') ?>" required oninput="calcInt()"></div>
            <div class="col-md-6"><label class="form-label fw-medium">Date de fin prévue <span class="text-danger">*</span></label>
                <input type="date" name="date_fin_prevue" class="form-control" required oninput="calcInt()"></div>
        </div>
        <div id="calc-box" class="p-3 rounded mb-3" style="display:none;background:#eff6ff;border:1px solid #bfdbfe">
            <div class="row text-center">
                <div class="col"><div style="font-size:11px;color:#1d4ed8;font-weight:600">Principal</div><div style="font-size:16px;font-weight:700;color:#1e40af" id="c-p">—</div></div>
                <div class="col border-start"><div style="font-size:11px;color:#1d4ed8;font-weight:600">Intérêts</div><div style="font-size:16px;font-weight:700;color:#1e40af" id="c-i">—</div></div>
                <div class="col border-start"><div style="font-size:11px;color:#1d4ed8;font-weight:600">Total dû</div><div style="font-size:16px;font-weight:700;color:#1e40af" id="c-t">—</div></div>
            </div>
        </div>
        <div class="mb-3"><label class="form-label fw-medium">Hypothèque / Garantie</label>
            <input type="text" name="hypotheque" class="form-control" placeholder="Ex: Titre foncier n°…"></div>
        <div class="mb-3"><label class="form-label fw-medium">Notes</label>
            <textarea name="notes" class="form-control" rows="2" placeholder="Observations…"></textarea></div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
            <a href="<?= APP_URL ?>/pages/admin/credits.php" class="btn btn-outline-secondary">Annuler</a>
        </div>
    </form>
  </div>
</div>
<script>
function calcInt() {
    const p   = parseFloat(document.querySelector('[name=montant_principal]').value)||0;
    const t   = parseFloat(document.querySelector('[name=taux_interet]').value)||0;
    const d   = document.querySelector('[name=date_debut]').value;
    const f   = document.querySelector('[name=date_fin_prevue]').value;
    const box = document.getElementById('calc-box');
    if (!p||!d||!f) { box.style.display='none'; return; }
    const j = (new Date(f)-new Date(d))/86400000;
    if (j<=0) { box.style.display='none'; return; }
    const int = p*(t/100)*(j/365);
    const tot = p+int;
    box.style.display='block';
    const fmt = n => Math.round(n).toLocaleString('fr-FR')+' FC';
    document.getElementById('c-p').textContent=fmt(p);
    document.getElementById('c-i').textContent=fmt(int);
    document.getElementById('c-t').textContent=fmt(tot);
}
</script>

<?php elseif ($action === 'detail' && $credit): ?>
<div class="d-flex gap-2 mb-3"><a href="<?= APP_URL ?>/pages/admin/credits.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a></div>
<div class="row g-4">
    <div class="col-md-5">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Détails du crédit</div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td class="text-muted">Référence</td><td class="fw-bold text-primary"><?= htmlspecialchars($credit['reference']) ?></td></tr>
                    <tr><td class="text-muted">Bénéficiaire</td><td class="fw-semibold"><?= htmlspecialchars($credit['prenom'].' '.$credit['nom'].' '.$credit['post_nom']) ?></td></tr>
                    <tr><td class="text-muted">Username</td><td><span class="uname">@<?= htmlspecialchars($credit['username']) ?></span></td></tr>
                    <tr><td class="text-muted">Principal</td><td class="fw-bold"><?= number_format($credit['montant_principal'],0,',',' ') ?> FC</td></tr>
                    <tr><td class="text-muted">Taux</td><td><?= $credit['taux_interet'] ?>% / an</td></tr>
                    <tr><td class="text-muted">Total dû</td><td class="fw-bold"><?= number_format($credit['montant_total_du'],0,',',' ') ?> FC</td></tr>
                    <tr><td class="text-muted">Remboursé</td><td class="fw-bold text-success"><?= number_format($credit['montant_rembourse'],0,',',' ') ?> FC</td></tr>
                    <tr><td class="text-muted">Restant</td><td class="fw-bold text-warning"><?= number_format($montantRestant,0,',',' ') ?> FC</td></tr>
                    <tr><td class="text-muted">Début</td><td><?= fmt_date($credit['date_debut']) ?></td></tr>
                    <tr><td class="text-muted">Échéance</td><td><?= fmt_date($credit['date_fin_prevue']) ?></td></tr>
                    <?php if ($credit['hypotheque']): ?><tr><td class="text-muted">Hypothèque</td><td><?= htmlspecialchars($credit['hypotheque']) ?></td></tr><?php endif; ?>
                </table>
                <div class="progress mt-2" style="height:8px">
                    <div class="progress-bar <?= $pct>=75?'bg-success':($pct>=40?'bg-primary':'bg-warning') ?>" style="width:<?= $pct ?>%"></div>
                </div>
                <div class="text-center mt-1" style="font-size:12px;color:#6b7280"><?= $pct ?>% remboursé</div>
            </div>
        </div>

        <?php if ($credit['statut'] === 'actif'): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold">Enregistrer un remboursement</div>
            <div class="card-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="remboursement">
                    <input type="hidden" name="credit_id" value="<?= $id ?>">
                    <div class="mb-3"><label class="form-label fw-medium">Montant (max: <?= number_format($montantRestant,0,',',' ') ?> FC)</label>
                        <input type="number" name="montant" class="form-control" min="1" max="<?= $montantRestant ?>" step="0.01" required></div>
                    <div class="mb-3"><label class="form-label fw-medium">Mode de paiement</label>
                        <select name="mode_paiement" class="form-select">
                            <option value="espèces">Espèces</option>
                            <option value="virement">Virement</option>
                            <option value="chèque">Chèque</option>
                        </select>
                    </div>
                    <div class="mb-3"><label class="form-label fw-medium">Référence paiement</label>
                        <input type="text" name="reference_paiement" class="form-control" placeholder="N° chèque, virement…"></div>
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Confirmer ce remboursement ?')">
                        <i class="fas fa-money-bill"></i> Enregistrer
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-md-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-history text-primary"></i> Historique des remboursements</div>
            <?php if ($remboursements): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Date</th><th>Montant</th><th>Mode</th><th>Référence</th><th>Par</th></tr></thead>
                    <tbody>
                    <?php foreach ($remboursements as $r): ?>
                        <tr>
                            <td><?= fmt_date($r['date_remboursement']) ?></td>
                            <td class="fw-bold text-success"><?= number_format($r['montant'],0,',',' ') ?> FC</td>
                            <td><?= ucfirst($r['mode_paiement']) ?></td>
                            <td style="font-size:12px;color:#6b7280"><?= htmlspecialchars($r['reference_paiement']??'—') ?></td>
                            <td style="font-size:12px"><?= htmlspecialchars($r['prenom'].' '.$r['nom']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="card-body text-center text-muted py-4">Aucun remboursement enregistré.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php else: ?>
<!-- ===== LISTE ===== -->
<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card"><div class="stat-label">Total octroyé</div><div class="stat-value"><?= number_format((float)$totaux['octroye'],0,',',' ') ?> FC</div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-label">Montant restant</div><div class="stat-value text-warning"><?= number_format((float)$totaux['restant'],0,',',' ') ?> FC</div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-label">Crédits actifs</div><div class="stat-value text-primary"><?= (int)$totaux['nb_actif'] ?></div></div></div>
</div>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form method="GET" class="d-flex gap-2 flex-wrap">
        <select name="statut" class="form-select form-select-sm" style="width:140px">
            <option value="">Tous statuts</option>
            <option value="actif"     <?= $statut==='actif'?'selected':'' ?>>Actif</option>
            <option value="rembourse" <?= $statut==='rembourse'?'selected':'' ?>>Remboursé</option>
            <option value="defaut"    <?= $statut==='defaut'?'selected':'' ?>>En défaut</option>
        </select>
        <input type="text" name="search" class="form-control form-control-sm" style="width:200px" placeholder="Rechercher…" value="<?= htmlspecialchars($search) ?>">
        <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-search"></i></button>
        <?php if ($statut||$search): ?><a href="<?= APP_URL ?>/pages/admin/credits.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
    </form>
    <a href="?action=nouveau" class="btn btn-primary"><i class="fas fa-plus"></i> Nouveau crédit</a>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead><tr><th>Référence</th><th>Bénéficiaire</th><th>Username</th><th>Principal</th><th>Taux</th><th>Restant</th><th>Progression</th><th>Échéance</th><th>Statut</th></tr></thead>
        <tbody>
        <?php foreach ($paged['rows'] as $c):
            $pct = $c['montant_total_du'] > 0 ? round(($c['montant_rembourse']/$c['montant_total_du'])*100) : 0;
            $restant = $c['montant_total_du'] - $c['montant_rembourse'];
        ?>
            <tr onclick="window.location='?action=detail&id=<?= $c['id'] ?>'" style="cursor:pointer">
                <td><span class="text-primary fw-semibold" style="font-size:12px"><?= htmlspecialchars($c['reference']) ?></span></td>
                <td class="fw-semibold"><?= htmlspecialchars($c['prenom'].' '.$c['nom'].' '.$c['post_nom']) ?></td>
                <td><span class="uname">@<?= htmlspecialchars($c['username']) ?></span></td>
                <td><?= number_format($c['montant_principal'],0,',',' ') ?> FC</td>
                <td><?= $c['taux_interet'] ?>%</td>
                <td class="fw-bold <?= $restant>0?'text-warning':'text-success' ?>"><?= number_format($restant,0,',',' ') ?> FC</td>
                <td style="min-width:120px">
                    <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1" style="height:6px">
                            <div class="progress-bar <?= $pct>=75?'bg-success':($pct>=40?'bg-primary':'bg-warning') ?>" style="width:<?= $pct ?>%"></div>
                        </div>
                        <span style="font-size:11px;color:#6b7280"><?= $pct ?>%</span>
                    </div>
                </td>
                <td style="font-size:12px;color:<?= strtotime($c['date_fin_prevue'])<time()&&$c['statut']==='actif'?'#dc2626':'#6b7280' ?>"><?= fmt_date($c['date_fin_prevue']) ?></td>
                <td>
                    <span class="bdg <?= $c['statut']==='actif'?'bdg-blue':($c['statut']==='rembourse'?'bdg-green':($c['statut']==='defaut'?'bdg-red':'bdg-gray')) ?>">
                        <?= ucfirst($c['statut']) ?>
                    </span>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($paged['rows'])): ?><tr><td colspan="9" class="text-center text-muted py-4">Aucun crédit trouvé.</td></tr><?php endif; ?>
        </tbody>
    </table>
  </div>
  <?php if ($paged['totalPages']>1): ?>
  <div class="card-footer d-flex justify-content-between align-items-center">
      <small class="text-muted"><?= $paged['total'] ?> crédits</small>
      <?= pagination_links($paged['page'],$paged['totalPages'],'?'.http_build_query(array_filter(['statut'=>$statut,'search'=>$search]))) ?>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php layout_admin_footer(); ?>
