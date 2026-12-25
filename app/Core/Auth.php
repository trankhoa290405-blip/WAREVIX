<?php
declare(strict_types=1);

namespace App\Core;

use App\Core\Session;

class Auth
{
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function id(): int
    {
        return (int)(self::user()['user_id'] ?? 0);
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isSuperAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'super_admin';
    }

    public static function isBranchAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'branch_admin';
    }

    public static function userBranchId(): ?int
    {
        $b = self::user()['branch_id'] ?? null;
        return $b !== null ? (int)$b : null;
    }

    /** Active branch context: super admin can switch; others are hard-scoped. */
    public static function activeBranchId(): ?int
    {
        if (!self::isSuperAdmin()) return self::userBranchId();
        $active = $_SESSION['active_branch_id'] ?? 'all';
        if ($active === 'all' || $active === '' || $active === null) return null;
        return (int)$active;
    }

    public static function activeBranchLabel(): string
    {
        if (!self::isSuperAdmin()) {
            return self::user()['branch_name'] ?? 'Toàn hệ thống';
        }
        $bid = self::activeBranchId();
        if ($bid === null) return 'Toàn hệ thống';
        $st = Database::pdo()->prepare('SELECT branch_name FROM branches WHERE branch_id = ?');
        $st->execute([$bid]);
        return (string)($st->fetchColumn() ?: 'Toàn hệ thống');
    }

    public static function setActiveBranch(int|string $branch): void
    {
        if (!self::isSuperAdmin()) return;
        $_SESSION['active_branch_id'] = $branch === 'all' ? 'all' : (int)$branch;
    }

    public static function refresh(): void
    {
        $u = self::user();
        if (!$u) return;
        $st = Database::pdo()->prepare(
            'SELECT u.user_id, u.branch_id, u.username, u.full_name, u.email, u.phone, u.role, u.permissions, u.is_active, b.branch_name, b.branch_code
             FROM users u LEFT JOIN branches b ON b.branch_id = u.branch_id WHERE u.user_id = ? LIMIT 1'
        );
        $st->execute([(int)$u['user_id']]);
        $fresh = $st->fetch();
        if (!$fresh || !(int)$fresh['is_active']) {
            Session::destroy();
            self::redirect('/login?msg=locked');
        }
        $_SESSION['user'] = $fresh;
    }

    public static function permissions(): array
    {
        $u = self::user();
        if (!$u) return [];
        if ($u['role'] === 'super_admin') return array_keys(permission_labels());
        if (!empty($u['permissions'])) {
            $decoded = json_decode((string)$u['permissions'], true);
            if (is_array($decoded)) return $decoded;
        }
        $cfg = $GLOBALS['config']['permissions'] ?? [];
        return $cfg['roles'][$u['role']] ?? [];
    }

    public static function hasPermission(string $perm): bool
    {
        if (self::isSuperAdmin()) return true;
        return in_array($perm, self::permissions(), true);
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['user'] = $user;
        $_SESSION['active_branch_id'] = $user['role'] === 'super_admin' ? 'all' : (string)$user['branch_id'];
    }

    public static function logout(): void
    {
        Session::destroy();
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}
