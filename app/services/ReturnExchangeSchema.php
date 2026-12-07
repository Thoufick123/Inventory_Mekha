<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class ReturnExchangeSchema {
    private static bool $ensured = false;

    public static function ensure(): void {
        if (self::$ensured || \App\Core\SchemaGuard::isReady('return_exchange_schema')) {
            self::$ensured = true;
            return;
        }

        $returnItemColumns = array_column(
            DB::fetchAll("SHOW COLUMNS FROM `production_return_exchange_items`"),
            'Field'
        );
        if (!in_array('sales_invoice_item_id', $returnItemColumns, true)) {
            DB::query("ALTER TABLE `production_return_exchange_items` ADD COLUMN `sales_invoice_item_id` INT NULL");
        }
        if (!in_array('scanned_codes', $returnItemColumns, true)) {
            DB::query("ALTER TABLE `production_return_exchange_items` ADD COLUMN `scanned_codes` TEXT NULL");
        }
        if (!in_array('tax_amount', $returnItemColumns, true)) {
            DB::query("ALTER TABLE `production_return_exchange_items` ADD COLUMN `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `unit_price`");
        }

        $invoiceItemColumns = array_column(
            DB::fetchAll("SHOW COLUMNS FROM `sales_invoice_items`"),
            'Field'
        );
        if (!in_array('scanned_codes', $invoiceItemColumns, true)) {
            DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `scanned_codes` TEXT NULL");
        }

        self::$ensured = true;
        \App\Core\SchemaGuard::markReady('return_exchange_schema');
    }
}
