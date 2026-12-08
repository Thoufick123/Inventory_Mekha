-- ============================================================================
-- Phase 5: Transaction & Data Integrity Constraints (UP Migration)
-- Target: MariaDB 10.4.32+ / 10.11+ / invento_db
-- Safety: Validated 0 negative stock/ledger rows and 0 duplicate doc numbers.
--         Enforces non-negative stock CHECK constraints and UNIQUE document
--         numbers across all remaining sequence-locked document tables.
-- Rollback: Run 2026_12_08_phase5_integrity_constraints_down.sql
-- ============================================================================

-- 1. Database-level CHECK constraints for stock & ledger non-negativity
ALTER TABLE `stocks`
    ADD CONSTRAINT IF NOT EXISTS `chk_stocks_qty_non_negative` CHECK (`qty` >= 0);

ALTER TABLE `stock_ledger`
    ADD CONSTRAINT IF NOT EXISTS `chk_sl_qty_non_negative` CHECK (`qty_in` >= 0 AND `qty_out` >= 0);

-- 2. Promote staged Phase 2 document-number indexes to UNIQUE (concern_id, <doc_no>)
ALTER TABLE `purchase_bills`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_pb_concern_bill_no` (`concern_id`, `bill_no`),
    DROP INDEX IF EXISTS `idx_pb_concern_bill_no`;

ALTER TABLE `inwards`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_inw_concern_inward_no` (`concern_id`, `inward_no`),
    DROP INDEX IF EXISTS `idx_inw_concern_inward_no`;

ALTER TABLE `outwards`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_outw_concern_outward_no` (`concern_id`, `outward_no`),
    DROP INDEX IF EXISTS `idx_outw_concern_outward_no`;

ALTER TABLE `expenses`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_exp_concern_expense_no` (`concern_id`, `expense_no`),
    DROP INDEX IF EXISTS `idx_exp_concern_expense_no`;

ALTER TABLE `cashier_shifts`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_cs_concern_shift_no` (`concern_id`, `shift_no`),
    DROP INDEX IF EXISTS `idx_cs_concern_shift_no`;

ALTER TABLE `returns_exchanges`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_re_concern_return_no` (`concern_id`, `return_no`),
    DROP INDEX IF EXISTS `idx_re_concern_return_no`;

ALTER TABLE `production_programs`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_pp_concern_program_no` (`concern_id`, `program_no`),
    DROP INDEX IF EXISTS `idx_pp_concern_program_no`;

ALTER TABLE `batches`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_bt_concern_batch_no` (`concern_id`, `batch_no`),
    DROP INDEX IF EXISTS `idx_bt_concern_batch_no`;

ALTER TABLE `cutting_logs`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_cut_concern_log_no` (`concern_id`, `log_no`),
    DROP INDEX IF EXISTS `idx_cut_concern_log_no`;

ALTER TABLE `stitching_logs`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_stitch_concern_log_no` (`concern_id`, `log_no`),
    DROP INDEX IF EXISTS `idx_stitch_concern_log_no`;

ALTER TABLE `qc_inspections`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_qc_concern_qc_no` (`concern_id`, `qc_no`),
    DROP INDEX IF EXISTS `idx_qc_concern_qc_no`;

ALTER TABLE `purchase_damages`
    ADD UNIQUE INDEX IF NOT EXISTS `uq_pd_concern_damage_no` (`concern_id`, `damage_no`),
    DROP INDEX IF EXISTS `idx_pd_concern_damage_no`;
