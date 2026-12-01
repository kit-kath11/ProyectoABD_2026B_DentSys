<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireAdmin();

$pdo = conectarDB();

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id === 0) {
    header('Location: catalogo.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM tratamientos WHERE id_tratamiento = :id");
$stmt->execute([':id' => $id]);
$tratamiento = $stmt->fetch();

if (!$tratamiento) {
    header('Location: catalogo.php');
    exit;
}

$mensaje = null;
$tipo    = null;
$datos   = $tratamiento;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'nombre_tratamiento' => trim($_POST['nombre_tratamiento'] ?? ''),
        'descripcion'        => trim($_POST['descripcion']        ?? ''),
        'costo'              => trim($_POST['costo']              ?? ''),
        'duracion_estimada'  => trim($_POST['duracion_estimada']  ?? ''),
        'estado'             => trim($_POST['estado']             ?? ''),
    ];

    // Validaciones
    $errores = [];

    if ($datos['nombre_tratamiento'] === '') {
        $errores[] = 'El nombre del tratamiento es obligatorio.';
    }
    if ($datos['costo'] !== '' && (!is_numeric($datos['costo']) || (float)$datos['costo'] < 0)) {
        $errores[] = 'El costo debe ser un número positivo.';
    }
    if ($datos['duracion_estimada'] !== '' && (!ctype_digit($datos['duracion_estimada']) || (int)$datos['duracion_estimada'] <= 0)) {
        $errores[] = 'La duración debe ser un número entero positivo (minutos).';
    }

    if (empty($errores)) {
        $chk = $pdo->prepare(
            "SELECT COUNT(*) FROM tratamientos WHERE nombre_tratamiento = :nombre AND id_tratamiento != :id"
        );
        $chk->execute([':nombre' => $datos['nombre_tratamiento'], ':id' => $id]);
        if ($chk->fetchColumn() > 0) {
            $errores[] = 'Ya existe otro tratamiento con ese nombre.';
        }
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare(
                "UPDATE tratamientos SET
                     nombre_tratamiento = :nombre,
                     descripcion        = :descripcion,
                     costo              = :costo,
                     duracion_estimada  = :duracion,
                     estado             = :estado
                 WHERE id_tratamiento = :id"
            );
            $stmt->execute([
                ':nombre'      => $datos['nombre_tratamiento'],
                ':descripcion' => $datos['descripcion']       ?: null,
                ':costo'       => $datos['costo'] !== ''      ? (float)$datos['costo'] : 0,
                ':duracion'    => $datos['duracion_estimada'] !== '' ? (int)$datos['duracion_estimada'] : null,
                ':estado'      => $datos['estado']            ?: null,
                ':id'          => $id,
            ]);

            registrarAccion($pdo, 'Tratamientos', 'Editar',
                'Tratamiento #' . $id . ': ' . $datos['nombre_tratamiento']
                . ' ($' . number_format((float)($datos['costo'] ?: 0), 2) . ')');
            $mensaje = 'Tratamiento actualizado correctamente.';
            $tipo    = 'success';

            $stmt = $pdo->prepare("SELECT * FROM tratamientos WHERE id_tratamiento = :id");
            $stmt->execute([':id' => $id]);
            $datos = $stmt->fetch();

        } catch (PDOException $e) {
            $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $data): string {
    return htmlspecialchars($data[$key] ?? '');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Editar tratamiento — Consultorio Dental" />
  <title>Editar tratamiento · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-tratamientos-editar-tratamiento">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="catalogo.php">Tratamientos</a>
      <span>/</span>
      <span>Editar</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Editar tratamiento</h1>
      <p>Modifica los datos del tratamiento y guarda los cambios</p>
    </div>

    <!-- Badge con ID -->
    <div class="tratamiento-id-badge">
      Tratamiento #<?= $id ?> —
      <?= htmlspecialchars($tratamiento['nombre_tratamiento']) ?>
    </div>

    <!-- Alerta -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <!-- Formulario -->
    <div class="card">
      <form id="form-editar" method="POST" action="editar_tratamiento.php?id=<?= $id ?>" novalidate>

        <div class="form-grid">

          <!-- Información -->
          <p class="form-section-title">Información del tratamiento</p>

          <div class="form-group full">
            <label for="nombre_tratamiento">Nombre del Tratamiento <span class="required">*</span></label>
            <input
              type="text"
              id="nombre_tratamiento"
              name="nombre_tratamiento"
              maxlength="150"
              required
              value="<?= val('nombre_tratamiento', $datos) ?>"
            />
          </div>

          <div class="form-group full">
            <label for="descripcion">Descripción</label>
            <textarea
              id="descripcion"
              name="descripcion"
              maxlength="500"
              rows="4"
              placeholder="Detalle del procedimiento, indicaciones, notas…"
            ><?= val('descripcion', $datos) ?></textarea>
            <span class="field-hint">Máximo 500 caracteres</span>
          </div>

          <!-- Costo y duración -->
          <p class="form-section-title">Costo y duración</p>

          <div class="form-group">
            <label for="costo">Costo (\$)</label>
            <input
              type="number"
              id="costo"
              name="costo"
              min="0"
              step="0.01"
              placeholder="Ej: 500.00"
              value="<?= val('costo', $datos) ?>"
            />
            <span class="field-hint">Ingresa el costo en pesos mexicanos</span>
          </div>

          <div class="form-group">
            <label for="duracion_estimada">Duración Estimada (minutos)</label>
            <input
              type="number"
              id="duracion_estimada"
              name="duracion_estimada"
              min="1"
              step="1"
              placeholder="Ej: 60"
              value="<?= val('duracion_estimada', $datos) ?>"
            />
            <span class="field-hint">Tiempo aproximado del procedimiento</span>
          </div>

          <div class="form-group">
            <label for="estado">Estado</label>
            <select id="estado" name="estado">
              <option value="Activo"   <?= (val('estado', $datos) === 'Activo'   || val('estado', $datos) === '') ? 'selected' : '' ?>>Activo</option>
              <option value="Inactivo" <?= val('estado', $datos) === 'Inactivo' ? 'selected' : '' ?>>Inactivo</option>
            </select>
          </div>

        </div><!-- /form-grid -->

        <!-- Acciones -->
        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Cambios
          </button>
          <a href="catalogo.php" class="btn btn-ghost">
            ← Volver al Catálogo
          </a>
        </div>

      </form>
    </div><!-- /card -->

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    document.getElementById('form-editar').addEventListener('submit', function(e) {
      const nombre = document.getElementById('nombre_tratamiento').value.trim();
      const costo  = document.getElementById('costo').value.trim();
      const dur    = document.getElementById('duracion_estimada').value.trim();

      if (!nombre) {
        e.preventDefault();
        alert('El nombre del tratamiento es obligatorio.');
        return;
      }
      if (costo !== '' && (isNaN(Number(costo)) || Number(costo) < 0)) {
        e.preventDefault();
        alert('El costo debe ser un número positivo.');
        return;
      }
      if (dur !== '' && (!/^\d+$/.test(dur) || parseInt(dur) <= 0)) {
        e.preventDefault();
        alert('La duración debe ser un número entero positivo.');
        return;
      }

      const btn = document.getElementById('btn-guardar');
      btn.disabled = true;
      btn.textContent = 'Guardando…';
    });
  </script>

</body>
</html>
