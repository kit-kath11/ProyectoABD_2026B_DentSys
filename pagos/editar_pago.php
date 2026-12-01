<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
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
            p.nombre AS p_nombre, p.apellido_paterno AS p_ap, p.apellido_materno AS p_am
     FROM pagos pa
     JOIN pacientes p ON p.id_paciente = pa.id_paciente
     WHERE pa.id_pago = :id"
);
$stmt->execute([':id' => $id]);
$pago = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pago) {
    header('Location: pagos.php?error=' . urlencode('Pago no encontrado.'));
    exit;
}

$mensaje = null;
$tipo    = null;
$datos   = $pago;

$citas = $pdo->prepare("SELECT id_cita, fecha, motivo FROM citas WHERE id_paciente = :id ORDER BY fecha DESC");
$citas->execute([':id' => $pago['id_paciente']]);
$citasList = $citas->fetchAll(PDO::FETCH_ASSOC);

$tratamientos = $pdo->prepare(
    "SELECT tr.id_tratamiento_realizado, tr.fecha, tr.costo, t.nombre_tratamiento
     FROM tratamientos_realizados tr
     JOIN tratamientos t ON t.id_tratamiento = tr.id_tratamiento
     WHERE tr.id_paciente = :id
     ORDER BY tr.fecha DESC"
);
$tratamientos->execute([':id' => $pago['id_paciente']]);
$tratsList = $tratamientos->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'id_cita'                  => trim($_POST['id_cita'] ?? ''),
        'id_tratamiento_realizado' => trim($_POST['id_tratamiento_realizado'] ?? ''),
        'fecha_pago'               => trim($_POST['fecha_pago'] ?? ''),
        'monto'                    => trim($_POST['monto'] ?? ''),
        'metodo_pago'              => trim($_POST['metodo_pago'] ?? 'Efectivo'),
        'concepto'                 => trim($_POST['concepto'] ?? ''),
        'estado_pago'              => trim($_POST['estado_pago'] ?? 'Completado'),
        'observaciones'            => trim($_POST['observaciones'] ?? ''),
    ];

    $errores = [];
    if (empty($datos['fecha_pago'])) {
        $errores[] = 'La fecha de pago es obligatoria.';
    }
    if ($datos['monto'] === '' || !is_numeric($datos['monto']) || (float)$datos['monto'] <= 0) {
        $errores[] = 'El monto del pago debe ser mayor a cero.';
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $idCita = (!empty($datos['id_cita']) && is_numeric($datos['id_cita'])) ? (int)$datos['id_cita'] : null;
            $idTratReal = (!empty($datos['id_tratamiento_realizado']) && is_numeric($datos['id_tratamiento_realizado'])) ? (int)$datos['id_tratamiento_realizado'] : null;

            $stmtUpdate = $pdo->prepare(
                "UPDATE pagos SET
                     id_cita                  = :id_cita,
                     id_tratamiento_realizado = :id_trat,
                     fecha_pago               = :fecha,
                     monto                    = :monto,
                     metodo_pago              = :metodo,
                     concepto                 = :concepto,
                     estado_pago              = :estado,
                     observaciones            = :obs
                 WHERE id_pago = :id"
            );

            $stmtUpdate->execute([
                ':id_cita'   => $idCita,
                ':id_trat'   => $idTratReal,
                ':fecha'     => $datos['fecha_pago'],
                ':monto'     => (float)$datos['monto'],
                ':metodo'    => $datos['metodo_pago'],
                ':concepto'  => $datos['concepto'],
                ':estado'    => $datos['estado_pago'],
                ':obs'       => $datos['observaciones'] ?: null,
                ':id'        => $id,
            ]);

            registrarAccion($pdo, 'Pagos', 'Editar',
                'Pago #' . $id . ' — $' . number_format((float)$datos['monto'], 2)
                . ' (' . $datos['metodo_pago'] . '), paciente ' . etiquetaPaciente($pdo, (int)$pago['id_paciente']));
            header('Location: pagos.php?msg=editado');
            exit;

        } catch (PDOException $e) {
            $mensaje = 'Error al actualizar: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $data): string {
    return htmlspecialchars((string)($data[$key] ?? ''));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Editar Pago #<?= $id ?> · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pagos-editar-pago">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="pagos.php">Pagos</a>
      <span>/</span>
      <span>Editar recibo #<?= $id ?></span>
    </div>

    <div class="page-header">
      <h1>Editar Recibo de Pago #<?= $id ?></h1>
      <p>Modifica los datos del pago registrado</p>
    </div>

    <div class="paciente-badge">
      Paciente: <?= htmlspecialchars($pago['p_nombre'] . ' ' . $pago['p_ap'] . ' ' . ($pago['p_am'] ?? '')) ?>
      &nbsp;·&nbsp; ID #<?= $pago['id_paciente'] ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form method="POST" action="editar_pago.php?id=<?= $id ?>" novalidate>

        <div class="form-grid">

          <p class="form-section-title">Vinculaciones</p>

          <div class="form-group">
            <label for="id_cita">Cita Relacionada</label>
            <select id="id_cita" name="id_cita">
              <option value="">-- Sin cita vinculada --</option>
              <?php foreach ($citasList as $c): ?>
                <option value="<?= $c['id_cita'] ?>" <?= (string)($datos['id_cita'] ?? '') === (string)$c['id_cita'] ? 'selected' : '' ?>>
                  Cita #<?= $c['id_cita'] ?> (<?= date('d/m/Y', strtotime($c['fecha'])) ?>) - <?= htmlspecialchars($c['motivo'] ?: 'Consulta') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="id_tratamiento_realizado">Procedimiento Relacionado</label>
            <select id="id_tratamiento_realizado" name="id_tratamiento_realizado">
              <option value="">-- Sin procedimiento específico --</option>
              <?php foreach ($tratsList as $t): ?>
                <option value="<?= $t['id_tratamiento_realizado'] ?>" <?= (string)($datos['id_tratamiento_realizado'] ?? '') === (string)$t['id_tratamiento_realizado'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($t['nombre_tratamiento']) ?> (<?= date('d/m/Y', strtotime($t['fecha'])) ?>) - $<?= number_format((float)$t['costo'], 2) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <p class="form-section-title">Monto y fecha</p>

          <div class="form-group">
            <label for="monto">Monto Abonado ($) <span class="required">*</span></label>
            <input
              type="number"
              id="monto"
              name="monto"
              step="0.01"
              min="0.01"
              value="<?= val('monto', $datos) ?>"
              required
            />
          </div>

          <div class="form-group">
            <label for="fecha_pago">Fecha de Pago <span class="required">*</span></label>
            <input
              type="date"
              id="fecha_pago"
              name="fecha_pago"
              value="<?= val('fecha_pago', $datos) ?>"
              required
            />
          </div>

          <div class="form-group">
            <label for="metodo_pago">Método de Pago</label>
            <select id="metodo_pago" name="metodo_pago">
              <option value="Efectivo"           <?= val('metodo_pago', $datos) === 'Efectivo' ? 'selected' : '' ?>>Efectivo</option>
              <option value="Tarjeta de Débito"  <?= val('metodo_pago', $datos) === 'Tarjeta de Débito' ? 'selected' : '' ?>>Tarjeta de Débito</option>
              <option value="Tarjeta de Crédito" <?= val('metodo_pago', $datos) === 'Tarjeta de Crédito' ? 'selected' : '' ?>>Tarjeta de Crédito</option>
              <option value="Transferencia"      <?= val('metodo_pago', $datos) === 'Transferencia' ? 'selected' : '' ?>>Transferencia Bancaria</option>
            </select>
          </div>

          <div class="form-group">
            <label for="estado_pago">Estado del Pago</label>
            <select id="estado_pago" name="estado_pago">
              <option value="Completado" <?= val('estado_pago', $datos) === 'Completado' ? 'selected' : '' ?>>Completado</option>
              <option value="Abono"      <?= val('estado_pago', $datos) === 'Abono' ? 'selected' : '' ?>>Abono Parcial</option>
              <option value="Pendiente"  <?= val('estado_pago', $datos) === 'Pendiente' ? 'selected' : '' ?>>Pendiente</option>
            </select>
          </div>

          <div class="form-group full">
            <label for="concepto">Concepto</label>
            <input
              type="text"
              id="concepto"
              name="concepto"
              maxlength="255"
              value="<?= val('concepto', $datos) ?>"
            />
          </div>

          <div class="form-group full">
            <label for="observaciones">Observaciones</label>
            <textarea
              id="observaciones"
              name="observaciones"
              rows="2"
            ><?= val('observaciones', $datos) ?></textarea>
          </div>

        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg">
            Guardar Cambios
          </button>
          <a href="pagos.php" class="btn btn-ghost u-8">
            ← Volver a Pagos
          </a>
        </div>

      </form>
    </div>

  </main>

</body>
</html>
