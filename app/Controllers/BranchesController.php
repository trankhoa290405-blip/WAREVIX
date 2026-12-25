<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class BranchesController extends Controller
{
    public function index(): void
    {
        $rows = $this->db()->query("SELECT b.*, (SELECT COUNT(*) FROM warehouses w WHERE w.branch_id = b.branch_id) AS warehouse_count,
                                    (SELECT COUNT(*) FROM users u WHERE u.branch_id = b.branch_id) AS user_count
                                    FROM branches b ORDER BY b.branch_name")->fetchAll();
        $this->view('crud/branches', ['pageTitle' => 'Chi nhánh', 'rows' => $rows, 'canManage' => Auth::isSuperAdmin()]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::isSuperAdmin()) $this->forbid();
        try {
            $code = strtoupper(Request::str('branch_code'));
            $name = Request::str('branch_name');
            if ($code === '' || $name === '') throw new \RuntimeException('Mã và tên chi nhánh bắt buộc.');
            $st = $this->db()->prepare("INSERT INTO branches (branch_code, branch_name, address, manager_name, phone, is_active) VALUES (?, ?, ?, ?, ?, 1)");
            $st->execute([$code, $name, Request::str('address') ?: null, Request::str('manager_name') ?: null, Request::str('phone') ?: null]);
            $bid = (int)$this->db()->lastInsertId();
            $this->db()->prepare("INSERT INTO warehouses (branch_id, warehouse_code, warehouse_name, is_default, is_active) VALUES (?, ?, ?, 1, 1)")
                ->execute([$bid, $code . '-MAIN', $name . ' — Kho chính']);
            audit_log('branch_create', 'branch', $bid, 'Thêm chi nhánh ' . $name);
            $this->redirect('/branches', 'success', 'Đã thêm chi nhánh và kho mặc định.');
        } catch (\Throwable $e) {
            $this->redirect('/branches', 'danger', 'Không thể thêm chi nhánh: ' . $e->getMessage());
        }
    }

    public function update(string $id): void
    {
        $this->requirePost();
        if (!Auth::isSuperAdmin()) $this->forbid();
        try {
            $st = $this->db()->prepare("UPDATE branches SET branch_code = ?, branch_name = ?, address = ?, manager_name = ?, phone = ?, is_active = ? WHERE branch_id = ?");
            $st->execute([strtoupper(Request::str('branch_code')), Request::str('branch_name'), Request::str('address') ?: null,
                Request::str('manager_name') ?: null, Request::str('phone') ?: null, Request::post('is_active') ? 1 : 0, (int)$id]);
            audit_log('branch_update', 'branch', (int)$id, 'Cập nhật chi nhánh');
            $this->redirect('/branches', 'success', 'Đã cập nhật chi nhánh.');
        } catch (\Throwable $e) {
            $this->redirect('/branches', 'danger', 'Không thể cập nhật: ' . $e->getMessage());
        }
    }
}
