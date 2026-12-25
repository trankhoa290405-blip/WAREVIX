<?php
use App\Core\Auth;
use App\Core\Database;
$tabs = ['stock' => 'Tồn kho hiện tại', 'movements' => 'Biến động', 'batches' => 'Lô hàng', 'expiring' => 'Sắp hết hạn ≤30 ngày'];
$statusLabels = ['low' => 'Dưới tối thiểu', 'out' => 'Hết kho', 'over' => 'Vượt tối đa'];
$movementTypes = ['inbound' => 'Nhập kho', 'outbound' => 'Xuất kho', 'transfer_out' => 'Chuyển đi', 'transfer_in' => 'Chuyển đến', 'adjustment' => 'Điều chỉnh', 'return' => 'Trả hàng', 'stocktake' => 'Kiểm kê'];
$tabUrl = function (string $t) {
    $qs = $_GET; $qs['tab'] = $t; unset($qs['status']);
    return '/inventory?' . http_build_query($qs);
};
$branchList = [];
if (Auth::isSuperAdmin()) { try { $branchList = Database::pdo()->query("SELECT branch_id, branch_name FROM branches WHERE is_active = 1 ORDER BY branch_name")->fetchAll(); } catch (\Throwable) {} }
?>
<div class="wms-page-header">
  <div>
    <h1 class="wms-page-title">Tồn kho</h1>
    <p class="wms-page-sub">Theo dõi tồn kho theo chi nhánh/kho, biến động, lô hàng và hạn sử dụng.</p>
  </div>
  <?php if ($canAdjust): ?><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#adjustModal"><i class="bi bi-sliders me-1"></i>Điều chỉnh tồn kho</button><?php endif; ?>
</div>

<div class="wms-filter-pills mb-3">
  <?php foreach ($tabs as $tk => $tl): ?><a href="<?= e($tabUrl($tk)) ?>" class="wms-pill <?= $tab === $tk ? 'active' : '' ?>"><?= e($tl) ?></a><?php endforeach; ?>
</div>

<?php if ($tab === 'stock'): ?>
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/inventory">
    <input type="hidden" name="tab" value="stock">
    <div class="col-md-3"><label class="form-label small fw-medium">Tìm kiếm</label><input class="form-control" name="q" value="<?= e($filters['q']) ?>" placeholder="SKU, tên SP, barcode..."></div>
    <div class="col-md-2"><label class="form-label small fw-medium">Kho</label>
      <select class="form-select" name="warehouse_id">
        <option value="0">Tất cả kho</option>
        <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>" <?= (int)$filters['warehouse_id'] === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= e($w['warehouse_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><label class="form-label small fw-medium">Danh mục</label>
      <select class="form-select" name="category_id">
        <option value="0">Tất cả</option>
        <?php foreach ($categories as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= (int)$filters['category_id'] === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><label class="form-label small fw-medium">Trạng thái</label>
      <select class="form-select" name="status">
        <option value="">Tất cả</option>
        <?php foreach ($statusLabels as $sk => $sl): ?><option value="<?= $sk ?>" <?= $filters['status'] === $sk ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto"><button class="btn btn-primary">Lọc</button> <a href="/inventory" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>

<div class="wms-card">
  <div class="wms-card-header">
    <h5 class="wms-card-title">Tồn kho hiện tại <span class="text-secondary fw-normal ms-1">(<?= count($rows) ?>)</span></h5>
    <button class="btn btn-sm btn-outline-secondary" onclick="wmsExportTable('inventoryTable','ton-kho')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
  </div>
  <div class="table-responsive">
    <table class="table wms-table" id="inventoryTable">
      <thead><tr><th>Sản phẩm</th><th>Danh mục</th><th>Chi nhánh</th><th>Kho</th><th>Vị trí</th><th class="text-end">Tồn</th><th class="text-end">Đã giữ</th><th class="text-end">Khả dụng</th><th class="text-end">Min</th><th class="text-end">Max</th><th>Trạng thái</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $avail = (int)$r['quantity'] - (int)$r['reserved_quantity']; ?>
        <tr>
          <td>
            <div class="d-flex align-items-center gap-2">
              <?php if (!empty($r['image_path'])): ?><img src="/<?= e($r['image_path']) ?>" class="wms-thumb" alt=""><?php endif; ?>
              <div>
                <a href="/products/<?= (int)$r['product_id'] ?>" class="fw-semibold text-decoration-none"><?= e($r['product_name']) ?></a>
                <div class="small text-secondary"><?= e($r['sku']) ?> · <?= e($r['barcode'] ?? '') ?></div>
              </div>
            </div>
          </td>
          <td><?= e($r['category_name'] ?? '—') ?></td>
          <td><?= e($r['branch_name']) ?></td>
          <td><?= e($r['warehouse_name'] ?? '—') ?></td>
          <td class="small"><?= e($r['location_code'] ?? '—') ?></td>
          <td class="text-end fw-semibold"><?= format_number($r['quantity']) ?> <span class="text-secondary small"><?= e($r['unit']) ?></span></td>
          <td class="text-end"><?= format_number($r['reserved_quantity']) ?></td>
          <td class="text-end fw-semibold <?= $avail <= 0 ? 'text-danger' : '' ?>"><?= format_number($avail) ?></td>
          <td class="text-end"><?= format_number($r['min_quantity']) ?></td>
          <td class="text-end"><?= format_number($r['max_qty']) ?></td>
          <td>
            <?php if ((int)$r['quantity'] === 0): ?><span class="wms-badge badge-soft-danger">Hết kho</span>
            <?php elseif ((int)$r['quantity'] <= (int)$r['min_quantity']): ?><span class="wms-badge badge-soft-warning">Dưới tối thiểu</span>
            <?php elseif ((int)$r['max_qty'] > 0 && (int)$r['quantity'] > (int)$r['max_qty']): ?><span class="wms-badge badge-soft-purple">Vượt tối đa</span>
            <?php else: ?><span class="wms-badge badge-soft-success">Bình thường</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="11" class="text-center text-secondary py-4">Không có dữ liệu tồn kho phù hợp.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php elseif ($tab === 'movements'): ?>
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/inventory">
    <input type="hidden" name="tab" value="movements">
    <div class="col-md-3"><label class="form-label small fw-medium">Sản phẩm</label>
      <select class="form-select" name="product_id">
        <option value="0">Tất cả sản phẩm</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" <?= (int)($filters['product_id'] ?? 0) === (int)$p['product_id'] ? 'selected' : '' ?>><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><label class="form-label small fw-medium">Loại</label>
      <select class="form-select" name="type">
        <option value="">Tất cả</option>
        <?php foreach ($movementTypes as $mk => $ml): ?><option value="<?= $mk ?>" <?= $filters['type'] === $mk ? 'selected' : '' ?>><?= e($ml) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2"><label class="form-label small fw-medium">Từ ngày</label><input type="date" class="form-control" name="from" value="<?= e($filters['from']) ?>"></div>
    <div class="col-md-2"><label class="form-label small fw-medium">Đến ngày</label><input type="date" class="form-control" name="to" value="<?= e($filters['to']) ?>"></div>
    <div class="col-auto"><button class="btn btn-primary">Lọc</button> <a href="/inventory?tab=movements" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>
<div class="wms-card">
  <div class="wms-card-header">
    <h5 class="wms-card-title">Biến động tồn kho <span class="text-secondary fw-normal ms-1">(<?= count($movements) ?>)</span></h5>
    <button class="btn btn-sm btn-outline-secondary" onclick="wmsExportTable('movementsTable','bien-dong-ton-kho')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
  </div>
  <div class="table-responsive">
    <table class="table wms-table" id="movementsTable">
      <thead><tr><th>Thời gian</th><th>Sản phẩm</th><th>Loại</th><th>Chi nhánh</th><th class="text-end">Thay đổi</th><th class="text-end">Trước → Sau</th><th>Chứng từ</th><th>Lý do</th><th>Người thực hiện</th></tr></thead>
      <tbody>
      <?php foreach ($movements as $m): $meta = movement_type_meta($m['movement_type']); ?>
        <tr>
          <td class="small text-nowrap"><?= e(format_datetime($m['created_at'])) ?></td>
          <td><div class="fw-semibold small"><?= e($m['product_name']) ?></div><div class="small text-secondary"><?= e($m['sku']) ?></div></td>
          <td><span class="wms-badge <?= e($meta['class']) ?>"><?= e($meta['label']) ?></span></td>
          <td><?= e($m['branch_name']) ?></td>
          <td class="text-end fw-semibold <?= (int)$m['quantity_change'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$m['quantity_change'] > 0 ? '+' : '' ?><?= format_number($m['quantity_change']) ?></td>
          <td class="text-end small"><?= format_number($m['quantity_before']) ?> → <?= format_number($m['quantity_after']) ?></td>
          <td class="small"><?= e($m['ref_code'] ?? '—') ?></td>
          <td class="small text-secondary"><?= e($m['reason'] ?? '') ?></td>
          <td class="small"><?= e($m['user_name'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$movements): ?><tr><td colspan="9" class="text-center text-secondary py-4">Chưa có biến động.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php else: ?>
<div class="wms-card p-3 mb-3">
  <form class="row g-2 align-items-end" method="get" action="/inventory">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="col-md-4"><label class="form-label small fw-medium">Sản phẩm</label>
      <select class="form-select" name="product_id">
        <option value="0">Tất cả sản phẩm</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>" <?= (int)($filters['product_id'] ?? 0) === (int)$p['product_id'] ? 'selected' : '' ?>><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-auto"><button class="btn btn-primary">Lọc</button> <a href="/inventory?tab=<?= e($tab) ?>" class="btn btn-light">Đặt lại</a></div>
  </form>
</div>
<div class="wms-card">
  <div class="wms-card-header">
    <h5 class="wms-card-title"><?= $tab === 'expiring' ? 'Lô hàng sắp hết hạn (≤30 ngày)' : 'Lô hàng còn tồn' ?> <span class="text-secondary fw-normal ms-1">(<?= count($batches) ?>)</span></h5>
    <button class="btn btn-sm btn-outline-secondary" onclick="wmsExportTable('batchesTable','lo-hang')"><i class="bi bi-file-earmark-excel me-1"></i>Xuất Excel</button>
  </div>
  <div class="table-responsive">
    <table class="table wms-table" id="batchesTable">
      <thead><tr><th>Số lô</th><th>Sản phẩm</th><th>Chi nhánh</th><th>Kho</th><th>NSX</th><th>HSD</th><th class="text-end">Còn lại</th><th>Tình trạng</th></tr></thead>
      <tbody>
      <?php foreach ($batches as $b): $days = $b['days_to_expiry'] !== null ? (int)$b['days_to_expiry'] : null; ?>
        <tr>
          <td class="fw-semibold"><?= e($b['batch_number']) ?></td>
          <td><a href="/products/<?= (int)$b['product_id'] ?>" class="fw-semibold text-decoration-none"><?= e($b['product_name']) ?></a><div class="small text-secondary"><?= e($b['sku']) ?></div></td>
          <td><?= e($b['branch_name']) ?></td>
          <td><?= e($b['warehouse_name'] ?? '—') ?></td>
          <td class="small"><?= e(format_date($b['manufacture_date'])) ?></td>
          <td class="small"><?= e(format_date($b['expiry_date'])) ?></td>
          <td class="text-end fw-semibold"><?= format_number($b['quantity']) ?> <span class="text-secondary small"><?= e($b['unit']) ?></span></td>
          <td>
            <?php if ($days === null): ?><span class="wms-badge badge-soft-slate">Không HSD</span>
            <?php elseif ($days < 0): ?><span class="wms-badge badge-soft-danger">Quá hạn <?= abs($days) ?> ngày</span>
            <?php elseif ($days <= 30): ?><span class="wms-badge badge-soft-warning">Còn <?= $days ?> ngày</span>
            <?php else: ?><span class="wms-badge badge-soft-success">Còn <?= $days ?> ngày</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$batches): ?><tr><td colspan="8" class="text-center text-secondary py-4">Không có lô hàng nào.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if ($canAdjust): ?>
<div class="modal fade" id="adjustModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content wms-modal" method="post" action="/inventory/adjust">
  <?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title"><i class="bi bi-sliders me-2 text-primary"></i>Điều chỉnh tồn kho</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body row g-3">
    <div class="col-12"><label class="form-label fw-medium">Sản phẩm *</label>
      <select class="form-select" name="product_id" required>
        <option value="">— Chọn sản phẩm —</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['product_id'] ?>"><?= e($p['sku'] . ' — ' . $p['product_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-12"><label class="form-label fw-medium">Chi nhánh *</label>
      <?php if (Auth::isSuperAdmin()): ?>
        <select class="form-select" name="branch_id" required>
          <?php foreach ($branchList as $b): ?><option value="<?= (int)$b['branch_id'] ?>" <?= (int)$activeBranchId === (int)$b['branch_id'] ? 'selected' : '' ?>><?= e($b['branch_name']) ?></option><?php endforeach; ?>
        </select>
      <?php else: ?>
        <input class="form-control" value="<?= e(Auth::activeBranchLabel()) ?>" disabled>
        <input type="hidden" name="branch_id" value="<?= (int)(Auth::userBranchId() ?: $activeBranchId) ?>">
      <?php endif; ?>
    </div>
    <div class="col-12"><label class="form-label fw-medium">Số lượng tồn mới *</label><input type="number" min="0" class="form-control" name="new_quantity" required></div>
    <div class="col-12"><label class="form-label fw-medium">Lý do điều chỉnh *</label><textarea class="form-control" name="reason" rows="2" required placeholder="VD: Kiểm kê định kỳ, hư hỏng, mất mát..."></textarea></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary">Xác nhận điều chỉnh</button></div>
</form></div></div>
<?php endif; ?>
