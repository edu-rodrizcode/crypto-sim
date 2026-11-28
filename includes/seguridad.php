<?php
const BASE_URL = '/crypto-sim/public/';

// Cabeceras de seguridad básicas
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

// Sesión con cookie protegida
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// Cierre por inactividad (30 minutos)
if (isset($_SESSION['ultimo_acceso']) && (time() - $_SESSION['ultimo_acceso']) > 1800) {
    $estabaLogueado = !empty($_SESSION['uid']);
    session_unset();
    session_destroy();
    session_start();
    session_regenerate_id(true);
    if ($estabaLogueado) {
        $_SESSION['aviso'] = 'Tu sesión expiró por inactividad. Inicia sesión de nuevo.';
    }
}
$_SESSION['ultimo_acceso'] = time();

// Escapar texto antes de mostrarlo (anti XSS)
function e($texto) {
    return htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');
}

// Token anti-CSRF
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo() {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_validar() {
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || !hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }
}

// Usuario autenticado (siempre consulta la BD para validar su estado actual)
function usuario_actual(PDO $pdo) {
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $st = $pdo->prepare('SELECT id, nombre, email, saldo, rol, estado FROM usuarios WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    $u = $st->fetch();

    if (!$u || $u['estado'] !== 'activo') {
        unset($_SESSION['uid']);
        if ($u) {
            $_SESSION['aviso'] = ($u['estado'] === 'suspendido')
                ? 'Tu cuenta fue suspendida por un administrador. Contacta a soporte.'
                : 'Tu cuenta fue dada de baja.';
        }
        return null;
    }
    return $u;
}

function requerir_login(PDO $pdo) {
    $u = usuario_actual($pdo);
    if (!$u) {
        header('Location: ' . BASE_URL . 'index.php');
        exit;
    }
    return $u;
}

function requerir_admin(PDO $pdo) {
    $u = requerir_login($pdo);
    if ($u['rol'] !== 'admin') {
        http_response_code(403);
        exit('Acceso denegado.');
    }
    return $u;
}