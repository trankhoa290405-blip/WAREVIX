<?php $canManage = $canManage ?? false; ?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Kho hàng</h1>
    <p class="wms-page-sub">Mỗi chi nhánh có thể có nhiều kho. Kho mặc định được dùng khi tạo phiếu nếu không chọn khác.</p>
  </div>
  <?php if ($canManage): ?>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg me-1"></i>Thêm kho</button>
  <?php endif; ?>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table" id="warehousesTable">
      <thead><tr><th>Mã kho</th><th>Tên kho</th><th>Chi nhánh</th><th>Quản lý</th><th>Điện thoại</th><th class="text-center">Vị trí</th><th class="text-center">Tồn</th><th>Mặc định</th><th>Trạng thái</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($warehouses as $w): ?>
        <tr>
          <td class="fw-semibold"><?= e($w['warehouse_code']) ?></td>
          <td>
            <div class="fw-semibold"><?= e($w['warehouse_name']) ?></div>
            <div class="small text-secondary"><?= e($w['address'] ?: '—') ?></div>
          </td>
          <td><?= e($w['branch_name']) ?></td>
          <td><?= e($w['manager_name'] ?: '—') ?></td>
          <td><?= e($w['phone'] ?: '—') ?></td>
          <td class="text-center"><a href="/locations?warehouse_id=<?= (int)$w['warehouse_id'] ?>" class="text-decoration-none"><?= (int)$w['location_count'] ?></a></td>
          <td class="text-center fw-semibold"><?= format_number($w['total_qty']) ?></td>
          <td><?= (int)$w['is_default'] ? '<span class="wms-badge badge-soft-primary">Mặc định</span>' : '' ?></td>
          <td><?= (int)$w['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></td>
          <td class="text-end">
            <?php if ($canManage): ?><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$w['warehouse_id'] ?>"><i class="bi bi-pencil"></i></button><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$warehouses): ?><tr><td colspan="10" class="text-center text-secondary py-4">Chưa có kho hàng.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canManage): foreach ($warehouses as $w): ?>
<div class="modal fade" id="editModal<?= (int)$w['warehouse_id'] ?>" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/warehouses/<?= (int)$w['warehouse_id'] ?>/update">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Sửa kho hàng</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-6"><label class="form-label fw-medium">Chi nhánh *</label>
      <select class="form-select" name="branch_id" required>
        <?php foreach ($branches as $b): ?><option value="<?= (int)$b['branch_id'] ?>" <?= (int)$w['branch_id'] === (int)$b['branch_id'] ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6"><label class="form-label fw-medium">Mã kho *</label><input class="form-control" name="warehouse_code" value="<?= e($w['warehouse_code']) ?>" required></div>
    <div class="col-12"><label class="form-label fw-medium">Tên kho *</label><input class="form-control" name="warehouse_name" value="<?= e($w['warehouse_name']) ?>" required></div>
    <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address" value="<?= e($w['address'] ?? '') ?>"></div>
    <div class="col-6"><label class="form-label fw-medium">Quản lý</label><input class="form-control" name="manager_name" value="<?= e($w['manager_name'] ?? '') ?>"></div>
    <div class="col-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone" value="<?= e($w['phone'] ?? '') ?>"></div>
    <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1" <?= (int)$w['is_default'] ? 'checked' : '' ?>><span class="form-check-label">Kho mặc định</span></label></div>
    <div class="col-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int)$w['is_active'] ? 'checked' : '' ?>><span class="form-check-label">Hoạt động</span></label></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Lưu</button></div>
</form></div></div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/warehouses">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Thêm kho hàng</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-6"><label class="form-label fw-medium">Chi nhánh *</label>
      <select class="form-select" name="branch_id" required>
        <?php foreach ($branches as $b): ?><option value="<?= (int)$b['branch_id'] ?>"><?= e($b['branch_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6"><label class="form-label fw-medium">Mã kho *</label><input class="form-control" name="warehouse_code" required placeholder="VD: HCM-KHO2"></div>
    <div class="col-12"><label class="form-label fw-medium">Tên kho *</label><input class="form-control" name="warehouse_name" required></div>
    <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address"></div>
    <div class="col-6"><label class="form-label fw-medium">Quản lý</label><input class="form-control" name="manager_name"></div>
    <div class="col-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone"></div>
    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_default" value="1"><span class="form-check-label">Kho mặc định</span></label></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Thêm</button></div>
</form></div></div>
<?php endif; ?>
