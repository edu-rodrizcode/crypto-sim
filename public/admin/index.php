<?php
require __DIR__ . '/../../config/db.php';
require __DIR__ . '/../../includes/seguridad.php';

$usuario = requerir_admin($pdo);

$estados = ['activo' => 0, 'suspendido' => 0, 'baja' => 0];
foreach ($pdo->query("SELECT estado, COUNT(*) AS n FROM usuarios WHERE rol = 'usuario' GROUP BY estado") as $f) {
    $estados[$f['estado']] = (int)$f['n'];
}
$totalUsuarios = array_sum($estados);

$trx = $pdo->query('SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS volumen FROM transacciones')->fetch();
$rec = $pdo->query('SELECT COUNT(*) AS n, COALESCE(SUM(monto), 0) AS suma FROM recargas')->fetch();

$eventos = $pdo->query(
    'SELECT a.fecha, a.accion, a.detalle, a.ip, a.usuario_id, u.nombre
       FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id
      ORDER BY a.id DESC LIMIT 8'
)->fetchAll();

$titulo = 'Panel de administración';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-4">Panel de administración</h1>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-people"></i> Usuarios</div>
      <div class="display-6 fw-bold"><?= $totalUsuarios ?></div>
      <div class="small text-suave">
        <?= $estados['activo'] ?> activos · <?= $estados['suspendido'] ?> suspendidos · <?= $estados['baja'] ?> de baja
      </div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-arrow-left-right"></i> Transacciones</div>
      <div class="display-6 fw-bold"><?= (int)$trx['n'] ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-graph-up"></i> Volumen operado (compras + ventas) </div>
      <div class="display-6 fw-bold">$<?= number_format((float)$trx['volumen'], 2) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3 aparece">
    <div class="card card-vidrio h-100"><div class="card-body">
      <div class="text-suave small"><i class="bi bi-credit-card"></i> Recargas</div>
      <div class="display-6 fw-bold">$<?= number_format((float)$rec['suma'], 2) ?></div>
      <div class="small text-suave"><?= (int)$rec['n'] ?> recargas</div>
    </div></div>
  </div>
</div>

<div class="card card-vidrio aparece">
  <div class="card-body">
    <h2 class="h6 mb-3"><i class="bi bi-shield-check"></i> Últimos eventos de auditoría</h2>
    <?php if (!$eventos): ?>
      <p class="text-suave small mb-0">Sin eventos registrados.</p>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table tabla-cripto align-middle mb-0 small">
        <thead><tr><th>Fecha</th><th>Evento</th><th>Usuario</th><th>Detalle</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($eventos as $ev): ?>
          <tr>
            <td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($ev['fecha']))) ?></td>
            <td><code><?= e($ev['accion']) ?></code></td>
            <td>
              <?php if ($ev['usuario_id']): ?>
                <?= e($ev['nombre'] ?? 'Usuario') ?> <span class="text-suave">(#<?= (int)$ev['usuario_id'] ?>)</span>
              <?php else: ?>                    
                (desconocido)
              <?php endif; ?>
            </td>
            <td><?= e($ev['detalle'] ?? '') ?></td>
            <td><?= e($ev['ip'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>