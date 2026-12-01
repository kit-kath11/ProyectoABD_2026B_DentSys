<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireSecretario();
require_once __DIR__ . '/pagos_helper.php';

$pdo = conectarDB();
asegurarTablaPagos($pdo);

$mensaje = null;
$tipo    = null;
$datos   = [];

// Parámetros GET
$prePacienteId = isset($_GET['paciente_id']) && is_numeric($_GET['paciente_id']) ? (int)$_GET['paciente_id'] : 0;
$preCitaId     = isset($_GET['cita_id'])     && is_numeric($_GET['cita_id'])     ? (int)$_GET['cita_id']     : 0;

if ($preCitaId === 0 && isset($_GET['tratamiento_realizado_id']) && is_numeric($_GET['tratamiento_realizado_id'])) {
    $stmtTrCita = $pdo->prepare("SELECT id_cita FROM tratamientos_realizados WHERE id_tratamiento_realizado = :id");
    $stmtTrCita->execute([':id' => (int)$_GET['tratamiento_realizado_id']]);
    $preCitaId = (int)($stmtTrCita->fetchColumn() ?: 0);
}

if ($preCitaId > 0 && $prePacienteId === 0) {
    $stmtCitaPac = $pdo->prepare("SELECT id_paciente FROM citas WHERE id_cita = :id");
    $stmtCitaPac->execute([':id' => $preCitaId]);
    $prePacienteId = (int)($stmtCitaPac->fetchColumn() ?: 0);
}

$sqlCitas =
    "SELECT c.id_cita, c.id_paciente, c.fecha, c.hora, c.motivo, c.estado_cita,
            d.nombre AS d_nombre, d.apellido_paterno AS d_ap,
            CONCAT(p.nombre, ' ', p.apellido_paterno, ' ', COALESCE(p.apellido_materno, '')) AS paciente_nombre
     FROM citas c
     JOIN pacientes p ON p.id_paciente = c.id_paciente
     LEFT JOIN perfiles d ON d.id_usuario = c.id_dentista";
$paramsCitas = [];
if ($prePacienteId > 0) {
    $sqlCitas .= " WHERE c.id_paciente = :pac";
    $paramsCitas[':pac'] = $prePacienteId;
}
$sqlCitas .= " ORDER BY c.fecha DESC, c.hora DESC";
$stmtCitasAll = $pdo->prepare($sqlCitas);
$stmtCitasAll->execute($paramsCitas);
$citasAll = $stmtCitasAll->fetchAll(PDO::FETCH_ASSOC);

$citasDetalladas = [];
foreach ($citasAll as $c) {
    $idCita = (int)$c['id_cita'];
    $cuentaCita = obtenerCuentaCita($pdo, $idCita);

    if ((float)$cuentaCita['costo_procedimiento'] > 0 && (float)$cuentaCita['saldo_pendiente'] <= 0) {
        continue;
    }

    $citasDetalladas[] = [
        'id_cita'              => $idCita,
        'id_paciente'          => (int)$c['id_paciente'],
        'paciente'             => trim(preg_replace('/\s+/', ' ', $c['paciente_nombre'])),
        'fecha'                => $c['fecha'],
        'hora'                 => substr($c['hora'], 0, 5),
        'motivo'               => $c['motivo'] ?: 'Consulta / Cita',
        'dentista'               => $c['d_nombre'] ? ($c['d_nombre'] . ' ' . $c['d_ap']) : '',
        'nombre_procedimiento' => $cuentaCita['nombre_procedimiento'],
        'costo'                => (float)$cuentaCita['costo_procedimiento'],
        'pagado'               => (float)$cuentaCita['total_pagado'],
        'saldo_debe'           => (float)$cuentaCita['saldo_pendiente'],
        'id_tratamiento'       => $cuentaCita['id_tratamiento'],
        'id_tr'                => $cuentaCita['id_tr'],
    ];
}

// Cuentas generales
$cuentasPorPaciente = [];
foreach ($citasDetalladas as $cd) {
    $idP = $cd['id_paciente'];
    if (!isset($cuentasPorPaciente[$idP])) {
        $cuentasPorPaciente[$idP] = obtenerCuentaPaciente($pdo, $idP);
    }
}

$montoSugerido = '';
$conceptoSugerido = '';
$citaPreCargadaInfo = null;

if ($preCitaId > 0) {
    foreach ($citasDetalladas as $cd) {
        if ($cd['id_cita'] === $preCitaId) {
            $citaPreCargadaInfo = $cd;
            $montoSugerido = $cd['saldo_debe'] > 0 ? number_format($cd['saldo_debe'], 2, '.', '') : ($cd['costo'] > 0 ? number_format($cd['costo'], 2, '.', '') : '');
            $conceptoSugerido = 'Pago: ' . $cd['nombre_procedimiento'] . ' (Cita #' . $cd['id_cita'] . ')';
            break;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'id_cita'                  => trim($_POST['id_cita'] ?? ''),
        'id_paciente'              => '',
        'fecha_pago'               => trim($_POST['fecha_pago'] ?? ''),
        'monto'                    => trim($_POST['monto'] ?? ''),
        'metodo_pago'              => trim($_POST['metodo_pago'] ?? 'Efectivo'),
        'concepto'                 => trim($_POST['concepto'] ?? ''),
        'estado_pago'              => trim($_POST['estado_pago'] ?? 'Completado'),
        'observaciones'            => trim($_POST['observaciones'] ?? ''),
    ];

    $errores = [];

    if (empty($datos['id_cita']) || !is_numeric($datos['id_cita'])) {
        $errores[] = 'Debes seleccionar la cita o procedimiento a cobrar.';
    } else {
        $stmtPacCita = $pdo->prepare("SELECT id_paciente FROM citas WHERE id_cita = :c");
        $stmtPacCita->execute([':c' => (int)$datos['id_cita']]);
        $idPacCita = $stmtPacCita->fetchColumn();
        if (!$idPacCita) {
            $errores[] = 'La cita seleccionada no existe.';
        } else {
            $datos['id_paciente'] = (string)(int)$idPacCita;
            $cuentaSel = obtenerCuentaCita($pdo, (int)$datos['id_cita']);
            if ((float)$cuentaSel['costo_procedimiento'] > 0 && (float)$cuentaSel['saldo_pendiente'] <= 0) {
                $errores[] = 'La cuenta de esa cita ya está pagada.';
            }
        }
    }
    if (empty($datos['fecha_pago'])) {
        $errores[] = 'La fecha de pago es obligatoria.';
    }
    if ($datos['monto'] === '' || !is_numeric($datos['monto']) || (float)$datos['monto'] <= 0) {
        $errores[] = 'El monto a cobrar debe ser mayor a cero ($0.00).';
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $idCita = (!empty($datos['id_cita']) && is_numeric($datos['id_cita'])) ? (int)$datos['id_cita'] : null;
            $idTratReal = null;

            if ($idCita && !$idTratReal) {
                $stmtCheckTR = $pdo->prepare("SELECT id_tratamiento_realizado FROM tratamientos_realizados WHERE id_cita = :c LIMIT 1");
                $stmtCheckTR->execute([':c' => $idCita]);
                $idTratRealExistente = $stmtCheckTR->fetchColumn();

                if ($idTratRealExistente) {
                    $idTratReal = (int)$idTratRealExistente;
                } else {
                    $citaInfo = obtenerCostoProcedimientoCita($pdo, $idCita);
                    if (!empty($citaInfo['id_tratamiento'])) {
                        $stmtDent = $pdo->prepare("SELECT id_dentista, fecha FROM citas WHERE id_cita = :c");
                        $stmtDent->execute([':c' => $idCita]);
                        $citaD = $stmtDent->fetch(PDO::FETCH_ASSOC);

                        $stmtInsertTR = $pdo->prepare(
                            "INSERT INTO tratamientos_realizados
                                 (id_paciente, id_dentista, id_tratamiento, id_cita, fecha, costo, estado, observaciones)
                             VALUES
                                 (:p, :d, :t, :c, :f, :costo, 'Completado', :obs)"
                        );
                        $stmtInsertTR->execute([
                            ':p'     => (int)$datos['id_paciente'],
                            ':d'     => !empty($citaD['id_dentista']) ? (int)$citaD['id_dentista'] : dentistaPorDefecto($pdo),
                            ':t'     => (int)$citaInfo['id_tratamiento'],
                            ':c'     => $idCita,
                            ':f'     => !empty($citaD['fecha']) ? $citaD['fecha'] : $datos['fecha_pago'],
                            ':costo' => (float)$citaInfo['costo'],
                            ':obs'   => 'Registrado al cobrar cita #' . $idCita,
                        ]);
                        $idTratReal = (int)$pdo->lastInsertId();
                    }
                }
            }

            $stmt = $pdo->prepare(
                "INSERT INTO pagos
                     (id_paciente, id_cita, id_tratamiento_realizado, fecha_pago, monto, metodo_pago, concepto, estado_pago, observaciones)
                 VALUES
                     (:id_paciente, :id_cita, :id_trat, :fecha, :monto, :metodo, :concepto, :estado, :obs)"
            );

            $stmt->execute([
                ':id_paciente' => (int)$datos['id_paciente'],
                ':id_cita'     => $idCita,
                ':id_trat'     => $idTratReal,
                ':fecha'       => $datos['fecha_pago'],
                ':monto'       => (float)$datos['monto'],
                ':metodo'      => $datos['metodo_pago'],
                ':concepto'    => $datos['concepto'] ?: 'Cobro de procedimiento',
                ':estado'      => $datos['estado_pago'],
                ':obs'         => $datos['observaciones'] ?: null,
            ]);

            // FLUJO DIRECTO
            registrarAccion($pdo, 'Pagos', 'Crear',
                'Pago #' . $pdo->lastInsertId() . ' de $' . number_format((float)$datos['monto'], 2)
                . ' (' . $datos['metodo_pago'] . ') — paciente ' . etiquetaPaciente($pdo, (int)$datos['id_paciente'])
                . ($idCita ? ', cita #' . $idCita : ''));
            header('Location: pagos.php?msg=agregado');
            exit;

        } catch (PDOException $e) {
            $mensaje = 'Error al registrar el cobro: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $data, $default = ''): string {
    return htmlspecialchars((string)($data[$key] ?? $default));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Cobrar citas y procedimientos — Consultorio Dental" />
  <title>Cobrar cita / procedimiento · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-pagos-agregar-pago">

  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a>
      <span>/</span>
      <a href="pagos.php">Pagos</a>
      <span>/</span>
      <span>Cobrar procedimiento / cita</span>
    </div>

    <div class="page-header">
      <h1>Cobro de procedimientos y citas</h1>
      <p>Selecciona la cuenta pendiente y registra el cobro o abono con cálculo automático</p>
    </div>

    <!-- Alerta -->
    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form id="form-pago" method="POST" action="agregar_pago.php" novalidate>

        <div class="form-grid">

          <p class="form-section-title">Cita y procedimiento a cobrar</p>

          <div class="form-group full">
            <label for="id_cita">Cita o Procedimiento <span class="required">*</span></label>
            <select id="id_cita" name="id_cita" required onchange="cambiarCita()">
              <option value="" disabled selected>-- Selecciona la cita a cobrar --</option>
            </select>
            <span class="field-hint">Solo se muestran las cuentas con saldo pendiente; el paciente se toma de la cita.</span>
          </div>

          <div class="cita-focus-box u-38" id="cita-focus-box">
            <div class="cita-focus-info">
              <h3 id="cbox-titulo">Procedimiento de la cita</h3>
              <p id="cbox-desc">Detalle del tratamiento</p>
            </div>
            <div class="cita-focus-valores">
              <div class="val-block">
                <div class="lbl">Costo Procedimiento</div>
                <div class="monto" id="cbox-costo">$0.00</div>
              </div>
              <div class="val-block">
                <div class="lbl">Abonado Previamente</div>
                <div class="monto u-39" id="cbox-pagado">$0.00</div>
              </div>
              <div class="val-block">
                <div class="lbl">Cantidad que Debe</div>
                <div class="monto debe" id="cbox-debe">$0.00</div>
              </div>
            </div>
          </div>

          <div class="cuenta-box u-38" id="cuenta-box">
            <div class="cuenta-item">
              <span class="label">Total Procedimientos del Paciente</span>
              <span class="val" id="val-total-proc">$0.00</span>
            </div>
            <div class="cuenta-item">
              <span class="label">Total Abonado Histórico</span>
              <span class="val pagado" id="val-total-pagado">$0.00</span>
            </div>
            <div class="cuenta-item">
              <span class="label">Saldo Total Pendiente</span>
              <span class="val pendiente" id="val-saldo-pendiente">$0.00</span>
            </div>
          </div>

          <p class="form-section-title">Monto y método de pago</p>

          <div class="form-group">
            <label for="monto">Cantidad a Cobrar / Abonar ($) <span class="required">*</span></label>
            <input
              type="number"
              id="monto"
              name="monto"
              min="0.01"
              step="0.01"
              placeholder="0.00"
              value="<?= val('monto', $datos, $montoSugerido) ?>"
              required
              oninput="evaluarEstadoPago()"
            />
            <span class="field-hint" id="monto-hint">Se autocompleta con el costo adeudado del procedimiento</span>
          </div>

          <div class="form-group">
            <label for="fecha_pago">Fecha de Pago <span class="required">*</span></label>
            <input
              type="date"
              id="fecha_pago"
              name="fecha_pago"
              value="<?= val('fecha_pago', $datos, date('Y-m-d')) ?>"
              required
            />
          </div>

          <div class="form-group">
            <label for="metodo_pago">Método de Pago <span class="required">*</span></label>
            <select id="metodo_pago" name="metodo_pago" required>
              <option value="Efectivo"           <?= val('metodo_pago', $datos) === 'Efectivo' ? 'selected' : '' ?>>Efectivo</option>
              <option value="Tarjeta de Débito"  <?= val('metodo_pago', $datos) === 'Tarjeta de Débito' ? 'selected' : '' ?>>Tarjeta de Débito</option>
              <option value="Tarjeta de Crédito" <?= val('metodo_pago', $datos) === 'Tarjeta de Crédito' ? 'selected' : '' ?>>Tarjeta de Crédito</option>
              <option value="Transferencia"      <?= val('metodo_pago', $datos) === 'Transferencia' ? 'selected' : '' ?>>Transferencia Bancaria</option>
            </select>
          </div>

          <div class="form-group">
            <label for="estado_pago">Estado del Pago</label>
            <select id="estado_pago" name="estado_pago">
              <option value="Completado" <?= val('estado_pago', $datos) === 'Completado' ? 'selected' : '' ?>>Completado (Liquidado)</option>
              <option value="Abono"      <?= val('estado_pago', $datos) === 'Abono' ? 'selected' : '' ?>>Abono Parcial</option>
            </select>
          </div>

          <div class="form-group full">
            <label for="concepto">Concepto</label>
            <input
              type="text"
              id="concepto"
              name="concepto"
              maxlength="255"
              placeholder="Ej: Pago de limpieza dental, Abono a consulta…"
              value="<?= val('concepto', $datos, $conceptoSugerido) ?>"
            />
            <div class="conceptos-rapidos">
              <span class="btn-concepto-chip" onclick="setConcepto('Liquidación de procedimiento de cita')">Liquidación de cita</span>
              <span class="btn-concepto-chip" onclick="setConcepto('Abono a procedimiento de cita')">Abono a cita</span>
              <span class="btn-concepto-chip" onclick="setConcepto('Abono a cuenta general')">Abono general</span>
            </div>
          </div>

          <div class="form-group full">
            <label for="observaciones">Notas Internas</label>
            <textarea
              id="observaciones"
              name="observaciones"
              rows="2"
              placeholder="Notas opcionales del pago o cobro…"
            ><?= val('observaciones', $datos) ?></textarea>
          </div>

        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Registrar Cobro
          </button>
          <a href="pagos.php" class="btn btn-ghost u-8">
            ← Volver a Pagos
          </a>
        </div>

      </form>
    </div>

  </main>

  <script>
    const cuentasPacientes = <?= json_encode($cuentasPorPaciente, JSON_UNESCAPED_UNICODE) ?>;
    const todasLasCitas = <?= json_encode($citasDetalladas, JSON_UNESCAPED_UNICODE) ?>;

    // Cita seleccionada
    const preCitaId = <?= (int)($datos['id_cita'] ?? $preCitaId) ?>;
    const reabierto = <?= $_SERVER['REQUEST_METHOD'] === 'POST' ? 'true' : 'false' ?>;

    let saldoCitaActual = 0;
    let costoCitaActual = 0;
    let saldoTotalPaciente = 0;

    function mostrarCuentaPaciente(pacId) {
      const cuentaBox = document.getElementById('cuenta-box');
      const cuenta = cuentasPacientes[pacId];
      if (!pacId || !cuenta) {
        cuentaBox.style.display = 'none';
        saldoTotalPaciente = 0;
        return;
      }
      saldoTotalPaciente = cuenta.saldo_pendiente;
      const fmt = n => '$' + n.toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
      document.getElementById('val-total-proc').textContent = fmt(cuenta.total_procedimientos);
      document.getElementById('val-total-pagado').textContent = fmt(cuenta.total_pagado);
      document.getElementById('val-saldo-pendiente').textContent = fmt(cuenta.saldo_pendiente);
      cuentaBox.style.display = 'grid';
    }

    function poblarCitas() {
      const selectCita = document.getElementById('id_cita');
      selectCita.innerHTML = '<option value="" disabled selected>-- Selecciona la cita a cobrar --</option>';

      todasLasCitas.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.id_cita;

        let txtInfo = `${c.paciente} · Cita #${c.id_cita} · ${c.fecha} (${c.hora}) — ${c.nombre_procedimiento}`;
        if (c.costo > 0) {
          txtInfo += ` [Costo: $${c.costo.toFixed(2)} · Debe: $${c.saldo_debe.toFixed(2)}]`;
        }
        opt.textContent = txtInfo;

        if (preCitaId === parseInt(c.id_cita, 10)) {
          opt.selected = true;
        }
        selectCita.appendChild(opt);
      });

      if (preCitaId) cambiarCita(!reabierto);
    }

    function cambiarCita(autorrellenar = true) {
      const citaId = parseInt(document.getElementById('id_cita').value, 10);
      if (!citaId) {
        ocultarCitaFocus();
        mostrarCuentaPaciente(0);
        return;
      }

      const cita = todasLasCitas.find(c => parseInt(c.id_cita, 10) === citaId);
      if (!cita) {
        ocultarCitaFocus();
        return;
      }

      costoCitaActual = cita.costo;
      saldoCitaActual = cita.saldo_debe;
      mostrarCuentaPaciente(parseInt(cita.id_paciente, 10));

      const box = document.getElementById('cita-focus-box');
      document.getElementById('cbox-titulo').textContent = `Cita #${cita.id_cita} · ${cita.nombre_procedimiento}`;
      document.getElementById('cbox-desc').textContent = `Fecha: ${cita.fecha} (${cita.hora}) ${cita.dentista ? '· Dr(a). ' + cita.dentista : ''}`;
      document.getElementById('cbox-costo').textContent = '$' + cita.costo.toFixed(2);
      document.getElementById('cbox-pagado').textContent = '$' + cita.pagado.toFixed(2);

      const debeElem = document.getElementById('cbox-debe');
      if (cita.saldo_debe > 0) {
        debeElem.textContent = '$' + cita.saldo_debe.toFixed(2);
        debeElem.className = 'monto debe';
      } else if (cita.costo > 0 && cita.pagado >= cita.costo) {
        debeElem.textContent = 'Liquidada ($0.00)';
        debeElem.className = 'monto liquidar';
      } else {
        debeElem.textContent = '$' + cita.costo.toFixed(2);
        debeElem.className = 'monto debe';
      }
      box.style.display = 'flex';

      if (!autorrellenar) return;

      const montoInput = document.getElementById('monto');
      let cantidadAdeudada = cita.saldo_debe > 0 ? cita.saldo_debe : cita.costo;

      if (cantidadAdeudada > 0) {
        montoInput.value = cantidadAdeudada.toFixed(2);
      }

      document.getElementById('concepto').value = `Pago: ${cita.nombre_procedimiento} (Cita #${cita.id_cita})`;

      evaluarEstadoPago();
    }

    function ocultarCitaFocus() {
      document.getElementById('cita-focus-box').style.display = 'none';
      costoCitaActual = 0;
      saldoCitaActual = 0;
    }

    function evaluarEstadoPago() {
      const montoVal = parseFloat(document.getElementById('monto').value) || 0;
      const estadoSelect = document.getElementById('estado_pago');

      const deudaReferencia = saldoCitaActual > 0 ? saldoCitaActual : (costoCitaActual > 0 ? costoCitaActual : saldoTotalPaciente);

      if (deudaReferencia > 0 && montoVal < deudaReferencia) {
        estadoSelect.value = 'Abono';
      } else {
        estadoSelect.value = 'Completado';
      }
    }

    function setConcepto(txt) {
      document.getElementById('concepto').value = txt;
    }

    document.addEventListener('DOMContentLoaded', () => {
      poblarCitas();

      document.getElementById('form-pago').addEventListener('submit', function(e) {
        const cita = document.getElementById('id_cita').value;
        const monto = parseFloat(document.getElementById('monto').value);

        if (!cita) {
          e.preventDefault();
          alert('Selecciona la cita o procedimiento a cobrar.');
          return;
        }

        if (isNaN(monto) || monto <= 0) {
          e.preventDefault();
          alert('Ingresa un monto a cobrar válido mayor a $0.00.');
          return;
        }

        const btn = document.getElementById('btn-guardar');
        btn.disabled = true;
        btn.textContent = 'Registrando cobro…';
      });
    });
  </script>

</body>
</html>
