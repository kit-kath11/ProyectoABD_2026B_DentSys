<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireLogin();

$pdo     = conectarDB();
$mensaje = null;
$tipo    = null;
$datos   = [];

$preId = isset($_GET['paciente_id']) && is_numeric($_GET['paciente_id']) ? (int) $_GET['paciente_id'] : 0;

$pacientes = $pdo->query(
    "SELECT id_paciente, nombre, apellido_paterno, apellido_materno
     FROM pacientes WHERE 1=1 " . filtroPacientesDentista('pacientes') . "
     ORDER BY nombre, apellido_paterno, apellido_materno"
)->fetchAll();

$dentistas = listarDentistas($pdo);

$esDentista = esDentistaSesion();
$miDentistaNombre = '';
if ($esDentista) {
    $yoSes = usuarioActual();
    $miDentistaNombre = $yoSes['nombre'] ?: $yoSes['username'];
    foreach ($dentistas as $d) {
        if ((int)$d['id_dentista'] === idDentistaSesion()) { $miDentistaNombre = $d['nombre_completo']; break; }
    }
}

$tratamientos = $pdo->query(
    "SELECT id_tratamiento, nombre_tratamiento, duracion_estimada, costo
     FROM tratamientos
     WHERE LOWER(COALESCE(estado,'activo')) = 'activo'
     ORDER BY nombre_tratamiento"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'id_paciente'  => trim($_POST['id_paciente']  ?? ''),
        'id_dentista'  => $esDentista ? (string)idDentistaSesion() : trim($_POST['id_dentista']  ?? ''),
        'fecha'        => trim($_POST['fecha']         ?? ''),
        'hora'         => trim($_POST['hora']          ?? ''),
        'motivo'       => trim($_POST['motivo']        ?? ''),
        'estado_cita'  => trim($_POST['estado_cita']   ?? 'Pendiente'),
        'observaciones'=> trim($_POST['observaciones'] ?? ''),
    ];

    $errores = [];

    if (empty($datos['id_paciente']) || !is_numeric($datos['id_paciente']))
        $errores[] = 'Debes seleccionar un paciente.';
    if ($esDentista && !empty($datos['id_paciente']) && is_numeric($datos['id_paciente']) && !puedeVerPaciente($pdo, (int)$datos['id_paciente']))
        $errores[] = 'Ese paciente no pertenece a tus pacientes.';
    if (!empty($datos['id_dentista']) && (!ctype_digit((string)$datos['id_dentista']) || !esDentistaValido($pdo, (int)$datos['id_dentista'])))
        $errores[] = 'El dentista seleccionado no es válido.';
    if (empty($datos['fecha']))
        $errores[] = 'La fecha de la cita es obligatoria.';
    if (empty($datos['hora']))
        $errores[] = 'La hora de la cita es obligatoria.';

    if (!empty($datos['fecha'])) {
        $fechaCita = new DateTime($datos['fecha']);
        $hoy       = new DateTime();
        $hoy->setTime(0, 0, 0);
        if ($fechaCita < $hoy) {
            $errores[] = 'La fecha de la cita no puede ser en el pasado.';
        }
    }

    if (empty($errores)) {
        $chk = $pdo->prepare(
            "SELECT COUNT(*) FROM citas
             WHERE id_paciente = :p AND fecha = :f AND hora = :h"
        );
        $chk->execute([':p' => $datos['id_paciente'], ':f' => $datos['fecha'], ':h' => $datos['hora']]);
        if ($chk->fetchColumn() > 0) {
            $errores[] = 'Ya existe una cita para ese paciente en esa fecha y hora.';
        }
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $sql = "INSERT INTO citas
                        (id_paciente, id_dentista, fecha, hora, motivo, estado_cita, observaciones)
                    VALUES
                        (:paciente, :dentista, :fecha, :hora, :motivo, :estado, :obs)";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':paciente'  => (int) $datos['id_paciente'],
                ':dentista'  => !empty($datos['id_dentista']) ? (int) $datos['id_dentista'] : null,
                ':fecha'     => $datos['fecha'],
                ':hora'      => $datos['hora'],
                ':motivo'    => $datos['motivo']        ?: null,
                ':estado'    => $datos['estado_cita']   ?: 'Pendiente',
                ':obs'       => $datos['observaciones'] ?: null,
            ]);

            $nuevaId = $pdo->lastInsertId();
            registrarAccion($pdo, 'Citas', 'Crear',
                'Cita #' . $nuevaId . ' — paciente ' . etiquetaPaciente($pdo, (int)$datos['id_paciente'])
                . ', ' . $datos['fecha'] . ' ' . $datos['hora']);
            header("Location: listar_citas.php?nueva=$nuevaId");
            exit;

        } catch (PDOException $e) {
            $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $d): string { return htmlspecialchars($d[$key] ?? ''); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Agendar nueva cita — Consultorio Dental" />
  <title>Nueva cita · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-citas-agregar-cita">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="listar_citas.php">Citas</a><span>/</span>
      <span>Nueva cita</span>
    </div>

    <div class="page-header">
      <h1>Nueva cita</h1>
      <p>Agenda una cita para un paciente del consultorio</p>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= htmlspecialchars($mensaje) ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form id="form-cita" method="POST" action="agregar_cita.php" novalidate>
        <div class="form-grid">

          <!-- Paciente y Dentista -->
          <p class="form-section-title">Paciente y dentista</p>

          <div class="form-group">
            <label for="id_paciente">Paciente <span class="required">*</span></label>
            <select id="id_paciente" name="id_paciente" required>
              <option value="">— Seleccionar paciente —</option>
              <?php foreach ($pacientes as $p): ?>
                <option value="<?= $p['id_paciente'] ?>"
                  <?= ((int)($datos['id_paciente'] ?? $preId) === (int)$p['id_paciente']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($p['nombre'] . ' ' . $p['apellido_paterno'] . ' ' . ($p['apellido_materno'] ?? '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="id_dentista">Dentista <?php if (!$esDentista): ?><span class="u-19">(opcional)</span><?php endif; ?></label>
            <?php if ($esDentista): ?>
              <input type="hidden" id="id_dentista" name="id_dentista" value="<?= idDentistaSesion() ?>" />
              <input type="text" value="Dr. <?= htmlspecialchars($miDentistaNombre) ?>" readonly disabled />
              <span class="field-hint">Asignado automáticamente a tu cuenta.</span>
            <?php else: ?>
            <select id="id_dentista" name="id_dentista">
              <option value="">— Sin asignar —</option>
              <?php foreach ($dentistas as $d): ?>
                <option value="<?= $d['id_dentista'] ?>"
                  <?= ((int)($datos['id_dentista'] ?? 0) === (int)$d['id_dentista']) ? 'selected' : '' ?>>
                  Dr. <?= htmlspecialchars($d['nombre'] . ' ' . $d['apellido_paterno']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (empty($dentistas)): ?>
              <span class="field-hint">No hay dentistas registrados aún.</span>
            <?php endif; ?>
            <?php endif; /* esDentista */ ?>
          </div>

          <!-- Fecha y Hora -->
          <p class="form-section-title">Fecha y hora</p>

          <div class="form-group">
            <label for="fecha">Fecha de la cita <span class="required">*</span></label>
            <input
              type="date"
              id="fecha"
              name="fecha"
              min="<?= date('Y-m-d') ?>"
              value="<?= val('fecha', $datos) ?>"
              required
            />
          </div>

          <div class="form-group">
            <label for="hora">Hora <span class="required">*</span></label>
            <input
              type="time"
              id="hora"
              name="hora"
              value="<?= val('hora', $datos) ?>"
              required
            />
            <span class="field-hint">Horario de atención: 08:00 – 20:00</span>
            <!-- Slots rápidos -->
            <div class="hora-slots" id="hora-slots">
              <?php
              $slots = ['08:00','09:00','10:00','11:00','12:00','13:00',
                        '14:00','15:00','16:00','17:00','18:00','19:00'];
              foreach ($slots as $s): ?>
                <span class="hora-slot" data-hora="<?= $s ?>"><?= $s ?></span>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Detalles -->
          <p class="form-section-title">Detalles de la cita</p>

          <div class="form-group full">
            <label>Tratamiento / Motivo de la cita</label>

            <?php if (!empty($tratamientos)): ?>
              <!-- Cards de tratamientos -->
              <div class="tratamiento-cards" id="trat-cards">
                <?php foreach ($tratamientos as $t):
                  $meta = [];
                  if ($t['duracion_estimada']) $meta[] = $t['duracion_estimada'] . ' min';
                  if ($t['costo'])             $meta[] = '$' . number_format((float)$t['costo'], 2);
                  $metaStr = implode(' · ', $meta);
                  $preSelected = val('motivo', $datos) === $t['nombre_tratamiento'] ? 'selected' : '';
                ?>
                  <div
                    class="trat-card <?= $preSelected ?>"
                    data-nombre="<?= htmlspecialchars($t['nombre_tratamiento']) ?>"
                    data-duracion="<?= (int)($t['duracion_estimada'] ?? 0) ?>"
                    onclick="seleccionarTratamiento(this)"
                  >
                    <div class="trat-nombre"><?= htmlspecialchars($t['nombre_tratamiento']) ?></div>
                    <?php if ($metaStr): ?><div class="trat-meta"><?= htmlspecialchars($metaStr) ?></div><?php endif; ?>
                  </div>
                <?php endforeach; ?>
                <div
                  class="trat-card <?= (!empty($datos['motivo']) && !in_array($datos['motivo'], array_column($tratamientos, 'nombre_tratamiento'))) ? 'selected' : '' ?>"
                  data-nombre="__otro__"
                  onclick="seleccionarTratamiento(this)"
                >
                  <div class="trat-nombre">Otro / Personalizado</div>
                  <div class="trat-meta">Escribir motivo manualmente</div>
                </div>
              </div>
            <?php endif; ?>

            <input type="hidden" id="motivo" name="motivo" value="<?= val('motivo', $datos) ?>" />

            <div class="motivo-custom <?= (!empty($datos['motivo']) && !empty($tratamientos) && !in_array($datos['motivo'], array_column($tratamientos, 'nombre_tratamiento'))) ? 'visible' : '' ?>" id="motivo-custom-wrap">
              <input
                type="text"
                id="motivo-texto"
                placeholder="Describe el motivo de la cita…"
                maxlength="255"
                value="<?= (!empty($datos['motivo']) && !empty($tratamientos) && !in_array($datos['motivo'], array_column($tratamientos, 'nombre_tratamiento'))) ? val('motivo', $datos) : '' ?>"
                oninput="document.getElementById('motivo').value = this.value"
              />
              <span class="field-hint">Máximo 255 caracteres</span>
            </div>

            <?php if (empty($tratamientos)): ?>
              <input
                type="text"
                id="motivo-fallback"
                name="motivo"
                placeholder="Ej: Limpieza dental, revisión general, extracción…"
                maxlength="255"
                value="<?= val('motivo', $datos) ?>"
              />
              <span class="field-hint">
                <a href="../tratamientos/catalogo.php" target="_blank">Administrar catálogo de tratamientos →</a>
              </span>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="estado_cita">Estado</label>
            <select id="estado_cita" name="estado_cita">
              <option value="Pendiente"  <?= ($datos['estado_cita'] ?? 'Pendiente') === 'Pendiente'  ? 'selected' : '' ?>>Pendiente</option>
              <option value="Completada" <?= ($datos['estado_cita'] ?? '') === 'Completada' ? 'selected' : '' ?>>Completada</option>
              <option value="Cancelada"  <?= ($datos['estado_cita'] ?? '') === 'Cancelada'  ? 'selected' : '' ?>>Cancelada</option>
            </select>
          </div>

          <div class="form-group full">
            <label for="observaciones">Observaciones adicionales</label>
            <textarea
              id="observaciones"
              name="observaciones"
              placeholder="Instrucciones especiales, notas para el dentista…"
              maxlength="500"
            ><?= val('observaciones', $datos) ?></textarea>
            <span class="field-hint">Máximo 500 caracteres</span>
          </div>

        </div><!-- /form-grid -->

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Agendar Cita
          </button>
          <a href="listar_citas.php" class="btn btn-ghost">Ver Citas</a>
          <a href="../index.php" class="btn btn-ghost u-8">Panel</a>
        </div>

      </form>
    </div>

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    // Selector de tratamiento
    function seleccionarTratamiento(card) {
      document.querySelectorAll('.trat-card').forEach(c => c.classList.remove('selected'));
      card.classList.add('selected');

      const nombre   = card.dataset.nombre;
      const customEl = document.getElementById('motivo-custom-wrap');
      const motivoEl = document.getElementById('motivo');
      const textoEl  = document.getElementById('motivo-texto');

      if (nombre === '__otro__') {
        customEl?.classList.add('visible');
        if (textoEl) {
          textoEl.focus();
          motivoEl.value = textoEl.value;
        }
      } else {
        customEl?.classList.remove('visible');
        if (textoEl) textoEl.value = '';
        motivoEl.value = nombre;
      }
    }

    document.querySelectorAll('.trat-card.selected').forEach(card => {
      if (card.dataset.nombre === '__otro__') {
        document.getElementById('motivo-custom-wrap')?.classList.add('visible');
      }
    });

    const inputHora  = document.getElementById('hora');
    const slots      = document.querySelectorAll('.hora-slot');

    function actualizarSlots() {
      slots.forEach(s => s.classList.toggle('active', s.dataset.hora === inputHora.value));
    }

    slots.forEach(s => {
      s.addEventListener('click', () => {
        inputHora.value = s.dataset.hora;
        actualizarSlots();
      });
    });
    inputHora.addEventListener('change', actualizarSlots);
    actualizarSlots();

    document.getElementById('form-cita').addEventListener('submit', function(e) {
      const pac   = document.getElementById('id_paciente').value;
      const fecha = document.getElementById('fecha').value;
      const hora  = document.getElementById('hora').value;

      if (!pac)   { e.preventDefault(); alert('Selecciona un paciente.'); return; }
      if (!fecha) { e.preventDefault(); alert('La fecha es obligatoria.');  return; }
      if (!hora)  { e.preventDefault(); alert('La hora es obligatoria.');   return; }

      const [h] = hora.split(':').map(Number);
      if (h < 8 || h >= 20) {
        e.preventDefault();
        alert('El horario de atención es de 08:00 a 20:00.');
        return;
      }

      const btn = document.getElementById('btn-guardar');
      setTimeout(() => { btn.disabled = true; btn.textContent = 'Guardando…'; }, 0);
    });
  </script>

</body>
</html>
