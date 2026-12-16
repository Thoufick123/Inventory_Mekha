-- Step 3: Additive Index Optimization (Safe, Zero-Data-Loss)
-- Target: Eliminate full-table scans (type=ALL) on label_jobs & product_attributes

ALTER TABLE `label_jobs`
    ADD INDEX `idx_lj_qr_payload` (`qr_payload`),
    ADD INDEX `idx_lj_item_code` (`item_code`),
    ADD INDEX `idx_lj_concern_type_ref` (`concern_id`, `label_type`, `ref_id`);

ALTER TABLE `product_attributes`
    ADD INDEX `idx_pattr_type_sort` (`attribute_type`, `sort_order`, `id`);
