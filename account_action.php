<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}
verify_csrf();

$action = $_POST['action'] ?? '';
$redirect = $_POST['redirect'] ?? 'dashboard.php';
// Prevent open redirects
if (!preg_match('/^[a-z0-9_]+\.php(\?[a-zA-Z0-9_=&%-]*)?$/', $redirect)) {
    $redirect = 'dashboard.php';
}

if ($action === 'change_password') {
    $currentPass = $_POST['current_password'] ?? '';
    $newPass = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    if (strlen($newPass) < 8) {
        set_flash('danger', 'Mật khẩu mới phải có tối thiểu 8 ký tự.');
        header("Location: {$redirect}");
        exit;
    }
    if ($newPass !== $confirmPass) {
        set_flash('danger', 'Xác nhận mật khẩu mới không khớp.');
        header("Location: {$redirect}");
        exit;
    }

    $st = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = ? LIMIT 1");
    $st->execute([(int)current_user()['user_id']]);
    $hash = (string)$st->fetchColumn();

    if (!$hash || !password_verify($currentPass, $hash)) {
        set_flash('danger', 'Mật khẩu hiện tại không chính xác.');
        header("Location: {$redirect}");
        exit;
    }

    $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
    $upd->execute([password_hash($newPass, PASSWORD_DEFAULT), (int)current_user()['user_id']]);
    set_flash('success', 'Đã đổi mật khẩu tài khoản thành công.');
}

header("Location: {$redirect}");
exit;
