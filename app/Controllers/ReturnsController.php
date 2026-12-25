<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Repositories\WarehouseRepository;
use App\Services\StockService;

class ReturnsController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('returns.manage')) $this->forbid();
        $pdo = $this->db();
        $branchId = Auth::activeBranchId();
        $sql = "SELECT r.*, b.branch_name, w.warehouse_name, c.customer_name, oo.order_code AS outbound_code, u.full_name AS creator_name,
                       (SELECT COUNT(*) FROM return_items ri WHERE ri.return_id = r.return_id) AS item_count,
                       (SELECT COALESCE(SUM(ri.quantity),0) FROM return_items ri WHERE ri.return_id = r.return_id) AS total_qty
                FROM return_orders r JOIN branches b ON b.branch_id = r.branch_id
                LEFT JOIN warehouses w ON w.warehouse_id = r.warehouse_id
                LEFT JOIN customers c ON c.customer_id = r.customer_id
                LEFT JOIN outbound_orders oo ON oo.outbound_id = r.outbound_id
                LEFT JOIN users u ON u.user_id = r.created_by WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND r.branch_id = ?"; $params[] = $branchId; }
        $sql .= " ORDER BY r.return_id DESC LIMIT 150";
        $st = $pdo->prepare($sql);
        $st->execute($params);

        $this->view('returns/index', [
            'pageTitle' => 'Trả hàng',
            'returns' => $st->fetchAll(),
            'products' => $pdo->query("SELECT product_id, sku, product_name, unit FROM products WHERE is_active = 1 ORDER BY product_name")->fetchAll(),
            'customers' => $pdo->query("SELECT customer_id, customer_code, customer_name FROM customers WHERE is_active = 1 ORDER BY customer_name")->fetchAll(),
            'warehouses' => (new WarehouseRepository())->all($branchId),
            'outbounds' => $pdo->query("SELECT oo.outbound_id, oo.order_code, oo.branch_id FROM outbound_orders oo WHERE oo.status IN ('completed','delivered','dispatched') ORDER BY oo.outbound_id DESC LIMIT 100")->fetchAll(),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('returns.manage')) $this->forbid();
        try {
            $st = $this->db()->prepare("SELECT * FROM warehouses WHERE warehouse_id = ? AND is_active = 1");
            $st->execute([Request::int('warehouse_id')]);
            $wh = $st->fetch();
            if (!$wh) throw new \RuntimeException('Vui lòng chọn kho nhận hàng trả.');
            if (!Auth::isSuperAdmin() && (int)$wh['branch_id'] !== (int)Auth::userBranchId()) throw new \RuntimeException('Kho không thuộc chi nhánh của bạn.');

            $pids = $_POST['product_id'] ?? [];
            $qtys = $_POST['qty'] ?? [];
            $actions = $_POST['item_action'] ?? [];
            $batches = $_POST['batch_number'] ?? [];
            $expiries = $_POST['expiry_date'] ?? [];
            $items = [];
            foreach ($pids as $i => $pid) {
                $pid = (int)$pid;
                $qty = (int)($qtys[$i] ?? 0);
                if ($pid > 0 && $qty > 0) {
                    $items[] = [
                        'product_id' => $pid, 'quantity' => $qty,
                        'action' => ($actions[$i] ?? 'restock') === 'scrap' ? 'scrap' : 'restock',
                        'batch_number' => trim((string)($batches[$i] ?? '')) ?: null,
                        'expiry_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($expiries[$i] ?? '')) ? $expiries[$i] : null,
                    ];
                }
            }
            if (!$items) throw new \RuntimeException('Cần chọn ít nhất 1 sản phẩm trả lại với số lượng > 0.');
            $submit = Request::post('submit') === '1';
            $status = $submit ? 'pending' : 'draft';
            $id = Database::transaction(function ($pdo) use ($wh, $items, $status) {
                $code = generate_order_code($pdo, 'return_orders', 'return_code', 'TH');
                $pdo->prepare("INSERT INTO return_orders (return_code, branch_id, warehouse_id, customer_id, outbound_id, reason, status, note, created_by, created_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
                    ->execute([$code, (int)$wh['branch_id'], (int)$wh['warehouse_id'], Request::int('customer_id') ?: null,
                        Request::int('outbound_id') ?: null, Request::str('reason') ?: null, $status, Request::str('note') ?: null, Auth::id()]);
                $id = (int)$pdo->lastInsertId();
                $ins = $pdo->prepare("INSERT INTO return_items (return_id, product_id, quantity, action, batch_number, expiry_date) VALUES (?, ?, ?, ?, ?, ?)");
                foreach ($items as $it) {
                    $ins->execute([$id, $it['product_id'], $it['quantity'], $it['action'], $it['batch_number'], $it['expiry_date']]);
                }
                StockService::addTimeline($pdo, 'return', $id, $status, 'Tạo phiếu trả hàng ' . $code);
                return $id;
            });
            audit_log('return_create', 'return', $id, 'Tạo phiếu trả hàng');
            $this->redirect('/returns/' . $id, 'success', 'Đã tạo phiếu trả hàng.');
        } catch (\Throwable $e) {
            $this->redirect('/returns', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể tạo phiếu trả hàng.');
        }
    }

    public function show(string $id): void
    {
        if (!Auth::hasPermission('returns.manage')) $this->forbid();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT r.*, b.branch_name, w.warehouse_name, c.customer_name, oo.order_code AS outbound_code,
                                    cu.full_name AS creator_name, au.full_name AS approver_name
                             FROM return_orders r JOIN branches b ON b.branch_id = r.branch_id
                             LEFT JOIN warehouses w ON w.warehouse_id = r.warehouse_id
                             LEFT JOIN customers c ON c.customer_id = r.customer_id
                             LEFT JOIN outbound_orders oo ON oo.outbound_id = r.outbound_id
                             LEFT JOIN users cu ON cu.user_id = r.created_by
                             LEFT JOIN users au ON au.user_id = r.approved_by WHERE r.return_id = ?");
        $st->execute([(int)$id]);
        $return = $st->fetch();
        if (!$return) $this->notFound('Không tìm thấy phiếu trả hàng.');
        if (!Auth::isSuperAdmin() && (int)$return['branch_id'] !== (int)Auth::userBranchId()) $this->forbid();
        $st = $pdo->prepare("SELECT ri.*, p.sku, p.product_name, p.unit, p.image_path FROM return_items ri JOIN products p ON p.product_id = ri.product_id WHERE ri.return_id = ? ORDER BY ri.item_id");
        $st->execute([(int)$id]);
        $this->view('returns/show', [
            'pageTitle' => 'Phiếu trả ' . $return['return_code'],
            'return' => $return,
            'items' => $st->fetchAll(),
            'timeline' => StockService::timeline('return', (int)$id),
        ]);
    }

    public function action(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('returns.manage')) $this->forbid();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT * FROM return_orders WHERE return_id = ?");
        $st->execute([(int)$id]);
        $return = $st->fetch();
        if (!$return) $this->notFound('Không tìm thấy phiếu trả hàng.');
        if (!Auth::isSuperAdmin() && (int)$return['branch_id'] !== (int)Auth::userBranchId()) $this->forbid();
        $rid = (int)$id;
        $act = Request::str('action');
        try {
            switch ($act) {
                case 'submit':
                    if ($return['status'] !== 'draft') throw new \RuntimeException('Chỉ phiếu nháp mới gửi duyệt.');
                    $pdo->prepare("UPDATE return_orders SET status = 'pending' WHERE return_id = ?")->execute([$rid]);
                    StockService::addTimeline($pdo, 'return', $rid, 'pending', 'Gửi duyệt phiếu trả hàng');
                    $this->redirect('/returns/' . $id, 'success', 'Đã gửi duyệt phiếu trả hàng.');
                    // no break
                case 'approve':
                    if ($return['status'] !== 'pending') throw new \RuntimeException('Chỉ phiếu chờ duyệt mới có thể duyệt.');
                    $pdo->prepare("UPDATE return_orders SET status = 'approved', approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE return_id = ?")->execute([Auth::id(), $rid]);
                    StockService::addTimeline($pdo, 'return', $rid, 'approved', 'Duyệt phiếu trả hàng');
                    $this->redirect('/returns/' . $id, 'success', 'Đã duyệt phiếu trả hàng.');
                    // no break
                case 'receive':
                    if (!in_array($return['status'], ['approved', 'received'], true)) throw new \RuntimeException('Phiếu chưa được duyệt.');
                    $pdo->prepare("UPDATE return_orders SET status = 'received' WHERE return_id = ?")->execute([$rid]);
                    StockService::addTimeline($pdo, 'return', $rid, 'received', 'Đã nhận hàng trả');
                    $this->redirect('/returns/' . $id, 'success', 'Đã ghi nhận nhận hàng trả.');
                    // no break
                case 'complete':
                    if (!in_array($return['status'], ['approved', 'received'], true)) throw new \RuntimeException('Phiếu chưa thể hoàn tất.');
                    Database::transaction(function ($pdo) use ($return, $rid) {
                        $items = $pdo->prepare("SELECT * FROM return_items WHERE return_id = ? ORDER BY item_id");
                        $items->execute([$rid]);
                        foreach ($items->fetchAll() as $it) {
                            if ($it['action'] === 'restock') {
                                StockService::addStock($pdo, (int)$it['product_id'], (int)$return['branch_id'], (int)$return['warehouse_id'], (int)$it['quantity'],
                                    'return', 'return', $rid, $return['return_code'], 'Nhập lại kho theo phiếu trả ' . $return['return_code'],
                                    $it['batch_number'], null, $it['expiry_date']);
                            }
                        }
                        $pdo->prepare("UPDATE return_orders SET status = 'completed', completed_at = UTC_TIMESTAMP() WHERE return_id = ?")->execute([$rid]);
                        StockService::addTimeline($pdo, 'return', $rid, 'completed', 'Hoàn tất phiếu trả hàng', 'Hàng nhập lại kho (restock) đã cộng tồn');
                        push_notification('return_completed', 'Phiếu trả ' . $return['return_code'] . ' đã hoàn tất', 'Tồn kho đã được cập nhật.', '/returns/' . $rid, (int)$return['created_by']);
                    });
                    audit_log('return_complete', 'return', $rid, 'Hoàn tất phiếu trả hàng ' . $return['return_code']);
                    $this->redirect('/returns/' . $id, 'success', 'Đã hoàn tất phiếu trả hàng và cộng lại tồn kho.');
                    // no break
                case 'cancel':
                    if (!in_array($return['status'], ['draft', 'pending', 'approved'], true)) throw new \RuntimeException('Không thể hủy ở trạng thái hiện tại.');
                    $pdo->prepare("UPDATE return_orders SET status = 'cancelled' WHERE return_id = ?")->execute([$rid]);
                    StockService::addTimeline($pdo, 'return', $rid, 'cancelled', 'Hủy phiếu trả hàng', Request::str('reason'));
                    $this->redirect('/returns/' . $id, 'warning', 'Đã hủy phiếu trả hàng.');
                    // no break
                default:
                    throw new \RuntimeException('Hành động không hợp lệ.');
            }
        } catch (\Throwable $e) {
            $this->redirect('/returns/' . $id, 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi xử lý phiếu trả hàng.');
        }
    }
}
