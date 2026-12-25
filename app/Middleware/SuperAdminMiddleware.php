<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\View;

class SuperAdminMiddleware
{
    public function handle(string $path): bool
    {
        if (!Auth::check()) {
            header('Location: /login');
            return false;
        }
        if (!Auth::isSuperAdmin()) {
            http_response_code(403);
            View::render('errors/403', [
                'message' => 'Chức năng này chỉ dành cho Super Admin.',
                'pageTitle' => 'Không có quyền truy cập',
            ]);
            return false;
        }
        return true;
    }
}
