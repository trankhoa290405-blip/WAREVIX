<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_permission('reports.view');

$isSA = is_super_admin();
$bid = user_branch_id();

$type = $_GET['type'] ?? 'inventory';
$validTypes = ['inventory', 'inbound', 'outbound', 'transfer', 'top_moving', 'slow_moving'];
if (!in_array($type, $validTypes, true)) $type = 'inventory';

$fromDate = $_GET['from_date'] ?? date('Y-m-01', strtotime('-3 months'));
$toDate = $_GET['to_date'] ?? date('Y-m-d');
$branchFilter = $isSA ? (int)($_GET['branch_id'] ?? 0) : (int)$bid;

$branches = $pdo->query("SELECT branch_id, branch_name FROM branches WHERE is_active=1 ORDER BY branch_name")->fetchAll();
$branchNameSelected = 'Tất cả chi nhánh';
foreach ($branches as $b) {
    if ((int)$b['branch_id'] === $branchFilter) $branchNameSelected = $b['branch_name'];
}

$rows = [];
$summaryLabel = '';
$summaryVal = '';
$chartData = [];

if ($type === 'inventory') {
    $params = [];
    $sql = "SELECT p.sku, p.product_name, c.category_name, b.branch_name, p.unit, i.quantity, i.min_quantity, p.cost_price,
                   (i.quantity * p.cost_price) AS stock_value
            FROM inventory i
            JOIN products p ON p.product_id = i.product_id
            JOIN branches b ON b.branch_id = i.branch_id
            LEFT JOIN categories c ON c.category_id = p.category_id
            WHERE p.is_active = 1";
    if ($branchFilter > 0) { $sql .= " AND i.branch_id = ?"; $params[] = $branchFilter; }
    $sql .= " ORDER BY stock_value DESC, p.product_name";
    $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
    $totQty = array_sum(array_column($rows, 'quantity'));
    $totVal = array_sum(array_column($rows, 'stock_value'));
    $summaryLabel = 'Tổng tồn: ' . format_number($totQty) . ' đơn vị';
    $summaryVal = format_vnd($totVal);
} elseif ($type === 'inbound') {
    $params = [$fromDate, $toDate];
    $sql = "SELECT io.order_code, io.order_date, b.branch_name, s.company_name AS supplier_name, io.status, io.total_amount,
                   (SELECT COALESCE(SUM(ii.quantity),0) FROM inbound_items ii WHERE ii.inbound_id=io.inbound_id) AS total_qty,
                   u.full_name AS creator_name
            FROM inbound_orders io
            JOIN branches b ON b.branch_id = io.branch_id
            LEFT JOIN suppliers s ON s.supplier_id = io.supplier_id
            LEFT JOIN users u ON u.user_id = io.created_by
            WHERE io.order_date BETWEEN ? AND ?";
    if ($branchFilter > 0) { $sql .= " AND io.branch_id = ?"; $params[] = $branchFilter; }
    $sql .= " ORDER BY io.order_date DESC";
    $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
    $totVal = array_sum(array_map(fn($r) => $r['status'] === 'completed' ? (float)$r['total_amount'] : 0, $rows));
    $summaryLabel = count($rows) . ' phiếu nhập trong kỳ';
    $summaryVal = format_vnd($totVal);
} elseif ($type === 'outbound') {
    $params = [$fromDate, $toDate];
    $sql = "SELECT oo.order_code, oo.order_date, b.branch_name, c.customer_name, oo.status, oo.total_amount,
                   (SELECT COALESCE(SUM(oi.quantity),0) FROM outbound_items oi WHERE oi.outbound_id=oo.outbound_id) AS total_qty,
                   u.full_name AS creator_name
            FROM outbound_orders oo
            JOIN branches b ON b.branch_id = oo.branch_id
            LEFT JOIN customers c ON c.customer_id = oo.customer_id
            LEFT JOIN users u ON u.user_id = oo.created_by
            WHERE oo.order_date BETWEEN ? AND ?";
    if ($branchFilter > 0) { $sql .= " AND oo.branch_id = ?"; $params[] = $branchFilter; }
    $sql .= " ORDER BY oo.order_date DESC";
    $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
    $totVal = array_sum(array_map(fn($r) => $r['status'] === 'completed' ? (float)$r['total_amount'] : 0, $rows));
    $summaryLabel = count($rows) . ' phiếu xuất trong kỳ';
    $summaryVal = format_vnd($totVal);
} elseif ($type === 'transfer') {
    $params = [$fromDate, $toDate];
    $sql = "SELECT t.transfer_code, t.transfer_date, bf.branch_name AS from_branch, bt.branch_name AS to_branch, t.status,
                   (SELECT COALESCE(SUM(ti.quantity),0) FROM transfer_items ti WHERE ti.transfer_id=t.transfer_id) AS total_qty,
                   u1.full_name AS creator_name, u2.full_name AS receiver_name
            FROM transfer_orders t
            JOIN branches bf ON bf.branch_id = t.from_branch_id
            JOIN branches bt ON bt.branch_id = t.to_branch_id
            LEFT JOIN users u1 ON u1.user_id = t.created_by
            LEFT JOIN users u2 ON u2.user_id = t.received_by
            WHERE t.transfer_date BETWEEN ? AND ?";
    if ($branchFilter > 0) { $sql .= " AND (t.from_branch_id = ? OR t.to_branch_id = ?)"; $params[] = $branchFilter; $params[] = $branchFilter; }
    $sql .= " ORDER BY t.transfer_date DESC";
    $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
    $summaryLabel = count($rows) . ' phiếu chuyển kho';
    $summaryVal = format_number(array_sum(array_column($rows, 'total_qty'))) . ' đơn vị';
} elseif ($type === 'top_moving') {
    $params = [$fromDate . ' 00:00:00', $toDate . ' 23:59:59'];
    $sql = "SELECT p.sku, p.product_name, c.category_name, p.unit,
                   SUM(CASE WHEN m.movement_type='outbound' THEN ABS(m.quantity_change) ELSE 0 END) AS out_qty,
                   SUM(CASE WHEN m.movement_type='transfer_out' THEN ABS(m.quantity_change) ELSE 0 END) AS tr_qty,
                   SUM(ABS(m.quantity_change)) AS total_moved
            FROM inventory_movements m
            JOIN products p ON p.product_id = m.product_id
            LEFT JOIN categories c ON c.category_id = p.category_id
            WHERE m.movement_type IN ('outbound','transfer_out')
              AND m.created_at BETWEEN ? AND ?";
    if ($branchFilter > 0) { $sql .= " AND m.branch_id = ?"; $params[] = $branchFilter; }
    $sql .= " GROUP BY p.product_id ORDER BY total_moved DESC LIMIT 20";
    $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
    $chartData = array_slice($rows, 0, 8);
    $summaryLabel = 'Top sản phẩm bán/chuyển nhiều';
    $summaryVal = format_number(array_sum(array_column($rows, 'total_moved'))) . ' đơn vị';
} elseif ($type === 'slow_moving') {
    $params = [];
    $sql = "SELECT p.sku, p.product_name, b.branch_name, p.unit, i.quantity, (i.quantity * p.cost_price) AS stock_value,
                   MAX(CASE WHEN m.movement_type IN ('outbound','transfer_out') THEN m.created_at END) AS last_out_at,
                   DATEDIFF(NOW(), COALESCE(MAX(CASE WHEN m.movement_type IN ('outbound','transfer_out') THEN m.created_at END), p.created_at)) AS idle_days
            FROM inventory i
            JOIN products p ON p.product_id = i.product_id
            JOIN branches b ON b.branch_id = i.branch_id
            LEFT JOIN inventory_movements m ON m.product_id = i.product_id AND m.branch_id = i.branch_id
            WHERE p.is_active = 1 AND i.quantity > 0";
    if ($branchFilter > 0) { $sql .= " AND i.branch_id = ?"; $params[] = $branchFilter; }
    $sql .= " GROUP BY i.inventory_id ORDER BY idle_days DESC, stock_value DESC";
    $st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
    $summaryLabel = 'Số dòng đang tồn kho';
    $summaryVal = format_vnd(array_sum(array_column($rows, 'stock_value')));
}

$reportTitles = [
    'inventory'   => 'Báo cáo tồn kho',
    'inbound'     => 'Báo cáo nhập hàng',
    'outbound'    => 'Báo cáo xuất hàng',
    'transfer'    => 'Báo cáo chuyển kho',
    'top_moving'  => 'Sản phẩm bán / chuyển nhiều',
    'slow_moving' => 'Hàng tồn lâu',
];

$pageTitle = 'Báo cáo & thống kê';
$loadCharts = ($type === 'top_moving');
$loadExcel = true;
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header wms-no-print">
  <div>
    <h1 class="wms-page-title">Báo cáo và thống kê</h1>
    <p class="wms-page-sub">Phân tích tồn kho, luân chuyển hàng hóa và xuất báo cáo Excel / PDF.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-outline-success" onclick="wmsExportTable('reportTable','bao_cao_<?= h($type) ?>_<?= date('Ymd') ?>.xlsx')">
      <i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel
    </button>
    <button type="button" class="btn btn-primary" onclick="window.print()">
      <i class="bi bi-file-earmark-pdf me-1"></i>Xuất PDF / In
    </button>
  </div>
</div>

<!-- Print Header -->
<div class="wms-print-only mb-4 border-bottom pb-3">
  <h3 class="fw-bold mb-1">plt solutions WMS — <?= h($reportTitles[$type]) ?></h3>
  <div class="small text-secondary">
    Chi nhánh: <strong><?= h($branchNameSelected) ?></strong> ·
    Kỳ báo cáo: <strong><?= format_date($fromDate) ?></strong> đến <strong><?= format_date($toDate) ?></strong> ·
    Ngày xuất: <?= date('d/m/Y H:i') ?>
  </div>
</div>

<!-- Report Type Tabs -->
<div class="wms-filter-pills mb-3 wms-no-print">
  <?php foreach ($reportTitles as $tk => $tlbl): ?>
    <a class="wms-pill <?= $type === $tk ? 'active' : '' ?>" href="reports.php?type=<?= $tk ?>&from_date=<?= h($fromDate) ?>&to_date=<?= h($toDate) ?>&branch_id=<?= $branchFilter ?>">
      <?= h($tlbl) ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Filter Bar -->
<div class="wms-card p-3 mb-3 wms-no-print">
  <form class="row g-2 align-items-end" method="get">
    <input type="hidden" name="type" value="<?= h($type) ?>">
    <div class="col-md-3">
      <label class="form-label small text-secondary mb-1">Từ ngày</label>
      <input type="date" class="form-control" name="from_date" value="<?= h($fromDate) ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label small text-secondary mb-1">Đến ngày</label>
      <input type="date" class="form-control" name="to_date" value="<?= h($toDate) ?>">
    </div>
    <?php if ($isSA): ?>
      <div class="col-md-3">
        <label class="form-label small text-secondary mb-1">Chi nhánh</label>
        <select class="form-select" name="branch_id">
          <option value="0">Tất cả chi nhánh</option>
          <?php foreach ($branches as $b): ?>
            <option value="<?= (int)$b['branch_id'] ?>" <?= $branchFilter === (int)$b['branch_id'] ? 'selected' : '' ?>><?= h($b['branch_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div class="col-md-2">
      <button class="btn btn-primary w-100"><i class="bi bi-funnel me-1"></i>Xem báo cáo</button>
    </div>
  </form>
</div>

<?php if ($type === 'top_moving' && $chartData): ?>
<div class="wms-card p-4 mb-3">
  <h5 class="wms-card-title mb-3">Biểu đồ top sản phẩm bán / chuyển kho nhiều nhất</h5>
  <canvas id="topMovingChart" height="90"></canvas>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  new Chart(document.getElementById('topMovingChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($chartData, 'sku'), JSON_UNESCAPED_UNICODE) ?>,
      datasets: [
        { label: 'Xuất bán', data: <?= json_encode(array_map('intval', array_column($chartData, 'out_qty'))) ?>, backgroundColor: '#2563eb', borderRadius: 6 },
        { label: 'Chuyển kho', data: <?= json_encode(array_map('intval', array_column($chartData, 'tr_qty'))) ?>, backgroundColor: '#0f172a', borderRadius: 6 }
      ]
    },
    options: {
      responsive: true,
      plugins: { legend: { position: 'top' } },
      scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true } }
    }
  });
});
</script>
<?php endif; ?>

<div class="wms-card">
  <div class="wms-card-header">
    <div>
      <h5 class="wms-card-title"><?= h($reportTitles[$type]) ?></h5>
      <div class="small text-secondary"><?= h($summaryLabel) ?> · <?= h($branchNameSelected) ?></div>
    </div>
    <span class="wms-badge badge-soft-primary fs-6 px-3 py-2"><?= h($summaryVal) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table wms-table" id="reportTable">
      <?php if ($type === 'inventory'): ?>
        <thead><tr><th>SKU</th><th>Sản phẩm</th><th>Danh mục</th><th>Chi nhánh</th><th class="text-end">Tồn thực tế</th><th class="text-end">Tối thiểu</th><th class="text-end">Đơn giá vốn</th><th class="text-end">Giá trị tồn</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-semibold text-primary"><?= h($r['sku']) ?></td>
              <td><?= h($r['product_name']) ?></td>
              <td><?= h($r['category_name'] ?? '—') ?></td>
              <td><?= h($r['branch_name']) ?></td>
              <td class="text-end fw-bold"><?= format_number($r['quantity']) ?> <?= h($r['unit']) ?></td>
              <td class="text-end text-secondary"><?= format_number($r['min_quantity']) ?></td>
              <td class="text-end"><?= format_vnd($r['cost_price']) ?></td>
              <td class="text-end fw-semibold text-dark"><?= format_vnd($r['stock_value']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php elseif ($type === 'inbound'): ?>
        <thead><tr><th>Mã phiếu</th><th>Ngày nhập</th><th>Chi nhánh</th><th>Nhà cung cấp</th><th class="text-end">Tổng SL</th><th class="text-end">Tổng tiền</th><th>Người tạo</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-semibold text-primary"><?= h($r['order_code']) ?></td>
              <td><?= format_date($r['order_date']) ?></td>
              <td><?= h($r['branch_name']) ?></td>
              <td><?= h($r['supplier_name'] ?? '—') ?></td>
              <td class="text-end"><?= format_number($r['total_qty']) ?></td>
              <td class="text-end fw-semibold"><?= format_vnd($r['total_amount']) ?></td>
              <td><?= h($r['creator_name'] ?? '—') ?></td>
              <td><?= order_status_badge($r['status'], 'inbound') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php elseif ($type === 'outbound'): ?>
        <thead><tr><th>Mã phiếu</th><th>Ngày xuất</th><th>Chi nhánh</th><th>Khách hàng</th><th class="text-end">Tổng SL</th><th class="text-end">Tổng tiền</th><th>Người thực hiện</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-semibold text-primary"><?= h($r['order_code']) ?></td>
              <td><?= format_date($r['order_date']) ?></td>
              <td><?= h($r['branch_name']) ?></td>
              <td><?= h($r['customer_name'] ?? 'Khách lẻ / Nội bộ') ?></td>
              <td class="text-end"><?= format_number($r['total_qty']) ?></td>
              <td class="text-end fw-semibold"><?= format_vnd($r['total_amount']) ?></td>
              <td><?= h($r['creator_name'] ?? '—') ?></td>
              <td><?= order_status_badge($r['status'], 'outbound') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php elseif ($type === 'transfer'): ?>
        <thead><tr><th>Mã phiếu</th><th>Ngày chuyển</th><th>Kho xuất</th><th>Kho nhận</th><th class="text-end">Tổng SL</th><th>Người tạo</th><th>Người nhận</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-semibold text-primary"><?= h($r['transfer_code']) ?></td>
              <td><?= format_date($r['transfer_date']) ?></td>
              <td><?= h($r['from_branch']) ?></td>
              <td><?= h($r['to_branch']) ?></td>
              <td class="text-end fw-semibold"><?= format_number($r['total_qty']) ?></td>
              <td><?= h($r['creator_name'] ?? '—') ?></td>
              <td><?= h($r['receiver_name'] ?? '—') ?></td>
              <td><?= order_status_badge($r['status'], 'transfer') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php elseif ($type === 'top_moving'): ?>
        <thead><tr><th>#</th><th>SKU</th><th>Sản phẩm</th><th>Danh mục</th><th class="text-end">SL xuất bán</th><th class="text-end">SL chuyển kho</th><th class="text-end">Tổng luân chuyển</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $idx => $r): ?>
            <tr>
              <td class="fw-bold text-secondary"><?= $idx + 1 ?></td>
              <td class="fw-semibold text-primary"><?= h($r['sku']) ?></td>
              <td><?= h($r['product_name']) ?></td>
              <td><?= h($r['category_name'] ?? '—') ?></td>
              <td class="text-end"><?= format_number($r['out_qty']) ?> <?= h($r['unit']) ?></td>
              <td class="text-end"><?= format_number($r['tr_qty']) ?> <?= h($r['unit']) ?></td>
              <td class="text-end fw-bold text-dark"><?= format_number($r['total_moved']) ?> <?= h($r['unit']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php else: ?>
        <thead><tr><th>SKU</th><th>Sản phẩm</th><th>Chi nhánh</th><th class="text-end">Tồn hiện tại</th><th class="text-end">Giá trị tồn</th><th>Xuất gần nhất</th><th class="text-end">Số ngày chưa xuất</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): $days = (int)$r['idle_days']; ?>
            <tr>
              <td class="fw-semibold text-primary"><?= h($r['sku']) ?></td>
              <td><?= h($r['product_name']) ?></td>
              <td><?= h($r['branch_name']) ?></td>
              <td class="text-end"><?= format_number($r['quantity']) ?> <?= h($r['unit']) ?></td>
              <td class="text-end fw-semibold"><?= format_vnd($r['stock_value']) ?></td>
              <td class="small text-secondary"><?= $r['last_out_at'] ? format_date($r['last_out_at']) : 'Chưa từng xuất' ?></td>
              <td class="text-end">
                <span class="wms-badge <?= $days >= 30 ? 'badge-soft-danger' : ($days >= 14 ? 'badge-soft-warning' : 'badge-soft-success') ?>">
                  <?= $days ?> ngày
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      <?php endif; ?>
      <?php if (!$rows): ?>
        <tbody><tr><td colspan="8" class="text-center text-secondary py-5">Không có dữ liệu phù hợp trong kỳ báo cáo.</td></tr></tbody>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
