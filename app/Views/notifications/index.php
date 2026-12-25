<?php
$typeIcons = [
  'low_stock' => ['bi-exclamation-triangle-fill text-warning', 'bg-warning-subtle'],
  'out_of_stock' => ['bi-x-octagon-fill text-danger', 'bg-danger-subtle'],
  'expiring' => ['bi-hourglass-split text-danger', 'bg-danger-subtle'],
  'inbound_pending' => ['bi-clipboard-check-fill text-primary', 'bg-primary-subtle'],
  'inbound_approved' => ['bi-clipboard-check-fill text-primary', 'bg-primary-subtle'],
  'outbound_pending' => ['bi-box-arrow-up text-primary', 'bg-primary-subtle'],
  'transfer_pending' => ['bi-truck text-info', 'bg-info-subtle'],
  'support_new' => ['bi-headset text-primary', 'bg-primary-subtle'],
  'support_reply' => ['bi-chat-dots-fill text-primary', 'bg-primary-subtle'],
  'support_new_reply' => ['bi-chat-dots-fill text-primary', 'bg-primary-subtle'],
  'system' => ['bi-bell-fill text-primary', 'bg-primary-subtle'],
];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Thông báo</h1>
    <p class="wms-page-sub">Toàn bộ thông báo và cảnh báo hệ thống dành cho bạn.</p>
  </div>
  <form method="post" action="/notifications/read-all">
    <?= csrf_field() ?>
    <input type="hidden" name="redirect" value="/notifications">
    <button class="btn btn-outline-primary"><i class="bi bi-check2-all me-1"></i>Đánh dấu tất cả đã đọc</button>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header"><h5 class="wms-card-title">Danh sách thông báo <span class="text-secondary fw-normal ms-1">(<?= count($notifications) ?>)</span></h5></div>
  <div class="p-2">
    <?php foreach ($notifications as $n): [$icon, $bg] = $typeIcons[$n['type']] ?? $typeIcons['system']; $unread = (int)$n['is_read'] === 0; ?>
      <div class="d-flex align-items-center gap-3 p-3 rounded-3 mb-1 <?= $unread ? 'bg-primary-subtle bg-opacity-10 border-start border-primary border-3' : '' ?>">
        <div class="wms-notif-icon <?= e($bg) ?>" style="width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><i class="bi <?= e($icon) ?>"></i></div>
        <div class="flex-grow-1 min-w-0">
          <div class="fw-semibold <?= $unread ? 'text-dark' : 'text-secondary' ?>"><?= e($n['title']) ?></div>
          <?php if (!empty($n['message'])): ?><div class="small text-secondary"><?= e($n['message']) ?></div><?php endif; ?>
          <div class="small text-secondary" style="font-size:11.5px;"><?= e(format_datetime($n['created_at'])) ?><?= !empty($n['url']) ? ' · <a href="' . e($n['url']) . '" class="text-decoration-none">Mở liên kết</a>' : '' ?></div>
        </div>
        <?php if ($unread): ?>
          <form method="post" action="/notifications/<?= (int)$n['notification_id'] ?>/read" class="flex-shrink-0">
            <?= csrf_field() ?>
            <input type="hidden" name="url" value="<?= e($n['url'] ?: '/notifications') ?>">
            <button class="btn btn-sm btn-light" title="Đánh dấu đã đọc"><i class="bi bi-check2"></i></button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$notifications): ?>
      <div class="text-center text-secondary py-5"><i class="bi bi-bell-slash fs-1 d-block mb-2"></i>Chưa có thông báo nào.</div>
    <?php endif; ?>
  </div>
</div>
