<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class InventoryRepository
{
    public function list(array $f = [], ?int $branchId = null): array
    {
        $sql = "SELECT i.*, p.sku, p.product_code, p.product_name, p.unit, p.barcode, p.image_path, p.max_qty, p.track_batch, p.track_serial, p.track_expiry, p.sale_price, p.cost_price,
                       p.is_active, c.category_name, b.branch_name, w.warehouse_name, l.location_code
                FROM inventory i
                JOIN products p ON p.product_id = i.product_id
                LEFT JOIN categories c ON c.category_id = p.category_id
                JOIN branches b ON b.branch_id = i.branch_id
                LEFT JOIN warehouses w ON w.warehouse_id = i.warehouse_id
                LEFT JOIN inventory_locations il ON il.product_id = i.product_id AND il.quantity > 0
                LEFT JOIN locations l ON l.location_id = il.location_id
                WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND i.branch_id = ?"; $params[] = $branchId; }
        if (!empty($f['q'])) {
            $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ? OR p.barcode LIKE ?)";
            $like = '%' . $f['q'] . '%';
            array_push($params, $like, $like, $like);
        }
        if (!empty($f['warehouse_id'])) { $sql .= " AND i.warehouse_id = ?"; $params[] = (int)$f['warehouse_id']; }
        if (!empty($f['category_id'])) { $sql .= " AND p.category_id = ?"; $params[] = (int)$f['category_id']; }
        $status = $f['status'] ?? '';
        if ($status === 'low') $sql .= " AND i.quantity > 0 AND i.quantity <= i.min_quantity";
        if ($status === 'out') $sql .= " AND i.quantity = 0";
        if ($status === 'over') $sql .= " AND p.max_qty > 0 AND i.quantity > p.max_qty";
        $sql .= " ORDER BY p.product_name, b.branch_name LIMIT 500";
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function movements(array $f = [], ?int $branchId = null): array
    {
        $sql = "SELECT m.*, p.sku, p.product_name, b.branch_name, u.full_name AS user_name
                FROM inventory_movements m
                JOIN products p ON p.product_id = m.product_id
                JOIN branches b ON b.branch_id = m.branch_id
                LEFT JOIN users u ON u.user_id = m.created_by WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND m.branch_id = ?"; $params[] = $branchId; }
        if (!empty($f['product_id'])) { $sql .= " AND m.product_id = ?"; $params[] = (int)$f['product_id']; }
        if (!empty($f['type'])) { $sql .= " AND m.movement_type = ?"; $params[] = $f['type']; }
        if (!empty($f['from'])) { $sql .= " AND m.created_at >= ?"; $params[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $sql .= " AND m.created_at <= ?"; $params[] = $f['to'] . ' 23:59:59'; }
        $sql .= " ORDER BY m.movement_id DESC LIMIT 300";
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function batches(array $f = [], ?int $branchId = null): array
    {
        $sql = "SELECT bt.*, p.sku, p.product_name, p.unit, b.branch_name, w.warehouse_name,
                       DATEDIFF(bt.expiry_date, UTC_DATE()) AS days_to_expiry
                FROM batches bt JOIN products p ON p.product_id = bt.product_id
                JOIN branches b ON b.branch_id = bt.branch_id
                LEFT JOIN warehouses w ON w.warehouse_id = bt.warehouse_id WHERE bt.quantity > 0";
        $params = [];
        if ($branchId !== null) { $sql .= " AND bt.branch_id = ?"; $params[] = $branchId; }
        if (!empty($f['product_id'])) { $sql .= " AND bt.product_id = ?"; $params[] = (int)$f['product_id']; }
        if (!empty($f['expiring'])) { $sql .= " AND bt.expiry_date IS NOT NULL AND bt.expiry_date <= DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)"; }
        $sql .= " ORDER BY (bt.expiry_date IS NULL), bt.expiry_date ASC, bt.batch_id DESC LIMIT 300";
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function stockMap(?int $branchId = null): array
    {
        $sql = "SELECT branch_id, product_id, quantity, reserved_quantity FROM inventory" . ($branchId !== null ? " WHERE branch_id = ?" : "");
        $st = Database::pdo()->prepare($sql);
        $st->execute($branchId !== null ? [$branchId] : []);
        $map = [];
        foreach ($st->fetchAll() as $r) {
            $map[(int)$r['branch_id']][(int)$r['product_id']] = (int)$r['quantity'] - (int)$r['reserved_quantity'];
        }
        return $map;
    }
}
