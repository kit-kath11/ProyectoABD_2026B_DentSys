<?php

require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/correo_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$pdo = conectarDB();
asegurarEsquemaCorreo($pdo);

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$fila  = obtenerTokenValido($pdo, $token, 'recuperar');
$error = null;

if ($fila && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass  = $_POST['password']  ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if (strlen($pass) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } elseif ($pass !== $pass2) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        try {
            $idUsuario = (int)$fila['id_usuario'];
            $pdo->beginTransaction();

            $pdo->prepare("UPDATE usuarios SET password = :p WHERE id_usuario = :id")
                ->execute([':p' => password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]), ':id' => $idUsuario]);

            $pdo->prepare("UPDATE perfiles SET correo_verificado = 1 WHERE id_usuario = :id")
                ->execute([':id' => $idUsuario]);

            consumirTokenCorreo($pdo, (int)$fila['id_token']);
            $pdo->prepare("UPDATE tokens_correo SET usado = 1 WHERE id_usuario = :id AND tipo = 'recuperar'")
                ->execute([':id' => $idUsuario]);

            $pdo->commit();
            registrarAccionUsuario($pdo, $idUsuario, 'Sesión', 'Restablecer contraseña', 'Contraseña restablecida por correo');

            header('Location: login.php?msg=restablecida');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[RESTABLECER] ' . $e->getMessage());
            $error = 'No se pudo guardar la contraseña. Intenta de nuevo.';
        }
    }
}

authPaginaInicio('Nueva contraseña');
?>
<?php if (!$fila): ?>
  <div class="alert alert-danger u-3"><div>El enlace no es válido o ya venció.</div></div>
  <a href="recuperar_contrasena.php" class="btn btn-primary btn-login">Solicitar un enlace nuevo</a>
  <p class="login-links"><a href="login.php">Volver a iniciar sesión</a></p>
<?php else: ?>
  <?php if ($error): ?>
    <div class="alert alert-danger u-3"><div><?= htmlspecialchars($error) ?></div></div>
  <?php endif; ?>
  <form method="POST" action="restablecer_contrasena.php" novalidate>
    <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>" />

    <div class="form-group">
      <label for="password">Nueva contraseña</label>
      <div class="input-icon-wrap">
        <input type="password" id="password" name="password" placeholder="••••••••"
               minlength="6" autocomplete="new-password" required autofocus />
      </div>
      <span class="field-hint">Mínimo 6 caracteres.</span>
    </div>

    <div class="form-group">
      <label for="password2">Confirmar contraseña</label>
      <div class="input-icon-wrap">
        <input type="password" id="password2" name="password2" placeholder="••••••••"
               minlength="6" autocomplete="new-password" required />
      </div>
    </div>

    <button type="submit" class="btn btn-primary btn-login">Guardar contraseña</button>
  </form>
<?php endif; ?>
<?php authPaginaFin();
