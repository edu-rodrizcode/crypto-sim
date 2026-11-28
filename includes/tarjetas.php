<?php
// Quita espacios y guiones del número de tarjeta
function tarjeta_limpiar_numero(string $n): string
{
    return preg_replace('/[\s-]+/', '', $n);
}

// Detecta la marca por el prefijo y el largo (Visa y Mastercard)
function tarjeta_marca(string $n): ?string
{
    if (preg_match('/^4\d{15}$/', $n)) {
        return 'Visa';
    }
    if (preg_match('/^(5[1-5]\d{14}|2(22[1-9]|2[3-9]\d|[3-6]\d{2}|7[01]\d|720)\d{12})$/', $n)) {
        return 'Mastercard';
    }
    return null;
}

// Algoritmo de Luhn: detecta errores de digitación en el número
function tarjeta_luhn_valido(string $n): bool
{
    $suma = 0;
    $alterna = false;
    for ($i = strlen($n) - 1; $i >= 0; $i--) {
        $d = (int)$n[$i];
        if ($alterna) {
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $suma += $d;
        $alterna = !$alterna;
    }
    return $suma % 10 === 0;
}

// Formato MM/AA; vale hasta el último día del mes indicado
function tarjeta_vencimiento_valido(string $v): bool
{
    if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $v, $m)) {
        return false;
    }
    $anio = 2000 + (int)$m[2];
    $mes = (int)$m[1];
    $actual = (int)date('Y') * 12 + (int)date('n');
    return ($anio * 12 + $mes) >= $actual && $anio <= (int)date('Y') + 20;
}