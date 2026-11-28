<?php
require __DIR__ . '/../../config/db.php';
require __DIR__ . '/../../includes/seguridad.php';
require __DIR__ . '/../../includes/usuarios_baja.php';

$usuario = requerir_admin($pdo);

$acciones = [
    'suspender' => ['desde' => 'activo',     'a' => 'suspendido', 'evento' => 'usuario_suspendido', 'msg' => 'Usuario suspendido.'],
    'reactivar' => ['desde' => 'suspendido', 'a' => 'activo',     'evento' => 'usuario_reactivado', 'msg' => 'Usuario reactivado.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validar();

    $accion = (isset($_POST['accion']) && is_string($_POST['accion'])) ? $_POST['accion'] : '';
    $idObjetivo = (isset($_POST['usuario_id']) && is_string($_POST['usuario_id']) && ctype_digit($_POST['usuario_id']))
        ? (int)$_POST['usuario_id'] : 0;

    if ($idObjetivo < 1) {
        $_SESSION['admin_err'] = 'Solicitud no válida.';
    } elseif ($accion === 'baja') {
        try {
            $hecho = dar_de_baja_usuario($pdo, (int)$usuario['id'], $idObjetivo);
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $hecho = false;
        }
        if ($hecho) {
            $_SESSION['admin_ok'] = 'Cuenta dada de baja. Sus datos personales fueron anonimizados y el historial se conserva.';
        } else {
            $_SESSION['admin_err'] = 'No se pudo dar de baja: el usuario no existe o ya estaba de baja.';
        }
    } elseif (isset($acciones[$accion])) {
        $a = $acciones[$accion];

        $st = $pdo->prepare("UPDATE usuarios SET estado = ? WHERE id = ? AND rol = 'usuario' AND estado = ?");
        $st->execute([$a['a'], $idObjetivo, $a['desde']]);

        if ($st->rowCount() === 1) {
            $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, detalle, ip) VALUES (?, ?, ?, ?)')
                ->execute([(int)$usuario['id'], $a['evento'], 'objetivo=' . $idObjetivo, $_SERVER['REMOTE_ADDR'] ?? null]);
            $_SESSION['admin_ok'] = $a['msg'];
        } else {
            $_SESSION['admin_err'] = 'No se pudo aplicar el cambio: el usuario no existe o su estado ya cambió.';
        }
    } else {
        $_SESSION['admin_err'] = 'Solicitud no válida.';
    }
    header('Location: ' . BASE_URL . 'admin/usuarios.php');
    exit;
}

$ok = $_SESSION['admin_ok'] ?? '';
$err = $_SESSION['admin_err'] ?? '';
unset($_SESSION['admin_ok'], $_SESSION['admin_err']);

// Filtros (lista blanca para el estado; búsqueda siempre parametrizada)
$estadoFiltro = (isset($_GET['estado']) && in_array($_GET['estado'], ['activo', 'suspendido', 'baja'], true)) ? $_GET['estado'] : '';
$q = (isset($_GET['q']) && is_string($_GET['q'])) ? trim(mb_substr($_GET['q'], 0, 60)) : '';

$donde = "WHERE u.rol = 'usuario'";
$params = [];
if ($estadoFiltro !== '') {
    $donde .= ' AND u.estado = ?';
    $params[] = $estadoFiltro;
}
if ($q !== '') {
    $like = '%' . addcslashes($q, '\\%_') . '%';
    $donde .= ' AND (u.nombre LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like);
}

$st = $pdo->prepare(
    "SELECT u.id, u.nombre, u.email, u.saldo, u.estado, u.fecha_registro,
            (SELECT COUNT(*) FROM transacciones t WHERE t.usuario_id = u.id) AS n_trx
       FROM usuarios u
       $donde
      ORDER BY u.id DESC
      LIMIT 200"
);
$st->execute($params);
$usuarios = $st->fetchAll();

function form_accion(string $accion, int $id, string $clase, string $texto, string $confirmar): string
{
    return '<form method="post" class="d-inline form-admin" data-confirmar="' . e($confirmar) . '">'
        . csrf_campo()
        . '<input type="hidden" name="accion" value="' . e($accion) . '">'
        . '<input type="hidden" name="usuario_id" value="' . $id . '">'
        . '<button class="btn btn-sm ' . e($clase) . '">' . e($texto) . '</button></form>';
}

$textoBaja = '¿Dar de baja a este usuario? Es definitivo: se anonimizan sus datos personales, el correo queda libre y no se puede deshacer. El historial financiero se conserva.';

$titulo = 'Usuarios';
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h3 mb-4">Gestión de usuarios</h1>

<?php if ($ok): ?><div class="alert alert-success py-2"><?= e($ok) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= e($err) ?></div><?php endif; ?>

<div class="card card-vidrio aparece">
  <div class="card-body">
    <form method="get" class="row g-2 mb-3">
      <div class="col-md-6">
        <input type="text" class="form-control" name="q" maxlength="60" placeholder="Buscar por nombre o correo" value="<?= e($q) ?>">
      </div>
      <div class="col-md-3">
        <select class="form-select" name="estado">
          <option value="">Todos los estados</option>
          <?php foreach (['activo', 'suspendido', 'baja'] as $est): ?>
            <option value="<?= e($est) ?>" <?= $estadoFiltro === $est ? 'selected' : '' ?>><?= e(ucfirst($est)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3 d-grid">
        <button class="btn btn-primary">Filtrar</button>
      </div>
    </form>

    <?php if (!$usuarios): ?>
      <p class="text-suave mb-0">No hay usuarios con ese criterio.</p>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table tabla-cripto align-middle mb-0">
        <thead>
          <tr>
            <th>ID</th><th>Nombre</th><th>Correo</th>
            <th class="text-end">Saldo</th><th class="text-end">Trx</th>
            <th>Estado</th><th>Registro</th><th class="text-end">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
          <tr>
            <td><?= (int)$u['id'] ?></td>
            <td><?= e($u['nombre']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td class="text-end">$<?= number_format((float)$u['saldo'], 2) ?></td>
            <td class="text-end"><?= (int)$u['n_trx'] ?></td>
            <td>
              <?php if ($u['estado'] === 'activo'): ?>
                <span class="badge text-bg-success">Activo</span>
              <?php elseif ($u['estado'] === 'suspendido'): ?>
                <span class="badge text-bg-warning">Suspendido</span>
              <?php else: ?>
                <span class="badge text-bg-secondary">Baja</span>
              <?php endif; ?>
            </td>
            <td class="text-nowrap"><?= e(date('d/m/Y', strtotime($u['fecha_registro']))) ?></td>
            <td class="text-end text-nowrap">
              <?php if ($u['estado'] === 'activo'): ?>
                <?= form_accion('suspender', (int)$u['id'], 'btn-outline-warning', 'Suspender', '¿Suspender a este usuario? No podrá iniciar sesión hasta que lo reactives.') ?>
                <?= form_accion('baja', (int)$u['id'], 'btn-outline-danger', 'Dar de baja', $textoBaja) ?>
              <?php elseif ($u['estado'] === 'suspendido'): ?>
                <?= form_accion('reactivar', (int)$u['id'], 'btn-outline-success', 'Reactivar', '¿Reactivar a este usuario?') ?>
                <?= form_accion('baja', (int)$u['id'], 'btn-outline-danger', 'Dar de baja', $textoBaja) ?>
              <?php else: ?>
                <span class="text-suave small">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="text-suave small mt-3 mb-0">Se muestran hasta 200 usuarios. Los administradores no aparecen en esta lista. Las cuentas dadas de baja conservan su historial, pero sus datos personales están anonimizados.</p>
    <?php endif; ?>
  </div>
</div>

<script>
document.querySelectorAll('.form-admin').forEach(function (f) {
  f.addEventListener('submit', function (ev) {
    if (!confirm(f.dataset.confirmar)) ev.preventDefault();
  });
});
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>