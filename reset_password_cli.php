<?php
require_once __DIR__ . '/config/config.php';

if (php_sapi_name() !== 'cli') {
    die("❌ Ce script doit être exécuté en ligne de commande\n\n");
}

echo "╔════════════════════════════════════════════════════════════╗\n";
echo "║     RÉINITIALISATION DE MOT DE PASSE - LIGNE DE COMMANDE    ║\n";
echo "╚════════════════════════════════════════════════════════════╝\n\n";

if (empty($argv[1])) {
    echo "⚠️  Usage: php reset_password_cli.php <username> [nouveau_mdp]\n\n";
    echo "Exemples:\n";
    echo "  php reset_password_cli.php ivan.mukotcha\n";
    echo "  php reset_password_cli.php ivan.mukotcha MotDePasse123\n\n";
    exit;
}

$username = $argv[1];
$new_password = $argv[2] ?? null;

$pdo = db();

// Vérifier que l'utilisateur existe
$stmt = $pdo->prepare("SELECT id, nom, prenom, username FROM users WHERE username = ? AND deleted_at IS NULL");
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user) {
    echo "❌ Utilisateur '$username' introuvable.\n";
    exit;
}

echo "👤 Utilisateur trouvé: {$user['prenom']} {$user['nom']} (@{$user['username']})\n\n";

// Si pas de mot de passe fourni, en générer un
if (!$new_password) {
    $new_password = generate_random_password(12);
    echo "🔐 Génération d'un nouveau mot de passe aléatoire:\n";
}

echo "───────────────────────────────────────────────────────────\n";
echo "📝 NOUVEAU MOT DE PASSE: $new_password\n";
echo "───────────────────────────────────────────────────────────\n\n";

// Hasher et mettre à jour
$hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);

try {
    $stmt = $pdo->prepare("
        UPDATE users 
        SET password_hash = ?, temp_password = ?, temp_password_created_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP 
        WHERE id = ?
    ");
    $stmt->execute([$hash, $new_password, $user['id']]);
    
    echo "✅ Mot de passe réinitialisé avec succès!\n";
    echo "✅ Sauvegardé en base de données\n";
    echo "✅ Accessible via l'interface admin\n\n";
    
    echo "🧪 Test de vérification:\n";
    if (password_verify($new_password, $hash)) {
        echo "✅ Le mot de passe a été correctement hashé et peut être vérifié\n";
    }
    
    echo "\n💡 L'utilisateur peut maintenant se connecter avec:\n";
    echo "   Login: {$user['username']} ou {$user['email']}\n";
    echo "   Mot de passe: $new_password\n";
    
} catch (Exception $e) {
    echo "❌ Erreur lors de la mise à jour: {$e->getMessage()}\n";
    exit(1);
}
?>
