-- ============================================================================
-- Phase 6: Normalization & Schema Consistency (UP Migration)
-- Target: MariaDB 10.4.32+ / 10.11+ / invento_db
-- Safety: Preserves existing expenses.category column for 100% compatibility,
--         adds nullable expense_category_id FK to expense_categories(id).
-- Rollback: Run 2026_12_08_phase6_schema_consistency_down.sql
-- ============================================================================

ALTER TABLE `expenses`
    ADD COLUMN IF NOT EXISTS `expense_category_id` INT(11) NULL AFTER `category`,
    ADD INDEX IF NOT EXISTS `idx_exp_category_id` (`expense_category_id`);

-- Add FK cleanly if not already present
SET @fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'expenses'
      AND CONSTRAINT_NAME = 'fk_exp_category'
);
SET @sql_fk := IF(
    @fk_exists = 0,
    'ALTER TABLE `expenses` ADD CONSTRAINT `fk_exp_category` FOREIGN KEY (`expense_category_id`) REFERENCES `expense_categories`(`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt_fk FROM @sql_fk;
EXECUTE stmt_fk;
DEALLOCATE PREPARE stmt_fk;

-- Backfill expense_category_id for any existing rows matching expense_categories
UPDATE `expenses` e
JOIN `expense_categories` ec
  ON LOWER(TRIM(e.`category`)) = LOWER(TRIM(ec.`name`))
 AND ec.`concern_id` = e.`concern_id`
SET e.`expense_category_id` = ec.`id`
WHERE e.`expense_category_id` IS NULL;
