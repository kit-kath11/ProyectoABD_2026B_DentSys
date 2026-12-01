<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';

requireLogin();

$pdo     = conectarDB();
$mensaje = null;
$tipo    = null;
$datos   = [];
$hDatos  = [];

$yo = usuarioActual();

$listaDentistas = listarDentistas($pdo);

$esDentista = esDentistaSesion();
$miDentistaNombre = '';
if ($esDentista) {
    foreach ($listaDentistas as $d) {
        if ((int)$d['id_dentista'] === idDentistaSesion()) { $miDentistaNombre = $d['nombre_completo']; break; }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'id_dentista'      => $esDentista ? (string)idDentistaSesion() : trim($_POST['id_dentista'] ?? ''),
        'nombre'           => trim($_POST['nombre']           ?? ''),
        'apellido_paterno' => trim($_POST['apellido_paterno'] ?? ''),
        'apellido_materno' => trim($_POST['apellido_materno'] ?? ''),
        'fecha_nacimiento' => trim($_POST['fecha_nacimiento'] ?? ''),
        'genero'           => trim($_POST['genero']           ?? ''),
        'telefono'         => trim($_POST['telefono']         ?? ''),
        'correo'           => trim($_POST['correo']           ?? ''),
        'direccion'        => trim($_POST['direccion']        ?? ''),
    ];

    $hDatos = [
        'alergias'              => trim($_POST['alergias']              ?? ''),
        'enfermedades'          => trim($_POST['enfermedades']          ?? ''),
        'medicamentos'          => trim($_POST['medicamentos']          ?? ''),
        'antecedentes_medicos'  => trim($_POST['antecedentes_medicos']  ?? ''),
        'antecedentes_dentales' => trim($_POST['antecedentes_dentales'] ?? ''),
        'observaciones'         => trim($_POST['observaciones']         ?? ''),
    ];

    // Validaciones básicas
    $errores = [];
    if (empty($datos['nombre']))           $errores[] = 'El nombre es obligatorio.';
    if (empty($datos['apellido_paterno'])) $errores[] = 'El apellido paterno es obligatorio.';

    // Validación de correo
    if (!empty($datos['correo']) && !filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'El correo electrónico no tiene un formato válido.';
    }

    // Validación de teléfono
    if (!empty($datos['telefono'])) {
        $telefonoLimpio = preg_replace('/\D/', '', $datos['telefono']); // quitar todo lo que no sea dígito
        if (strlen($telefonoLimpio) < 10) {
            $errores[] = 'El teléfono debe tener al menos 10 dígitos numéricos.';
        }
    }

    if (!empty($datos['fecha_nacimiento'])) {
        $fechaNac = new DateTime($datos['fecha_nacimiento']);
        $hoy      = new DateTime();
        $hoy->setTime(0, 0, 0);

        if ($fechaNac >= $hoy) {
            $errores[] = 'La fecha de nacimiento no puede ser hoy ni una fecha futura.';
        }

        $hace100 = (new DateTime())->modify('-100 years');
        if ($fechaNac < $hace100) {
            $errores[] = 'La fecha de nacimiento no puede ser mayor a 100 años atrás.';
        }
    }

    // Validación: nombre duplicado
    if (empty($errores)) {
        $chk = $pdo->prepare(
            "SELECT COUNT(*) FROM pacientes
             WHERE nombre = :nombre
               AND apellido_paterno = :ap
               AND COALESCE(apellido_materno,'') = COALESCE(:am,'')"
        );
        $chk->execute([
            ':nombre' => $datos['nombre'],
            ':ap'     => $datos['apellido_paterno'],
            ':am'     => $datos['apellido_materno'] ?: null,
        ]);
        if ($chk->fetchColumn() > 0) {
            $errores[] = 'Ya existe un paciente registrado con ese nombre completo.';
        }
    }

    if ($datos['id_dentista'] === '' || !ctype_digit($datos['id_dentista']) || !esDentistaValido($pdo, (int)$datos['id_dentista'])) {
        $errores[] = $esDentista
            ? 'Completa tu perfil de dentista en Perfiles antes de registrar pacientes.'
            : 'Selecciona un dentista responsable.';
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $idPerfilInsertar = (int)$datos['id_dentista'];

            $sql = "INSERT INTO pacientes
                        (nombre, apellido_paterno, apellido_materno,
                         fecha_nacimiento, genero, telefono, correo,
                         direccion, fecha_registro, id_dentista)
                    VALUES
                        (:nombre, :apellido_paterno, :apellido_materno,
                         :fecha_nacimiento, :genero, :telefono, :correo,
                         :direccion, CURDATE(), :id_dentista)";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':nombre'           => $datos['nombre'],
                ':apellido_paterno' => $datos['apellido_paterno'],
                ':apellido_materno' => $datos['apellido_materno'] ?: null,
                ':fecha_nacimiento' => $datos['fecha_nacimiento'] ?: null,
                ':genero'           => $datos['genero']           ?: null,
                ':telefono'         => $datos['telefono']         ?: null,
                ':correo'           => $datos['correo']           ?: null,
                ':direccion'        => $datos['direccion']        ?: null,
                ':id_dentista'      => $idPerfilInsertar,
            ]);

            $nuevoId = $pdo->lastInsertId();

            $hayHistorial = array_filter($hDatos, fn($v) => $v !== '');
            if (!empty($hayHistorial)) {
                $stmtH = $pdo->prepare(
                    "INSERT INTO historial_clinico
                         (id_paciente, alergias, enfermedades, medicamentos,
                          antecedentes_medicos, antecedentes_dentales,
                          observaciones, fecha_actualizacion)
                     VALUES
                         (:id, :alergias, :enfermedades, :medicamentos,
                          :ant_med, :ant_den, :obs, CURDATE())"
                );
                $stmtH->execute([
                    ':id'           => $nuevoId,
                    ':alergias'     => $hDatos['alergias']              ?: null,
                    ':enfermedades' => $hDatos['enfermedades']          ?: null,
                    ':medicamentos' => $hDatos['medicamentos']          ?: null,
                    ':ant_med'      => $hDatos['antecedentes_medicos']  ?: null,
                    ':ant_den'      => $hDatos['antecedentes_dentales'] ?: null,
                    ':obs'          => $hDatos['observaciones']         ?: null,
                ]);
            }

            registrarAccion($pdo, 'Pacientes', 'Crear', 'Paciente: ' . $datos['nombre'] . ' ' . $datos['apellido_paterno']);
            header('Location: listar_pacientes.php?msg=agregado');
            exit;

        } catch (PDOException $e) {
            $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $datos): string {
    return htmlspecialchars($datos[$key] ?? '');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Registrar nuevo paciente — Consultorio Dental" />
  <title>Agregar paciente · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pacientes-agregar-paciente">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <span>Agregar paciente</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Nuevo paciente</h1>
      <p>Completa los datos para registrar al paciente en el sistema</p>
    </div>

    <!-- Alerta de resultado -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" role="alert" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <!-- Formulario -->
    <div class="card">
      <form id="form-paciente" method="POST" action="agregar_paciente.php" novalidate>

        <div class="form-grid">

          <!-- Datos personales -->
          <p class="form-section-title">Datos personales</p>

          <div class="form-group full">
            <label for="id_dentista">Dentista Responsable <span class="required">*</span></label>
            <?php if ($esDentista): ?>
              <input type="hidden" id="id_dentista" name="id_dentista" value="<?= idDentistaSesion() ?>" />
              <input type="text" value="<?= htmlspecialchars($miDentistaNombre !== '' ? $miDentistaNombre : ($yo['nombre'] ?: $yo['username'])) ?>" readonly disabled />
              <span class="field-hint">Asignado automáticamente a tu cuenta.</span>
            <?php else: ?>
            <select id="id_dentista" name="id_dentista" required>
              <option value="" disabled <?= empty($datos['id_dentista']) ? 'selected' : '' ?>>Seleccionar dentista...</option>
              <?php foreach ($listaDentistas as $d): ?>
                <option value="<?= $d['id_dentista'] ?>"
                  <?= (string)($datos['id_dentista'] ?? '') === (string)$d['id_dentista'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($d['nombre_completo']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (empty($listaDentistas)): ?>
              <span class="field-hint">No hay dentistas registrados. Crea un perfil de administrador en Perfiles.</span>
            <?php else: ?>
              <span class="field-hint">Solo se muestran los dentistas (administradores).</span>
            <?php endif; ?>
            <?php endif; /* esDentista */ ?>
          </div>

          <div class="form-group">
            <label for="nombre">Nombre(s) <span class="required">*</span></label>
            <input
              type="text"
              id="nombre"
              name="nombre"
              placeholder="Ej: María Elena"
              maxlength="100"
              required
              value="<?= val('nombre', $datos) ?>"
            />
          </div>

          <div class="form-group">
            <label for="apellido_paterno">Apellido Paterno <span class="required">*</span></label>
            <input
              type="text"
              id="apellido_paterno"
              name="apellido_paterno"
              placeholder="Ej: González"
              maxlength="100"
              required
              value="<?= val('apellido_paterno', $datos) ?>"
            />
          </div>

          <div class="form-group">
            <label for="apellido_materno">Apellido Materno</label>
            <input
              type="text"
              id="apellido_materno"
              name="apellido_materno"
              placeholder="Ej: Ramírez"
              maxlength="100"
              value="<?= val('apellido_materno', $datos) ?>"
            />
          </div>

          <div class="form-group">
            <label for="fecha_nacimiento">Fecha de Nacimiento</label>
            <input
              type="date"
              id="fecha_nacimiento"
              name="fecha_nacimiento"
              min="<?= date('Y-m-d', strtotime('-100 years')) ?>"
              max="<?= date('Y-m-d', strtotime('-1 day')) ?>"
              value="<?= val('fecha_nacimiento', $datos) ?>"
            />
          </div>

          <div class="form-group">
            <label for="genero">Género</label>
            <select id="genero" name="genero">
              <option value="" disabled <?= empty($datos['genero']) ? 'selected' : '' ?>>Seleccionar…</option>
              <option value="Masculino"     <?= (($datos['genero'] ?? '') === 'Masculino')     ? 'selected' : '' ?>>Masculino</option>
              <option value="Femenino"      <?= (($datos['genero'] ?? '') === 'Femenino')      ? 'selected' : '' ?>>Femenino</option>
              <option value="No binario"    <?= (($datos['genero'] ?? '') === 'No binario')    ? 'selected' : '' ?>>No binario</option>
              <option value="Prefiero no decir" <?= (($datos['genero'] ?? '') === 'Prefiero no decir') ? 'selected' : '' ?>>Prefiero no decir</option>
            </select>
          </div>

          <!-- Contacto -->
          <p class="form-section-title">Información de contacto</p>

          <div class="form-group">
            <label for="telefono">Teléfono</label>
            <input
              type="tel"
              id="telefono"
              name="telefono"
              placeholder="Ej: 5551234567"
              maxlength="10"
              value="<?= val('telefono', $datos) ?>"
            />
            <span class="field-hint">Solo números, mínimo 10 dígitos</span>
          </div>

          <div class="form-group">
            <label for="correo">Correo Electrónico</label>
            <input
              type="email"
              id="correo"
              name="correo"
              placeholder="ejemplo@correo.com"
              maxlength="150"
              value="<?= val('correo', $datos) ?>"
            />
          </div>

          <div class="form-group full">
            <label for="direccion">Dirección</label>
            <textarea
              id="direccion"
              name="direccion"
              placeholder="Calle, número, colonia, ciudad, CP…"
              maxlength="255"
            ><?= val('direccion', $datos) ?></textarea>
            <span class="field-hint">Máximo 255 caracteres</span>
          </div>

        </div><!-- /form-grid -->

        <!-- Historial Clínico (opcional) -->
        <div class="historial-toggle" id="historial-toggle" onclick="toggleHistorial()">
          <span>Historial Clínico (opcional)</span>
          <span class="arrow">&#9662;</span>
        </div>
        <div class="historial-body" id="historial-body">
          <div class="form-grid-1">

            <p class="form-section-title">Antecedentes médicos</p>

            <div class="form-group">
              <label for="alergias">Alergias</label>
              <textarea id="alergias" name="alergias" placeholder="Ej: Penicilina, látex…"><?= val('alergias', $hDatos) ?></textarea>
            </div>

            <div class="form-group">
              <label for="enfermedades">Enfermedades conocidas</label>
              <textarea id="enfermedades" name="enfermedades" placeholder="Ej: Diabetes tipo 2, hipertensión…"><?= val('enfermedades', $hDatos) ?></textarea>
            </div>

            <div class="form-group">
              <label for="medicamentos">Medicamentos actuales</label>
              <textarea id="medicamentos" name="medicamentos" placeholder="Ej: Metformina 500mg…"><?= val('medicamentos', $hDatos) ?></textarea>
            </div>

            <div class="form-group">
              <label for="antecedentes_medicos">Otros antecedentes médicos</label>
              <textarea id="antecedentes_medicos" name="antecedentes_medicos" placeholder="Cirugías, hospitalizaciones, etc."><?= val('antecedentes_medicos', $hDatos) ?></textarea>
            </div>

            <p class="form-section-title">Antecedentes dentales</p>

            <div class="form-group">
              <label for="antecedentes_dentales">Antecedentes dentales</label>
              <textarea id="antecedentes_dentales" name="antecedentes_dentales" placeholder="Ej: Extracciones previas, ortodoncia, implantes…"><?= val('antecedentes_dentales', $hDatos) ?></textarea>
            </div>

            <div class="form-group">
              <label for="observaciones">Observaciones generales</label>
              <textarea id="observaciones" name="observaciones" placeholder="Cualquier dato adicional relevante…"><?= val('observaciones', $hDatos) ?></textarea>
            </div>

          </div>
        </div><!-- /historial-body -->

        <!-- Acciones -->
        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Paciente
          </button>
          <button type="reset" class="btn btn-ghost btn-reset" id="btn-limpiar">
            Limpiar
          </button>
          <a href="../index.php" class="btn btn-ghost u-8">
            ← Volver al Panel
          </a>
        </div>

      </form>
    </div><!-- /card -->

  </main>

  <script>
    // Acordeón historial
    function toggleHistorial() {
      const toggle = document.getElementById('historial-toggle');
      const body   = document.getElementById('historial-body');
      toggle.classList.toggle('open');
      body.classList.toggle('open');
    }

    <?php
    $hayDatosH = !empty(array_filter($hDatos, fn($v) => $v !== ''));
    if ($hayDatosH): ?>
    document.getElementById('historial-toggle').classList.add('open');
    document.getElementById('historial-body').classList.add('open');
    <?php endif; ?>

    const alerta = document.getElementById('alerta-resultado');
    if (alerta) {
      alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    document.getElementById('btn-limpiar').addEventListener('click', function (e) {
      if (!confirm('¿Deseas limpiar todos los campos del formulario?')) {
        e.preventDefault();
      }
    });

    // Teléfono
    document.getElementById('telefono').addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '');
    });

    document.getElementById('form-paciente').addEventListener('submit', function (e) {
      const nombre   = document.getElementById('nombre').value.trim();
      const apPat    = document.getElementById('apellido_paterno').value.trim();
      const correo   = document.getElementById('correo').value.trim();
      const telefono = document.getElementById('telefono').value.trim();
      const fechaNac = document.getElementById('fecha_nacimiento').value;

      // Dentista responsable obligatorio
      if (!document.getElementById('id_dentista').value) {
        e.preventDefault();
        alert('Selecciona un dentista responsable.');
        return;
      }

      // Campos obligatorios
      if (!nombre || !apPat) {
        e.preventDefault();
        alert('El nombre y apellido paterno son campos obligatorios.');
        return;
      }

      // Validación de correo
      if (correo && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
        e.preventDefault();
        alert('El formato del correo electrónico no es válido.');
        return;
      }

      // Validación de teléfono
      if (telefono) {
        const soloDigitos = telefono.replace(/\D/g, '');
        if (soloDigitos.length < 10) {
          e.preventDefault();
          alert('El teléfono debe tener al menos 10 dígitos numéricos.');
          return;
        }
      }

      if (fechaNac) {
        const hoy      = new Date();
        hoy.setHours(0, 0, 0, 0);
        const nacimiento = new Date(fechaNac + 'T00:00:00');
        const hace100    = new Date();
        hace100.setFullYear(hace100.getFullYear() - 100);

        if (nacimiento >= hoy) {
          e.preventDefault();
          alert('La fecha de nacimiento no puede ser hoy ni una fecha futura.');
          return;
        }
        if (nacimiento < hace100) {
          e.preventDefault();
          alert('La fecha de nacimiento no puede ser mayor a 100 años atrás.');
          return;
        }
      }

      const btn = document.getElementById('btn-guardar');
      btn.disabled = true;
      btn.textContent = 'Guardando…';
    });
  </script>

</body>
</html>
