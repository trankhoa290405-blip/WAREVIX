USE warehouse_management;

-- Helper procedure for safe idempotent column additions in MySQL 8.4
DROP PROCEDURE IF EXISTS add_col_if_missing;
DELIMITER $$
CREATE PROCEDURE add_col_if_missing(IN tbl VARCHAR(64), IN col VARCHAR(64), IN def TEXT)
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tbl AND COLUMN_NAME = col
  ) THEN
    SET @sql = CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN `', col, '` ', def);
    PREPARE stmt FROM @sql;
    EXECUTE stmt;
    DEALLOCATE PREPARE stmt;
  END IF;
END$$
DELIMITER ;

CALL add_col_if_missing('branches', 'manager_name', 'VARCHAR(120) NULL AFTER address');
CALL add_col_if_missing('branches', 'phone', 'VARCHAR(30) NULL AFTER manager_name');

CALL add_col_if_missing('users', 'email', 'VARCHAR(120) NULL AFTER full_name');
CALL add_col_if_missing('users', 'phone', 'VARCHAR(30) NULL AFTER email');
CALL add_col_if_missing('users', 'permissions', 'TEXT NULL AFTER role');
CALL add_col_if_missing('users', 'last_login_at', 'DATETIME NULL AFTER is_active');

CALL add_col_if_missing('categories', 'description', 'VARCHAR(255) NULL AFTER category_name');
CALL add_col_if_missing('categories', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER description');
CALL add_col_if_missing('categories', 'created_at', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP');

CALL add_col_if_missing('products', 'cost_price', 'DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER unit');
CALL add_col_if_missing('products', 'sale_price', 'DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER cost_price');
CALL add_col_if_missing('products', 'default_min_qty', 'INT NOT NULL DEFAULT 0 AFTER sale_price');
CALL add_col_if_missing('products', 'image_path', 'VARCHAR(255) NULL AFTER default_min_qty');

DROP PROCEDURE IF EXISTS add_col_if_missing;

CREATE TABLE IF NOT EXISTS suppliers (
  supplier_id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_code VARCHAR(30) NOT NULL UNIQUE,
  company_name VARCHAR(160) NOT NULL,
  contact_name VARCHAR(120) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(120) NULL,
  address VARCHAR(255) NULL,
  note TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
  customer_id INT AUTO_INCREMENT PRIMARY KEY,
  customer_code VARCHAR(30) NOT NULL UNIQUE,
  customer_name VARCHAR(160) NOT NULL,
  contact_name VARCHAR(120) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(120) NULL,
  address VARCHAR(255) NULL,
  note TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inbound_orders (
  inbound_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  order_code VARCHAR(40) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  supplier_id INT NULL,
  order_date DATE NOT NULL,
  status ENUM('draft','pending','completed','cancelled') NOT NULL DEFAULT 'draft',
  total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  note TEXT NULL,
  created_by INT NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_inbound_branch_date (branch_id, order_date),
  KEY idx_inbound_status (status),
  CONSTRAINT fk_inbound_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id),
  CONSTRAINT fk_inbound_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id),
  CONSTRAINT fk_inbound_creator FOREIGN KEY (created_by) REFERENCES users(user_id),
  CONSTRAINT fk_inbound_approver FOREIGN KEY (approved_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inbound_items (
  item_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  inbound_id BIGINT NOT NULL,
  product_id BIGINT NOT NULL,
  quantity INT NOT NULL,
  unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(15,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_inbound_items_order FOREIGN KEY (inbound_id) REFERENCES inbound_orders(inbound_id) ON DELETE CASCADE,
  CONSTRAINT fk_inbound_items_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT chk_inbound_qty CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS outbound_orders (
  outbound_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  order_code VARCHAR(40) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  customer_id INT NULL,
  order_date DATE NOT NULL,
  status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft',
  total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
  note TEXT NULL,
  created_by INT NULL,
  completed_by INT NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_outbound_branch_date (branch_id, order_date),
  KEY idx_outbound_status (status),
  CONSTRAINT fk_outbound_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id),
  CONSTRAINT fk_outbound_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
  CONSTRAINT fk_outbound_creator FOREIGN KEY (created_by) REFERENCES users(user_id),
  CONSTRAINT fk_outbound_completer FOREIGN KEY (completed_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS outbound_items (
  item_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  outbound_id BIGINT NOT NULL,
  product_id BIGINT NOT NULL,
  quantity INT NOT NULL,
  unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(15,2) NOT NULL DEFAULT 0,
  CONSTRAINT fk_outbound_items_order FOREIGN KEY (outbound_id) REFERENCES outbound_orders(outbound_id) ON DELETE CASCADE,
  CONSTRAINT fk_outbound_items_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT chk_outbound_qty CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transfer_orders (
  transfer_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  transfer_code VARCHAR(40) NOT NULL UNIQUE,
  from_branch_id INT NOT NULL,
  to_branch_id INT NOT NULL,
  transfer_date DATE NOT NULL,
  status ENUM('draft','in_transit','received','cancelled') NOT NULL DEFAULT 'draft',
  note TEXT NULL,
  created_by INT NULL,
  dispatched_by INT NULL,
  dispatched_at DATETIME NULL,
  received_by INT NULL,
  received_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_transfer_branches (from_branch_id, to_branch_id),
  KEY idx_transfer_status (status),
  CONSTRAINT fk_transfer_from FOREIGN KEY (from_branch_id) REFERENCES branches(branch_id),
  CONSTRAINT fk_transfer_to FOREIGN KEY (to_branch_id) REFERENCES branches(branch_id),
  CONSTRAINT fk_transfer_creator FOREIGN KEY (created_by) REFERENCES users(user_id),
  CONSTRAINT fk_transfer_dispatcher FOREIGN KEY (dispatched_by) REFERENCES users(user_id),
  CONSTRAINT fk_transfer_receiver FOREIGN KEY (received_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transfer_items (
  item_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  transfer_id BIGINT NOT NULL,
  product_id BIGINT NOT NULL,
  quantity INT NOT NULL,
  CONSTRAINT fk_transfer_items_order FOREIGN KEY (transfer_id) REFERENCES transfer_orders(transfer_id) ON DELETE CASCADE,
  CONSTRAINT fk_transfer_items_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT chk_transfer_qty CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inventory_movements (
  movement_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT NOT NULL,
  branch_id INT NOT NULL,
  movement_type ENUM('inbound','outbound','transfer_out','transfer_in','adjustment') NOT NULL,
  quantity_change INT NOT NULL,
  quantity_before INT NOT NULL,
  quantity_after INT NOT NULL,
  ref_type VARCHAR(30) NULL,
  ref_id BIGINT NULL,
  ref_code VARCHAR(40) NULL,
  reason VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mov_product_branch (product_id, branch_id),
  KEY idx_mov_created (created_at),
  KEY idx_mov_type (movement_type),
  CONSTRAINT fk_mov_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT fk_mov_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id),
  CONSTRAINT fk_mov_user FOREIGN KEY (created_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

-- Enrich existing branches & users
UPDATE branches SET address='Số 123 Nguyễn Thị Minh Khai, Quận 3, TP. HCM', manager_name='Nguyễn Minh Tuấn', phone='0901 234 567' WHERE branch_code='HCM' AND (manager_name IS NULL OR manager_name='');
UPDATE branches SET address='Số 45 Lê Thánh Tôn, TP. Nha Trang, Khánh Hòa', manager_name='Trần Thị Hoa', phone='0902 345 678' WHERE branch_code='NT' AND (manager_name IS NULL OR manager_name='');
UPDATE branches SET address='Số 88 Duy Tân, Cầu Giấy, Hà Nội', manager_name='Lê Văn Dũng', phone='0903 456 789' WHERE branch_code='HN' AND (manager_name IS NULL OR manager_name='');

UPDATE users SET email='admin@pltsolutions.vn', phone='0900 000 001' WHERE username='admin' AND email IS NULL;
UPDATE users SET email='tuan.nm@pltsolutions.vn', phone='0901 234 567', full_name='Nguyễn Minh Tuấn', permissions='["inventory.view","inventory.adjust","inbound.create","inbound.approve","outbound.create","transfer.create","transfer.receive","reports.view"]' WHERE username='admin_hcm' AND permissions IS NULL;
UPDATE users SET email='ha.pt@pltsolutions.vn', phone='0902 888 999', full_name='Phạm Thu Hà', permissions='["inventory.view","inbound.create","outbound.create","transfer.receive"]' WHERE username='staff_nt' AND permissions IS NULL;

-- Enrich categories
UPDATE categories SET description='Laptop, màn hình, thiết bị máy tính và điện tử' WHERE category_name='Điện tử' AND description IS NULL;
UPDATE categories SET description='Chuột, bàn phím, tai nghe, cáp sạc và phụ kiện CNTT' WHERE category_name='Phụ kiện' AND description IS NULL;
UPDATE categories SET description='Giấy in, mực in, thiết bị phục vụ văn phòng' WHERE category_name='Văn phòng phẩm' AND description IS NULL;
INSERT IGNORE INTO categories (category_name, description) VALUES ('Thiết bị mạng','Router, switch, wifi access point');

-- Enrich existing products
UPDATE products SET product_name='Laptop Dell Inspiron 15 3520', cost_price=13500000, sale_price=15900000, default_min_qty=10, description='CPU Intel Core i5-1235U, RAM 16GB, SSD 512GB' WHERE sku='LAP-DELL-001' AND cost_price=0;
UPDATE products SET product_name='Chuột Logitech MX Master 3S', cost_price=1850000, sale_price=2390000, default_min_qty=20, description='Chuột không dây Bluetooth, cảm biến 8000 DPI' WHERE sku='MOU-LOG-001' AND cost_price=0;
UPDATE products SET product_name='Bàn phím cơ Keychron K2 Pro', cost_price=1650000, sale_price=2190000, default_min_qty=15, description='Switch Brown, LED RGB, kết nối không dây' WHERE sku='KEY-001' AND cost_price=0;

-- Insert additional products if missing
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'MON-LG-027','Màn hình LG UltraWide 27" IPS',category_id,'Cái',4200000,5290000,8,'Độ phân giải 2K, 75Hz, cổng USB-C' FROM categories WHERE category_name='Điện tử' LIMIT 1;
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'SSD-SAM-1TB','Ổ cứng SSD Samsung 980 Pro 1TB',category_id,'Cái',1950000,2490000,12,'PCIe 4.0 NVMe M.2 tốc độ đọc 7000MB/s' FROM categories WHERE category_name='Điện tử' LIMIT 1;
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'ROU-TPL-AX','Router Wi-Fi 6 TP-Link Archer AX55',category_id,'Cái',1150000,1590000,10,'Băng tần kép AX3000, 4 anten công suất cao' FROM categories WHERE category_name='Thiết bị mạng' LIMIT 1;
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'PAP-DOU-A4','Giấy in Double A A4 80gsm',category_id,'Ream',72000,89000,50,'500 tờ/ream, giấy trắng mịn ít kẹt giấy' FROM categories WHERE category_name='Văn phòng phẩm' LIMIT 1;
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'TON-HP-076','Hộp mực in HP 76A Black',category_id,'Hộp',1250000,1650000,10,'Dùng cho máy in HP LaserJet Pro M404/M428' FROM categories WHERE category_name='Văn phòng phẩm' LIMIT 1;
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'HUB-UG-07','Hub chuyển đổi Ugreen USB-C 7-in-1',category_id,'Cái',580000,790000,15,'HDMI 4K, 3xUSB 3.0, SD/TF, PD 100W' FROM categories WHERE category_name='Phụ kiện' LIMIT 1;
INSERT IGNORE INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description)
SELECT 'SWI-CIS-08','Switch Cisco CBS110 8-Port Gigabit',category_id,'Cái',980000,1350000,6,'Unmanaged switch vỏ kim loại, tiết kiệm điện' FROM categories WHERE category_name='Thiết bị mạng' LIMIT 1;

-- Ensure inventory rows exist for new products with realistic numbers
INSERT IGNORE INTO inventory (product_id, branch_id, quantity, min_quantity)
SELECT p.product_id, b.branch_id,
  CASE
    WHEN p.sku='MON-LG-027' AND b.branch_code='HCM' THEN 6
    WHEN p.sku='MON-LG-027' AND b.branch_code='NT' THEN 14
    WHEN p.sku='MON-LG-027' AND b.branch_code='HN' THEN 0
    WHEN p.sku='SSD-SAM-1TB' AND b.branch_code='HCM' THEN 45
    WHEN p.sku='SSD-SAM-1TB' AND b.branch_code='NT' THEN 4
    WHEN p.sku='SSD-SAM-1TB' AND b.branch_code='HN' THEN 28
    WHEN p.sku='ROU-TPL-AX' AND b.branch_code='HCM' THEN 32
    WHEN p.sku='ROU-TPL-AX' AND b.branch_code='NT' THEN 18
    WHEN p.sku='ROU-TPL-AX' AND b.branch_code='HN' THEN 3
    WHEN p.sku='PAP-DOU-A4' AND b.branch_code='HCM' THEN 320
    WHEN p.sku='PAP-DOU-A4' AND b.branch_code='NT' THEN 180
    WHEN p.sku='PAP-DOU-A4' AND b.branch_code='HN' THEN 240
    WHEN p.sku='TON-HP-076' AND b.branch_code='HCM' THEN 5
    WHEN p.sku='TON-HP-076' AND b.branch_code='NT' THEN 16
    WHEN p.sku='TON-HP-076' AND b.branch_code='HN' THEN 12
    WHEN p.sku='HUB-UG-07' AND b.branch_code='HCM' THEN 64
    WHEN p.sku='HUB-UG-07' AND b.branch_code='NT' THEN 22
    WHEN p.sku='HUB-UG-07' AND b.branch_code='HN' THEN 0
    WHEN p.sku='SWI-CIS-08' AND b.branch_code='HCM' THEN 15
    WHEN p.sku='SWI-CIS-08' AND b.branch_code='NT' THEN 8
    WHEN p.sku='SWI-CIS-08' AND b.branch_code='HN' THEN 11
    ELSE 0
  END,
  CASE
    WHEN p.sku='MON-LG-027' THEN 8
    WHEN p.sku='SSD-SAM-1TB' THEN 10
    WHEN p.sku='ROU-TPL-AX' THEN 8
    WHEN p.sku='PAP-DOU-A4' THEN 50
    WHEN p.sku='TON-HP-076' THEN 10
    WHEN p.sku='HUB-UG-07' THEN 12
    WHEN p.sku='SWI-CIS-08' THEN 6
    ELSE 0
  END
FROM products p CROSS JOIN branches b;

-- Seed Suppliers
INSERT IGNORE INTO suppliers (supplier_code, company_name, contact_name, phone, email, address) VALUES
('NCC-001','Công ty TNHH Phân phối Công nghệ FPT','Trần Hoàng Nam','028 7300 1111','sales@fptdist.vn','Lô T2, Đường D1, Khu CNC, TP. Thủ Đức, HCM'),
('NCC-002','Công ty Cổ phần Digiworld Việt Nam','Nguyễn Lan Anh','028 3929 0059','b2b@dgw.com.vn','195-197 Nguyễn Thái Bình, Quận 1, TP. HCM'),
('NCC-003','Văn phòng phẩm Thiên Long Group','Lê Quốc Bảo','028 3750 5555','daily@thienlong.vn','KCN Tân Tạo, Bình Tân, TP. HCM');

-- Seed Customers
INSERT IGNORE INTO customers (customer_code, customer_name, contact_name, phone, email, address) VALUES
('KH-001','Công ty TNHH Phần mềm TMA Solutions','Vũ Đức Minh','028 3997 8000','procurement@tmasolutions.vn','Công viên Phần mềm Quang Trung, Q.12, HCM'),
('KH-002','Chuỗi Cửa hàng GearZone Việt Nam','Đỗ Thị Mai','0909 555 222','order@gearzone.vn','240 Cách Mạng Tháng 8, Q.3, TP. HCM'),
('KH-003','Khách sạn Vinpearl Resort Nha Trang','Phan Thanh Tùng','0258 359 8188','it@vinpearl-nt.vn','Đảo Hòn Tre, TP. Nha Trang, Khánh Hòa'),
('KH-004','Tập đoàn Công nghệ Viettel Digital','Hoàng Anh Tú','024 6255 6789','supply@vietteldigital.vn','Tầng 12, Keangnam Landmark, Hà Nội');

-- Seed Inbound Orders only if table empty
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at)
SELECT 'PN-20261015-0001',1,1,'2026-10-15','completed',405000000,'Nhập lô Laptop Dell quý 4',2,1,'2026-10-15 14:20:00'
WHERE NOT EXISTS (SELECT 1 FROM inbound_orders WHERE order_code='PN-20261015-0001');
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at)
SELECT 'PN-20261108-0002',1,2,'2026-11-08','completed',185250000,'Nhập phụ kiện Logitech & Keychron',2,1,'2026-11-08 10:05:00'
WHERE NOT EXISTS (SELECT 1 FROM inbound_orders WHERE order_code='PN-20261108-0002');
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at)
SELECT 'PN-20261122-0003',2,3,'2026-11-22','completed',25460000,'Nhập giấy in và mực HP định kỳ',3,1,'2026-11-22 16:30:00'
WHERE NOT EXISTS (SELECT 1 FROM inbound_orders WHERE order_code='PN-20261122-0003');
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at)
SELECT 'PN-20261205-0004',3,1,'2026-12-05','completed',142500000,'Bổ sung màn hình và SSD kho Hà Nội',1,1,'2026-12-05 09:45:00'
WHERE NOT EXISTS (SELECT 1 FROM inbound_orders WHERE order_code='PN-20261205-0004');
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at)
SELECT 'PN-20261218-0005',1,2,'2026-12-18','pending',55750000,'Chờ duyệt nhập thêm màn hình LG & mực HP',2,NULL,NULL
WHERE NOT EXISTS (SELECT 1 FROM inbound_orders WHERE order_code='PN-20261218-0005');
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at)
SELECT 'PN-20261221-0006',2,1,'2026-12-21','draft',39000000,'Dự kiến nhập SSD Samsung cuối tháng',3,NULL,NULL
WHERE NOT EXISTS (SELECT 1 FROM inbound_orders WHERE order_code='PN-20261221-0006');

-- Seed inbound items if empty
INSERT INTO inbound_items (inbound_id, product_id, quantity, unit_price, line_total)
SELECT io.inbound_id, p.product_id, v.qty, v.price, v.qty * v.price
FROM (
  SELECT 'PN-20261015-0001' code, 'LAP-DELL-001' sku, 30 qty, 13500000 price UNION ALL
  SELECT 'PN-20261108-0002', 'MOU-LOG-001', 60, 1850000 UNION ALL
  SELECT 'PN-20261108-0002', 'KEY-001', 45, 1650000 UNION ALL
  SELECT 'PN-20261122-0003', 'PAP-DOU-A4', 180, 72000 UNION ALL
  SELECT 'PN-20261122-0003', 'TON-HP-076', 10, 1250000 UNION ALL
  SELECT 'PN-20261205-0004', 'MON-LG-027', 20, 4200000 UNION ALL
  SELECT 'PN-20261205-0004', 'SSD-SAM-1TB', 30, 1950000 UNION ALL
  SELECT 'PN-20261218-0005', 'MON-LG-027', 10, 4200000 UNION ALL
  SELECT 'PN-20261218-0005', 'TON-HP-076', 11, 1250000 UNION ALL
  SELECT 'PN-20261221-0006', 'SSD-SAM-1TB', 20, 1950000
) v
JOIN inbound_orders io ON io.order_code = v.code
JOIN products p ON p.sku = v.sku
WHERE NOT EXISTS (SELECT 1 FROM inbound_items WHERE inbound_id = io.inbound_id AND product_id = p.product_id);

-- Seed Outbound Orders if empty
INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at)
SELECT 'PX-20261020-0001',1,1,'2026-10-20','completed',238500000,'Giao 15 Laptop Dell dự án TMA',2,2,'2026-10-20 15:10:00'
WHERE NOT EXISTS (SELECT 1 FROM outbound_orders WHERE order_code='PX-20261020-0001');
INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at)
SELECT 'PX-20261112-0002',1,2,'2026-11-12','completed',103550000,'Xuất phụ kiện đại lý GearZone',2,2,'2026-11-12 11:30:00'
WHERE NOT EXISTS (SELECT 1 FROM outbound_orders WHERE order_code='PX-20261112-0002');
INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at)
SELECT 'PX-20261128-0003',2,3,'2026-11-28','completed',42830000,'Cung ứng thiết bị mạng & VPP khách sạn',3,3,'2026-11-28 14:00:00'
WHERE NOT EXISTS (SELECT 1 FROM outbound_orders WHERE order_code='PX-20261128-0003');
INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at)
SELECT 'PX-20261210-0004',3,4,'2026-12-10','completed',119340000,'Xuất đơn hàng Viettel Digital',1,1,'2026-12-10 16:40:00'
WHERE NOT EXISTS (SELECT 1 FROM outbound_orders WHERE order_code='PX-20261210-0004');
INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at)
SELECT 'PX-20261219-0005',1,2,'2026-12-19','completed',39700000,'Giao gấp Hub Ugreen & chuột Logitech',2,2,'2026-12-19 10:15:00'
WHERE NOT EXISTS (SELECT 1 FROM outbound_orders WHERE order_code='PX-20261219-0005');

INSERT INTO outbound_items (outbound_id, product_id, quantity, unit_price, line_total)
SELECT oo.outbound_id, p.product_id, v.qty, v.price, v.qty * v.price
FROM (
  SELECT 'PX-20261020-0001' code, 'LAP-DELL-001' sku, 15 qty, 15900000 price UNION ALL
  SELECT 'PX-20261112-0002', 'MOU-LOG-001', 25, 2390000 UNION ALL
  SELECT 'PX-20261112-0002', 'KEY-001', 20, 2190000 UNION ALL
  SELECT 'PX-20261128-0003', 'ROU-TPL-AX', 12, 1590000 UNION ALL
  SELECT 'PX-20261128-0003', 'PAP-DOU-A4', 100, 89000 UNION ALL
  SELECT 'PX-20261128-0003', 'TON-HP-076', 9, 1650000 UNION ALL
  SELECT 'PX-20261210-0004', 'LAP-DELL-001', 5, 15900000 UNION ALL
  SELECT 'PX-20261210-0004', 'SSD-SAM-1TB', 16, 2490000 UNION ALL
  SELECT 'PX-20261219-0005', 'HUB-UG-07', 20, 790000 UNION ALL
  SELECT 'PX-20261219-0005', 'MOU-LOG-001', 10, 2390000
) v
JOIN outbound_orders oo ON oo.order_code = v.code
JOIN products p ON p.sku = v.sku
WHERE NOT EXISTS (SELECT 1 FROM outbound_items WHERE outbound_id = oo.outbound_id AND product_id = p.product_id);

-- Seed Transfer Orders
INSERT INTO transfer_orders (transfer_code, from_branch_id, to_branch_id, transfer_date, status, note, created_by, dispatched_by, dispatched_at, received_by, received_at)
SELECT 'CK-20261118-0001',1,2,'2026-11-18','received','Điều phối bàn phím cơ về chi nhánh Nha Trang',1,2,'2026-11-18 08:30:00',3,'2026-11-19 15:20:00'
WHERE NOT EXISTS (SELECT 1 FROM transfer_orders WHERE transfer_code='CK-20261118-0001');
INSERT INTO transfer_orders (transfer_code, from_branch_id, to_branch_id, transfer_date, status, note, created_by, dispatched_by, dispatched_at, received_by, received_at)
SELECT 'CK-20261220-0002',1,3,'2026-12-20','in_transit','Bổ sung khẩn cấp màn hình & Hub Ugreen ra Hà Nội',1,2,'2026-12-20 09:00:00',NULL,NULL
WHERE NOT EXISTS (SELECT 1 FROM transfer_orders WHERE transfer_code='CK-20261220-0002');

INSERT INTO transfer_items (transfer_id, product_id, quantity)
SELECT t.transfer_id, p.product_id, v.qty
FROM (
  SELECT 'CK-20261118-0001' code, 'KEY-001' sku, 15 qty UNION ALL
  SELECT 'CK-20261220-0002', 'MON-LG-027', 5 UNION ALL
  SELECT 'CK-20261220-0002', 'HUB-UG-07', 12
) v
JOIN transfer_orders t ON t.transfer_code = v.code
JOIN products p ON p.sku = v.sku
WHERE NOT EXISTS (SELECT 1 FROM transfer_items WHERE transfer_id = t.transfer_id AND product_id = p.product_id);

-- Seed Inventory Movements if empty
INSERT INTO inventory_movements (product_id, branch_id, movement_type, quantity_change, quantity_before, quantity_after, ref_type, ref_id, ref_code, reason, created_by, created_at)
SELECT p.product_id, b.branch_id, v.mtype, v.qchg, v.qbef, v.qaft, v.rtype, NULL, v.rcode, v.reason, v.uid, v.cat
FROM (
  SELECT 'LAP-DELL-001' sku, 'HCM' bc, 'inbound' mtype, 30 qchg, 35 qbef, 65 qaft, 'inbound' rtype, 'PN-20261015-0001' rcode, 'Nhập hàng từ NCC FPT' reason, 1 uid, '2026-10-15 14:20:00' cat UNION ALL
  SELECT 'LAP-DELL-001','HCM','outbound',-15,65,50,'outbound','PX-20261020-0001','Xuất giao TMA Solutions',2,'2026-10-20 15:10:00' UNION ALL
  SELECT 'MOU-LOG-001','HCM','inbound',60,175,235,'inbound','PN-20261108-0002','Nhập hàng từ Digiworld',1,'2026-11-08 10:05:00' UNION ALL
  SELECT 'MOU-LOG-001','HCM','outbound',-25,235,210,'outbound','PX-20261112-0002','Xuất giao GearZone',2,'2026-11-12 11:30:00' UNION ALL
  SELECT 'KEY-001','HCM','transfer_out',-15,95,80,'transfer','CK-20261118-0001','Chuyển kho đi Nha Trang',2,'2026-11-18 08:30:00' UNION ALL
  SELECT 'KEY-001','NT','transfer_in',15,25,40,'transfer','CK-20261118-0001','Nhận hàng chuyển từ HCM',3,'2026-11-19 15:20:00' UNION ALL
  SELECT 'PAP-DOU-A4','NT','inbound',180,100,280,'inbound','PN-20261122-0003','Nhập giấy in từ Thiên Long',1,'2026-11-22 16:30:00' UNION ALL
  SELECT 'PAP-DOU-A4','NT','outbound',-100,280,180,'outbound','PX-20261128-0003','Xuất giao Vinpearl Nha Trang',3,'2026-11-28 14:00:00' UNION ALL
  SELECT 'SSD-SAM-1TB','HN','inbound',30,14,44,'inbound','PN-20261205-0004','Nhập kho Hà Nội từ FPT',1,'2026-12-05 09:45:00' UNION ALL
  SELECT 'SSD-SAM-1TB','HN','outbound',-16,44,28,'outbound','PX-20261210-0004','Xuất giao Viettel Digital',1,'2026-12-10 16:40:00' UNION ALL
  SELECT 'TON-HP-076','HCM','adjustment',-2,7,5,'adjustment','DC-20261215','Kiểm kê phát hiện 2 hộp mực hỏng bao bì',2,'2026-12-15 17:00:00' UNION ALL
  SELECT 'MOU-LOG-001','HCM','outbound',-10,210,200,'outbound','PX-20261219-0005','Xuất giao gấp GearZone',2,'2026-12-19 10:15:00' UNION ALL
  SELECT 'MON-LG-027','HCM','transfer_out',-5,11,6,'transfer','CK-20261220-0002','Chuyển kho đi Hà Nội',2,'2026-12-20 09:00:00' UNION ALL
  SELECT 'HUB-UG-07','HCM','transfer_out',-12,76,64,'transfer','CK-20261220-0002','Chuyển kho đi Hà Nội',2,'2026-12-20 09:00:00'
) v
JOIN products p ON p.sku = v.sku
JOIN branches b ON b.branch_code = v.bc
WHERE NOT EXISTS (SELECT 1 FROM inventory_movements LIMIT 1);
