<?php
$canManage = $canManage ?? false;
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Sản phẩm</h1>
    <p class="wms-page-sub">Quản lý danh mục sản phẩm, hình ảnh, barcode/QR và cờ theo dõi lô / serial / hạn sử dụng.</p>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary" onclick="wmsExportTable('productsTable','san-pham')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
    <?php if ($canManage): ?><a href="/products/create" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Thêm sản phẩm</a><?php endif; ?>
  </div>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-center" method="get">
    <div class="col-md-5"><input type="text" class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="Tìm SKU, tên, barcode, thương hiệu..."></div>
    <div class="col-md-3">
      <select class="form-select" name="category_id">
        <option value="0">Tất cả danh mục</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int)$c['category_id'] ?>" <?= (int)$filters['category_id'] === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <select class="form-select" name="is_active">
        <option value="">Tất cả trạng thái</option>
        <option value="1" <?= $filters['is_active'] === '1' ? 'selected' : '' ?>>Đang kinh doanh</option>
        <option value="0" <?= $filters['is_active'] === '0' ? 'selected' : '' ?>>Đã ngừng</option>
      </select>
    </div>
    <div class="col-auto">
      <button class="btn btn-primary">Tìm kiếm</button>
      <a href="/products" class="btn btn-light">Đặt lại</a>
    </div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header">
    <h5 class="wms-card-title">Danh sách sản phẩm <span class="text-secondary fw-normal ms-1">(<?= count($products) ?>)</span></h5>
  </div>
  <div class="table-responsive">
    <table class="table wms-table align-middle" id="productsTable">
      <thead>
        <tr>
          <th>Ảnh</th><th>SKU / Mã SP</th><th>Sản phẩm</th><th>Danh mục</th><th class="text-end">Giá vốn</th><th class="text-end">Giá bán</th>
          <th class="text-center">Tồn</th><th>Tồn min/max</th><th>Theo dõi</th><th>Trạng thái</th><th class="text-end"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): ?>
          <tr>
            <td>
              <?php if (!empty($p['image_path'])): ?>
                <img src="/<?= e($p['image_path']) ?>" class="wms-thumb" alt="">
              <?php else: ?>
                <div class="wms-thumb d-flex align-items-center justify-content-center bg-light text-secondary"><i class="bi bi-image"></i></div>
              <?php endif; ?>
            </td>
            <td>
              <div class="fw-bold text-dark"><?= e($p['sku']) ?></div>
              <div class="text-secondary small"><?= e($p['barcode'] ?? '') ?> · <?= e($p['product_code'] ?? '') ?></div>
            </td>
            <td>
              <a href="/products/<?= (int)$p['product_id'] ?>" class="fw-semibold text-decoration-none"><?= e($p['product_name']) ?></a>
              <div class="text-secondary small"><?= e($p['brand'] ?? '—') ?></div>
            </td>
            <td><?= e($p['category_name'] ?? '—') ?></td>
            <td class="text-end text-nowrap"><?= format_vnd($p['cost_price']) ?></td>
            <td class="text-end text-nowrap fw-semibold"><?= format_vnd($p['sale_price']) ?></td>
            <td class="text-center fw-semibold"><?= format_number($p['total_qty']) ?> <span class="text-secondary small"><?= e($p['unit']) ?></span></td>
            <td class="small text-secondary"><?= (int)$p['default_min_qty'] ?> / <?= (int)$p['max_qty'] ?></td>
            <td class="small">
              <?php if ((int)$p['track_batch']): ?><span class="wms-badge badge-soft-info">Lô</span><?php endif; ?>
              <?php if ((int)$p['track_serial']): ?><span class="wms-badge badge-soft-purple">Serial</span><?php endif; ?>
              <?php if ((int)$p['track_expiry']): ?><span class="wms-badge badge-soft-warning">HSD</span><?php endif; ?>
            </td>
            <td><?= (int)$p['is_active'] ? '<span class="wms-badge badge-soft-success">Đang bán</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></td>
            <td class="text-end text-nowrap">
              <a href="/products/<?= (int)$p['product_id'] ?>" class="btn btn-sm btn-outline-secondary" title="Chi tiết"><i class="bi bi-eye"></i></a>
              <?php if ($canManage): ?>
                <a href="/products/<?= (int)$p['product_id'] ?>/edit" class="btn btn-sm btn-outline-primary" title="Sửa"><i class="bi bi-pencil"></i></a>
                <form method="post" action="/products/<?= (int)$p['product_id'] ?>/toggle" class="d-inline">
                  <?= csrf_field() ?>
                  <button class="btn btn-sm btn-outline-<?= (int)$p['is_active'] ? 'danger' : 'success' ?>" title="<?= (int)$p['is_active'] ? 'Ngừng bán' : 'Kích hoạt' ?>"><i class="bi <?= (int)$p['is_active'] ? 'bi-slash-circle' : 'bi-check-circle' ?>"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$products): ?><tr><td colspan="11" class="text-center text-secondary py-5">Chưa có sản phẩm phù hợp.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
