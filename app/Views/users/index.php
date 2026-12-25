<?php
use App\Core\Auth;
$isSuper = Auth::isSuperAdmin();
$roleBadge = ['super_admin' => 'badge-soft-purple', 'branch_admin' => 'badge-soft-info', 'staff' => 'badge-soft-slate'];
$permLabels = $permissions ?? [];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Nhân viên &amp; phân quyền</h1>
    <p class="wms-page-sub">Quản lý tài khoản người dùng, chi nhánh phụ trách và quyền thao tác chi tiết.</p>
  </div>
  <?php if ($isSuper): ?>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createUserModal"><i class="bi bi-person-plus me-1"></i>Thêm nhân viên</button>
  <?php endif; ?>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách tài khoản <span class="text-secondary fw-normal ms-1">(<?= count($users) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table align-middle">
      <thead><tr><th>Nhân viên</th><th>Liên hệ</th><th>Chi nhánh</th><th>Vai trò</th><th>Quyền chi tiết</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th><?php if ($isSuper): ?><th class="text-end"></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $perms = $u['permissions'] ? json_decode((string)$u['permissions'], true) : []; if (!is_array($perms)) $perms = []; $uid = (int)$u['user_id']; ?>
        <tr>
          <td><div class="fw-semibold"><?= e($u['full_name']) ?></div><div class="small text-secondary">@<?= e($u['username']) ?></div></td>
          <td class="small"><div><?= e($u['email'] ?: '—') ?></div><div class="text-secondary"><?= e($u['phone'] ?: '') ?></div></td>
          <td class="small"><?= e($u['branch_name'] ?? 'Toàn hệ thống') ?></td>
          <td><span class="wms-badge <?= $roleBadge[$u['role']] ?? 'badge-soft-slate' ?>"><?= e(role_label($u['role'])) ?></span></td>
          <td style="max-width:320px">
            <?php if ($u['role'] === 'super_admin'): ?>
              <span class="wms-badge badge-soft-purple">Toàn quyền hệ thống</span>
            <?php elseif ($perms): ?>
              <?php foreach ($perms as $pk): ?><span class="wms-badge badge-soft-slate me-1 mb-1" style="font-size:11px;"><?= e($permLabels[$pk] ?? $pk) ?></span><?php endforeach; ?>
            <?php else: ?>
              <span class="text-secondary small">Chưa gán quyền</span>
            <?php endif; ?>
          </td>
          <td><?= (int)$u['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-danger">Đã khóa</span>' ?></td>
          <td class="small text-nowrap"><?= e($u['last_login_at'] ? format_datetime($u['last_login_at']) : '—') ?></td>
          <?php if ($isSuper): ?>
          <td class="text-end text-nowrap">
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editUserModal<?= $uid ?>" title="Sửa"><i class="bi bi-pencil"></i></button>
            <?php if ($uid !== (int)Auth::id()): ?>
              <form method="post" action="/users/<?= $uid ?>/toggle" class="d-inline" onsubmit="return confirm('<?= (int)$u['is_active'] ? 'Khóa' : 'Mở khóa' ?> tài khoản <?= e($u['username']) ?>?')">
                <?= csrf_field() ?><button class="btn btn-sm btn-outline-<?= (int)$u['is_active'] ? 'warning' : 'success' ?>" title="<?= (int)$u['is_active'] ? 'Khóa' : 'Mở khóa' ?>"><i class="bi <?= (int)$u['is_active'] ? 'bi-lock' : 'bi-unlock' ?>"></i></button>
              </form>
            <?php endif; ?>
            <form method="post" action="/users/<?= $uid ?>/reset-password" class="d-inline" onsubmit="return confirm('Đặt lại mật khẩu ngẫu nhiên cho <?= e($u['username']) ?>?')">
              <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" title="Đặt lại mật khẩu"><i class="bi bi-key"></i></button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$users): ?><tr><td colspan="8" class="text-center text-secondary py-5">Chưa có tài khoản.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($isSuper):
  $renderUserForm = function (array $u = null) use ($branches, $permLabels) {
    $uid = $u ? (int)$u['user_id'] : 0;
    $role = $u ? $u['role'] : 'staff';
    $perms = ($u && $u['permissions']) ? json_decode((string)$u['permissions'], true) : [];
    if (!is_array($perms)) $perms = [];
    $branchId = $u ? (int)$u['branch_id'] : 0;
    ?>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label fw-medium">Tên đăng nhập <?= $u ? '' : '*' ?></label>
        <input class="form-control" name="username" value="<?= e($u['username'] ?? '') ?>" <?= $u ? 'disabled' : 'required' ?>>
      </div>
      <div class="col-md-6"><label class="form-label fw-medium">Họ tên *</label><input class="form-control" name="full_name" value="<?= e($u['full_name'] ?? '') ?>" required></div>
      <div class="col-md-6"><label class="form-label fw-medium">Email</label><input type="email" class="form-control" name="email" value="<?= e($u['email'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label fw-medium">Điện thoại</label><input class="form-control" name="phone" value="<?= e($u['phone'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label fw-medium">Vai trò *</label>
        <select class="form-select" name="role">
          <?php foreach (['super_admin' => 'Super Admin', 'branch_admin' => 'Branch Admin', 'staff' => 'Staff'] as $rk => $rl): ?>
            <option value="<?= $rk ?>" <?= $role === $rk ? 'selected' : '' ?>><?= $rl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6"><label class="form-label fw-medium">Chi nhánh</label>
        <select class="form-select" name="branch_id">
          <option value="0">— Không áp dụng (Super Admin) —</option>
          <?php foreach ($branches as $b): ?><option value="<?= (int)$b['branch_id'] ?>" <?= $branchId === (int)$b['branch_id'] ? 'selected' : '' ?>><?= e($b['branch_name']) ?> (<?= e($b['branch_code']) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-6"><label class="form-label fw-medium"><?= $u ? 'Mật khẩu mới (để trống nếu không đổi)' : 'Mật khẩu *' ?></label>
        <input type="password" class="form-control" name="<?= $u ? 'new_password' : 'password' ?>" minlength="6" <?= $u ? '' : 'required' ?>>
      </div>
      <div class="col-md-6 d-flex align-items-end">
        <div class="form-check">
          <input type="hidden" name="is_active" value="0">
          <input class="form-check-input" type="checkbox" name="is_active" value="1" id="uActive<?= $uid ?>" <?= (!$u || (int)$u['is_active']) ? 'checked' : '' ?>>
          <label class="form-check-label" for="uActive<?= $uid ?>">Tài khoản đang hoạt động</label>
        </div>
      </div>
      <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <label class="form-label fw-medium mb-0">Quyền thao tác chi tiết <span class="text-secondary small">(áp dụng cho Branch Admin &amp; Staff)</span></label>
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-light border" onclick="wmsTogglePerms(this.closest('form'), true)">Chọn tất cả</button>
            <button type="button" class="btn btn-sm btn-light border" onclick="wmsTogglePerms(this.closest('form'), false)">Bỏ chọn</button>
          </div>
        </div>
        <div class="row g-2">
          <?php foreach ($permLabels as $pk => $pl): ?>
            <div class="col-md-6">
              <div class="form-check border rounded-3 px-4 py-2 mb-0">
                <input class="form-check-input wms-perm-check" type="checkbox" name="permissions[]" value="<?= e($pk) ?>" id="perm<?= $uid ?>_<?= e(str_replace('.', '_', $pk)) ?>" <?= in_array($pk, $perms, true) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="perm<?= $uid ?>_<?= e(str_replace('.', '_', $pk)) ?>"><?= e($pl) ?><span class="d-block text-secondary" style="font-size:11px;"><?= e($pk) ?></span></label>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php }; ?>

  <div class="modal fade" id="createUserModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content wms-modal" method="post" action="/users">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-person-plus text-primary me-2"></i>Thêm nhân viên</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><?php $renderUserForm(null); ?></div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Tạo tài khoản</button></div>
  </form></div></div>

  <?php foreach ($users as $u): ?>
    <div class="modal fade" id="editUserModal<?= (int)$u['user_id'] ?>" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form class="modal-content wms-modal" method="post" action="/users/<?= (int)$u['user_id'] ?>/update">
      <?= csrf_field() ?>
      <div class="modal-header"><h5 class="modal-title"><i class="bi bi-pencil-square text-primary me-2"></i>Sửa tài khoản @<?= e($u['username']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"><?php $renderUserForm($u); ?></div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Lưu thay đổi</button></div>
    </form></div></div>
  <?php endforeach; ?>
<?php endif; ?>

<script>
function wmsTogglePerms(form, checked) {
  form.querySelectorAll('.wms-perm-check').forEach(function (c) { c.checked = checked; });
}
</script>
