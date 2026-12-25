<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;

/** Applies Active Branch Context: super admin may switch in session; others are scoped to user.branch_id. */
class BranchContextMiddleware
{
    public function handle(string $path): bool
    {
        if (Request::isPost() && Request::str('action') === 'switch_branch' && Auth::isSuperAdmin()) {
            if (!\App\Core\Csrf::verify()) return true;
            $branch = Request::str('branch_id', 'all');
            Auth::setActiveBranch($branch === 'all' ? 'all' : (int)$branch);
            $back = $_SERVER['HTTP_REFERER'] ?? '/dashboard';
            header('Location: ' . $back);
            return false;
        }
        return true;
    }
}
