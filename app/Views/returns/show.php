<?php
$rid = (int)$return['return_id'];
$st = (string)$return['status'];
$timelineIcons = ['draft' => 'bi-file-earmark', 'pending' => 'bi-send', 'approved' => 'bi-check2-circle', 'received' => 'bi-box-arrow-in-down', 'completed' => 'bi-check-circle-fill', 'cancelled' => 'bi-slash-circle'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Phiếu trả <?= e($return['return_code']) ?> <?= status_badge($st) ?></h1>
    <p class="wms-page-sub"><?= e($return['branch_name']) ?> · <?= e($return['warehouse_name'] ?? '—') ?> · Ngày tạo <?= e(format_datetime($return['created_at'])) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($st === 'draft'): ?><form method="post" action="/returns/<?= $rid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><button class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt</button></form><?php endif; ?>
    <?php if ($st === 'pending'): ?><form method="post" action="/returns/<?= $rid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Duyệt phiếu</button></form><?php endif; ?>
    <?php if ($st === 'approved'): ?>
      <form method="post" action="/returns/<?= $rid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="receive"><button class="btn btn-info text-white"><i class="bi bi-box-arrow-in-down me-1"></i>Ghi nhận đã nhận hàng</button></form>
      <form method="post" action="/returns/<?= $rid ?>/action" onsubmit="return confirm('Hoàn tất phiếu trả hàng và cộng lại tồn kho (restock)?')"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Hoàn tất &amp; nhập lại kho</button></form>
    <?php endif; ?>
    <?php if ($st === 'received'): ?>
      <form method="post" action="/returns/<?= $rid ?>/action" onsubmit="return confirm('Hoàn tất phiếu trả hàng và cộng lại tồn kho (restock)?')"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Hoàn tất &amp; nhập lại kho</button></form>
    <?php endif; ?>
    <?php if (in_array($st, ['draft', 'pending', 'approved'], true)): ?>
      <form method="post" action="/returns/<?= $rid ?>/action" onsubmit="return confirm('Hủy phiếu trả hàng này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-secondary">Hủy phiếu</button></form>
    <?php endif; ?>
    <a href="/returns" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Danh sách</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Thông tin phiếu trả hàng</h5>
      <div class="row g-3">
        <div class="col-md-4"><div class="text-secondary small">Khách hàng</div><div class="fw-semibold"><?= e($return['customer_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Đơn xuất gốc</div><div class="fw-semibold"><?= $return['outbound_code'] ? '<a href="/outbound/' . (int)$return['outbound_id'] . '" class="text-decoration-none">' . e($return['outbound_code']) . '</a>' : '—' ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Lý do</div><div class="fw-semibold"><?= e($return['reason'] ?: '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người tạo</div><div class="fw-semibold"><?= e($return['creator_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người duyệt</div><div class="fw-semibold"><?= e($return['approver_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Thời điểm hoàn tất</div><div class="small"><?= e($return['completed_at'] ? format_datetime($return['completed_at']) : '—') ?></div></div>
        <div class="col-12"><div class="text-secondary small">Ghi chú</div><div><?= e($return['note'] ?: '—') ?></div></div>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Sản phẩm trả lại</h5>
      <div class="table-responsive">
        <table class="table wms-table" id="returnItemsTable">
          <thead><tr><th>Sản phẩm</th><th class="text-end">Số lượng</th><th>Xử lý</th><th>Số lô</th><th>HSD</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><div class="d-flex align-items-center gap-2">
                <?php if (!empty($it['image_path'])): ?><img src="/<?= e($it['image_path']) ?>" class="wms-thumb" alt=""><?php endif; ?>
                <div><div class="fw-semibold"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?> · <?= e($it['unit']) ?></div></div>
              </div></td>
              <td class="text-end fw-semibold"><?= format_number($it['quantity']) ?></td>
              <td><?= $it['action'] === 'restock' ? '<span class="wms-badge badge-soft-success">Nhập lại kho</span>' : '<span class="wms-badge badge-soft-danger">Hủy bỏ</span>' ?></td>
              <td class="small"><?= e($it['batch_number'] ?: '—') ?></td>
              <td class="small"><?= e(format_date($it['expiry_date'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$items): ?><tr><td colspan="5" class="text-center text-secondary py-4">Chưa có sản phẩm.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="wms-card p-3">
      <h5 class="wms-card-title mb-3">Dòng thời gian xử lý</h5>
      <?php foreach ($timeline as $t): ?>
        <div class="wms-activity-item">
          <div class="wms-activity-icon icon-blue"><i class="bi <?= e($timelineIcons[$t['status']] ?? 'bi-dot') ?>"></i></div>
          <div class="min-w-0">
            <div class="fw-semibold small"><?= e($t['title']) ?></div>
            <?php if (!empty($t['note'])): ?><div class="small text-secondary"><?= e($t['note']) ?></div><?php endif; ?>
            <div class="small text-secondary" style="font-size:11.5px;"><?= e(format_datetime($t['created_at'])) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$timeline): ?><div class="text-secondary small">Chưa có hoạt động.</div><?php endif; ?>
    </div>
  </div>
</div>
