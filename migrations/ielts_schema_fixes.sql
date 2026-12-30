-- ============================================================
-- IELTS Schema Fixes (reference / manual migration)
-- ============================================================
-- Mirrors admin/apply_schema_fixes.php.
-- Safe/idempotent: only adds columns/indexes, widens jawaban_user.jawaban,
-- and removes legacy 'structure' values from test_package_questions.section.
-- No tables or columns are dropped.
-- ============================================================

-- ------------------------------------------------------------
-- 1. test_results: missing correctness, duration, and band columns
-- ------------------------------------------------------------
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `listening_correct` INT NOT NULL DEFAULT 0',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'listening_correct');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `structure_correct` INT NOT NULL DEFAULT 0',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'structure_correct');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `reading_correct` INT NOT NULL DEFAULT 0',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'reading_correct');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `duration_seconds` INT NOT NULL DEFAULT 0',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'duration_seconds');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `listening_band` DECIMAL(2,1) DEFAULT NULL',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'listening_band');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `reading_band` DECIMAL(2,1) DEFAULT NULL',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'reading_band');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `writing_band` DECIMAL(2,1) DEFAULT NULL',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'writing_band');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `speaking_band` DECIMAL(2,1) DEFAULT NULL',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'speaking_band');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `test_results` ADD COLUMN `overall_band` DECIMAL(2,1) DEFAULT NULL',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results' AND COLUMN_NAME = 'overall_band');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 2. jawaban_user: widen jawaban to MEDIUMTEXT and add answered_at
-- ------------------------------------------------------------
SET @jawaban_type = (SELECT DATA_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jawaban_user' AND COLUMN_NAME = 'jawaban' LIMIT 1);

SET @sql = IF(@jawaban_type IS NULL,
    'ALTER TABLE `jawaban_user` ADD COLUMN `jawaban` MEDIUMTEXT NULL',
    IF(@jawaban_type NOT IN ('text', 'mediumtext', 'longtext'),
        'ALTER TABLE `jawaban_user` MODIFY COLUMN `jawaban` MEDIUMTEXT NULL',
        'SELECT 1'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `jawaban_user` ADD COLUMN `answered_at` DATETIME NULL DEFAULT NULL',
    'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jawaban_user' AND COLUMN_NAME = 'answered_at');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 3. test_package_questions: remove legacy 'structure' section
-- ------------------------------------------------------------
SET @section_type = (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_package_questions' AND COLUMN_NAME = 'section' LIMIT 1);

SET @sql = IF(@section_type IS NOT NULL AND LOCATE('structure', @section_type) > 0,
    'DELETE FROM `test_package_questions` WHERE `section` = ''structure''',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@section_type IS NOT NULL AND LOCATE('structure', @section_type) > 0,
    'ALTER TABLE `test_package_questions` MODIFY COLUMN `section` ENUM(''listening'',''reading'',''writing'',''speaking'') NOT NULL',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- 4. Composite indexes (only when table exists and equivalent index missing)
-- ------------------------------------------------------------

-- test_results(id_user, completed_at)
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results');
SET @idx = (SELECT COUNT(*) FROM (
    SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_results'
    GROUP BY INDEX_NAME
    HAVING LOWER(GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) = 'id_user,completed_at'
) t);
SET @sql = IF(@tbl = 1 AND @idx = 0,
    'ALTER TABLE `test_results` ADD INDEX `idx_tr_user_completed` (`id_user`, `completed_at`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- test_questions(test_session, section, question_order)
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_questions');
SET @idx = (SELECT COUNT(*) FROM (
    SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_questions'
    GROUP BY INDEX_NAME
    HAVING LOWER(GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) = 'test_session,section,question_order'
) t);
SET @sql = IF(@tbl = 1 AND @idx = 0,
    'ALTER TABLE `test_questions` ADD INDEX `idx_tq_session_section_order` (`test_session`, `section`, `question_order`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- jawaban_user(test_session, section, id_soal)
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jawaban_user');
SET @idx = (SELECT COUNT(*) FROM (
    SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jawaban_user'
    GROUP BY INDEX_NAME
    HAVING LOWER(GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) = 'test_session,section,id_soal'
) t);
SET @sql = IF(@tbl = 1 AND @idx = 0,
    'ALTER TABLE `jawaban_user` ADD INDEX `idx_ju_session_section_soal` (`test_session`, `section`, `id_soal`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- test_sessions(user_id, status, package_id)
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_sessions');
SET @idx = (SELECT COUNT(*) FROM (
    SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'test_sessions'
    GROUP BY INDEX_NAME
    HAVING LOWER(GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) = 'user_id,status,package_id'
) t);
SET @sql = IF(@tbl = 1 AND @idx = 0,
    'ALTER TABLE `test_sessions` ADD INDEX `idx_ts_user_status_package` (`user_id`, `status`, `package_id`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- payments(user_id, package_id, status)
SET @tbl = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments');
SET @idx = (SELECT COUNT(*) FROM (
    SELECT INDEX_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments'
    GROUP BY INDEX_NAME
    HAVING LOWER(GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) = 'user_id,package_id,status'
) t);
SET @sql = IF(@tbl = 1 AND @idx = 0,
    'ALTER TABLE `payments` ADD INDEX `idx_pay_user_package_status` (`user_id`, `package_id`, `status`)',
    'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- Documentation notes (newer admin/apply_schema_fixes.php steps)
-- ------------------------------------------------------------
-- The admin tool also adds these optional columns when missing:
--   ielts_writing_prompts.image_url  VARCHAR(255) NULL
--   ielts_writing_prompts.test_type  VARCHAR(20)  NULL
--   ielts_speaking_prompts.test_type VARCHAR(20)  NULL
-- and unifies test_session collation to utf8mb4_unicode_ci on existing
-- tables (test_sessions, test_questions, jawaban_user, test_results,
-- test_transactions) only when the current collation differs.
-- Each collation ALTER is independent and failures do not abort other steps.

SELECT 'ielts_schema_fixes migration completed' AS status;
