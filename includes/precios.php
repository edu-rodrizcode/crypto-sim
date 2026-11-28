<?php
require_once __DIR__ . '/../config/api.php';

// Consulta a CoinGecko los precios en USD. Devuelve un arreglo o null si falla.
function precios_consultar_api(array $ids): ?array
{
    $url = 'https://api.coingecko.com/api/v3/simple/price?vs_currencies=usd&ids='
         . implode(',', array_map('rawurlencode', $ids));

    $cabeceras = ['Accept: application/json'];
    if (COINGECKO_API_KEY !== '') {
        $cabeceras[] = 'x-cg-demo-api-key: ' . COINGECKO_API_KEY;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_USERAGENT      => 'CryptoSim/1.0 (proyecto academico UMG)',
        CURLOPT_HTTPHEADER     => $cabeceras,
    ]);
    $cuerpo = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $fallo  = curl_error($ch);

    if ($cuerpo === false || $codigo !== 200) {
        error_log("CoinGecko: HTTP $codigo $fallo " . substr((string)$cuerpo, 0, 200));
        return null;
    }
    $datos = json_decode($cuerpo, true);
    return is_array($datos) ? $datos : null;
}

function precios_vencidos(PDO $pdo): bool
{
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM criptomonedas WHERE actualizado_en <= NOW() - INTERVAL ? SECOND'
    );
    $st->execute([PRECIOS_CACHE_SEGUNDOS]);
    return (int)$st->fetchColumn() > 0;
}

// Refresca precios vencidos. Si la API falla, usa el respaldo simulado.
function precios_actualizar(PDO $pdo): void
{
    if (!precios_vencidos($pdo)) {
        return;
    }

    $obtenido = (int)$pdo->query("SELECT GET_LOCK('cryptosim_precios', 0)")->fetchColumn();
    if ($obtenido !== 1) {
        return;
    }

    try {
        if (!precios_vencidos($pdo)) {
            return;
        }

        $monedas = $pdo->query('SELECT id, coingecko_id, precio FROM criptomonedas')->fetchAll();
        $api = precios_consultar_api(array_column($monedas, 'coingecko_id'));

        $upd = $pdo->prepare(
            'UPDATE criptomonedas
                SET precio_anterior = IF(precio <> CAST(? AS DECIMAL(18,8)), precio, precio_anterior),
                    precio = ?, fuente = ?, actualizado_en = NOW()
              WHERE id = ?'
        );

        $pdo->beginTransaction();
        foreach ($monedas as $m) {
            $nuevo = $api[$m['coingecko_id']]['usd'] ?? null;

            if (is_numeric($nuevo) && (float)$nuevo > 0) {
                $precio = (float)$nuevo;
                $fuente = 'coingecko';
            } else {
                $variacion = mt_rand(-200, 200) / 10000;          // ±2 %
                $precio = max(0.00000001, (float)$m['precio'] * (1 + $variacion));
                $fuente = 'simulado';
            }

            $texto = number_format($precio, 8, '.', '');
            $upd->execute([$texto, $texto, $fuente, $m['id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('cryptosim_precios')")->fetchColumn();
    }
}

// Actualiza y devuelve las monedas con su precio actual.
function precios_obtener(PDO $pdo): array
{
    precios_actualizar($pdo);
    return $pdo->query(
        'SELECT id, nombre, simbolo, precio, precio_anterior, fuente, actualizado_en
           FROM criptomonedas ORDER BY id'
    )->fetchAll();
}

// Variación porcentual entre el precio anterior y el actual (solo para mostrar).
function precios_variacion(array $m): float
{
    $anterior = (float)$m['precio_anterior'];
    $actual   = (float)$m['precio'];
    return $anterior > 0 ? round(($actual - $anterior) / $anterior * 100, 2) : 0.0;
}

function fmt_precio($valor): string
{
    $v = (float)$valor;
    return '$' . number_format($v, $v >= 1 ? 2 : 4);
}

function fmt_variacion(float $v): string
{
    if ($v > 0) return '▲ +' . number_format($v, 2) . '%';
    if ($v < 0) return '▼ ' . number_format($v, 2) . '%';
    return '— 0.00%';
}