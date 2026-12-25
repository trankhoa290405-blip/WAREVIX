<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\Logger;
use App\Core\Session;

define('BASE_PATH', dirname(__DIR__));
define('STORAGE_PATH', BASE_PATH . '/storage');
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/Env.php';
Env::load(BASE_PATH . '/.env');

$GLOBALS['config'] = [
    'app'         => require BASE_PATH . '/config/app.php',
    'database'    => require BASE_PATH . '/config/database.php',
    'permissions' => require BASE_PATH . '/config/permissions.php',
];
$GLOBALS['config']['database'] = array_merge(
    $GLOBALS['config']['database'],
    // Environment variables from Docker Compose override .env defaults
    array_filter([
        'host'     => getenv('DB_HOST') ?: null,
        'port'     => getenv('DB_PORT') ?: null,
        'database' => getenv('DB_NAME') ?: null,
        'username' => getenv('DB_USER') ?: null,
    ], fn($v) => $v !== null)
);
if (getenv('DB_PASS') !== false) $GLOBALS['config']['database']['password'] = getenv('DB_PASS');

date_default_timezone_set($GLOBALS['config']['app']['timezone']);

spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'App\\')) return;
    $path = BASE_PATH . '/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($path)) require_once $path;
});

require BASE_PATH . '/app/Core/helpers.php';

error_reporting(E_ALL);
ini_set('display_errors', $GLOBALS['config']['app']['debug'] ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');

set_exception_handler(function (Throwable $e): void {
    Logger::error('Unhandled exception: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
    http_response_code(500);
    if ($GLOBALS['config']['app']['debug'] ?? false) {
        echo '<pre>' . e((string)$e) . '</pre>';
    } else {
        echo '<!doctype html><meta charset="utf-8"><title>Lỗi hệ thống</title>'
            . '<div style="font-family:system-ui;max-width:520px;margin:80px auto;text-align:center">'
            . '<h2>Đã xảy ra lỗi hệ thống</h2><p>Vui lòng thử lại sau.</p></div>';
    }
});

Session::start();
