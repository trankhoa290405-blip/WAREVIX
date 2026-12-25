<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

$isSA = is_super_admin();
$bid = user_branch_id();
$canAdjust = has_permission('inventory.adjust');

// Handle Stock Adjustment with Mandatory Reason
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'adjust') {
    require_permission('inventory.adjust');
    verify_csrf();

    $productId = (int)($_POST['product_id'] ?? 0);
    $branchId = $isSA ? (int)($_POST['branch_id'] ?? 0) : (int)$bid;
    $mode = $_POST['adjust_mode'] ?? 'set';
    $amount = (int)($_POST['amount'] ?? 0);
    $newMin = max(0, (int)($_POST['min_quantity'] ?? 0));
    $reason = trim($_POST['reason'] ?? '');

    if ($productId <= 0 || $branchId <= 0) {
        set_flash('danger', 'Sản phẩm hoặc chi nhánh không hợp lệ.');
    } elseif ($reason === '') {
        set_flash('danger', 'Vui lòng nhập lý do điều chỉnh tồn kho.');
    } else {
        try {
            $pdo->beginTransaction();
            ensure_inventory_row($pdo, $productId, $branchId);
            $st = $pdo->prepare("SELECT inventory_id, quantity FROM inventory WHERE product_id = ? AND branch_id = ? FOR UPDATE");
            $st->execute([$productId, $branchId]);
            $inv = $st->fetch();
            $before = (int)$inv['quantity'];
            $after = $mode === 'delta' ? ($before + $amount) : $amount;

            if ($after < 0) {
                throw new RuntimeException("Không thể điều chỉnh xuống số lượng âm (tồn hiện tại: {$before}).");
            }

            $delta = $after - $before;
            $pdo->prepare("UPDATE inventory SET quantity = ?, min_quantity = ? WHERE inventory_id = ?")
                ->execute([$after, $newMin, (int)$inv['inventory_id']]);

            if ($delta !== 0) {
                $refCode = 'DC-' . date('Ymd-His');
                record_movement($pdo, $productId, $branchId, 'adjustment', $delta, $before, $after, 'adjustment', null, $refCode, $reason, (int)current_user()['user_id']);
            }
            $pdo->commit();
            set_flash('success', "Đã cập nhật tồn kho thành {$after} (mức tối thiểu: {$newMin}).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', $e->getMessage());
        }
    }
    header('Location: inventory.php' . ($isSA && $branchId ? '?branch_id=' . $branchId : ''));
    exit;
}

$tab = $_GET['tab'] ?? 'stock';
if (!in_array($tab, ['stock', 'history'], true)) $tab = 'stock';

$branchFilter = $isSA ? (int)($_GET['branch_id'] ?? 0) : (int)$bid;
$catFilter = (int)($_GET['category_id'] ?? 0);
$statusFilter = $_GET['status'] ?? 'all';
$mTypeFilter = $_GET['mtype'] ?? 'all';
$q = trim($_GET['q'] ?? '');

$branches = $pdo->query("SELECT branch_id, branch_code, branch_name FROM branches WHERE is_active = 1 ORDER BY branch_name")->fetchAll();
$categories = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetchAll();

// Summary counters
$sumSql = "SELECT COUNT(*) total_rows,
                  SUM(CASE WHEN i.quantity = 0 THEN 1 ELSE 0 END) out_cnt,
                  SUM(CASE WHEN i.quantity > 0 AND i.quantity <= i.min_quantity THEN 1 ELSE 0 END) low_cnt,
                  SUM(CASE WHEN i.quantity > i.min_quantity THEN 1 ELSE 0 END) ok_cnt,
                  COALESCE(SUM(i.quantity),0) total_units
           FROM inventory i JOIN products p ON p.product_id = i.product_id
           WHERE p.is_active = 1" . ($branchFilter > 0 ? " AND i.branch_id = {$branchFilter}" : '');
$summary = $pdo->query($sumSql)->fetch() ?: ['total_rows'=>0,'out_cnt'=>0,'low_cnt'=>0,'ok_cnt'=>0,'total_units'=>0];

$stockRows = [];
$historyRows = [];

if ($tab === 'stock') {
    $params = [];
    $sql = "SELECT i.inventory_id, i.product_id, i.branch_id, i.quantity, i.min_quantity, i.updated_at,
                   p.sku, p.product_name, p.unit, p.image_path, c.category_name, b.branch_name, b.branch_code
            FROM inventory i
            JOIN products p ON p.product_id = i.product_id
            JOIN branches b ON b.branch_id = i.branch_id
            LEFT JOIN categories c ON c.category_id = p.category_id
            WHERE p.is_active = 1";
    if ($branchFilter > 0) { $sql .= " AND i.branch_id = ?"; $params[] = $branchFilter; }
    if ($catFilter > 0) { $sql .= " AND p.category_id = ?"; $params[] = $catFilter; }
    if ($statusFilter === 'ok') $sql .= " AND i.quantity > i.min_quantity";
    elseif ($statusFilter === 'low') $sql .= " AND i.quantity <= i.min_quantity";
    elseif ($statusFilter === 'low_only') $sql .= " AND i.quantity > 0 AND i.quantity <= i.min_quantity";
    elseif ($statusFilter === 'out') $sql .= " AND i.quantity = 0";
    if ($q !== '') { $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ?)"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; }
    $sql .= " ORDER BY (i.quantity = 0) DESC, (i.quantity <= i.min_quantity) DESC, b.branch_name, p.product_name LIMIT 500";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $stockRows = $st->fetchAll();
} else {
    $params = [];
    $sql = "SELECT m.*, p.sku, p.product_name, p.unit, b.branch_name, u.full_name
            FROM inventory_movements m
            JOIN products p ON p.product_id = m.product_id
            JOIN branches b ON b.branch_id = m.branch_id
            LEFT JOIN users u ON u.user_id = m.created_by
            WHERE 1=1";
    if ($branchFilter > 0) { $sql .= " AND m.branch_id = ?"; $params[] = $branchFilter; }
    if (in_array($mTypeFilter, ['inbound','outbound','transfer_out','transfer_in','adjustment'], true)) {
        $sql .= " AND m.movement_type = ?"; $params[] = $mTypeFilter;
    }
    if ($q !== '') {
        $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ? OR m.ref_code LIKE ? OR m.reason LIKE ?)";
        $params[] = "%{$q}%"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; $params[] = "%{$q}%";
    }
    $sql .= " ORDER BY m.created_at DESC, m.movement_id DESC LIMIT 300";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $historyRows = $st->fetchAll();
}

$pageTitle = 'Quản lý tồn kho';
$loadExcel = true;
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý tồn kho</h1>
    <p class="wms-page-sub">Theo dõi tồn thực tế, mức tối thiểu, cảnh báo hết hàng và lịch sử biến động.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-success" onclick="wmsExportTable('<?= $tab === 'stock' ? 'invStockTable' : 'invHistoryTable' ?>','<?= $tab === 'stock' ? 'ton_kho_chi_nhanh.xlsx' : 'lich_su_bien_dong.xlsx' ?>')">
      <i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel
    </button>
  </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3">
    <div class="wms-kpi">
      <div class="wms-kpi-top"><span class="wms-kpi-label">Tổng số lượng tồn</span><span class="wms-kpi-icon icon-blue"><i class="bi bi-layers"></i></span></div>
      <div class="wms-kpi-value"><?= format_number($summary['total_units']) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="wms-kpi">
      <div class="wms-kpi-top"><span class="wms-kpi-label">Tồn an toàn</span><span class="wms-kpi-icon icon-green"><i class="bi bi-check-circle"></i></span></div>
      <div class="wms-kpi-value text-success"><?= format_number($summary['ok_cnt']) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="wms-kpi">
      <div class="wms-kpi-top"><span class="wms-kpi-label">Sắp hết hàng</span><span class="wms-kpi-icon icon-amber"><i class="bi bi-exclamation-triangle"></i></span></div>
      <div class="wms-kpi-value text-warning"><?= format_number($summary['low_cnt']) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="wms-kpi">
      <div class="wms-kpi-top"><span class="wms-kpi-label">Hết kho</span><span class="wms-kpi-icon icon-red"><i class="bi bi-x-octagon"></i></span></div>
      <div class="wms-kpi-value text-danger"><?= format_number($summary['out_cnt']) ?></div>
    </div>
  </div>
</div>

<!-- Tabs -->
<div class="wms-filter-pills mb-3">
  <a class="wms-pill <?= $tab === 'stock' ? 'active' : '' ?>" href="inventory.php?tab=stock<?= $branchFilter ? '&branch_id=' . $branchFilter : '' ?>">
    <i class="bi bi-boxes"></i>Tồn kho theo chi nhánh
  </a>
  <a class="wms-pill <?= $tab === 'history' ? 'active' : '' ?>" href="inventory.php?tab=history<?= $branchFilter ? '&branch_id=' . $branchFilter : '' ?>">
    <i class="bi bi-clock-history"></i>Lịch sử biến động tồn kho
  </a>
</div>

<!-- Filter Bar -->
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-center" method="get">
    <input type="hidden" name="tab" value="<?= h($tab) ?>">
    <div class="col-md-4">
      <input type="text" class="form-control" name="q" value="<?= h($q) ?>" placeholder="<?= $tab === 'stock' ? 'Tìm SKU hoặc tên sản phẩm...' : 'Tìm SKU, mã phiếu, lý do...' ?>">
    </div>
    <?php if ($isSA): ?>
      <div class="col-md-3">
        <select class="form-select" name="branch_id">
          <option value="0">Tất cả chi nhánh</option>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int)$b['branch_id'] ?>" <?= $branchFilter === (int)$b['branch_id'] ? 'selected' : '' ?>><?= h($b['branch_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <?php if ($tab === 'stock'): ?>
      <div class="col-md-2">
        <select class="form-select" name="category_id">
          <option value="0">Mọi danh mục</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['category_id'] ?>" <?= $catFilter === (int)$c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <select class="form-select" name="status">
          <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Mọi trạng thái</option>
          <option value="ok" <?= $statusFilter === 'ok' ? 'selected' : '' ?>>Bình thường</option>
          <option value="low" <?= $statusFilter === 'low' ? 'selected' : '' ?>>Cảnh báo (≤ tối thiểu)</option>
          <option value="low_only" <?= $statusFilter === 'low_only' ? 'selected' : '' ?>>Sắp hết hàng</option>
          <option value="out" <?= $statusFilter === 'out' ? 'selected' : '' ?>>Hết kho (= 0)</option>
        </select>
      </div>
    <?php else: ?>
      <div class="col-md-3">
        <select class="form-select" name="mtype">
          <option value="all" <?= $mTypeFilter === 'all' ? 'selected' : '' ?>>Tất cả loại biến động</option>
          <option value="inbound" <?= $mTypeFilter === 'inbound' ? 'selected' : '' ?>>Nhập kho</option>
          <option value="outbound" <?= $mTypeFilter === 'outbound' ? 'selected' : '' ?>>Xuất kho</option>
          <option value="transfer_out" <?= $mTypeFilter === 'transfer_out' ? 'selected' : '' ?>>Chuyển đi</option>
          <option value="transfer_in" <?= $mTypeFilter === 'transfer_in' ? 'selected' : '' ?>>Nhận chuyển</option>
          <option value="adjustment" <?= $mTypeFilter === 'adjustment' ? 'selected' : '' ?>>Điều chỉnh</option>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-md-1 d-flex">
      <button class="btn btn-primary w-100">Lọc</button>
    </div>
  </form>
</div>

<?php if ($tab === 'stock'): ?>
<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table" id="invStockTable">
      <thead>
        <tr>
          <th>SKU</th>
          <th>Sản phẩm</th>
          <th>Danh mục</th>
          <th>Chi nhánh</th>
          <th class="text-end">Tồn thực tế</th>
          <th class="text-end">Tồn tối thiểu</th>
          <th>Trạng thái</th>
          <th>Cập nhật</th>
          <?php if ($canAdjust): ?><th class="text-end no-print">Điều chỉnh</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($stockRows as $r):
          $qty = (int)$r['quantity'];
          $min = (int)$r['min_quantity'];
        ?>
          <tr>
            <td class="fw-semibold text-primary"><?= h($r['sku']) ?></td>
            <td class="fw-medium text-dark"><?= h($r['product_name']) ?></td>
            <td><?= h($r['category_name'] ?? '—') ?></td>
            <td><span class="wms-badge badge-soft-slate"><?= h($r['branch_name']) ?></span></td>
            <td class="text-end fw-bold <?= $qty === 0 ? 'text-danger' : ($qty <= $min ? 'text-warning' : 'text-dark') ?>">
              <?= format_number($qty) ?> <span class="fw-normal text-secondary small"><?= h($r['unit']) ?></span>
            </td>
            <td class="text-end text-secondary"><?= format_number($min) ?></td>
            <td>
              <?php if ($qty === 0): ?>
                <span class="wms-badge badge-soft-danger">Hết kho</span>
              <?php elseif ($qty <= $min): ?>
                <span class="wms-badge badge-soft-warning">Sắp hết</span>
              <?php else: ?>
                <span class="wms-badge badge-soft-success">Bình thường</span>
              <?php endif; ?>
            </td>
            <td class="text-secondary small text-nowrap"><?= format_datetime($r['updated_at']) ?></td>
            <?php if ($canAdjust): ?>
              <td class="text-end no-print">
                <button type="button" class="btn btn-sm btn-outline-primary"
                  onclick='openAdjustModal(<?= json_encode([
                    "product_id" => (int)$r["product_id"],
                    "branch_id"  => (int)$r["branch_id"],
                    "sku"        => $r["sku"],
                    "name"       => $r["product_name"],
                    "branch"     => $r["branch_name"],
                    "qty"        => $qty,
                    "min"        => $min,
                    "unit"       => $r["unit"],
                  ], JSON_UNESCAPED_UNICODE) ?>)'>
                  <i class="bi bi-sliders me-1"></i>Điều chỉnh
                </button>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$stockRows): ?>
          <tr><td colspan="<?= $canAdjust ? 9 : 8 ?>" class="text-center text-secondary py-5">Không có dữ liệu tồn kho phù hợp.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php else: ?>
<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table" id="invHistoryTable">
      <thead>
        <tr>
          <th>Thời gian</th>
          <th>Loại biến động</th>
          <th>SKU / Sản phẩm</th>
          <th>Chi nhánh</th>
          <th class="text-end">Thay đổi</th>
          <th class="text-end">Trước → Sau</th>
          <th>Mã tham chiếu</th>
          <th>Lý do / Ghi chú</th>
          <th>Người thực hiện</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($historyRows as $m):
          $meta = movement_type_meta($m['movement_type']);
          $chg = (int)$m['quantity_change'];
        ?>
          <tr>
            <td class="small text-secondary text-nowrap"><?= format_datetime($m['created_at']) ?></td>
            <td><span class="wms-badge <?= $meta['class'] ?>"><i class="bi <?= $meta['icon'] ?>"></i><?= h($meta['label']) ?></span></td>
            <td>
              <div class="fw-semibold text-dark"><?= h($m['product_name']) ?></div>
              <div class="text-secondary small"><?= h($m['sku']) ?></div>
            </td>
            <td><?= h($m['branch_name']) ?></td>
            <td class="text-end fw-bold <?= $chg >= 0 ? 'text-success' : 'text-danger' ?>">
              <?= ($chg >= 0 ? '+' : '') . format_number($chg) ?> <?= h($m['unit']) ?>
            </td>
            <td class="text-end text-nowrap text-secondary"><?= format_number($m['quantity_before']) ?> → <strong class="text-dark"><?= format_number($m['quantity_after']) ?></strong></td>
            <td class="fw-medium text-primary"><?= h($m['ref_code'] ?? '—') ?></td>
            <td class="small"><?= h($m['reason'] ?? '—') ?></td>
            <td class="small text-nowrap"><?= h($m['full_name'] ?? 'Hệ thống') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$historyRows): ?>
          <tr><td colspan="9" class="text-center text-secondary py-5">Chưa có lịch sử biến động tồn kho.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if ($canAdjust): ?>
<!-- Adjust Stock Modal -->
<div class="modal fade" id="adjustModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="adjust">
      <input type="hidden" name="product_id" id="adjProductId">
      <input type="hidden" name="branch_id" id="adjBranchId">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-sliders text-primary me-2"></i>Điều chỉnh tồn kho</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="p-3 bg-light rounded-3 mb-3">
          <div class="fw-bold text-dark" id="adjProdName"></div>
          <div class="small text-secondary"><span id="adjSku"></span> · Chi nhánh: <strong id="adjBranchName"></strong></div>
          <div class="small mt-1">Tồn hiện tại: <strong class="text-primary fs-6" id="adjCurrentQty"></strong></div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label fw-medium">Kiểu điều chỉnh</label>
            <select class="form-select" name="adjust_mode" id="adjMode">
              <option value="set">Đặt tồn thực tế (=)</option>
              <option value="delta">Tăng / giảm (±)</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label fw-medium">Số lượng *</label>
            <input type="number" class="form-control" name="amount" id="adjAmount" required>
          </div>
          <div class="col-12">
            <label class="form-label fw-medium">Mức tồn tối thiểu tại kho này</label>
            <input type="number" class="form-control" name="min_quantity" id="adjMinQty" min="0" required>
          </div>
          <div class="col-12">
            <label class="form-label fw-medium">Lý do điều chỉnh *</label>
            <textarea class="form-control" name="reason" rows="3" required placeholder="vd: Kiểm kê định kỳ, hàng hư hỏng, bù chênh lệch..."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Xác nhận điều chỉnh</button>
      </div>
    </form>
  </div>
</div>

<script>
function openAdjustModal(data) {
  document.getElementById('adjProductId').value = data.product_id;
  document.getElementById('adjBranchId').value = data.branch_id;
  document.getElementById('adjProdName').textContent = data.name;
  document.getElementById('adjSku').textContent = data.sku;
  document.getElementById('adjBranchName').textContent = data.branch;
  document.getElementById('adjCurrentQty').textContent = data.qty + ' ' + data.unit;
  document.getElementById('adjAmount').value = data.qty;
  document.getElementById('adjMinQty').value = data.min;
  document.getElementById('adjMode').value = 'set';
  new bootstrap.Modal(document.getElementById('adjustModal')).show();
}
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
