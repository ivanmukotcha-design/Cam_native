<?php
require_once __DIR__ . '/config/config.php';

$pdo = db();

// Récupérer tous les membres créés récemment
$stmt = $pdo->query("SELECT id, username, email, role, statut, password_hash, created_at FROM users WHERE role='membre' ORDER BY created_at DESC LIMIT 10");
$users = $stmt->fetchAll();

echo "<h2>Derniers membres créés :</h2>";
echo "<table border='1' cellpadding='10' style='width:100%; margin-bottom:20px; font-family:monospace; font-size:12px'>";
echo "<tr><th>Username</th><th>Email</th><th>Statut</th><th>Hash preview</th><th>Créé</th></tr>";

foreach ($users as $u) {
    $hash_preview = substr($u['password_hash'], 0, 30);
    $status_color = $u['statut'] === 'actif' ? 'green' : 'red';
    echo "<tr>";
    echo "<td><strong>@{$u['username']}</strong></td>";
    echo "<td>{$u['email']}</td>";
    echo "<td><span style='color:$status_color'>{$u['statut']}</span></td>";
    echo "<td><code>$hash_preview...</code></td>";
    echo "<td>{$u['created_at']}</td>";
    echo "</tr>";
}
echo "</table>";

// Test connexion Jean Dupont (référence)
echo "<h2>Vérification Jean Dupont (référence) :</h2>";
$stmt = $pdo->prepare("SELECT * FROM users WHERE username = 'jean.dupont'");
$stmt->execute();
$jean = $stmt->fetch();

if ($jean) {
    echo "✅ Trouvé : " . $jean['prenom'] . " " . $jean['nom'] . "<br>";
    echo "Mot de passe connu : <code>Membre@2024!</code><br>";
    $verify = password_verify('Membre@2024!', $jean['password_hash']);
    echo "Vérification : " . ($verify ? "<span style='color:green'>✅ CORRECT</span>" : "<span style='color:red'>❌ INCORRECT</span>") . "<br>";
} else {
    echo "❌ Jean Dupont non trouvé!";
}

echo "<hr>";
echo "<h2>Comment tester un nouveau membre :</h2>";
echo "<ol>";
echo "<li>Allez sur http://localhost/cam-native/pages/admin/membres.php?action=nouveau</li>";
echo "<li>Créez un nouveau membre</li>";
echo "<li>Notez le <strong>username généré</strong> et le <strong>mot de passe affiché</strong></li>";
echo "<li>Revenez ici et modifiez le mot de passe ci-dessous pour le tester :</li>";
echo "</ol>";

// Formulaire de test
echo "<form method='POST' style='margin-top:20px; padding:20px; background:#f0f0f0; border-radius:8px;'>";
echo "<label>Username à tester : <input type='text' name='username' style='padding:5px; width:200px;'></label><br><br>";
echo "<label>Mot de passe : <input type='password' name='password' style='padding:5px; width:200px;'></label><br><br>";
echo "<button type='submit' style='padding:8px 16px; background:#2563eb; color:white; border:none; border-radius:4px; cursor:pointer;'>Tester la connexion</button>";
echo "</form>";

// Traiter le test
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    echo "<h2>Résultat du test :</h2>";
    
    if (!$username || !$password) {
        echo "<span style='color:red'>❌ Remplissez tous les champs</span>";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role='membre' AND deleted_at IS NULL");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user) {
            echo "<span style='color:red'>❌ Membre '$username' non trouvé</span>";
        } else {
            echo "Utilisateur : <strong>@{$user['username']}</strong><br>";
            echo "Nom : {$user['prenom']} {$user['nom']}<br>";
            echo "Statut : {$user['statut']}<br>";
            
            if ($user['statut'] !== 'actif') {
                echo "<span style='color:orange'>⚠️ Compte suspendu</span>";
            } elseif (password_verify($password, $user['password_hash'])) {
                echo "<span style='color:green'>✅ Mot de passe CORRECT - La connexion devrait fonctionner!</span>";
            } else {
                echo "<span style='color:red'>❌ Mot de passe INCORRECT</span>";
            }
        }
    }
}

?>

