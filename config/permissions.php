<?php
return [
    'labels' => [
        'inventory.view'    => 'Xem tồn kho',
        'inventory.adjust'  => 'Điều chỉnh tồn kho',
        'products.manage'   => 'Thêm / sửa / ngừng sản phẩm',
        'inbound.create'    => 'Tạo phiếu nhập kho',
        'inbound.approve'   => 'Duyệt & xác nhận nhập kho',
        'outbound.create'   => 'Tạo & xuất kho',
        'transfer.create'   => 'Tạo & xuất chuyển kho',
        'transfer.receive'  => 'Xác nhận nhận chuyển kho',
        'partners.manage'   => 'Quản lý danh mục, NCC, khách hàng',
        'reports.view'      => 'Xem & xuất báo cáo',
        'warehouse.manage'  => 'Quản lý kho & vị trí lưu trữ',
        'stocktake.manage'  => 'Kiểm kê & điều chỉnh',
        'returns.manage'    => 'Xử lý trả hàng',
        'support.view'      => 'Xem & xử lý hỗ trợ',
        'audit.view'        => 'Xem nhật ký hệ thống',
        'users.manage'      => 'Quản lý nhân viên & phân quyền',
    ],
    'roles' => [
        'super_admin' => ['*'],
        'branch_admin' => [
            'inventory.view', 'inventory.adjust', 'products.manage',
            'inbound.create', 'inbound.approve', 'outbound.create',
            'transfer.create', 'transfer.receive', 'partners.manage',
            'reports.view', 'warehouse.manage', 'stocktake.manage', 'returns.manage',
        ],
        'staff' => [
            'inventory.view', 'inbound.create', 'outbound.create', 'transfer.receive',
            'stocktake.manage', 'returns.manage',
        ],
    ],
];
