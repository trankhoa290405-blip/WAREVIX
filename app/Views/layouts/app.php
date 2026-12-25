<?php
use App\Core\Auth;
use App\Core\Csrf;

$user = Auth::user();
$pageTitle = $pageTitle ?? 'Dashboard';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$notifications = get_notifications($pdo ?? \App\Core\Database::pdo());
$notifCount = count($notifications) + unread_notifications_count();
$flash = get_flash();
$activeBranchId = Auth::activeBranchId();
$pdoMain = $pdo ?? \App\Core\Database::pdo();
$allBranches = [];
try { $allBranches = $pdoMain->query("SELECT branch_id, branch_name FROM branches WHERE is_active = 1 ORDER BY branch_name")->fetchAll(); } catch (Throwable) {}

$navGroups = [
    'TỔNG QUAN' => [
        ['href' => '/dashboard', 'icon' => 'bi-grid-1x2-fill', 'label' => 'Dashboard', 'match' => ['/dashboard']],
    ],
    'KHO HÀNG' => [
        ['href' => '/products', 'icon' => 'bi-box-seam', 'label' => 'Sản phẩm', 'match' => ['/products']],
        ['href' => '/inventory', 'icon' => 'bi-layers', 'label' => 'Tồn kho', 'match' => ['/inventory']],
        ['href' => '/inbound', 'icon' => 'bi-box-arrow-in-down', 'label' => 'Nhập kho', 'match' => ['/inbound']],
        ['href' => '/outbound', 'icon' => 'bi-box-arrow-up', 'label' => 'Xuất kho', 'match' => ['/outbound']],
        ['href' => '/transfers', 'icon' => 'bi-arrow-left-right', 'label' => 'Chuyển kho', 'match' => ['/transfers']],
        ['href' => '/returns', 'icon' => 'bi-arrow-return-left', 'label' => 'Trả hàng', 'match' => ['/returns'], 'show' => Auth::hasPermission('returns.manage')],
        ['href' => '/stocktakes', 'icon' => 'bi-clipboard-check', 'label' => 'Kiểm kê', 'match' => ['/stocktakes'], 'show' => Auth::hasPermission('stocktake.manage')],
    ],
    'DANH MỤC & ĐỐI TÁC' => [
        ['href' => '/categories', 'icon' => 'bi-tags', 'label' => 'Danh mục', 'match' => ['/categories'], 'show' => Auth::hasPermission('partners.manage') || Auth::isBranchAdmin()],
        ['href' => '/branches', 'icon' => 'bi-buildings', 'label' => 'Chi nhánh', 'match' => ['/branches'], 'show' => Auth::isSuperAdmin()],
        ['href' => '/warehouses', 'icon' => 'bi-house-door', 'label' => 'Kho hàng', 'match' => ['/warehouses'], 'show' => Auth::hasPermission('warehouse.manage') || Auth::isSuperAdmin()],
        ['href' => '/locations', 'icon' => 'bi-geo-alt', 'label' => 'Vị trí lưu trữ', 'match' => ['/locations'], 'show' => Auth::hasPermission('warehouse.manage') || Auth::isSuperAdmin()],
        ['href' => '/suppliers', 'icon' => 'bi-truck', 'label' => 'Nhà cung cấp', 'match' => ['/suppliers']],
        ['href' => '/customers', 'icon' => 'bi-people', 'label' => 'Khách hàng', 'match' => ['/customers']],
    ],
    'HỆ THỐNG' => [
        ['href' => '/reports', 'icon' => 'bi-bar-chart-line', 'label' => 'Báo cáo & thống kê', 'match' => ['/reports'], 'show' => Auth::hasPermission('reports.view')],
        ['href' => '/users', 'icon' => 'bi-shield-check', 'label' => 'Nhân viên & phân quyền', 'match' => ['/users'], 'show' => Auth::isSuperAdmin() || Auth::hasPermission('users.manage')],
        ['href' => '/support', 'icon' => 'bi-headset', 'label' => 'Support Tickets', 'match' => ['/support'], 'show' => Auth::hasPermission('support.view')],
        ['href' => '/audit', 'icon' => 'bi-journal-text', 'label' => 'Nhật ký hệ thống', 'match' => ['/audit'], 'show' => Auth::hasPermission('audit.view')],
    ],
];

$initials = '';
foreach (preg_split('/\s+/', trim($user['full_name'] ?? 'U')) as $part) {
    if ($part !== '') $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
$initials = mb_substr($initials, -2);
$currentUri = $_SERVER['REQUEST_URI'] ?? '/dashboard';
$isActive = function (array $match) use ($path): bool {
    foreach ($match as $m) {
        if ($path === $m || str_starts_with($path, rtrim($m, '/') . '/')) return true;
    }
    return false;
};
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
  <title><?= e($pageTitle) ?> · plt solutions WMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="/assets/css/style.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
  <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
</head>
<body>
<div class="wms-shell">
  <div class="wms-sidebar-backdrop" id="sidebarBackdrop"></div>

  <aside class="wms-sidebar" id="wmsSidebar">
    <div class="wms-brand">
      <a href="/dashboard" class="d-flex align-items-center gap-2 text-decoration-none">
        <div class="wms-brand-mark"><i class="bi bi-boxes"></i></div>
        <div>
          <div class="wms-brand-name">plt solutions</div>
          <div class="wms-brand-sub">Advanced Enterprise WMS</div>
        </div>
      </a>
      <button type="button" class="btn btn-sm text-white-50 d-lg-none" id="sidebarCloseBtn" aria-label="Đóng menu"><i class="bi bi-x-lg"></i></button>
    </div>

    <nav class="wms-nav">
      <?php foreach ($navGroups as $groupLabel => $items):
        $visibleItems = array_filter($items, fn($it) => !array_key_exists('show', $it) || $it['show']);
        if (!$visibleItems) continue; ?>
        <div class="wms-nav-group"><?= e($groupLabel) ?></div>
        <?php foreach ($visibleItems as $it): ?>
          <a href="<?= e($it['href']) ?>" class="wms-nav-link <?= $isActive($it['match']) ? 'active' : '' ?>">
            <i class="bi <?= e($it['icon']) ?>"></i><span><?= e($it['label']) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>

    <div class="wms-sidebar-footer">
      <div class="wms-branch-card">
        <div class="d-flex align-items-center gap-2">
          <div class="wms-branch-dot"></div>
          <div class="min-w-0">
            <div class="small text-white-50" style="font-size:11px;">Phạm vi làm việc</div>
            <div class="text-white fw-semibold text-truncate" style="font-size:13px;"><?= e(Auth::activeBranchLabel()) ?></div>
          </div>
        </div>
      </div>
    </div>
  </aside>

  <div class="wms-main">
    <header class="wms-topbar">
      <div class="d-flex align-items-center gap-3 flex-grow-1 min-w-0">
        <button type="button" class="btn btn-icon d-lg-none" id="sidebarToggleBtn" aria-label="Mở menu"><i class="bi bi-list fs-5"></i></button>
        <form action="/products" method="get" class="wms-global-search d-none d-md-flex">
          <i class="bi bi-search"></i>
          <input type="text" name="q" placeholder="Tìm nhanh SKU, tên sản phẩm..." autocomplete="off">
        </form>
      </div>

      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <?php if (Auth::isSuperAdmin()): ?>
          <form method="post" action="/switch-branch" class="d-none d-md-flex align-items-center gap-1" id="branchSwitchForm">
            <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
            <input type="hidden" name="action" value="switch_branch">
            <i class="bi bi-geo-alt-fill text-primary"></i>
            <select name="branch_id" class="form-select form-select-sm" style="min-width:170px" onchange="this.form.submit()" aria-label="Chuyển chi nhánh">
              <option value="all" <?= $activeBranchId === null ? 'selected' : '' ?>>Toàn hệ thống</option>
              <?php foreach ($allBranches as $b): ?>
                <option value="<?= (int)$b['branch_id'] ?>" <?= $activeBranchId === (int)$b['branch_id'] ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
        <?php else: ?>
          <span class="wms-scope-pill d-none d-sm-inline-flex"><i class="bi bi-geo-alt-fill text-primary"></i><span><?= e($user['branch_name'] ?? 'Toàn hệ thống') ?></span></span>
        <?php endif; ?>

        <button type="button" class="btn btn-icon" id="scannerOpenBtn" title="Quét mã Barcode/QR" aria-label="Quét mã"><i class="bi bi-upc-scan fs-5"></i></button>

        <div class="dropdown">
          <button class="btn btn-icon position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Thông báo">
            <i class="bi bi-bell fs-5"></i>
            <?php if ($notifCount > 0): ?><span class="wms-notif-dot"><?= $notifCount > 99 ? '99+' : $notifCount ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end wms-notif-menu p-0">
            <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
              <span class="fw-semibold">Thông báo hệ thống</span>
              <a href="/notifications" class="small text-decoration-none">Xem tất cả</a>
            </div>
            <div class="wms-notif-list">
              <?php if ($notifications): foreach ($notifications as $n): ?>
                <a href="<?= e($n['url']) ?>" class="wms-notif-item">
                  <div class="wms-notif-icon <?= e($n['bg']) ?>"><i class="bi <?= e($n['icon']) ?>"></i></div>
                  <div class="min-w-0">
                    <div class="fw-semibold text-dark small"><?= e($n['title']) ?></div>
                    <div class="text-secondary" style="font-size:12px;"><?= e($n['sub']) ?></div>
                  </div>
                </a>
              <?php endforeach; else: ?>
                <div class="p-4 text-center text-secondary small"><i class="bi bi-check2-circle fs-4 d-block mb-1 text-success"></i>Không có cảnh báo mới</div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div class="dropdown">
          <button class="wms-user-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="wms-avatar"><?= e($initials) ?></span>
            <span class="d-none d-md-flex flex-column text-start lh-sm">
              <span class="fw-semibold text-dark" style="font-size:13px;"><?= e($user['full_name'] ?? '') ?></span>
              <span class="text-secondary" style="font-size:11px;"><?= e(role_label($user['role'] ?? 'staff')) ?></span>
            </span>
            <i class="bi bi-chevron-down text-secondary small d-none d-md-inline"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end wms-dropdown">
            <li class="px-3 py-2 border-bottom">
              <div class="fw-semibold small"><?= e($user['full_name'] ?? '') ?></div>
              <div class="text-secondary" style="font-size:12px;">@<?= e($user['username'] ?? '') ?> · <?= e(role_label($user['role'] ?? 'staff')) ?></div>
            </li>
            <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#changeOwnPasswordModal"><i class="bi bi-key me-2 text-primary"></i>Đổi mật khẩu</button></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="/logout" class="m-0"><?= Csrf::field() ?>
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Đăng xuất</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="wms-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show wms-alert mb-3" role="alert">
          <i class="bi <?= $flash['type'] === 'success' ? 'bi-check-circle-fill' : ($flash['type'] === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill') ?> me-2"></i>
          <?= e($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>
      <?= $__content ?? '' ?>
    </main>

    <footer class="wms-footer">
      <span>© <?= date('Y') ?> <strong>plt solutions</strong> — Advanced Enterprise WMS</span>
      <span class="d-none d-sm-inline">Phiên bản 3.0 · MVC · Dữ liệu đồng bộ thời gian thực</span>
    </footer>
  </div>
</div>

<!-- Self Change Password Modal -->
<div class="modal fade" id="changeOwnPasswordModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content wms-modal" method="post" action="/account/password">
      <?= Csrf::field() ?>
      <input type="hidden" name="redirect" value="<?= e($currentUri) ?>">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-key text-primary me-2"></i>Đổi mật khẩu tài khoản</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label fw-medium">Mật khẩu hiện tại *</label><input type="password" class="form-control" name="current_password" required></div>
        <div class="mb-3"><label class="form-label fw-medium">Mật khẩu mới * <span class="text-secondary small">(tối thiểu 8 ký tự)</span></label><input type="password" class="form-control" name="new_password" minlength="8" required></div>
        <div class="mb-0"><label class="form-label fw-medium">Xác nhận mật khẩu mới *</label><input type="password" class="form-control" name="confirm_password" minlength="8" required></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Cập nhật mật khẩu</button>
      </div>
    </form>
  </div>
</div>

<!-- Barcode / QR Scanner Modal -->
<div class="modal fade" id="scannerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content wms-modal">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-upc-scan text-primary me-2"></i>Quét Barcode / QR</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-medium">Máy quét USB (keyboard wedge) hoặc nhập tay</label>
          <div class="input-group">
            <input type="text" class="form-control" id="scannerManualInput" placeholder="Quét hoặc nhập mã SP..." autocomplete="off">
            <button class="btn btn-primary" type="button" id="scannerLookupBtn">Tìm sản phẩm</button>
          </div>
        </div>
        <div id="scannerCamera" style="width:100%"></div>
        <div id="scannerResult" class="mt-3"></div>
      </div>
    </div>
  </div>
</div>

<!-- Support Chat Widget -->
<div class="wms-chat-widget">
  <button type="button" class="wms-chat-fab" id="chatFab" aria-label="Mở hỗ trợ">
    <i class="bi bi-chat-dots-fill"></i>
    <span class="wms-chat-badge d-none" id="chatBadge">!</span>
  </button>
  <div class="wms-chat-panel d-none" id="chatPanel">
    <div class="wms-chat-header">
      <div><div class="fw-bold">Hỗ trợ plt solutions</div><div class="small opacity-75">Chúng tôi luôn sẵn sàng hỗ trợ</div></div>
      <button type="button" class="btn btn-sm text-white" id="chatCloseBtn"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="wms-chat-body" id="chatBody">
      <div class="text-center text-secondary small py-4" id="chatListView">
        <div class="spinner-border spinner-border-sm"></div> Đang tải...
      </div>
    </div>
  </div>
</div>

<script>window.WMS_CSRF = <?= json_encode(Csrf::token()) ?>; window.WMS_USER_ID = <?= (int)Auth::id() ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="/assets/js/app.js"></script>
</body>
</html>
