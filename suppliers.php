<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();
$canManage = has_permission('partners.manage') || is_branch_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['supplier_id'] ?? 0);

    try {
        if ($action === 'save') {
            $code = strtoupper(trim($_POST['supplier_code'] ?? ''));
            $name = trim($_POST['company_name'] ?? '');
            $contact = trim($_POST['contact_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $note = trim($_POST['note'] ?? '');
            if ($code === '' || $name === '') throw new RuntimeException('Mã và tên công ty là bắt buộc.');
            if ($id > 0) {
                $pdo->prepare("UPDATE suppliers SET supplier_code=?, company_name=?, contact_name=?, phone=?, email=?, address=?, note=? WHERE supplier_id=?")
                    ->execute([$code, $name, $contact, $phone, $email, $address, $note, $id]);
                set_flash('success', "Đã cập nhật nhà cung cấp {$name}.");
            } else {
                $pdo->prepare("INSERT INTO suppliers (supplier_code, company_name, contact_name, phone, email, address, note, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
                    ->execute([$code, $name, $contact, $phone, $email, $address, $note]);
                set_flash('success', "Đã thêm nhà cung cấp {$name}.");
            }
        } elseif ($action === 'toggle' && $id > 0) {
            $ns = (int)($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE suppliers SET is_active=? WHERE supplier_id=?")->execute([$ns, $id]);
            set_flash('success', $ns ? 'Đã kích hoạt nhà cung cấp.' : 'Đã ngừng hợp tác nhà cung cấp.');
        }
    } catch (Throwable $e) {
        set_flash('danger', 'Không lưu được nhà cung cấp. Mã NCC có thể đã tồn tại.');
    }
    header('Location: suppliers.php');
    exit;
}

$q = trim($_GET['q'] ?? '');
$params = [];
$sql = "SELECT s.*,
               COUNT(io.inbound_id) AS order_count,
               COALESCE(SUM(CASE WHEN io.status='completed' THEN io.total_amount ELSE 0 END), 0) AS total_spent
        FROM suppliers s
        LEFT JOIN inbound_orders io ON io.supplier_id = s.supplier_id
        WHERE 1=1";
if ($q !== '') {
    $sql .= " AND (s.supplier_code LIKE ? OR s.company_name LIKE ? OR s.contact_name LIKE ? OR s.phone LIKE ?)";
    $params = ["%{$q}%","%{$q}%","%{$q}%","%{$q}%"];
}
$sql .= " GROUP BY s.supplier_id ORDER BY s.company_name";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Preload inbound history per supplier
$historyBySup = [];
$hRows = $pdo->query("SELECT io.supplier_id, io.order_code, io.order_date, io.status, io.total_amount, b.branch_name
                      FROM inbound_orders io JOIN branches b ON b.branch_id=io.branch_id
                      WHERE io.supplier_id IS NOT NULL ORDER BY io.order_date DESC")->fetchAll();
foreach ($hRows as $hr) $historyBySup[(int)$hr['supplier_id']][] = $hr;

$pageTitle = 'Quản lý nhà cung cấp';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý nhà cung cấp</h1>
    <p class="wms-page-sub">Thông tin đối tác cung ứng, đầu mối liên hệ và lịch sử nhập hàng.</p>
  </div>
  <?php if ($canManage): ?>
    <button class="btn btn-primary" onclick="openSupModal()"><i class="bi bi-plus-lg me-1"></i>Thêm nhà cung cấp</button>
  <?php endif; ?>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2" method="get">
    <div class="col-md-5"><input class="form-control" name="q" value="<?= h($q) ?>" placeholder="Tìm mã NCC, tên công ty, người liên hệ, SĐT..."></div>
    <div class="col-auto"><button class="btn btn-primary">Tìm kiếm</button> <a href="suppliers.php" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã NCC</th>
          <th>Tên công ty</th>
          <th>Người liên hệ</th>
          <th>Điện thoại / Email</th>
          <th>Địa chỉ</th>
          <th class="text-end">Lịch sử nhập</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): $sid = (int)$r['supplier_id']; ?>
          <tr>
            <td><span class="wms-badge badge-soft-primary"><?= h($r['supplier_code']) ?></span></td>
            <td class="fw-semibold text-dark"><?= h($r['company_name']) ?></td>
            <td><?= h($r['contact_name'] ?: '—') ?></td>
            <td class="small">
              <div><?= h($r['phone'] ?: '—') ?></div>
              <div class="text-secondary"><?= h($r['email'] ?: '') ?></div>
            </td>
            <td class="small text-secondary" style="max-width:220px;"><?= h($r['address'] ?: '—') ?></td>
            <td class="text-end">
              <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none fw-semibold"
                onclick='showSupHistory(<?= json_encode($r["company_name"], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($historyBySup[$sid] ?? [], JSON_UNESCAPED_UNICODE) ?>)'>
                <?= (int)$r['order_count'] ?> phiếu · <?= format_vnd($r['total_spent']) ?>
              </button>
            </td>
            <td><?= (int)$r['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary"
                onclick='showSupHistory(<?= json_encode($r["company_name"], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($historyBySup[$sid] ?? [], JSON_UNESCAPED_UNICODE) ?>)' title="Lịch sử nhập">
                <i class="bi bi-clock-history"></i>
              </button>
              <?php if ($canManage): ?>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick='openSupModal(<?= json_encode($r, JSON_UNESCAPED_UNICODE) ?>)' title="Sửa"><i class="bi bi-pencil-square"></i></button>
                <form method="post" class="d-inline" onsubmit="return confirm('Đổi trạng thái nhà cung cấp này?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="supplier_id" value="<?= $sid ?>">
                  <input type="hidden" name="new_state" value="<?= (int)$r['is_active'] ? 0 : 1 ?>">
                  <button class="btn btn-sm <?= (int)$r['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"><i class="bi <?= (int)$r['is_active'] ? 'bi-slash-circle' : 'bi-arrow-clockwise' ?>"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-secondary py-5">Không tìm thấy nhà cung cấp nào.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Supplier Modal -->
<div class="modal fade" id="supModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="supplier_id" id="sId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="sModalTitle">Thêm nhà cung cấp</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-medium">Mã NCC *</label><input class="form-control text-uppercase" name="supplier_code" id="sCode" placeholder="NCC-004" required></div>
          <div class="col-md-8"><label class="form-label fw-medium">Tên công ty *</label><input class="form-control" name="company_name" id="sName" required></div>
          <div class="col-md-4"><label class="form-label fw-medium">Người liên hệ</label><input class="form-control" name="contact_name" id="sContact"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Số điện thoại</label><input class="form-control" name="phone" id="sPhone"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Email</label><input class="form-control" type="email" name="email" id="sEmail"></div>
          <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address" id="sAddr"></div>
          <div class="col-12"><label class="form-label fw-medium">Ghi chú</label><textarea class="form-control" name="note" id="sNote" rows="2"></textarea></div>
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
<div class="modal fade" id="supHistoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content wms-modal">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Lịch sử nhập hàng: <span id="shTitle" class="text-primary"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-0">
        <div class="table-responsive">
          <table class="table wms-table mb-0">
            <thead><tr><th>Mã phiếu</th><th>Ngày nhập</th><th>Chi nhánh</th><th>Trạng thái</th><th class="text-end">Tổng tiền</th></tr></thead>
            <tbody id="shBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Đóng</button></div>
    </div>
  </div>
</div>

<script>
function openSupModal(s) {
  document.getElementById('sId').value = s ? s.supplier_id : 0;
  document.getElementById('sCode').value = s ? s.supplier_code : '';
  document.getElementById('sName').value = s ? s.company_name : '';
  document.getElementById('sContact').value = s ? (s.contact_name || '') : '';
  document.getElementById('sPhone').value = s ? (s.phone || '') : '';
  document.getElementById('sEmail').value = s ? (s.email || '') : '';
  document.getElementById('sAddr').value = s ? (s.address || '') : '';
  document.getElementById('sNote').value = s ? (s.note || '') : '';
  document.getElementById('sModalTitle').textContent = s ? 'Chỉnh sửa nhà cung cấp' : 'Thêm nhà cung cấp mới';
  new bootstrap.Modal(document.getElementById('supModal')).show();
}
function showSupHistory(name, rows) {
  document.getElementById('shTitle').textContent = name;
  const tbody = document.getElementById('shBody');
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-4">Chưa có phiếu nhập hàng nào từ nhà cung cấp này.</td></tr>';
  } else {
    tbody.innerHTML = rows.map(r => `<tr><td class="fw-semibold text-primary">${r.order_code}</td><td>${r.order_date}</td><td>${r.branch_name}</td><td>${r.status}</td><td class="text-end fw-semibold">${wmsFormatVnd(r.total_amount)}</td></tr>`).join('');
  }
  new bootstrap.Modal(document.getElementById('supHistoryModal')).show();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
