<?php

require_once __DIR__ . '/config/auth.php';
requireLogin();

$yo = usuarioActual();
$esAdmin = ($yo['rol'] === 'admin');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Sistema de gestión para consultorio dental — Panel principal" />
  <title>Panel principal · Consultorio dental</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body class="pg-index">

  <?php include __DIR__ . '/partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="page-header">
      <h1>Panel de gestión</h1>
      <p>BIENVENIDO</p>
    </div>

    <div class="modules-grid <?= $esAdmin ? 'grid-4' : 'grid-3' ?>">

      <?php if (!$esAdmin): ?>
      <a href="pacientes/agregar_paciente.php" class="module-card">
        <div class="module-title">Agregar paciente</div>
        <div class="module-desc">Registrar un nuevo paciente en el sistema</div>
      </a>
      <?php endif; ?>

      <a href="pacientes/listar_pacientes.php" class="module-card">
        <div class="module-title">Pacientes</div>
        <div class="module-desc"><?= $esAdmin ? 'Ver y buscar pacientes registrados' : 'Ver, buscar y gestionar pacientes registrados' ?></div>
      </a>

      <?php if (!$esAdmin): ?>
      <a href="citas/agregar_cita.php" class="module-card">
        <div class="module-title">Nueva cita</div>
        <div class="module-desc">Agendar una cita para un paciente</div>
      </a>
      <?php endif; ?>

      <a href="citas/listar_citas.php" class="module-card">
        <div class="module-title">Ver citas</div>
        <div class="module-desc"><?= $esAdmin ? 'Consultar la agenda del consultorio' : 'Consultar y administrar la agenda del consultorio' ?></div>
      </a>

      <?php if (!$esAdmin): ?>
      <a href="pagos/pagos.php" class="module-card">
        <div class="module-title">Pagos</div>
        <div class="module-desc">Registrar y consultar cobros y adeudos</div>
      </a>
      <?php endif; ?>

      <?php if ($esAdmin): ?>
      <a href="finanzas/finanzas.php" class="module-card">
        <div class="module-title">Mis finanzas</div>
        <div class="module-desc">Consulta los pagos vinculados a tu cuenta</div>
      </a>
      <a href="tratamientos/catalogo.php" class="module-card">
        <div class="module-title">Tratamientos</div>
        <div class="module-desc">Catálogo de tratamientos y precios</div>
      </a>
      <a href="historial/historial.php" class="module-card">
        <div class="module-title">Historial clínico</div>
        <div class="module-desc">Expedientes clínicos de los pacientes</div>
      </a>
      <a href="perfiles/perfiles.php" class="module-card">
        <div class="module-title">Perfiles</div>
        <div class="module-desc">Personal, accesos y estado de las cuentas</div>
      </a>
      <a href="acciones/acciones.php" class="module-card">
        <div class="module-title">Acciones</div>
        <div class="module-desc">Historial de movimientos realizados en el sistema</div>
      </a>
      <?php endif; ?>

    </div>

  </main>

</body>
</html>
