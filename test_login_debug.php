<?php
require_once __DIR__ . '/config/config.php';

$pdo = db();

// Récupérer les deux utilisateurs
$ivan = $pdo->prepare("SELECT id, username, email, password_hash, statut FROM users WHERE username = 'ivan.mukotcha' LIMIT 1");
$ivan->execute();
$ivan_user = $ivan->fetch();

$jean = $pdo->prepare("SELECT id, username, email, password_hash, statut FROM users WHERE username = 'jean.dupont' LIMIT 1");
$jean->execute();
$jean_user = $jean->fetch();

echo "=== DIAGNOSTIC LOGIN ===\n\n";

if ($ivan_user) {
    echo "📊 IVAN MUKOTCHA\n";
    echo "─────────────────────────────────────\n";
    echo "ID: {$ivan_user['id']}\n";
    echo "Username: {$ivan_user['username']}\n";
    echo "Email: {$ivan_user['email']}\n";
    echo "Statut: {$ivan_user['statut']}\n";
    echo "Password Hash: {$ivan_user['password_hash']}\n";
    echo "Hash Type: " . (strpos($ivan_user['password_hash'], '$2y$') === 0 ? '✅ bcrypt' : '❌ NOT BCRYPT') . "\n\n";
} else {
    echo "❌ Ivan mukotcha not found\n\n";
}

if ($jean_user) {
    echo "📊 JEAN DUPONT\n";
    echo "─────────────────────────────────────\n";
    echo "ID: {$jean_user['id']}\n";
    echo "Username: {$jean_user['username']}\n";
    echo "Email: {$jean_user['email']}\n";
    echo "Statut: {$jean_user['statut']}\n";
    echo "Password Hash: {$jean_user['password_hash']}\n";
    echo "Hash Type: " . (strpos($jean_user['password_hash'], '$2y$') === 0 ? '✅ bcrypt' : '❌ NOT BCRYPT') . "\n\n";
} else {
    echo "❌ Jean dupont not found\n\n";
}

echo "=== COMPARAISON ===\n";
if ($ivan_user && $jean_user) {
    $same_hash = $ivan_user['password_hash'] === $jean_user['password_hash'];
    echo "Même hash ? " . ($same_hash ? "⚠️  OUI (problème!)" : "❌ NON (normal)") . "\n";
    echo "Ivan hash length: " . strlen($ivan_user['password_hash']) . "\n";
    echo "Jean hash length: " . strlen($jean_user['password_hash']) . "\n";
}

echo "\n=== TEST DE MOTS DE PASSE ===\n";
echo "Tapez un mot de passe à tester (q pour quitter):\n";
echo "> ";

if (php_sapi_name() !== 'cli') {
    echo "📌 Ce script doit être exécuté en ligne de commande:\n";
    echo "php test_login_debug.php\n";
}
?>
