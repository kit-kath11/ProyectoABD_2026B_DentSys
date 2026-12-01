<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
require_once __DIR__ . '/../config/correo_helper.php';
requireAdmin();

$pdo = conectarDB();
asegurarEsquemaCorreo($pdo);

$id = $_GET['id'] ?? null;
if (!$id || !ctype_digit((string)$id)) {
    header('Location: perfiles.php'); exit;
}

$stmt = $pdo->prepare(
    "SELECT u.id_usuario, u.username, u.rol, u.activo AS usuario_activo,
            p.nombre, p.apellido_paterno, p.apellido_materno,
            p.telefono, p.correo, p.correo_verificado, p.fecha_contratacion
     FROM usuarios u
     LEFT JOIN perfiles p ON p.id_usuario = u.id_usuario
     WHERE u.id_usuario = :id"
);
$stmt->execute([':id' => $id]);
$dentista = $stmt->fetch();
if (!$dentista) {
    header('Location: perfiles.php'); exit;
}

$mensaje = null;
$tipo    = null;
$datos   = $dentista;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'nombre'             => trim($_POST['nombre']             ?? ''),
        'apellido_paterno'   => trim($_POST['apellido_paterno']   ?? ''),
        'apellido_materno'   => trim($_POST['apellido_materno']   ?? ''),
        'telefono'           => trim($_POST['telefono']           ?? ''),
        'correo'             => trim($_POST['correo']             ?? ''),
        'fecha_contratacion' => trim($_POST['fecha_contratacion'] ?? ''),
    ];

    // Datos de cuenta
    $nuevoUsername = trim($_POST['username'] ?? '');
    $nuevoPass     = $_POST['new_password']  ?? '';
    $nuevoPass2    = $_POST['new_password2'] ?? '';
    $cambiarCuenta = !empty($nuevoUsername);

    $errores = [];

    if (empty($datos['nombre']))           $errores[] = 'El nombre es obligatorio.';
    if (empty($datos['apellido_paterno'])) $errores[] = 'El apellido paterno es obligatorio.';
    if ($datos['correo'] === '')
        $errores[] = 'El correo electrónico es obligatorio: se usa para verificar la cuenta y recuperar la contraseña.';
    elseif (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL))
        $errores[] = 'El correo no tiene un formato válido.';
    elseif (correoEnUso($pdo, $datos['correo'], (int)$id))
        $errores[] = 'Ese correo ya está registrado en otro perfil.';
    if (!empty($datos['telefono']) && strlen(preg_replace('/\D/', '', $datos['telefono'])) < 10)
        $errores[] = 'El teléfono debe tener al menos 10 dígitos.';

    if ($cambiarCuenta) {
        if (strlen($nuevoUsername) < 3)
            $errores[] = 'El usuario debe tener al menos 3 caracteres.';
        if (!preg_match('/^\w+$/', $nuevoUsername))
            $errores[] = 'El usuario solo puede tener letras, números y guión bajo.';

        $chkU = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE username = :u AND id_usuario != :d");
        $chkU->execute([':u' => $nuevoUsername, ':d' => $id]);
        if ($chkU->fetchColumn() > 0)
            $errores[] = 'Ese nombre de usuario ya está en uso por otro perfil.';

        if (!empty($nuevoPass)) {
            if (strlen($nuevoPass) < 6)
                $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
            if ($nuevoPass !== $nuevoPass2)
                $errores[] = 'Las contraseñas no coinciden.';
        }
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
        $datos['username']      = $nuevoUsername;
        $datos['id_usuario']    = $dentista['id_usuario'];
        $datos['usuario_activo']= $dentista['usuario_activo'];
    } else {
        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                "INSERT INTO perfiles
                    (id_usuario, nombre, apellido_paterno, apellido_materno,
                     telefono, correo, fecha_contratacion)
                 VALUES (:id, :nombre, :ap, :am, :telefono, :correo, :fecha)
                 ON DUPLICATE KEY UPDATE
                    nombre = VALUES(nombre), apellido_paterno = VALUES(apellido_paterno),
                    apellido_materno = VALUES(apellido_materno), telefono = VALUES(telefono),
                    correo = VALUES(correo), fecha_contratacion = VALUES(fecha_contratacion)"
            )->execute([
                ':nombre'   => $datos['nombre'],
                ':ap'       => $datos['apellido_paterno'],
                ':am'       => $datos['apellido_materno']   ?: null,
                ':telefono' => $datos['telefono']           ?: null,
                ':correo'   => $datos['correo'],
                ':fecha'    => $datos['fecha_contratacion'] ?: null,
                ':id'       => $id,
            ]);

            $correoCambio = strtolower($datos['correo']) !== strtolower((string)($dentista['correo'] ?? ''));
            if ($correoCambio) {
                $pdo->prepare("UPDATE perfiles SET correo_verificado = 0 WHERE id_usuario = :id")
                    ->execute([':id' => $id]);
            }

            if ($cambiarCuenta) {
                if (!empty($nuevoPass)) {
                    $hash = password_hash($nuevoPass, PASSWORD_BCRYPT, ['cost' => 12]);
                    $pdo->prepare(
                        "UPDATE usuarios SET username = :u, password = :p WHERE id_usuario = :id"
                    )->execute([':u' => $nuevoUsername, ':p' => $hash, ':id' => $id]);
                } else {
                    $pdo->prepare(
                        "UPDATE usuarios SET username = :u WHERE id_usuario = :id"
                    )->execute([':u' => $nuevoUsername, ':id' => $id]);
                }
            }

            $pdo->commit();

            if ((int)$id === (int)$_SESSION['id_usuario']) {
                $_SESSION['nombre'] = trim($datos['nombre'] . ' ' . $datos['apellido_paterno']);
                if ($cambiarCuenta) $_SESSION['username'] = $nuevoUsername;
            }
            registrarAccion($pdo, 'Perfiles', 'Editar', 'Perfil #' . $id . ': ' . $datos['nombre'] . ' ' . $datos['apellido_paterno'] . ' (rol: ' . $dentista['rol'] . ')');
            if ($correoCambio) {
                $enviado = enviarVerificacionCorreo($pdo, (int)$id);
                header('Location: perfiles.php?msg=' . ($enviado ? 'actualizado_verificar' : 'actualizado_sin_envio'));
            } else {
                header('Location: perfiles.php?msg=actualizado');
            }
            exit;

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $datos): string {
    return htmlspecialchars($datos[$key] ?? '');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Editar perfil · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-perfiles-editar-perfil">
  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">
    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="perfiles.php">Perfiles</a><span>/</span>
      <span>Editar</span>
    </div>

    <div class="page-header">
      <h1>Editar perfil</h1>
      <p>Modifica los datos personales y la cuenta de acceso</p>
    </div>

    <div class="patient-id-badge">
      <?= $dentista['rol'] === 'admin' ? 'Dentista administrador' : 'Secretario/a' ?> #<?= $id ?> -
      <?= htmlspecialchars(trim(($dentista['nombre'] ?? '') . ' ' . ($dentista['apellido_paterno'] ?? '')) ?: $dentista['username']) ?>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form id="form-dentista" method="POST" action="editar_perfil.php?id=<?= $id ?>" novalidate>
        <div class="form-grid">

          <!-- DATOS PERSONALES -->
          <p class="form-section-title">Datos personales</p>

          <div class="form-group">
            <label for="nombre">Nombre(s) <span class="required">*</span></label>
            <input type="text" id="nombre" name="nombre" maxlength="100"
                   required value="<?= val('nombre', $datos) ?>" />
          </div>

          <div class="form-group">
            <label for="apellido_paterno">Apellido Paterno <span class="required">*</span></label>
            <input type="text" id="apellido_paterno" name="apellido_paterno" maxlength="100"
                   required value="<?= val('apellido_paterno', $datos) ?>" />
          </div>

          <div class="form-group">
            <label for="apellido_materno">Apellido Materno</label>
            <input type="text" id="apellido_materno" name="apellido_materno" maxlength="100"
                   value="<?= val('apellido_materno', $datos) ?>" />
          </div>

          <div class="form-group">
            <label for="fecha_contratacion">Fecha de Ingreso</label>
            <input type="date" id="fecha_contratacion" name="fecha_contratacion"
                   max="<?= date('Y-m-d') ?>" value="<?= val('fecha_contratacion', $datos) ?>" />
          </div>

          <!-- CONTACTO -->
          <p class="form-section-title">Contacto</p>

          <div class="form-group">
            <label for="telefono">Teléfono</label>
            <div class="input-icon-wrap">
              <input type="tel" id="telefono" name="telefono" maxlength="10"
                     placeholder="5551234567" value="<?= val('telefono', $datos) ?>" />
            </div>
            <span class="field-hint">Solo números, mínimo 10 dígitos.</span>
          </div>

          <div class="form-group">
            <label for="correo">Correo Electrónico <span class="required">*</span></label>
            <div class="input-icon-wrap">
              <input type="email" id="correo" name="correo" maxlength="150" required
                     placeholder="ejemplo@correo.com" value="<?= val('correo', $datos) ?>" />
            </div>
            <span class="field-hint">
              <?php if (!empty($dentista['correo']) && !(int)($dentista['correo_verificado'] ?? 0)): ?>
                Este correo aún no está verificado.
              <?php elseif (!empty($dentista['correo'])): ?>
                Correo verificado.
              <?php endif; ?>
              Si lo cambias, se enviará un nuevo enlace de verificación y la cuenta deberá confirmarlo para volver a iniciar sesión.
            </span>
          </div>

          <!-- CUENTA DE ACCESO -->
          <p class="form-section-title">Cuenta de acceso al sistema</p>

          <?php if ($dentista['id_usuario']): ?>
            <!-- Tiene cuenta -->
            <div class="form-group u-6">
              <span class="u-7">
                Estado actual:
                <span class="badge-cuenta <?= $dentista['usuario_activo'] ? 'badge-activo' : 'badge-inactivo' ?>">
                  <?= $dentista['usuario_activo'] ? '● Activo' : '● Inactivo' ?>
                </span>
              </span>
            </div>
          <?php else: ?>
            <div class="form-group u-6">
              <span class="u-5">
                Este perfil no tiene cuenta de acceso. Si rellenas los campos de abajo, se creará una cuenta nueva.
              </span>
            </div>
          <?php endif; ?>

          <div class="form-group">
            <label for="username">
              Usuario
              <?php if (!$dentista['id_usuario']): ?><span class="required">*</span><?php endif; ?>
            </label>
            <div class="input-icon-wrap">
              <input type="text" id="username" name="username" maxlength="60"
                     placeholder="Ej: maria.gonzalez"
                     value="<?= val('username', $datos) ?>"
                     autocomplete="off" />
            </div>
            <span class="field-hint">Letras, números y guión bajo (_). Mínimo 3 caracteres.</span>
          </div>

          <div class="form-group"></div>

          <div class="form-group">
            <label for="new_password">
              <?= $dentista['id_usuario'] ? 'Nueva contraseña' : 'Contraseña' ?>
              <?php if (!$dentista['id_usuario']): ?><span class="required">*</span><?php endif; ?>
            </label>
            <div class="password-wrap">
              <input type="password" id="new_password" name="new_password"
                     placeholder="<?= $dentista['id_usuario'] ? 'Dejar en blanco para no cambiar' : '••••••••' ?>"
                     autocomplete="new-password" />
              <span class="toggle-pass" onclick="togglePass('new_password', this)">Ver</span>
            </div>
            <span class="field-hint">Mínimo 6 caracteres.<?= $dentista['id_usuario'] ? ' Dejar vacío para mantener la contraseña actual.' : '' ?></span>
          </div>

          <div class="form-group">
            <label for="new_password2">
              Confirmar contraseña
              <?php if (!$dentista['id_usuario']): ?><span class="required">*</span><?php endif; ?>
            </label>
            <div class="password-wrap">
              <input type="password" id="new_password2" name="new_password2"
                     placeholder="••••••••" autocomplete="new-password" />
              <span class="toggle-pass" onclick="togglePass('new_password2', this)">Ver</span>
            </div>
          </div>

        </div><!-- /form-grid -->

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Cambios
          </button>
          <a href="perfiles.php" class="btn btn-ghost">← Volver</a>
        </div>
      </form>
    </div>
  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior: 'smooth', block: 'center' });

    document.getElementById('telefono').addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '');
    });

    function togglePass(fieldId, btn) {
      const input = document.getElementById(fieldId);
      const isText = input.type === 'text';
      input.type = isText ? 'password' : 'text';
      btn.textContent = isText ? 'Ver' : 'Ocultar';
    }

    document.getElementById('form-dentista').addEventListener('submit', function (e) {
      const nombre   = document.getElementById('nombre').value.trim();
      const apPat    = document.getElementById('apellido_paterno').value.trim();
      const correo   = document.getElementById('correo').value.trim();
      const tel      = document.getElementById('telefono').value.trim();
      const user     = document.getElementById('username').value.trim();
      const pass     = document.getElementById('new_password').value;
      const pass2    = document.getElementById('new_password2').value;
      const tieneCuenta = <?= $dentista['id_usuario'] ? 'true' : 'false' ?>;

      if (!nombre || !apPat) {
        e.preventDefault(); alert('El nombre y apellido paterno son obligatorios.'); return;
      }
      if (!correo || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
        e.preventDefault(); alert('Ingresa un correo electrónico válido (es obligatorio).'); return;
      }
      if (tel && tel.replace(/\D/g, '').length < 10) {
        e.preventDefault(); alert('El teléfono debe tener al menos 10 dígitos.'); return;
      }
      if (user) {
        if (user.length < 3 || !/^\w+$/.test(user)) {
          e.preventDefault(); alert('El usuario debe tener al menos 3 caracteres (letras, números, guión bajo).'); return;
        }
        if (!tieneCuenta && !pass) {
          e.preventDefault(); alert('Debes establecer una contraseña para la nueva cuenta.'); return;
        }
      }
      if (pass) {
        if (pass.length < 6) {
          e.preventDefault(); alert('La contraseña debe tener al menos 6 caracteres.'); return;
        }
        if (pass !== pass2) {
          e.preventDefault(); alert('Las contraseñas no coinciden.'); return;
        }
      }

      const btn = document.getElementById('btn-guardar');
      btn.disabled = true;
      btn.textContent = 'Guardando…';
    });
  </script>
</body>
</html>
