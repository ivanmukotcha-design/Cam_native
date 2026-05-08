<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/layout_admin.php';
require_once __DIR__ . '/../../includes/username_generator.php';
require_once __DIR__ . '/../../includes/parrainage_service.php';
require_admin();

$pdo    = db();
$action = $_GET['action'] ?? 'liste';

// ── API AJAX : prévisualisation username ──────────────────────────
if ($action === 'preview_username' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    api_preview_username();
}

// ── API AJAX : génération mot de passe ────────────────────────────
if ($action === 'generate_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    csrf_verify();
    $password = generate_random_password(12);
    echo json_encode(['password' => $password]);
    exit;
}

// ── Traitement formulaire création ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'nouveau') {
    csrf_verify();
    $data = [
        'nom'             => trim($_POST['nom'] ?? ''),
        'post_nom'        => trim($_POST['post_nom'] ?? ''),
        'prenom'          => trim($_POST['prenom'] ?? ''),
        'email'           => trim($_POST['email'] ?? ''),
        'telephone'       => trim($_POST['telephone'] ?? ''),
        'adresse'         => trim($_POST['adresse'] ?? ''),
        'password'        => trim($_POST['password'] ?? ''),  // FIX: trim() en plus pour sécurité
        'parrain_id'      => !empty($_POST['parrain_id']) ? (int)$_POST['parrain_id'] : null,
        'type_parrainage' => $_POST['type_parrainage'] ?? 'avec_gain',
    ];

    // 🔐 SÉCURITÉ: Le mot de passe est généré côté serveur au chargement du formulaire
    // Le trim() ci-dessus garantit qu'aucun espace n'interfère
    // Si vide (fallback de sécurité), en générer un nouveau
    if (empty($data['password'])) {
        error_log("⚠️ Mot de passe vide reçu pour création membre. Génération d'un nouveau.");
        $data['password'] = generate_random_password(12);
    }

    // Validations simples
    $errors = [];
    if (!$data['nom'])      $errors[] = 'Le nom est obligatoire.';
    if (!$data['post_nom']) $errors[] = 'Le post-nom est obligatoire.';
    if (!$data['prenom'])   $errors[] = 'Le prénom est obligatoire.';
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email invalide.';
    if (strlen($data['password']) < 8) {
        $errors[] = 'Le mot de passe doit contenir au moins 8 caractères. (Reçu: ' . strlen($data['password']) . ')';
    }

    if (empty($errors)) {
        $password_display = $data['password']; // ← Le mot de passe réellement sauvegardé
        $result = enregistrer_membre($data);
        if ($result['success']) {
            // ✅ Afficher le mot de passe qui a été sauvegardé en base de données
            $message = "Membre « {$data['prenom']} {$data['nom']} » créé avec succès.\n";
            $message .= "Username : <strong>@{$result['username']}</strong>\n";
            $message .= "Mot de passe : <code style='font-family:monospace'>{$password_display}</code>";
            flash('success', $message);
            redirect(APP_URL . '/pages/admin/membre_detail.php?id=' . $result['membre_id']);
        } else {
            $errors[] = $result['message'];
        }
    }
}

// ── Traitement suppression membre ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_membre') {
    csrf_verify();
    $delete_id = (int)($_POST['id'] ?? 0);
    if ($delete_id > 0) {
        $stmt = $pdo->prepare("SELECT username, prenom, nom FROM users WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$delete_id]);
        $deleted = $stmt->fetch();
        if ($deleted) {
            $pdo->prepare("UPDATE users SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$delete_id]);
            log_action('delete_member', 'users', $delete_id, json_encode(['username' => $deleted['username']]));
            flash('success', "Membre « {$deleted['prenom']} {$deleted['nom']} » supprimé.");
        }
    }
    redirect(APP_URL . '/pages/admin/membres.php');
}

// ── Génération du mot de passe INITIAL (côté serveur) ─────────────
// FIX: Générer le mot de passe côté serveur au lieu du JavaScript
// pour éviter les problèmes de synchronisation AJAX
$initial_password = generate_random_password(12);

// ── Données pour la liste ─────────────────────────────────────────
$search  = trim($_GET['search'] ?? '');
$statut  = $_GET['statut'] ?? '';
$page    = max(1, (int)($_GET['page'] ?? 1));

$where  = "WHERE u.role='membre' AND u.deleted_at IS NULL";
$params = [];
if ($search) {
    $where   .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.post_nom LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
    $s = "%{$search}%";
    $params = [$s,$s,$s,$s,$s];
}
if ($statut) { $where .= " AND u.statut = ?"; $params[] = $statut; }

$sql = "SELECT u.*, p.prenom AS p_prenom, p.nom AS p_nom FROM users u LEFT JOIN users p ON u.parrain_id=p.id {$where} ORDER BY u.created_at DESC";
$paged = paginate($sql, $params, $page, 20);
$parrains = $pdo->query("SELECT id, nom, prenom, post_nom, username, cycle_actuel FROM users WHERE role='membre' AND statut='actif' AND deleted_at IS NULL ORDER BY nom")->fetchAll();
$cotisation  = config_val('cotisation_fixe', 5000);
$pourcentage = config_val('pourcentage_gain_parrain', 20);

layout_admin_header('Membres', $action === 'nouveau' ? 'Nouveau membre' : 'Gestion des membres');
?>

<?php if ($action === 'nouveau'): ?>
<!-- ========== FORMULAIRE CRÉATION ========== -->
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="<?= APP_URL ?>/pages/admin/membres.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> Retour
    </a>
    <h5 class="mb-0 fw-semibold">Enregistrer un nouveau membre</h5>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:720px">
  <div class="card-body">
    <form method="POST" action="?action=nouveau" id="form-membre">
        <?= csrf_field() ?>

        <!-- Identité -->
        <div class="border-bottom pb-3 mb-3">
            <h6 class="text-primary fw-semibold"><i class="fas fa-id-card"></i> Identité</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-medium">Nom <span class="text-danger">*</span></label>
                    <input type="text" name="nom" id="f-nom" class="form-control" value="<?= htmlspecialchars($_POST['nom']??'') ?>" placeholder="Ex: MBUYAMBA" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-medium">Post-nom <span class="text-danger">*</span></label>
                    <input type="text" name="post_nom" id="f-postnom" class="form-control" value="<?= htmlspecialchars($_POST['post_nom']??'') ?>" placeholder="Ex: KAPANGA" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-medium">Prénom <span class="text-danger">*</span></label>
                    <input type="text" name="prenom" id="f-prenom" class="form-control" value="<?= htmlspecialchars($_POST['prenom']??'') ?>" placeholder="Ex: Jean-Pierre" required>
                </div>
            </div>

            <!-- Prévisualisation username -->
            <div class="mt-3">
                <label class="form-label fw-medium"><i class="fas fa-at text-primary"></i> Username généré automatiquement</label>
                <div id="username-box" style="display:none; background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:10px 14px; display:flex; align-items:center; gap:12px;">
                    <i class="fas fa-at text-primary"></i>
                    <div>
                        <div style="font-size:11px;color:#1d4ed8;font-weight:600;">USERNAME GÉNÉRÉ</div>
                        <div id="username-val" style="font-family:monospace; font-size:16px; font-weight:700; color:#1e40af; letter-spacing:.5px;">—</div>
                    </div>
                    <i id="username-icon" class="fas fa-circle-check ms-auto" style="color:#16a34a; display:none"></i>
                    <div id="username-spinner" class="spinner-border spinner-border-sm text-primary ms-auto" style="display:none"></div>
                </div>
                <div id="username-hint" class="form-text"><i class="fas fa-info-circle"></i> Remplissez le nom, post-nom et prénom pour voir le username généré.</div>
            </div>
        </div>

        <!-- Contact -->
        <div class="border-bottom pb-3 mb-3">
            <h6 class="text-primary fw-semibold"><i class="fas fa-phone"></i> Coordonnées</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-medium">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($_POST['email']??'') ?>" placeholder="email@exemple.com" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-medium">Téléphone</label>
                    <input type="text" name="telephone" class="form-control" value="<?= htmlspecialchars($_POST['telephone']??'') ?>" placeholder="+243…">
                </div>
            </div>
            <div class="mt-3">
                <label class="form-label fw-medium">Adresse</label>
                <input type="text" name="adresse" class="form-control" value="<?= htmlspecialchars($_POST['adresse']??'') ?>" placeholder="Quartier, commune, ville">
            </div>
        </div>

        <!-- Parrainage -->
        <div class="border-bottom pb-3 mb-3">
            <h6 class="text-primary fw-semibold"><i class="fas fa-sitemap"></i> Parrainage</h6>
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    <label class="form-label fw-medium">Parrain (optionnel)</label>
                    <select name="parrain_id" id="parrain-sel" class="form-select" onchange="toggleType()">
                        <option value="">— Aucun parrain —</option>
                        <?php foreach ($parrains as $p): ?>
                            <option value="<?= $p['id'] ?>"
                                    data-cycle="<?= $p['cycle_actuel'] ?>"
                                    data-filleuls="<?= nb_filleuls_cycle($p['id'], $p['cycle_actuel']) ?>"
                                    <?= ($_POST['parrain_id']??'')==$p['id']?'selected':'' ?>>
                                <?= htmlspecialchars($p['prenom'].' '.$p['nom'].' '.$p['post_nom']) ?> — @<?= htmlspecialchars($p['username']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="parrain-info" class="form-text" style="display:none"></div>
                </div>
                <div class="col-md-6" id="type-wrap" style="display:none">
                    <label class="form-label fw-medium">Type de parrainage <span class="text-danger">*</span></label>
                    <div class="d-flex flex-column gap-2">
                        <label class="d-flex align-items-start gap-2 border rounded p-2 cursor-pointer" id="lbl-avec" style="cursor:pointer">
                            <input type="radio" name="type_parrainage" value="avec_gain" checked class="mt-1">
                            <div>
                                <div class="fw-semibold" style="font-size:13px">Avec gain</div>
                                <div class="text-muted" style="font-size:11px">Parrain reçoit <?= $pourcentage ?>% = <?= number_format($cotisation*$pourcentage/100,0,',',' ') ?> FC</div>
                            </div>
                        </label>
                        <label class="d-flex align-items-start gap-2 border rounded p-2" style="cursor:pointer" id="lbl-sans">
                            <input type="radio" name="type_parrainage" value="sans_gain" class="mt-1">
                            <div>
                                <div class="fw-semibold" style="font-size:13px">Sans gain (aide)</div>
                                <div class="text-muted" style="font-size:11px">Le parrain aide sans recevoir de gain</div>
                            </div>
                        </label>
                    </div>
                </div>
            </div>
            <div class="mt-3 p-3 rounded" style="background:#eff6ff;border:1px solid #bfdbfe">
                <div class="row text-center">
                    <div class="col">
                        <div style="font-size:11px;color:#1d4ed8;font-weight:600">COTISATION</div>
                        <div style="font-size:20px;font-weight:700;color:#1e40af"><?= number_format($cotisation,0,',',' ') ?> FC</div>
                    </div>
                    <div class="col border-start">
                        <div style="font-size:11px;color:#1d4ed8;font-weight:600">GAIN PARRAIN</div>
                        <div style="font-size:20px;font-weight:700;color:#1e40af"><?= number_format($cotisation*$pourcentage/100,0,',',' ') ?> FC</div>
                        <div style="font-size:11px;color:#3b82f6"><?= $pourcentage ?>% de la cotisation</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mot de passe -->
        <div class="mb-4">
            <h6 class="text-primary fw-semibold"><i class="fas fa-lock"></i> Accès au compte</h6>
            <div class="alert alert-info" role="alert">
                <i class="fas fa-info-circle"></i> <strong>Mot de passe généré automatiquement.</strong><br>
                Le mot de passe est affiché ci-dessous. Vous pouvez le copier ou générer un nouveau.
            </div>
            
            <div class="input-group mb-2">
                <input type="text" name="password" class="form-control font-monospace" id="generated-password" style="letter-spacing:2px; font-weight:600; font-size:14px;" value="<?= htmlspecialchars($initial_password) ?>" readonly>
                <button type="button" class="btn btn-outline-secondary" onclick="copyToClipboard()">
                    <i class="fas fa-copy"></i> Copier
                </button>
                <button type="button" class="btn btn-outline-primary" onclick="regeneratePassword()">
                    <i class="fas fa-sync-alt"></i> Régénérer
                </button>
            </div>
            <div class="form-text"><i class="fas fa-info-circle"></i> Le mot de passe est généré automatiquement (12 caractères, sécurisé).</div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary"><i class="fas fa-user-plus"></i> Enregistrer le membre</button>
            <a href="<?= APP_URL ?>/pages/admin/membres.php" class="btn btn-outline-secondary">Annuler</a>
        </div>
    </form>
  </div>
</div>

<script>
// ─── Génération du mot de passe ───────────────────────────────────

/**
 * Fonction PHP côté serveur pour générer le mot de passe (via AJAX)
 * Retourne un mot de passe aléatoire de 12 caractères
 */
async function generatePassword() {
    try {
        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        const response = await fetch('<?= APP_URL ?>/pages/admin/membres.php?action=generate_password', {
            method: 'POST',
            body: fd
        });
        
        if (!response.ok) {
            console.error('Erreur HTTP:', response.status, response.statusText);
            return '';
        }
        
        const data = await response.json();
        console.log('Password généré:', data.password ? '✅ OK' : '❌ FAIL');
        return data.password || '';
    } catch (e) {
        console.error('Erreur génération mot de passe:', e);
        return '';
    }
}

async function regeneratePassword() {
    const pwd = await generatePassword();
    if (pwd) {
        document.getElementById('generated-password').value = pwd;
    }
}

function copyToClipboard() {
    const pwd = document.getElementById('generated-password');
    if (pwd.value) {
        navigator.clipboard.writeText(pwd.value).then(() => {
            const btn = event.target.closest('button');
            const originalHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check"></i> Copié!';
            setTimeout(() => {
                btn.innerHTML = originalHtml;
            }, 2000);
        });
    }
}

const previewUrl  = '<?= APP_URL ?>/pages/admin/membres.php?action=preview_username';
const csrfToken   = document.querySelector('meta[name="csrf-token"]').content;
let debounce;

// FIX: Le mot de passe est maintenant généré côté serveur (PHP)
// Ne plus faire de requête AJAX au chargement - évite les race conditions
// Le champ est déjà pré-rempli avec <?= htmlspecialchars($initial_password) ?>
// Le bouton "Régénérer" permettra de générer un nouveau si nécessaire

document.getElementById('f-nom').addEventListener('input', triggerPreview);
document.getElementById('f-postnom').addEventListener('input', triggerPreview);
document.getElementById('f-prenom').addEventListener('input', triggerPreview);

// Init au chargement (si valeurs déjà présentes)
triggerPreview();

function triggerPreview() {
    const nom = document.getElementById('f-nom').value.trim();
    const post = document.getElementById('f-postnom').value.trim();
    const pre  = document.getElementById('f-prenom').value.trim();

    const box   = document.getElementById('username-box');
    const hint  = document.getElementById('username-hint');

    if (!nom || !post || !pre) {
        box.style.display = 'none';
        hint.style.display = 'block';
        return;
    }

    box.style.display = 'flex';
    hint.style.display = 'none';
    document.getElementById('username-spinner').style.display = 'inline-block';
    document.getElementById('username-icon').style.display = 'none';
    document.getElementById('username-val').textContent = '…';

    clearTimeout(debounce);
    debounce = setTimeout(async () => {
        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('nom', nom);
        fd.append('post_nom', post);
        fd.append('prenom', pre);

        try {
            const res  = await fetch(previewUrl, { method: 'POST', body: fd });
            const data = await res.json();
            document.getElementById('username-val').textContent = data.username || '—';
            document.getElementById('username-spinner').style.display = 'none';
            const ico = document.getElementById('username-icon');
            ico.style.display = 'inline-block';
            ico.className = data.disponible
                ? 'fas fa-circle-check ms-auto text-success'
                : 'fas fa-circle-xmark ms-auto text-danger';
            box.style.background = data.disponible ? '#eff6ff' : '#fef2f2';
            box.style.borderColor = data.disponible ? '#bfdbfe' : '#fecaca';
        } catch(e) {
            document.getElementById('username-spinner').style.display = 'none';
            document.getElementById('username-val').textContent = 'Erreur';
        }
    }, 400);
}

function toggleType() {
    const sel  = document.getElementById('parrain-sel');
    const wrap = document.getElementById('type-wrap');
    const info = document.getElementById('parrain-info');
    if (sel.value) {
        wrap.style.display = 'block';
        const opt = sel.selectedOptions[0];
        const restant = 15 - parseInt(opt.dataset.filleuls||0);
        info.style.display = 'block';
        info.innerHTML = '<i class="fas fa-info-circle"></i> Cycle <strong>' + opt.dataset.cycle + '</strong> — ' + opt.dataset.filleuls + '/15 filleuls. Places : <strong>' + restant + '</strong>';
    } else {
        wrap.style.display = 'none';
        info.style.display = 'none';
    }
}
if (document.getElementById('parrain-sel').value) toggleType();
</script>

<?php else: ?>
<!-- ========== LISTE DES MEMBRES ========== -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0"><?= $paged['total'] ?> membre(s)</p>
    <a href="?action=nouveau" class="btn btn-primary"><i class="fas fa-user-plus"></i> Nouveau membre</a>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex gap-2 flex-wrap">
        <input type="text" name="search" class="form-control form-control-sm" style="max-width:220px" placeholder="Nom, username, email…" value="<?= htmlspecialchars($search) ?>">
        <select name="statut" class="form-select form-select-sm" style="max-width:160px">
            <option value="">Tous statuts</option>
            <option value="actif"    <?= $statut==='actif'?'selected':'' ?>>Actif</option>
            <option value="inactif"  <?= $statut==='inactif'?'selected':'' ?>>Inactif</option>
            <option value="suspendu" <?= $statut==='suspendu'?'selected':'' ?>>Suspendu</option>
        </select>
        <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-search"></i> Filtrer</button>
        <?php if ($search || $statut): ?>
            <a href="?" class="btn btn-sm btn-outline-secondary">Réinitialiser</a>
        <?php endif; ?>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead>
            <tr><th>Nom complet</th><th>Username</th><th>Email</th><th>Parrain</th><th>Cycle</th><th>Filleuls</th><th>Gains att.</th><th>Statut</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($paged['rows'] as $m):
            $nbF = nb_filleuls_cycle($m['id'], $m['cycle_actuel']);
            $gAtt = gains_en_attente($m['id']);
        ?>
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <div class="av" style="width:30px;height:30px;font-size:11px"><?= strtoupper(mb_substr($m['prenom'],0,1).mb_substr($m['nom'],0,1)) ?></div>
                        <div>
                            <div class="fw-semibold"><?= htmlspecialchars($m['prenom'].' '.$m['nom'].' '.$m['post_nom']) ?></div>
                            <div class="text-muted" style="font-size:11px"><?= htmlspecialchars($m['telephone']??'') ?></div>
                        </div>
                    </div>
                </td>
                <td><span class="uname">@<?= htmlspecialchars($m['username']) ?></span></td>
                <td style="font-size:12px;color:#6b7280"><?= htmlspecialchars($m['email']) ?></td>
                <td style="font-size:12px"><?= $m['p_prenom'] ? htmlspecialchars($m['p_prenom'].' '.$m['p_nom']) : '—' ?></td>
                <td><span class="bdg bdg-blue">C<?= $m['cycle_actuel'] ?></span></td>
                <td><?= $nbF ?> / 15</td>
                <td><?= number_format($gAtt,0,',',' ') ?> F</td>
                <td><span class="bdg <?= $m['statut']==='actif'?'bdg-green':($m['statut']==='suspendu'?'bdg-red':'bdg-gray') ?>"><?= ucfirst($m['statut']) ?></span></td>
                <td>
                    <div class="d-flex gap-1">
                        <a href="<?= APP_URL ?>/pages/admin/membre_detail.php?id=<?= $m['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-eye"></i></a>
                        <form method="POST" action="<?= APP_URL ?>/pages/admin/membres.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
                            <input type="hidden" name="action" value="toggle_statut">
                            <button class="btn btn-sm btn-outline-<?= $m['statut']==='actif'?'danger':'success' ?>"
                                    onclick="return confirm('Changer le statut ?')">
                                <i class="fas fa-<?= $m['statut']==='actif'?'ban':'check' ?>"></i>
                            </button>
                        </form>
                        <form method="POST" action="<?= APP_URL ?>/pages/admin/membres.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
                            <input type="hidden" name="action" value="delete_membre">
                            <button class="btn btn-sm btn-outline-danger"
                                    onclick="return confirm('⚠️ Supprimer ce membre ? Cette action est irréversible.')">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($paged['rows'])): ?>
            <tr><td colspan="9" class="text-center text-muted py-4">Aucun membre trouvé.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
  </div>
  <?php if ($paged['totalPages'] > 1): ?>
  <div class="card-footer d-flex justify-content-between align-items-center">
      <small class="text-muted"><?= $paged['total'] ?> membres — page <?= $paged['page'] ?>/<?= $paged['totalPages'] ?></small>
      <?= pagination_links($paged['page'], $paged['totalPages'], '?' . http_build_query(array_filter(['search'=>$search,'statut'=>$statut]))) ?>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php layout_admin_footer(); ?>
