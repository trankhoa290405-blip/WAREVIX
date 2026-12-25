<?php
$isEdit = $product !== null;
$action = $isEdit ? '/products/' . (int)$product['product_id'] . '/update' : '/products';
$v = fn($k, $def = '') => $product[$k] ?? $def;
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title"><?= $isEdit ? 'Sửa sản phẩm' : 'Thêm sản phẩm' ?></h1>
    <p class="wms-page-sub"><?= $isEdit ? 'Cập nhật thông tin, hình ảnh và cờ theo dõi.' : 'Tạo sản phẩm mới — bắt buộc có ảnh đại diện.' ?></p>
  </div>
  <a href="/products" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Quay lại</a>
</div>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-lg-8">
      <div class="wms-card p-4 mb-3">
        <h5 class="wms-card-title mb-3">Thông tin cơ bản</h5>
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-medium">SKU *</label><input class="form-control" name="sku" value="<?= e($v('sku')) ?>" required></div>
          <div class="col-md-4"><label class="form-label fw-medium">Mã sản phẩm</label><input class="form-control" name="product_code" value="<?= e($v('product_code')) ?>" placeholder="Tùy chọn — mặc định = SKU"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Thương hiệu</label><input class="form-control" name="brand" value="<?= e($v('brand')) ?>"></div>
          <div class="col-md-8"><label class="form-label fw-medium">Tên sản phẩm *</label><input class="form-control" name="product_name" value="<?= e($v('product_name')) ?>" required></div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Danh mục</label>
            <select class="form-select" name="category_id">
              <option value="0">— Chọn danh mục —</option>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['category_id'] ?>" <?= (int)$v('category_id', 0) === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3"><label class="form-label fw-medium">Đơn vị tính</label><input class="form-control" name="unit" value="<?= e($v('unit', 'Cái')) ?>"></div>
          <div class="col-md-3"><label class="form-label fw-medium">Giá vốn</label><input type="number" min="0" step="100" class="form-control" name="cost_price" value="<?= e((string)$v('cost_price', '0')) ?>"></div>
          <div class="col-md-3"><label class="form-label fw-medium">Giá bán</label><input type="number" min="0" step="100" class="form-control" name="sale_price" value="<?= e((string)$v('sale_price', '0')) ?>"></div>
          <div class="col-md-3"><label class="form-label fw-medium">Barcode</label><input class="form-control" name="barcode" value="<?= e($v('barcode')) ?>" placeholder="Mặc định = SKU"></div>
          <div class="col-md-3"><label class="form-label fw-medium">Tồn tối thiểu</label><input type="number" min="0" class="form-control" name="default_min_qty" value="<?= (int)$v('default_min_qty', 0) ?>"></div>
          <div class="col-md-3"><label class="form-label fw-medium">Tồn tối đa</label><input type="number" min="0" class="form-control" name="max_qty" value="<?= (int)$v('max_qty', 0) ?>"></div>
          <div class="col-12"><label class="form-label fw-medium">Mô tả</label><textarea class="form-control" name="description" rows="3"><?= e($v('description')) ?></textarea></div>
        </div>
      </div>
      <div class="wms-card p-4">
        <h5 class="wms-card-title mb-3">Theo dõi nâng cao</h5>
        <div class="d-flex flex-wrap gap-4">
          <label class="form-check"><input class="form-check-input" type="checkbox" name="track_batch" value="1" <?= (int)$v('track_batch', 0) ? 'checked' : '' ?>><span class="form-check-label">Theo dõi số lô (batch)</span></label>
          <label class="form-check"><input class="form-check-input" type="checkbox" name="track_serial" value="1" <?= (int)$v('track_serial', 0) ? 'checked' : '' ?>><span class="form-check-label">Theo dõi serial number</span></label>
          <label class="form-check"><input class="form-check-input" type="checkbox" name="track_expiry" value="1" <?= (int)$v('track_expiry', 0) ? 'checked' : '' ?>><span class="form-check-label">Theo dõi hạn sử dụng</span></label>
          <label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int)$v('is_active', 1) ? 'checked' : '' ?>><span class="form-check-label">Đang kinh doanh</span></label>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="wms-card p-4 mb-3">
        <h5 class="wms-card-title mb-3">Ảnh đại diện <?= $isEdit ? '' : '*' ?></h5>
        <?php if ($isEdit && $images): ?>
          <div class="small text-secondary mb-2">Ảnh hiện tại (<?= count($images) ?>):</div>
          <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach ($images as $img): ?>
              <img src="/<?= e($img['file_path']) ?>" class="wms-thumb-lg <?= (int)$img['is_primary'] ? 'border border-primary' : '' ?>" alt="">
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <label class="form-label fw-medium"><?= $isEdit ? 'Thay / thêm ảnh đại diện mới' : 'Chọn ảnh đại diện (bắt buộc)' ?></label>
        <input type="file" class="form-control" name="image" accept="image/*" <?= $isEdit ? '' : 'required' ?> onchange="wmsPreviewImage(this,'imagePreview')">
        <div class="mt-2"><img id="imagePreview" class="wms-thumb-lg d-none" alt=""></div>
        <div class="small text-secondary mt-2">JPG, PNG, WEBP, GIF ≤ 5MB. Ảnh được tự động resize tối đa 1600px.</div>
      </div>
      <div class="wms-card p-4 mb-3">
        <h5 class="wms-card-title mb-3">Thư viện ảnh (nhiều ảnh)</h5>
        <label class="form-label fw-medium">Chọn thêm nhiều ảnh</label>
        <input type="file" class="form-control" name="images[]" accept="image/*" multiple>
        <div class="small text-secondary mt-2">Ảnh sẽ được thêm vào thư viện sản phẩm.</div>
      </div>
      <div class="d-grid gap-2">
        <button type="submit" class="btn btn-primary py-2"><i class="bi bi-check-lg me-1"></i><?= $isEdit ? 'Lưu thay đổi' : 'Tạo sản phẩm' ?></button>
        <a href="/products" class="btn btn-light">Hủy</a>
      </div>
    </div>
  </div>
</form>
