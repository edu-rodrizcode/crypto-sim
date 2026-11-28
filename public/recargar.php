<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';
require __DIR__ . '/../includes/tarjetas.php';

$usuario = requerir_login($pdo);
if ($usuario['rol'] !== 'usuario') {
    header('Location: ' . BASE_URL . 'dashboard.php');
    exit;
}
$uid = (int)$usuario['id'];

const RECARGA_MIN = 1;
const RECARGA_MAX = 5000;
const TARJETA_RECHAZADA = '4000000000000002';   // número de prueba que simula un rechazo

function texto(string $campo): string
{
    return (isset($_POST[$campo]) && is_string($_POST[$campo])) ? $_POST[$campo] : '';
}

// ---- Eliminar tarjeta (baja lógica) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && texto('accion') === 'eliminar_tarjeta') {
    csrf_validar();
    $idEliminar = ctype_digit(texto('tarjeta_id')) ? (int)texto('tarjeta_id') : 0;

    $st = $pdo->prepare("UPDATE tarjetas SET estado = 'eliminada' WHERE id = ? AND usuario_id = ? AND estado = 'activa'");
    $st->execute([$idEliminar, $uid]);

    if ($st->rowCount() === 1) {
        $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
            ->execute([$uid, 'tarjeta_eliminada', $_SERVER['REMOTE_ADDR'] ?? null]);
        $_SESSION['exito'] = 'Tarjeta eliminada. Tu historial de recargas se conserva.';
    } else {
        $_SESSION['error_flash'] = 'No se pudo eliminar la tarjeta.';
    }
    header('Location: ' . BASE_URL . 'recargar.php');
    exit;
}

$errores = [];
$titular = '';
$vencimiento = '';
$monto = '';
$tarjetaSel = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validar();

    // Token de un solo uso: evita enviar el mismo formulario dos veces
    $tokenForm = texto('token_form');
    $tokenSesion = $_SESSION['token_recarga'] ?? '';
    unset($_SESSION['token_recarga']);

    if ($tokenSesion === '' || !hash_equals($tokenSesion, $tokenForm)) {
        $errores[] = 'El formulario ya fue enviado o expiró. Vuelve a intentarlo.';
    } else {
        $cvv = trim(texto('cvv'));
        $monto = trim(texto('monto'));
        $tarjetaSel = ctype_digit(texto('tarjeta_id')) ? (int)texto('tarjeta_id') : 0;

        $numero = '';
        $marca = null;
        $ultimos4 = '';
        $tarjetaId = null;

        if ($tarjetaSel > 0) {
            $st = $pdo->prepare("SELECT id, marca, ultimos4, vencimiento FROM tarjetas WHERE id = ? AND usuario_id = ? AND estado = 'activa'");
            $st->execute([$tarjetaSel, $uid]);
            $guardada = $st->fetch();

            if (!$guardada) {
                $errores[] = 'La tarjeta seleccionada no es válida.';
            } elseif (!tarjeta_vencimiento_valido($guardada['vencimiento'])) {
                $errores[] = 'La tarjeta seleccionada está vencida. Usa una tarjeta nueva.';
            } else {
                $tarjetaId = (int)$guardada['id'];
                $marca = $guardada['marca'];
                $ultimos4 = $guardada['ultimos4'];
            }
        } else {
            $limpio = preg_replace('/\s+/u', ' ', texto('titular')) ?? '';
            $titular = mb_strtoupper(trim($limpio), 'UTF-8');
            $numero = tarjeta_limpiar_numero(texto('numero'));
            $vencimiento = trim(texto('vencimiento'));

            if (!preg_match('/^[\p{L} .\'-]{2,100}$/u', $titular)) {
                $errores[] = 'Ingresa el nombre del titular tal como aparece en la tarjeta.';
            }
            $marca = tarjeta_marca($numero);
            if ($marca === null || !tarjeta_luhn_valido($numero)) {
                $errores[] = 'Número de tarjeta no válido. Solo se aceptan Visa y Mastercard.';
            }
            if (!tarjeta_vencimiento_valido($vencimiento)) {
                $errores[] = 'Fecha de vencimiento no válida o tarjeta vencida (formato MM/AA).';
            }
            $ultimos4 = substr($numero, -4);
        }

        // Validaciones comunes
        if (!preg_match('/^\d{3}$/', $cvv)) {
            $errores[] = 'El CVV debe tener 3 dígitos.';
        }
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $monto)
            || (float)$monto < RECARGA_MIN || (float)$monto > RECARGA_MAX) {
            $errores[] = 'El monto debe estar entre $1.00 y $5,000.00.';
        }

        if (!$errores) {
            $montoSql = number_format((float)$monto, 2, '.', '');

            if ($tarjetaId === null && $numero === TARJETA_RECHAZADA) {
                $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
                    ->execute([$uid, 'recarga_rechazada', $_SERVER['REMOTE_ADDR'] ?? null]);
                $errores[] = 'La tarjeta fue rechazada por el emisor (simulación).';
            } else {
                try {
                    $pdo->beginTransaction();

                    $st = $pdo->prepare("SELECT id FROM usuarios WHERE id = ? AND rol = 'usuario' AND estado = 'activo' FOR UPDATE");
                    $st->execute([$uid]);
                    if (!$st->fetch()) {
                        throw new RuntimeException('Cuenta no disponible');
                    }

                    if ($tarjetaId === null) {
                        $st = $pdo->prepare('SELECT id, estado FROM tarjetas WHERE usuario_id = ? AND marca = ? AND ultimos4 = ? AND vencimiento = ? ORDER BY id LIMIT 1');
                        $st->execute([$uid, $marca, $ultimos4, $vencimiento]);
                        $existente = $st->fetch();

                        if ($existente) {
                            $tarjetaId = (int)$existente['id'];
                            if ($existente['estado'] !== 'activa') {
                                $pdo->prepare("UPDATE tarjetas SET estado = 'activa', titular = ? WHERE id = ?")
                                    ->execute([$titular, $tarjetaId]);
                            }
                        } else {
                            $pdo->prepare('INSERT INTO tarjetas (usuario_id, marca, ultimos4, titular, vencimiento) VALUES (?, ?, ?, ?, ?)')
                                ->execute([$uid, $marca, $ultimos4, $titular, $vencimiento]);
                            $tarjetaId = (int)$pdo->lastInsertId();
                        }
                    }

                    $pdo->prepare('INSERT INTO recargas (usuario_id, tarjeta_id, monto) VALUES (?, ?, ?)')
                        ->execute([$uid, $tarjetaId, $montoSql]);
                    $pdo->prepare('UPDATE usuarios SET saldo = saldo + CAST(? AS DECIMAL(18,2)) WHERE id = ?')
                        ->execute([$montoSql, $uid]);
                    $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
                        ->execute([$uid, 'recarga', $_SERVER['REMOTE_ADDR'] ?? null]);

                    $pdo->commit();

                    $_SESSION['exito'] = 'Recarga exitosa: $' . number_format((float)$monto, 2)
                        . ' acreditados con tu ' . $marca . ' terminada en ' . $ultimos4 . '.';
                    header('Location: ' . BASE_URL . 'recargar.php');
                    exit;
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log($ex->getMessage());
                    $errores[] = 'No se pudo procesar la recarga. Intenta de nuevo.';
                }
            }
        }
    }
}

$_SESSION['token_recarga'] = bin2hex(random_bytes(16));
$tokenForm = $_SESSION['token_recarga'];

$exito = $_SESSION['exito'] ?? '';
unset($_SESSION['exito']);
$errorFlash = $_SESSION['error_flash'] ?? '';
unset($_SESSION['error_flash']);

$st = $pdo->prepare("SELECT id, marca, ultimos4, titular, vencimiento FROM tarjetas WHERE usuario_id = ? AND estado = 'activa' ORDER BY id DESC");
$st->execute([$uid]);
$tarjetas = $st->fetchAll();

$st = $pdo->prepare(
    'SELECT r.monto, r.fecha, t.marca, t.ultimos4, t.estado AS tarjeta_estado
       FROM recargas r JOIN tarjetas t ON t.id = r.tarjeta_id
      WHERE r.usuario_id = ? ORDER BY r.id DESC LIMIT 5'
);
$st->execute([$uid]);
$recargas = $st->fetchAll();

$titulo = 'Recargar saldo';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card card-vidrio aparece">
      <div class="card-body p-4">
        <h1 class="h4 mb-1">Recargar saldo</h1>
        <p class="text-suave small">Saldo actual: <strong class="text-body">$<?= number_format((float)$usuario['saldo'], 2) ?></strong></p>

        <div class="alert alert-warning py-2 small">
          Simulación educativa: usa solo tarjetas de prueba y <strong>no ingreses los datos de una tarjeta real</strong>.
          Visa <code>4242 4242 4242 4242</code> · Mastercard <code>5555 5555 5555 4444</code> ·
          Rechazo simulado <code>4000 0000 0000 0002</code>. Usa un vencimiento futuro y cualquier CVV de 3 dígitos.
        </div>

        <?php if ($exito): ?>
          <div class="alert alert-success py-2" id="msg-exito"><?= e($exito) ?></div>
        <?php endif; ?>
        <?php if ($errorFlash): ?>
          <div class="alert alert-danger py-2"><?= e($errorFlash) ?></div>
        <?php endif; ?>
        <?php foreach ($errores as $err): ?>
          <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>
        <div class="alert alert-danger py-2 d-none" id="err-cliente"></div>

        <form method="post" id="form-recarga" autocomplete="off" novalidate>
          <?= csrf_campo() ?>
          <input type="hidden" name="token_form" value="<?= e($tokenForm) ?>">

          <?php if ($tarjetas): ?>
          <div class="mb-3">
            <label class="form-label" for="tarjeta_id">Tarjeta</label>
            <select class="form-select" id="tarjeta_id" name="tarjeta_id">
              <option value="0">Usar una tarjeta nueva</option>
              <?php foreach ($tarjetas as $t): ?>
                <option value="<?= (int)$t['id'] ?>"
                        data-marca="<?= e($t['marca']) ?>" data-ult4="<?= e($t['ultimos4']) ?>"
                        data-titular="<?= e($t['titular']) ?>" data-venc="<?= e($t['vencimiento']) ?>"
                        <?= $tarjetaSel === (int)$t['id'] ? 'selected' : '' ?>>
                  <?= e($t['marca']) ?> •••• <?= e($t['ultimos4']) ?> · <?= e($t['titular']) ?> · vence <?= e($t['vencimiento']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>

          <div id="campos-nueva">
            <div class="mb-3">
              <label class="form-label" for="titular">Titular</label>
              <input type="text" class="form-control" id="titular" name="titular" maxlength="100" autocomplete="off" required value="<?= e($titular) ?>">
            </div>
            <div class="mb-3">
              <label class="form-label" for="numero">Número de tarjeta</label>
              <input type="text" class="form-control" id="numero" name="numero" inputmode="numeric" maxlength="19" autocomplete="off" placeholder="4242 4242 4242 4242" required>
            </div>
            <div class="mb-3">
              <label class="form-label" for="vencimiento">Vencimiento</label>
              <input type="text" class="form-control" id="vencimiento" name="vencimiento" inputmode="numeric" maxlength="5" autocomplete="off" placeholder="MM/AA" required value="<?= e($vencimiento) ?>">
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label" for="cvv">CVV</label>
            <input type="password" class="form-control" id="cvv" name="cvv" inputmode="numeric" maxlength="3" autocomplete="off" placeholder="•••" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="monto">Monto a recargar (USD)</label>
            <div class="input-group">
              <span class="input-group-text">$</span>
              <input type="text" class="form-control" id="monto" name="monto" inputmode="decimal" autocomplete="off" placeholder="100.00" required value="<?= e($monto) ?>">
            </div>
            <div class="form-text">Entre $1.00 y $5,000.00 por recarga.</div>
          </div>
          <button class="btn btn-primary w-100" id="btn-recargar">Recargar</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="tarjeta-visual mb-4 aparece">
      <div class="d-flex justify-content-between align-items-center">
        <span class="tv-chip"></span>
        <span class="fw-bold" id="tv-marca">TARJETA</span>
      </div>
      <div class="tv-numero" id="tv-numero">•••• •••• •••• ••••</div>
      <div class="d-flex justify-content-between">
        <div><div class="tv-et">Titular</div><div id="tv-titular">NOMBRE APELLIDO</div></div>
        <div class="text-end"><div class="tv-et">Vence</div><div id="tv-venc">MM/AA</div></div>
      </div>
    </div>

    <div class="card card-vidrio mb-3 aparece">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-credit-card"></i> Mis tarjetas</h2>
        <?php if (!$tarjetas): ?>
          <p class="text-suave small mb-0">Aún no tienes tarjetas guardadas. Solo guardamos la marca, los últimos 4 dígitos, el titular y el vencimiento.</p>
        <?php else: ?>
          <ul class="list-unstyled mb-0 small">
          <?php foreach ($tarjetas as $t): ?>
            <li class="d-flex justify-content-between align-items-center py-2 gap-2">
              <div>
                <div class="fw-semibold"><?= e($t['marca']) ?> •••• <?= e($t['ultimos4']) ?></div>
                <div class="text-suave"><?= e($t['titular']) ?> · vence <?= e($t['vencimiento']) ?></div>
              </div>
              <form method="post" class="m-0 form-eliminar">
                <?= csrf_campo() ?>
                <input type="hidden" name="accion" value="eliminar_tarjeta">
                <input type="hidden" name="tarjeta_id" value="<?= (int)$t['id'] ?>">
                <button class="btn btn-outline-danger btn-sm" aria-label="Eliminar tarjeta <?= e($t['marca']) ?> terminada en <?= e($t['ultimos4']) ?>">
                  <i class="bi bi-trash"></i>
                </button>
              </form>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <div class="card card-vidrio aparece">
      <div class="card-body">
        <h2 class="h6 mb-3"><i class="bi bi-clock-history"></i> Últimas recargas</h2>
        <?php if (!$recargas): ?>
          <p class="text-suave small mb-0">Sin recargas todavía.</p>
        <?php else: ?>
          <ul class="list-unstyled mb-0 small">
          <?php foreach ($recargas as $r): ?>
            <li class="d-flex justify-content-between py-1">
              <span>
                <?= e(date('d/m/Y H:i', strtotime($r['fecha']))) ?> · <?= e($r['marca']) ?> •••• <?= e($r['ultimos4']) ?>
                <?php if ($r['tarjeta_estado'] === 'eliminada'): ?><span class="text-suave">(eliminada)</span><?php endif; ?>
              </span>
              <span class="fw-semibold sube">+$<?= number_format((float)$r['monto'], 2) ?></span>
            </li>
          <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const form = document.getElementById('form-recarga');
  const selTarjeta = document.getElementById('tarjeta_id');
  const camposNueva = document.getElementById('campos-nueva');
  const numero = document.getElementById('numero');
  const venc = document.getElementById('vencimiento');
  const cvv = document.getElementById('cvv');
  const monto = document.getElementById('monto');
  const titular = document.getElementById('titular');
  const boton = document.getElementById('btn-recargar');
  const errCliente = document.getElementById('err-cliente');
  const msgExito = document.getElementById('msg-exito');

  const tvMarca = document.getElementById('tv-marca');
  const tvNumero = document.getElementById('tv-numero');
  const tvTitular = document.getElementById('tv-titular');
  const tvVenc = document.getElementById('tv-venc');

  function usandoGuardada() {
    return selTarjeta !== null && selTarjeta.value !== '0';
  }

  function luhn(n) {
    let suma = 0, alterna = false;
    for (let i = n.length - 1; i >= 0; i--) {
      let d = parseInt(n[i], 10);
      if (alterna) { d *= 2; if (d > 9) d -= 9; }
      suma += d;
      alterna = !alterna;
    }
    return suma % 10 === 0;
  }

  numero.addEventListener('input', function () {
    const d = numero.value.replace(/\D/g, '').slice(0, 16);
    numero.value = d.replace(/(.{4})/g, '$1 ').trim();
    let marca = 'TARJETA';
    if (/^4/.test(d)) marca = 'VISA';
    else if (/^(5[1-5]|2[2-7])/.test(d)) marca = 'MASTERCARD';
    tvMarca.textContent = marca;
    tvNumero.textContent = (d + '••••••••••••••••').slice(0, 16).replace(/(.{4})/g, '$1 ').trim();
  });

  venc.addEventListener('input', function () {
    let d = venc.value.replace(/\D/g, '').slice(0, 4);
    if (d.length >= 3) d = d.slice(0, 2) + '/' + d.slice(2);
    venc.value = d;
    tvVenc.textContent = d || 'MM/AA';
  });

  titular.addEventListener('input', function () {
    tvTitular.textContent = titular.value.toUpperCase() || 'NOMBRE APELLIDO';
  });

  function aplicarModo() {
    const guardada = usandoGuardada();
    camposNueva.classList.toggle('d-none', guardada);
    [titular, numero, venc].forEach(function (el) { el.disabled = guardada; });

    if (guardada) {
      const o = selTarjeta.options[selTarjeta.selectedIndex];
      tvMarca.textContent = o.dataset.marca.toUpperCase();
      tvNumero.textContent = '•••• •••• •••• ' + o.dataset.ult4;
      tvTitular.textContent = o.dataset.titular.toUpperCase();
      tvVenc.textContent = o.dataset.venc;
    } else {
      numero.dispatchEvent(new Event('input'));
      venc.dispatchEvent(new Event('input'));
      titular.dispatchEvent(new Event('input'));
    }
  }

  if (selTarjeta) selTarjeta.addEventListener('change', aplicarModo);
  aplicarModo();

  document.querySelectorAll('.form-eliminar').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!confirm('¿Eliminar esta tarjeta? Tu historial de recargas se conserva.')) {
        ev.preventDefault();
      }
    });
  });

  form.addEventListener('submit', function (ev) {
    const m = parseFloat(monto.value);
    let msg = '';

    if (usandoGuardada()) {
      if (!/^\d{3}$/.test(cvv.value)) msg = 'El CVV debe tener 3 dígitos.';
      else if (!(m >= 1 && m <= 5000)) msg = 'El monto debe estar entre $1 y $5,000.';
    } else {
      const d = numero.value.replace(/\D/g, '');
      if (titular.value.trim().length < 2) msg = 'Ingresa el nombre del titular.';
      else if (d.length !== 16 || !luhn(d)) msg = 'Revisa el número de tarjeta.';
      else if (!/^(0[1-9]|1[0-2])\/\d{2}$/.test(venc.value)) msg = 'El vencimiento debe tener el formato MM/AA.';
      else if (!/^\d{3}$/.test(cvv.value)) msg = 'El CVV debe tener 3 dígitos.';
      else if (!(m >= 1 && m <= 5000)) msg = 'El monto debe estar entre $1 y $5,000.';
    }

    if (msg) {
      ev.preventDefault();
      if (msgExito) msgExito.classList.add('d-none');
      errCliente.textContent = msg;
      errCliente.classList.remove('d-none');
      return;
    }
    errCliente.classList.add('d-none');
    boton.disabled = true;
    boton.textContent = 'Procesando…';
  });
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>