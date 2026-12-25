<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

$isSA = is_super_admin();
$bid = user_branch_id();
$canCreate = has_permission('inbound.create');
$canApprove = has_permission('inbound.approve');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)current_user()['user_id'];

    try {
        if ($action === 'create') {
            require_permission('inbound.create');
            $branchId = $isSA ? (int)($_POST['branch_id'] ?? 0) : (int)$bid;
            $supplierId = (int)($_POST['supplier_id'] ?? 0) ?: null;
            $orderDate = $_POST['order_date'] ?? date('Y-m-d');
            $note = trim($_POST['note'] ?? '');
            $targetStatus = ($_POST['submit_status'] ?? 'draft') === 'pending' ? 'pending' : 'draft';

            $prodIds = $_POST['product_id'] ?? [];
            $qtys = $_POST['quantity'] ?? [];
            $prices = $_POST['unit_price'] ?? [];

            $items = [];
            $totalAmount = 0;
            for ($i = 0; $i < count($prodIds); $i++) {
                $pid = (int)($prodIds[$i] ?? 0);
                $q = (int)($qtys[$i] ?? 0);
                $p = max(0, (float)($prices[$i] ?? 0));
                if ($pid > 0 && $q > 0) {
                    $line = $q * $p;
                    $totalAmount += $line;
                    $items[] = ['product_id' => $pid, 'quantity' => $q, 'unit_price' => $p, 'line_total' => $line];
                }
            }
            if ($branchId <= 0 || !$items) {
                throw new RuntimeException('Vui lòng chọn chi nhánh và thêm ít nhất 1 sản phẩm với số lượng > 0.');
            }

            $pdo->beginTransaction();
            $code = generate_order_code($pdo, 'inbound_orders', 'order_code', 'PN');
            $st = $pdo->prepare("INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $st->execute([$code, $branchId, $supplierId, $orderDate, $targetStatus, $totalAmount, $note, $uid]);
            $oid = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare("INSERT INTO inbound_items (inbound_id, product_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)");
            foreach ($items as $it) {
                $insItem->execute([$oid, $it['product_id'], $it['quantity'], $it['unit_price'], $it['line_total']]);
            }
            $pdo->commit();
            set_flash('success', "Đã tạo phiếu nhập {$code} (" . ($targetStatus === 'pending' ? 'Chờ duyệt' : 'Nháp') . ").");
        } elseif ($action === 'send_pending') {
            require_permission('inbound.create');
            $oid = (int)($_POST['inbound_id'] ?? 0);
            $sql = "UPDATE inbound_orders SET status='pending' WHERE inbound_id=? AND status='draft'" . ($isSA ? '' : " AND branch_id={$bid}");
            $st = $pdo->prepare($sql);
            $st->execute([$oid]);
            if ($st->rowCount() > 0) set_flash('success', 'Đã gửi phiếu nhập sang trạng thái Chờ duyệt.');
        } elseif ($action === 'approve') {
            require_permission('inbound.approve');
            $oid = (int)($_POST['inbound_id'] ?? 0);
            $pdo->beginTransaction();
            $sql = "SELECT * FROM inbound_orders WHERE inbound_id=? FOR UPDATE";
            $st = $pdo->prepare($sql);
            $st->execute([$oid]);
            $order = $st->fetch();
            if (!$order) throw new RuntimeException('Không tìm thấy phiếu nhập.');
            if (!$isSA && (int)$order['branch_id'] !== (int)$bid) throw new RuntimeException('Bạn không có quyền duyệt phiếu của chi nhánh khác.');
            if (!in_array($order['status'], ['pending', 'draft'], true)) throw new RuntimeException('Phiếu nhập không ở trạng thái có thể duyệt.');

            $itemsSt = $pdo->prepare("SELECT * FROM inbound_items WHERE inbound_id=?");
            $itemsSt->execute([$oid]);
            $items = $itemsSt->fetchAll();
            if (!$items) throw new RuntimeException('Phiếu nhập chưa có dòng sản phẩm nào.');

            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $targetBid = (int)$order['branch_id'];
                $qty = (int)$it['quantity'];
                ensure_inventory_row($pdo, $pid, $targetBid);
                $invSt = $pdo->prepare("SELECT inventory_id, quantity FROM inventory WHERE product_id=? AND branch_id=? FOR UPDATE");
                $invSt->execute([$pid, $targetBid]);
                $inv = $invSt->fetch();
                $before = (int)$inv['quantity'];
                $after = $before + $qty;
                $pdo->prepare("UPDATE inventory SET quantity=? WHERE inventory_id=?")->execute([$after, (int)$inv['inventory_id']]);
                record_movement($pdo, $pid, $targetBid, 'inbound', $qty, $before, $after, 'inbound', $oid, $order['order_code'], 'Nhập kho theo phiếu ' . $order['order_code'], $uid);
            }

            $pdo->prepare("UPDATE inbound_orders SET status='completed', approved_by=?, approved_at=NOW() WHERE inbound_id=?")
                ->execute([$uid, $oid]);
            $pdo->commit();
            set_flash('success', "Đã duyệt và cộng tồn kho cho phiếu nhập {$order['order_code']}.");
        } elseif ($action === 'cancel') {
            $oid = (int)($_POST['inbound_id'] ?? 0);
            $sql = "UPDATE inbound_orders SET status='cancelled' WHERE inbound_id=? AND status IN ('draft','pending')" . ($isSA ? '' : " AND branch_id={$bid}");
            $st = $pdo->prepare($sql);
            $st->execute([$oid]);
            if ($st->rowCount() > 0) set_flash('warning', 'Đã hủy phiếu nhập.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    header('Location: inbound.php');
    exit;
}

$statusFilter = $_GET['status'] ?? 'all';
$branchFilter = $isSA ? (int)($_GET['branch_id'] ?? 0) : (int)$bid;
$q = trim($_GET['q'] ?? '');

$branches = $pdo->query("SELECT branch_id, branch_name FROM branches WHERE is_active=1 ORDER BY branch_name")->fetchAll();
$suppliers = $pdo->query("SELECT supplier_id, supplier_code, company_name FROM suppliers WHERE is_active=1 ORDER BY company_name")->fetchAll();
$products = $pdo->query("SELECT product_id, sku, product_name, unit, cost_price FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll();

$params = [];
$sql = "SELECT io.*, b.branch_name, s.company_name AS supplier_name, u1.full_name AS creator_name, u2.full_name AS approver_name,
               (SELECT COUNT(*) FROM inbound_items ii WHERE ii.inbound_id = io.inbound_id) AS item_count,
               (SELECT COALESCE(SUM(ii.quantity),0) FROM inbound_items ii WHERE ii.inbound_id = io.inbound_id) AS total_qty
        FROM inbound_orders io
        JOIN branches b ON b.branch_id = io.branch_id
        LEFT JOIN suppliers s ON s.supplier_id = io.supplier_id
        LEFT JOIN users u1 ON u1.user_id = io.created_by
        LEFT JOIN users u2 ON u2.user_id = io.approved_by
        WHERE 1=1";
if ($branchFilter > 0) { $sql .= " AND io.branch_id = ?"; $params[] = $branchFilter; }
if (in_array($statusFilter, ['draft','pending','completed','cancelled'], true)) { $sql .= " AND io.status = ?"; $params[] = $statusFilter; }
if ($q !== '') { $sql .= " AND (io.order_code LIKE ? OR s.company_name LIKE ? OR io.note LIKE ?)"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; }
$sql .= " ORDER BY io.created_at DESC, io.inbound_id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($params);
$orders = $st->fetchAll();

// Preload items for detail modal
$itemsByOrder = [];
if ($orders) {
    $ids = array_column($orders, 'inbound_id');
    $in = implode(',', array_map('intval', $ids));
    $itRows = $pdo->query("SELECT ii.*, p.sku, p.product_name, p.unit FROM inbound_items ii JOIN products p ON p.product_id=ii.product_id WHERE ii.inbound_id IN ({$in}) ORDER BY ii.item_id")->fetchAll();
    foreach ($itRows as $ir) $itemsByOrder[(int)$ir['inbound_id']][] = $ir;
}

$pageTitle = 'Quản lý nhập kho';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý nhập kho</h1>
    <p class="wms-page-sub">Quy trình chuẩn: <strong>Nháp</strong> → <strong>Chờ duyệt</strong> → <strong>Đã nhập</strong> (tự động cộng tồn kho).</p>
  </div>
  <?php if ($canCreate): ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createInboundModal">
      <i class="bi bi-plus-lg me-1"></i>Tạo phiếu nhập
    </button>
  <?php endif; ?>
</div>

<!-- Status Pills -->
<div class="wms-filter-pills mb-3">
  <?php foreach (['all'=>'Tất cả','draft'=>'Nháp','pending'=>'Chờ duyệt','completed'=>'Đã nhập','cancelled'=>'Đã hủy'] as $stKey => $stLabel): ?>
    <a class="wms-pill <?= $statusFilter === $stKey ? 'active' : '' ?>" href="inbound.php?status=<?= $stKey ?><?= $branchFilter ? '&branch_id=' . $branchFilter : '' ?>">
      <?= h($stLabel) ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Filter Bar -->
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-center" method="get">
    <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
    <div class="col-md-5">
      <input type="text" class="form-control" name="q" value="<?= h($q) ?>" placeholder="Tìm mã phiếu nhập, nhà cung cấp, ghi chú...">
    </div>
    <?php if ($isSA): ?>
      <div class="col-md-4">
        <select class="form-select" name="branch_id">
          <option value="0">Tất cả chi nhánh</option>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int)$b['branch_id'] ?>" <?= $branchFilter === (int)$b['branch_id'] ? 'selected' : '' ?>><?= h($b['branch_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-auto">
      <button class="btn btn-primary">Tìm kiếm</button>
      <a href="inbound.php" class="btn btn-light">Đặt lại</a>
    </div>
  </form>
</div>

<!-- Table -->
<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã phiếu</th>
          <th>Ngày nhập</th>
          <th>Chi nhánh nhận</th>
          <th>Nhà cung cấp</th>
          <th class="text-center">SL / SKU</th>
          <th class="text-end">Tổng tiền</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o):
          $oid = (int)$o['inbound_id'];
        ?>
          <tr>
            <td>
              <button type="button" class="btn btn-link p-0 fw-bold text-primary text-decoration-none"
                onclick='viewInbound(<?= json_encode($o, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($itemsByOrder[$oid] ?? [], JSON_UNESCAPED_UNICODE) ?>)'>
                <?= h($o['order_code']) ?>
              </button>
            </td>
            <td class="text-nowrap"><?= format_date($o['order_date']) ?></td>
            <td><?= h($o['branch_name']) ?></td>
            <td><?= h($o['supplier_name'] ?? '—') ?></td>
            <td class="text-center"><?= format_number($o['total_qty']) ?> <span class="text-secondary small">(<?= (int)$o['item_count'] ?> SKU)</span></td>
            <td class="text-end fw-semibold text-dark text-nowrap"><?= format_vnd($o['total_amount']) ?></td>
            <td><?= order_status_badge($o['status'], 'inbound') ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary"
                onclick='viewInbound(<?= json_encode($o, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($itemsByOrder[$oid] ?? [], JSON_UNESCAPED_UNICODE) ?>)' title="Xem chi tiết">
                <i class="bi bi-eye"></i>
              </button>
              <?php if ($o['status'] === 'draft' && $canCreate): ?>
                <form method="post" class="d-inline">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="send_pending">
                  <input type="hidden" name="inbound_id" value="<?= $oid ?>">
                  <button class="btn btn-sm btn-outline-warning" title="Gửi duyệt"><i class="bi bi-send"></i> Gửi duyệt</button>
                </form>
              <?php endif; ?>
              <?php if (in_array($o['status'], ['pending', 'draft'], true) && $canApprove): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận duyệt và nhập kho phiếu <?= h($o['order_code']) ?>? Tồn kho sẽ được cộng ngay lập tức.');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="inbound_id" value="<?= $oid ?>">
                  <button class="btn btn-sm btn-success" title="Duyệt & Nhập kho"><i class="bi bi-check2-circle"></i> Duyệt nhập</button>
                </form>
              <?php endif; ?>
              <?php if (in_array($o['status'], ['draft', 'pending'], true) && ($canCreate || $canApprove)): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Hủy phiếu nhập <?= h($o['order_code']) ?>?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="inbound_id" value="<?= $oid ?>">
                  <button class="btn btn-sm btn-outline-danger" title="Hủy"><i class="bi bi-x-lg"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
          <tr><td colspan="8" class="text-center text-secondary py-5">Chưa có phiếu nhập kho nào.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Create Inbound Modal -->
<?php if ($canCreate): ?>
<div class="modal fade" id="createInboundModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-box-arrow-in-down text-primary me-2"></i>Tạo phiếu nhập kho</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-4">
          <div class="col-md-3">
            <label class="form-label fw-medium">Mã phiếu nhập</label>
            <input type="text" class="form-control bg-light" value="Tự động sinh (PN-...)" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-medium">Chi nhánh nhận hàng *</label>
            <?php if ($isSA): ?>
              <select class="form-select" name="branch_id" required>
                <?php foreach ($branches as $b): ?>
                  <option value="<?= (int)$b['branch_id'] ?>"><?= h($b['branch_name']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="text" class="form-control bg-light" value="<?= h(current_user()['branch_name']) ?>" readonly>
            <?php endif; ?>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Nhà cung cấp</label>
            <select class="form-select" name="supplier_id">
              <option value="">-- Chọn nhà cung cấp --</option>
              <?php foreach ($suppliers as $s): ?>
                <option value="<?= (int)$s['supplier_id'] ?>"><?= h($s['supplier_code']) ?> - <?= h($s['company_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fw-medium">Ngày nhập *</label>
            <input type="date" class="form-control" name="order_date" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          <h6 class="fw-bold mb-0">Danh sách sản phẩm nhập</h6>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="addInboundRow()">
            <i class="bi bi-plus-lg me-1"></i>Thêm dòng
          </button>
        </div>
        <div class="table-responsive border rounded-3 mb-3">
          <table class="table table-sm align-middle mb-0" id="inboundItemsTable">
            <thead class="table-light">
              <tr>
                <th style="width:42%;">Sản phẩm</th>
                <th style="width:16%;">Số lượng</th>
                <th style="width:20%;">Đơn giá nhập (VNĐ)</th>
                <th style="width:17%;" class="text-end">Thành tiền</th>
                <th style="width:5%;"></th>
              </tr>
            </thead>
            <tbody id="inboundItemsBody"></tbody>
            <tfoot class="table-light">
              <tr>
                <td colspan="3" class="text-end fw-bold">Tổng tiền phiếu nhập:</td>
                <td class="text-end fw-bold text-primary fs-6" id="inboundGrandTotal">0 ₫</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>

        <div>
          <label class="form-label fw-medium">Ghi chú</label>
          <textarea class="form-control" name="note" rows="2" placeholder="Số hóa đơn NCC, thông tin giao nhận..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" name="submit_status" value="draft" class="btn btn-outline-secondary">Lưu nháp</button>
        <button type="submit" name="submit_status" value="pending" class="btn btn-primary"><i class="bi bi-send me-1"></i>Lưu & Gửi duyệt</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Detail View Modal -->
<div class="modal fade" id="viewInboundModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content wms-modal">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Phiếu nhập: <span id="vInCode" class="text-primary"></span></h5>
          <div class="small text-secondary" id="vInMeta"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3 small">
          <div class="col-md-6">Chi nhánh nhận: <strong id="vInBranch"></strong></div>
          <div class="col-md-6">Nhà cung cấp: <strong id="vInSupplier"></strong></div>
          <div class="col-md-6">Người tạo: <strong id="vInCreator"></strong></div>
          <div class="col-md-6">Người duyệt: <strong id="vInApprover"></strong></div>
          <div class="col-12">Ghi chú: <span id="vInNote" class="text-secondary"></span></div>
        </div>
        <div class="table-responsive border rounded-3">
          <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>SKU</th><th>Sản phẩm</th><th class="text-end">SL</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
            <tbody id="vInBody"></tbody>
            <tfoot class="table-light"><tr><td colspan="4" class="text-end fw-bold">Tổng tiền:</td><td class="text-end fw-bold text-primary" id="vInTotal"></td></tr></tfoot>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>In phiếu</button>
        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Đóng</button>
      </div>
    </div>
  </div>
</div>

<script>
const IN_PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>;

function addInboundRow() {
  const tbody = document.getElementById('inboundItemsBody');
  if (!tbody) return;
  const tr = document.createElement('tr');
  const options = IN_PRODUCTS.map(p => `<option value="${p.product_id}" data-price="${p.cost_price}">${p.sku} — ${p.product_name} (${p.unit})</option>`).join('');
  tr.innerHTML = `
    <td><select class="form-select form-select-sm" name="product_id[]" onchange="onInProdChange(this)" required><option value="">-- Chọn sản phẩm --</option>${options}</select></td>
    <td><input type="number" class="form-control form-control-sm text-end" name="quantity[]" min="1" value="1" oninput="calcInbound()" required></td>
    <td><input type="number" class="form-control form-control-sm text-end" name="unit_price[]" min="0" step="100" value="0" oninput="calcInbound()" required></td>
    <td class="text-end fw-semibold row-total">0 ₫</td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest('tr').remove();calcInbound();"><i class="bi bi-trash"></i></button></td>
  `;
  tbody.appendChild(tr);
}

function onInProdChange(sel) {
  const price = sel.selectedOptions[0]?.dataset?.price || 0;
  sel.closest('tr').querySelector('input[name="unit_price[]"]').value = price;
  calcInbound();
}

function calcInbound() {
  let total = 0;
  document.querySelectorAll('#inboundItemsBody tr').forEach(tr => {
    const q = Number(tr.querySelector('input[name="quantity[]"]').value) || 0;
    const p = Number(tr.querySelector('input[name="unit_price[]"]').value) || 0;
    const line = q * p;
    total += line;
    tr.querySelector('.row-total').textContent = wmsFormatVnd(line);
  });
  document.getElementById('inboundGrandTotal').textContent = wmsFormatVnd(total);
}

function viewInbound(order, items) {
  document.getElementById('vInCode').textContent = order.order_code;
  document.getElementById('vInMeta').textContent = 'Ngày nhập: ' + order.order_date + ' · Trạng thái: ' + order.status;
  document.getElementById('vInBranch').textContent = order.branch_name || '—';
  document.getElementById('vInSupplier').textContent = order.supplier_name || '—';
  document.getElementById('vInCreator').textContent = order.creator_name || '—';
  document.getElementById('vInApprover').textContent = order.approver_name || 'Chưa duyệt';
  document.getElementById('vInNote').textContent = order.note || 'Không có ghi chú';
  document.getElementById('vInTotal').textContent = wmsFormatVnd(order.total_amount);
  const tbody = document.getElementById('vInBody');
  tbody.innerHTML = items.map(it => `
    <tr>
      <td class="fw-medium text-primary">${it.sku}</td>
      <td>${it.product_name}</td>
      <td class="text-end">${it.quantity} ${it.unit}</td>
      <td class="text-end">${wmsFormatVnd(it.unit_price)}</td>
      <td class="text-end fw-semibold">${wmsFormatVnd(it.line_total)}</td>
    </tr>
  `).join('');
  new bootstrap.Modal(document.getElementById('viewInboundModal')).show();
}

document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('inboundItemsBody')) addInboundRow();
  <?php if (!empty($_GET['new']) && $canCreate): ?>
    new bootstrap.Modal(document.getElementById('createInboundModal')).show();
  <?php endif; ?>
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
