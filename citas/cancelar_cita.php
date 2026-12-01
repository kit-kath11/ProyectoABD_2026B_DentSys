<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireLogin();

$pdo = conectarDB();

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id > 0 && puedeVerCita($pdo, $id)) {
    try {
        $stmt = $pdo->prepare(
            "UPDATE citas SET estado_cita = 'Cancelada' WHERE id_cita = :id"
        );
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() > 0) {
            registrarAccion($pdo, 'Citas', 'Cancelar', 'Cita #' . $id . ' cancelada');
        }
    } catch (PDOException $e) {
    }
}

header('Location: listar_citas.php?cancelada=1');
exit;
