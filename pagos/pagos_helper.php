<?php

require_once __DIR__ . '/../config/conexion.php';

function asegurarTablaPagos(PDO $pdo): void {
    static $verificado = false;
    if ($verificado) return;

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM pagos")->fetchAll(PDO::FETCH_ASSOC);
        $nombresCols = array_column($cols, 'Field');

        if (!in_array('id_cita', $nombresCols)) {
            $pdo->exec("ALTER TABLE pagos ADD COLUMN id_cita INT(11) NULL AFTER id_paciente");
            try {
                $pdo->exec("ALTER TABLE pagos ADD CONSTRAINT fk_pagos_citas FOREIGN KEY (id_cita) REFERENCES citas(id_cita) ON DELETE SET NULL ON UPDATE CASCADE");
            } catch (Exception $e) {}
        }

        foreach ($cols as $col) {
            if ($col['Field'] === 'id_tratamiento_realizado' && strtolower($col['Null']) === 'no') {
                $pdo->exec("ALTER TABLE pagos MODIFY COLUMN id_tratamiento_realizado INT(11) NULL");
                break;
            }
        }

        if (!in_array('observaciones', $nombresCols)) {
            try {
                $pdo->exec("ALTER TABLE pagos ADD COLUMN observaciones TEXT NULL AFTER estado_pago");
            } catch (Exception $e) {}
        }

        $verificado = true;
    } catch (Exception $e) {}
}

function obtenerCostoProcedimientoCita(PDO $pdo, int $idCita): array {
    $stmtTR = $pdo->prepare(
        "SELECT tr.id_tratamiento_realizado, tr.costo, tr.id_tratamiento, t.nombre_tratamiento
         FROM tratamientos_realizados tr
         JOIN tratamientos t ON t.id_tratamiento = tr.id_tratamiento
         WHERE tr.id_cita = :id_cita AND LOWER(COALESCE(tr.estado, '')) != 'cancelado'
         LIMIT 1"
    );
    $stmtTR->execute([':id_cita' => $idCita]);
    $tr = $stmtTR->fetch(PDO::FETCH_ASSOC);

    if ($tr && (float)$tr['costo'] > 0) {
        return [
            'nombre'         => $tr['nombre_tratamiento'],
            'costo'          => (float)$tr['costo'],
            'id_tratamiento' => (int)$tr['id_tratamiento'],
            'id_tr'          => (int)$tr['id_tratamiento_realizado'],
            'origen'         => 'realizado'
        ];
    }

    $stmtC = $pdo->prepare(
        "SELECT c.id_cita, c.motivo, c.id_paciente, c.id_dentista, c.fecha,
                t.id_tratamiento, t.nombre_tratamiento, t.costo
         FROM citas c
         LEFT JOIN tratamientos t ON LOWER(TRIM(t.nombre_tratamiento)) = LOWER(TRIM(c.motivo))
         WHERE c.id_cita = :id_cita"
    );
    $stmtC->execute([':id_cita' => $idCita]);
    $cita = $stmtC->fetch(PDO::FETCH_ASSOC);

    if ($cita) {
        $costo = !empty($cita['costo']) ? (float)$cita['costo'] : 0.0;
        $nombre = !empty($cita['nombre_tratamiento']) ? $cita['nombre_tratamiento'] : (!empty($cita['motivo']) ? $cita['motivo'] : 'Consulta / Cita');

        if ($costo <= 0 && !empty($cita['motivo'])) {
            $stmtLike = $pdo->prepare(
                "SELECT id_tratamiento, nombre_tratamiento, costo
                 FROM tratamientos
                 WHERE :m LIKE CONCAT('%', nombre_tratamiento, '%')
                    OR nombre_tratamiento LIKE CONCAT('%', :m2, '%')
                 LIMIT 1"
            );
            $stmtLike->execute([':m' => $cita['motivo'], ':m2' => $cita['motivo']]);
            $tratAprox = $stmtLike->fetch(PDO::FETCH_ASSOC);
            if ($tratAprox) {
                $costo = (float)$tratAprox['costo'];
                $nombre = $tratAprox['nombre_tratamiento'];
                $cita['id_tratamiento'] = $tratAprox['id_tratamiento'];
            }
        }

        return [
            'nombre'         => $nombre,
            'costo'          => $costo,
            'id_tratamiento' => !empty($cita['id_tratamiento']) ? (int)$cita['id_tratamiento'] : null,
            'id_tr'          => $tr ? (int)$tr['id_tratamiento_realizado'] : null,
            'origen'         => 'cita'
        ];
    }

    return [
        'nombre'         => 'Consulta Dental',
        'costo'          => 0.0,
        'id_tratamiento' => null,
        'id_tr'          => null,
        'origen'         => 'desconocido'
    ];
}

function obtenerCuentaCita(PDO $pdo, int $idCita): array {
    $procInfo = obtenerCostoProcedimientoCita($pdo, $idCita);
    $costoCita = (float)$procInfo['costo'];

    $stmtPagos = $pdo->prepare(
        "SELECT COALESCE(SUM(monto), 0) AS total_pagado, COUNT(*) AS num_pagos
         FROM pagos
         WHERE id_cita = :id_cita AND LOWER(COALESCE(estado_pago, '')) != 'cancelado'"
    );
    $stmtPagos->execute([':id_cita' => $idCita]);
    $pagosData = $stmtPagos->fetch(PDO::FETCH_ASSOC) ?: ['total_pagado' => 0, 'num_pagos' => 0];

    $totalPagado = (float)$pagosData['total_pagado'];
    $saldoPendiente = max(0, $costoCita - $totalPagado);

    return [
        'nombre_procedimiento' => $procInfo['nombre'],
        'costo_procedimiento'  => $costoCita,
        'id_tratamiento'       => $procInfo['id_tratamiento'],
        'id_tr'                => $procInfo['id_tr'],
        'total_pagado'         => $totalPagado,
        'num_pagos'            => (int)$pagosData['num_pagos'],
        'saldo_pendiente'      => $saldoPendiente,
    ];
}

function obtenerCuentaPaciente(PDO $pdo, int $idPaciente): array {
    $stmtProc = $pdo->prepare(
        "SELECT COALESCE(SUM(costo), 0) AS total_proc, COUNT(*) AS num_proc
         FROM tratamientos_realizados
         WHERE id_paciente = :id AND LOWER(COALESCE(estado, '')) != 'cancelado'"
    );
    $stmtProc->execute([':id' => $idPaciente]);
    $procData = $stmtProc->fetch(PDO::FETCH_ASSOC) ?: ['total_proc' => 0, 'num_proc' => 0];
    $totalProc = (float)$procData['total_proc'];
    $numProc   = (int)$procData['num_proc'];

    $stmtCitasProc = $pdo->prepare(
        "SELECT c.id_cita, t.costo
         FROM citas c
         JOIN tratamientos t ON LOWER(TRIM(t.nombre_tratamiento)) = LOWER(TRIM(c.motivo))
         WHERE c.id_paciente = :id
           AND LOWER(COALESCE(c.estado_cita, '')) != 'cancelada'
           AND c.id_cita NOT IN (
               SELECT id_cita FROM tratamientos_realizados
               WHERE id_cita IS NOT NULL AND id_paciente = :id2 AND LOWER(COALESCE(estado, '')) != 'cancelado'
           )"
    );
    $stmtCitasProc->execute([':id' => $idPaciente, ':id2' => $idPaciente]);
    $citasPendientes = $stmtCitasProc->fetchAll(PDO::FETCH_ASSOC);

    foreach ($citasPendientes as $cp) {
        $totalProc += (float)$cp['costo'];
        $numProc++;
    }

    $stmtPagos = $pdo->prepare(
        "SELECT COALESCE(SUM(monto), 0) AS total_pagado, COUNT(*) AS num_pagos
         FROM pagos
         WHERE id_paciente = :id AND LOWER(COALESCE(estado_pago, '')) != 'cancelado'"
    );
    $stmtPagos->execute([':id' => $idPaciente]);
    $pagosData = $stmtPagos->fetch(PDO::FETCH_ASSOC) ?: ['total_pagado' => 0, 'num_pagos' => 0];

    $totalPagado   = (float)$pagosData['total_pagado'];
    $saldoPendiente = max(0, $totalProc - $totalPagado);

    return [
        'total_procedimientos' => $totalProc,
        'num_procedimientos'   => $numProc,
        'total_pagado'         => $totalPagado,
        'num_pagos'            => (int)$pagosData['num_pagos'],
        'saldo_pendiente'      => $saldoPendiente,
    ];
}
