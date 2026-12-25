<?php
$statuses = ['' => 'Tất cả trạng thái', 'draft' => 'Nháp', 'pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'picking' => 'Đang soạn', 'ready_to_dispatch' => 'Chờ bàn giao', 'dispatched' => 'Đã xuất kho', 'delivered' => 'Đã giao', 'delivery_failed' => 'Giao thất bại', 'completed' => 'Hoàn tất', 'rejected' => 'Từ chối', 'cancelled' => 'Đã hủy'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Xuất kho</h1>
    <p class="wms-page-sub">Phiếu xuất kho — duyệt, soạn hàng, bàn giao, giao hàng, chữ ký người nhận và chứng từ.</p>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary" onclick="wmsExportTable('outboundTable','phieu-xuat')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
    <?php if ($canCreate): ?><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createOutboundModal"><i class="bi bi-plus-lg me-1"></i>Tạo phiếu xuất</button><?php endif; ?>
  </div>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/outbound">
    <div class="col-md-4"><label class="form-label small fw-medium">Tìm kiếm</label><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Mã phiếu, khách hàng, ghi chú..."></div>
    <div class="col-md-3"><label class="form-label small fw-medium">Trạng thái</label>
      <select class="form-select" name="status">
        <?php foreach ($statuses as $sk => $sl): ?><option value="<?= e($sk) ?>" <?= $status === $sk ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto"><button class="btn btn-primary">Lọc</button> <a href="/outbound" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách phiếu xuất <span class="text-secondary fw-normal ms-1">(<?= count($orders) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table" id="outboundTable">
      <thead><tr><th>Mã phiếu</th><th>Ngày</th><th>Chi nhánh / Kho</th><th>Khách hàng</th><th class="text-center">Dòng</th><th class="text-end">SL yêu cầu</th><th class="text-end">Giá trị</th><th>Trạng thái</th><th>Người tạo</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a href="/outbound/<?= (int)$o['outbound_id'] ?>" class="fw-bold text-decoration-none"><?= e($o['order_code']) ?></a></td>
          <td class="small text-nowrap"><?= e(format_date($o['order_date'])) ?></td>
          <td><div><?= e($o['branch_name']) ?></div><div class="small text-secondary"><?= e($o['warehouse_name'] ?? '—') ?></div></td>
          <td><?= e($o['customer_name'] ?? '—') ?></td>
          <td class="text-center"><?= (int)$o['item_count'] ?></td>
          <td class="text-end fw-semibold"><?= format_number($o['total_qty']) ?></td>
          <td class="text-end text-nowrap"><?= format_vnd($o['total_amount']) ?></td>
          <td><?= order_status_badge((string)$o['status'], 'outbound') ?></td>
          <td class="small"><?= e($o['creator_name'] ?? '—') ?></td>
          <td class="text-end"><a href="/outbound/<?= (int)$o['outbound_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="10" class="text-center text-secondary py-5">Chưa có phiếu xuất nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canCreate): ?>
<div class="modal fade" id="createOutboundModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable">
  <form class="modal-content wms-modal" method="post" action="/outbound" id="outboundCreateForm">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-box-arrow-up text-primary me-2"></i>Tạo phiếu xuất kho</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label fw-medium">Kho xuất hàng *</label>
          <select class="form-select" name="warehouse_id" id="outboundWarehouse" required>
            <option value="">— Chọn kho —</option>
            <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>" data-branch="<?= (int)$w['branch_id'] ?>"><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Khách hàng</label>
          <select class="form-select" name="customer_id">
            <option value="0">— Không chọn —</option>
            <?php foreach ($customers as $c): ?><option value="<?= (int)$c['customer_id'] ?>"><?= e($c['customer_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Ngày xuất *</label><input type="date" class="form-control" name="order_date" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label fw-medium">Mã đơn bán hàng</label><input class="form-control" name="sales_order_ref" placeholder="SO-..."></div>
        <div class="col-md-4"><label class="form-label fw-medium">Hình thức *</label>
          <select class="form-select" name="mode">
            <option value="workflow">Quy trình đầy đủ (duyệt → soạn → giao)</option>
            <option value="direct">Xuất trực tiếp (trừ tồn ngay)</option>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Ghi chú</label><input class="form-control" name="note"></div>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Sản phẩm xuất</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="wmsAddRow('outboundItems','outboundRowTpl')"><i class="bi bi-plus-lg me-1"></i>Thêm dòng</button>
      </div>
      <div class="table-responsive">
        <table class="table wms-table align-middle">
          <thead><tr><th style="min-width:260px">Sản phẩm *</th><th style="width:110px">SL yêu cầu *</th><th style="width:180px">Khả dụng kho</th><th style="width:140px">Đơn giá</th><th style="width:140px" class="text-end">Thành tiền</th><th style="width:40px"></th></tr></thead>
          <tbody id="outboundItems"></tbody>
        </table>
      </div>
      <div class="text-end fw-bold">Tổng cộng: <span id="outboundTotal" class="text-primary">0 ₫</span></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
      <button type="submit" name="submit" value="0" class="btn btn-outline-primary">Lưu nháp</button>
      <button type="submit" name="submit" value="1" class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt / Xuất</button>
    </div>
  </form>
</div></div>

<template id="outboundRowTpl">
  <tr>
    <td>
      <select class="form-select form-select-sm" name="product_id[]" required onchange="wmsOutboundProductChange(this)">
        <option value="">— Chọn sản phẩm —</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" data-price="<?= (float)$p['sale_price'] ?>"><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </td>
    <td><input type="number" min="1" class="form-control form-control-sm" name="qty[]" value="1" required oninput="wmsOutboundRecalc()"></td>
    <td><span class="wms-badge badge-soft-slate outbound-avail">—</span></td>
    <td><input type="number" min="0" step="100" class="form-control form-control-sm" name="unit_price[]" value="0" oninput="wmsOutboundRecalc()"></td>
    <td class="text-end fw-semibold small outbound-line-total">0 ₫</td>
    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove();wmsOutboundRecalc()"><i class="bi bi-x-lg"></i></button></td>
  </tr>
</template>
<script>
window.WMS_STOCK_MAP = <?= json_encode($stockMap) ?>;
function wmsOutboundWhBranch() {
  var sel = document.getElementById('outboundWarehouse');
  if (!sel) return null;
  var opt = sel.options[sel.selectedIndex];
  return opt && opt.dataset.branch ? Number(opt.dataset.branch) : null;
}
function wmsOutboundProductChange(sel) {
  var opt = sel.options[sel.selectedIndex];
  var tr = sel.closest('tr');
  tr.querySelector('input[name="unit_price[]"]').value = opt && opt.dataset.price ? opt.dataset.price : 0;
  wmsOutboundAvail(tr);
  wmsOutboundRecalc();
}
function wmsOutboundAvail(tr) {
  var sel = tr.querySelector('select[name="product_id[]"]');
  var pid = sel ? Number(sel.value) : 0;
  var branch = wmsOutboundWhBranch();
  var badge = tr.querySelector('.outbound-avail');
  if (!badge) return;
  if (!pid || !branch || !window.WMS_STOCK_MAP[branch] || window.WMS_STOCK_MAP[branch][pid] === undefined) {
    badge.className = 'wms-badge badge-soft-slate outbound-avail';
    badge.textContent = '—';
    return;
  }
  var qty = window.WMS_STOCK_MAP[branch][pid];
  badge.className = 'wms-badge outbound-avail ' + (qty <= 0 ? 'badge-soft-danger' : 'badge-soft-success');
  badge.textContent = 'Khả dụng: ' + qty;
}
function wmsOutboundRecalc() {
  var total = 0;
  document.querySelectorAll('#outboundItems tr').forEach(function (tr) {
    var qty = Number(tr.querySelector('input[name="qty[]"]').value) || 0;
    var price = Number(tr.querySelector('input[name="unit_price[]"]').value) || 0;
    var line = qty * price;
    total += line;
    tr.querySelector('.outbound-line-total').textContent = wmsFormatVnd(line);
  });
  var el = document.getElementById('outboundTotal');
  if (el) el.textContent = wmsFormatVnd(total);
}
document.addEventListener('DOMContentLoaded', function () {
  var modal = document.getElementById('createOutboundModal');
  if (modal) modal.addEventListener('shown.bs.modal', function () {
    if (document.querySelector('#outboundItems tr') === null) wmsAddRow('outboundItems', 'outboundRowTpl');
    document.querySelectorAll('#outboundItems tr').forEach(wmsOutboundAvail);
  });
  var wh = document.getElementById('outboundWarehouse');
  if (wh) wh.addEventListener('change', function () { document.querySelectorAll('#outboundItems tr').forEach(wmsOutboundAvail); });
});
</script>
<?php endif; ?>
