<?php
declare(strict_types=1);

/**
 * Legacy compatibility shim — bridges old flat *.php pages to the MVC core.
 * All new code must use App\Core\Auth / App\Core\Database directly.
 */

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/bootstrap/app.php';
}

use App\Core\Auth;
use App\Core\Database;

$pdo = Database::pdo();
$GLOBALS['pdo'] = $pdo;

if (!defined('ALL_PERMISSIONS')) {
    define('ALL_PERMISSIONS', permission_labels());
}

function default_permissions_for_role(string $role): array
{
    $roles = $GLOBALS['config']['permissions']['roles'] ?? [];
    return $roles[$role] ?? [];
}

function current_user(): ?array
{
    return Auth::user();
}

function refresh_current_user(PDO $pdo): void
{
    $u = current_user();
    if (!$u) return;
    $st = $pdo->prepare("SELECT u.user_id, u.branch_id, u.username, u.full_name, u.email, u.phone, u.role, u.permissions, u.is_active, b.branch_name, b.branch_code
                         FROM users u LEFT JOIN branches b ON b.branch_id = u.branch_id WHERE u.user_id = ? LIMIT 1");
    $st->execute([(int)$u['user_id']]);
    $fresh = $st->fetch();
    if (!$fresh || !(int)$fresh['is_active']) {
        Auth::logout();
        header('Location: login.php?msg=locked');
        exit;
    }
    $_SESSION['user'] = $fresh;
}

function require_login(): void
{
    global $pdo;
    if (!Auth::check()) {
        header('Location: login.php');
        exit;
    }
    refresh_current_user($pdo);
}

function is_super_admin(): bool { return Auth::isSuperAdmin(); }
function is_branch_admin(): bool { return Auth::isBranchAdmin(); }
function user_branch_id(): ?int { return Auth::userBranchId(); }

function user_permissions(): array
{
    $u = current_user();
    if (!$u) return [];
    if ($u['role'] === 'super_admin') return array_keys(ALL_PERMISSIONS);
    if (!empty($u['permissions'])) {
        $decoded = json_decode((string)$u['permissions'], true);
        if (is_array($decoded)) return $decoded;
    }
    return default_permissions_for_role((string)$u['role']);
}

function has_permission(string $perm): bool
{
    return Auth::hasPermission($perm);
}

function require_permission(string $perm): void
{
    require_login();
    if (!has_permission($perm)) {
        http_response_code(403);
        render_forbidden('Bạn không có quyền thực hiện chức năng này.');
    }
}

function require_admin(): void
{
    require_login();
    if (!in_array(current_user()['role'] ?? '', ['super_admin', 'branch_admin'], true)) {
        http_response_code(403);
        render_forbidden('Bạn không có quyền truy cập khu vực quản trị.');
    }
}

function require_super_admin(): void
{
    require_login();
    if (!is_super_admin()) {
        http_response_code(403);
        render_forbidden('Chức năng này chỉ dành cho Super Admin.');
    }
}

function render_forbidden(string $message): never
{
    global $pdo;
    $pageTitle = 'Không có quyền truy cập';
    require __DIR__ . '/header.php';
    echo '<div class="card wms-card p-5 text-center my-4" style="max-width:560px;margin:0 auto;">';
    echo '<div class="text-danger mb-3" style="font-size:3rem;"><i class="bi bi-shield-lock"></i></div>';
    echo '<h4 class="fw-bold mb-2">Không có quyền truy cập (403)</h4>';
    echo '<p class="text-secondary mb-4">' . h($message) . '</p>';
    echo '<div><a href="dashboard.php" class="btn btn-primary"><i class="bi bi-arrow-left me-1"></i>Về Dashboard</a></div>';
    echo '</div>';
    require __DIR__ . '/footer.php';
    exit;
}

function branch_scope_sql(string $column = 'i.branch_id'): array
{
    if (is_super_admin()) return ['', []];
    return [" AND {$column} = ?", [(int)current_user()['branch_id']]];
}
