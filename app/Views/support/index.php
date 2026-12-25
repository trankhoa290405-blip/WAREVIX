<?php
$statuses = ['open' => 'Mới', 'pending' => 'Chờ phản hồi', 'in_progress' => 'Đang xử lý', 'resolved' => 'Đã giải quyết', 'closed' => 'Đã đóng'];
$priorities = ['low' => 'Thấp', 'normal' => 'Bình thường', 'high' => 'Cao', 'urgent' => 'Khẩn cấp'];
$priorityBadge = ['low' => 'badge-soft-slate', 'normal' => 'badge-soft-info', 'high' => 'badge-soft-warning', 'urgent' => 'badge-soft-danger'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Support Tickets</h1>
    <p class="wms-page-sub">Quản lý yêu cầu hỗ trợ từ người dùng — phản hồi, phân công và cập nhật trạng thái.</p>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-4">
    <div class="wms-card">
      <div class="wms-card-header flex-column align-items-stretch gap-2">
        <h5 class="wms-card-title">Danh sách ticket <span class="text-secondary fw-normal ms-1">(<?= count($tickets) ?>)</span></h5>
        <div class="wms-filter-pills">
          <a href="/support" class="wms-pill <?= $status === '' ? 'active' : '' ?>">Tất cả</a>
          <?php foreach ($statuses as $k => $l): ?>
            <a href="/support?status=<?= e($k) ?>" class="wms-pill <?= $status === $k ? 'active' : '' ?>"><?= e($l) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="list-group list-group-flush wms-ticket-list">
        <?php foreach ($tickets as $t): $active = $selected && (int)$selected['ticket_id'] === (int)$t['ticket_id']; ?>
          <a href="/support?ticket=<?= (int)$t['ticket_id'] ?><?= $status !== '' ? '&status=' . urlencode($status) : '' ?>" class="list-group-item list-group-item-action <?= $active ? 'active-ticket' : '' ?>">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div class="min-w-0">
                <div class="fw-semibold text-truncate"><?= e($t['subject']) ?></div>
                <div class="small text-secondary"><?= e($t['ticket_code']) ?> · <?= e($t['creator_name'] ?? '—') ?></div>
              </div>
              <div class="text-end flex-shrink-0">
                <?= status_badge((string)$t['status']) ?>
                <div class="small text-secondary mt-1" style="font-size:11px;"><?= e(format_datetime($t['updated_at'] ?: $t['created_at'])) ?></div>
              </div>
            </div>
            <div class="mt-1 d-flex gap-1 flex-wrap">
              <span class="wms-badge <?= $priorityBadge[$t['priority']] ?? 'badge-soft-slate' ?>"><?= e($priorities[$t['priority']] ?? $t['priority']) ?></span>
              <span class="wms-badge badge-soft-slate"><i class="bi bi-chat-left-text me-1"></i><?= (int)$t['message_count'] ?></span>
            </div>
          </a>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><div class="text-center text-secondary py-5 small">Chưa có ticket nào.</div><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <?php if ($selected): $sid = (int)$selected['ticket_id']; ?>
      <div class="wms-card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
          <div>
            <h5 class="wms-card-title mb-1"><?= e($selected['subject']) ?> <?= status_badge((string)$selected['status']) ?></h5>
            <div class="small text-secondary">
              <?= e($selected['ticket_code']) ?> · Người tạo: <strong><?= e($selected['creator_name'] ?? '—') ?></strong>
              · Danh mục: <?= e($selected['category']) ?>
              · Cập nhật: <?= e(format_datetime($selected['updated_at'] ?: $selected['created_at'])) ?>
              <?php if (!empty($selected['closed_at'])): ?> · Đóng lúc: <?= e(format_datetime($selected['closed_at'])) ?><?php endif; ?>
            </div>
          </div>
        </div>
        <hr>
        <form method="post" action="/support/ticket/<?= $sid ?>/update" class="row g-2 align-items-end">
          <?= csrf_field() ?>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Trạng thái</label>
            <select name="status" class="form-select form-select-sm">
              <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $selected['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Độ ưu tiên</label>
            <select name="priority" class="form-select form-select-sm">
              <?php foreach ($priorities as $k => $l): ?><option value="<?= e($k) ?>" <?= $selected['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-medium mb-1">Phân công</label>
            <select name="assigned_to" class="form-select form-select-sm">
              <option value="0">— Chưa phân công —</option>
              <?php foreach ($staff as $s): ?><option value="<?= (int)$s['user_id'] ?>" <?= (int)($selected['assigned_to'] ?? 0) === (int)$s['user_id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?> (<?= e(role_label($s['role'])) ?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3 text-end">
            <button class="btn btn-sm btn-primary w-100"><i class="bi bi-save me-1"></i>Lưu cập nhật</button>
          </div>
        </form>
        <div class="small text-secondary mt-2">Người phụ trách hiện tại: <strong><?= e($selected['assignee_name'] ?? '—') ?></strong></div>
      </div>

      <div class="wms-card p-3">
        <h5 class="wms-card-title mb-3">Hội thoại (<?= count($messages) ?>)</h5>
        <div class="wms-chat-thread" id="supportThread">
          <?php foreach ($messages as $m): $isBot = (int)$m['is_bot'] === 1; ?>
            <div class="wms-msg <?= $isBot ? 'msg-bot' : ((int)($m['sender_id'] ?? 0) === (int)($selected['created_by'] ?? 0) ? 'msg-user' : 'msg-staff') ?>">
              <div class="wms-msg-meta">
                <?php if ($isBot): ?><i class="bi bi-robot me-1"></i>Trợ lý tự động<?php else: ?><i class="bi bi-person-circle me-1"></i><?= e($m['sender_name'] ?? 'Người dùng') ?><?php endif; ?>
                <span class="ms-2 text-secondary" style="font-size:11px;"><?= e(format_datetime($m['created_at'])) ?></span>
              </div>
              <div class="wms-msg-bubble"><?= nl2br(e($m['message'])) ?></div>
            </div>
          <?php endforeach; ?>
          <?php if (!$messages): ?><div class="text-secondary small">Chưa có tin nhắn.</div><?php endif; ?>
        </div>

        <?php if ($attachments): ?>
          <div class="mt-3 pt-3 border-top">
            <div class="small fw-semibold mb-2">Tệp đính kèm</div>
            <div class="d-flex flex-wrap gap-2">
              <?php foreach ($attachments as $a): ?>
                <a href="/<?= e($a['file_path']) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="bi bi-paperclip text-primary me-1"></i><?= e($a['file_name']) ?> <span class="text-secondary">(<?= number_format(((int)$a['file_size']) / 1024, 0) ?> KB)</span></a>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <form id="supportReplyForm" class="mt-3 pt-3 border-top" onsubmit="return false" data-ticket="<?= $sid ?>">
          <?= csrf_field() ?>
          <label class="form-label fw-medium small">Trả lời khách hàng</label>
          <textarea class="form-control mb-2" id="supportReplyMessage" rows="3" placeholder="Nhập nội dung phản hồi..."></textarea>
          <div class="input-group">
            <input type="file" class="form-control" id="supportReplyFile">
            <button type="button" class="btn btn-primary" id="supportReplyBtn"><i class="bi bi-send me-1"></i>Gửi phản hồi</button>
          </div>
          <div id="supportReplyAlert" class="small mt-2"></div>
        </form>
      </div>
    <?php else: ?>
      <div class="wms-card p-5 text-center text-secondary">
        <i class="bi bi-headset fs-1 d-block mb-2"></i>Chọn một ticket để xem chi tiết.
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var btn = document.getElementById('supportReplyBtn');
  if (!btn) return;
  btn.addEventListener('click', function () {
    var form = document.getElementById('supportReplyForm');
    var tid = form.dataset.ticket;
    var msg = document.getElementById('supportReplyMessage').value.trim();
    var alertEl = document.getElementById('supportReplyAlert');
    if (!msg) { alertEl.innerHTML = '<span class="text-danger">Vui lòng nhập nội dung.</span>'; return; }
    var fd = new FormData(form);
    fd.set('message', msg);
    var file = document.getElementById('supportReplyFile').files[0];
    if (file) fd.set('attachment', file);
    btn.disabled = true;
    fetch('/api/support/tickets/' + tid + '/messages', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ok) { location.reload(); }
        else { alertEl.innerHTML = '<span class="text-danger">' + (j.error || 'Không thể gửi.') + '</span>'; btn.disabled = false; }
      })
      .catch(function () { alertEl.innerHTML = '<span class="text-danger">Lỗi kết nối.</span>'; btn.disabled = false; });
  });
});
</script>
