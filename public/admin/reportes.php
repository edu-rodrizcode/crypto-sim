<?php
require __DIR__ . '/../../config/db.php';
require __DIR__ . '/../../includes/seguridad.php';

function rep_usd($n): string
{
    return '$' . number_format((float)$n, 2);
}

function top_moneda(array $filas, string $campo): ?array
{
    $mejor = null;
    foreach ($filas as $f) {
        if ((float)$f[$campo] <= 0) {
            continue;
        }
        if ($mejor === null || (float)$f[$campo] > (float)$mejor[$campo]) {
            $mejor = $f;
        }
    }
    return $mejor;
}

$usuario = requerir_admin($pdo);

// Compras y ventas por moneda 
$monedas = $pdo->query(
    "SELECT c.nombre, c.simbolo,
            COUNT(CASE WHEN x.tipo = 'compra' THEN 1 END) AS n_compras,
            COALESCE(SUM(CASE WHEN x.tipo = 'compra' THEN x.total END), 0) AS monto_compras,
            COUNT(CASE WHEN x.tipo = 'venta' THEN 1 END) AS n_ventas,
            COALESCE(SUM(CASE WHEN x.tipo = 'venta' THEN x.total END), 0) AS monto_ventas
       FROM criptomonedas c
       LEFT JOIN (
            SELECT t.cripto_id, t.tipo, t.total
              FROM transacciones t JOIN usuarios u ON u.id = t.usuario_id
             WHERE u.rol = 'usuario'
       ) x ON x.cripto_id = c.id
      GROUP BY c.id, c.nombre, c.simbolo
      ORDER BY c.id"
)->fetchAll();

$masComprada = top_moneda($monedas, 'monto_compras');
$masVendida  = top_moneda($monedas, 'monto_ventas');

// Usuarios con más transacciones
$topUsuarios = $pdo->query(
    "SELECT u.id, u.nombre, COUNT(*) AS n, SUM(t.total) AS volumen
       FROM transacciones t JOIN usuarios u ON u.id = t.usuario_id
      WHERE u.rol = 'usuario'
      GROUP BY u.id, u.nombre
      ORDER BY n DESC, volumen DESC
      LIMIT 10"
)->fetchAll();

// Actividad de la plataforma en los últimos 14 días
$dias = [];
for ($i = 13; $i >= 0; $i--) {
    $dias[date('Y-m-d', strtotime("-$i day"))] = 0;
}
$filas = $pdo->query(
    "SELECT DATE(t.fecha) AS d, COUNT(*) AS n
       FROM transacciones t JOIN usuarios u ON u.id = t.usuario_id
      WHERE u.rol = 'usuario' AND t.fecha >= CURDATE() - INTERVAL 13 DAY
      GROUP BY DATE(t.fecha)"
)->fetchAll();
foreach ($filas as $f) {
    if (isset($dias[$f['d']])) {
        $dias[$f['d']] = (int)$f['n'];
    }
}

$totalOps = 0;
foreach ($monedas as $m) {
    $totalOps += (int)$m['n_compras'] + (int)$m['n_ventas'];
}

$datos = [
    'monedas' => [
        'labels'  => array_column($monedas, 'simbolo'),
        'compras' => array_map(fn($m) => (float)$m['monto_compras'], $monedas),
        'ventas'  => array_map(fn($m) => (float)$m['monto_ventas'], $monedas),
    ],
    'usuarios' => [
        'labels'  => array_map(fn($u) => $u['nombre'] . ' (#' . $u['id'] . ')', $topUsuarios),
        'valores' => array_map(fn($u) => (int)$u['n'], $topUsuarios),
    ],
    'dias' => [
        'labels'  => array_map(fn($k) => date('d/m', strtotime($k)), array_keys($dias)),
        'valores' => array_values($dias),
    ],
];

$titulo = 'Reportes de administración';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-4">Reportes de administración</h1>

<div class="row g-3 mb-4">
  <div class="col-md-4 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-arrow-down-circle"></i> Moneda más comprada</div>
      <?php if ($masComprada): ?>
        <div class="h3 fw-bold mb-0"><?= e($masComprada['nombre']) ?> <span class="text-suave h6">(<?= e($masComprada['simbolo']) ?>)</span></div>
        <div class="small text-suave"><?= rep_usd($masComprada['monto_compras']) ?> en <?= (int)$masComprada['n_compras'] ?> compra(s)</div>
      <?php else: ?>
        <div class="text-suave">Sin compras registradas</div>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-md-4 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-arrow-up-circle"></i> Moneda más vendida</div>
      <?php if ($masVendida): ?>
        <div class="h3 fw-bold mb-0"><?= e($masVendida['nombre']) ?> <span class="text-suave h6">(<?= e($masVendida['simbolo']) ?>)</span></div>
        <div class="small text-suave"><?= rep_usd($masVendida['monto_ventas']) ?> en <?= (int)$masVendida['n_ventas'] ?> venta(s)</div>
      <?php else: ?>
        <div class="text-suave">Sin ventas registradas</div>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-md-4 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-trophy"></i> Usuario más activo</div>
      <?php if ($topUsuarios): ?>
        <div class="h3 fw-bold mb-0"><?= e($topUsuarios[0]['nombre']) ?> <span class="text-suave h6">(#<?= (int)$topUsuarios[0]['id'] ?>)</span></div>
        <div class="small text-suave"><?= (int)$topUsuarios[0]['n'] ?> transacciones · <?= rep_usd($topUsuarios[0]['volumen']) ?></div>
      <?php else: ?>
        <div class="text-suave">Sin transacciones registradas</div>
      <?php endif; ?>
    </div></div>
  </div>
</div>

<?php if ($totalOps > 0): ?>
<div class="row g-3 mb-4">
  <div class="col-lg-6 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <h2 class="h6 mb-3"><i class="bi bi-bar-chart-fill"></i> Compras y ventas por moneda (USD)</h2>
      <div class="caja-grafico"><canvas id="g-monedas"></canvas></div>
    </div></div>
  </div>
  <div class="col-lg-6 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <h2 class="h6 mb-3"><i class="bi bi-people-fill"></i> Usuarios con más transacciones</h2>
      <div class="caja-grafico"><canvas id="g-usuarios"></canvas></div>
    </div></div>
  </div>
</div>

<div class="card card-vidrio mb-4 aparece">
  <div class="card-body">
    <h2 class="h6 mb-3"><i class="bi bi-activity"></i> Operaciones de la plataforma, últimos 14 días</h2>
    <div class="caja-grafico"><canvas id="g-dias"></canvas></div>
  </div>
</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-7 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <h2 class="h6 mb-3"><i class="bi bi-coin"></i> Detalle por moneda</h2>
      <div class="table-responsive">
        <table class="table tabla-cripto align-middle mb-0">
          <thead>
            <tr><th>Moneda</th><th class="text-end">Compras</th><th class="text-end">Monto comprado</th><th class="text-end">Ventas</th><th class="text-end">Monto vendido</th></tr>
          </thead>
          <tbody>
          <?php foreach ($monedas as $m): ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="icono-moneda moneda-<?= e(strtolower($m['simbolo'])) ?>"><?= e($m['simbolo']) ?></span>
                  <span><?= e($m['nombre']) ?></span>
                </div>
              </td>
              <td class="text-end"><?= (int)$m['n_compras'] ?></td>
              <td class="text-end"><?= rep_usd($m['monto_compras']) ?></td>
              <td class="text-end"><?= (int)$m['n_ventas'] ?></td>
              <td class="text-end"><?= rep_usd($m['monto_ventas']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="text-suave small mt-3 mb-0">El ranking se mide en dólares, porque las unidades de monedas distintas no son comparables (1 DOGE no equivale a 1 BTC).</p>
    </div></div>
  </div>

  <div class="col-lg-5 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <h2 class="h6 mb-3"><i class="bi bi-list-ol"></i> Top de usuarios</h2>
      <?php if (!$topUsuarios): ?>
        <p class="text-suave small mb-0">Sin transacciones registradas.</p>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table tabla-cripto align-middle mb-0">
          <thead><tr><th>#</th><th>Usuario</th><th class="text-end">Trx</th><th class="text-end">Volumen</th></tr></thead>
          <tbody>
          <?php foreach ($topUsuarios as $i => $u): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e($u['nombre']) ?> <span class="text-suave">(#<?= (int)$u['id'] ?>)</span></td>
              <td class="text-end"><?= (int)$u['n'] ?></td>
              <td class="text-end"><?= rep_usd($u['volumen']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div></div>
  </div>
</div>

<?php if ($totalOps > 0): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.js"></script>
<script>
(function () {
  if (typeof Chart === 'undefined') return;
  const D = <?= json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
  const usd0 = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });

  Chart.defaults.color = '#8b97b3';
  Chart.defaults.borderColor = '#1f2a44';
  Chart.defaults.font.family = "'Inter', system-ui, sans-serif";

  new Chart(document.getElementById('g-monedas'), {
    type: 'bar',
    data: {
      labels: D.monedas.labels,
      datasets: [
        { label: 'Compras', data: D.monedas.compras, backgroundColor: '#22c55e', borderRadius: 6 },
        { label: 'Ventas', data: D.monedas.ventas, backgroundColor: '#ef4444', borderRadius: 6 }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { position: 'bottom' },
        tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + usd.format(c.parsed.y); } } }
      },
      scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return usd0.format(v); } } } }
    }
  });

  new Chart(document.getElementById('g-usuarios'), {
    type: 'bar',
    data: {
      labels: D.usuarios.labels,
      datasets: [{ label: 'Transacciones', data: D.usuarios.valores, backgroundColor: '#14d6a5', borderRadius: 6 }]
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });

  new Chart(document.getElementById('g-dias'), {
    type: 'line',
    data: {
      labels: D.dias.labels,
      datasets: [{
        label: 'Operaciones',
        data: D.dias.valores,
        borderColor: '#14d6a5',
        backgroundColor: 'rgba(20, 214, 165, 0.15)',
        fill: true,
        tension: 0.3,
        pointRadius: 3
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>