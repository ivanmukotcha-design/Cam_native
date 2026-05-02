<?php
require_once __DIR__ . '/../../config/config.php';
require_admin();
csrf_verify();

$id     = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($id && $action === 'toggle_statut') {
    $stmt = db()->prepare("SELECT statut FROM users WHERE id = ? AND role = 'membre'");
    $stmt->execute([$id]);
    $u = $stmt->fetch();
    if ($u) {
        $nouveau = $u['statut'] === 'actif' ? 'suspendu' : 'actif';
        db()->prepare("UPDATE users SET statut = ? WHERE id = ?")->execute([$nouveau, $id]);
        log_action('toggle_statut', 'users', $id, json_encode(['nouveau_statut' => $nouveau]));
        flash('success', "Statut mis à jour : {$nouveau}.");
    }
}

redirect(APP_URL . '/pages/admin/membres.php');
