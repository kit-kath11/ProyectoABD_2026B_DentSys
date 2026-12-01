<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';

requireLogin();

$pdo = conectarDB();

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id === 0) {
    header('Location: listar_pacientes.php');
    exit;
}

requirePacientePropio($pdo, $id, 'listar_pacientes.php');

$stmt = $pdo->prepare("SELECT * FROM pacientes WHERE id_paciente = :id");
$stmt->execute([':id' => $id]);
$paciente = $stmt->fetch();

if (!$paciente) {
    header('Location: listar_pacientes.php');
    exit;
}

// Control de acceso
if (!puedeEditarPaciente((int)($paciente['id_dentista'] ?? 0))) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
      <meta charset="UTF-8" /><title>Acceso denegado · DentSys</title>
      <link rel="stylesheet" href="../assets/css/style.css" />
    </head>
    <body class="pg-pacientes-editar-paciente">
      <?php include __DIR__ . '/../partials/navbar.php'; ?>
      <main class="page-wrapper animate-in u-92">
        <h1 class="u-91">Acceso denegado</h1>
        <p class="u-90">
          No tienes permiso para modificar los datos de este paciente.
        </p>
        <a href="listar_pacientes.php" class="btn btn-ghost u-89">← Volver a Pacientes</a>
      </main>
    </body>
    </html>
    <?php
    exit;
}

$mensaje = null;
$tipo    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'nombre'           => trim($_POST['nombre']           ?? ''),
        'apellido_paterno' => trim($_POST['apellido_paterno'] ?? ''),
        'apellido_materno' => trim($_POST['apellido_materno'] ?? ''),
        'fecha_nacimiento' => trim($_POST['fecha_nacimiento'] ?? ''),
        'genero'           => trim($_POST['genero']           ?? ''),
        'telefono'         => trim($_POST['telefono']         ?? ''),
        'correo'           => trim($_POST['correo']           ?? ''),
        'direccion'        => trim($_POST['direccion']        ?? ''),
    ];

    // Validaciones
    $errores = [];

    if (empty($datos['nombre']))           $errores[] = 'El nombre es obligatorio.';
    if (empty($datos['apellido_paterno'])) $errores[] = 'El apellido paterno es obligatorio.';

    // Correo
    if (!empty($datos['correo']) && !filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = 'El correo electrónico no tiene un formato válido.';
    }

    // Teléfono
    if (!empty($datos['telefono'])) {
        $telefonoLimpio = preg_replace('/\D/', '', $datos['telefono']);
        if (strlen($telefonoLimpio) < 10) {
            $errores[] = 'El teléfono debe tener al menos 10 dígitos numéricos.';
        }
    }

    // Fecha de nacimiento
    if (!empty($datos['fecha_nacimiento'])) {
        $fechaNac = new DateTime($datos['fecha_nacimiento']);
        $hoy      = new DateTime();
        $hoy->setTime(0, 0, 0);
        $hace100  = (new DateTime())->modify('-100 years');

        if ($fechaNac >= $hoy) {
            $errores[] = 'La fecha de nacimiento no puede ser hoy ni una fecha futura.';
        }
        if ($fechaNac < $hace100) {
            $errores[] = 'La fecha de nacimiento no puede ser mayor a 100 años atrás.';
        }
    }

    // Validación
    if (empty($errores)) {
        $chk = $pdo->prepare(
            "SELECT COUNT(*) FROM pacientes
             WHERE nombre = :nombre
               AND apellido_paterno = :ap
               AND COALESCE(apellido_materno,'') = COALESCE(:am,'')
               AND id_paciente != :id"
        );
        $chk->execute([
            ':nombre' => $datos['nombre'],
            ':ap'     => $datos['apellido_paterno'],
            ':am'     => $datos['apellido_materno'] ?: null,
            ':id'     => $id,
        ]);
        if ($chk->fetchColumn() > 0) {
            $errores[] = 'Ya existe otro paciente registrado con ese nombre completo.';
        }
    }

    if (!empty($errores)) {
        $mensaje  = implode(' ', $errores);
        $tipo     = 'danger';
        $paciente = array_merge($paciente, $datos);
    } else {
        try {
            $sql = "UPDATE pacientes SET
                        nombre           = :nombre,
                        apellido_paterno = :apellido_paterno,
                        apellido_materno = :apellido_materno,
                        fecha_nacimiento = :fecha_nacimiento,
                        genero           = :genero,
                        telefono         = :telefono,
                        correo           = :correo,
                        direccion        = :direccion
                    WHERE id_paciente = :id";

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
                ':id'               => $id,
            ]);

            registrarAccion($pdo, 'Pacientes', 'Editar', 'Paciente ' . etiquetaPaciente($pdo, $id));
            header('Location: ver_paciente.php?id=' . $id . '&msg=actualizado');
            exit;

        } catch (PDOException $e) {
            $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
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
  <meta name="description" content="Editar paciente — Consultorio Dental" />
  <title>Editar paciente · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pacientes-editar-paciente">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="listar_pacientes.php">Pacientes</a>
      <span>/</span>
      <span>Editar</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Editar paciente</h1>
      <p>Modifica los datos del paciente y guarda los cambios</p>
    </div>

    <!-- Badge con ID -->
    <div class="patient-id-badge">
      Paciente #<?= $id ?> —
      <?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno']) ?>
    </div>

    <!-- Alerta de resultado -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <!-- Formulario -->
    <div class="card">
      <form id="form-editar" method="POST" action="editar_paciente.php?id=<?= $id ?>" novalidate>

        <div class="form-grid">

          <!-- Datos personales -->
          <p class="form-section-title">Datos personales</p>

          <div class="form-group">
            <label for="nombre">Nombre(s) <span class="required">*</span></label>
            <input
              type="text"
              id="nombre"
              name="nombre"
              maxlength="100"
              required
              value="<?= val('nombre', $paciente) ?>"
            />
          </div>

          <div class="form-group">
            <label for="apellido_paterno">Apellido Paterno <span class="required">*</span></label>
            <input
              type="text"
              id="apellido_paterno"
              name="apellido_paterno"
              maxlength="100"
              required
              value="<?= val('apellido_paterno', $paciente) ?>"
            />
          </div>

          <div class="form-group">
            <label for="apellido_materno">Apellido Materno</label>
            <input
              type="text"
              id="apellido_materno"
              name="apellido_materno"
              maxlength="100"
              value="<?= val('apellido_materno', $paciente) ?>"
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
              value="<?= val('fecha_nacimiento', $paciente) ?>"
            />
          </div>

          <div class="form-group">
            <label for="genero">Género</label>
            <select id="genero" name="genero">
              <option value="" <?= empty($paciente['genero']) ? 'selected' : '' ?>>Seleccionar…</option>
              <option value="Masculino"         <?= ($paciente['genero'] ?? '') === 'Masculino'         ? 'selected' : '' ?>>Masculino</option>
              <option value="Femenino"          <?= ($paciente['genero'] ?? '') === 'Femenino'          ? 'selected' : '' ?>>Femenino</option>
              <option value="No binario"        <?= ($paciente['genero'] ?? '') === 'No binario'        ? 'selected' : '' ?>>No binario</option>
              <option value="Prefiero no decir" <?= ($paciente['genero'] ?? '') === 'Prefiero no decir' ? 'selected' : '' ?>>Prefiero no decir</option>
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
              value="<?= val('telefono', $paciente) ?>"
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
              value="<?= val('correo', $paciente) ?>"
            />
          </div>

          <div class="form-group full">
            <label for="direccion">Dirección</label>
            <textarea
              id="direccion"
              name="direccion"
              placeholder="Calle, número, colonia, ciudad, CP…"
              maxlength="255"
            ><?= val('direccion', $paciente) ?></textarea>
            <span class="field-hint">Máximo 255 caracteres</span>
          </div>

        </div><!-- /form-grid -->

        <!-- Acciones -->
        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Cambios
          </button>
          <a href="ver_paciente.php?id=<?= $id ?>" class="btn btn-ghost">
            ← Volver al Perfil
          </a>
        </div>

      </form>
    </div><!-- /card -->

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    // Teléfono
    document.getElementById('telefono').addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '');
    });

    // Validaciones al enviar
    document.getElementById('form-editar').addEventListener('submit', function (e) {
      const nombre   = document.getElementById('nombre').value.trim();
      const apPat    = document.getElementById('apellido_paterno').value.trim();
      const correo   = document.getElementById('correo').value.trim();
      const telefono = document.getElementById('telefono').value.trim();
      const fechaNac = document.getElementById('fecha_nacimiento').value;

      // Campos obligatorios
      if (!nombre || !apPat) {
        e.preventDefault();
        alert('El nombre y apellido paterno son campos obligatorios.');
        return;
      }

      // Correo
      if (correo && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
        e.preventDefault();
        alert('El formato del correo electrónico no es válido.');
        return;
      }

      // Teléfono
      if (telefono) {
        const soloDigitos = telefono.replace(/\D/g, '');
        if (soloDigitos.length < 10) {
          e.preventDefault();
          alert('El teléfono debe tener al menos 10 dígitos numéricos.');
          return;
        }
      }

      // Fecha de nacimiento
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
