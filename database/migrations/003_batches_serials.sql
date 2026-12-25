-- 003_batches_serials.sql
-- Batches (lot / manufacture / expiry) and serial numbers tracking.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS batches (
    batch_id BIGINT NOT NULL AUTO_INCREMENT,
    product_id BIGINT NOT NULL,
    branch_id INT NOT NULL,
    warehouse_id BIGINT NULL,
    batch_number VARCHAR(80) NOT NULL,
    manufacture_date DATE NULL,
    expiry_date DATE NULL,
    quantity INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (batch_id),
    UNIQUE KEY uq_batch (product_id, warehouse_id, batch_number),
    KEY idx_batches_expiry (expiry_date),
    KEY idx_batches_product_branch (product_id, branch_id),
    CONSTRAINT fk_batches_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE,
    CONSTRAINT fk_batches_branch FOREIGN KEY (branch_id) REFERENCES branches (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS serial_numbers (
    serial_id BIGINT NOT NULL AUTO_INCREMENT,
    product_id BIGINT NOT NULL,
    batch_id BIGINT NULL,
    serial_no VARCHAR(120) NOT NULL,
    status ENUM('in_stock','reserved','dispatched','returned','damaged') NOT NULL DEFAULT 'in_stock',
    branch_id INT NULL,
    warehouse_id BIGINT NULL,
    location_id BIGINT NULL,
    inbound_id BIGINT NULL,
    outbound_id BIGINT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (serial_id),
    UNIQUE KEY uq_serial_product (product_id, serial_no),
    KEY idx_serial_no (serial_no),
    KEY idx_serial_status (status),
    CONSTRAINT fk_serial_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transaction_serials (
    id BIGINT NOT NULL AUTO_INCREMENT,
    ref_type VARCHAR(30) NOT NULL,
    ref_id BIGINT NOT NULL,
    serial_id BIGINT NOT NULL,
    product_id BIGINT NOT NULL,
    action VARCHAR(30) NOT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_txserial_ref (ref_type, ref_id),
    CONSTRAINT fk_txserial_serial FOREIGN KEY (serial_id) REFERENCES serial_numbers (serial_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
