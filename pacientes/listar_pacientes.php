<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';

requireLogin();

$pdo = conectarDB();
$yo  = usuarioActual();

$busqueda = trim($_GET['busqueda'] ?? '');

if (!isset($_GET['eliminar']) && isset($_GET['msg'])) {
    $flashMsgs = [
        'agregado' => ['Paciente registrado correctamente.', 'success'],
    ];
    if (isset($flashMsgs[$_GET['msg']])) {
        [$mensaje, $tipo] = $flashMsgs[$_GET['msg']];
    }
}

$mensaje = null;
$tipo    = null;

if (isset($_GET['eliminar']) && is_numeric($_GET['eliminar'])) {
    if ($yo['rol'] !== 'admin') {
        $mensaje = 'Solo el administrador puede eliminar pacientes.';
        $tipo    = 'danger';
    } else {
        $idEliminar = (int) $_GET['eliminar'];
        if (!puedeVerPaciente($pdo, $idEliminar)) {
            header('Location: listar_pacientes.php'); exit;
        }
        try {
            $etiqueta = etiquetaPaciente($pdo, $idEliminar);
            $stmt = $pdo->prepare("DELETE FROM pacientes WHERE id_paciente = :id");
            $stmt->execute([':id' => $idEliminar]);
            if ($stmt->rowCount() > 0) registrarAccion($pdo, 'Pacientes', 'Eliminar', 'Paciente ' . $etiqueta);
            $mensaje = "Paciente eliminado correctamente.";
            $tipo    = 'success';
        } catch (PDOException $e) {
            $mensaje = "No se pudo eliminar: el paciente tiene registros relacionados (citas, historial, etc.).";
            $tipo    = 'danger';
        }
    }
}

$filtroBase = filtroPacientesDentista('p');

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $pdo->prepare(
        "SELECT p.id_paciente, p.nombre, p.apellido_paterno, p.apellido_materno,
                p.telefono, p.correo, p.fecha_nacimiento, p.fecha_registro, p.id_dentista,
                CONCAT(d.nombre,' ',d.apellido_paterno) AS dentista_nombre
         FROM pacientes p
         LEFT JOIN perfiles d ON d.id_usuario = p.id_dentista
         WHERE (p.nombre           LIKE :b1
             OR p.apellido_paterno LIKE :b2
             OR p.apellido_materno LIKE :b3
             OR p.telefono         LIKE :b4)
         $filtroBase
         ORDER BY p.nombre, p.apellido_paterno, p.apellido_materno"
    );
    $stmt->execute([':b1' => $like, ':b2' => $like, ':b3' => $like, ':b4' => $like]);
} else {
    $stmt = $pdo->query(
        "SELECT p.id_paciente, p.nombre, p.apellido_paterno, p.apellido_materno,
                p.telefono, p.correo, p.fecha_nacimiento, p.fecha_registro, p.id_dentista,
                CONCAT(d.nombre,' ',d.apellido_paterno) AS dentista_nombre
         FROM pacientes p
         LEFT JOIN perfiles d ON d.id_usuario = p.id_dentista
         WHERE 1=1 $filtroBase
         ORDER BY p.nombre, p.apellido_paterno, p.apellido_materno"
    );
}

$pacientes = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Lista de pacientes registrados — Consultorio Dental" />
  <title>Pacientes · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pacientes-listar-pacientes">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <span>Pacientes</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header">
      <h1>Pacientes registrados</h1>
      <p>Consulta, busca y gestiona los pacientes del consultorio</p>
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

        <!-- Búsqueda -->
        <form class="u-12" method="GET" action="listar_pacientes.php">
          <div class="search-box">
            <input
              type="text"
              id="busqueda"
              name="busqueda"
              placeholder="Buscar por nombre o teléfono…"
              value="<?= htmlspecialchars($busqueda) ?>"
              autocomplete="off"
            />
          </div>
          <button type="submit" class="btn btn-ghost">Buscar</button>
          <?php if ($busqueda !== ''): ?>
            <a href="listar_pacientes.php" class="btn btn-ghost">Limpiar</a>
          <?php endif; ?>
        </form>

        <!-- Botón nuevo paciente -->
        <a href="agregar_paciente.php" class="btn btn-primary">
          + Nuevo Paciente
        </a>

        <!-- Conteo -->
        <span class="results-count">
          <?= count($pacientes) ?> paciente<?= count($pacientes) !== 1 ? 's' : '' ?>
          <?= $busqueda !== '' ? 'encontrado' . (count($pacientes) !== 1 ? 's' : '') : 'en total' ?>
        </span>

      </div>

      <!-- Tabla de resultados -->
      <?php if (empty($pacientes)): ?>
        <div class="empty-state">
          <p>
            <?= $busqueda !== ''
              ? 'No se encontraron pacientes con "<strong>' . htmlspecialchars($busqueda) . '</strong>".'
              : 'Aún no hay pacientes registrados.' ?>
          </p>
          <?php if ($busqueda === ''): ?>
            <a href="agregar_paciente.php" class="btn btn-primary u-10">
              + Registrar primer paciente
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>#</th>
                <th>Nombre completo</th>
                <th>Teléfono</th>
                <th>Dentista responsable</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pacientes as $p): ?>
                <?php $puedeEditar = puedeEditarPaciente((int)($p['id_dentista'] ?? 0)); ?>
                <tr>
                  <td><?= $p['id_paciente'] ?></td>
                  <td class="nombre-cell">
                    <?= htmlspecialchars($p['nombre'] . ' ' . $p['apellido_paterno'] . ' ' . ($p['apellido_materno'] ?? '')) ?>
                  </td>
                  <td><?= htmlspecialchars($p['telefono'] ?? '—') ?></td>
                  <td><?= htmlspecialchars($p['dentista_nombre'] ?? '—') ?></td>
                  <td>
                    <div class="acciones">
                      <a href="ver_paciente.php?id=<?= $p['id_paciente'] ?>"
                         class="btn btn-ghost btn-sm" title="Ver perfil">Ver</a>
                      <?php if ($puedeEditar): ?>
                        <a href="editar_paciente.php?id=<?= $p['id_paciente'] ?>"
                           class="btn btn-ghost btn-sm" title="Editar paciente">Editar</a>
                      <?php endif; ?>
                      <?php if ($yo['rol'] === 'admin'): ?>
                        <button
                          class="btn btn-danger btn-sm"
                          onclick="confirmarEliminar(<?= $p['id_paciente'] ?>, '<?= htmlspecialchars($p['nombre'].' '.$p['apellido_paterno'], ENT_QUOTES) ?>')"
                          title="Eliminar">Eliminar</button>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </div><!-- /card -->

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    function confirmarEliminar(id, nombre) {
      document.getElementById('modal-nombre-paciente').textContent =
        'Esta acción no se puede deshacer. ¿Deseas eliminar a "' + nombre + '"?';
      document.getElementById('btn-confirmar-eliminar').href = 'listar_pacientes.php?eliminar=' + id;
      document.getElementById('modal-eliminar').classList.add('visible');
    }
    function cerrarModal() {
      document.getElementById('modal-eliminar').classList.remove('visible');
    }
    const modalEl = document.getElementById('modal-eliminar');
    if (modalEl) modalEl.addEventListener('click', function(e) {
      if (e.target === this) cerrarModal();
    });
  </script>

  <!-- Modal confirmación -->
  <div class="modal-overlay" id="modal-eliminar">
    <div class="modal-box">
      <h3>¿Eliminar paciente?</h3>
      <p id="modal-nombre-paciente"></p>
      <div class="modal-actions">
        <a id="btn-confirmar-eliminar" href="#" class="btn btn-danger">Sí, eliminar</a>
        <button onclick="cerrarModal()" class="btn btn-ghost">Cancelar</button>
      </div>
    </div>
  </div>

</body>
</html>
