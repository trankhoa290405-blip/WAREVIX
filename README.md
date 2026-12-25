# plt solutions — Advanced Enterprise WMS (v3.0)

Hệ thống quản lý kho doanh nghiệp: đa chi nhánh, đa kho, lô & serial, chữ ký số, kiểm kê, trả hàng, báo cáo và hỗ trợ khách hàng.

## Kiến trúc
- **MVC tùy chỉnh PHP 8.3** (`app/Core`, `app/Controllers`, `app/Repositories`, `app/Services`, `app/Middleware`, `app/Views`).
- **Front controller** `public/index.php` + `routes/web.php`, Apache DocumentRoot trỏ vào `public/`.
- **Tương thích ngược:** các trang legacy `*.php` (dashboard.php, products.php, inventory.php, inbound.php, outbound.php, transfers.php, reports.php, users.php, login.php...) vẫn hoạt động qua fallback trong `public/index.php`; `includes/auth.php` là shim nối trang cũ vào core mới.
- **Database:** MySQL 8, PDO prepared statements, transaction khi cập nhật tồn kho. Lưu thời gian UTC, hiển thị `Asia/Ho_Chi_Minh`.
- **Static assets:** `public/assets/css/style.css`, `public/assets/js/app.js` (Chart.js dashboard, signature pad canvas → PNG, barcode/QR scanner qua html5-qrcode, chat widget, export Excel SheetJS + CSV fallback).

## Chạy bằng Docker Compose (khuyến nghị)
Yêu cầu Docker Desktop. Tại thư mục `WarehouseManagement`:

```powershell
docker compose up -d --build
docker compose ps
```

Mở:
- Website: http://localhost:8080 (hoặc http://127.0.0.1:8080)
- phpMyAdmin: http://localhost:8081

Thông tin DB: host `mysql` (trong container PHP), port `3306`, database `warehouse_management`, user `wms_user` / `wms_local_password_change_me`, root `wms_root_password_change_me`.

Lệnh thường dùng:

```powershell
docker compose logs -f php      # log PHP/Apache
docker compose logs -f mysql    # log MySQL
docker compose down             # dừng, giữ nguyên dữ liệu
docker compose up -d            # khởi động lại
docker compose down -v          # XÓA volume database (mất dữ liệu)
```

Docker image PHP đã bật các extension `pdo_mysql`, `gd`, `zip`. File `database/warehouse_management.sql` chỉ tự import khi volume được tạo lần đầu; muốn reset phải xóa volume (mất dữ liệu) hoặc import thủ công qua phpMyAdmin.

## Chạy bằng XAMPP (tùy chọn)
1. Copy thư mục vào `C:\xampp\htdocs\`.
2. Start Apache + MySQL, import `database/warehouse_management.sql` qua phpMyAdmin.
3. Cấu hình `config/database.php` (mặc định `127.0.0.1`, user `root`, password rỗng) hoặc file `.env`.
4. Truy cập `http://localhost/WarehouseManagement/public/` (các URL `.php` cũ vẫn dùng được).

## Tài khoản demo
- Super Admin: `admin` / `password` (admin@pltsolutions.vn)
- Admin chi nhánh HCM: `admin_hcm` / `password`
- Nhân viên Nha Trang: `staff_nt` / `password`

Đổi mật khẩu demo ngay khi triển khai.

## Chức năng chính
- Dashboard 9 KPI, lọc theo khoảng thời gian và chi nhánh, biểu đồ nhập/xuất theo ngày, tồn theo danh mục, Top 5 nhập/xuất, cảnh báo tồn thấp, lô sắp hết hạn, hoạt động gần đây.
- Sản phẩm: ảnh chính bắt buộc, thư viện ảnh, barcode/QR, tồn min/max, cờ theo dõi lô/serial.
- Chi nhánh, kho (nhiều kho/chi nhánh), vị trí Zone → Rack → Shelf → Bin.
- Nhập kho: pending → approved → receiving → completed / rejected / cancelled; số lượng đặt/nhận/thiếu/hỏng, lô, hạn dùng, serial, chữ ký người giao & người nhận, đính kèm, timeline.
- Xuất kho: pending → approved → picking → ready_to_dispatch → dispatched → delivered → completed; hỗ trợ xuất trực tiếp, serial, chữ ký người nhận, giao thất bại.
- Điều chuyển kho: pending → approved → in_transit → received, chữ ký người xuất & người nhận.
- Kiểm kê: tạo phiếu theo kho, nhập số đếm, chênh lệch, duyệt điều chỉnh tồn.
- Trả hàng: restock hoặc scrap, duyệt → nhận → hoàn tất (cộng lại tồn cho hàng restock).
- Nhà cung cấp, khách hàng, danh mục.
- Báo cáo (11 loại) kèm xuất Excel và PDF (in).
- Hỗ trợ: chat widget + ticket `SUP-XXXXXX`, bot phản hồi tự động, chỉ người tạo và admin có quyền xem.
- Thông báo, nhật ký kiểm toán (audit log), quản lý người dùng & phân quyền chi tiết.
- Quét barcode/QR bằng camera, tìm sản phẩm theo mã.

## Phân quyền
- `super_admin`: toàn quyền, xem tất cả chi nhánh, có Branch Switcher.
- `branch_admin`, `staff`: giới hạn theo `branch_id`, quyền hiệu lực lấy từ cột `users.permissions` (JSON); nếu trống dùng mặc định trong `config/permissions.php`.

## Cấu trúc thư mục
```
app/Core/            Router, Controller, Database, Auth, Csrf, Request, View, Env, Logger, helpers
app/Controllers/     Dashboard, Auth, Products, Inventory, Inbound, Outbound, Transfers,
                     Stocktakes, Returns, Partners, Categories, Branches, Warehouses, Locations,
                     Reports, Users, Support, Notification, Audit
app/Middleware/      AuthMiddleware, GuestMiddleware, BranchContextMiddleware
app/Services/        StockService, UploadService
app/Repositories/    WarehouseRepository
app/Views/           layouts, dashboard, products, inventory, inbound, outbound, transfers,
                     stocktakes, returns, crud/*, reports, users, support, notifications, audit, errors
bootstrap/app.php    Khởi tạo app, config, timezone, autoload, error handler
config/              app.php, database.php, permissions.php
database/            warehouse_management.sql, migrate_v2.sql, backups/
public/              index.php (front controller), .htaccess, assets/
routes/web.php       Định nghĩa route MVC
*.php (root)         Trang legacy v2 được giữ lại qua fallback, includes/ shim
uploads/             ảnh sản phẩm, chữ ký, đính kèm
storage/logs/        php-error.log, app-YYYY-MM-DD.log
```

## Lưu ý bảo mật
- Không dùng tài khoản/mật khẩu demo trong môi trường thật; bật HTTPS và đặt mật khẩu DB mạnh.
- Mọi thao tác ghi đều kiểm tra CSRF và quyền; tồn kho cập nhật trong transaction; audit log chỉ ghi thêm.
- Cấu hình backup định kỳ cho MySQL và thư mục `uploads/`.
