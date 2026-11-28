<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';
require __DIR__ . '/../includes/precios.php';

const SALDO_INICIAL = 10000;

function rep_usd($n): string
{
    return '$' . number_format((float)$n, 2);
}

$usuario = requerir_login($pdo);
if ($usuario['rol'] !== 'usuario') {
    header('Location: ' . BASE_URL . 'admin/reportes.php');
    exit;
}
$uid = (int)$usuario['id'];

precios_actualizar($pdo);  

$st = $pdo->prepare(
    'SELECT c.nombre, c.simbolo, c.precio, p.cantidad, ROUND(p.cantidad * c.precio, 2) AS valor
       FROM portafolio p JOIN criptomonedas c ON c.id = p.cripto_id
      WHERE p.usuario_id = ? AND p.cantidad > 0
      ORDER BY valor DESC'
);
$st->execute([$uid]);
$posiciones = $st->fetchAll();

$valorPortafolio = 0.0;
foreach ($posiciones as $p) {
    $valorPortafolio += (float)$p['valor'];
}
$saldo = (float)$usuario['saldo'];
$patrimonio = $saldo + $valorPortafolio;

// Totales de operaciones
$tot = ['compra' => ['n' => 0, 'suma' => 0.0], 'venta' => ['n' => 0, 'suma' => 0.0]];
$st = $pdo->prepare('SELECT tipo, COUNT(*) AS n, SUM(total) AS suma FROM transacciones WHERE usuario_id = ? GROUP BY tipo');
$st->execute([$uid]);
foreach ($st->fetchAll() as $f) {
    $tot[$f['tipo']] = ['n' => (int)$f['n'], 'suma' => (float)$f['suma']];
}

// Recargas y resultado neto
$st = $pdo->prepare('SELECT COALESCE(SUM(monto), 0) FROM recargas WHERE usuario_id = ?');
$st->execute([$uid]);
$recargado = (float)$st->fetchColumn();
$aportado = SALDO_INICIAL + $recargado;
$resultado = $patrimonio - $aportado;

// Actividad de los últimos 14 días 
$dias = [];
for ($i = 13; $i >= 0; $i--) {
    $dias[date('Y-m-d', strtotime("-$i day"))] = ['compra' => 0.0, 'venta' => 0.0];
}
$st = $pdo->prepare(
    'SELECT DATE(fecha) AS d, tipo, SUM(total) AS suma
       FROM transacciones
      WHERE usuario_id = ? AND fecha >= CURDATE() - INTERVAL 13 DAY
      GROUP BY DATE(fecha), tipo'
);
$st->execute([$uid]);
foreach ($st->fetchAll() as $f) {
    if (isset($dias[$f['d']])) {
        $dias[$f['d']][$f['tipo']] = (float)$f['suma'];
    }
}

$hayActividad = ($tot['compra']['n'] + $tot['venta']['n']) > 0;

$datos = [
    'dona' => [
        'labels'  => array_merge(['Efectivo'], array_column($posiciones, 'simbolo')),
        'valores' => array_merge([round($saldo, 2)], array_map(fn($p) => (float)$p['valor'], $posiciones)),
    ],
    'dias' => [
        'labels'  => array_map(fn($k) => date('d/m', strtotime($k)), array_keys($dias)),
        'compras' => array_column($dias, 'compra'),
        'ventas'  => array_column($dias, 'venta'),
    ],
];

$titulo = 'Reportes';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <h1 class="h3 mb-0">Mis reportes</h1>
  <a href="<?= e(BASE_URL) ?>historial.php" class="btn btn-outline-light btn-sm"><i class="bi bi-clock-history"></i> Ver historial completo</a>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-wallet2"></i> Patrimonio total</div>
      <div class="h3 fw-bold mb-0"><?= rep_usd($patrimonio) ?></div>
      <div class="small text-suave">Saldo + valor del portafolio</div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-cash-coin"></i> Saldo disponible</div>
      <div class="h3 fw-bold mb-0"><?= rep_usd($saldo) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-pie-chart"></i> Valor del portafolio</div>
      <div class="h3 fw-bold mb-0"><?= rep_usd($valorPortafolio) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-graph-up-arrow"></i> Resultado neto</div>
      <div class="h3 fw-bold mb-0 <?= $resultado >= 0 ? 'sube' : 'baja' ?>">
        <?= ($resultado >= 0 ? '+' : '-') . rep_usd(abs($resultado)) ?>
      </div>
      <div class="small text-suave">Lo que tienes hoy menos lo que aportaste (<?= rep_usd($aportado) ?>)</div>
    </div></div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small">Operaciones</div>
      <div class="h4 fw-bold mb-0"><?= $tot['compra']['n'] + $tot['venta']['n'] ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small">Total comprado</div>
      <div class="h4 fw-bold mb-0"><?= rep_usd($tot['compra']['suma']) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small">Total vendido</div>
      <div class="h4 fw-bold mb-0"><?= rep_usd($tot['venta']['suma']) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small">Total recargado</div>
      <div class="h4 fw-bold mb-0"><?= rep_usd($recargado) ?></div>
    </div></div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <h2 class="h6 mb-3"><i class="bi bi-pie-chart-fill"></i> Composición del patrimonio</h2>
      <?php if ($patrimonio > 0): ?>
        <div class="caja-grafico"><canvas id="g-dona"></canvas></div>
      <?php else: ?>
        <p class="text-suave small mb-0">Aún no hay patrimonio para graficar.</p>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-lg-7 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <h2 class="h6 mb-3"><i class="bi bi-bar-chart-fill"></i> Actividad de los últimos 14 días</h2>
      <?php if ($hayActividad): ?>
        <div class="caja-grafico"><canvas id="g-dias"></canvas></div>
      <?php else: ?>
        <p class="text-suave small mb-0">Aún no has realizado operaciones.</p>
      <?php endif; ?>
    </div></div>
  </div>
</div>

<div class="card card-vidrio aparece">
  <div class="card-body">
    <h2 class="h6 mb-3"><i class="bi bi-collection"></i> Mi portafolio por moneda</h2>
    <?php if (!$posiciones): ?>
      <p class="text-suave small mb-0">Todavía no tienes monedas en tu portafolio.</p>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table tabla-cripto align-middle mb-0">
        <thead>
          <tr><th>Moneda</th><th class="text-end">Cantidad</th><th class="text-end">Precio actual</th><th class="text-end">Valor</th><th class="text-end">% del patrimonio</th></tr>
        </thead>
        <tbody>
        <?php foreach ($posiciones as $p): ?>
          <tr>
            <td>
              <div class="d-flex align-items-center gap-2">
                <span class="icono-moneda moneda-<?= e(strtolower($p['simbolo'])) ?>"><?= e($p['simbolo']) ?></span>
                <span><?= e($p['nombre']) ?></span>
              </div>
            </td>
            <td class="text-end"><?= e(rtrim(rtrim(number_format((float)$p['cantidad'], 8, '.', ','), '0'), '.')) ?></td>
            <td class="text-end"><?= rep_usd($p['precio']) ?></td>
            <td class="text-end fw-semibold"><?= rep_usd($p['valor']) ?></td>
            <td class="text-end"><?= $patrimonio > 0 ? number_format((float)$p['valor'] / $patrimonio * 100, 1) : '0.0' ?>%</td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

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

  const colores = { Efectivo: '#14d6a5', BTC: '#f7931a', ETH: '#8b5cf6', DOGE: '#eab308' };

  const elDona = document.getElementById('g-dona');
  if (elDona) {
    new Chart(elDona, {
      type: 'doughnut',
      data: {
        labels: D.dona.labels,
        datasets: [{
          data: D.dona.valores,
          backgroundColor: D.dona.labels.map(function (l) { return colores[l] || '#64748b'; }),
          borderColor: '#121a2e',
          borderWidth: 3
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
          legend: { position: 'bottom' },
          tooltip: { callbacks: { label: function (c) { return ' ' + c.label + ': ' + usd.format(c.parsed); } } }
        }
      }
    });
  }

  const elDias = document.getElementById('g-dias');
  if (elDias) {
    new Chart(elDias, {
      type: 'bar',
      data: {
        labels: D.dias.labels,
        datasets: [
          { label: 'Compras', data: D.dias.compras, backgroundColor: '#22c55e', borderRadius: 6 },
          { label: 'Ventas', data: D.dias.ventas, backgroundColor: '#ef4444', borderRadius: 6 }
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
  }
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>