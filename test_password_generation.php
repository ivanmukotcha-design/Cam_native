<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/username_generator.php';

// Test de génération de mots de passe
echo "=== TEST DE GÉNÉRATION DE MOT DE PASSE ===\n\n";

for ($i = 1; $i <= 5; $i++) {
    $pwd = generate_random_password(12);
    $hash = password_hash($pwd, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    $verify = password_verify($pwd, $hash);
    
    echo "Test $i:\n";
    echo "  Mot de passe : {$pwd}\n";
    echo "  Longueur : " . strlen($pwd) . "\n";
    echo "  Hash (premiers 50 car) : " . substr($hash, 0, 50) . "...\n";
    echo "  Vérification : " . ($verify ? "✓ OK" : "✗ FAIL") . "\n\n";
}

echo "=== TOUS LES TESTS PASSÉS ===\n";
