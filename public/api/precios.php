<?php
require __DIR__ . '/../../config/db.php';
require __DIR__ . '/../../includes/seguridad.php';
require __DIR__ . '/../../includes/precios.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$usuario = usuario_actual($pdo);
if (!$usuario) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesion no valida']);
    exit;
}

session_write_close();

$salida = [];
foreach (precios_obtener($pdo) as $m) {
    $salida[] = [
        'id'          => (int)$m['id'],
        'simbolo'     => $m['simbolo'],
        'nombre'      => $m['nombre'],
        'precio'      => $m['precio'],
        'variacion'   => precios_variacion($m),
        'fuente'      => $m['fuente'],
        'actualizado' => $m['actualizado_en'],
    ];
}

echo json_encode(['ok' => true, 'monedas' => $salida], JSON_UNESCAPED_UNICODE);