<?php
require_once __DIR__ . '/config/config.php';

// Générer le token CSRF dès le début
$csrf_token = csrf_token();

// Si déjà connecté, rediriger
if (is_logged_in()) {
    $u = current_user();
    if ($u && $u['role'] === 'admin') redirect(APP_URL . '/pages/admin/dashboard.php');
    else redirect(APP_URL . '/pages/membre/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify(false)) {
        $error = 'Erreur de sécurité (CSRF). Rechargez la page et réessayez.';
    } else {
        $login    = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($login && $password) {
            // Connexion par email OU par username
            $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
            $stmt  = db()->prepare("SELECT * FROM users WHERE {$field} = ? AND deleted_at IS NULL LIMIT 1");
            $stmt->execute([$login]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                if ($user['statut'] === 'suspendu') {
                    $error = 'Votre compte est suspendu. Contactez l\'administrateur.';
                } else {
                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    log_action('connexion', 'users', $user['id']);

                    if ($user['role'] === 'admin') redirect(APP_URL . '/pages/admin/dashboard.php');
                    else redirect(APP_URL . '/pages/membre/dashboard.php');
                }
            } else {
                $error = 'Identifiant ou mot de passe incorrect.';
            }
        } else {
            $error = 'Veuillez remplir tous les champs.';
        }
    }
}

//j5#v#n9ZXHsb @sanacy.mathe
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CAM — Connexion</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #1a2236 0%, #2563eb 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .login-card { background: #fff; border-radius: 16px; padding: 40px 36px; width: 100%; max-width: 420px; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
        .brand { font-size: 32px; font-weight: 900; color: #1a2236; letter-spacing: 2px; }
        .brand-sub { font-size: 13px; color: #6b7280; margin-bottom: 28px; }
        .form-label { font-size: 13px; font-weight: 500; color: #374151; }
        .form-control { font-size: 13px; border-color: #d1d5db; border-radius: 8px; }
        .form-control:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.1); }
        .btn-login { background: #1a2236; color: #fff; border: none; border-radius: 8px; padding: 11px; font-size: 14px; font-weight: 600; width: 100%; transition: background .2s; }
        .btn-login:hover { background: #2563eb; }
        .hint { font-size: 11px; color: #9ca3af; margin-top: 4px; }
    </style>
</head>
<body>
<div class="login-card">
    <div class="text-center">
        <div class="brand">CAM</div>
        <div class="brand-sub">Système de gestion d'entreprise</div>
    </div>

    <h5 class="fw-semibold mb-1" style="color:#111827">Connexion</h5>
    <p class="text-muted mb-4" style="font-size:13px">Entrez vos identifiants pour accéder au système</p>

    <?php if ($error): ?>
        <div class="alert alert-danger py-2" style="font-size:13px">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label">Email ou nom d'utilisateur</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-user text-muted"></i></span>
                <input type="text" name="login" class="form-control"
                       placeholder="ex: jean.dupont ou admin@cam.com"
                       value="<?= htmlspecialchars($_POST['login'] ?? '') ?>"
                       required autofocus>
            </div>
            <div class="hint"><i class="fas fa-info-circle"></i> Connectez-vous avec votre email ou votre username</div>
        </div>
        <div class="mb-3">
            <label class="form-label">Mot de passe</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-lock text-muted"></i></span>
                <input type="password" name="password" class="form-control" placeholder="••••••••" required>
            </div>
        </div>
        <div class="mb-4 d-flex align-items-center gap-2">
            <input type="checkbox" name="remember" id="remember" class="form-check-input" style="margin:0">
            <label for="remember" class="form-check-label" style="font-size:13px;cursor:pointer">Se souvenir de moi</label>
        </div>
        <button type="submit" class="btn-login">
            <i class="fas fa-sign-in-alt"></i> Se connecter
        </button>
    </form>

    <p class="text-center text-muted mt-4 mb-0" style="font-size:11px">
        CAM © <?= date('Y') ?> — Tous droits réservés
    </p>
</div>
</body>
</html>
