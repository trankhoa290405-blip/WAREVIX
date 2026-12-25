<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;

/**
 * Master data controllers for categories, branches, suppliers, customers.
 * Kept in one file-external class set? Each class lives in its own file below.
 */
class CategoriesController extends Controller
{
    public function index(): void
    {
        if (!Auth::hasPermission('partners.manage')) $this->forbid();
        $rows = $this->db()->query("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.category_id) AS product_count
                                    FROM categories c ORDER BY c.category_name")->fetchAll();
        $this->view('crud/categories', ['pageTitle' => 'Danh mục sản phẩm', 'rows' => $rows, 'canManage' => true]);
    }

    public function store(): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage')) $this->forbid();
        try {
            $name = Request::str('category_name');
            $desc = Request::str('description');
            if ($name === '') throw new \RuntimeException('Tên danh mục không được để trống.');
            $st = $this->db()->prepare("INSERT INTO categories (category_name, description) VALUES (?, ?)");
            $st->execute([$name, $desc ?: null]);
            audit_log('category_create', 'category', (int)$this->db()->lastInsertId(), 'Thêm danh mục ' . $name);
            $this->redirect('/categories', 'success', 'Đã thêm danh mục.');
        } catch (\Throwable $e) {
            $this->redirect('/categories', 'danger', 'Không thể thêm danh mục: ' . $e->getMessage());
        }
    }

    public function update(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage')) $this->forbid();
        try {
            $name = Request::str('category_name');
            if ($name === '') throw new \RuntimeException('Tên danh mục không được để trống.');
            $this->db()->prepare("UPDATE categories SET category_name = ?, description = ? WHERE category_id = ?")
                ->execute([$name, Request::str('description') ?: null, (int)$id]);
            audit_log('category_update', 'category', (int)$id, 'Cập nhật danh mục ' . $name);
            $this->redirect('/categories', 'success', 'Đã cập nhật danh mục.');
        } catch (\Throwable $e) {
            $this->redirect('/categories', 'danger', 'Không thể cập nhật danh mục: ' . $e->getMessage());
        }
    }

    public function delete(string $id): void
    {
        $this->requirePost();
        if (!Auth::hasPermission('partners.manage')) $this->forbid();
        $st = $this->db()->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $st->execute([(int)$id]);
        if ((int)$st->fetchColumn() > 0) {
            $this->redirect('/categories', 'danger', 'Không thể xóa danh mục đang có sản phẩm.');
        }
        $this->db()->prepare("DELETE FROM categories WHERE category_id = ?")->execute([(int)$id]);
        audit_log('category_delete', 'category', (int)$id, 'Xóa danh mục');
        $this->redirect('/categories', 'success', 'Đã xóa danh mục.');
    }
}
