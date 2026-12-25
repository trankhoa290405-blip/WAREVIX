<?php
$user = current_user();
$pageTitle = $pageTitle ?? 'Dashboard';
$activePage = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');
$notifications = get_notifications($pdo);
$notifCount = count($notifications);
$flash = get_flash();

$navGroups = [
    'TỔNG QUAN' => [
        ['href' => 'dashboard.php', 'icon' => 'bi-grid-1x2-fill', 'label' => 'Dashboard', 'match' => ['dashboard.php']],
    ],
    'KHO HÀNG' => [
        ['href' => 'products.php',  'icon' => 'bi-box-seam',         'label' => 'Sản phẩm',   'match' => ['products.php', 'product_form.php']],
        ['href' => 'inventory.php', 'icon' => 'bi-layers',           'label' => 'Tồn kho',    'match' => ['inventory.php']],
        ['href' => 'inbound.php',   'icon' => 'bi-box-arrow-in-down','label' => 'Nhập kho',   'match' => ['inbound.php', 'inbound_form.php']],
        ['href' => 'outbound.php',  'icon' => 'bi-box-arrow-up',     'label' => 'Xuất kho',   'match' => ['outbound.php', 'outbound_form.php']],
        ['href' => 'transfers.php', 'icon' => 'bi-arrow-left-right', 'label' => 'Chuyển kho', 'match' => ['transfers.php', 'transfer_form.php']],
    ],
    'DANH MỤC & ĐỐI TÁC' => [
        ['href' => 'categories.php','icon' => 'bi-tags',             'label' => 'Danh mục',     'match' => ['categories.php'], 'show' => has_permission('partners.manage') || is_branch_admin()],
        ['href' => 'branches.php',  'icon' => 'bi-buildings',        'label' => 'Chi nhánh',    'match' => ['branches.php'],   'show' => is_super_admin()],
        ['href' => 'suppliers.php', 'icon' => 'bi-truck',            'label' => 'Nhà cung cấp', 'match' => ['suppliers.php'],  'show' => has_permission('partners.manage') || is_branch_admin() || has_permission('inbound.create')],
        ['href' => 'customers.php', 'icon' => 'bi-people',           'label' => 'Khách hàng',   'match' => ['customers.php'],  'show' => has_permission('partners.manage') || is_branch_admin() || has_permission('outbound.create')],
    ],
    'HỆ THỐNG' => [
        ['href' => 'reports.php',   'icon' => 'bi-bar-chart-line',   'label' => 'Báo cáo & thống kê', 'match' => ['reports.php'], 'show' => has_permission('reports.view')],
        ['href' => 'users.php',     'icon' => 'bi-shield-check',     'label' => 'Tài khoản & phân quyền', 'match' => ['users.php'], 'show' => is_super_admin()],
    ],
];

$initials = '';
foreach (preg_split('/\s+/', trim($user['full_name'] ?? 'U')) as $part) {
    if ($part !== '') $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
$initials = mb_substr($initials, -2);
$currentUri = basename($_SERVER['REQUEST_URI'] ?? 'dashboard.php');
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($pageTitle) ?> · PLT SOLUTIONS WMS</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
  <?php if (!empty($loadCharts)): ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <?php endif; ?>
  <?php if (!empty($loadExcel)): ?>
  <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
  <?php endif; ?>
</head>
<body>
<div class="wms-shell">
  <!-- Mobile Backdrop -->
  <div class="wms-sidebar-backdrop" id="sidebarBackdrop"></div>

  <!-- Fixed Left Navy Sidebar -->
  <aside class="wms-sidebar" id="wmsSidebar">
    <div class="wms-brand">
      <a href="dashboard.php" class="d-flex align-items-center gap-2 text-decoration-none">
        <div class="wms-brand-mark"><i class="bi bi-boxes"></i></div>
        <div>
          <div class="wms-brand-name">PLT SOLUTIONS </div>
          <div class="wms-brand-sub">Enterprise WMS</div>
        </div>
      </a>
      <button type="button" class="btn btn-sm text-white-50 d-lg-none" id="sidebarCloseBtn" aria-label="Đóng menu">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>

    <nav class="wms-nav">
      <?php foreach ($navGroups as $groupLabel => $items):
        $visibleItems = array_filter($items, fn($it) => !array_key_exists('show', $it) || $it['show']);
        if (!$visibleItems) continue;
      ?>
        <div class="wms-nav-group"><?= h($groupLabel) ?></div>
        <?php foreach ($visibleItems as $it):
          $isActive = in_array($activePage, $it['match'], true);
        ?>
          <a href="<?= h($it['href']) ?>" class="wms-nav-link <?= $isActive ? 'active' : '' ?>">
            <i class="bi <?= h($it['icon']) ?>"></i>
            <span><?= h($it['label']) ?></span>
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
            <div class="text-white fw-semibold text-truncate" style="font-size:13px;">
              <?= h($user['branch_name'] ?? 'Toàn hệ thống') ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </aside>

  <!-- Main Content Area -->
  <div class="wms-main">
    <!-- Sticky Top Header -->
    <header class="wms-topbar">
      <div class="d-flex align-items-center gap-3 flex-grow-1 min-w-0">
        <button type="button" class="btn btn-icon d-lg-none" id="sidebarToggleBtn" aria-label="Mở menu">
          <i class="bi bi-list fs-5"></i>
        </button>

        <form action="products.php" method="get" class="wms-global-search d-none d-md-flex">
          <i class="bi bi-search"></i>
          <input type="text" name="q" placeholder="Tìm nhanh SKU, tên sản phẩm..." autocomplete="off">
        </form>
      </div>

      <div class="d-flex align-items-center gap-2 gap-sm-3">
        <span class="wms-scope-pill d-none d-sm-inline-flex">
          <i class="bi bi-geo-alt-fill text-primary"></i>
          <span><?= h($user['branch_name'] ?? 'Toàn hệ thống') ?></span>
        </span>

        <!-- Notifications Dropdown -->
        <div class="dropdown">
          <button class="btn btn-icon position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Thông báo">
            <i class="bi bi-bell fs-5"></i>
            <?php if ($notifCount > 0): ?>
              <span class="wms-notif-dot"><?= $notifCount ?></span>
            <?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end wms-notif-menu p-0">
            <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
              <span class="fw-semibold">Thông báo hệ thống</span>
              <span class="wms-badge badge-soft-primary"><?= $notifCount ?> mục</span>
            </div>
            <div class="wms-notif-list">
              <?php if ($notifications): foreach ($notifications as $n): ?>
                <a href="<?= h($n['url']) ?>" class="wms-notif-item">
                  <div class="wms-notif-icon <?= h($n['bg']) ?>"><i class="bi <?= h($n['icon']) ?>"></i></div>
                  <div class="min-w-0">
                    <div class="fw-semibold text-dark small"><?= h($n['title']) ?></div>
                    <div class="text-secondary" style="font-size:12px;"><?= h($n['sub']) ?></div>
                  </div>
                </a>
              <?php endforeach; else: ?>
                <div class="p-4 text-center text-secondary small">
                  <i class="bi bi-check2-circle fs-4 d-block mb-1 text-success"></i>
                  Không có cảnh báo mới
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Account Dropdown -->
        <div class="dropdown">
          <button class="wms-user-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="wms-avatar"><?= h($initials) ?></span>
            <span class="d-none d-md-flex flex-column text-start lh-sm">
              <span class="fw-semibold text-dark" style="font-size:13px;"><?= h($user['full_name'] ?? '') ?></span>
              <span class="text-secondary" style="font-size:11px;"><?= h(role_label($user['role'] ?? 'staff')) ?></span>
            </span>
            <i class="bi bi-chevron-down text-secondary small d-none d-md-inline"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end wms-dropdown">
            <li class="px-3 py-2 border-bottom">
              <div class="fw-semibold small"><?= h($user['full_name'] ?? '') ?></div>
              <div class="text-secondary" style="font-size:12px;">@<?= h($user['username'] ?? '') ?> · <?= h(role_label($user['role'] ?? 'staff')) ?></div>
            </li>
            <li>
              <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#changeOwnPasswordModal">
                <i class="bi bi-key me-2 text-primary"></i>Đổi mật khẩu
              </button>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item text-danger" href="logout.php">
                <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
              </a>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <!-- Page Content -->
    <main class="wms-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?> alert-dismissible fade show wms-alert mb-3" role="alert">
          <i class="bi <?= $flash['type'] === 'success' ? 'bi-check-circle-fill' : ($flash['type'] === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill') ?> me-2"></i>
          <?= h($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>
