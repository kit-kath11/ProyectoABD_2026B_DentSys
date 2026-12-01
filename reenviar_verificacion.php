<?php

require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/correo_helper.php';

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
            "SELECT p.id_usuario FROM perfiles p
               JOIN usuarios u ON u.id_usuario = p.id_usuario
              WHERE LOWER(p.correo) = LOWER(:c) AND p.correo_verificado = 0 AND u.activo = 1
              LIMIT 1"
        );
        $s->execute([':c' => $correo]);
        $id = $s->fetchColumn();

        if ($id && !enviadoRecientemente($pdo, (int)$id, 'verificar')) {
            enviarVerificacionCorreo($pdo, (int)$id);
        }
        $enviado = true;
    }
}

authPaginaInicio('Reenviar verificación');
?>
<?php if ($enviado): ?>
  <div class="alert alert-success u-3">
    <div>Si el correo está registrado y pendiente de verificar, te enviamos un enlace nuevo. Revisa también tu carpeta de spam.</div>
  </div>
  <a href="login.php" class="btn btn-primary btn-login">Volver a iniciar sesión</a>
<?php else: ?>
  <?php if ($error): ?>
    <div class="alert alert-danger u-3"><div><?= htmlspecialchars($error) ?></div></div>
  <?php endif; ?>
  <form method="POST" action="reenviar_verificacion.php" novalidate>
    <div class="form-group">
      <label for="correo">Correo electrónico</label>
      <div class="input-icon-wrap">
        <input type="email" id="correo" name="correo" maxlength="150" placeholder="ejemplo@correo.com"
               value="<?= htmlspecialchars($correo) ?>" required autofocus />
      </div>
    </div>
    <button type="submit" class="btn btn-primary btn-login">Enviar enlace de verificación</button>
  </form>
  <p class="login-links"><a href="login.php">← Volver a iniciar sesión</a></p>
<?php endif; ?>
<?php authPaginaFin();
