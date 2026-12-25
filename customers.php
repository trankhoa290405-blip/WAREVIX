<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();
$canManage = has_permission('partners.manage') || is_branch_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['customer_id'] ?? 0);

    try {
        if ($action === 'save') {
            $code = strtoupper(trim($_POST['customer_code'] ?? ''));
            $name = trim($_POST['customer_name'] ?? '');
            $contact = trim($_POST['contact_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $note = trim($_POST['note'] ?? '');
            if ($code === '' || $name === '') throw new RuntimeException('Mã và tên khách hàng là bắt buộc.');
            if ($id > 0) {
                $pdo->prepare("UPDATE customers SET customer_code=?, customer_name=?, contact_name=?, phone=?, email=?, address=?, note=? WHERE customer_id=?")
                    ->execute([$code, $name, $contact, $phone, $email, $address, $note, $id]);
                set_flash('success', "Đã cập nhật khách hàng {$name}.");
            } else {
                $pdo->prepare("INSERT INTO customers (customer_code, customer_name, contact_name, phone, email, address, note, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                    ->execute([$code, $name, $contact, $phone, $email, $address, $note]);
                set_flash('success', "Đã thêm khách hàng {$name}.");
            }
        } elseif ($action === 'toggle' && $id > 0) {
            $ns = (int)($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE customers SET is_active=? WHERE customer_id=?")->execute([$ns, $id]);
            set_flash('success', $ns ? 'Đã kích hoạt khách hàng.' : 'Đã ngừng giao dịch khách hàng.');
        }
    } catch (Throwable $e) {
        set_flash('danger', 'Không lưu được khách hàng. Mã KH có thể đã tồn tại.');
    }
    header('Location: customers.php');
    exit;
}

$q = trim($_GET['q'] ?? '');
$params = [];
$sql = "SELECT c.*,
               COUNT(oo.outbound_id) AS order_count,
               COALESCE(SUM(CASE WHEN oo.status='completed' THEN oo.total_amount ELSE 0 END), 0) AS total_value
        FROM customers c
        LEFT JOIN outbound_orders oo ON oo.customer_id = c.customer_id
        WHERE 1=1";
if ($q !== '') {
    $sql .= " AND (c.customer_code LIKE ? OR c.customer_name LIKE ? OR c.contact_name LIKE ? OR c.phone LIKE ?)";
    $params = ["%{$q}%","%{$q}%","%{$q}%","%{$q}%"];
}
$sql .= " GROUP BY c.customer_id ORDER BY c.customer_name";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$historyByCust = [];
$hRows = $pdo->query("SELECT oo.customer_id, oo.order_code, oo.order_date, oo.status, oo.total_amount, b.branch_name
                      FROM outbound_orders oo JOIN branches b ON b.branch_id=oo.branch_id
                      WHERE oo.customer_id IS NOT NULL ORDER BY oo.order_date DESC")->fetchAll();
foreach ($hRows as $hr) $historyByCust[(int)$hr['customer_id']][] = $hr;

$pageTitle = 'Quản lý khách hàng';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý khách hàng</h1>
    <p class="wms-page-sub">Thông tin liên hệ, địa chỉ giao nhận và lịch sử các đơn xuất kho.</p>
  </div>
  <?php if ($canManage): ?>
    <button class="btn btn-primary" onclick="openCustModal()"><i class="bi bi-plus-lg me-1"></i>Thêm khách hàng</button>
  <?php endif; ?>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2" method="get">
    <div class="col-md-5"><input class="form-control" name="q" value="<?= h($q) ?>" placeholder="Tìm mã KH, tên khách hàng, SĐT..."></div>
    <div class="col-auto"><button class="btn btn-primary">Tìm kiếm</button> <a href="customers.php" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã KH</th>
          <th>Tên khách hàng</th>
          <th>Thông tin liên hệ</th>
          <th>Địa chỉ</th>
          <th class="text-end">Lịch sử đơn xuất</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): $cid = (int)$r['customer_id']; ?>
          <tr>
            <td><span class="wms-badge badge-soft-info"><?= h($r['customer_code']) ?></span></td>
            <td class="fw-semibold text-dark"><?= h($r['customer_name']) ?></td>
            <td class="small">
              <div class="fw-medium"><?= h($r['contact_name'] ?: '—') ?></div>
              <div class="text-secondary"><?= h($r['phone'] ?: '') ?> <?= $r['email'] ? '· ' . h($r['email']) : '' ?></div>
            </td>
            <td class="small text-secondary" style="max-width:240px;"><?= h($r['address'] ?: '—') ?></td>
            <td class="text-end">
              <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none fw-semibold"
                onclick='showCustHistory(<?= json_encode($r["customer_name"], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($historyByCust[$cid] ?? [], JSON_UNESCAPED_UNICODE) ?>)'>
                <?= (int)$r['order_count'] ?> đơn · <?= format_vnd($r['total_value']) ?>
              </button>
            </td>
            <td><?= (int)$r['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary"
                onclick='showCustHistory(<?= json_encode($r["customer_name"], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($historyByCust[$cid] ?? [], JSON_UNESCAPED_UNICODE) ?>)' title="Lịch sử đơn xuất">
                <i class="bi bi-clock-history"></i>
              </button>
              <?php if ($canManage): ?>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick='openCustModal(<?= json_encode($r, JSON_UNESCAPED_UNICODE) ?>)' title="Sửa"><i class="bi bi-pencil-square"></i></button>
                <form method="post" class="d-inline" onsubmit="return confirm('Đổi trạng thái khách hàng này?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="customer_id" value="<?= $cid ?>">
                  <input type="hidden" name="new_state" value="<?= (int)$r['is_active'] ? 0 : 1 ?>">
                  <button class="btn btn-sm <?= (int)$r['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"><i class="bi <?= (int)$r['is_active'] ? 'bi-slash-circle' : 'bi-arrow-clockwise' ?>"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="7" class="text-center text-secondary py-5">Không tìm thấy khách hàng nào.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Customer Modal -->
<div class="modal fade" id="custModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="customer_id" id="cId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="cModalTitle">Thêm khách hàng</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-medium">Mã KH *</label><input class="form-control text-uppercase" name="customer_code" id="cCode" placeholder="KH-005" required></div>
          <div class="col-md-8"><label class="form-label fw-medium">Tên khách hàng *</label><input class="form-control" name="customer_name" id="cName" required></div>
          <div class="col-md-4"><label class="form-label fw-medium">Người liên hệ</label><input class="form-control" name="contact_name" id="cContact"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Số điện thoại</label><input class="form-control" name="phone" id="cPhone"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Email</label><input class="form-control" type="email" name="email" id="cEmail"></div>
          <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address" id="cAddr"></div>
          <div class="col-12"><label class="form-label fw-medium">Ghi chú</label><textarea class="form-control" name="note" id="cNote" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Lưu thông tin</button>
      </div>
    </form>
  </div>
</div>

<!-- History Modal -->
<div class="modal fade" id="custHistoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content wms-modal">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Lịch sử đơn xuất: <span id="chTitle" class="text-primary"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-0">
        <div class="table-responsive">
          <table class="table wms-table mb-0">
            <thead><tr><th>Mã phiếu xuất</th><th>Ngày xuất</th><th>Chi nhánh</th><th>Trạng thái</th><th class="text-end">Tổng tiền</th></tr></thead>
            <tbody id="chBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Đóng</button></div>
    </div>
  </div>
</div>

<script>
function openCustModal(c) {
  document.getElementById('cId').value = c ? c.customer_id : 0;
  document.getElementById('cCode').value = c ? c.customer_code : '';
  document.getElementById('cName').value = c ? c.customer_name : '';
  document.getElementById('cContact').value = c ? (c.contact_name || '') : '';
  document.getElementById('cPhone').value = c ? (c.phone || '') : '';
  document.getElementById('cEmail').value = c ? (c.email || '') : '';
  document.getElementById('cAddr').value = c ? (c.address || '') : '';
  document.getElementById('cNote').value = c ? (c.note || '') : '';
  document.getElementById('cModalTitle').textContent = c ? 'Chỉnh sửa khách hàng' : 'Thêm khách hàng mới';
  new bootstrap.Modal(document.getElementById('custModal')).show();
}
function showCustHistory(name, rows) {
  document.getElementById('chTitle').textContent = name;
  const tbody = document.getElementById('chBody');
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-4">Chưa có đơn xuất kho nào cho khách hàng này.</td></tr>';
  } else {
    tbody.innerHTML = rows.map(r => `<tr><td class="fw-semibold text-primary">${r.order_code}</td><td>${r.order_date}</td><td>${r.branch_name}</td><td>${r.status}</td><td class="text-end fw-semibold">${wmsFormatVnd(r.total_amount)}</td></tr>`).join('');
  }
  new bootstrap.Modal(document.getElementById('custHistoryModal')).show();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
