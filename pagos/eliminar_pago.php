<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
requireSecretario();

$pdo = conectarDB();

$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id === 0) {
    header('Location: pagos.php?error=' . urlencode('ID de pago inválido.'));
    exit;
}

try {
    $prev = $pdo->prepare("SELECT id_paciente, monto FROM pagos WHERE id_pago = :id");
    $prev->execute([':id' => $id]);
    $pagoPrev = $prev->fetch();

    $stmt = $pdo->prepare("DELETE FROM pagos WHERE id_pago = :id");
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() === 0) {
        header('Location: pagos.php?error=' . urlencode('El pago no existe o ya fue eliminado.'));
    } else {
        registrarAccion($pdo, 'Pagos', 'Eliminar',
            'Pago #' . $id . ' de $' . number_format((float)($pagoPrev['monto'] ?? 0), 2)
            . ' — paciente ' . etiquetaPaciente($pdo, (int)($pagoPrev['id_paciente'] ?? 0)));
        header('Location: pagos.php?msg=eliminado');
    }
} catch (PDOException $e) {
    header('Location: pagos.php?error=' . urlencode('No se pudo eliminar el pago: ' . $e->getMessage()));
}
exit;
