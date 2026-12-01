<?php

require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/correo_helper.php';

$pdo = conectarDB();
asegurarEsquemaCorreo($pdo);

$token = (string)($_GET['token'] ?? '');
$fila  = obtenerTokenValido($pdo, $token, 'verificar');
$ok    = false;

if ($fila) {
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE perfiles SET correo_verificado = 1 WHERE id_usuario = :id")
            ->execute([':id' => $fila['id_usuario']]);
        consumirTokenCorreo($pdo, (int)$fila['id_token']);
        $pdo->commit();
        registrarAccionUsuario($pdo, (int)$fila['id_usuario'], 'Sesión', 'Verificar correo', 'Correo verificado');
        $ok = true;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[VERIFICAR CORREO] ' . $e->getMessage());
    }
}

authPaginaInicio('Verificación de correo');
?>
<?php if ($ok): ?>
  <div class="alert alert-success u-3"><div>Tu correo fue verificado. Ya puedes iniciar sesión.</div></div>
  <a href="login.php" class="btn btn-primary btn-login">Ir a iniciar sesión →</a>
<?php else: ?>
  <div class="alert alert-danger u-3"><div>El enlace no es válido o ya venció.</div></div>
  <a href="reenviar_verificacion.php" class="btn btn-primary btn-login">Solicitar un enlace nuevo</a>
  <p class="login-links"><a href="login.php">Volver a iniciar sesión</a></p>
<?php endif; ?>
<?php authPaginaFin();
