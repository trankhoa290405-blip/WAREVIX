<?php
$tid = (int)$transfer['transfer_id'];
$st = (string)$transfer['status'];
$timelineIcons = ['draft' => 'bi-file-earmark', 'pending' => 'bi-send', 'approved' => 'bi-check2-circle', 'in_transit' => 'bi-truck', 'received' => 'bi-check-circle-fill', 'cancelled' => 'bi-slash-circle'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Phiếu chuyển <?= e($transfer['transfer_code']) ?> <?= status_badge($st) ?></h1>
    <p class="wms-page-sub"><?= e($transfer['from_warehouse_name'] ?? '—') ?> (<?= e($transfer['from_branch_name']) ?>) → <?= e($transfer['to_warehouse_name'] ?? '—') ?> (<?= e($transfer['to_branch_name']) ?>) · Ngày chuyển <?= e(format_date($transfer['transfer_date'])) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($canCreate && $st === 'draft'): ?><form method="post" action="/transfers/<?= $tid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><button class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt</button></form><?php endif; ?>
    <?php if ($canCreate && $st === 'pending'): ?><form method="post" action="/transfers/<?= $tid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Duyệt phiếu</button></form><?php endif; ?>
    <?php if ($canCreate && in_array($st, ['draft', 'pending', 'approved'], true)): ?>
      <form method="post" action="/transfers/<?= $tid ?>/action" onsubmit="return confirm('Hủy phiếu chuyển kho này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-secondary">Hủy phiếu</button></form>
    <?php endif; ?>
    <a href="/transfers" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Danh sách</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Thông tin phiếu chuyển kho</h5>
      <div class="row g-3">
        <div class="col-md-6"><div class="text-secondary small">Kho gửi</div><div class="fw-semibold"><?= e($transfer['from_warehouse_name'] ?? '—') ?> — <?= e($transfer['from_branch_name']) ?></div></div>
        <div class="col-md-6"><div class="text-secondary small">Kho nhận</div><div class="fw-semibold"><?= e($transfer['to_warehouse_name'] ?? '—') ?> — <?= e($transfer['to_branch_name']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người tạo</div><div class="fw-semibold"><?= e($transfer['creator_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người xuất chuyển</div><div class="fw-semibold"><?= e($transfer['dispatcher_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người nhận</div><div class="fw-semibold"><?= e($transfer['receiver_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Thời điểm xuất chuyển</div><div class="small"><?= e($transfer['dispatched_at'] ? format_datetime($transfer['dispatched_at']) : '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Thời điểm nhận</div><div class="small"><?= e($transfer['received_at'] ? format_datetime($transfer['received_at']) : '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Ngày tạo</div><div class="small"><?= e(format_datetime($transfer['created_at'])) ?></div></div>
        <div class="col-12"><div class="text-secondary small">Ghi chú</div><div><?= e($transfer['note'] ?: '—') ?></div></div>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Sản phẩm chuyển kho</h5>
      <div class="table-responsive">
        <table class="table wms-table" id="transferItemsTable">
          <thead><tr><th>Sản phẩm</th><th class="text-end">Số lượng chuyển</th><th class="text-end">Tồn chi nhánh gửi</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><div class="d-flex align-items-center gap-2">
                <?php if (!empty($it['image_path'])): ?><img src="/<?= e($it['image_path']) ?>" class="wms-thumb" alt=""><?php endif; ?>
                <div><div class="fw-semibold"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?> · <?= e($it['unit']) ?></div></div>
              </div></td>
              <td class="text-end fw-semibold"><?= format_number($it['quantity']) ?></td>
              <td class="text-end"><?= format_number($it['from_stock']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$items): ?><tr><td colspan="3" class="text-center text-secondary py-4">Chưa có sản phẩm.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($canCreate && in_array($st, ['draft', 'pending', 'approved'], true)): ?>
    <div class="wms-card p-3 mb-3 border-primary">
      <h5 class="wms-card-title mb-1"><i class="bi bi-box-arrow-right text-primary me-2"></i>Xuất chuyển kho</h5>
      <p class="text-secondary small">Xuất chuyển sẽ trừ tồn kho gửi. Hàng được ghi nhận vào kho nhận khi chi nhánh nhận xác nhận.</p>
      <form method="post" action="/transfers/<?= $tid ?>/action" id="transferDispatchForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="dispatch">
        <div class="row g-3 align-items-end">
          <div class="col-md-4"><label class="form-label fw-medium">Người xuất chuyển *</label><input class="form-control" name="signer_name" required></div>
          <div class="col-md-5">
            <label class="form-label fw-medium">Chữ ký</label>
            <div class="wms-sig-wrap"><canvas class="wms-sig-pad" data-input="#sigTransferDispatch" width="420" height="130"></canvas></div>
            <input type="hidden" name="signature" id="sigTransferDispatch">
            <button type="button" class="btn btn-sm btn-light mt-1" data-clear-sig>Xóa chữ ký</button>
          </div>
          <div class="col-md-3 text-end"><button class="btn btn-primary w-100" onclick="return confirm('Xác nhận xuất chuyển và trừ tồn kho gửi?')"><i class="bi bi-truck me-1"></i>Xuất chuyển</button></div>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <?php if ($canReceive && $isDestination && $st === 'in_transit'): ?>
    <div class="wms-card p-3 mb-3 border-success">
      <h5 class="wms-card-title mb-1"><i class="bi bi-box-arrow-in-down text-success me-2"></i>Xác nhận nhận hàng</h5>
      <p class="text-secondary small">Xác nhận sẽ cộng toàn bộ số lượng vào tồn kho chi nhánh nhận (<?= e($transfer['to_branch_name']) ?>).</p>
      <form method="post" action="/transfers/<?= $tid ?>/action" id="transferReceiveForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="receive">
        <div class="row g-3 align-items-end">
          <div class="col-md-4"><label class="form-label fw-medium">Người nhận hàng *</label><input class="form-control" name="signer_name" required></div>
          <div class="col-md-5">
            <label class="form-label fw-medium">Chữ ký</label>
            <div class="wms-sig-wrap"><canvas class="wms-sig-pad" data-input="#sigTransferReceive" width="420" height="130"></canvas></div>
            <input type="hidden" name="signature" id="sigTransferReceive">
            <button type="button" class="btn btn-sm btn-light mt-1" data-clear-sig>Xóa chữ ký</button>
          </div>
          <div class="col-md-3 text-end"><button class="btn btn-success w-100" onclick="return confirm('Xác nhận đã nhận đủ hàng?')"><i class="bi bi-check2-circle me-1"></i>Xác nhận nhận</button></div>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <?php if ($signatures || $attachments): ?>
    <div class="row g-3 mb-3">
      <?php if ($signatures): ?>
      <div class="col-md-<?= $attachments ? '6' : '12' ?>"><div class="wms-card p-3 h-100">
        <h5 class="wms-card-title mb-3">Chữ ký</h5>
        <div class="d-flex flex-wrap gap-3">
          <?php foreach ($signatures as $s): ?>
            <div class="text-center">
              <img src="/<?= e($s['file_path']) ?>" alt="Signature" style="max-height:110px;border:1px solid var(--wms-border);border-radius:8px;background:#fff">
              <div class="small fw-semibold mt-1"><?= e($s['signer_name'] ?: $s['role']) ?></div>
              <div class="small text-secondary"><?= e($s['role'] === 'dispatcher' ? 'Người xuất chuyển' : ($s['role'] === 'receiver' ? 'Người nhận' : $s['role'])) ?> · <?= e(format_datetime($s['created_at'])) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div></div>
      <?php endif; ?>
      <?php if ($attachments): ?>
      <div class="col-md-<?= $signatures ? '6' : '12' ?>"><div class="wms-card p-3 h-100">
        <h5 class="wms-card-title mb-3">Tệp đính kèm</h5>
        <?php foreach ($attachments as $a): ?>
          <div class="d-flex align-items-center gap-2 py-1"><i class="bi bi-paperclip text-primary"></i><a href="/<?= e($a['file_path']) ?>" target="_blank" class="text-decoration-none small"><?= e($a['file_name']) ?></a></div>
        <?php endforeach; ?>
      </div></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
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
