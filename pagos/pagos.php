<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireSecretario();
require_once __DIR__ . '/pagos_helper.php';

$pdo = conectarDB();
asegurarTablaPagos($pdo);

$busqueda = trim($_GET['busqueda'] ?? '');

$mensaje = null;
$tipo    = null;

if (isset($_GET['msg'])) {
    $msgs = [
        'agregado'  => ['Pago o abono registrado exitosamente.', 'success'],
        'editado'   => ['Pago actualizado correctamente.',       'success'],
        'eliminado' => ['Registro de pago eliminado correctamente.', 'success'],
    ];
    if (isset($msgs[$_GET['msg']])) {
        [$mensaje, $tipo] = $msgs[$_GET['msg']];
    }
}
if (!$mensaje && isset($_GET['error'])) {
    $mensaje = htmlspecialchars($_GET['error']);
    $tipo    = 'danger';
}

// Resumen Financiero Global
$totalesProcTR = (float)$pdo->query(
    "SELECT COALESCE(SUM(costo), 0) FROM tratamientos_realizados WHERE LOWER(COALESCE(estado, '')) != 'cancelado'"
)->fetchColumn();

$totalesProcCitas = (float)$pdo->query(
    "SELECT COALESCE(SUM(t.costo), 0)
     FROM citas c
     JOIN tratamientos t ON LOWER(TRIM(t.nombre_tratamiento)) = LOWER(TRIM(c.motivo))
     WHERE LOWER(COALESCE(c.estado_cita, '')) != 'cancelada'
       AND c.id_cita NOT IN (
           SELECT id_cita FROM tratamientos_realizados WHERE id_cita IS NOT NULL AND LOWER(COALESCE(estado, '')) != 'cancelado'
       )"
)->fetchColumn();

$totalesProc = $totalesProcTR + $totalesProcCitas;

$totalesPagos = $pdo->query(
    "SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE LOWER(COALESCE(estado_pago, '')) != 'cancelado'"
)->fetchColumn();

$totalTransacciones = $pdo->query(
    "SELECT COUNT(*) FROM pagos"
)->fetchColumn();

$saldoPendienteGlobal = max(0, (float)$totalesProc - (float)$totalesPagos);

$sqlPacientes = "SELECT id_paciente, nombre, apellido_paterno, apellido_materno, telefono FROM pacientes WHERE 1=1";
$paramsPac = [];
if ($busqueda !== '') {
    $sqlPacientes .= " AND (nombre LIKE :bp1 OR apellido_paterno LIKE :bp2)";
    $paramsPac[':bp1'] = "%$busqueda%";
    $paramsPac[':bp2'] = "%$busqueda%";
}
$sqlPacientes .= " ORDER BY nombre ASC, apellido_paterno ASC";
$stmtPacList = $pdo->prepare($sqlPacientes);
$stmtPacList->execute($paramsPac);
$todosLosPacientes = $stmtPacList->fetchAll(PDO::FETCH_ASSOC);

$cuentasPacientes = [];
foreach ($todosLosPacientes as $tp) {
    $cData = obtenerCuentaPaciente($pdo, (int)$tp['id_paciente']);
    $cuentasPacientes[] = array_merge($tp, [
        'total_procedimientos' => $cData['total_procedimientos'],
        'cant_procedimientos'  => $cData['num_procedimientos'],
        'total_pagado'         => $cData['total_pagado'],
        'cant_pagos'           => $cData['num_pagos'],
        'saldo_pendiente'      => $cData['saldo_pendiente'],
    ]);
}
usort($cuentasPacientes, fn($a, $b) => $b['saldo_pendiente'] <=> $a['saldo_pendiente']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Control de Pagos y Abonos — Consultorio Dental" />
  <title>Módulo de pagos y cobranza · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pagos-pagos">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <!-- Contenido -->
  <main class="page-wrapper animate-in">

    <!-- Breadcrumb -->
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <span>Pagos y finanzas</span>
    </div>

    <!-- Encabezado -->
    <div class="page-header u-37">
      <div>
        <h1>Módulo de pagos y abonos</h1>
        <p>Control de cobranza, liquidación de procedimientos y saldos pendientes</p>
      </div>
      <a href="agregar_pago.php" class="btn btn-primary btn-lg">
        + Registrar Pago / Abono
      </a>
    </div>

    <!-- Alerta -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= htmlspecialchars($mensaje) ?></div>
      </div>
    <?php endif; ?>

    <div class="kpi-grid">
      <div class="kpi-card u-36">
        <span class="kpi-label">Total Cobrado / Abonado</span>
        <span class="kpi-value">$<?= number_format((float)$totalesPagos, 2) ?></span>
        <span class="kpi-hint"><?= $totalTransacciones ?> recibos registrados</span>
      </div>

      <div class="kpi-card u-35">
        <span class="kpi-label">Total Procedimientos</span>
        <span class="kpi-value">$<?= number_format((float)$totalesProc, 2) ?></span>
        <span class="kpi-hint">Costo acumulado de tratamientos</span>
      </div>

      <div class="kpi-card <?= $saldoPendienteGlobal > 0 ? 'kpi-pending' : 'kpi-clear' ?>">
        <span class="kpi-label">Saldo Pendiente Global</span>
        <span class="kpi-value">$<?= number_format($saldoPendienteGlobal, 2) ?></span>
        <span class="kpi-hint"><?= $saldoPendienteGlobal > 0 ? 'Por liquidar por pacientes' : 'Cuentas al corriente' ?></span>
      </div>
    </div>

    <div class="card">

        <!-- Barra de búsqueda -->
        <div class="table-toolbar">
          <form class="u-12" method="GET" action="pagos.php">
            <div class="search-box">
              <input
                type="text"
                name="busqueda"
                placeholder="Buscar paciente…"
                value="<?= htmlspecialchars($busqueda) ?>"
                autocomplete="off"
              />
            </div>
            <button type="submit" class="btn btn-ghost">Buscar</button>
            <?php if ($busqueda !== ''): ?>
              <a href="pagos.php" class="btn btn-ghost">Limpiar</a>
            <?php endif; ?>
          </form>

          <span class="u-34">
            <?= count($cuentasPacientes) ?> pacientes en total
          </span>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Paciente</th>
                <th>Teléfono</th>
                <th>Costo Total</th>
                <th>Total Abonado</th>
                <th>Saldo Pendiente</th>
                <th>Estado de Cuenta</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($cuentasPacientes)): ?>
                <tr>
                  <td class="u-33" colspan="7">
                    No se encontraron pacientes.
                  </td>
                </tr>
              <?php else: foreach ($cuentasPacientes as $cp): ?>
                <?php
                  $totalProc = (float)$cp['total_procedimientos'];
                  $totalPag  = (float)$cp['total_pagado'];
                  $saldo     = max(0, $totalProc - $totalPag);
                ?>
                <tr>
                  <td>
                    <strong>
                      <a class="u-32" href="../pacientes/ver_paciente.php?id=<?= $cp['id_paciente'] ?>">
                        <?= htmlspecialchars($cp['nombre'] . ' ' . $cp['apellido_paterno'] . ' ' . ($cp['apellido_materno'] ?? '')) ?>
                      </a>
                    </strong>
                  </td>
                  <td><?= htmlspecialchars($cp['telefono'] ?: '—') ?></td>
                  <td>$<?= number_format($totalProc, 2) ?></td>
                  <td class="monto-abono">$<?= number_format($totalPag, 2) ?></td>
                  <td>
                    <?php if ($saldo > 0): ?>
                      <span class="monto-deuda">$<?= number_format($saldo, 2) ?></span>
                    <?php else: ?>
                      <span class="monto-al-dia">Al corriente ($0.00)</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($saldo > 0): ?>
                      <span class="badge-estado-pago badge-pendiente">Con Adeudo</span>
                    <?php elseif ($totalProc > 0 && $saldo == 0): ?>
                      <span class="badge-estado-pago badge-completado">Liquidado</span>
                    <?php else: ?>
                      <span class="badge-estado-pago u-31">Sin cargos</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="acciones">
                      <a href="agregar_pago.php?paciente_id=<?= $cp['id_paciente'] ?>" class="btn btn-sm btn-primary">
                        + Abonar
                      </a>
                      <a href="estado_cuenta.php?id=<?= $cp['id_paciente'] ?>" class="btn btn-sm btn-ghost" title="Ver Historial Completo de Procedimientos y Pagos">
                        Estado
                      </a>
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
      <p id="modal-texto">¿Estás seguro de que deseas eliminar este registro de pago?</p>
      <div class="u-30">
        <a id="modal-btn-confirmar" href="#" class="btn btn-danger">Sí, eliminar</a>
        <button class="btn btn-ghost" onclick="cerrarModal()">Cancelar</button>
      </div>
    </div>
  </div>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    function abrirModal(id, paciente, monto) {
      document.getElementById('modal-texto').textContent =
        'Vas a eliminar el recibo #' + id + ' de $' + monto + ' del paciente ' + paciente + '. Esta acción no se puede deshacer.';
      document.getElementById('modal-btn-confirmar').href = 'eliminar_pago.php?id=' + id;
      document.getElementById('modal-eliminar').classList.add('visible');
    }

    function cerrarModal() {
      document.getElementById('modal-eliminar').classList.remove('visible');
    }

    document.addEventListener('keydown', e => { if (e.key === 'Escape') cerrarModal(); });
    document.getElementById('modal-eliminar').addEventListener('click', function(e) {
      if (e.target === this) cerrarModal();
    });
  </script>

</body>
</html>
