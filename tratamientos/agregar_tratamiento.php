<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireAdmin();

$pdo     = conectarDB();
$mensaje = null;
$tipo    = null;
$datos   = [];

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
        $chk = $pdo->prepare("SELECT COUNT(*) FROM tratamientos WHERE nombre_tratamiento = :nombre");
        $chk->execute([':nombre' => $datos['nombre_tratamiento']]);
        if ($chk->fetchColumn() > 0) {
            $errores[] = 'Ya existe un tratamiento con ese nombre.';
        }
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO tratamientos (nombre_tratamiento, descripcion, costo, duracion_estimada, estado)
                 VALUES (:nombre, :descripcion, :costo, :duracion, :estado)"
            );
            $stmt->execute([
                ':nombre'      => $datos['nombre_tratamiento'],
                ':descripcion' => $datos['descripcion']       ?: null,
                ':costo'       => $datos['costo'] !== ''      ? (float)$datos['costo'] : 0,
                ':duracion'    => $datos['duracion_estimada'] !== '' ? (int)$datos['duracion_estimada'] : null,
                ':estado'      => $datos['estado']            ?: 'Activo',
            ]);
            registrarAccion($pdo, 'Tratamientos', 'Crear',
                'Tratamiento #' . $pdo->lastInsertId() . ': ' . $datos['nombre_tratamiento']
                . ' ($' . number_format((float)($datos['costo'] ?: 0), 2) . ')');
            header('Location: catalogo.php?msg=agregado');
            exit;
        } catch (PDOException $e) {
            $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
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
  <meta name="description" content="Nuevo tratamiento — Consultorio Dental" />
  <title>Nuevo tratamiento · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-tratamientos-agregar-tratamiento">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="catalogo.php">Tratamientos</a>
      <span>/</span>
      <span>Nuevo</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Nuevo tratamiento</h1>
      <p>Completa los datos para registrar un tratamiento en el catálogo</p>
    </div>

    <!-- Alerta -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <!-- Formulario -->
    <div class="card">
      <form id="form-tratamiento" method="POST" action="agregar_tratamiento.php" novalidate>

        <div class="form-grid">

          <!-- Información del tratamiento -->
          <p class="form-section-title">Información del tratamiento</p>

          <div class="form-group full">
            <label for="nombre_tratamiento">Nombre del Tratamiento <span class="required">*</span></label>
            <input
              type="text"
              id="nombre_tratamiento"
              name="nombre_tratamiento"
              maxlength="150"
              required
              placeholder="Ej: Limpieza dental, Extracción, Ortodoncia…"
              value="<?= val('nombre_tratamiento', $datos) ?>"
            />
          </div>

          <div class="form-group full">
            <label for="descripcion">Descripción</label>
            <textarea
              id="descripcion"
              name="descripcion"
              placeholder="Detalle del procedimiento, indicaciones, notas…"
              maxlength="500"
              rows="4"
            ><?= val('descripcion', $datos) ?></textarea>
            <span class="field-hint">Máximo 500 caracteres</span>
          </div>

          <!-- Detalles -->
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
              <option value="Activo"   <?= (val('estado', $datos) === '' || val('estado', $datos) === 'Activo')   ? 'selected' : '' ?>>Activo</option>
              <option value="Inactivo" <?= val('estado', $datos) === 'Inactivo' ? 'selected' : '' ?>>Inactivo</option>
            </select>
            <span class="field-hint">Los tratamientos inactivos no aparecen en citas nuevas</span>
          </div>

        </div><!-- /form-grid -->

        <!-- Acciones -->
        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Tratamiento
          </button>
          <button type="reset" class="btn btn-ghost" id="btn-limpiar">
            Limpiar
          </button>
          <a href="catalogo.php" class="btn btn-ghost u-8">
            ← Volver al Catálogo
          </a>
        </div>

      </form>
    </div><!-- /card -->

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    document.getElementById('btn-limpiar').addEventListener('click', function(e) {
      if (!confirm('¿Deseas limpiar todos los campos?')) e.preventDefault();
    });

    document.getElementById('form-tratamiento').addEventListener('submit', function(e) {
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
