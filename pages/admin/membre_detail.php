<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_once __DIR__ . '/../../includes/username_generator.php';
require_admin();

$id  = (int)($_GET['id'] ?? 0);
$pdo = db();

$membre = $pdo->prepare("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL");
$membre->execute([$id]);
$m = $membre->fetch();
if (!$m) { flash('error', 'Membre introuvable.'); redirect(APP_URL . '/pages/admin/membres.php'); }

// Traitement suppression membre
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_membre') {
    csrf_verify();
    $username = $m['username'];
    $pdo->prepare("UPDATE users SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
    log_action('delete_member', 'users', $id, json_encode(['username' => $username]));
    flash('success', "Membre « {$m['prenom']} {$m['nom']} » supprimé.");
    redirect(APP_URL . '/pages/admin/membres.php');
}

// Traitement réinitialisation mot de passe
$new_password = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_password') {
    csrf_verify();
    $new_password = generate_random_password(12);
    $hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $pdo->prepare("UPDATE users SET password_hash = ?, temp_password = ?, temp_password_created_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$hash, $new_password, $id]);
    log_action('reset_password', 'users', $id, json_encode(['username' => $m['username']]));
    // Recharger les données du membre
    $membre->execute([$id]);
    $m = $membre->fetch();
}

// Parrain
$parrain = null;
if ($m['parrain_id']) {
    $s = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $s->execute([$m['parrain_id']]);
    $parrain = $s->fetch();
}

// Filleuls directs (cycle actuel)
$filleuls = $pdo->prepare("
    SELECT p.*, u.nom, u.prenom, u.post_nom, u.username, u.email,
           g.montant AS gain_montant, g.statut AS gain_statut
    FROM parrainages p
    JOIN users u ON p.filleul_id = u.id
    LEFT JOIN gains g ON g.parrainage_id = p.id
    WHERE p.parrain_id = ? AND p.cycle = ?
    ORDER BY p.position ASC
");
$filleuls->execute([$id, $m['cycle_actuel']]);
$filleulsList = $filleuls->fetchAll();

// Historique gains
$gains = $pdo->prepare("SELECT * FROM gains WHERE membre_id = ? ORDER BY date_calcul DESC");
$gains->execute([$id]);
$gainsList = $gains->fetchAll();

// Crédits
$credits = $pdo->prepare("SELECT * FROM credits WHERE beneficiaire_id = ? ORDER BY created_at DESC");
$credits->execute([$id]);
$creditsList = $credits->fetchAll();

$nbFilleuls  = nb_filleuls_cycle($id, $m['cycle_actuel']);
$maxFilleuls = config_val('max_filleuls_par_cycle', 15);
$pctCycle    = round(($nbFilleuls / $maxFilleuls) * 100);
$gAttente    = gains_en_attente($id);
$gPayes      = gains_payes($id);

layout_admin_header('Fiche membre', $m['prenom'] . ' ' . $m['nom']);
?>

<div class="d-flex gap-2 mb-3 flex-wrap">
    <a href="<?= APP_URL ?>/pages/admin/membres.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Retour</a>
    <form method="POST" action="<?= APP_URL ?>/pages/admin/membre_action.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="toggle_statut">
        <button class="btn btn-sm btn-outline-<?= $m['statut'] === 'actif' ? 'danger' : 'success' ?>"
                onclick="return confirm('Confirmer le changement de statut ?')">
            <i class="fas fa-<?= $m['statut'] === 'actif' ? 'ban' : 'check' ?>"></i>
            <?= $m['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?>
        </button>
    </form>
    <form method="POST" action="">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_membre">
        <button type="submit" class="btn btn-sm btn-outline-danger"
                onclick="return confirm('⚠️ Êtes-vous certain de vouloir supprimer ce membre ? Cette action est irréversible.')">
            <i class="fas fa-trash"></i> Supprimer
        </button>
    </form>
</div>

<div class="row g-4">
    <!-- Colonne gauche -->
    <div class="col-md-4">
        <!-- Profil -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body text-center py-4">
                <div class="av mx-auto mb-3" style="width:64px;height:64px;font-size:22px;font-weight:700;background:#dbeafe;color:#2563eb">
                    <?= strtoupper(mb_substr($m['prenom'],0,1).mb_substr($m['nom'],0,1)) ?>
                </div>
                <h5 class="fw-bold mb-1"><?= htmlspecialchars($m['prenom'].' '.$m['nom'].' '.$m['post_nom']) ?></h5>
                <div class="mb-2">
                    <span class="uname" style="font-size:13px">@<?= htmlspecialchars($m['username']) ?></span>
                </div>
                <span class="bdg <?= $m['statut']==='actif'?'bdg-green':($m['statut']==='suspendu'?'bdg-red':'bdg-gray') ?>">
                    <?= ucfirst($m['statut']) ?>
                </span>
            </div>
            <div class="card-footer bg-white p-0">
                <table class="table table-sm mb-0">
                    <tr><td class="text-muted ps-3"><i class="fas fa-envelope"></i></td><td><?= htmlspecialchars($m['email']) ?></td></tr>
                    <tr><td class="text-muted ps-3"><i class="fas fa-phone"></i></td><td><?= htmlspecialchars($m['telephone'] ?? '—') ?></td></tr>
                    <tr><td class="text-muted ps-3"><i class="fas fa-location-dot"></i></td><td><?= htmlspecialchars($m['adresse'] ?? '—') ?></td></tr>
                    <tr>
                        <td class="text-muted ps-3"><i class="fas fa-user-tie"></i></td>
                        <td><?= $parrain ? '<a href="?id='.$parrain['id'].'" class="text-decoration-none">'.htmlspecialchars($parrain['prenom'].' '.$parrain['nom']).'</a>' : '—' ?></td>
                    </tr>
                    <tr><td class="text-muted ps-3"><i class="fas fa-calendar"></i></td><td><?= fmt_date($m['created_at']) ?></td></tr>
                </table>
            </div>
        </div>

        <!-- Gains résumé -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Gains</div>
            <div class="card-body">
                <div class="row g-2 text-center">
                    <div class="col-6">
                        <div class="rounded p-3" style="background:#fef3c7">
                            <div style="font-size:10px;color:#d97706;font-weight:700;text-transform:uppercase">En attente</div>
                            <div style="font-size:18px;font-weight:800;color:#d97706"><?= number_format($gAttente,0,',',' ') ?></div>
                            <div style="font-size:10px;color:#d97706">FC</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="rounded p-3" style="background:#dcfce7">
                            <div style="font-size:10px;color:#16a34a;font-weight:700;text-transform:uppercase">Payé</div>
                            <div style="font-size:18px;font-weight:800;color:#16a34a"><?= number_format($gPayes,0,',',' ') ?></div>
                            <div style="font-size:10px;color:#16a34a">FC</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mot de passe -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-lock text-primary"></i> Accès au compte</div>
            <div class="card-body">
                <div class="alert alert-info py-2 mb-3" style="font-size:12px">
                    <i class="fas fa-info-circle"></i> Gérer le mot de passe du membre
                </div>
                
                <!-- Affichage du mot de passe temporaire (nouveau ou existant) -->
                <?php if ($new_password || (isset($m['temp_password']) && $m['temp_password'])): ?>
                    <?php 
                        $display_password = $new_password ?? ($m['temp_password'] ?? '');
                        $created_at = $new_password ? date('Y-m-d H:i') : ($m['temp_password_created_at'] ?? null);
                    ?>
                    <div class="alert alert-success alert-dismissible fade show mb-3">
                        <i class="fas fa-check-circle"></i> Mot de passe disponible
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <div class="bg-light border rounded p-3 mb-3">
                        <div style="font-size:11px;color:#6b7280;font-weight:600;margin-bottom:6px">MOT DE PASSE TEMPORAIRE</div>
                        <div class="input-group mb-2">
                            <input type="password" id="tempPasswordField" class="form-control font-monospace" value="<?= htmlspecialchars($display_password) ?>" readonly style="background:#f8f9fa;letter-spacing:2px;font-weight:600">
                            <button type="button" class="btn btn-outline-secondary" id="togglePasswordBtn" onclick="togglePassword()" title="Afficher/masquer">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" onclick="copyToClipboard(this)" title="Copier">
                                <i class="fas fa-copy"></i> Copier
                            </button>
                        </div>
                        <div class="form-text"><small><i class="fas fa-info-circle"></i> Créé le <?= date('d/m/Y à H:i', strtotime($created_at ?? 'now')) ?></small></div>
                    </div>
                <?php else: ?>
                    <div class="alert alert-secondary py-2 mb-3" style="font-size:12px">
                        <i class="fas fa-info-circle"></i> Aucun mot de passe temporaire actuellement. Cliquez sur le bouton ci-dessous pour en générer un.
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <button type="submit" class="btn btn-primary btn-sm w-100" onclick="return confirm('Générer un nouveau mot de passe pour ce membre ?\n\nLe mot de passe actuel sera remplacé.')">
                        <i class="fas fa-sync-alt"></i> <?= ($m['temp_password'] ? 'Générer un nouveau' : 'Générer un') ?> mot de passe
                    </button>
                </form>
            </div>
        </div>

        <!-- Cycle actuel -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Cycle <?= $m['cycle_actuel'] ?></span>
                <span class="bdg <?= $nbFilleuls >= $maxFilleuls ? 'bdg-green' : 'bdg-blue' ?>"><?= $nbFilleuls ?>/<?= $maxFilleuls ?></span>
            </div>
            <div class="card-body">
                <div class="progress mb-2" style="height:8px">
                    <div class="progress-bar <?= $nbFilleuls >= $maxFilleuls ? 'bg-success' : 'bg-primary' ?>"
                         style="width:<?= $pctCycle ?>%"></div>
                </div>
                <div class="d-flex flex-wrap gap-1 mt-2">
                    <?php for ($i = 1; $i <= $maxFilleuls; $i++): ?>
                        <div style="width:14px;height:14px;border-radius:50%;
                             background:<?= $i <= $nbFilleuls ? ($nbFilleuls >= $maxFilleuls ? '#16a34a' : '#2563eb') : '#e5e7eb' ?>">
                        </div>
                    <?php endfor; ?>
                </div>
                <?php if ($nbFilleuls >= $maxFilleuls): ?>
                    <div class="alert alert-success py-2 mt-3 mb-0" style="font-size:12px">
                        <i class="fas fa-trophy"></i> Cycle <?= $m['cycle_actuel'] ?> complet !
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Colonne droite -->
    <div class="col-md-8">
        <!-- Filleuls -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white d-flex justify-content-between">
                <span class="fw-semibold"><i class="fas fa-users text-primary"></i> Filleuls — Cycle <?= $m['cycle_actuel'] ?></span>
            </div>
            <?php if ($filleulsList): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>#</th><th>Nom</th><th>Username</th><th>Date</th><th>Type</th><th>Gain</th></tr></thead>
                    <tbody>
                    <?php foreach ($filleulsList as $f): ?>
                        <tr>
                            <td><span class="bdg bdg-gray"><?= $f['position'] ?></span></td>
                            <td>
                                <a href="?id=<?= $f['filleul_id'] ?>" class="fw-semibold text-decoration-none">
                                    <?= htmlspecialchars($f['prenom'].' '.$f['nom']) ?>
                                </a>
                            </td>
                            <td><span class="uname">@<?= htmlspecialchars($f['username']) ?></span></td>
                            <td style="font-size:11px;color:#6b7280"><?= fmt_datetime($f['date_parrainage']) ?></td>
                            <td>
                                <span class="bdg <?= $f['type']==='avec_gain'?'bdg-green':'bdg-gray' ?>">
                                    <?= $f['type']==='avec_gain' ? 'Avec gain' : 'Sans gain' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($f['gain_montant']): ?>
                                    <span class="bdg <?= $f['gain_statut']==='paye'?'bdg-green':'bdg-orange' ?>">
                                        <?= number_format($f['gain_montant'],0,',',' ') ?> FC
                                    </span>
                                <?php else: echo '—'; endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="card-body text-center text-muted py-4">Aucun filleul pour ce cycle.</div>
            <?php endif; ?>
        </div>

        <!-- Historique gains -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-history text-primary"></i> Historique des gains</div>
            <?php if ($gainsList): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Date</th><th>Cycle</th><th>Montant</th><th>Statut</th><th>Payé le</th></tr></thead>
                    <tbody>
                    <?php foreach ($gainsList as $g): ?>
                        <tr>
                            <td style="font-size:12px;color:#6b7280"><?= fmt_datetime($g['date_calcul']) ?></td>
                            <td><span class="bdg bdg-blue">C<?= $g['cycle'] ?></span></td>
                            <td class="fw-bold"><?= number_format($g['montant'],0,',',' ') ?> FC</td>
                            <td>
                                <?php $cls = ['paye'=>'bdg-green','valide'=>'bdg-blue','en_attente'=>'bdg-orange','annule'=>'bdg-gray'];
                                      $lbl = ['paye'=>'Payé','valide'=>'Validé','en_attente'=>'En attente','annule'=>'Annulé']; ?>
                                <span class="bdg <?= $cls[$g['statut']]??'bdg-gray' ?>"><?= $lbl[$g['statut']]??$g['statut'] ?></span>
                            </td>
                            <td style="font-size:12px;color:#6b7280"><?= fmt_date($g['date_paiement']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="card-body text-center text-muted py-4">Aucun gain enregistré.</div>
            <?php endif; ?>
        </div>

        <!-- Crédits -->
        <?php if ($creditsList): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold"><i class="fas fa-credit-card text-primary"></i> Crédits</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Référence</th><th>Principal</th><th>Total dû</th><th>Remboursé</th><th>Statut</th></tr></thead>
                    <tbody>
                    <?php foreach ($creditsList as $c):
                        $pct = $c['montant_total_du'] > 0 ? round(($c['montant_rembourse']/$c['montant_total_du'])*100) : 0;
                    ?>
                        <tr>
                            <td><a href="<?= APP_URL ?>/pages/admin/credits.php?action=detail&id=<?= $c['id'] ?>" class="text-primary"><?= htmlspecialchars($c['reference']) ?></a></td>
                            <td><?= number_format($c['montant_principal'],0,',',' ') ?> FC</td>
                            <td><?= number_format($c['montant_total_du'],0,',',' ') ?> FC</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height:5px;min-width:60px">
                                        <div class="progress-bar bg-primary" style="width:<?= $pct ?>%"></div>
                                    </div>
                                    <span style="font-size:11px"><?= $pct ?>%</span>
                                </div>
                            </td>
                            <td><span class="bdg <?= $c['statut']==='actif'?'bdg-blue':($c['statut']==='rembourse'?'bdg-green':'bdg-red') ?>"><?= ucfirst($c['statut']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Fonction pour afficher/masquer le mot de passe temporaire
function togglePassword() {
    const field = document.getElementById('tempPasswordField');
    const btn = document.getElementById('togglePasswordBtn');
    if (field.type === 'password') {
        field.type = 'text';
        btn.innerHTML = '<i class="fas fa-eye-slash"></i>';
    } else {
        field.type = 'password';
        btn.innerHTML = '<i class="fas fa-eye"></i>';
    }
}

// Fonction pour copier dans le presse-papiers
function copyToClipboard(btn) {
    const field = document.getElementById('tempPasswordField');
    const original_type = field.type;
    field.type = 'text';
    field.select();
    document.execCommand('copy');
    field.type = original_type;
    
    const original_html = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-check"></i> Copié !';
    setTimeout(function() {
        btn.innerHTML = original_html;
    }, 2000);
}
</script>

<?php layout_admin_footer(); ?>
