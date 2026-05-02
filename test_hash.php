<?php
$password = 'Admin@2024!';
$hash = '$2y$12$nNeUmoDxpQy1O77X24hvR.sWIZ5zK.HgPFQ1HAnz4Pee1OajB9In2';

if (password_verify($password, $hash)) {
    echo "✓ Hash CORRECT - Le mot de passe correspond\n";
} else {
    echo "✗ Hash INCORRECT - Génération d'un nouveau...\n";
    echo password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]) . "\n";
}
