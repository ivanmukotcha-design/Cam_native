<?php
require_once __DIR__ . '/config/config.php';

$pdo = db();
$stmt = $pdo->prepare('SELECT id, username, email, role, statut FROM users WHERE username = ?');
$stmt->execute(['ivan.mukotcha']);
$user = $stmt->fetch();

echo "=== INFO IVAN.MUKOTCHA ===\n\n";
if ($user) {
    echo "ID: " . $user['id'] . "\n";
    echo "Username: " . $user['username'] . "\n";
    echo "Email: " . $user['email'] . "\n";
    echo "Role: " . $user['role'] . "\n";
    echo "Statut: " . $user['statut'] . "\n";
    
    if ($user['role'] === 'admin') {
        echo "\n⚠️  PROBLÈME TROUVÉ: Le rôle est 'admin' au lieu de 'membre'\n";
        echo "   C'est pour ça qu'il est redirigé vers le dashboard admin!\n";
    } else if ($user['role'] === 'membre') {
        echo "\n✅ Le rôle est correctement défini à 'membre'\n";
    }
} else {
    echo "❌ Utilisateur ivan.mukotcha non trouvé\n";
}
?>
