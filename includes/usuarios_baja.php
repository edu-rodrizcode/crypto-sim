<?php
// Baja definitiva: se anonimizan los datos personales y se conserva el historial financiero.
function dar_de_baja_usuario(PDO $pdo, int $adminId, int $objetivoId): bool
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND rol = 'usuario' AND estado IN ('activo','suspendido') FOR UPDATE");
        $st->execute([$objetivoId]);
        if (!$st->fetch()) {
            $pdo->rollBack();
            return false;
        }

        // Asignar nueva contraseña aleatoria 
        $claveInutilizable = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

        $pdo->prepare(
            "UPDATE usuarios
                SET nombre = 'Usuario eliminado',
                    email = CONCAT('baja-', id, '@eliminado.invalid'),
                    password_hash = ?,
                    estado = 'baja',
                    intentos_fallidos = 0,
                    bloqueado_hasta = NULL
              WHERE id = ?"
        )->execute([$claveInutilizable, $objetivoId]);

        $pdo->prepare("UPDATE tarjetas SET estado = 'eliminada', titular = 'ELIMINADO' WHERE usuario_id = ?")
            ->execute([$objetivoId]);

        $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, detalle, ip) VALUES (?, ?, ?, ?)')
            ->execute([$adminId, 'usuario_dado_de_baja', 'objetivo=' . $objetivoId, $_SERVER['REMOTE_ADDR'] ?? null]);

        $pdo->commit();
        return true;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}