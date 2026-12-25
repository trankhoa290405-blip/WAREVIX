<?php
$oid = (int)$order['inbound_id'];
$st = (string)$order['status'];
$canReceive = $canApprove && in_array($st, ['approved', 'receiving'], true);
$timelineIcons = ['draft' => 'bi-file-earmark', 'pending' => 'bi-send', 'approved' => 'bi-check2-circle', 'receiving' => 'bi-box-arrow-in-down', 'completed' => 'bi-check-circle-fill', 'rejected' => 'bi-x-circle', 'cancelled' => 'bi-slash-circle'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Phiếu nhập <?= e($order['order_code']) ?> <?= order_status_badge($st, 'inbound') ?></h1>
    <p class="wms-page-sub"><?= e($order['branch_name']) ?> · <?= e($order['warehouse_name'] ?? '—') ?> · Ngày nhập <?= e(format_date($order['order_date'])) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($st === 'draft' && $canCreate): ?>
      <form method="post" action="/inbound/<?= $oid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><button class="btn btn-primary"><i class="bi bi-send me-1"></i>Gửi duyệt</button></form>
    <?php endif; ?>
    <?php if ($st === 'pending' && $canApprove): ?>
      <form method="post" action="/inbound/<?= $oid ?>/action"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Duyệt phiếu</button></form>
      <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal"><i class="bi bi-x-lg me-1"></i>Từ chối</button>
    <?php endif; ?>
    <?php if ($st === 'approved' && $canApprove): ?>
      <form method="post" action="/inbound/<?= $oid ?>/action" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="start_receive"><input class="form-control form-control-sm" name="receiver_name" placeholder="Người nhận" style="width:150px"><button class="btn btn-info text-white"><i class="bi bi-play-fill me-1"></i>Bắt đầu nhận</button></form>
    <?php endif; ?>
    <?php if (in_array($st, ['draft', 'pending', 'approved', 'rejected'], true)): ?>
      <form method="post" action="/inbound/<?= $oid ?>/action" onsubmit="return confirm('Hủy phiếu nhập này?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-secondary">Hủy phiếu</button></form>
    <?php endif; ?>
    <a href="/inbound" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Danh sách</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Thông tin phiếu nhập</h5>
      <div class="row g-3">
        <div class="col-md-4"><div class="text-secondary small">Nhà cung cấp</div><div class="fw-semibold"><?= e($order['supplier_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người giao hàng</div><div class="fw-semibold"><?= e($order['deliverer_name'] ?: '—') ?> <?= $order['deliverer_phone'] ? '(' . e($order['deliverer_phone']) . ')' : '' ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người nhận</div><div class="fw-semibold"><?= e($order['receiver_name'] ?: ($order['receiver_user_name'] ?? '—')) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người tạo</div><div class="fw-semibold"><?= e($order['creator_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Người duyệt</div><div class="fw-semibold"><?= e($order['approver_name'] ?? '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Tổng giá trị</div><div class="fw-bold text-primary"><?= format_vnd($order['total_amount']) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Ngày tạo</div><div class="small"><?= e(format_datetime($order['created_at'])) ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Ngày duyệt</div><div class="small"><?= e($order['approved_at'] ? format_datetime($order['approved_at']) : '—') ?></div></div>
        <div class="col-md-4"><div class="text-secondary small">Ngày nhận xong</div><div class="small"><?= e($order['received_at'] ? format_datetime($order['received_at']) : '—') ?></div></div>
        <div class="col-12"><div class="text-secondary small">Ghi chú</div><div><?= e($order['note'] ?: '—') ?></div></div>
      </div>
    </div>

    <div class="wms-card p-3 mb-3">
      <h5 class="wms-card-title mb-3">Sản phẩm nhập kho</h5>
      <div class="table-responsive">
        <table class="table wms-table" id="inboundItemsTable">
          <thead><tr><th>Sản phẩm</th><th class="text-end">SL đặt</th><th class="text-end">SL nhận</th><th class="text-end">Thiếu</th><th class="text-end">Hư hỏng</th><th>Lô / HSD</th><th class="text-end">Đơn giá</th><th class="text-end">Thành tiền</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><div class="d-flex align-items-center gap-2">
                <?php if (!empty($it['image_path'])): ?><img src="/<?= e($it['image_path']) ?>" class="wms-thumb" alt=""><?php endif; ?>
                <div><div class="fw-semibold"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?> · <?= e($it['unit']) ?></div></div>
              </div></td>
              <td class="text-end"><?= format_number($it['ordered_qty']) ?></td>
              <td class="text-end fw-semibold text-success"><?= format_number($it['received_qty']) ?></td>
              <td class="text-end <?= (int)$it['missing_qty'] > 0 ? 'text-danger fw-semibold' : 'text-secondary' ?>"><?= format_number($it['missing_qty']) ?></td>
              <td class="text-end <?= (int)$it['damaged_qty'] > 0 ? 'text-warning fw-semibold' : 'text-secondary' ?>"><?= format_number($it['damaged_qty']) ?></td>
              <td class="small"><?= $it['batch_number'] ? e($it['batch_number']) . ($it['expiry_date'] ? ' · HSD ' . e(format_date($it['expiry_date'])) : '') : '—' ?></td>
              <td class="text-end text-nowrap"><?= format_vnd($it['unit_price']) ?></td>
              <td class="text-end text-nowrap fw-semibold"><?= format_vnd($it['line_total']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$items): ?><tr><td colspan="8" class="text-center text-secondary py-4">Chưa có sản phẩm.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($canReceive): ?>
    <div class="wms-card p-3 mb-3 border-primary">
      <h5 class="wms-card-title mb-1"><i class="bi bi-box-arrow-in-down text-primary me-2"></i>Xác nhận nhận hàng &amp; nhập kho</h5>
      <p class="text-secondary small">Nhập số lượng thực nhận, thiếu, hư hỏng theo từng dòng. Chỉ số lượng tốt (nhận − hư hỏng) được cộng vào tồn kho.</p>
      <form method="post" action="/inbound/<?= $oid ?>/action" enctype="multipart/form-data" id="receiveForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="complete">
        <div class="table-responsive">
          <table class="table wms-table align-middle">
            <thead><tr><th>Sản phẩm</th><th class="text-end">SL đặt</th><th style="width:100px">Thực nhận</th><th style="width:90px">Thiếu</th><th style="width:90px">Hư hỏng</th><th style="width:140px">Số lô</th><th style="width:130px">NSX</th><th style="width:130px">HSD</th><th style="width:200px">Serial (cách nhau dấu phẩy)</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): $iid = (int)$it['item_id']; ?>
              <tr>
                <td><div class="fw-semibold small"><?= e($it['product_name']) ?></div><div class="small text-secondary"><?= e($it['sku']) ?></div></td>
                <td class="text-end fw-semibold"><?= format_number($it['ordered_qty']) ?></td>
                <td><input type="number" min="0" max="<?= (int)$it['ordered_qty'] ?>" class="form-control form-control-sm" name="received[<?= $iid ?>]" value="<?= (int)$it['ordered_qty'] ?>"></td>
                <td><input type="number" min="0" class="form-control form-control-sm" name="missing[<?= $iid ?>]" value="0"></td>
                <td><input type="number" min="0" class="form-control form-control-sm" name="damaged[<?= $iid ?>]" value="0"></td>
                <td><input class="form-control form-control-sm" name="batch[<?= $iid ?>]" placeholder="<?= (int)$it['track_batch'] ? 'Bắt buộc theo dõi lô' : 'Tùy chọn' ?>"></td>
                <td><input type="date" class="form-control form-control-sm" name="mfg[<?= $iid ?>]"></td>
                <td><input type="date" class="form-control form-control-sm" name="exp[<?= $iid ?>]" <?= (int)$it['track_expiry'] ? 'required' : '' ?>></td>
                <td><?php if ((int)$it['track_serial']): ?><textarea class="form-control form-control-sm" name="serials[<?= $iid ?>]" rows="1" placeholder="SN001, SN002..."></textarea><?php else: ?><span class="text-secondary small">Không áp dụng</span><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="row g-3 mt-2">
          <div class="col-md-4"><label class="form-label fw-medium">Người nhận hàng *</label><input class="form-control" name="receiver_name" value="<?= e($order['receiver_name'] ?? '') ?>" required></div>
          <div class="col-md-4"><label class="form-label fw-medium">Người giao hàng</label><input class="form-control" name="deliverer_name" value="<?= e($order['deliverer_name'] ?? '') ?>"></div>
          <div class="col-md-4"><label class="form-label fw-medium">Tệp đính kèm (biên bản, hóa đơn...)</label><input type="file" class="form-control" name="attachments[]" multiple></div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Chữ ký người nhận</label>
            <div class="wms-sig-wrap"><canvas class="wms-sig-pad" data-input="#sigReceiver" width="420" height="140"></canvas></div>
            <input type="hidden" name="signature_receiver" id="sigReceiver">
            <button type="button" class="btn btn-sm btn-light mt-1" data-clear-sig>Xóa chữ ký</button>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-medium">Chữ ký người giao</label>
            <div class="wms-sig-wrap"><canvas class="wms-sig-pad" data-input="#sigDeliverer" width="420" height="140"></canvas></div>
            <input type="hidden" name="signature_deliverer" id="sigDeliverer">
            <button type="button" class="btn btn-sm btn-light mt-1" data-clear-sig>Xóa chữ ký</button>
          </div>
        </div>
        <div class="mt-3 text-end">
          <button type="submit" class="btn btn-primary btn-lg" onclick="return confirm('Xác nhận hoàn tất nhập kho và cộng tồn?')"><i class="bi bi-check2-circle me-1"></i>Hoàn tất nhập kho</button>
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
              <div class="small text-secondary"><?= e($s['role'] === 'receiver' ? 'Người nhận' : ($s['role'] === 'deliverer' ? 'Người giao' : $s['role'])) ?> · <?= e(format_datetime($s['created_at'])) ?></div>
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

<?php if ($st === 'pending' && $canApprove): ?>
<div class="modal fade" id="rejectModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/inbound/<?= $oid ?>/action">
  <?= csrf_field() ?><input type="hidden" name="action" value="reject">
  <div class="modal-header"><h5 class="modal-title">Từ chối phiếu nhập</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><label class="form-label fw-medium">Lý do từ chối</label><textarea class="form-control" name="reject_reason" rows="3" required></textarea></div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-danger">Từ chối</button></div>
</form></div></div>
<?php endif; ?>
