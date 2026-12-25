<?php
declare(strict_types=1);

namespace App\Core;

class Controller
{
    protected function db(): \PDO
    {
        return Database::pdo();
    }

    protected function view(string $template, array $data = [], ?string $layout = 'layouts/app'): void
    {
        View::render($template, $data, $layout);
    }

    protected function redirect(string $url, ?string $flashType = null, ?string $flashMessage = null): never
    {
        if ($flashType !== null) set_flash($flashType, (string)$flashMessage);
        header('Location: ' . $url);
        exit;
    }

    protected function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    protected function requirePost(): void
    {
        if (!Request::isPost()) {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        Csrf::enforce();
    }

    protected function forbid(string $message = 'Bạn không có quyền thực hiện chức năng này.'): never
    {
        http_response_code(403);
        View::render('errors/403', ['message' => $message, 'pageTitle' => 'Không có quyền truy cập']);
        exit;
    }

    protected function notFound(string $message = 'Không tìm thấy dữ liệu.'): never
    {
        http_response_code(404);
        View::render('errors/403', ['message' => $message, 'pageTitle' => 'Không tìm thấy']);
        exit;
    }

    protected function abortTransaction(\Throwable $e, string $fallbackUrl, string $defaultMessage = 'Có lỗi xảy ra, vui lòng thử lại.'): never
    {
        Logger::error('Controller error: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        $msg = $e instanceof \RuntimeException ? $e->getMessage() : $defaultMessage;
        $this->redirect($fallbackUrl, 'danger', $msg);
    }
}
