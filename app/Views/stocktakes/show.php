<?php
$sid = (int)$stocktake['stocktake_id'];
$st = (string)$stocktake['status'];
$timelineIcons = ['counting' => 'bi-clipboard', 'pending_approval' => 'bi-hourglass-split', 'approved' => 'bi-check-circle-fill', 'rejected' => 'bi-x-circle', 'cancelled' => 'bi-slash-circle'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Kiểm kê <?= e($stocktake['stocktake_code']) ?> <?= status_badge($st) ?></h1>
    <p class="wms-page-sub"><?= e($stocktake['branch_name']) ?> · <?= e($stocktake['warehouse_name'] ?? '—') ?> · Ngày tạo <?= e(format_datetime($stocktake['created_at'])) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($canApprove && $st === 'pending_approval'): ?>
      <form method="post" action="/stocktakes/<?= $sid ?>/action" onsubmit="return confirm('Duyệt kiểm kê sẽ điều chỉnh tồn kho theo số đếm thực tế. Tiếp tục?')"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Duyệt &amp; điều chỉnh tồn</button></form>
      <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal"><i class="bi bi-x-lg me-1"></i>Từ chối</button>
    <?php endif; ?>
    <?php if (in_array($st, ['counting', 'pending_approval'], true)): ?>
      <form method="post" action="/stocktakes/<?= $sid ?>/action" onsubmit="return confirm('Hủy đợt kiểm kê này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-secondary">Hủy đợt</button></form>
    <?php endif; ?>
    <a href="/stocktakes" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Danh sách</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Thông tin đợt kiểm kê</h5>
      <div class="row g-3">
        <div class="col-md-4"><div class="text-secondary small">Chi nhánh</div><div class="fw-semibold"><?= e($stocktake['branch_name']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Kho</div><div class="fw-semibold"><?= e($stocktake['warehouse_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người tạo</div><div class="fw-semibold"><?= e($stocktake['creator_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người duyệt</div><div class="fw-semibold"><?= e($stocktake['approver_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Thời điểm duyệt</div><div class="small"><?= e($stocktake['approved_at'] ? format_datetime($stocktake['approved_at']) : '—') ?></div></div>
        <div class="col-12"><div class="text-secondary small">Ghi chú</div><div><?= e($stocktake['note'] ?: '—') ?></div></div>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Danh sách sản phẩm kiểm kê</h5>
      <?php if ($st === 'counting'): ?>
      <form method="post" action="/stocktakes/<?= $sid ?>/action" id="stocktakeCountForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_counts">
      <?php endif; ?>
      <div class="table-responsive">
        <table class="table wms-table align-middle">
          <thead><tr><th>Sản phẩm</th><th>Vị trí</th><th class="text-end">SL hệ thống</th><th class="text-end">SL thực đếm</th><th class="text-end">Chênh lệch</th><th>Ghi chú</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): $iid = (int)$it['item_id']; $counted = $it['counted_qty']; $diff = (int)$it['difference']; ?>
            <tr>
              <td><div class="fw-semibold small"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?> · <?= e($it['unit']) ?></div></td>
              <td class="small"><?= e($it['location_code'] ?? '—') ?></td>
              <td class="text-end fw-semibold stocktake-system" data-system="<?= (int)$it['system_qty'] ?>"><?= format_number($it['system_qty']) ?></td>
              <td class="text-end" style="width:130px">
                <?php if ($st === 'counting'): ?>
                  <input type="number" min="0" class="form-control form-control-sm text-end stocktake-counted" name="counted[<?= $iid ?>]" value="<?= $counted !== null ? (int)$counted : '' ?>" placeholder="—">
                <?php else: ?>
                  <?= $counted !== null ? format_number($counted) : '—' ?>
                <?php endif; ?>
              </td>
              <td class="text-end fw-semibold stocktake-diff <?= $diff > 0 ? 'text-success' : ($diff < 0 ? 'text-danger' : 'text-secondary') ?>"><?= $diff > 0 ? '+' : '' ?><?= format_number($diff) ?></td>
              <td style="width:180px">
                <?php if ($st === 'counting'): ?>
                  <input class="form-control form-control-sm" name="note[<?= $iid ?>]" value="<?= e($it['note'] ?? '') ?>" placeholder="Ghi chú">
                <?php else: ?>
                  <span class="small text-secondary"><?= e($it['note'] ?? '—') ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$items): ?><tr><td colspan="6" class="text-center text-secondary py-4">Kho không có sản phẩm tồn kho để kiểm kê.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($st === 'counting'): ?>
      <div class="text-end mt-2"><button class="btn btn-primary"><i class="bi bi-save me-1"></i>Lưu số đếm &amp; gửi duyệt</button></div>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="wms-card p-3">
      <h5 class="wms-card-title mb-3">Dòng thời gian xử lý</h5>
      <?php foreach ($timeline as $t): ?>
        <div class="wms-activity-item">
          <div class="wms-activity-icon icon-blue"><i class="bi <?= e($timelineIcons[$t['status']] ?? 'bi-dot') ?>"></i></div>
          <div class="min-w-0">
            <div class="fw-semibold small"><?= e($t['title']) ?></div>
            <?php if (!empty($t['note'])): ?><div class="small text-secondary"><?= e($t['note']) ?></div><?php endif; ?>
            <div class="small text-secondary" style="font-size:11.5px;"><?= e(format_datetime($t['created_at'])) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$timeline): ?><div class="text-secondary small">Chưa có hoạt động.</div><?php endif; ?>
    </div>
  </div>
</div>

<?php if ($st === 'counting'): ?>
<script>
document.querySelectorAll('.stocktake-counted').forEach(function (inp) {
  inp.addEventListener('input', function () {
    var tr = inp.closest('tr');
    var sys = Number(tr.querySelector('.stocktake-system').dataset.system) || 0;
    var diffEl = tr.querySelector('.stocktake-diff');
    if (inp.value === '') { diffEl.textContent = '—'; diffEl.className = 'text-end fw-semibold stocktake-diff text-secondary'; return; }
    var d = (Number(inp.value) || 0) - sys;
    diffEl.textContent = (d > 0 ? '+' : '') + d;
    diffEl.className = 'text-end fw-semibold stocktake-diff ' + (d > 0 ? 'text-success' : (d < 0 ? 'text-danger' : 'text-secondary'));
  });
});
</script>
<?php endif; ?>

<?php if ($st === 'pending_approval' && $canApprove): ?>
<div class="modal fade" id="rejectModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/stocktakes/<?= $sid ?>/action">
  <?= csrf_field() ?><input type="hidden" name="action" value="reject">
  <div class="modal-header"><h5 class="modal-title">Từ chối kết quả kiểm kê</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><label class="form-label fw-medium">Lý do từ chối</label><textarea class="form-control" name="reason" rows="3" required></textarea></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-danger">Từ chối</button></div>
</form></div></div>
<?php endif; ?>
