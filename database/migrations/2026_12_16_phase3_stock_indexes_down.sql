-- Phase 3 Step 2 Rollback: Remove additive indexes added in 2026_12_16_phase3_stock_indexes_up.sql

ALTER TABLE `stitching_items`
    DROP INDEX `idx_si_variant_id`,
    DROP INDEX `idx_si_variant_cat_id`;

ALTER TABLE `cutting_items`
    DROP INDEX `idx_ci_variant_id`;
