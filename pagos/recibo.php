<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireSecretario();
require_once __DIR__ . '/pagos_helper.php';

$pdo = conectarDB();
asegurarTablaPagos($pdo);

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id === 0) {
    header('Location: pagos.php');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT pa.*,
            p.id_paciente, p.nombre AS p_nombre, p.apellido_paterno AS p_ap, p.apellido_materno AS p_am,
            p.telefono, p.correo, p.direccion,
            c.id_cita, c.fecha AS c_fecha, c.hora AS c_hora, c.motivo AS c_motivo,
            d.nombre AS d_nombre, d.apellido_paterno AS d_ap,
            t.nombre_tratamiento, tr.costo AS tr_costo, tr.fecha AS tr_fecha
     FROM pagos pa
     JOIN pacientes p ON p.id_paciente = pa.id_paciente
     LEFT JOIN citas c ON c.id_cita = pa.id_cita
     LEFT JOIN perfiles d ON d.id_usuario = c.id_dentista
     LEFT JOIN tratamientos_realizados tr ON tr.id_tratamiento_realizado = pa.id_tratamiento_realizado
     LEFT JOIN tratamientos t ON t.id_tratamiento = tr.id_tratamiento
     WHERE pa.id_pago = :id"
);
$stmt->execute([':id' => $id]);
$recibo = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$recibo) {
    header('Location: pagos.php?error=' . urlencode('Recibo no encontrado.'));
    exit;
}

$cuenta = obtenerCuentaPaciente($pdo, (int)$recibo['id_paciente']);
$esNuevo = isset($_GET['nuevo']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Recibo de Pago #<?= $id ?> · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pagos-recibo">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="pagos.php">Pagos</a>
      <span>/</span>
      <span>Recibo #<?= $id ?></span>
    </div>

    <?php if ($esNuevo): ?>
      <div class="alert alert-success u-60">
        <div>El pago ha sido registrado exitosamente. Aquí tienes tu comprobante.</div>
      </div>
    <?php endif; ?>

    <!-- Tarjeta de Recibo -->
    <div class="recibo-card">

      <div class="recibo-header">
        <div>
          <div class="u-59">
            DentSys Dental
          </div>
          <p class="u-58">
            Consultorio y Clínica Dental Especializada
          </p>
        </div>
        <div class="recibo-folio">
          <div class="u-57">Recibo de pago</div>
          <div class="folio-num">#<?= str_pad((string)$recibo['id_pago'], 5, '0', STR_PAD_LEFT) ?></div>
          <div class="u-56">
            <?= date('d/m/Y', strtotime($recibo['fecha_pago'])) ?>
          </div>
        </div>
      </div>

      <!-- Datos del Paciente -->
      <div class="recibo-grid">
        <div class="recibo-field">
          <label>Paciente</label>
          <div class="val u-55">
            <?= htmlspecialchars($recibo['p_nombre'] . ' ' . $recibo['p_ap'] . ' ' . ($recibo['p_am'] ?? '')) ?>
          </div>
          <div class="u-54">
            ID Paciente: #<?= $recibo['id_paciente'] ?>
          </div>
        </div>

        <div class="recibo-field">
          <label>Teléfono / Contacto</label>
          <div class="val">
            <?= htmlspecialchars($recibo['telefono'] ?: 'No registrado') ?>
          </div>
          <?php if (!empty($recibo['correo'])): ?>
            <div class="u-54"><?= htmlspecialchars($recibo['correo']) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!empty($recibo['id_cita']) || !empty($recibo['nombre_tratamiento'])): ?>
        <div class="detalle-box">
          <div class="u-53">
            Vinculación del movimiento
          </div>
          <?php if (!empty($recibo['id_cita'])): ?>
            <div class="u-52">
              <strong>Cita vinculada:</strong> Cita #<?= $recibo['id_cita'] ?> (<?= date('d/m/Y', strtotime($recibo['c_fecha'])) ?> <?= substr($recibo['c_hora'], 0, 5) ?>)
              <?php if (!empty($recibo['c_motivo'])): ?>
                &nbsp;— <em><?= htmlspecialchars($recibo['c_motivo']) ?></em>
              <?php endif; ?>
            </div>
            <?php if (!empty($recibo['d_nombre'])): ?>
              <div class="u-51">
                Atendido por: Dr(a). <?= htmlspecialchars($recibo['d_nombre'] . ' ' . $recibo['d_ap']) ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>

          <?php if (!empty($recibo['nombre_tratamiento'])): ?>
            <div class="u-50">
              <strong>Procedimiento:</strong> <?= htmlspecialchars($recibo['nombre_tratamiento']) ?> (Costo: $<?= number_format((float)$recibo['tr_costo'], 2) ?>)
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div class="recibo-field u-49">
        <label>Concepto</label>
        <div class="val u-48">
          <?= htmlspecialchars($recibo['concepto'] ?: 'Abono / Pago a cuenta') ?>
        </div>
      </div>

      <div class="recibo-grid u-47">
        <div class="recibo-field">
          <label>Método de Pago</label>
          <div class="val"><?= htmlspecialchars($recibo['metodo_pago'] ?: 'Efectivo') ?></div>
        </div>
        <div class="recibo-field">
          <label>Estado del Pago</label>
          <div class="val u-46">
            <?= htmlspecialchars($recibo['estado_pago'] ?: 'Completado') ?>
          </div>
        </div>
      </div>

      <!-- Monto Destacado -->
      <div class="monto-destacado">
        <div class="txt">CANTIDAD PAGADA / ABONADA:</div>
        <div class="num">$<?= number_format((float)$recibo['monto'], 2) ?></div>
      </div>

      <?php if (!empty($recibo['observaciones'])): ?>
        <div class="recibo-field u-45">
          <label>Observaciones</label>
          <div class="val u-44">
            <?= nl2br(htmlspecialchars($recibo['observaciones'])) ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="balance-box">
        <div>
          <div class="u-41">
            Total Procedimientos Realizados:
          </div>
          <div class="u-43">
            $<?= number_format($cuenta['total_procedimientos'], 2) ?>
          </div>
        </div>

        <div>
          <div class="u-41">
            Total Abonado Histórico:
          </div>
          <div class="u-42">
            $<?= number_format($cuenta['total_pagado'], 2) ?>
          </div>
        </div>

        <div>
          <div class="u-41">
            Saldo Restante:
          </div>
          <div class="saldo-restante <?= $cuenta['saldo_pendiente'] > 0 ? 'text-danger' : 'text-success' ?>">
            $<?= number_format($cuenta['saldo_pendiente'], 2) ?>
          </div>
        </div>
      </div>

      <div class="u-40">
        ¡Gracias por su preferencia! · DentSys Consultorio Dental
      </div>

    </div><!-- /recibo-card -->

    <!-- Botones de Acción -->
    <div class="acciones-print">
      <button class="btn btn-primary" onclick="window.print()">
        Imprimir Recibo
      </button>
      <a href="agregar_pago.php?paciente_id=<?= $recibo['id_paciente'] ?>" class="btn btn-ghost">
        + Nuevo Abono para este Paciente
      </a>
      <a href="estado_cuenta.php?id=<?= $recibo['id_paciente'] ?>" class="btn btn-ghost">
        Ver Estado de Cuenta Completo
      </a>
      <a href="pagos.php" class="btn btn-ghost">
        ← Volver a Pagos
      </a>
    </div>

  </main>

</body>
</html>
