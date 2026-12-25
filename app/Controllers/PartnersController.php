<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

class PartnersController extends Controller
{
    public function suppliers(): void
    {
        if (!Auth::hasPermission('partners.manage') && !Auth::isBranchAdmin() && !Auth::hasPermission('inbound.create')) $this->forbid();
        $rows = $this->db()->query("SELECT s.*, (SELECT COUNT(*) FROM inbound_orders io WHERE io.supplier_id = s.supplier_id) AS order_count,
                                    (SELECT COALESCE(SUM(total_amount),0) FROM inbound_orders io WHERE io.supplier_id = s.supplier_id AND io.status='completed') AS total_value
                                    FROM suppliers s ORDER BY s.company_name")->fetchAll();
        $this->view('crud/suppliers', ['pageTitle' => 'Nhà cung cấp', 'rows' => $rows, 'canManage' => Auth::hasPermission('partners.manage') || Auth::isBranchAdmin()]);
    }

    public function supplierStore(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage') && !Auth::isBranchAdmin()) $this->forbid();
        try {
            $code = strtoupper(Request::str('supplier_code'));
            $name = Request::str('company_name');
            if ($code === '' || $name === '') throw new \RuntimeException('Mã và tên nhà cung cấp bắt buộc.');
            $st = $this->db()->prepare("INSERT INTO suppliers (supplier_code, company_name, contact_name, phone, email, address, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
            $st->execute([$code, $name, Request::str('contact_name') ?: null, Request::str('phone') ?: null, Request::str('email') ?: null, Request::str('address') ?: null]);
            audit_log('supplier_create', 'supplier', (int)$this->db()->lastInsertId(), 'Thêm NCC ' . $name);
            $this->redirect('/suppliers', 'success', 'Đã thêm nhà cung cấp.');
        } catch (\Throwable $e) {
            $this->redirect('/suppliers', 'danger', 'Không thể thêm nhà cung cấp: ' . $e->getMessage());
        }
    }

    public function supplierUpdate(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage') && !Auth::isBranchAdmin()) $this->forbid();
        try {
            $st = $this->db()->prepare("UPDATE suppliers SET supplier_code = ?, company_name = ?, contact_name = ?, phone = ?, email = ?, address = ?, is_active = ? WHERE supplier_id = ?");
            $st->execute([strtoupper(Request::str('supplier_code')), Request::str('company_name'), Request::str('contact_name') ?: null,
                Request::str('phone') ?: null, Request::str('email') ?: null, Request::str('address') ?: null, Request::post('is_active') ? 1 : 0, (int)$id]);
            audit_log('supplier_update', 'supplier', (int)$id, 'Cập nhật NCC');
            $this->redirect('/suppliers', 'success', 'Đã cập nhật nhà cung cấp.');
        } catch (\Throwable $e) {
            $this->redirect('/suppliers', 'danger', 'Không thể cập nhật: ' . $e->getMessage());
        }
    }

    public function customers(): void
    {
        if (!Auth::hasPermission('partners.manage') && !Auth::isBranchAdmin() && !Auth::hasPermission('outbound.create')) $this->forbid();
        $rows = $this->db()->query("SELECT c.*, (SELECT COUNT(*) FROM outbound_orders oo WHERE oo.customer_id = c.customer_id) AS order_count,
                                    (SELECT COALESCE(SUM(total_amount),0) FROM outbound_orders oo WHERE oo.customer_id = c.customer_id AND oo.status='completed') AS total_value
                                    FROM customers c ORDER BY c.customer_name")->fetchAll();
        $this->view('crud/customers', ['pageTitle' => 'Khách hàng', 'rows' => $rows, 'canManage' => Auth::hasPermission('partners.manage') || Auth::isBranchAdmin()]);
    }

    public function customerStore(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage') && !Auth::isBranchAdmin()) $this->forbid();
        try {
            $code = strtoupper(Request::str('customer_code'));
            $name = Request::str('customer_name');
            if ($code === '' || $name === '') throw new \RuntimeException('Mã và tên khách hàng bắt buộc.');
            $st = $this->db()->prepare("INSERT INTO customers (customer_code, customer_name, contact_name, phone, email, address, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
            $st->execute([$code, $name, Request::str('contact_name') ?: null, Request::str('phone') ?: null, Request::str('email') ?: null, Request::str('address') ?: null]);
            audit_log('customer_create', 'customer', (int)$this->db()->lastInsertId(), 'Thêm khách hàng ' . $name);
            $this->redirect('/customers', 'success', 'Đã thêm khách hàng.');
        } catch (\Throwable $e) {
            $this->redirect('/customers', 'danger', 'Không thể thêm khách hàng: ' . $e->getMessage());
        }
    }

    public function customerUpdate(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage') && !Auth::isBranchAdmin()) $this->forbid();
        try {
            $st = $this->db()->prepare("UPDATE customers SET customer_code = ?, customer_name = ?, contact_name = ?, phone = ?, email = ?, address = ?, is_active = ? WHERE customer_id = ?");
            $st->execute([strtoupper(Request::str('customer_code')), Request::str('customer_name'), Request::str('contact_name') ?: null,
                Request::str('phone') ?: null, Request::str('email') ?: null, Request::str('address') ?: null, Request::post('is_active') ? 1 : 0, (int)$id]);
            audit_log('customer_update', 'customer', (int)$id, 'Cập nhật khách hàng');
            $this->redirect('/customers', 'success', 'Đã cập nhật khách hàng.');
        } catch (\Throwable $e) {
            $this->redirect('/customers', 'danger', 'Không thể cập nhật: ' . $e->getMessage());
        }
    }
}
