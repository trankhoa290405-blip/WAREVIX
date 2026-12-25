<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_permission('products.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: products.php');
    exit;
}
verify_csrf();

$json = $_POST['rows_json'] ?? '';
$rows = json_decode($json, true);
if (!is_array($rows) || !count($rows)) {
    set_flash('danger', 'Dữ liệu import không hợp lệ hoặc trống.');
    header('Location: products.php');
    exit;
}

$created = 0;
$updated = 0;
$branches = $pdo->query("SELECT branch_id FROM branches WHERE is_active = 1")->fetchAll(PDO::FETCH_COLUMN);

try {
    $pdo->beginTransaction();

    $findCat = $pdo->prepare("SELECT category_id FROM categories WHERE category_name = ? LIMIT 1");
    $insCat  = $pdo->prepare("INSERT INTO categories (category_name) VALUES (?)");
    $findSku = $pdo->prepare("SELECT product_id FROM products WHERE sku = ? LIMIT 1");
    $insProd = $pdo->prepare("INSERT INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $updProd = $pdo->prepare("UPDATE products SET product_name=?, category_id=?, unit=?, cost_price=?, sale_price=?, default_min_qty=?, description=?, is_active=1 WHERE product_id=?");
    $insInv  = $pdo->prepare("INSERT IGNORE INTO inventory (product_id, branch_id, quantity, min_quantity) VALUES (?, ?, 0, ?)");

    foreach ($rows as $r) {
        $sku = trim((string)($r['sku'] ?? ''));
        $name = trim((string)($r['product_name'] ?? ''));
        if ($sku === '' || $name === '') continue;

        $catId = null;
        $catName = trim((string)($r['category'] ?? ''));
        if ($catName !== '') {
            $findCat->execute([$catName]);
            $cid = $findCat->fetchColumn();
            if ($cid) {
                $catId = (int)$cid;
            } else {
                $insCat->execute([$catName]);
                $catId = (int)$pdo->lastInsertId();
            }
        }

        $unit = trim((string)($r['unit'] ?? 'Cái')) ?: 'Cái';
        $cost = max(0, (float)($r['cost_price'] ?? 0));
        $sale = max(0, (float)($r['sale_price'] ?? 0));
        $minQty = max(0, (int)($r['min_qty'] ?? 0));
        $desc = trim((string)($r['description'] ?? ''));

        $findSku->execute([$sku]);
        $existingId = $findSku->fetchColumn();
        if ($existingId) {
            $updProd->execute([$name, $catId, $unit, $cost, $sale, $minQty, $desc, (int)$existingId]);
            $updated++;
        } else {
            $insProd->execute([$sku, $name, $catId, $unit, $cost, $sale, $minQty, $desc]);
            $newId = (int)$pdo->lastInsertId();
            foreach ($branches as $bid) {
                $insInv->execute([$newId, (int)$bid, $minQty]);
            }
            $created++;
        }
    }

    $pdo->commit();
    set_flash('success', "Import Excel thành công: thêm mới {$created} sản phẩm, cập nhật {$updated} sản phẩm.");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    set_flash('danger', 'Lỗi khi import dữ liệu: ' . $e->getMessage());
}

header('Location: products.php');
exit;
