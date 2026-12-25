<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_login();

$isSA = is_super_admin();
$bid = user_branch_id();

// 1. Six KPI metrics
// Tổng sản phẩm (SKU đang quản lý)
$st = $pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1");
$kpiProducts = (int) $st->fetchColumn();

// Tổng tồn kho & Sắp hết hàng
$sqlInv = "SELECT COALESCE(SUM(i.quantity),0) total_units,
                  SUM(CASE WHEN i.quantity <= i.min_quantity THEN 1 ELSE 0 END) low_stock,
                  SUM(CASE WHEN i.quantity = 0 THEN 1 ELSE 0 END) out_stock
           FROM inventory i JOIN products p ON p.product_id = i.product_id
           WHERE p.is_active = 1" . ($isSA ? '' : ' AND i.branch_id = ?');
$st = $pdo->prepare($sqlInv);
$st->execute($isSA ? [] : [$bid]);
$invStat = $st->fetch() ?: ['total_units' => 0, 'low_stock' => 0, 'out_stock' => 0];

// Phiếu nhập (trong kỳ 90 ngày gần nhất / tổng)
$sqlIn = "SELECT COUNT(*) total_cnt, SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) pending_cnt,
                 COALESCE(SUM(CASE WHEN status='completed' THEN total_amount ELSE 0 END),0) total_val
          FROM inbound_orders WHERE 1=1" . ($isSA ? '' : ' AND branch_id = ?');
$st = $pdo->prepare($sqlIn);
$st->execute($isSA ? [] : [$bid]);
$inStat = $st->fetch() ?: ['total_cnt' => 0, 'pending_cnt' => 0, 'total_val' => 0];

// Phiếu xuất
$sqlOut = "SELECT COUNT(*) total_cnt,
                  COALESCE(SUM(CASE WHEN status='completed' THEN total_amount ELSE 0 END),0) total_val
           FROM outbound_orders WHERE 1=1" . ($isSA ? '' : ' AND branch_id = ?');
$st = $pdo->prepare($sqlOut);
$st->execute($isSA ? [] : [$bid]);
$outStat = $st->fetch() ?: ['total_cnt' => 0, 'total_val' => 0];

// Chi nhánh đang hoạt động
$kpiBranches = (int) $pdo->query("SELECT COUNT(*) FROM branches WHERE is_active = 1")->fetchColumn();

// 2. Inbound vs Outbound chart (last 6 months based on data + current date)
$monthKeys = [];
$monthLabels = [];
for ($m = 5; $m >= 0; $m--) {
  $ts = strtotime(date('Y-m-01') . " -{$m} months");
  $key = date('Y-m', $ts);
  $monthKeys[] = $key;
  $monthLabels[] = 'T' . date('n/Y', $ts);
}
$inByMonth = array_fill_keys($monthKeys, 0);
$outByMonth = array_fill_keys($monthKeys, 0);

$sqlInM = "SELECT DATE_FORMAT(io.order_date, '%Y-%m') ym, COALESCE(SUM(ii.quantity),0) qty
           FROM inbound_orders io JOIN inbound_items ii ON ii.inbound_id = io.inbound_id
           WHERE io.status = 'completed'" . ($isSA ? '' : ' AND io.branch_id = ?') . "
           GROUP BY ym";
$st = $pdo->prepare($sqlInM);
$st->execute($isSA ? [] : [$bid]);
foreach ($st->fetchAll() as $r) {
  if (isset($inByMonth[$r['ym']]))
    $inByMonth[$r['ym']] = (int) $r['qty'];
}

$sqlOutM = "SELECT DATE_FORMAT(oo.order_date, '%Y-%m') ym, COALESCE(SUM(oi.quantity),0) qty
            FROM outbound_orders oo JOIN outbound_items oi ON oi.outbound_id = oo.outbound_id
            WHERE oo.status = 'completed'" . ($isSA ? '' : ' AND oo.branch_id = ?') . "
            GROUP BY ym";
$st = $pdo->prepare($sqlOutM);
$st->execute($isSA ? [] : [$bid]);
foreach ($st->fetchAll() as $r) {
  if (isset($outByMonth[$r['ym']]))
    $outByMonth[$r['ym']] = (int) $r['qty'];
}

// 3. Top 5 low stock products
$sqlTopLow = "SELECT p.product_id, p.sku, p.product_name, p.unit, p.image_path, b.branch_name,
                     i.quantity, i.min_quantity
              FROM inventory i
              JOIN products p ON p.product_id = i.product_id
              JOIN branches b ON b.branch_id = i.branch_id
              WHERE p.is_active = 1 AND i.quantity <= i.min_quantity"
  . ($isSA ? '' : ' AND i.branch_id = ?') . "
              ORDER BY (i.quantity - i.min_quantity) ASC, i.quantity ASC
              LIMIT 5";
$st = $pdo->prepare($sqlTopLow);
$st->execute($isSA ? [] : [$bid]);
$topLow = $st->fetchAll();

// 4. Recent activity (inventory movements)
$sqlAct = "SELECT m.*, p.sku, p.product_name, p.unit, b.branch_name, u.full_name
          FROM inventory_movements m
          JOIN products p ON p.product_id = m.product_id
          JOIN branches b ON b.branch_id = m.branch_id
          LEFT JOIN users u ON u.user_id = m.created_by
          WHERE 1=1" . ($isSA ? '' : ' AND m.branch_id = ?') . "
          ORDER BY m.created_at DESC, m.movement_id DESC
          LIMIT 7";
$st = $pdo->prepare($sqlAct);
$st->execute($isSA ? [] : [$bid]);
$recentActivities = $st->fetchAll();

// 5. Stock stats by branch
$sqlBranches = "SELECT b.branch_id, b.branch_code, b.branch_name,
                      COUNT(DISTINCT CASE WHEN p.is_active=1 THEN i.product_id END) sku_count,
                      COALESCE(SUM(CASE WHEN p.is_active=1 THEN i.quantity ELSE 0 END), 0) total_units,
                      COALESCE(SUM(CASE WHEN p.is_active=1 AND i.quantity <= i.min_quantity THEN 1 ELSE 0 END), 0) low_count,
                       COALESCE(SUM(CASE WHEN p.is_active=1 THEN i.quantity * p.cost_price ELSE 0 END), 0) stock_value
                FROM branches b
                LEFT JOIN inventory i ON i.branch_id = b.branch_id
                LEFT JOIN products p ON p.product_id = i.product_id
                WHERE b.is_active = 1" . ($isSA ? '' : ' AND b.branch_id = ' . (int) $bid) . "
                GROUP BY b.branch_id, b.branch_code, b.branch_name
                ORDER BY total_units DESC";
$branchStats = $pdo->query($sqlBranches)->fetchAll();

$pageTitle = 'Dashboard - Tổng quan';
$loadCharts = true;
require __DIR__ . '/includes/header.php';
?>

<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Tổng quan hệ thống</h1>
    <p class="wms-page-sub">
      Theo dõi nhanh tình hình tồn kho và luân chuyển hàng hóa
      <?= $isSA ? 'trên toàn bộ chi nhánh' : 'tại chi nhánh ' . h(current_user()['branch_name']) ?>.
    </p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (has_permission('inbound.create')): ?>
      <a href="inbound.php?new=1" class="btn btn-outline-primary"><i class="bi bi-box-arrow-in-down me-1"></i>Tạo phiếu
        nhập</a>
    <?php endif; ?>
    <?php if (has_permission('outbound.create')): ?>
      <a href="outbound.php?new=1" class="btn btn-primary"><i class="bi bi-box-arrow-up me-1"></i>Tạo phiếu xuất</a>
    <?php endif; ?>
  </div>
</div>

<!-- 6 KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <a href="products.php" class="text-decoration-none">
      <div class="wms-kpi">
        <div class="wms-kpi-top">
          <span class="wms-kpi-label">Tổng sản phẩm</span>
          <span class="wms-kpi-icon icon-blue"><i class="bi bi-box-seam"></i></span>
        </div>
        <div class="wms-kpi-value"><?= format_number($kpiProducts) ?></div>
        <div class="wms-kpi-foot">SKU đang quản lý</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="inventory.php" class="text-decoration-none">
      <div class="wms-kpi">
        <div class="wms-kpi-top">
          <span class="wms-kpi-label">Tổng tồn kho</span>
          <span class="wms-kpi-icon icon-navy"><i class="bi bi-layers"></i></span>
        </div>
        <div class="wms-kpi-value"><?= format_number($invStat['total_units']) ?></div>
        <div class="wms-kpi-foot">Tổng số lượng hàng</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="inventory.php?status=low" class="text-decoration-none">
      <div class="wms-kpi">
        <div class="wms-kpi-top">
          <span class="wms-kpi-label">Sắp hết hàng</span>
          <span class="wms-kpi-icon icon-red"><i class="bi bi-exclamation-triangle"></i></span>
        </div>
        <div class="wms-kpi-value text-danger"><?= format_number($invStat['low_stock']) ?></div>
        <div class="wms-kpi-foot"><?= (int) $invStat['out_stock'] ?> dòng đã hết kho</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="inbound.php" class="text-decoration-none">
      <div class="wms-kpi">
        <div class="wms-kpi-top">
          <span class="wms-kpi-label">Phiếu nhập</span>
          <span class="wms-kpi-icon icon-green"><i class="bi bi-box-arrow-in-down"></i></span>
        </div>
        <div class="wms-kpi-value"><?= format_number($inStat['total_cnt']) ?></div>
        <div class="wms-kpi-foot"><?= (int) $inStat['pending_cnt'] ?> phiếu chờ duyệt</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="outbound.php" class="text-decoration-none">
      <div class="wms-kpi">
        <div class="wms-kpi-top">
          <span class="wms-kpi-label">Phiếu xuất</span>
          <span class="wms-kpi-icon icon-cyan"><i class="bi bi-box-arrow-up"></i></span>
        </div>
        <div class="wms-kpi-value"><?= format_number($outStat['total_cnt']) ?></div>
        <div class="wms-kpi-foot">Đã ghi nhận xuất kho</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <a href="<?= $isSA ? 'branches.php' : 'inventory.php' ?>" class="text-decoration-none">
      <div class="wms-kpi">
        <div class="wms-kpi-top">
          <span class="wms-kpi-label">Chi nhánh</span>
          <span class="wms-kpi-icon icon-purple"><i class="bi bi-buildings"></i></span>
        </div>
        <div class="wms-kpi-value"><?= format_number($kpiBranches) ?></div>
        <div class="wms-kpi-foot">Kho đang hoạt động</div>
      </div>
    </a>
  </div>
</div>

<!-- Row 2: Charts -->
<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="wms-card h-100">
      <div class="wms-card-header">
        <div>
          <h5 class="wms-card-title">Biểu đồ nhập và xuất hàng</h5>
          <div class="text-secondary small">Số lượng sản phẩm luân chuyển trong 6 tháng gần nhất</div>
        </div>
        <div class="d-flex gap-3 small">
          <span class="d-inline-flex align-items-center gap-1"><span
              style="width:10px;height:10px;border-radius:3px;background:#2563eb;display:inline-block;"></span>Nhập
            kho</span>
          <span class="d-inline-flex align-items-center gap-1"><span
              style="width:10px;height:10px;border-radius:3px;background:#0f172a;display:inline-block;"></span>Xuất
            kho</span>
        </div>
      </div>
      <div class="p-3 p-md-4">
    <div class="wms-chart-box wms-chart-box--inout">
        <canvas id="inOutChart"></canvas>
    </div>
</div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="wms-card h-100">
      <div class="wms-card-header">
        <div>
          <h5 class="wms-card-title">Tỷ trọng tồn kho theo chi nhánh</h5>
          <div class="text-secondary small">Phân bổ số lượng hàng thực tế</div>
        </div>
      </div>
      <div class="p-3 p-md-4 d-flex flex-column justify-content-center align-items-center">
        <div class="wms-chart-box wms-chart-box--branch">
    <canvas id="branchChart"></canvas>
</div>
      </div>
    </div>
  </div>
</div>

<!-- Row 3: Top 5 Low Stock & Recent Activity -->
<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="wms-card h-100">
      <div class="wms-card-header">
        <h5 class="wms-card-title"><i class="bi bi-exclamation-diamond text-danger me-2"></i>Top 5 sản phẩm tồn kho thấp
        </h5>
        <a href="inventory.php?status=low" class="btn btn-sm btn-outline-primary">Xem tất cả</a>
      </div>
      <div class="table-responsive">
        <table class="table wms-table">
          <thead>
            <tr>
              <th>Sản phẩm</th>
              <th>Chi nhánh</th>
              <th class="text-end">Tồn / Tối thiểu</th>
              <th>Trạng thái</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topLow as $row):
              $isOut = (int) $row['quantity'] === 0;
              ?>
              <tr>
                <td>
                  <div class="fw-semibold text-dark"><?= h($row['product_name']) ?></div>
                  <div class="text-secondary" style="font-size:12px;"><?= h($row['sku']) ?></div>
                </td>
                <td><?= h($row['branch_name']) ?></td>
                <td class="text-end">
                  <span class="fw-bold <?= $isOut ? 'text-danger' : 'text-warning' ?>"><?= (int) $row['quantity'] ?></span>
                  <span class="text-secondary">/ <?= (int) $row['min_quantity'] ?>   <?= h($row['unit']) ?></span>
                </td>
                <td>
                  <?php if ($isOut): ?>
                    <span class="wms-badge badge-soft-danger">Hết kho</span>
                  <?php else: ?>
                    <span class="wms-badge badge-soft-warning">Sắp hết</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$topLow): ?>
              <tr>
                <td colspan="4" class="text-center text-secondary py-4"><i
                    class="bi bi-check2-circle text-success me-1"></i>Tất cả sản phẩm đều đạt mức tồn an toàn.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="wms-card h-100">
      <div class="wms-card-header">
        <h5 class="wms-card-title"><i class="bi bi-clock-history text-primary me-2"></i>Hoạt động gần đây</h5>
        <a href="inventory.php?tab=history" class="btn btn-sm btn-outline-primary">Lịch sử</a>
      </div>
      <div class="p-3 px-4">
        <?php foreach ($recentActivities as $act):
          $meta = movement_type_meta($act['movement_type']);
          $qtySign = (int) $act['quantity_change'] >= 0 ? '+' : '';
          ?>
          <div class="wms-activity-item">
            <div class="wms-activity-icon <?= $meta['class'] ?>"><i class="bi <?= $meta['icon'] ?>"></i></div>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between gap-2">
                <span class="fw-semibold text-dark text-truncate"><?= h($act['product_name']) ?></span>
                <span
                  class="fw-bold <?= (int) $act['quantity_change'] >= 0 ? 'text-success' : 'text-danger' ?> text-nowrap">
                  <?= $qtySign . (int) $act['quantity_change'] ?>   <?= h($act['unit']) ?>
                </span>
              </div>
              <div class="text-secondary small text-truncate">
                <?= h($meta['label']) ?> · <?= h($act['branch_name']) ?>
                <?php if ($act['ref_code']): ?> · <span
                    class="text-primary fw-medium"><?= h($act['ref_code']) ?></span><?php endif; ?>
              </div>
              <div class="text-secondary" style="font-size:11.5px;">
                <?= h($act['full_name'] ?? 'Hệ thống') ?> · <?= format_datetime($act['created_at']) ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$recentActivities): ?>
          <div class="text-center text-secondary py-4">Chưa có biến động tồn kho nào.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Row 4: Stock Statistics by Branch -->
<div class="wms-card">
  <div class="wms-card-header">
    <div>
      <h5 class="wms-card-title">Thống kê tồn kho theo chi nhánh</h5>
      <div class="text-secondary small">Giá trị hàng hóa tạm tính theo giá vốn sản phẩm</div>
    </div>
    <span class="wms-badge badge-soft-primary">Tổng giá trị nhập: <?= format_vnd($inStat['total_val']) ?></span>
  </div>
  <div class="table-responsive">
    <table class="table wms-table">
      <thead>
        <tr>
          <th>Mã kho</th>
          <th>Tên chi nhánh</th>
          <th class="text-end">Số SKU</th>
          <th class="text-end">Tổng tồn kho</th>
          <th class="text-end">Giá trị tồn kho</th>
          <th class="text-center">Cảnh báo tồn thấp</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($branchStats as $b): ?>
          <tr>
            <td><span class="wms-badge badge-soft-slate"><?= h($b['branch_code']) ?></span></td>
            <td class="fw-semibold text-dark"><?= h($b['branch_name']) ?></td>
            <td class="text-end"><?= format_number($b['sku_count']) ?></td>
            <td class="text-end fw-bold"><?= format_number($b['total_units']) ?></td>
            <td class="text-end text-primary fw-semibold"><?= format_vnd($b['stock_value']) ?></td>
            <td class="text-center">
              <?php if ((int) $b['low_count'] > 0): ?>
                <span class="wms-badge badge-soft-danger"><?= (int) $b['low_count'] ?> cảnh báo</span>
              <?php else: ?>
                <span class="wms-badge badge-soft-success">An toàn</span>
              <?php endif; ?>
            </td>
            <td class="text-end">
              <a href="inventory.php?branch_id=<?= (int) $b['branch_id'] ?>" class="btn btn-sm btn-outline-secondary">Xem
                tồn kho</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const ctx1 = document.getElementById('inOutChart');
    if (ctx1) {
      new Chart(ctx1, {
        type: 'bar',
        data: {
          labels: <?= json_encode($monthLabels, JSON_UNESCAPED_UNICODE) ?>,
          datasets: [
            {
              label: 'Nhập kho (SL)',
              data: <?= json_encode(array_values($inByMonth)) ?>,
              backgroundColor: '#2563eb',
              borderRadius: 6,
              maxBarThickness: 32,
            },
            {
              label: 'Xuất kho (SL)',
              data: <?= json_encode(array_values($outByMonth)) ?>,
              backgroundColor: '#0f172a',
              borderRadius: 6,
              maxBarThickness: 32,
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#0f172a', padding: 10, cornerRadius: 8 }
          },
          scales: {
            x: { grid: { display: false } },
            y: { beginAtZero: true, grid: { color: '#f1f5f9' } }
          }
        }
      });
    }

    const ctx2 = document.getElementById('branchChart');
    if (ctx2) {
      new Chart(ctx2, {
        type: 'doughnut',
        data: {
          labels: <?= json_encode(array_column($branchStats, 'branch_name'), JSON_UNESCAPED_UNICODE) ?>,
          datasets: [{
            data: <?= json_encode(array_map('intval', array_column($branchStats, 'total_units'))) ?>,
            backgroundColor: ['#2563eb', '#0f172a', '#0ea5e9', '#64748b', '#10b981'],
            borderWidth: 2,
            borderColor: '#ffffff'
          }]
        },
        options: {
          responsive: true,
          cutout: '66%',
          plugins: {
            legend: { position: 'bottom', labels: { usePointStyle: true, padding: 14, font: { family: 'Inter', size: 12 } } }
          }
        }
      });
    }
  });
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>