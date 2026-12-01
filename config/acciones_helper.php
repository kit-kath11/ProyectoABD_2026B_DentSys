<?php

function registrarAccion(PDO $pdo, string $modulo, string $accion, string $detalle = ''): void {
    if (session_status() === PHP_SESSION_NONE) session_start();

    $idUsuario = $_SESSION['id_usuario'] ?? null;
    if (!$idUsuario) return;

    try {
        $pdo->prepare(
            "INSERT INTO bitacora (id_usuario, usuario, rol, modulo, accion, descripcion, ip)
             VALUES (:uid, :usr, :rol, :mod, :acc, :det, :ip)"
        )->execute([
            ':uid' => (int)$idUsuario,
            ':usr' => (string)($_SESSION['username'] ?? 'desconocido'),
            ':rol' => (string)($_SESSION['rol'] ?? ''),
            ':mod' => function_exists('mb_substr') ? mb_substr($modulo, 0, 60) : substr($modulo, 0, 60),
            ':acc' => function_exists('mb_substr') ? mb_substr($accion, 0, 60) : substr($accion, 0, 60),
            ':det' => $detalle,
            ':ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (PDOException $e) {
        error_log('Error al registrar acción: ' . $e->getMessage());
    }
}

function etiquetaPaciente(PDO $pdo, int $idPaciente): string {
    try {
        $s = $pdo->prepare("SELECT CONCAT(nombre, ' ', apellido_paterno) FROM pacientes WHERE id_paciente = :id");
        $s->execute([':id' => $idPaciente]);
        $n = $s->fetchColumn();
        return '#' . $idPaciente . ($n ? ' ' . $n : '');
    } catch (PDOException $e) {
        return '#' . $idPaciente;
    }
}
