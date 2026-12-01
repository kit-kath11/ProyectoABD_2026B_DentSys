<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
requireAdmin();

$pdo = conectarDB();

$yo = usuarioActual();

// Filtros
$filtroModulo  = trim($_GET['modulo']  ?? '');
$filtroUsuario = trim($_GET['usuario'] ?? '');
$filtroBusq    = trim($_GET['busqueda'] ?? '');
$filtroPag     = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina     = 25;

$modulos = $pdo->query("SELECT DISTINCT modulo FROM bitacora ORDER BY modulo")->fetchAll(PDO::FETCH_COLUMN);

$usuarios = $pdo->query("SELECT DISTINCT usuario, rol FROM bitacora ORDER BY usuario")->fetchAll(PDO::FETCH_ASSOC);

// Consulta principal
$where = "WHERE 1=1";
$params = [];

if ($filtroModulo !== '') {
    $where .= " AND a.modulo = :mod";
    $params[':mod'] = $filtroModulo;
}
if ($filtroUsuario !== '') {
    $where .= " AND a.usuario = :usr";
    $params[':usr'] = $filtroUsuario;
}
if ($filtroBusq !== '') {
    $where .= " AND (a.descripcion LIKE :b1 OR a.accion LIKE :b2 OR a.modulo LIKE :b3)";
    $params[':b1'] = "%$filtroBusq%";
    $params[':b2'] = "%$filtroBusq%";
    $params[':b3'] = "%$filtroBusq%";
}

// Total de registros
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM bitacora a $where");
$stmtCount->execute($params);
$total = (int)$stmtCount->fetchColumn();
$totalPaginas = max(1, ceil($total / $porPagina));
$filtroPag = min($filtroPag, $totalPaginas);
$offset = ($filtroPag - 1) * $porPagina;

$stmtData = $pdo->prepare(
    "SELECT a.*
     FROM bitacora a
     $where
     ORDER BY a.fecha_hora DESC, a.id_bitacora DESC
     LIMIT $porPagina OFFSET $offset"
);
$stmtData->execute($params);
$acciones = $stmtData->fetchAll(PDO::FETCH_ASSOC);

// Badge de acción
function badgeAccion(string $accion): string {
    $map = [
        'Crear'     => 'badge-success',
        'Editar'    => 'badge-warning',
        'Eliminar'  => 'badge-danger',
        'Cancelar'  => 'badge-danger',
        'Login'     => 'badge-info',
        'Logout'    => 'badge-muted',
    ];
    $cls = $map[$accion] ?? 'badge-default';
    return '<span class="badge-accion ' . $cls . '">' . htmlspecialchars($accion) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Acciones · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-acciones-acciones">
  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <span>Acciones</span>
    </div>

    <div class="page-header">
      <h1>Historial de acciones</h1>
      <p>Registro completo de todos los movimientos realizados en el sistema</p>
    </div>

    <!-- Filtros -->
    <form method="GET" action="acciones.php" class="filters-bar">
      <select name="modulo" onchange="this.form.submit()">
        <option value="">Todos los módulos</option>
        <?php foreach ($modulos as $m): ?>
          <option value="<?= htmlspecialchars($m) ?>" <?= $filtroModulo === $m ? 'selected' : '' ?>>
            <?= htmlspecialchars($m) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="usuario" onchange="this.form.submit()">
        <option value="">Todos los usuarios</option>
        <?php foreach ($usuarios as $u): ?>
          <option value="<?= htmlspecialchars($u['usuario']) ?>" <?= $filtroUsuario === $u['usuario'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($u['usuario']) ?> (<?= $u['rol'] ?>)
          </option>
        <?php endforeach; ?>
      </select>

      <div class="search-box u-29">
        <input class="u-28" type="text" name="busqueda" placeholder="Buscar en detalles…"
               value="<?= htmlspecialchars($filtroBusq) ?>" />
      </div>

      <button type="submit" class="btn btn-ghost">Filtrar</button>
      <?php if ($filtroModulo !== '' || $filtroUsuario !== '' || $filtroBusq !== ''): ?>
        <a href="acciones.php" class="btn btn-ghost">Limpiar</a>
      <?php endif; ?>
    </form>

    <!-- Tabla de acciones -->
    <?php if (empty($acciones)): ?>
      <div class="empty-state">
        <p><?= ($filtroModulo || $filtroUsuario || $filtroBusq)
            ? 'No se encontraron acciones con esos filtros.'
            : 'Aún no hay acciones registradas en el sistema.' ?></p>
      </div>
    <?php else: ?>
      <div class="card u-27">
        <div class="tabla-scroll">
        <table class="acciones-table">
          <thead>
            <tr>
              <th>Fecha / Hora</th>
              <th>Usuario</th>
              <th>Módulo</th>
              <th>Acción</th>
              <th>Detalle</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($acciones as $a): ?>
              <tr>
                <td class="col-fecha">
                  <?= date('d/m/Y', strtotime($a['fecha_hora'])) ?><br>
                  <span class="u-26"><?= date('H:i:s', strtotime($a['fecha_hora'])) ?></span>
                </td>
                <td>
                  <div class="col-usuario">
                    <span class="nombre"><?= htmlspecialchars($a['usuario']) ?></span>
                    <span class="rol-tag"><?= $a['rol'] === 'admin' ? 'Dentista' : 'Secretario' ?></span>
                  </div>
                </td>
                <td>
                  <div class="col-modulo">
                    <?= htmlspecialchars($a['modulo']) ?>
                  </div>
                </td>
                <td><?= badgeAccion($a['accion']) ?></td>
                <td class="col-detalle"><?= htmlspecialchars($a['descripcion'] ?? '') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>

        <!-- Barra de navegación -->
        <div class="tabla-footer">
          <span class="tabla-footer-info">
            Mostrando <?= $offset + 1 ?>–<?= $offset + count($acciones) ?> de <?= $total ?> registro<?= $total !== 1 ? 's' : '' ?>
          </span>

          <?php if ($totalPaginas > 1): ?>
            <div class="pagination">
              <?php
                $qs = http_build_query(array_filter([
                  'modulo'   => $filtroModulo,
                  'usuario'  => $filtroUsuario,
                  'busqueda' => $filtroBusq,
                ]));
                $qs = $qs ? "&$qs" : '';
              ?>
              <?php if ($filtroPag > 1): ?>
                <a href="acciones.php?pagina=1<?= $qs ?>">« Primera</a>
                <a href="acciones.php?pagina=<?= $filtroPag - 1 ?><?= $qs ?>">‹ Anterior</a>
              <?php endif; ?>

              <?php
                $inicio = max(1, $filtroPag - 3);
                $fin    = min($totalPaginas, $filtroPag + 3);
                for ($i = $inicio; $i <= $fin; $i++):
              ?>
                <?php if ($i === $filtroPag): ?>
                  <span class="current"><?= $i ?></span>
                <?php else: ?>
                  <a href="acciones.php?pagina=<?= $i ?><?= $qs ?>"><?= $i ?></a>
                <?php endif; ?>
              <?php endfor; ?>

              <?php if ($filtroPag < $totalPaginas): ?>
                <a href="acciones.php?pagina=<?= $filtroPag + 1 ?><?= $qs ?>">Siguiente ›</a>
                <a href="acciones.php?pagina=<?= $totalPaginas ?><?= $qs ?>">Última »</a>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

  </main>
</body>
</html>
