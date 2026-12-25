<?php use App\Core\Auth; ?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Kiểm kê kho</h1>
    <p class="wms-page-sub">Tạo đợt kiểm kê, nhập số đếm thực tế, duyệt và tự động điều chỉnh tồn kho theo chênh lệch.</p>
  </div>
  <?php if (Auth::hasPermission('stocktake.manage')): ?>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createStocktakeModal"><i class="bi bi-plus-lg me-1"></i>Tạo đợt kiểm kê</button>
  <?php endif; ?>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách đợt kiểm kê <span class="text-secondary fw-normal ms-1">(<?= count($stocktakes) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table" id="stocktakesTable">
      <thead><tr><th>Mã đợt</th><th>Chi nhánh / Kho</th><th class="text-center">Sản phẩm</th><th class="text-center">Lệch</th><th>Trạng thái</th><th>Người tạo</th><th>Ngày tạo</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($stocktakes as $s): ?>
        <tr>
          <td><a href="/stocktakes/<?= (int)$s['stocktake_id'] ?>" class="fw-bold text-decoration-none"><?= e($s['stocktake_code']) ?></a></td>
          <td><div><?= e($s['branch_name']) ?></div><div class="small text-secondary"><?= e($s['warehouse_name'] ?? '—') ?></div></td>
          <td class="text-center"><?= (int)$s['item_count'] ?></td>
          <td class="text-center"><?php if ((int)$s['diff_count'] > 0): ?><span class="wms-badge badge-soft-warning"><?= (int)$s['diff_count'] ?> dòng lệch</span><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
          <td><?= status_badge((string)$s['status']) ?></td>
          <td class="small"><?= e($s['creator_name'] ?? '—') ?></td>
          <td class="small text-nowrap"><?= e(format_datetime($s['created_at'])) ?></td>
          <td class="text-end"><a href="/stocktakes/<?= (int)$s['stocktake_id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$stocktakes): ?><tr><td colspan="8" class="text-center text-secondary py-5">Chưa có đợt kiểm kê nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="createStocktakeModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/stocktakes">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-clipboard-check text-primary me-2"></i>Tạo đợt kiểm kê</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label fw-medium">Kho kiểm kê *</label>
      <select class="form-select" name="warehouse_id" required>
        <option value="">— Chọn kho —</option>
        <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>"><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-12"><label class="form-label fw-medium">Ghi chú</label><textarea class="form-control" name="note" rows="2" placeholder="VD: Kiểm kê định kỳ cuối tháng"></textarea></div>
    <div class="col-12"><div class="alert alert-info py-2 small mb-0"><i class="bi bi-info-circle me-1"></i>Hệ thống sẽ chụp lại tồn kho hiện tại của kho đã chọn làm số liệu gốc để đối chiếu.</div></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Tạo đợt kiểm kê</button></div>
</form></div></div>
