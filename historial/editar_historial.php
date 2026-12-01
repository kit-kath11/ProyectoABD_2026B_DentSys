<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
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

// Historial existente
$stmtH = $pdo->prepare("SELECT * FROM historial_clinico WHERE id_paciente = :id");
$stmtH->execute([':id' => $idPaciente]);
$historial = $stmtH->fetch();
if (!$historial) { header("Location: crear_historial.php?id=$idPaciente"); exit; }

$mensaje = null;
$tipo    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'alergias'              => trim($_POST['alergias']              ?? ''),
        'enfermedades'          => trim($_POST['enfermedades']          ?? ''),
        'medicamentos'          => trim($_POST['medicamentos']          ?? ''),
        'antecedentes_medicos'  => trim($_POST['antecedentes_medicos']  ?? ''),
        'antecedentes_dentales' => trim($_POST['antecedentes_dentales'] ?? ''),
        'observaciones'         => trim($_POST['observaciones']         ?? ''),
    ];

    try {
        $sql = "UPDATE historial_clinico SET
                    alergias              = :alergias,
                    enfermedades          = :enfermedades,
                    medicamentos          = :medicamentos,
                    antecedentes_medicos  = :ant_med,
                    antecedentes_dentales = :ant_den,
                    observaciones         = :obs,
                    fecha_actualizacion   = CURDATE()
                WHERE id_paciente = :id";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':alergias'  => $datos['alergias']              ?: null,
            ':enfermedades' => $datos['enfermedades']       ?: null,
            ':medicamentos' => $datos['medicamentos']       ?: null,
            ':ant_med'   => $datos['antecedentes_medicos']  ?: null,
            ':ant_den'   => $datos['antecedentes_dentales'] ?: null,
            ':obs'       => $datos['observaciones']         ?: null,
            ':id'        => $idPaciente,
        ]);

        registrarAccion($pdo, 'Historial', 'Editar', 'Historial clínico — paciente ' . etiquetaPaciente($pdo, $idPaciente));

        $stmtH->execute([':id' => $idPaciente]);
        $historial = $stmtH->fetch();

        $mensaje = 'Historial actualizado correctamente.';
        $tipo    = 'success';

    } catch (PDOException $e) {
        $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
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
  <title>Editar historial · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-historial-editar-historial">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="historial.php">Historial clínico</a><span>/</span>
      <span>Editar</span>
    </div>

    <div class="page-header">
      <h1>Editar historial clínico</h1>
      <p>Modifica los antecedentes del paciente</p>
    </div>

    <div class="patient-badge">
      <?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno'] . ' ' . ($paciente['apellido_materno'] ?? '')) ?>
      &nbsp;·&nbsp; ID #<?= $idPaciente ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form method="POST" action="editar_historial.php?id=<?= $idPaciente ?>">
        <div class="form-grid-1">

          <p class="form-section-title">Antecedentes médicos</p>

          <div class="form-group">
            <label for="alergias">Alergias</label>
            <textarea id="alergias" name="alergias" placeholder="Ej: Penicilina, látex…"><?= val('alergias', $historial) ?></textarea>
          </div>

          <div class="form-group">
            <label for="enfermedades">Enfermedades conocidas</label>
            <textarea id="enfermedades" name="enfermedades" placeholder="Ej: Diabetes tipo 2, hipertensión…"><?= val('enfermedades', $historial) ?></textarea>
          </div>

          <div class="form-group">
            <label for="medicamentos">Medicamentos actuales</label>
            <textarea id="medicamentos" name="medicamentos" placeholder="Ej: Metformina 500mg…"><?= val('medicamentos', $historial) ?></textarea>
          </div>

          <div class="form-group">
            <label for="antecedentes_medicos">Otros antecedentes médicos</label>
            <textarea id="antecedentes_medicos" name="antecedentes_medicos" placeholder="Cirugías, hospitalizaciones, etc."><?= val('antecedentes_medicos', $historial) ?></textarea>
          </div>

          <p class="form-section-title">Antecedentes dentales</p>

          <div class="form-group">
            <label for="antecedentes_dentales">Antecedentes dentales</label>
            <textarea id="antecedentes_dentales" name="antecedentes_dentales" placeholder="Ej: Extracciones previas, ortodoncia, implantes…"><?= val('antecedentes_dentales', $historial) ?></textarea>
          </div>

          <div class="form-group">
            <label for="observaciones">Observaciones generales</label>
            <textarea id="observaciones" name="observaciones" placeholder="Cualquier dato adicional relevante…"><?= val('observaciones', $historial) ?></textarea>
          </div>

        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Cambios
          </button>
          <a href="ver_historial.php?id=<?= $idPaciente ?>" class="btn btn-ghost">
            Ver historial
          </a>
          <a href="historial.php" class="btn btn-ghost">← Volver a la lista</a>
        </div>

      </form>
    </div>

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    document.querySelector('form').addEventListener('submit', function() {
      const btn = document.getElementById('btn-guardar');
      setTimeout(function() {
        btn.disabled = true;
        btn.textContent = 'Guardando…';
      }, 0);
    });
  </script>

</body>
</html>
