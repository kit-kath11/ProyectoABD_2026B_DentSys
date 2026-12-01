<?php

require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/acciones_helper.php';
require_once __DIR__ . '/config/correo_helper.php';

if (session_status() === PHP_SESSION_NONE) session_start();

if (!empty($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit;
}

$error    = null;
$username = '';
$noVerificado = false;

$avisos = [
    'restablecida' => 'Tu contraseña se actualizó. Ya puedes iniciar sesión.',
    'logout'       => 'Cerraste sesión correctamente.',
];
$aviso = $avisos[$_GET['msg'] ?? ''] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Por favor ingresa usuario y contraseña.';
    } else {
        try {
            $pdo  = conectarDB();
            asegurarEsquemaCorreo($pdo);
            $stmt = $pdo->prepare(
                "SELECT u.id_usuario, u.username, u.password, u.rol, u.activo,
                        CONCAT(p.nombre, ' ', p.apellido_paterno) AS nombre_perfil,
                        p.correo, p.correo_verificado
                 FROM usuarios u
                 LEFT JOIN perfiles p ON p.id_usuario = u.id_usuario
                 WHERE u.username = :usr
                 LIMIT 1"
            );
            $stmt->execute([':usr' => $username]);
            $user = $stmt->fetch();

            if (!$user) {
                $error = 'Usuario o contraseña incorrectos.';
            } elseif (!$user['activo']) {
                $error = 'Tu cuenta está desactivada. Contacta al administrador.';
            } elseif (!password_verify($password, $user['password'])) {
                $error = 'Usuario o contraseña incorrectos.';
            } elseif (!empty($user['correo']) && !(int)$user['correo_verificado']) {
                $error = 'Debes verificar tu correo antes de iniciar sesión. Revisa tu bandeja de entrada (y spam).';
                $noVerificado = true;
            } else {
                session_regenerate_id(true);

                $_SESSION['id_usuario'] = (int)$user['id_usuario'];
                $_SESSION['username']   = $user['username'];
                $_SESSION['rol']        = $user['rol'];
                $_SESSION['nombre']     = $user['nombre_perfil'] ?: $user['username'];

                registrarAccion($pdo, 'Sesión', 'Login', 'Inicio de sesión: ' . $user['username']);
                header('Location: index.php');
                exit;
            }
        } catch (PDOException $e) {
            $error = 'Error de conexión. Intenta más tarde.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Iniciar sesión · DentSys</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body class="pg-login">
  <div class="login-wrapper">
    <div class="login-card">

      <div class="login-logo">
        <h1>DentSys</h1>
        <p>Sistema de Gestión · Consultorio Dental</p>
      </div>

      <?php if ($aviso && !$error): ?>
        <div class="alert alert-success u-3">
          <div><?= htmlspecialchars($aviso) ?></div>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-danger u-3">
          <div><?= htmlspecialchars($error) ?></div>
          <?php if ($noVerificado): ?>
            <div><a href="reenviar_verificacion.php">Reenviar correo de verificación</a></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" novalidate>

        <div class="form-group">
          <label for="username">Usuario</label>
          <div class="input-icon-wrap">
            <input
              type="text"
              id="username"
              name="username"
              placeholder="Ingresa tu usuario"
              value="<?= htmlspecialchars($username) ?>"
              autocomplete="username"
              required
              autofocus
            />
          </div>
        </div>

        <div class="form-group">
          <label for="password">Contraseña</label>
          <div class="input-icon-wrap">
            <input
              type="password"
              id="password"
              name="password"
              placeholder="••••••••"
              autocomplete="current-password"
              required
            />
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-login">
          Iniciar Sesión →
        </button>

      </form>

      <p class="login-links"><a href="recuperar_contrasena.php">¿Olvidaste tu contraseña?</a></p>

    </div>
  </div>
</body>
</html>
