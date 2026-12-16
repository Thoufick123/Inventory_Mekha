-- Step 3 Rollback: Remove additive indexes added in 2026_12_16_step3_additive_indexes_up.sql

ALTER TABLE `label_jobs`
    DROP INDEX `idx_lj_qr_payload`,
    DROP INDEX `idx_lj_item_code`,
    DROP INDEX `idx_lj_concern_type_ref`;

ALTER TABLE `product_attributes`
    DROP INDEX `idx_pattr_type_sort`;
