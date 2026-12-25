<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class ReportsController extends Controller
{
    public const TYPES = [
        'inventory' => 'Tồn kho theo kho',
        'inbound' => 'Nhập kho',
        'outbound' => 'Xuất kho',
        'transfer' => 'Chuyển kho',
        'supplier' => 'Nhập hàng theo nhà cung cấp',
        'customer' => 'Xuất hàng theo khách hàng',
        'expiring' => 'Lô hàng sắp hết hạn',
        'employee' => 'Hiệu suất theo nhân viên',
        'processing_time' => 'Thời gian xử lý phiếu',
        'stock_value' => 'Giá trị tồn kho theo danh mục',
        'low_stock' => 'Tồn thấp / hết hàng',
    ];

    public function index(): void
    {
        if (!Auth::hasPermission('reports.view')) $this->forbid('Bạn không có quyền xem báo cáo.');
        $type = Request::str('type', 'inventory');
        if (!isset(self::TYPES[$type])) $type = 'inventory';
        $pdo = $this->db();
        $branchId = Auth::activeBranchId();
        if (Auth::isSuperAdmin() && Request::int('branch_id') > 0) $branchId = Request::int('branch_id');
        $from = Request::str('from') ?: gmdate('Y-m-01');
        $to = Request::str('to') ?: gmdate('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = gmdate('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = gmdate('Y-m-d');
        $warehouseId = Request::int('warehouse_id') ?: null;
        $productId = Request::int('product_id') ?: null;
        $status = Request::str('status');

        [$columns, $rows] = $this->build($type, $branchId, $warehouseId, $productId, $status, $from, $to);

        $this->view('reports/index', [
            'pageTitle' => 'Báo cáo & thống kê',
            'types' => self::TYPES,
            'type' => $type,
            'columns' => $columns,
            'rows' => $rows,
            'filters' => ['from' => $from, 'to' => $to, 'branch_id' => $branchId, 'warehouse_id' => $warehouseId, 'product_id' => $productId, 'status' => $status],
            'branches' => $pdo->query("SELECT branch_id, branch_name FROM branches ORDER BY branch_name")->fetchAll(),
            'warehouses' => (new \App\Repositories\WarehouseRepository())->all(),
            'products' => $pdo->query("SELECT product_id, sku, product_name FROM products ORDER BY product_name")->fetchAll(),
        ]);
    }

    protected function build(string $type, ?int $branchId, ?int $warehouseId, ?int $productId, string $status, string $from, string $to): array
    {
        $pdo = $this->db();
        $w = [];
        $p = [];
        if ($branchId !== null) { $w[] = 'b.branch_id = ?'; $p[] = $branchId; }
        $where = fn(string $alias = 'b') => ($branchId !== null ? " AND {$alias}.branch_id = ?" : '');
        $bp = fn() => $branchId !== null ? [$branchId] : [];

        switch ($type) {
            case 'inventory':
                $sql = "SELECT p.sku AS 'Mã SKU', p.product_name AS 'Sản phẩm', p.brand AS 'Thương hiệu', c.category_name AS 'Danh mục',
                               b.branch_name AS 'Chi nhánh', w.warehouse_name AS 'Kho', i.quantity AS 'Tồn kho', i.reserved_quantity AS 'Đã giữ',
                               i.min_quantity AS 'Tồn tối thiểu', p.max_qty AS 'Tồn tối đa', p.unit AS 'ĐVT',
                               (i.quantity * p.cost_price) AS 'Giá trị tồn'
                        FROM inventory i JOIN products p ON p.product_id = i.product_id
                        JOIN branches b ON b.branch_id = i.branch_id
                        LEFT JOIN warehouses w ON w.warehouse_id = i.warehouse_id
                        LEFT JOIN categories c ON c.category_id = p.category_id WHERE 1=1" . $where('b');
                if ($warehouseId) { $sql .= " AND i.warehouse_id = ?"; $p[] = $warehouseId; }
                if ($productId) { $sql .= " AND i.product_id = ?"; $p[] = $productId; }
                $sql .= " ORDER BY b.branch_name, p.product_name";
                break;

            case 'inbound':
                $sql = "SELECT io.order_code AS 'Mã phiếu', io.order_date AS 'Ngày', b.branch_name AS 'Chi nhánh', w.warehouse_name AS 'Kho',
                               s.company_name AS 'Nhà cung cấp', io.status AS 'Trạng thái', io.total_amount AS 'Giá trị',
                               (SELECT COALESCE(SUM(ii.received_qty),0) FROM inbound_items ii WHERE ii.inbound_id = io.inbound_id) AS 'SL thực nhận'
                        FROM inbound_orders io JOIN branches b ON b.branch_id = io.branch_id
                        LEFT JOIN warehouses w ON w.warehouse_id = io.warehouse_id
                        LEFT JOIN suppliers s ON s.supplier_id = io.supplier_id
                        WHERE io.order_date BETWEEN ? AND ?" . $where('b');
                $p = array_merge([$from, $to], $p);
                if ($warehouseId) { $sql .= " AND io.warehouse_id = ?"; $p[] = $warehouseId; }
                if ($status !== '') { $sql .= " AND io.status = ?"; $p[] = $status; }
                $sql .= " ORDER BY io.order_date DESC, io.inbound_id DESC";
                break;

            case 'outbound':
                $sql = "SELECT oo.order_code AS 'Mã phiếu', oo.order_date AS 'Ngày', b.branch_name AS 'Chi nhánh', w.warehouse_name AS 'Kho',
                               c.customer_name AS 'Khách hàng', oo.status AS 'Trạng thái', oo.total_amount AS 'Giá trị',
                               (SELECT COALESCE(SUM(oi.dispatched_qty),0) FROM outbound_items oi WHERE oi.outbound_id = oo.outbound_id) AS 'SL đã xuất'
                        FROM outbound_orders oo JOIN branches b ON b.branch_id = oo.branch_id
                        LEFT JOIN warehouses w ON w.warehouse_id = oo.warehouse_id
                        LEFT JOIN customers c ON c.customer_id = oo.customer_id
                        WHERE oo.order_date BETWEEN ? AND ?" . $where('b');
                $p = array_merge([$from, $to], $p);
                if ($warehouseId) { $sql .= " AND oo.warehouse_id = ?"; $p[] = $warehouseId; }
                if ($status !== '') { $sql .= " AND oo.status = ?"; $p[] = $status; }
                $sql .= " ORDER BY oo.order_date DESC, oo.outbound_id DESC";
                break;

            case 'transfer':
                $sql = "SELECT t.transfer_code AS 'Mã phiếu', t.transfer_date AS 'Ngày', fb.branch_name AS 'Từ chi nhánh', tb.branch_name AS 'Đến chi nhánh',
                               t.status AS 'Trạng thái', (SELECT COALESCE(SUM(ti.quantity),0) FROM transfer_items ti WHERE ti.transfer_id = t.transfer_id) AS 'SL chuyển'
                        FROM transfer_orders t JOIN branches fb ON fb.branch_id = t.from_branch_id JOIN branches tb ON tb.branch_id = t.to_branch_id
                        WHERE t.transfer_date BETWEEN ? AND ?" . ($branchId !== null ? " AND (t.from_branch_id = ? OR t.to_branch_id = ?)" : '');
                $p = array_merge([$from, $to], $branchId !== null ? [$branchId, $branchId] : []);
                if ($status !== '') { $sql .= " AND t.status = ?"; $p[] = $status; }
                $sql .= " ORDER BY t.transfer_date DESC";
                break;

            case 'supplier':
                $sql = "SELECT s.supplier_code AS 'Mã NCC', s.company_name AS 'Nhà cung cấp', COUNT(io.inbound_id) AS 'Số phiếu',
                               COALESCE(SUM(CASE WHEN io.status = 'completed' THEN io.total_amount ELSE 0 END),0) AS 'Tổng giá trị nhập',
                               COALESCE(SUM((SELECT SUM(ii.received_qty) FROM inbound_items ii WHERE ii.inbound_id = io.inbound_id AND io.status='completed')),0) AS 'Tổng SL nhập'
                        FROM suppliers s LEFT JOIN inbound_orders io ON io.supplier_id = s.supplier_id AND io.order_date BETWEEN ? AND ?" . ($branchId !== null ? ' AND io.branch_id = ?' : '') . "
                        WHERE 1=1";
                $p = array_merge([$from, $to], $bp());
                $sql .= " GROUP BY s.supplier_id ORDER BY `Tổng giá trị nhập` DESC";
                break;

            case 'customer':
                $sql = "SELECT c.customer_code AS 'Mã KH', c.customer_name AS 'Khách hàng', COUNT(oo.outbound_id) AS 'Số phiếu',
                               COALESCE(SUM(CASE WHEN oo.status = 'completed' THEN oo.total_amount ELSE 0 END),0) AS 'Tổng giá trị xuất',
                               COALESCE(SUM((SELECT SUM(oi.dispatched_qty) FROM outbound_items oi WHERE oi.outbound_id = oo.outbound_id AND oo.status='completed')),0) AS 'Tổng SL xuất'
                        FROM customers c LEFT JOIN outbound_orders oo ON oo.customer_id = c.customer_id AND oo.order_date BETWEEN ? AND ?" . ($branchId !== null ? ' AND oo.branch_id = ?' : '') . "
                        WHERE 1=1";
                $p = array_merge([$from, $to], $bp());
                $sql .= " GROUP BY c.customer_id ORDER BY `Tổng giá trị xuất` DESC";
                break;

            case 'expiring':
                $sql = "SELECT p.sku AS 'Mã SKU', p.product_name AS 'Sản phẩm', bt.batch_number AS 'Số lô', b.branch_name AS 'Chi nhánh',
                               w.warehouse_name AS 'Kho', bt.manufacture_date AS 'Ngày SX', bt.expiry_date AS 'Hạn sử dụng',
                               bt.quantity AS 'SL tồn lô', DATEDIFF(bt.expiry_date, UTC_DATE()) AS 'Số ngày còn lại'
                        FROM batches bt JOIN products p ON p.product_id = bt.product_id JOIN branches b ON b.branch_id = bt.branch_id
                        LEFT JOIN warehouses w ON w.warehouse_id = bt.warehouse_id
                        WHERE bt.quantity > 0 AND bt.expiry_date IS NOT NULL AND bt.expiry_date <= DATE_ADD(UTC_DATE(), INTERVAL 90 DAY)" . $where('b');
                $p = $bp();
                if ($productId) { $sql .= " AND bt.product_id = ?"; $p[] = $productId; }
                $sql .= " ORDER BY bt.expiry_date ASC";
                break;

            case 'employee':
                $sql = "SELECT u.full_name AS 'Nhân viên',
                               CASE u.role WHEN 'super_admin' THEN 'Super Admin' WHEN 'branch_admin' THEN 'Branch Admin' ELSE 'Staff' END AS 'Vai trò',
                               (SELECT COUNT(*) FROM inbound_orders io WHERE io.approved_by = u.user_id AND io.status = 'completed' AND io.order_date BETWEEN ? AND ?) AS 'Phiếu nhập duyệt',
                               (SELECT COUNT(*) FROM outbound_orders oo WHERE oo.created_by = u.user_id AND oo.status = 'completed' AND oo.order_date BETWEEN ? AND ?) AS 'Phiếu xuất hoàn tất',
                               (SELECT COUNT(*) FROM inventory_movements m WHERE m.created_by = u.user_id AND DATE(m.created_at) BETWEEN ? AND ?) AS 'Bút toán kho'
                        FROM users u WHERE u.is_active = 1 ORDER BY `Phiếu nhập duyệt` DESC, `Phiếu xuất hoàn tất` DESC";
                $p = [$from, $to, $from, $to, $from, $to];
                break;

            case 'processing_time':
                $sql = "SELECT * FROM (
                            SELECT 'Nhập kho' AS 'Loại phiếu', io.order_code AS 'Mã phiếu', b.branch_name AS 'Chi nhánh', io.status AS 'Trạng thái',
                                   TIMESTAMPDIFF(HOUR, io.created_at, COALESCE(io.confirmed_at, io.received_at, io.updated_at)) AS 'Giờ xử lý'
                            FROM inbound_orders io JOIN branches b ON b.branch_id = io.branch_id
                            WHERE io.order_date BETWEEN ? AND ?" . ($branchId !== null ? ' AND io.branch_id = ?' : '') . "
                            UNION ALL
                            SELECT 'Xuất kho', oo.order_code, b.branch_name, oo.status,
                                   TIMESTAMPDIFF(HOUR, oo.created_at, COALESCE(oo.confirmed_at, oo.completed_at, oo.updated_at))
                            FROM outbound_orders oo JOIN branches b ON b.branch_id = oo.branch_id
                            WHERE oo.order_date BETWEEN ? AND ?" . ($branchId !== null ? ' AND oo.branch_id = ?' : '') . "
                        ) x ORDER BY `Giờ xử lý` DESC";
                $p = array_merge([$from, $to], $bp(), [$from, $to], $bp());
                break;

            case 'stock_value':
                $sql = "SELECT COALESCE(c.category_name, 'Chưa phân loại') AS 'Danh mục', COUNT(DISTINCT p.product_id) AS 'Số SKU',
                               COALESCE(SUM(i.quantity),0) AS 'Tổng SL tồn', COALESCE(SUM(i.quantity * p.cost_price),0) AS 'Giá trị tồn (giá vốn)',
                               COALESCE(SUM(i.quantity * p.sale_price),0) AS 'Giá trị tồn (giá bán)'
                        FROM inventory i JOIN products p ON p.product_id = i.product_id JOIN branches b ON b.branch_id = i.branch_id
                        LEFT JOIN categories c ON c.category_id = p.category_id WHERE 1=1" . $where('b');
                $p = $bp();
                if ($warehouseId) { $sql .= " AND i.warehouse_id = ?"; $p[] = $warehouseId; }
                $sql .= " GROUP BY c.category_id ORDER BY `Giá trị tồn (giá vốn)` DESC";
                break;

            case 'low_stock':
                $sql = "SELECT p.sku AS 'Mã SKU', p.product_name AS 'Sản phẩm', b.branch_name AS 'Chi nhánh', i.quantity AS 'Tồn kho',
                               i.min_quantity AS 'Tồn tối thiểu', p.max_qty AS 'Tồn tối đa', p.unit AS 'ĐVT',
                               CASE WHEN i.quantity = 0 THEN 'Hết hàng' WHEN i.quantity <= i.min_quantity THEN 'Dưới tối thiểu' ELSE 'Vượt tối đa' END AS 'Cảnh báo'
                        FROM inventory i JOIN products p ON p.product_id = i.product_id JOIN branches b ON b.branch_id = i.branch_id
                        WHERE p.is_active = 1 AND (i.quantity <= i.min_quantity OR (p.max_qty > 0 AND i.quantity > p.max_qty))" . $where('b');
                $p = $bp();
                if ($warehouseId) { $sql .= " AND i.warehouse_id = ?"; $p[] = $warehouseId; }
                $sql .= " ORDER BY i.quantity ASC";
                break;

            default:
                return [[], []];
        }
        $st = $pdo->prepare($sql);
        $st->execute($p);
        $rows = $st->fetchAll();
        $columns = $rows ? array_keys($rows[0]) : [];
        return [$columns, $rows];
    }
}
