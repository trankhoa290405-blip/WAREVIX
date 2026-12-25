<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Request;
use App\Services\UploadService;

class SupportController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('support.view')) $this->forbid('Chức năng hỗ trợ chỉ dành cho quản trị viên.');
        $pdo = $this->db();
        $status = Request::str('status');
        $sql = "SELECT t.*, u.full_name AS creator_name, a.full_name AS assignee_name,
                       (SELECT COUNT(*) FROM support_messages m WHERE m.ticket_id = t.ticket_id) AS message_count
                FROM support_tickets t JOIN users u ON u.user_id = t.created_by
                LEFT JOIN users a ON a.user_id = t.assigned_to WHERE 1=1";
        $params = [];
        if ($status !== '') { $sql .= " AND t.status = ?"; $params[] = $status; }
        $sql .= " ORDER BY FIELD(t.status,'open','pending','in_progress','resolved','closed'), t.ticket_id DESC LIMIT 200";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $tickets = $st->fetchAll();

        $selected = null;
        $messages = [];
        $attachments = [];
        $ticketId = Request::int('ticket');
        if ($ticketId <= 0 && $tickets) $ticketId = (int)$tickets[0]['ticket_id'];
        if ($ticketId > 0) {
            $st = $pdo->prepare("SELECT t.*, u.full_name AS creator_name, a.full_name AS assignee_name FROM support_tickets t
                                 JOIN users u ON u.user_id = t.created_by LEFT JOIN users a ON a.user_id = t.assigned_to WHERE t.ticket_id = ?");
            $st->execute([$ticketId]);
            $selected = $st->fetch() ?: null;
            if ($selected) {
                $st = $pdo->prepare("SELECT m.*, u.full_name AS sender_name FROM support_messages m LEFT JOIN users u ON u.user_id = m.sender_id WHERE m.ticket_id = ? ORDER BY m.message_id ASC");
                $st->execute([$ticketId]);
                $messages = $st->fetchAll();
                $st = $pdo->prepare("SELECT * FROM support_attachments WHERE ticket_id = ? ORDER BY attachment_id ASC");
                $st->execute([$ticketId]);
                $attachments = $st->fetchAll();
            }
        }
        $staff = $pdo->query("SELECT user_id, full_name, role FROM users WHERE is_active = 1 ORDER BY full_name")->fetchAll();

        $this->view('support/index', [
            'pageTitle' => 'Support Tickets',
            'tickets' => $tickets,
            'selected' => $selected,
            'messages' => $messages,
            'attachments' => $attachments,
            'staff' => $staff,
            'status' => $status,
        ]);
    }

    public function updateTicket(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('support.view')) $this->forbid();
        $status = Request::str('status', 'open');
        $priority = Request::str('priority', 'normal');
        $assignee = Request::int('assigned_to') ?: null;
        if (!in_array($status, ['open', 'pending', 'in_progress', 'resolved', 'closed'], true)) $status = 'open';
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) $priority = 'normal';
        $closedAt = in_array($status, ['resolved', 'closed'], true) ? now_utc() : null;
        $this->db()->prepare("UPDATE support_tickets SET status = ?, priority = ?, assigned_to = ?, closed_at = ? WHERE ticket_id = ?")
            ->execute([$status, $priority, $assignee, $closedAt, (int)$id]);
        audit_log('support_update', 'support_ticket', (int)$id, "Cập nhật ticket → {$status}/{$priority}");
        $this->redirect('/support?ticket=' . (int)$id, 'success', 'Đã cập nhật ticket.');
    }

    public function apiTickets(): void
    {
        if (!Auth::check()) $this->json(['ok' => false, 'error' => 'Unauthenticated'], 401);
        $uid = Auth::id();
        $isAdmin = Auth::hasPermission('support.view');
        $sql = "SELECT t.ticket_id, t.ticket_code, t.subject, t.category, t.priority, t.status, t.created_at, t.updated_at,
                       (SELECT m.message FROM support_messages m WHERE m.ticket_id = t.ticket_id ORDER BY m.message_id DESC LIMIT 1) AS last_message
                FROM support_tickets t " . ($isAdmin ? "" : "WHERE t.created_by = ? ") . "ORDER BY t.updated_at DESC LIMIT 50";
        $st = $this->db()->prepare($sql);
        $st->execute($isAdmin ? [] : [$uid]);
        $this->json(['ok' => true, 'tickets' => $st->fetchAll(), 'is_admin' => $isAdmin]);
    }

    public function apiCreateTicket(): void
    {
        if (!Auth::check()) $this->json(['ok' => false, 'error' => 'Unauthenticated'], 401);
        if (!Csrf::verify()) $this->json(['ok' => false, 'error' => 'CSRF token không hợp lệ'], 419);
        try {
            $subject = Request::str('subject');
            $message = Request::str('message');
            if ($subject === '' || $message === '') throw new \RuntimeException('Vui lòng nhập tiêu đề và nội dung yêu cầu.');
            $category = Request::str('category', 'general');
            $priority = Request::str('priority', 'normal');
            if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) $priority = 'normal';

            $pdo = $this->db();
            $pdo->beginTransaction();
            $seq = (int)$pdo->query("SELECT COALESCE(MAX(ticket_id), 0) + 1 FROM support_tickets")->fetchColumn();
            $code = 'SUP-' . str_pad((string)(100000 + $seq + random_int(0, 9)), 6, '0', STR_PAD_LEFT);
            while (true) {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM support_tickets WHERE ticket_code = ?");
                $chk->execute([$code]);
                if ((int)$chk->fetchColumn() === 0) break;
                $code = 'SUP-' . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            }
            $pdo->prepare("INSERT INTO support_tickets (ticket_code, subject, category, priority, status, created_by, created_at, updated_at)
                           VALUES (?, ?, ?, ?, 'open', ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())")
                ->execute([$code, $subject, $category, $priority, Auth::id()]);
            $ticketId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO support_messages (ticket_id, sender_id, message, is_bot, created_at) VALUES (?, ?, ?, 0, UTC_TIMESTAMP())")
                ->execute([$ticketId, Auth::id(), $message]);
            $this->attachToMessage($ticketId, null);
            $pdo->prepare("INSERT INTO support_messages (ticket_id, sender_id, message, is_bot, created_at) VALUES (?, NULL, ?, 1, UTC_TIMESTAMP())")
                ->execute([$ticketId, "Xin chào! Yêu cầu của bạn đã được tiếp nhận với mã {$code}. Bộ phận hỗ trợ sẽ phản hồi trong thời gian sớm nhất. Bạn có thể theo dõi tiến xử lý ngay tại đây."]);
            $pdo->commit();
            push_notification('support_new', "Ticket mới {$code}", $subject, '/support?ticket=' . $ticketId, null);
            audit_log('support_create', 'support_ticket', $ticketId, 'Tạo ticket ' . $code);
            $this->json(['ok' => true, 'ticket_id' => $ticketId, 'ticket_code' => $code]);
        } catch (\Throwable $e) {
            if ($this->db()->inTransaction()) $this->db()->rollBack();
            $this->json(['ok' => false, 'error' => $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể tạo ticket.'], 422);
        }
    }

    public function apiTicket(string $id): void
    {
        if (!Auth::check()) $this->json(['ok' => false, 'error' => 'Unauthenticated'], 401);
        $tid = (int)$id;
        $ticket = $this->ownedTicketOrFail($tid);
        $st = $this->db()->prepare("SELECT m.*, u.full_name AS sender_name FROM support_messages m LEFT JOIN users u ON u.user_id = m.sender_id WHERE m.ticket_id = ? ORDER BY m.message_id ASC");
        $st->execute([$tid]);
        $messages = $st->fetchAll();
        $st = $this->db()->prepare("SELECT * FROM support_attachments WHERE ticket_id = ?");
        $st->execute([$tid]);
        $this->json(['ok' => true, 'ticket' => $ticket, 'messages' => $messages, 'attachments' => $st->fetchAll()]);
    }

    public function apiReply(string $id): void
    {
        if (!Auth::check()) $this->json(['ok' => false, 'error' => 'Unauthenticated'], 401);
        if (!Csrf::verify()) $this->json(['ok' => false, 'error' => 'CSRF token không hợp lệ'], 419);
        $tid = (int)$id;
        $ticket = $this->ownedTicketOrFail($tid);
        try {
            $message = Request::str('message');
            if ($message === '') throw new \RuntimeException('Nội dung tin nhắn không được trống.');
            $pdo = $this->db();
            $pdo->prepare("INSERT INTO support_messages (ticket_id, sender_id, message, is_bot, created_at) VALUES (?, ?, ?, 0, UTC_TIMESTAMP())")
                ->execute([$tid, Auth::id(), $message]);
            $msgId = (int)$pdo->lastInsertId();
            $this->attachToMessage($tid, $msgId);
            $newStatus = $ticket['status'] === 'closed' ? 'open' : ($ticket['status'] === 'resolved' ? 'open' : $ticket['status']);
            $pdo->prepare("UPDATE support_tickets SET updated_at = UTC_TIMESTAMP(), status = ? WHERE ticket_id = ?")->execute([$newStatus, $tid]);
            if (Auth::hasPermission('support.view') && (int)$ticket['created_by'] !== Auth::id()) {
                push_notification('support_reply', 'Phản hồi ticket ' . $ticket['ticket_code'], $message, '/support', (int)$ticket['created_by']);
            } elseif (!Auth::hasPermission('support.view')) {
                push_notification('support_new_reply', 'Tin nhắn mới trên ' . $ticket['ticket_code'], $message, '/support?ticket=' . $tid, null);
            }
            $this->json(['ok' => true, 'message_id' => $msgId]);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e instanceof \RuntimeException ? $e->getMessage() : 'Không thể gửi tin nhắn.'], 422);
        }
    }

    public function apiClose(string $id): void
    {
        if (!Auth::check()) $this->json(['ok' => false, 'error' => 'Unauthenticated'], 401);
        if (!Csrf::verify()) $this->json(['ok' => false, 'error' => 'CSRF token không hợp lệ'], 419);
        $tid = (int)$id;
        $ticket = $this->ownedTicketOrFail($tid);
        $this->db()->prepare("UPDATE support_tickets SET status = 'closed', closed_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE ticket_id = ?")->execute([$tid]);
        audit_log('support_close', 'support_ticket', $tid, 'Đóng ticket ' . $ticket['ticket_code']);
        $this->json(['ok' => true]);
    }

    protected function ownedTicketOrFail(int $ticketId): array
    {
        $st = $this->db()->prepare("SELECT * FROM support_tickets WHERE ticket_id = ?");
        $st->execute([$ticketId]);
        $ticket = $st->fetch();
        if (!$ticket) $this->json(['ok' => false, 'error' => 'Không tìm thấy ticket.'], 404);
        if ((int)$ticket['created_by'] !== Auth::id() && !Auth::hasPermission('support.view')) {
            $this->json(['ok' => false, 'error' => 'Không có quyền truy cập ticket này.'], 403);
        }
        return $ticket;
    }

    protected function attachToMessage(int $ticketId, ?int $messageId): void
    {
        $file = Request::file('attachment');
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return;
        $doc = (new UploadService())->document($file, 'support', 8_388_608);
        $this->db()->prepare("INSERT INTO support_attachments (ticket_id, message_id, file_path, file_name, file_size, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())")
            ->execute([$ticketId, $messageId, $doc['path'], $doc['name'], $doc['size']]);
    }
}
