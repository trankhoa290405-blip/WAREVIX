<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class WarehouseRepository
{
    public function branches(bool $onlyActive = false): array
    {
        $sql = "SELECT * FROM branches" . ($onlyActive ? " WHERE is_active = 1" : "") . " ORDER BY branch_name";
        return Database::pdo()->query($sql)->fetchAll();
    }

    public function all(?int $branchId = null): array
    {
        $sql = "SELECT w.*, b.branch_name, b.branch_code,
                       (SELECT COUNT(*) FROM locations l WHERE l.warehouse_id = w.warehouse_id) AS location_count,
                       (SELECT COALESCE(SUM(i.quantity), 0) FROM inventory i WHERE i.warehouse_id = w.warehouse_id) AS total_qty
                FROM warehouses w JOIN branches b ON b.branch_id = w.branch_id WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND w.branch_id = ?"; $params[] = $branchId; }
        $sql .= " ORDER BY b.branch_name, w.is_default DESC, w.warehouse_name";
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function find(int $id): ?array
    {
        $st = Database::pdo()->prepare("SELECT w.*, b.branch_name FROM warehouses w JOIN branches b ON b.branch_id = w.branch_id WHERE w.warehouse_id = ?");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function forBranch(int $branchId): array
    {
        $st = Database::pdo()->prepare("SELECT * FROM warehouses WHERE branch_id = ? AND is_active = 1 ORDER BY is_default DESC, warehouse_name");
        $st->execute([$branchId]);
        return $st->fetchAll();
    }

    public function locations(?int $warehouseId = null, ?string $type = null): array
    {
        $sql = "SELECT l.*, w.warehouse_name, w.branch_id, p.location_code AS parent_code
                FROM locations l JOIN warehouses w ON w.warehouse_id = l.warehouse_id
                LEFT JOIN locations p ON p.location_id = l.parent_id WHERE 1=1";
        $params = [];
        if ($warehouseId) { $sql .= " AND l.warehouse_id = ?"; $params[] = $warehouseId; }
        if ($type) { $sql .= " AND l.location_type = ?"; $params[] = $type; }
        $sql .= " ORDER BY w.warehouse_name, l.location_type, l.location_code";
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function createWarehouse(array $d): int
    {
        $st = Database::pdo()->prepare("INSERT INTO warehouses (branch_id, warehouse_code, warehouse_name, address, manager_name, phone, is_default, is_active)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$d['branch_id'], $d['warehouse_code'], $d['warehouse_name'], $d['address'] ?: null,
            $d['manager_name'] ?: null, $d['phone'] ?: null, $d['is_default'], $d['is_active']]);
        return (int)Database::pdo()->lastInsertId();
    }

    public function updateWarehouse(int $id, array $d): void
    {
        $st = Database::pdo()->prepare("UPDATE warehouses SET branch_id = ?, warehouse_code = ?, warehouse_name = ?, address = ?, manager_name = ?, phone = ?, is_default = ?, is_active = ? WHERE warehouse_id = ?");
        $st->execute([$d['branch_id'], $d['warehouse_code'], $d['warehouse_name'], $d['address'] ?: null,
            $d['manager_name'] ?: null, $d['phone'] ?: null, $d['is_default'], $d['is_active'], $id]);
    }

    public function createLocation(array $d): int
    {
        $st = Database::pdo()->prepare("INSERT INTO locations (warehouse_id, parent_id, location_code, location_name, location_type, is_active)
                                        VALUES (?, ?, ?, ?, ?, 1)");
        $st->execute([$d['warehouse_id'], $d['parent_id'] ?: null, $d['location_code'], $d['location_name'], $d['location_type']]);
        return (int)Database::pdo()->lastInsertId();
    }

    public function deleteLocation(int $id): void
    {
        Database::pdo()->prepare("DELETE FROM locations WHERE location_id = ?")->execute([$id]);
    }
}
