<?php

namespace App\Services;

use App\Core\DB;

final class SalesInvoiceSchema {
    private static bool $ensured = false;

    public static function ensure(): void {
        if (self::$ensured || \App\Core\SchemaGuard::isReady('sales_invoice_schema_v2')) {
            self::$ensured = true;
            return;
        }

        $columns = array_column(DB::fetchAll("SHOW COLUMNS FROM `sales_invoices`"), 'Field');
        if (!in_array('voided_at', $columns, true)) {
            DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `voided_at` DATETIME NULL AFTER `notes`");
            $columns[] = 'voided_at';
        }
        if (!in_array('voided_by', $columns, true)) {
            DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `voided_by` INT NULL AFTER `voided_at`");
            $columns[] = 'voided_by';
        }
        if (!in_array('void_reason', $columns, true)) {
            DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `void_reason` VARCHAR(255) NULL AFTER `voided_by`");
        }
        if (!in_array('void_reused_at', $columns, true)) {
            DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `void_reused_at` DATETIME NULL AFTER `void_reason`");
        }

        $itemColumns = array_column(DB::fetchAll("SHOW COLUMNS FROM `sales_invoice_items`"), 'Field');
        if (!in_array('gst_rate', $itemColumns, true)) {
            DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `gst_rate` DECIMAL(7,4) NULL AFTER `total_price`");
        }
        if (!in_array('gst_amount', $itemColumns, true)) {
            DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `gst_amount` DECIMAL(12,2) NULL AFTER `gst_rate`");
        }
        if (!in_array('mrp_price', $itemColumns, true)) {
            DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `mrp_price` DECIMAL(12,2) NULL AFTER `unit_price`");
        }

        $indexes = array_column(DB::fetchAll("SHOW INDEX FROM `sales_invoices`"), 'Key_name');
        if (!in_array('idx_si_voided_at', $indexes, true)) {
            DB::query("ALTER TABLE `sales_invoices` ADD INDEX `idx_si_voided_at` (`voided_at`)");
        }

        self::$ensured = true;
        \App\Core\SchemaGuard::markReady('sales_invoice_schema_v2');
    }
}
