<?php
$statuses = ['' => 'Tất cả trạng thái', 'draft' => 'Nháp', 'pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'in_transit' => 'Đang vận chuyển', 'received' => 'Đã nhận', 'cancelled' => 'Đã hủy'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Chuyển kho</h1>
    <p class="wms-page-sub">Điều chuyển hàng hóa giữa các kho / chi nhánh — xuất chuyển, theo dõi vận chuyển và xác nhận nhận hàng.</p>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary" onclick="wmsExportTable('transfersTable','phieu-chuyen-kho')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
    <?php if ($canCreate): ?><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTransferModal"><i class="bi bi-plus-lg me-1"></i>Tạo phiếu chuyển</button><?php endif; ?>
  </div>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/transfers">
    <div class="col-md-4"><label class="form-label small fw-medium">Tìm kiếm</label><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Mã phiếu, ghi chú..."></div>
    <div class="col-md-3"><label class="form-label small fw-medium">Trạng thái</label>
      <select class="form-select" name="status">
        <?php foreach ($statuses as $sk => $sl): ?><option value="<?= e($sk) ?>" <?= $status === $sk ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto"><button class="btn btn-primary">Lọc</button> <a href="/transfers" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách phiếu chuyển kho <span class="text-secondary fw-normal ms-1">(<?= count($transfers) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table" id="transfersTable">
      <thead><tr><th>Mã phiếu</th><th>Ngày</th><th>Kho gửi</th><th>Kho nhận</th><th class="text-center">Dòng</th><th class="text-end">Tổng SL</th><th>Trạng thái</th><th>Người tạo</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($transfers as $t): ?>
        <tr>
          <td><a href="/transfers/<?= (int)$t['transfer_id'] ?>" class="fw-bold text-decoration-none"><?= e($t['transfer_code']) ?></a></td>
          <td class="small text-nowrap"><?= e(format_date($t['transfer_date'])) ?></td>
          <td><div class="fw-semibold small"><?= e($t['from_warehouse_name'] ?? '—') ?></div><div class="small text-secondary"><?= e($t['from_branch_name']) ?></div></td>
          <td><div class="fw-semibold small"><?= e($t['to_warehouse_name'] ?? '—') ?></div><div class="small text-secondary"><?= e($t['to_branch_name']) ?></div></td>
          <td class="text-center"><?= (int)$t['item_count'] ?></td>
          <td class="text-end fw-semibold"><?= format_number($t['total_qty']) ?></td>
          <td><?= status_badge((string)$t['status']) ?></td>
          <td class="small"><?= e($t['creator_name'] ?? '—') ?></td>
          <td class="text-end"><a href="/transfers/<?= (int)$t['transfer_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$transfers): ?><tr><td colspan="9" class="text-center text-secondary py-5">Chưa có phiếu chuyển kho nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canCreate): ?>
<div class="modal fade" id="createTransferModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable">
  <form class="modal-content wms-modal" method="post" action="/transfers" id="transferCreateForm">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-arrow-left-right text-primary me-2"></i>Tạo phiếu chuyển kho</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <div class="row g-3 mb-3">
        <div class="col-md-4"><label class="form-label fw-medium">Kho gửi *</label>
          <select class="form-select" name="from_warehouse_id" id="trFromWh" required>
            <option value="">— Chọn kho gửi —</option>
            <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>" data-branch="<?= (int)$w['branch_id'] ?>"><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Kho nhận *</label>
          <select class="form-select" name="to_warehouse_id" required>
            <option value="">— Chọn kho nhận —</option>
            <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>"><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label fw-medium">Ngày chuyển *</label><input type="date" class="form-control" name="transfer_date" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-12"><label class="form-label fw-medium">Ghi chú</label><input class="form-control" name="note"></div>
      </div>
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0">Sản phẩm chuyển</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="wmsAddRow('transferItems','transferRowTpl')"><i class="bi bi-plus-lg me-1"></i>Thêm dòng</button>
      </div>
      <div class="table-responsive">
        <table class="table wms-table align-middle">
          <thead><tr><th style="min-width:280px">Sản phẩm *</th><th style="width:130px">Số lượng *</th><th style="width:180px">Tồn kho gửi</th><th style="width:40px"></th></tr></thead>
          <tbody id="transferItems"></tbody>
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

<template id="transferRowTpl">
  <tr>
    <td>
      <select class="form-select form-select-sm" name="product_id[]" required onchange="wmsTransferStock(this)">
        <option value="">— Chọn sản phẩm —</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>"><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </td>
    <td><input type="number" min="1" class="form-control form-control-sm" name="qty[]" value="1" required></td>
    <td><span class="wms-badge badge-soft-slate transfer-stock">—</span></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove()"><i class="bi bi-x-lg"></i></button></td>
  </tr>
</template>
<script>
window.WMS_STOCK_MAP = <?= json_encode($stockMap) ?>;
function wmsTransferStock(sel) {
  var tr = sel.closest('tr');
  var pid = Number(sel.value) || 0;
  var fromSel = document.getElementById('trFromWh');
  var fromOpt = fromSel ? fromSel.options[fromSel.selectedIndex] : null;
  var branch = fromOpt && fromOpt.dataset.branch ? Number(fromOpt.dataset.branch) : null;
  var badge = tr.querySelector('.transfer-stock');
  if (!badge) return;
  if (!branch || !pid || !window.WMS_STOCK_MAP[branch] || window.WMS_STOCK_MAP[branch][pid] === undefined) {
    badge.className = 'wms-badge badge-soft-slate transfer-stock';
    badge.textContent = '—';
    return;
  }
  var qty = window.WMS_STOCK_MAP[branch][pid];
  badge.className = 'wms-badge transfer-stock ' + (qty <= 0 ? 'badge-soft-danger' : 'badge-soft-success');
  badge.textContent = 'Tồn: ' + qty;
}
document.addEventListener('DOMContentLoaded', function () {
  var modal = document.getElementById('createTransferModal');
  if (modal) modal.addEventListener('shown.bs.modal', function () {
    if (document.querySelector('#transferItems tr') === null) wmsAddRow('transferItems', 'transferRowTpl');
  });
  var fromSel = document.getElementById('trFromWh');
  if (fromSel) fromSel.addEventListener('change', function () {
    document.querySelectorAll('#transferItems select[name="product_id[]"]').forEach(function (s) { if (s.value) wmsTransferStock(s); });
  });
});
</script>
<?php endif; ?>
