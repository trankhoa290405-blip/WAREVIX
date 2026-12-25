<?php
use App\Core\Auth;
$filters = $filters ?? [];
$from = (string)($filters['from'] ?? '');
$to = (string)($filters['to'] ?? '');
$branchId = $filters['branch_id'] ?? null;
$warehouseId = (int)($filters['warehouse_id'] ?? 0);
$productId = (int)($filters['product_id'] ?? 0);
$status = (string)($filters['status'] ?? '');
$typeLabels = $types ?? [];
$reportTitle = $typeLabels[$type] ?? $type;

$statusOptions = [
    'draft' => 'Nháp', 'pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'receiving' => 'Đang nhận',
    'picking' => 'Đang soạn', 'ready_to_dispatch' => 'Chờ bàn giao', 'dispatched' => 'Đã xuất kho',
    'in_transit' => 'Đang vận chuyển', 'delivered' => 'Đã giao', 'completed' => 'Hoàn tất',
    'received' => 'Đã nhận', 'rejected' => 'Từ chối', 'cancelled' => 'Đã hủy', 'delivery_failed' => 'Giao thất bại',
];
$formatCell = function (string $col, $val): string {
    if ($val === null || $val === '') return '—';
    if (in_array($col, ['Trạng thái', 'Cảnh báo'], true) && is_string($val)) {
        if ($col === 'Trạng thái') return status_badge($val);
        $cls = str_contains($val, 'Hết') ? 'badge-soft-danger' : (str_contains($val, 'Dưới') ? 'badge-soft-warning' : 'badge-soft-info');
        return '<span class="wms-badge ' . $cls . '">' . e($val) . '</span>';
    }
    if (is_numeric($val) && !preg_match('/^\d{4}-\d{2}-\d{2}/', (string)$val)) {
        if (str_contains($col, 'Giá trị')) return format_vnd($val);
        return format_number($val);
    }
    if (is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) return format_date($val);
    return e((string)$val);
};
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Báo cáo &amp; thống kê</h1>
    <p class="wms-page-sub">11 báo cáo vận hành kho — lọc theo thời gian, chi nhánh, kho, sản phẩm và xuất Excel/PDF.</p>
  </div>
  <div class="d-flex gap-2">
    <button class="btn btn-outline-secondary" onclick="wmsExportTable('reportTable','bao-cao-<?= e($type) ?>')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
    <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-file-earmark-pdf me-1"></i>Xuất PDF / In</button>
  </div>
</div>

<div class="wms-card p-3 mb-3">
  <form method="get" action="/reports" class="row g-3 align-items-end">
    <div class="col-md-3">
      <label class="form-label small fw-medium mb-1">Loại báo cáo</label>
      <select class="form-select form-select-sm" name="type" onchange="this.form.submit()">
        <?php foreach ($typeLabels as $k => $l): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Từ ngày</label>
      <input type="date" class="form-control form-control-sm" name="from" value="<?= e($from) ?>">
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Đến ngày</label>
      <input type="date" class="form-control form-control-sm" name="to" value="<?= e($to) ?>">
    </div>
    <?php if (Auth::isSuperAdmin()): ?>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Chi nhánh</label>
      <select class="form-select form-select-sm" name="branch_id">
        <option value="0">Toàn hệ thống</option>
        <?php foreach ($branches as $b): ?><option value="<?= (int)$b['branch_id'] ?>" <?= (int)$branchId === (int)$b['branch_id'] ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Kho</label>
      <select class="form-select form-select-sm" name="warehouse_id">
        <option value="0">Tất cả kho</option>
        <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>" <?= $warehouseId === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= e($w['warehouse_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Sản phẩm</label>
      <select class="form-select form-select-sm" name="product_id">
        <option value="0">Tất cả sản phẩm</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" <?= $productId === (int)$p['product_id'] ? 'selected' : '' ?>><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small fw-medium mb-1">Trạng thái</label>
      <select class="form-select form-select-sm" name="status">
        <option value="">Tất cả</option>
        <?php foreach ($statusOptions as $k => $l): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2 d-flex gap-2">
      <button class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-bar-chart-line me-1"></i>Xem báo cáo</button>
      <a href="/reports?type=<?= e($type) ?>" class="btn btn-sm btn-light">Mặc định</a>
    </div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header flex-wrap gap-2">
    <div>
      <h5 class="wms-card-title mb-0"><?= e($reportTitle) ?></h5>
      <div class="small text-secondary mt-1">
        Kỳ báo cáo: <?= e(format_date($from)) ?> — <?= e(format_date($to)) ?>
        · <?= count($rows) ?> dòng
        <?php if (Auth::isSuperAdmin() && !$branchId): ?> · Phạm vi: Toàn hệ thống<?php endif; ?>
      </div>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table wms-table" id="reportTable">
      <thead>
        <tr>
          <th>#</th>
          <?php foreach ($columns as $c): ?><th><?= e($c) ?></th><?php endforeach; ?>
          <?php if (!$columns): ?><th>Dữ liệu</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $i => $row): ?>
        <tr>
          <td class="text-secondary small"><?= $i + 1 ?></td>
          <?php foreach ($columns as $c): ?><td><?= $formatCell((string)$c, $row[$c] ?? null) ?></td><?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="<?= count($columns) + 1 ?: 2 ?>" class="text-center text-secondary py-5">Không có dữ liệu trong phạm vi bộ lọc.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<style>
@media print {
  .wms-sidebar, .wms-topbar, .wms-footer, .wms-page-header .btn, .wms-card form, .wms-chat-widget, .wms-sidebar-backdrop { display: none !important; }
  .wms-main { margin-left: 0 !important; }
  .wms-content { padding: 0 !important; }
}
</style>
