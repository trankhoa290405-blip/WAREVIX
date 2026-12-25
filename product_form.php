<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_permission('products.manage');

$id = (int)($_GET['id'] ?? 0);
$product = [
    'sku' => '',
    'product_name' => '',
    'category_id' => '',
    'unit' => 'Cái',
    'cost_price' => 0,
    'sale_price' => 0,
    'default_min_qty' => 10,
    'image_path' => '',
    'description' => '',
    'is_active' => 1,
];
if ($id) {
    $st = $pdo->prepare("SELECT * FROM products WHERE product_id = ?");
    $st->execute([$id]);
    $found = $st->fetch();
    if (!$found) {
        set_flash('danger', 'Không tìm thấy sản phẩm.');
        header('Location: products.php');
        exit;
    }
    $product = $found;
}

$categories = $pdo->query("SELECT * FROM categories WHERE is_active = 1 OR category_id = " . (int)($product['category_id'] ?: 0) . " ORDER BY category_name")->fetchAll();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $sku = strtoupper(trim($_POST['sku'] ?? ''));
    $name = trim($_POST['product_name'] ?? '');
    $cat = (int)($_POST['category_id'] ?? 0);
    $unit = trim($_POST['unit'] ?? 'Cái') ?: 'Cái';
    $cost = max(0, (float)($_POST['cost_price'] ?? 0));
    $sale = max(0, (float)($_POST['sale_price'] ?? 0));
    $minQty = max(0, (int)($_POST['default_min_qty'] ?? 0));
    $desc = trim($_POST['description'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $syncMin = isset($_POST['sync_min_all']);
    $imagePath = $product['image_path'];

    if ($sku === '' || $name === '') {
        $error = 'Mã SKU và tên sản phẩm là bắt buộc.';
    }

    // Handle optional image upload
    if (!$error && !empty($_FILES['image']['name'])) {
        $file = $_FILES['image'];
        if ($file['error'] === UPLOAD_ERR_OK) {
            if ($file['size'] > 2 * 1024 * 1024) {
                $error = 'Ảnh sản phẩm không được vượt quá 2MB.';
            } else {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                if (!in_array($ext, $allowed, true) || !in_array($mime, $allowedMimes, true)) {
                    $error = 'Định dạng ảnh không hợp lệ (chỉ chấp nhận JPG, PNG, WEBP, GIF).';
                } else {
                    $uploadDir = __DIR__ . '/uploads/products';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);
                    $fname = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    if (move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $fname)) {
                        $imagePath = 'uploads/products/' . $fname;
                    } else {
                        $error = 'Không thể lưu file ảnh tải lên.';
                    }
                }
            }
        } elseif ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            $error = 'Lỗi tải ảnh lên (mã ' . $file['error'] . ').';
        }
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();
            if ($id) {
                $st = $pdo->prepare("UPDATE products SET sku=?, product_name=?, category_id=?, unit=?, cost_price=?, sale_price=?, default_min_qty=?, image_path=?, description=?, is_active=? WHERE product_id=?");
                $st->execute([$sku, $name, $cat ?: null, $unit, $cost, $sale, $minQty, $imagePath, $desc, $isActive, $id]);
                if ($syncMin) {
                    $pdo->prepare("UPDATE inventory SET min_quantity = ? WHERE product_id = ?")->execute([$minQty, $id]);
                }
                set_flash('success', "Đã cập nhật sản phẩm {$sku}.");
            } else {
                $st = $pdo->prepare("INSERT INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, image_path, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $st->execute([$sku, $name, $cat ?: null, $unit, $cost, $sale, $minQty, $imagePath, $desc, $isActive]);
                $id = (int)$pdo->lastInsertId();
                $branchIds = $pdo->query("SELECT branch_id FROM branches WHERE is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
                $ins = $pdo->prepare("INSERT INTO inventory (product_id, branch_id, quantity, min_quantity) VALUES (?, ?, 0, ?)");
                foreach ($branchIds as $bid) {
                    $ins->execute([$id, (int)$bid, $minQty]);
                }
                set_flash('success', "Đã thêm sản phẩm mới {$sku} và khởi tạo tồn kho tại các chi nhánh.");
            }
            $pdo->commit();
            header('Location: products.php');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Không thể lưu sản phẩm. Mã SKU có thể đã tồn tại.';
        }
    }

    $product = array_merge($product, [
        'sku' => $sku, 'product_name' => $name, 'category_id' => $cat,
        'unit' => $unit, 'cost_price' => $cost, 'sale_price' => $sale,
        'default_min_qty' => $minQty, 'description' => $desc, 'is_active' => $isActive,
    ]);
}

$pageTitle = $id ? 'Chỉnh sửa sản phẩm' : 'Thêm sản phẩm mới';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title"><?= $id ? 'Chỉnh sửa sản phẩm' : 'Thêm sản phẩm mới' ?></h1>
    <p class="wms-page-sub">Khai báo thông tin SKU, danh mục, đơn vị tính, hình ảnh và mức tồn tối thiểu.</p>
  </div>
  <a href="products.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Quay lại danh sách</a>
</div>

<?php if ($error): ?>
  <div class="alert alert-danger d-flex align-items-center gap-2"><i class="bi bi-exclamation-circle-fill"></i><?= h($error) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="wms-card p-4">
        <h5 class="wms-card-title mb-3">Thông tin cơ bản</h5>
        <div class="row g-3">
          <div class="col-md-5">
            <label class="form-label fw-medium">Mã SKU *</label>
            <input type="text" class="form-control text-uppercase" name="sku" required value="<?= h($product['sku']) ?>" placeholder="vd: LAP-DELL-002">
          </div>
          <div class="col-md-7">
            <label class="form-label fw-medium">Tên sản phẩm *</label>
            <input type="text" class="form-control" name="product_name" required value="<?= h($product['product_name']) ?>" placeholder="Nhập tên sản phẩm đầy đủ">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Danh mục</label>
            <select class="form-select" name="category_id">
              <option value="">-- Chọn danh mục --</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['category_id'] ?>" <?= (string)$product['category_id'] === (string)$c['category_id'] ? 'selected' : '' ?>><?= h($c['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Đơn vị tính *</label>
            <input type="text" class="form-control" name="unit" required value="<?= h($product['unit']) ?>" placeholder="Cái, Hộp, Bộ, Ream...">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Giá vốn nhập (VNĐ)</label>
            <input type="number" class="form-control" name="cost_price" min="0" step="100" value="<?= (float)$product['cost_price'] ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Giá xuất dự kiến (VNĐ)</label>
            <input type="number" class="form-control" name="sale_price" min="0" step="100" value="<?= (float)$product['sale_price'] ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Mức tồn tối thiểu *</label>
            <input type="number" class="form-control" name="default_min_qty" min="0" value="<?= (int)$product['default_min_qty'] ?>">
          </div>
          <?php if ($id): ?>
            <div class="col-12">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="sync_min_all" id="syncMinAll">
                <label class="form-check-label small text-secondary" for="syncMinAll">
                  Áp dụng mức tồn tối thiểu này cho tất cả chi nhánh hiện có
                </label>
              </div>
            </div>
          <?php endif; ?>
          <div class="col-12">
            <label class="form-label fw-medium">Mô tả sản phẩm</label>
            <textarea class="form-control" name="description" rows="4" placeholder="Thông số kỹ thuật, quy cách đóng gói, ghi chú..."><?= h($product['description']) ?></textarea>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="wms-card p-4 mb-3">
        <h5 class="wms-card-title mb-3">Ảnh sản phẩm</h5>
        <div class="border rounded-3 p-3 text-center bg-light mb-3" style="min-height:190px;display:grid;place-items:center;">
          <?php if (!empty($product['image_path']) && file_exists(__DIR__ . '/' . $product['image_path'])): ?>
            <img id="imgPreview" src="<?= h($product['image_path']) ?>" alt="Preview" class="img-fluid rounded-2" style="max-height:180px;">
          <?php else: ?>
            <img id="imgPreview" src="" alt="Preview" class="img-fluid rounded-2 d-none" style="max-height:180px;">
            <div id="imgPlaceholder" class="text-secondary">
              <i class="bi bi-image fs-1 d-block mb-1"></i>
              <div class="small">Chưa có ảnh sản phẩm</div>
            </div>
          <?php endif; ?>
        </div>
        <input type="file" class="form-control" name="image" id="imgInput" accept=".jpg,.jpeg,.png,.webp,.gif">
        <div class="form-text">JPG, PNG, WEBP tối đa 2MB.</div>
      </div>

      <div class="wms-card p-4">
        <h5 class="wms-card-title mb-3">Trạng thái kinh doanh</h5>
        <div class="form-check form-switch mb-4">
          <input class="form-check-input" type="checkbox" role="switch" id="isActive" name="is_active" <?= (int)$product['is_active'] ? 'checked' : '' ?>>
          <label class="form-check-label fw-medium" for="isActive">Đang kinh doanh</label>
        </div>
        <div class="d-grid gap-2">
          <button type="submit" class="btn btn-primary py-2"><i class="bi bi-check-lg me-1"></i>Lưu sản phẩm</button>
          <a href="products.php" class="btn btn-light">Hủy bỏ</a>
        </div>
      </div>
    </div>
  </div>
</form>

<script>
document.getElementById('imgInput')?.addEventListener('change', function (e) {
  const file = e.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = ev => {
    const img = document.getElementById('imgPreview');
    const ph = document.getElementById('imgPlaceholder');
    img.src = ev.target.result;
    img.classList.remove('d-none');
    if (ph) ph.classList.add('d-none');
  };
  reader.readAsDataURL(file);
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
