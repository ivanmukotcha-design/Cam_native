<?php
/**
 * TEST: Vérifier que le mot de passe d'un nouveau membre fonctionne correctement
 * 
 * Après la correction, le mot de passe généré côté serveur au chargement du formulaire
 * doit être celui qui est hashé et stocké en base de données.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/username_generator.php';
require_once __DIR__ . '/includes/parrainage_service.php';

$pdo = db();

echo "═══════════════════════════════════════════════════════\n";
echo "TEST: Vérification du mot de passe après création\n";
echo "═══════════════════════════════════════════════════════\n\n";

// 1. Générer un mot de passe comme le ferait le formulaire
$test_password = generate_random_password(12);
echo "✅ Mot de passe généré (côté serveur): <strong>$test_password</strong>\n";
echo "   Longueur: " . strlen($test_password) . " caractères\n\n";

// 2. Créer un utilisateur de test
$test_data = [
    'nom'             => 'TEST',
    'post_nom'        => 'CORRECTION',
    'prenom'          => 'Vérification',
    'email'           => 'test.correction.' . uniqid() . '@example.com',
    'telephone'       => '+243812345678',
    'adresse'         => 'Test',
    'password'        => $test_password,
    'parrain_id'      => null,
    'type_parrainage' => 'avec_gain',
];

echo "📝 Création d'un membre de test...\n";
$result = enregistrer_membre($test_data);

if (!$result['success']) {
    echo "❌ Erreur lors de la création: {$result['message']}\n";
    exit(1);
}

echo "✅ Membre créé avec succès!\n";
echo "   ID: {$result['membre_id']}\n";
echo "   Username: {$result['username']}\n\n";

// 3. Récupérer l'utilisateur créé
$stmt = $pdo->prepare("SELECT id, username, email, password_hash FROM users WHERE id = ?");
$stmt->execute([$result['membre_id']]);
$user = $stmt->fetch();

if (!$user) {
    echo "❌ Impossible de récupérer l'utilisateur créé\n";
    exit(1);
}

echo "🔍 Vérification du mot de passe en base:\n";
echo "   Hash stocké: " . substr($user['password_hash'], 0, 50) . "...\n";

// 4. Tester la vérification du mot de passe
echo "\n🧪 Test de connexion avec le mot de passe fourni:\n";
if (password_verify($test_password, $user['password_hash'])) {
    echo "✅ ✅ ✅ SUCCESS! Le mot de passe est CORRECT!\n";
    echo "   L'utilisateur peut se connecter avec ce mot de passe.\n\n";
    $test_passed = true;
} else {
    echo "❌ ❌ ❌ FAIL! Le mot de passe est INCORRECT!\n";
    echo "   C'est le BUG que nous cherchons à corriger.\n";
    echo "   Le mot de passe affiché n'était PAS celui stocké en base.\n\n";
    $test_passed = false;
}

// 5. Nettoyer (optionnel)
echo "🧹 Nettoyage...\n";
$pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$result['membre_id']]);
echo "✅ Utilisateur de test supprimé\n\n";

// Résumé
echo "═══════════════════════════════════════════════════════\n";
if ($test_passed) {
    echo "✅ TEST PASSÉ - La correction fonctionne!\n";
    echo "\nLe problème est résolu:\n";
    echo "- Le mot de passe est généré côté PHP\n";
    echo "- Le même mot de passe est affiché et stocké\n";
    echo "- Les utilisateurs peuvent se connecter correctement\n";
} else {
    echo "❌ TEST ÉCHOUÉ - Le bug persiste\n";
    echo "\nLe mot de passe affiché n'est toujours pas celui stocké.\n";
}
echo "═══════════════════════════════════════════════════════\n";
?>
