<?php

if (is_file(__DIR__ . '/conexion.local.php')) {
    require __DIR__ . '/conexion.local.php';
}

// Parámetros de conexión
if (!defined('DB_HOST'))    define('DB_HOST',    '127.0.0.1');
if (!defined('DB_PORT'))    define('DB_PORT',    '3306');
if (!defined('DB_NAME'))    define('DB_NAME',    'medico_dental');
if (!defined('DB_USER'))    define('DB_USER',    'root');
if (!defined('DB_PASS'))    define('DB_PASS',    '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

if (!defined('DB_AUTOINSTALAR'))     define('DB_AUTOINSTALAR', true);
if (!defined('DB_MOSTRAR_ERRORES'))  define('DB_MOSTRAR_ERRORES', true);

// Helpers internos
function _dbOpciones(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 3,
    ];
}

function _dbDsn(string $host, string $port, ?string $db): string
{
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $host, $port, DB_CHARSET);
    if ($db !== null) {
        $dsn .= ';dbname=' . $db;
    }
    return $dsn;
}

function _dbCandidatos(): array
{
    $hosts   = array_values(array_unique([DB_HOST, 'localhost']));
    $puertos = array_values(array_unique([(string)DB_PORT, '3306', '3307', '3308']));
    $lista   = [];
    foreach ($puertos as $p) {
        foreach ($hosts as $h) {
            $lista[] = [$h, $p];
        }
    }
    return $lista;
}

function _dbCodigoError(Throwable $e): int
{
    if (preg_match('/\[(\d{4})\]/', $e->getMessage(), $m)) {
        return (int)$m[1];
    }
    if (preg_match('/:\s*(\d{4})\s/', $e->getMessage(), $m)) {
        return (int)$m[1];
    }
    return is_int($e->getCode()) ? $e->getCode() : 0;
}

function _dbImportarSQL(PDO $pdo, string $ruta): void
{
    $sql = (string)file_get_contents($ruta);
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql);        // BOM
    $sql = preg_replace('#/\*M!.*?\*/#s', '', $sql);          // comentarios propios de MariaDB
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);            // comentarios de línea

    foreach (preg_split('/;[ \t]*\r?\n/', $sql) as $sentencia) {
        $sentencia = trim($sentencia);
        if ($sentencia === '' || $sentencia === ';') {
            continue;
        }
        $pdo->exec($sentencia);
    }
}

function _dbAutoInstalar(PDO $pdo): void
{
    $n = (int)$pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
    )->fetchColumn();

    if ($n > 0) {
        return;
    }

    $sqlFile = dirname(__DIR__) . '/medico_dental.sql';
    if (!is_file($sqlFile)) {
        _dbFallo(
            'La base de datos está vacía',
            'No existe el archivo medico_dental.sql junto a index.php para instalarla.',
            ['Importa medico_dental.sql manualmente desde phpMyAdmin dentro de la base «' . DB_NAME . '».']
        );
    }

    try {
        _dbImportarSQL($pdo, $sqlFile);
    } catch (Throwable $e) {
        error_log('[DB INSTALL] ' . $e->getMessage());
        _dbFallo(
            'No se pudo importar medico_dental.sql',
            $e->getMessage(),
            [
                'Borra las tablas parciales de «' . DB_NAME . '» en phpMyAdmin (o elimina la base) y recarga la página.',
                'O importa medico_dental.sql manualmente desde phpMyAdmin.',
            ]
        );
    }
}

function _dbFallo(string $titulo, string $detalle, array $pasos = []): void
{
    $mostrar = DB_MOSTRAR_ERRORES;

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "[ERROR BD] $titulo\n" . ($mostrar ? "$detalle\n" : ''));
        foreach ($pasos as $i => $p) {
            fwrite(STDERR, ' ' . ($i + 1) . ". $p\n");
        }
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $ajax   = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
              || strpos($accept, 'application/json') !== false;

    if ($ajax) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'mensaje' => $titulo . ($mostrar ? ': ' . $detalle : ''),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Error de base de datos</title>'
       . '<style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f4f6f8;color:#222;margin:0;padding:40px 16px}'
       . '.c{max-width:680px;margin:0 auto;background:#fff;border-radius:12px;padding:28px 32px;box-shadow:0 2px 12px rgba(0,0,0,.08)}'
       . 'h1{font-size:1.3rem;margin:0 0 6px;color:#b3261e}pre{background:#f1f1f1;padding:10px 12px;border-radius:8px;white-space:pre-wrap;word-break:break-word;font-size:.85rem}'
       . 'ol{padding-left:20px;line-height:1.6}</style></head><body><div class="c">'
       . '<h1>' . $h($titulo) . '</h1>';
    if ($mostrar && $detalle !== '') {
        echo '<pre>' . $h($detalle) . '</pre>';
    }
    if ($pasos) {
        echo '<p><strong>Cómo solucionarlo:</strong></p><ol>';
        foreach ($pasos as $p) {
            echo '<li>' . $h($p) . '</li>';
        }
        echo '</ol>';
    }
    echo '<p style="color:#666;font-size:.85rem">Servidor: ' . $h(DB_HOST) . ' · Puerto: ' . $h(DB_PORT)
       . ' · Base: ' . $h(DB_NAME) . ' · Usuario: ' . $h(DB_USER) . '</p>'
       . '</div></body></html>';
    exit;
}

function _dbFalloConexion(Throwable $e): void
{
    error_log('[DB ERROR] ' . $e->getMessage());
    $cod = _dbCodigoError($e);

    switch ($cod) {
        case 2002:
        case 2003:
        case 2006:
            _dbFallo(
                'No se pudo conectar: MySQL/MariaDB no responde',
                $e->getMessage(),
                [
                    'Abre el Panel de Control de XAMPP y pulsa «Start» en MySQL (debe ponerse en verde).',
                    'Si se pone en rojo o dice "port in use", otro programa usa el puerto 3306: cierra el otro MySQL o cambia el puerto en XAMPP (Config → my.ini).',
                    'Si MySQL usa otro puerto, indícalo con define(\'DB_PORT\', \'XXXX\') en config/conexion.local.php.',
                    'Abre el sitio como http://localhost/medico_dental/ (no con file://).',
                ]
            );
            break;

        case 1045:
            _dbFallo(
                'Usuario o contraseña de MySQL incorrectos',
                $e->getMessage(),
                [
                    'En XAMPP el usuario es «root» sin contraseña. Si le pusiste una, defínela en config/conexion.local.php con define(\'DB_PASS\', \'...\').',
                ]
            );
            break;

        case 1049:
            _dbFallo(
                'La base de datos «' . DB_NAME . '» no existe',
                $e->getMessage(),
                [
                    'En phpMyAdmin crea una base llamada «' . DB_NAME . '» (cotejamiento utf8mb4_unicode_ci) e importa medico_dental.sql.',
                    'O deja DB_AUTOINSTALAR en true para que se cree sola.',
                ]
            );
            break;

        default:
            _dbFallo('No se pudo conectar a la base de datos', $e->getMessage(), [
                'Revisa que MySQL esté iniciado en XAMPP y que los datos de config/conexion.php sean correctos.',
            ]);
    }
}

function conectarDB(): PDO
{
    static $destino  = null;
    static $revisado = false;

    if (!extension_loaded('pdo_mysql')) {
        _dbFallo(
            'PHP no tiene habilitado el driver pdo_mysql',
            'could not find driver',
            [
                'En XAMPP abre php.ini (Config → PHP (php.ini)) y quita el «;» de la línea extension=pdo_mysql.',
                'Reinicia Apache desde el Panel de Control de XAMPP.',
            ]
        );
    }

    $pdo      = null;
    $ultimo   = null;
    $candidatos = $destino ? [$destino] : _dbCandidatos();

    foreach ($candidatos as $c) {
        $host = $c[0];
        $port = $c[1];
        try {
            $pdo     = new PDO(_dbDsn($host, $port, DB_NAME), DB_USER, DB_PASS, _dbOpciones());
            $destino = $c;
            break;
        } catch (PDOException $e) {
            $ultimo = $e;
            $cod    = _dbCodigoError($e);

            if ($cod === 1049 && DB_AUTOINSTALAR) {
                try {
                    $srv = new PDO(_dbDsn($host, $port, null), DB_USER, DB_PASS, _dbOpciones());
                    $srv->exec(
                        'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` '
                        . 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
                    );
                    $pdo     = new PDO(_dbDsn($host, $port, DB_NAME), DB_USER, DB_PASS, _dbOpciones());
                    $destino = $c;
                    break;
                } catch (PDOException $e2) {
                    $ultimo = $e2;
                    break;
                }
            }

            if (!in_array($cod, [2002, 2003, 2006], true)) {
                break;
            }
        }
    }

    if (!$pdo) {
        _dbFalloConexion($ultimo ?: new RuntimeException('Sin conexión'));
    }

    if (!$revisado) {
        $revisado = true;
        if (DB_AUTOINSTALAR) {
            _dbAutoInstalar($pdo);
        }
    }

    return $pdo;
}
