<?php
use App\Core\Csrf;
$msg = $msg ?? '';
$redirect = $redirect ?? '';
$messages = [
    'invalid' => 'Tên đăng nhập hoặc mật khẩu không đúng.',
    'locked' => 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.',
];
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Đăng nhập · plt solutions WMS</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="/assets/css/style.css" rel="stylesheet">
</head>
<body class="wms-login-body">
<div class="wms-login-wrap">
  <div class="wms-login-left">
    <div class="wms-login-brand">
      <div class="wms-brand-mark" style="width:46px;height:46px;font-size:22px;"><i class="bi bi-boxes"></i></div>
      <span class="fw-extrabold fs-4 lh-1" style="font-weight:800;letter-spacing:0.5px;">plt solutions</span>
    </div>
    <h1 class="wms-login-title">Advanced<br>Enterprise WMS</h1>
    <p class="wms-login-sub">Nền tảng quản trị kho thông minh — nhập xuất chuyển kho, lô hàng &amp; hạn sử dụng, kiểm kê, barcode/QR, báo cáo và hỗ trợ nội bộ trong một hệ thống duy nhất.</p>
    <div class="wms-login-features">
      <div><i class="bi bi-box-arrow-in-down"></i><span>Nhập / xuất / chuyển kho đa kho, đa chi nhánh</span></div>
      <div><i class="bi bi-clock-history"></i><span>Timeline từng phiếu · chữ ký số · chứng từ</span></div>
      <div><i class="bi bi-upc-scan"></i><span>Barcode / QR cho sản phẩm &amp; vị trí lưu trữ</span></div>
      <div><i class="bi bi-headset"></i><span>Support Chat &amp; Tickets nội bộ</span></div>
    </div>
    <div class="text-white-50 small mt-4">© <?= date('Y') ?> plt solutions WMS · Bảo mật bằng bcrypt &amp; CSRF</div>
  </div>
  <div class="wms-login-right">
    <div class="wms-login-card">
      <div class="d-flex align-items-center gap-2 mb-4">
        <div class="wms-brand-mark" style="width:38px;height:38px;font-size:18px;"><i class="bi bi-boxes"></i></div>
        <span class="fw-bold fs-5 text-dark">plt solutions WMS</span>
      </div>
      <h4 class="fw-bold mb-1">Đăng nhập</h4>
      <p class="text-secondary mb-4">Chào mừng trở lại! Vui lòng đăng nhập để tiếp tục.</p>
      <?php if ($msg && isset($messages[$msg])): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($messages[$msg]) ?></div>
      <?php endif; ?>
      <form method="post" action="/login">
        <?= Csrf::field() ?>
        <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
        <div class="mb-3">
          <label class="form-label fw-medium">Tên đăng nhập</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" name="username" required autofocus placeholder="Nhập tên đăng nhập">
          </div>
        </div>
        <div class="mb-4">
          <label class="form-label fw-medium">Mật khẩu</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" name="password" required placeholder="Nhập mật khẩu">
          </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold"><i class="bi bi-box-arrow-in-right me-1"></i>Đăng nhập</button>
      </form>
      <div class="wms-login-hint mt-4">
        <div class="fw-semibold small mb-1"><i class="bi bi-info-circle me-1"></i>Tài khoản demo</div>
        <div class="small text-secondary">admin / password (Super Admin) · admin_hcm / password (Branch Admin) · staff_nt / password (Staff)</div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
