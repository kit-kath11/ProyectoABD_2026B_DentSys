<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireAdmin();

$pdo      = conectarDB();
$busqueda = trim($_GET['busqueda'] ?? '');

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $pdo->prepare(
        "SELECT p.id_paciente, p.nombre, p.apellido_paterno, p.apellido_materno,
                p.telefono, p.fecha_nacimiento,
                h.id_historial
         FROM pacientes p
         LEFT JOIN historial_clinico h ON h.id_paciente = p.id_paciente
         WHERE (p.nombre           LIKE :b1
            OR p.apellido_paterno LIKE :b2
            OR p.apellido_materno LIKE :b3)
            " . filtroPacientesDentista('p') . "
         ORDER BY p.nombre, p.apellido_paterno, p.apellido_materno"
    );
    $stmt->execute([':b1' => $like, ':b2' => $like, ':b3' => $like]);
} else {
    $stmt = $pdo->query(
        "SELECT p.id_paciente, p.nombre, p.apellido_paterno, p.apellido_materno,
                p.telefono, p.fecha_nacimiento,
                h.id_historial
         FROM pacientes p
         LEFT JOIN historial_clinico h ON h.id_paciente = p.id_paciente
         WHERE 1=1 " . filtroPacientesDentista('p') . "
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
  <meta name="description" content="Historial clínico de pacientes — Consultorio Dental" />
  <title>Historial clínico · Consultorio dental</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-historial-historial">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <span>Historial clínico</span>
    </div>

    <div class="page-header">
      <h1>Historial clínico</h1>
      <p>Selecciona un paciente para ver, crear o editar su historial</p>
    </div>

    <div class="card">

      <div class="table-toolbar">
        <form class="u-12" method="GET" action="historial.php">
          <div class="search-box">
            <input
              type="text"
              name="busqueda"
              placeholder="Buscar paciente por nombre…"
              value="<?= htmlspecialchars($busqueda) ?>"
              autocomplete="off"
            />
          </div>
          <button type="submit" class="btn btn-ghost">Buscar</button>
          <?php if ($busqueda !== ''): ?>
            <a href="historial.php" class="btn btn-ghost">Limpiar</a>
          <?php endif; ?>
        </form>
        <span class="results-count">
          <?= count($pacientes) ?> paciente<?= count($pacientes) !== 1 ? 's' : '' ?>
        </span>
      </div>

      <?php if (empty($pacientes)): ?>
        <div class="empty-state">
          <p>No se encontraron pacientes<?= $busqueda !== '' ? ' con ese nombre' : '' ?>.</p>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>#</th>
                <th>Nombre completo</th>
                <th>Fecha de Nacimiento</th>
                <th>Teléfono</th>
                <th>Historial</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pacientes as $p): ?>
                <tr>
                  <td><?= $p['id_paciente'] ?></td>
                  <td class="nombre-cell">
                    <?= htmlspecialchars($p['nombre'] . ' ' . $p['apellido_paterno'] . ' ' . ($p['apellido_materno'] ?? '')) ?>
                  </td>
                  <td><?= $p['fecha_nacimiento'] ? date('d/m/Y', strtotime($p['fecha_nacimiento'])) : '—' ?></td>
                  <td><?= htmlspecialchars($p['telefono'] ?? '—') ?></td>
                  <td>
                    <?php if ($p['id_historial']): ?>
                      <span class="badge-si">Registrado</span>
                    <?php else: ?>
                      <span class="badge-no">Sin historial</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="acciones">
                      <?php if ($p['id_historial']): ?>
                        <a href="ver_historial.php?id=<?= $p['id_paciente'] ?>"
                           class="btn btn-ghost btn-sm" title="Ver historial">Ver</a>
                        <a href="editar_historial.php?id=<?= $p['id_paciente'] ?>"
                           class="btn btn-ghost btn-sm" title="Editar historial">Editar</a>
                      <?php else: ?>
                        <a href="crear_historial.php?id=<?= $p['id_paciente'] ?>"
                           class="btn btn-primary btn-sm" title="Crear historial">+ Crear</a>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    </div>

  </main>

</body>
</html>
