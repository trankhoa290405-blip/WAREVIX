<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Repositories\WarehouseRepository;

class WarehousesController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('warehouse.manage') && !Auth::isSuperAdmin()) $this->forbid();
        $repo = new WarehouseRepository();
        $branchId = Auth::activeBranchId();
        $this->view('warehouses/index', [
            'pageTitle' => 'Kho hàng',
            'warehouses' => $repo->all($branchId),
            'branches' => $repo->branches(true),
            'canManage' => Auth::hasPermission('warehouse.manage') || Auth::isSuperAdmin(),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('warehouse.manage') && !Auth::isSuperAdmin()) $this->forbid();
        try {
            $d = [
                'branch_id' => Request::int('branch_id') ?: (Auth::userBranchId() ?: 0),
                'warehouse_code' => strtoupper(Request::str('warehouse_code')),
                'warehouse_name' => Request::str('warehouse_name'),
                'address' => Request::str('address'),
                'manager_name' => Request::str('manager_name'),
                'phone' => Request::str('phone'),
                'is_default' => Request::post('is_default') ? 1 : 0,
                'is_active' => 1,
            ];
            if ($d['warehouse_code'] === '' || $d['warehouse_name'] === '' || $d['branch_id'] <= 0) {
                throw new \RuntimeException('Vui lòng nhập đầy đủ chi nhánh, mã kho và tên kho.');
            }
            if (!Auth::isSuperAdmin()) $d['branch_id'] = (int)Auth::userBranchId();
            $id = (new WarehouseRepository())->createWarehouse($d);
            audit_log('warehouse_create', 'warehouse', $id, 'Tạo kho ' . $d['warehouse_name']);
            $this->redirect('/warehouses', 'success', 'Đã tạo kho hàng.');
        } catch (\Throwable $e) {
            $this->redirect('/warehouses', 'danger', 'Không thể tạo kho: ' . $e->getMessage());
        }
    }

    public function update(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('warehouse.manage') && !Auth::isSuperAdmin()) $this->forbid();
        try {
            $d = [
                'branch_id' => Request::int('branch_id') ?: (int)Auth::userBranchId(),
                'warehouse_code' => strtoupper(Request::str('warehouse_code')),
                'warehouse_name' => Request::str('warehouse_name'),
                'address' => Request::str('address'),
                'manager_name' => Request::str('manager_name'),
                'phone' => Request::str('phone'),
                'is_default' => Request::post('is_default') ? 1 : 0,
                'is_active' => Request::post('is_active') ? 1 : 0,
            ];
            if (!Auth::isSuperAdmin()) $d['branch_id'] = (int)Auth::userBranchId();
            (new WarehouseRepository())->updateWarehouse((int)$id, $d);
            audit_log('warehouse_update', 'warehouse', (int)$id, 'Cập nhật kho ' . $d['warehouse_name']);
            $this->redirect('/warehouses', 'success', 'Đã cập nhật kho hàng.');
        } catch (\Throwable $e) {
            $this->redirect('/warehouses', 'danger', 'Không thể cập nhật kho: ' . $e->getMessage());
        }
    }
}
