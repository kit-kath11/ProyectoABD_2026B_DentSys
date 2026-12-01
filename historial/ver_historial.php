<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireAdmin();

$pdo        = conectarDB();
$idPaciente = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;
if ($idPaciente === 0) { header('Location: historial.php'); exit; }
requirePacientePropio($pdo, $idPaciente, 'historial.php');

// Datos del paciente
$stmtP = $pdo->prepare("SELECT * FROM pacientes WHERE id_paciente = :id");
$stmtP->execute([':id' => $idPaciente]);
$paciente = $stmtP->fetch();
if (!$paciente) { header('Location: historial.php'); exit; }

// Historial clínico
$stmtH = $pdo->prepare("SELECT * FROM historial_clinico WHERE id_paciente = :id");
$stmtH->execute([':id' => $idPaciente]);
$historial = $stmtH->fetch();
if (!$historial) { header("Location: crear_historial.php?id=$idPaciente"); exit; }

$nuevo = isset($_GET['nuevo']);

function campo(?string $valor): string {
    $v = trim($valor ?? '');
    return $v !== '' ? nl2br(htmlspecialchars($v)) : '<span class="u-16">—</span>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Historial clínico · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-historial-ver-historial">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="historial.php">Historial clínico</a><span>/</span>
      <span>Ver</span>
    </div>

    <div class="page-header">
      <h1>Historial clínico</h1>
      <p>Información médica y dental del paciente</p>
    </div>

    <div class="patient-badge">
      <?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno'] . ' ' . ($paciente['apellido_materno'] ?? '')) ?>
      &nbsp;·&nbsp; ID #<?= $idPaciente ?>
    </div>

    <?php if ($nuevo): ?>
      <div class="alert alert-success" id="alerta-resultado">
        <div>Historial clínico creado correctamente.</div>
      </div>
    <?php endif; ?>

    <div class="card">

      <!-- Antecedentes Médicos -->
      <div class="historial-section">
        <p class="historial-section-title">Antecedentes médicos</p>
        <div class="historial-grid">
          <div class="historial-field">
            <label>Alergias</label>
            <div class="valor"><?= campo($historial['alergias']) ?></div>
          </div>
          <div class="historial-field">
            <label>Enfermedades conocidas</label>
            <div class="valor"><?= campo($historial['enfermedades']) ?></div>
          </div>
          <div class="historial-field">
            <label>Medicamentos actuales</label>
            <div class="valor"><?= campo($historial['medicamentos']) ?></div>
          </div>
          <div class="historial-field full">
            <label>Otros antecedentes médicos</label>
            <div class="valor"><?= campo($historial['antecedentes_medicos']) ?></div>
          </div>
        </div>
      </div>

      <!-- Antecedentes Dentales -->
      <div class="historial-section">
        <p class="historial-section-title">Antecedentes dentales</p>
        <div class="historial-grid">
          <div class="historial-field full">
            <label>Antecedentes dentales</label>
            <div class="valor"><?= campo($historial['antecedentes_dentales']) ?></div>
          </div>
          <div class="historial-field full">
            <label>Observaciones generales</label>
            <div class="valor"><?= campo($historial['observaciones']) ?></div>
          </div>
        </div>
      </div>

      <p class="fecha-actualizacion">
        Última actualización:
        <?= $historial['fecha_actualizacion'] ? date('d/m/Y', strtotime($historial['fecha_actualizacion'])) : '—' ?>
      </p>

      <!-- Acciones -->
      <div class="form-actions">
        <a href="editar_historial.php?id=<?= $idPaciente ?>" class="btn btn-primary">
          Editar historial
        </a>
        <a href="historial.php" class="btn btn-ghost">← Volver a la lista</a>
      </div>

    </div>

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });
  </script>

</body>
</html>
