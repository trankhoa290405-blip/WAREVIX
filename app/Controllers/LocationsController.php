<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Repositories\WarehouseRepository;

class LocationsController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('warehouse.manage') && !Auth::isSuperAdmin()) $this->forbid();
        $repo = new WarehouseRepository();
        $branchId = Auth::activeBranchId();
        $warehouses = $repo->all($branchId);
        $warehouseId = Request::int('warehouse_id') ?: null;
        $locations = $repo->locations($warehouseId);
        $this->view('locations/index', [
            'pageTitle' => 'Vị trí lưu trữ',
            'locations' => $locations,
            'warehouses' => $warehouses,
            'warehouseId' => $warehouseId,
            'canManage' => true,
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('warehouse.manage') && !Auth::isSuperAdmin()) $this->forbid();
        try {
            $d = [
                'warehouse_id' => Request::int('warehouse_id'),
                'parent_id' => Request::int('parent_id') ?: null,
                'location_code' => strtoupper(Request::str('location_code')),
                'location_name' => Request::str('location_name') ?: Request::str('location_code'),
                'location_type' => Request::str('location_type', 'zone'),
            ];
            if ($d['warehouse_id'] <= 0 || $d['location_code'] === '') throw new \RuntimeException('Vui lòng chọn kho và nhập mã vị trí.');
            if (!in_array($d['location_type'], ['zone', 'rack', 'shelf', 'bin'], true)) throw new \RuntimeException('Loại vị trí không hợp lệ.');
            $id = (new WarehouseRepository())->createLocation($d);
            audit_log('location_create', 'location', $id, 'Tạo vị trí ' . $d['location_code']);
            $this->redirect('/locations?warehouse_id=' . $d['warehouse_id'], 'success', 'Đã thêm vị trí lưu trữ.');
        } catch (\Throwable $e) {
            $this->redirect('/locations', 'danger', 'Không thể thêm vị trí: ' . $e->getMessage());
        }
    }

    public function delete(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('warehouse.manage') && !Auth::isSuperAdmin()) $this->forbid();
        $st = $this->db()->prepare("SELECT COUNT(*) FROM inventory_locations WHERE location_id = ? AND quantity > 0");
        $st->execute([(int)$id]);
        if ((int)$st->fetchColumn() > 0) {
            $this->redirect('/locations', 'danger', 'Không thể xóa vị trí đang có hàng tồn.');
        }
        (new WarehouseRepository())->deleteLocation((int)$id);
        audit_log('location_delete', 'location', (int)$id, 'Xóa vị trí lưu trữ');
        $this->redirect('/locations', 'success', 'Đã xóa vị trí.');
    }
}
