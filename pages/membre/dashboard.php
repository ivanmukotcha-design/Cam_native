<?php
require_once __DIR__ . '/../../config/config.php';
require_membre();

$pdo    = db();
$user   = current_user();
$id     = (int)$user['id'];
$cycle  = (int)$user['cycle_actuel'];
$max    = (int)config_val('max_filleuls_par_cycle', 15);
$pct    = (float)config_val('pourcentage_gain_parrain', 20);
$cotis  = (float)config_val('cotisation_fixe', 5000);

$nbFilleuls  = nb_filleuls_cycle($id, $cycle);
$gAttente    = gains_en_attente($id);
$gPayes      = gains_payes($id);
$pctCycle    = $max > 0 ? round(($nbFilleuls / $max) * 100) : 0;

// Filleuls directs du cycle actuel
$stmtF = $pdo->prepare("
    SELECT p.*, u.nom, u.prenom, u.post_nom, u.username, u.email,
           g.montant AS gain_montant, g.statut AS gain_statut
    FROM parrainages p
    JOIN users u ON p.filleul_id = u.id
    LEFT JOIN gains g ON g.parrainage_id = p.id
    WHERE p.parrain_id = ? AND p.cycle = ?
    ORDER BY p.position ASC
");
$stmtF->execute([$id, $cycle]);
$filleuls = $stmtF->fetchAll();

// Historique gains paginé
$pageg  = max(1, (int)($_GET['page'] ?? 1));
$sqlG   = "SELECT * FROM gains WHERE membre_id = {$id} ORDER BY date_calcul DESC";
$pagedG = paginate($sqlG, [], $pageg, 10);

$initials = strtoupper(mb_substr($user['prenom'],0,1) . mb_substr($user['nom'],0,1));
$flash    = get_flash();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CAM — Mon espace</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f3f4f6; font-size: 14px; }
        .topbar { background: #1a2236; height: 56px; display: flex; align-items: center; justify-content: space-between; padding: 0 28px; }
        .topbar .brand { font-size: 20px; font-weight: 800; color: #fff; letter-spacing: 1px; }
        .topbar .right  { display: flex; align-items: center; gap: 14px; }
        .av { width: 36px; height: 36px; border-radius: 50%; background: #dbeafe; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; color: #2563eb; flex-shrink: 0; }
        .av-lg { width: 64px; height: 64px; font-size: 22px; }
        .uname { background: #f3f4f6; border: 1px solid #e5e7eb; padding: 2px 8px; border-radius: 5px; font-family: monospace; font-size: 12px; color: #2563eb; font-weight: 700; letter-spacing: .3px; }
        .content { max-width: 980px; margin: 0 auto; padding: 28px 16px; }
        .stat-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
        .stat-label { font-size: 11px; color: #6b7280; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px; }
        .stat-value { font-size: 26px; font-weight: 800; line-height: 1.2; }
        .bdg { font-size: 11px; font-weight: 600; padding: 3px 9px; border-radius: 20px; display: inline-flex; align-items: center; gap: 3px; }
        .bdg-green  { background: #dcfce7; color: #16a34a; }
        .bdg-blue   { background: #dbeafe; color: #2563eb; }
        .bdg-orange { background: #fef3c7; color: #d97706; }
        .bdg-gray   { background: #f3f4f6; color: #6b7280; }
        .dot { width: 16px; height: 16px; border-radius: 50%; border: 2px solid #e5e7eb; display: inline-block; transition: all .3s; }
        .dot.filled { background: #2563eb; border-color: #2563eb; }
        .dot.complete { background: #16a34a; border-color: #16a34a; }
        .table thead th { font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .5px; background: #f9fafb; border-bottom: 2px solid #e5e7eb; }
        .table tbody td { font-size: 13px; vertical-align: middle; }
        .member-av { width: 28px; height: 28px; border-radius: 50%; background: #dbeafe; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; color: #2563eb; flex-shrink: 0; }
        .btn-logout { font-size: 12px; color: rgba(255,255,255,.5); text-decoration: none; border: 1px solid rgba(255,255,255,.2); padding: 5px 12px; border-radius: 6px; cursor: pointer; background: none; transition: all .15s; }
        .btn-logout:hover { background: rgba(255,255,255,.1); color: #fff; }
    </style>
</head>
<body>

<!-- Topbar -->
<div class="topbar">
    <div class="brand">CAM</div>
    <div class="right">
        <div class="av"><?= h($initials) ?></div>
        <div>
            <div style="font-size:13px;color:rgba(255,255,255,.8);font-weight:500"><?= h($user['prenom'].' '.$user['nom']) ?></div>
            <span class="uname" style="background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.2);color:rgba(255,255,255,.7)">
                @<?= h($user['username']) ?>
            </span>
        </div>
        <form method="POST" action="<?= APP_URL ?>/logout.php" style="margin:0">
            <?= csrf_field() ?>
            <button type="submit" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Déconnexion</button>
        </form>
    </div>
</div>

<div class="content">

    <!-- Flash messages -->
    <?php foreach ($flash as $type => $msg): ?>
        <div class="alert alert-<?= $type === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">
            <i class="fas fa-<?= $type === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <?= h($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endforeach; ?>

    <!-- En-tête -->
    <div class="mb-4">
        <h2 class="fw-bold mb-1">Bonjour, <?= h($user['prenom']) ?> 👋</h2>
        <p class="text-muted mb-0">
            Bienvenue dans votre espace membre &mdash;
            Nom d'utilisateur : <span class="uname">@<?= h($user['username']) ?></span>
        </p>
    </div>
    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-label"><i class="fas fa-rotate text-primary"></i> Cycle actuel</div>
                <div class="stat-value text-primary"><?= $cycle ?></div>
                <div class="mt-1 text-muted" style="font-size:12px">Numéro de cycle</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-label"><i class="fas fa-users"></i> Filleuls</div>
                <div class="stat-value"><?= $nbFilleuls ?><span style="font-size:14px;color:#6b7280;font-weight:400"> / <?= $max ?></span></div>
                <div class="mt-1">
                    <?php if ($nbFilleuls >= $max): ?>
                        <span class="bdg bdg-green"><i class="fas fa-trophy"></i> Cycle complet !</span>
                    <?php else: ?>
                        <span style="font-size:12px;color:#6b7280"><?= $max - $nbFilleuls ?> place(s) libre(s)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-label"><i class="fas fa-clock text-warning"></i> Gains en attente</div>
                <div class="stat-value text-warning"><?= number_format($gAttente, 0, ',', ' ') ?></div>
                <div class="mt-1 text-muted" style="font-size:12px">FC</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-card">
                <div class="stat-label"><i class="fas fa-circle-check text-success"></i> Gains reçus</div>
                <div class="stat-value text-success"><?= number_format($gPayes, 0, ',', ' ') ?></div>
                <div class="mt-1 text-muted" style="font-size:12px">FC total encaissé</div>
            </div>
        </div>
    </div>

    <!-- Progression du cycle -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">
                <i class="fas fa-chart-line text-primary"></i>
                Progression du cycle <?= $cycle ?>
            </span>
            <span class="bdg <?= $nbFilleuls >= $max ? 'bdg-green' : 'bdg-blue' ?>">
                <?= $nbFilleuls ?> / <?= $max ?> filleuls
            </span>
        </div>
        <div class="card-body">
            <!-- Barre de progression -->
            <div class="progress mb-1" style="height:10px">
                <div class="progress-bar <?= $nbFilleuls >= $max ? 'bg-success' : 'bg-primary' ?>"
                     style="width:<?= $pctCycle ?>%"
                     role="progressbar"
                     aria-valuenow="<?= $pctCycle ?>"
                     aria-valuemin="0" aria-valuemax="100">
                </div>
            </div>
            <div class="d-flex justify-content-between mb-3" style="font-size:12px;color:#6b7280">
                <span>0</span>
                <span class="fw-semibold" style="color:<?= $nbFilleuls >= $max ? '#16a34a' : '#2563eb' ?>">
                    <?= $pctCycle ?>% accompli
                </span>
                <span><?= $max ?></span>
            </div>

            <!-- Grille de points représentant les filleuls -->
            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php for ($i = 1; $i <= $max; $i++): ?>
                    <div class="dot <?= $i <= $nbFilleuls ? ($nbFilleuls >= $max ? 'complete' : 'filled') : '' ?>"
                         title="<?= $i <= $nbFilleuls ? "Filleul {$i} — Occupé" : "Position {$i} — Libre" ?>">
                    </div>
                <?php endfor; ?>
            </div>

            <?php if ($nbFilleuls >= $max): ?>
                <div class="alert alert-success py-2 mb-0" style="font-size:13px">
                    <i class="fas fa-trophy"></i>
                    <strong>Félicitations !</strong> Cycle <?= $cycle ?> complet. Le cycle <?= $cycle + 1 ?> démarrera automatiquement.
                </div>
            <?php else: ?>
                <div class="text-muted" style="font-size:12px">
                    <i class="fas fa-info-circle"></i>
                    Gain potentiel par nouveau filleul :
                    <strong style="color:#d97706"><?= number_format($cotis * $pct / 100, 0, ',', ' ') ?> FC</strong>
                    (<?= $pct ?>% de la cotisation de <?= number_format($cotis, 0, ',', ' ') ?> FC)
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filleuls directs -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">
                <i class="fas fa-users text-primary"></i>
                Mes filleuls directs &mdash; Cycle <?= $cycle ?>
            </span>
            <small class="text-muted"><?= count($filleuls) ?> / <?= $max ?></small>
        </div>
        <?php if ($filleuls): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nom complet</th>
                            <th>Username</th>
                            <th>Date adhésion</th>
                            <th>Type</th>
                            <th>Mon gain</th>
                            <th>Statut gain</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($filleuls as $f): ?>
                        <tr>
                            <td>
                                <span class="bdg bdg-gray"><?= (int)$f['position'] ?></span>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="member-av">
                                        <?= strtoupper(mb_substr($f['prenom'],0,1).mb_substr($f['nom'],0,1)) ?>
                                    </div>
                                    <div>
                                        <div class="fw-semibold">
                                            <?= h($f['prenom'].' '.$f['nom'].' '.$f['post_nom']) ?>
                                        </div>
                                        <div class="text-muted" style="font-size:11px"><?= h($f['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="uname">@<?= h($f['username']) ?></span>
                            </td>
                            <td style="font-size:12px;color:#6b7280">
                                <?= fmt_date($f['date_parrainage']) ?>
                            </td>
                            <td>
                                <?php if ($f['type'] === 'avec_gain'): ?>
                                    <span class="bdg bdg-green"><i class="fas fa-circle-check"></i> Avec gain</span>
                                <?php else: ?>
                                    <span class="bdg bdg-gray">Sans gain</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-bold">
                                <?= $f['gain_montant'] ? number_format($f['gain_montant'], 0, ',', ' ') . ' FC' : '—' ?>
                            </td>
                            <td>
                                <?php if ($f['gain_statut']): ?>
                                    <?php
                                    $cls = ['paye'=>'bdg-green','valide'=>'bdg-blue','en_attente'=>'bdg-orange','annule'=>'bdg-gray'];
                                    $lbl = ['paye'=>'Payé','valide'=>'Validé','en_attente'=>'En attente','annule'=>'Annulé'];
                                    ?>
                                    <span class="bdg <?= $cls[$f['gain_statut']] ?? 'bdg-gray' ?>">
                                        <?= $lbl[$f['gain_statut']] ?? $f['gain_statut'] ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="card-body text-center text-muted py-5">
                <i class="fas fa-user-plus" style="font-size:32px;opacity:.2;display:block;margin-bottom:12px"></i>
                <p class="mb-1">Vous n'avez pas encore de filleuls pour le cycle <?= $cycle ?>.</p>
                <p style="font-size:12px">Contactez l'administrateur pour enregistrer votre premier filleul.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Historique des gains -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">
                <i class="fas fa-history text-primary"></i>
                Historique de mes gains
            </span>
            <div class="d-flex gap-3" style="font-size:12px;color:#6b7280">
                <span>En attente : <strong style="color:#d97706"><?= number_format($gAttente, 0, ',', ' ') ?> FC</strong></span>
                <span>Reçu : <strong style="color:#16a34a"><?= number_format($gPayes, 0, ',', ' ') ?> FC</strong></span>
            </div>
        </div>
        <?php if ($pagedG['rows']): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Date de calcul</th>
                            <th>Cycle</th>
                            <th>Taux</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Date de paiement</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pagedG['rows'] as $g): ?>
                        <tr>
                            <td style="font-size:12px;color:#6b7280"><?= fmt_datetime($g['date_calcul']) ?></td>
                            <td><span class="bdg bdg-blue">Cycle <?= $g['cycle'] ?></span></td>
                            <td style="font-size:12px"><?= $g['pourcentage'] ?>%</td>
                            <td class="fw-bold" style="font-size:15px">
                                <?= number_format($g['montant'], 0, ',', ' ') ?> FC
                            </td>
                            <td>
                                <?php
                                $cls = ['paye'=>'bdg-green','valide'=>'bdg-blue','en_attente'=>'bdg-orange','annule'=>'bdg-gray'];
                                $lbl = ['paye'=>'Payé','valide'=>'Validé','en_attente'=>'En attente','annule'=>'Annulé'];
                                ?>
                                <span class="bdg <?= $cls[$g['statut']] ?? 'bdg-gray' ?>">
                                    <?= $lbl[$g['statut']] ?? $g['statut'] ?>
                                </span>
                            </td>
                            <td style="font-size:12px;color:#6b7280">
                                <?php if ($g['date_paiement']): ?>
                                    <i class="fas fa-calendar-check text-success"></i>
                                    <?= fmt_date($g['date_paiement']) ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pagedG['totalPages'] > 1): ?>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted"><?= $pagedG['total'] ?> gains au total</small>
                    <?= pagination_links($pagedG['page'], $pagedG['totalPages'], '?') ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="card-body text-center text-muted py-5">
                <i class="fas fa-hand-holding-dollar" style="font-size:32px;opacity:.2;display:block;margin-bottom:12px"></i>
                <p>Aucun gain enregistré pour le moment.</p>
            </div>
        <?php endif; ?>
    </div>

    <p class="text-center text-muted mt-4 mb-0" style="font-size:11px">
        CAM © <?= date('Y') ?> — Tous droits réservés
    </p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
</body>
</html>
