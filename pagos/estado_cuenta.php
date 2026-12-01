<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireLogin();
require_once __DIR__ . '/pagos_helper.php';

$esAdmin = (($_SESSION['rol'] ?? '') === 'admin');
$volverLista = $esAdmin ? '../pacientes/listar_pacientes.php' : 'pagos.php';

$pdo = conectarDB();
asegurarTablaPagos($pdo);

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id === 0) {
    header('Location: ' . $volverLista);
    exit;
}

requirePacientePropio($pdo, $id, $volverLista);

$stmtP = $pdo->prepare("SELECT * FROM pacientes WHERE id_paciente = :id");
$stmtP->execute([':id' => $id]);
$paciente = $stmtP->fetch(PDO::FETCH_ASSOC);

if (!$paciente) {
    header('Location: ' . $volverLista . '?error=' . urlencode('Paciente no encontrado.'));
    exit;
}

// Balance general
$cuenta = obtenerCuentaPaciente($pdo, $id);

$stmtTrat = $pdo->prepare(
    "SELECT tr.*, t.nombre_tratamiento, d.nombre AS d_nom, d.apellido_paterno AS d_ap,
            c.id_cita, c.fecha AS c_fecha
     FROM tratamientos_realizados tr
     JOIN tratamientos t ON t.id_tratamiento = tr.id_tratamiento
     JOIN perfiles d ON d.id_usuario = tr.id_dentista
     LEFT JOIN citas c ON c.id_cita = tr.id_cita
     WHERE tr.id_paciente = :id
     ORDER BY tr.fecha DESC, tr.id_tratamiento_realizado DESC"
);
$stmtTrat->execute([':id' => $id]);
$procedimientos = $stmtTrat->fetchAll(PDO::FETCH_ASSOC);

$stmtCitasProc = $pdo->prepare(
    "SELECT c.id_cita, c.fecha, c.motivo, t.costo, t.nombre_tratamiento,
            d.nombre AS d_nom, d.apellido_paterno AS d_ap
     FROM citas c
     JOIN tratamientos t ON LOWER(TRIM(t.nombre_tratamiento)) = LOWER(TRIM(c.motivo))
     LEFT JOIN perfiles d ON d.id_usuario = c.id_dentista
     WHERE c.id_paciente = :id
       AND LOWER(COALESCE(c.estado_cita, '')) != 'cancelada'
       AND c.id_cita NOT IN (
           SELECT id_cita FROM tratamientos_realizados WHERE id_cita IS NOT NULL AND id_paciente = :id2 AND LOWER(COALESCE(estado,'')) != 'cancelado'
       )
     ORDER BY c.fecha DESC"
);
$stmtCitasProc->execute([':id' => $id, ':id2' => $id]);
$citasProcedimientos = $stmtCitasProc->fetchAll(PDO::FETCH_ASSOC);

$stmtPagos = $pdo->prepare(
    "SELECT pa.*
     FROM pagos pa
     WHERE pa.id_paciente = :id
     ORDER BY pa.fecha_pago DESC, pa.id_pago DESC"
);
$stmtPagos->execute([':id' => $id]);
$pagos = $stmtPagos->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Estado de Cuenta · <?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno']) ?> · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pagos-estado-cuenta">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <?php if ($esAdmin): ?>
        <a href="../pacientes/listar_pacientes.php">Pacientes</a>
      <?php else: ?>
        <a href="pagos.php">Pagos</a>
      <?php endif; ?>
      <span>/</span>
      <span>Estado de cuenta</span>
    </div>

    <div class="page-header u-37">
      <div>
        <h1>Estado de cuenta del paciente</h1>
        <p>
          <strong><?= htmlspecialchars($paciente['nombre'] . ' ' . $paciente['apellido_paterno'] . ' ' . ($paciente['apellido_materno'] ?? '')) ?></strong>
          &nbsp;·&nbsp; Tel: <?= htmlspecialchars($paciente['telefono'] ?: 'No registrado') ?>
        </p>
      </div>
      <?php if (!$esAdmin): ?>
      <div class="u-68">
        <a href="agregar_pago.php?paciente_id=<?= $id ?>" class="btn btn-primary">
          + Registrar Nuevo Cobro / Abono
        </a>
      </div>
      <?php endif; ?>
    </div>

    <!-- Balance General -->
    <div class="balance-card">
      <div class="balance-item">
        <div class="lbl">Total Procedimientos Realizados</div>
        <div class="val u-32">$<?= number_format($cuenta['total_procedimientos'], 2) ?></div>
        <div class="u-67"><?= $cuenta['num_procedimientos'] ?> tratamiento(s)</div>
      </div>

      <div class="balance-item">
        <div class="lbl">Total Abonado y Pagado</div>
        <div class="val u-39">$<?= number_format($cuenta['total_pagado'], 2) ?></div>
        <div class="u-67"><?= $cuenta['num_pagos'] ?> pago(s) registrado(s)</div>
      </div>

      <div class="balance-item">
        <div class="lbl">Saldo Pendiente de Pago</div>
        <div class="val <?= $cuenta['saldo_pendiente'] > 0 ? 'text-danger' : 'text-success' ?>">
          $<?= number_format($cuenta['saldo_pendiente'], 2) ?>
        </div>
        <div class="u-67">
          <?= $cuenta['saldo_pendiente'] > 0 ? 'Adeudo por liquidar' : 'Al corriente' ?>
        </div>
      </div>
    </div>

    <!-- 1. PROCEDIMIENTOS REALIZADOS -->
    <div class="table-section-title">
      Procedimientos realizados (cargos a la cuenta)
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Fecha</th>
            <th>Tratamiento</th>
            <th>Dentista</th>
            <th>Cita</th>
            <th>Estado</th>
            <th>Costo</th>
            <?php if (!$esAdmin): ?><th>Acción</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($procedimientos) && empty($citasProcedimientos)): ?>
            <tr>
              <td class="u-33" colspan="<?= $esAdmin ? 7 : 8 ?>">
                No hay tratamientos registrados para este paciente.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($citasProcedimientos as $cp): ?>
              <tr class="u-66">
                <td>Cita #<?= $cp['id_cita'] ?></td>
                <td><?= date('d/m/Y', strtotime($cp['fecha'])) ?></td>
                <td>
                  <strong><?= htmlspecialchars($cp['nombre_tratamiento']) ?></strong>
                  <div class="u-65">Procedimiento de cita</div>
                </td>
                <td><?= $cp['d_nom'] ? 'Dr(a). ' . htmlspecialchars($cp['d_nom'] . ' ' . $cp['d_ap']) : '—' ?></td>
                <td>Cita #<?= $cp['id_cita'] ?></td>
                <td>
                  <span class="u-64">Programado / Cita</span>
                </td>
                <td><strong class="u-32">$<?= number_format((float)$cp['costo'], 2) ?></strong></td>
                <?php if (!$esAdmin): ?>
                <td>
                  <a href="agregar_pago.php?cita_id=<?= $cp['id_cita'] ?>&paciente_id=<?= $id ?>" class="btn btn-sm btn-primary">
                    Cobrar
                  </a>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>

            <?php foreach ($procedimientos as $tr): ?>
              <tr>
                <td><?= $tr['id_tratamiento_realizado'] ?></td>
                <td><?= date('d/m/Y', strtotime($tr['fecha'])) ?></td>
                <td><strong><?= htmlspecialchars($tr['nombre_tratamiento']) ?></strong></td>
                <td>Dr(a). <?= htmlspecialchars($tr['d_nom'] . ' ' . $tr['d_ap']) ?></td>
                <td><?= $tr['id_cita'] ? 'Cita #' . $tr['id_cita'] : '—' ?></td>
                <td>
                  <span class="u-62">
                    <?= htmlspecialchars($tr['estado'] ?: 'Completado') ?>
                  </span>
                </td>
                <td><strong class="u-32">$<?= number_format((float)$tr['costo'], 2) ?></strong></td>
                <?php if (!$esAdmin): ?>
                <td>
                  <a href="agregar_pago.php?paciente_id=<?= $id ?>&tratamiento_realizado_id=<?= $tr['id_tratamiento_realizado'] ?>" class="btn btn-sm btn-ghost">
                    Abonar
                  </a>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="table-section-title">
      Historial de pagos y abonos registrados
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th># Recibo</th>
            <th>Fecha</th>
            <th>Concepto</th>
            <th>Método</th>
            <th>Monto Abonado</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($pagos)): ?>
            <tr>
              <td class="u-33" colspan="5">
                No se han registrado pagos ni abonos para este paciente.
              </td>
            </tr>
          <?php else: foreach ($pagos as $p): ?>
            <tr>
              <td><strong>#<?= $p['id_pago'] ?></strong></td>
              <td><?= date('d/m/Y', strtotime($p['fecha_pago'])) ?></td>
              <td><?= htmlspecialchars($p['concepto'] ?: 'Abono') ?></td>
              <td><?= htmlspecialchars($p['metodo_pago'] ?: 'Efectivo') ?></td>
              <td><strong class="u-39">$<?= number_format((float)$p['monto'], 2) ?></strong></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <div class="u-61">
      <a href="../pacientes/ver_paciente.php?id=<?= $id ?>" class="btn btn-ghost">
        ← Volver al Perfil del Paciente
      </a>
      <?php if (!$esAdmin): ?>
      <a href="pagos.php" class="btn btn-ghost">
        Ir a Pagos Generales
      </a>
      <?php endif; ?>
    </div>

  </main>

</body>
</html>
