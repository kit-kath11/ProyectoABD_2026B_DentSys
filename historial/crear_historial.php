<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireAdmin();

$pdo = conectarDB();

$idPaciente = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;
if ($idPaciente === 0) { header('Location: historial.php'); exit; }
requirePacientePropio($pdo, $idPaciente, 'historial.php');

$stmtP = $pdo->prepare("SELECT * FROM pacientes WHERE id_paciente = :id");
$stmtP->execute([':id' => $idPaciente]);
$paciente = $stmtP->fetch();
if (!$paciente) { header('Location: historial.php'); exit; }

$stmtH = $pdo->prepare("SELECT id_historial FROM historial_clinico WHERE id_paciente = :id");
$stmtH->execute([':id' => $idPaciente]);
if ($stmtH->fetch()) {
    header("Location: editar_historial.php?id=$idPaciente"); exit;
}

$mensaje = null;
$tipo    = null;
$datos   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'alergias'             => trim($_POST['alergias']             ?? ''),
        'enfermedades'         => trim($_POST['enfermedades']         ?? ''),
        'medicamentos'         => trim($_POST['medicamentos']         ?? ''),
        'antecedentes_medicos' => trim($_POST['antecedentes_medicos'] ?? ''),
        'antecedentes_dentales'=> trim($_POST['antecedentes_dentales']?? ''),
        'observaciones'        => trim($_POST['observaciones']        ?? ''),
    ];

    try {
        $sql = "INSERT INTO historial_clinico
                    (id_paciente, alergias, enfermedades, medicamentos,
                     antecedentes_medicos, antecedentes_dentales,
                     observaciones, fecha_actualizacion)
                VALUES
                    (:id, :alergias, :enfermedades, :medicamentos,
                     :ant_med, :ant_den, :obs, CURDATE())";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id'       => $idPaciente,
            ':alergias' => $datos['alergias']              ?: null,
            ':enfermedades' => $datos['enfermedades']      ?: null,
            ':medicamentos' => $datos['medicamentos']      ?: null,
            ':ant_med'  => $datos['antecedentes_medicos']  ?: null,
            ':ant_den'  => $datos['antecedentes_dentales'] ?: null,
            ':obs'      => $datos['observaciones']         ?: null,
        ]);

        registrarAccion($pdo, 'Historial', 'Crear', 'Historial clínico — paciente ' . etiquetaPaciente($pdo, $idPaciente));
        header("Location: ver_historial.php?id=$idPaciente&nuevo=1");
        exit;

    } catch (PDOException $e) {
        $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
        $tipo    = 'danger';
    }
}

function val(string $key, array $d): string { return htmlspecialchars($d[$key] ?? ''); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Crear historial · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-historial-crear-historial">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="historial.php">Historial clínico</a><span>/</span>
      <span>Crear</span>
    </div>

    <div class="page-header">
      <h1>Crear historial clínico</h1>
      <p>Llena los antecedentes del paciente</p>
    </div>

    <div class="patient-badge">
      <?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno'] . ' ' . ($paciente['apellido_materno'] ?? '')) ?>
      &nbsp;·&nbsp; ID #<?= $idPaciente ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>">
<div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form method="POST" action="crear_historial.php?id=<?= $idPaciente ?>">
        <div class="form-grid-1">

          <p class="form-section-title">Antecedentes médicos</p>

          <div class="form-group">
            <label for="alergias">Alergias</label>
            <textarea id="alergias" name="alergias" placeholder="Ej: Penicilina, látex…"><?= val('alergias', $datos) ?></textarea>
          </div>

          <div class="form-group">
            <label for="enfermedades">Enfermedades conocidas</label>
            <textarea id="enfermedades" name="enfermedades" placeholder="Ej: Diabetes tipo 2, hipertensión…"><?= val('enfermedades', $datos) ?></textarea>
          </div>

          <div class="form-group">
            <label for="medicamentos">Medicamentos actuales</label>
            <textarea id="medicamentos" name="medicamentos" placeholder="Ej: Metformina 500mg…"><?= val('medicamentos', $datos) ?></textarea>
          </div>

          <div class="form-group">
            <label for="antecedentes_medicos">Otros antecedentes médicos</label>
            <textarea id="antecedentes_medicos" name="antecedentes_medicos" placeholder="Cirugías, hospitalizaciones, etc."><?= val('antecedentes_medicos', $datos) ?></textarea>
          </div>

          <p class="form-section-title">Antecedentes dentales</p>

          <div class="form-group">
            <label for="antecedentes_dentales">Antecedentes dentales</label>
            <textarea id="antecedentes_dentales" name="antecedentes_dentales" placeholder="Ej: Extracciones previas, ortodoncia, implantes…"><?= val('antecedentes_dentales', $datos) ?></textarea>
          </div>

          <div class="form-group">
            <label for="observaciones">Observaciones generales</label>
            <textarea id="observaciones" name="observaciones" placeholder="Cualquier dato adicional relevante…"><?= val('observaciones', $datos) ?></textarea>
          </div>

        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg">Guardar Historial</button>
          <a href="historial.php" class="btn btn-ghost">← Volver</a>
        </div>

      </form>
    </div>

  </main>

</body>
</html>
