<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_once __DIR__ . '/../../includes/parrainage_service.php';
require_admin();

$pdo = db();

// ── Actions POST ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $gainIds = array_map('intval', $_POST['gain_ids'] ?? []);
    $action  = $_POST['gain_action'] ?? '';
    if ($gainIds && in_array($action, ['valider','payer'])) {
        $count = traiter_gains($gainIds, $action, (int)$_SESSION['user_id']);
        flash('success', "{$count} gain(s) traité(s) avec succès.");
    }
    redirect(APP_URL . '/pages/admin/gains.php');
}

// ── Filtres ──────────────────────────────────────────────────────
$statut    = $_GET['statut']    ?? '';
$membreId  = (int)($_GET['membre_id'] ?? 0);
$page      = max(1, (int)($_GET['page'] ?? 1));

$where  = "WHERE 1=1";
$params = [];
if ($statut)   { $where .= " AND g.statut = ?";    $params[] = $statut; }
if ($membreId) { $where .= " AND g.membre_id = ?"; $params[] = $membreId; }

$sql = "SELECT g.*, u.nom, u.prenom, u.post_nom, u.username,
               v.nom AS v_nom, v.prenom AS v_prenom
        FROM gains g
        JOIN users u ON g.membre_id = u.id
        LEFT JOIN users v ON g.valide_par = v.id
        {$where} ORDER BY g.date_calcul DESC";

$paged = paginate($sql, $params, $page, 25);

// Totaux
$totaux = $pdo->query("
    SELECT
        SUM(CASE WHEN statut='en_attente' THEN montant ELSE 0 END) AS att,
        SUM(CASE WHEN statut='valide'     THEN montant ELSE 0 END) AS val,
        SUM(CASE WHEN statut='paye'       THEN montant ELSE 0 END) AS pay,
        COUNT(CASE WHEN statut='en_attente' THEN 1 END) AS nb_att
    FROM gains
")->fetch();

$membres = $pdo->query("SELECT id, nom, prenom, post_nom FROM users WHERE role='membre' AND deleted_at IS NULL ORDER BY nom")->fetchAll();

layout_admin_header('Gains', 'Gestion des gains');
?>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card"><div class="stat-label">En attente</div>
            <div class="stat-value text-warning"><?= number_format((float)$totaux['att'],0,',',' ') ?> FC</div></div>
    </div>
    <div class="col-md-3">
        <div class="stat-card"><div class="stat-label">Validé (à payer)</div>
            <div class="stat-value text-primary"><?= number_format((float)$totaux['val'],0,',',' ') ?> FC</div></div>
    </div>
    <div class="col-md-3">
        <div class="stat-card"><div class="stat-label">Total payé</div>
            <div class="stat-value text-success"><?= number_format((float)$totaux['pay'],0,',',' ') ?> FC</div></div>
    </div>
    <div class="col-md-3">
        <div class="stat-card"><div class="stat-label">En attente (nb)</div>
            <div class="stat-value"><?= (int)$totaux['nb_att'] ?></div></div>
    </div>
</div>

<!-- Filtres -->
<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
        <div>
            <label class="form-label mb-1" style="font-size:12px">Statut</label>
            <select name="statut" class="form-select form-select-sm" style="min-width:140px">
                <option value="">Tous</option>
                <option value="en_attente" <?= $statut==='en_attente'?'selected':'' ?>>En attente</option>
                <option value="valide"     <?= $statut==='valide'?'selected':'' ?>>Validé</option>
                <option value="paye"       <?= $statut==='paye'?'selected':'' ?>>Payé</option>
                <option value="annule"     <?= $statut==='annule'?'selected':'' ?>>Annulé</option>
            </select>
        </div>
        <div>
            <label class="form-label mb-1" style="font-size:12px">Membre</label>
            <select name="membre_id" class="form-select form-select-sm" style="min-width:200px">
                <option value="">Tous les membres</option>
                <?php foreach ($membres as $mm): ?>
                    <option value="<?= $mm['id'] ?>" <?= $membreId===$mm['id']?'selected':'' ?>>
                        <?= htmlspecialchars($mm['prenom'].' '.$mm['nom'].' '.$mm['post_nom']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-search"></i> Filtrer</button>
        <?php if ($statut || $membreId): ?>
            <a href="<?= APP_URL ?>/pages/admin/gains.php" class="btn btn-sm btn-outline-secondary">Réinitialiser</a>
        <?php endif; ?>
    </form>
  </div>
</div>

<!-- Tableau avec actions groupées -->
<form method="POST" action="" id="form-gains">
    <?= csrf_field() ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Liste des gains</span>
            <div class="d-flex gap-2">
                <button type="submit" name="gain_action" value="valider" class="btn btn-sm btn-outline-primary" id="btn-valider" disabled
                        onclick="return confirm('Valider les gains sélectionnés ?')">
                    <i class="fas fa-check-circle"></i> Valider (<span id="cnt">0</span>)
                </button>
                <button type="submit" name="gain_action" value="payer" class="btn btn-sm btn-success" id="btn-payer" disabled
                        onclick="return confirm('Marquer comme payés ?')">
                    <i class="fas fa-money-bill"></i> Payer (<span id="cnt2">0</span>)
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><input type="checkbox" id="chk-all" onchange="toggleAll(this)"></th>
                        <th>Membre</th><th>Username</th><th>Cycle</th>
                        <th>Date calcul</th><th>Taux</th><th>Montant</th>
                        <th>Statut</th><th>Payé le</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($paged['rows'] as $g): ?>
                    <tr>
                        <td>
                            <?php if (in_array($g['statut'], ['en_attente','valide'])): ?>
                                <input type="checkbox" name="gain_ids[]" value="<?= $g['id'] ?>" class="gain-chk" onchange="updateBtns()">
                            <?php endif; ?>
                        </td>
                        <td class="fw-semibold"><?= htmlspecialchars($g['prenom'].' '.$g['nom'].' '.$g['post_nom']) ?></td>
                        <td><span class="uname">@<?= htmlspecialchars($g['username']) ?></span></td>
                        <td><span class="bdg bdg-blue">C<?= $g['cycle'] ?></span></td>
                        <td style="font-size:12px;color:#6b7280"><?= fmt_date($g['date_calcul']) ?></td>
                        <td style="font-size:12px"><?= $g['pourcentage'] ?>%</td>
                        <td class="fw-bold"><?= number_format($g['montant'],0,',',' ') ?> FC</td>
                        <td>
                            <?php
                            $cls = ['paye'=>'bdg-green','valide'=>'bdg-blue','en_attente'=>'bdg-orange','annule'=>'bdg-gray'];
                            $lbl = ['paye'=>'Payé','valide'=>'Validé','en_attente'=>'En attente','annule'=>'Annulé'];
                            ?>
                            <span class="bdg <?= $cls[$g['statut']]??'bdg-gray' ?>"><?= $lbl[$g['statut']]??$g['statut'] ?></span>
                        </td>
                        <td style="font-size:12px;color:#6b7280"><?= fmt_date($g['date_paiement']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($paged['rows'])): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">Aucun gain trouvé.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($paged['totalPages'] > 1): ?>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <small class="text-muted"><?= $paged['total'] ?> gains</small>
            <?= pagination_links($paged['page'], $paged['totalPages'], '?'.http_build_query(array_filter(['statut'=>$statut,'membre_id'=>$membreId]))) ?>
        </div>
        <?php endif; ?>
    </div>
</form>

<script>
function toggleAll(chk) {
    document.querySelectorAll('.gain-chk').forEach(c => c.checked = chk.checked);
    updateBtns();
}
function updateBtns() {
    const n = document.querySelectorAll('.gain-chk:checked').length;
    ['btn-valider','btn-payer'].forEach(id => document.getElementById(id).disabled = n === 0);
    document.querySelectorAll('#cnt, #cnt2').forEach(el => el.textContent = n);
}
</script>

<?php layout_admin_footer(); ?>
