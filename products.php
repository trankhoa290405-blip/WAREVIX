<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

$canManage = has_permission('products.manage');
$isSA = is_super_admin();
$bid = user_branch_id();

// Handle discontinue / restore
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $pid = (int)($_POST['product_id'] ?? 0);
    if ($pid > 0 && in_array($action, ['deactivate', 'activate'], true)) {
        $newState = $action === 'activate' ? 1 : 0;
        $pdo->prepare("UPDATE products SET is_active = ? WHERE product_id = ?")->execute([$newState, $pid]);
        set_flash('success', $newState ? 'Đã kích hoạt kinh doanh lại sản phẩm.' : 'Đã chuyển sản phẩm sang trạng thái ngừng kinh doanh.');
    }
    header('Location: products.php');
    exit;
}

$q = trim($_GET['q'] ?? '');
$catFilter = (int)($_GET['category_id'] ?? 0);
$statusFilter = $_GET['status'] ?? 'active';
if (!in_array($statusFilter, ['active', 'inactive', 'all'], true)) $statusFilter = 'active';

$categories = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetchAll();

$params = [];
$branchJoin = $isSA ? '' : ' AND i.branch_id = ' . (int)$bid;
$sql = "SELECT p.product_id, p.sku, p.product_name, p.unit, p.cost_price, p.sale_price, p.default_min_qty,
               p.image_path, p.description, p.is_active, c.category_name,
               COALESCE(SUM(i.quantity), 0) AS total_qty,
               COALESCE(SUM(i.min_quantity), 0) AS total_min
        FROM products p
        LEFT JOIN categories c ON c.category_id = p.category_id
        LEFT JOIN inventory i ON i.product_id = p.product_id{$branchJoin}
        WHERE 1=1";

if ($statusFilter === 'active') $sql .= " AND p.is_active = 1";
elseif ($statusFilter === 'inactive') $sql .= " AND p.is_active = 0";

if ($catFilter > 0) {
    $sql .= " AND p.category_id = ?";
    $params[] = $catFilter;
}
if ($q !== '') {
    $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ?)";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}
$sql .= " GROUP BY p.product_id ORDER BY p.product_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = 'Quản lý sản phẩm';
$loadExcel = true;
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý sản phẩm</h1>
    <p class="wms-page-sub">Danh mục SKU, giá tham khảo, hình ảnh, mức tồn tối thiểu và nhập/xuất Excel.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-success" onclick="wmsExportTable('productsExportTable','danh_sach_san_pham.xlsx')">
      <i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel
    </button>
    <?php if ($canManage): ?>
      <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importModal">
        <i class="bi bi-upload me-1"></i>Import Excel
      </button>
      <a href="product_form.php" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i>Thêm sản phẩm
      </a>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Bar -->
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-center" method="get">
    <div class="col-md-4">
      <div class="input-group">
        <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
        <input type="text" class="form-control border-start-0" name="q" value="<?= h($q) ?>" placeholder="Tìm theo mã SKU hoặc tên sản phẩm...">
      </div>
    </div>
    <div class="col-md-3">
      <select class="form-select" name="category_id">
        <option value="0">Tất cả danh mục</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int)$c['category_id'] ?>" <?= $catFilter === (int)$c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <select class="form-select" name="status">
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Đang kinh doanh</option>
        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Ngừng kinh doanh</option>
        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Tất cả trạng thái</option>
      </select>
    </div>
    <div class="col-md-2 d-flex gap-2">
      <button class="btn btn-primary flex-grow-1">Lọc</button>
      <a href="products.php" class="btn btn-light" title="Đặt lại"><i class="bi bi-arrow-counterclockwise"></i></a>
    </div>
  </form>
</div>

<!-- Table -->
<div class="wms-card">
  <div class="wms-card-header">
    <h5 class="wms-card-title">Danh sách sản phẩm <span class="text-secondary fw-normal ms-1">(<?= count($rows) ?> SKU)</span></h5>
    <span class="text-secondary small"><?= $isSA ? 'Tổng tồn trên tất cả chi nhánh' : 'Tồn kho tại ' . h(current_user()['branch_name']) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Sản phẩm</th>
          <th>SKU</th>
          <th>Danh mục</th>
          <th>ĐVT</th>
          <th class="text-end">Giá vốn</th>
          <th class="text-end">Tổng tồn</th>
          <th class="text-end">Tối thiểu</th>
          <th>Trạng thái</th>
          <?php if ($canManage): ?><th class="text-end">Thao tác</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r):
          $isLow = (int)$r['total_qty'] <= (int)$r['default_min_qty'];
        ?>
          <tr>
            <td>
              <div class="d-flex align-items-center gap-3">
                <?php if (!empty($r['image_path']) && file_exists(__DIR__ . '/' . $r['image_path'])): ?>
                  <img src="<?= h($r['image_path']) ?>" alt="" class="wms-thumb">
                <?php else: ?>
                  <div class="wms-thumb"><i class="bi bi-box-seam"></i></div>
                <?php endif; ?>
                <div class="min-w-0">
                  <div class="fw-semibold text-dark"><?= h($r['product_name']) ?></div>
                  <?php if ($r['description']): ?>
                    <div class="text-secondary text-truncate" style="max-width:260px;font-size:12px;"><?= h($r['description']) ?></div>
                  <?php endif; ?>
                </div>
              </div>
            </td>
            <td><span class="fw-semibold text-primary"><?= h($r['sku']) ?></span></td>
            <td><?= h($r['category_name'] ?? '—') ?></td>
            <td><?= h($r['unit']) ?></td>
            <td class="text-end text-nowrap"><?= format_vnd($r['cost_price']) ?></td>
            <td class="text-end fw-bold <?= $isLow ? 'text-danger' : 'text-dark' ?>"><?= format_number($r['total_qty']) ?></td>
            <td class="text-end text-secondary"><?= format_number($r['default_min_qty']) ?></td>
            <td>
              <?php if ((int)$r['is_active'] === 1): ?>
                <span class="wms-badge badge-soft-success">Đang kinh doanh</span>
              <?php else: ?>
                <span class="wms-badge badge-soft-slate">Ngừng kinh doanh</span>
              <?php endif; ?>
            </td>
            <?php if ($canManage): ?>
              <td class="text-end text-nowrap">
                <a href="product_form.php?id=<?= (int)$r['product_id'] ?>" class="btn btn-sm btn-outline-primary" title="Chỉnh sửa">
                  <i class="bi bi-pencil-square"></i>
                </a>
                <form method="post" class="d-inline" onsubmit="return confirm('<?= (int)$r['is_active'] ? 'Ngừng kinh doanh sản phẩm này?' : 'Kích hoạt lại sản phẩm này?' ?>');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="product_id" value="<?= (int)$r['product_id'] ?>">
                  <input type="hidden" name="action" value="<?= (int)$r['is_active'] ? 'deactivate' : 'activate' ?>">
                  <button class="btn btn-sm <?= (int)$r['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" title="<?= (int)$r['is_active'] ? 'Ngừng kinh doanh' : 'Kích hoạt lại' ?>">
                    <i class="bi <?= (int)$r['is_active'] ? 'bi-slash-circle' : 'bi-arrow-clockwise' ?>"></i>
                  </button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="<?= $canManage ? 9 : 8 ?>" class="text-center text-secondary py-5">Không tìm thấy sản phẩm phù hợp.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Hidden Clean Table for Excel Export -->
<table id="productsExportTable" class="d-none">
  <thead>
    <tr><th>SKU</th><th>Tên sản phẩm</th><th>Danh mục</th><th>Đơn vị tính</th><th>Giá vốn</th><th>Giá bán</th><th>Tồn tối thiểu</th><th>Tồn kho hiện tại</th><th>Mô tả</th><th>Trạng thái</th></tr>
  </thead>
  <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= h($r['sku']) ?></td>
        <td><?= h($r['product_name']) ?></td>
        <td><?= h($r['category_name'] ?? '') ?></td>
        <td><?= h($r['unit']) ?></td>
        <td><?= (float)$r['cost_price'] ?></td>
        <td><?= (float)$r['sale_price'] ?></td>
        <td><?= (int)$r['default_min_qty'] ?></td>
        <td><?= (int)$r['total_qty'] ?></td>
        <td><?= h($r['description'] ?? '') ?></td>
        <td><?= (int)$r['is_active'] ? 'Đang kinh doanh' : 'Ngừng kinh doanh' ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<?php if ($canManage): ?>
<!-- Import Excel Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form class="modal-content wms-modal" method="post" action="products_import.php" id="importForm">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="rows_json" id="importRowsJson">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-excel text-success me-2"></i>Import sản phẩm từ Excel</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small d-flex justify-content-between align-items-center flex-wrap gap-2">
          <span>Hỗ trợ file <strong>.xlsx, .xls, .csv</strong> với các cột: <code>sku, product_name, category, unit, cost_price, sale_price, min_qty, description</code></span>
          <button type="button" class="btn btn-sm btn-outline-primary" onclick="downloadTemplate()">
            <i class="bi bi-download me-1"></i>Tải file mẫu
          </button>
        </div>

        <div class="mb-3">
          <label class="form-label fw-medium">Chọn file Excel / CSV</label>
          <input type="file" class="form-control" id="excelFileInput" accept=".xlsx,.xls,.csv" required>
        </div>

        <div id="importPreviewWrap" class="d-none">
          <div class="small fw-semibold mb-2 text-success" id="importSummaryText"></div>
          <div class="table-responsive border rounded-3" style="max-height:240px;">
            <table class="table table-sm mb-0" id="importPreviewTable">
              <thead class="table-light"><tr><th>SKU</th><th>Tên sản phẩm</th><th>Danh mục</th><th>ĐVT</th><th>Tối thiểu</th></tr></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div id="importErrorText" class="text-danger small mt-2"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary" id="importSubmitBtn" disabled><i class="bi bi-check-lg me-1"></i>Bắt đầu Import</button>
      </div>
    </form>
  </div>
</div>

<script>
function downloadTemplate() {
  const sample = [
    ['sku', 'product_name', 'category', 'unit', 'cost_price', 'sale_price', 'min_qty', 'description'],
    ['WEBCAM-LOG-C920', 'Webcam Logitech C920 HD Pro', 'Phụ kiện', 'Cái', 1450000, 1890000, 10, 'Full HD 1080p, micro kép'],
    ['CAP-HDMI-2M', 'Cáp HDMI 2.1 Ugreen 2m', 'Phụ kiện', 'Sợi', 180000, 260000, 25, 'Hỗ trợ 8K 60Hz bọc dù']
  ];
  if (typeof XLSX !== 'undefined') {
    const ws = XLSX.utils.aoa_to_sheet(sample);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Products');
    XLSX.writeFile(wb, 'mau_import_san_pham.xlsx');
  } else {
    const csv = '\uFEFF' + sample.map(r => r.map(v => `"${v}"`).join(',')).join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    a.download = 'mau_import_san_pham.csv';
    a.click();
  }
}

document.getElementById('excelFileInput')?.addEventListener('change', async function (e) {
  const file = e.target.files[0];
  const errEl = document.getElementById('importErrorText');
  const prevWrap = document.getElementById('importPreviewWrap');
  const tbody = document.querySelector('#importPreviewTable tbody');
  const submitBtn = document.getElementById('importSubmitBtn');
  errEl.textContent = '';
  tbody.innerHTML = '';
  submitBtn.disabled = true;
  prevWrap.classList.add('d-none');

  if (!file) return;
  try {
    let rows = [];
    if (typeof XLSX !== 'undefined') {
      const data = await file.arrayBuffer();
      const wb = XLSX.read(data, { type: 'array' });
      const sheet = wb.Sheets[wb.SheetNames[0]];
      rows = XLSX.utils.sheet_to_json(sheet, { defval: '' });
    } else {
      errEl.textContent = 'Không tải được thư viện đọc Excel (XLSX). Vui lòng kiểm tra kết nối Internet.';
      return;
    }

    const normalized = rows.map(r => ({
      sku: String(r.sku || r.SKU || '').trim(),
      product_name: String(r.product_name || r['Tên sản phẩm'] || r.name || '').trim(),
      category: String(r.category || r['Danh mục'] || '').trim(),
      unit: String(r.unit || r['Đơn vị tính'] || 'Cái').trim(),
      cost_price: Number(r.cost_price || r['Giá vốn'] || 0) || 0,
      sale_price: Number(r.sale_price || r['Giá bán'] || 0) || 0,
      min_qty: parseInt(r.min_qty || r['Tồn tối thiểu'] || 0, 10) || 0,
      description: String(r.description || r['Mô tả'] || '').trim(),
    })).filter(r => r.sku && r.product_name);

    if (!normalized.length) {
      errEl.textContent = 'Không tìm thấy dòng hợp lệ nào (cần tối thiểu cột sku và product_name).';
      return;
    }

    document.getElementById('importRowsJson').value = JSON.stringify(normalized);
    document.getElementById('importSummaryText').textContent = `Đã đọc thành công ${normalized.length} dòng hợp lệ (hiển thị tối đa 10 dòng đầu):`;
    normalized.slice(0, 10).forEach(r => {
      const tr = document.createElement('tr');
      tr.innerHTML = `<td><strong>${r.sku}</strong></td><td>${r.product_name}</td><td>${r.category || '—'}</td><td>${r.unit}</td><td>${r.min_qty}</td>`;
      tbody.appendChild(tr);
    });
    prevWrap.classList.remove('d-none');
    submitBtn.disabled = false;
  } catch (err) {
    errEl.textContent = 'Lỗi đọc file: ' + err.message;
  }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
