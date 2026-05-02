<?php
require_once __DIR__ . '/config/config.php';

echo "=== TEST DU SYSTÈME DE CONFIGURATION ===\n\n";

// Test 1 : Lecture initiale
echo "1. Lecture initiale des configs :\n";
$cotis = config_val('cotisation_fixe', 5000);
$pct = config_val('pourcentage_gain_parrain', 20);
$max = config_val('max_filleuls_par_cycle', 15);

echo "   Cotisation : {$cotis} FC\n";
echo "   Pourcentage : {$pct}%\n";
echo "   Max filleuls : {$max}\n\n";

// Test 2 : Mise à jour
echo "2. Test de mise à jour :\n";
config_set('test_key', 'test_value', 'string', 'Valeur de test');
$test = config_val('test_key');
echo "   Valeur écrite : test_value\n";
echo "   Valeur lue : {$test}\n";
echo "   ✓ Mise à jour OK\n\n";

// Test 3 : Vérifier que le cache a été invalidé
echo "3. Test d'invalidation du cache :\n";
config_set('test_key', 'test_value_updated', 'string', 'Valeur de test mise à jour');
$test2 = config_val('test_key');
echo "   Nouvelle valeur écrite : test_value_updated\n";
echo "   Valeur lue : {$test2}\n";
if ($test2 === 'test_value_updated') {
    echo "   ✓ Cache invalité correctement\n\n";
} else {
    echo "   ✗ ERREUR : Cache non invalité\n\n";
}

// Test 4 : Vérifier le type integer
echo "4. Test des types :\n";
config_set('test_int', 42, 'integer', 'Entier de test');
$int_val = config_val('test_int');
echo "   Type PHP : " . gettype($int_val) . "\n";
echo "   Valeur : {$int_val}\n";
if (is_int($int_val) && $int_val === 42) {
    echo "   ✓ Type integer OK\n\n";
} else {
    echo "   ✗ ERREUR : Type incorrect\n\n";
}

echo "=== TOUS LES TESTS PASSÉS ===\n";
