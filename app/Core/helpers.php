<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Session;

if (!function_exists('h')) {
    function h(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return '/assets/' . ltrim($path, '/');
    }
}
if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        return '/' . ltrim($path, '/');
    }
}
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}
if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}
if (!function_exists('verify_csrf')) {
    function verify_csrf(): void
    {
        Csrf::enforce();
    }
}
if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }
}
if (!function_exists('get_flash')) {
    function get_flash(): ?array
    {
        if (empty($_SESSION['flash'])) return null;
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
}
if (!function_exists('permission_labels')) {
    function permission_labels(): array
    {
        return $GLOBALS['config']['permissions']['labels'] ?? [];
    }
}
if (!function_exists('all_permissions')) {
    function all_permissions(): array
    {
        return permission_labels();
    }
}
if (!function_exists('role_label')) {
    function role_label(string $role): string
    {
        return match ($role) {
            'super_admin' => 'Super Admin',
            'branch_admin' => 'Branch Admin',
            default => 'Staff',
        };
    }
}
if (!function_exists('format_vnd')) {
    function format_vnd(float|int|string|null $amount): string
    {
        return number_format((float)$amount, 0, ',', '.') . ' ₫';
    }
}
if (!function_exists('format_number')) {
    function format_number(float|int|string|null $num): string
    {
        return number_format((float)$num, 0, ',', '.');
    }
}
if (!function_exists('display_tz')) {
    function display_tz(): DateTimeZone
    {
        return new DateTimeZone($GLOBALS['config']['app']['timezone'] ?? 'Asia/Ho_Chi_Minh');
    }
}
if (!function_exists('format_date')) {
    function format_date(?string $date): string
    {
        if (!$date || $date === '0000-00-00') return '—';
        $ts = strtotime($date);
        return $ts ? date('d/m/Y', $ts) : $date;
    }
}
if (!function_exists('format_datetime')) {
    function format_datetime(?string $dt): string
    {
        if (!$dt) return '—';
        try {
            $d = new DateTime($dt, new DateTimeZone($GLOBALS['config']['app']['storage_tz'] ?? 'UTC'));
            $d->setTimezone(display_tz());
            return $d->format('d/m/Y H:i:s');
        } catch (Throwable) {
            $ts = strtotime($dt);
            return $ts ? date('d/m/Y H:i', $ts) : $dt;
        }
    }
}
if (!function_exists('now_utc')) {
    function now_utc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
if (!function_exists('generate_order_code')) {
    function generate_order_code(PDO $pdo, string $table, string $column, string $prefix): string
    {
        $allowed = ['inbound_orders', 'outbound_orders', 'transfer_orders', 'stocktakes', 'return_orders', 'support_tickets'];
        if (!in_array($table, $allowed, true)) throw new InvalidArgumentException('Invalid table');
        $datePart = gmdate('Ymd');
        $like = "{$prefix}-{$datePart}-%";
        $st = $pdo->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY {$column} DESC LIMIT 1 FOR UPDATE");
        $st->execute([$like]);
        $last = $st->fetchColumn();
        $seq = 1;
        if ($last && preg_match('/-(\d{4,6})$/', (string)$last, $m)) {
            $seq = (int)$m[1] + 1;
        }
        return sprintf('%s-%s-%04d', $prefix, $datePart, $seq);
    }
}
if (!function_exists('movement_type_meta')) {
    function movement_type_meta(string $type): array
    {
        return match ($type) {
            'inbound'      => ['label' => 'Nhập kho',      'class' => 'badge-soft-success', 'icon' => 'bi-box-arrow-in-down'],
            'outbound'     => ['label' => 'Xuất kho',      'class' => 'badge-soft-primary', 'icon' => 'bi-box-arrow-up'],
            'transfer_out' => ['label' => 'Chuyển đi',     'class' => 'badge-soft-warning', 'icon' => 'bi-arrow-up-right-circle'],
            'transfer_in'  => ['label' => 'Nhận chuyển',   'class' => 'badge-soft-info',    'icon' => 'bi-arrow-down-left-circle'],
            'adjustment'   => ['label' => 'Điều chỉnh',    'class' => 'badge-soft-purple',  'icon' => 'bi-sliders'],
            'return'       => ['label' => 'Trả hàng',      'class' => 'badge-soft-info',    'icon' => 'bi-arrow-return-left'],
            'stocktake'    => ['label' => 'Kiểm kê',       'class' => 'badge-soft-purple',  'icon' => 'bi-clipboard-check'],
            default        => ['label' => $type,           'class' => 'badge-soft-slate',   'icon' => 'bi-dot'],
        };
    }
}
if (!function_exists('order_status_meta')) {
    function order_status_meta(string $status): array
    {
        return match ($status) {
            'draft'             => ['Nháp', 'badge-soft-slate'],
            'pending'           => ['Chờ duyệt', 'badge-soft-warning'],
            'approved'          => ['Đã duyệt', 'badge-soft-info'],
            'receiving'         => ['Đang nhận', 'badge-soft-info'],
            'picking'           => ['Đang soạn', 'badge-soft-info'],
            'ready_to_dispatch' => ['Chờ bàn giao', 'badge-soft-warning'],
            'dispatched'        => ['Đã xuất kho', 'badge-soft-primary'],
            'in_transit'        => ['Đang vận chuyển', 'badge-soft-info'],
            'delivered'         => ['Đã giao', 'badge-soft-success'],
            'delivery_failed'   => ['Giao thất bại', 'badge-soft-danger'],
            'completed'         => ['Hoàn tất', 'badge-soft-success'],
            'received'          => ['Đã nhận', 'badge-soft-success'],
            'rejected'          => ['Từ chối', 'badge-soft-danger'],
            'cancelled'         => ['Đã hủy', 'badge-soft-danger'],
            'counting'          => ['Đang kiểm kê', 'badge-soft-info'],
            'pending_approval'  => ['Chờ duyệt', 'badge-soft-warning'],
            'open'              => ['Mới', 'badge-soft-primary'],
            'in_progress'       => ['Đang xử lý', 'badge-soft-info'],
            'resolved'          => ['Đã giải quyết', 'badge-soft-success'],
            'closed'            => ['Đã đóng', 'badge-soft-slate'],
            default             => [ucfirst(str_replace('_', ' ', $status)), 'badge-soft-slate'],
        };
    }
}
if (!function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        [$label, $cls] = order_status_meta($status);
        return '<span class="wms-badge ' . $cls . '">' . h($label) . '</span>';
    }
}
if (!function_exists('order_status_badge')) {
    function order_status_badge(string $status, string $kind = 'inbound'): string
    {
        if ($status === 'completed' && $kind === 'outbound') {
            return '<span class="wms-badge badge-soft-success">Đã xuất</span>';
        }
        return status_badge($status);
    }
}
if (!function_exists('ensure_inventory_row')) {
    function ensure_inventory_row(PDO $pdo, int $productId, int $branchId): void
    {
        $st = $pdo->prepare("INSERT IGNORE INTO inventory (product_id, branch_id, quantity, min_quantity)
                             SELECT ?, ?, 0, COALESCE((SELECT default_min_qty FROM products WHERE product_id = ?), 0)");
        $st->execute([$productId, $branchId, $productId]);
    }
}
if (!function_exists('record_movement')) {
    function record_movement(
        PDO $pdo, int $productId, int $branchId, string $type, int $qtyChange,
        int $qtyBefore, int $qtyAfter, ?string $refType, ?int $refId, ?string $refCode,
        ?string $reason, ?int $userId, ?int $warehouseId = null
    ): void {
        $st = $pdo->prepare("INSERT INTO inventory_movements
            (product_id, branch_id, movement_type, quantity_change, quantity_before, quantity_after, ref_type, ref_id, ref_code, reason, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$productId, $branchId, $type, $qtyChange, $qtyBefore, $qtyAfter, $refType, $refId, $refCode, $reason, $userId]);
    }
}
if (!function_exists('ticket_status_meta')) {
    function ticket_status_meta(string $status): array
    {
        return order_status_meta($status);
    }
}

/* ---------- Audit / Notification helpers ---------- */

if (!function_exists('audit_log')) {
    function audit_log(string $action, string $entityType = '', ?int $entityId = null, string $description = '', array $meta = []): void
    {
        try {
            $pdo = Database::pdo();
            $u = Auth::user();
            $st = $pdo->prepare("INSERT INTO audit_logs (user_id, username, action, entity_type, entity_id, description, meta_json, ip_address, created_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())");
            $st->execute([
                $u['user_id'] ?? null,
                $u['username'] ?? 'system',
                $action,
                $entityType,
                $entityId,
                $description,
                $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (Throwable $e) {
            App\Core\Logger::error('audit_log failed', ['message' => $e->getMessage()]);
        }
    }
}

if (!function_exists('push_notification')) {
    function push_notification(string $type, string $title, string $message = '', string $url = '', ?int $userId = null): void
    {
        try {
            $pdo = Database::pdo();
            $st = $pdo->prepare("INSERT INTO notifications (user_id, type, title, message, url, is_read, created_at)
                                 VALUES (?, ?, ?, ?, ?, 0, UTC_TIMESTAMP())");
            $st->execute([$userId, $type, $title, $message, $url]);
        } catch (Throwable $e) {
            App\Core\Logger::error('push_notification failed', ['message' => $e->getMessage()]);
        }
    }
}

if (!function_exists('get_notifications')) {
    /** Dynamic system warnings combined with persisted notifications for header bell. */
    function get_notifications(PDO $pdo): array
    {
        $items = [];
        $bid = Auth::activeBranchId();
        $isSA = Auth::isSuperAdmin();
        $scope = fn(string $col) => $bid !== null ? " AND {$col} = ?" : '';
        $params = fn() => $bid !== null ? [$bid] : [];

        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM inventory i JOIN products p ON p.product_id=i.product_id
                                 WHERE p.is_active=1 AND i.quantity <= i.min_quantity" . $scope('i.branch_id'));
            $st->execute($params());
            if (($c = (int)$st->fetchColumn()) > 0) {
                $items[] = ['icon' => 'bi-exclamation-triangle-fill text-warning', 'bg' => 'bg-warning-subtle',
                    'title' => "{$c} dòng hàng dưới mức tồn tối thiểu", 'sub' => 'Cần kiểm tra và lên kế hoạch nhập bổ sung', 'url' => '/inventory?status=low'];
            }
            $st = $pdo->prepare("SELECT COUNT(*) FROM inventory i JOIN products p ON p.product_id=i.product_id
                                 WHERE p.is_active=1 AND i.quantity = 0" . $scope('i.branch_id'));
            $st->execute($params());
            if (($c = (int)$st->fetchColumn()) > 0) {
                $items[] = ['icon' => 'bi-x-octagon-fill text-danger', 'bg' => 'bg-danger-subtle',
                    'title' => "{$c} dòng hàng đã hết kho", 'sub' => 'Ưu tiên điều chuyển hoặc nhập hàng gấp', 'url' => '/inventory?status=out'];
            }
            $st = $pdo->prepare("SELECT COUNT(*) FROM inbound_orders WHERE status IN ('pending','approved','receiving')" . $scope('branch_id'));
            $st->execute($params());
            if (($c = (int)$st->fetchColumn()) > 0) {
                $items[] = ['icon' => 'bi-clipboard-check-fill text-primary', 'bg' => 'bg-primary-subtle',
                    'title' => "{$c} phiếu nhập đang xử lý", 'sub' => 'Xem và phê duyệt để cập nhật tồn kho', 'url' => '/inbound'];
            }
            $st = $pdo->prepare("SELECT COUNT(*) FROM outbound_orders WHERE status IN ('pending','approved','picking','ready_to_dispatch','dispatched')" . $scope('branch_id'));
            $st->execute($params());
            if (($c = (int)$st->fetchColumn()) > 0) {
                $items[] = ['icon' => 'bi-box-arrow-up text-primary', 'bg' => 'bg-primary-subtle',
                    'title' => "{$c} phiếu xuất đang xử lý", 'sub' => 'Theo dõi soạn hàng và bàn giao', 'url' => '/outbound'];
            }
            $st = $pdo->prepare("SELECT COUNT(*) FROM transfer_orders WHERE status IN ('in_transit','pending','approved')" . ($bid !== null ? ' AND (to_branch_id = ? OR from_branch_id = ?)' : ''));
            $st->execute($bid !== null ? [$bid, $bid] : []);
            if (($c = (int)$st->fetchColumn()) > 0) {
                $items[] = ['icon' => 'bi-truck text-info', 'bg' => 'bg-info-subtle',
                    'title' => "{$c} phiếu chuyển kho đang xử lý", 'sub' => 'Theo dõi và xác nhận khi hàng đến nơi', 'url' => '/transfers'];
            }
            // Batches nearing expiry (30 days)
            $st = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE quantity > 0 AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(UTC_DATE(), INTERVAL 30 DAY)"
                . ($bid !== null ? ' AND branch_id = ?' : ''));
            $st->execute($params());
            if (($c = (int)$st->fetchColumn()) > 0) {
                $items[] = ['icon' => 'bi-hourglass-split text-danger', 'bg' => 'bg-danger-subtle',
                    'title' => "{$c} lô hàng sắp hết hạn (≤30 ngày)", 'sub' => 'Kiểm tra và xử lý hàng cận hạn', 'url' => '/inventory?tab=expiring'];
            }
        } catch (Throwable $e) {
            App\Core\Logger::error('notifications query failed', ['message' => $e->getMessage()]);
        }

        try {
            $uid = Auth::id();
            $st = $pdo->prepare("SELECT notification_id, type, title, message, url, is_read, created_at
                                 FROM notifications WHERE (user_id = ? OR user_id IS NULL)
                                 ORDER BY is_read ASC, created_at DESC LIMIT 8");
            $st->execute([$uid]);
            foreach ($st->fetchAll() as $n) {
                $items[] = [
                    'icon' => $n['is_read'] ? 'bi-bell text-secondary' : 'bi-bell-fill text-primary',
                    'bg' => $n['is_read'] ? 'bg-secondary-subtle' : 'bg-primary-subtle',
                    'title' => $n['title'],
                    'sub' => $n['message'] ?? '',
                    'url' => $n['url'] ?: '/notifications',
                    'id' => (int)$n['notification_id'],
                ];
            }
        } catch (Throwable) {
        }
        return $items;
    }
}

if (!function_exists('unread_notifications_count')) {
    function unread_notifications_count(): int
    {
        try {
            $st = Database::pdo()->prepare("SELECT COUNT(*) FROM notifications WHERE (user_id = ? OR user_id IS NULL) AND is_read = 0");
            $st->execute([Auth::id()]);
            return (int)$st->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }
}
