<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

class ProductRepository
{
    public function all(array $f = [], ?int $branchId = null): array
    {
        $sql = "SELECT p.*, c.category_name,
                       COALESCE(SUM(i.quantity), 0) AS total_qty,
                       MIN(i.quantity) AS min_branch_qty,
                       (SELECT COUNT(*) FROM product_images pi WHERE pi.product_id = p.product_id) AS image_count
                FROM products p
                LEFT JOIN categories c ON c.category_id = p.category_id
                LEFT JOIN inventory i ON i.product_id = p.product_id" . ($branchId !== null ? ' AND i.branch_id = ?' : '') . "
                WHERE 1=1";
        $params = $branchId !== null ? [$branchId] : [];
        if (!empty($f['q'])) {
            $sql .= " AND (p.sku LIKE ? OR p.product_name LIKE ? OR p.barcode LIKE ? OR p.brand LIKE ?)";
            $like = '%' . $f['q'] . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($f['category_id'])) { $sql .= " AND p.category_id = ?"; $params[] = (int)$f['category_id']; }
        if (isset($f['is_active']) && $f['is_active'] !== '') { $sql .= " AND p.is_active = ?"; $params[] = (int)$f['is_active']; }
        $sql .= " GROUP BY p.product_id ORDER BY p.product_id DESC LIMIT 300";
        $st = Database::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function find(int $id): ?array
    {
        $st = Database::pdo()->prepare(
            "SELECT p.*, c.category_name FROM products p LEFT JOIN categories c ON c.category_id = p.category_id WHERE p.product_id = ?"
        );
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function findByBarcode(string $code): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM products WHERE (barcode = ? OR sku = ?) AND is_active = 1 LIMIT 1");
        $st->execute([$code, $code]);
        return $st->fetch() ?: null;
    }

    public function images(int $productId): array
    {
        $st = Database::pdo()->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY is_primary DESC, sort_order ASC, image_id ASC");
        $st->execute([$productId]);
        return $st->fetchAll();
    }

    public function categories(): array
    {
        return Database::pdo()->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetchAll();
    }

    public function create(array $d): int
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("INSERT INTO products (sku, product_code, product_name, brand, category_id, unit, cost_price, sale_price, default_min_qty, max_qty, barcode, qr_code, description, track_batch, track_serial, track_expiry, is_active)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $st->execute([
            $d['sku'], $d['product_code'] ?: $d['sku'], $d['product_name'], $d['brand'] ?: null,
            $d['category_id'] ?: null, $d['unit'], $d['cost_price'], $d['sale_price'],
            $d['default_min_qty'], $d['max_qty'], $d['barcode'] ?: $d['sku'], $d['qr_code'] ?: null,
            $d['description'] ?: null, $d['track_batch'], $d['track_serial'], $d['track_expiry'], $d['is_active'],
        ]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE products SET qr_code = COALESCE(qr_code, ?) WHERE product_id = ?")
            ->execute([sprintf('PLT-P-%06d', $id), $id]);
        return $id;
    }

    public function update(int $id, array $d): void
    {
        $st = Database::pdo()->prepare("UPDATE products SET sku = ?, product_code = ?, product_name = ?, brand = ?, category_id = ?, unit = ?,
            cost_price = ?, sale_price = ?, default_min_qty = ?, max_qty = ?, barcode = ?, description = ?,
            track_batch = ?, track_serial = ?, track_expiry = ?, is_active = ? WHERE product_id = ?");
        $st->execute([
            $d['sku'], $d['product_code'] ?: $d['sku'], $d['product_name'], $d['brand'] ?: null,
            $d['category_id'] ?: null, $d['unit'], $d['cost_price'], $d['sale_price'],
            $d['default_min_qty'], $d['max_qty'], $d['barcode'] ?: $d['sku'], $d['description'] ?: null,
            $d['track_batch'], $d['track_serial'], $d['track_expiry'], $d['is_active'], $id,
        ]);
    }

    public function addImage(int $productId, string $path, bool $primary = false): void
    {
        $pdo = Database::pdo();
        $count = (int)$pdo->query("SELECT COUNT(*) FROM product_images WHERE product_id = " . $productId)->fetchColumn();
        if ($count === 0) $primary = true;
        if ($primary) $pdo->prepare("UPDATE product_images SET is_primary = 0 WHERE product_id = ?")->execute([$productId]);
        $st = $pdo->prepare("INSERT INTO product_images (product_id, file_path, is_primary, sort_order, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())");
        $st->execute([$productId, $path, $primary ? 1 : 0, $count]);
        if ($primary) {
            $pdo->prepare("UPDATE products SET image_path = ? WHERE product_id = ?")->execute([$path, $productId]);
        }
    }

    public function removeImage(int $imageId): ?array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT * FROM product_images WHERE image_id = ?");
        $st->execute([$imageId]);
        $img = $st->fetch();
        if (!$img) return null;
        $pdo->prepare("DELETE FROM product_images WHERE image_id = ?")->execute([$imageId]);
        if ((int)$img['is_primary'] === 1) {
            $next = $pdo->prepare("SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, image_id ASC LIMIT 1");
            $next->execute([(int)$img['product_id']]);
            $n = $next->fetch();
            if ($n) {
                $pdo->prepare("UPDATE product_images SET is_primary = 1 WHERE image_id = ?")->execute([(int)$n['image_id']]);
                $pdo->prepare("UPDATE products SET image_path = ? WHERE product_id = ?")->execute([$n['file_path'], (int)$img['product_id']]);
            } else {
                $pdo->prepare("UPDATE products SET image_path = NULL WHERE product_id = ?")->execute([(int)$img['product_id']]);
            }
        }
        return $img;
    }

    public function setPrimary(int $productId, int $imageId): void
    {
        $pdo = Database::pdo();
        $pdo->prepare("UPDATE product_images SET is_primary = (image_id = ?) WHERE product_id = ?")->execute([$imageId, $productId]);
        $st = $pdo->prepare("SELECT file_path FROM product_images WHERE image_id = ? AND product_id = ?");
        $st->execute([$imageId, $productId]);
        if ($path = $st->fetchColumn()) {
            $pdo->prepare("UPDATE products SET image_path = ? WHERE product_id = ?")->execute([$path, $productId]);
        }
    }
}
