<?php
$pid = (int)$product['product_id'];
$code = $product['barcode'] ?: $product['sku'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title"><?= e($product['product_name']) ?></h1>
    <p class="wms-page-sub">SKU <?= e($product['sku']) ?> · Mã SP <?= e($product['product_code'] ?? '—') ?> · <?= e($product['category_name'] ?? 'Chưa phân loại') ?></p>
  </div>
  <div class="d-flex gap-2">
    <?php if ($canManage): ?><a href="/products/<?= $pid ?>/edit" class="btn btn-primary"><i class="bi bi-pencil me-1"></i>Sửa sản phẩm</a><?php endif; ?>
    <a href="/products" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Danh sách</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="wms-card p-3 mb-3">
      <?php $primary = $images[0] ?? null; ?>
      <?php if ($primary): ?><img src="/<?= e($primary['file_path']) ?>" class="w-100 rounded-3 mb-3" style="max-height:320px;object-fit:cover" alt=""><?php else: ?><div class="w-100 rounded-3 bg-light d-flex align-items-center justify-content-center mb-3" style="height:240px"><i class="bi bi-image fs-1 text-secondary"></i></div><?php endif; ?>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($images as $img): ?>
          <div class="position-relative">
            <img src="/<?= e($img['file_path']) ?>" class="wms-thumb-lg <?= (int)$img['is_primary'] ? 'border border-primary' : '' ?>" alt="">
            <?php if ($canManage): ?>
              <div class="d-flex gap-1 mt-1">
                <?php if (!(int)$img['is_primary']): ?>
                  <form method="post" action="/products/<?= $pid ?>/images/<?= (int)$img['image_id'] ?>/primary"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary py-0 px-1" title="Đặt đại diện"><i class="bi bi-star"></i></button></form>
                <?php endif; ?>
                <form method="post" action="/products/images/<?= (int)$img['image_id'] ?>/delete" onsubmit="return confirm('Xóa ảnh này?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger py-0 px-1" title="Xóa ảnh"><i class="bi bi-trash"></i></button></form>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($canManage): ?>
        <form method="post" action="/products/<?= $pid ?>/images" enctype="multipart/form-data" class="mt-3">
          <?= csrf_field() ?>
          <label class="form-label small fw-medium">Thêm ảnh vào thư viện</label>
          <div class="input-group input-group-sm">
            <input type="file" class="form-control" name="images[]" accept="image/*" multiple required>
            <button class="btn btn-outline-primary">Tải lên</button>
          </div>
        </form>
      <?php endif; ?>
    </div>

    <div class="wms-card p-3">
      <h5 class="wms-card-title mb-3">Barcode &amp; QR</h5>
      <div class="text-center mb-2"><svg id="barcode"></svg></div>
      <div class="text-center"><canvas id="qrcode"></canvas></div>
      <div class="small text-secondary text-center mt-2">Barcode: <?= e($code) ?></div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Thông tin sản phẩm</h5>
      <div class="row g-3">
        <div class="col-md-4"><div class="text-secondary small">Thương hiệu</div><div class="fw-semibold"><?= e($product['brand'] ?: '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Đơn vị tính</div><div class="fw-semibold"><?= e($product['unit']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Trạng thái</div><div><?= (int)$product['is_active'] ? '<span class="wms-badge badge-soft-success">Đang kinh doanh</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Giá vốn</div><div class="fw-semibold"><?= format_vnd($product['cost_price']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Giá bán</div><div class="fw-semibold text-primary"><?= format_vnd($product['sale_price']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Tồn min / max</div><div class="fw-semibold"><?= (int)$product['default_min_qty'] ?> / <?= (int)$product['max_qty'] ?></div></div>
        <div class="col-12">
          <div class="text-secondary small">Theo dõi</div>
          <?php if ((int)$product['track_batch']): ?><span class="wms-badge badge-soft-info me-1">Lô hàng</span><?php endif; ?>
          <?php if ((int)$product['track_serial']): ?><span class="wms-badge badge-soft-purple me-1">Serial (<?= (int)$serialCount ?> trong kho)</span><?php endif; ?>
          <?php if ((int)$product['track_expiry']): ?><span class="wms-badge badge-soft-warning me-1">Hạn sử dụng</span><?php endif; ?>
          <?php if (!(int)$product['track_batch'] && !(int)$product['track_serial'] && !(int)$product['track_expiry']): ?><span class="text-secondary">Không</span><?php endif; ?>
        </div>
        <div class="col-12"><div class="text-secondary small">Mô tả</div><div><?= nl2br(e($product['description'] ?: '—')) ?></div></div>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Tồn kho theo chi nhánh / kho</h5>
      <div class="table-responsive">
        <table class="table wms-table mb-0">
          <thead><tr><th>Chi nhánh</th><th>Kho</th><th class="text-end">Tồn kho</th><th class="text-end">Đã giữ</th><th class="text-end">Tối thiểu</th><th class="text-end">Tối đa</th></tr></thead>
          <tbody>
          <?php foreach ($inventory as $inv): ?>
            <tr>
              <td><?= e($inv['branch_name']) ?></td>
              <td><?= e($inv['warehouse_name'] ?? '—') ?></td>
              <td class="text-end fw-semibold <?= (int)$inv['quantity'] === 0 ? 'text-danger' : '' ?>"><?= format_number($inv['quantity']) ?></td>
              <td class="text-end"><?= format_number($inv['reserved_quantity']) ?></td>
              <td class="text-end"><?= format_number($inv['min_quantity']) ?></td>
              <td class="text-end"><?= (int)$product['max_qty'] ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$inventory): ?><tr><td colspan="6" class="text-center text-secondary py-3">Sản phẩm chưa có tồn kho.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Lô hàng còn tồn</h5>
      <div class="table-responsive">
        <table class="table wms-table mb-0">
          <thead><tr><th>Số lô</th><th>Chi nhánh</th><th>Kho</th><th>NSX</th><th>HSD</th><th class="text-end">SL</th></tr></thead>
          <tbody>
          <?php foreach ($batches as $b): ?>
            <tr><td class="fw-semibold"><?= e($b['batch_number']) ?></td><td><?= e($b['branch_name']) ?></td><td><?= e($b['warehouse_name'] ?? '—') ?></td><td><?= e(format_date($b['manufacture_date'])) ?></td><td><?= e(format_date($b['expiry_date'])) ?></td><td class="text-end"><?= format_number($b['quantity']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$batches): ?><tr><td colspan="6" class="text-center text-secondary py-3">Chưa có lô hàng.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="wms-card p-3">
      <h5 class="wms-card-title mb-3">Lịch sử biến động (30 gần nhất)</h5>
      <div class="table-responsive">
        <table class="table wms-table mb-0">
          <thead><tr><th>Thời gian</th><th>Loại</th><th>Chi nhánh</th><th class="text-end">Thay đổi</th><th class="text-end">Trước → Sau</th><th>Chứng từ</th><th>Người thực hiện</th></tr></thead>
          <tbody>
          <?php foreach ($movements as $m): $meta = movement_type_meta($m['movement_type']); ?>
            <tr>
              <td class="text-nowrap small"><?= e(format_datetime($m['created_at'])) ?></td>
              <td><span class="wms-badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span></td>
              <td><?= e($m['branch_name']) ?></td>
              <td class="text-end fw-semibold <?= (int)$m['quantity_change'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$m['quantity_change'] > 0 ? '+' : '' ?><?= format_number($m['quantity_change']) ?></td>
              <td class="text-end small"><?= format_number($m['quantity_before']) ?> → <?= format_number($m['quantity_after']) ?></td>
              <td class="small"><?= e($m['ref_code'] ?? '—') ?></td>
              <td class="small"><?= e($m['user_name'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$movements): ?><tr><td colspan="7" class="text-center text-secondary py-3">Chưa có biến động.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  try {
    if (window.JsBarcode) JsBarcode('#barcode', <?= json_encode($code) ?>, {format: 'CODE128', width: 2, height: 60, fontSize: 14, margin: 6});
    if (window.QRCode && QRCode.toCanvas) QRCode.toCanvas(document.getElementById('qrcode'), <?= json_encode($product['qr_code'] ?: $code) ?>, {width: 160, margin: 1});
  } catch (e) {}
});
</script>
