<?php
// Test simple pour diagnostiquer
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "✅ PHP fonctionne !<br>";
echo "Version PHP: " . phpversion() . "<br>";
echo "Répertoire courant: " . __DIR__ . "<br>";

// Test de la connexion à la base de données
try {
    echo "Tentative de connexion à la BD...<br>";
    
    $pdo = new PDO(
        'mysql:host=sql212.infinityfree.com;port=3306;dbname=if0_41874072_cam_native;charset=utf8mb4',
        'if0_41874072',
        '4s2Q6hQvA1L2GI',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
    
    echo "✅ Connexion à la BD réussie !<br>";
    
    // Lister les tables
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "Tables dans la BD: <br>";
    echo "<pre>" . print_r($tables, true) . "</pre>";
    
} catch (Exception $e) {
    echo "❌ Erreur de connexion: " . $e->getMessage() . "<br>";
}
?>
