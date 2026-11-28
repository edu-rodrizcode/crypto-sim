<?php
require_once __DIR__ . '/precios.php';

class OperacionException extends Exception {}

// Eliminar ceros sobrantes: 0.05000000 -> 0.05
function fmt_cantidad($valor): string
{
    $texto = number_format((float)$valor, 8, '.', ',');
    return rtrim(rtrim($texto, '0'), '.');
}

// Ejecuta una compra o venta de forma atómica ("todo o nada").
function ejecutar_operacion(PDO $pdo, int $usuarioId, string $tipo, int $criptoId, string $cantidad, string $token): array
{
    // Precios frescos ANTES de abrir la transacción (el servicio abre la suya)
    precios_actualizar($pdo);

    $pdo->beginTransaction();
    try {
        // 1) Bloquear la fila del usuario: sus operaciones se ejecutan una por una
        $st = $pdo->prepare('SELECT estado, rol FROM usuarios WHERE id = ? FOR UPDATE');
        $st->execute([$usuarioId]);
        $u = $st->fetch();
        if (!$u || $u['estado'] !== 'activo' || $u['rol'] !== 'usuario') {
            throw new OperacionException('Tu cuenta no puede operar en este momento.');
        }

        // 2) Idempotencia
        $st = $pdo->prepare('SELECT usuario_id FROM transacciones WHERE token_operacion = ?');
        $st->execute([$token]);
        $previa = $st->fetch();
        if ($previa) {
            if ((int)$previa['usuario_id'] !== $usuarioId) {
                throw new OperacionException('Operación no válida.');
            }
            $pdo->rollBack();
            return ['duplicada' => true];
        }

        // 3) Precio y total salen de la BD, con DECIMAL exacto
        $st = $pdo->prepare(
            'SELECT simbolo, precio, ROUND(precio * CAST(? AS DECIMAL(18,8)), 2) AS total
               FROM criptomonedas WHERE id = ?'
        );
        $st->execute([$cantidad, $criptoId]);
        $c = $st->fetch();
        if (!$c) {
            throw new OperacionException('Moneda no válida.');
        }
        $total = $c['total'];
        if ((float)$total <= 0) {
            throw new OperacionException('El monto de la operación es demasiado pequeño.');
        }
        $cumpleMinimo = (float)$total >= 1.0;

        if ($tipo === 'compra') {
            if (!$cumpleMinimo) {
                throw new OperacionException('El monto mínimo por compra es $1.00.');
            }

            // Descontar saldo 
            $upd = $pdo->prepare(
                'UPDATE usuarios SET saldo = saldo - CAST(? AS DECIMAL(18,2))
                  WHERE id = ? AND saldo >= CAST(? AS DECIMAL(18,2))'
            );
            $upd->execute([$total, $usuarioId, $total]);
            if ($upd->rowCount() !== 1) {
                throw new OperacionException('Saldo insuficiente.');
            }

            $pdo->prepare(
                'INSERT INTO portafolio (usuario_id, cripto_id, cantidad)
                 VALUES (?, ?, CAST(? AS DECIMAL(18,8)))
                 ON DUPLICATE KEY UPDATE cantidad = cantidad + VALUES(cantidad)'
            )->execute([$usuarioId, $criptoId, $cantidad]);

        } else { // venta
            $st = $pdo->prepare(
                'SELECT cantidad = CAST(? AS DECIMAL(18,8)) AS es_todo
                   FROM portafolio WHERE usuario_id = ? AND cripto_id = ? FOR UPDATE'
            );
            $st->execute([$cantidad, $usuarioId, $criptoId]);
            $pos = $st->fetch();
            if (!$pos) {
                throw new OperacionException('No tienes esa moneda en tu portafolio.');
            }
            if (!$cumpleMinimo && !(int)$pos['es_todo']) {
                throw new OperacionException('El monto mínimo por venta es $1.00, salvo que vendas todo tu saldo de esa moneda.');
            }

            // Restar cantidad solo si alcanza
            $upd = $pdo->prepare(
                'UPDATE portafolio SET cantidad = cantidad - CAST(? AS DECIMAL(18,8))
                  WHERE usuario_id = ? AND cripto_id = ?
                    AND cantidad >= CAST(? AS DECIMAL(18,8))'
            );
            $upd->execute([$cantidad, $usuarioId, $criptoId, $cantidad]);
            if ($upd->rowCount() !== 1) {
                throw new OperacionException('No tienes suficiente cantidad para vender.');
            }

            $pdo->prepare('UPDATE usuarios SET saldo = saldo + CAST(? AS DECIMAL(18,2)) WHERE id = ?')
                ->execute([$total, $usuarioId]);
        }

        // 4) Registrar la transacción en el historial
        $pdo->prepare(
            'INSERT INTO transacciones
                (usuario_id, cripto_id, tipo, cantidad, precio_unitario, total, token_operacion)
             VALUES (?, ?, ?, CAST(? AS DECIMAL(18,8)), ?, ?, ?)'
        )->execute([$usuarioId, $criptoId, $tipo, $cantidad, $c['precio'], $total, $token]);

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }

    $st = $pdo->prepare('SELECT saldo FROM usuarios WHERE id = ?');
    $st->execute([$usuarioId]);

    return [
        'duplicada' => false,
        'tipo'      => $tipo,
        'simbolo'   => $c['simbolo'],
        'cantidad'  => $cantidad,
        'precio'    => $c['precio'],
        'total'     => $total,
        'saldo'     => $st->fetchColumn(),
    ];
}