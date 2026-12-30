-- Migration: add voucher_code column to payments table
-- Date: 2026-12-30
-- Purpose: Fix "Unknown column 'voucher_code'" on checkout (older deployments)

SET @col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'voucher_code'
);
SET @sql = IF(@col_exists = 0,
    'ALTER TABLE payments ADD COLUMN voucher_code VARCHAR(50) DEFAULT NULL AFTER expired_time',
    'SELECT "voucher_code column already exists" AS status'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
