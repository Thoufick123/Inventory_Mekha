-- ============================================================================
-- Phase 6: Normalization & Schema Consistency (ROLLBACK / DOWN Migration)
-- ============================================================================

SET @fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'expenses'
      AND CONSTRAINT_NAME = 'fk_exp_category'
);
SET @sql_fk := IF(
    @fk_exists > 0,
    'ALTER TABLE `expenses` DROP FOREIGN KEY `fk_exp_category`',
    'SELECT 1'
);
PREPARE stmt_fk FROM @sql_fk;
EXECUTE stmt_fk;
DEALLOCATE PREPARE stmt_fk;

ALTER TABLE `expenses`
    DROP INDEX IF EXISTS `idx_exp_category_id`,
    DROP COLUMN IF EXISTS `expense_category_id`;
