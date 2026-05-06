<?php
require_once __DIR__ . '/config/config.php';

echo "<h2>🔍 Diagnostic CSRF</h2>\n\n";

// Vérifier si la session est bien active
echo "<strong>Session Status:</strong> " . (session_status() === PHP_SESSION_ACTIVE ? "✅ Active" : "❌ Inactive") . "\n<br>";
echo "<strong>Session ID:</strong> " . session_id() . "\n<br>";
echo "<strong>Session data:</strong> <pre>";
var_dump($_SESSION);
echo "</pre>\n\n";

// Générer un token et vérifier
$token1 = csrf_token();
echo "<strong>Token généré 1:</strong> $token1\n<br>";

$token2 = csrf_token();
echo "<strong>Token généré 2:</strong> $token2\n<br>";

echo "<strong>Tokens identiques ?</strong> " . ($token1 === $token2 ? "✅ OUI" : "❌ NON") . "\n<br><br>";

// Tester la vérification
echo "<h3>Test de formulaire:</h3>\n";
echo csrf_field() . "\n<br>";

// Afficher le contenu POST si présent
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    echo "<strong>POST data:</strong> <pre>";
    var_dump($_POST);
    echo "</pre>\n";
    
    echo "<strong>Vérification CSRF:</strong>\n<br>";
    $result = csrf_verify(false);
    echo $result ? "✅ Token valide" : "❌ Token invalide\n<br>";
    
    if (!$result) {
        echo "<strong>Token attendu:</strong> " . ($_SESSION['csrf_token'] ?? 'NOT SET') . "\n<br>";
        echo "<strong>Token reçu:</strong> " . ($_POST['csrf_token'] ?? 'NOT SENT') . "\n<br>";
    }
}
?>
