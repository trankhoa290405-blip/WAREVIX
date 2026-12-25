<?php
use App\Core\Auth;
$kpiCards = [
    ['label' => 'Tổng SKU đang kinh doanh', 'value' => format_number($kpi['total_sku']), 'icon' => 'bi-box-seam', 'color' => 'primary'],
    ['label' => 'Tổng số lượng tồn', 'value' => format_number($kpi['total_qty']), 'icon' => 'bi-layers', 'color' => 'info'],
    ['label' => 'Giá trị tồn kho', 'value' => format_vnd($kpi['stock_value']), 'icon' => 'bi-cash-stack', 'color' => 'success'],
    ['label' => 'Mã dưới tồn tối thiểu', 'value' => format_number($kpi['low_stock']), 'icon' => 'bi-exclamation-triangle', 'color' => 'warning', 'url' => '/inventory?status=low'],
    ['label' => 'Mã đã hết kho', 'value' => format_number($kpi['out_stock']), 'icon' => 'bi-x-octagon', 'color' => 'danger', 'url' => '/inventory?status=out'],
    ['label' => 'Phiếu nhập đang xử lý', 'value' => format_number($kpi['pending_inbound']), 'icon' => 'bi-box-arrow-in-down', 'color' => 'primary', 'url' => '/inbound'],
    ['label' => 'Phiếu xuất đang xử lý', 'value' => format_number($kpi['pending_outbound']), 'icon' => 'bi-box-arrow-up', 'color' => 'info', 'url' => '/outbound'],
    ['label' => 'Phiếu chuyển đang xử lý', 'value' => format_number($kpi['pending_transfer']), 'icon' => 'bi-arrow-left-right', 'color' => 'warning', 'url' => '/transfers'],
    ['label' => 'Lô sắp hết hạn (≤30 ngày)', 'value' => format_number($kpi['expiring']), 'icon' => 'bi-hourglass-split', 'color' => 'danger', 'url' => '/inventory?tab=expiring'],
];
$rangeLabels = ['today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày', '6m' => '6 tháng', 'custom' => 'Tùy chỉnh'];
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Dashboard</h1>
    <p class="wms-page-sub">Tổng quan vận hành kho — <?= e(Auth::activeBranchLabel()) ?> · <?= e(format_date($from)) ?> → <?= e(format_date($to)) ?></p>
  </div>
  <form class="d-flex flex-wrap gap-2 align-items-center" method="get" action="/dashboard">
    <div class="btn-group btn-group-sm" role="group">
      <?php foreach ($rangeLabels as $rk => $rl): ?>
        <a href="/dashboard?range=<?= $rk ?>" class="btn btn-<?= $range === $rk ? 'primary' : 'outline-secondary' ?>"><?= $rl ?></a>
      <?php endforeach; ?>
    </div>
    <input type="date" class="form-control form-control-sm" name="from" value="<?= e($from) ?>" style="width:auto">
    <span class="text-secondary">→</span>
    <input type="date" class="form-control form-control-sm" name="to" value="<?= e($to) ?>" style="width:auto">
    <input type="hidden" name="range" value="custom">
    <button class="btn btn-sm btn-outline-primary">Áp dụng</button>
  </form>
</div>

<div class="row g-3 mb-3">
  <?php foreach ($kpiCards as $c): ?>
    <div class="col-6 col-md-4 col-xl">
      <div class="wms-card p-3 h-100 wms-kpi">
        <div class="d-flex justify-content-between align-items-start">
          <div class="min-w-0">
            <div class="text-secondary small mb-1"><?= e($c['label']) ?></div>
            <div class="fw-bold fs-5 text-dark text-truncate"><?= e($c['value']) ?></div>
          </div>
          <div class="wms-kpi-icon bg-<?= $c['color'] ?>-subtle text-<?= $c['color'] ?>"><i class="bi <?= e($c['icon']) ?>"></i></div>
        </div>
        <?php if (!empty($c['url'])): ?><a href="<?= e($c['url']) ?>" class="small text-decoration-none">Xem chi tiết <i class="bi bi-arrow-right"></i></a><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Giá trị nhập / xuất kho theo ngày</h5></div>
      <canvas id="chartFlow" height="110"></canvas>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Tồn kho theo danh mục</h5></div>
      <canvas id="chartCategory" height="220"></canvas>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Top 5 nhập kho nhiều nhất</h5></div>
      <table class="table wms-table mb-0">
        <thead><tr><th>SKU</th><th>Sản phẩm</th><th class="text-end">SL nhập</th></tr></thead>
        <tbody>
        <?php foreach ($topInbound as $r): ?>
          <tr><td class="fw-semibold"><?= e($r['sku']) ?></td><td><?= e($r['product_name']) ?></td><td class="text-end fw-semibold text-success">+<?= format_number($r['qty']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$topInbound): ?><tr><td colspan="3" class="text-center text-secondary py-4">Chưa có dữ liệu</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Top 5 xuất kho nhiều nhất</h5></div>
      <table class="table wms-table mb-0">
        <thead><tr><th>SKU</th><th>Sản phẩm</th><th class="text-end">SL xuất</th></tr></thead>
        <tbody>
        <?php foreach ($topOutbound as $r): ?>
          <tr><td class="fw-semibold"><?= e($r['sku']) ?></td><td><?= e($r['product_name']) ?></td><td class="text-end fw-semibold text-primary">-<?= format_number($r['qty']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$topOutbound): ?><tr><td colspan="3" class="text-center text-secondary py-4">Chưa có dữ liệu</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-4">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Cảnh báo tồn thấp</h5></div>
      <?php foreach ($lowStock as $r): ?>
        <div class="d-flex align-items-center gap-2 py-2 border-bottom">
          <?php if (!empty($r['image_path'])): ?><img src="/<?= e($r['image_path']) ?>" class="wms-thumb" alt=""><?php else: ?><div class="wms-thumb d-flex align-items-center justify-content-center bg-light"><i class="bi bi-box"></i></div><?php endif; ?>
          <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold small text-truncate"><?= e($r['product_name']) ?></div>
            <div class="text-secondary" style="font-size:12px;"><?= e($r['sku']) ?> · <?= e($r['branch_name']) ?></div>
          </div>
          <span class="wms-badge <?= (int)$r['quantity'] === 0 ? 'badge-soft-danger' : 'badge-soft-warning' ?>"><?= (int)$r['quantity'] ?>/<?= (int)$r['min_quantity'] ?></span>
        </div>
      <?php endforeach; ?>
      <?php if (!$lowStock): ?><div class="text-center text-secondary py-4 small">Không có cảnh báo tồn thấp</div><?php endif; ?>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Lô gần hết hạn</h5></div>
      <?php foreach ($expiring as $r): $days = $r['days_left'] !== null ? (int)$r['days_left'] : null; ?>
        <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
          <div class="min-w-0">
            <div class="fw-semibold small text-truncate"><?= e($r['product_name']) ?></div>
            <div class="text-secondary" style="font-size:12px;">Lô <?= e($r['batch_number']) ?> · SL <?= format_number($r['quantity']) ?> · HSD <?= e(format_date($r['expiry_date'])) ?></div>
          </div>
          <span class="wms-badge <?= $days !== null && $days < 0 ? 'badge-soft-danger' : ($days !== null && $days <= 30 ? 'badge-soft-warning' : 'badge-soft-info') ?>"><?= $days !== null ? ($days < 0 ? 'Quá hạn ' . abs($days) . 'n' : $days . ' ngày') : '—' ?></span>
        </div>
      <?php endforeach; ?>
      <?php if (!$expiring): ?><div class="text-center text-secondary py-4 small">Không có lô hàng sắp hết hạn</div><?php endif; ?>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="wms-card p-3 h-100">
      <div class="wms-card-header px-0 pt-0"><h5 class="wms-card-title">Hoạt động gần đây</h5></div>
      <?php foreach ($recent as $r): $icon = $r['kind'] === 'inbound' ? 'bi-box-arrow-in-down text-success' : ($r['kind'] === 'outbound' ? 'bi-box-arrow-up text-primary' : 'bi-arrow-left-right text-warning'); ?>
        <a href="/<?= e($r['kind'] === 'transfer' ? 'transfers' : $r['kind']) ?>" class="d-flex align-items-center gap-2 py-2 border-bottom text-decoration-none">
          <i class="bi <?= $icon ?>"></i>
          <div class="flex-grow-1 min-w-0">
            <div class="fw-semibold small text-dark text-truncate"><?= e($r['code']) ?></div>
            <div class="text-secondary" style="font-size:12px;"><?= e(format_datetime($r['created_at'])) ?></div>
          </div>
          <?= status_badge((string)$r['status']) ?>
        </a>
      <?php endforeach; ?>
      <?php if (!$recent): ?><div class="text-center text-secondary py-4 small">Chưa có hoạt động</div><?php endif; ?>
    </div>
  </div>
</div>

<script>
window.WMS_DASHBOARD = {
  labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
  inbound: <?= json_encode($chartIn) ?>,
  outbound: <?= json_encode($chartOut) ?>,
  catLabels: <?= json_encode(array_column($catRows, 'name'), JSON_UNESCAPED_UNICODE) ?>,
  catQty: <?= json_encode(array_map('intval', array_column($catRows, 'qty'))) ?>
};
</script>
