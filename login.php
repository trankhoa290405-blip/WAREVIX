<?php
require_once __DIR__ . '/includes/auth.php';
if (current_user()) { header('Location: dashboard.php'); exit; }
$error = '';
if (($_GET['msg'] ?? '') === 'locked') {
    $error = 'Tài khoản của bạn đã bị khóa hoặc ngừng hoạt động.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = $pdo->prepare("SELECT u.*, b.branch_name, b.branch_code FROM users u LEFT JOIN branches b ON b.branch_id=u.branch_id WHERE u.username=? AND u.is_active=1 LIMIT 1");
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        session_regenerate_id(true);
        $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE user_id = ?")->execute([(int)$user['user_id']]);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        header('Location: dashboard.php');
        exit;
    }
    $error = 'Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đang bị khóa.';
}
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Đăng nhập · PLT SOLUTIONS WMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="wms-login-body">
  <div class="wms-login-left">
    <div class="d-flex align-items-center gap-3">
      <div class="wms-brand-mark" style="width:44px;height:44px;font-size:22px;"><i class="bi bi-boxes"></i></div>
      <div>
        <div class="fw-extrabold fs-4 lh-1" style="font-weight:800;letter-spacing:0.5px;">plt solutions</div>
        <div class="text-white-50 small">Enterprise Warehouse Management</div>
      </div>
    </div>

    <div class="my-5" style="max-width:520px;">
      <span class="badge rounded-pill px-3 py-2 mb-3" style="background:rgba(255,255,255,0.12);border:1px solid rgba(255,255,255,0.2);">
        <i class="bi bi-lightning-charge-fill text-warning me-1"></i> Nền tảng quản trị kho đa chi nhánh
      </span>
      <h1 class="fw-bold display-6 mb-3" style="letter-spacing:-0.8px;">Kiểm soát tồn kho, nhập xuất và chuyển kho chính xác theo thời gian thực.</h1>
      <p class="text-white-50 fs-6 mb-4">Một hệ thống thống nhất cho toàn bộ chuỗi cung ứng: từ quản lý SKU, đối tác, luồng duyệt phiếu đến báo cáo điều hành.</p>

      <div class="row g-3">
        <div class="col-6">
          <div class="p-3 rounded-3" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.12);">
            <i class="bi bi-shield-check fs-4 text-info mb-1 d-block"></i>
            <div class="fw-semibold small">Phân quyền chi tiết</div>
            <div class="text-white-50" style="font-size:12px;">Theo vai trò & từng chi nhánh</div>
          </div>
        </div>
        <div class="col-6">
          <div class="p-3 rounded-3" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.12);">
            <i class="bi bi-graph-up-arrow fs-4 text-success mb-1 d-block"></i>
            <div class="fw-semibold small">Báo cáo tức thì</div>
            <div class="text-white-50" style="font-size:12px;">Xuất Excel & PDF chuyên nghiệp</div>
          </div>
        </div>
      </div>
    </div>

    <div class="text-white-50 small">© <?= date('Y') ?> plt solutions WMS · Bảo mật bằng bcrypt & CSRF</div>
  </div>

  <div class="wms-login-right">
    <div class="wms-login-box">
      <div class="d-lg-none d-flex align-items-center gap-2 mb-4">
        <div class="wms-brand-mark"><i class="bi bi-boxes"></i></div>
        <span class="fw-bold fs-5 text-dark">plt solutions WMS</span>
      </div>

      <h2 class="fw-bold mb-1" style="color:#0f172a;letter-spacing:-0.4px;">Chào mừng trở lại</h2>
      <p class="text-secondary mb-4">Đăng nhập để tiếp tục quản lý hệ thống kho của bạn</p>

      <?php if ($error): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 py-2 small rounded-3">
          <i class="bi bi-exclamation-circle-fill"></i>
          <span><?= h($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <div class="mb-3">
          <label class="form-label fw-medium small text-secondary">Tên đăng nhập</label>
          <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-person"></i></span>
            <input class="form-control border-start-0" id="loginUser" name="username" placeholder="vd: admin" required autofocus>
          </div>
        </div>
        <div class="mb-4">
          <label class="form-label fw-medium small text-secondary">Mật khẩu</label>
          <div class="input-group">
            <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-lock"></i></span>
            <input class="form-control border-start-0" id="loginPass" type="password" name="password" placeholder="Nhập mật khẩu" required>
          </div>
        </div>
        <button class="btn btn-primary w-100 py-2 fs-6 rounded-3 shadow-sm">
          <i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập hệ thống
        </button>
      </form>

      <div class="mt-4 pt-3 border-top">
        <div class="small text-secondary fw-semibold mb-2">Tài khoản demo (nhấn để điền nhanh):</div>
        <div class="d-grid gap-2">
          <div class="wms-demo-chip d-flex justify-content-between align-items-center" onclick="fillDemo('admin','password')">
            <div><strong class="small">admin</strong> <span class="text-secondary small">· Super Admin</span></div>
            <span class="wms-badge badge-soft-primary">Toàn hệ thống</span>
          </div>
          <div class="wms-demo-chip d-flex justify-content-between align-items-center" onclick="fillDemo('admin_hcm','password')">
            <div><strong class="small">admin_hcm</strong> <span class="text-secondary small">· Branch Admin</span></div>
            <span class="wms-badge badge-soft-info">Kho HCM</span>
          </div>
          <div class="wms-demo-chip d-flex justify-content-between align-items-center" onclick="fillDemo('staff_nt','password')">
            <div><strong class="small">staff_nt</strong> <span class="text-secondary small">· Staff</span></div>
            <span class="wms-badge badge-soft-slate">Kho Nha Trang</span>
          </div>
        </div>
      </div>
    </div>
  </div>

<script>
function fillDemo(u, p) {
  document.getElementById('loginUser').value = u;
  document.getElementById('loginPass').value = p;
}
</script>
</body>
</html>
