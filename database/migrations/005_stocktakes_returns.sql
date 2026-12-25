-- 005_stocktakes_returns.sql
-- Stocktake sessions (system vs counted -> difference -> approval -> adjustment movements)
-- and customer returns.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS stocktakes (
    stocktake_id BIGINT NOT NULL AUTO_INCREMENT,
    stocktake_code VARCHAR(40) NOT NULL,
    branch_id INT NOT NULL,
    warehouse_id BIGINT NULL,
    status ENUM('draft','counting','pending_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
    note TEXT NULL,
    created_by INT NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (stocktake_id),
    UNIQUE KEY uq_stocktake_code (stocktake_code),
    KEY idx_stocktake_branch (branch_id),
    CONSTRAINT fk_stocktake_branch FOREIGN KEY (branch_id) REFERENCES branches (branch_id),
    CONSTRAINT fk_stocktake_creator FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT fk_stocktake_approver FOREIGN KEY (approved_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stocktake_items (
    item_id BIGINT NOT NULL AUTO_INCREMENT,
    stocktake_id BIGINT NOT NULL,
    product_id BIGINT NOT NULL,
    location_id BIGINT NULL,
    system_qty INT NOT NULL DEFAULT 0,
    counted_qty INT NULL,
    difference INT NOT NULL DEFAULT 0,
    note VARCHAR(255) NULL,
    PRIMARY KEY (item_id),
    KEY idx_stocktake_items_st (stocktake_id),
    CONSTRAINT fk_stocktake_items_st FOREIGN KEY (stocktake_id) REFERENCES stocktakes (stocktake_id) ON DELETE CASCADE,
    CONSTRAINT fk_stocktake_items_product FOREIGN KEY (product_id) REFERENCES products (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS return_orders (
    return_id BIGINT NOT NULL AUTO_INCREMENT,
    return_code VARCHAR(40) NOT NULL,
    branch_id INT NOT NULL,
    warehouse_id BIGINT NULL,
    customer_id INT NULL,
    outbound_id BIGINT NULL,
    reason VARCHAR(255) NULL,
    status ENUM('draft','pending','approved','received','completed','cancelled') NOT NULL DEFAULT 'draft',
    note TEXT NULL,
    created_by INT NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (return_id),
    UNIQUE KEY uq_return_code (return_code),
    KEY idx_return_branch (branch_id),
    CONSTRAINT fk_return_branch FOREIGN KEY (branch_id) REFERENCES branches (branch_id),
    CONSTRAINT fk_return_customer FOREIGN KEY (customer_id) REFERENCES customers (customer_id) ON DELETE SET NULL,
    CONSTRAINT fk_return_outbound FOREIGN KEY (outbound_id) REFERENCES outbound_orders (outbound_id) ON DELETE SET NULL,
    CONSTRAINT fk_return_creator FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS return_items (
    item_id BIGINT NOT NULL AUTO_INCREMENT,
    return_id BIGINT NOT NULL,
    product_id BIGINT NOT NULL,
    quantity INT NOT NULL,
    condition_note VARCHAR(255) NULL,
    batch_number VARCHAR(80) NULL,
    expiry_date DATE NULL,
    action ENUM('restock','scrap') NOT NULL DEFAULT 'restock',
    PRIMARY KEY (item_id),
    KEY idx_return_items_order (return_id),
    CONSTRAINT fk_return_items_order FOREIGN KEY (return_id) REFERENCES return_orders (return_id) ON DELETE CASCADE,
    CONSTRAINT fk_return_items_product FOREIGN KEY (product_id) REFERENCES products (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
