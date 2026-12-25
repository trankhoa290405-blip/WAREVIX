<?php $canManage = $canManage ?? false; ?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Chi nhánh</h1>
    <p class="wms-page-sub">Mỗi chi nhánh tự động có kho mặc định khi tạo mới.</p>
  </div>
  <?php if ($canManage): ?>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg me-1"></i>Thêm chi nhánh</button>
  <?php endif; ?>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table" id="branchesTable">
      <thead><tr><th>Mã</th><th>Tên chi nhánh</th><th>Quản lý</th><th>Điện thoại</th><th>Địa chỉ</th><th>Trạng thái</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="fw-semibold"><?= e($r['branch_code']) ?></td>
          <td class="fw-semibold"><?= e($r['branch_name']) ?></td>
          <td><?= e($r['manager_name'] ?: '—') ?></td>
          <td><?= e($r['phone'] ?: '—') ?></td>
          <td class="small text-secondary"><?= e($r['address'] ?: '—') ?></td>
          <td><?= (int)$r['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></td>
          <td class="text-end">
            <?php if ($canManage): ?>
              <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$r['branch_id'] ?>"><i class="bi bi-pencil"></i></button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-secondary py-4">Chưa có chi nhánh.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canManage): foreach ($rows as $r): ?>
<div class="modal fade" id="editModal<?= (int)$r['branch_id'] ?>" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/branches/<?= (int)$r['branch_id'] ?>/update">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Sửa chi nhánh</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-6"><label class="form-label fw-medium">Mã *</label><input class="form-control" name="branch_code" value="<?= e($r['branch_code']) ?>" required></div>
    <div class="col-6"><label class="form-label fw-medium">Tên *</label><input class="form-control" name="branch_name" value="<?= e($r['branch_name']) ?>" required></div>
    <div class="col-6"><label class="form-label fw-medium">Quản lý</label><input class="form-control" name="manager_name" value="<?= e($r['manager_name'] ?? '') ?>"></div>
    <div class="col-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone" value="<?= e($r['phone'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address" value="<?= e($r['address'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int)$r['is_active'] ? 'checked' : '' ?>><span class="form-check-label">Hoạt động</span></label></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Lưu</button></div>
</form></div></div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/branches">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Thêm chi nhánh</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-6"><label class="form-label fw-medium">Mã chi nhánh *</label><input class="form-control" name="branch_code" required placeholder="VD: DN"></div>
    <div class="col-6"><label class="form-label fw-medium">Tên chi nhánh *</label><input class="form-control" name="branch_name" required></div>
    <div class="col-6"><label class="form-label fw-medium">Quản lý</label><input class="form-control" name="manager_name"></div>
    <div class="col-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone"></div>
    <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Thêm</button></div>
</form></div></div>
<?php endif; ?>
