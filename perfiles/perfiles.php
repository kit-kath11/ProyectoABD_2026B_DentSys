<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
require_once __DIR__ . '/../config/correo_helper.php';
requireAdmin();

$pdo     = conectarDB();
asegurarEsquemaCorreo($pdo);
$yo      = usuarioActual();
$mensaje = null;
$tipo    = null;

$miId = (int)($yo['id_usuario'] ?? 0);

if ($yo['rol'] === 'admin' && isset($_GET['toggle']) && ctype_digit($_GET['toggle'])) {
    $idTog = (int)$_GET['toggle'];
    if ($idTog === $miId) {
        $mensaje = 'No puedes desactivar tu propia cuenta.';
        $tipo    = 'danger';
    } else {
        $est = $pdo->prepare(
            "SELECT u.username, u.activo, p.nombre, p.apellido_paterno
               FROM usuarios u LEFT JOIN perfiles p ON p.id_usuario = u.id_usuario
              WHERE u.id_usuario = :id"
        );
        $est->execute([':id' => $idTog]);
        if ($f = $est->fetch()) {
            $nuevoEstado = $f['activo'] ? 0 : 1;
            $pdo->prepare("UPDATE usuarios SET activo = :a WHERE id_usuario = :id")
                ->execute([':a' => $nuevoEstado, ':id' => $idTog]);
            registrarAccion($pdo, 'Perfiles', 'Editar',
                'Perfil #' . $idTog . ' (usuario: ' . $f['username'] . '): cuenta ' . ($nuevoEstado ? 'activada' : 'desactivada'));
            header('Location: perfiles.php?msg=' . ($nuevoEstado ? 'activado' : 'desactivado'));
            exit;
        }
    }
}

if ($yo['rol'] === 'admin' && isset($_GET['eliminar']) && ctype_digit($_GET['eliminar'])) {
    $idDel = (int)$_GET['eliminar'];
    if ($idDel === $miId) {
        $mensaje = 'No puedes eliminar tu propia cuenta.';
        $tipo    = 'danger';
    } else {
        try {
            $info = $pdo->prepare(
                "SELECT u.username, p.nombre, p.apellido_paterno
                   FROM usuarios u LEFT JOIN perfiles p ON p.id_usuario = u.id_usuario
                  WHERE u.id_usuario = :id"
            );
            $info->execute([':id' => $idDel]);
            $fila = $info->fetch();

            if ($fila) {
                $pdo->prepare("DELETE FROM usuarios WHERE id_usuario = :id")
                    ->execute([':id' => $idDel]);
                $nombreDel = trim(($fila['nombre'] ?? '') . ' ' . ($fila['apellido_paterno'] ?? ''));
                registrarAccion($pdo, 'Perfiles', 'Eliminar',
                    'Perfil #' . $idDel . ': ' . ($nombreDel !== '' ? $nombreDel : $fila['username']) . ' (usuario: ' . $fila['username'] . ')');
                header('Location: perfiles.php?msg=eliminado');
                exit;
            }
        } catch (PDOException $e) {
            $mensaje = 'No se pudo eliminar: tiene registros relacionados (citas, pacientes, etc.). Desactívalo en su lugar.';
            $tipo    = 'danger';
        }
    }
}

if (!$mensaje && isset($_GET['msg'])) {
    $msgs = [
        'agregado'     => ['Perfil registrado correctamente.',  'success'],
        'agregado_verificar'  => ['Perfil registrado. Enviamos un correo de verificación; la cuenta podrá iniciar sesión cuando lo confirme.', 'success'],
        'agregado_sin_envio'  => ['Perfil registrado, pero no se pudo enviar el correo de verificación. Revisa config/correo.local.php; la persona puede pedir el reenvío desde la pantalla de inicio de sesión.', 'danger'],
        'actualizado_verificar' => ['Perfil actualizado. Como cambió el correo, enviamos un nuevo enlace de verificación.', 'success'],
        'actualizado_sin_envio' => ['Perfil actualizado, pero no se pudo enviar el correo de verificación. Revisa config/correo.local.php.', 'danger'],
        'actualizado'  => ['Perfil actualizado correctamente.', 'success'],
        'activado'     => ['Cuenta activada correctamente.',    'success'],
        'desactivado'  => ['Cuenta desactivada correctamente.', 'success'],
        'eliminado'    => ['Perfil eliminado correctamente.',   'success'],
    ];
    if (isset($msgs[$_GET['msg']])) [$mensaje, $tipo] = $msgs[$_GET['msg']];
}

// Busqueda
$busqueda = trim($_GET['busqueda'] ?? '');

$selectBase =
    "SELECT u.id_usuario, u.username, u.rol AS rol_usuario, u.activo,
            d.nombre, d.apellido_paterno, d.apellido_materno,
            d.telefono, d.correo, d.correo_verificado, d.fecha_contratacion,
            (d.id_usuario IS NOT NULL) AS tiene_perfil,
            (SELECT COUNT(*) FROM pacientes p WHERE p.id_dentista = u.id_usuario) AS total_pacientes,
            (SELECT COUNT(*) FROM citas c WHERE c.id_dentista = u.id_usuario) AS total_citas
     FROM usuarios u
     LEFT JOIN perfiles d ON d.id_usuario = u.id_usuario";
$orden = " ORDER BY (u.rol = 'admin') DESC, d.apellido_paterno, d.nombre, u.username";

if ($busqueda !== '') {
    $like = '%' . $busqueda . '%';
    $stmt = $pdo->prepare(
        $selectBase . "
         WHERE d.nombre LIKE :b1 OR d.apellido_paterno LIKE :b2 OR d.apellido_materno LIKE :b3
            OR u.username LIKE :b4" . $orden
    );
    $stmt->execute([':b1' => $like, ':b2' => $like, ':b3' => $like, ':b4' => $like]);
} else {
    $stmt = $pdo->query($selectBase . $orden);
}
$perfiles = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Perfiles · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-perfiles-perfiles">
  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <span>Perfiles</span>
    </div>

    <div class="page-header">
      <h1>Perfiles del personal</h1>
      <p>Dentista administrador y secretarios del consultorio</p>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= htmlspecialchars($mensaje) ?></div>
      </div>
    <?php endif; ?>

    <div class="toolbar">
      <form class="u-12" method="GET" action="perfiles.php">
        <div class="search-box">
          <input type="text" name="busqueda" placeholder="Buscar por nombre…"
                 value="<?= htmlspecialchars($busqueda) ?>" autocomplete="off" />
        </div>
        <button type="submit" class="btn btn-ghost">Buscar</button>
        <?php if ($busqueda !== ''): ?>
          <a href="perfiles.php" class="btn btn-ghost">Limpiar</a>
        <?php endif; ?>
      </form>

      <?php if ($yo['rol'] === 'admin'): ?>
        <a href="agregar_perfil.php" class="btn btn-primary">+ Nuevo Perfil</a>
      <?php endif; ?>

      <span class="u-11">
        <?= count($perfiles) ?> perfil<?= count($perfiles) !== 1 ? 'es' : '' ?> registrado<?= count($perfiles) !== 1 ? 's' : '' ?>
      </span>
    </div>

    <?php if (empty($perfiles)): ?>
      <div class="empty-state">
        <p><?= $busqueda !== ''
          ? 'No se encontraron perfiles con "<strong>' . htmlspecialchars($busqueda) . '</strong>".'
          : 'Aún no hay perfiles registrados.' ?></p>
        <?php if ($busqueda === '' && $yo['rol'] === 'admin'): ?>
          <a href="agregar_perfil.php" class="btn btn-primary u-10">+ Registrar primer perfil</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="perfiles-grid">
        <?php foreach ($perfiles as $p): ?>
          <?php
            $esDentista = ($p['rol_usuario'] === 'admin');
            $tienePerfil = !empty($p['tiene_perfil']);
            $iniciales = $tienePerfil
                ? mb_strtoupper(mb_substr($p['nombre'], 0, 1) . mb_substr($p['apellido_paterno'], 0, 1))
                : mb_strtoupper(mb_substr($p['username'], 0, 2));
            $nombreCompleto = $tienePerfil
                ? htmlspecialchars($p['nombre'] . ' ' . $p['apellido_paterno'] . ($p['apellido_materno'] ? ' ' . $p['apellido_materno'] : ''))
                : htmlspecialchars($p['username']);
          ?>
          <div class="perfil-card">
            <div class="perfil-header">
              <div class="perfil-avatar"><?= $iniciales ?></div>
              <div>
                <div class="perfil-nombre"><?= $nombreCompleto ?></div>
                <div class="perfil-rol"><?= $esDentista ? 'Dentista administrador' : 'Secretario/a' ?></div>
              </div>
            </div>

            <!-- Info -->
            <div class="perfil-info">
              <?php if (!$tienePerfil): ?>
              <div class="perfil-row">
                <span class="badge-usuario badge-sinuser">Perfil sin completar</span>
              </div>
              <?php endif; ?>
              <?php if ($p['correo']): ?>
              <div class="perfil-row">
                <span>Correo: <?= htmlspecialchars($p['correo']) ?>
                  <?= (int)$p['correo_verificado'] ? '<small class="text-success">· verificado</small>' : '<small class="text-danger">· sin verificar</small>' ?></span>
              </div>
              <?php endif; ?>

              <?php if ($p['telefono']): ?>
              <div class="perfil-row">
                <span>Teléfono: <?= htmlspecialchars($p['telefono']) ?></span>
              </div>
              <?php endif; ?>

              <?php if ($p['fecha_contratacion']): ?>
              <div class="perfil-row">
                <span>Desde <?= date('d/m/Y', strtotime($p['fecha_contratacion'])) ?></span>
              </div>
              <?php endif; ?>

              <div class="perfil-row">
                <?php if ($p['username']): ?>
                  <span>
                    Usuario: <?= htmlspecialchars($p['username']) ?>
                    <span class="badge-usuario <?= $p['activo'] ? 'badge-activo' : 'badge-inactivo' ?>">
                      <?= $p['activo'] ? '● Activo' : '● Inactivo' ?>
                    </span>
                  </span>
                <?php else: ?>
                  <span class="badge-usuario badge-sinuser">Sin cuenta de acceso</span>
                <?php endif; ?>
              </div>
            </div>

            <!-- Stats -->
            <?php if ($esDentista): ?>
            <div class="perfil-stats">
              <div class="stat-pill">
                <div class="num"><?= $p['total_pacientes'] ?></div>
                <div class="lbl">Pacientes</div>
              </div>
              <div class="stat-pill">
                <div class="num"><?= $p['total_citas'] ?></div>
                <div class="lbl">Citas</div>
              </div>
            </div>
            <?php endif; ?>

            <!-- Acciones (solo admin) -->
            <?php if ($yo['rol'] === 'admin'): ?>
            <div class="perfil-actions">
              <a href="editar_perfil.php?id=<?= $p['id_usuario'] ?>"
                 class="btn btn-ghost btn-sm u-9">Editar</a>
              <?php if ((int)$p['id_usuario'] !== $miId): ?>
              <a href="perfiles.php?toggle=<?= $p['id_usuario'] ?>"
                 class="btn btn-ghost btn-sm"
                 title="<?= $p['activo'] ? 'Desactivar cuenta' : 'Activar cuenta' ?>"><?= $p['activo'] ? 'Desactivar' : 'Activar' ?></a>
              <button
                class="btn btn-danger btn-sm"
                onclick="confirmarEliminar(<?= $p['id_usuario'] ?>, '<?= htmlspecialchars($tienePerfil ? $p['nombre'].' '.$p['apellido_paterno'] : $p['username'], ENT_QUOTES) ?>')"
                title="Eliminar perfil">Eliminar</button>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  </main>

  <!-- Modal confirmación -->
  <div class="modal-overlay" id="modal-eliminar">
    <div class="modal-box">
      <h3>¿Eliminar perfil?</h3>
      <p id="modal-nombre-perfil"></p>
      <div class="modal-actions">
        <a id="btn-confirmar-eliminar" href="#" class="btn btn-danger">Sí, eliminar</a>
        <button onclick="cerrarModal()" class="btn btn-ghost">Cancelar</button>
      </div>
    </div>
  </div>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior:'smooth', block:'center' });

    function confirmarEliminar(id, nombre) {
      document.getElementById('modal-nombre-perfil').textContent =
        'Esta acción no se puede deshacer y también elimina su cuenta de acceso. ¿Deseas eliminar el perfil de "' + nombre + '"?';
      document.getElementById('btn-confirmar-eliminar').href = 'perfiles.php?eliminar=' + id;
      document.getElementById('modal-eliminar').classList.add('visible');
    }
    function cerrarModal() {
      document.getElementById('modal-eliminar').classList.remove('visible');
    }
    document.getElementById('modal-eliminar').addEventListener('click', function(e) {
      if (e.target === this) cerrarModal();
    });
  </script>
</body>
</html>
