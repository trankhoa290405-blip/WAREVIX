<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Services\StockService;
use App\Services\UploadService;

class OutboundController extends Controller
{
    public function index(): void
    {
        $pdo = $this->db();
        $branchId = Auth::activeBranchId();
        $q = Request::str('q');
        $status = Request::str('status');
        $sql = "SELECT oo.*, b.branch_name, w.warehouse_name, c.customer_name, u.full_name AS creator_name,
                       (SELECT COUNT(*) FROM outbound_items oi WHERE oi.outbound_id = oo.outbound_id) AS item_count,
                       (SELECT COALESCE(SUM(oi.requested_qty),0) FROM outbound_items oi WHERE oi.outbound_id = oo.outbound_id) AS total_qty
                FROM outbound_orders oo
                JOIN branches b ON b.branch_id = oo.branch_id
                LEFT JOIN warehouses w ON w.warehouse_id = oo.warehouse_id
                LEFT JOIN customers c ON c.customer_id = oo.customer_id
                LEFT JOIN users u ON u.user_id = oo.created_by WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND oo.branch_id = ?"; $params[] = $branchId; }
        if ($q !== '') { $sql .= " AND (oo.order_code LIKE ? OR c.customer_name LIKE ? OR oo.note LIKE ?)"; array_push($params, "%$q%", "%$q%", "%$q%"); }
        if ($status !== '') { $sql .= " AND oo.status = ?"; $params[] = $status; }
        $sql .= " ORDER BY oo.outbound_id DESC LIMIT 200";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $orders = $st->fetchAll();

        $this->view('outbound/index', [
            'pageTitle' => 'Xuất kho',
            'orders' => $orders,
            'q' => $q, 'status' => $status,
            'products' => $pdo->query("SELECT product_id, sku, product_name, unit, sale_price, image_path FROM products WHERE is_active = 1 ORDER BY product_name")->fetchAll(),
            'customers' => $pdo->query("SELECT customer_id, customer_code, customer_name FROM customers WHERE is_active = 1 ORDER BY customer_name")->fetchAll(),
            'warehouses' => (new \App\Repositories\WarehouseRepository())->all($branchId),
            'stockMap' => (new \App\Repositories\InventoryRepository())->stockMap($branchId),
            'canCreate' => Auth::hasPermission('outbound.create'),
            'canApprove' => Auth::hasPermission('outbound.create'),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('outbound.create')) $this->forbid();
        try {
            $warehouseId = Request::int('warehouse_id');
            $wh = $this->findWarehouse($warehouseId);
            if (!$wh) throw new \RuntimeException('Vui lòng chọn kho xuất hàng.');
            if (!Auth::isSuperAdmin() && (int)$wh['branch_id'] !== (int)Auth::userBranchId()) {
                throw new \RuntimeException('Bạn chỉ có thể tạo phiếu xuất cho chi nhánh của mình.');
            }
            $pids = $_POST['product_id'] ?? [];
            $qtys = $_POST['qty'] ?? [];
            $prices = $_POST['unit_price'] ?? [];
            $items = [];
            $total = 0.0;
            foreach ($pids as $i => $pid) {
                $pid = (int)$pid;
                $qty = (int)($qtys[$i] ?? 0);
                $price = max(0, (float)($prices[$i] ?? 0));
                if ($pid > 0 && $qty > 0) {
                    $line = $qty * $price;
                    $total += $line;
                    $items[] = ['product_id' => $pid, 'requested_qty' => $qty, 'unit_price' => $price, 'line_total' => $line];
                }
            }
            if (!$items) throw new \RuntimeException('Phiếu xuất cần ít nhất 1 sản phẩm với số lượng > 0.');
            $mode = Request::str('mode', 'workflow');
            $submit = Request::post('submit') === '1';
            $status = $mode === 'direct' ? 'completed' : ($submit ? 'pending' : 'draft');
            $orderDate = Request::str('order_date') ?: gmdate('Y-m-d');
            $branchId = (int)$wh['branch_id'];

            $orderId = Database::transaction(function ($pdo) use ($wh, $branchId, $orderDate, $status, $total, $items, $mode) {
                $code = generate_order_code($pdo, 'outbound_orders', 'order_code', 'PX');
                $st = $pdo->prepare("INSERT INTO outbound_orders (order_code, branch_id, warehouse_id, customer_id, sales_order_ref, order_date, status, total_amount, note, created_by, completed_by, completed_at, created_at)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
                $st->execute([$code, $branchId, (int)$wh['warehouse_id'], Request::int('customer_id') ?: null, Request::str('sales_order_ref') ?: null,
                    $orderDate, $status, $total, Request::str('note') ?: null, Auth::id(),
                    $mode === 'direct' ? Auth::id() : null, $mode === 'direct' ? now_utc() : null]);
                $orderId = (int)$pdo->lastInsertId();
                $ins = $pdo->prepare("INSERT INTO outbound_items (outbound_id, product_id, quantity, requested_qty, picked_qty, dispatched_qty, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($items as $it) {
                    $picked = $mode === 'direct' ? $it['requested_qty'] : 0;
                    $ins->execute([$orderId, $it['product_id'], $it['requested_qty'], $it['requested_qty'], $picked, $picked, $it['unit_price'], $it['line_total']]);
                }
                if ($mode === 'direct') {
                    foreach ($items as $it) {
                        StockService::removeStock($pdo, $it['product_id'], (int)$wh['branch_id'], $it['requested_qty'], 'outbound',
                            'outbound', $orderId, $code, 'Xuất kho theo phiếu ' . $code);
                    }
                }
                StockService::addTimeline($pdo, 'outbound', $orderId, $status, 'Tạo phiếu xuất ' . $code,
                    $mode === 'direct' ? 'Xuất trực tiếp, đã trừ tồn kho' : 'Tổng ' . count($items) . ' dòng sản phẩm');
                return $orderId;
            });
            audit_log('outbound_create', 'outbound', $orderId, 'Tạo phiếu xuất kho');
            $this->redirect('/outbound/' . $orderId, 'success', 'Đã tạo phiếu xuất kho.');
        } catch (\Throwable $e) {
            $this->redirect('/outbound', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể tạo phiếu xuất.');
        }
    }

    public function show(string $id): void
    {
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT oo.*, b.branch_name, w.warehouse_name, c.customer_name,
                                    cu.full_name AS creator_name, au.full_name AS approver_name, pu.full_name AS picker_name, du.full_name AS dispatcher_name
                             FROM outbound_orders oo JOIN branches b ON b.branch_id = oo.branch_id
                             LEFT JOIN warehouses w ON w.warehouse_id = oo.warehouse_id
                             LEFT JOIN customers c ON c.customer_id = oo.customer_id
                             LEFT JOIN users cu ON cu.user_id = oo.created_by
                             LEFT JOIN users au ON au.user_id = oo.approved_by
                             LEFT JOIN users pu ON pu.user_id = oo.picked_by
                             LEFT JOIN users du ON du.user_id = oo.dispatched_by
                             WHERE oo.outbound_id = ?");
        $st->execute([(int)$id]);
        $order = $st->fetch();
        if (!$order) $this->notFound('Không tìm thấy phiếu xuất.');
        if (!Auth::isSuperAdmin() && (int)$order['branch_id'] !== (int)Auth::userBranchId()) $this->forbid();

        $st = $pdo->prepare("SELECT oi.*, p.sku, p.product_name, p.unit, p.image_path, p.track_serial,
                                    (SELECT COALESCE(i.quantity, 0) - COALESCE(i.reserved_quantity, 0) FROM inventory i WHERE i.product_id = oi.product_id AND i.branch_id = ?) AS available_qty
                             FROM outbound_items oi JOIN products p ON p.product_id = oi.product_id WHERE oi.outbound_id = ? ORDER BY oi.item_id");
        $st->execute([(int)$order['branch_id'], (int)$id]);
        $items = $st->fetchAll();

        $this->view('outbound/show', [
            'pageTitle' => 'Phiếu xuất ' . $order['order_code'],
            'order' => $order,
            'items' => $items,
            'timeline' => StockService::timeline('outbound', (int)$id),
            'signatures' => StockService::signatures('outbound', (int)$id),
            'attachments' => StockService::attachments('outbound', (int)$id),
            'canProcess' => Auth::hasPermission('outbound.create'),
        ]);
    }

    public function action(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('outbound.create')) $this->forbid();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT * FROM outbound_orders WHERE outbound_id = ?");
        $st->execute([(int)$id]);
        $order = $st->fetch();
        if (!$order) $this->notFound('Không tìm thấy phiếu xuất.');
        if (!Auth::isSuperAdmin() && (int)$order['branch_id'] !== (int)Auth::userBranchId()) $this->forbid();
        $act = Request::str('action');
        $orderId = (int)$id;

        try {
            switch ($act) {
                case 'submit':
                    if ($order['status'] !== 'draft') throw new \RuntimeException('Chỉ phiếu nháp mới gửi duyệt.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'pending' WHERE outbound_id = ?")->execute([$orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'pending', 'Gửi duyệt phiếu xuất');
                    $this->redirect('/outbound/' . $id, 'success', 'Đã gửi duyệt phiếu xuất.');
                    // no break
                case 'approve':
                    if ($order['status'] !== 'pending') throw new \RuntimeException('Chỉ phiếu chờ duyệt mới có thể duyệt.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'approved', approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE outbound_id = ?")->execute([Auth::id(), $orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'approved', 'Duyệt phiếu xuất');
                    audit_log('outbound_approve', 'outbound', $orderId, 'Duyệt phiếu ' . $order['order_code']);
                    $this->redirect('/outbound/' . $id, 'success', 'Đã duyệt phiếu xuất.');
                    // no break
                case 'reject':
                    if (!in_array($order['status'], ['pending', 'approved'], true)) throw new \RuntimeException('Không thể từ chối ở trạng thái hiện tại.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'rejected' WHERE outbound_id = ?")->execute([$orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'rejected', 'Từ chối phiếu xuất', Request::str('reason'));
                    $this->redirect('/outbound/' . $id, 'warning', 'Đã từ chối phiếu xuất.');
                    // no break
                case 'start_picking':
                    if ($order['status'] !== 'approved') throw new \RuntimeException('Chỉ phiếu đã duyệt mới bắt đầu soạn hàng.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'picking', picked_by = ?, picking_started_at = UTC_TIMESTAMP() WHERE outbound_id = ?")->execute([Auth::id(), $orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'picking', 'Bắt đầu soạn hàng');
                    $this->redirect('/outbound/' . $id, 'success', 'Đã bắt đầu soạn hàng.');
                    // no break
                case 'mark_picked':
                    if ($order['status'] !== 'picking') throw new \RuntimeException('Chỉ phiếu đang soạn mới xác nhận soạn xong.');
                    Database::transaction(function ($pdo) use ($orderId) {
                        $items = $pdo->prepare("SELECT * FROM outbound_items WHERE outbound_id = ?");
                        $items->execute([$orderId]);
                        foreach ($items->fetchAll() as $it) {
                            $iid = (int)$it['item_id'];
                            $picked = max(0, (int)($_POST['picked'][$iid] ?? $it['requested_qty']));
                            if ($picked > (int)$it['requested_qty']) throw new \RuntimeException('Số lượng soạn không được vượt số lượng yêu cầu.');
                            $pdo->prepare("UPDATE outbound_items SET picked_qty = ? WHERE item_id = ?")->execute([$picked, $iid]);
                        }
                        $pdo->prepare("UPDATE outbound_orders SET status = 'ready_to_dispatch', picked_at = UTC_TIMESTAMP(), picked_by = ? WHERE outbound_id = ?")->execute([Auth::id(), $orderId]);
                        StockService::addTimeline($pdo, 'outbound', $orderId, 'ready_to_dispatch', 'Soạn hàng xong', 'Chờ bàn giao / xuất kho');
                    });
                    $this->redirect('/outbound/' . $id, 'success', 'Đã xác nhận soạn hàng.');
                    // no break
                case 'dispatch':
                    if ($order['status'] !== 'ready_to_dispatch') throw new \RuntimeException('Chỉ phiếu chờ bàn giao mới có thể xuất kho.');
                    Database::transaction(function ($pdo) use ($order, $orderId) {
                        $items = $pdo->prepare("SELECT * FROM outbound_items WHERE outbound_id = ? ORDER BY item_id");
                        $items->execute([$orderId]);
                        foreach ($items->fetchAll() as $it) {
                            $qty = (int)$it['picked_qty'];
                            $iid = (int)$it['item_id'];
                            $serialsRaw = (string)($_POST['serials'][$iid] ?? '');
                            $serials = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $serialsRaw))));
                            if ($qty > 0) {
                                StockService::removeStock($pdo, (int)$it['product_id'], (int)$order['branch_id'], $qty, 'outbound',
                                    'outbound', $orderId, $order['order_code'], 'Xuất kho theo phiếu ' . $order['order_code'], null, $serials);
                            }
                            $pdo->prepare("UPDATE outbound_items SET dispatched_qty = ?, quantity = ? WHERE item_id = ?")->execute([$qty, $qty, $iid]);
                        }
                        $pdo->prepare("UPDATE outbound_orders SET status = 'dispatched', dispatched_by = ?, dispatched_at = UTC_TIMESTAMP() WHERE outbound_id = ?")->execute([Auth::id(), $orderId]);
                        StockService::addTimeline($pdo, 'outbound', $orderId, 'dispatched', 'Xuất kho', 'Đã trừ tồn kho theo số lượng soạn');
                    });
                    audit_log('outbound_dispatch', 'outbound', $orderId, 'Xuất kho phiếu ' . $order['order_code']);
                    $this->redirect('/outbound/' . $id, 'success', 'Đã xuất kho và trừ tồn.');
                    // no break
                case 'deliver':
                    if (!in_array($order['status'], ['dispatched', 'completed'], true)) throw new \RuntimeException('Chỉ phiếu đã xuất kho mới giao hàng.');
                    if ($order['status'] === 'completed') throw new \RuntimeException('Phiếu đã hoàn tất.');
                    Database::transaction(function ($pdo) use ($orderId) {
                        $pdo->prepare("UPDATE outbound_orders SET status = 'delivered', delivered_at = UTC_TIMESTAMP(), recipient_name = ?, recipient_phone = ? WHERE outbound_id = ?")
                            ->execute([Request::str('recipient_name') ?: null, Request::str('recipient_phone') ?: null, $orderId]);
                        StockService::saveSignature($pdo, 'outbound', $orderId, 'recipient', Request::str('recipient_name'), Request::str('signature_recipient'));
                        $this->saveAttachments('outbound', $orderId);
                        StockService::addTimeline($pdo, 'outbound', $orderId, 'delivered', 'Đã giao hàng', 'Người nhận: ' . Request::str('recipient_name'));
                    });
                    $this->redirect('/outbound/' . $id, 'success', 'Đã ghi nhận giao hàng.');
                    // no break
                case 'confirm':
                    if ($order['status'] !== 'delivered') throw new \RuntimeException('Chỉ phiếu đã giao mới xác nhận hoàn tất.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'completed', confirmed_at = UTC_TIMESTAMP(), completed_by = ?, completed_at = UTC_TIMESTAMP() WHERE outbound_id = ?")
                        ->execute([Auth::id(), $orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'completed', 'Hoàn tất đơn xuất kho');
                    audit_log('outbound_complete', 'outbound', $orderId, 'Hoàn tất phiếu ' . $order['order_code']);
                    $this->redirect('/outbound/' . $id, 'success', 'Phiếu xuất đã hoàn tất.');
                    // no break
                case 'delivery_failed':
                    if ($order['status'] !== 'dispatched') throw new \RuntimeException('Chỉ phiếu đã xuất kho mới báo giao thất bại.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'delivery_failed' WHERE outbound_id = ?")->execute([$orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'delivery_failed', 'Giao hàng thất bại', Request::str('reason'));
                    $this->redirect('/outbound/' . $id, 'warning', 'Đã ghi nhận giao thất bại.');
                    // no break
                case 'cancel':
                    if (!in_array($order['status'], ['draft', 'pending', 'approved', 'picking'], true)) throw new \RuntimeException('Không thể hủy phiếu ở trạng thái hiện tại.');
                    $pdo->prepare("UPDATE outbound_orders SET status = 'cancelled' WHERE outbound_id = ?")->execute([$orderId]);
                    StockService::addTimeline($pdo, 'outbound', $orderId, 'cancelled', 'Hủy phiếu xuất', Request::str('reason'));
                    audit_log('outbound_cancel', 'outbound', $orderId, 'Hủy phiếu ' . $order['order_code']);
                    $this->redirect('/outbound/' . $id, 'warning', 'Đã hủy phiếu xuất.');
                    // no break
                default:
                    throw new \RuntimeException('Hành động không hợp lệ.');
            }
        } catch (\Throwable $e) {
            $this->redirect('/outbound/' . $id, 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi xử lý phiếu xuất.');
        }
    }

    protected function saveAttachments(string $refType, int $refId): void
    {
        if (empty($_FILES['attachments']) || !is_array($_FILES['attachments']['name'])) return;
        $uploader = new UploadService();
        foreach ($_FILES['attachments']['name'] as $i => $name) {
            if (($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $file = [
                'name' => $_FILES['attachments']['name'][$i], 'type' => $_FILES['attachments']['type'][$i],
                'tmp_name' => $_FILES['attachments']['tmp_name'][$i], 'error' => $_FILES['attachments']['error'][$i],
                'size' => $_FILES['attachments']['size'][$i],
            ];
            $doc = $uploader->document($file, 'documents');
            $this->db()->prepare("INSERT INTO document_attachments (ref_type, ref_id, category, file_path, file_name, file_type, file_size, uploaded_by, created_at)
                                  VALUES (?, ?, 'document', ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
                ->execute([$refType, $refId, $doc['path'], $doc['name'], $doc['type'], $doc['size'], Auth::id()]);
        }
    }

    protected function findWarehouse(int $id): ?array
    {
        $st = $this->db()->prepare("SELECT * FROM warehouses WHERE warehouse_id = ? AND is_active = 1");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }
}
