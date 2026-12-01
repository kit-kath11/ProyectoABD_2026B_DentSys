<?php

require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/acciones_helper.php';
require_once __DIR__ . '/../config/correo_helper.php';
requireAdmin();

$pdo     = conectarDB();
asegurarEsquemaCorreo($pdo);
$mensaje = null;
$tipo    = null;
$datos   = [];
$uDatos  = ['username' => '', 'rol' => 'secretario'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $datos = [
        'nombre'             => trim($_POST['nombre']             ?? ''),
        'apellido_paterno'   => trim($_POST['apellido_paterno']   ?? ''),
        'apellido_materno'   => trim($_POST['apellido_materno']   ?? ''),
        'telefono'           => trim($_POST['telefono']           ?? ''),
        'correo'             => trim($_POST['correo']             ?? ''),
        'fecha_contratacion' => trim($_POST['fecha_contratacion'] ?? ''),
    ];
    $uDatos = [
        'username'  => trim($_POST['username']  ?? ''),
        'rol'       => trim($_POST['rol']       ?? ''),
        'password'  => $_POST['password']       ?? '',
        'password2' => $_POST['password2']      ?? '',
    ];

    $errores = [];

    if (empty($datos['nombre']))           $errores[] = 'El nombre es obligatorio.';
    if (empty($datos['apellido_paterno'])) $errores[] = 'El apellido paterno es obligatorio.';
    if ($datos['correo'] === '')
        $errores[] = 'El correo electrónico es obligatorio: se usa para verificar la cuenta y recuperar la contraseña.';
    elseif (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL))
        $errores[] = 'El correo no tiene un formato válido.';
    if (!empty($datos['telefono']) && strlen(preg_replace('/\D/', '', $datos['telefono'])) < 10)
        $errores[] = 'El teléfono debe tener al menos 10 dígitos.';

    if (!in_array($uDatos['rol'], ['admin', 'secretario'], true))
        $errores[] = 'Selecciona un rol válido.';
    if (strlen($uDatos['username']) < 3)
        $errores[] = 'El usuario debe tener al menos 3 caracteres.';
    if (!preg_match('/^\w+$/', $uDatos['username']))
        $errores[] = 'El usuario solo puede tener letras, números y guión bajo.';
    if (strlen($uDatos['password']) < 6)
        $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
    if ($uDatos['password'] !== $uDatos['password2'])
        $errores[] = 'Las contraseñas no coinciden.';

    if (empty($errores)) {
        $chk = $pdo->prepare(
            "SELECT COUNT(*) FROM perfiles
             WHERE nombre = :n AND apellido_paterno = :ap
               AND COALESCE(apellido_materno,'') = COALESCE(:am,'')"
        );
        $chk->execute([':n' => $datos['nombre'], ':ap' => $datos['apellido_paterno'], ':am' => $datos['apellido_materno'] ?: null]);
        if ($chk->fetchColumn() > 0) $errores[] = 'Ya existe un perfil con ese nombre completo.';
    }

    if (empty($errores)) {
        $chk2 = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE username = :u");
        $chk2->execute([':u' => $uDatos['username']]);
        if ($chk2->fetchColumn() > 0) $errores[] = 'Ese nombre de usuario ya existe.';
    }

    if (empty($errores) && correoEnUso($pdo, $datos['correo'])) {
        $errores[] = 'Ese correo ya está registrado en otro perfil.';
    }

    if (!empty($errores)) {
        $mensaje = implode(' ', $errores);
        $tipo    = 'danger';
    } else {
        try {
            $pdo->beginTransaction();

            $hash = password_hash($uDatos['password'], PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare(
                "INSERT INTO usuarios (username, password, rol, activo)
                 VALUES (:u, :p, :r, 1)"
            )->execute([
                ':u' => $uDatos['username'],
                ':p' => $hash,
                ':r' => $uDatos['rol'],
            ]);
            $nuevoIdUsuario = (int)$pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO perfiles
                    (id_usuario, nombre, apellido_paterno, apellido_materno,
                     telefono, correo, fecha_contratacion, correo_verificado)
                 VALUES (:id, :n, :ap, :am, :tel, :correo, :fecha, 0)"
            )->execute([
                ':id'    => $nuevoIdUsuario,
                ':n'     => $datos['nombre'],
                ':ap'    => $datos['apellido_paterno'],
                ':am'    => $datos['apellido_materno']   ?: null,
                ':tel'   => $datos['telefono']           ?: null,
                ':correo'=> $datos['correo'],
                ':fecha' => $datos['fecha_contratacion'] ?: null,
            ]);

            $pdo->commit();
            registrarAccion($pdo, 'Perfiles', 'Crear', 'Perfil #' . $nuevoIdUsuario . ': ' . $datos['nombre'] . ' ' . $datos['apellido_paterno'] . ' (usuario: ' . $uDatos['username'] . ', rol: ' . $uDatos['rol'] . ')');
            $enviado = enviarVerificacionCorreo($pdo, $nuevoIdUsuario);
            header('Location: perfiles.php?msg=' . ($enviado ? 'agregado_verificar' : 'agregado_sin_envio'));
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $mensaje = 'Error al guardar: ' . htmlspecialchars($e->getMessage());
            $tipo    = 'danger';
        }
    }
}

function val(string $key, array $arr): string {
    return htmlspecialchars($arr[$key] ?? '');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Nuevo perfil · DentSys</title>
  <link rel="stylesheet" href="../assets/css/style.css" />
</head>
<body class="pg-perfiles-agregar-perfil">
  <?php include __DIR__ . '/../partials/navbar.php'; ?>

  <main class="page-wrapper animate-in">

    <div class="breadcrumb">
      <a href="../index.php">Inicio</a><span>/</span>
      <a href="perfiles.php">Perfiles</a><span>/</span>
      <span>Nuevo perfil</span>
    </div>

    <div class="page-header">
      <h1>Nuevo perfil</h1>
      <p>Registra los datos del perfil y crea su cuenta de acceso al sistema (dentista administrador o secretario)</p>
    </div>

    <?php if ($mensaje): ?>
      <div class="alert alert-<?= $tipo ?>" id="alerta-resultado">
        <div><?= $mensaje ?></div>
      </div>
    <?php endif; ?>

    <div class="card">
      <form id="form-perfil" method="POST" action="agregar_perfil.php" novalidate>
        <div class="form-grid">

          <!-- DATOS PERSONALES -->
          <p class="form-section-title">Datos personales</p>

          <div class="form-group">
            <label for="nombre">Nombre(s) <span class="required">*</span></label>
            <input type="text" id="nombre" name="nombre" maxlength="100"
                   placeholder="Ej: María Elena"
                   required value="<?= val('nombre', $datos) ?>" />
          </div>

          <div class="form-group">
            <label for="apellido_paterno">Apellido Paterno <span class="required">*</span></label>
            <input type="text" id="apellido_paterno" name="apellido_paterno" maxlength="100"
                   placeholder="Ej: González"
                   required value="<?= val('apellido_paterno', $datos) ?>" />
          </div>

          <div class="form-group">
            <label for="apellido_materno">Apellido Materno</label>
            <input type="text" id="apellido_materno" name="apellido_materno" maxlength="100"
                   placeholder="Ej: Ramírez"
                   value="<?= val('apellido_materno', $datos) ?>" />
          </div>

          <div class="form-group">
            <label for="fecha_contratacion">Fecha de Ingreso</label>
            <input type="date" id="fecha_contratacion" name="fecha_contratacion"
                   max="<?= date('Y-m-d') ?>"
                   value="<?= val('fecha_contratacion', $datos) ?>" />
          </div>

          <!-- CONTACTO -->
          <p class="form-section-title">Contacto</p>

          <div class="form-group">
            <label for="telefono">Teléfono</label>
            <div class="input-icon-wrap">
              <input type="tel" id="telefono" name="telefono" maxlength="10"
                     placeholder="5551234567"
                     value="<?= val('telefono', $datos) ?>" />
            </div>
            <span class="field-hint">Solo números, mínimo 10 dígitos.</span>
          </div>

          <div class="form-group">
            <label for="correo">Correo Electrónico <span class="required">*</span></label>
            <div class="input-icon-wrap">
              <input type="email" id="correo" name="correo" maxlength="150"
                     placeholder="ejemplo@correo.com" required
                     value="<?= val('correo', $datos) ?>" />
            </div>
            <span class="field-hint">Se enviará un enlace de verificación. La cuenta podrá iniciar sesión solo después de confirmarlo, y este correo se usa para recuperar la contraseña.</span>
          </div>

          <!-- CUENTA DE ACCESO -->
          <p class="form-section-title">Cuenta de acceso al sistema</p>

          <div class="form-group">
            <label for="username">Usuario <span class="required">*</span></label>
            <div class="input-icon-wrap">
              <input type="text" id="username" name="username" maxlength="60"
                     placeholder="Ej: maria.gonzalez"
                     value="<?= val('username', $uDatos) ?>"
                     required autocomplete="off" />
            </div>
            <span class="field-hint">Solo letras, números y guión bajo (_). Mínimo 3 caracteres.</span>
          </div>

          <div class="form-group">
            <label for="rol">Rol <span class="required">*</span></label>
            <select id="rol" name="rol" required>
              <option value="secretario" <?= ($uDatos['rol'] ?? '') === 'secretario' ? 'selected' : '' ?>>Secretario</option>
              <option value="admin" <?= ($uDatos['rol'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrador (dentista)</option>
            </select>
          </div>

          <div class="form-group">
            <label for="password">Contraseña <span class="required">*</span></label>
            <div class="password-wrap">
              <input type="password" id="password" name="password"
                     placeholder="••••••••" minlength="6" required autocomplete="new-password" />
              <span class="toggle-pass" onclick="togglePass('password', this)">Ver</span>
            </div>
            <span class="field-hint">Mínimo 6 caracteres.</span>
          </div>

          <div class="form-group">
            <label for="password2">Confirmar Contraseña <span class="required">*</span></label>
            <div class="password-wrap">
              <input type="password" id="password2" name="password2"
                     placeholder="••••••••" minlength="6" required autocomplete="new-password" />
              <span class="toggle-pass" onclick="togglePass('password2', this)">Ver</span>
            </div>
          </div>

        </div><!-- /form-grid -->

        <div class="form-actions">
          <button type="submit" class="btn btn-primary btn-lg" id="btn-guardar">
            Guardar Perfil
          </button>
          <button type="reset" class="btn btn-ghost" onclick="return confirm('¿Limpiar todos los campos?')">
            Limpiar
          </button>
          <a href="perfiles.php" class="btn btn-ghost u-8">← Cancelar</a>
        </div>

      </form>
    </div>

  </main>

  <script>
    const alerta = document.getElementById('alerta-resultado');
    if (alerta) alerta.scrollIntoView({ behavior:'smooth', block:'center' });

    document.getElementById('telefono').addEventListener('input', function () {
      this.value = this.value.replace(/\D/g, '');
    });

    function togglePass(fieldId, btn) {
      const input = document.getElementById(fieldId);
      const isText = input.type === 'text';
      input.type = isText ? 'password' : 'text';
      btn.textContent = isText ? 'Ver' : 'Ocultar';
    }

    // Validación al enviar
    document.getElementById('form-perfil').addEventListener('submit', function (e) {
      const nombre = document.getElementById('nombre').value.trim();
      const apPat  = document.getElementById('apellido_paterno').value.trim();
      const correo = document.getElementById('correo').value.trim();
      const tel    = document.getElementById('telefono').value.trim();
      const user   = document.getElementById('username').value.trim();
      const pass   = document.getElementById('password').value;
      const pass2  = document.getElementById('password2').value;

      if (!nombre || !apPat) {
        e.preventDefault(); alert('El nombre y apellido paterno son obligatorios.'); return;
      }
      if (!correo || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
        e.preventDefault(); alert('Ingresa un correo electrónico válido (es obligatorio).'); return;
      }
      if (tel && tel.replace(/\D/g,'').length < 10) {
        e.preventDefault(); alert('El teléfono debe tener al menos 10 dígitos.'); return;
      }
      if (user.length < 3 || !/^\w+$/.test(user)) {
        e.preventDefault(); alert('El usuario debe tener al menos 3 caracteres (letras, números, guión bajo).'); return;
      }
      if (pass.length < 6) {
        e.preventDefault(); alert('La contraseña debe tener al menos 6 caracteres.'); return;
      }
      if (pass !== pass2) {
        e.preventDefault(); alert('Las contraseñas no coinciden.'); return;
      }

      const btn = document.getElementById('btn-guardar');
      btn.disabled = true;
      btn.textContent = 'Guardando…';
    });
  </script>
</body>
</html>
