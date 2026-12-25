-- 001_extend_existing_tables.sql
-- plt solutions WMS v3 — extends existing tables without dropping/renaming anything.
-- Safe to run once against the legacy warehouse_management database.

SET NAMES utf8mb4;

-- products ---------------------------------------------------------------
ALTER TABLE products
    ADD COLUMN product_code VARCHAR(60) NULL AFTER sku,
    ADD COLUMN brand VARCHAR(120) NULL AFTER product_name,
    ADD COLUMN barcode VARCHAR(80) NULL AFTER image_path,
    ADD COLUMN qr_code VARCHAR(160) NULL AFTER barcode,
    ADD COLUMN max_qty INT NOT NULL DEFAULT 0 AFTER default_min_qty,
    ADD COLUMN track_batch TINYINT(1) NOT NULL DEFAULT 0 AFTER max_qty,
    ADD COLUMN track_serial TINYINT(1) NOT NULL DEFAULT 0 AFTER track_batch,
    ADD COLUMN track_expiry TINYINT(1) NOT NULL DEFAULT 0 AFTER track_serial,
    ADD KEY idx_products_barcode (barcode),
    ADD KEY idx_products_code (product_code);

UPDATE products SET product_code = sku WHERE product_code IS NULL OR product_code = '';
UPDATE products SET barcode = sku WHERE barcode IS NULL OR barcode = '';
UPDATE products SET qr_code = CONCAT('PLT-P-', LPAD(product_id, 6, '0')) WHERE qr_code IS NULL OR qr_code = '';

-- inventory --------------------------------------------------------------
ALTER TABLE inventory
    ADD COLUMN warehouse_id BIGINT NULL AFTER branch_id,
    ADD COLUMN reserved_quantity INT NOT NULL DEFAULT 0 AFTER quantity,
    ADD KEY idx_inventory_warehouse (warehouse_id);

-- inbound_orders ---------------------------------------------------------
ALTER TABLE inbound_orders
    MODIFY COLUMN status ENUM('draft','pending','approved','receiving','completed','rejected','cancelled') NOT NULL DEFAULT 'draft',
    ADD COLUMN warehouse_id BIGINT NULL AFTER branch_id,
    ADD COLUMN deliverer_name VARCHAR(120) NULL AFTER supplier_id,
    ADD COLUMN deliverer_phone VARCHAR(30) NULL AFTER deliverer_name,
    ADD COLUMN receiver_name VARCHAR(120) NULL AFTER deliverer_phone,
    ADD COLUMN receiver_user_id INT NULL AFTER receiver_name,
    ADD COLUMN receiving_started_at DATETIME NULL AFTER approved_at,
    ADD COLUMN received_at DATETIME NULL AFTER receiving_started_at,
    ADD COLUMN confirmed_at DATETIME NULL AFTER received_at,
    ADD KEY idx_inbound_warehouse (warehouse_id);

-- inbound_items ----------------------------------------------------------
ALTER TABLE inbound_items
    ADD COLUMN ordered_qty INT NOT NULL DEFAULT 0 AFTER quantity,
    ADD COLUMN received_qty INT NOT NULL DEFAULT 0 AFTER ordered_qty,
    ADD COLUMN missing_qty INT NOT NULL DEFAULT 0 AFTER received_qty,
    ADD COLUMN damaged_qty INT NOT NULL DEFAULT 0 AFTER missing_qty,
    ADD COLUMN batch_number VARCHAR(80) NULL AFTER damaged_qty,
    ADD COLUMN manufacture_date DATE NULL AFTER batch_number,
    ADD COLUMN expiry_date DATE NULL AFTER manufacture_date;

UPDATE inbound_items ii
JOIN inbound_orders io ON io.inbound_id = ii.inbound_id
SET ii.ordered_qty = ii.quantity,
    ii.received_qty = CASE WHEN io.status = 'completed' THEN ii.quantity ELSE 0 END;

-- outbound_orders --------------------------------------------------------
ALTER TABLE outbound_orders
    MODIFY COLUMN status ENUM('draft','pending','approved','picking','ready_to_dispatch','dispatched','in_transit','delivered','delivery_failed','cancelled','completed','rejected') NOT NULL DEFAULT 'draft',
    ADD COLUMN warehouse_id BIGINT NULL AFTER branch_id,
    ADD COLUMN sales_order_ref VARCHAR(80) NULL AFTER customer_id,
    ADD COLUMN approved_by INT NULL AFTER created_by,
    ADD COLUMN approved_at DATETIME NULL AFTER approved_by,
    ADD COLUMN picked_by INT NULL AFTER approved_at,
    ADD COLUMN picking_started_at DATETIME NULL AFTER picked_by,
    ADD COLUMN picked_at DATETIME NULL AFTER picking_started_at,
    ADD COLUMN dispatched_by INT NULL AFTER picked_at,
    ADD COLUMN dispatched_at DATETIME NULL AFTER dispatched_by,
    ADD COLUMN delivered_at DATETIME NULL AFTER dispatched_at,
    ADD COLUMN confirmed_at DATETIME NULL AFTER delivered_at,
    ADD COLUMN recipient_name VARCHAR(120) NULL AFTER confirmed_at,
    ADD COLUMN recipient_phone VARCHAR(30) NULL AFTER recipient_name,
    ADD KEY idx_outbound_warehouse (warehouse_id);

-- outbound_items ---------------------------------------------------------
ALTER TABLE outbound_items
    ADD COLUMN requested_qty INT NOT NULL DEFAULT 0 AFTER quantity,
    ADD COLUMN picked_qty INT NOT NULL DEFAULT 0 AFTER requested_qty,
    ADD COLUMN dispatched_qty INT NOT NULL DEFAULT 0 AFTER picked_qty,
    ADD COLUMN batch_id BIGINT NULL AFTER dispatched_qty;

UPDATE outbound_items oi
JOIN outbound_orders oo ON oo.outbound_id = oi.outbound_id
SET oi.requested_qty = oi.quantity,
    oi.picked_qty = CASE WHEN oo.status = 'completed' THEN oi.quantity ELSE 0 END,
    oi.dispatched_qty = CASE WHEN oo.status = 'completed' THEN oi.quantity ELSE 0 END;

-- transfer_orders --------------------------------------------------------
ALTER TABLE transfer_orders
    MODIFY COLUMN status ENUM('draft','pending','approved','in_transit','received','cancelled') NOT NULL DEFAULT 'draft',
    ADD COLUMN from_warehouse_id BIGINT NULL AFTER from_branch_id,
    ADD COLUMN to_warehouse_id BIGINT NULL AFTER to_branch_id,
    ADD COLUMN approved_by INT NULL AFTER created_by,
    ADD COLUMN approved_at DATETIME NULL AFTER approved_by,
    ADD COLUMN confirmed_at DATETIME NULL AFTER received_at;

-- users: rebrand sample emails ------------------------------------------
UPDATE users SET email = REPLACE(email, '@warevix.vn', '@pltsolutions.vn') WHERE email LIKE '%@warevix.vn';
