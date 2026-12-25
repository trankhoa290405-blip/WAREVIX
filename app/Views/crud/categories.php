<?php $canManage = $canManage ?? false; ?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Danh mục sản phẩm</h1>
    <p class="wms-page-sub">Nhóm sản phẩm dùng để phân loại và thống kê tồn kho.</p>
  </div>
  <?php if ($canManage): ?>
  <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg me-1"></i>Thêm danh mục</button>
  <?php endif; ?>
</div>

<div class="wms-card">
  <div class="table-responsive">
    <table class="table wms-table" id="categoriesTable">
      <thead><tr><th>Mã</th><th>Tên danh mục</th><th>Mô tả</th><th class="text-center">Sản phẩm</th><th>Ngày tạo</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="fw-semibold">#<?= (int)$r['category_id'] ?></td>
          <td class="fw-semibold"><?= e($r['category_name']) ?></td>
          <td class="text-secondary"><?= e($r['description'] ?: '—') ?></td>
          <td class="text-center"><span class="wms-badge badge-soft-primary"><?= (int)$r['product_count'] ?></span></td>
          <td class="small text-secondary"><?= e(format_datetime($r['created_at'])) ?></td>
          <td class="text-end text-nowrap">
            <?php if ($canManage): ?>
              <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= (int)$r['category_id'] ?>"><i class="bi bi-pencil"></i></button>
              <form method="post" action="/categories/<?= (int)$r['category_id'] ?>/delete" class="d-inline" onsubmit="return confirm('Xóa danh mục này?')">
                <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-secondary py-4">Chưa có danh mục.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($canManage): foreach ($rows as $r): ?>
<div class="modal fade" id="editModal<?= (int)$r['category_id'] ?>" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/categories/<?= (int)$r['category_id'] ?>/update">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Sửa danh mục</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-3"><label class="form-label fw-medium">Tên danh mục *</label><input class="form-control" name="category_name" value="<?= e($r['category_name']) ?>" required></div>
    <div class="mb-0"><label class="form-label fw-medium">Mô tả</label><textarea class="form-control" name="description" rows="2"><?= e($r['description'] ?? '') ?></textarea></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Lưu</button></div>
</form></div></div>
<?php endforeach; ?>

<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/categories">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Thêm danh mục</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-3"><label class="form-label fw-medium">Tên danh mục *</label><input class="form-control" name="category_name" required></div>
    <div class="mb-0"><label class="form-label fw-medium">Mô tả</label><textarea class="form-control" name="description" rows="2"></textarea></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Thêm</button></div>
</form></div></div>
<?php endif; ?>
