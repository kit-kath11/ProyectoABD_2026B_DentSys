<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireLogin();
$rolActual = $_SESSION['rol'] ?? '';

$pdo = conectarDB();

// Filtros
$filtroFecha  = trim($_GET['fecha']   ?? '');
$filtroEstado = trim($_GET['estado']  ?? '');
$filtroBusq   = trim($_GET['busqueda'] ?? '');

$mensaje = null;
$tipo    = null;

if (isset($_GET['nueva'])) {
    $mensaje = 'Cita agendada correctamente.';
    $tipo    = 'success';
} elseif (isset($_GET['editada'])) {
    $mensaje = 'Cita actualizada correctamente.';
    $tipo    = 'success';
} elseif (isset($_GET['cancelada'])) {
    $mensaje = 'La cita fue cancelada.';
    $tipo    = 'danger';
}

// Consulta
$where  = ['1=1'];
$params = [];

if (esDentistaSesion()) {
    $where[] = 'p.id_dentista = ' . idDentistaSesion();
}

if ($filtroFecha !== '') {
    $where[]        = 'c.fecha = :fecha';
    $params[':fecha'] = $filtroFecha;
}
if ($filtroEstado !== '') {
    $where[]         = 'c.estado_cita = :estado';
    $params[':estado'] = $filtroEstado;
}
if ($filtroBusq !== '') {
    $like = '%' . $filtroBusq . '%';
    $where[]       = '(p.nombre LIKE :b1 OR p.apellido_paterno LIKE :b2 OR c.motivo LIKE :b3)';
    $params[':b1'] = $like;
    $params[':b2'] = $like;
    $params[':b3'] = $like;
}

$sql = "SELECT c.id_cita, c.fecha, c.hora, c.motivo, c.estado_cita, c.observaciones,
               p.id_paciente, p.nombre AS p_nombre, p.apellido_paterno AS p_ap, p.apellido_materno AS p_am,
               p.telefono,
               d.nombre AS d_nombre, d.apellido_paterno AS d_ap,
               COALESCE(tr.costo_tr, t.costo, 0) AS costo_procedimiento,
               COALESCE(pag.pagado, 0) AS pagado_cita
        FROM citas c
        JOIN pacientes p ON p.id_paciente = c.id_paciente
        LEFT JOIN perfiles d ON d.id_usuario = c.id_dentista
        LEFT JOIN tratamientos t ON LOWER(TRIM(t.nombre_tratamiento)) = LOWER(TRIM(c.motivo))
        LEFT JOIN (
            SELECT id_cita, SUM(costo) AS costo_tr
            FROM tratamientos_realizados
            WHERE id_cita IS NOT NULL AND LOWER(COALESCE(estado,'')) != 'cancelado'
            GROUP BY id_cita
        ) tr ON tr.id_cita = c.id_cita
        LEFT JOIN (
            SELECT id_cita, SUM(monto) AS pagado
            FROM pagos
            WHERE id_cita IS NOT NULL AND LOWER(COALESCE(estado_pago,'')) != 'cancelado'
            GROUP BY id_cita
        ) pag ON pag.id_cita = c.id_cita
        WHERE " . implode(' AND ', $where) . "
        ORDER BY c.fecha ASC, c.hora ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$citas = $stmt->fetchAll();

$resumen = $pdo->query(
    "SELECT c.estado_cita, COUNT(*) as total
       FROM citas c JOIN pacientes p ON p.id_paciente = c.id_paciente
      WHERE 1=1 " . filtroPacientesDentista('p') . "
      GROUP BY c.estado_cita"
)->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Agenda de citas — Consultorio Dental" />
  <title>Citas · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-citas-listar-citas">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <span>Citas</span>
    </div>

    <div class="page-header">
      <h1>Agenda de citas</h1>
      <p>Consulta, filtra y gestiona las citas del consultorio</p>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <!-- Resumen de estados -->
    <div class="stats-row">
      <div class="stat-card total">
        <div class="stat-num"><?= array_sum($resumen) ?></div>
        <div class="stat-label">Total citas</div>
      </div>
      <div class="stat-card pendiente">
        <div class="stat-num"><?= $resumen['Pendiente'] ?? 0 ?></div>
        <div class="stat-label">Pendientes</div>
      </div>
      <div class="stat-card completada">
        <div class="stat-num"><?= $resumen['Completada'] ?? 0 ?></div>
        <div class="stat-label">Completadas</div>
      </div>
      <div class="stat-card cancelada">
        <div class="stat-num"><?= $resumen['Cancelada'] ?? 0 ?></div>
        <div class="stat-label">Canceladas</div>
      </div>
    </div>

    <div class="card">

      <div class="toolbar">

        <!-- Búsqueda -->
        <form class="u-25" method="GET" action="listar_citas.php">
          <div class="search-box">
            <input
              type="text"
              name="busqueda"
              placeholder="Buscar paciente o motivo…"
              value="<?= htmlspecialchars($filtroBusq) ?>"
              autocomplete="off"
            />
          </div>

          <div class="filter-group">
            <input class="u-24"
              type="date"
              name="fecha"
              value="<?= htmlspecialchars($filtroFecha) ?>"
              title="Filtrar por fecha"

            />
            <select name="estado">
              <option value="">Todos los estados</option>
              <option value="Pendiente"  <?= $filtroEstado === 'Pendiente'  ? 'selected' : '' ?>>Pendiente</option>
              <option value="Completada" <?= $filtroEstado === 'Completada' ? 'selected' : '' ?>>Completada</option>
              <option value="Cancelada"  <?= $filtroEstado === 'Cancelada'  ? 'selected' : '' ?>>Cancelada</option>
            </select>
            <button type="submit" class="btn btn-ghost">Filtrar</button>
            <?php if ($filtroFecha || $filtroEstado || $filtroBusq): ?>
              <a href="listar_citas.php" class="btn btn-ghost">Limpiar</a>
            <?php endif; ?>
          </div>
        </form>

        <!-- Nueva cita -->
        <a href="agregar_cita.php" class="btn btn-primary">+ Nueva Cita</a>

        <span class="results-count"><?= count($citas) ?> cita<?= count($citas) !== 1 ? 's' : '' ?></span>
      </div>

      <!-- Tabla -->
      <?php if (empty($citas)): ?>
        <div class="empty-state">
          <p>No hay citas<?= ($filtroFecha || $filtroEstado || $filtroBusq) ? ' con ese filtro.' : ' registradas aún.' ?></p>
          <?php if (!$filtroFecha && !$filtroEstado && !$filtroBusq): ?>
            <a href="agregar_cita.php" class="btn btn-primary u-10">+ Agendar primera cita</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>#</th>
                <th>Fecha</th>
                <th>Hora</th>
                <th>Paciente</th>
                <th>Dentista</th>
                <th>Motivo</th>
                <th>Estado</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $hoy = date('Y-m-d');
              foreach ($citas as $c):
                $esHoy = ($c['fecha'] === $hoy);
              ?>
                <tr <?= $esHoy ? 'class="es-hoy"' : '' ?>>
                  <td><?= $c['id_cita'] ?></td>
                  <td><?= date('d/m/Y', strtotime($c['fecha'])) ?><?= $esHoy ? ' <span class="u-23">HOY</span>' : '' ?></td>
                  <td><?= date('H:i', strtotime($c['hora'])) ?></td>
                  <td class="nombre-cell">
                    <a class="u-22" href="../pacientes/ver_paciente.php?id=<?= $c['id_paciente'] ?>">
                      <?= htmlspecialchars($c['p_nombre'] . ' ' . $c['p_ap'] . ' ' . ($c['p_am'] ?? '')) ?>
                    </a>
                  </td>
                  <td>
                    <?= $c['d_nombre']
                      ? htmlspecialchars('Dr. ' . $c['d_ap'] . ' ' . $c['d_nombre'])
                      : '<span class="u-16">—</span>' ?>
                  </td>
                  <td>
                    <div><?= $c['motivo'] ? htmlspecialchars($c['motivo']) : '<span class="u-16">—</span>' ?></div>
                    <?php if ((float)$c['costo_procedimiento'] > 0): ?>
                      <div class="u-21">
                        Costo: $<?= number_format((float)$c['costo_procedimiento'], 2) ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php
                    $estadoKey = strtolower($c['estado_cita'] ?? 'pendiente');
                    ?>
                    <span class="badge badge-<?= $estadoKey ?>">
                      <?= htmlspecialchars($c['estado_cita'] ?? 'Pendiente') ?>
                    </span>
                  </td>
                  <td>
                    <?php
                      $costoProc = (float)$c['costo_procedimiento'];
                      $pagadoCita = (float)$c['pagado_cita'];
                      $saldoCita = max(0, $costoProc - $pagadoCita);
                    ?>
                    <div class="acciones">
                      <?php if ($costoProc > 0 && $saldoCita <= 0): ?>
                        <span class="badge u-20">
                          Pagada
                        </span>
                      <?php elseif ($saldoCita > 0 && $rolActual !== 'admin'): ?>
                        <a href="../pagos/agregar_pago.php?cita_id=<?= $c['id_cita'] ?>&paciente_id=<?= $c['id_paciente'] ?>"
                           class="btn btn-primary btn-sm" title="Cobrar procedimiento">
                          Cobrar ($<?= number_format($saldoCita, 2) ?>)
                        </a>
                      <?php elseif ($rolActual !== 'admin'): ?>
                        <a href="../pagos/agregar_pago.php?cita_id=<?= $c['id_cita'] ?>&paciente_id=<?= $c['id_paciente'] ?>"
                           class="btn btn-primary btn-sm" title="Cobrar / Registrar Abono">
                          Cobrar
                        </a>
                      <?php endif; ?>

                      <a href="editar_cita.php?id=<?= $c['id_cita'] ?>"
                         class="btn btn-ghost btn-sm" title="Editar cita">Editar</a>
                      <?php if (($c['estado_cita'] ?? '') !== 'Cancelada'): ?>
                        <button
                          class="btn btn-danger btn-sm"
                          title="Cancelar cita"
                          onclick="confirmarCancelar(<?= $c['id_cita'] ?>, '<?= date('d/m/Y', strtotime($c['fecha'])) ?> <?= date('H:i', strtotime($c['hora'])) ?>')">
                          Cancelar
                        </button>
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

  <!-- Modal cancelar -->
  <div class="modal-overlay" id="modal-cancelar">
    <div class="modal-box">
      <h3>¿Cancelar esta cita?</h3>
      <p id="modal-cita-info">La cita quedará marcada como cancelada.</p>
      <div class="modal-actions">
        <button class="btn btn-ghost" onclick="document.getElementById('modal-cancelar').classList.remove('visible')">No, conservar</button>
        <a id="btn-confirmar-cancelar" href="#" class="btn btn-danger">Sí, cancelar</a>
      </div>
    </div>
  </div>

  <script>
    function confirmarCancelar(id, info) {
      document.getElementById('modal-cita-info').textContent =
        'Cita del ' + info + '. Esta acción marcará la cita como cancelada.';
      document.getElementById('btn-confirmar-cancelar').href = 'cancelar_cita.php?id=' + id;
      document.getElementById('modal-cancelar').classList.add('visible');
    }

    document.getElementById('modal-cancelar').addEventListener('click', function(e) {
      if (e.target === this) this.classList.remove('visible');
    });

    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });
  </script>

</body>
</html>
