<?php

require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/correo_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

$pdo = conectarDB();
asegurarEsquemaCorreo($pdo);

$enviado = false;
$error   = null;
$correo  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = trim($_POST['correo'] ?? '');

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo válido.';
    } else {
        $s = $pdo->prepare(
            "SELECT p.id_usuario, p.correo_verificado FROM perfiles p
               JOIN usuarios u ON u.id_usuario = p.id_usuario
              WHERE LOWER(p.correo) = LOWER(:c) AND u.activo = 1
              LIMIT 1"
        );
        $s->execute([':c' => $correo]);
        $u = $s->fetch();

        if ($u) {
            $id = (int)$u['id_usuario'];
            if ((int)$u['correo_verificado'] === 1) {
                if (!enviadoRecientemente($pdo, $id, 'recuperar')) {
                    if (enviarRecuperacionContrasena($pdo, $id)) {
                        registrarAccionUsuario($pdo, $id, 'Sesión', 'Recuperar contraseña', 'Solicitud de restablecimiento enviada');
                    }
                }
            } elseif (!enviadoRecientemente($pdo, $id, 'verificar')) {
                enviarVerificacionCorreo($pdo, $id);
            }
        }
        $enviado = true;
    }
}

authPaginaInicio('Recuperar contraseña');
?>
<?php if ($enviado): ?>
  <div class="alert alert-success u-3">
    <div>Si el correo está registrado, te enviamos las instrucciones para crear una nueva contraseña. Revisa también tu carpeta de spam.</div>
  </div>
  <a href="login.php" class="btn btn-primary btn-login">Volver a iniciar sesión</a>
<?php else: ?>
  <?php if ($error): ?>
    <div class="alert alert-danger u-3"><div><?= htmlspecialchars($error) ?></div></div>
  <?php endif; ?>
  <p class="login-ayuda">Ingresa el correo registrado en tu perfil y te enviaremos un enlace para restablecer tu contraseña.</p>
  <form method="POST" action="recuperar_contrasena.php" novalidate>
    <div class="form-group">
      <label for="correo">Correo electrónico</label>
      <div class="input-icon-wrap">
        <input type="email" id="correo" name="correo" maxlength="150" placeholder="ejemplo@correo.com"
               value="<?= htmlspecialchars($correo) ?>" required autofocus />
      </div>
    </div>
    <button type="submit" class="btn btn-primary btn-login">Enviar enlace</button>
  </form>
  <p class="login-links"><a href="login.php">← Volver a iniciar sesión</a></p>
<?php endif; ?>
<?php authPaginaFin();
