<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';
require __DIR__ . '/../includes/operaciones.php';

$usuario = requerir_login($pdo);
if ($usuario['rol'] !== 'usuario') {
    header('Location: ' . BASE_URL . 'dashboard.php');
    exit;
}
$uid = (int)$usuario['id'];

$porPagina = 15;
$tipo = in_array($_GET['tipo'] ?? '', ['compra', 'venta'], true) ? $_GET['tipo'] : '';
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

// Resumen del usuario (siempre filtrado por su id de sesión)
$st = $pdo->prepare('SELECT tipo, COUNT(*) AS n, SUM(total) AS suma FROM transacciones WHERE usuario_id = ? GROUP BY tipo');
$st->execute([$uid]);
$resumen = ['compra' => ['n' => 0, 'suma' => 0], 'venta' => ['n' => 0, 'suma' => 0]];
foreach ($st->fetchAll() as $f) {
    $resumen[$f['tipo']] = ['n' => (int)$f['n'], 'suma' => (float)$f['suma']];
}

$donde = 'WHERE t.usuario_id = ?';
$params = [$uid];
if ($tipo !== '') {
    $donde .= ' AND t.tipo = ?';
    $params[] = $tipo;
}

$st = $pdo->prepare("SELECT COUNT(*) FROM transacciones t $donde");
$st->execute($params);
$totalFilas = (int)$st->fetchColumn();
$paginas = max(1, (int)ceil($totalFilas / $porPagina));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * $porPagina;   

$st = $pdo->prepare(
    "SELECT t.tipo, t.cantidad, t.precio_unitario, t.total, t.fecha, c.nombre, c.simbolo
       FROM transacciones t JOIN criptomonedas c ON c.id = t.cripto_id
       $donde
      ORDER BY t.fecha DESC, t.id DESC
      LIMIT $porPagina OFFSET $offset"
);
$st->execute($params);
$filas = $st->fetchAll();

function url_hist(int $pagina, string $tipo): string
{
    $q = ['pagina' => $pagina];
    if ($tipo !== '') $q['tipo'] = $tipo;
    return e(BASE_URL . 'historial.php?' . http_build_query($q));
}

$titulo = 'Historial';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h3 mb-4">Historial de transacciones</h1>

<div class="row g-3 mb-4">
  <div class="col-md-4 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-receipt"></i> Operaciones</div>
      <div class="display-6 fw-bold"><?= $resumen['compra']['n'] + $resumen['venta']['n'] ?></div>
    </div></div>
  </div>
  <div class="col-md-4 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-arrow-down-circle"></i> Total comprado</div>
      <div class="display-6 fw-bold">$<?= number_format($resumen['compra']['suma'], 2) ?></div>
    </div></div>
  </div>
  <div class="col-md-4 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-arrow-up-circle"></i> Total vendido</div>
      <div class="display-6 fw-bold">$<?= number_format($resumen['venta']['suma'], 2) ?></div>
    </div></div>
  </div>
</div>

<div class="card card-vidrio aparece">
  <div class="card-body">
    <ul class="nav nav-pills mb-3 gap-1">
      <li class="nav-item"><a class="nav-link py-1 <?= $tipo === '' ? 'active' : '' ?>" href="<?= url_hist(1, '') ?>">Todas</a></li>
      <li class="nav-item"><a class="nav-link py-1 <?= $tipo === 'compra' ? 'active' : '' ?>" href="<?= url_hist(1, 'compra') ?>">Compras</a></li>
      <li class="nav-item"><a class="nav-link py-1 <?= $tipo === 'venta' ? 'active' : '' ?>" href="<?= url_hist(1, 'venta') ?>">Ventas</a></li>
    </ul>

    <?php if (!$filas): ?>
      <p class="text-suave mb-0">Aún no has realizado operaciones.</p>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table tabla-cripto align-middle mb-0">
        <thead>
          <tr>
            <th>Fecha</th><th>Tipo</th><th>Moneda</th>
            <th class="text-end">Cantidad</th><th class="text-end">Precio</th><th class="text-end">Total</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($filas as $f): ?>
          <tr>
            <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($f['fecha']))) ?></td>
            <td>
              <?php if ($f['tipo'] === 'compra'): ?>
                <span class="badge text-bg-success">Compra</span>
              <?php else: ?>
                <span class="badge text-bg-danger">Venta</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <span class="icono-moneda moneda-<?= e(strtolower($f['simbolo'])) ?>"><?= e($f['simbolo']) ?></span>
                <span><?= e($f['nombre']) ?></span>
              </div>
            </td>
            <td class="text-end"><?= e(fmt_cantidad($f['cantidad'])) ?></td>
            <td class="text-end"><?= e(fmt_precio($f['precio_unitario'])) ?></td>
            <td class="text-end fw-semibold">$<?= number_format((float)$f['total'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($paginas > 1): ?>
    <nav class="mt-3" aria-label="Paginación">
      <ul class="pagination pagination-sm justify-content-center mb-0">
        <li class="page-item <?= $pagina <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= url_hist($pagina - 1, $tipo) ?>">Anterior</a></li>
        <li class="page-item disabled"><span class="page-link">Página <?= $pagina ?> de <?= $paginas ?></span></li>
        <li class="page-item <?= $pagina >= $paginas ? 'disabled' : '' ?>"><a class="page-link" href="<?= url_hist($pagina + 1, $tipo) ?>">Siguiente</a></li>
      </ul>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>