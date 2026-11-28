<?php
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/seguridad.php';

if (usuario_actual($pdo)) {
    header('Location: ' . BASE_URL . 'dashboard.php');
    exit;
}

$errores = [];
$nombre = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validar();

    $nombre = trim($_POST['nombre'] ?? '');
    $email  = strtolower(trim($_POST['email'] ?? ''));
    $pass   = $_POST['password'] ?? '';

    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 100) {
        $errores[] = 'El nombre debe tener entre 2 y 100 caracteres.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
        $errores[] = 'Ingresa un correo válido.';
    }
    $comunes = ['12345678', '123456789', 'password', 'password1', 'qwerty123',
                'abc12345', '11111111', 'admin123', 'contrasena1', 'cryptosim1'];
    $largo = strlen($pass);
    if ($largo < 8 || $largo > 72) {
        $errores[] = 'La contraseña debe tener entre 8 y 72 caracteres.';
    } elseif (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
        $errores[] = 'La contraseña debe incluir al menos una letra y un número.';
    } elseif (in_array(strtolower($pass), $comunes, true)) {
        $errores[] = 'Esa contraseña es demasiado común. Elige una más segura.';
    }

    if (!$errores) {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        try {
            $st = $pdo->prepare('INSERT INTO usuarios (nombre, email, password_hash) VALUES (?, ?, ?)');
            $st->execute([$nombre, $email, $hash]);
            $nuevoId = $pdo->lastInsertId();

            try {
                $pdo->prepare('INSERT INTO auditoria (usuario_id, accion, ip) VALUES (?, ?, ?)')
                    ->execute([$nuevoId, 'registro', $_SERVER['REMOTE_ADDR'] ?? null]);
            } catch (PDOException $exAud) {
                error_log($exAud->getMessage());
            }

            header('Location: ' . BASE_URL . 'index.php?registrado=1');
            exit;
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $errores[] = 'Ese correo ya está registrado.';
            } else {
                error_log($ex->getMessage());
                $errores[] = 'No se pudo completar el registro. Intenta de nuevo.';
            }
        }
    }
}

$titulo = 'Registro';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="card shadow">
      <div class="card-body p-4">
        <h1 class="h4 mb-1">Crear cuenta</h1>
        <p class="text-body-secondary small">Recibirás $10,000 ficticios para empezar a operar.</p>

        <?php foreach ($errores as $err): ?>
          <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" id="form-registro" novalidate>
          <?= csrf_campo() ?>
          <div class="mb-3">
            <label class="form-label">Nombre completo</label>
            <input type="text" name="nombre" class="form-control" maxlength="100" required value="<?= e($nombre) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Correo electrónico</label>
            <input type="email" name="email" class="form-control" maxlength="120" required value="<?= e($email) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Contraseña</label>
            <div class="input-group">
              <input type="password" name="password" id="password" class="form-control" minlength="8" required>
              <button type="button" class="btn btn-outline-secondary" id="ver-pass" aria-label="Mostrar u ocultar contraseña">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <div class="progress mt-2" style="height: 6px;">
              <div id="barra" class="progress-bar" style="width: 0%;"></div>
            </div>
            <div id="nivel" class="form-text">Mínimo 8 caracteres, usar letras, números y símbolos (+ - * ! #).</div>
          </div>
          <button class="btn btn-primary w-100">Registrarme</button>
        </form>
        <p class="text-center small mt-3 mb-0">¿Ya tienes cuenta? <a href="index.php">Inicia sesión</a></p>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('form-registro').addEventListener('submit', function (ev) {
  const nombre = this.nombre.value.trim();
  const pass = document.getElementById('password').value;
  let msg = '';
  if (nombre.length < 2) msg = 'Ingresa tu nombre.';
  else if (pass.length < 8 || !/[A-Za-z]/.test(pass) || !/\d/.test(pass))
    msg = 'La contraseña debe tener mínimo 8 caracteres, con al menos una letra y un número.';
  if (msg) { ev.preventDefault(); alert(msg); }
});
</script>

<script>
// Ojito: mostrar u ocultar contraseña
const btnVer = document.getElementById('ver-pass');
btnVer.addEventListener('click', function () {
  const campo = document.getElementById('password');
  const visible = campo.type === 'text';
  campo.type = visible ? 'password' : 'text';
  btnVer.innerHTML = visible ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
});

// Medidor de fortaleza
const campo = document.getElementById('password');
const barra = document.getElementById('barra');
const nivel = document.getElementById('nivel');
const textoInicial = nivel.textContent;

const niveles = [
  { texto: 'Muy débil',  clase: 'bg-danger',  ancho: 15 },
  { texto: 'Débil',      clase: 'bg-danger',  ancho: 30 },
  { texto: 'Aceptable',  clase: 'bg-warning', ancho: 50 },
  { texto: 'Buena',      clase: 'bg-info',    ancho: 70 },
  { texto: 'Fuerte',     clase: 'bg-success', ancho: 90 },
  { texto: 'Muy fuerte', clase: 'bg-success', ancho: 100 }
];

campo.addEventListener('input', function () {
  const p = campo.value;
  if (p === '') {
    barra.style.width = '0%';
    nivel.textContent = textoInicial;
    return;
  }
  let puntos = 0;
  if (p.length >= 8)  puntos++;
  if (p.length >= 12) puntos++;
  if (/[a-z]/.test(p) && /[A-Z]/.test(p)) puntos++;
  if (/\d/.test(p)) puntos++;
  if (/[^A-Za-z0-9]/.test(p)) puntos++;

  const n = niveles[puntos];
  barra.className = 'progress-bar ' + n.clase;
  barra.style.width = n.ancho + '%';
  nivel.textContent = 'Fortaleza: ' + n.texto;
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>