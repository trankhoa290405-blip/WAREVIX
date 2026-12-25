<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;

class GuestMiddleware
{
    public function handle(string $path): bool
    {
        if (Auth::check()) {
            header('Location: /dashboard');
            return false;
        }
        return true;
    }
}
