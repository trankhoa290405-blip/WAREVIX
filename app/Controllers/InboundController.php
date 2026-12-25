<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Services\StockService;
use App\Services\UploadService;

class InboundController extends Controller
{
    public function index(): void
    {
        $pdo = $this->db();
        $branchId = Auth::activeBranchId();
        $q = Request::str('q');
        $status = Request::str('status');
        $sql = "SELECT io.*, b.branch_name, w.warehouse_name, s.company_name AS supplier_name, u.full_name AS creator_name,
                       (SELECT COUNT(*) FROM inbound_items ii WHERE ii.inbound_id = io.inbound_id) AS item_count,
                       (SELECT COALESCE(SUM(ii.ordered_qty),0) FROM inbound_items ii WHERE ii.inbound_id = io.inbound_id) AS total_ordered
                FROM inbound_orders io
                JOIN branches b ON b.branch_id = io.branch_id
                LEFT JOIN warehouses w ON w.warehouse_id = io.warehouse_id
                LEFT JOIN suppliers s ON s.supplier_id = io.supplier_id
                LEFT JOIN users u ON u.user_id = io.created_by WHERE 1=1";
        $params = [];
        if ($branchId !== null) { $sql .= " AND io.branch_id = ?"; $params[] = $branchId; }
        if ($q !== '') { $sql .= " AND (io.order_code LIKE ? OR s.company_name LIKE ? OR io.note LIKE ?)"; array_push($params, "%$q%", "%$q%", "%$q%"); }
        if ($status !== '') { $sql .= " AND io.status = ?"; $params[] = $status; }
        $sql .= " ORDER BY io.inbound_id DESC LIMIT 200";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $orders = $st->fetchAll();

        $branchWhere = $branchId !== null ? ' AND branch_id = ' . (int)$branchId : '';
        $this->view('inbound/index', [
            'pageTitle' => 'Nhập kho',
            'orders' => $orders,
            'q' => $q, 'status' => $status,
            'products' => $pdo->query("SELECT product_id, sku, product_name, unit, cost_price, sale_price, image_path, track_batch, track_serial, track_expiry FROM products WHERE is_active = 1 ORDER BY product_name")->fetchAll(),
            'suppliers' => $pdo->query("SELECT supplier_id, supplier_code, company_name FROM suppliers WHERE is_active = 1 ORDER BY company_name")->fetchAll(),
            'warehouses' => (new \App\Repositories\WarehouseRepository())->all($branchId),
            'canCreate' => Auth::hasPermission('inbound.create'),
            'canApprove' => Auth::hasPermission('inbound.approve'),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('inbound.create')) $this->forbid();
        try {
            $warehouseId = Request::int('warehouse_id');
            $wh = $this->findWarehouse($warehouseId);
            if (!$wh) throw new \RuntimeException('Vui lòng chọn kho nhận hàng.');
            if (!Auth::isSuperAdmin() && (int)$wh['branch_id'] !== (int)Auth::userBranchId()) {
                throw new \RuntimeException('Bạn chỉ có thể tạo phiếu nhập cho chi nhánh của mình.');
            }
            $pids = $_POST['product_id'] ?? [];
            $qtys = $_POST['ordered_qty'] ?? [];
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
                    $items[] = ['product_id' => $pid, 'ordered_qty' => $qty, 'unit_price' => $price, 'line_total' => $line];
                }
            }
            if (!$items) throw new \RuntimeException('Phiếu nhập cần ít nhất 1 sản phẩm với số lượng > 0.');
            $submit = Request::post('submit') === '1';
            $status = $submit ? 'pending' : 'draft';
            $orderDate = Request::str('order_date') ?: gmdate('Y-m-d');

            $orderId = Database::transaction(function ($pdo) use ($wh, $orderDate, $status, $total, $items) {
                $code = generate_order_code($pdo, 'inbound_orders', 'order_code', 'PN');
                $st = $pdo->prepare("INSERT INTO inbound_orders (order_code, branch_id, warehouse_id, supplier_id, deliverer_name, deliverer_phone, receiver_name, order_date, status, total_amount, note, created_by, created_at)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
                $st->execute([$code, (int)$wh['branch_id'], (int)$wh['warehouse_id'],
                    Request::int('supplier_id') ?: null, Request::str('deliverer_name') ?: null, Request::str('deliverer_phone') ?: null,
                    Request::str('receiver_name') ?: null, $orderDate, $status, $total, Request::str('note') ?: null, Auth::id()]);
                $orderId = (int)$pdo->lastInsertId();
                $ins = $pdo->prepare("INSERT INTO inbound_items (inbound_id, product_id, quantity, ordered_qty, received_qty, unit_price, line_total) VALUES (?, ?, ?, ?, 0, ?, ?)");
                foreach ($items as $it) {
                    $ins->execute([$orderId, $it['product_id'], $it['ordered_qty'], $it['ordered_qty'], $it['unit_price'], $it['line_total']]);
                }
                StockService::addTimeline($pdo, 'inbound', $orderId, $status, 'Tạo phiếu nhập ' . $code, 'Tổng ' . count($items) . ' dòng sản phẩm');
                return $orderId;
            });
            audit_log('inbound_create', 'inbound', $orderId, 'Tạo phiếu nhập kho');
            $this->redirect('/inbound/' . $orderId, 'success', 'Đã tạo phiếu nhập kho.');
        } catch (\Throwable $e) {
            $this->redirect('/inbound', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể tạo phiếu nhập.');
        }
    }

    public function show(string $id): void
    {
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT io.*, b.branch_name, w.warehouse_name, s.company_name AS supplier_name,
                                    cu.full_name AS creator_name, au.full_name AS approver_name, ru.full_name AS receiver_user_name
                             FROM inbound_orders io JOIN branches b ON b.branch_id = io.branch_id
                             LEFT JOIN warehouses w ON w.warehouse_id = io.warehouse_id
                             LEFT JOIN suppliers s ON s.supplier_id = io.supplier_id
                             LEFT JOIN users cu ON cu.user_id = io.created_by
                             LEFT JOIN users au ON au.user_id = io.approved_by
                             LEFT JOIN users ru ON ru.user_id = io.receiver_user_id
                             WHERE io.inbound_id = ?");
        $st->execute([(int)$id]);
        $order = $st->fetch();
        if (!$order) $this->notFound('Không tìm thấy phiếu nhập.');
        $this->assertBranchAccess((int)$order['branch_id']);

        $st = $pdo->prepare("SELECT ii.*, p.sku, p.product_name, p.unit, p.image_path, p.track_batch, p.track_serial, p.track_expiry
                             FROM inbound_items ii JOIN products p ON p.product_id = ii.product_id WHERE ii.inbound_id = ? ORDER BY ii.item_id");
        $st->execute([(int)$id]);
        $items = $st->fetchAll();

        $this->view('inbound/show', [
            'pageTitle' => 'Phiếu nhập ' . $order['order_code'],
            'order' => $order,
            'items' => $items,
            'timeline' => StockService::timeline('inbound', (int)$id),
            'signatures' => StockService::signatures('inbound', (int)$id),
            'attachments' => StockService::attachments('inbound', (int)$id),
            'canApprove' => Auth::hasPermission('inbound.approve'),
            'canCreate' => Auth::hasPermission('inbound.create'),
        ]);
    }

    public function action(string $id): void
    {
        $this->requirePost();
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT * FROM inbound_orders WHERE inbound_id = ?");
        $st->execute([(int)$id]);
        $order = $st->fetch();
        if (!$order) $this->notFound('Không tìm thấy phiếu nhập.');
        $this->assertBranchAccess((int)$order['branch_id']);
        $act = Request::str('action');

        try {
            switch ($act) {
                case 'submit':
                    if (!Auth::hasPermission('inbound.create')) $this->forbid();
                    if ($order['status'] !== 'draft') throw new \RuntimeException('Chỉ phiếu nháp mới có thể gửi duyệt.');
                    $pdo->prepare("UPDATE inbound_orders SET status = 'pending' WHERE inbound_id = ?")->execute([(int)$id]);
                    StockService::addTimeline($pdo, 'inbound', (int)$id, 'pending', 'Gửi duyệt phiếu nhập');
                    audit_log('inbound_submit', 'inbound', (int)$id, 'Gửi duyệt phiếu ' . $order['order_code']);
                    $this->redirect('/inbound/' . $id, 'success', 'Đã gửi duyệt phiếu nhập.');
                    // no break

                case 'approve':
                    if (!Auth::hasPermission('inbound.approve')) $this->forbid();
                    if ($order['status'] !== 'pending') throw new \RuntimeException('Chỉ phiếu chờ duyệt mới có thể duyệt.');
                    $pdo->prepare("UPDATE inbound_orders SET status = 'approved', approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE inbound_id = ?")->execute([Auth::id(), (int)$id]);
                    StockService::addTimeline($pdo, 'inbound', (int)$id, 'approved', 'Duyệt phiếu nhập', 'Người duyệt: ' . (Auth::user()['full_name'] ?? ''));
                    push_notification('inbound_approved', 'Phiếu nhập ' . $order['order_code'] . ' đã được duyệt', 'Sẵn sàng nhận hàng.', '/inbound/' . $id, (int)$order['created_by']);
                    audit_log('inbound_approve', 'inbound', (int)$id, 'Duyệt phiếu ' . $order['order_code']);
                    $this->redirect('/inbound/' . $id, 'success', 'Đã duyệt phiếu nhập.');
                    // no break

                case 'reject':
                    if (!Auth::hasPermission('inbound.approve')) $this->forbid();
                    if (!in_array($order['status'], ['pending', 'approved'], true)) throw new \RuntimeException('Không thể từ chối ở trạng thái hiện tại.');
                    $reason = Request::str('reject_reason');
                    $pdo->prepare("UPDATE inbound_orders SET status = 'rejected' WHERE inbound_id = ?")->execute([(int)$id]);
                    StockService::addTimeline($pdo, 'inbound', (int)$id, 'rejected', 'Từ chối phiếu nhập', $reason);
                    audit_log('inbound_reject', 'inbound', (int)$id, 'Từ chối phiếu ' . $order['order_code'] . ': ' . $reason);
                    $this->redirect('/inbound/' . $id, 'warning', 'Đã từ chối phiếu nhập.');
                    // no break

                case 'start_receive':
                    if (!Auth::hasPermission('inbound.approve')) $this->forbid();
                    if (!in_array($order['status'], ['approved'], true)) throw new \RuntimeException('Chỉ phiếu đã duyệt mới bắt đầu nhận hàng.');
                    $pdo->prepare("UPDATE inbound_orders SET status = 'receiving', receiving_started_at = UTC_TIMESTAMP(),
                                   receiver_name = COALESCE(NULLIF(?, ''), receiver_name), receiver_user_id = ? WHERE inbound_id = ?")
                        ->execute([Request::str('receiver_name'), Auth::id(), (int)$id]);
                    StockService::addTimeline($pdo, 'inbound', (int)$id, 'receiving', 'Bắt đầu nhận hàng');
                    $this->redirect('/inbound/' . $id, 'success', 'Đã bắt đầu nhận hàng.');
                    // no break

                case 'complete':
                    if (!Auth::hasPermission('inbound.approve')) $this->forbid();
                    if (!in_array($order['status'], ['approved', 'receiving'], true)) throw new \RuntimeException('Không thể hoàn tất ở trạng thái hiện tại.');
                    $this->completeReceive($order);
                    $this->redirect('/inbound/' . $id, 'success', 'Đã xác nhận nhập kho và cập nhật tồn kho.');
                    // no break

                case 'cancel':
                    if (!in_array($order['status'], ['draft', 'pending', 'approved', 'rejected'], true)) throw new \RuntimeException('Không thể hủy phiếu ở trạng thái hiện tại.');
                    $pdo->prepare("UPDATE inbound_orders SET status = 'cancelled' WHERE inbound_id = ?")->execute([(int)$id]);
                    StockService::addTimeline($pdo, 'inbound', (int)$id, 'cancelled', 'Hủy phiếu nhập', Request::str('reason'));
                    audit_log('inbound_cancel', 'inbound', (int)$id, 'Hủy phiếu ' . $order['order_code']);
                    $this->redirect('/inbound/' . $id, 'warning', 'Đã hủy phiếu nhập.');
                    // no break

                default:
                    throw new \RuntimeException('Hành động không hợp lệ.');
            }
        } catch (\Throwable $e) {
            $this->redirect('/inbound/' . $id, 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi xử lý phiếu nhập.');
        }
    }

    protected function completeReceive(array $order): void
    {
        $pdo = $this->db();
        $orderId = (int)$order['inbound_id'];
        Database::transaction(function ($pdo) use ($order, $orderId) {
            $st = $pdo->prepare("SELECT * FROM inbound_items WHERE inbound_id = ? ORDER BY item_id");
            $st->execute([$orderId]);
            $items = $st->fetchAll();
            foreach ($items as $it) {
                $iid = (int)$it['item_id'];
                $received = max(0, (int)($_POST['received'][$iid] ?? $it['ordered_qty']));
                $missing = max(0, (int)($_POST['missing'][$iid] ?? 0));
                $damaged = max(0, (int)($_POST['damaged'][$iid] ?? 0));
                if ($damaged > $received) throw new \RuntimeException("Số lượng hư hỏng không được lớn hơn số lượng nhận (dòng #{$iid}).");
                if ($received + $missing > (int)$it['ordered_qty']) {
                    throw new \RuntimeException("Tổng nhận + thiếu không được vượt số lượng đặt (dòng #{$iid}).");
                }
                $good = $received - $damaged;
                $batch = trim((string)($_POST['batch'][$iid] ?? ''));
                $mfg = trim((string)($_POST['mfg'][$iid] ?? ''));
                $exp = trim((string)($_POST['exp'][$iid] ?? ''));
                $serialsRaw = (string)($_POST['serials'][$iid] ?? '');
                $serials = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $serialsRaw))));

                $pdo->prepare("UPDATE inbound_items SET quantity = ?, received_qty = ?, missing_qty = ?, damaged_qty = ?, batch_number = ?, manufacture_date = ?, expiry_date = ? WHERE item_id = ?")
                    ->execute([$received, $received, $missing, $damaged, $batch ?: null, $mfg ?: null, $exp ?: null, $iid]);

                if ($good > 0) {
                    StockService::addStock(
                        $pdo, (int)$it['product_id'], (int)$order['branch_id'], (int)$order['warehouse_id'], $good,
                        'inbound', 'inbound', $orderId, $order['order_code'], 'Nhập kho theo phiếu ' . $order['order_code'],
                        $batch ?: null, $mfg ?: null, $exp ?: null, null, $serials
                    );
                }
            }
            $receiverName = Request::str('receiver_name') ?: (string)($order['receiver_name'] ?? '');
            $pdo->prepare("UPDATE inbound_orders SET status = 'completed', receiver_name = COALESCE(NULLIF(?, ''), receiver_name), receiver_user_id = ?,
                           received_at = UTC_TIMESTAMP(), confirmed_at = UTC_TIMESTAMP(), approved_by = COALESCE(approved_by, ?), approved_at = COALESCE(approved_at, UTC_TIMESTAMP())
                           WHERE inbound_id = ?")->execute([$receiverName, Auth::id(), Auth::id(), $orderId]);
            StockService::saveSignature($pdo, 'inbound', $orderId, 'receiver', $receiverName, Request::str('signature_receiver'));
            StockService::saveSignature($pdo, 'inbound', $orderId, 'deliverer', Request::str('deliverer_name'), Request::str('signature_deliverer'));
            $this->saveAttachments('inbound', $orderId, $order['order_code']);
            StockService::addTimeline($pdo, 'inbound', $orderId, 'completed', 'Hoàn tất nhập kho', 'Người nhận: ' . $receiverName);
            push_notification('inbound_completed', 'Phiếu nhập ' . $order['order_code'] . ' đã hoàn tất', 'Tồn kho đã được cập nhật.', '/inbound/' . $orderId, (int)$order['created_by']);
        });
        audit_log('inbound_complete', 'inbound', $orderId, 'Hoàn tất phiếu nhập ' . $order['order_code']);
    }

    protected function saveAttachments(string $refType, int $refId, string $code): void
    {
        if (empty($_FILES['attachments']) || !is_array($_FILES['attachments']['name'])) return;
        foreach ($_FILES['attachments']['name'] as $i => $name) {
            if (($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $file = [
                'name' => $_FILES['attachments']['name'][$i], 'type' => $_FILES['attachments']['type'][$i],
                'tmp_name' => $_FILES['attachments']['tmp_name'][$i], 'error' => $_FILES['attachments']['error'][$i],
                'size' => $_FILES['attachments']['size'][$i],
            ];
            $uploader = new UploadService();
            $doc = $uploader->document($file, 'documents');
            $st = $this->db()->prepare("INSERT INTO document_attachments (ref_type, ref_id, category, file_path, file_name, file_type, file_size, uploaded_by, created_at)
                                        VALUES (?, ?, 'document', ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
            $st->execute([$refType, $refId, $doc['path'], $doc['name'], $doc['type'], $doc['size'], Auth::id()]);
        }
    }

    protected function findWarehouse(int $id): ?array
    {
        $st = $this->db()->prepare("SELECT * FROM warehouses WHERE warehouse_id = ? AND is_active = 1");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    protected function assertBranchAccess(int $branchId): void
    {
        if (!Auth::isSuperAdmin() && $branchId !== (int)Auth::userBranchId()) {
            $this->forbid('Bạn không có quyền truy cập phiếu của chi nhánh khác.');
        }
    }
}
