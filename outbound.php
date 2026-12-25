<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

$isSA = is_super_admin();
$bid = user_branch_id();
$canCreate = has_permission('outbound.create');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)current_user()['user_id'];

    try {
        if ($action === 'create') {
            require_permission('outbound.create');
            $branchId = $isSA ? (int)($_POST['branch_id'] ?? 0) : (int)$bid;
            $customerId = (int)($_POST['customer_id'] ?? 0) ?: null;
            $orderDate = $_POST['order_date'] ?? date('Y-m-d');
            $note = trim($_POST['note'] ?? '');

            $prodIds = $_POST['product_id'] ?? [];
            $qtys = $_POST['quantity'] ?? [];
            $prices = $_POST['unit_price'] ?? [];

            // Aggregate quantities by product_id to prevent double-spend within same order
            $items = [];
            $aggQty = [];
            $totalAmount = 0;
            for ($i = 0; $i < count($prodIds); $i++) {
                $pid = (int)($prodIds[$i] ?? 0);
                $q = (int)($qtys[$i] ?? 0);
                $p = max(0, (float)($prices[$i] ?? 0));
                if ($pid > 0 && $q > 0) {
                    $line = $q * $p;
                    $totalAmount += $line;
                    $items[] = ['product_id' => $pid, 'quantity' => $q, 'unit_price' => $p, 'line_total' => $line];
                    $aggQty[$pid] = ($aggQty[$pid] ?? 0) + $q;
                }
            }
            if ($branchId <= 0 || !$items) {
                throw new RuntimeException('Vui lòng chọn chi nhánh và ít nhất 1 sản phẩm có số lượng xuất > 0.');
            }

            $pdo->beginTransaction();

            // Check & lock inventory for every product
            $lockedInv = [];
            foreach ($aggQty as $pid => $needQty) {
                ensure_inventory_row($pdo, $pid, $branchId);
                $st = $pdo->prepare("SELECT i.inventory_id, i.quantity, p.sku, p.product_name
                                     FROM inventory i JOIN products p ON p.product_id=i.product_id
                                     WHERE i.product_id=? AND i.branch_id=? FOR UPDATE");
                $st->execute([$pid, $branchId]);
                $inv = $st->fetch();
                if ((int)$inv['quantity'] < $needQty) {
                    throw new RuntimeException("Không đủ tồn kho cho {$inv['sku']} ({$inv['product_name']}). Tồn khả dụng: {$inv['quantity']}, cần xuất: {$needQty}.");
                }
                $lockedInv[$pid] = $inv;
            }

            $code = generate_order_code($pdo, 'outbound_orders', 'order_code', 'PX');
            $st = $pdo->prepare("INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at)
                                 VALUES (?, ?, ?, ?, 'completed', ?, ?, ?, ?, NOW())");
            $st->execute([$code, $branchId, $customerId, $orderDate, $totalAmount, $note, $uid, $uid]);
            $oid = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare("INSERT INTO outbound_items (outbound_id, product_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)");
            foreach ($items as $it) {
                $insItem->execute([$oid, $it['product_id'], $it['quantity'], $it['unit_price'], $it['line_total']]);
            }

            foreach ($aggQty as $pid => $outQty) {
                $inv = $lockedInv[$pid];
                $before = (int)$inv['quantity'];
                $after = $before - $outQty;
                $pdo->prepare("UPDATE inventory SET quantity=? WHERE inventory_id=?")->execute([$after, (int)$inv['inventory_id']]);
                record_movement($pdo, $pid, $branchId, 'outbound', -$outQty, $before, $after, 'outbound', $oid, $code, 'Xuất kho theo phiếu ' . $code, $uid);
            }

            $pdo->commit();
            set_flash('success', "Đã tạo phiếu xuất {$code} và trừ tồn kho thành công.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    header('Location: outbound.php');
    exit;
}

$branchFilter = $isSA ? (int)($_GET['branch_id'] ?? 0) : (int)$bid;
$q = trim($_GET['q'] ?? '');

$branches = $pdo->query("SELECT branch_id, branch_name FROM branches WHERE is_active=1 ORDER BY branch_name")->fetchAll();
$customers = $pdo->query("SELECT customer_id, customer_code, customer_name FROM customers WHERE is_active=1 ORDER BY customer_name")->fetchAll();
$products = $pdo->query("SELECT product_id, sku, product_name, unit, sale_price FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll();

// Map current stock by branch -> product_id -> qty for live JS stock check
$stockMap = [];
$stInv = $pdo->query("SELECT branch_id, product_id, quantity FROM inventory");
foreach ($stInv->fetchAll() as $ir) {
    $stockMap[(int)$ir['branch_id']][(int)$ir['product_id']] = (int)$ir['quantity'];
}

$params = [];
$sql = "SELECT oo.*, b.branch_name, c.customer_name, u.full_name AS creator_name,
               (SELECT COUNT(*) FROM outbound_items oi WHERE oi.outbound_id = oo.outbound_id) AS item_count,
               (SELECT COALESCE(SUM(oi.quantity),0) FROM outbound_items oi WHERE oi.outbound_id = oo.outbound_id) AS total_qty
        FROM outbound_orders oo
        JOIN branches b ON b.branch_id = oo.branch_id
        LEFT JOIN customers c ON c.customer_id = oo.customer_id
        LEFT JOIN users u ON u.user_id = oo.created_by
        WHERE 1=1";
if ($branchFilter > 0) { $sql .= " AND oo.branch_id = ?"; $params[] = $branchFilter; }
if ($q !== '') { $sql .= " AND (oo.order_code LIKE ? OR c.customer_name LIKE ? OR oo.note LIKE ?)"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; }
$sql .= " ORDER BY oo.created_at DESC, oo.outbound_id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($params);
$orders = $st->fetchAll();

$itemsByOrder = [];
if ($orders) {
    $in = implode(',', array_map('intval', array_column($orders, 'outbound_id')));
    $itRows = $pdo->query("SELECT oi.*, p.sku, p.product_name, p.unit FROM outbound_items oi JOIN products p ON p.product_id=oi.product_id WHERE oi.outbound_id IN ({$in}) ORDER BY oi.item_id")->fetchAll();
    foreach ($itRows as $ir) $itemsByOrder[(int)$ir['outbound_id']][] = $ir;
}

$pageTitle = 'Quản lý xuất kho';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý xuất kho</h1>
    <p class="wms-page-sub">Tạo phiếu xuất, kiểm tra tồn khả dụng theo thời gian thực và theo dõi lịch sử xuất kho.</p>
  </div>
  <?php if ($canCreate): ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createOutboundModal">
      <i class="bi bi-plus-lg me-1"></i>Tạo phiếu xuất
    </button>
  <?php endif; ?>
</div>

<!-- Filter Bar -->
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-center" method="get">
    <div class="col-md-5">
      <input type="text" class="form-control" name="q" value="<?= h($q) ?>" placeholder="Tìm mã phiếu xuất, khách hàng, ghi chú...">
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
      <a href="outbound.php" class="btn btn-light">Đặt lại</a>
    </div>
  </form>
</div>

<!-- Table -->
<div class="wms-card">
  <div class="wms-card-header">
    <h5 class="wms-card-title">Lịch sử xuất kho <span class="text-secondary fw-normal ms-1">(<?= count($orders) ?> phiếu)</span></h5>
  </div>
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã phiếu</th>
          <th>Ngày xuất</th>
          <th>Chi nhánh xuất</th>
          <th>Khách hàng</th>
          <th class="text-center">SL / SKU</th>
          <th class="text-end">Tổng giá trị</th>
          <th>Người thực hiện</th>
          <th>Trạng thái</th>
          <th class="text-end">Chi tiết</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o): $oid = (int)$o['outbound_id']; ?>
          <tr>
            <td>
              <button type="button" class="btn btn-link p-0 fw-bold text-primary text-decoration-none"
                onclick='viewOutbound(<?= json_encode($o, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($itemsByOrder[$oid] ?? [], JSON_UNESCAPED_UNICODE) ?>)'>
                <?= h($o['order_code']) ?>
              </button>
            </td>
            <td class="text-nowrap"><?= format_date($o['order_date']) ?></td>
            <td><?= h($o['branch_name']) ?></td>
            <td><?= h($o['customer_name'] ?? 'Khách lẻ / Nội bộ') ?></td>
            <td class="text-center"><?= format_number($o['total_qty']) ?> <span class="text-secondary small">(<?= (int)$o['item_count'] ?> SKU)</span></td>
            <td class="text-end fw-semibold text-nowrap"><?= format_vnd($o['total_amount']) ?></td>
            <td class="small"><?= h($o['creator_name'] ?? '—') ?></td>
            <td><?= order_status_badge($o['status'], 'outbound') ?></td>
            <td class="text-end">
              <button type="button" class="btn btn-sm btn-outline-secondary"
                onclick='viewOutbound(<?= json_encode($o, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($itemsByOrder[$oid] ?? [], JSON_UNESCAPED_UNICODE) ?>)'>
                <i class="bi bi-eye"></i>
              </button>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
          <tr><td colspan="9" class="text-center text-secondary py-5">Chưa có phiếu xuất kho nào.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Create Outbound Modal -->
<?php if ($canCreate): ?>
<div class="modal fade" id="createOutboundModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <form class="modal-content wms-modal" method="post" onsubmit="return validateOutboundForm();">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-box-arrow-up text-primary me-2"></i>Tạo phiếu xuất kho</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-4">
          <div class="col-md-3">
            <label class="form-label fw-medium">Mã phiếu xuất</label>
            <input type="text" class="form-control bg-light" value="Tự động sinh (PX-...)" readonly>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-medium">Chi nhánh xuất *</label>
            <?php if ($isSA): ?>
              <select class="form-select" name="branch_id" id="outBranchSelect" onchange="refreshAllOutboundStock()" required>
                <?php foreach ($branches as $b): ?>
                  <option value="<?= (int)$b['branch_id'] ?>"><?= h($b['branch_name']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="hidden" id="outBranchSelect" value="<?= (int)$bid ?>">
              <input type="text" class="form-control bg-light" value="<?= h(current_user()['branch_name']) ?>" readonly>
            <?php endif; ?>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Khách hàng</label>
            <select class="form-select" name="customer_id">
              <option value="">-- Khách lẻ / Xuất nội bộ --</option>
              <?php foreach ($customers as $c): ?>
                <option value="<?= (int)$c['customer_id'] ?>"><?= h($c['customer_code']) ?> - <?= h($c['customer_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label fw-medium">Ngày xuất *</label>
            <input type="date" class="form-control" name="order_date" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          <h6 class="fw-bold mb-0">Danh sách sản phẩm xuất</h6>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="addOutboundRow()">
            <i class="bi bi-plus-lg me-1"></i>Thêm dòng
          </button>
        </div>
        <div class="table-responsive border rounded-3 mb-2">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:36%;">Sản phẩm</th>
                <th style="width:13%;" class="text-center">Tồn khả dụng</th>
                <th style="width:13%;">SL xuất</th>
                <th style="width:17%;">Đơn giá (VNĐ)</th>
                <th style="width:16%;" class="text-end">Thành tiền</th>
                <th style="width:5%;"></th>
              </tr>
            </thead>
            <tbody id="outboundItemsBody"></tbody>
            <tfoot class="table-light">
              <tr>
                <td colspan="4" class="text-end fw-bold">Tổng giá trị xuất:</td>
                <td class="text-end fw-bold text-primary fs-6" id="outboundGrandTotal">0 ₫</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
        <div id="outboundWarn" class="alert alert-danger py-2 small d-none"></div>

        <div class="mt-3">
          <label class="form-label fw-medium">Ghi chú</label>
          <textarea class="form-control" name="note" rows="2" placeholder="Lý do xuất, thông tin giao hàng..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Xác nhận xuất kho</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- View Outbound Modal -->
<div class="modal fade" id="viewOutboundModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content wms-modal">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Phiếu xuất: <span id="vOutCode" class="text-primary"></span></h5>
          <div class="small text-secondary" id="vOutMeta"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3 small">
          <div class="col-md-6">Chi nhánh xuất: <strong id="vOutBranch"></strong></div>
          <div class="col-md-6">Khách hàng: <strong id="vOutCustomer"></strong></div>
          <div class="col-md-6">Người thực hiện: <strong id="vOutCreator"></strong></div>
          <div class="col-md-6">Ghi chú: <span id="vOutNote" class="text-secondary"></span></div>
        </div>
        <div class="table-responsive border rounded-3">
          <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>SKU</th><th>Sản phẩm</th><th class="text-end">SL xuất</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
            <tbody id="vOutBody"></tbody>
            <tfoot class="table-light"><tr><td colspan="4" class="text-end fw-bold">Tổng tiền:</td><td class="text-end fw-bold text-primary" id="vOutTotal"></td></tr></tfoot>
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
const OUT_PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>;
const STOCK_MAP = <?= json_encode($stockMap) ?>;

function getSelectedOutBranch() {
  return document.getElementById('outBranchSelect')?.value || 0;
}

function addOutboundRow() {
  const tbody = document.getElementById('outboundItemsBody');
  if (!tbody) return;
  const tr = document.createElement('tr');
  const options = OUT_PRODUCTS.map(p => `<option value="${p.product_id}" data-price="${p.sale_price}">${p.sku} — ${p.product_name} (${p.unit})</option>`).join('');
  tr.innerHTML = `
    <td><select class="form-select form-select-sm" name="product_id[]" onchange="onOutProdChange(this)" required><option value="">-- Chọn sản phẩm --</option>${options}</select></td>
    <td class="text-center"><span class="wms-badge badge-soft-slate avail-badge">—</span></td>
    <td><input type="number" class="form-control form-control-sm text-end" name="quantity[]" min="1" value="1" oninput="calcOutbound()" required></td>
    <td><input type="number" class="form-control form-control-sm text-end" name="unit_price[]" min="0" step="100" value="0" oninput="calcOutbound()" required></td>
    <td class="text-end fw-semibold row-total">0 ₫</td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest('tr').remove();calcOutbound();"><i class="bi bi-trash"></i></button></td>
  `;
  tbody.appendChild(tr);
}

function onOutProdChange(sel) {
  const price = sel.selectedOptions[0]?.dataset?.price || 0;
  const tr = sel.closest('tr');
  tr.querySelector('input[name="unit_price[]"]').value = price;
  refreshRowStock(tr);
  calcOutbound();
}

function refreshRowStock(tr) {
  const bid = getSelectedOutBranch();
  const pid = tr.querySelector('select[name="product_id[]"]').value;
  const badge = tr.querySelector('.avail-badge');
  if (!pid) {
    badge.textContent = '—';
    badge.className = 'wms-badge badge-soft-slate avail-badge';
    return;
  }
  const avail = (STOCK_MAP[bid] && STOCK_MAP[bid][pid] !== undefined) ? STOCK_MAP[bid][pid] : 0;
  badge.textContent = avail;
  badge.dataset.avail = avail;
  badge.className = 'wms-badge avail-badge ' + (avail > 0 ? 'badge-soft-success' : 'badge-soft-danger');
}

function refreshAllOutboundStock() {
  document.querySelectorAll('#outboundItemsBody tr').forEach(refreshRowStock);
  calcOutbound();
}

function calcOutbound() {
  let total = 0;
  const warn = document.getElementById('outboundWarn');
  const issues = [];
  document.querySelectorAll('#outboundItemsBody tr').forEach(tr => {
    const sel = tr.querySelector('select[name="product_id[]"]');
    const q = Number(tr.querySelector('input[name="quantity[]"]').value) || 0;
    const p = Number(tr.querySelector('input[name="unit_price[]"]').value) || 0;
    const avail = Number(tr.querySelector('.avail-badge').dataset.avail ?? 0);
    if (sel.value && q > avail) {
      issues.push(`${sel.selectedOptions[0].text.split(' — ')[0]} vượt quá tồn khả dụng (${avail})`);
    }
    const line = q * p;
    total += line;
    tr.querySelector('.row-total').textContent = wmsFormatVnd(line);
  });
  document.getElementById('outboundGrandTotal').textContent = wmsFormatVnd(total);
  if (issues.length) {
    warn.textContent = 'Cảnh báo: ' + issues.join('; ');
    warn.classList.remove('d-none');
  } else {
    warn.classList.add('d-none');
  }
}

function validateOutboundForm() {
  const warn = document.getElementById('outboundWarn');
  if (warn && !warn.classList.contains('d-none')) {
    alert(warn.textContent);
    return false;
  }
  return true;
}

function viewOutbound(order, items) {
  document.getElementById('vOutCode').textContent = order.order_code;
  document.getElementById('vOutMeta').textContent = 'Ngày xuất: ' + order.order_date;
  document.getElementById('vOutBranch').textContent = order.branch_name || '—';
  document.getElementById('vOutCustomer').textContent = order.customer_name || 'Khách lẻ / Nội bộ';
  document.getElementById('vOutCreator').textContent = order.creator_name || '—';
  document.getElementById('vOutNote').textContent = order.note || 'Không có ghi chú';
  document.getElementById('vOutTotal').textContent = wmsFormatVnd(order.total_amount);
  document.getElementById('vOutBody').innerHTML = items.map(it => `
    <tr>
      <td class="fw-medium text-primary">${it.sku}</td>
      <td>${it.product_name}</td>
      <td class="text-end">${it.quantity} ${it.unit}</td>
      <td class="text-end">${wmsFormatVnd(it.unit_price)}</td>
      <td class="text-end fw-semibold">${wmsFormatVnd(it.line_total)}</td>
    </tr>
  `).join('');
  new bootstrap.Modal(document.getElementById('viewOutboundModal')).show();
}

document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('outboundItemsBody')) addOutboundRow();
  <?php if (!empty($_GET['new']) && $canCreate): ?>
    new bootstrap.Modal(document.getElementById('createOutboundModal')).show();
  <?php endif; ?>
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
