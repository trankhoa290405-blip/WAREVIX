<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['user_id'] ?? 0);
    $selfId = (int)current_user()['user_id'];

    try {
        if ($action === 'save') {
            $username = trim($_POST['username'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $role = $_POST['role'] ?? 'staff';
            $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
            $password = $_POST['password'] ?? '';
            $perms = $_POST['permissions'] ?? [];
            if (!is_array($perms)) $perms = [];
            $validPerms = array_values(array_intersect($perms, array_keys(ALL_PERMISSIONS)));

            if (!in_array($role, ['super_admin', 'branch_admin', 'staff'], true)) {
                throw new RuntimeException('Vai trò không hợp lệ.');
            }
            if ($role === 'super_admin') {
                $branchId = null;
                $permsJson = null;
            } else {
                if (!$branchId) throw new RuntimeException('Tài khoản Branch Admin / Staff phải được gán chi nhánh.');
                $permsJson = json_encode($validPerms);
            }

            if ($uid > 0) {
                if ($fullName === '') throw new RuntimeException('Họ tên không được để trống.');
                $pdo->prepare("UPDATE users SET full_name=?, email=?, phone=?, role=?, branch_id=?, permissions=? WHERE user_id=?")
                    ->execute([$fullName, $email, $phone, $role, $branchId, $permsJson, $uid]);
                set_flash('success', "Đã cập nhật tài khoản và phân quyền cho {$fullName}.");
            } else {
                if ($username === '' || $fullName === '' || strlen($password) < 8) {
                    throw new RuntimeException('Nhập đầy đủ username, họ tên và mật khẩu tối thiểu 8 ký tự.');
                }
                $pdo->prepare("INSERT INTO users (branch_id, username, password_hash, full_name, email, phone, role, permissions, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)")
                    ->execute([$branchId, $username, password_hash($password, PASSWORD_DEFAULT), $fullName, $email, $phone, $role, $permsJson]);
                set_flash('success', "Đã tạo tài khoản {$username}.");
            }
        } elseif ($action === 'toggle' && $uid > 0) {
            if ($uid === $selfId) throw new RuntimeException('Không thể tự khóa tài khoản đang đăng nhập.');
            $ns = (int)($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE users SET is_active=? WHERE user_id=?")->execute([$ns, $uid]);
            set_flash('success', $ns ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản.');
        } elseif ($action === 'reset_password' && $uid > 0) {
            $newPass = $_POST['new_password'] ?? '';
            if (strlen($newPass) < 8) throw new RuntimeException('Mật khẩu mới phải tối thiểu 8 ký tự.');
            $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=?")->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid]);
            set_flash('success', 'Đã đặt lại mật khẩu thành công.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e instanceof PDOException ? 'Không lưu được tài khoản (username có thể đã tồn tại).' : $e->getMessage());
    }
    header('Location: users.php');
    exit;
}

$branches = $pdo->query("SELECT branch_id, branch_name FROM branches WHERE is_active=1 ORDER BY branch_name")->fetchAll();
$users = $pdo->query("SELECT u.user_id, u.branch_id, u.username, u.full_name, u.email, u.phone, u.role, u.permissions, u.is_active, u.last_login_at, b.branch_name
                      FROM users u LEFT JOIN branches b ON b.branch_id = u.branch_id
                      ORDER BY FIELD(u.role,'super_admin','branch_admin','staff'), u.user_id")->fetchAll();

$rolePresets = [
    'super_admin'  => default_permissions_for_role('super_admin'),
    'branch_admin' => default_permissions_for_role('branch_admin'),
    'staff'        => default_permissions_for_role('staff'),
];

$pageTitle = 'Tài khoản & phân quyền';
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Tài khoản và phân quyền</h1>
    <p class="wms-page-sub">Quản lý vai trò (Super Admin, Branch Admin, Staff), gán chi nhánh, khóa/mở và phân quyền chức năng.</p>
  </div>
  <button class="btn btn-primary" onclick="openUserModal()"><i class="bi bi-person-plus me-1"></i>Tạo tài khoản</button>
</div>

<!-- Role Summary Strip -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="wms-card p-3 d-flex align-items-center gap-3">
      <div class="wms-kpi-icon icon-blue"><i class="bi bi-shield-fill-check"></i></div>
      <div><div class="fw-bold">Super Admin</div><div class="small text-secondary">Toàn quyền quản trị hệ thống & mọi chi nhánh</div></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="wms-card p-3 d-flex align-items-center gap-3">
      <div class="wms-kpi-icon icon-cyan"><i class="bi bi-building-gear"></i></div>
      <div><div class="fw-bold">Branch Admin</div><div class="small text-secondary">Quản lý nghiệp vụ trong chi nhánh được giao</div></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="wms-card p-3 d-flex align-items-center gap-3">
      <div class="wms-kpi-icon icon-navy"><i class="bi bi-person-badge"></i></div>
      <div><div class="fw-bold">Staff</div><div class="small text-secondary">Thực hiện các nghiệp vụ kho được cấp quyền</div></div>
    </div>
  </div>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Tài khoản</th>
          <th>Vai trò</th>
          <th>Chi nhánh</th>
          <th>Quyền được cấp</th>
          <th>Đăng nhập gần nhất</th>
          <th>Trạng thái</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u):
          $pList = $u['role'] === 'super_admin'
            ? array_keys(ALL_PERMISSIONS)
            : (json_decode((string)$u['permissions'], true) ?: default_permissions_for_role($u['role']));
          $roleBadge = match ($u['role']) {
              'super_admin'  => 'badge-soft-primary',
              'branch_admin' => 'badge-soft-info',
              default        => 'badge-soft-slate',
          };
          $uData = $u;
          $uData['perms_array'] = $pList;
        ?>
          <tr>
            <td>
              <div class="fw-semibold text-dark"><?= h($u['full_name']) ?></div>
              <div class="small text-secondary">@<?= h($u['username']) ?><?= $u['email'] ? ' · ' . h($u['email']) : '' ?></div>
            </td>
            <td><span class="wms-badge <?= $roleBadge ?>"><?= h(role_label($u['role'])) ?></span></td>
            <td><?= h($u['branch_name'] ?? 'Toàn hệ thống') ?></td>
            <td>
              <?php if ($u['role'] === 'super_admin'): ?>
                <span class="wms-badge badge-soft-purple">Toàn hệ thống</span>
              <?php else: ?>
                <span class="small text-secondary"><?= count($pList) ?> / <?= count(ALL_PERMISSIONS) ?> quyền</span>
              <?php endif; ?>
            </td>
            <td class="small text-secondary text-nowrap"><?= format_datetime($u['last_login_at']) ?></td>
            <td>
              <?= (int)$u['is_active'] ? '<span class="wms-badge badge-soft-success">Hoạt động</span>' : '<span class="wms-badge badge-soft-danger">Đã khóa</span>' ?>
            </td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-primary" onclick='openUserModal(<?= json_encode($uData, JSON_UNESCAPED_UNICODE) ?>)' title="Sửa & phân quyền">
                <i class="bi bi-sliders"></i> Sửa
              </button>
              <button type="button" class="btn btn-sm btn-outline-secondary" onclick='openResetModal(<?= (int)$u["user_id"] ?>, <?= json_encode($u["username"]) ?>)' title="Đổi mật khẩu">
                <i class="bi bi-key"></i>
              </button>
              <?php if ((int)$u['user_id'] !== (int)current_user()['user_id']): ?>
                <form method="post" class="d-inline" onsubmit="return confirm('<?= (int)$u['is_active'] ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?> <?= h($u['username']) ?>?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                  <input type="hidden" name="new_state" value="<?= (int)$u['is_active'] ? 0 : 1 ?>">
                  <button class="btn btn-sm <?= (int)$u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" title="<?= (int)$u['is_active'] ? 'Khóa' : 'Mở khóa' ?>">
                    <i class="bi <?= (int)$u['is_active'] ? 'bi-lock' : 'bi-unlock' ?>"></i>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Create / Edit User & Permissions Modal -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="user_id" id="uId" value="0">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="uModalTitle">Tạo tài khoản mới</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label fw-medium">Username *</label>
            <input type="text" class="form-control" name="username" id="uUsername" required>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Họ và tên *</label>
            <input type="text" class="form-control" name="full_name" id="uFullName" required>
          </div>
          <div class="col-md-4" id="uPassWrap">
            <label class="form-label fw-medium">Mật khẩu * (8+ ký tự)</label>
            <input type="password" class="form-control" name="password" id="uPassword" minlength="8">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Email</label>
            <input type="email" class="form-control" name="email" id="uEmail">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Số điện thoại</label>
            <input type="text" class="form-control" name="phone" id="uPhone">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-medium">Vai trò *</label>
            <select class="form-select" name="role" id="uRole" onchange="onRoleChange(true)">
              <option value="staff">Staff (Nhân viên)</option>
              <option value="branch_admin">Branch Admin (Quản trị chi nhánh)</option>
              <option value="super_admin">Super Admin (Toàn hệ thống)</option>
            </select>
          </div>
          <div class="col-md-6" id="uBranchWrap">
            <label class="form-label fw-medium">Chi nhánh được giao *</label>
            <select class="form-select" name="branch_id" id="uBranch">
              <?php foreach ($branches as $b): ?>
                <option value="<?= (int)$b['branch_id'] ?>"><?= h($b['branch_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div id="uPermsWrap" class="border-top pt-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="form-label fw-bold mb-0"><i class="bi bi-shield-lock text-primary me-1"></i>Phân quyền chức năng</label>
            <button type="button" class="btn btn-sm btn-link p-0" onclick="applyRolePreset()">Áp dụng mặc định theo vai trò</button>
          </div>
          <div class="row g-2">
            <?php foreach (ALL_PERMISSIONS as $pkey => $plabel): ?>
              <div class="col-md-6">
                <label class="form-check p-2 px-3 rounded-3 border bg-light w-100" style="cursor:pointer;">
                  <input class="form-check-input perm-chk" type="checkbox" name="permissions[]" value="<?= h($pkey) ?>">
                  <span class="form-check-label small fw-medium"><?= h($plabel) ?></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Lưu tài khoản</button>
      </div>
    </form>
  </div>
</div>

<!-- Admin Reset Password Modal -->
<div class="modal fade" id="resetPassModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content wms-modal" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="user_id" id="rpUserId">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Đặt lại mật khẩu: <span id="rpUsername" class="text-primary"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label fw-medium">Mật khẩu mới * (tối thiểu 8 ký tự)</label>
        <input type="password" class="form-control" name="new_password" minlength="8" required placeholder="Nhập mật khẩu mới">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary">Cập nhật mật khẩu</button>
      </div>
    </form>
  </div>
</div>

<script>
const ROLE_PRESETS = <?= json_encode($rolePresets) ?>;

function onRoleChange(applyPreset) {
  const role = document.getElementById('uRole').value;
  const isSA = role === 'super_admin';
  document.getElementById('uBranchWrap').classList.toggle('d-none', isSA);
  document.getElementById('uPermsWrap').classList.toggle('d-none', isSA);
  if (applyPreset && !isSA) applyRolePreset();
}

function applyRolePreset() {
  const role = document.getElementById('uRole').value;
  const list = ROLE_PRESETS[role] || [];
  document.querySelectorAll('.perm-chk').forEach(chk => {
    chk.checked = list.includes(chk.value);
  });
}

function openUserModal(u) {
  document.getElementById('uId').value = u ? u.user_id : 0;
  document.getElementById('uUsername').value = u ? u.username : '';
  document.getElementById('uUsername').readOnly = !!u;
  document.getElementById('uFullName').value = u ? u.full_name : '';
  document.getElementById('uEmail').value = u ? (u.email || '') : '';
  document.getElementById('uPhone').value = u ? (u.phone || '') : '';
  document.getElementById('uRole').value = u ? u.role : 'staff';
  if (u && u.branch_id) document.getElementById('uBranch').value = u.branch_id;
  document.getElementById('uPassWrap').classList.toggle('d-none', !!u);
  document.getElementById('uPassword').required = !u;
  document.getElementById('uModalTitle').textContent = u ? 'Chỉnh sửa & phân quyền: @' + u.username : 'Tạo tài khoản mới';

  if (u) {
    const perms = u.perms_array || [];
    document.querySelectorAll('.perm-chk').forEach(chk => chk.checked = perms.includes(chk.value));
    onRoleChange(false);
  } else {
    onRoleChange(true);
  }
  new bootstrap.Modal(document.getElementById('userModal')).show();
}

function openResetModal(uid, username) {
  document.getElementById('rpUserId').value = uid;
  document.getElementById('rpUsername').textContent = '@' + username;
  new bootstrap.Modal(document.getElementById('resetPassModal')).show();
}
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
