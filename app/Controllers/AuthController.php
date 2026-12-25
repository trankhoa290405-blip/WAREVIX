<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Request;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) $this->redirect('/dashboard');
        $this->view('auth/login', ['msg' => Request::str('msg'), 'redirect' => Request::str('redirect')], null);
    }

    public function login(): void
    {
        if (!Csrf::verify()) {
            $this->redirect('/login', 'danger', 'Phiên biểu mẫu không hợp lệ, vui lòng thử lại.');
        }
        $username = trim((string)Request::post('username', ''));
        $password = (string)Request::post('password', '');
        $redirect = (string)Request::post('redirect', '');

        $st = $this->db()->prepare("SELECT u.*, b.branch_name, b.branch_code FROM users u LEFT JOIN branches b ON b.branch_id = u.branch_id WHERE u.username = ? LIMIT 1");
        $st->execute([$username]);
        $user = $st->fetch();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            audit_log('login_failed', 'user', null, 'Đăng nhập thất bại: ' . $username);
            $this->redirect('/login?msg=invalid', null);
        }
        if (!(int)$user['is_active']) {
            $this->redirect('/login?msg=locked', null);
        }
        unset($user['password_hash']);
        Auth::login($user);
        $this->db()->prepare("UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE user_id = ?")->execute([(int)$user['user_id']]);
        audit_log('login', 'user', (int)$user['user_id'], 'Đăng nhập thành công');
        if ($redirect !== '' && str_starts_with($redirect, '/') && !str_starts_with($redirect, '//')) {
            $this->redirect($redirect);
        }
        $this->redirect('/dashboard');
    }

    public function logout(): void
    {
        audit_log('logout', 'user', Auth::id(), 'Đăng xuất');
        Auth::logout();
        $this->redirect('/login');
    }

    public function changePassword(): void
    {
        $this->requirePost();
        $current = (string)Request::post('current_password', '');
        $new = (string)Request::post('new_password', '');
        $confirm = (string)Request::post('confirm_password', '');
        $back = (string)Request::post('redirect', '/dashboard');
        $back = str_starts_with($back, '/') ? $back : '/dashboard';
        if (strlen($new) < 8) $this->redirect($back, 'danger', 'Mật khẩu mới tối thiểu 8 ký tự.');
        if ($new !== $confirm) $this->redirect($back, 'danger', 'Xác nhận mật khẩu không khớp.');
        $st = $this->db()->prepare("SELECT password_hash FROM users WHERE user_id = ?");
        $st->execute([Auth::id()]);
        $hash = (string)$st->fetchColumn();
        if (!password_verify($current, $hash)) $this->redirect($back, 'danger', 'Mật khẩu hiện tại không đúng.');
        $this->db()->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), Auth::id()]);
        audit_log('change_password', 'user', Auth::id(), 'Đổi mật khẩu cá nhân');
        $this->redirect($back, 'success', 'Đã cập nhật mật khẩu.');
    }
}
