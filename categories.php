<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();
if (!has_permission('partners.manage') && !is_branch_admin()) {
    require_permission('partners.manage');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $cid = (int)($_POST['category_id'] ?? 0);
    $name = trim($_POST['category_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');

    try {
        if ($action === 'save') {
            if ($name === '') {
                set_flash('danger', 'Tên danh mục không được để trống.');
            } elseif ($cid > 0) {
                $pdo->prepare("UPDATE categories SET category_name = ?, description = ? WHERE category_id = ?")
                    ->execute([$name, $desc, $cid]);
                set_flash('success', "Đã cập nhật danh mục \"{$name}\".");
            } else {
                $pdo->prepare("INSERT INTO categories (category_name, description, is_active) VALUES (?, ?, 1)")
                    ->execute([$name, $desc]);
                set_flash('success', "Đã thêm danh mục \"{$name}\".");
            }
        } elseif ($action === 'toggle' && $cid > 0) {
            $newState = (int)($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE categories SET is_active = ? WHERE category_id = ?")->execute([$newState, $cid]);
            set_flash('success', $newState ? 'Đã kích hoạt lại danh mục.' : 'Đã ngừng sử dụng danh mục.');
        }
    } catch (PDOException $e) {
        set_flash('danger', 'Không lưu được danh mục. Tên danh mục có thể đã tồn tại.');
    }
    header('Location: categories.php');
    exit;
}

$q = trim($_GET['q'] ?? '');
$params = [];
$sql = "SELECT c.*, COUNT(p.product_id) AS total_products,
               SUM(CASE WHEN p.is_active = 1 THEN 1 ELSE 0 END) AS active_products
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.category_id
        WHERE 1=1";
if ($q !== '') {
    $sql .= " AND (c.category_name LIKE ? OR c.description LIKE ?)";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}
$sql .= " GROUP BY c.category_id ORDER BY c.category_name";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$pageTitle = 'Quản lý danh mục';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Quản lý danh mục</h1>
    <p class="wms-page-sub">Phân nhóm sản phẩm và thống kê số lượng SKU theo từng danh mục.</p>
  </div>
  <button class="btn btn-primary" onclick="openCatModal()"><i class="bi bi-plus-lg me-1"></i>Thêm danh mục</button>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-center" method="get">
    <div class="col-md-5">
      <input type="text" class="form-control" name="q" value="<?= h($q) ?>" placeholder="Tìm theo tên hoặc mô tả danh mục...">
    </div>
    <div class="col-auto">
      <button class="btn btn-primary">Tìm kiếm</button>
      <a href="categories.php" class="btn btn-light">Đặt lại</a>
    </div>
  </form>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Tên danh mục</th>
          <th>Mô tả</th>
          <th class="text-center">Số sản phẩm (hoạt động / tổng)</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="fw-semibold text-dark"><i class="bi bi-tag text-primary me-2"></i><?= h($r['category_name']) ?></td>
            <td class="text-secondary"><?= h($r['description'] ?: '—') ?></td>
            <td class="text-center">
              <a href="products.php?category_id=<?= (int)$r['category_id'] ?>" class="wms-badge badge-soft-primary text-decoration-none">
                <?= (int)$r['active_products'] ?> / <?= (int)$r['total_products'] ?> SKU
              </a>
            </td>
            <td>
              <?php if ((int)$r['is_active']): ?>
                <span class="wms-badge badge-soft-success">Hoạt động</span>
              <?php else: ?>
                <span class="wms-badge badge-soft-slate">Ngừng</span>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-primary"
                onclick='openCatModal(<?= json_encode(["id"=>(int)$r["category_id"],"name"=>$r["category_name"],"desc"=>$r["description"]??""], JSON_UNESCAPED_UNICODE) ?>)'>
                <i class="bi bi-pencil-square"></i> Sửa
              </button>
              <form method="post" class="d-inline" onsubmit="return confirm('<?= (int)$r['is_active'] ? 'Ngừng sử dụng danh mục này?' : 'Kích hoạt lại danh mục này?' ?>');">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="category_id" value="<?= (int)$r['category_id'] ?>">
                <input type="hidden" name="new_state" value="<?= (int)$r['is_active'] ? 0 : 1 ?>">
                <button class="btn btn-sm <?= (int)$r['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                  <?= (int)$r['is_active'] ? 'Ngừng' : 'Kích hoạt' ?>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="5" class="text-center text-secondary py-5">Không tìm thấy danh mục nào.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Category Modal -->
<div class="modal fade" id="catModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="category_id" id="catId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="catModalTitle">Thêm danh mục mới</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-medium">Tên danh mục *</label>
          <input type="text" class="form-control" name="category_name" id="catName" required placeholder="vd: Thiết bị âm thanh">
        </div>
        <div class="mb-0">
          <label class="form-label fw-medium">Mô tả</label>
          <textarea class="form-control" name="description" id="catDesc" rows="3" placeholder="Mô tả ngắn về nhóm hàng..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Lưu danh mục</button>
      </div>
    </form>
  </div>
</div>

<script>
function openCatModal(data) {
  document.getElementById('catId').value = data ? data.id : 0;
  document.getElementById('catName').value = data ? data.name : '';
  document.getElementById('catDesc').value = data ? data.desc : '';
  document.getElementById('catModalTitle').textContent = data ? 'Chỉnh sửa danh mục' : 'Thêm danh mục mới';
  new bootstrap.Modal(document.getElementById('catModal')).show();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
