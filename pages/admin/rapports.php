<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_admin();

$pdo    = db();
$type   = $_GET['type']   ?? '';
$format = $_GET['format'] ?? '';
$periode= $_GET['periode']?? 'mois';
$debut  = $_GET['debut']  ?? '';
$fin    = $_GET['fin']    ?? '';

// Calcul de la période
switch ($periode) {
    case 'trimestre':
        $debut = date('Y-m-d', strtotime('first day of '.date('Y-m').' -'.(date('n')-1)%3 .' month'));
        $fin   = date('Y-m-d', strtotime('last day of '.date('Y-m')));
        break;
    case 'annee':
        $debut = date('Y-01-01');
        $fin   = date('Y-12-31');
        break;
    case 'personnalise':
        // $debut et $fin viennent de $_GET
        break;
    default: // mois
        $debut = date('Y-m-01');
        $fin   = date('Y-m-t');
}

// Générer rapport si type demandé
$rapport = [];
if ($type && $debut && $fin) {
    switch ($type) {
        case 'parrainage':
            $rapport['titre']   = 'Rapport de parrainage';
            $rapport['membres'] = $pdo->prepare("SELECT u.*, p.prenom AS p_prenom, p.nom AS p_nom FROM users u LEFT JOIN users p ON u.parrain_id=p.id WHERE u.role='membre' AND DATE(u.created_at) BETWEEN ? AND ? ORDER BY u.created_at DESC");
            $rapport['membres']->execute([$debut,$fin]);
            $rapport['membres'] = $rapport['membres']->fetchAll();
            $rapport['total_cotisations'] = (float)$pdo->prepare("SELECT COALESCE(SUM(montant_cotisation),0) FROM adhesions WHERE statut_paiement='paye' AND date_adhesion BETWEEN ? AND ?")->execute([$debut,$fin]) ? $pdo->prepare("SELECT COALESCE(SUM(montant_cotisation),0) FROM adhesions WHERE statut_paiement='paye' AND date_adhesion BETWEEN ? AND ?")->execute([$debut,$fin]) : 0;
            $q = $pdo->prepare("SELECT COALESCE(SUM(montant_cotisation),0) FROM adhesions WHERE statut_paiement='paye' AND date_adhesion BETWEEN ? AND ?");
            $q->execute([$debut,$fin]); $rapport['total_cotisations'] = (float)$q->fetchColumn();
            $q2 = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM gains WHERE statut='paye' AND DATE(date_paiement) BETWEEN ? AND ?");
            $q2->execute([$debut,$fin]); $rapport['gains_payes'] = (float)$q2->fetchColumn();
            break;

        case 'comptabilite':
            $rapport['titre'] = 'Rapport comptable';
            $q = $pdo->prepare("SELECT * FROM transactions WHERE date_transaction BETWEEN ? AND ? ORDER BY date_transaction DESC");
            $q->execute([$debut,$fin]); $rapport['transactions'] = $q->fetchAll();
            $rapport['entrees'] = array_sum(array_column(array_filter($rapport['transactions'], fn($t)=>$t['type']==='entree'), 'montant'));
            $rapport['sorties'] = array_sum(array_column(array_filter($rapport['transactions'], fn($t)=>$t['type']==='sortie'), 'montant'));
            $rapport['solde']   = $rapport['entrees'] - $rapport['sorties'];
            break;

        case 'stock':
            $rapport['titre'] = 'Rapport stock & ventes';
            $q = $pdo->prepare("SELECT v.*, u.prenom, u.nom FROM ventes v JOIN users u ON v.vendu_par=u.id WHERE v.statut='confirmee' AND v.date_vente BETWEEN ? AND ? ORDER BY v.date_vente DESC");
            $q->execute([$debut,$fin]); $rapport['ventes'] = $q->fetchAll();
            $rapport['total_ventes'] = array_sum(array_column($rapport['ventes'], 'montant_net'));
            $rapport['produits'] = $pdo->query("SELECT * FROM produits WHERE actif=1 AND deleted_at IS NULL ORDER BY designation")->fetchAll();
            break;

        case 'credits':
            $rapport['titre'] = 'Rapport des crédits';
            $q = $pdo->prepare("SELECT c.*, u.prenom, u.nom, u.username FROM credits c JOIN users u ON c.beneficiaire_id=u.id WHERE c.date_debut BETWEEN ? AND ? ORDER BY c.date_debut DESC");
            $q->execute([$debut,$fin]); $rapport['credits'] = $q->fetchAll();
            $rapport['total_octroye'] = array_sum(array_column($rapport['credits'], 'montant_principal'));
            $q2 = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM remboursements WHERE date_remboursement BETWEEN ? AND ?");
            $q2->execute([$debut,$fin]); $rapport['total_rembourse'] = (float)$q2->fetchColumn();
            break;
    }
}

layout_admin_header('Rapports', 'Rapports & Exports');
?>

<?php if ($type && $rapport): ?>
<!-- ===== VUE RAPPORT GÉNÉRÉ ===== -->
<div class="d-flex gap-2 mb-3">
    <a href="<?= APP_URL ?>/pages/admin/rapports.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a>
    <button onclick="window.print()" class="btn btn-sm btn-outline-dark"><i class="fas fa-print"></i> Imprimer</button>
</div>

<div class="card border-0 shadow-sm" id="rapport-content">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-4">
            <div>
                <h4 class="fw-bold mb-1"><?= htmlspecialchars($rapport['titre']) ?></h4>
                <p class="text-muted mb-0" style="font-size:13px">Période : <?= fmt_date($debut) ?> au <?= fmt_date($fin) ?></p>
                <p class="text-muted mb-0" style="font-size:12px">Généré le <?= date('d/m/Y à H:i') ?> par <?= htmlspecialchars((current_user()['prenom']??'').' '.(current_user()['nom']??'')) ?></p>
            </div>
            <div class="text-end">
                <div class="fw-bold" style="font-size:22px;color:#1a2236">CAM</div>
                <div class="text-muted" style="font-size:11px">Gestion d'entreprise</div>
            </div>
        </div>

        <?php if ($type === 'parrainage'): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Nouveaux membres</div><div class="stat-value"><?= count($rapport['membres']) ?></div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Cotisations encaissées</div><div class="stat-value"><?= number_format($rapport['total_cotisations'],0,',',' ') ?> FC</div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Gains payés</div><div class="stat-value"><?= number_format($rapport['gains_payes'],0,',',' ') ?> FC</div></div></div>
        </div>
        <h6 class="fw-semibold mb-2">Membres enregistrés sur la période</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-light"><tr><th>Nom complet</th><th>Username</th><th>Email</th><th>Parrain</th><th>Cycle</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($rapport['membres'] as $m): ?>
                    <tr>
                        <td><?= htmlspecialchars($m['prenom'].' '.$m['nom'].' '.$m['post_nom']) ?></td>
                        <td><code>@<?= htmlspecialchars($m['username']) ?></code></td>
                        <td><?= htmlspecialchars($m['email']) ?></td>
                        <td><?= $m['p_prenom'] ? htmlspecialchars($m['p_prenom'].' '.$m['p_nom']) : '—' ?></td>
                        <td><?= $m['cycle_actuel'] ?></td>
                        <td><?= fmt_date($m['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif ($type === 'comptabilite'): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Total entrées</div><div class="stat-value text-success"><?= number_format($rapport['entrees'],0,',',' ') ?> FC</div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Total sorties</div><div class="stat-value text-danger"><?= number_format($rapport['sorties'],0,',',' ') ?> FC</div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Solde période</div><div class="stat-value <?= $rapport['solde']>=0?'text-success':'text-danger' ?>"><?= number_format($rapport['solde'],0,',',' ') ?> FC</div></div></div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-light"><tr><th>Date</th><th>Type</th><th>Catégorie</th><th>Montant</th><th>Description</th></tr></thead>
                <tbody>
                <?php foreach ($rapport['transactions'] as $t): ?>
                    <tr>
                        <td><?= fmt_date($t['date_transaction']) ?></td>
                        <td><span class="bdg <?= $t['type']==='entree'?'bdg-green':'bdg-red' ?>"><?= $t['type']==='entree'?'Entrée':'Sortie' ?></span></td>
                        <td><?= htmlspecialchars(ucfirst(str_replace('_',' ',$t['categorie']))) ?></td>
                        <td class="fw-bold <?= $t['type']==='entree'?'text-success':'text-danger' ?>"><?= number_format($t['montant'],0,',',' ') ?> FC</td>
                        <td style="font-size:12px"><?= htmlspecialchars($t['description']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif ($type === 'stock'): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Nb ventes</div><div class="stat-value"><?= count($rapport['ventes']) ?></div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Chiffre d'affaires</div><div class="stat-value text-success"><?= number_format($rapport['total_ventes'],0,',',' ') ?> FC</div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Produits actifs</div><div class="stat-value"><?= count($rapport['produits']) ?></div></div></div>
        </div>
        <h6 class="fw-semibold mb-2">Ventes sur la période</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-light"><tr><th>N°</th><th>Client</th><th>Date</th><th>Brut</th><th>Réduction</th><th>Net</th><th>Par</th></tr></thead>
                <tbody>
                <?php foreach ($rapport['ventes'] as $v): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($v['numero']) ?></code></td>
                        <td><?= htmlspecialchars($v['client_nom']??'—') ?></td>
                        <td><?= fmt_date($v['date_vente']) ?></td>
                        <td><?= number_format($v['montant_brut'],0,',',' ') ?> FC</td>
                        <td class="text-danger"><?= number_format($v['reduction'],0,',',' ') ?> FC</td>
                        <td class="fw-bold text-success"><?= number_format($v['montant_net'],0,',',' ') ?> FC</td>
                        <td style="font-size:12px"><?= htmlspecialchars($v['prenom'].' '.$v['nom']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif ($type === 'credits'): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Crédits octroyés</div><div class="stat-value"><?= count($rapport['credits']) ?></div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Montant octroyé</div><div class="stat-value"><?= number_format($rapport['total_octroye'],0,',',' ') ?> FC</div></div></div>
            <div class="col-md-4"><div class="stat-card text-center"><div class="stat-label">Remboursements reçus</div><div class="stat-value text-success"><?= number_format($rapport['total_rembourse'],0,',',' ') ?> FC</div></div></div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-light"><tr><th>Référence</th><th>Bénéficiaire</th><th>Principal</th><th>Taux</th><th>Total dû</th><th>Remboursé</th><th>Statut</th></tr></thead>
                <tbody>
                <?php foreach ($rapport['credits'] as $c): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($c['reference']) ?></code></td>
                        <td><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></td>
                        <td><?= number_format($c['montant_principal'],0,',',' ') ?> FC</td>
                        <td><?= $c['taux_interet'] ?>%</td>
                        <td><?= number_format($c['montant_total_du'],0,',',' ') ?> FC</td>
                        <td class="text-success fw-bold"><?= number_format($c['montant_rembourse'],0,',',' ') ?> FC</td>
                        <td><span class="bdg <?= $c['statut']==='actif'?'bdg-blue':($c['statut']==='rembourse'?'bdg-green':'bdg-red') ?>"><?= ucfirst($c['statut']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<style>@media print{#sidebar,#topbar,.btn{display:none!important;}#main{margin:0!important;}}</style>

<?php else: ?>
<!-- ===== SÉLECTION RAPPORT ===== -->
<div class="row g-4">
<?php
$rapports = [
    ['parrainage',   'Rapport de parrainage',  'fas fa-sitemap',       'Membres, cycles, filleuls et gains par période.'],
    ['comptabilite', 'Rapport comptable',       'fas fa-calculator',    'Entrées, sorties et solde comptable.'],
    ['stock',        'Rapport stock & ventes',  'fas fa-boxes-stacked', 'Mouvements de stock, ventes réalisées.'],
    ['credits',      'Rapport des crédits',     'fas fa-credit-card',   'Crédits octroyés et remboursements.'],
];
foreach ($rapports as [$t, $titre, $icon, $desc]):
?>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">
                <i class="<?= $icon ?> text-primary"></i> <?= $titre ?>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3" style="font-size:13px"><?= $desc ?></p>
                <form method="GET">
                    <input type="hidden" name="type" value="<?= $t ?>">
                    <div class="mb-3">
                        <label class="form-label fw-medium" style="font-size:12px">Période</label>
                        <select name="periode" class="form-select form-select-sm" onchange="this.form.querySelector('.custom-dates').style.display=this.value==='personnalise'?'block':'none'">
                            <option value="mois">Ce mois</option>
                            <option value="trimestre">Ce trimestre</option>
                            <option value="annee">Cette année</option>
                            <option value="personnalise">Personnalisé</option>
                        </select>
                    </div>
                    <div class="custom-dates row g-2 mb-3" style="display:none">
                        <div class="col-6"><input type="date" name="debut" class="form-control form-control-sm"></div>
                        <div class="col-6"><input type="date" name="fin" class="form-control form-control-sm"></div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-eye"></i> Générer le rapport
                    </button>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php layout_admin_footer(); ?>
