<?php
// ================================================================
// includes/username_generator.php
// Génère un username unique à partir du prénom, nom et post-nom
// Règle : prenom.nom (minuscules, sans accents, sans caractères spéciaux)
// ================================================================

/**
 * Translitère les caractères accentués et nettoie la chaîne.
 * ex: "Jean-Pierre" → "jeanpierre" | "MBUYAMBA" → "mbuyamba"
 */
function slugify_part(string $str): string {
    // Table de translitération manuelle (évite dépendance intl)
    $from = ['À','Á','Â','Ã','Ä','Å','à','á','â','ã','ä','å',
             'È','É','Ê','Ë','è','é','ê','ë',
             'Ì','Í','Î','Ï','ì','í','î','ï',
             'Ò','Ó','Ô','Õ','Ö','ò','ó','ô','õ','ö',
             'Ù','Ú','Û','Ü','ù','ú','û','ü',
             'Ý','ý','ÿ','Ñ','ñ','Ç','ç','Œ','œ','Æ','æ','ß'];
    $to   = ['a','a','a','a','a','a','a','a','a','a','a','a',
             'e','e','e','e','e','e','e','e',
             'i','i','i','i','i','i','i','i',
             'o','o','o','o','o','o','o','o','o','o',
             'u','u','u','u','u','u','u','u',
             'y','y','y','n','n','c','c','oe','oe','ae','ae','ss'];
    $str  = str_replace($from, $to, $str);
    $str  = mb_strtolower($str, 'UTF-8');
    // Supprimer tout ce qui n'est pas lettre ou chiffre
    $str  = preg_replace('/[^a-z0-9]/', '', $str);
    return $str;
}

/**
 * Construit la base du username.
 * Format : prenom.nom  ou  prenom.nom.postnom
 */
function build_username_base(string $prenom, string $nom, string $postNom = ''): string {
    $parts = array_filter([
        slugify_part($prenom),
        slugify_part($nom),
        $postNom !== '' ? slugify_part($postNom) : '',
    ]);
    return implode('.', $parts);
}

/**
 * Vérifie si un username existe déjà en base (y compris les supprimés).
 */
function username_exists(string $username): bool {
    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
    $stmt->execute([$username]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Génère un username unique.
 * Stratégie :
 *   1. prenom.nom
 *   2. prenom.nom.postnom  (si collision)
 *   3. prenom.nom2, prenom.nom3 … (si toujours collision)
 */
function generate_username(string $prenom, string $nom, string $postNom): string {
    // Essai 1 : prenom.nom
    $base = build_username_base($prenom, $nom);
    if (!username_exists($base)) {
        return $base;
    }

    // Essai 2 : prenom.nom.postnom
    $withPost = build_username_base($prenom, $nom, $postNom);
    if ($withPost !== $base && !username_exists($withPost)) {
        return $withPost;
    }

    // Essai 3 : prenom.nom2, prenom.nom3 …
    $counter = 2;
    while ($counter < 9999) {
        $candidate = $base . $counter;
        if (!username_exists($candidate)) {
            return $candidate;
        }
        $counter++;
    }

    // Fallback ultime (ne devrait jamais arriver)
    return $base . '_' . uniqid();
}

/**
 * Prévisualisation du username (pour l'API AJAX).
 * Retourne JSON.
 */
function api_preview_username(): void {
    header('Content-Type: application/json');
    $prenom  = trim($_POST['prenom']  ?? '');
    $nom     = trim($_POST['nom']     ?? '');
    $postNom = trim($_POST['post_nom'] ?? '');

    if (!$prenom || !$nom || !$postNom) {
        echo json_encode(['username' => '', 'disponible' => false, 'error' => 'Champs manquants']);
        exit;
    }

    $username   = generate_username($prenom, $nom, $postNom);
    $disponible = !username_exists($username);

    echo json_encode(['username' => $username, 'disponible' => $disponible]);
    exit;
}

/**
 * Génère un mot de passe aléatoire sécurisé.
 * Longueur : 12 caractères
 * Contient : majuscules, minuscules, chiffres, et caractères spéciaux
 * 
 * @return string Mot de passe généré
 */
function generate_random_password(int $length = 12): string {
    // Ensemble de caractères disponibles
    $upper   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $lower   = 'abcdefghijklmnopqrstuvwxyz';
    $digits  = '0123456789';
    $special = '!@#$%^&*-_=+';
    
    $all = $upper . $lower . $digits . $special;
    $password = '';
    
    // Garantir au moins un de chaque type
    $password .= $upper[random_int(0, strlen($upper) - 1)];
    $password .= $lower[random_int(0, strlen($lower) - 1)];
    $password .= $digits[random_int(0, strlen($digits) - 1)];
    $password .= $special[random_int(0, strlen($special) - 1)];
    
    // Compléter avec des caractères aléatoires
    for ($i = strlen($password); $i < $length; $i++) {
        $password .= $all[random_int(0, strlen($all) - 1)];
    }
    
    // Mélanger les caractères
    $passwordArray = str_split($password);
    shuffle($passwordArray);
    
    return implode('', $passwordArray);
}
