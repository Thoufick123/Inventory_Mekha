-- ============================================================================
-- Phase 2: Index Optimization (UP Migration)
-- Target: MariaDB 10.11+ / invento_db
-- Safety: Non-destructive DDL; adds supporting composite indexes BEFORE
--         dropping redundant single-column prefix indexes so all FKs stay backed.
-- Rollback: Run 2026_12_08_phase2_index_optimization_down.sql
-- ============================================================================

-- ----------------------------------------------------------------------------
-- PART A: Add Priority Composite, Date/Status, FK/Lookup, and Verified UNIQUE Indexes
-- ----------------------------------------------------------------------------

-- 1. outwards (Inward dashboard destination filter, outward list, warehouse/cutting lookups)
ALTER TABLE `outwards`
    ADD INDEX IF NOT EXISTS `idx_outw_dest_concern` (`destination_concern_id`, `id`),
    ADD INDEX IF NOT EXISTS `idx_outw_concern_date` (`concern_id`, `outward_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_outw_cutting_id` (`cutting_id`),
    ADD INDEX IF NOT EXISTS `idx_outw_warehouse_id` (`warehouse_id`),
    ADD INDEX IF NOT EXISTS `idx_outw_concern_outward_no` (`concern_id`, `outward_no`);

-- 2. inwards (Outward handshake subqueries, inward date filters)
ALTER TABLE `inwards`
    ADD INDEX IF NOT EXISTS `idx_inw_outward_concern` (`outward_id`, `concern_id`, `id`),
    ADD INDEX IF NOT EXISTS `idx_inw_concern_date` (`concern_id`, `inward_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_inw_concern_inward_no` (`concern_id`, `inward_no`);

-- 3. sales_invoices (POS invoice history, keyset sort, Admin dashboard aggregate, coupon lookup, verified doc UNIQUE)
ALTER TABLE `sales_invoices`
    ADD INDEX IF NOT EXISTS `idx_si_concern_void_date_id` (`concern_id`, `voided_at`, `invoice_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_si_concern_void_net` (`concern_id`, `voided_at`, `net_amount`),
    ADD INDEX IF NOT EXISTS `idx_si_concern_payment_status` (`concern_id`, `payment_status`),
    ADD INDEX IF NOT EXISTS `idx_si_applied_coupon` (`applied_coupon_id`),
    ADD UNIQUE INDEX IF NOT EXISTS `uq_si_concern_invoice_no` (`concern_id`, `invoice_no`);

-- 4. purchase_bills (Purchase date filters, Admin dashboard aggregate, payment/source/inward filters)
ALTER TABLE `purchase_bills`
    ADD INDEX IF NOT EXISTS `idx_pb_concern_bill_date` (`concern_id`, `bill_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_pb_concern_net` (`concern_id`, `net_amount`),
    ADD INDEX IF NOT EXISTS `idx_pb_concern_payment_status` (`concern_id`, `payment_status`),
    ADD INDEX IF NOT EXISTS `idx_pb_concern_src_inward` (`concern_id`, `source_module`, `inward_status`),
    ADD INDEX IF NOT EXISTS `idx_pb_concern_bill_no` (`concern_id`, `bill_no`);

-- 5. purchase_bill_items (RollRegistryService & Purchase Stocks roll filtering)
ALTER TABLE `purchase_bill_items`
    ADD INDEX IF NOT EXISTS `idx_pbi_concern_sec_inward` (`concern_id`, `section_type`, `inward_status`),
    ADD INDEX IF NOT EXISTS `idx_pbi_sec_inward` (`section_type`, `inward_status`);

-- 6. stock_ledger (Concern-wide chronological ledger scans and keyset pagination)
ALTER TABLE `stock_ledger`
    ADD INDEX IF NOT EXISTS `idx_sl_concern_created_id` (`concern_id`, `created_at`, `id`);

-- 7. customers (POS phone lookup and deduplication across concern/phone)
ALTER TABLE `customers`
    ADD INDEX IF NOT EXISTS `idx_cust_concern_phone` (`concern_id`, `phone`),
    ADD INDEX IF NOT EXISTS `idx_cust_phone` (`phone`);

-- 8. expenses & cash_transactions (Finance listing, date range filters, ref lookups)
ALTER TABLE `expenses`
    ADD INDEX IF NOT EXISTS `idx_exp_concern_date` (`concern_id`, `expense_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_exp_concern_expense_no` (`concern_id`, `expense_no`);

ALTER TABLE `cash_transactions`
    ADD INDEX IF NOT EXISTS `idx_ctx_concern_date` (`concern_id`, `txn_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_ctx_ref` (`ref_module`, `ref_id`);

-- 9. cashier_shifts
ALTER TABLE `cashier_shifts`
    ADD INDEX IF NOT EXISTS `idx_cs_concern_status` (`concern_id`, `status`, `id`),
    ADD INDEX IF NOT EXISTS `idx_cs_concern_shift_no` (`concern_id`, `shift_no`);

-- 10. variants
ALTER TABLE `variants`
    ADD INDEX IF NOT EXISTS `idx_var_concern_status_created` (`concern_id`, `status`, `created_at`);

-- 11. production workflow tables (programs, cutting, stitching, qc, batches)
ALTER TABLE `production_programs`
    ADD INDEX IF NOT EXISTS `idx_pp_concern_status_created` (`concern_id`, `status`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_pp_concern_program_no` (`concern_id`, `program_no`);

ALTER TABLE `cutting_logs`
    ADD INDEX IF NOT EXISTS `idx_cut_concern_status_created` (`concern_id`, `status`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_cut_inw_src_outward` (`inward_source_outward_id`),
    ADD INDEX IF NOT EXISTS `idx_cut_concern_batch_no` (`concern_id`, `batch_no`),
    ADD INDEX IF NOT EXISTS `idx_cut_concern_log_no` (`concern_id`, `log_no`);

ALTER TABLE `stitching_logs`
    ADD INDEX IF NOT EXISTS `idx_stitch_concern_status_created` (`concern_id`, `status`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_stitch_cutting_id` (`cutting_id`),
    ADD INDEX IF NOT EXISTS `idx_stitch_concern_log_no` (`concern_id`, `log_no`);

ALTER TABLE `qc_inspections`
    ADD INDEX IF NOT EXISTS `idx_qc_concern_status_created` (`concern_id`, `status`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_qc_program_id` (`program_id`),
    ADD INDEX IF NOT EXISTS `idx_qc_stitching_batch` (`stitching_batch_id`),
    ADD INDEX IF NOT EXISTS `idx_qc_cutting_batch` (`cutting_batch_id`),
    ADD INDEX IF NOT EXISTS `idx_qc_concern_qc_no` (`concern_id`, `qc_no`);

ALTER TABLE `batches`
    ADD INDEX IF NOT EXISTS `idx_bt_concern_status_created` (`concern_id`, `status`, `created_at`),
    ADD INDEX IF NOT EXISTS `idx_bt_qc_batch` (`qc_batch_id`),
    ADD INDEX IF NOT EXISTS `idx_bt_program_id` (`program_id`),
    ADD INDEX IF NOT EXISTS `idx_bt_outward_id` (`outward_id`),
    ADD INDEX IF NOT EXISTS `idx_bt_warehouse_id` (`warehouse_id`),
    ADD INDEX IF NOT EXISTS `idx_bt_concern_batch_no` (`concern_id`, `batch_no`);

-- 12. returns_exchanges & purchase_damages
ALTER TABLE `returns_exchanges`
    ADD INDEX IF NOT EXISTS `idx_re_concern_date` (`concern_id`, `return_date`, `id`),
    ADD INDEX IF NOT EXISTS `idx_re_concern_return_no` (`concern_id`, `return_no`);

ALTER TABLE `purchase_damages`
    ADD INDEX IF NOT EXISTS `idx_pd_concern_damage_no` (`concern_id`, `damage_no`);

-- 13. label_jobs
ALTER TABLE `label_jobs`
    ADD INDEX IF NOT EXISTS `idx_label_type_ref` (`label_type`, `ref_id`),
    ADD INDEX IF NOT EXISTS `idx_label_concern_created` (`concern_id`, `created_at`, `id`);

-- ----------------------------------------------------------------------------
-- PART B: Drop 14 Verified Redundant Leftmost-Prefix Indexes
-- (Every FK remains backed by the superset composite/PK index)
-- ----------------------------------------------------------------------------
ALTER TABLE `audit_log` DROP INDEX IF EXISTS `idx_audit_concern`;
ALTER TABLE `cashier_shift_denominations` DROP INDEX IF EXISTS `idx_csd_shift_phase`;
ALTER TABLE `doc_sequences` DROP INDEX IF EXISTS `idx_ds_concern`;
ALTER TABLE `expense_categories` DROP INDEX IF EXISTS `idx_exp_cat_concern`;
ALTER TABLE `fabric_roll_specs` DROP INDEX IF EXISTS `idx_frs_concern`;
ALTER TABLE `fabric_roll_spec_overrides` DROP INDEX IF EXISTS `idx_frso_concern`;
ALTER TABLE `hsn_masters` DROP INDEX IF EXISTS `idx_hsn_concern`;
ALTER TABLE `pos_coupons` DROP INDEX IF EXISTS `idx_coupon_concern`;
ALTER TABLE `pos_customer_channels` DROP INDEX IF EXISTS `idx_pcc_concern`;
ALTER TABLE `stocks` DROP INDEX IF EXISTS `idx_stocks_concern`;
ALTER TABLE `stock_ledger` DROP INDEX IF EXISTS `idx_ledger_concern`;
ALTER TABLE `user_concerns` DROP INDEX IF EXISTS `idx_uc_user`;
ALTER TABLE `user_permissions` DROP INDEX IF EXISTS `idx_up_user`;
ALTER TABLE `variants` DROP INDEX IF EXISTS `idx_var_concern`;
