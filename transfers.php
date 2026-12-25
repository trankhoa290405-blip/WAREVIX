<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

$isSA = is_super_admin();
$bid = user_branch_id();
$canCreate = has_permission('transfer.create');
$canReceive = has_permission('transfer.receive');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)current_user()['user_id'];

    try {
        if ($action === 'create') {
            require_permission('transfer.create');
            $fromBid = $isSA ? (int)($_POST['from_branch_id'] ?? 0) : (int)$bid;
            $toBid = (int)($_POST['to_branch_id'] ?? 0);
            $tDate = $_POST['transfer_date'] ?? date('Y-m-d');
            $note = trim($_POST['note'] ?? '');
            $dispatchNow = ($_POST['submit_mode'] ?? 'in_transit') === 'in_transit';

            if ($fromBid <= 0 || $toBid <= 0) throw new RuntimeException('Vui lòng chọn kho xuất và kho nhận.');
            if ($fromBid === $toBid) throw new RuntimeException('Kho nhận phải khác kho xuất.');

            $prodIds = $_POST['product_id'] ?? [];
            $qtys = $_POST['quantity'] ?? [];
            $agg = [];
            for ($i = 0; $i < count($prodIds); $i++) {
                $pid = (int)($prodIds[$i] ?? 0);
                $q = (int)($qtys[$i] ?? 0);
                if ($pid > 0 && $q > 0) $agg[$pid] = ($agg[$pid] ?? 0) + $q;
            }
            if (!$agg) throw new RuntimeException('Vui lòng thêm ít nhất 1 sản phẩm có số lượng > 0.');

            $pdo->beginTransaction();
            $code = generate_order_code($pdo, 'transfer_orders', 'transfer_code', 'CK');

            if ($dispatchNow) {
                $locked = [];
                foreach ($agg as $pid => $need) {
                    ensure_inventory_row($pdo, $pid, $fromBid);
                    $st = $pdo->prepare("SELECT i.inventory_id, i.quantity, p.sku, p.product_name
                                         FROM inventory i JOIN products p ON p.product_id=i.product_id
                                         WHERE i.product_id=? AND i.branch_id=? FOR UPDATE");
                    $st->execute([$pid, $fromBid]);
                    $inv = $st->fetch();
                    if ((int)$inv['quantity'] < $need) {
                        throw new RuntimeException("Kho xuất không đủ hàng {$inv['sku']} (tồn: {$inv['quantity']}, cần chuyển: {$need}).");
                    }
                    $locked[$pid] = $inv;
                }
            }

            $st = $pdo->prepare("INSERT INTO transfer_orders (transfer_code, from_branch_id, to_branch_id, transfer_date, status, note, created_by, dispatched_by, dispatched_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, " . ($dispatchNow ? 'NOW()' : 'NULL') . ")");
            $st->execute([$code, $fromBid, $toBid, $tDate, $dispatchNow ? 'in_transit' : 'draft', $note, $uid, $dispatchNow ? $uid : null]);
            $tid = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare("INSERT INTO transfer_items (transfer_id, product_id, quantity) VALUES (?, ?, ?)");
            foreach ($agg as $pid => $q) {
                $insItem->execute([$tid, $pid, $q]);
                if ($dispatchNow) {
                    $inv = $locked[$pid];
                    $before = (int)$inv['quantity'];
                    $after = $before - $q;
                    $pdo->prepare("UPDATE inventory SET quantity=? WHERE inventory_id=?")->execute([$after, (int)$inv['inventory_id']]);
                    record_movement($pdo, $pid, $fromBid, 'transfer_out', -$q, $before, $after, 'transfer', $tid, $code, 'Xuất chuyển kho theo phiếu ' . $code, $uid);
                }
            }

            $pdo->commit();
            set_flash('success', "Đã tạo phiếu chuyển kho {$code}" . ($dispatchNow ? ' và chuyển sang Đang vận chuyển.' : ' (Nháp).'));
        } elseif ($action === 'dispatch') {
            require_permission('transfer.create');
            $tid = (int)($_POST['transfer_id'] ?? 0);
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM transfer_orders WHERE transfer_id=? FOR UPDATE");
            $st->execute([$tid]);
            $order = $st->fetch();
            if (!$order || $order['status'] !== 'draft') throw new RuntimeException('Phiếu chuyển kho không ở trạng thái Nháp.');
            if (!$isSA && (int)$order['from_branch_id'] !== (int)$bid) throw new RuntimeException('Bạn không có quyền xuất chuyển từ chi nhánh khác.');

            $items = $pdo->prepare("SELECT * FROM transfer_items WHERE transfer_id=?");
            $items->execute([$tid]);
            foreach ($items->fetchAll() as $it) {
                $pid = (int)$it['product_id'];
                $q = (int)$it['quantity'];
                $fromBid = (int)$order['from_branch_id'];
                ensure_inventory_row($pdo, $pid, $fromBid);
                $invSt = $pdo->prepare("SELECT i.inventory_id, i.quantity, p.sku FROM inventory i JOIN products p ON p.product_id=i.product_id WHERE i.product_id=? AND i.branch_id=? FOR UPDATE");
                $invSt->execute([$pid, $fromBid]);
                $inv = $invSt->fetch();
                if ((int)$inv['quantity'] < $q) throw new RuntimeException("Kho xuất không đủ {$inv['sku']} (tồn: {$inv['quantity']}).");
                $before = (int)$inv['quantity'];
                $after = $before - $q;
                $pdo->prepare("UPDATE inventory SET quantity=? WHERE inventory_id=?")->execute([$after, (int)$inv['inventory_id']]);
                record_movement($pdo, $pid, $fromBid, 'transfer_out', -$q, $before, $after, 'transfer', $tid, $order['transfer_code'], 'Xuất chuyển kho theo phiếu ' . $order['transfer_code'], $uid);
            }
            $pdo->prepare("UPDATE transfer_orders SET status='in_transit', dispatched_by=?, dispatched_at=NOW() WHERE transfer_id=?")->execute([$uid, $tid]);
            $pdo->commit();
            set_flash('success', "Đã xuất chuyển kho phiếu {$order['transfer_code']} (Đang vận chuyển).");
        } elseif ($action === 'receive') {
            require_permission('transfer.receive');
            $tid = (int)($_POST['transfer_id'] ?? 0);
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM transfer_orders WHERE transfer_id=? FOR UPDATE");
            $st->execute([$tid]);
            $order = $st->fetch();
            if (!$order || $order['status'] !== 'in_transit') throw new RuntimeException('Chỉ có thể xác nhận nhận hàng cho phiếu Đang vận chuyển.');
            if (!$isSA && (int)$order['to_branch_id'] !== (int)$bid) throw new RuntimeException('Bạn không thuộc chi nhánh nhận của phiếu này.');

            $items = $pdo->prepare("SELECT * FROM transfer_items WHERE transfer_id=?");
            $items->execute([$tid]);
            foreach ($items->fetchAll() as $it) {
                $pid = (int)$it['product_id'];
                $q = (int)$it['quantity'];
                $toBid = (int)$order['to_branch_id'];
                ensure_inventory_row($pdo, $pid, $toBid);
                $invSt = $pdo->prepare("SELECT inventory_id, quantity FROM inventory WHERE product_id=? AND branch_id=? FOR UPDATE");
                $invSt->execute([$pid, $toBid]);
                $inv = $invSt->fetch();
                $before = (int)$inv['quantity'];
                $after = $before + $q;
                $pdo->prepare("UPDATE inventory SET quantity=? WHERE inventory_id=?")->execute([$after, (int)$inv['inventory_id']]);
                record_movement($pdo, $pid, $toBid, 'transfer_in', $q, $before, $after, 'transfer', $tid, $order['transfer_code'], 'Nhận hàng chuyển kho theo phiếu ' . $order['transfer_code'], $uid);
            }
            $pdo->prepare("UPDATE transfer_orders SET status='received', received_by=?, received_at=NOW() WHERE transfer_id=?")->execute([$uid, $tid]);
            $pdo->commit();
            set_flash('success', "Đã xác nhận nhận hàng phiếu {$order['transfer_code']} và cộng tồn kho chi nhánh nhận.");
        } elseif ($action === 'cancel') {
            $tid = (int)($_POST['transfer_id'] ?? 0);
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM transfer_orders WHERE transfer_id=? FOR UPDATE");
            $st->execute([$tid]);
            $order = $st->fetch();
            if (!$order || !in_array($order['status'], ['draft', 'in_transit'], true)) {
                throw new RuntimeException('Không thể hủy phiếu này.');
            }
            if (!$isSA && (int)$order['from_branch_id'] !== (int)$bid) {
                throw new RuntimeException('Chỉ Super Admin hoặc chi nhánh xuất mới được hủy.');
            }
            if ($order['status'] === 'in_transit') {
                // Return stock back to source branch
                $items = $pdo->prepare("SELECT * FROM transfer_items WHERE transfer_id=?");
                $items->execute([$tid]);
                foreach ($items->fetchAll() as $it) {
                    $pid = (int)$it['product_id'];
                    $q = (int)$it['quantity'];
                    $fromBid = (int)$order['from_branch_id'];
                    ensure_inventory_row($pdo, $pid, $fromBid);
                    $invSt = $pdo->prepare("SELECT inventory_id, quantity FROM inventory WHERE product_id=? AND branch_id=? FOR UPDATE");
                    $invSt->execute([$pid, $fromBid]);
                    $inv = $invSt->fetch();
                    $before = (int)$inv['quantity'];
                    $after = $before + $q;
                    $pdo->prepare("UPDATE inventory SET quantity=? WHERE inventory_id=?")->execute([$after, (int)$inv['inventory_id']]);
                    record_movement($pdo, $pid, $fromBid, 'adjustment', $q, $before, $after, 'transfer', $tid, $order['transfer_code'], 'Hoàn kho do hủy phiếu chuyển ' . $order['transfer_code'], $uid);
                }
            }
            $pdo->prepare("UPDATE transfer_orders SET status='cancelled' WHERE transfer_id=?")->execute([$tid]);
            $pdo->commit();
            set_flash('warning', "Đã hủy phiếu chuyển kho {$order['transfer_code']}.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    header('Location: transfers.php');
    exit;
}

$statusFilter = $_GET['status'] ?? 'all';
$q = trim($_GET['q'] ?? '');

$branches = $pdo->query("SELECT branch_id, branch_name FROM branches WHERE is_active=1 ORDER BY branch_name")->fetchAll();
$products = $pdo->query("SELECT product_id, sku, product_name, unit FROM products WHERE is_active=1 ORDER BY product_name")->fetchAll();

$stockMap = [];
foreach ($pdo->query("SELECT branch_id, product_id, quantity FROM inventory")->fetchAll() as $ir) {
    $stockMap[(int)$ir['branch_id']][(int)$ir['product_id']] = (int)$ir['quantity'];
}

$params = [];
$sql = "SELECT t.*, bf.branch_name AS from_branch, bt.branch_name AS to_branch,
               u1.full_name AS creator_name, u2.full_name AS receiver_name,
               (SELECT COALESCE(SUM(ti.quantity),0) FROM transfer_items ti WHERE ti.transfer_id = t.transfer_id) AS total_qty,
               (SELECT COUNT(*) FROM transfer_items ti WHERE ti.transfer_id = t.transfer_id) AS item_count
        FROM transfer_orders t
        JOIN branches bf ON bf.branch_id = t.from_branch_id
        JOIN branches bt ON bt.branch_id = t.to_branch_id
        LEFT JOIN users u1 ON u1.user_id = t.created_by
        LEFT JOIN users u2 ON u2.user_id = t.received_by
        WHERE 1=1";
if (!$isSA) {
    $sql .= " AND (t.from_branch_id = ? OR t.to_branch_id = ?)";
    $params[] = (int)$bid; $params[] = (int)$bid;
}
if (in_array($statusFilter, ['draft','in_transit','received','cancelled'], true)) {
    $sql .= " AND t.status = ?"; $params[] = $statusFilter;
}
if ($q !== '') {
    $sql .= " AND (t.transfer_code LIKE ? OR bf.branch_name LIKE ? OR bt.branch_name LIKE ? OR t.note LIKE ?)";
    $params[] = "%{$q}%"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; $params[] = "%{$q}%";
}
$sql .= " ORDER BY t.created_at DESC, t.transfer_id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($params);
$orders = $st->fetchAll();

$itemsByOrder = [];
if ($orders) {
    $in = implode(',', array_map('intval', array_column($orders, 'transfer_id')));
    foreach ($pdo->query("SELECT ti.*, p.sku, p.product_name, p.unit FROM transfer_items ti JOIN products p ON p.product_id=ti.product_id WHERE ti.transfer_id IN ({$in}) ORDER BY ti.item_id")->fetchAll() as $ir) {
        $itemsByOrder[(int)$ir['transfer_id']][] = $ir;
    }
}

$pageTitle = 'Chuyển kho nội bộ';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Chuyển kho giữa các chi nhánh</h1>
    <p class="wms-page-sub">Điều phối tồn kho: <strong>Nháp</strong> → <strong>Đang vận chuyển</strong> → <strong>Đã nhận</strong>.</p>
  </div>
  <?php if ($canCreate): ?>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTransferModal">
      <i class="bi bi-arrow-left-right me-1"></i>Tạo phiếu chuyển kho
    </button>
  <?php endif; ?>
</div>

<div class="wms-filter-pills mb-3">
  <?php foreach (['all'=>'Tất cả','draft'=>'Nháp','in_transit'=>'Đang vận chuyển','received'=>'Đã nhận','cancelled'=>'Đã hủy'] as $k => $lbl): ?>
    <a class="wms-pill <?= $statusFilter === $k ? 'active' : '' ?>" href="transfers.php?status=<?= $k ?>"><?= h($lbl) ?></a>
  <?php endforeach; ?>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã phiếu</th>
          <th>Ngày chuyển</th>
          <th>Kho xuất → Kho nhận</th>
          <th class="text-center">SL / SKU</th>
          <th>Người tạo</th>
          <th>Trạng thái vận chuyển</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o): $tid = (int)$o['transfer_id']; ?>
          <tr>
            <td>
              <button type="button" class="btn btn-link p-0 fw-bold text-primary text-decoration-none"
                onclick='viewTransfer(<?= json_encode($o, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($itemsByOrder[$tid] ?? [], JSON_UNESCAPED_UNICODE) ?>)'>
                <?= h($o['transfer_code']) ?>
              </button>
            </td>
            <td class="text-nowrap"><?= format_date($o['transfer_date']) ?></td>
            <td>
              <span class="fw-medium"><?= h($o['from_branch']) ?></span>
              <i class="bi bi-arrow-right text-primary mx-1"></i>
              <span class="fw-medium"><?= h($o['to_branch']) ?></span>
            </td>
            <td class="text-center"><?= format_number($o['total_qty']) ?> <span class="text-secondary small">(<?= (int)$o['item_count'] ?> SKU)</span></td>
            <td class="small"><?= h($o['creator_name'] ?? '—') ?></td>
            <td><?= order_status_badge($o['status'], 'transfer') ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary"
                onclick='viewTransfer(<?= json_encode($o, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($itemsByOrder[$tid] ?? [], JSON_UNESCAPED_UNICODE) ?>)' title="Chi tiết">
                <i class="bi bi-eye"></i>
              </button>
              <?php if ($o['status'] === 'draft' && $canCreate && ($isSA || (int)$o['from_branch_id'] === (int)$bid)): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Xuất hàng và chuyển sang trạng thái Đang vận chuyển?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="dispatch">
                  <input type="hidden" name="transfer_id" value="<?= $tid ?>">
                  <button class="btn btn-sm btn-outline-primary"><i class="bi bi-truck"></i> Xuất chuyển</button>
                </form>
              <?php endif; ?>
              <?php if ($o['status'] === 'in_transit' && $canReceive && ($isSA || (int)$o['to_branch_id'] === (int)$bid)): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận kho nhận đã nhận đủ hàng của phiếu <?= h($o['transfer_code']) ?>?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="receive">
                  <input type="hidden" name="transfer_id" value="<?= $tid ?>">
                  <button class="btn btn-sm btn-success"><i class="bi bi-check2-circle"></i> Xác nhận nhận</button>
                </form>
              <?php endif; ?>
              <?php if (in_array($o['status'], ['draft','in_transit'], true) && $canCreate && ($isSA || (int)$o['from_branch_id'] === (int)$bid)): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('Hủy phiếu chuyển kho này? Nếu đang vận chuyển, tồn kho sẽ hoàn về kho xuất.');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="transfer_id" value="<?= $tid ?>">
                  <button class="btn btn-sm btn-outline-danger" title="Hủy"><i class="bi bi-x-lg"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?>
          <tr><td colspan="7" class="text-center text-secondary py-5">Chưa có phiếu chuyển kho nào.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Create Transfer Modal -->
<?php if ($canCreate): ?>
<div class="modal fade" id="createTransferModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-arrow-left-right text-primary me-2"></i>Tạo phiếu chuyển kho</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label fw-medium">Kho xuất *</label>
            <?php if ($isSA): ?>
              <select class="form-select" name="from_branch_id" id="trFromBranch" onchange="refreshAllTrStock()" required>
                <?php foreach ($branches as $b): ?>
                  <option value="<?= (int)$b['branch_id'] ?>"><?= h($b['branch_name']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="hidden" id="trFromBranch" value="<?= (int)$bid ?>">
              <input type="text" class="form-control bg-light" value="<?= h(current_user()['branch_name']) ?>" readonly>
            <?php endif; ?>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Kho nhận *</label>
            <select class="form-select" name="to_branch_id" required>
              <?php foreach ($branches as $b): ?>
                <option value="<?= (int)$b['branch_id'] ?>" <?= (!$isSA && (int)$b['branch_id'] === (int)$bid) ? 'disabled' : '' ?>><?= h($b['branch_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Ngày chuyển *</label>
            <input type="date" class="form-control" name="transfer_date" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          <h6 class="fw-bold mb-0">Sản phẩm điều chuyển</h6>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="addTrRow()"><i class="bi bi-plus-lg me-1"></i>Thêm dòng</button>
        </div>
        <div class="table-responsive border rounded-3 mb-3">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr><th style="width:55%;">Sản phẩm</th><th style="width:20%;" class="text-center">Tồn kho xuất</th><th style="width:20%;">SL chuyển</th><th style="width:5%;"></th></tr>
            </thead>
            <tbody id="trItemsBody"></tbody>
          </table>
        </div>

        <div>
          <label class="form-label fw-medium">Ghi chú vận chuyển</label>
          <textarea class="form-control" name="note" rows="2" placeholder="Đơn vị vận chuyển, lý do điều phối..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" name="submit_mode" value="draft" class="btn btn-outline-secondary">Lưu nháp</button>
        <button type="submit" name="submit_mode" value="in_transit" class="btn btn-primary"><i class="bi bi-truck me-1"></i>Tạo & Xuất chuyển ngay</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- View Transfer Modal -->
<div class="modal fade" id="viewTransferModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content wms-modal">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Phiếu chuyển: <span id="vTrCode" class="text-primary"></span></h5>
          <div class="small text-secondary" id="vTrMeta"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3 small">
          <div class="col-md-6">Kho xuất: <strong id="vTrFrom"></strong></div>
          <div class="col-md-6">Kho nhận: <strong id="vTrTo"></strong></div>
          <div class="col-md-6">Người tạo: <strong id="vTrCreator"></strong></div>
          <div class="col-md-6">Người nhận: <strong id="vTrReceiver"></strong></div>
          <div class="col-12">Ghi chú: <span id="vTrNote" class="text-secondary"></span></div>
        </div>
        <div class="table-responsive border rounded-3">
          <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>SKU</th><th>Sản phẩm</th><th class="text-end">Số lượng chuyển</th></tr></thead>
            <tbody id="vTrBody"></tbody>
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
const TR_PRODUCTS = <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>;
const TR_STOCK_MAP = <?= json_encode($stockMap) ?>;

function addTrRow() {
  const tbody = document.getElementById('trItemsBody');
  if (!tbody) return;
  const tr = document.createElement('tr');
  const opts = TR_PRODUCTS.map(p => `<option value="${p.product_id}">${p.sku} — ${p.product_name} (${p.unit})</option>`).join('');
  tr.innerHTML = `
    <td><select class="form-select form-select-sm" name="product_id[]" onchange="refreshTrRow(this.closest('tr'))" required><option value="">-- Chọn sản phẩm --</option>${opts}</select></td>
    <td class="text-center"><span class="wms-badge badge-soft-slate tr-avail">—</span></td>
    <td><input type="number" class="form-control form-control-sm text-end" name="quantity[]" min="1" value="1" required></td>
    <td class="text-center"><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
  `;
  tbody.appendChild(tr);
}

function refreshTrRow(tr) {
  const bid = document.getElementById('trFromBranch')?.value || 0;
  const pid = tr.querySelector('select').value;
  const badge = tr.querySelector('.tr-avail');
  if (!pid) { badge.textContent = '—'; badge.className = 'wms-badge badge-soft-slate tr-avail'; return; }
  const avail = (TR_STOCK_MAP[bid] && TR_STOCK_MAP[bid][pid] !== undefined) ? TR_STOCK_MAP[bid][pid] : 0;
  badge.textContent = avail;
  badge.className = 'wms-badge tr-avail ' + (avail > 0 ? 'badge-soft-success' : 'badge-soft-danger');
}

function refreshAllTrStock() {
  document.querySelectorAll('#trItemsBody tr').forEach(refreshTrRow);
}

function viewTransfer(order, items) {
  document.getElementById('vTrCode').textContent = order.transfer_code;
  document.getElementById('vTrMeta').textContent = 'Ngày chuyển: ' + order.transfer_date + ' · Trạng thái: ' + order.status;
  document.getElementById('vTrFrom').textContent = order.from_branch;
  document.getElementById('vTrTo').textContent = order.to_branch;
  document.getElementById('vTrCreator').textContent = order.creator_name || '—';
  document.getElementById('vTrReceiver').textContent = order.receiver_name || 'Chưa xác nhận nhận';
  document.getElementById('vTrNote').textContent = order.note || 'Không có ghi chú';
  document.getElementById('vTrBody').innerHTML = items.map(it => `
    <tr><td class="fw-medium text-primary">${it.sku}</td><td>${it.product_name}</td><td class="text-end fw-semibold">${it.quantity} ${it.unit}</td></tr>
  `).join('');
  new bootstrap.Modal(document.getElementById('viewTransferModal')).show();
}

document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('trItemsBody')) addTrRow();
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
