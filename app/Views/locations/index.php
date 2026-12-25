<?php
$typeLabels = ['zone' => 'Khu vực (Zone)', 'rack' => 'Kệ (Rack)', 'shelf' => 'Tầng (Shelf)', 'bin' => 'Ô (Bin)'];
$typeIcons = ['zone' => 'bi-geo-alt', 'rack' => 'bi-grid-3x3-gap', 'shelf' => 'bi-layout-three-columns', 'bin' => 'bi-box'];
$byWh = [];
foreach ($locations as $l) $byWh[(int)$l['warehouse_id']][] = $l;
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Vị trí lưu trữ</h1>
    <p class="wms-page-sub">Phân cấp vị trí: Khu vực (Zone) → Kệ (Rack) → Tầng (Shelf) → Ô (Bin).</p>
  </div>
  <?php if ($canManage): ?><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg me-1"></i>Thêm vị trí</button><?php endif; ?>
</div>

<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/locations">
    <div class="col-md-5">
      <label class="form-label small fw-medium">Lọc theo kho</label>
      <select class="form-select" name="warehouse_id" onchange="this.form.submit()">
        <option value="0">Tất cả kho</option>
        <?php foreach ($warehouses as $w): ?>
          <option value="<?= (int)$w['warehouse_id'] ?>" <?= (int)$warehouseId === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto"><a href="/locations" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<?php if (!$locations): ?>
  <div class="wms-card p-5 text-center text-secondary"><i class="bi bi-geo-alt fs-1 d-block mb-2"></i>Chưa có vị trí lưu trữ.</div>
<?php endif; ?>

<?php foreach ($byWh as $whId => $locs): $whName = $locs[0]['warehouse_name'] ?? ''; ?>
<div class="wms-card mb-3">
  <div class="wms-card-header">
    <h5 class="wms-card-title"><i class="bi bi-house-door me-2 text-primary"></i><?= e($whName) ?></h5>
    <span class="text-secondary small"><?= count($locs) ?> vị trí</span>
  </div>
  <div class="table-responsive">
    <table class="table wms-table mb-0">
      <thead><tr><th>Loại</th><th>Mã vị trí</th><th>Tên vị trí</th><th>Cấp cha</th><th class="text-center">Tồn tại vị trí</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($locs as $l): $stockStmt = $pdo ?? \App\Core\Database::pdo(); $qq = $stockStmt->prepare("SELECT COALESCE(SUM(quantity),0) FROM inventory_locations WHERE location_id = ?"); $qq->execute([(int)$l['location_id']]); $qty = (int)$qq->fetchColumn(); ?>
        <tr>
          <td><span class="wms-badge badge-soft-slate"><i class="bi <?= e($typeIcons[$l['location_type']] ?? 'bi-geo') ?> me-1"></i><?= e($typeLabels[$l['location_type']] ?? $l['location_type']) ?></span></td>
          <td class="fw-semibold"><?= e($l['location_code']) ?></td>
          <td><?= e($l['location_name']) ?></td>
          <td class="text-secondary"><?= e($l['parent_code'] ?: '—') ?></td>
          <td class="text-center fw-semibold"><?= format_number($qty) ?></td>
          <td class="text-end">
            <?php if ($canManage): ?>
              <form method="post" action="/locations/<?= (int)$l['location_id'] ?>/delete" class="d-inline" onsubmit="return confirm('Xóa vị trí này?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endforeach; ?>

<?php if ($canManage): ?>
<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/locations">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Thêm vị trí lưu trữ</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label fw-medium">Kho *</label>
      <select class="form-select" name="warehouse_id" required>
        <option value="">— Chọn kho —</option>
        <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>" <?= (int)$warehouseId === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= e($w['warehouse_name']) ?> (<?= e($w['branch_name']) ?>)</option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6"><label class="form-label fw-medium">Loại vị trí *</label>
      <select class="form-select" name="location_type" required>
        <?php foreach ($typeLabels as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6"><label class="form-label fw-medium">Cấp cha</label>
      <select class="form-select" name="parent_id">
        <option value="0">— Không có —</option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['location_id'] ?>"><?= e($l['warehouse_name'] . ' / ' . $l['location_code']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6"><label class="form-label fw-medium">Mã vị trí *</label><input class="form-control" name="location_code" required placeholder="VD: A-R1-S2-B3"></div>
    <div class="col-6"><label class="form-label fw-medium">Tên vị trí</label><input class="form-control" name="location_name" placeholder="Mặc định = mã"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Thêm</button></div>
</form></div></div>
<?php endif; ?>
