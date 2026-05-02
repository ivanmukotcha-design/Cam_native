<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_admin();

$pdo = db();

// Stats générales
$totalMembres   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='membre' AND statut='actif' AND deleted_at IS NULL")->fetchColumn();
$nouveauxMois   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='membre' AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();
$gainsAttente   = (float)$pdo->query("SELECT COALESCE(SUM(montant),0) FROM gains WHERE statut IN ('en_attente','valide')")->fetchColumn();
$gainsNbAtt     = (int)$pdo->query("SELECT COUNT(*) FROM gains WHERE statut='en_attente'")->fetchColumn();
$valeurStock    = (float)$pdo->query("SELECT COALESCE(SUM(stock_actuel * prix_unitaire),0) FROM produits WHERE actif=1 AND deleted_at IS NULL")->fetchColumn();
$alertesStock   = (int)$pdo->query("SELECT COUNT(*) FROM produits WHERE actif=1 AND stock_actuel <= stock_minimum AND deleted_at IS NULL")->fetchColumn();
$creditsActifs  = (int)$pdo->query("SELECT COUNT(*) FROM credits WHERE statut='actif'")->fetchColumn();
$creditsDu      = (float)$pdo->query("SELECT COALESCE(SUM(montant_total_du - montant_rembourse),0) FROM credits WHERE statut='actif'")->fetchColumn();
$soldeCaisse    = (float)$pdo->query("SELECT COALESCE(SUM(CASE WHEN type='entree' THEN montant ELSE -montant END),0) FROM transactions")->fetchColumn();

// Membres récents
$membresRecents = $pdo->query("SELECT u.*, p.prenom AS p_prenom, p.nom AS p_nom FROM users u LEFT JOIN users p ON u.parrain_id=p.id WHERE u.role='membre' AND u.deleted_at IS NULL ORDER BY u.created_at DESC LIMIT 5")->fetchAll();

// Gains en attente récents
$gainsRecents   = $pdo->query("SELECT g.*, u.nom, u.prenom, u.username FROM gains g JOIN users u ON g.membre_id=u.id WHERE g.statut IN ('en_attente','valide') ORDER BY g.date_calcul DESC LIMIT 5")->fetchAll();

// Stock alertes
$stockAlertes   = $pdo->query("SELECT * FROM produits WHERE actif=1 AND stock_actuel <= stock_minimum AND deleted_at IS NULL ORDER BY stock_actuel ASC LIMIT 4")->fetchAll();

// Crédits actifs récents
$creditsListe   = $pdo->query("SELECT c.*, u.nom, u.prenom, u.username FROM credits c JOIN users u ON c.beneficiaire_id=u.id WHERE c.statut='actif' ORDER BY c.created_at DESC LIMIT 4")->fetchAll();

layout_admin_header('Tableau de bord');
?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="fas fa-users text-primary"></i> Membres actifs</div>
            <div class="stat-value"><?= number_format($totalMembres) ?></div>
            <div class="mt-2"><span class="bdg bdg-green"><i class="fas fa-arrow-up"></i> +<?= $nouveauxMois ?> ce mois</span></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="fas fa-clock text-warning"></i> Gains à payer</div>
            <div class="stat-value text-warning"><?= number_format($gainsAttente, 0, ',', ' ') ?> FC</div>
            <div class="mt-2"><span class="bdg bdg-orange"><?= $gainsNbAtt ?> en attente</span></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="fas fa-boxes-stacked"></i> Valeur du stock</div>
            <div class="stat-value"><?= number_format($valeurStock, 0, ',', ' ') ?> FC</div>
            <div class="mt-2">
                <?php if ($alertesStock > 0): ?>
                    <span class="bdg bdg-red"><i class="fas fa-triangle-exclamation"></i> <?= $alertesStock ?> alertes</span>
                <?php else: ?>
                    <span class="bdg bdg-green">Stock OK</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-label"><i class="fas fa-piggy-bank text-success"></i> Solde caisse</div>
            <div class="stat-value text-success"><?= number_format($soldeCaisse, 0, ',', ' ') ?> FC</div>
            <div class="mt-2"><span class="bdg bdg-blue"><?= $creditsActifs ?> crédit(s) actif(s)</span></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="fas fa-user-plus text-primary"></i> Membres récents</span>
                <a href="<?= APP_URL ?>/pages/admin/membres.php" class="btn btn-sm btn-outline-secondary">Voir tout</a>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Nom</th><th>Username</th><th>Cycle</th><th>Statut</th></tr></thead>
                    <tbody>
                    <?php foreach ($membresRecents as $m): ?>
                        <tr>
                            <td>
                                <a href="<?= APP_URL ?>/pages/admin/membre_detail.php?id=<?= $m['id'] ?>" class="text-decoration-none fw-semibold">
                                    <?= htmlspecialchars($m['prenom'] . ' ' . $m['nom']) ?>
                                </a>
                            </td>
                            <td><span class="uname">@<?= htmlspecialchars($m['username']) ?></span></td>
                            <td><span class="bdg bdg-blue">C<?= $m['cycle_actuel'] ?></span></td>
                            <td>
                                <span class="bdg <?= $m['statut']==='actif' ? 'bdg-green' : ($m['statut']==='suspendu' ? 'bdg-red' : 'bdg-gray') ?>">
                                    <?= ucfirst($m['statut']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($membresRecents)): ?><tr><td colspan="4" class="text-center text-muted py-4">Aucun membre</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="fas fa-hand-holding-dollar text-warning"></i> Gains en attente</span>
                <a href="<?= APP_URL ?>/pages/admin/gains.php" class="btn btn-sm btn-outline-primary">Gérer</a>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Membre</th><th>Cycle</th><th>Montant</th><th>Statut</th></tr></thead>
                    <tbody>
                    <?php foreach ($gainsRecents as $g): ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($g['prenom'] . ' ' . $g['nom']) ?></td>
                            <td><?= $g['cycle'] ?></td>
                            <td class="fw-bold"><?= number_format($g['montant'], 0, ',', ' ') ?> FC</td>
                            <td><span class="bdg <?= $g['statut']==='valide' ? 'bdg-blue' : 'bdg-orange' ?>"><?= $g['statut']==='valide' ? 'Validé' : 'En attente' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($gainsRecents)): ?><tr><td colspan="4" class="text-center text-muted py-4">Aucun gain en attente</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="fas fa-triangle-exclamation text-danger"></i> Alertes stock</span>
                <a href="<?= APP_URL ?>/pages/admin/stock.php" class="btn btn-sm btn-outline-secondary">Stock</a>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Produit</th><th>Actuel</th><th>Min.</th><th>État</th></tr></thead>
                    <tbody>
                    <?php foreach ($stockAlertes as $p): ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($p['designation']) ?></td>
                            <td class="fw-bold text-<?= $p['stock_actuel'] <= 0 ? 'danger' : 'warning' ?>"><?= $p['stock_actuel'] ?></td>
                            <td><?= $p['stock_minimum'] ?></td>
                            <td><span class="bdg <?= $p['stock_actuel']<=0?'bdg-red':'bdg-orange' ?>"><?= $p['stock_actuel']<=0?'Rupture':'Faible' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($stockAlertes)): ?><tr><td colspan="4" class="text-center py-4"><span class="bdg bdg-green">Tout le stock est OK</span></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold"><i class="fas fa-credit-card text-primary"></i> Crédits actifs</span>
                <a href="<?= APP_URL ?>/pages/admin/credits.php" class="btn btn-sm btn-outline-secondary">Voir tout</a>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Bénéficiaire</th><th>Restant</th><th>Progression</th></tr></thead>
                    <tbody>
                    <?php foreach ($creditsListe as $c):
                        $pct = $c['montant_total_du'] > 0 ? round(($c['montant_rembourse']/$c['montant_total_du'])*100) : 0;
                        $restant = $c['montant_total_du'] - $c['montant_rembourse'];
                    ?>
                        <tr>
                            <td class="fw-semibold"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></td>
                            <td style="font-size:12px"><?= number_format($restant,0,',',' ') ?> FC</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height:6px">
                                        <div class="progress-bar bg-<?= $pct>=75?'success':($pct>=40?'primary':'warning') ?>"
                                             style="width:<?= $pct ?>%"></div>
                                    </div>
                                    <span style="font-size:11px;color:#6b7280;min-width:32px"><?= $pct ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($creditsListe)): ?><tr><td colspan="3" class="text-center text-muted py-4">Aucun crédit actif</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Section Configuration -->
<?php
$cotisation = config_val('cotisation_fixe', 5000);
$pourcentage = config_val('pourcentage_gain_parrain', 20);
$max_filleuls = config_val('max_filleuls_par_cycle', 15);
?>
<div class="card border-0 shadow-sm mt-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><i class="fas fa-cog text-secondary"></i> Paramètres système</span>
        <a href="<?= APP_URL ?>/pages/admin/parametres.php" class="btn btn-sm btn-primary">
            <i class="fas fa-edit"></i> Modifier
        </a>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div>
                    <div style="font-size:11px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Cotisation fixe</div>
                    <div style="font-size:24px;font-weight:700;color:#059669;margin-top:6px">
                        <?= number_format($cotisation, 0, ',', ' ') ?> FC
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div>
                    <div style="font-size:11px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Gain parrain</div>
                    <div style="font-size:24px;font-weight:700;color:#2563eb;margin-top:6px">
                        <?= number_format($pourcentage, 1, ',', ' ') ?>%
                    </div>
                    <div style="font-size:12px;color:#6b7280;margin-top:4px">
                        = <?= number_format($cotisation * $pourcentage / 100, 0, ',', ' ') ?> FC
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div>
                    <div style="font-size:11px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px">Max filleuls/cycle</div>
                    <div style="font-size:24px;font-weight:700;color:#dc2626;margin-top:6px">
                        <?= $max_filleuls ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php layout_admin_footer(); ?>
