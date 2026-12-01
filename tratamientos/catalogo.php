<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireAdmin();

$pdo = conectarDB();

$busqueda = trim($_GET['busqueda'] ?? '');
$mensaje  = null;
$tipo     = null;

if (isset($_GET['msg'])) {
    $msgs = [
        'agregado'    => ['Tratamiento registrado correctamente.',  'success'],
        'actualizado' => ['Tratamiento actualizado correctamente.', 'success'],
        'eliminado'   => ['Tratamiento eliminado correctamente.',   'success'],
    ];
    if (isset($msgs[$_GET['msg']])) {
        [$mensaje, $tipo] = $msgs[$_GET['msg']];
    }
}

if (!$mensaje && isset($_GET['error'])) {
    $mensaje = htmlspecialchars($_GET['error']);
    $tipo    = 'danger';
}

// Consulta
if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $pdo->prepare(
        "SELECT id_tratamiento, nombre_tratamiento, descripcion, costo, duracion_estimada, estado
         FROM tratamientos
         WHERE nombre_tratamiento LIKE :b1
            OR descripcion        LIKE :b2
         ORDER BY nombre_tratamiento"
    );
    $stmt->execute([':b1' => $like, ':b2' => $like]);
} else {
    $stmt = $pdo->query(
        "SELECT id_tratamiento, nombre_tratamiento, descripcion, costo, duracion_estimada, estado
         FROM tratamientos
         ORDER BY nombre_tratamiento"
    );
}

$tratamientos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Catálogo de tratamientos — Consultorio Dental" />
  <title>Catálogo de tratamientos · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-tratamientos-catalogo">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <span>Tratamientos</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Catálogo de tratamientos</h1>
      <p>Consulta, busca y gestiona los tratamientos del consultorio</p>
    </div>

    <!-- Alerta -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= htmlspecialchars($mensaje) ?></div>
      </div>
    <?php endif; ?>

    <!-- Tabla -->
    <div class="card">

      <!-- Barra de herramientas -->
      <div class="table-toolbar">
        <form class="u-12" method="GET" action="catalogo.php">
          <div class="search-box">
            <input
              type="text"
              name="busqueda"
              placeholder="Buscar por nombre o descripción…"
              value="<?= htmlspecialchars($busqueda) ?>"
              autocomplete="off"
            />
          </div>
          <button type="submit" class="btn btn-ghost">Buscar</button>
          <?php if ($busqueda !== ''): ?>
            <a href="catalogo.php" class="btn btn-ghost">Limpiar</a>
          <?php endif; ?>
        </form>

        <a href="agregar_tratamiento.php" class="btn btn-primary">+ Nuevo Tratamiento</a>

        <span class="results-count">
          <?= count($tratamientos) ?> tratamiento<?= count($tratamientos) !== 1 ? 's' : '' ?>
          <?= $busqueda !== '' ? 'encontrado' . (count($tratamientos) !== 1 ? 's' : '') : 'en total' ?>
        </span>
      </div>

      <!-- Tabla de resultados -->
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Nombre</th>
              <th>Descripción</th>
              <th>Costo</th>
              <th>Duración</th>
              <th>Estado</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tratamientos)): ?>
              <tr>
                <td colspan="7">
                  <div class="empty-state">
                    <?php if ($busqueda !== ''): ?>
                      <p>No se encontraron tratamientos para "<strong><?= htmlspecialchars($busqueda) ?></strong>"</p>
                      <a href="catalogo.php" class="btn btn-ghost u-10">Ver todos</a>
                    <?php else: ?>
                      <p>Aún no hay tratamientos registrados.</p>
                      <a href="agregar_tratamiento.php" class="btn btn-primary u-10">+ Agregar el primero</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php else: foreach ($tratamientos as $t): ?>
              <?php
                $estadoRaw = strtolower(trim($t['estado'] ?? ''));
                $badgeClass = match($estadoRaw) {
                    'activo'   => 'badge-activo',
                    'inactivo' => 'badge-inactivo',
                    default    => 'badge-otro',
                };
                $estadoLabel = $t['estado'] ? htmlspecialchars($t['estado']) : '—';
              ?>
              <tr>
                <td><?= $t['id_tratamiento'] ?></td>
                <td class="nombre-cell"><?= htmlspecialchars($t['nombre_tratamiento']) ?></td>
                <td class="desc-cell" title="<?= htmlspecialchars($t['descripcion'] ?? '') ?>">
                  <?= $t['descripcion'] ? htmlspecialchars($t['descripcion']) : '<span class="u-16">—</span>' ?>
                </td>
                <td><?= $t['costo'] !== null ? '$' . number_format((float)$t['costo'], 2) : '—' ?></td>
                <td><?= $t['duracion_estimada'] ? $t['duracion_estimada'] . ' min' : '—' ?></td>
                <td>
                  <span class="badge-estado <?= $badgeClass ?>"><?= $estadoLabel ?></span>
                </td>
                <td>
                  <div class="acciones">
                    <a href="editar_tratamiento.php?id=<?= $t['id_tratamiento'] ?>" class="btn btn-sm btn-ghost">Editar</a>
                    <button
                      class="btn btn-sm btn-danger"
                      onclick="abrirModal(<?= $t['id_tratamiento'] ?>, '<?= htmlspecialchars(addslashes($t['nombre_tratamiento'])) ?>')"
                    >Eliminar</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

    </div><!-- /card -->

  </main>

  <div class="modal-overlay" id="modal-eliminar">
    <div class="modal-box">
      <h3>Confirmar eliminación</h3>
      <p id="modal-texto">¿Estás seguro de que deseas eliminar este tratamiento?</p>
      <div class="modal-actions">
        <a id="modal-btn-confirmar" href="#" class="btn btn-danger">Sí, eliminar</a>
        <button class="btn btn-ghost" onclick="cerrarModal()">Cancelar</button>
      </div>
    </div>
  </div>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    function abrirModal(id, nombre) {
      document.getElementById('modal-texto').textContent =
        '¿Estás seguro de que deseas eliminar el tratamiento "' + nombre + '"? Esta acción no se puede deshacer.';
      document.getElementById('modal-btn-confirmar').href = 'eliminar_tratamiento.php?id=' + id;
      document.getElementById('modal-eliminar').classList.add('visible');
    }

    function cerrarModal() {
      document.getElementById('modal-eliminar').classList.remove('visible');
    }

    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') cerrarModal();
    });

    document.getElementById('modal-eliminar').addEventListener('click', function(e) {
      if (e.target === this) cerrarModal();
    });
  </script>

</body>
</html>
