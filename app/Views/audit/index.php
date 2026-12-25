<?php
$f = $filters ?? ['action' => '', 'entity' => '', 'username' => '', 'from' => '', 'to' => ''];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Nhật ký hệ thống</h1>
    <p class="wms-page-sub">Audit log bất biến — ghi nhận mọi thao tác quan trọng trên hệ thống WMS.</p>
  </div>
</div>

<div class="wms-card p-3 mb-3">
  <form method="get" action="/audit" class="row g-2 align-items-end">
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Hành động</label>
      <input class="form-control form-control-sm" name="action" value="<?= e($f['action']) ?>" placeholder="VD: login">
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Đối tượng</label>
      <select class="form-select form-select-sm" name="entity_type">
        <option value="">— Tất cả —</option>
        <?php foreach ($entities as $en): ?><option value="<?= e($en) ?>" <?= $f['entity'] === $en ? 'selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Người dùng</label>
      <input class="form-control form-control-sm" name="username" value="<?= e($f['username']) ?>" placeholder="Username">
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Từ ngày</label>
      <input type="date" class="form-control form-control-sm" name="from" value="<?= e($f['from']) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Đến ngày</label>
      <input type="date" class="form-control form-control-sm" name="to" value="<?= e($f['to']) ?>">
    </div>
    <div class="col-md-2 d-flex gap-2">
      <button class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i>Lọc</button>
      <a href="/audit" class="btn btn-sm btn-light">Xóa lọc</a>
    </div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Bản ghi <span class="text-secondary fw-normal ms-1">(<?= count($logs) ?>)</span></h5></div>
  <div class="table-responsive">
    <table class="table wms-table">
      <thead><tr><th>Thời gian</th><th>Người dùng</th><th>Hành động</th><th>Đối tượng</th><th>Mô tả</th><th>IP</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td class="small text-nowrap"><?= e(format_datetime($l['created_at'])) ?></td>
          <td class="small fw-semibold"><?= e($l['username'] ?? '—') ?></td>
          <td><span class="wms-badge badge-soft-slate"><?= e($l['action']) ?></span></td>
          <td class="small text-secondary"><?= e($l['entity_type'] ?: '—') ?><?= $l['entity_id'] ? ' #' . (int)$l['entity_id'] : '' ?></td>
          <td class="small"><?= e($l['description'] ?: '—') ?></td>
          <td class="small text-secondary"><?= e($l['ip_address'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?><tr><td colspan="6" class="text-center text-secondary py-5">Không có bản ghi phù hợp.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
