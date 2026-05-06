<?php
/**
 * Script d'initialisation des mots de passe
 * Génère les hashes correctement avec PHP et les sauvegarde en base de données
 */
require_once __DIR__ . '/config/config.php';

$pdo = db();

// Définir les mots de passe pour les utilisateurs de test
$users_passwords = [
    'admin' => 'Admin@2024!',          // Admin de test
    'jean.dupont' => 'Membre@2024!',   // Membre de test
];

echo "<h2>Initialisation des mots de passe</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Username</th><th>Mot de passe</th><th>Hash généré</th><th>Statut</th></tr>";

$updated = 0;

foreach ($users_passwords as $username => $password) {
    // Générer le hash avec PHP
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
    
    // Mettre à jour la base de données
    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE username = ?");
    $success = $stmt->execute([$hash, $username]);
    
    if ($success && $stmt->rowCount() > 0) {
        $updated++;
        $status = "✅ Mis à jour";
    } else {
        $status = "⚠️ Non trouvé";
    }
    
    echo "<tr>";
    echo "<td><strong>@{$username}</strong></td>";
    echo "<td><code>$password</code></td>";
    echo "<td><code>" . substr($hash, 0, 40) . "...</code></td>";
    echo "<td>$status</td>";
    echo "</tr>";
}

echo "</table>";

echo "<h2>Résumé</h2>";
echo "<p>✅ <strong>$updated</strong> utilisateur(s) mis à jour avec succès.</p>";

// Vérification
echo "<h2>Vérification</h2>";
foreach ($users_passwords as $username => $password) {
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password_hash'])) {
        echo "✅ @$username : Mot de passe valide<br>";
    } else {
        echo "❌ @$username : Mot de passe INVALIDE<br>";
    }
}

echo "<hr>";
echo "<p><a href='" . APP_URL . "/'>← Retour à la connexion</a></p>";

?>
