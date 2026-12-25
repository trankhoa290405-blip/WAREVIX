<?php use App\Core\Auth; ?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Trả hàng</h1>
    <p class="wms-page-sub">Phiếu trả hàng từ khách — phân loại nhập lại kho (restock) hoặc hủy bỏ (scrap).</p>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary" onclick="wmsExportTable('returnsTable','phieu-tra-hang')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createReturnModal"><i class="bi bi-plus-lg me-1"></i>Tạo phiếu trả hàng</button>
  </div>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách phiếu trả hàng <span class="text-secondary fw-normal ms-1">(<?= count($returns) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table" id="returnsTable">
      <thead><tr><th>Mã phiếu</th><th>Chi nhánh / Kho</th><th>Khách hàng</th><th>Đơn xuất gốc</th><th class="text-center">Dòng</th><th class="text-end">Tổng SL</th><th>Lý do</th><th>Trạng thái</th><th>Ngày tạo</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($returns as $r): ?>
        <tr>
          <td><a href="/returns/<?= (int)$r['return_id'] ?>" class="fw-bold text-decoration-none"><?= e($r['return_code']) ?></a></td>
          <td><div class="small"><?= e($r['branch_name']) ?></div><div class="small text-secondary"><?= e($r['warehouse_name'] ?? '—') ?></div></td>
          <td><?= e($r['customer_name'] ?? '—') ?></td>
          <td class="small"><?= e($r['outbound_code'] ?? '—') ?></td>
          <td class="text-center"><?= (int)$r['item_count'] ?></td>
          <td class="text-end fw-semibold"><?= format_number($r['total_qty']) ?></td>
          <td class="small text-secondary"><?= e(mb_strimwidth((string)($r['reason'] ?? '—'), 0, 40, '…')) ?></td>
          <td><?= status_badge((string)$r['status']) ?></td>
          <td class="small text-nowrap"><?= e(format_datetime($r['created_at'])) ?></td>
          <td class="text-end"><a href="/returns/<?= (int)$r['return_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$returns): ?><tr><td colspan="10" class="text-center text-secondary py-5">Chưa có phiếu trả hàng nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="createReturnModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable">
  <form class="modal-content wms-modal" method="post" action="/returns" id="returnCreateForm">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-arrow-return-left text-primary me-2"></i>Tạo phiếu trả hàng</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label fw-medium">Kho nhận hàng trả *</label>
          <select class="form-select" name="warehouse_id" required>
            <option value="">— Chọn kho —</option>
            <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>"><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Khách hàng</label>
          <select class="form-select" name="customer_id">
            <option value="0">— Không chọn —</option>
            <?php foreach ($customers as $c): ?><option value="<?= (int)$c['customer_id'] ?>"><?= e($c['customer_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Đơn xuất gốc</label>
          <select class="form-select" name="outbound_id">
            <option value="0">— Không chọn —</option>
            <?php foreach ($outbounds as $o): ?><option value="<?= (int)$o['outbound_id'] ?>"><?= e($o['order_code']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6"><label class="form-label fw-medium">Lý do trả hàng</label><input class="form-control" name="reason" placeholder="VD: Hàng lỗi, sai mẫu mã..."></div>
        <div class="col-md-6"><label class="form-label fw-medium">Ghi chú</label><input class="form-control" name="note"></div>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Sản phẩm trả lại</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="wmsAddRow('returnItems','returnRowTpl')"><i class="bi bi-plus-lg me-1"></i>Thêm dòng</button>
      </div>
      <div class="table-responsive">
        <table class="table wms-table align-middle">
          <thead><tr><th style="min-width:240px">Sản phẩm *</th><th style="width:100px">SL *</th><th style="width:140px">Xử lý</th><th style="width:140px">Số lô</th><th style="width:140px">HSD</th><th style="width:40px"></th></tr></thead>
          <tbody id="returnItems"></tbody>
        </table>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
      <button type="submit" name="submit" value="0" class="btn btn-outline-primary">Lưu nháp</button>
      <button type="submit" name="submit" value="1" class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt</button>
    </div>
  </form>
</div></div>

<template id="returnRowTpl">
  <tr>
    <td>
      <select class="form-select form-select-sm" name="product_id[]" required>
        <option value="">— Chọn sản phẩm —</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>"><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </td>
    <td><input type="number" min="1" class="form-control form-control-sm" name="qty[]" value="1" required></td>
    <td>
      <select class="form-select form-select-sm" name="item_action[]">
        <option value="restock">Nhập lại kho</option>
        <option value="scrap">Hủy bỏ</option>
      </select>
    </td>
    <td><input class="form-control form-control-sm" name="batch_number[]" placeholder="Tùy chọn"></td>
    <td><input type="date" class="form-control form-control-sm" name="expiry_date[]"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="bi bi-x-lg"></i></button></td>
  </tr>
</template>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var modal = document.getElementById('createReturnModal');
  if (modal) modal.addEventListener('shown.bs.modal', function () {
    if (document.querySelector('#returnItems tr') === null) wmsAddRow('returnItems', 'returnRowTpl');
  });
});
</script>
