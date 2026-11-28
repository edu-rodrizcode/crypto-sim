<?php
// Herramienta de aprovisionamiento: solo se ejecuta desde la terminal.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/db.php';

if ($argc < 4) {
    exit("Uso: php crear_admin.php \"Nombre\" correo contraseña [--promover]\n");
}

[$script, $nombre, $email, $pass] = $argv;
$promover = in_array('--promover', array_slice($argv, 4), true);
$email = strtolower(trim($email));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Correo no válido.\n");
}
if (strlen($pass) < 12) {
    exit("La contraseña del administrador debe tener al menos 12 caracteres.\n");
}

$st = $pdo->prepare('SELECT id, rol FROM usuarios WHERE email = ?');
$st->execute([$email]);
$previo = $st->fetch();

if ($previo && $previo['rol'] !== 'admin' && !$promover) {
    exit("Ese correo pertenece a un usuario normal. Para convertirlo en administrador agrega --promover al final.\n");
}

// Crear o actualizar
$sql = "INSERT INTO usuarios (nombre, email, password_hash, rol, saldo)
        VALUES (?, ?, ?, 'admin', 0)
        ON DUPLICATE KEY UPDATE
          nombre = VALUES(nombre),
          password_hash = VALUES(password_hash),
          rol = 'admin', saldo = 0, estado = 'activo',
          intentos_fallidos = 0, bloqueado_hasta = NULL";
$pdo->prepare($sql)->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT)]);

$st = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
$st->execute([$email]);
$id = $st->fetchColumn();

if (!$previo) {
    $accion = 'admin_creado_cli';
} elseif ($previo['rol'] === 'admin') {
    $accion = 'admin_actualizado_cli';
} else {
    $accion = 'admin_promovido_cli';
}

$pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
    ->execute([$id, $accion, 'cli']);

echo "Listo ($accion): $email\n";
echo "Auditoría registrada (fila id " . $pdo->lastInsertId() . ")\n";