<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';

$ya = usuario_actual($pdo);
if ($ya) {
    header('Location: ' . BASE_URL . ($ya['rol'] === 'admin' ? 'admin/index.php' : 'dashboard.php'));
    exit;
}

const MAX_INTENTOS = 5;
const MINUTOS_BLOQUEO = 15;

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validar();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass  = $_POST['password'] ?? '';
    $generico = 'Correo o contraseña incorrectos.';

    $st = $pdo->prepare('SELECT *,
            (bloqueado_hasta IS NOT NULL AND bloqueado_hasta > NOW()) AS esta_bloqueado,
            GREATEST(1, CEIL(TIMESTAMPDIFF(SECOND, NOW(), bloqueado_hasta) / 60)) AS min_restantes
            FROM usuarios WHERE email = ?'
    );
    $st->execute([$email]);
    $u = $st->fetch();

        if ($u && $u['esta_bloqueado']) {
        $error = 'Demasiados intentos fallidos. Intenta de nuevo en ' . (int)$u['min_restantes'] . ' minuto(s).';
        $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
            ->execute([$u['id'], 'login_bloqueado', $_SERVER['REMOTE_ADDR'] ?? null]);
    } elseif ($u && password_verify($pass, $u['password_hash'])) {
        if ($u['estado'] !== 'activo') {
            $error = 'Tu cuenta no está disponible. Contacta al administrador.';
        } else {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];

            $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?')
                ->execute([$u['id']]);
            $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
                ->execute([$u['id'], 'login', $_SERVER['REMOTE_ADDR'] ?? null]);

            header('Location: ' . BASE_URL . ($u['rol'] === 'admin' ? 'admin/index.php' : 'dashboard.php'));
            exit;
        }
    } else {
        $error = $generico;
        if ($u) {
            $intentos = $u['intentos_fallidos'] + 1;
            if ($intentos >= MAX_INTENTOS) {
                $pdo->prepare('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = DATE_ADD(NOW(), INTERVAL ' . MINUTOS_BLOQUEO . ' MINUTE) WHERE id = ?')
                    ->execute([$u['id']]);
            } else {
                $pdo->prepare('UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?')
                    ->execute([$intentos, $u['id']]);
            }
            $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
                ->execute([$u['id'], 'login_fallido', $_SERVER['REMOTE_ADDR'] ?? null]);
        } else {
            $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (NULL, ?, ?)')
                ->execute(['login_fallido_desconocido', $_SERVER['REMOTE_ADDR'] ?? null]);
        }
    }
}

$aviso = $_SESSION['aviso'] ?? '';
unset($_SESSION['aviso']);

$titulo = 'Iniciar sesión';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6 col-lg-4">
    <div class="card shadow">
      <div class="card-body p-4">
        <h1 class="h4 mb-3">Iniciar sesión</h1>
        <?php if ($aviso): ?>
            <div class="alert alert-warning py-2"><?= e($aviso) ?></div>
        <?php endif; ?>
        <?php if (isset($_GET['registrado'])): ?>
          <div class="alert alert-success py-2">Cuenta creada. Ya puedes iniciar sesión.</div>
        <?php endif; ?>
        <?php if ($error): ?>
          <div class="alert alert-danger py-2"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post">
          <?= csrf_campo() ?>
          <div class="mb-3">
            <label class="form-label">Correo electrónico</label>
            <input type="email" name="email" class="form-control" required value="<?= e($email) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Contraseña</label>
            <div class="input-group">
            <input type="password" name="password" id="password" class="form-control" required>
            <button type="button" class="btn btn-outline-secondary" id="ver-pass" aria-label="Mostrar u ocultar contraseña">
              <i class="bi bi-eye"></i>
            </button>
            </div>
          </div>
          <button class="btn btn-primary w-100">Entrar</button>
        </form>
        <p class="text-center small mt-3 mb-0">¿No tienes cuenta? <a href="registro.php">Regístrate</a></p>
      </div>
    </div>
  </div>
</div>

<script>
const btnVer = document.getElementById('ver-pass');
btnVer.addEventListener('click', function () {
  const campo = document.getElementById('password');
  const visible = campo.type === 'text';
  campo.type = visible ? 'password' : 'text';
  btnVer.innerHTML = visible ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>