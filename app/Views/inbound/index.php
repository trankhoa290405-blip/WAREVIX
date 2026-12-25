<?php
$statuses = ['' => 'Tất cả trạng thái', 'draft' => 'Nháp', 'pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'receiving' => 'Đang nhận', 'completed' => 'Hoàn tất', 'rejected' => 'Từ chối', 'cancelled' => 'Đã hủy'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Nhập kho</h1>
    <p class="wms-page-sub">Phiếu nhập hàng từ nhà cung cấp — quy trình duyệt, nhận hàng, ghi nhận thiếu/hư hỏng, chữ ký và chứng từ.</p>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary" onclick="wmsExportTable('inboundTable','phieu-nhap')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
    <?php if ($canCreate): ?><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createInboundModal"><i class="bi bi-plus-lg me-1"></i>Tạo phiếu nhập</button><?php endif; ?>
  </div>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/inbound">
    <div class="col-md-4"><label class="form-label small fw-medium">Tìm kiếm</label><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Mã phiếu, nhà cung cấp, ghi chú..."></div>
    <div class="col-md-3"><label class="form-label small fw-medium">Trạng thái</label>
      <select class="form-select" name="status">
        <?php foreach ($statuses as $sk => $sl): ?><option value="<?= e($sk) ?>" <?= $status === $sk ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto"><button class="btn btn-primary">Lọc</button> <a href="/inbound" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách phiếu nhập <span class="text-secondary fw-normal ms-1">(<?= count($orders) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table" id="inboundTable">
      <thead><tr><th>Mã phiếu</th><th>Ngày</th><th>Chi nhánh / Kho</th><th>Nhà cung cấp</th><th class="text-center">Dòng</th><th class="text-end">SL đặt</th><th class="text-end">Giá trị</th><th>Trạng thái</th><th>Người tạo</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a href="/inbound/<?= (int)$o['inbound_id'] ?>" class="fw-bold text-decoration-none"><?= e($o['order_code']) ?></a></td>
          <td class="small text-nowrap"><?= e(format_date($o['order_date'])) ?></td>
          <td><div><?= e($o['branch_name']) ?></div><div class="small text-secondary"><?= e($o['warehouse_name'] ?? '—') ?></div></td>
          <td><?= e($o['supplier_name'] ?? '—') ?></td>
          <td class="text-center"><?= (int)$o['item_count'] ?></td>
          <td class="text-end fw-semibold"><?= format_number($o['total_ordered']) ?></td>
          <td class="text-end text-nowrap"><?= format_vnd($o['total_amount']) ?></td>
          <td><?= order_status_badge((string)$o['status'], 'inbound') ?></td>
          <td class="small"><?= e($o['creator_name'] ?? '—') ?></td>
          <td class="text-end"><a href="/inbound/<?= (int)$o['inbound_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="10" class="text-center text-secondary py-5">Chưa có phiếu nhập nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canCreate): ?>
<div class="modal fade" id="createInboundModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable">
  <form class="modal-content wms-modal" method="post" action="/inbound" id="inboundCreateForm">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-arrow-in-down text-primary me-2"></i>Tạo phiếu nhập kho</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label fw-medium">Kho nhận hàng *</label>
          <select class="form-select" name="warehouse_id" required>
            <option value="">— Chọn kho —</option>
            <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>"><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Nhà cung cấp</label>
          <select class="form-select" name="supplier_id">
            <option value="0">— Không chọn —</option>
            <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['supplier_id'] ?>"><?= e($s['company_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Ngày nhập *</label><input type="date" class="form-control" name="order_date" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-3"><label class="form-label fw-medium">Người giao hàng</label><input class="form-control" name="deliverer_name"></div>
        <div class="col-md-3"><label class="form-label fw-medium">SĐT người giao</label><input class="form-control" name="deliverer_phone"></div>
        <div class="col-md-3"><label class="form-label fw-medium">Người nhận hàng</label><input class="form-control" name="receiver_name"></div>
        <div class="col-md-3"><label class="form-label fw-medium">Ghi chú</label><input class="form-control" name="note"></div>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Danh sách sản phẩm nhập</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="wmsAddRow('inboundItems','inboundRowTpl')"><i class="bi bi-plus-lg me-1"></i>Thêm dòng</button>
      </div>
      <div class="table-responsive">
        <table class="table wms-table align-middle">
          <thead><tr><th style="min-width:260px">Sản phẩm *</th><th style="width:120px">SL đặt *</th><th style="width:150px">Đơn giá</th><th style="width:150px" class="text-end">Thành tiền</th><th style="width:40px"></th></tr></thead>
          <tbody id="inboundItems"></tbody>
        </table>
      </div>
      <div class="text-end fw-bold">Tổng cộng: <span id="inboundTotal" class="text-primary">0 ₫</span></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
      <button type="submit" name="submit" value="0" class="btn btn-outline-primary">Lưu nháp</button>
      <button type="submit" name="submit" value="1" class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt</button>
    </div>
  </form>
</div></div>

<template id="inboundRowTpl">
  <tr>
    <td>
      <select class="form-select form-select-sm" name="product_id[]" required onchange="wmsInboundProductChange(this)">
        <option value="">— Chọn sản phẩm —</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" data-price="<?= (float)$p['cost_price'] ?>"><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </td>
    <td><input type="number" min="1" class="form-control form-control-sm" name="ordered_qty[]" value="1" required oninput="wmsInboundRecalc()"></td>
    <td><input type="number" min="0" step="100" class="form-control form-control-sm" name="unit_price[]" value="0" oninput="wmsInboundRecalc()"></td>
    <td class="text-end fw-semibold small inbound-line-total">0 ₫</td>
    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove();wmsInboundRecalc()"><i class="bi bi-x-lg"></i></button></td>
  </tr>
</template>
<script>
function wmsInboundProductChange(sel) {
  var opt = sel.options[sel.selectedIndex];
  var price = opt && opt.dataset.price ? opt.dataset.price : 0;
  var tr = sel.closest('tr');
  tr.querySelector('input[name="unit_price[]"]').value = price;
  wmsInboundRecalc();
}
function wmsInboundRecalc() {
  var total = 0;
  document.querySelectorAll('#inboundItems tr').forEach(function (tr) {
    var qty = Number(tr.querySelector('input[name="ordered_qty[]"]').value) || 0;
    var price = Number(tr.querySelector('input[name="unit_price[]"]').value) || 0;
    var line = qty * price;
    total += line;
    tr.querySelector('.inbound-line-total').textContent = wmsFormatVnd(line);
  });
  var el = document.getElementById('inboundTotal');
  if (el) el.textContent = wmsFormatVnd(total);
}
document.addEventListener('DOMContentLoaded', function () {
  var modal = document.getElementById('createInboundModal');
  if (modal) modal.addEventListener('shown.bs.modal', function () {
    if (document.querySelector('#inboundItems tr') === null) wmsAddRow('inboundItems', 'inboundRowTpl');
  });
});
</script>
<?php endif; ?>
