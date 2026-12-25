<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;

class AuthMiddleware
{
    public function handle(string $path): bool
    {
        if (!Auth::check()) {
            $next = $_SERVER['REQUEST_URI'] ?? '/';
            header('Location: /login?redirect=' . urlencode($next));
            return false;
        }
        Auth::refresh();
        return true;
    }
}
