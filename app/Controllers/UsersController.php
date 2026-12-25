<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class UsersController extends Controller
{
    public function index(): void
    {
        if (!Auth::isSuperAdmin() && !Auth::hasPermission('users.manage')) $this->forbid();
        $pdo = $this->db();
        $users = $pdo->query("SELECT u.*, b.branch_name FROM users u LEFT JOIN branches b ON b.branch_id = u.branch_id ORDER BY u.user_id")->fetchAll();
        $branches = $pdo->query("SELECT branch_id, branch_name, branch_code FROM branches ORDER BY branch_name")->fetchAll();
        $this->view('users/index', [
            'pageTitle' => 'Nhân viên & phân quyền',
            'users' => $users,
            'branches' => $branches,
            'permissions' => permission_labels(),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::isSuperAdmin()) $this->forbid();
        try {
            $username = Request::str('username');
            $fullName = Request::str('full_name');
            $password = (string)Request::post('password', '');
            if ($username === '' || $fullName === '') throw new \RuntimeException('Tên đăng nhập và họ tên bắt buộc.');
            if (strlen($password) < 6) throw new \RuntimeException('Mật khẩu tối thiểu 6 ký tự.');
            $role = in_array(Request::str('role'), ['super_admin', 'branch_admin', 'staff'], true) ? Request::str('role') : 'staff';
            $branchId = $role === 'super_admin' ? null : (Request::int('branch_id') ?: null);
            if ($role !== 'super_admin' && !$branchId) throw new \RuntimeException('Vui lòng chọn chi nhánh cho tài khoản.');
            $perms = $this->collectPermissions();
            $st = $this->db()->prepare("INSERT INTO users (branch_id, username, password_hash, full_name, email, phone, role, permissions, is_active)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $st->execute([$branchId, $username, password_hash($password, PASSWORD_DEFAULT), $fullName,
                Request::str('email') ?: null, Request::str('phone') ?: null, $role,
                $role === 'super_admin' ? null : json_encode($perms, JSON_UNESCAPED_UNICODE), Request::post('is_active', '1') ? 1 : 0]);
            audit_log('user_create', 'user', (int)$this->db()->lastInsertId(), 'Tạo tài khoản ' . $username);
            $this->redirect('/users', 'success', 'Đã tạo tài khoản.');
        } catch (\Throwable $e) {
            $this->redirect('/users', 'danger', 'Không thể tạo tài khoản: ' . $e->getMessage());
        }
    }

    public function update(string $id): void
    {
        $this->requirePost();
        if (!Auth::isSuperAdmin()) $this->forbid();
        try {
            $st = $this->db()->prepare("SELECT * FROM users WHERE user_id = ?");
            $st->execute([(int)$id]);
            $user = $st->fetch();
            if (!$user) throw new \RuntimeException('Không tìm thấy tài khoản.');
            $role = in_array(Request::str('role'), ['super_admin', 'branch_admin', 'staff'], true) ? Request::str('role') : $user['role'];
            if ((int)$user['user_id'] === Auth::id() && $role !== 'super_admin') throw new \RuntimeException('Không thể tự hạ quyền Super Admin của chính mình.');
            $branchId = $role === 'super_admin' ? null : (Request::int('branch_id') ?: null);
            $isActive = (int)$user['user_id'] === Auth::id() ? 1 : (Request::post('is_active') ? 1 : 0);
            $perms = $this->collectPermissions();
            $this->db()->prepare("UPDATE users SET branch_id = ?, full_name = ?, email = ?, phone = ?, role = ?, permissions = ?, is_active = ? WHERE user_id = ?")
                ->execute([$branchId, Request::str('full_name'), Request::str('email') ?: null, Request::str('phone') ?: null, $role,
                    $role === 'super_admin' ? null : json_encode($perms, JSON_UNESCAPED_UNICODE), $isActive, (int)$id]);
            $newPass = (string)Request::post('new_password', '');
            if ($newPass !== '') {
                if (strlen($newPass) < 6) throw new \RuntimeException('Mật khẩu mới tối thiểu 6 ký tự.');
                $this->db()->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")->execute([password_hash($newPass, PASSWORD_DEFAULT), (int)$id]);
            }
            audit_log('user_update', 'user', (int)$id, 'Cập nhật tài khoản ' . $user['username']);
            $this->redirect('/users', 'success', 'Đã cập nhật tài khoản.');
        } catch (\Throwable $e) {
            $this->redirect('/users', 'danger', 'Không thể cập nhật tài khoản: ' . $e->getMessage());
        }
    }

    public function toggle(string $id): void
    {
        $this->requirePost();
        if (!Auth::isSuperAdmin()) $this->forbid();
        if ((int)$id === Auth::id()) $this->redirect('/users', 'danger', 'Không thể khóa tài khoản của chính mình.');
        $st = $this->db()->prepare("SELECT is_active, username FROM users WHERE user_id = ?");
        $st->execute([(int)$id]);
        $u = $st->fetch();
        if (!$u) $this->notFound();
        $new = (int)$u['is_active'] ? 0 : 1;
        $this->db()->prepare("UPDATE users SET is_active = ? WHERE user_id = ?")->execute([$new, (int)$id]);
        audit_log('user_toggle', 'user', (int)$id, ($new ? 'Mở khóa' : 'Khóa') . ' tài khoản ' . $u['username']);
        $this->redirect('/users', 'success', $new ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản.');
    }

    public function resetPassword(string $id): void
    {
        $this->requirePost();
        if (!Auth::isSuperAdmin()) $this->forbid();
        $new = str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $this->db()->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), (int)$id]);
        audit_log('user_reset_password', 'user', (int)$id, 'Đặt lại mật khẩu');
        $this->redirect('/users', 'success', 'Đã đặt lại mật khẩu. Mật khẩu tạm thời: ' . $new);
    }

    protected function collectPermissions(): array
    {
        $posted = $_POST['permissions'] ?? [];
        if (!is_array($posted)) return [];
        $valid = array_keys(permission_labels());
        return array_values(array_intersect($valid, array_map('strval', $posted)));
    }
}
