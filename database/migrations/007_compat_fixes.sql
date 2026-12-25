-- 007_compat_fixes.sql
-- Extend movement types used by returns / stocktakes and add helpful indexes.

SET NAMES utf8mb4;

ALTER TABLE inventory_movements
    MODIFY COLUMN movement_type ENUM('inbound','outbound','transfer_out','transfer_in','adjustment','return','stocktake') NOT NULL;

ALTER TABLE notifications
    ADD INDEX idx_notif_created (created_at);
