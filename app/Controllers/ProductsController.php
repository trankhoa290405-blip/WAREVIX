<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Repositories\InventoryRepository;
use App\Repositories\ProductRepository;
use App\Services\StockService;
use App\Services\UploadService;

class ProductsController extends Controller
{
    public function index(): void
    {
        $repo = new ProductRepository();
        $filters = [
            'q' => Request::str('q'),
            'category_id' => Request::int('category_id'),
            'is_active' => Request::get('is_active', ''),
        ];
        $branchId = Auth::activeBranchId();
        $products = $repo->all($filters, $branchId);
        $this->view('products/index', [
            'pageTitle' => 'Sản phẩm',
            'products' => $products,
            'categories' => $repo->categories(),
            'filters' => $filters,
            'canManage' => Auth::hasPermission('products.manage'),
        ]);
    }

    public function create(): void
    {
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        $this->view('products/form', [
            'pageTitle' => 'Thêm sản phẩm',
            'product' => null,
            'images' => [],
            'categories' => $repo->categories(),
        ]);
    }

    public function edit(string $id): void
    {
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        $product = $repo->find((int)$id);
        if (!$product) $this->notFound('Không tìm thấy sản phẩm.');
        $this->view('products/form', [
            'pageTitle' => 'Sửa sản phẩm',
            'product' => $product,
            'images' => $repo->images((int)$id),
            'categories' => $repo->categories(),
        ]);
    }

    public function show(string $id): void
    {
        $repo = new ProductRepository();
        $product = $repo->find((int)$id);
        if (!$product) $this->notFound('Không tìm thấy sản phẩm.');
        $pdo = $this->db();
        $st = $pdo->prepare("SELECT i.*, b.branch_name, w.warehouse_name FROM inventory i JOIN branches b ON b.branch_id = i.branch_id
                             LEFT JOIN warehouses w ON w.warehouse_id = i.warehouse_id WHERE i.product_id = ? ORDER BY b.branch_name");
        $st->execute([(int)$id]);
        $inventory = $st->fetchAll();
        $st = $pdo->prepare("SELECT m.*, b.branch_name, u.full_name AS user_name FROM inventory_movements m
                             JOIN branches b ON b.branch_id = m.branch_id LEFT JOIN users u ON u.user_id = m.created_by
                             WHERE m.product_id = ? ORDER BY m.movement_id DESC LIMIT 30");
        $st->execute([(int)$id]);
        $movements = $st->fetchAll();
        $batches = (new InventoryRepository())->batches(['product_id' => (int)$id]);
        $st = $pdo->prepare("SELECT COUNT(*) FROM serial_numbers WHERE product_id = ? AND status = 'in_stock'");
        $st->execute([(int)$id]);
        $serialCount = (int)$st->fetchColumn();
        $this->view('products/show', [
            'pageTitle' => 'Chi tiết sản phẩm',
            'product' => $product,
            'images' => $repo->images((int)$id),
            'inventory' => $inventory,
            'movements' => $movements,
            'batches' => $batches,
            'serialCount' => $serialCount,
            'canManage' => Auth::hasPermission('products.manage'),
        ]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        $uploader = new UploadService();
        try {
            $data = $this->collectInput();
            if ($data['sku'] === '' || $data['product_name'] === '') {
                throw new \RuntimeException('Vui lòng nhập SKU và tên sản phẩm.');
            }
            $image = Request::file('image');
            $hasImage = $image && ($image['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if (!$hasImage) {
                throw new \RuntimeException('Vui lòng chọn ảnh đại diện cho sản phẩm (bắt buộc).');
            }
            $dup = $this->db()->prepare("SELECT COUNT(*) FROM products WHERE sku = ?");
            $dup->execute([$data['sku']]);
            if ((int)$dup->fetchColumn() > 0) throw new \RuntimeException('SKU đã tồn tại.');

            $primaryPath = $uploader->image($image, 'products');
            $productId = $repo->create($data);
            $repo->addImage($productId, $primaryPath, true);
            foreach ($this->collectExtraImages() as $f) {
                $p = $uploader->image($f, 'products');
                $repo->addImage($productId, $p, false);
            }
            audit_log('product_create', 'product', $productId, 'Tạo sản phẩm ' . $data['sku']);
            $this->redirect('/products/' . $productId, 'success', 'Đã thêm sản phẩm thành công.');
        } catch (\Throwable $e) {
            $this->redirect('/products/create', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi khi lưu sản phẩm.');
        }
    }

    public function update(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        $product = $repo->find((int)$id);
        if (!$product) $this->notFound('Không tìm thấy sản phẩm.');
        $uploader = new UploadService();
        try {
            $data = $this->collectInput();
            if ($data['sku'] === '' || $data['product_name'] === '') {
                throw new \RuntimeException('Vui lòng nhập SKU và tên sản phẩm.');
            }
            $dup = $this->db()->prepare("SELECT COUNT(*) FROM products WHERE sku = ? AND product_id <> ?");
            $dup->execute([$data['sku'], (int)$id]);
            if ((int)$dup->fetchColumn() > 0) throw new \RuntimeException('SKU đã được sản phẩm khác sử dụng.');

            $image = Request::file('image');
            $hasImage = $image && ($image['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            $existing = $repo->images((int)$id);
            if (!$existing && !$hasImage) {
                throw new \RuntimeException('Sản phẩm phải có ít nhất 1 ảnh đại diện. Vui lòng tải ảnh lên.');
            }
            $repo->update((int)$id, $data);
            if ($hasImage) {
                $p = $uploader->image($image, 'products');
                $repo->addImage((int)$id, $p, empty($existing));
            }
            foreach ($this->collectExtraImages() as $f) {
                $p = $uploader->image($f, 'products');
                $repo->addImage((int)$id, $p, false);
            }
            audit_log('product_update', 'product', (int)$id, 'Cập nhật sản phẩm ' . $data['sku']);
            $this->redirect('/products/' . $id, 'success', 'Đã cập nhật sản phẩm.');
        } catch (\Throwable $e) {
            $this->redirect('/products/' . $id . '/edit', 'danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Lỗi khi cập nhật sản phẩm.');
        }
    }

    public function uploadImages(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        if (!$repo->find((int)$id)) $this->notFound();
        $uploader = new UploadService();
        try {
            $files = $this->collectExtraImages();
            if (!$files) throw new \RuntimeException('Chưa chọn ảnh nào.');
            foreach ($files as $f) $repo->addImage((int)$id, $uploader->image($f, 'products'), false);
            audit_log('product_add_images', 'product', (int)$id, 'Thêm ' . count($files) . ' ảnh sản phẩm');
            $this->redirect('/products/' . $id, 'success', 'Đã thêm ảnh vào thư viện.');
        } catch (\Throwable $e) {
            $this->redirect('/products/' . $id, 'danger', $e->getMessage());
        }
    }

    public function deleteImage(string $imageId): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        $img = $repo->removeImage((int)$imageId);
        if ($img) {
            (new UploadService())->delete($img['file_path']);
            audit_log('product_image_delete', 'product', (int)$img['product_id'], 'Xóa ảnh sản phẩm');
            $this->redirect('/products/' . (int)$img['product_id'], 'success', 'Đã xóa ảnh.');
        }
        $this->redirect('/products', 'danger', 'Không tìm thấy ảnh.');
    }

    public function setPrimaryImage(string $id, string $imageId): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        (new ProductRepository())->setPrimary((int)$id, (int)$imageId);
        $this->redirect('/products/' . $id, 'success', 'Đã đặt ảnh đại diện.');
    }

    public function toggle(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('products.manage')) $this->forbid();
        $repo = new ProductRepository();
        $p = $repo->find((int)$id);
        if (!$p) $this->notFound();
        $new = (int)$p['is_active'] ? 0 : 1;
        $this->db()->prepare("UPDATE products SET is_active = ? WHERE product_id = ?")->execute([$new, (int)$id]);
        audit_log('product_toggle', 'product', (int)$id, ($new ? 'Kích hoạt' : 'Ngừng') . ' sản phẩm ' . $p['sku']);
        $this->redirect('/products', 'success', $new ? 'Đã kích hoạt sản phẩm.' : 'Đã ngừng kinh doanh sản phẩm.');
    }

    public function apiLookup(): void
    {
        $code = Request::str('code');
        $p = (new ProductRepository())->findByBarcode($code);
        if (!$p) $this->json(['ok' => false, 'error' => 'Không tìm thấy sản phẩm với mã ' . $code], 404);
        $this->json(['ok' => true, 'product' => [
            'product_id' => (int)$p['product_id'], 'sku' => $p['sku'], 'product_name' => $p['product_name'],
            'unit' => $p['unit'], 'sale_price' => (float)$p['sale_price'], 'cost_price' => (float)$p['cost_price'],
            'image_path' => $p['image_path'], 'track_batch' => (int)$p['track_batch'], 'track_serial' => (int)$p['track_serial'], 'track_expiry' => (int)$p['track_expiry'],
        ]]);
    }

    public function apiLookupByCode(string $code): void
    {
        $p = (new ProductRepository())->findByBarcode(rawurldecode($code));
        if (!$p) $this->json(['ok' => false, 'error' => 'Không tìm thấy sản phẩm.'], 404);
        $this->json(['ok' => true, 'product' => $p]);
    }

    protected function collectInput(): array
    {
        return [
            'sku' => Request::str('sku'),
            'product_code' => Request::str('product_code'),
            'product_name' => Request::str('product_name'),
            'brand' => Request::str('brand'),
            'category_id' => Request::int('category_id'),
            'unit' => Request::str('unit', 'Cái') ?: 'Cái',
            'cost_price' => max(0, (float)Request::input('cost_price', 0)),
            'sale_price' => max(0, (float)Request::input('sale_price', 0)),
            'default_min_qty' => max(0, Request::int('default_min_qty')),
            'max_qty' => max(0, Request::int('max_qty')),
            'barcode' => Request::str('barcode'),
            'qr_code' => Request::str('qr_code') ?: null,
            'description' => Request::str('description'),
            'track_batch' => Request::post('track_batch') ? 1 : 0,
            'track_serial' => Request::post('track_serial') ? 1 : 0,
            'track_expiry' => Request::post('track_expiry') ? 1 : 0,
            'is_active' => Request::post('is_active', '1') ? 1 : 0,
        ];
    }

    protected function collectExtraImages(): array
    {
        $out = [];
        if (!empty($_FILES['images']) && is_array($_FILES['images']['name'])) {
            foreach ($_FILES['images']['name'] as $i => $name) {
                if (($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $out[] = [
                    'name' => $_FILES['images']['name'][$i], 'type' => $_FILES['images']['type'][$i],
                    'tmp_name' => $_FILES['images']['tmp_name'][$i], 'error' => $_FILES['images']['error'][$i],
                    'size' => $_FILES['images']['size'][$i],
                ];
            }
        }
        return $out;
    }
}
