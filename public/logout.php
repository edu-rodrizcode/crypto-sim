<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = $_SESSION['uid'] ?? null;

    if ($uid) {
        csrf_validar();
        $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
            ->execute([$uid, 'logout', $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

header('Location: ' . BASE_URL . 'index.php');
exit;