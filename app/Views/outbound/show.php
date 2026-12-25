<?php
$oid = (int)$order['outbound_id'];
$st = (string)$order['status'];
$timelineIcons = ['draft' => 'bi-file-earmark', 'pending' => 'bi-send', 'approved' => 'bi-check2-circle', 'picking' => 'bi-box-seam', 'ready_to_dispatch' => 'bi-box-arrow-up', 'dispatched' => 'bi-truck', 'delivered' => 'bi-check-circle', 'completed' => 'bi-check-circle-fill', 'delivery_failed' => 'bi-x-octagon', 'rejected' => 'bi-x-circle', 'cancelled' => 'bi-slash-circle'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Phiếu xuất <?= e($order['order_code']) ?> <?= order_status_badge($st, 'outbound') ?></h1>
    <p class="wms-page-sub"><?= e($order['branch_name']) ?> · <?= e($order['warehouse_name'] ?? '—') ?> · Ngày xuất <?= e(format_date($order['order_date'])) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($canProcess && $st === 'draft'): ?><form method="post" action="/outbound/<?= $oid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><button class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt</button></form><?php endif; ?>
    <?php if ($canProcess && $st === 'pending'): ?>
      <form method="post" action="/outbound/<?= $oid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Duyệt phiếu</button></form>
      <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal"><i class="bi bi-x-lg me-1"></i>Từ chối</button>
    <?php endif; ?>
    <?php if ($canProcess && $st === 'approved'): ?><form method="post" action="/outbound/<?= $oid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="start_picking"><button class="btn btn-info text-white"><i class="bi bi-play-fill me-1"></i>Bắt đầu soạn hàng</button></form><?php endif; ?>
    <?php if ($canProcess && $st === 'delivered'): ?><form method="post" action="/outbound/<?= $oid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="confirm"><button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Xác nhận hoàn tất</button></form><?php endif; ?>
    <?php if ($canProcess && $st === 'dispatched'): ?><button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#failModal"><i class="bi bi-exclamation-triangle me-1"></i>Giao thất bại</button><?php endif; ?>
    <?php if ($canProcess && in_array($st, ['draft', 'pending', 'approved', 'picking'], true)): ?>
      <form method="post" action="/outbound/<?= $oid ?>/action" onsubmit="return confirm('Hủy phiếu xuất này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-secondary">Hủy phiếu</button></form>
    <?php endif; ?>
    <a href="/outbound" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Danh sách</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Thông tin phiếu xuất</h5>
      <div class="row g-3">
        <div class="col-md-4"><div class="text-secondary small">Khách hàng</div><div class="fw-semibold"><?= e($order['customer_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Mã đơn bán hàng</div><div class="fw-semibold"><?= e($order['sales_order_ref'] ?: '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Tổng giá trị</div><div class="fw-bold text-primary"><?= format_vnd($order['total_amount']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người tạo</div><div class="fw-semibold"><?= e($order['creator_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người duyệt</div><div class="fw-semibold"><?= e($order['approver_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người soạn / xuất</div><div class="fw-semibold"><?= e($order['picker_name'] ?? '—') ?> / <?= e($order['dispatcher_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người nhận hàng</div><div class="fw-semibold"><?= e($order['recipient_name'] ?: '—') ?> <?= $order['recipient_phone'] ? '(' . e($order['recipient_phone']) . ')' : '' ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Ngày xuất kho</div><div class="small"><?= e($order['dispatched_at'] ? format_datetime($order['dispatched_at']) : '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Ngày giao hàng</div><div class="small"><?= e($order['delivered_at'] ? format_datetime($order['delivered_at']) : '—') ?></div></div>
        <div class="col-12"><div class="text-secondary small">Ghi chú</div><div><?= e($order['note'] ?: '—') ?></div></div>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Sản phẩm xuất kho</h5>
      <div class="table-responsive">
        <table class="table wms-table" id="outboundItemsTable">
          <thead><tr><th>Sản phẩm</th><th class="text-end">Yêu cầu</th><th class="text-end">Đã soạn</th><th class="text-end">Đã xuất</th><th class="text-end">Khả dụng</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><div class="d-flex align-items-center gap-2">
                <?php if (!empty($it['image_path'])): ?><img src="/<?= e($it['image_path']) ?>" class="wms-thumb" alt=""><?php endif; ?>
                <div><div class="fw-semibold"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?> · <?= e($it['unit']) ?> <?= (int)$it['track_serial'] ? '· Serial' : '' ?></div></div>
              </div></td>
              <td class="text-end"><?= format_number($it['requested_qty']) ?></td>
              <td class="text-end fw-semibold"><?= format_number($it['picked_qty']) ?></td>
              <td class="text-end fw-semibold text-primary"><?= format_number($it['dispatched_qty']) ?></td>
              <td class="text-end <?= (int)$it['available_qty'] < (int)$it['requested_qty'] && !in_array($st, ['dispatched', 'delivered', 'completed'], true) ? 'text-danger fw-semibold' : '' ?>"><?= format_number($it['available_qty']) ?></td>
              <td class="text-end text-nowrap"><?= format_vnd($it['unit_price']) ?></td>
              <td class="text-end text-nowrap fw-semibold"><?= format_vnd($it['line_total']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$items): ?><tr><td colspan="7" class="text-center text-secondary py-4">Chưa có sản phẩm.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($canProcess && $st === 'picking'): ?>
    <div class="wms-card p-3 mb-3 border-primary">
      <h5 class="wms-card-title mb-1"><i class="bi bi-box-seam text-primary me-2"></i>Xác nhận soạn hàng</h5>
      <p class="text-secondary small">Nhập số lượng thực tế đã soạn cho từng dòng, sau đó xác nhận để chuyển sang bước bàn giao.</p>
      <form method="post" action="/outbound/<?= $oid ?>/action" id="pickForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="mark_picked">
        <div class="table-responsive">
          <table class="table wms-table align-middle">
            <thead><tr><th>Sản phẩm</th><th class="text-end">Yêu cầu</th><th style="width:160px">SL đã soạn</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): $iid = (int)$it['item_id']; ?>
              <tr>
                <td><div class="fw-semibold small"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?></div></td>
                <td class="text-end fw-semibold"><?= format_number($it['requested_qty']) ?></td>
                <td><input type="number" min="0" max="<?= (int)$it['requested_qty'] ?>" class="form-control form-control-sm" name="picked[<?= $iid ?>]" value="<?= (int)$it['requested_qty'] ?>" required></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="text-end mt-2"><button class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Xác nhận soạn xong</button></div>
      </form>
    </div>
    <?php endif; ?>

    <?php if ($canProcess && $st === 'ready_to_dispatch'): ?>
    <div class="wms-card p-3 mb-3 border-primary">
      <h5 class="wms-card-title mb-1"><i class="bi bi-truck text-primary me-2"></i>Xuất kho &amp; bàn giao</h5>
      <p class="text-secondary small">Xuất kho sẽ trừ tồn theo số lượng đã soạn. Với sản phẩm theo dõi serial, nhập danh sách serial xuất (cách nhau dấu phẩy).</p>
      <form method="post" action="/outbound/<?= $oid ?>/action" id="dispatchForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="dispatch">
        <div class="table-responsive">
          <table class="table wms-table align-middle">
            <thead><tr><th>Sản phẩm</th><th class="text-end">SL soạn</th><th>Serial xuất kho</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): $iid = (int)$it['item_id']; ?>
              <tr>
                <td><div class="fw-semibold small"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?></div></td>
                <td class="text-end fw-semibold"><?= format_number($it['picked_qty']) ?></td>
                <td><?php if ((int)$it['track_serial']): ?><textarea class="form-control form-control-sm" name="serials[<?= $iid ?>]" rows="1" placeholder="SN001, SN002..."></textarea><?php else: ?><span class="text-secondary small">Không áp dụng</span><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="text-end mt-2"><button class="btn btn-primary" onclick="return confirm('Xác nhận xuất kho và trừ tồn?')"><i class="bi bi-box-arrow-up me-1"></i>Xuất kho &amp; trừ tồn</button></div>
      </form>
    </div>
    <?php endif; ?>

    <?php if ($canProcess && $st === 'dispatched'): ?>
    <div class="wms-card p-3 mb-3 border-primary">
      <h5 class="wms-card-title mb-1"><i class="bi bi-check2-circle text-primary me-2"></i>Xác nhận giao hàng</h5>
      <form method="post" action="/outbound/<?= $oid ?>/action" enctype="multipart/form-data" id="deliverForm">
        <?= csrf_field() ?><input type="hidden" name="action" value="deliver">
        <div class="row g-3">
          <div class="col-md-4"><label class="form-label fw-medium">Người nhận hàng *</label><input class="form-control" name="recipient_name" value="<?= e($order['recipient_name'] ?? '') ?>" required></div>
          <div class="col-md-4"><label class="form-label fw-medium">SĐT người nhận</label><input class="form-control" name="recipient_phone" value="<?= e($order['recipient_phone'] ?? '') ?>"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Chứng từ giao hàng</label><input type="file" class="form-control" name="attachments[]" multiple></div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Chữ ký người nhận</label>
            <div class="wms-sig-wrap"><canvas class="wms-sig-pad" data-input="#sigRecipient" width="420" height="140"></canvas></div>
            <input type="hidden" name="signature_recipient" id="sigRecipient">
            <button type="button" class="btn btn-sm btn-light mt-1" data-clear-sig>Xóa chữ ký</button>
          </div>
        </div>
        <div class="text-end mt-3"><button class="btn btn-primary"><i class="bi bi-truck me-1"></i>Ghi nhận đã giao hàng</button></div>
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
              <div class="small text-secondary"><?= e(format_datetime($s['created_at'])) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div></div>
      <?php endif; ?>
      <?php if ($attachments): ?>
      <div class="col-md-<?= $signatures ? '6' : '12' ?>"><div class="wms-card p-3 h-100">
        <h5 class="wms-card-title mb-3">Tệp đính kèm</h5>
        <?php foreach ($attachments as $a): ?>
          <div class="d-flex align-items-center gap-2 py-1"><i class="bi bi-paperclip text-primary"></i><a href="/<?= e($a['file_path']) ?>" target="_blank" class="text-decoration-none small"><?= e($a['file_name']) ?></a><span class="text-secondary small">(<?= number_format($a['file_size'] / 1024, 1) ?> KB)</span></div>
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

<?php if ($canProcess && $st === 'pending'): ?>
<div class="modal fade" id="rejectModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/outbound/<?= $oid ?>/action">
  <?= csrf_field() ?><input type="hidden" name="action" value="reject">
  <div class="modal-header"><h5 class="modal-title">Từ chối phiếu xuất</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><label class="form-label fw-medium">Lý do từ chối</label><textarea class="form-control" name="reason" rows="3" required></textarea></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-danger">Từ chối</button></div>
</form></div></div>
<?php endif; ?>
<?php if ($canProcess && $st === 'dispatched'): ?>
<div class="modal fade" id="failModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/outbound/<?= $oid ?>/action">
  <?= csrf_field() ?><input type="hidden" name="action" value="delivery_failed">
  <div class="modal-header"><h5 class="modal-title">Ghi nhận giao hàng thất bại</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><label class="form-label fw-medium">Lý do</label><textarea class="form-control" name="reason" rows="3" required></textarea></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-danger">Xác nhận</button></div>
</form></div></div>
<?php endif; ?>
