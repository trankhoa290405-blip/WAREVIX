-- 002_warehouses_locations_images.sql
-- Warehouses (multi-warehouse per branch), storage locations (Zone -> Rack -> Shelf -> Bin),
-- inventory by location and product image gallery.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS warehouses (
    warehouse_id BIGINT NOT NULL AUTO_INCREMENT,
    branch_id INT NOT NULL,
    warehouse_code VARCHAR(40) NOT NULL,
    warehouse_name VARCHAR(160) NOT NULL,
    address VARCHAR(255) NULL,
    manager_name VARCHAR(120) NULL,
    phone VARCHAR(30) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (warehouse_id),
    UNIQUE KEY uq_warehouses_code (warehouse_code),
    KEY idx_warehouses_branch (branch_id),
    CONSTRAINT fk_warehouses_branch FOREIGN KEY (branch_id) REFERENCES branches (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO warehouses (branch_id, warehouse_code, warehouse_name, is_default, is_active)
SELECT b.branch_id, CONCAT(b.branch_code, '-MAIN'), CONCAT(b.branch_name, ' — Kho chính'), 1, 1
FROM branches b
WHERE NOT EXISTS (SELECT 1 FROM warehouses w WHERE w.branch_id = b.branch_id AND w.is_default = 1);

CREATE TABLE IF NOT EXISTS locations (
    location_id BIGINT NOT NULL AUTO_INCREMENT,
    warehouse_id BIGINT NOT NULL,
    parent_id BIGINT NULL,
    location_code VARCHAR(60) NOT NULL,
    location_name VARCHAR(160) NOT NULL,
    location_type ENUM('zone','rack','shelf','bin') NOT NULL DEFAULT 'zone',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (location_id),
    UNIQUE KEY uq_locations_code (warehouse_id, location_code),
    KEY idx_locations_parent (parent_id),
    CONSTRAINT fk_locations_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses (warehouse_id) ON DELETE CASCADE,
    CONSTRAINT fk_locations_parent FOREIGN KEY (parent_id) REFERENCES locations (location_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_locations (
    id BIGINT NOT NULL AUTO_INCREMENT,
    product_id BIGINT NOT NULL,
    location_id BIGINT NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inv_location (product_id, location_id),
    KEY idx_invloc_location (location_id),
    CONSTRAINT fk_invloc_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE,
    CONSTRAINT fk_invloc_location FOREIGN KEY (location_id) REFERENCES locations (location_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
    image_id BIGINT NOT NULL AUTO_INCREMENT,
    product_id BIGINT NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (image_id),
    KEY idx_product_images_product (product_id),
    CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill warehouse_id for existing inventory and orders
UPDATE inventory i
JOIN warehouses w ON w.branch_id = i.branch_id AND w.is_default = 1
SET i.warehouse_id = w.warehouse_id
WHERE i.warehouse_id IS NULL;

UPDATE inbound_orders io
JOIN warehouses w ON w.branch_id = io.branch_id AND w.is_default = 1
SET io.warehouse_id = w.warehouse_id
WHERE io.warehouse_id IS NULL;

UPDATE outbound_orders oo
JOIN warehouses w ON w.branch_id = oo.branch_id AND w.is_default = 1
SET oo.warehouse_id = w.warehouse_id
WHERE oo.warehouse_id IS NULL;

UPDATE transfer_orders t
JOIN warehouses w ON w.branch_id = t.from_branch_id AND w.is_default = 1
SET t.from_warehouse_id = w.warehouse_id
WHERE t.from_warehouse_id IS NULL;

UPDATE transfer_orders t
JOIN warehouses w ON w.branch_id = t.to_branch_id AND w.is_default = 1
SET t.to_warehouse_id = w.warehouse_id
WHERE t.to_warehouse_id IS NULL;

-- Migrate legacy single image_path into product_images (if any)
INSERT INTO product_images (product_id, file_path, is_primary, sort_order)
SELECT p.product_id, p.image_path, 1, 0
FROM products p
WHERE p.image_path IS NOT NULL AND p.image_path <> ''
  AND NOT EXISTS (SELECT 1 FROM product_images pi WHERE pi.product_id = p.product_id AND pi.file_path = p.image_path);

-- Seed a default zone for every warehouse that has none
INSERT INTO locations (warehouse_id, parent_id, location_code, location_name, location_type)
SELECT w.warehouse_id, NULL, 'ZONE-A', 'Khu A', 'zone'
FROM warehouses w
WHERE NOT EXISTS (SELECT 1 FROM locations l WHERE l.warehouse_id = w.warehouse_id);
