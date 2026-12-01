<?php

require_once __DIR__ . '/../config/auth.php';

$yo = usuarioActual();
$esAdmin = ($yo['rol'] === 'admin');
?>
<nav class="navbar">
  <a href="/medico_dental/index.php" class="navbar-brand">DentSys</a>
  <div class="navbar-nav">
    <?php if (!empty($yo['id_usuario'])): ?>
      <a href="/medico_dental/index.php" class="nav-link">Inicio</a>
      <span class="nav-user">
        <?= htmlspecialchars($yo['nombre'] ?: $yo['username']) ?>
        <span class="nav-role">(<?= $esAdmin ? 'Dentista' : 'Secretario/a' ?>)</span>
      </span>
      <a href="/medico_dental/logout.php" class="nav-link nav-logout">Cerrar sesión</a>
    <?php else: ?>
      <a href="/medico_dental/login.php" class="nav-link">Iniciar sesión</a>
    <?php endif; ?>
  </div>
</nav>
