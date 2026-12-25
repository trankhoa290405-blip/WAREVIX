<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\View;

/** Route-level permission gate: new PermissionMiddleware('products.manage')->handle() */
class PermissionMiddleware
{
    protected string $permission;

    public function __construct(string $permission)
    {
        $this->permission = $permission;
    }

    public function handle(string $path): bool
    {
        if (!Auth::check()) {
            header('Location: /login');
            return false;
        }
        if (!Auth::hasPermission($this->permission)) {
            http_response_code(403);
            View::render('errors/403', [
                'message' => 'Bạn không có quyền thực hiện chức năng này (' . $this->permission . ').',
                'pageTitle' => 'Không có quyền truy cập',
            ]);
            return false;
        }
        return true;
    }
}
