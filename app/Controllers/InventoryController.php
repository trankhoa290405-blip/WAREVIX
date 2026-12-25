<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Repositories\InventoryRepository;
use App\Repositories\WarehouseRepository;
use App\Services\StockService;

class InventoryController extends Controller
{
    public function index(): void
    {
        $repo = new InventoryRepository();
        $wrepo = new WarehouseRepository();
        $branchId = Auth::activeBranchId();
        $tab = Request::str('tab', 'stock');
        $filters = [
            'q' => Request::str('q'),
            'status' => Request::str('status'),
            'warehouse_id' => Request::int('warehouse_id') ?: null,
            'category_id' => Request::int('category_id') ?: null,
            'type' => Request::str('type'),
            'from' => Request::str('from'),
            'to' => Request::str('to'),
            'expiring' => $tab === 'expiring' ? 1 : null,
        ];
        $categoryStmt = $this->db()->query("SELECT category_id, category_name FROM categories ORDER BY category_name");

        $this->view('inventory/index', [
            'pageTitle' => 'Tồn kho',
            'tab' => $tab,
            'rows' => $tab === 'stock' ? $repo->list($filters, $branchId) : [],
            'movements' => $tab === 'movements' ? $repo->movements($filters, $branchId) : [],
            'batches' => in_array($tab, ['batches', 'expiring'], true) ? $repo->batches($filters, $branchId) : [],
            'warehouses' => $wrepo->all($branchId),
            'categories' => $categoryStmt->fetchAll(),
            'products' => $this->db()->query("SELECT product_id, sku, product_name, unit FROM products WHERE is_active = 1 ORDER BY product_name")->fetchAll(),
            'filters' => $filters,
            'canAdjust' => Auth::hasPermission('inventory.adjust'),
            'activeBranchId' => $branchId,
        ]);
    }

    public function adjust(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('inventory.adjust')) $this->forbid();
        $back = '/inventory';
        try {
            $productId = Request::int('product_id');
            $branchId = Auth::isSuperAdmin() ? Request::int('branch_id') : (int)Auth::userBranchId();
            if (!Auth::isSuperAdmin() && Auth::activeBranchId() !== null && Request::int('branch_id') > 0 && Request::int('branch_id') !== (int)Auth::activeBranchId()) {
                throw new \RuntimeException('Không thể điều chỉnh tồn kho của chi nhánh khác.');
            }
            $branchId = $branchId ?: (int)Auth::activeBranchId();
            $newQty = Request::int('new_quantity', -1);
            $reason = Request::str('reason');
            if ($productId <= 0 || $branchId <= 0 || $newQty < 0) throw new \RuntimeException('Vui lòng chọn sản phẩm, chi nhánh và nhập số lượng hợp lệ.');
            if ($reason === '') throw new \RuntimeException('Vui lòng nhập lý do điều chỉnh.');

            Database::transaction(function () use ($productId, $branchId, $newQty, $reason) {
                [$before, $after] = StockService::adjustStock(Database::pdo(), $productId, $branchId, $newQty, 'adjustment', 'adjustment', null, 'ADJ-' . gmdate('YmdHis'), $reason);
                stock_timeline_safe('adjustment', $productId, null, $before . ' → ' . $after, $reason);
            });
            audit_log('inventory_adjust', 'inventory', $productId, "Điều chỉnh tồn SP #{$productId} tại chi nhánh #{$branchId} → {$newQty}: {$reason}");
            $this->redirect($back, 'success', 'Đã điều chỉnh tồn kho.');
        } catch (\Throwable $e) {
            $this->redirect($back, 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể điều chỉnh tồn kho.');
        }
    }
}

if (!function_exists('stock_timeline_safe')) {
    function stock_timeline_safe(string $refType, int $productId, ?int $refId, string $title, string $note): void
    {
        try {
            Database::pdo()->prepare("INSERT INTO transaction_timelines (ref_type, ref_id, status, title, note, created_by, created_at)
                                      VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
                ->execute([$refType, $productId, 'adjustment', $title, $note, Auth::id() ?: null]);
        } catch (\Throwable) {
        }
    }
}
