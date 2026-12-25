<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Request;
use App\Core\Router;

$router = new Router();
(require BASE_PATH . '/routes/web.php')($router);

$method = Request::method();
$path = Request::path();

// 1. Front-controller routes
$handled = $router->dispatch($method, $path);
if ($handled !== null) exit;

// 2. Legacy fallback: keep old *.php URLs working while modules migrate
if (str_ends_with($path, '.php')) {
    $file = basename($path);
    foreach ([BASE_PATH . '/legacy/' . $file, BASE_PATH . '/' . $file] as $candidate) {
        if (is_file($candidate)) {
            $GLOBALS['pdo'] = App\Core\Database::pdo();
            chdir(dirname($candidate));
            require $candidate;
            exit;
        }
    }
}

// 3. Static file fallback for legacy assets under /assets or /uploads
$static = realpath(BASE_PATH . $path);
$legacyAssets = realpath(BASE_PATH . '/assets' . substr($path, strlen('/assets')));
if (str_starts_with($path, '/assets/') && $legacyAssets && is_file($legacyAssets)) {
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml'];
    $ext = strtolower(pathinfo($legacyAssets, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    readfile($legacyAssets);
    exit;
}

http_response_code(404);
echo '<!doctype html><meta charset="utf-8"><title>404</title><div style="font-family:system-ui;text-align:center;margin:80px auto"><h2>404 — Không tìm thấy trang</h2><p><a href="/">Về trang chủ</a></p></div>';
