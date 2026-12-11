<?php

namespace App\Services;

use App\Core\DB;

final class AssetTransferSchema {
    private static bool $ensured = false;

    public static function ensure(): void {
        if (self::$ensured) {
            return;
        }
        if (!\App\Core\SchemaGuard::isReady('asset_transfer_schema')) {

        DB::query("
            CREATE TABLE IF NOT EXISTS `outward_asset_items` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `concern_id` INT NOT NULL,
                `outward_id` INT NOT NULL,
                `asset_id` INT NOT NULL,
                `asset_source_concern_id` INT NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_oai_outward_asset` (`outward_id`, `asset_id`),
                KEY `idx_oai_asset` (`asset_id`),
                KEY `idx_oai_concern` (`concern_id`),
                CONSTRAINT `fk_oai_outward` FOREIGN KEY (`outward_id`) REFERENCES `outwards` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_oai_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        DB::query("
            CREATE TABLE IF NOT EXISTS `inward_asset_items` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `concern_id` INT NOT NULL,
                `inward_id` INT NOT NULL,
                `outward_asset_item_id` INT NOT NULL,
                `asset_id` INT NOT NULL,
                `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_iai_outward_asset_item` (`outward_asset_item_id`),
                KEY `idx_iai_asset` (`asset_id`),
                KEY `idx_iai_concern` (`concern_id`),
                CONSTRAINT `fk_iai_inward` FOREIGN KEY (`inward_id`) REFERENCES `inwards` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_iai_outward_asset_item` FOREIGN KEY (`outward_asset_item_id`) REFERENCES `outward_asset_items` (`id`),
                CONSTRAINT `fk_iai_asset` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        \App\Core\SchemaGuard::markReady('asset_transfer_schema');
        }

        if (!\App\Core\SchemaGuard::isReady('asset_transfer_qty_schema')) {
            $oaiCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `outward_asset_items`"), 'Field');
            if (!in_array('qty', $oaiCols, true)) {
                DB::query("ALTER TABLE `outward_asset_items` ADD COLUMN `qty` INT NOT NULL DEFAULT 1 AFTER `asset_source_concern_id`");
            }
            if (!in_array('unit_codes', $oaiCols, true)) {
                DB::query("ALTER TABLE `outward_asset_items` ADD COLUMN `unit_codes` TEXT NULL AFTER `qty`");
            }
            if (!in_array('is_partial', $oaiCols, true)) {
                DB::query("ALTER TABLE `outward_asset_items` ADD COLUMN `is_partial` TINYINT(1) NOT NULL DEFAULT 0 AFTER `unit_codes`");
            }
            if (!in_array('destination_asset_id', $oaiCols, true)) {
                DB::query("ALTER TABLE `outward_asset_items` ADD COLUMN `destination_asset_id` INT NULL AFTER `is_partial`");
            }

            $iaiCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `inward_asset_items`"), 'Field');
            if (!in_array('qty', $iaiCols, true)) {
                DB::query("ALTER TABLE `inward_asset_items` ADD COLUMN `qty` INT NOT NULL DEFAULT 1 AFTER `asset_id`");
            }
            if (!in_array('unit_codes', $iaiCols, true)) {
                DB::query("ALTER TABLE `inward_asset_items` ADD COLUMN `unit_codes` TEXT NULL AFTER `qty`");
            }
            \App\Core\SchemaGuard::markReady('asset_transfer_qty_schema');
        }

        self::ensureUnitStatusSchema();
        self::$ensured = true;
    }

    public static function ensureUnitStatusSchema(): void {
        if (\App\Core\SchemaGuard::isReady('asset_unit_status_schema')) {
            return;
        }
        if (!DB::fetchValue("SHOW TABLES LIKE 'asset_unit_assignments'")) {
            return;
        }

        $unitCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `asset_unit_assignments`"), 'Field');
        if (!in_array('status', $unitCols, true)) {
            DB::query("ALTER TABLE `asset_unit_assignments` ADD COLUMN `status` VARCHAR(20) NOT NULL DEFAULT 'active' AFTER `staff_name`");
            DB::query(
                "UPDATE asset_unit_assignments aua
                 INNER JOIN assets a ON a.id = aua.asset_id
                 SET aua.status = CASE
                     WHEN a.status IN ('active', 'maintenance', 'disposed') THEN a.status
                     ELSE 'active'
                 END"
            );
        }
        \App\Core\SchemaGuard::markReady('asset_unit_status_schema');
    }
}
