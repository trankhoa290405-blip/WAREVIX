<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Repositories\WarehouseRepository;
use App\Services\StockService;

class StocktakesController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('stocktake.manage')) $this->forbid();
        $branchId = Auth::activeBranchId();
        $sql = "SELECT s.*, b.branch_name, w.warehouse_name, u.full_name AS creator_name,
                       (SELECT COUNT(*) FROM stocktake_items si WHERE si.stocktake_id = s.stocktake_id) AS item_count,
                       (SELECT COUNT(*) FROM stocktake_items si WHERE si.stocktake_id = s.stocktake_id AND si.counted_qty IS NOT NULL AND si.difference <> 0) AS diff_count
                FROM stocktakes s JOIN branches b ON b.branch_id = s.branch_id
                LEFT JOIN warehouses w ON w.warehouse_id = s.warehouse_id
                LEFT JOIN users u ON u.user_id = s.created_by WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND s.branch_id = ?"; $params[] = $branchId; }
        $sql .= " ORDER BY s.stocktake_id DESC LIMIT 100";
        $st = $this->db()->prepare($sql);
        $st->execute($params);

        $this->view('stocktakes/index', [
            'pageTitle' => 'Kiểm kê kho',
            'stocktakes' => $st->fetchAll(),
            'warehouses' => (new WarehouseRepository())->all($branchId),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('stocktake.manage')) $this->forbid();
        try {
            $warehouseId = Request::int('warehouse_id');
            $st = $this->db()->prepare("SELECT * FROM warehouses WHERE warehouse_id = ? AND is_active = 1");
            $st->execute([$warehouseId]);
            $wh = $st->fetch();
            if (!$wh) throw new \RuntimeException('Vui lòng chọn kho cần kiểm kê.');
            if (!Auth::isSuperAdmin() && (int)$wh['branch_id'] !== (int)Auth::userBranchId()) throw new \RuntimeException('Kho không thuộc chi nhánh của bạn.');

            $id = Database::transaction(function ($pdo) use ($wh) {
                $code = generate_order_code($pdo, 'stocktakes', 'stocktake_code', 'KK');
                $pdo->prepare("INSERT INTO stocktakes (stocktake_code, branch_id, warehouse_id, status, note, created_by, created_at)
                               VALUES (?, ?, ?, 'counting', ?, ?, UTC_TIMESTAMP())")
                    ->execute([$code, (int)$wh['branch_id'], (int)$wh['warehouse_id'], Request::str('note') ?: null, Auth::id()]);
                $id = (int)$pdo->lastInsertId();
                $items = $pdo->prepare("SELECT i.product_id, i.quantity, (SELECT il.location_id FROM inventory_locations il JOIN locations l ON l.location_id = il.location_id
                                        WHERE il.product_id = i.product_id AND l.warehouse_id = ? AND il.quantity > 0 ORDER BY il.quantity DESC LIMIT 1) AS location_id
                                        FROM inventory i WHERE i.branch_id = ?" . ($wh['warehouse_id'] ? " AND (i.warehouse_id = ? OR i.warehouse_id IS NULL)" : ''));
                $items->execute($wh['warehouse_id'] ? [(int)$wh['warehouse_id'], (int)$wh['branch_id'], (int)$wh['warehouse_id']] : [(int)$wh['warehouse_id'], (int)$wh['branch_id']]);
                $ins = $pdo->prepare("INSERT INTO stocktake_items (stocktake_id, product_id, location_id, system_qty, counted_qty, difference) VALUES (?, ?, ?, ?, NULL, 0)");
                foreach ($items->fetchAll() as $row) {
                    $ins->execute([$id, (int)$row['product_id'], $row['location_id'] ?: null, (int)$row['quantity']]);
                }
                StockService::addTimeline($pdo, 'stocktake', $id, 'counting', 'Bắt đầu đợt kiểm kê ' . $code, 'Ghi nhận số liệu hệ thống');
                return $id;
            });
            audit_log('stocktake_create', 'stocktake', $id, 'Tạo đợt kiểm kê');
            $this->redirect('/stocktakes/' . $id, 'success', 'Đã tạo đợt kiểm kê, hãy nhập số đếm thực tế.');
        } catch (\Throwable $e) {
            $this->redirect('/stocktakes', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể tạo đợt kiểm kê.');
        }
    }

    public function show(string $id): void
    {
        if (!Auth::hasPermission('stocktake.manage')) $this->forbid();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT s.*, b.branch_name, w.warehouse_name, u.full_name AS creator_name, a.full_name AS approver_name
                             FROM stocktakes s JOIN branches b ON b.branch_id = s.branch_id
                             LEFT JOIN warehouses w ON w.warehouse_id = s.warehouse_id
                             LEFT JOIN users u ON u.user_id = s.created_by
                             LEFT JOIN users a ON a.user_id = s.approved_by WHERE s.stocktake_id = ?");
        $st->execute([(int)$id]);
        $stocktake = $st->fetch();
        if (!$stocktake) $this->notFound('Không tìm thấy đợt kiểm kê.');
        if (!Auth::isSuperAdmin() && (int)$stocktake['branch_id'] !== (int)Auth::userBranchId()) $this->forbid();
        $st = $pdo->prepare("SELECT si.*, p.sku, p.product_name, p.unit, p.image_path, l.location_code
                             FROM stocktake_items si JOIN products p ON p.product_id = si.product_id
                             LEFT JOIN locations l ON l.location_id = si.location_id
                             WHERE si.stocktake_id = ? ORDER BY p.product_name");
        $st->execute([(int)$id]);

        $this->view('stocktakes/show', [
            'pageTitle' => 'Kiểm kê ' . $stocktake['stocktake_code'],
            'stocktake' => $stocktake,
            'items' => $st->fetchAll(),
            'timeline' => StockService::timeline('stocktake', (int)$id),
            'canApprove' => Auth::hasPermission('inventory.adjust'),
        ]);
    }

    public function action(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('stocktake.manage')) $this->forbid();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT * FROM stocktakes WHERE stocktake_id = ?");
        $st->execute([(int)$id]);
        $stk = $st->fetch();
        if (!$stk) $this->notFound('Không tìm thấy đợt kiểm kê.');
        if (!Auth::isSuperAdmin() && (int)$stk['branch_id'] !== (int)Auth::userBranchId()) $this->forbid();
        $act = Request::str('action');
        $sid = (int)$id;

        try {
            if ($act === 'save_counts') {
                if (!in_array($stk['status'], ['counting'], true)) throw new \RuntimeException('Chỉ đợt đang kiểm kê mới cập nhật số đếm.');
                Database::transaction(function ($pdo) use ($sid) {
                    $st = $pdo->prepare("SELECT * FROM stocktake_items WHERE stocktake_id = ?");
                    $st->execute([$sid]);
                    $upd = $pdo->prepare("UPDATE stocktake_items SET counted_qty = ?, difference = ?, note = ? WHERE item_id = ?");
                    foreach ($st->fetchAll() as $it) {
                        $iid = (int)$it['item_id'];
                        $raw = $_POST['counted'][$iid] ?? '';
                        if ($raw === '' || $raw === null) {
                            $upd->execute([null, 0, trim((string)($_POST['note'][$iid] ?? '')) ?: null, $iid]);
                            continue;
                        }
                        $counted = max(0, (int)$raw);
                        $diff = $counted - (int)$it['system_qty'];
                        $upd->execute([$counted, $diff, trim((string)($_POST['note'][$iid] ?? '')) ?: null, $iid]);
                    }
                    $pdo->prepare("UPDATE stocktakes SET status = 'pending_approval' WHERE stocktake_id = ?")->execute([$sid]);
                    StockService::addTimeline($pdo, 'stocktake', $sid, 'pending_approval', 'Gửi duyệt kết quả kiểm kê');
                });
                $this->redirect('/stocktakes/' . $id, 'success', 'Đã lưu số đếm và gửi duyệt.');
            }
            if ($act === 'approve') {
                if (!Auth::hasPermission('inventory.adjust')) $this->forbid('Cần quyền điều chỉnh tồn kho để duyệt kiểm kê.');
                if ($stk['status'] !== 'pending_approval') throw new \RuntimeException('Đợt kiểm kê chưa sẵn sàng duyệt.');
                Database::transaction(function ($pdo) use ($stk, $sid) {
                    $items = $pdo->prepare("SELECT * FROM stocktake_items WHERE stocktake_id = ? AND counted_qty IS NOT NULL");
                    $items->execute([$sid]);
                    foreach ($items->fetchAll() as $it) {
                        if ((int)$it['difference'] === 0) continue;
                        StockService::adjustStock($pdo, (int)$it['product_id'], (int)$stk['branch_id'], (int)$it['counted_qty'], 'stocktake',
                            'stocktake', $sid, $stk['stocktake_code'], 'Điều chỉnh theo kiểm kê ' . $stk['stocktake_code']);
                    }
                    $pdo->prepare("UPDATE stocktakes SET status = 'approved', approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE stocktake_id = ?")->execute([Auth::id(), $sid]);
                    StockService::addTimeline($pdo, 'stocktake', $sid, 'approved', 'Duyệt kiểm kê & điều chỉnh tồn kho');
                });
                audit_log('stocktake_approve', 'stocktake', $sid, 'Duyệt đợt kiểm kê ' . $stk['stocktake_code']);
                $this->redirect('/stocktakes/' . $id, 'success', 'Đã duyệt kiểm kê và cập nhật tồn kho.');
            }
            if ($act === 'reject') {
                if (!in_array($stk['status'], ['pending_approval'], true)) throw new \RuntimeException('Không thể từ chối.');
                $pdo->prepare("UPDATE stocktakes SET status = 'rejected' WHERE stocktake_id = ?")->execute([$sid]);
                StockService::addTimeline($pdo, 'stocktake', $sid, 'rejected', 'Từ chối kết quả kiểm kê', Request::str('reason'));
                $this->redirect('/stocktakes/' . $id, 'warning', 'Đã từ chối đợt kiểm kê.');
            }
            if ($act === 'cancel') {
                if (!in_array($stk['status'], ['counting', 'pending_approval'], true)) throw new \RuntimeException('Không thể hủy ở trạng thái hiện tại.');
                $pdo->prepare("UPDATE stocktakes SET status = 'cancelled' WHERE stocktake_id = ?")->execute([$sid]);
                StockService::addTimeline($pdo, 'stocktake', $sid, 'cancelled', 'Hủy đợt kiểm kê', Request::str('reason'));
                $this->redirect('/stocktakes/' . $id, 'warning', 'Đã hủy đợt kiểm kê.');
            }
            throw new \RuntimeException('Hành động không hợp lệ.');
        } catch (\Throwable $e) {
            $this->redirect('/stocktakes/' . $id, 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi xử lý kiểm kê.');
        }
    }
}
