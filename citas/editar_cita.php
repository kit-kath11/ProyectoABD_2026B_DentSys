<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireLogin();

$pdo = conectarDB();

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id === 0) { header('Location: listar_citas.php'); exit; }

$stmtC = $pdo->prepare("SELECT * FROM citas WHERE id_cita = :id");
$stmtC->execute([':id' => $id]);
$cita = $stmtC->fetch();
if (!$cita) { header('Location: listar_citas.php'); exit; }
if (!puedeVerCita($pdo, $id)) { header('Location: listar_citas.php'); exit; }

// Listas auxiliares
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

$mensaje = null;
$tipo    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'id_paciente'   => trim($_POST['id_paciente']   ?? ''),
        'id_dentista'   => $esDentista ? (string)idDentistaSesion() : trim($_POST['id_dentista']   ?? ''),
        'fecha'         => trim($_POST['fecha']          ?? ''),
        'hora'          => trim($_POST['hora']           ?? ''),
        'motivo'        => trim($_POST['motivo']         ?? ''),
        'estado_cita'   => trim($_POST['estado_cita']    ?? 'Pendiente'),
        'observaciones' => trim($_POST['observaciones']  ?? ''),
    ];

    $errores = [];
    if (empty($datos['id_paciente']))  $errores[] = 'Selecciona un paciente.';
    if ($esDentista && !empty($datos['id_paciente']) && is_numeric($datos['id_paciente']) && !puedeVerPaciente($pdo, (int)$datos['id_paciente']))
        $errores[] = 'Ese paciente no pertenece a tus pacientes.';
    if (!empty($datos['id_dentista']) && (!ctype_digit((string)$datos['id_dentista']) || !esDentistaValido($pdo, (int)$datos['id_dentista'])))
        $errores[] = 'El dentista seleccionado no es válido.';
    if (empty($datos['fecha']))        $errores[] = 'La fecha es obligatoria.';
    if (empty($datos['hora']))         $errores[] = 'La hora es obligatoria.';

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
        $cita = array_merge($cita, $datos);
    } else {
        try {
            $sql = "UPDATE citas SET
                        id_paciente   = :paciente,
                        id_dentista   = :dentista,
                        fecha         = :fecha,
                        hora          = :hora,
                        motivo        = :motivo,
                        estado_cita   = :estado,
                        observaciones = :obs
                    WHERE id_cita = :id";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':paciente' => (int) $datos['id_paciente'],
                ':dentista' => !empty($datos['id_dentista']) ? (int) $datos['id_dentista'] : null,
                ':fecha'    => $datos['fecha'],
                ':hora'     => $datos['hora'],
                ':motivo'   => $datos['motivo']        ?: null,
                ':estado'   => $datos['estado_cita']   ?: 'Pendiente',
                ':obs'      => $datos['observaciones'] ?: null,
                ':id'       => $id,
            ]);

            registrarAccion($pdo, 'Citas', 'Editar',
                'Cita #' . $id . ' — paciente ' . etiquetaPaciente($pdo, (int)$datos['id_paciente'])
                . ', ' . $datos['fecha'] . ' ' . $datos['hora'] . ' (' . $datos['estado_cita'] . ')');
            header('Location: listar_citas.php?editada=1');
            exit;

        } catch (PDOException $e) {
            $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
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
  <title>Editar cita · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-citas-editar-cita">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="listar_citas.php">Citas</a><span>/</span>
      <span>Editar cita #<?= $id ?></span>
    </div>

    <div class="page-header">
      <h1>Editar cita</h1>
      <p>Modifica los datos de la cita y guarda los cambios</p>
    </div>

    <div class="cita-badge">
      Cita #<?= $id ?> &nbsp;·&nbsp;
      <?= date('d/m/Y', strtotime($cita['fecha'])) ?> a las <?= date('H:i', strtotime($cita['hora'])) ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= htmlspecialchars($mensaje) ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form id="form-editar" method="POST" action="editar_cita.php?id=<?= $id ?>" novalidate>
        <div class="form-grid">

          <p class="form-section-title">Paciente y dentista</p>

          <div class="form-group">
            <label for="id_paciente">Paciente <span class="required">*</span></label>
            <select id="id_paciente" name="id_paciente" required>
              <option value="">— Seleccionar —</option>
              <?php foreach ($pacientes as $p): ?>
                <option value="<?= $p['id_paciente'] ?>"
                  <?= (int)$cita['id_paciente'] === (int)$p['id_paciente'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($p['nombre'] . ' ' . $p['apellido_paterno'] . ' ' . ($p['apellido_materno'] ?? '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="id_dentista">Dentista <span class="u-19">(opcional)</span></label>
            <?php if ($esDentista): ?>
              <input type="hidden" id="id_dentista" name="id_dentista" value="<?= idDentistaSesion() ?>" />
              <input type="text" value="Dr. <?= htmlspecialchars($miDentistaNombre) ?>" readonly disabled />
            <?php else: ?>
            <select id="id_dentista" name="id_dentista">
              <option value="">— Sin asignar —</option>
              <?php foreach ($dentistas as $d): ?>
                <option value="<?= $d['id_dentista'] ?>"
                  <?= (int)($cita['id_dentista'] ?? 0) === (int)$d['id_dentista'] ? 'selected' : '' ?>>
                  Dr. <?= htmlspecialchars($d['nombre'] . ' ' . $d['apellido_paterno']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php endif; /* esDentista */ ?>
          </div>

          <p class="form-section-title">Fecha y hora</p>

          <div class="form-group">
            <label for="fecha">Fecha <span class="required">*</span></label>
            <input type="date" id="fecha" name="fecha" value="<?= val('fecha', $cita) ?>" required />
          </div>

          <div class="form-group">
            <label for="hora">Hora <span class="required">*</span></label>
            <input type="time" id="hora" name="hora" value="<?= val('hora', $cita) ?>" required />
            <div class="hora-slots" id="hora-slots">
              <?php
              $slots = ['08:00','09:00','10:00','11:00','12:00','13:00',
                        '14:00','15:00','16:00','17:00','18:00','19:00'];
              foreach ($slots as $s): ?>
                <span class="hora-slot" data-hora="<?= $s ?>"><?= $s ?></span>
              <?php endforeach; ?>
            </div>
          </div>

          <p class="form-section-title">Detalles</p>

          <div class="form-group full">
            <label>Tratamiento / Motivo de la cita</label>

            <?php
              $motivoActual   = $cita['motivo'] ?? '';
              $nombresTratat  = array_column($tratamientos, 'nombre_tratamiento');
              $esPersonalizado = $motivoActual !== '' && !in_array($motivoActual, $nombresTratat);
            ?>

            <?php if (!empty($tratamientos)): ?>
              <div class="tratamiento-cards" id="trat-cards">
                <?php foreach ($tratamientos as $t):
                  $meta = [];
                  if ($t['duracion_estimada']) $meta[] = $t['duracion_estimada'] . ' min';
                  if ($t['costo'])             $meta[] = '$' . number_format((float)$t['costo'], 2);
                  $metaStr     = implode(' · ', $meta);
                  $preSelected = $motivoActual === $t['nombre_tratamiento'] ? 'selected' : '';
                ?>
                  <div
                    class="trat-card <?= $preSelected ?>"
                    data-nombre="<?= htmlspecialchars($t['nombre_tratamiento']) ?>"
                    onclick="seleccionarTratamiento(this)"
                  >
                    <div class="trat-nombre"><?= htmlspecialchars($t['nombre_tratamiento']) ?></div>
                    <?php if ($metaStr): ?><div class="trat-meta"><?= htmlspecialchars($metaStr) ?></div><?php endif; ?>
                  </div>
                <?php endforeach; ?>
                <div
                  class="trat-card <?= $esPersonalizado ? 'selected' : '' ?>"
                  data-nombre="__otro__"
                  onclick="seleccionarTratamiento(this)"
                >
                  <div class="trat-nombre">Otro / Personalizado</div>
                  <div class="trat-meta">Escribir motivo manualmente</div>
                </div>
              </div>
            <?php endif; ?>

            <input type="hidden" id="motivo" name="motivo" value="<?= htmlspecialchars($motivoActual) ?>" />

            <div class="motivo-custom <?= $esPersonalizado ? 'visible' : '' ?>" id="motivo-custom-wrap">
              <input
                type="text"
                id="motivo-texto"
                placeholder="Describe el motivo de la cita…"
                maxlength="255"
                value="<?= $esPersonalizado ? htmlspecialchars($motivoActual) : '' ?>"
                oninput="document.getElementById('motivo').value = this.value"
              />
              <span class="field-hint">Máximo 255 caracteres</span>
            </div>

            <?php if (empty($tratamientos)): ?>
              <input type="text" name="motivo"
                placeholder="Ej: Limpieza dental, revisión general…"
                maxlength="255" value="<?= htmlspecialchars($motivoActual) ?>" />
              <span class="field-hint">
                <a href="../tratamientos/catalogo.php" target="_blank">Administrar catálogo →</a>
              </span>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label for="estado_cita">Estado</label>
            <select id="estado_cita" name="estado_cita">
              <option value="Pendiente"  <?= ($cita['estado_cita'] ?? '') === 'Pendiente'  ? 'selected' : '' ?>>Pendiente</option>
              <option value="Completada" <?= ($cita['estado_cita'] ?? '') === 'Completada' ? 'selected' : '' ?>>Completada</option>
              <option value="Cancelada"  <?= ($cita['estado_cita'] ?? '') === 'Cancelada'  ? 'selected' : '' ?>>Cancelada</option>
            </select>
          </div>

          <div class="form-group full">
            <label for="observaciones">Observaciones</label>
            <textarea id="observaciones" name="observaciones" maxlength="500"
              placeholder="Notas adicionales…"><?= val('observaciones', $cita) ?></textarea>
          </div>

        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Cambios
          </button>
          <a href="listar_citas.php" class="btn btn-ghost">← Volver</a>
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

    const inputHora = document.getElementById('hora');
    const slots     = document.querySelectorAll('.hora-slot');

    function actualizarSlots() {
      const val = inputHora.value.substring(0, 5);
      slots.forEach(s => s.classList.toggle('active', s.dataset.hora === val));
    }
    slots.forEach(s => {
      s.addEventListener('click', () => { inputHora.value = s.dataset.hora; actualizarSlots(); });
    });
    inputHora.addEventListener('change', actualizarSlots);
    actualizarSlots();

    document.getElementById('form-editar').addEventListener('submit', function(e) {
      const pac  = document.getElementById('id_paciente').value;
      const fecha = document.getElementById('fecha').value;
      const hora  = document.getElementById('hora').value;
      if (!pac)   { e.preventDefault(); alert('Selecciona un paciente.'); return; }
      if (!fecha) { e.preventDefault(); alert('La fecha es obligatoria.');  return; }
      if (!hora)  { e.preventDefault(); alert('La hora es obligatoria.');   return; }

      const btn = document.getElementById('btn-guardar');
      setTimeout(() => { btn.disabled = true; btn.textContent = 'Guardando…'; }, 0);
    });
  </script>

</body>
</html>
