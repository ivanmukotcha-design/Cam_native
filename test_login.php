<?php
require_once __DIR__ . '/config/config.php';

echo "=== TEST CONNEXION IVAN.MUKOTCHA ===\n\n";

// Détruire la session existante
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
    session_start();
}

$pdo = db();

// Récupérer ivan
$stmt = $pdo->prepare("SELECT id, username, email, role, password_hash FROM users WHERE username = ?");
$stmt->execute(['ivan.mukotcha']);
$ivan = $stmt->fetch();

if (!$ivan) {
    echo "❌ Ivan non trouvé\n";
    exit;
}

echo "👤 Utilisateur: {$ivan['username']} (ID: {$ivan['id']})\n";
echo "🔐 Rôle: {$ivan['role']}\n";
echo "📧 Email: {$ivan['email']}\n\n";

// Simuler une connexion
$password_to_test = $argv[1] ?? null;

if (!$password_to_test) {
    echo "⚠️  Entrez le mot de passe: php test_login.php <password>\n";
    exit;
}

echo "🧪 Test avec le mot de passe: $password_to_test\n";

if (password_verify($password_to_test, $ivan['password_hash'])) {
    echo "✅ Mot de passe correct!\n\n";
    
    // Simuler la connexion
    $_SESSION['user_id']   = $ivan['id'];
    $_SESSION['user_role'] = $ivan['role'];
    
    echo "📊 SESSION DÉFINIE:\n";
    echo "   user_id: {$_SESSION['user_id']}\n";
    echo "   user_role: {$_SESSION['user_role']}\n\n";
    
    // Vérifier avec current_user()
    $current = current_user();
    echo "📊 CURRENT_USER:\n";
    echo "   ID: {$current['id']}\n";
    echo "   Username: {$current['username']}\n";
    echo "   Role: {$current['role']}\n\n";
    
    // Simulation de redirection
    echo "🔄 REDIRECTION:\n";
    if ($current['role'] === 'admin') {
        echo "   → /pages/admin/dashboard.php\n";
    } else {
        echo "   → /pages/membre/dashboard.php\n";
    }
} else {
    echo "❌ Mot de passe incorrect\n";
}
?>
