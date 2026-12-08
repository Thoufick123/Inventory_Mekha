-- ============================================================================
-- Phase 2: Index Optimization (ROLLBACK / DOWN Migration)
-- Target: MariaDB 10.11+ / invento_db
-- Safety: Restores original prefix indexes FIRST before dropping new composite
--         indexes so foreign keys never lose a backing index.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- PART A: Restore Original Single-Column / Prefix Indexes
-- ----------------------------------------------------------------------------
ALTER TABLE `audit_log` ADD INDEX IF NOT EXISTS `idx_audit_concern` (`concern_id`);
ALTER TABLE `cashier_shift_denominations` ADD INDEX IF NOT EXISTS `idx_csd_shift_phase` (`shift_id`, `phase`);
ALTER TABLE `doc_sequences` ADD INDEX IF NOT EXISTS `idx_ds_concern` (`concern_id`);
ALTER TABLE `expense_categories` ADD INDEX IF NOT EXISTS `idx_exp_cat_concern` (`concern_id`);
ALTER TABLE `fabric_roll_specs` ADD INDEX IF NOT EXISTS `idx_frs_concern` (`concern_id`);
ALTER TABLE `fabric_roll_spec_overrides` ADD INDEX IF NOT EXISTS `idx_frso_concern` (`concern_id`);
ALTER TABLE `hsn_masters` ADD INDEX IF NOT EXISTS `idx_hsn_concern` (`concern_id`);
ALTER TABLE `pos_coupons` ADD INDEX IF NOT EXISTS `idx_coupon_concern` (`concern_id`);
ALTER TABLE `pos_customer_channels` ADD INDEX IF NOT EXISTS `idx_pcc_concern` (`concern_id`);
ALTER TABLE `stocks` ADD INDEX IF NOT EXISTS `idx_stocks_concern` (`concern_id`);
ALTER TABLE `stock_ledger` ADD INDEX IF NOT EXISTS `idx_ledger_concern` (`concern_id`);
ALTER TABLE `user_concerns` ADD INDEX IF NOT EXISTS `idx_uc_user` (`user_id`);
ALTER TABLE `user_permissions` ADD INDEX IF NOT EXISTS `idx_up_user` (`user_id`);
ALTER TABLE `variants` ADD INDEX IF NOT EXISTS `idx_var_concern` (`concern_id`);

-- ----------------------------------------------------------------------------
-- PART B: Drop Added Phase 2 Indexes
-- ----------------------------------------------------------------------------
ALTER TABLE `outwards`
    DROP INDEX IF EXISTS `idx_outw_dest_concern`,
    DROP INDEX IF EXISTS `idx_outw_concern_date`,
    DROP INDEX IF EXISTS `idx_outw_cutting_id`,
    DROP INDEX IF EXISTS `idx_outw_warehouse_id`,
    DROP INDEX IF EXISTS `idx_outw_concern_outward_no`;

ALTER TABLE `inwards`
    DROP INDEX IF EXISTS `idx_inw_outward_concern`,
    DROP INDEX IF EXISTS `idx_inw_concern_date`,
    DROP INDEX IF EXISTS `idx_inw_concern_inward_no`;

ALTER TABLE `sales_invoices`
    DROP INDEX IF EXISTS `idx_si_concern_void_date_id`,
    DROP INDEX IF EXISTS `idx_si_concern_void_net`,
    DROP INDEX IF EXISTS `idx_si_concern_payment_status`,
    DROP INDEX IF EXISTS `idx_si_applied_coupon`,
    DROP INDEX IF EXISTS `uq_si_concern_invoice_no`;

ALTER TABLE `purchase_bills`
    DROP INDEX IF EXISTS `idx_pb_concern_bill_date`,
    DROP INDEX IF EXISTS `idx_pb_concern_net`,
    DROP INDEX IF EXISTS `idx_pb_concern_payment_status`,
    DROP INDEX IF EXISTS `idx_pb_concern_src_inward`,
    DROP INDEX IF EXISTS `idx_pb_concern_bill_no`;

ALTER TABLE `purchase_bill_items`
    DROP INDEX IF EXISTS `idx_pbi_concern_sec_inward`,
    DROP INDEX IF EXISTS `idx_pbi_sec_inward`;

ALTER TABLE `stock_ledger`
    DROP INDEX IF EXISTS `idx_sl_concern_created_id`;

ALTER TABLE `customers`
    DROP INDEX IF EXISTS `idx_cust_concern_phone`,
    DROP INDEX IF EXISTS `idx_cust_phone`;

ALTER TABLE `expenses`
    DROP INDEX IF EXISTS `idx_exp_concern_date`,
    DROP INDEX IF EXISTS `idx_exp_concern_expense_no`;

ALTER TABLE `cash_transactions`
    DROP INDEX IF EXISTS `idx_ctx_concern_date`,
    DROP INDEX IF EXISTS `idx_ctx_ref`;

ALTER TABLE `cashier_shifts`
    DROP INDEX IF EXISTS `idx_cs_concern_status`,
    DROP INDEX IF EXISTS `idx_cs_concern_shift_no`;

ALTER TABLE `variants`
    DROP INDEX IF EXISTS `idx_var_concern_status_created`;

ALTER TABLE `production_programs`
    DROP INDEX IF EXISTS `idx_pp_concern_status_created`,
    DROP INDEX IF EXISTS `idx_pp_concern_program_no`;

ALTER TABLE `cutting_logs`
    DROP INDEX IF EXISTS `idx_cut_concern_status_created`,
    DROP INDEX IF EXISTS `idx_cut_inw_src_outward`,
    DROP INDEX IF EXISTS `idx_cut_concern_batch_no`,
    DROP INDEX IF EXISTS `idx_cut_concern_log_no`;

ALTER TABLE `stitching_logs`
    DROP INDEX IF EXISTS `idx_stitch_concern_status_created`,
    DROP INDEX IF EXISTS `idx_stitch_cutting_id`,
    DROP INDEX IF EXISTS `idx_stitch_concern_log_no`;

ALTER TABLE `qc_inspections`
    DROP INDEX IF EXISTS `idx_qc_concern_status_created`,
    DROP INDEX IF EXISTS `idx_qc_program_id`,
    DROP INDEX IF EXISTS `idx_qc_stitching_batch`,
    DROP INDEX IF EXISTS `idx_qc_cutting_batch`,
    DROP INDEX IF EXISTS `idx_qc_concern_qc_no`;

ALTER TABLE `batches`
    DROP INDEX IF EXISTS `idx_bt_concern_status_created`,
    DROP INDEX IF EXISTS `idx_bt_qc_batch`,
    DROP INDEX IF EXISTS `idx_bt_program_id`,
    DROP INDEX IF EXISTS `idx_bt_outward_id`,
    DROP INDEX IF EXISTS `idx_bt_warehouse_id`,
    DROP INDEX IF EXISTS `idx_bt_concern_batch_no`;

ALTER TABLE `returns_exchanges`
    DROP INDEX IF EXISTS `idx_re_concern_date`,
    DROP INDEX IF EXISTS `idx_re_concern_return_no`;

ALTER TABLE `purchase_damages`
    DROP INDEX IF EXISTS `idx_pd_concern_damage_no`;

ALTER TABLE `label_jobs`
    DROP INDEX IF EXISTS `idx_label_type_ref`,
    DROP INDEX IF EXISTS `idx_label_concern_created`;
