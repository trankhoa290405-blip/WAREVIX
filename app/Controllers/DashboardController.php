<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class DashboardController extends Controller
{
    public function index(): void
    {
        $pdo = $this->db();
        $branchId = Auth::activeBranchId();
        $range = Request::str('range', '30d');
        $from = Request::str('from');
        $to = Request::str('to');
        [$start, $end] = $this->resolveRange($range, $from, $to);
        $bWhere = $branchId !== null ? ' AND branch_id = ?' : '';
        $bParams = $branchId !== null ? [$branchId] : [];
        $ibWhere = $branchId !== null ? ' AND i.branch_id = ?' : '';

        // KPI 1: active SKUs
        $totalSku = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();

        // KPI 2 + 3: total stock qty and stock value
        $st = $pdo->prepare("SELECT COALESCE(SUM(i.quantity),0) AS qty,
                                    COALESCE(SUM(i.quantity * COALESCE(NULLIF(p.cost_price,0), p.sale_price)),0) AS value
                             FROM inventory i JOIN products p ON p.product_id = i.product_id WHERE 1=1" . $ibWhere);
        $st->execute($bParams);
        $stockAgg = $st->fetch();

        // KPI 4/5: low stock and out of stock
        $st = $pdo->prepare("SELECT COALESCE(SUM(i.quantity > 0 AND i.quantity <= i.min_quantity),0) AS low_cnt,
                                    COALESCE(SUM(i.quantity = 0),0) AS out_cnt,
                                    COALESCE(SUM(p.max_qty > 0 AND i.quantity > p.max_qty),0) AS over_cnt
                             FROM inventory i JOIN products p ON p.product_id = i.product_id WHERE p.is_active = 1" . $ibWhere);
        $st->execute($bParams);
        $warn = $st->fetch();

        // KPI 6/7: pending / in-progress transactions
        $st = $pdo->prepare("SELECT COUNT(*) FROM inbound_orders WHERE status IN ('pending','approved','receiving')" . $bWhere);
        $st->execute($bParams);
        $pendingInbound = (int)$st->fetchColumn();
        $st = $pdo->prepare("SELECT COUNT(*) FROM outbound_orders WHERE status IN ('pending','approved','picking','ready_to_dispatch','dispatched')" . $bWhere);
        $st->execute($bParams);
        $pendingOutbound = (int)$st->fetchColumn();
        $st = $pdo->prepare("SELECT COUNT(*) FROM transfer_orders WHERE status IN ('pending','approved','in_transit')" . ($branchId !== null ? ' AND (from_branch_id = ? OR to_branch_id = ?)' : ''));
        $st->execute($branchId !== null ? [$branchId, $branchId] : []);
        $pendingTransfer = (int)$st->fetchColumn();
        $st = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE quantity > 0 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)" . $bWhere);
        $st->execute($bParams);
        $expiringCount = (int)$st->fetchColumn();

        $kpi = [
            'total_sku' => $totalSku,
            'total_qty' => (int)$stockAgg['qty'],
            'stock_value' => (float)$stockAgg['value'],
            'low_stock' => (int)$warn['low_cnt'],
            'out_stock' => (int)$warn['out_cnt'],
            'over_stock' => (int)$warn['over_cnt'],
            'pending_inbound' => $pendingInbound,
            'pending_outbound' => $pendingOutbound,
            'pending_transfer' => $pendingTransfer,
            'expiring' => $expiringCount,
        ];

        // Charts: inbound/outbound daily totals in range
        $dailySql = "SELECT DATE(order_date) AS d, SUM(total) AS total FROM (
                        SELECT order_date, total_amount AS total FROM inbound_orders WHERE status = 'completed' AND order_date BETWEEN ? AND ?" . $bWhere . "
                        UNION ALL
                        SELECT order_date, total_amount AS total FROM outbound_orders WHERE status = 'completed' AND order_date BETWEEN ? AND ?" . $bWhere . "
                     ) x GROUP BY DATE(order_date)";
        $seriesSql = "SELECT d, SUM(CASE WHEN kind='in' THEN total ELSE 0 END) AS in_val, SUM(CASE WHEN kind='out' THEN total ELSE 0 END) AS out_val FROM (
                        SELECT DATE(order_date) AS d, total_amount AS total, 'in' AS kind FROM inbound_orders WHERE status = 'completed' AND order_date BETWEEN ? AND ?" . $bWhere . "
                        UNION ALL
                        SELECT DATE(order_date) AS d, total_amount AS total, 'out' AS kind FROM outbound_orders WHERE status = 'completed' AND order_date BETWEEN ? AND ?" . $bWhere . "
                     ) x GROUP BY d ORDER BY d";
        $paramsSeries = array_merge([$start, $end], $bParams, [$start, $end], $bParams);
        $st = $pdo->prepare($seriesSql);
        $st->execute($paramsSeries);
        $dailyRows = $st->fetchAll();
        $dailyIn = [];
        $dailyOut = [];
        foreach ($dailyRows as $r) { $dailyIn[$r['d']] = (float)$r['in_val']; $dailyOut[$r['d']] = (float)$r['out_val']; }
        $labels = [];
        $dataIn = [];
        $dataOut = [];
        $cursor = new \DateTime($start);
        $endDt = new \DateTime($end);
        $days = (int)$cursor->diff($endDt)->days;
        if ($days > 62) { $cursor = (clone $endDt)->modify('-62 days'); }
        while ($cursor <= $endDt) {
            $key = $cursor->format('Y-m-d');
            $labels[] = $cursor->format('d/m');
            $dataIn[] = $dailyIn[$key] ?? 0;
            $dataOut[] = $dailyOut[$key] ?? 0;
            $cursor->modify('+1 day');
        }

        // Stock by category
        $st = $pdo->prepare("SELECT COALESCE(c.category_name, 'Chưa phân loại') AS name, SUM(i.quantity) AS qty
                             FROM inventory i JOIN products p ON p.product_id = i.product_id
                             LEFT JOIN categories c ON c.category_id = p.category_id
                             WHERE 1=1" . $ibWhere . " GROUP BY c.category_id ORDER BY qty DESC LIMIT 8");
        $st->execute($bParams);
        $catRows = $st->fetchAll();

        // Top products inbound / outbound in range
        $topInboundSql = "SELECT p.sku, p.product_name, SUM(ii.received_qty) AS qty
                          FROM inbound_items ii JOIN inbound_orders io ON io.inbound_id = ii.inbound_id JOIN products p ON p.product_id = ii.product_id
                          WHERE io.status = 'completed' AND io.order_date BETWEEN ? AND ?" . ($branchId !== null ? ' AND io.branch_id = ?' : '') . "
                          GROUP BY p.product_id ORDER BY qty DESC LIMIT 5";
        $st = $pdo->prepare($topInboundSql);
        $st->execute(array_merge([$start, $end], $bParams));
        $topInbound = $st->fetchAll();

        $topOutboundSql = "SELECT p.sku, p.product_name, SUM(oi.dispatched_qty) AS qty
                           FROM outbound_items oi JOIN outbound_orders oo ON oo.outbound_id = oi.outbound_id JOIN products p ON p.product_id = oi.product_id
                           WHERE oo.status IN ('completed','dispatched','delivered') AND oo.order_date BETWEEN ? AND ?" . ($branchId !== null ? ' AND oo.branch_id = ?' : '') . "
                           GROUP BY p.product_id ORDER BY qty DESC LIMIT 5";
        $st = $pdo->prepare($topOutboundSql);
        $st->execute(array_merge([$start, $end], $bParams));
        $topOutbound = $st->fetchAll();

        // Low stock list & expiring batches
        $st = $pdo->prepare("SELECT i.quantity, i.min_quantity, p.sku, p.product_name, p.unit, p.image_path, b.branch_name
                             FROM inventory i JOIN products p ON p.product_id = i.product_id JOIN branches b ON b.branch_id = i.branch_id
                             WHERE p.is_active = 1 AND i.quantity <= i.min_quantity" . $ibWhere . " ORDER BY (i.quantity = 0) DESC, (i.quantity - i.min_quantity) ASC LIMIT 6");
        $st->execute($bParams);
        $lowStock = $st->fetchAll();

        $st = $pdo->prepare("SELECT bt.*, p.sku, p.product_name, DATEDIFF(bt.expiry_date, UTC_DATE()) AS days_left
                             FROM batches bt JOIN products p ON p.product_id = bt.product_id
                             WHERE bt.quantity > 0 AND bt.expiry_date IS NOT NULL" . ($branchId !== null ? ' AND bt.branch_id = ?' : '') . "
                             ORDER BY bt.expiry_date ASC LIMIT 5");
        $st->execute($bParams);
        $expiring = $st->fetchAll();

        // Recent activity
        $recentSql = "SELECT * FROM (
                                SELECT 'inbound' AS kind, order_code AS code, status, total_amount AS amount, created_at, branch_id FROM inbound_orders
                                UNION ALL SELECT 'outbound', order_code, status, total_amount, created_at, branch_id FROM outbound_orders
                                UNION ALL SELECT 'transfer', transfer_code, status, 0, created_at, from_branch_id FROM transfer_orders
                             ) x " . ($branchId !== null ? " WHERE branch_id = ?" : "") . " ORDER BY created_at DESC LIMIT 8";
        $st = $pdo->prepare($recentSql);
        $st->execute($bParams);
        $recent = $st->fetchAll();

        $this->view('dashboard/index', [
            'pageTitle' => 'Dashboard',
            'kpi' => $kpi,
            'range' => $range, 'from' => $start, 'to' => $end,
            'chartLabels' => $labels, 'chartIn' => $dataIn, 'chartOut' => $dataOut,
            'catRows' => $catRows,
            'topInbound' => $topInbound, 'topOutbound' => $topOutbound,
            'lowStock' => $lowStock, 'expiring' => $expiring, 'recent' => $recent,
        ]);
    }

    protected function resolveRange(string $range, string $from, string $to): array
    {
        $end = gmdate('Y-m-d');
        $start = gmdate('Y-m-d', strtotime('-29 days'));
        switch ($range) {
            case 'today': $start = $end; break;
            case '7d': $start = gmdate('Y-m-d', strtotime('-6 days')); break;
            case '30d': $start = gmdate('Y-m-d', strtotime('-29 days')); break;
            case '6m': $start = gmdate('Y-m-01', strtotime('-5 months')); break;
            case 'custom':
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $start = $from;
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $end = $to;
                break;
        }
        if ($start > $end) [$start, $end] = [$end, $start];
        return [$start, $end];
    }
}
