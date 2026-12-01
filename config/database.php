<?php
 

function db_env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        $value = $_ENV[$key] ?? ($_SERVER[$key] ?? false);
    }
    return ($value === false || $value === '') ? $default : (string)$value;
}

$__dbUrl = db_env('DATABASE_URL');
$__dbParts = $__dbUrl ? parse_url($__dbUrl) : false;
$__dbQuery = [];
if (is_array($__dbParts) && !empty($__dbParts['query'])) {
    parse_str($__dbParts['query'], $__dbQuery);
}

define('DB_HOST', db_env('DB_HOST', db_env('PGHOST', is_array($__dbParts) && !empty($__dbParts['host']) ? $__dbParts['host'] : '127.0.0.1')));
define('DB_PORT', db_env('DB_PORT', db_env('PGPORT', is_array($__dbParts) && !empty($__dbParts['port']) ? (string)$__dbParts['port'] : '5432')));
define('DB_NAME', db_env('DB_NAME', db_env('PGDATABASE', is_array($__dbParts) && !empty($__dbParts['path']) ? ltrim($__dbParts['path'], '/') : 'fleetcore')));
define('DB_USER', db_env('DB_USER', db_env('PGUSER', is_array($__dbParts) && !empty($__dbParts['user']) ? rawurldecode($__dbParts['user']) : 'postgres')));
define('DB_PASS', db_env('DB_PASS', db_env('PGPASSWORD', is_array($__dbParts) && isset($__dbParts['pass']) ? rawurldecode($__dbParts['pass']) : '')));
define('DB_SSLMODE', db_env('DB_SSLMODE', db_env('PGSSLMODE', $__dbQuery['sslmode'] ?? 'prefer')));

if (!defined('BASE_URL')) {
    $__script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    if (preg_match('#(.*)/(modules/[^/]+|actions)$#', $__script_dir, $__m)) {
        $__base_dir = $__m[1];
    } else {
        $__base_dir = $__script_dir;
    }
    define('BASE_URL', rtrim($__base_dir, '/') ?: '');
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

 
$pdo = null;

function db(): PDO
{
    global $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', DB_HOST, DB_PORT, DB_NAME, DB_SSLMODE);
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET TIME ZONE 'Asia/Manila'");
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        $message = PHP_SAPI === 'cli' && db_env('APP_DEBUG', 'false') === 'true'
            ? ': ' . htmlspecialchars($e->getMessage())
            : '. The service is temporarily unavailable. Please try again later.';
        die('Database connection failed' . $message);
    }
    return $pdo;
}
