CREATE DATABASE IF NOT EXISTS warehouse_management
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE warehouse_management;

CREATE TABLE branches (
  branch_id INT AUTO_INCREMENT PRIMARY KEY,
  branch_code VARCHAR(20) NOT NULL UNIQUE,
  branch_name VARCHAR(120) NOT NULL,
  address VARCHAR(255) NULL,
  manager_name VARCHAR(120) NULL,
  phone VARCHAR(30) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NULL,
  phone VARCHAR(30) NULL,
  role ENUM('super_admin','branch_admin','staff') NOT NULL DEFAULT 'staff',
  permissions TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id)
) ENGINE=InnoDB;

CREATE TABLE categories (
  category_id INT AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE products (
  product_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(60) NOT NULL UNIQUE,
  product_name VARCHAR(180) NOT NULL,
  category_id INT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'Cái',
  cost_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  sale_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  default_min_qty INT NOT NULL DEFAULT 0,
  image_path VARCHAR(255) NULL,
  description TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(category_id)
) ENGINE=InnoDB;

CREATE TABLE inventory (
  inventory_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT NOT NULL,
  branch_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 0,
  min_quantity INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_inventory_product_branch (product_id, branch_id),
  KEY idx_inventory_branch (branch_id),
  CONSTRAINT fk_inventory_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT fk_inventory_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id),
  CONSTRAINT chk_inventory_quantity CHECK (quantity >= 0),
  CONSTRAINT chk_inventory_min CHECK (min_quantity >= 0)
) ENGINE=InnoDB;

CREATE TABLE suppliers (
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

CREATE TABLE customers (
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

CREATE TABLE inbound_orders (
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

CREATE TABLE inbound_items (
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

CREATE TABLE outbound_orders (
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

CREATE TABLE outbound_items (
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

CREATE TABLE transfer_orders (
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

CREATE TABLE transfer_items (
  item_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  transfer_id BIGINT NOT NULL,
  product_id BIGINT NOT NULL,
  quantity INT NOT NULL,
  CONSTRAINT fk_transfer_items_order FOREIGN KEY (transfer_id) REFERENCES transfer_orders(transfer_id) ON DELETE CASCADE,
  CONSTRAINT fk_transfer_items_product FOREIGN KEY (product_id) REFERENCES products(product_id),
  CONSTRAINT chk_transfer_qty CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE TABLE inventory_movements (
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

-- Seed Branches
INSERT INTO branches (branch_code, branch_name, address, manager_name, phone) VALUES
('HCM','Hồ Chí Minh','Số 123 Nguyễn Thị Minh Khai, Quận 3, TP. HCM','Nguyễn Minh Tuấn','0901 234 567'),
('NT','Nha Trang','Số 45 Lê Thánh Tôn, TP. Nha Trang, Khánh Hòa','Trần Thị Hoa','0902 345 678'),
('HN','Hà Nội','Số 88 Duy Tân, Cầu Giấy, Hà Nội','Lê Văn Dũng','0903 456 789');

-- Seed Categories
INSERT INTO categories (category_name, description) VALUES
('Điện tử','Laptop, màn hình, thiết bị máy tính và điện tử'),
('Phụ kiện','Chuột, bàn phím, tai nghe, cáp sạc và phụ kiện CNTT'),
('Văn phòng phẩm','Giấy in, mực in, thiết bị phục vụ văn phòng'),
('Thiết bị mạng','Router, switch, wifi access point');

-- Demo accounts: password for all accounts is `password`
INSERT INTO users (branch_id, username, password_hash, full_name, email, phone, role, permissions) VALUES
(NULL, 'admin', '$2y$10$Dx/CqCsRoP8/q2Ksva3zTOcWTba8zWaERkoFubFOn0.8TLSBUw3IW', 'Quản trị toàn hệ thống', 'admin@pltsolutions.vn', '0900 000 001', 'super_admin', NULL),
(1, 'admin_hcm', '$2y$10$Dx/CqCsRoP8/q2Ksva3zTOcWTba8zWaERkoFubFOn0.8TLSBUw3IW', 'Nguyễn Minh Tuấn', 'tuan.nm@pltsolutions.vn', '0901 234 567', 'branch_admin', '["inventory.view","inventory.adjust","inbound.create","inbound.approve","outbound.create","transfer.create","transfer.receive","reports.view"]'),
(2, 'staff_nt', '$2y$10$Dx/CqCsRoP8/q2Ksva3zTOcWTba8zWaERkoFubFOn0.8TLSBUw3IW', 'Phạm Thu Hà', 'ha.pt@pltsolutions.vn', '0902 888 999', 'staff', '["inventory.view","inbound.create","outbound.create","transfer.receive"]');

-- Seed Products
INSERT INTO products (sku, product_name, category_id, unit, cost_price, sale_price, default_min_qty, description) VALUES
('LAP-DELL-001','Laptop Dell Inspiron 15 3520',1,'Cái',13500000,15900000,10,'CPU Intel Core i5-1235U, RAM 16GB, SSD 512GB'),
('MOU-LOG-001','Chuột Logitech MX Master 3S',2,'Cái',1850000,2390000,20,'Chuột không dây Bluetooth, cảm biến 8000 DPI'),
('KEY-001','Bàn phím cơ Keychron K2 Pro',2,'Cái',1650000,2190000,15,'Switch Brown, LED RGB, kết nối không dây'),
('MON-LG-027','Màn hình LG UltraWide 27" IPS',1,'Cái',4200000,5290000,8,'Độ phân giải 2K, 75Hz, cổng USB-C'),
('SSD-SAM-1TB','Ổ cứng SSD Samsung 980 Pro 1TB',1,'Cái',1950000,2490000,12,'PCIe 4.0 NVMe M.2 tốc độ đọc 7000MB/s'),
('ROU-TPL-AX','Router Wi-Fi 6 TP-Link Archer AX55',4,'Cái',1150000,1590000,10,'Băng tần kép AX3000, 4 anten công suất cao'),
('PAP-DOU-A4','Giấy in Double A A4 80gsm',3,'Ream',72000,89000,50,'500 tờ/ream, giấy trắng mịn ít kẹt giấy'),
('TON-HP-076','Hộp mực in HP 76A Black',3,'Hộp',1250000,1650000,10,'Dùng cho máy in HP LaserJet Pro M404/M428'),
('HUB-UG-07','Hub chuyển đổi Ugreen USB-C 7-in-1',2,'Cái',580000,790000,15,'HDMI 4K, 3xUSB 3.0, SD/TF, PD 100W'),
('SWI-CIS-08','Switch Cisco CBS110 8-Port Gigabit',4,'Cái',980000,1350000,6,'Unmanaged switch vỏ kim loại, tiết kiệm điện');

-- Seed Inventory (with realistic normal, low-stock, and out-of-stock states)
INSERT INTO inventory (product_id, branch_id, quantity, min_quantity) VALUES
(1,1,50,10),(1,2,20,5),(1,3,35,5),
(2,1,200,30),(2,2,100,20),(2,3,150,20),
(3,1,80,15),(3,2,40,10),(3,3,65,10),
(4,1,6,8),(4,2,14,5),(4,3,0,5),
(5,1,45,12),(5,2,4,10),(5,3,28,10),
(6,1,32,10),(6,2,18,6),(6,3,3,8),
(7,1,320,50),(7,2,180,40),(7,3,240,50),
(8,1,5,10),(8,2,16,8),(8,3,12,8),
(9,1,64,15),(9,2,22,10),(9,3,0,10),
(10,1,15,6),(10,2,8,4),(10,3,11,4);

-- Seed Suppliers
INSERT INTO suppliers (supplier_code, company_name, contact_name, phone, email, address) VALUES
('NCC-001','Công ty TNHH Phân phối Công nghệ FPT','Trần Hoàng Nam','028 7300 1111','sales@fptdist.vn','Lô T2, Đường D1, Khu CNC, TP. Thủ Đức, HCM'),
('NCC-002','Công ty Cổ phần Digiworld Việt Nam','Nguyễn Lan Anh','028 3929 0059','b2b@dgw.com.vn','195-197 Nguyễn Thái Bình, Quận 1, TP. HCM'),
('NCC-003','Văn phòng phẩm Thiên Long Group','Lê Quốc Bảo','028 3750 5555','daily@thienlong.vn','KCN Tân Tạo, Bình Tân, TP. HCM');

-- Seed Customers
INSERT INTO customers (customer_code, customer_name, contact_name, phone, email, address) VALUES
('KH-001','Công ty TNHH Phần mềm TMA Solutions','Vũ Đức Minh','028 3997 8000','procurement@tmasolutions.vn','Công viên Phần mềm Quang Trung, Q.12, HCM'),
('KH-002','Chuỗi Cửa hàng GearZone Việt Nam','Đỗ Thị Mai','0909 555 222','order@gearzone.vn','240 Cách Mạng Tháng 8, Q.3, TP. HCM'),
('KH-003','Khách sạn Vinpearl Resort Nha Trang','Phan Thanh Tùng','0258 359 8188','it@vinpearl-nt.vn','Đảo Hòn Tre, TP. Nha Trang, Khánh Hòa'),
('KH-004','Tập đoàn Công nghệ Viettel Digital','Hoàng Anh Tú','024 6255 6789','supply@vietteldigital.vn','Tầng 12, Keangnam Landmark, Hà Nội');

-- Seed Inbound Orders (across recent months for realistic chart)
INSERT INTO inbound_orders (order_code, branch_id, supplier_id, order_date, status, total_amount, note, created_by, approved_by, approved_at) VALUES
('PN-20261015-0001',1,1,'2026-10-15','completed',405000000,'Nhập lô Laptop Dell quý 4',2,1,'2026-10-15 14:20:00'),
('PN-20261108-0002',1,2,'2026-11-08','completed',185000000,'Nhập phụ kiện Logitech & Keychron',2,1,'2026-11-08 10:05:00'),
('PN-20261122-0003',2,3,'2026-11-22','completed',25400000,'Nhập giấy in và mực HP định kỳ',3,1,'2026-11-22 16:30:00'),
('PN-20261205-0004',3,1,'2026-12-05','completed',142000000,'Bổ sung màn hình và SSD kho Hà Nội',1,1,'2026-12-05 09:45:00'),
('PN-20261218-0005',1,2,'2026-12-18','pending',56000000,'Chờ duyệt nhập thêm màn hình LG & mực HP',2,NULL,NULL),
('PN-20261221-0006',2,1,'2026-12-21','draft',39000000,'Dự kiến nhập SSD Samsung cuối tháng',3,NULL,NULL);

INSERT INTO inbound_items (inbound_id, product_id, quantity, unit_price, line_total) VALUES
(1,1,30,13500000,405000000),
(2,2,60,1850000,111000000),(2,3,45,1650000,74250000),
(3,7,180,72000,12960000),(3,8,10,1250000,12500000),
(4,4,20,4200000,84000000),(4,5,30,1950000,58500000),
(5,4,10,4200000,42000000),(5,8,11,1250000,13750000),
(6,5,20,1950000,39000000);

-- Seed Outbound Orders
INSERT INTO outbound_orders (order_code, branch_id, customer_id, order_date, status, total_amount, note, created_by, completed_by, completed_at) VALUES
('PX-20261020-0001',1,1,'2026-10-20','completed',238500000,'Giao 15 Laptop Dell dự án TMA',2,2,'2026-10-20 15:10:00'),
('PX-20261112-0002',1,2,'2026-11-12','completed',102400000,'Xuất phụ kiện đại lý GearZone',2,2,'2026-11-12 11:30:00'),
('PX-20261128-0003',2,3,'2026-11-28','completed',42800000,'Cung ứng thiết bị mạng & VPP khách sạn',3,3,'2026-11-28 14:00:00'),
('PX-20261210-0004',3,4,'2026-12-10','completed',119600000,'Xuất đơn hàng Viettel Digital',1,1,'2026-12-10 16:40:00'),
('PX-20261219-0005',1,2,'2026-12-19','completed',39500000,'Giao gấp Hub Ugreen & chuột Logitech',2,2,'2026-12-19 10:15:00');

INSERT INTO outbound_items (outbound_id, product_id, quantity, unit_price, line_total) VALUES
(1,1,15,15900000,238500000),
(2,2,25,2390000,59750000),(2,3,20,2190000,43800000),
(3,6,12,1590000,19080000),(3,7,100,89000,8900000),(3,8,9,1650000,14850000),
(4,1,5,15900000,79500000),(4,5,16,2490000,39840000),
(5,9,20,790000,15800000),(5,2,10,2390000,23900000);

-- Seed Transfer Orders
INSERT INTO transfer_orders (transfer_code, from_branch_id, to_branch_id, transfer_date, status, note, created_by, dispatched_by, dispatched_at, received_by, received_at) VALUES
('CK-20261118-0001',1,2,'2026-11-18','received','Điều phối bàn phím cơ về chi nhánh Nha Trang',1,2,'2026-11-18 08:30:00',3,'2026-11-19 15:20:00'),
('CK-20261220-0002',1,3,'2026-12-20','in_transit','Bổ sung khẩn cấp màn hình & Hub Ugreen ra Hà Nội',1,2,'2026-12-20 09:00:00',NULL,NULL);

INSERT INTO transfer_items (transfer_id, product_id, quantity) VALUES
(1,3,15),
(2,4,5),(2,9,12);

-- Seed Inventory Movements (Recent activity log + history)
INSERT INTO inventory_movements (product_id, branch_id, movement_type, quantity_change, quantity_before, quantity_after, ref_type, ref_id, ref_code, reason, created_by, created_at) VALUES
(1,1,'inbound',30,35,65,'inbound',1,'PN-20261015-0001','Nhập hàng từ NCC FPT',1,'2026-10-15 14:20:00'),
(1,1,'outbound',-15,65,50,'outbound',1,'PX-20261020-0001','Xuất giao TMA Solutions',2,'2026-10-20 15:10:00'),
(2,1,'inbound',60,175,235,'inbound',2,'PN-20261108-0002','Nhập hàng từ Digiworld',1,'2026-11-08 10:05:00'),
(2,1,'outbound',-25,235,210,'outbound',2,'PX-20261112-0002','Xuất giao GearZone',2,'2026-11-12 11:30:00'),
(3,1,'transfer_out',-15,95,80,'transfer',1,'CK-20261118-0001','Chuyển kho đi Nha Trang',2,'2026-11-18 08:30:00'),
(3,2,'transfer_in',15,25,40,'transfer',1,'CK-20261118-0001','Nhận hàng chuyển từ HCM',3,'2026-11-19 15:20:00'),
(7,2,'inbound',180,100,280,'inbound',3,'PN-20261122-0003','Nhập giấy in từ Thiên Long',1,'2026-11-22 16:30:00'),
(7,2,'outbound',-100,280,180,'outbound',3,'PX-20261128-0003','Xuất giao Vinpearl Nha Trang',3,'2026-11-28 14:00:00'),
(5,3,'inbound',30,14,44,'inbound',4,'PN-20261205-0004','Nhập kho Hà Nội từ FPT',1,'2026-12-05 09:45:00'),
(5,3,'outbound',-16,44,28,'outbound',4,'PX-20261210-0004','Xuất giao Viettel Digital',1,'2026-12-10 16:40:00'),
(8,1,'adjustment',-2,7,5,'adjustment',NULL,'DC-20261215','Kiểm kê phát hiện 2 hộp mực hỏng bao bì',2,'2026-12-15 17:00:00'),
(2,1,'outbound',-10,210,200,'outbound',5,'PX-20261219-0005','Xuất giao gấp GearZone',2,'2026-12-19 10:15:00'),
(4,1,'transfer_out',-5,11,6,'transfer',2,'CK-20261220-0002','Chuyển kho đi Hà Nội',2,'2026-12-20 09:00:00'),
(9,1,'transfer_out',-12,76,64,'transfer',2,'CK-20261220-0002','Chuyển kho đi Hà Nội',2,'2026-12-20 09:00:00');
