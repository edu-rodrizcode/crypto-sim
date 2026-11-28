<?php
require __DIR__ . '/../../config/db.php';
require __DIR__ . '/../../includes/seguridad.php';
require __DIR__ . '/../../includes/operaciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, ['ok' => false, 'error' => 'Método no permitido']);
}

$usuario = usuario_actual($pdo);
if (!$usuario) {
    responder(401, ['ok' => false, 'error' => 'Sesión no válida']);
}
if ($usuario['rol'] !== 'usuario') {
    responder(403, ['ok' => false, 'error' => 'Los administradores no pueden operar.']);
}

$csrf = $_POST['csrf'] ?? '';
if (!is_string($csrf) || !hash_equals($_SESSION['csrf'] ?? '', $csrf)) {
    responder(403, ['ok' => false, 'error' => 'Solicitud no válida. Recarga la página.']);
}

$uid = (int)$usuario['id'];
session_write_close();

$tipo     = $_POST['tipo'] ?? '';
$criptoId = $_POST['cripto_id'] ?? '';
$cantidad = $_POST['cantidad'] ?? '';
$token    = $_POST['token_operacion'] ?? '';

if (!is_string($tipo) || !in_array($tipo, ['compra', 'venta'], true)
    || !is_string($criptoId) || !ctype_digit($criptoId) || (int)$criptoId < 1
    || !is_string($cantidad) || !preg_match('/^\d{1,9}(\.\d{1,8})?$/', $cantidad) || !preg_match('/[1-9]/', $cantidad)
    || !is_string($token) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $token)) {
    responder(422, ['ok' => false, 'error' => 'Datos de la operación no válidos.']);
}

try {
    $r = ejecutar_operacion($pdo, $uid, $tipo, (int)$criptoId, $cantidad, $token);
    responder(200, ['ok' => true] + $r);
} catch (OperacionException $ex) {
    responder(422, ['ok' => false, 'error' => $ex->getMessage()]);
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    responder(500, ['ok' => false, 'error' => 'No se pudo completar la operación. Intenta de nuevo.']);
}