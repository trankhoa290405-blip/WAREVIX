<?php $canManage = $canManage ?? false; ?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Khách hàng</h1>
    <p class="wms-page-sub">Quản lý đối tác nhận hàng.</p>
  </div>
  <?php if ($canManage): ?>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg me-1"></i>Thêm khách hàng</button>
  <?php endif; ?>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table" id="customersTable">
      <thead><tr><th>Mã</th><th>Tên khách hàng</th><th>Người liên hệ</th><th>Điện thoại</th><th>Email</th><th class="text-center">Đơn xuất</th><th class="text-end">Giá trị xuất</th><th>Trạng thái</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="fw-semibold"><?= e($r['customer_code']) ?></td>
          <td class="fw-semibold"><?= e($r['customer_name']) ?></td>
          <td><?= e($r['contact_name'] ?: '—') ?></td>
          <td><?= e($r['phone'] ?: '—') ?></td>
          <td class="small"><?= e($r['email'] ?: '—') ?></td>
          <td class="text-center"><?= (int)$r['order_count'] ?></td>
          <td class="text-end text-nowrap"><?= format_vnd($r['total_value']) ?></td>
          <td><?= (int)$r['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-slate">Ngừng</span>' ?></td>
          <td class="text-end">
            <?php if ($canManage): ?><button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$r['customer_id'] ?>"><i class="bi bi-pencil"></i></button><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-secondary py-4">Chưa có khách hàng.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canManage): foreach ($rows as $r): ?>
<div class="modal fade" id="editModal<?= (int)$r['customer_id'] ?>" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/customers/<?= (int)$r['customer_id'] ?>/update">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Sửa khách hàng</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-4"><label class="form-label fw-medium">Mã *</label><input class="form-control" name="customer_code" value="<?= e($r['customer_code']) ?>" required></div>
    <div class="col-8"><label class="form-label fw-medium">Tên khách hàng *</label><input class="form-control" name="customer_name" value="<?= e($r['customer_name']) ?>" required></div>
    <div class="col-6"><label class="form-label fw-medium">Người liên hệ</label><input class="form-control" name="contact_name" value="<?= e($r['contact_name'] ?? '') ?>"></div>
    <div class="col-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone" value="<?= e($r['phone'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label fw-medium">Email</label><input type="email" class="form-control" name="email" value="<?= e($r['email'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address" value="<?= e($r['address'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int)$r['is_active'] ? 'checked' : '' ?>><span class="form-check-label">Hoạt động</span></label></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Lưu</button></div>
</form></div></div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/customers">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Thêm khách hàng</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-4"><label class="form-label fw-medium">Mã *</label><input class="form-control" name="customer_code" required></div>
    <div class="col-8"><label class="form-label fw-medium">Tên khách hàng *</label><input class="form-control" name="customer_name" required></div>
    <div class="col-6"><label class="form-label fw-medium">Người liên hệ</label><input class="form-control" name="contact_name"></div>
    <div class="col-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone"></div>
    <div class="col-12"><label class="form-label fw-medium">Email</label><input type="email" class="form-control" name="email"></div>
    <div class="col-12"><label class="form-label fw-medium">Địa chỉ</label><input class="form-control" name="address"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Thêm</button></div>
</form></div></div>
<?php endif; ?>
