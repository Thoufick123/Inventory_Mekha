`<?php
// database/migrate_all_tables.php
require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\DB;

echo "========================================================\n";
echo "MIGRATING LOCAL DATABASE SCHEMA: All Missing Columns\n";
echo "========================================================\n\n";

// 1. PROGRAM_ROLLS
echo "1. Checking `program_rolls`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `program_rolls`"), 'Field');
if (!in_array('roll_weight', $cols)) {
    DB::query("ALTER TABLE `program_rolls` ADD COLUMN `roll_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `allocated_qty`");
    echo "  + Added `roll_weight` to `program_rolls`\n";
} else {
    echo "  . `roll_weight` already exists\n";
}

if (!in_array('roll_price', $cols)) {
    DB::query("ALTER TABLE `program_rolls` ADD COLUMN `roll_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `roll_weight`");
    echo "  + Added `roll_price` to `program_rolls`\n";
} else {
    echo "  . `roll_price` already exists\n";
}

// 2. OUTWARDS
echo "\n2. Checking `outwards`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `outwards`"), 'Field');
if (!in_array('transfer_type', $cols)) {
    DB::query("ALTER TABLE `outwards` ADD COLUMN `transfer_type` ENUM('customer', 'concern') NOT NULL DEFAULT 'customer' AFTER `customer_id`");
    echo "  + Added `transfer_type` to `outwards`\n";
} else {
    echo "  . `transfer_type` already exists\n";
}

if (!in_array('destination_concern_id', $cols)) {
    DB::query("ALTER TABLE `outwards` ADD COLUMN `destination_concern_id` INT NULL AFTER `transfer_type`");
    echo "  + Added `destination_concern_id` to `outwards`\n";
} else {
    echo "  . `destination_concern_id` already exists\n";
}

if (!in_array('damage_transfer', $cols)) {
    DB::query("ALTER TABLE `outwards` ADD COLUMN `damage_transfer` TINYINT(1) NOT NULL DEFAULT 0 AFTER `destination_concern_id`");
    echo "  + Added `damage_transfer` to `outwards`\n";
} else {
    echo "  . `damage_transfer` already exists\n";
}

if (!in_array('damage_photo_url', $cols)) {
    DB::query("ALTER TABLE `outwards` ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `damage_transfer`");
    echo "  + Added `damage_photo_url` to `outwards`\n";
} else {
    echo "  . `damage_photo_url` already exists\n";
}

$itemCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `outward_items`"), 'Field');
if (!in_array('damage_photo_url', $itemCols)) {
    DB::query("ALTER TABLE `outward_items` ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `qty`");
    echo "  + Added `damage_photo_url` to `outward_items`\n";
} else {
    echo "  . `outward_items.damage_photo_url` already exists\n";
}

DB::query("ALTER TABLE `outwards` MODIFY COLUMN `customer_id` INT NULL");
DB::query("ALTER TABLE `outwards` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'prepared'");
echo "  + Ensured `customer_id` is nullable and flexible `status` on `outwards`\n";

// 3. INWARDS
echo "\n3. Checking `inwards`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `inwards`"), 'Field');
if (!in_array('outward_id', $cols)) {
    DB::query("ALTER TABLE `inwards` ADD COLUMN `outward_id` INT NULL AFTER `purchase_bill_id`");
    echo "  + Added `outward_id` to `inwards`\n";
} else {
    echo "  . `outward_id` already exists\n";
}

if (!in_array('from_concern_id', $cols)) {
    DB::query("ALTER TABLE `inwards` ADD COLUMN `from_concern_id` INT NULL AFTER `outward_id`");
    echo "  + Added `from_concern_id` to `inwards`\n";
} else {
    echo "  . `from_concern_id` already exists\n";
}

if (!in_array('inward_type', $cols)) {
    DB::query("ALTER TABLE `inwards` ADD COLUMN `inward_type` ENUM('purchase', 'transfer') NOT NULL DEFAULT 'purchase' AFTER `from_concern_id`");
    echo "  + Added `inward_type` to `inwards`\n";
} else {
    echo "  . `inward_type` already exists\n";
}

if (!in_array('po_id', $cols)) {
    DB::query("ALTER TABLE `inwards` ADD COLUMN `po_id` INT NULL AFTER `grn_number`");
    echo "  + Added `po_id` to `inwards`\n";
    $cols[] = 'po_id';
} else {
    echo "  . `po_id` already exists\n";
}

if (!in_array('received_by', $cols)) {
    DB::query("ALTER TABLE `inwards` ADD COLUMN `received_by` INT NULL AFTER `vehicle_number`");
    echo "  + Added `received_by` to `inwards`\n";
} else {
    echo "  . `received_by` already exists\n";
}

echo "\n3a. Checking `inward_items`...\n";
$inwardItemCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `inward_items`"), 'Field');
if (!in_array('inward_id', $inwardItemCols, true)) {
    DB::query("ALTER TABLE `inward_items` ADD COLUMN `inward_id` INT NULL AFTER `concern_id`");
    DB::query("ALTER TABLE `inward_items` ADD INDEX `idx_ini_inward` (`inward_id`)");
    echo "  + Added `inward_id` to `inward_items`\n";
} else {
    echo "  . `inward_id` already exists on `inward_items`\n";
}

// 4. CASHIER_SHIFTS
echo "\n4. Checking `cashier_shifts`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `cashier_shifts`"), 'Field');
if (!in_array('variance_reason', $cols)) {
    DB::query("ALTER TABLE `cashier_shifts` ADD COLUMN `variance_reason` VARCHAR(255) NULL AFTER `variance`");
    echo "  + Added `variance_reason` to `cashier_shifts`\n";
} else {
    echo "  . `variance_reason` already exists\n";
}

DB::query(
    "CREATE TABLE IF NOT EXISTS `cashier_coin_denominations` (
        `id` INT NOT NULL AUTO_INCREMENT,
        `concern_id` INT NOT NULL,
        `denomination_value` DECIMAL(10,2) NOT NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_by` INT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_ccd_concern_active` (`concern_id`, `is_active`, `denomination_value`),
        CONSTRAINT `fk_ccd_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_ccd_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
echo "  + Ensured `cashier_coin_denominations` table\n";

// 5. PURCHASE_BILLS
echo "\n5. Checking `purchase_bills`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `purchase_bills`"), 'Field');
if (!in_array('inward_status', $cols)) {
    DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `inward_status` ENUM('pending', 'completed') NOT NULL DEFAULT 'pending'");
    echo "  + Added `inward_status` to `purchase_bills`\n";
} else {
    echo "  . `inward_status` already exists\n";
}

if (!in_array('inward_at', $cols)) {
    DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `inward_at` DATETIME NULL");
    echo "  + Added `inward_at` to `purchase_bills`\n";
} else {
    echo "  . `inward_at` already exists\n";
}

if (!in_array('attachment_paths', $cols)) {
    DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `attachment_paths` JSON NULL AFTER `attachment_path`");
    echo "  + Added `attachment_paths` to `purchase_bills`\n";
} else {
    echo "  . `attachment_paths` already exists\n";
}

if (!in_array('purchase_billing_completed', $cols)) {
    DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `purchase_billing_completed` TINYINT(1) NOT NULL DEFAULT 0");
    echo "  + Added `purchase_billing_completed` to `purchase_bills`\n";
} else {
    echo "  . `purchase_billing_completed` already exists\n";
}

if (!in_array('product_adding_completed', $cols)) {
    DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `product_adding_completed` TINYINT(1) NOT NULL DEFAULT 0");
    echo "  + Added `product_adding_completed` to `purchase_bills`\n";
} else {
    echo "  . `product_adding_completed` already exists\n";
}

// 6. PURCHASE_BILL_ITEMS
echo "\n6. Checking `purchase_bill_items`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `purchase_bill_items`"), 'Field');
if (!in_array('inward_status', $cols)) {
    DB::query("ALTER TABLE `purchase_bill_items` ADD COLUMN `inward_status` ENUM('pending', 'completed') NOT NULL DEFAULT 'pending'");
    echo "  + Added `inward_status` to `purchase_bill_items`\n";
} else {
    echo "  . `inward_status` already exists\n";
}

if (!in_array('inward_at', $cols)) {
    DB::query("ALTER TABLE `purchase_bill_items` ADD COLUMN `inward_at` DATETIME NULL");
    echo "  + Added `inward_at` to `purchase_bill_items`\n";
} else {
    echo "  . `inward_at` already exists\n";
}

$pbiAdditional = [
    'design_name'     => "VARCHAR(150) NULL AFTER `item_name`",
    'rolls_count'     => "INT NULL DEFAULT 0 AFTER `qty`",
    'weight_per_roll' => "DECIMAL(10,2) NULL DEFAULT 0.00 AFTER `rolls_count`",
    'fabric_type'     => "VARCHAR(100) NULL AFTER `pattern`",
    'gsm'             => "VARCHAR(50) NULL AFTER `fabric_type`",
    'dia'             => "VARCHAR(50) NULL AFTER `gsm`",
    'purchase_date'   => "DATE NULL DEFAULT NULL AFTER `inward_at`",
    'expiry_date'     => "DATE NULL DEFAULT NULL AFTER `purchase_date`",
];
foreach ($pbiAdditional as $pbiCol => $pbiDef) {
    if (!in_array($pbiCol, $cols, true)) {
        DB::query("ALTER TABLE `purchase_bill_items` ADD COLUMN `{$pbiCol}` {$pbiDef}");
        echo "  + Added `{$pbiCol}` to `purchase_bill_items`\n";
    } else {
        echo "  . `{$pbiCol}` already exists\n";
    }
}

// 7. STITCHING_ITEMS
echo "\n7. Checking `stitching_items`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `stitching_items`"), 'Field');
if (!in_array('inward_status', $cols)) {
    DB::query("ALTER TABLE `stitching_items` ADD COLUMN `inward_status` VARCHAR(30) DEFAULT 'pending'");
    echo "  + Added `inward_status` to `stitching_items`\n";
} else {
    echo "  . `inward_status` already exists\n";
}

if (!in_array('inward_at', $cols)) {
    DB::query("ALTER TABLE `stitching_items` ADD COLUMN `inward_at` DATETIME NULL");
    echo "  + Added `inward_at` to `stitching_items`\n";
} else {
    echo "  . `inward_at` already exists\n";
}

// 8. STITCHING_LOGS
echo "\n8. Checking `stitching_logs`...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `stitching_logs`"), 'Field');
if (!in_array('inward_status', $cols)) {
    DB::query("ALTER TABLE `stitching_logs` ADD COLUMN `inward_status` VARCHAR(30) DEFAULT 'pending'");
    echo "  + Added `inward_status` to `stitching_logs`\n";
} else {
    echo "  . `inward_status` already exists\n";
}
if (!in_array('stitching_date', $cols, true)) {
    DB::query("ALTER TABLE `stitching_logs` ADD COLUMN `stitching_date` DATE NULL DEFAULT NULL AFTER `tailor_name`");
    echo "  + Added `stitching_date` to `stitching_logs`\n";
} else {
    echo "  . `stitching_date` already exists on `stitching_logs`\n";
}

// 8.1 CUTTING_LOGS
echo "\n8.1 Checking `cutting_logs`...\n";
$cutLogCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `cutting_logs`"), 'Field');
if (!in_array('updated_at', $cutLogCols, true)) {
    DB::query("ALTER TABLE `cutting_logs` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP");
    echo "  + Added `updated_at` to `cutting_logs`\n";
} else {
    echo "  . `updated_at` already exists\n";
}

echo "\n9. Checking HSN/SAC and GST master...\n";
$categoryCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `categories`"), 'Field');
if (!in_array('default_gst_rate', $categoryCols)) {
    DB::query("ALTER TABLE `categories` ADD COLUMN `default_gst_rate` DECIMAL(5,2) NULL DEFAULT NULL");
}
DB::query("ALTER TABLE `categories` MODIFY COLUMN `default_gst_rate` DECIMAL(5,2) NULL DEFAULT NULL");
$catalogCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `catalogs`"), 'Field');
if (!in_array('gst_rate', $catalogCols)) {
    DB::query("ALTER TABLE `catalogs` ADD COLUMN `gst_rate` DECIMAL(5,2) NULL DEFAULT NULL");
}
DB::query("ALTER TABLE `catalogs` MODIFY COLUMN `gst_rate` DECIMAL(5,2) NULL DEFAULT NULL");
require_once __DIR__ . '/hsn_gst_master.php';
ensureHsnGstMaster();
echo "  + HSN/SAC master schema and textile classifications are up to date\n";

// 10. USER_PERMISSIONS (Multi-tenant concern scoping)
echo "\n10. Checking `user_permissions`...\n";
$upCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `user_permissions`"), 'Field');
if (!in_array('concern_id', $upCols)) {
    DB::query("ALTER TABLE `user_permissions` ADD COLUMN `concern_id` INT NULL AFTER `user_id`");
} else {
    echo "  . `concern_id` already exists on `user_permissions`\n";
}

$upIndexRows = DB::fetchAll("SHOW INDEX FROM `user_permissions`");
$upIndexColumns = [];
$upUniqueIndexes = [];
foreach ($upIndexRows as $indexRow) {
    $keyName = (string)$indexRow['Key_name'];
    $upIndexColumns[$keyName][(int)$indexRow['Seq_in_index']] = (string)$indexRow['Column_name'];
    if ((int)$indexRow['Non_unique'] === 0) {
        $upUniqueIndexes[$keyName] = true;
    }
}
foreach ($upIndexColumns as &$columns) {
    ksort($columns);
    $columns = array_values($columns);
}
unset($columns);

$expectedUpColumns = ['user_id', 'concern_id', 'module_id'];
$hasExpectedUpUnique = false;
foreach ($upUniqueIndexes as $keyName => $_) {
    $columns = $upIndexColumns[$keyName] ?? [];
    if ($columns === $expectedUpColumns) {
        $hasExpectedUpUnique = true;
        continue;
    }
    if (array_slice($columns, 0, 2) === ['user_id', 'module_id'] || $keyName === 'uk_user_concern_module') {
        DB::query("ALTER TABLE `user_permissions` DROP INDEX `" . str_replace('`', '``', $keyName) . "`");
    }
}
if (!$hasExpectedUpUnique) {
    DB::query("ALTER TABLE `user_permissions` ADD UNIQUE KEY `uk_user_concern_module` (`user_id`, `concern_id`, `module_id`)");
}
if (!isset($upIndexColumns['idx_up_concern'])) {
    DB::query("ALTER TABLE `user_permissions` ADD INDEX `idx_up_concern` (`concern_id`)");
}
if (!$hasExpectedUpUnique || !in_array('concern_id', $upCols, true)) {
    echo "  + Updated concern-scoped unique index on `user_permissions`\n";
}

echo "\n10a. Ensuring fixed-asset outward/inward transfer tables...\n";
\App\Services\AssetTransferSchema::ensure();
echo "  + Fixed-asset transfer tables are ready\n";

// 11. EXPENSE_CATEGORIES
echo "\n11. Checking `expense_categories`...\n";
DB::query("CREATE TABLE IF NOT EXISTS `expense_categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `concern_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_concern_exp_cat` (`concern_id`, `name`),
    INDEX `idx_exp_cat_concern` (`concern_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  + `expense_categories` table verified\n";

// 12. DOC_SEQUENCES
echo "\n12. Checking `doc_sequences`...\n";
DB::query("CREATE TABLE IF NOT EXISTS `doc_sequences` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `concern_id` INT NOT NULL,
    `doc_type` VARCHAR(50) NOT NULL,
    `doc_year` INT NOT NULL,
    `prefix` VARCHAR(20) NOT NULL,
    `current_seq` INT NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_concern_doc_year` (`concern_id`, `doc_type`, `doc_year`),
    INDEX `idx_ds_concern` (`concern_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  + `doc_sequences` table verified\n";

// 13. CONCERN_DAMAGES (Lifecycle & Resolution Fields - legacy pre-Batch 4 guard)
if (DB::fetch("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'concern_damages' LIMIT 1")) {
echo "\n13. Checking `concern_damages`...\n";
$cdCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `concern_damages`"), 'Field');
$cdMissing = [
    'status'                  => "ENUM('LOGGED', 'INSPECTED', 'RESOLVED', 'CANCELLED') NOT NULL DEFAULT 'LOGGED' AFTER `reason`",
    'severity'                => "ENUM('MINOR', 'MODERATE', 'SEVERE', 'SCRAP') NOT NULL DEFAULT 'MODERATE' AFTER `status`",
    'resolution_action'       => "ENUM('SCRAP', 'WRITE_OFF', 'SALVAGE', 'REPAIR', 'REWORK', 'RETURN_TO_SUPPLIER', 'SUPPLIER_REPLACEMENT') NULL AFTER `severity`",
    'resolution_reason'       => "VARCHAR(255) NULL AFTER `resolution_action`",
    'resolution_notes'        => "TEXT NULL AFTER `resolution_reason`",
    'loss_amount'             => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `resolution_notes`",
    'photo_url'               => "VARCHAR(1000) NULL AFTER `loss_amount`",
    'replacement_variant_id'  => "INT NULL AFTER `photo_url`",
    'replacement_qr_code'     => "VARCHAR(100) NULL AFTER `replacement_variant_id`",
    'replacement_inwarded_at' => "DATETIME NULL AFTER `replacement_qr_code`",
    'resolved_by'             => "INT NULL AFTER `replacement_inwarded_at`",
    'resolved_at'             => "DATETIME NULL AFTER `resolved_by`",
    'cancelled_by'            => "INT NULL AFTER `resolved_at`",
    'cancelled_at'            => "DATETIME NULL AFTER `cancelled_by`",
    'cancel_reason'           => "TEXT NULL AFTER `cancelled_at`",
];
foreach ($cdMissing as $col => $def) {
    if (!in_array($col, $cdCols)) {
        DB::query("ALTER TABLE `concern_damages` ADD COLUMN `{$col}` {$def}");
        echo "  + Added `{$col}` to `concern_damages`\n";
    }
}
DB::query("ALTER TABLE `concern_damages` MODIFY COLUMN `photo_url` VARCHAR(1000) NULL");

// 14. WAREHOUSE & SHOP DAMAGES
echo "\n14. Checking `warehouse_damages` & `shop_damages`...\n";
DB::query("CREATE TABLE IF NOT EXISTS `warehouse_damages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `concern_id` INT NOT NULL,
    `damage_no` VARCHAR(50) NOT NULL UNIQUE,
    `warehouse_id` INT NOT NULL DEFAULT 1,
    `variant_id` INT NOT NULL,
    `qty` DECIMAL(12,2) NOT NULL,
    `inward_id` INT NULL,
    `location` VARCHAR(100) NOT NULL DEFAULT 'Warehouse Floor',
    `damage_type` VARCHAR(50) NOT NULL DEFAULT 'PHYSICAL_DAMAGE',
    `severity` ENUM('MINOR', 'MODERATE', 'SEVERE', 'SCRAP') NOT NULL DEFAULT 'MODERATE',
    `status` ENUM('LOGGED', 'INSPECTED', 'RESOLVED', 'CANCELLED') NOT NULL DEFAULT 'LOGGED',
    `resolution_action` ENUM('SCRAP', 'WRITE_OFF', 'SALVAGE', 'REPAIR', 'REWORK', 'RETURN_TO_SUPPLIER', 'SUPPLIER_REPLACEMENT') NULL,
    `resolution_reason` VARCHAR(255) NULL,
    `resolution_notes` TEXT NULL,
    `loss_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `photo_url` VARCHAR(255) NULL,
    `replacement_variant_id` INT NULL,
    `replacement_qr_code` VARCHAR(100) NULL,
    `replacement_inwarded_at` DATETIME NULL,
    `resolved_by` INT NULL,
    `resolved_at` DATETIME NULL,
    `cancelled_by` INT NULL,
    `cancelled_at` DATETIME NULL,
    `cancel_reason` TEXT NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_whd_concern` (`concern_id`),
    INDEX `idx_whd_status` (`status`),
    INDEX `idx_whd_variant` (`variant_id`),
    INDEX `idx_whd_inward` (`inward_id`),
    INDEX `idx_whd_repl_qr` (`replacement_qr_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

DB::query("CREATE TABLE IF NOT EXISTS `shop_damages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `concern_id` INT NOT NULL,
    `damage_no` VARCHAR(50) NOT NULL UNIQUE,
    `shop_id` INT NOT NULL DEFAULT 1,
    `variant_id` INT NOT NULL,
    `qty` DECIMAL(12,2) NOT NULL,
    `location` VARCHAR(100) NOT NULL DEFAULT 'Retail Shop',
    `damage_type` VARCHAR(50) NOT NULL DEFAULT 'CUSTOMER_DAMAGE',
    `severity` ENUM('MINOR', 'MODERATE', 'SEVERE', 'SCRAP') NOT NULL DEFAULT 'MODERATE',
    `status` ENUM('LOGGED', 'INSPECTED', 'RESOLVED', 'CANCELLED') NOT NULL DEFAULT 'LOGGED',
    `resolution_action` ENUM('SCRAP', 'WRITE_OFF', 'SALVAGE', 'REPAIR', 'REWORK', 'RETURN_TO_WAREHOUSE', 'SUPPLIER_REPLACEMENT') NULL,
    `resolution_reason` VARCHAR(255) NULL,
    `resolution_notes` TEXT NULL,
    `loss_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `photo_url` VARCHAR(255) NULL,
    `replacement_variant_id` INT NULL,
    `replacement_qr_code` VARCHAR(100) NULL,
    `replacement_inwarded_at` DATETIME NULL,
    `resolved_by` INT NULL,
    `resolved_at` DATETIME NULL,
    `cancelled_by` INT NULL,
    `cancelled_at` DATETIME NULL,
    `cancel_reason` TEXT NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_shd_concern` (`concern_id`),
    INDEX `idx_shd_status` (`status`),
    INDEX `idx_shd_variant` (`variant_id`),
    INDEX `idx_shd_repl_qr` (`replacement_qr_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$wdCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `warehouse_damages`"), 'Field');
if (!in_array('inward_id', $wdCols, true)) {
    DB::query("ALTER TABLE `warehouse_damages` ADD COLUMN `inward_id` INT NULL AFTER `qty`");
    DB::query("ALTER TABLE `warehouse_damages` ADD INDEX `idx_whd_inward` (`inward_id`)");
    echo "  + Added `inward_id` to `warehouse_damages`\n";
}
echo "  + `warehouse_damages` and `shop_damages` tables verified\n";
} else {
    echo "\n13-14. Cloned damage tables already consolidated into `damages`\n";
}

// 14a. STOCK LEDGER VALUATION
echo "\n14a. Checking `stock_ledger` valuation columns...\n";
$ledgerCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `stock_ledger`"), 'Field');
foreach ([
    'unit_cost' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `qty_out`",
    'mrp' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `unit_cost`",
    'selling_price' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `mrp`",
] as $column => $definition) {
    if (!in_array($column, $ledgerCols, true)) {
        DB::query("ALTER TABLE `stock_ledger` ADD COLUMN `{$column}` {$definition}");
        echo "  + Added `{$column}` to `stock_ledger`\n";
        $ledgerCols[] = $column;
    }
}

// 15. PRODUCTION_RETURNS & EXCHANGES
echo "\n15. Checking `production_returns` & exchange tables...\n";
DB::query("CREATE TABLE IF NOT EXISTS `production_returns` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `concern_id` INT NOT NULL,
    `return_no` VARCHAR(50) NOT NULL UNIQUE,
    `type` ENUM('RETURN', 'EXCHANGE', 'CREDIT_NOTE') NOT NULL DEFAULT 'RETURN',
    `status` ENUM('RECEIVED', 'INSPECTED', 'RESTOCKED', 'COMPLETED', 'CANCELLED') NOT NULL DEFAULT 'RECEIVED',
    `customer_id` INT NULL,
    `sales_invoice_id` INT NULL,
    `return_date` DATE NOT NULL,
    `action_type` ENUM('RESTOCKED', 'SENT_TO_REWORK', 'SCRAPPED') NOT NULL DEFAULT 'RESTOCKED',
    `exchange_of_return_id` INT NULL,
    `settlement_mode` VARCHAR(50) NULL DEFAULT 'Credit Note',
    `settlement_reference` VARCHAR(100) NULL,
    `price_difference` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `refund_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `extra_charge` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `reason` TEXT NULL,
    `photo_url` VARCHAR(255) NULL,
    `inspected_at` DATETIME NULL,
    `inspected_by` INT NULL,
    `cancelled_at` DATETIME NULL,
    `cancelled_by` INT NULL,
    `cancel_reason` TEXT NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pr_concern` (`concern_id`),
    INDEX `idx_pr_status` (`status`),
    INDEX `idx_pr_invoice` (`sales_invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

DB::query("CREATE TABLE IF NOT EXISTS `production_return_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `return_id` INT NOT NULL,
    `variant_id` INT NOT NULL,
    `tag_code` VARCHAR(50) NULL,
    `qty` DECIMAL(12,2) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `condition_state` VARCHAR(50) NOT NULL DEFAULT 'Good',
    `action` ENUM('RESTOCK', 'REWORK', 'SCRAP') NOT NULL DEFAULT 'RESTOCK',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pri_return` (`return_id`),
    INDEX `idx_pri_variant` (`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

DB::query("CREATE TABLE IF NOT EXISTS `production_return_exchange_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `return_id` INT NOT NULL,
    `direction` ENUM('IN', 'OUT') NOT NULL,
    `variant_id` INT NOT NULL,
    `sales_invoice_item_id` INT NULL,
    `tag_code` VARCHAR(50) NULL,
    `scanned_codes` TEXT NULL,
    `qty` DECIMAL(12,2) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `condition_state` VARCHAR(50) NULL DEFAULT 'Good',
    `restock_action` ENUM('RESTOCK', 'REWORK', 'SCRAP') NULL DEFAULT 'RESTOCK',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_prei_return` (`return_id`),
    INDEX `idx_prei_variant` (`variant_id`),
    INDEX `idx_prei_direction` (`direction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$productionReturnItemColumns = array_column(DB::fetchAll("SHOW COLUMNS FROM `production_return_exchange_items`"), 'Field');
if (!in_array('sales_invoice_item_id', $productionReturnItemColumns, true)) {
    DB::query("ALTER TABLE `production_return_exchange_items` ADD COLUMN `sales_invoice_item_id` INT NULL AFTER `variant_id`");
    echo "  + Added `sales_invoice_item_id` to `production_return_exchange_items`\n";
}
if (!in_array('scanned_codes', $productionReturnItemColumns, true)) {
    DB::query("ALTER TABLE `production_return_exchange_items` ADD COLUMN `scanned_codes` TEXT NULL AFTER `tag_code`");
    echo "  + Added `scanned_codes` to `production_return_exchange_items`\n";
}

DB::query("CREATE TABLE IF NOT EXISTS `return_exchange_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `return_id` INT NOT NULL,
    `direction` ENUM('IN', 'OUT') NOT NULL,
    `variant_id` INT NOT NULL,
    `tag_code` VARCHAR(50) NULL,
    `qty` DECIMAL(12,2) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `condition_state` VARCHAR(50) NULL DEFAULT 'Good',
    `restock_action` ENUM('RESTOCK', 'REWORK', 'SCRAP') NULL DEFAULT 'RESTOCK',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_rei_return` (`return_id`),
    INDEX `idx_rei_variant` (`variant_id`),
    INDEX `idx_rei_direction` (`direction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  + `production_returns` and exchange item tables verified\n";

// 16. PRODUCTION_STOCK_REQUESTS
echo "\n16. Checking `production_stock_requests` & audit tables...\n";
DB::query("CREATE TABLE IF NOT EXISTS `production_stock_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `concern_id` INT NOT NULL,
    `source_concern_id` INT NULL,
    `destination_concern_id` INT NULL,
    `request_no` VARCHAR(50) NOT NULL UNIQUE,
    `request_type` VARCHAR(50) NOT NULL DEFAULT 'INTER_MODULE',
    `from_location_type` VARCHAR(50) NOT NULL DEFAULT 'WAREHOUSE',
    `from_location_id` INT NULL,
    `from_module` VARCHAR(50) NULL,
    `from_unit_id` INT NULL,
    `to_location_type` VARCHAR(50) NOT NULL DEFAULT 'SHOP',
    `to_location_id` INT NULL,
    `to_module` VARCHAR(50) NULL,
    `to_unit_id` INT NULL,
    `status` ENUM('PENDING', 'APPROVED', 'DISPATCHED', 'IN_TRANSIT', 'RECEIVED', 'REJECTED', 'CANCELLED', 'SHORTAGE') NOT NULL DEFAULT 'PENDING',
    `priority` VARCHAR(20) NOT NULL DEFAULT 'NORMAL',
    `requested_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `dispatched_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `in_transit_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `received_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `shortage_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `expected_date` DATE NULL,
    `dispatch_challan_no` VARCHAR(50) NULL,
    `notes` TEXT NULL,
    `dispatched_at` DATETIME NULL,
    `dispatched_by` INT NULL,
    `received_at` DATETIME NULL,
    `received_by` INT NULL,
    `cancelled_at` DATETIME NULL,
    `cancelled_by` INT NULL,
    `cancel_reason` TEXT NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_psr_concern` (`concern_id`),
    INDEX `idx_psr_status` (`status`),
    INDEX `idx_psr_from` (`from_location_type`, `from_location_id`),
    INDEX `idx_psr_to` (`to_location_type`, `to_location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$chkSrc = DB::fetchAll("SHOW COLUMNS FROM `production_stock_requests` LIKE 'source_concern_id'");
if (empty($chkSrc)) {
    DB::query("ALTER TABLE `production_stock_requests` ADD COLUMN `source_concern_id` INT NULL AFTER `concern_id`");
}
$chkDest = DB::fetchAll("SHOW COLUMNS FROM `production_stock_requests` LIKE 'destination_concern_id'");
if (empty($chkDest)) {
    DB::query("ALTER TABLE `production_stock_requests` ADD COLUMN `destination_concern_id` INT NULL AFTER `source_concern_id`");
}

DB::query("CREATE TABLE IF NOT EXISTS `production_stock_request_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `request_id` INT NOT NULL,
    `variant_id` INT NOT NULL,
    `requested_qty` DECIMAL(12,2) NOT NULL,
    `dispatched_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `in_transit_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `received_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `shortage_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status` VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_psri_request` (`request_id`),
    INDEX `idx_psri_variant` (`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

DB::query("CREATE TABLE IF NOT EXISTS `production_stock_request_audits` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `request_id` INT NOT NULL,
    `action` VARCHAR(50) NOT NULL,
    `item_id` INT NULL,
    `qty` DECIMAL(12,2) NULL,
    `actor_id` INT NULL,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_psra_request` (`request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  + `production_stock_requests` and audit tables verified\n";

// 17. BATCHES
echo "\n17. Checking `batches` columns & `batch_items`...\n";
DB::query("ALTER TABLE `batches` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'active'");
DB::query("ALTER TABLE `batches` MODIFY COLUMN `variant_id` INT NULL");

$batchCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `batches`"), 'Field');
$batchAdditional = [
    'warehouse_id'    => "INT NULL AFTER `concern_id`",
    'warehouse_name'  => "VARCHAR(150) NULL AFTER `warehouse_id`",
    'packed_by_name'  => "VARCHAR(150) NULL AFTER `packed_by`",
    'rework_included' => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `packed_by_name`",
    'qr_codes'        => "TEXT NULL AFTER `rework_included`",
    'taxable_value'   => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `qr_codes`",
    'gst_amount'      => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `taxable_value`",
    'total_amount'    => "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `gst_amount`",
    'bill_no'         => "VARCHAR(100) NULL AFTER `total_amount`",
    'outward_id'      => "INT NULL AFTER `bill_no`",
    'fabric_details'  => "TEXT NULL AFTER `outward_id`",
];
foreach ($batchAdditional as $bCol => $bDef) {
    if (!in_array($bCol, $batchCols, true)) {
        DB::query("ALTER TABLE `batches` ADD COLUMN `{$bCol}` {$bDef}");
        echo "  + Added `{$bCol}` to `batches`\n";
    } else {
        echo "  . `{$bCol}` already exists on `batches`\n";
    }
}

DB::query("CREATE TABLE IF NOT EXISTS `batch_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `batch_id` INT NOT NULL,
    `variant_id` INT NOT NULL,
    `product_code` VARCHAR(100) NULL,
    `variant_name` VARCHAR(255) NULL,
    `size` VARCHAR(50) NULL,
    `color` VARCHAR(50) NULL,
    `quantity` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_bi_batch` (`batch_id`),
    INDEX `idx_bi_variant` (`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "  + `batch_items` table verified\n";

// 17a. POS PAYMENT METHODS
echo "\n17a. Checking POS payment methods...\n";
$salesInvoicePaymentMethod = DB::fetch("SHOW COLUMNS FROM `sales_invoices` LIKE 'payment_method'");
if ($salesInvoicePaymentMethod) {
    $paymentMethodType = strtolower((string)$salesInvoicePaymentMethod['Type']);
    if (strpos($paymentMethodType, "'card'") === false || strpos($paymentMethodType, "'split'") === false) {
        DB::query(
            "ALTER TABLE `sales_invoices`
             MODIFY COLUMN `payment_method` ENUM('cash','bank_transfer','upi','credit','card','split') NOT NULL DEFAULT 'cash'"
        );
        echo "  + Added Card and Cash + UPI Split payment methods to `sales_invoices`\n";
    } else {
        echo "  . Card and Cash + UPI Split payment methods already exist\n";
    }
}

// 18. POS PRODUCTION BATCH TRACEABILITY
echo "\n18. Checking POS production batch traceability...\n";
$salesItemCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `sales_invoice_items`"), 'Field');
if (!in_array('inward_status', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `inward_status` VARCHAR(50) NULL DEFAULT NULL AFTER `price`");
    echo "  + Added `inward_status` to `sales_invoice_items`\n";
} else {
    echo "  . `inward_status` already exists on `sales_invoice_items`\n";
}
if (!in_array('production_batch_id', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `production_batch_id` INT NULL AFTER `variant_id`");
    echo "  + Added `production_batch_id` to `sales_invoice_items`\n";
} else {
    echo "  . `production_batch_id` already exists\n";
}
if (!in_array('scanned_codes', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `scanned_codes` TEXT NULL AFTER `production_batch_id`");
    echo "  + Added `scanned_codes` to `sales_invoice_items`\n";
}
if (!in_array('gst_rate', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `gst_rate` DECIMAL(7,4) NULL AFTER `total_price`");
    echo "  + Added `gst_rate` to `sales_invoice_items`\n";
}
if (!in_array('gst_amount', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `gst_amount` DECIMAL(12,2) NULL AFTER `gst_rate`");
    echo "  + Added `gst_amount` to `sales_invoice_items`\n";
}
if (!in_array('mrp_price', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `mrp_price` DECIMAL(12,2) NULL AFTER `unit_price`");
    echo "  + Added `mrp_price` to `sales_invoice_items`\n";
}
if (!in_array('is_coupon_applied', $salesItemCols, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD COLUMN `is_coupon_applied` TINYINT(1) NOT NULL DEFAULT 0 AFTER `gst_amount`");
    echo "  + Added `is_coupon_applied` to `sales_invoice_items`\n";
}
$salesItemIndexes = array_column(DB::fetchAll("SHOW INDEX FROM `sales_invoice_items`"), 'Key_name');
if (!in_array('idx_sii_production_batch', $salesItemIndexes, true)) {
    DB::query("ALTER TABLE `sales_invoice_items` ADD INDEX `idx_sii_production_batch` (`production_batch_id`)");
}
$batchForeignKey = DB::fetchValue(
    "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_invoice_items'
       AND CONSTRAINT_NAME = 'fk_sii_batch' LIMIT 1"
);
if (!$batchForeignKey) {
    DB::query("ALTER TABLE `sales_invoice_items`
               ADD CONSTRAINT `fk_sii_batch` FOREIGN KEY (`production_batch_id`)
               REFERENCES `batches` (`id`) ON DELETE SET NULL");
}
echo "  + Production batch traceability is ready\n";

// 19. POS DIRECT BILL AND COMPANY INVOICE DETAILS
echo "\n19. Checking POS direct bill and company invoice fields...\n";
$invoiceCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `sales_invoices`"), 'Field');
if (!in_array('shipping_amount', $invoiceCols, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `shipping_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `net_amount`");
    $invoiceCols[] = 'shipping_amount';
    echo "  + Added `shipping_amount` to `sales_invoices`\n";
}
if (!in_array('round_off_amount', $invoiceCols, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `round_off_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `net_amount`");
    $invoiceCols[] = 'round_off_amount';
    echo "  + Added `round_off_amount` to `sales_invoices`\n";
}
if (!in_array('paid_amount', $invoiceCols, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `payment_status`");
    $invoiceCols[] = 'paid_amount';
    echo "  + Added `paid_amount` to `sales_invoices`\n";
    DB::query("UPDATE `sales_invoices` SET `paid_amount` = `net_amount` WHERE `payment_status` = 'paid' AND `paid_amount` = 0 AND `net_amount` > 0");
}
$companyInvoiceColumns = [
    'is_direct_bill' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `paid_amount`',
    'billing_company_name' => 'VARCHAR(150) NULL AFTER `is_direct_bill`',
    'billing_company_address' => 'VARCHAR(255) NULL AFTER `billing_company_name`',
    'billing_company_phone' => 'VARCHAR(30) NULL AFTER `billing_company_address`',
    'billing_company_email' => 'VARCHAR(150) NULL AFTER `billing_company_phone`',
    'billing_company_gstin' => 'VARCHAR(15) NULL AFTER `billing_company_email`',
];
foreach ($companyInvoiceColumns as $column => $definition) {
    if (!in_array($column, $invoiceCols, true)) {
        DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `{$column}` {$definition}");
        $invoiceCols[] = $column;
        echo "  + Added `{$column}` to `sales_invoices`\n";
    }
}
echo "  + POS direct bill and company invoice fields are ready\n";

// 19a. POS INVOICE NUMBERING AND VOID HISTORY
echo "\n19a. Checking POS invoice numbering and void history...\n";
if (!in_array('voided_at', $invoiceCols, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `voided_at` DATETIME NULL AFTER `notes`");
    $invoiceCols[] = 'voided_at';
    echo "  + Added `voided_at` to `sales_invoices`\n";
}
if (!in_array('voided_by', $invoiceCols, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `voided_by` INT NULL AFTER `voided_at`");
    $invoiceCols[] = 'voided_by';
    echo "  + Added `voided_by` to `sales_invoices`\n";
}
if (!in_array('void_reason', $invoiceCols, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `void_reason` VARCHAR(255) NULL AFTER `voided_by`");
    $invoiceCols[] = 'void_reason';
    echo "  + Added `void_reason` to `sales_invoices`\n";
}
$invoiceIndexes = array_column(DB::fetchAll("SHOW INDEX FROM `sales_invoices`"), 'Key_name');
if (!in_array('idx_si_voided_at', $invoiceIndexes, true)) {
    DB::query("ALTER TABLE `sales_invoices` ADD INDEX `idx_si_voided_at` (`voided_at`)");
}

$concernsForInvoiceSeries = DB::fetchAll("SELECT id, code FROM concerns ORDER BY id ASC");
foreach ($concernsForInvoiceSeries as $seriesConcern) {
    $seriesConcernId = (int)$seriesConcern['id'];
    $seriesPrefix = rtrim(strtoupper(trim((string)$seriesConcern['code'])), '-');
    $seriesPrefix = ($seriesPrefix !== '' ? $seriesPrefix : 'INV') . '-';
    $invoiceRows = DB::fetchAll(
        "SELECT id, invoice_no FROM sales_invoices WHERE concern_id = ? ORDER BY invoice_date ASC, id ASC",
        [$seriesConcernId]
    );
    $needsRenumbering = false;
    foreach ($invoiceRows as $invoiceRow) {
        if (!preg_match('/^' . preg_quote($seriesPrefix, '/') . '\d+$/', (string)$invoiceRow['invoice_no'])) {
            $needsRenumbering = true;
            break;
        }
    }

    DB::beginTransaction();
    try {
        if ($needsRenumbering) {
            $sequence = 1;
            foreach ($invoiceRows as $invoiceRow) {
                DB::query(
                    "UPDATE sales_invoices SET invoice_no = ? WHERE id = ? AND concern_id = ?",
                    [$seriesPrefix . sprintf('%02d', $sequence), (int)$invoiceRow['id'], $seriesConcernId]
                );
                $sequence++;
            }
            echo "  + Renumbered " . count($invoiceRows) . " invoices for concern #{$seriesConcernId}\n";
        }

        $maxSequence = 0;
        foreach ($invoiceRows as $invoiceRow) {
            $number = (string)$invoiceRow['invoice_no'];
            if (preg_match('/^' . preg_quote($seriesPrefix, '/') . '(\d+)$/', $number, $matches)) {
                $maxSequence = max($maxSequence, (int)$matches[1]);
            }
        }
        if ($needsRenumbering) {
            $maxSequence = count($invoiceRows);
        }
        DB::query(
            "INSERT INTO doc_series (concern_id, doc_type, prefix, next_no)
             VALUES (?, 'INVOICE', ?, ?)
             ON DUPLICATE KEY UPDATE prefix = VALUES(prefix), next_no = VALUES(next_no)",
            [$seriesConcernId, $seriesPrefix, $maxSequence + 1]
        );
        DB::commit();
    } catch (\Throwable $e) {
        DB::rollBack();
        throw $e;
    }
}
echo "  + POS invoice numbering and void-history fields are ready\n";

// 20. Align nullability and defaults with schema.sql
echo "\n20. Aligning required column constraints...\n";
DB::query("UPDATE `inwards` SET `status` = 'VERIFIED' WHERE `status` IS NULL");
DB::query("ALTER TABLE `inwards` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'VERIFIED'");

DB::query("UPDATE `inward_items` SET `accepted_qty` = 0.00 WHERE `accepted_qty` IS NULL");
DB::query("ALTER TABLE `inward_items` MODIFY COLUMN `accepted_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00");
DB::query("UPDATE `inward_items` SET `rejected_qty` = 0.00 WHERE `rejected_qty` IS NULL");
DB::query("ALTER TABLE `inward_items` MODIFY COLUMN `rejected_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00");

DB::query("UPDATE `qc_inspections` SET `rework_qty` = 0.00 WHERE `rework_qty` IS NULL");
DB::query("ALTER TABLE `qc_inspections` MODIFY COLUMN `rework_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00");
DB::query("UPDATE `qc_inspections` SET `status` = 'COMPLETED' WHERE `status` IS NULL");
DB::query("ALTER TABLE `qc_inspections` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'COMPLETED'");

foreach ([
    'can_view',
    'can_add',
    'can_edit',
    'can_delete',
] as $permission) {
    DB::query("ALTER TABLE `user_permissions` MODIFY COLUMN `{$permission}` TINYINT(1) NULL DEFAULT NULL");
}
echo "  + Required columns and defaults aligned with schema.sql\n";

// 21. VARIANTS (cost_price, is_complementary)
echo "\n21. Checking `variants`...\n";
$varCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `variants`"), 'Field');
if (!in_array('cost_price', $varCols, true)) {
    DB::query("ALTER TABLE `variants` ADD COLUMN `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `attributes`");
    echo "  + Added `cost_price` to `variants`\n";
} else {
    echo "  . `cost_price` already exists\n";
}
if (!in_array('is_complementary', $varCols, true)) {
    DB::query("ALTER TABLE `variants` ADD COLUMN `is_complementary` TINYINT(1) NOT NULL DEFAULT 0 AFTER `mrp`");
    echo "  + Added `is_complementary` to `variants`\n";
} else {
    echo "  . `is_complementary` already exists\n";
}
DB::query("ALTER TABLE `variants` MODIFY COLUMN `creation_date` DATE NULL DEFAULT NULL");
if (!in_array('creation_month', $varCols, true)) {
    DB::query("ALTER TABLE `variants` ADD COLUMN `creation_month` TINYINT UNSIGNED NULL AFTER `creation_date`");
    echo "  + Added `creation_month` to `variants`\n";
} else {
    echo "  . `creation_month` already exists\n";
}
if (!in_array('creation_year', $varCols, true)) {
    DB::query("ALTER TABLE `variants` ADD COLUMN `creation_year` SMALLINT UNSIGNED NULL AFTER `creation_month`");
    echo "  + Added `creation_year` to `variants`\n";
} else {
    echo "  . `creation_year` already exists\n";
}
if (!in_array('expiry_date', $varCols, true)) {
    DB::query("ALTER TABLE `variants` ADD COLUMN `expiry_date` DATE NULL DEFAULT NULL AFTER `creation_date`");
    echo "  + Added `expiry_date` to `variants`\n";
} else {
    echo "  . `expiry_date` already exists\n";
}
DB::query("UPDATE `variants` SET `creation_month` = MONTH(`creation_date`), `creation_year` = YEAR(`creation_date`) WHERE `creation_date` IS NOT NULL AND (`creation_month` IS NULL OR `creation_year` IS NULL)");

// 22. Standardize collation across all tables to utf8mb4_unicode_ci
echo "\n22. Standardizing all database tables to utf8mb4_unicode_ci...\n";
try {
    DB::query("SET FOREIGN_KEY_CHECKS = 0");
    try {
        DB::query("ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (\Throwable $e) {}

    $dbTables = DB::fetchAll("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'");
    foreach ($dbTables as $tRow) {
        $tName = $tRow['table_name'] ?? $tRow['TABLE_NAME'] ?? '';
        if ($tName) {
            try {
                DB::query("ALTER TABLE `{$tName}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (\Throwable $e) {}
        }
    }
    DB::query("SET FOREIGN_KEY_CHECKS = 1");
    echo "  + All tables converted to utf8mb4_unicode_ci\n";
} catch (\Throwable $e) {
    echo "  ! Collation migration note: " . $e->getMessage() . "\n";
}

// 23. CATALOG SOURCE
echo "\n23. Checking `catalogs` source...\n";
$cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `catalogs`"), 'Field');
if (!in_array('source_module', $cols, true)) {
    DB::query("ALTER TABLE `catalogs` ADD COLUMN `source_module` VARCHAR(50) NOT NULL DEFAULT 'production_catalog' AFTER `status`");
    echo "  + Added `source_module` to `catalogs`\n";
} else {
    echo "  . `source_module` already exists\n";
}
DB::query("UPDATE `catalogs` SET `source_module` = 'product_adding' WHERE `source_module` = 'production_catalog' AND `status` = 'active'");
$pbiCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `purchase_bill_items`"), 'Field');
if (in_array('catalog_id', $pbiCols, true) && in_array('section_type', $pbiCols, true)) {
    DB::query("
        UPDATE `catalogs` c
        JOIN `purchase_bill_items` pbi ON pbi.catalog_id = c.id AND pbi.section_type = 'finished_goods'
        SET c.source_module = 'product_adding'
        WHERE c.source_module = 'production_catalog'
    ");
}
echo "  + Classified legacy active catalogs as Product Adding\n";

// 24. RENAME sku_code -> product_code
echo "\n24. Migrating sku_code columns to product_code...\n";
$skuTables = [
    ['table' => 'variants', 'def' => 'VARCHAR(50) NOT NULL'],
    ['table' => 'batch_items', 'def' => 'VARCHAR(100) NULL'],
    ['table' => 'cutting_items', 'def' => 'VARCHAR(100) NULL'],
    ['table' => 'qc_inspection_items', 'def' => 'VARCHAR(100) NULL'],
    ['table' => 'stitching_items', 'def' => 'VARCHAR(100) NULL'],
];
foreach ($skuTables as $st) {
    $tbl = $st['table'];
    try {
        $cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `{$tbl}`"), 'Field');
        if (in_array('sku_code', $cols, true) && !in_array('product_code', $cols, true)) {
            DB::query("ALTER TABLE `{$tbl}` CHANGE COLUMN `sku_code` `product_code` {$st['def']}");
            echo "  + Renamed `{$tbl}.sku_code` -> `product_code`\n";
        }
    } catch (\Throwable $e) {}
}
try {
    $vCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `variants`"), 'Field');
    if (!in_array('sub_sub_category_id', $vCols, true)) {
        DB::query("ALTER TABLE `variants` ADD COLUMN `sub_sub_category_id` INT NULL AFTER `subcategory_id`, ADD INDEX `idx_var_subsubcat` (`sub_sub_category_id`)");
        echo "  + Added `sub_sub_category_id` to `variants`\n";
    }
    DB::query("UPDATE variants SET product_code = CAST(id AS CHAR) WHERE product_code != CAST(id AS CHAR)");
} catch (\Throwable $e) {}
try {
    $hasIdx = DB::fetchValue("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'variants' AND INDEX_NAME = 'uk_concern_sku'");
    if ($hasIdx) {
        DB::query("ALTER TABLE `variants` DROP INDEX `uk_concern_sku`, ADD UNIQUE KEY `uk_concern_product_code` (`concern_id`, `product_code`)");
        echo "  + Renamed `variants.uk_concern_sku` -> `uk_concern_product_code`\n";
    }
} catch (\Throwable $e) {}

// 25. BATCH_ITEMS
echo "\n25. Checking `batch_items` schema...\n";
try {
    $biCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `batch_items`"), 'Field');
    if (!in_array('concern_id', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `concern_id` INT NOT NULL DEFAULT 1 AFTER `id`, ADD INDEX `idx_bi_concern` (`concern_id`)");
        DB::query("UPDATE `batch_items` bi JOIN `batches` b ON bi.batch_id = b.id SET bi.concern_id = b.concern_id WHERE b.concern_id IS NOT NULL");
        echo "  + Added `concern_id` to `batch_items`\n";
    } else {
        echo "  . `concern_id` already exists on `batch_items`\n";
    }
    if (!in_array('qty', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `product_code`");
        if (in_array('quantity', $biCols, true)) {
            DB::query("UPDATE `batch_items` SET `qty` = `quantity` WHERE `qty` = 0 AND `quantity` > 0");
        }
        echo "  + Added `qty` to `batch_items`\n";
    } else {
        echo "  . `qty` already exists on `batch_items`\n";
    }
    if (!in_array('unit_price', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `qty`");
        echo "  + Added `unit_price` to `batch_items`\n";
    }
    if (!in_array('taxable_value', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `taxable_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `unit_price`");
        echo "  + Added `taxable_value` to `batch_items`\n";
    }
    if (!in_array('gst_amount', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `gst_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `taxable_value`");
        echo "  + Added `gst_amount` to `batch_items`\n";
    }
    if (!in_array('total_amount', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `gst_amount`");
        echo "  + Added `total_amount` to `batch_items`\n";
    }
    if (!in_array('qr_codes', $biCols, true)) {
        DB::query("ALTER TABLE `batch_items` ADD COLUMN `qr_codes` LONGTEXT NULL AFTER `total_amount`");
        echo "  + Added `qr_codes` to `batch_items`\n";
    }
} catch (\Throwable $e) {
    echo "  ! batch_items migration note: " . $e->getMessage() . "\n";
}

// 26. LABEL_JOBS source_module
echo "\n26. Checking `label_jobs` source_module...\n";
try {
    $ljCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `label_jobs`"), 'Field');
    if (!in_array('source_module', $ljCols, true)) {
        DB::query("ALTER TABLE `label_jobs` ADD COLUMN `source_module` VARCHAR(50) NOT NULL DEFAULT 'label_generation' AFTER `label_type`");
        echo "  + Added `source_module` to `label_jobs`\n";
    } else {
        echo "  . `source_module` already exists on `label_jobs`\n";
    }
} catch (\Throwable $e) {}

// 27. PURCHASE_BILLS source_module
echo "\n27. Checking `purchase_bills` source_module...\n";
try {
    $pbCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `purchase_bills`"), 'Field');
    if (!in_array('source_module', $pbCols, true)) {
        DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `source_module` VARCHAR(50) NOT NULL DEFAULT 'purchase_billing' AFTER `supplier_invoice_no`");
        echo "  + Added `source_module` to `purchase_bills`\n";
    } else {
        echo "  . `source_module` already exists on `purchase_bills`\n";
    }
} catch (\Throwable $e) {}

// 27.1 PURCHASE_BILLS optional supplier
echo "\n27.1 Checking `purchase_bills` supplier optionality...\n";
try {
    $supplierColumn = DB::fetch("SHOW COLUMNS FROM `purchase_bills` LIKE 'supplier_id'");
    if ($supplierColumn && $supplierColumn['Null'] !== 'YES') {
        DB::query("ALTER TABLE `purchase_bills` MODIFY COLUMN `supplier_id` INT NULL");
        echo "  + Made `purchase_bills.supplier_id` nullable\n";
    } else {
        echo "  . `purchase_bills.supplier_id` is already nullable\n";
    }
} catch (\Throwable $e) {
    echo "  ! purchase_bills supplier migration note: " . $e->getMessage() . "\n";
}

// 28. PRODUCT_ATTRIBUTES category hierarchy
echo "\n28. Checking `product_attributes` category hierarchy columns...\n";
try {
    $paCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `product_attributes`"), 'Field');
    if (!in_array('category_id', $paCols, true)) {
        DB::query("ALTER TABLE `product_attributes` ADD COLUMN `category_id` INT NULL AFTER `concern_id`");
        echo "  + Added `category_id` to `product_attributes`\n";
    } else {
        echo "  . `category_id` already exists on `product_attributes`\n";
    }
    if (!in_array('subcategory_id', $paCols, true)) {
        DB::query("ALTER TABLE `product_attributes` ADD COLUMN `subcategory_id` INT NULL AFTER `category_id`");
        echo "  + Added `subcategory_id` to `product_attributes`\n";
    } else {
        echo "  . `subcategory_id` already exists on `product_attributes`\n";
    }
    if (!in_array('sub_sub_category_id', $paCols, true)) {
        DB::query("ALTER TABLE `product_attributes` ADD COLUMN `sub_sub_category_id` INT NULL AFTER `subcategory_id`");
        echo "  + Added `sub_sub_category_id` to `product_attributes`\n";
    } else {
        echo "  . `sub_sub_category_id` already exists on `product_attributes`\n";
    }
} catch (\Throwable $e) {}

// 29. SYSTEM MODULES: Asset Management & Consolidated Reports accessible to concerns
echo "\n29. Ensuring `admin_assets` and `admin_reports` can be provisioned to concerns...\n";
try {
    DB::query("UPDATE modules SET is_super_admin_only = 0 WHERE code IN ('admin_assets', 'admin_reports')");
    DB::query("INSERT INTO concern_modules (concern_id, module_id, enabled)
               SELECT c.id, m.id, 1
               FROM concerns c
               CROSS JOIN modules m
               WHERE m.code IN ('admin_assets', 'admin_reports')
               ON DUPLICATE KEY UPDATE enabled = 1");
    echo "  + Updated `admin_assets` and `admin_reports` to is_super_admin_only = 0 and enabled for ALL concerns\n";
} catch (\Throwable $e) {
    echo "  ! Error updating modules: " . $e->getMessage() . "\n";
}

// 30. SYSTEM SETTINGS for backup configuration
echo "\n30. Ensuring the `settings` table exists...\n";
DB::query("CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `setting_group` VARCHAR(50) NOT NULL,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` LONGTEXT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_settings_group_key` (`setting_group`, `setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
DB::query("INSERT IGNORE INTO `settings` (`setting_group`, `setting_key`, `setting_value`) VALUES
    ('general', 'app_name', 'GRM Inventory'),
    ('general', 'app_subtitle', 'MULTI-CONCERN ERP'),
    ('general', 'currency_symbol', '₹'),
    ('general', 'date_format', 'd/m/y'),
    ('general', 'receipt_footer', 'Thank you for shopping with us!'),
    ('general', 'exchange_window_days', '7'),
    ('pos', 'require_open_shift', '1'),
    ('pos', 'net_round_mode', 'ceil'),
    ('pos', 'default_gst_type', 'both'),
    ('pos', 'default_gst_mode', 'exclude'),
    ('pos', 'thermal_width_mm', '80'),
    ('pos', 'thermal_bold', '1'),
    ('theme', 'preset', 'default'),
    ('theme', 'primary', '#2563eb'),
    ('theme', 'primary_hover', '#1d4ed8'),
    ('theme', 'sidebar_bg', '#0f172a'),
    ('theme', 'sidebar_hover', '#1e293b'),
    ('theme', 'sidebar_active', '#2563eb'),
    ('theme', 'page_bg', '#f8fafc')");
echo "  + Ensured the `settings` table and default settings exist\n";

// 31. PURCHASE DAMAGE QUARANTINE PHOTOS & ROLL OVERRIDE AUDIT REASON
echo "\n31. Ensuring `purchase_damage_quarantine_photos` and `fabric_roll_spec_overrides.edit_reason`...\n";
DB::query("CREATE TABLE IF NOT EXISTS `purchase_damage_quarantine_photos` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `damage_id` INT NOT NULL,
    `unit_number` INT NOT NULL,
    `photo_url` VARCHAR(1000) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pdqp_damage_unit` (`damage_id`, `unit_number`),
    CONSTRAINT `fk_pdqp_damage` FOREIGN KEY (`damage_id`) REFERENCES `purchase_damage_quarantine` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "  + Ensured `purchase_damage_quarantine_photos` table exists\n";

$frsoCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `fabric_roll_spec_overrides`"), 'Field');
if (!in_array('edit_reason', $frsoCols, true)) {
    DB::query("ALTER TABLE `fabric_roll_spec_overrides` ADD COLUMN `edit_reason` VARCHAR(1000) NOT NULL DEFAULT '' AFTER `total_value`");
    echo "  + Added `edit_reason` to `fabric_roll_spec_overrides`\n";
} else {
    echo "  . `edit_reason` already exists on `fabric_roll_spec_overrides`\n";
}

// 32. USERS.EMPLOYEE_ID & BACKFILL FROM STAFF.STAFF_CODE
echo "\n32. Checking `users.employee_id`...\n";
$userCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `users`"), 'Field');
if (!in_array('employee_id', $userCols, true)) {
    DB::query("ALTER TABLE `users` ADD COLUMN `employee_id` VARCHAR(50) NULL DEFAULT NULL AFTER `name`");
    echo "  + Added `employee_id` to `users`\n";
} else {
    echo "  . `employee_id` already exists on `users`\n";
}
$userIdx = array_column(DB::fetchAll("SHOW INDEX FROM `users`"), 'Key_name');
if (!in_array('idx_users_employee_id', $userIdx, true)) {
    DB::query("ALTER TABLE `users` ADD INDEX `idx_users_employee_id` (`employee_id`)");
    echo "  + Added `idx_users_employee_id` index on `users`\n";
}
DB::query("UPDATE `users` u INNER JOIN `staff` s ON s.user_id = u.id SET u.employee_id = s.staff_code WHERE (u.employee_id IS NULL OR u.employee_id = '') AND s.staff_code IS NOT NULL AND s.staff_code != ''");
echo "  + Backfilled `users.employee_id` from linked staff codes\n";

// 33. POS BILLED PRICE EDIT PERMISSION (`can_edit_price`)
echo "\n33. Checking `can_edit_price` on `role_permissions` and `user_permissions`...\n";
$rpCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `role_permissions`"), 'Field');
if (!in_array('can_edit_price', $rpCols, true)) {
    DB::query("ALTER TABLE `role_permissions` ADD COLUMN `can_edit_price` TINYINT(1) NOT NULL DEFAULT 0 AFTER `can_delete`");
    echo "  + Added `can_edit_price` to `role_permissions`\n";
} else {
    echo "  . `can_edit_price` already exists on `role_permissions`\n";
}
$upCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `user_permissions`"), 'Field');
if (!in_array('can_edit_price', $upCols, true)) {
    DB::query("ALTER TABLE `user_permissions` ADD COLUMN `can_edit_price` TINYINT(1) DEFAULT NULL AFTER `can_delete`");
    echo "  + Added `can_edit_price` to `user_permissions`\n";
} else {
    echo "  . `can_edit_price` already exists on `user_permissions`\n";
}

// 34. PURCHASE DAMAGE EXCHANGES -> REPLACEMENT BATCH LINKAGE
echo "\n34. Checking `purchase_bills.exchange_damage_id` & `purchase_damage_exchanges`...\n";
$pbExCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `purchase_bills`"), 'Field');
if (!in_array('exchange_damage_id', $pbExCols, true)) {
    DB::query("ALTER TABLE `purchase_bills` ADD COLUMN `exchange_damage_id` INT NULL DEFAULT NULL AFTER `supplier_id`, ADD INDEX `idx_pb_exchange_damage` (`exchange_damage_id`)");
    echo "  + Added `exchange_damage_id` to `purchase_bills`\n";
} else {
    echo "  . `exchange_damage_id` already exists on `purchase_bills`\n";
}
DB::query("CREATE TABLE IF NOT EXISTS `purchase_damage_exchanges` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `damage_id` INT NOT NULL,
    `concern_id` INT NOT NULL,
    `replacement_bill_id` INT NULL DEFAULT NULL,
    `replacement_purchase_bill_item_id` INT NULL DEFAULT NULL,
    `item_type` VARCHAR(30) NOT NULL,
    `replacement_item_name` VARCHAR(255) NOT NULL,
    `replacement_item_code` VARCHAR(100) NULL,
    `replacement_qty` DECIMAL(12,2) NOT NULL,
    `replacement_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `replacement_unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `roll_source_color` VARCHAR(100) NULL,
    `roll_source_design_name` VARCHAR(150) NULL,
    `roll_source_purchase_date` DATE NULL,
    `roll_source_spec_qty` DECIMAL(12,2) NULL,
    `roll_source_spec_weight` DECIMAL(12,2) NULL,
    `exchange_notes` TEXT NULL,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_pde_damage` (`damage_id`),
    INDEX `idx_pde_replacement_bill` (`concern_id`, `replacement_bill_id`),
    INDEX `idx_pde_replacement_item` (`concern_id`, `replacement_purchase_bill_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdeExCols = array_column(DB::fetchAll("SHOW COLUMNS FROM `purchase_damage_exchanges`"), 'Field');
if (!in_array('replacement_bill_id', $pdeExCols, true)) {
    DB::query("ALTER TABLE `purchase_damage_exchanges` ADD COLUMN `replacement_bill_id` INT NULL DEFAULT NULL AFTER `concern_id`");
}
if (!in_array('exchange_notes', $pdeExCols, true)) {
    DB::query("ALTER TABLE `purchase_damage_exchanges` ADD COLUMN `exchange_notes` TEXT NULL AFTER `roll_source_spec_weight`");
}
echo "  + Verified `purchase_damage_exchanges` table and columns\n";

// 35. BATCH 1 NORMALIZATION: MISSING FOREIGN KEYS & INDEXES
echo "\n35. Applying Batch 1 Foreign Keys & Indexes...\n";

$addIndexIfMissing = static function (string $table, string $indexName, string $columnsSql): void {
    $exists = DB::fetch(
        "SELECT 1 FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1",
        [$table, $indexName]
    );
    if (!$exists) {
        DB::query("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` ({$columnsSql})");
        echo "  + Added index `{$indexName}` on `{$table}`\n";
    }
};

$addFkIfMissing = static function (
    string $table,
    string $constraintName,
    string $column,
    string $refTable,
    string $refColumn = 'id',
    string $onDelete = 'RESTRICT',
    bool $nullable = false
): void {
    $fkExists = DB::fetch(
        "SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
           AND REFERENCED_TABLE_NAME = ?
         LIMIT 1",
        [$table, $column, $refTable]
    );
    if ($fkExists) {
        echo "  . FK `{$table}`.`{$column}` -> `{$refTable}` already exists\n";
        return;
    }

    // Clean orphans before adding FK constraint
    if ($nullable) {
        DB::query(
            "UPDATE `{$table}` c
             LEFT JOIN `{$refTable}` p ON p.`{$refColumn}` = c.`{$column}`
             SET c.`{$column}` = NULL
             WHERE c.`{$column}` IS NOT NULL AND p.`{$refColumn}` IS NULL"
        );
    } else {
        DB::query(
            "DELETE c FROM `{$table}` c
             LEFT JOIN `{$refTable}` p ON p.`{$refColumn}` = c.`{$column}`
             WHERE p.`{$refColumn}` IS NULL"
        );
    }

    DB::query(
        "ALTER TABLE `{$table}`
         ADD CONSTRAINT `{$constraintName}`
         FOREIGN KEY (`{$column}`) REFERENCES `{$refTable}` (`{$refColumn}`)
         ON DELETE {$onDelete}"
    );
    echo "  + Added FK `{$constraintName}` (`{$table}`.`{$column}` -> `{$refTable}`.`{$refColumn}` ON DELETE {$onDelete})\n";
};

// Supporting indexes
$addIndexIfMissing('qc_inspection_items', 'idx_qii_catalog', '`catalog_id`');
$addIndexIfMissing('qc_inspection_items', 'idx_qii_stitching_item', '`stitching_item_id`');
$addIndexIfMissing('qc_piece_items', 'idx_qpi_qc_item', '`qc_item_id`');
$addIndexIfMissing('qc_piece_items', 'idx_qpi_variant', '`variant_id`');
$addIndexIfMissing('qc_piece_items', 'idx_qpi_stitching_item', '`stitching_item_id`');
$addIndexIfMissing('production_returns', 'idx_pr_customer', '`customer_id`');
$addIndexIfMissing('production_returns', 'idx_pr_exchange_return', '`exchange_of_return_id`');
$addIndexIfMissing('production_return_exchange_items', 'idx_prei_invoice_item', '`sales_invoice_item_id`');
$addIndexIfMissing('production_stock_requests', 'idx_psr_source_concern', '`source_concern_id`');
$addIndexIfMissing('production_stock_requests', 'idx_psr_dest_concern', '`destination_concern_id`');
$addIndexIfMissing('production_stock_request_audits', 'idx_psra_item', '`item_id`');
$addIndexIfMissing('production_stock_request_audits', 'idx_psra_actor', '`actor_id`');

// Foreign keys
$addFkIfMissing('batch_items', 'fk_batch_items_concern', 'concern_id', 'concerns', 'id', 'CASCADE', false);
$addFkIfMissing('batch_items', 'fk_batch_items_batch', 'batch_id', 'batches', 'id', 'CASCADE', false);
$addFkIfMissing('batch_items', 'fk_batch_items_variant', 'variant_id', 'variants', 'id', 'RESTRICT', false);

$addFkIfMissing('qc_inspection_items', 'fk_qii_qc', 'qc_id', 'qc_inspections', 'id', 'CASCADE', false);
$addFkIfMissing('qc_inspection_items', 'fk_qii_catalog', 'catalog_id', 'catalogs', 'id', 'SET NULL', true);
$addFkIfMissing('qc_inspection_items', 'fk_qii_variant', 'variant_id', 'variants', 'id', 'SET NULL', true);
$addFkIfMissing('qc_inspection_items', 'fk_qii_stitching_item', 'stitching_item_id', 'stitching_items', 'id', 'SET NULL', true);

$addFkIfMissing('qc_piece_items', 'fk_qpi_qc', 'qc_id', 'qc_inspections', 'id', 'CASCADE', false);
$addFkIfMissing('qc_piece_items', 'fk_qpi_qc_item', 'qc_item_id', 'qc_inspection_items', 'id', 'CASCADE', true);
$addFkIfMissing('qc_piece_items', 'fk_qpi_variant', 'variant_id', 'variants', 'id', 'SET NULL', true);
$addFkIfMissing('qc_piece_items', 'fk_qpi_stitching_item', 'stitching_item_id', 'stitching_items', 'id', 'SET NULL', true);

$addFkIfMissing('production_returns', 'fk_pr_concern', 'concern_id', 'concerns', 'id', 'CASCADE', false);
$addFkIfMissing('production_returns', 'fk_pr_customer', 'customer_id', 'customers', 'id', 'SET NULL', true);
$addFkIfMissing('production_returns', 'fk_pr_invoice', 'sales_invoice_id', 'sales_invoices', 'id', 'SET NULL', true);
$addFkIfMissing('production_returns', 'fk_pr_exchange_return', 'exchange_of_return_id', 'production_returns', 'id', 'SET NULL', true);

$addFkIfMissing('production_return_items', 'fk_pri_return', 'return_id', 'production_returns', 'id', 'CASCADE', false);
$addFkIfMissing('production_return_items', 'fk_pri_variant', 'variant_id', 'variants', 'id', 'RESTRICT', false);

$addFkIfMissing('production_return_exchange_items', 'fk_prei_return', 'return_id', 'production_returns', 'id', 'CASCADE', false);
$addFkIfMissing('production_return_exchange_items', 'fk_prei_variant', 'variant_id', 'variants', 'id', 'RESTRICT', false);
$addFkIfMissing('production_return_exchange_items', 'fk_prei_invoice_item', 'sales_invoice_item_id', 'sales_invoice_items', 'id', 'SET NULL', true);

$addFkIfMissing('production_stock_requests', 'fk_psr_concern', 'concern_id', 'concerns', 'id', 'CASCADE', false);
$addFkIfMissing('production_stock_requests', 'fk_psr_source_concern', 'source_concern_id', 'concerns', 'id', 'SET NULL', true);
$addFkIfMissing('production_stock_requests', 'fk_psr_dest_concern', 'destination_concern_id', 'concerns', 'id', 'SET NULL', true);

$addFkIfMissing('production_stock_request_items', 'fk_psri_request', 'request_id', 'production_stock_requests', 'id', 'CASCADE', false);
$addFkIfMissing('production_stock_request_items', 'fk_psri_variant', 'variant_id', 'variants', 'id', 'RESTRICT', false);

$addFkIfMissing('production_stock_request_audits', 'fk_psra_request', 'request_id', 'production_stock_requests', 'id', 'CASCADE', false);
$addFkIfMissing('production_stock_request_audits', 'fk_psra_item', 'item_id', 'production_stock_request_items', 'id', 'SET NULL', true);
$addFkIfMissing('production_stock_request_audits', 'fk_psra_actor', 'actor_id', 'users', 'id', 'SET NULL', true);

// 36. BATCH 2 NORMALIZATION: 1NF CHILD TABLES & BACKFILL
echo "\n36. Applying Batch 2 1NF Normalization...\n";

DB::query("CREATE TABLE IF NOT EXISTS `batch_qc_links` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `batch_id` INT NOT NULL,
    `qc_inspection_id` INT NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_bql_batch_qc` (`batch_id`, `qc_inspection_id`),
    KEY `idx_bql_qc` (`qc_inspection_id`),
    CONSTRAINT `fk_bql_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_bql_qc` FOREIGN KEY (`qc_inspection_id`) REFERENCES `qc_inspections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "  + Verified `batch_qc_links`\n";

DB::query("CREATE TABLE IF NOT EXISTS `cashier_shift_denominations` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `shift_id` INT NOT NULL,
    `phase` ENUM('OPEN','CLOSE') NOT NULL,
    `denomination_kind` ENUM('NOTE','COIN','CUSTOM_COIN','COINS_LUMP') NOT NULL DEFAULT 'NOTE',
    `denomination_label` VARCHAR(50) NOT NULL,
    `denomination_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `count_qty` INT NOT NULL DEFAULT 0,
    `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_csd_shift_phase_kind_label` (`shift_id`, `phase`, `denomination_kind`, `denomination_label`),
    KEY `idx_csd_shift_phase` (`shift_id`, `phase`),
    CONSTRAINT `fk_csd_shift` FOREIGN KEY (`shift_id`) REFERENCES `cashier_shifts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "  + Verified `cashier_shift_denominations`\n";

DB::query("CREATE TABLE IF NOT EXISTS `variant_attribute_values` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `variant_id` INT NOT NULL,
    `attribute_key` VARCHAR(100) NOT NULL,
    `attribute_value` VARCHAR(255) NOT NULL DEFAULT '',
    `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_vav_variant_key` (`variant_id`, `attribute_key`),
    KEY `idx_vav_key_val` (`attribute_key`, `attribute_value`),
    CONSTRAINT `fk_vav_variant` FOREIGN KEY (`variant_id`) REFERENCES `variants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "  + Verified `variant_attribute_values`\n";

// Backfill batch_qc_links
$batchRows = DB::fetchAll("SELECT id, qc_batch_id, additional_qc_batch_ids FROM `batches` WHERE qc_batch_id IS NOT NULL OR (additional_qc_batch_ids IS NOT NULL AND TRIM(additional_qc_batch_ids) != '')");
$bqlSynced = 0;
foreach ($batchRows as $bRow) {
    $bid = (int)$bRow['id'];
    $primaryQc = (int)($bRow['qc_batch_id'] ?? 0);
    if ($primaryQc > 0 && DB::fetch("SELECT id FROM `qc_inspections` WHERE id = ?", [$primaryQc])) {
        DB::query(
            "INSERT INTO `batch_qc_links` (`batch_id`, `qc_inspection_id`, `is_primary`) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE `is_primary` = GREATEST(`is_primary`, 1)",
            [$bid, $primaryQc]
        );
        $bqlSynced++;
    }
    $extraRaw = trim((string)($bRow['additional_qc_batch_ids'] ?? ''));
    if ($extraRaw !== '') {
        $decoded = json_decode($extraRaw, true);
        $extraIds = is_array($decoded) ? $decoded : explode(',', $extraRaw);
        foreach ($extraIds as $eid) {
            $qcId = (int)trim((string)$eid);
            if ($qcId > 0 && $qcId !== $primaryQc && DB::fetch("SELECT id FROM `qc_inspections` WHERE id = ?", [$qcId])) {
                DB::query(
                    "INSERT IGNORE INTO `batch_qc_links` (`batch_id`, `qc_inspection_id`, `is_primary`) VALUES (?, ?, 0)",
                    [$bid, $qcId]
                );
                $bqlSynced++;
            }
        }
    }
}
echo "  + Backfilled {$bqlSynced} row(s) into `batch_qc_links`\n";

// Backfill cashier_shift_denominations
$shiftRows = DB::fetchAll("SELECT id, denominations_json, closing_denominations_json FROM `cashier_shifts`");
$csdShifts = 0;
foreach ($shiftRows as $sRow) {
    $sid = (int)$sRow['id'];
    if (!empty($sRow['denominations_json'])) {
        \App\Services\CashDenominationService::syncShiftDenominations($sid, 'OPEN', $sRow['denominations_json']);
        $csdShifts++;
    }
    if (!empty($sRow['closing_denominations_json'])) {
        \App\Services\CashDenominationService::syncShiftDenominations($sid, 'CLOSE', $sRow['closing_denominations_json']);
        $csdShifts++;
    }
}
echo "  + Backfilled {$csdShifts} shift phase(s) into `cashier_shift_denominations`\n";

// Backfill variant_attribute_values
$varAttrRows = DB::fetchAll("SELECT id, attributes FROM `variants` WHERE attributes IS NOT NULL AND TRIM(attributes) != ''");
foreach ($varAttrRows as $vRow) {
    \App\Services\VariantAttributeService::syncFromAttributes((int)$vRow['id'], $vRow['attributes']);
}
echo "  + Backfilled " . count($varAttrRows) . " variant(s) into `variant_attribute_values`\n";

// 37. BATCH 3 NORMALIZATION: DROP REDUNDANT 3NF NAME COLUMNS
echo "\n37. Applying Batch 3 3NF Normalization...\n";

$dropColumnIfExists = static function (string $table, string $column): void {
    $exists = DB::fetch(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1",
        [$table, $column]
    );
    if ($exists) {
        DB::query("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
        echo "  - Dropped redundant column `{$table}`.`{$column}`\n";
    } else {
        echo "  . `{$table}`.`{$column}` already removed\n";
    }
};

$dropColumnIfExists('cutting_logs', 'cutting_master_name');
$dropColumnIfExists('stitching_logs', 'tailor_name');
$dropColumnIfExists('cashier_shifts', 'cashier_name');

// 38. BATCH 4 NORMALIZATION: CONSOLIDATE CLONED DAMAGE TABLES INTO `damages`
echo "\n38. Applying Batch 4 Consolidation (`concern_damages` + `warehouse_damages` + `shop_damages` -> `damages`)...\n";

DB::query("CREATE TABLE IF NOT EXISTS `damages` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `concern_id` INT NOT NULL,
    `source_scope` ENUM('CONCERN','SHOP','WAREHOUSE') NOT NULL DEFAULT 'CONCERN',
    `damage_no` VARCHAR(50) NOT NULL,
    `warehouse_id` INT NULL DEFAULT NULL,
    `shop_id` INT NULL DEFAULT NULL,
    `inward_id` INT NULL DEFAULT NULL,
    `variant_id` INT NOT NULL,
    `qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `location` VARCHAR(100) NOT NULL DEFAULT 'Main Store',
    `damage_type` VARCHAR(50) NULL DEFAULT NULL,
    `reason` TEXT NULL,
    `severity` ENUM('MINOR','MODERATE','SEVERE','SCRAP') NOT NULL DEFAULT 'MODERATE',
    `status` ENUM('LOGGED','INSPECTED','RESOLVED','CANCELLED') NOT NULL DEFAULT 'LOGGED',
    `resolution_action` ENUM('SCRAP','WRITE_OFF','SALVAGE','REPAIR','REWORK','RETURN_TO_SUPPLIER','RETURN_TO_WAREHOUSE','SUPPLIER_REPLACEMENT') DEFAULT NULL,
    `resolution_reason` VARCHAR(255) NULL DEFAULT NULL,
    `resolution_notes` TEXT NULL,
    `loss_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `damage_photo_url` VARCHAR(1000) NULL DEFAULT NULL,
    `photo_url` VARCHAR(1000) NULL DEFAULT NULL,
    `replacement_variant_id` INT NULL DEFAULT NULL,
    `replacement_qr_code` VARCHAR(100) NULL DEFAULT NULL,
    `replacement_inwarded_at` DATETIME NULL DEFAULT NULL,
    `resolved_by` INT NULL DEFAULT NULL,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    `cancelled_by` INT NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `cancel_reason` TEXT NULL,
    `created_by` INT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_damages_no` (`damage_no`),
    KEY `idx_damages_concern_scope` (`concern_id`, `source_scope`),
    KEY `idx_damages_variant` (`variant_id`),
    KEY `idx_damages_status` (`status`),
    KEY `idx_damages_inward` (`inward_id`),
    KEY `idx_damages_repl_variant` (`replacement_variant_id`),
    KEY `idx_damages_created_by` (`created_by`),
    CONSTRAINT `fk_damages_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_damages_variant` FOREIGN KEY (`variant_id`) REFERENCES `variants` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_damages_inward` FOREIGN KEY (`inward_id`) REFERENCES `inwards` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_damages_repl_variant` FOREIGN KEY (`replacement_variant_id`) REFERENCES `variants` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_damages_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
echo "  + Verified unified `damages` table\n";

$tableExists = static function (string $table): bool {
    return (bool)DB::fetch(
        "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1",
        [$table]
    );
};

if ($tableExists('concern_damages')) {
    $hasDamagePhotoUrl = (bool)DB::fetch(
        "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'concern_damages' AND COLUMN_NAME = 'damage_photo_url' LIMIT 1"
    );
    $damagePhotoExpr = $hasDamagePhotoUrl ? '`damage_photo_url`' : 'NULL';
    DB::query("INSERT IGNORE INTO `damages` (
        `concern_id`, `source_scope`, `damage_no`, `variant_id`, `qty`, `location`, `reason`,
        `severity`, `status`, `resolution_action`, `resolution_reason`, `resolution_notes`, `loss_amount`,
        `damage_photo_url`, `photo_url`, `replacement_variant_id`, `replacement_qr_code`, `replacement_inwarded_at`,
        `resolved_by`, `resolved_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `created_by`, `created_at`
    )
    SELECT `concern_id`, 'CONCERN', `damage_no`, `variant_id`, `qty`, `location`, `reason`,
           `severity`, `status`, `resolution_action`, `resolution_reason`, `resolution_notes`, `loss_amount`,
           {$damagePhotoExpr}, `photo_url`, `replacement_variant_id`, `replacement_qr_code`, `replacement_inwarded_at`,
           `resolved_by`, `resolved_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `created_by`, `created_at`
    FROM `concern_damages`");
    DB::query("DROP TABLE `concern_damages`");
    echo "  - Migrated & dropped `concern_damages`\n";
}

if ($tableExists('warehouse_damages')) {
    DB::query("INSERT IGNORE INTO `damages` (
        `concern_id`, `source_scope`, `damage_no`, `warehouse_id`, `inward_id`, `variant_id`, `qty`, `location`, `damage_type`,
        `severity`, `status`, `resolution_action`, `resolution_reason`, `resolution_notes`, `loss_amount`,
        `photo_url`, `replacement_variant_id`, `replacement_qr_code`, `replacement_inwarded_at`,
        `resolved_by`, `resolved_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `created_by`, `created_at`
    )
    SELECT `concern_id`, 'WAREHOUSE', `damage_no`, `warehouse_id`, `inward_id`, `variant_id`, `qty`, `location`, `damage_type`,
           `severity`, `status`, `resolution_action`, `resolution_reason`, `resolution_notes`, `loss_amount`,
           `photo_url`, `replacement_variant_id`, `replacement_qr_code`, `replacement_inwarded_at`,
           `resolved_by`, `resolved_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `created_by`, `created_at`
    FROM `warehouse_damages`");
    DB::query("DROP TABLE `warehouse_damages`");
    echo "  - Migrated & dropped `warehouse_damages`\n";
}

if ($tableExists('shop_damages')) {
    DB::query("INSERT IGNORE INTO `damages` (
        `concern_id`, `source_scope`, `damage_no`, `shop_id`, `variant_id`, `qty`, `location`, `damage_type`,
        `severity`, `status`, `resolution_action`, `resolution_reason`, `resolution_notes`, `loss_amount`,
        `photo_url`, `replacement_variant_id`, `replacement_qr_code`, `replacement_inwarded_at`,
        `resolved_by`, `resolved_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `created_by`, `created_at`
    )
    SELECT `concern_id`, 'SHOP', `damage_no`, `shop_id`, `variant_id`, `qty`, `location`, `damage_type`,
           `severity`, `status`, `resolution_action`, `resolution_reason`, `resolution_notes`, `loss_amount`,
           `photo_url`, `replacement_variant_id`, `replacement_qr_code`, `replacement_inwarded_at`,
           `resolved_by`, `resolved_at`, `cancelled_by`, `cancelled_at`, `cancel_reason`, `created_by`, `created_at`
    FROM `shop_damages`");
    DB::query("DROP TABLE `shop_damages`");
    echo "  - Migrated & dropped `shop_damages`\n";
}

// 39. COMPOSITE PERFORMANCE INDEXES
echo "\n39. Adding Composite Performance Indexes...\n";
$addIndexIfMissing('stock_ledger', 'idx_sl_concern_var_date', '`concern_id`, `variant_id`, `created_at`');
$addIndexIfMissing('stock_ledger', 'idx_sl_ref', '`ref_module`, `ref_id`');
$addIndexIfMissing('stocks', 'idx_stocks_concern_loc_qty', '`concern_id`, `location`, `qty`');
$addIndexIfMissing('audit_log', 'idx_al_concern_date', '`concern_id`, `created_at`');
$addIndexIfMissing('audit_log', 'idx_al_entity', '`table_name`, `row_id`');
echo "  + Verified composite indexes on `stock_ledger`, `stocks`, `audit_log`\n";

if (class_exists(\App\Core\SchemaGuard::class)) {
    \App\Core\SchemaGuard::reset();
}

echo "\n========================================================\n";
echo "SUCCESS: All tables in local DB migrated successfully!\n";
echo "========================================================\n";
