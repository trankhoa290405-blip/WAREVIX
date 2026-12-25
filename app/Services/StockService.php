<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use PDO;

/**
 * Central stock mutation service. All quantities are mutated inside caller transactions.
 */
class StockService
{
    public static function addTimeline(PDO $pdo, string $refType, int $refId, ?string $status, string $title, string $note = ''): void
    {
        $st = $pdo->prepare("INSERT INTO transaction_timelines (ref_type, ref_id, status, title, note, created_by, created_at)
                             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
        $st->execute([$refType, $refId, $status, $title, $note, Auth::id() ?: null]);
    }

    public static function timeline(string $refType, int $refId): array
    {
        $st = \App\Core\Database::pdo()->prepare(
            "SELECT t.*, u.full_name AS user_name FROM transaction_timelines t
             LEFT JOIN users u ON u.user_id = t.created_by
             WHERE t.ref_type = ? AND t.ref_id = ? ORDER BY t.timeline_id ASC"
        );
        $st->execute([$refType, $refId]);
        return $st->fetchAll();
    }

    public static function signatures(string $refType, int $refId): array
    {
        $st = \App\Core\Database::pdo()->prepare("SELECT * FROM signatures WHERE ref_type = ? AND ref_id = ? ORDER BY signature_id ASC");
        $st->execute([$refType, $refId]);
        return $st->fetchAll();
    }

    public static function attachments(string $refType, int $refId): array
    {
        $st = \App\Core\Database::pdo()->prepare("SELECT * FROM document_attachments WHERE ref_type = ? AND ref_id = ? ORDER BY attachment_id ASC");
        $st->execute([$refType, $refId]);
        return $st->fetchAll();
    }

    public static function saveSignature(PDO $pdo, string $refType, int $refId, string $role, string $signerName, string $dataUrl): void
    {
        if ($dataUrl === '') return;
        $uploader = new UploadService();
        $path = $uploader->signatureDataUrl($dataUrl);
        $st = $pdo->prepare("INSERT INTO signatures (ref_type, ref_id, role, signer_name, file_path, created_by, created_at)
                             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
        $st->execute([$refType, $refId, $role, $signerName ?: null, $path, Auth::id() ?: null]);
    }

    public static function saveAttachment(PDO $pdo, string $refType, int $refId, array $file, string $category = 'document'): void
    {
        $uploader = new UploadService();
        $doc = $uploader->document($file, 'documents');
        $st = $pdo->prepare("INSERT INTO document_attachments (ref_type, ref_id, category, file_path, file_name, file_type, file_size, uploaded_by, created_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
        $st->execute([$refType, $refId, $category, $doc['path'], $doc['name'], $doc['type'], $doc['size'], Auth::id() ?: null]);
    }

    /** Add stock (inbound / transfer-in / return / positive adjustment). Returns [before, after]. */
    public static function addStock(
        PDO $pdo, int $productId, int $branchId, ?int $warehouseId, int $qty,
        string $movementType, ?string $refType, ?int $refId, ?string $refCode, string $reason,
        ?string $batchNumber = null, ?string $manufactureDate = null, ?string $expiryDate = null,
        ?int $locationId = null, array $serials = []
    ): array {
        if ($qty <= 0) throw new \RuntimeException('Số lượng phải lớn hơn 0.');
        ensure_inventory_row($pdo, $productId, $branchId);
        $st = $pdo->prepare("SELECT inventory_id, quantity FROM inventory WHERE product_id = ? AND branch_id = ? FOR UPDATE");
        $st->execute([$productId, $branchId]);
        $inv = $st->fetch();
        if (!$inv) throw new \RuntimeException('Không tìm thấy dòng tồn kho.');
        $before = (int)$inv['quantity'];
        $after = $before + $qty;
        $pdo->prepare("UPDATE inventory SET quantity = ?, warehouse_id = COALESCE(warehouse_id, ?) WHERE inventory_id = ?")
            ->execute([$after, $warehouseId, (int)$inv['inventory_id']]);

        // Max stock warning check (non-blocking, stored for notification)
        $pst = $pdo->prepare("SELECT sku, product_name, max_qty FROM products WHERE product_id = ?");
        $pst->execute([$productId]);
        $prod = $pst->fetch();
        $maxQty = (int)($prod['max_qty'] ?? 0);

        record_movement($pdo, $productId, $branchId, $movementType, $qty, $before, $after, $refType, $refId, $refCode, $reason, Auth::id());

        if ($batchNumber !== null || $manufactureDate !== null || $expiryDate !== null || $refType === 'inbound') {
            $bn = $batchNumber !== null && $batchNumber !== '' ? $batchNumber : ('LOT-' . gmdate('Ymd'));
            $bst = $pdo->prepare("SELECT batch_id FROM batches WHERE product_id = ? AND warehouse_id <=> ? AND batch_number = ? FOR UPDATE");
            $bst->execute([$productId, $warehouseId, $bn]);
            $bid = $bst->fetchColumn();
            if ($bid) {
                $pdo->prepare("UPDATE batches SET quantity = quantity + ?, manufacture_date = COALESCE(?, manufacture_date), expiry_date = COALESCE(?, expiry_date) WHERE batch_id = ?")
                    ->execute([$qty, $manufactureDate ?: null, $expiryDate ?: null, (int)$bid]);
            } else {
                $pdo->prepare("INSERT INTO batches (product_id, branch_id, warehouse_id, batch_number, manufacture_date, expiry_date, quantity, created_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
                    ->execute([$productId, $branchId, $warehouseId, $bn, $manufactureDate ?: null, $expiryDate ?: null, $qty]);
            }
        }

        if ($locationId) {
            $pdo->prepare("INSERT INTO inventory_locations (product_id, location_id, quantity) VALUES (?, ?, ?)
                           ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)")
                ->execute([$productId, $locationId, $qty]);
        }

        if ($serials) {
            $batchId = null;
            if (isset($bn)) {
                $bst = $pdo->prepare("SELECT batch_id FROM batches WHERE product_id = ? AND warehouse_id <=> ? AND batch_number = ?");
                $bst->execute([$productId, $warehouseId, $bn]);
                $batchId = $bst->fetchColumn() ?: null;
            }
            $ins = $pdo->prepare("INSERT INTO serial_numbers (product_id, batch_id, serial_no, status, branch_id, warehouse_id, location_id, inbound_id, created_at)
                                  VALUES (?, ?, ?, 'in_stock', ?, ?, ?, ?, UTC_TIMESTAMP())");
            $tx = $pdo->prepare("INSERT INTO transaction_serials (ref_type, ref_id, serial_id, product_id, action, created_by, created_at)
                                 VALUES (?, ?, ?, ?, 'inbound', ?, UTC_TIMESTAMP())");
            foreach ($serials as $sn) {
                $sn = trim((string)$sn);
                if ($sn === '') continue;
                try {
                    $ins->execute([$productId, $batchId, $sn, $branchId, $warehouseId, $locationId, $refType === 'inbound' ? $refId : null]);
                    $sid = (int)$pdo->lastInsertId();
                    $tx->execute([$refType ?? 'inbound', (int)$refId, $sid, $productId, Auth::id()]);
                } catch (\PDOException $e) {
                    if ((string)$e->getCode() === '23000') throw new \RuntimeException("Số serial '{$sn}' đã tồn tại.");
                    throw $e;
                }
            }
        }

        if ($maxQty > 0 && $after > $maxQty && $refCode) {
            push_notification('stock_over_max', 'Tồn vượt mức tối đa', "{$prod['sku']} — {$prod['product_name']} đã vượt tồn tối đa ({$after}/{$maxQty}).", '/inventory');
        }
        return [$before, $after];
    }

    /** Remove stock with row-level lock; prevents negative stock. Returns [before, after]. */
    public static function removeStock(
        PDO $pdo, int $productId, int $branchId, int $qty, string $movementType,
        ?string $refType, ?int $refId, ?string $refCode, string $reason,
        ?int $locationId = null, array $serials = []
    ): array {
        if ($qty <= 0) throw new \RuntimeException('Số lượng phải lớn hơn 0.');
        ensure_inventory_row($pdo, $productId, $branchId);
        $st = $pdo->prepare("SELECT i.inventory_id, i.quantity, i.reserved_quantity, p.sku, p.product_name
                             FROM inventory i JOIN products p ON p.product_id = i.product_id
                             WHERE i.product_id = ? AND i.branch_id = ? FOR UPDATE");
        $st->execute([$productId, $branchId]);
        $inv = $st->fetch();
        if (!$inv) throw new \RuntimeException('Không tìm thấy tồn kho sản phẩm #' . $productId);
        $before = (int)$inv['quantity'];
        $available = $before - (int)($inv['reserved_quantity'] ?? 0);
        if ($available < $qty) {
            throw new \RuntimeException("Không đủ tồn kho cho {$inv['sku']} ({$inv['product_name']}). Khả dụng: {$available}, cần: {$qty}.");
        }
        $after = $before - $qty;
        $pdo->prepare("UPDATE inventory SET quantity = ? WHERE inventory_id = ?")->execute([$after, (int)$inv['inventory_id']]);
        record_movement($pdo, $productId, $branchId, $movementType, -$qty, $before, $after, $refType, $refId, $refCode, $reason, Auth::id());

        // Deduct batches FEFO
        $bst = $pdo->prepare("SELECT batch_id, quantity FROM batches WHERE product_id = ? AND branch_id = ? AND quantity > 0 ORDER BY (expiry_date IS NULL), expiry_date ASC, batch_id ASC FOR UPDATE");
        $bst->execute([$productId, $branchId]);
        $remaining = $qty;
        foreach ($bst->fetchAll() as $b) {
            if ($remaining <= 0) break;
            $take = min($remaining, (int)$b['quantity']);
            $pdo->prepare("UPDATE batches SET quantity = quantity - ? WHERE batch_id = ?")->execute([$take, (int)$b['batch_id']]);
            $remaining -= $take;
        }

        if ($locationId) {
            $pdo->prepare("UPDATE inventory_locations SET quantity = GREATEST(0, quantity - ?) WHERE product_id = ? AND location_id = ?")
                ->execute([$qty, $productId, $locationId]);
        }

        if ($serials) {
            $sel = $pdo->prepare("SELECT serial_id, serial_no FROM serial_numbers WHERE product_id = ? AND serial_no = ? FOR UPDATE");
            $upd = $pdo->prepare("UPDATE serial_numbers SET status = 'dispatched', outbound_id = ?, updated_at = UTC_TIMESTAMP() WHERE serial_id = ?");
            $tx = $pdo->prepare("INSERT INTO transaction_serials (ref_type, ref_id, serial_id, product_id, action, created_by, created_at)
                                 VALUES (?, ?, ?, ?, 'outbound', ?, UTC_TIMESTAMP())");
            foreach ($serials as $sn) {
                $sn = trim((string)$sn);
                if ($sn === '') continue;
                $sel->execute([$productId, $sn]);
                $row = $sel->fetch();
                if (!$row) throw new \RuntimeException("Serial '{$sn}' không tồn tại cho sản phẩm {$inv['sku']}.");
                $upd->execute([$refType === 'outbound' ? $refId : null, (int)$row['serial_id']]);
                $tx->execute([$refType ?? 'outbound', (int)$refId, (int)$row['serial_id'], $productId, Auth::id()]);
            }
        } elseif ($qty > 0) {
            // Auto pick in-stock serials for serial-tracked products
            $pst = $pdo->prepare("SELECT track_serial FROM products WHERE product_id = ?");
            $pst->execute([$productId]);
            if ((int)$pst->fetchColumn() === 1) {
                $pick = $pdo->prepare("SELECT serial_id FROM serial_numbers WHERE product_id = ? AND branch_id = ? AND status = 'in_stock' ORDER BY serial_id LIMIT " . $qty . " FOR UPDATE");
                $pick->execute([$productId, $branchId]);
                $upd = $pdo->prepare("UPDATE serial_numbers SET status = 'dispatched', outbound_id = ?, updated_at = UTC_TIMESTAMP() WHERE serial_id = ?");
                $tx = $pdo->prepare("INSERT INTO transaction_serials (ref_type, ref_id, serial_id, product_id, action, created_by, created_at) VALUES (?, ?, ?, ?, 'outbound', ?, UTC_TIMESTAMP())");
                foreach ($pick->fetchAll() as $row) {
                    $upd->execute([$refType === 'outbound' ? $refId : null, (int)$row['serial_id']]);
                    $tx->execute([$refType ?? 'outbound', (int)$refId, (int)$row['serial_id'], $productId, Auth::id()]);
                }
            }
        }
        return [$before, $after];
    }

    /** Set stock to an absolute quantity (adjustment / stocktake). Returns [before, after]. */
    public static function adjustStock(
        PDO $pdo, int $productId, int $branchId, int $newQty, string $movementType,
        string $refType, ?int $refId, ?string $refCode, string $reason
    ): array {
        if ($newQty < 0) throw new \RuntimeException('Số lượng không được âm.');
        ensure_inventory_row($pdo, $productId, $branchId);
        $st = $pdo->prepare("SELECT inventory_id, quantity FROM inventory WHERE product_id = ? AND branch_id = ? FOR UPDATE");
        $st->execute([$productId, $branchId]);
        $inv = $st->fetch();
        $before = (int)$inv['quantity'];
        $diff = $newQty - $before;
        if ($diff === 0) return [$before, $before];
        $pdo->prepare("UPDATE inventory SET quantity = ? WHERE inventory_id = ?")->execute([$newQty, (int)$inv['inventory_id']]);
        record_movement($pdo, $productId, $branchId, $movementType, $diff, $before, $newQty, $refType, $refId, $refCode, $reason, Auth::id());
        if ($diff < 0) {
            $remaining = -$diff;
            $bst = $pdo->prepare("SELECT batch_id, quantity FROM batches WHERE product_id = ? AND branch_id = ? AND quantity > 0 ORDER BY (expiry_date IS NULL), expiry_date ASC FOR UPDATE");
            $bst->execute([$productId, $branchId]);
            foreach ($bst->fetchAll() as $b) {
                if ($remaining <= 0) break;
                $take = min($remaining, (int)$b['quantity']);
                $pdo->prepare("UPDATE batches SET quantity = quantity - ? WHERE batch_id = ?")->execute([$take, (int)$b['batch_id']]);
                $remaining -= $take;
            }
        }
        return [$before, $newQty];
    }

    public static function defaultWarehouseForBranch(int $branchId): ?int
    {
        $st = \App\Core\Database::pdo()->prepare("SELECT warehouse_id FROM warehouses WHERE branch_id = ? ORDER BY is_default DESC, warehouse_id ASC LIMIT 1");
        $st->execute([$branchId]);
        $id = $st->fetchColumn();
        return $id ? (int)$id : null;
    }
}
