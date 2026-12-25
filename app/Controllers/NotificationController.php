<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class NotificationController extends Controller
{
    public function index(): void
    {
        $st = $this->db()->prepare("SELECT * FROM notifications WHERE user_id = ? OR user_id IS NULL ORDER BY created_at DESC LIMIT 100");
        $st->execute([Auth::id()]);
        $this->view('notifications/index', [
            'pageTitle' => 'Thông báo',
            'notifications' => $st->fetchAll(),
        ]);
    }

    public function markRead(string $id): void
    {
        $this->requirePost();
        $this->db()->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND (user_id = ? OR user_id IS NULL)")
            ->execute([(int)$id, Auth::id()]);
        $url = Request::str('url', '/notifications');
        $this->redirect($url);
    }

    public function markAllRead(): void
    {
        $this->requirePost();
        $this->db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? OR user_id IS NULL")->execute([Auth::id()]);
        $this->redirect(Request::str('redirect', '/notifications'), 'success', 'Đã đánh dấu tất cả thông báo là đã đọc.');
    }
}
