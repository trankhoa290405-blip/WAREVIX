<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Request;

class CsrfMiddleware
{
    public function handle(string $path): bool
    {
        if (Request::isPost()) Csrf::enforce();
        return true;
    }
}
