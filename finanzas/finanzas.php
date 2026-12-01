<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireAdmin();

$pdo = conectarDB();
$yo  = usuarioActual();
$idDentista = (int)$yo['id_usuario'];

// Búsqueda simple
$busqueda = trim($_GET['busqueda'] ?? '');

$where  = "(c.id_dentista = :d1 OR tr.id_dentista = :d2)
           AND LOWER(COALESCE(pg.estado_pago, '')) != 'cancelado'";
$params = [':d1' => $idDentista, ':d2' => $idDentista];

if ($busqueda !== '') {
    $where .= " AND (CONCAT(pa.nombre, ' ', pa.apellido_paterno) LIKE :b1
                  OR pg.concepto LIKE :b2
                  OR pg.metodo_pago LIKE :b3)";
    $like = '%' . $busqueda . '%';
    $params[':b1'] = $like; $params[':b2'] = $like; $params[':b3'] = $like;
}

$pagos   = [];
$errorBD = null;

try {
    $stmt = $pdo->prepare(
        "SELECT DISTINCT pg.id_pago, pg.fecha_pago, pg.monto, pg.metodo_pago, pg.concepto, pg.estado_pago,
                CONCAT(pa.nombre, ' ', pa.apellido_paterno) AS paciente,
                pg.id_cita
           FROM pagos pg
           JOIN pacientes pa ON pa.id_paciente = pg.id_paciente
           LEFT JOIN citas c ON c.id_cita = pg.id_cita
           LEFT JOIN tratamientos_realizados tr ON tr.id_tratamiento_realizado = pg.id_tratamiento_realizado
          WHERE $where
          ORDER BY pg.fecha_pago DESC, pg.id_pago DESC"
    );
    $stmt->execute($params);
    $pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errorBD = 'No se pudieron consultar los pagos.';
    error_log('finanzas.php: ' . $e->getMessage());
}

// Total
$totalCobrado = 0.0;
foreach ($pagos as $p) { $totalCobrado += (float)$p['monto']; }
$money = fn(float $n): string => '$' . number_format($n, 2);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Mis finanzas · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-finanzas-finanzas">
  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <span>Mis finanzas</span>
    </div>

    <div class="page-header">
      <h1>Mis finanzas</h1>
      <p>Pagos vinculados a tu cuenta: <?= htmlspecialchars($yo['nombre'] ?: $yo['username']) ?></p>
    </div>

    <?php if ($errorBD): ?>
      <div class="alert alert-danger"><div><?= htmlspecialchars($errorBD) ?></div></div>
    <?php endif; ?>

    <!-- Búsqueda simple -->
    <form method="GET" action="finanzas.php" class="filters-bar">
      <div class="search-box">
        <input type="text" name="busqueda" placeholder="Buscar por paciente, concepto o método…"
               value="<?= htmlspecialchars($busqueda) ?>" autocomplete="off" />
      </div>
      <button type="submit" class="btn btn-primary">Buscar</button>
      <?php if ($busqueda !== ''): ?>
        <a href="finanzas.php" class="btn btn-ghost">Limpiar</a>
      <?php endif; ?>
    </form>

    <!-- Total -->
    <div class="stats-bar">
      <div class="stat-item">
        <span class="stat-value"><?= $money($totalCobrado) ?></span>
        <span class="stat-label"><?= $busqueda !== '' ? 'Total de la búsqueda' : 'Total cobrado' ?></span>
      </div>
    </div>

    <!-- Detalles de pago -->
    <div class="card">
      <p class="resumen-titulo">Detalles de pago</p>
      <?php if (empty($pagos)): ?>
        <div class="empty-state">
          <p><?= $busqueda !== '' ? 'No hay pagos que coincidan con la búsqueda.' : 'Aún no hay pagos vinculados a tu cuenta.' ?></p>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Fecha</th>
                <th>Paciente</th>
                <th>Concepto</th>
                <th>Cita</th>
                <th>Método</th>
                <th>Estado</th>
                <th class="monto">Monto</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pagos as $p): ?>
                <tr>
                  <td><?= date('d/m/Y', strtotime($p['fecha_pago'])) ?></td>
                  <td><?= htmlspecialchars($p['paciente']) ?></td>
                  <td><?= htmlspecialchars($p['concepto'] ?? '') ?></td>
                  <td><?= $p['id_cita'] ? '#' . (int)$p['id_cita'] : '-' ?></td>
                  <td><?= htmlspecialchars($p['metodo_pago'] ?? '-') ?></td>
                  <td><?= htmlspecialchars($p['estado_pago'] ?? '-') ?></td>
                  <td class="monto"><?= $money((float)$p['monto']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

  </main>
</body>
</html>
