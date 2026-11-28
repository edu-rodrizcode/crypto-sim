<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';
require __DIR__ . '/../includes/precios.php';

$usuario = requerir_login($pdo);
$esAdmin = $usuario['rol'] === 'admin';

$monedas = precios_obtener($pdo);

$tenencias = [];
if (!$esAdmin) {
    $st = $pdo->prepare('SELECT cripto_id, cantidad FROM portafolio WHERE usuario_id = ? AND cantidad > 0');
    $st->execute([$usuario['id']]);
    foreach ($st->fetchAll() as $f) {
        $tenencias[(int)$f['cripto_id']] = $f['cantidad'];
    }
}

$valorPortafolio = 0.0;
foreach ($monedas as $m) {
    $valorPortafolio += (float)($tenencias[(int)$m['id']] ?? 0) * (float)$m['precio'];
}
$saldo = (float)$usuario['saldo'];
$patrimonio = $saldo + $valorPortafolio;
$hayRespaldo = in_array('simulado', array_column($monedas, 'fuente'), true);

$titulo = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div id="panel" data-saldo="<?= e($saldo) ?>" data-url="<?= e(BASE_URL . 'api/precios.php') ?>">

  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h3 m-0">Hola, <span class="degradado-marca"><?= e($usuario['nombre']) ?></span></h1>
    <div class="small text-suave">
      <span id="fuente" class="badge <?= $hayRespaldo ? 'text-bg-warning' : 'text-bg-success' ?>">
        <?= $hayRespaldo ? 'Precios simulados' : 'Precios en vivo' ?>
      </span>
      <span class="ms-2">Actualizado: <span id="actualizado"><?= e(substr($monedas[0]['actualizado_en'] ?? '', 11, 8)) ?></span></span>
    </div>
  </div>

  <?php if ($esAdmin): ?>
    <div class="alert alert-info">
      Estás en una cuenta de administrador: puedes consultar el mercado, pero no operar.
      El panel de administración estará disponible próximamente.
    </div>
  <?php else: ?>
    <div class="row g-3 mb-4">
      <div class="col-md-4 aparece">
        <div class="card card-vidrio h-100"><div class="card-body">
          <div class="text-suave small"><i class="bi bi-wallet2"></i> Saldo disponible</div>
          <div class="display-6 fw-bold contador" data-valor="<?= e($saldo) ?>">$<?= number_format($saldo, 2) ?></div>
        </div></div>
      </div>
      <div class="col-md-4 aparece">
        <div class="card card-vidrio h-100"><div class="card-body">
          <div class="text-suave small"><i class="bi bi-pie-chart"></i> Valor del portafolio</div>
          <div class="display-6 fw-bold contador" id="valor-portafolio" data-valor="<?= e($valorPortafolio) ?>">$<?= number_format($valorPortafolio, 2) ?></div>
        </div></div>
      </div>
      <div class="col-md-4 aparece">
        <div class="card card-vidrio h-100"><div class="card-body">
          <div class="text-suave small"><i class="bi bi-graph-up-arrow"></i> Patrimonio total</div>
          <div class="display-6 fw-bold degradado-marca contador" id="patrimonio" data-valor="<?= e($patrimonio) ?>">$<?= number_format($patrimonio, 2) ?></div>
        </div></div>
      </div>
    </div>
  <?php endif; ?>

  <div class="card card-vidrio mb-4 aparece">
    <div class="card-body">
      <h2 class="h5 mb-3"><i class="bi bi-activity"></i> Mercado</h2>
      <div class="table-responsive">
        <table class="table tabla-cripto align-middle mb-0" id="tabla-precios">
          <thead>
            <tr>
              <th>Moneda</th>
              <th class="text-end">Precio (USD)</th>
              <th class="text-end">Variación</th>
              <?php if (!$esAdmin): ?><th class="text-end">Acciones</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($monedas as $m):
              $v = precios_variacion($m);
              $clase = $v > 0 ? 'sube' : ($v < 0 ? 'baja' : 'text-suave');
          ?>
            <tr data-simbolo="<?= e($m['simbolo']) ?>">
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="icono-moneda moneda-<?= e(strtolower($m['simbolo'])) ?>"><?= e($m['simbolo']) ?></span>
                  <span class="fw-semibold"><?= e($m['nombre']) ?></span>
                </div>
              </td>
              <td class="text-end fw-semibold celda-precio" data-precio="<?= e($m['precio']) ?>"><?= fmt_precio($m['precio']) ?></td>
              <td class="text-end celda-var <?= $clase ?>"><?= fmt_variacion($v) ?></td>
              <?php if (!$esAdmin): ?>
              <td class="text-end text-nowrap">
                <button type="button" class="btn btn-primary btn-sm btn-operar"
                        data-accion="compra" data-id="<?= (int)$m['id'] ?>"
                        data-simbolo="<?= e($m['simbolo']) ?>" data-nombre="<?= e($m['nombre']) ?>">Comprar</button>
                <button type="button" class="btn btn-outline-light btn-sm btn-operar"
                        data-accion="venta" data-id="<?= (int)$m['id'] ?>"
                        data-simbolo="<?= e($m['simbolo']) ?>" data-nombre="<?= e($m['nombre']) ?>"
                        data-disponible="<?= e($tenencias[(int)$m['id']] ?? '0') ?>"
                        <?= isset($tenencias[(int)$m['id']]) ? '' : 'disabled title="No tienes esta moneda"' ?>>Vender</button>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php if (!$esAdmin): ?>
  <div class="card card-vidrio aparece">
    <div class="card-body">
      <h2 class="h5 mb-3"><i class="bi bi-briefcase"></i> Mi portafolio</h2>
      <?php if (!$tenencias): ?>
        <p class="text-suave mb-0">Aún no tienes criptomonedas en tu portafolio.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table tabla-cripto align-middle mb-0" id="tabla-portafolio">
          <thead>
            <tr><th>Moneda</th><th class="text-end">Cantidad</th><th class="text-end">Valor actual</th></tr>
          </thead>
          <tbody>
          <?php foreach ($monedas as $m):
              if (!isset($tenencias[(int)$m['id']])) continue;
              $cant = $tenencias[(int)$m['id']];
              $valor = (float)$cant * (float)$m['precio'];
          ?>
            <tr data-simbolo="<?= e($m['simbolo']) ?>" data-cantidad="<?= e($cant) ?>">
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="icono-moneda moneda-<?= e(strtolower($m['simbolo'])) ?>"><?= e($m['simbolo']) ?></span>
                  <span class="fw-semibold"><?= e($m['nombre']) ?></span>
                </div>
              </td>
              <td class="text-end"><?= e(rtrim(rtrim(number_format((float)$cant, 8, '.', ','), '0'), '.')) ?></td>
              <td class="text-end fw-semibold celda-valor">$<?= number_format($valor, 2) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php if (!$esAdmin): ?>
<div class="modal fade" id="modal-operar" tabindex="-1" aria-labelledby="modal-titulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="form-operar" action="<?= e(BASE_URL . 'api/operar.php') ?>" method="post" novalidate>
        <?= csrf_campo() ?>
        <input type="hidden" name="tipo" id="op-tipo">
        <input type="hidden" name="cripto_id" id="op-cripto">
        <input type="hidden" name="token_operacion" id="op-token">

        <div class="modal-header border-0">
          <h2 class="modal-title h5" id="modal-titulo"></h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>

        <div class="modal-body">
          <div id="op-formulario">
            <div class="small text-suave mb-2">Precio de referencia: <span id="op-precio" class="fw-semibold text-body"></span></div>
            <label class="form-label" for="op-cantidad">Cantidad</label>
            <div class="input-group mb-2">
              <input type="text" inputmode="decimal" class="form-control" id="op-cantidad" name="cantidad" autocomplete="off" placeholder="0.00000000">
              <span class="input-group-text" id="op-simbolo"></span>
              <button type="button" class="btn btn-outline-secondary" id="op-max">Máx.</button>
            </div>
            <div class="small text-suave">Total estimado: <span id="op-total" class="fw-semibold text-body">$0.00</span></div>
            <div class="small text-suave" id="op-disponible"></div>
            <div class="small text-suave mt-2">La operación se ejecuta al precio vigente en el servidor; puede diferir levemente del de referencia. Monto mínimo: $1.00.</div>
            <div class="alert alert-danger py-2 mt-3 mb-0 d-none" id="op-error"></div>
          </div>

          <div id="op-resultado" class="d-none text-center py-3">
            <i class="bi bi-check-circle-fill sube display-5"></i>
            <p class="mt-3 mb-0" id="op-resultado-texto"></p>
          </div>
        </div>

        <div class="modal-footer border-0">
          <button type="button" class="btn btn-outline-light" data-bs-dismiss="modal" id="op-cancelar">Cancelar</button>
          <button type="submit" class="btn btn-primary" id="op-confirmar">Confirmar</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
  const panel = document.getElementById('panel');
  const saldo = parseFloat(panel.dataset.saldo);
  const urlApi = panel.dataset.url;
  const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

  function fmtPrecio(v) {
    const d = v >= 1 ? 2 : 4;
    return '$' + v.toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  }
  function textoVariacion(v) {
    if (v > 0) return '▲ +' + v.toFixed(2) + '%';
    if (v < 0) return '▼ ' + v.toFixed(2) + '%';
    return '— 0.00%';
  }
  function destello(el, clase) {
    el.classList.remove('flash-sube', 'flash-baja');
    void el.offsetWidth;
    el.classList.add(clase);
  }
  function fijarMonto(el, valor) {
    el.dataset.valor = valor;
    el.textContent = usd.format(valor);
  }

  document.querySelectorAll('.contador').forEach(function (el) {
    const destino = parseFloat(el.dataset.valor);
    if (sinMovimiento) return;
    const inicio = performance.now();
    const duracion = 900;
    function paso(t) {
      const p = Math.min((t - inicio) / duracion, 1);
      const suave = 1 - Math.pow(1 - p, 3);
      el.textContent = usd.format(destino * suave);
      if (p < 1) requestAnimationFrame(paso);
    }
    requestAnimationFrame(paso);
  });

  async function refrescar() {
    if (document.hidden) return;
    try {
      const r = await fetch(urlApi, { credentials: 'same-origin', cache: 'no-store' });
      if (r.status === 401) { window.location.href = 'index.php'; return; }
      if (!r.ok) return;
      const datos = await r.json();
      if (!datos.ok) return;

      const precios = {};
      let hayRespaldo = false;

      datos.monedas.forEach(function (m) {
        const precio = parseFloat(m.precio);
        precios[m.simbolo] = precio;
        if (m.fuente === 'simulado') hayRespaldo = true;

        const fila = document.querySelector('#tabla-precios tr[data-simbolo="' + CSS.escape(m.simbolo) + '"]');
        if (!fila) return;

        const celdaPrecio = fila.querySelector('.celda-precio');
        const anterior = parseFloat(celdaPrecio.dataset.precio);
        if (precio !== anterior) {
          celdaPrecio.textContent = fmtPrecio(precio);
          celdaPrecio.dataset.precio = m.precio;
          if (!sinMovimiento) destello(celdaPrecio, precio > anterior ? 'flash-sube' : 'flash-baja');
        }

        const celdaVar = fila.querySelector('.celda-var');
        celdaVar.textContent = textoVariacion(m.variacion);
        celdaVar.className = 'text-end celda-var ' + (m.variacion > 0 ? 'sube' : (m.variacion < 0 ? 'baja' : 'text-suave'));
      });

      let valor = 0;
      document.querySelectorAll('#tabla-portafolio tr[data-simbolo]').forEach(function (fila) {
        const p = precios[fila.dataset.simbolo];
        if (p === undefined) return;
        const v = parseFloat(fila.dataset.cantidad) * p;
        valor += v;
        fila.querySelector('.celda-valor').textContent = usd.format(v);
      });
      const elValor = document.getElementById('valor-portafolio');
      const elPatrimonio = document.getElementById('patrimonio');
      if (elValor && elPatrimonio) {
        fijarMonto(elValor, valor);
        fijarMonto(elPatrimonio, saldo + valor);
      }

      const badge = document.getElementById('fuente');
      badge.textContent = hayRespaldo ? 'Precios simulados' : 'Precios en vivo';
      badge.className = 'badge ' + (hayRespaldo ? 'text-bg-warning' : 'text-bg-success');
      if (datos.monedas.length) {
        document.getElementById('actualizado').textContent = datos.monedas[0].actualizado.slice(11, 19);
      }
    } catch (err) {
      // Sin conexión: se conservan los últimos precios mostrados
    }
  }

  setInterval(refrescar, 15000);
})();
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('modal-operar');
  if (!modalEl) return;

  const modal = new bootstrap.Modal(modalEl);
  const panel = document.getElementById('panel');
  const saldo = parseFloat(panel.dataset.saldo);
  const form = document.getElementById('form-operar');
  const cant = document.getElementById('op-cantidad');
  const confirmar = document.getElementById('op-confirmar');
  const cancelar = document.getElementById('op-cancelar');
  const errorEl = document.getElementById('op-error');
  const formulario = document.getElementById('op-formulario');
  const resultado = document.getElementById('op-resultado');
  const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

  let estado = null;
  let enviando = false;
  let hecho = false;

  function precioTxt(v) {
    const d = v >= 1 ? 2 : 4;
    return '$' + v.toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  }
  function recortar(s) { return s.includes('.') ? s.replace(/\.?0+$/, '') : s; }
  function nuevoToken() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = Array.from(b, function (x) { return x.toString(16).padStart(2, '0'); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }
  function precioActual() {
    const celda = document.querySelector('#tabla-precios tr[data-simbolo="' + CSS.escape(estado.simbolo) + '"] .celda-precio');
    return parseFloat(celda.dataset.precio);
  }
  function mostrarError(msg) {
    errorEl.textContent = msg;
    errorEl.classList.remove('d-none');
  }
  function actualizarTotal() {
    const c = parseFloat(cant.value.replace(',', '.'));
    document.getElementById('op-total').textContent = c > 0 ? usd.format(c * precioActual()) : '$0.00';
  }

  document.querySelectorAll('.btn-operar').forEach(function (btn) {
    btn.addEventListener('click', function () {
      estado = {
        accion: btn.dataset.accion,
        id: btn.dataset.id,
        simbolo: btn.dataset.simbolo,
        nombre: btn.dataset.nombre,
        disponible: btn.dataset.disponible || '0'
      };
      hecho = false;
      enviando = false;

      document.getElementById('modal-titulo').textContent = (estado.accion === 'compra' ? 'Comprar ' : 'Vender ') + estado.nombre;
      document.getElementById('op-tipo').value = estado.accion;
      document.getElementById('op-cripto').value = estado.id;
      document.getElementById('op-token').value = nuevoToken();
      document.getElementById('op-simbolo').textContent = estado.simbolo;
      document.getElementById('op-precio').textContent = precioTxt(precioActual());
      document.getElementById('op-max').classList.toggle('d-none', estado.accion !== 'venta');
      document.getElementById('op-disponible').textContent = estado.accion === 'compra'
        ? 'Saldo disponible: ' + usd.format(saldo)
        : 'Disponible para vender: ' + recortar(estado.disponible) + ' ' + estado.simbolo;

      cant.value = '';
      document.getElementById('op-total').textContent = '$0.00';
      errorEl.classList.add('d-none');
      formulario.classList.remove('d-none');
      resultado.classList.add('d-none');
      confirmar.classList.remove('d-none');
      confirmar.disabled = false;
      confirmar.textContent = 'Confirmar ' + (estado.accion === 'compra' ? 'compra' : 'venta');
      cancelar.textContent = 'Cancelar';
      modal.show();
    });
  });

  modalEl.addEventListener('shown.bs.modal', function () { cant.focus(); });
  modalEl.addEventListener('hidden.bs.modal', function () { if (hecho) window.location.reload(); });
  cant.addEventListener('input', actualizarTotal);
  document.getElementById('op-max').addEventListener('click', function () {
    cant.value = recortar(estado.disponible);
    actualizarTotal();
  });

  form.addEventListener('submit', async function (ev) {
    ev.preventDefault();
    if (enviando) return;

    const cantidad = cant.value.trim().replace(',', '.');
    if (!/^\d{1,9}(\.\d{1,8})?$/.test(cantidad) || !/[1-9]/.test(cantidad)) {
      mostrarError('Ingresa una cantidad válida (hasta 8 decimales).');
      return;
    }

    enviando = true;
    errorEl.classList.add('d-none');
    confirmar.disabled = true;
    confirmar.textContent = 'Procesando…';

    try {
      const datos = new FormData(form);
      datos.set('cantidad', cantidad);
      const r = await fetch(form.action, { method: 'POST', body: datos, credentials: 'same-origin' });
      if (r.status === 401) { window.location.href = 'index.php'; return; }
      const j = await r.json().catch(function () { return {}; });

      if (j.ok) {
        hecho = true;
        formulario.classList.add('d-none');
        resultado.classList.remove('d-none');
        confirmar.classList.add('d-none');
        cancelar.textContent = 'Cerrar';
        document.getElementById('op-resultado-texto').textContent = j.duplicada
          ? 'Esta operación ya estaba registrada. No se duplicó.'
          : (j.tipo === 'compra' ? 'Compraste ' : 'Vendiste ')
            + Number(j.cantidad).toLocaleString('en-US', { maximumFractionDigits: 8 }) + ' ' + j.simbolo
            + ' a ' + precioTxt(parseFloat(j.precio)) + ' c/u. Total: ' + usd.format(parseFloat(j.total))
            + '. Nuevo saldo: ' + usd.format(parseFloat(j.saldo)) + '.';
      } else {
        mostrarError(j.error || 'No se pudo completar la operación.');
        enviando = false;
        confirmar.disabled = false;
        confirmar.textContent = 'Confirmar ' + (estado.accion === 'compra' ? 'compra' : 'venta');
      }
    } catch (err) {
      mostrarError('Error de conexión. Verifica tu red e intenta de nuevo.');
      enviando = false;
      confirmar.disabled = false;
      confirmar.textContent = 'Confirmar ' + (estado.accion === 'compra' ? 'compra' : 'venta');
    }
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>