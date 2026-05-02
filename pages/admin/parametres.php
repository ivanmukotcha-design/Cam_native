<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_admin();

// Traitement des mises à jour
$errors = [];
$success_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    
    // Cotisation fixe
    if (isset($_POST['cotisation_fixe'])) {
        $val = trim($_POST['cotisation_fixe'] ?? '');
        if ($val === '' || !is_numeric($val) || (float)$val <= 0) {
            $errors[] = 'La cotisation doit être un montant positif.';
        } else {
            config_set('cotisation_fixe', (float)$val, 'decimal', 'Montant fixe de la cotisation à l\'adhésion (en FC)');
            log_action('update_config', 'configurations', null, json_encode(['cle' => 'cotisation_fixe', 'valeur' => $val]));
        }
    }
    
    // Pourcentage gain parrain
    if (isset($_POST['pourcentage_gain_parrain'])) {
        $val = trim($_POST['pourcentage_gain_parrain'] ?? '');
        if ($val === '' || !is_numeric($val) || (float)$val < 0 || (float)$val > 100) {
            $errors[] = 'Le pourcentage de gain doit être entre 0 et 100.';
        } else {
            config_set('pourcentage_gain_parrain', (float)$val, 'decimal', 'Pourcentage de gain pour le parrain (en %)');
            log_action('update_config', 'configurations', null, json_encode(['cle' => 'pourcentage_gain_parrain', 'valeur' => $val]));
        }
    }
    
    // Max filleuls par cycle
    if (isset($_POST['max_filleuls_par_cycle'])) {
        $val = trim($_POST['max_filleuls_par_cycle'] ?? '');
        if ($val === '' || !ctype_digit($val) || (int)$val <= 0) {
            $errors[] = 'Le nombre maximum de filleuls doit être un nombre entier positif.';
        } else {
            config_set('max_filleuls_par_cycle', (int)$val, 'integer', 'Nombre maximum de filleuls par cycle (limite de 15 généralement)');
            log_action('update_config', 'configurations', null, json_encode(['cle' => 'max_filleuls_par_cycle', 'valeur' => $val]));
        }
    }
    
    if (empty($errors)) {
        $success_msg = '✓ Paramètres mises à jour avec succès.';
        config_clear_cache(); // Forcer le rechargement
    }
}

// Récupérer les valeurs actuelles
$cotisation = config_val('cotisation_fixe', 5000);
$pourcentage = config_val('pourcentage_gain_parrain', 20);
$max_filleuls = config_val('max_filleuls_par_cycle', 15);

layout_admin_header('Paramètres', 'Configuration des gains et parrainage');
?>

<div class="row">
    <div class="col-lg-8 col-xl-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom">
                <h5 class="mb-0 fw-semibold">
                    <i class="fas fa-cog text-primary"></i> Paramètres globaux
                </h5>
                <small class="text-muted">Configurations pour gains, cotisation et cycles</small>
            </div>
            <div class="card-body">

                <?php if ($success_msg): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_msg) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle"></i> <strong>Erreurs :</strong>
                        <ul class="mb-0 mt-2 ps-3">
                            <?php foreach ($errors as $e): ?>
                                <li><?= htmlspecialchars($e) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <?= csrf_field() ?>

                    <!-- Cotisation fixe -->
                    <div class="mb-4 pb-4 border-bottom">
                        <label class="form-label fw-semibold" for="cotisation">
                            <i class="fas fa-money-bill-wave text-success"></i> Cotisation fixe
                        </label>
                        <div class="input-group">
                            <input 
                                type="number" 
                                id="cotisation" 
                                name="cotisation_fixe" 
                                class="form-control" 
                                value="<?= htmlspecialchars($cotisation) ?>"
                                step="100"
                                min="0"
                                required
                            >
                            <span class="input-group-text">FC</span>
                        </div>
                        <small class="form-text text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i> 
                            Montant que chaque nouveau membre doit payer à son adhésion.
                        </small>
                        <div class="mt-3 p-3 rounded" style="background:#f0f9ff; border-left:3px solid #3b82f6">
                            <div style="font-size:11px; color:#1d4ed8; font-weight:600">GAIN PARRAIN</div>
                            <div style="font-size:18px; font-weight:700; color:#1e40af">
                                <?= number_format($cotisation * $pourcentage / 100, 0, ',', ' ') ?> FC
                            </div>
                            <div style="font-size:12px; color:#3b82f6">
                                = <?= number_format($pourcentage, 1, ',', ' ') ?>% de <?= number_format($cotisation, 0, ',', ' ') ?> FC
                            </div>
                        </div>
                    </div>

                    <!-- Pourcentage gain parrain -->
                    <div class="mb-4 pb-4 border-bottom">
                        <label class="form-label fw-semibold" for="pourcentage">
                            <i class="fas fa-percent text-info"></i> Pourcentage de gain pour le parrain
                        </label>
                        <div class="input-group">
                            <input 
                                type="number" 
                                id="pourcentage" 
                                name="pourcentage_gain_parrain" 
                                class="form-control" 
                                value="<?= htmlspecialchars($pourcentage) ?>"
                                step="0.5"
                                min="0"
                                max="100"
                                required
                            >
                            <span class="input-group-text">%</span>
                        </div>
                        <small class="form-text text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i> 
                            Pourcentage que le parrain reçoit de la cotisation du filleul.
                        </small>
                        <div class="mt-3 p-3 rounded" style="background:#f0fdf4; border-left:3px solid #22c55e">
                            <div style="font-size:11px; color:#166534; font-weight:600">EXEMPLE DE GAIN</div>
                            <div style="font-size:18px; font-weight:700; color:#15803d">
                                <?= number_format($cotisation * $pourcentage / 100, 0, ',', ' ') ?> FC
                            </div>
                            <div style="font-size:12px; color:#4ade80">
                                = <?= number_format($pourcentage, 1, ',', ' ') ?>% de <?= number_format($cotisation, 0, ',', ' ') ?> FC
                            </div>
                        </div>
                    </div>

                    <!-- Max filleuls par cycle -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="max_filleuls">
                            <i class="fas fa-people-group text-warning"></i> Nombre max de filleuls par cycle
                        </label>
                        <input 
                            type="number" 
                            id="max_filleuls" 
                            name="max_filleuls_par_cycle" 
                            class="form-control" 
                            value="<?= htmlspecialchars($max_filleuls) ?>"
                            step="1"
                            min="1"
                            required
                        >
                        <small class="form-text text-muted d-block mt-2">
                            <i class="fas fa-info-circle"></i> 
                            Une fois ce nombre atteint, le parrain passe au cycle suivant. Défaut : 15.
                        </small>
                    </div>

                    <div class="d-flex gap-2 pt-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Enregistrer les modifications
                        </button>
                        <a href="<?= APP_URL ?>/pages/admin/dashboard.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Retour
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Informations côté droit -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white border-bottom">
                <h6 class="mb-0 fw-semibold">
                    <i class="fas fa-lightbulb text-warning"></i> Conseils
                </h6>
            </div>
            <div class="card-body" style="font-size:13px">
                <div class="mb-3">
                    <strong>Cotisation</strong><br>
                    Montant que chaque nouveau membre paie pour adhérer. C'est sur ce montant que se calcule le gain du parrain.
                </div>
                <div class="mb-3">
                    <strong>Gain parrain</strong><br>
                    Pourcentage de la cotisation que le parrain reçoit. Par exemple, si c'est 20%, et la cotisation 5000 FC, le parrain reçoit 1000 FC.
                </div>
                <div>
                    <strong>Cycles</strong><br>
                    Un cycle se termine quand un parrain atteint le nombre max de filleuls. Il passe au cycle suivant.
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom">
                <h6 class="mb-0 fw-semibold">
                    <i class="fas fa-history text-secondary"></i> Historique
                </h6>
            </div>
            <div class="card-body" style="font-size:12px">
                <p class="text-muted mb-0">
                    Toutes les modifications de paramètres sont enregistrées dans l'historique des actions.
                </p>
            </div>
        </div>
    </div>
</div>

<?php layout_admin_footer(); ?>
