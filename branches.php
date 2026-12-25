<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['branch_id'] ?? 0);

    try {
        if ($action === 'save') {
            $code = strtoupper(trim($_POST['branch_code'] ?? ''));
            $name = trim($_POST['branch_name'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $manager = trim($_POST['manager_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            if ($code === '' || $name === '') throw new RuntimeException('Mã và tên chi nhánh là bắt buộc.');

            $pdo->beginTransaction();
            if ($id > 0) {
                $pdo->prepare("UPDATE branches SET branch_code=?, branch_name=?, address=?, manager_name=?, phone=? WHERE branch_id=?")
                    ->execute([$code, $name, $address, $manager, $phone, $id]);
                set_flash('success', "Đã cập nhật chi nhánh {$name}.");
            } else {
                $pdo->prepare("INSERT INTO branches (branch_code, branch_name, address, manager_name, phone, is_active) VALUES (?, ?, ?, ?, ?, 1)")
                    ->execute([$code, $name, $address, $manager, $phone]);
                $newBid = (int)$pdo->lastInsertId();
                $products = $pdo->query("SELECT product_id, default_min_qty FROM products WHERE is_active = 1")->fetchAll();
                $ins = $pdo->prepare("INSERT IGNORE INTO inventory (product_id, branch_id, quantity, min_quantity) VALUES (?, ?, 0, ?)");
                foreach ($products as $p) $ins->execute([(int)$p['product_id'], $newBid, (int)$p['default_min_qty']]);
                set_flash('success', "Đã thêm chi nhánh {$name} và khởi tạo dữ liệu tồn kho.");
            }
            $pdo->commit();
        } elseif ($action === 'toggle' && $id > 0) {
            $newState = (int)($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE branches SET is_active=? WHERE branch_id=?")->execute([$newState, $id]);
            set_flash('success', $newState ? 'Đã kích hoạt lại chi nhánh.' : 'Đã ngừng hoạt động chi nhánh.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', 'Không lưu được chi nhánh (mã chi nhánh có thể đã tồn tại).');
    }
    header('Location: branches.php');
    exit;
}

$rows = $pdo->query("SELECT b.*,
                            COUNT(DISTINCT CASE WHEN p.is_active=1 THEN i.product_id END) AS sku_count,
                            COALESCE(SUM(CASE WHEN p.is_active=1 THEN i.quantity ELSE 0 END), 0) AS total_units
                     FROM branches b
                     LEFT JOIN inventory i ON i.branch_id = b.branch_id
                     LEFT JOIN products p ON p.product_id = i.product_id
                     GROUP BY b.branch_id
                     ORDER BY b.branch_name")->fetchAll();

$pageTitle = 'Quản lý chi nhánh';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý chi nhánh</h1>
    <p class="wms-page-sub">Thông tin kho bãi, người quản lý, số lượng SKU và tổng tồn kho từng chi nhánh.</p>
  </div>
  <button class="btn btn-primary" onclick="openBranchModal()"><i class="bi bi-plus-lg me-1"></i>Thêm chi nhánh</button>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã</th>
          <th>Tên chi nhánh</th>
          <th>Địa chỉ</th>
          <th>Người quản lý</th>
          <th class="text-end">Số sản phẩm</th>
          <th class="text-end">Tổng tồn kho</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><span class="wms-badge badge-soft-primary"><?= h($r['branch_code']) ?></span></td>
            <td class="fw-semibold text-dark"><?= h($r['branch_name']) ?></td>
            <td class="small text-secondary"><?= h($r['address'] ?: '—') ?></td>
            <td>
              <div class="fw-medium"><?= h($r['manager_name'] ?: '—') ?></div>
              <?php if ($r['phone']): ?><div class="small text-secondary"><?= h($r['phone']) ?></div><?php endif; ?>
            </td>
            <td class="text-end"><?= format_number($r['sku_count']) ?> SKU</td>
            <td class="text-end fw-bold text-dark"><?= format_number($r['total_units']) ?></td>
            <td>
              <?= (int)$r['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?>
            </td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-primary"
                onclick='openBranchModal(<?= json_encode($r, JSON_UNESCAPED_UNICODE) ?>)'>
                <i class="bi bi-pencil-square"></i> Sửa
              </button>
              <form method="post" class="d-inline" onsubmit="return confirm('Đổi trạng thái chi nhánh <?= h($r['branch_name']) ?>?');">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="branch_id" value="<?= (int)$r['branch_id'] ?>">
                <input type="hidden" name="new_state" value="<?= (int)$r['is_active'] ? 0 : 1 ?>">
                <button class="btn btn-sm <?= (int)$r['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                  <?= (int)$r['is_active'] ? 'Ngừng' : 'Mở lại' ?>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Branch Modal -->
<div class="modal fade" id="branchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="branch_id" id="bId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="bModalTitle">Thêm chi nhánh mới</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label fw-medium">Mã chi nhánh *</label>
            <input type="text" class="form-control text-uppercase" name="branch_code" id="bCode" placeholder="vd: DN" required>
          </div>
          <div class="col-md-8">
            <label class="form-label fw-medium">Tên chi nhánh *</label>
            <input type="text" class="form-control" name="branch_name" id="bName" placeholder="vd: Đà Nẵng" required>
          </div>
          <div class="col-12">
            <label class="form-label fw-medium">Địa chỉ</label>
            <input type="text" class="form-control" name="address" id="bAddress" placeholder="Số nhà, đường, quận/huyện, tỉnh/TP">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Người quản lý</label>
            <input type="text" class="form-control" name="manager_name" id="bManager" placeholder="Họ tên trưởng kho">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Số điện thoại</label>
            <input type="text" class="form-control" name="phone" id="bPhone" placeholder="09xx xxx xxx">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Lưu chi nhánh</button>
      </div>
    </form>
  </div>
</div>

<script>
function openBranchModal(b) {
  document.getElementById('bId').value = b ? b.branch_id : 0;
  document.getElementById('bCode').value = b ? b.branch_code : '';
  document.getElementById('bName').value = b ? b.branch_name : '';
  document.getElementById('bAddress').value = b ? (b.address || '') : '';
  document.getElementById('bManager').value = b ? (b.manager_name || '') : '';
  document.getElementById('bPhone').value = b ? (b.phone || '') : '';
  document.getElementById('bModalTitle').textContent = b ? 'Chỉnh sửa chi nhánh' : 'Thêm chi nhánh mới';
  new bootstrap.Modal(document.getElementById('branchModal')).show();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
