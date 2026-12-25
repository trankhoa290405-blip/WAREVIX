    </main>
    <footer class="wms-footer">
      <span>© <?= date('Y') ?> <strong>plt solutions</strong> Enterprise Warehouse Management System</span>
      <span class="d-none d-sm-inline">Phiên bản 2.0 · Dữ liệu đồng bộ thời gian thực</span>
    </footer>
  </div>
</div>

<!-- Self Change Password Modal -->
<div class="modal fade" id="changeOwnPasswordModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content wms-modal" method="post" action="account_action.php">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="change_password">
      <input type="hidden" name="redirect" value="<?= h($currentUri) ?>">
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><i class="bi bi-key text-primary me-2"></i>Đổi mật khẩu tài khoản</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-medium">Mật khẩu hiện tại *</label>
          <input type="password" class="form-control" name="current_password" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-medium">Mật khẩu mới * <span class="text-secondary small">(tối thiểu 8 ký tự)</span></label>
          <input type="password" class="form-control" name="new_password" minlength="8" required>
        </div>
        <div class="mb-0">
          <label class="form-label fw-medium">Xác nhận mật khẩu mới *</label>
          <input type="password" class="form-control" name="confirm_password" minlength="8" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Cập nhật mật khẩu</button>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
