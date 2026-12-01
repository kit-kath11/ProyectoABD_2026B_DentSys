<?php

require_once __DIR__ . '/auth.php';

// Configuración
if (is_file(__DIR__ . '/correo.local.php')) {
    require __DIR__ . '/correo.local.php';
}

if (!defined('MAIL_MODO'))       define('MAIL_MODO', 'log');
if (!defined('MAIL_HOST'))       define('MAIL_HOST', 'smtp.gmail.com');
if (!defined('MAIL_PORT'))       define('MAIL_PORT', 587);
if (!defined('MAIL_SECURE'))     define('MAIL_SECURE', 'tls');
if (!defined('MAIL_USER'))       define('MAIL_USER', '');
if (!defined('MAIL_PASS'))       define('MAIL_PASS', '');
if (!defined('MAIL_FROM'))       define('MAIL_FROM', MAIL_USER);
if (!defined('MAIL_FROM_NAME'))  define('MAIL_FROM_NAME', 'DentSys');
if (!defined('MAIL_VERIFICAR_SSL')) define('MAIL_VERIFICAR_SSL', true);
if (!defined('MAIL_BASE_URL'))   define('MAIL_BASE_URL', '');

if (!defined('TOKEN_VERIFICAR_HORAS'))   define('TOKEN_VERIFICAR_HORAS', 48);
if (!defined('TOKEN_RECUPERAR_MINUTOS')) define('TOKEN_RECUPERAR_MINUTOS', 60);
if (!defined('MAIL_ESPERA_SEGUNDOS'))    define('MAIL_ESPERA_SEGUNDOS', 120);

// Esquema

function asegurarEsquemaCorreo(PDO $pdo): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;

    $existe = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perfiles' AND COLUMN_NAME = 'correo_verificado'"
    )->fetchColumn();

    if (!$existe) {
        $pdo->exec("ALTER TABLE perfiles ADD COLUMN correo_verificado TINYINT(1) NOT NULL DEFAULT 0");
        $pdo->exec("UPDATE perfiles SET correo_verificado = 1");
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS tokens_correo (
            id_token   INT(11) NOT NULL AUTO_INCREMENT,
            id_usuario INT(11) NOT NULL,
            tipo       ENUM('verificar','recuperar') NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expira     DATETIME NOT NULL,
            usado      TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_token),
            UNIQUE KEY uq_token_hash (token_hash),
            KEY idx_tokens_usuario (id_usuario, tipo),
            CONSTRAINT fk_tokens_usuarios FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

// Correos de perfiles

function correoEnUso(PDO $pdo, string $correo, int $excluirIdUsuario = 0): bool
{
    $s = $pdo->prepare(
        "SELECT COUNT(*) FROM perfiles WHERE LOWER(correo) = LOWER(:c) AND id_usuario <> :id"
    );
    $s->execute([':c' => $correo, ':id' => $excluirIdUsuario]);
    return (int)$s->fetchColumn() > 0;
}

// Tokens

function crearTokenCorreo(PDO $pdo, int $idUsuario, string $tipo, int $minutos): string
{
    $pdo->prepare(
        "UPDATE tokens_correo SET usado = 1 WHERE id_usuario = :u AND tipo = :t AND usado = 0"
    )->execute([':u' => $idUsuario, ':t' => $tipo]);

    $token = bin2hex(random_bytes(32));

    $pdo->prepare(
        "INSERT INTO tokens_correo (id_usuario, tipo, token_hash, expira)
         VALUES (:u, :t, :h, DATE_ADD(NOW(), INTERVAL " . (int)$minutos . " MINUTE))"
    )->execute([':u' => $idUsuario, ':t' => $tipo, ':h' => hash('sha256', $token)]);

    return $token;
}

function obtenerTokenValido(PDO $pdo, string $token, string $tipo): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;

    $s = $pdo->prepare(
        "SELECT id_token, id_usuario FROM tokens_correo
          WHERE token_hash = :h AND tipo = :t AND usado = 0 AND expira > NOW()
          LIMIT 1"
    );
    $s->execute([':h' => hash('sha256', $token), ':t' => $tipo]);
    $fila = $s->fetch();
    return $fila ?: null;
}

function consumirTokenCorreo(PDO $pdo, int $idToken): void
{
    $pdo->prepare("UPDATE tokens_correo SET usado = 1 WHERE id_token = :id")->execute([':id' => $idToken]);
}

function enviadoRecientemente(PDO $pdo, int $idUsuario, string $tipo): bool
{
    $s = $pdo->prepare(
        "SELECT COUNT(*) FROM tokens_correo
          WHERE id_usuario = :u AND tipo = :t
            AND created_at > DATE_SUB(NOW(), INTERVAL " . (int)MAIL_ESPERA_SEGUNDOS . " SECOND)"
    );
    $s->execute([':u' => $idUsuario, ':t' => $tipo]);
    return (int)$s->fetchColumn() > 0;
}

function urlBaseCorreo(): string
{
    return MAIL_BASE_URL !== '' ? rtrim(MAIL_BASE_URL, '/') : baseUrl();
}

// Envío de correos

function enviarVerificacionCorreo(PDO $pdo, int $idUsuario): bool
{
    $s = $pdo->prepare("SELECT correo, nombre FROM perfiles WHERE id_usuario = :id");
    $s->execute([':id' => $idUsuario]);
    $p = $s->fetch();
    if (!$p || empty($p['correo'])) return false;

    $token = crearTokenCorreo($pdo, $idUsuario, 'verificar', TOKEN_VERIFICAR_HORAS * 60);
    $url   = urlBaseCorreo() . '/verificar_correo.php?token=' . $token;

    $texto = "Hola {$p['nombre']},\n\n"
           . "Para activar tu cuenta en DentSys confirma tu correo con este enlace:\n$url\n\n"
           . "Si no esperabas este mensaje, ignóralo.";

    $html = plantillaCorreo(
        'Confirma tu correo',
        'Hola ' . $p['nombre'] . ', para activar tu cuenta en DentSys confirma tu correo electrónico.',
        'Verificar mi correo',
        $url,
        'Si no esperabas este mensaje, puedes ignorarlo.'
    );

    return enviarCorreo($p['correo'], 'Confirma tu correo · DentSys', $html, $texto);
}

function enviarRecuperacionContrasena(PDO $pdo, int $idUsuario): bool
{
    $s = $pdo->prepare("SELECT correo, nombre FROM perfiles WHERE id_usuario = :id");
    $s->execute([':id' => $idUsuario]);
    $p = $s->fetch();
    if (!$p || empty($p['correo'])) return false;

    $token = crearTokenCorreo($pdo, $idUsuario, 'recuperar', TOKEN_RECUPERAR_MINUTOS);
    $url   = urlBaseCorreo() . '/restablecer_contrasena.php?token=' . $token;

    $texto = "Hola {$p['nombre']},\n\n"
           . "Recibimos una solicitud para restablecer tu contraseña de DentSys. Usa este enlace:\n$url\n\n"
           . "El enlace solo se puede usar una vez. "
           . "Si no fuiste tú, ignora este mensaje: tu contraseña no cambiará.";

    $html = plantillaCorreo(
        'Restablecer contraseña',
        'Hola ' . $p['nombre'] . ', recibimos una solicitud para restablecer tu contraseña de DentSys.',
        'Crear nueva contraseña',
        $url,
        'El enlace solo se puede usar una vez. '
        . 'Si no fuiste tú, ignora este mensaje: tu contraseña no cambiará.'
    );

    return enviarCorreo($p['correo'], 'Restablecer contraseña · DentSys', $html, $texto);
}

function plantillaCorreo(string $titulo, string $parrafo, string $textoBoton, string $url, string $nota): string
{
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:24px;background:#f4f4f7;font-family:Arial,Helvetica,sans-serif;color:#261e26">'
         . '<div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px">'
         . '<h2 style="margin:0 0 4px;color:#5b3a63">DentSys</h2>'
         . '<h3 style="margin:0 0 16px">' . $e($titulo) . '</h3>'
         . '<p style="line-height:1.5">' . $e($parrafo) . '</p>'
         . '<p style="text-align:center;margin:28px 0">'
         . '<a href="' . $e($url) . '" style="background:#5b3a63;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:bold">' . $e($textoBoton) . '</a></p>'
         . '<p style="font-size:13px;color:#666;line-height:1.5">Si el botón no funciona, copia y pega este enlace en tu navegador:<br>'
         . '<span style="word-break:break-all">' . $e($url) . '</span></p>'
         . '<p style="font-size:13px;color:#666;line-height:1.5">' . $e($nota) . '</p>'
         . '</div></body></html>';
}

// Envío SMTP

function enviarCorreo(string $para, string $asunto, string $html, string $texto): bool
{
    $para   = trim(str_replace(["\r", "\n"], '', $para));
    $asunto = trim(str_replace(["\r", "\n"], ' ', $asunto));

    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) return false;

    try {
        if (MAIL_MODO === 'smtp') {
            _smtpEnviar($para, $asunto, $html, $texto);
        } else {
            $linea = '[' . date('Y-m-d H:i:s') . "] Para: $para | Asunto: $asunto\n$texto\n"
                   . str_repeat('-', 70) . "\n";
            file_put_contents(__DIR__ . '/correos_enviados.log', $linea, FILE_APPEND | LOCK_EX);
        }
        return true;
    } catch (Throwable $e) {
        error_log('[CORREO] ' . $e->getMessage());
        return false;
    }
}

function _smtpLeer($fp): array
{
    $resp = '';
    while (($linea = fgets($fp, 515)) !== false) {
        $resp .= $linea;
        if (strlen($linea) < 4 || $linea[3] === ' ') break;
    }
    return [(int)substr($resp, 0, 3), $resp];
}

function _smtpCmd($fp, string $cmd, array $esperados, string $etiqueta = ''): string
{
    if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
    [$codigo, $resp] = _smtpLeer($fp);
    if (!in_array($codigo, $esperados, true)) {
        throw new RuntimeException('SMTP respondió: ' . trim($resp) . ' (' . ($etiqueta !== '' ? $etiqueta : $cmd) . ')');
    }
    return $resp;
}

function _smtpEnviar(string $para, string $asunto, string $html, string $texto): void
{
    $secure  = strtolower(MAIL_SECURE);
    $prefijo = ($secure === 'ssl') ? 'ssl://' : '';
    $desde   = MAIL_FROM !== '' ? MAIL_FROM : MAIL_USER;

    if (!filter_var($desde, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('MAIL_FROM / MAIL_USER no es un correo válido en config/correo.local.php');
    }

    $ctx = stream_context_create(['ssl' => [
        'verify_peer'      => (bool)MAIL_VERIFICAR_SSL,
        'verify_peer_name' => (bool)MAIL_VERIFICAR_SSL,
    ]]);

    $fp = @stream_socket_client($prefijo . MAIL_HOST . ':' . MAIL_PORT, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        throw new RuntimeException("No se pudo conectar al servidor SMTP ($errno): $errstr");
    }
    stream_set_timeout($fp, 15);

    try {
        $miHost = preg_replace('/[^A-Za-z0-9.\-]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';

        _smtpCmd($fp, '', [220], 'saludo');
        _smtpCmd($fp, 'EHLO ' . $miHost, [250]);

        if ($secure === 'tls') {
            _smtpCmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo establecer la conexión cifrada (TLS). Si estás en XAMPP, prueba MAIL_VERIFICAR_SSL = false.');
            }
            _smtpCmd($fp, 'EHLO ' . $miHost, [250]);
        }

        if (MAIL_USER !== '') {
            _smtpCmd($fp, 'AUTH LOGIN', [334]);
            _smtpCmd($fp, base64_encode(MAIL_USER), [334], 'usuario SMTP');
            _smtpCmd($fp, base64_encode(MAIL_PASS), [235], 'contraseña SMTP');
        }

        _smtpCmd($fp, 'MAIL FROM:<' . $desde . '>', [250]);
        _smtpCmd($fp, 'RCPT TO:<' . $para . '>', [250, 251]);
        _smtpCmd($fp, 'DATA', [354]);

        $limite  = 'b_' . bin2hex(random_bytes(8));
        $nombre  = '=?UTF-8?B?' . base64_encode(MAIL_FROM_NAME) . '?=';
        $cuerpo  = 'Date: ' . date('r') . "\r\n"
                 . 'From: ' . $nombre . ' <' . $desde . ">\r\n"
                 . 'To: <' . $para . ">\r\n"
                 . 'Subject: =?UTF-8?B?' . base64_encode($asunto) . "?=\r\n"
                 . 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $miHost . ">\r\n"
                 . "MIME-Version: 1.0\r\n"
                 . 'Content-Type: multipart/alternative; boundary="' . $limite . "\"\r\n\r\n"
                 . '--' . $limite . "\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                 . chunk_split(base64_encode($texto), 76, "\r\n")
                 . '--' . $limite . "\r\n"
                 . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                 . chunk_split(base64_encode($html), 76, "\r\n")
                 . '--' . $limite . "--\r\n";

        $cuerpo = preg_replace('/^\./m', '..', $cuerpo);
        fwrite($fp, $cuerpo . ".\r\n");
        _smtpCmd($fp, '', [250], 'fin de mensaje');

        try { _smtpCmd($fp, 'QUIT', [221]); } catch (Throwable $e) { }
    } finally {
        fclose($fp);
    }
}

// Bitácora

function registrarAccionUsuario(PDO $pdo, int $idUsuario, string $modulo, string $accion, string $detalle = ''): void
{
    try {
        $s = $pdo->prepare("SELECT username, rol FROM usuarios WHERE id_usuario = :id");
        $s->execute([':id' => $idUsuario]);
        $u = $s->fetch();
        if (!$u) return;

        $pdo->prepare(
            "INSERT INTO bitacora (id_usuario, usuario, rol, modulo, accion, descripcion, ip)
             VALUES (:id, :usr, :rol, :mod, :acc, :det, :ip)"
        )->execute([
            ':id'  => $idUsuario,
            ':usr' => $u['username'],
            ':rol' => $u['rol'],
            ':mod' => $modulo,
            ':acc' => $accion,
            ':det' => $detalle,
            ':ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (PDOException $e) {
        error_log('Error al registrar acción: ' . $e->getMessage());
    }
}

// Maquetado de pantallas públicas

function authPaginaInicio(string $titulo): void
{
    $t = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8" />'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0" />'
       . '<title>' . $t . ' · DentSys</title>'
       . '<link rel="stylesheet" href="assets/css/style.css" /></head>'
       . '<body class="pg-login"><div class="login-wrapper"><div class="login-card">'
       . '<div class="login-logo"><h1>DentSys</h1><p>' . $t . '</p></div>';
}

function authPaginaFin(): void
{
    echo '</div></div></body></html>';
}
