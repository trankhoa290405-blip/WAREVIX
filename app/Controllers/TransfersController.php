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

class TransfersController extends Controller
{
    public function index(): void
    {
        $pdo = $this->db();
        $branchId = Auth::activeBranchId();
        $q = Request::str('q');
        $status = Request::str('status');
        $sql = "SELECT t.*, fb.branch_name AS from_branch_name, tb.branch_name AS to_branch_name,
                       fw.warehouse_name AS from_warehouse_name, tw.warehouse_name AS to_warehouse_name,
                       u.full_name AS creator_name,
                       (SELECT COUNT(*) FROM transfer_items ti WHERE ti.transfer_id = t.transfer_id) AS item_count,
                       (SELECT COALESCE(SUM(ti.quantity),0) FROM transfer_items ti WHERE ti.transfer_id = t.transfer_id) AS total_qty
                FROM transfer_orders t
                JOIN branches fb ON fb.branch_id = t.from_branch_id
                JOIN branches tb ON tb.branch_id = t.to_branch_id
                LEFT JOIN warehouses fw ON fw.warehouse_id = t.from_warehouse_id
                LEFT JOIN warehouses tw ON tw.warehouse_id = t.to_warehouse_id
                LEFT JOIN users u ON u.user_id = t.created_by WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND (t.from_branch_id = ? OR t.to_branch_id = ?)"; array_push($params, $branchId, $branchId); }
        if ($q !== '') { $sql .= " AND (t.transfer_code LIKE ? OR t.note LIKE ?)"; array_push($params, "%$q%", "%$q%"); }
        if ($status !== '') { $sql .= " AND t.status = ?"; $params[] = $status; }
        $sql .= " ORDER BY t.transfer_id DESC LIMIT 200";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $transfers = $st->fetchAll();

        $this->view('transfers/index', [
            'pageTitle' => 'Chuyển kho',
            'transfers' => $transfers,
            'q' => $q, 'status' => $status,
            'products' => $pdo->query("SELECT product_id, sku, product_name, unit, image_path FROM products WHERE is_active = 1 ORDER BY product_name")->fetchAll(),
            'warehouses' => (new WarehouseRepository())->all(),
            'branches' => (new WarehouseRepository())->branches(true),
            'stockMap' => (new InventoryRepository())->stockMap(),
            'canCreate' => Auth::hasPermission('transfer.create'),
            'canReceive' => Auth::hasPermission('transfer.receive'),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('transfer.create')) $this->forbid();
        try {
            $fromWhId = Request::int('from_warehouse_id');
            $toWhId = Request::int('to_warehouse_id');
            if ($fromWhId <= 0 || $toWhId <= 0 || $fromWhId === $toWhId) throw new \RuntimeException('Vui lòng chọn kho gửi và kho nhận khác nhau.');
            $wrepo = new WarehouseRepository();
            $fromWh = $wrepo->find($fromWhId);
            $toWh = $wrepo->find($toWhId);
            if (!$fromWh || !$toWh) throw new \RuntimeException('Kho không hợp lệ.');
            if (!Auth::isSuperAdmin() && (int)$fromWh['branch_id'] !== (int)Auth::userBranchId()) throw new \RuntimeException('Bạn chỉ có thể chuyển hàng từ chi nhánh của mình.');
            if (!Auth::isSuperAdmin() && Auth::activeBranchId() !== null && (int)$fromWh['branch_id'] !== (int)Auth::activeBranchId()) throw new \RuntimeException('Kho gửi không thuộc chi nhánh đang chọn.');

            $pids = $_POST['product_id'] ?? [];
            $qtys = $_POST['qty'] ?? [];
            $items = [];
            foreach ($pids as $i => $pid) {
                $pid = (int)$pid;
                $qty = (int)($qtys[$i] ?? 0);
                if ($pid > 0 && $qty > 0) $items[] = ['product_id' => $pid, 'quantity' => $qty];
            }
            if (!$items) throw new \RuntimeException('Phiếu chuyển cần ít nhất 1 sản phẩm với số lượng > 0.');
            $submit = Request::post('submit') === '1';
            $status = $submit ? 'pending' : 'draft';

            $id = Database::transaction(function ($pdo) use ($fromWh, $toWh, $items, $status) {
                $code = generate_order_code($pdo, 'transfer_orders', 'transfer_code', 'DC');
                $st = $pdo->prepare("INSERT INTO transfer_orders (transfer_code, from_branch_id, from_warehouse_id, to_branch_id, to_warehouse_id, transfer_date, status, note, created_by, created_at)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
                $st->execute([$code, (int)$fromWh['branch_id'], (int)$fromWh['warehouse_id'], (int)$toWh['branch_id'], (int)$toWh['warehouse_id'],
                    Request::str('transfer_date') ?: gmdate('Y-m-d'), $status, Request::str('note') ?: null, Auth::id()]);
                $id = (int)$pdo->lastInsertId();
                $ins = $pdo->prepare("INSERT INTO transfer_items (transfer_id, product_id, quantity) VALUES (?, ?, ?)");
                foreach ($items as $it) $ins->execute([$id, $it['product_id'], $it['quantity']]);
                StockService::addTimeline($pdo, 'transfer', $id, $status, 'Tạo phiếu chuyển kho ' . $code);
                return $id;
            });
            audit_log('transfer_create', 'transfer', $id, 'Tạo phiếu chuyển kho');
            $this->redirect('/transfers/' . $id, 'success', 'Đã tạo phiếu chuyển kho.');
        } catch (\Throwable $e) {
            $this->redirect('/transfers', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể tạo phiếu chuyển kho.');
        }
    }

    public function show(string $id): void
    {
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT t.*, fb.branch_name AS from_branch_name, tb.branch_name AS to_branch_name,
                                    fw.warehouse_name AS from_warehouse_name, tw.warehouse_name AS to_warehouse_name,
                                    cu.full_name AS creator_name, du.full_name AS dispatcher_name, ru.full_name AS receiver_name
                             FROM transfer_orders t
                             JOIN branches fb ON fb.branch_id = t.from_branch_id
                             JOIN branches tb ON tb.branch_id = t.to_branch_id
                             LEFT JOIN warehouses fw ON fw.warehouse_id = t.from_warehouse_id
                             LEFT JOIN warehouses tw ON tw.warehouse_id = t.to_warehouse_id
                             LEFT JOIN users cu ON cu.user_id = t.created_by
                             LEFT JOIN users du ON du.user_id = t.dispatched_by
                             LEFT JOIN users ru ON ru.user_id = t.received_by
                             WHERE t.transfer_id = ?");
        $st->execute([(int)$id]);
        $transfer = $st->fetch();
        if (!$transfer) $this->notFound('Không tìm thấy phiếu chuyển kho.');
        $branchId = Auth::activeBranchId();
        if ($branchId !== null && !in_array($branchId, [(int)$transfer['from_branch_id'], (int)$transfer['to_branch_id']], true)) {
            $this->forbid('Bạn không có quyền truy cập phiếu chuyển kho này.');
        }
        $st = $pdo->prepare("SELECT ti.*, p.sku, p.product_name, p.unit, p.image_path,
                                    (SELECT COALESCE(i.quantity,0) FROM inventory i WHERE i.product_id = ti.product_id AND i.branch_id = ?) AS from_stock
                             FROM transfer_items ti JOIN products p ON p.product_id = ti.product_id WHERE ti.transfer_id = ? ORDER BY ti.item_id");
        $st->execute([(int)$transfer['from_branch_id'], (int)$id]);

        $this->view('transfers/show', [
            'pageTitle' => 'Phiếu chuyển ' . $transfer['transfer_code'],
            'transfer' => $transfer,
            'items' => $st->fetchAll(),
            'timeline' => StockService::timeline('transfer', (int)$id),
            'signatures' => StockService::signatures('transfer', (int)$id),
            'attachments' => StockService::attachments('transfer', (int)$id),
            'canCreate' => Auth::hasPermission('transfer.create'),
            'canReceive' => Auth::hasPermission('transfer.receive'),
            'isDestination' => Auth::isSuperAdmin() || (int)$transfer['to_branch_id'] === (int)Auth::userBranchId(),
        ]);
    }

    public function action(string $id): void
    {
        $this->requirePost();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT * FROM transfer_orders WHERE transfer_id = ?");
        $st->execute([(int)$id]);
        $transfer = $st->fetch();
        if (!$transfer) $this->notFound('Không tìm thấy phiếu chuyển kho.');
        $tid = (int)$id;
        $act = Request::str('action');

        try {
            switch ($act) {
                case 'submit':
                    if (!Auth::hasPermission('transfer.create')) $this->forbid();
                    if ($transfer['status'] !== 'draft') throw new \RuntimeException('Chỉ phiếu nháp mới gửi duyệt.');
                    $pdo->prepare("UPDATE transfer_orders SET status = 'pending' WHERE transfer_id = ?")->execute([$tid]);
                    StockService::addTimeline($pdo, 'transfer', $tid, 'pending', 'Gửi duyệt phiếu chuyển kho');
                    $this->redirect('/transfers/' . $id, 'success', 'Đã gửi duyệt phiếu chuyển kho.');
                    // no break
                case 'approve':
                    if (!Auth::hasPermission('transfer.create')) $this->forbid();
                    if ($transfer['status'] !== 'pending') throw new \RuntimeException('Chỉ phiếu chờ duyệt mới có thể duyệt.');
                    $pdo->prepare("UPDATE transfer_orders SET status = 'approved', approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE transfer_id = ?")->execute([Auth::id(), $tid]);
                    StockService::addTimeline($pdo, 'transfer', $tid, 'approved', 'Duyệt phiếu chuyển kho');
                    $this->redirect('/transfers/' . $id, 'success', 'Đã duyệt phiếu chuyển kho.');
                    // no break
                case 'dispatch':
                    if (!Auth::hasPermission('transfer.create')) $this->forbid();
                    if (!in_array($transfer['status'], ['draft', 'pending', 'approved'], true)) throw new \RuntimeException('Không thể xuất chuyển ở trạng thái hiện tại.');
                    if (!Auth::isSuperAdmin() && (int)$transfer['from_branch_id'] !== (int)Auth::userBranchId()) $this->forbid('Chỉ chi nhánh gửi mới được xuất chuyển.');
                    Database::transaction(function ($pdo) use ($transfer, $tid) {
                        $items = $pdo->prepare("SELECT ti.*, p.product_name, p.sku FROM transfer_items ti JOIN products p ON p.product_id = ti.product_id WHERE ti.transfer_id = ? ORDER BY ti.item_id");
                        $items->execute([$tid]);
                        foreach ($items->fetchAll() as $it) {
                            StockService::removeStock($pdo, (int)$it['product_id'], (int)$transfer['from_branch_id'], (int)$it['quantity'], 'transfer_out',
                                'transfer', $tid, $transfer['transfer_code'], 'Chuyển kho theo phiếu ' . $transfer['transfer_code']);
                        }
                        $pdo->prepare("UPDATE transfer_orders SET status = 'in_transit', dispatched_by = ?, dispatched_at = UTC_TIMESTAMP(), approved_by = COALESCE(approved_by, ?), approved_at = COALESCE(approved_at, UTC_TIMESTAMP()) WHERE transfer_id = ?")
                            ->execute([Auth::id(), Auth::id(), $tid]);
                        StockService::saveSignature($pdo, 'transfer', $tid, 'dispatcher', Request::str('signer_name'), Request::str('signature'));
                        StockService::addTimeline($pdo, 'transfer', $tid, 'in_transit', 'Xuất chuyển kho', 'Hàng đang vận chuyển');
                        push_notification('transfer_in_transit', 'Phiếu chuyển ' . $transfer['transfer_code'] . ' đang đến', 'Kiểm đếm và xác nhận nhận hàng.', '/transfers/' . $tid, null);
                    });
                    audit_log('transfer_dispatch', 'transfer', $tid, 'Xuất chuyển kho ' . $transfer['transfer_code']);
                    $this->redirect('/transfers/' . $id, 'success', 'Đã xuất chuyển kho.');
                    // no break
                case 'receive':
                    if (!Auth::hasPermission('transfer.receive')) $this->forbid();
                    if ($transfer['status'] !== 'in_transit') throw new \RuntimeException('Chỉ phiếu đang vận chuyển mới xác nhận nhận.');
                    if (!Auth::isSuperAdmin() && (int)$transfer['to_branch_id'] !== (int)Auth::userBranchId()) $this->forbid('Chỉ chi nhánh nhận mới được xác nhận.');
                    Database::transaction(function ($pdo) use ($transfer, $tid) {
                        $items = $pdo->prepare("SELECT * FROM transfer_items WHERE transfer_id = ? ORDER BY item_id");
                        $items->execute([$tid]);
                        foreach ($items->fetchAll() as $it) {
                            StockService::addStock($pdo, (int)$it['product_id'], (int)$transfer['to_branch_id'], (int)$transfer['to_warehouse_id'], (int)$it['quantity'],
                                'transfer_in', 'transfer', $tid, $transfer['transfer_code'], 'Nhận chuyển kho theo phiếu ' . $transfer['transfer_code']);
                        }
                        $pdo->prepare("UPDATE transfer_orders SET status = 'received', received_by = ?, received_at = UTC_TIMESTAMP(), confirmed_at = UTC_TIMESTAMP() WHERE transfer_id = ?")
                            ->execute([Auth::id(), $tid]);
                        StockService::saveSignature($pdo, 'transfer', $tid, 'receiver', Request::str('signer_name'), Request::str('signature'));
                        StockService::addTimeline($pdo, 'transfer', $tid, 'received', 'Xác nhận nhận hàng', 'Đã cộng tồn kho chi nhánh nhận');
                        push_notification('transfer_received', 'Phiếu chuyển ' . $transfer['transfer_code'] . ' đã nhận', 'Tồn kho đã được cập nhật.', '/transfers/' . $tid, (int)$transfer['created_by']);
                    });
                    audit_log('transfer_receive', 'transfer', $tid, 'Nhận chuyển kho ' . $transfer['transfer_code']);
                    $this->redirect('/transfers/' . $id, 'success', 'Đã xác nhận nhận hàng và cộng tồn kho.');
                    // no break
                case 'cancel':
                    if (!Auth::hasPermission('transfer.create')) $this->forbid();
                    if (!in_array($transfer['status'], ['draft', 'pending', 'approved'], true)) throw new \RuntimeException('Không thể hủy phiếu ở trạng thái hiện tại.');
                    $pdo->prepare("UPDATE transfer_orders SET status = 'cancelled' WHERE transfer_id = ?")->execute([$tid]);
                    StockService::addTimeline($pdo, 'transfer', $tid, 'cancelled', 'Hủy phiếu chuyển kho', Request::str('reason'));
                    audit_log('transfer_cancel', 'transfer', $tid, 'Hủy phiếu ' . $transfer['transfer_code']);
                    $this->redirect('/transfers/' . $id, 'warning', 'Đã hủy phiếu chuyển kho.');
                    // no break
                default:
                    throw new \RuntimeException('Hành động không hợp lệ.');
            }
        } catch (\Throwable $e) {
            $this->redirect('/transfers/' . $id, 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi xử lý phiếu chuyển kho.');
        }
    }
}
