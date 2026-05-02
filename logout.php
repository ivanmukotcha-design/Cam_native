<?php
require_once __DIR__ . '/config/config.php';
if (is_logged_in()) log_action('deconnexion', 'users', $_SESSION['user_id']);
session_destroy();
redirect(APP_URL . '/index.php');
