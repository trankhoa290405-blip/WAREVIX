-- 004_timelines_attachments_signatures.sql
-- Transaction timelines (per-step history), document attachments (photos/invoices/records)
-- and signature files (deliverer/receiver/dispatcher/recipient).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_timelines (
    timeline_id BIGINT NOT NULL AUTO_INCREMENT,
    ref_type VARCHAR(30) NOT NULL,
    ref_id BIGINT NOT NULL,
    status VARCHAR(40) NULL,
    title VARCHAR(180) NOT NULL,
    note TEXT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (timeline_id),
    KEY idx_timeline_ref (ref_type, ref_id),
    CONSTRAINT fk_timeline_user FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_attachments (
    attachment_id BIGINT NOT NULL AUTO_INCREMENT,
    ref_type VARCHAR(30) NOT NULL,
    ref_id BIGINT NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'document',
    file_path VARCHAR(255) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_type VARCHAR(80) NULL,
    file_size BIGINT NOT NULL DEFAULT 0,
    uploaded_by INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attachment_id),
    KEY idx_attach_ref (ref_type, ref_id),
    CONSTRAINT fk_attach_user FOREIGN KEY (uploaded_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS signatures (
    signature_id BIGINT NOT NULL AUTO_INCREMENT,
    ref_type VARCHAR(30) NOT NULL,
    ref_id BIGINT NOT NULL,
    role VARCHAR(30) NOT NULL,
    signer_name VARCHAR(120) NULL,
    file_path VARCHAR(255) NOT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (signature_id),
    KEY idx_signature_ref (ref_type, ref_id),
    CONSTRAINT fk_signature_user FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
