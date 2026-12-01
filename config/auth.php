<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireLogin(): void {
    if (empty($_SESSION['id_usuario'])) {
        header('Location: ' . baseUrl() . '/login.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if ($_SESSION['rol'] !== 'admin') {
        http_response_code(403);
        die('<link rel="stylesheet" href="/medico_dental/assets/css/style.css"><h2 class="acceso-denegado">Acceso denegado. Solo el dentista (administrador) puede acceder a esta sección.</h2>');
    }
}

function requireNoSecretario(): void {
    requireLogin();
    if ($_SESSION['rol'] === 'secretario') {
        http_response_code(403);
        die('<link rel="stylesheet" href="/medico_dental/assets/css/style.css"><h2 class="acceso-denegado">Acceso denegado. No tienes permisos para acceder a esta sección.</h2>');
    }
}

function requireSecretario(): void {
    requireLogin();
    if ($_SESSION['rol'] !== 'secretario') {
        http_response_code(403);
        die('<link rel="stylesheet" href="/medico_dental/assets/css/style.css"><h2 class="acceso-denegado">Acceso denegado. Esta sección es exclusiva para secretarios.</h2>');
    }
}

function puedeEditarPaciente(int $idResponsable = 0): bool {
    return !empty($_SESSION['id_usuario']);
}

function listarDentistas(PDO $pdo): array {
    return $pdo->query(
        "SELECT p.id_usuario AS id_dentista, p.nombre, p.apellido_paterno, p.apellido_materno,
                CONCAT(p.nombre, ' ', p.apellido_paterno) AS nombre_completo
           FROM perfiles p
           JOIN usuarios u ON u.id_usuario = p.id_usuario
          WHERE u.rol = 'admin' AND u.activo = 1
          ORDER BY p.nombre, p.apellido_paterno"
    )->fetchAll();
}

function esDentistaValido(PDO $pdo, int $idUsuario): bool {
    $s = $pdo->prepare(
        "SELECT COUNT(*) FROM perfiles p
           JOIN usuarios u ON u.id_usuario = p.id_usuario
          WHERE p.id_usuario = :id AND u.rol = 'admin'"
    );
    $s->execute([':id' => $idUsuario]);
    return (bool)$s->fetchColumn();
}

function dentistaPorDefecto(PDO $pdo): ?int {
    if (($_SESSION['rol'] ?? '') === 'admin' && esDentistaValido($pdo, (int)$_SESSION['id_usuario'])) {
        return (int)$_SESSION['id_usuario'];
    }
    $lista = listarDentistas($pdo);
    return $lista ? (int)$lista[0]['id_dentista'] : null;
}

function esDentistaSesion(): bool {
    return ($_SESSION['rol'] ?? '') === 'admin';
}

function idDentistaSesion(): int {
    return (int)($_SESSION['id_usuario'] ?? 0);
}

function puedeVerPaciente(PDO $pdo, int $idPaciente): bool {
    if (!esDentistaSesion()) return true;
    $s = $pdo->prepare("SELECT id_dentista FROM pacientes WHERE id_paciente = :id");
    $s->execute([':id' => $idPaciente]);
    $resp = $s->fetchColumn();
    if ($resp === false) return true;
    return (int)$resp === idDentistaSesion();
}

function requirePacientePropio(PDO $pdo, int $idPaciente, string $redirigir): void {
    if (!puedeVerPaciente($pdo, $idPaciente)) {
        header('Location: ' . $redirigir);
        exit;
    }
}

function puedeVerCita(PDO $pdo, int $idCita): bool {
    if (!esDentistaSesion()) return true;
    $s = $pdo->prepare(
        "SELECT p.id_dentista FROM citas c
           JOIN pacientes p ON p.id_paciente = c.id_paciente
          WHERE c.id_cita = :id"
    );
    $s->execute([':id' => $idCita]);
    $resp = $s->fetchColumn();
    if ($resp === false) return true;
    return (int)$resp === idDentistaSesion();
}

function filtroPacientesDentista(string $alias = 'p'): string {
    return esDentistaSesion() ? " AND {$alias}.id_dentista = " . idDentistaSesion() . " " : '';
}

function baseUrl(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $root = rtrim(str_replace('\\', '/', realpath(__DIR__ . '/..')), '/');
    $docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $subdir  = str_replace($docRoot, '', $root);
    return $scheme . '://' . $host . $subdir;
}

function usuarioActual(): array {
    return [
        'id_usuario'  => $_SESSION['id_usuario']  ?? null,
        'username'    => $_SESSION['username']     ?? '',
        'nombre'      => $_SESSION['nombre']       ?? '',
        'rol'         => $_SESSION['rol']          ?? '',
    ];
}
