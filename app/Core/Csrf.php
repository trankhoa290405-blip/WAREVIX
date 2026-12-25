<?php
declare(strict_types=1);

namespace App\Core;

class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf" value="' . e(self::token()) . '">';
    }

    public static function verify(): bool
    {
        $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
    }

    public static function enforce(): void
    {
        if (!self::verify()) {
            http_response_code(419);
            if (Request::isAjax()) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang.']);
            } else {
                echo 'Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang.';
            }
            exit;
        }
    }
}
