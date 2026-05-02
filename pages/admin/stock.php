<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_admin();

$pdo    = db();
$action = $_GET['action'] ?? 'liste';

// ── POST handlers ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $act = $_POST['form_action'] ?? '';

    // Nouveau produit
    if ($act === 'nouveau_produit') {
        $code  = strtoupper(trim($_POST['code'] ?? ''));
        $desig = trim($_POST['designation'] ?? '');
        $prix  = (float)($_POST['prix_unitaire'] ?? 0);
        $stock = (int)($_POST['stock_actuel'] ?? 0);
        $min   = (int)($_POST['stock_minimum'] ?? 10);
        $unite = trim($_POST['unite'] ?? 'pièce');
        $desc  = trim($_POST['description'] ?? '');

        if ($code && $desig && $prix > 0) {
            $pdo->prepare("INSERT INTO produits (code,designation,unite,prix_unitaire,stock_actuel,stock_minimum,description) VALUES (?,?,?,?,?,?,?)")
                ->execute([$code,$desig,$unite,$prix,$stock,$min,$desc ?: null]);
            $pid = (int)$pdo->lastInsertId();
            if ($stock > 0) {
                $pdo->prepare("INSERT INTO mouvements_stock (produit_id,type,quantite,stock_avant,stock_apres,motif,effectue_par,date_mouvement) VALUES (?,?,?,0,?,?,?,NOW())")
                    ->execute([$pid,'entree',$stock,$stock,'Stock initial',$_SESSION['user_id']]);
            }
            flash('success', "Produit « {$desig} » créé.");
            redirect(APP_URL . '/pages/admin/stock.php');
        } else {
            flash('error', 'Données invalides.');
        }
    }

    // Entrée de stock
    if ($act === 'entree_stock') {
        $pid = (int)$_POST['produit_id'];
        $qte = (int)$_POST['quantite'];
        $ref = trim($_POST['reference'] ?? '');
        $mot = trim($_POST['motif'] ?? 'Entrée de stock');

        if ($pid && $qte > 0) {
            $p = $pdo->prepare("SELECT stock_actuel FROM produits WHERE id = ? AND deleted_at IS NULL");
            $p->execute([$pid]); $prod = $p->fetch();
            if ($prod) {
                $avant = (int)$prod['stock_actuel'];
                $apres = $avant + $qte;
                $pdo->prepare("UPDATE produits SET stock_actuel = ? WHERE id = ?")->execute([$apres,$pid]);
                $pdo->prepare("INSERT INTO mouvements_stock (produit_id,type,quantite,stock_avant,stock_apres,reference,motif,effectue_par,date_mouvement) VALUES (?,?,?,?,?,?,?,?,NOW())")
                    ->execute([$pid,'entree',$qte,$avant,$apres,$ref ?: null,$mot,$_SESSION['user_id']]);
                flash('success', "+{$qte} unité(s) ajoutée(s) au stock.");
            }
        }
        redirect(APP_URL . '/pages/admin/stock.php');
    }

    // Nouvelle vente
    if ($act === 'nouvelle_vente') {
        $clientNom = trim($_POST['client_nom'] ?? '');
        $reduction = (float)($_POST['reduction'] ?? 0);
        $lignes    = $_POST['lignes'] ?? [];

        $erreurs = [];
        $lignesOk = [];
        $montantBrut = 0;

        $pdo->beginTransaction();
        try {
            foreach ($lignes as $l) {
                $pid = (int)($l['produit_id'] ?? 0);
                $qte = (int)($l['quantite'] ?? 0);
                if (!$pid || $qte <= 0) continue;

                $ps = $pdo->prepare("SELECT * FROM produits WHERE id = ? AND actif=1 AND deleted_at IS NULL FOR UPDATE");
                $ps->execute([$pid]); $prod = $ps->fetch();
                if (!$prod) { throw new Exception("Produit introuvable."); }
                if ($prod['stock_actuel'] < $qte) {
                    throw new Exception("Stock insuffisant pour « {$prod['designation']} » (dispo: {$prod['stock_actuel']}).");
                }
                $total = $prod['prix_unitaire'] * $qte;
                $montantBrut += $total;
                $lignesOk[] = ['produit' => $prod, 'qte' => $qte, 'total' => $total];
            }

            if (empty($lignesOk)) throw new Exception('Aucune ligne valide.');

            $montantNet = max(0, $montantBrut - $reduction);
            $numero = 'VTE-' . date('Ymd') . '-' . str_pad(rand(1,9999),4,'0',STR_PAD_LEFT);

            $pdo->prepare("INSERT INTO ventes (numero,client_nom,montant_brut,reduction,montant_net,vendu_par,date_vente) VALUES (?,?,?,?,?,?,CURDATE())")
                ->execute([$numero,$clientNom ?: null,$montantBrut,$reduction,$montantNet,$_SESSION['user_id']]);
            $venteId = (int)$pdo->lastInsertId();

            foreach ($lignesOk as ['produit' => $prod, 'qte' => $qte, 'total' => $total]) {
                $pdo->prepare("INSERT INTO vente_lignes (vente_id,produit_id,quantite,prix_unitaire,total_ligne) VALUES (?,?,?,?,?)")
                    ->execute([$venteId,$prod['id'],$qte,$prod['prix_unitaire'],$total]);
                $avant = (int)$prod['stock_actuel'];
                $apres = $avant - $qte;
                $pdo->prepare("UPDATE produits SET stock_actuel = ? WHERE id = ?")->execute([$apres,$prod['id']]);
                $pdo->prepare("INSERT INTO mouvements_stock (produit_id,type,quantite,stock_avant,stock_apres,reference,motif,effectue_par,date_mouvement) VALUES (?,?,?,?,?,?,?,?,NOW())")
                    ->execute([$prod['id'],'sortie',$qte,$avant,$apres,$numero,"Vente {$numero}",$_SESSION['user_id']]);
            }

            $pdo->prepare("INSERT INTO transactions (type,categorie,montant,description,reference_externe,table_reference,effectue_par,date_transaction) VALUES ('entree','vente_tole',?,?,?,'ventes',?,CURDATE())")
                ->execute([$montantNet,"Vente tôles {$numero}",$venteId,$_SESSION['user_id']]);

            $pdo->commit();
            flash('success', "Vente {$numero} enregistrée — Net : " . number_format($montantNet,0,',',' ') . ' FC.');
            redirect(APP_URL . '/pages/admin/stock.php');

        } catch (Exception $e) {
            $pdo->rollBack();
            flash('error', $e->getMessage());
            redirect(APP_URL . '/pages/admin/stock.php?action=vente');
        }
    }
}

// ── Données ──────────────────────────────────────────────────────
$produits = $pdo->query("SELECT * FROM produits WHERE actif=1 AND deleted_at IS NULL ORDER BY designation")->fetchAll();
$alertes  = count(array_filter($produits, fn($p) => $p['stock_actuel'] <= $p['stock_minimum']));

// Mouvements récents
if ($action === 'mouvements') {
    $page = max(1,(int)($_GET['page']??1));
    $sql  = "SELECT ms.*, p.designation, p.code, u.prenom, u.nom FROM mouvements_stock ms JOIN produits p ON ms.produit_id=p.id JOIN users u ON ms.effectue_par=u.id ORDER BY ms.date_mouvement DESC";
    $paged = paginate($sql, [], $page, 25);
}

layout_admin_header('Stock', $action === 'vente' ? 'Nouvelle vente' : ($action === 'nouveau' ? 'Nouveau produit' : ($action === 'mouvements' ? 'Mouvements de stock' : 'Gestion du stock')));
?>

<?php if ($alertes > 0): ?>
<div class="alert alert-warning">
    <i class="fas fa-triangle-exclamation"></i> <strong><?= $alertes ?> produit(s)</strong> en dessous du stock minimum.
</div>
<?php endif; ?>

<?php if ($action === 'nouveau'): ?>
<!-- ===== Nouveau produit ===== -->
<div class="d-flex gap-2 mb-3">
    <a href="<?= APP_URL ?>/pages/admin/stock.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a>
</div>
<div class="card border-0 shadow-sm" style="max-width:580px">
  <div class="card-header bg-white fw-semibold">Ajouter un produit au catalogue</div>
  <div class="card-body">
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="nouveau_produit">
        <div class="row g-3">
            <div class="col-6"><label class="form-label fw-medium">Code <span class="text-danger">*</span></label>
                <input type="text" name="code" class="form-control" placeholder="Ex: TG2M" required></div>
            <div class="col-6"><label class="form-label fw-medium">Unité</label>
                <select name="unite" class="form-select">
                    <option>pièce</option><option>m²</option><option>botte</option><option>kg</option>
                </select>
            </div>
            <div class="col-12"><label class="form-label fw-medium">Désignation <span class="text-danger">*</span></label>
                <input type="text" name="designation" class="form-control" placeholder="Ex: Tôle galvanisée 2m" required></div>
            <div class="col-6"><label class="form-label fw-medium">Prix unitaire (FC) <span class="text-danger">*</span></label>
                <input type="number" name="prix_unitaire" class="form-control" min="0" step="0.01" required></div>
            <div class="col-3"><label class="form-label fw-medium">Stock initial</label>
                <input type="number" name="stock_actuel" class="form-control" value="0" min="0"></div>
            <div class="col-3"><label class="form-label fw-medium">Stock min.</label>
                <input type="number" name="stock_minimum" class="form-control" value="10" min="0"></div>
            <div class="col-12"><label class="form-label fw-medium">Description</label>
                <textarea name="description" class="form-control" rows="2"></textarea></div>
        </div>
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
            <a href="<?= APP_URL ?>/pages/admin/stock.php" class="btn btn-outline-secondary">Annuler</a>
        </div>
    </form>
  </div>
</div>

<?php elseif ($action === 'vente'): ?>
<!-- ===== Nouvelle vente ===== -->
<div class="d-flex gap-2 mb-3">
    <a href="<?= APP_URL ?>/pages/admin/stock.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a>
</div>
<div class="card border-0 shadow-sm" style="max-width:780px">
  <div class="card-header bg-white fw-semibold"><i class="fas fa-cart-plus text-primary"></i> Enregistrer une vente</div>
  <div class="card-body">
    <form method="POST" id="form-vente">
        <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="nouvelle_vente">
        <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label fw-medium">Client</label>
                <input type="text" name="client_nom" class="form-control" placeholder="Nom du client (optionnel)"></div>
            <div class="col-md-3"><label class="form-label fw-medium">Réduction (FC)</label>
                <input type="number" name="reduction" id="inp-red" class="form-control" value="0" min="0" oninput="calcTotal()"></div>
        </div>

        <div class="fw-semibold mb-2 border-bottom pb-1"><i class="fas fa-list text-primary"></i> Lignes de vente</div>
        <div id="lignes-container">
            <div class="ligne row g-2 mb-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label mb-1" style="font-size:12px">Produit</label>
                    <select name="lignes[0][produit_id]" class="form-select form-select-sm produit-sel" onchange="updatePrix(this)">
                        <option value="">— Choisir —</option>
                        <?php foreach ($produits as $p): ?>
                            <option value="<?= $p['id'] ?>" data-prix="<?= $p['prix_unitaire'] ?>" data-stock="<?= $p['stock_actuel'] ?>">
                                <?= htmlspecialchars($p['designation']) ?> (stock: <?= $p['stock_actuel'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" style="font-size:12px">Prix/u</label>
                    <input type="text" class="form-control form-control-sm prix-disp" readonly style="background:#f3f4f6" placeholder="—">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" style="font-size:12px">Qté</label>
                    <input type="number" name="lignes[0][quantite]" class="form-control form-control-sm ligne-qte" min="1" value="1" oninput="calcTotal()">
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1" style="font-size:12px">Total</label>
                    <input type="text" class="form-control form-control-sm ligne-tot" readonly style="background:#f3f4f6;font-weight:600">
                </div>
                <div class="col-md-1">
                    <button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="removeLigne(this)" disabled>✕</button>
                </div>
            </div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="addLigne()">
            <i class="fas fa-plus"></i> Ajouter une ligne
        </button>

        <div class="p-3 rounded mb-3" style="background:#eff6ff;border:1px solid #bfdbfe">
            <div class="d-flex justify-content-between mb-1" style="font-size:13px">
                <span class="text-muted">Montant brut</span> <span id="disp-brut">0 FC</span>
            </div>
            <div class="d-flex justify-content-between mb-2" style="font-size:13px">
                <span class="text-muted">Réduction</span> <span id="disp-red" class="text-danger">— 0 FC</span>
            </div>
            <div class="d-flex justify-content-between" style="font-size:18px;font-weight:800;border-top:1px solid #bfdbfe;padding-top:8px">
                <span>Total net</span> <span id="disp-net" class="text-primary">0 FC</span>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Confirmer la vente</button>
            <a href="<?= APP_URL ?>/pages/admin/stock.php" class="btn btn-outline-secondary">Annuler</a>
        </div>
    </form>
  </div>
</div>
<script>
const prodSelect = `<?php
    $opts = '<option value="">— Choisir —</option>';
    foreach ($produits as $p) {
        $opts .= sprintf('<option value="%d" data-prix="%s" data-stock="%d">%s (stock: %d)</option>',
            $p['id'], $p['prix_unitaire'], $p['stock_actuel'],
            htmlspecialchars($p['designation']), $p['stock_actuel']);
    }
    echo addslashes($opts);
?>`;
let cnt = 1;
function updatePrix(sel) {
    const row = sel.closest('.ligne');
    const opt = sel.selectedOptions[0];
    const prix = parseFloat(opt?.dataset?.prix || 0);
    row.querySelector('.prix-disp').value = prix ? prix.toLocaleString('fr-FR') + ' FC' : '—';
    const qte = parseInt(row.querySelector('.ligne-qte').value) || 0;
    row.querySelector('.ligne-tot').value = prix ? (prix*qte).toLocaleString('fr-FR') + ' FC' : '0 FC';
    calcTotal();
}
function calcTotal() {
    let brut = 0;
    document.querySelectorAll('.ligne').forEach(row => {
        const opt  = row.querySelector('.produit-sel')?.selectedOptions[0];
        const prix = parseFloat(opt?.dataset?.prix || 0);
        const qte  = parseInt(row.querySelector('.ligne-qte')?.value) || 0;
        const tot  = prix * qte;
        const td   = row.querySelector('.ligne-tot');
        if (td) td.value = tot ? tot.toLocaleString('fr-FR') + ' FC' : '0 FC';
        brut += tot;
    });
    const red = parseFloat(document.getElementById('inp-red').value) || 0;
    const net = Math.max(0, brut - red);
    document.getElementById('disp-brut').textContent = brut.toLocaleString('fr-FR') + ' FC';
    document.getElementById('disp-red').textContent  = '— ' + red.toLocaleString('fr-FR') + ' FC';
    document.getElementById('disp-net').textContent  = net.toLocaleString('fr-FR') + ' FC';
}
function addLigne() {
    const div = document.createElement('div');
    div.className = 'ligne row g-2 mb-2 align-items-end';
    div.innerHTML = `
        <div class="col-md-5"><select name="lignes[${cnt}][produit_id]" class="form-select form-select-sm produit-sel" onchange="updatePrix(this)">${prodSelect}</select></div>
        <div class="col-md-2"><input type="text" class="form-control form-control-sm prix-disp" readonly style="background:#f3f4f6" placeholder="—"></div>
        <div class="col-md-2"><input type="number" name="lignes[${cnt}][quantite]" class="form-control form-control-sm ligne-qte" min="1" value="1" oninput="calcTotal()"></div>
        <div class="col-md-2"><input type="text" class="form-control form-control-sm ligne-tot" readonly style="background:#f3f4f6;font-weight:600"></div>
        <div class="col-md-1"><button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="removeLigne(this)">✕</button></div>`;
    document.getElementById('lignes-container').appendChild(div);
    cnt++; updateRemove();
}
function removeLigne(btn) { btn.closest('.ligne').remove(); updateRemove(); calcTotal(); }
function updateRemove() {
    const rows = document.querySelectorAll('.ligne');
    rows.forEach(r => { const b = r.querySelector('button'); b.disabled = rows.length===1; });
}
</script>

<?php elseif ($action === 'mouvements'): ?>
<!-- ===== Mouvements ===== -->
<div class="d-flex gap-2 mb-3">
    <a href="<?= APP_URL ?>/pages/admin/stock.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a>
</div>
<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold">Historique des mouvements de stock</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead><tr><th>Date</th><th>Produit</th><th>Type</th><th>Qté</th><th>Avant</th><th>Après</th><th>Référence</th><th>Par</th></tr></thead>
        <tbody>
        <?php foreach ($paged['rows'] as $mv): ?>
            <tr>
                <td style="font-size:12px;color:#6b7280"><?= fmt_datetime($mv['date_mouvement']) ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($mv['designation']) ?></td>
                <td>
                    <?php if ($mv['type']==='entree'): ?>
                        <span class="bdg bdg-green"><i class="fas fa-plus"></i> Entrée</span>
                    <?php elseif ($mv['type']==='sortie'): ?>
                        <span class="bdg bdg-red"><i class="fas fa-minus"></i> Sortie</span>
                    <?php else: ?>
                        <span class="bdg bdg-gray">Ajustement</span>
                    <?php endif; ?>
                </td>
                <td class="fw-bold" style="color:<?= $mv['type']==='entree'?'#16a34a':'#dc2626' ?>">
                    <?= $mv['type']==='entree'?'+':'-' ?><?= abs($mv['quantite']) ?>
                </td>
                <td style="color:#6b7280"><?= $mv['stock_avant'] ?></td>
                <td class="fw-semibold"><?= $mv['stock_apres'] ?></td>
                <td style="font-size:12px;color:#6b7280"><?= htmlspecialchars($mv['reference']??'—') ?></td>
                <td style="font-size:12px"><?= htmlspecialchars($mv['prenom'].' '.$mv['nom']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
  </div>
  <?php if ($paged['totalPages'] > 1): ?>
  <div class="card-footer d-flex justify-content-between align-items-center">
      <small class="text-muted"><?= $paged['total'] ?> mouvements</small>
      <?= pagination_links($paged['page'], $paged['totalPages'], '?action=mouvements') ?>
  </div>
  <?php endif; ?>
</div>

<?php else: ?>
<!-- ===== LISTE STOCK ===== -->
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a href="?action=mouvements" class="btn btn-sm btn-outline-secondary"><i class="fas fa-list"></i> Historique</a>
    <div class="d-flex gap-2">
        <a href="?action=nouveau" class="btn btn-outline-secondary"><i class="fas fa-plus"></i> Nouveau produit</a>
        <a href="?action=vente" class="btn btn-primary"><i class="fas fa-cart-plus"></i> Nouvelle vente</a>
    </div>
</div>

<!-- Modal entrée stock -->
<div class="modal-overlay" id="modal-entree">
  <div class="modal-box">
    <h5 class="fw-semibold mb-1">Entrée de stock</h5>
    <p id="modal-prod-name" class="text-muted mb-3" style="font-size:13px"></p>
    <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="form_action" value="entree_stock">
        <input type="hidden" name="produit_id" id="modal-prod-id">
        <div class="mb-3"><label class="form-label fw-medium">Quantité <span class="text-danger">*</span></label>
            <input type="number" name="quantite" class="form-control" min="1" required placeholder="Ex: 50"></div>
        <div class="mb-3"><label class="form-label fw-medium">Référence fournisseur</label>
            <input type="text" name="reference" class="form-control" placeholder="N° facture…"></div>
        <div class="mb-3"><label class="form-label fw-medium">Motif</label>
            <input type="text" name="motif" class="form-control" value="Entrée de stock"></div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> Ajouter</button>
            <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('modal-entree').classList.remove('open')">Annuler</button>
        </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr><th>Code</th><th>Désignation</th><th>Unité</th><th>Prix/u</th><th>Stock</th><th>Min.</th><th>Valeur</th><th>État</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php foreach ($produits as $p):
            $etat = $p['stock_actuel'] <= 0 ? 'rupture' : ($p['stock_actuel'] <= $p['stock_minimum'] ? 'faible' : 'ok');
        ?>
            <tr>
                <td><code style="background:#f3f4f6;padding:2px 6px;border-radius:4px;font-size:12px"><?= htmlspecialchars($p['code']) ?></code></td>
                <td class="fw-semibold"><?= htmlspecialchars($p['designation']) ?></td>
                <td class="text-muted"><?= htmlspecialchars($p['unite']) ?></td>
                <td><?= number_format($p['prix_unitaire'],0,',',' ') ?> FC</td>
                <td class="fw-bold <?= $etat==='rupture'?'text-danger':($etat==='faible'?'text-warning':'text-success') ?>">
                    <?= $p['stock_actuel'] ?>
                </td>
                <td class="text-muted"><?= $p['stock_minimum'] ?></td>
                <td><?= number_format($p['stock_actuel']*$p['prix_unitaire'],0,',',' ') ?> FC</td>
                <td>
                    <span class="bdg <?= $etat==='ok'?'bdg-green':($etat==='faible'?'bdg-orange':'bdg-red') ?>">
                        <?= $etat==='ok'?'OK':($etat==='faible'?'Faible':'Rupture') ?>
                    </span>
                </td>
                <td>
                    <button class="btn btn-sm btn-outline-success"
                            onclick="openModal(<?= $p['id'] ?>, '<?= addslashes(htmlspecialchars($p['designation'])) ?>')">
                        <i class="fas fa-plus"></i> Entrée
                    </button>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($produits)): ?>
            <tr><td colspan="9" class="text-center text-muted py-4">Aucun produit.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
  </div>
</div>
<script>
function openModal(id, nom) {
    document.getElementById('modal-prod-id').value = id;
    document.getElementById('modal-prod-name').textContent = nom;
    document.getElementById('modal-entree').classList.add('open');
}
</script>
<?php endif; ?>

<?php layout_admin_footer(); ?>
