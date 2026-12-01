<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireAdmin();

$pdo = conectarDB();

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id === 0) {
    header('Location: catalogo.php');
    exit;
}

try {
    $nom = $pdo->prepare('SELECT nombre_tratamiento FROM tratamientos WHERE id_tratamiento = :id');
    $nom->execute([':id' => $id]);
    $nombreTrat = $nom->fetchColumn();

    $stmt = $pdo->prepare('DELETE FROM tratamientos WHERE id_tratamiento = :id');
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount() > 0) {
        registrarAccion($pdo, 'Tratamientos', 'Eliminar', 'Tratamiento #' . $id . ': ' . $nombreTrat);
    }
    header('Location: catalogo.php?msg=eliminado');
    exit;
} catch (PDOException $e) {
    header('Location: catalogo.php?error=' . urlencode('No se pudo eliminar: el tratamiento tiene registros relacionados.'));
    exit;
}
