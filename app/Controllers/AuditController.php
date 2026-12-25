<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class AuditController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('audit.view')) $this->forbid('Chỉ quản trị viên mới xem được nhật ký hệ thống.');
        $pdo = $this->db();
        $f = [
            'action' => Request::str('action'),
            'entity' => Request::str('entity_type'),
            'username' => Request::str('username'),
            'from' => Request::str('from'),
            'to' => Request::str('to'),
        ];
        $sql = "SELECT * FROM audit_logs WHERE 1=1";
        $params = [];
        if ($f['action'] !== '') { $sql .= " AND action LIKE ?"; $params[] = '%' . $f['action'] . '%'; }
        if ($f['entity'] !== '') { $sql .= " AND entity_type = ?"; $params[] = $f['entity']; }
        if ($f['username'] !== '') { $sql .= " AND username LIKE ?"; $params[] = '%' . $f['username'] . '%'; }
        if ($f['from'] !== '') { $sql .= " AND created_at >= ?"; $params[] = $f['from'] . ' 00:00:00'; }
        if ($f['to'] !== '') { $sql .= " AND created_at <= ?"; $params[] = $f['to'] . ' 23:59:59'; }
        $sql .= " ORDER BY log_id DESC LIMIT 300";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $entities = $pdo->query("SELECT DISTINCT entity_type FROM audit_logs WHERE entity_type IS NOT NULL AND entity_type <> '' ORDER BY entity_type")->fetchAll(\PDO::FETCH_COLUMN);
        $this->view('audit/index', [
            'pageTitle' => 'Nhật ký hệ thống',
            'logs' => $st->fetchAll(),
            'filters' => $f,
            'entities' => $entities,
        ]);
    }
}
