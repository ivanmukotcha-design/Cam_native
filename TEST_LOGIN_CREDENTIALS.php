<?php
require_once __DIR__ . '/config/config.php';

$login = 'sanacy.mathe';
$password = 'j5#v#n9ZXHsb';

echo "═══════════════════════════════════════════════════════\n";
echo "TEST DE CONNEXION\n";
echo "═══════════════════════════════════════════════════════\n\n";

echo "📝 Identifiants fournis:\n";
echo "   Login: @{$login}\n";
echo "   Password: {$password}\n";
echo "   Longueur du mot de passe: " . strlen($password) . " caractères\n\n";

$pdo = db();

// 1. Chercher l'utilisateur par username
echo "🔍 Recherche de l'utilisateur...\n";
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND deleted_at IS NULL LIMIT 1");
$stmt->execute([$login]);
$user = $stmt->fetch();

if (!$user) {
    echo "❌ UTILISATEUR NON TROUVÉ\n";
    echo "   Pas d'utilisateur avec le username '@{$login}'\n\n";
    
    // Essayer par email
    echo "🔄 Tentative par email...\n";
    if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND deleted_at IS NULL LIMIT 1");
        $stmt->execute([$login]);
        $user = $stmt->fetch();
        if (!$user) {
            echo "❌ Aucun utilisateur avec cet email non plus\n";
            exit(1);
        }
    } else {
        echo "❌ Format email invalide\n";
        exit(1);
    }
}

echo "✅ Utilisateur trouvé!\n";
echo "   ID: {$user['id']}\n";
echo "   Username: {$user['username']}\n";
echo "   Email: {$user['email']}\n";
echo "   Rôle: {$user['role']}\n";
echo "   Statut: {$user['statut']}\n";
echo "   Hash stocké: " . substr($user['password_hash'], 0, 50) . "...\n\n";

// 2. Tester le mot de passe
echo "🧪 Vérification du mot de passe...\n";
if (password_verify($password, $user['password_hash'])) {
    echo "✅ ✅ ✅ MOT DE PASSE CORRECT!\n";
    echo "   L'utilisateur peut se connecter.\n\n";
    
    // 3. Vérifier le statut
    echo "📊 Vérification du statut du compte:\n";
    if ($user['statut'] === 'suspendu') {
        echo "⚠️  Le compte est SUSPENDU\n";
        echo "   Erreur à l'écran: 'Votre compte est suspendu. Contactez l'administrateur.'\n";
    } else if ($user['statut'] === 'actif') {
        echo "✅ Le compte est ACTIF\n";
        echo "   La connexion devrait fonctionner!\n";
    } else {
        echo "⚠️  Statut inconnu: {$user['statut']}\n";
    }
} else {
    echo "❌ ❌ ❌ MOT DE PASSE INCORRECT!\n";
    echo "   L'utilisateur ne peut PAS se connecter avec ce mot de passe.\n\n";
    
    // Essayer quelques variantes possibles
    echo "🔧 Essai de variantes possibles:\n";
    
    $variations = [
        trim($password),
        strtolower($password),
        strtoupper($password),
        htmlspecialchars($password),
    ];
    
    foreach ($variations as $variant) {
        if ($variant !== $password && password_verify($variant, $user['password_hash'])) {
            echo "   ⚠️  Variante trouvée: '{$variant}' (trimmed/case/escaped)\n";
        }
    }
    
    echo "\n   Le mot de passe fourni ne correspond pas au hash en base.\n";
}

echo "\n═══════════════════════════════════════════════════════\n";
?>
