<?php
// ================================================================
// config/config.php — Configuration centrale de l'application CAM
// ================================================================

// Afficher les erreurs en développement
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

define('APP_NAME', 'CAM');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://ivanmukotcha.rf.gd');
define('APP_TIMEZONE', 'Africa/Kinshasa');

date_default_timezone_set(APP_TIMEZONE);
session_start();

// ---------------------------------------------------------------
// Base de données
// ---------------------------------------------------------------
define('DB_HOST',     'localhost');
define('DB_PORT',     '3306');
define('DB_NAME',     'cam_native');
define('DB_USER',     'root');
define('DB_PASS',     '');
define('DB_CHARSET',  'utf8mb4');

// ---------------------------------------------------------------
// Sécurité
// ---------------------------------------------------------------
define('BCRYPT_COST', 12);

// ---------------------------------------------------------------
// Connexion PDO (singleton)
// ---------------------------------------------------------------
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die('<div style="font-family:sans-serif;padding:40px;color:#dc2626;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;margin:40px auto;max-width:500px">
                <h2>❌ Erreur de connexion à la base de données</h2>
                <p>' . htmlspecialchars($e->getMessage()) . '</p>
                <p style="font-size:13px;margin-top:12px">Vérifiez vos paramètres dans <code>config/config.php</code></p>
            </div>');
        }
    }
    return $pdo;
}

// ---------------------------------------------------------------
// Helpers : sécurité et utilitaires
// ---------------------------------------------------------------

/** Échappe une valeur pour l'affichage HTML */
function h(mixed $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirige vers une URL */
function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

/** Formater un montant */
function fmt_money(float $n): string {
    return number_format($n, 0, ',', ' ') . ' FC';
}

/** Formater une date FR */
function fmt_date(?string $d): string {
    if (!$d) return '—';
    return date('d/m/Y', strtotime($d));
}

/** Formater datetime FR */
function fmt_datetime(?string $d): string {
    if (!$d) return '—';
    return date('d/m/Y H:i', strtotime($d));
}

/** Journal d'activité */
function log_action(string $action, string $table = '', int $recordId = 0, string $details = ''): void {
    $userId = $_SESSION['user_id'] ?? null;
    $stmt = db()->prepare("
        INSERT INTO activity_logs (user_id, action, table_concernee, record_id, details, ip_address)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $action, $table, $recordId ?: null, $details ?: null, $_SERVER['REMOTE_ADDR'] ?? null]);
}

/** Lire une valeur de configuration */
function config_val(string $cle, mixed $defaut = null): mixed {
    // Utiliser une variable globale pour le cache au lieu de static
    if (!isset($GLOBALS['config_cache'])) {
        $GLOBALS['config_cache'] = [];
    }
    
    if (!isset($GLOBALS['config_cache'][$cle])) {
        $stmt = db()->prepare("SELECT valeur, type FROM configurations WHERE cle = ?");
        $stmt->execute([$cle]);
        $row = $stmt->fetch();
        if (!$row) {
            $GLOBALS['config_cache'][$cle] = $defaut;
        } else {
            $GLOBALS['config_cache'][$cle] = match($row['type']) {
                'integer' => (int)$row['valeur'],
                'decimal' => (float)$row['valeur'],
                'boolean' => (bool)$row['valeur'],
                default   => $row['valeur'],
            };
        }
    }
    return $GLOBALS['config_cache'][$cle];
}

/** Mettre à jour une valeur de configuration */
function config_set(string $cle, mixed $valeur, string $type = 'string', string $description = ''): void {
    $stmt = db()->prepare("
        INSERT INTO configurations (cle, valeur, type, description)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            valeur = VALUES(valeur),
            type = VALUES(type),
            description = VALUES(description),
            updated_at = CURRENT_TIMESTAMP
    ");
    $stmt->execute([$cle, (string)$valeur, $type, $description]);
    
    // Vider le cache
    if (!isset($GLOBALS['config_cache'])) {
        $GLOBALS['config_cache'] = [];
    }
    unset($GLOBALS['config_cache'][$cle]);
}

/** Vider le cache de configuration */
function config_clear_cache(): void {
    $GLOBALS['config_cache'] = [];
}

/** Générer un token CSRF */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Vérifier le token CSRF */
function csrf_verify($die_on_error = true): bool {
    $token = $_POST['csrf_token'] ?? '';
    $valid = hash_equals($_SESSION['csrf_token'] ?? '', $token);
    
    if (!$valid && $die_on_error) {
        http_response_code(403);
        die('<h2>Erreur CSRF — Requête invalide</h2><p>Rechargez la page et réessayez.</p>');
    }
    
    return $valid;
}

/** Champ CSRF caché */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

// ---------------------------------------------------------------
// Auth helpers
// ---------------------------------------------------------------

function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

function current_user(): ?array {
    if (!is_logged_in()) return null;
    static $user = null;
    // Toujours récupérer les données fraîches de la base
    $stmt = db()->prepare("SELECT * FROM users WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;
    return $user;
}

function require_login(): void {
    if (!is_logged_in()) redirect(APP_URL . '/index.php');
}

function require_admin(): void {
    require_login();
    $u = current_user();
    if (!$u || $u['role'] !== 'admin') {
        http_response_code(403);
        die('<h2>Accès refusé — Réservé aux administrateurs</h2>');
    }
}

function require_membre(): void {
    require_login();
    $u = current_user();
    if (!$u || $u['role'] !== 'membre') {
        redirect(APP_URL . '/pages/admin/dashboard.php');
    }
}

/** Initiales d'un utilisateur */
function initiales(array $u): string {
    return strtoupper(mb_substr($u['prenom'], 0, 1) . mb_substr($u['nom'], 0, 1));
}

/** Nombre de filleuls actifs dans le cycle actuel du parrain */
function nb_filleuls_cycle(int $parrainId, int $cycle): int {
    $stmt = db()->prepare("
        SELECT COUNT(*) FROM parrainages
        WHERE parrain_id = ? AND cycle = ? AND type = 'avec_gain'
    ");
    $stmt->execute([$parrainId, $cycle]);
    return (int)$stmt->fetchColumn();
}

/** Vérifie si le cycle est complet */
function cycle_est_complet(int $parrainId, int $cycle): bool {
    $max = config_val('max_filleuls_par_cycle', 15);
    return nb_filleuls_cycle($parrainId, $cycle) >= $max;
}

/** Gains en attente d'un membre */
function gains_en_attente(int $membreId): float {
    $stmt = db()->prepare("SELECT COALESCE(SUM(montant),0) FROM gains WHERE membre_id = ? AND statut IN ('en_attente','valide')");
    $stmt->execute([$membreId]);
    return (float)$stmt->fetchColumn();
}

/** Gains payés d'un membre */
function gains_payes(int $membreId): float {
    $stmt = db()->prepare("SELECT COALESCE(SUM(montant),0) FROM gains WHERE membre_id = ? AND statut = 'paye'");
    $stmt->execute([$membreId]);
    return (float)$stmt->fetchColumn();
}

/** Flash messages */
function flash(string $type, string $msg): void {
    $_SESSION['flash'][$type] = $msg;
}

function get_flash(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------
// Pagination helper
// ---------------------------------------------------------------
function paginate(string $sql, array $params, int $page, int $perPage = 20): array {
    $countSql = "SELECT COUNT(*) FROM ({$sql}) AS t";
    $stmt = db()->prepare($countSql);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $perPage));
    $page       = max(1, min($page, $totalPages));
    $offset     = ($page - 1) * $perPage;

    $stmt = db()->prepare($sql . " LIMIT {$perPage} OFFSET {$offset}");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    return compact('rows', 'total', 'page', 'totalPages', 'perPage');
}

/** Génère les liens de pagination en HTML Bootstrap */
function pagination_links(int $page, int $totalPages, string $baseUrl): string {
    if ($totalPages <= 1) return '';
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    $html .= sprintf('<li class="page-item %s"><a class="page-link" href="%s&page=%d">‹</a></li>',
        $page <= 1 ? 'disabled' : '', $baseUrl, max(1, $page - 1));
    for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++) {
        $html .= sprintf('<li class="page-item %s"><a class="page-link" href="%s&page=%d">%d</a></li>',
            $i === $page ? 'active' : '', $baseUrl, $i, $i);
    }
    $html .= sprintf('<li class="page-item %s"><a class="page-link" href="%s&page=%d">›</a></li>',
        $page >= $totalPages ? 'disabled' : '', $baseUrl, min($totalPages, $page + 1));
    $html .= '</ul></nav>';
    return $html;
}
