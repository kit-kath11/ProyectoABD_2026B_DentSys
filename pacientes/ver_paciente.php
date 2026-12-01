<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireLogin();
require_once __DIR__ . '/../pagos/pagos_helper.php';

$pdo = conectarDB();
asegurarTablaPagos($pdo);

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id === 0) { header('Location: listar_pacientes.php'); exit; }

requirePacientePropio($pdo, $id, 'listar_pacientes.php');

$mensaje = null;
$tipo    = null;

if (!isset($_GET['eliminar']) && isset($_GET['msg']) && $_GET['msg'] === 'actualizado') {
    $mensaje = 'Los datos del paciente se actualizaron correctamente.';
    $tipo    = 'success';
}

if (isset($_GET['eliminar']) && (int) $_GET['eliminar'] === $id) {
    try {
        $etiqueta = etiquetaPaciente($pdo, $id);
        $stmt = $pdo->prepare("DELETE FROM pacientes WHERE id_paciente = :id");
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() > 0) registrarAccion($pdo, 'Pacientes', 'Eliminar', 'Paciente ' . $etiqueta);
        header('Location: listar_pacientes.php?eliminado=1');
        exit;
    } catch (PDOException $e) {
        $mensaje = "No se pudo eliminar: el paciente tiene registros relacionados (historial, citas, etc.).";
        $tipo    = 'danger';
    }
}

// Datos del paciente
$stmtP = $pdo->prepare("SELECT * FROM pacientes WHERE id_paciente = :id");
$stmtP->execute([':id' => $id]);
$paciente = $stmtP->fetch();
if (!$paciente) { header('Location: listar_pacientes.php'); exit; }

// ¿Tiene historial clínico?
$stmtH = $pdo->prepare("SELECT * FROM historial_clinico WHERE id_paciente = :id");
$stmtH->execute([':id' => $id]);
$historial = $stmtH->fetch();

$stmtD = $pdo->prepare(
    "SELECT d.id_usuario, d.nombre, d.apellido_paterno, d.apellido_materno, d.correo, d.telefono
     FROM citas c
     JOIN perfiles d ON d.id_usuario = c.id_dentista
     WHERE c.id_paciente = :id
       AND c.id_dentista IS NOT NULL
     GROUP BY d.id_usuario
     ORDER BY COUNT(*) DESC
     LIMIT 1"
);
$stmtD->execute([':id' => $id]);
$dentistaPrincipal = $stmtD->fetch();

$stmtCitas = $pdo->prepare(
    "SELECT c.fecha, c.hora, c.motivo, c.estado_cita,
            d.nombre AS d_nombre, d.apellido_paterno AS d_ap
     FROM citas c
     LEFT JOIN perfiles d ON d.id_usuario = c.id_dentista
     WHERE c.id_paciente = :id
     ORDER BY c.fecha DESC, c.hora DESC
     LIMIT 5"
);
$stmtCitas->execute([':id' => $id]);
$ultimasCitas = $stmtCitas->fetchAll();

$edad = null;
if (!empty($paciente['fecha_nacimiento'])) {
    $nac  = new DateTime($paciente['fecha_nacimiento']);
    $hoy  = new DateTime();
    $edad = $nac->diff($hoy)->y;
}

$cuenta = obtenerCuentaPaciente($pdo, $id);

function campo(?string $v): string {
    $v = trim($v ?? '');
    return $v !== '' ? htmlspecialchars($v) : '<span class="u-16">—</span>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Perfil del paciente — Consultorio Dental" />
  <title><?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno']) ?> · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pacientes-ver-paciente">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="listar_pacientes.php">Pacientes</a>
      <span>/</span>
      <span><?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno']) ?></span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Perfil del paciente</h1>
      <p>Información completa y acciones disponibles</p>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= htmlspecialchars($mensaje) ?></div>
      </div>
    <?php endif; ?>

    <!-- Layout principal -->
    <div class="profile-layout">

      <!-- Columna izquierda -->
      <div class="u-88">

      <!-- Tarjeta de datos -->
      <div class="card">

        <!-- Hero del perfil -->
        <div class="profile-hero">
          <div class="avatar">
            <?= mb_substr($paciente['nombre'], 0, 1) . mb_substr($paciente['apellido_paterno'], 0, 1) ?>
          </div>
          <div class="profile-info">
            <h2><?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno'] . ' ' . ($paciente['apellido_materno'] ?? '')) ?></h2>
            <div class="subtitle">
              <?= $edad !== null ? "$edad años" : 'Edad desconocida' ?>
              <?php if (!empty($paciente['genero'])): ?>
                &nbsp;·&nbsp; <?= htmlspecialchars($paciente['genero']) ?>
              <?php endif; ?>
            </div>
            <div class="profile-id-badge">Paciente #<?= $id ?></div>
          </div>
        </div>

        <!-- Datos personales -->
        <div class="data-grid">
          <p class="section-title">Datos personales</p>

          <div class="data-field">
            <label>Nombre(s)</label>
            <div class="value"><?= campo($paciente['nombre']) ?></div>
          </div>
          <div class="data-field">
            <label>Apellido Paterno</label>
            <div class="value"><?= campo($paciente['apellido_paterno']) ?></div>
          </div>
          <div class="data-field">
            <label>Apellido Materno</label>
            <div class="value"><?= campo($paciente['apellido_materno']) ?></div>
          </div>
          <div class="data-field">
            <label>Fecha de Nacimiento</label>
            <div class="value">
              <?= !empty($paciente['fecha_nacimiento'])
                ? date('d/m/Y', strtotime($paciente['fecha_nacimiento'])) . ($edad !== null ? " ($edad años)" : '')
                : '<span class="u-16">—</span>' ?>
            </div>
          </div>
          <div class="data-field">
            <label>Género</label>
            <div class="value"><?= campo($paciente['genero']) ?></div>
          </div>

          <p class="section-title">Contacto</p>

          <div class="data-field">
            <label>Teléfono</label>
            <div class="value"><?= campo($paciente['telefono']) ?></div>
          </div>
          <div class="data-field">
            <label>Correo Electrónico</label>
            <div class="value"><?= campo($paciente['correo']) ?></div>
          </div>
          <div class="data-field full">
            <label>Dirección</label>
            <div class="value"><?= campo($paciente['direccion']) ?></div>
          </div>
        </div>

        <p class="fecha-registro">
          Registrado el:
          <?= !empty($paciente['fecha_registro']) ? date('d/m/Y', strtotime($paciente['fecha_registro'])) : '—' ?>
        </p>

        <div class="data-grid u-87">
          <p class="section-title">Dentista que lo atiende</p>
          <?php if ($dentistaPrincipal): ?>
            <div class="data-field">
              <label>Nombre</label>
              <div class="value">
                <?= htmlspecialchars($dentistaPrincipal['nombre'] . ' ' . $dentistaPrincipal['apellido_paterno'] . ' ' . ($dentistaPrincipal['apellido_materno'] ?? '')) ?>
              </div>
            </div>
            <div class="data-field">
              <label>Teléfono</label>
              <div class="value"><?= campo($dentistaPrincipal['telefono']) ?></div>
            </div>
            <div class="data-field">
              <label>Correo</label>
              <div class="value"><?= campo($dentistaPrincipal['correo']) ?></div>
            </div>
          <?php else: ?>
            <div class="data-field full">
              <div class="value"><span class="u-16">— Sin dentista asignado (no tiene citas con dentista registrado) —</span></div>
            </div>
          <?php endif; ?>
        </div>

        <!-- Últimas citas -->
        <?php if (!empty($ultimasCitas)): ?>
        <div class="u-87">
          <p class="section-title u-86">Últimas citas</p>
          <div class="u-85">
            <table class="u-84">
              <thead class="u-83">
                <tr>
                  <th class="u-82">Fecha</th>
                  <th class="u-82">Hora</th>
                  <th class="u-82">Motivo</th>
                  <th class="u-82">Dentista</th>
                  <th class="u-82">Estado</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($ultimasCitas as $c): ?>
                <tr>
                  <td class="u-81">
                    <?= date('d/m/Y', strtotime($c['fecha'])) ?>
                  </td>
                  <td class="u-81">
                    <?= htmlspecialchars(substr($c['hora'], 0, 5)) ?>
                  </td>
                  <td class="u-81">
                    <?= htmlspecialchars($c['motivo'] ?? '—') ?>
                  </td>
                  <td class="u-81">
                    <?= $c['d_nombre'] ? htmlspecialchars($c['d_nombre'] . ' ' . $c['d_ap']) : '<span class="u-16">—</span>' ?>
                  </td>
                  <td class="u-80">
                    <?php
                      $estado = $c['estado_cita'] ?? '';
                      $color = match(strtolower($estado)) {
                        'confirmada' => 'text-success',
                        'cancelada'  => 'text-danger',
                        'pendiente'  => 'text-warning',
                        default      => 'text-muted',
                      };
                    ?>
                    <span class="estado-cita <?= $color ?>">
                      <?= htmlspecialchars($estado ?: '—') ?>
                    </span>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php endif; ?>

      </div><!-- /card datos -->

      <!-- Historial Clínico embebido -->
      <div class="card u-74">
        <p class="section-title u-73">Historial clínico</p>
        <?php if ($historial): ?>
          <div class="u-79">
            <div class="data-field">
              <label>Alergias</label>
              <div class="value"><?= !empty(trim($historial['alergias'] ?? '')) ? nl2br(htmlspecialchars($historial['alergias'])) : '<span class="u-16">—</span>' ?></div>
            </div>
            <div class="data-field">
              <label>Enfermedades conocidas</label>
              <div class="value"><?= !empty(trim($historial['enfermedades'] ?? '')) ? nl2br(htmlspecialchars($historial['enfermedades'])) : '<span class="u-16">—</span>' ?></div>
            </div>
            <div class="data-field">
              <label>Medicamentos actuales</label>
              <div class="value"><?= !empty(trim($historial['medicamentos'] ?? '')) ? nl2br(htmlspecialchars($historial['medicamentos'])) : '<span class="u-16">—</span>' ?></div>
            </div>
            <div class="data-field">
              <label>Otros antecedentes médicos</label>
              <div class="value"><?= !empty(trim($historial['antecedentes_medicos'] ?? '')) ? nl2br(htmlspecialchars($historial['antecedentes_medicos'])) : '<span class="u-16">—</span>' ?></div>
            </div>
            <div class="data-field u-78">
              <label>Antecedentes dentales</label>
              <div class="value"><?= !empty(trim($historial['antecedentes_dentales'] ?? '')) ? nl2br(htmlspecialchars($historial['antecedentes_dentales'])) : '<span class="u-16">—</span>' ?></div>
            </div>
            <div class="data-field u-78">
              <label>Observaciones generales</label>
              <div class="value"><?= !empty(trim($historial['observaciones'] ?? '')) ? nl2br(htmlspecialchars($historial['observaciones'])) : '<span class="u-16">—</span>' ?></div>
            </div>
          </div>
          <div class="u-69">
            <a href="../historial/editar_historial.php?id=<?= $id ?>" class="btn btn-ghost btn-sm">Editar Historial</a>
            <span class="u-77">
              Actualizado: <?= $historial['fecha_actualizacion'] ? date('d/m/Y', strtotime($historial['fecha_actualizacion'])) : '—' ?>
            </span>
          </div>
        <?php else: ?>
          <div class="u-76">
            <p class="u-75">Este paciente no tiene historial clínico registrado.</p>
            <a href="../historial/crear_historial.php?id=<?= $id ?>" class="btn btn-primary btn-sm">Crear Historial Clínico</a>
          </div>
        <?php endif; ?>
      </div><!-- /historial embebido -->

      <div class="card u-74">
        <p class="section-title u-73">
          Estado de cuenta y pagos
        </p>

        <div class="u-72">
          <div class="data-field">
            <label>Costo Total Procedimientos</label>
            <div class="value u-71">
              $<?= number_format($cuenta['total_procedimientos'], 2) ?>
            </div>
            <span class="u-67"><?= $cuenta['num_procedimientos'] ?> tratamiento(s)</span>
          </div>

          <div class="data-field">
            <label>Total Abonado</label>
            <div class="value u-70">
              $<?= number_format($cuenta['total_pagado'], 2) ?>
            </div>
            <span class="u-67"><?= $cuenta['num_pagos'] ?> pago(s)</span>
          </div>

          <div class="data-field">
            <label>Saldo Pendiente</label>
            <div class="value saldo-restante <?= $cuenta['saldo_pendiente'] > 0 ? 'text-danger' : 'text-success' ?>">
              $<?= number_format($cuenta['saldo_pendiente'], 2) ?>
            </div>
            <span class="u-67">
              <?= $cuenta['saldo_pendiente'] > 0 ? 'Adeudo pendiente' : 'Al corriente' ?>
            </span>
          </div>
        </div>

        <div class="u-69">
          <?php if (($_SESSION['rol'] ?? '') !== 'admin'): ?>
          <a href="../pagos/agregar_pago.php?paciente_id=<?= $id ?>" class="btn btn-primary btn-sm">
            + Registrar Abono / Pago
          </a>
          <?php endif; ?>
          <?php if (($_SESSION['rol'] ?? '') !== 'admin'): ?>
          <a href="../pagos/estado_cuenta.php?id=<?= $id ?>" class="btn btn-ghost btn-sm">
            Ver Detalle de Cuenta Completo
          </a>
          <?php endif; ?>
        </div>
      </div><!-- /resumen financiero -->

      </div><!-- /columna izquierda -->

      <!-- Panel de acciones -->
      <div class="action-panel">
        <h3>Acciones</h3>

        <!-- Nueva cita -->
        <a href="../citas/agregar_cita.php?paciente_id=<?= $id ?>" class="btn btn-ghost">
          Nueva Cita
        </a>

        <a href="editar_paciente.php?id=<?= $id ?>" class="btn btn-ghost">
          Editar Datos del Paciente
        </a>

        <div class="action-divider"></div>

        <!-- Pagos y Cobros -->
        <?php if (($_SESSION['rol'] ?? '') !== 'admin'): ?>
        <a href="../pagos/agregar_pago.php?paciente_id=<?= $id ?>" class="btn btn-ghost">
          Registrar Abono / Pago
        </a>
        <?php endif; ?>
        <a href="../pagos/estado_cuenta.php?id=<?= $id ?>" class="btn btn-ghost">
          Estado de Cuenta
        </a>

        <div class="action-divider"></div>

        <button
          class="btn btn-danger"
          id="btn-eliminar"
          onclick="document.getElementById('modal-eliminar').classList.add('visible')"
        >
          Eliminar Paciente
        </button>

        <div class="action-divider"></div>

        <a href="listar_pacientes.php" class="btn btn-ghost">
          ← Volver a la lista
        </a>
      </div><!-- /action-panel -->

    </div><!-- /profile-layout -->

  </main>

  <div class="modal-overlay" id="modal-eliminar">
    <div class="modal-box">
      <h3>¿Eliminar paciente?</h3>
      <p>Vas a eliminar a <strong><?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno']) ?></strong>. Esta acción no se puede deshacer.</p>
      <div class="modal-actions">
        <button class="btn btn-ghost" onclick="document.getElementById('modal-eliminar').classList.remove('visible')">Cancelar</button>
        <a href="ver_paciente.php?id=<?= $id ?>&eliminar=<?= $id ?>" class="btn btn-danger">Sí, eliminar</a>
      </div>
    </div>
  </div>

  <script>
    document.getElementById('modal-eliminar').addEventListener('click', function(e) {
      if (e.target === this) this.classList.remove('visible');
    });

    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });
  </script>

</body>
</html>
