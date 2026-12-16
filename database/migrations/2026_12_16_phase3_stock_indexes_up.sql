-- Phase 3 Step 2: Additive composite indexes for StockController & production lookup queries

ALTER TABLE `stitching_items`
    ADD INDEX `idx_si_variant_id` (`variant_id`, `id`),
    ADD INDEX `idx_si_variant_cat_id` (`variant_id`, `catalog_id`, `id`);

ALTER TABLE `cutting_items`
    ADD INDEX `idx_ci_variant_id` (`variant_id`, `id`);
