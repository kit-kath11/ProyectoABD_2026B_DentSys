<?php

if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/config/conexion.php';
require_once __DIR__ . '/config/acciones_helper.php';

if (!empty($_SESSION['id_usuario'])) {
    $pdo = conectarDB();
    registrarAccion($pdo, 'Sesión', 'Logout', 'Cierre de sesión: ' . ($_SESSION['username'] ?? 'desconocido'));
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']
    );
}

session_destroy();

header('Location: login.php?msg=logout');
exit;
