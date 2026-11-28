<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo ?? 'CryptoSim') ?> | CryptoSim</title>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>₿</text></svg>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>assets/css/estilos.css" rel="stylesheet">
</head>
<body>
<?php $actual = basename($_SERVER['SCRIPT_NAME']); ?>
<nav class="navbar navbar-expand bg-body-tertiary border-bottom">
  <div class="container">
    <a class="navbar-brand fw-bold" href="<?= BASE_URL ?><?= (!empty($usuario) && $usuario['rol'] === 'admin') ? 'admin/index.php' : 'dashboard.php' ?>">₿ Crypto<span class="text-white">Sim</span></a>
    <?php if (!empty($usuario)): ?>
      <ul class="navbar-nav me-auto ms-2">
        <?php if ($usuario['rol'] === 'admin'): ?>
          <li class="nav-item"><a class="nav-link <?= $actual === 'index.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>admin/index.php">Resumen</a></li>
          <li class="nav-item"><a class="nav-link <?= $actual === 'usuarios.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>admin/usuarios.php">Usuarios</a></li>
          <li class="nav-item"><a class="nav-link <?= $actual === 'reportes.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>admin/reportes.php">Reportes</a></li>
          <li class="nav-item"><a class="nav-link <?= $actual === 'dashboard.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>dashboard.php">Mercado</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link <?= $actual === 'dashboard.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>dashboard.php">Panel</a></li>
          <li class="nav-item"><a class="nav-link <?= $actual === 'historial.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>historial.php">Historial</a></li>
          <li class="nav-item"><a class="nav-link <?= $actual === 'reportes.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>reportes.php">Reportes</a></li>
          <li class="nav-item"><a class="nav-link <?= $actual === 'recargar.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>recargar.php">Recargar</a></li>
        <?php endif; ?>
      </ul>
      <div class="d-flex align-items-center gap-3">
        <span class="text-body-secondary small d-none d-sm-inline"><?= e($usuario['nombre']) ?></span>
        <form method="post" action="<?= BASE_URL ?>logout.php" class="m-0">
          <?= csrf_campo() ?>
          <button class="btn btn-outline-light btn-sm">Salir</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</nav>
<main class="container py-4">