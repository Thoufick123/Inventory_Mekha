<?php
namespace App\Services;

use App\Core\DB;

class RollRegistryService {

    public const NO_PURCHASE_DATE = '1000-01-01';

    private static bool $tableChecked = false;

    /**
     * Ensure fabric roll registry tables include all stock grouping dimensions.
     */
    public static function initTable(): void {
        if (self::$tableChecked || \App\Core\SchemaGuard::isReady('roll_registry') || DB::pdo()->inTransaction()) {
            self::$tableChecked = true;
            return;
        }
        self::$tableChecked = true;
        DB::query("CREATE TABLE IF NOT EXISTS `fabric_roll_specs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `color` VARCHAR(100) NOT NULL,
            `design_name` VARCHAR(150) NOT NULL,
            `purchase_date` DATE NOT NULL DEFAULT '1000-01-01',
            `spec_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `spec_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `net_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `unit` VARCHAR(50) NOT NULL DEFAULT 'Rolls',
            `last_unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `bills_count` INT NOT NULL DEFAULT 1,
            `last_bill_no` VARCHAR(100) NULL,
            `last_supplier_name` VARCHAR(150) NULL,
            `hsn_code` VARCHAR(50) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_concern_color_design_qty_wt` (`concern_id`, `color`, `design_name`, `purchase_date`, `spec_qty`, `spec_weight`),
            INDEX `idx_frs_concern` (`concern_id`),
            CONSTRAINT `fk_frs_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $specCols = array_column(DB::fetchAll('SHOW COLUMNS FROM `fabric_roll_specs`'), 'Field');
        if (!in_array('spec_qty', $specCols, true)) {
            DB::query('ALTER TABLE `fabric_roll_specs` ADD COLUMN `spec_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `design_name`');
        }
        if (!in_array('spec_weight', $specCols, true)) {
            DB::query('ALTER TABLE `fabric_roll_specs` ADD COLUMN `spec_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `spec_qty`');
        }
        if (!in_array('purchase_date', $specCols, true)) {
            DB::query("ALTER TABLE `fabric_roll_specs` ADD COLUMN `purchase_date` DATE NOT NULL DEFAULT '1000-01-01' AFTER `design_name`");
        }
        $specIdxRows = DB::fetchAll('SHOW INDEX FROM `fabric_roll_specs`');
        $specIdxNames = array_unique(array_column($specIdxRows, 'Key_name'));
        if (in_array('uk_concern_color_design', $specIdxNames, true)) {
            DB::query('ALTER TABLE `fabric_roll_specs` DROP INDEX `uk_concern_color_design`');
        }
        $specUniqueColumns = array_column(
            array_values(array_filter($specIdxRows, static fn($row) => $row['Key_name'] === 'uk_concern_color_design_qty_wt')),
            'Column_name'
        );
        if (!empty($specUniqueColumns) && (
            !in_array('purchase_date', $specUniqueColumns, true) ||
            !in_array('spec_qty', $specUniqueColumns, true) ||
            !in_array('spec_weight', $specUniqueColumns, true)
        )) {
            DB::query('ALTER TABLE `fabric_roll_specs` DROP INDEX `uk_concern_color_design_qty_wt`');
            $specUniqueColumns = [];
        }
        if (empty($specUniqueColumns)) {
            DB::query("ALTER TABLE `fabric_roll_specs` ADD UNIQUE KEY `uk_concern_color_design_qty_wt` (`concern_id`, `color`, `design_name`, `purchase_date`, `spec_qty`, `spec_weight`)");
        }

        DB::query("CREATE TABLE IF NOT EXISTS `fabric_roll_spec_overrides` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `source_color` VARCHAR(100) NOT NULL,
            `source_design_name` VARCHAR(150) NOT NULL,
            `source_purchase_date` DATE NOT NULL DEFAULT '1000-01-01',
            `source_spec_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `source_spec_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `color` VARCHAR(100) NOT NULL,
            `design_name` VARCHAR(150) NOT NULL,
            `hsn_code` VARCHAR(50) NOT NULL DEFAULT '',
            `qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `qty_adjustment` DECIMAL(12,2) NULL DEFAULT NULL,
            `net_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `unit` VARCHAR(50) NOT NULL DEFAULT 'Rolls',
            `last_unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `edit_reason` VARCHAR(1000) NOT NULL DEFAULT '',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_frso_source` (`concern_id`, `source_color`, `source_design_name`, `source_purchase_date`, `source_spec_qty`, `source_spec_weight`),
            INDEX `idx_frso_concern` (`concern_id`),
            CONSTRAINT `fk_frso_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $overrideColumns = array_column(DB::fetchAll('SHOW COLUMNS FROM `fabric_roll_spec_overrides`'), 'Field');
        if (!in_array('qty_adjustment', $overrideColumns, true)) {
            DB::query('ALTER TABLE `fabric_roll_spec_overrides` ADD COLUMN `qty_adjustment` DECIMAL(12,2) NULL DEFAULT NULL AFTER `qty`');
        }
        if (!in_array('source_spec_qty', $overrideColumns, true)) {
            DB::query('ALTER TABLE `fabric_roll_spec_overrides` ADD COLUMN `source_spec_qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `source_design_name`');
        }
        if (!in_array('source_spec_weight', $overrideColumns, true)) {
            DB::query('ALTER TABLE `fabric_roll_spec_overrides` ADD COLUMN `source_spec_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `source_spec_qty`');
        }
        if (!in_array('source_purchase_date', $overrideColumns, true)) {
            DB::query("ALTER TABLE `fabric_roll_spec_overrides` ADD COLUMN `source_purchase_date` DATE NOT NULL DEFAULT '1000-01-01' AFTER `source_design_name`");
        }
        if (!in_array('edit_reason', $overrideColumns, true)) {
            DB::query("ALTER TABLE `fabric_roll_spec_overrides` ADD COLUMN `edit_reason` VARCHAR(1000) NOT NULL DEFAULT '' AFTER `total_value`");
        }
        $overrideIdxRows = DB::fetchAll('SHOW INDEX FROM `fabric_roll_spec_overrides` WHERE Key_name = "uk_frso_source"');
        $overrideIdxCols = array_column($overrideIdxRows, 'Column_name');
        if (!empty($overrideIdxCols) && (
            !in_array('source_spec_qty', $overrideIdxCols, true) ||
            !in_array('source_spec_weight', $overrideIdxCols, true) ||
            !in_array('source_purchase_date', $overrideIdxCols, true)
        )) {
            DB::query('ALTER TABLE `fabric_roll_spec_overrides` DROP INDEX `uk_frso_source`');
            $overrideIdxCols = [];
        }
        if (empty($overrideIdxCols)) {
            DB::query("ALTER TABLE `fabric_roll_spec_overrides` ADD UNIQUE KEY `uk_frso_source` (`concern_id`, `source_color`, `source_design_name`, `source_purchase_date`, `source_spec_qty`, `source_spec_weight`)");
        }
        \App\Core\SchemaGuard::markReady('roll_registry');
    }

    /**
     * Fast read-path guard: ensures fabric_roll_specs is populated only if empty
     * when completed roll items exist, avoiding full-table DELETE+rebuild on reads.
     */
    public static function ensureSpecsPopulated(?int $concernId = null): void {
        self::initTable();
        $cid = (int)($concernId ?? 0);
        $hasSpecs = DB::fetchValue(
            "SELECT 1 FROM fabric_roll_specs WHERE (? = 0 OR concern_id = ?) LIMIT 1",
            [$cid, $cid]
        );
        if ($hasSpecs) {
            return;
        }
        $hasCompletedRolls = DB::fetchValue(
            "SELECT 1
             FROM purchase_bill_items pbi
             WHERE pbi.section_type = 'rolls'
               AND pbi.inward_status = 'completed'
               AND (? = 0 OR pbi.concern_id = ?)
             LIMIT 1",
            [$cid, $cid]
        );
        if ($hasCompletedRolls) {
            self::syncSpecs($concernId);
        }
    }

    /**
     * Synchronize and consolidate fabric_roll_specs from purchase_bill_items.
     * Accumulates rolls ONLY when Color, Pattern/Design, Per-Roll Qty, and Weight match;
     * keeps rows with different Qty or Weight separate.
     */
    public static function syncSpecs(?int $concernId = null): void {
        self::initTable();

        $hasStockOverrides = \App\Core\SchemaGuard::isReady('roll_registry_has_overrides');
        if (!$hasStockOverrides) {
            $hasStockOverrides = (int)DB::fetchValue(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'purchase_stock_item_overrides'"
            ) > 0;
            if ($hasStockOverrides) {
                \App\Core\SchemaGuard::markReady('roll_registry_has_overrides');
            }
        }
        if ($hasStockOverrides) {
            PurchaseStockItemOverrideService::initTable();
        }
        $stockQty = $hasStockOverrides ? 'COALESCE(stock_override.qty, pbi.qty)' : 'pbi.qty';
        $stockUnit = $hasStockOverrides
            ? "COALESCE(NULLIF(TRIM(stock_override.unit), ''), NULLIF(TRIM(pbi.unit), ''), 'Rolls')"
            : "COALESCE(NULLIF(TRIM(pbi.unit), ''), 'Rolls')";
        $stockUnitPrice = $hasStockOverrides
            ? 'COALESCE(stock_override.unit_price, pbi.unit_price)'
            : 'pbi.unit_price';
        $stockColor = $hasStockOverrides
            ? "UPPER(TRIM(COALESCE(NULLIF(stock_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD')))"
            : "UPPER(TRIM(COALESCE(NULLIF(pbi.color, ''), 'STANDARD')))";
        $stockDesign = $hasStockOverrides
            ? "UPPER(TRIM(COALESCE(NULLIF(stock_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name)))"
            : "UPPER(TRIM(COALESCE(NULLIF(pbi.pattern, ''), pbi.item_name)))";
        $stockSpecQty = $hasStockOverrides
            ? "ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), {$stockQty}, 0), 2)"
            : 'ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0), 2)';
        $stockNetWeight = $hasStockOverrides
            ? 'COALESCE(stock_override.net_weight, pbi.net_weight, pbi.gross_weight, 0.00)'
            : 'COALESCE(pbi.net_weight, pbi.gross_weight, 0.00)';
        $stockHsn = $hasStockOverrides
            ? "COALESCE(NULLIF(TRIM(stock_override.hsn_code), ''), NULLIF(TRIM(pbi.hsn_code), ''), '')"
            : "COALESCE(NULLIF(TRIM(pbi.hsn_code), ''), '')";
        $overrideJoin = $hasStockOverrides
            ? "LEFT JOIN purchase_stock_item_overrides stock_override
                 ON stock_override.purchase_bill_item_id = pbi.id
                AND stock_override.concern_id = pbi.concern_id
                AND stock_override.section_type = 'rolls'"
            : '';

        $whereClause = "";
        $params = [];
        if ($concernId) {
            $whereClause = "AND pbi.concern_id = ?";
            $params[] = $concernId;
        }

        // Aggregate stock using the purchase date as a separate source dimension.
        $sql = "SELECT pbi.concern_id,
                       {$stockColor} AS color,
                       {$stockDesign} AS design_name,
                       COALESCE(pbi.purchase_date, '" . self::NO_PURCHASE_DATE . "') AS purchase_date,
                       {$stockSpecQty} AS spec_qty,
                       ROUND({$stockNetWeight}, 2) AS spec_weight,
                       SUM(GREATEST(0.00, {$stockQty} - COALESCE(prog.allocated_qty, 0.00) - COALESCE(dmg.damaged_qty, 0.00))) AS total_qty,
                       SUM(GREATEST(0.00, {$stockNetWeight} - COALESCE(prog.allocated_weight, 0.00) - COALESCE(dmg.damaged_weight, 0.00))) AS total_weight,
                       SUBSTRING_INDEX(GROUP_CONCAT({$stockUnit} ORDER BY pbi.id DESC), ',', 1) AS unit,
                       SUBSTRING_INDEX(GROUP_CONCAT({$stockUnitPrice} ORDER BY pbi.id DESC), ',', 1) AS last_price,
                       SUM(GREATEST(0.00, (GREATEST(0.00, {$stockQty} - COALESCE(prog.allocated_qty, 0.00) - COALESCE(dmg.damaged_qty, 0.00))) * {$stockUnitPrice})) AS total_val,
                       COUNT(DISTINCT pb.id) AS bills_count,
                       SUBSTRING_INDEX(GROUP_CONCAT(pb.bill_no ORDER BY pb.id DESC), ',', 1) AS last_bill,
                       SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(s.name, '') ORDER BY pb.id DESC), ',', 1) AS last_supplier,
                       SUBSTRING_INDEX(GROUP_CONCAT({$stockHsn} ORDER BY pbi.id DESC), ',', 1) AS last_hsn
                FROM purchase_bill_items pbi
                JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                LEFT JOIN suppliers s ON pb.supplier_id = s.id
                {$overrideJoin}
                LEFT JOIN (
                    SELECT pr.purchase_bill_item_id,
                           SUM(pr.allocated_qty) AS allocated_qty,
                           SUM(pr.roll_weight) AS allocated_weight
                    FROM program_rolls pr
                    JOIN production_programs pp ON pr.program_id = pp.id
                    WHERE pp.status != 'cancelled' AND pr.purchase_bill_item_id IS NOT NULL
                    GROUP BY pr.purchase_bill_item_id
                ) prog ON prog.purchase_bill_item_id = pbi.id
                LEFT JOIN (
                    SELECT purchase_bill_item_id,
                           SUM(qty) AS damaged_qty,
                           SUM(damaged_weight) AS damaged_weight
                    FROM purchase_damage_quarantine
                    WHERE item_type = 'rolls' AND purchase_bill_item_id IS NOT NULL
                    GROUP BY purchase_bill_item_id
                ) dmg ON dmg.purchase_bill_item_id = pbi.id
                WHERE pbi.section_type = 'rolls'
                  AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
                  " . ($hasStockOverrides ? "AND COALESCE(stock_override.is_deleted, 0) = 0" : "") . "
                  AND (TRIM(COALESCE(pbi.pattern, '')) != '' OR TRIM(COALESCE(pbi.item_name, '')) != '')
                  {$whereClause}
                GROUP BY pbi.concern_id,
                         {$stockColor},
                         {$stockDesign},
                         COALESCE(pbi.purchase_date, '" . self::NO_PURCHASE_DATE . "'),
                         {$stockSpecQty},
                         ROUND({$stockNetWeight}, 2)";

        $rows = DB::fetchAll($sql, $params);

        $unlinkedDamageSql = "SELECT concern_id,
                                     UPPER(TRIM(roll_source_color)) AS color,
                                     UPPER(TRIM(roll_source_design_name)) AS design_name,
                                     SUM(qty) AS unlinked_qty,
                                     SUM(damaged_weight) AS unlinked_weight,
                                     SUM(estimated_loss) AS unlinked_loss
                              FROM purchase_damage_quarantine
                              WHERE item_type = 'rolls'
                                AND (purchase_bill_item_id IS NULL OR purchase_bill_item_id = 0)
                                AND roll_source_color IS NOT NULL AND TRIM(roll_source_color) != ''
                                AND roll_source_design_name IS NOT NULL AND TRIM(roll_source_design_name) != ''";
        $unlinkedParams = [];
        if ($concernId) {
            $unlinkedDamageSql .= " AND concern_id = ?";
            $unlinkedParams[] = $concernId;
        }
        $unlinkedDamageSql .= " GROUP BY concern_id, UPPER(TRIM(roll_source_color)), UPPER(TRIM(roll_source_design_name))";
        $unlinkedDamages = DB::fetchAll($unlinkedDamageSql, $unlinkedParams);
        $unlinkedDmgMap = [];
        foreach ($unlinkedDamages as $ud) {
            $key = (int)$ud['concern_id'] . '|' . $ud['color'] . '|' . $ud['design_name'];
            $unlinkedDmgMap[$key] = $ud;
        }

        $startedTx = !DB::pdo()->inTransaction();
        if ($startedTx) {
            DB::beginTransaction();
        }
        try {
            $activeKeys = [];
            foreach ($rows as $r) {
                $c = trim($r['color']);
                $d = trim($r['design_name']);
                if (empty($c) || empty($d)) continue;

                $rowCid = (int)$r['concern_id'];
                $specQty = round((float)($r['spec_qty'] ?? 0), 2);
                $specWeight = round((float)($r['spec_weight'] ?? 0), 2);
                $unit = ($r['unit'] === 'RQ' || empty($r['unit'])) ? 'Rolls' : $r['unit'];
                $tQty = (float)$r['total_qty'];
                $tWeight = (float)$r['total_weight'];
                $tVal = (float)$r['total_val'];
                $lastPrice = (float)$r['last_price'];

                $dmgKey = $rowCid . '|' . $c . '|' . $d;
                if (isset($unlinkedDmgMap[$dmgKey])) {
                    $ud = $unlinkedDmgMap[$dmgKey];
                    $tQty = max(0.00, $tQty - (float)$ud['unlinked_qty']);
                    $tWeight = max(0.00, $tWeight - (float)$ud['unlinked_weight']);
                    $tVal = max(0.00, $tVal - (float)($ud['unlinked_loss'] ?: ($ud['unlinked_qty'] * $lastPrice)));
                    unset($unlinkedDmgMap[$dmgKey]);
                }

                $specKey = sprintf('%d|%s|%s|%s|%.2f|%.2f', $rowCid, $c, $d, $r['purchase_date'], $specQty, $specWeight);
                $activeKeys[$specKey] = true;

                DB::query(
                    "INSERT INTO fabric_roll_specs 
                     (concern_id, color, design_name, purchase_date, spec_qty, spec_weight, qty, net_weight, unit, last_unit_price, total_value, bills_count, last_bill_no, last_supplier_name, hsn_code, created_at, updated_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE 
                        qty = VALUES(qty),
                        net_weight = VALUES(net_weight),
                        unit = VALUES(unit),
                        last_unit_price = VALUES(last_unit_price),
                        total_value = VALUES(total_value),
                        bills_count = VALUES(bills_count),
                        last_bill_no = VALUES(last_bill_no),
                        last_supplier_name = VALUES(last_supplier_name),
                        hsn_code = VALUES(hsn_code),
                        updated_at = NOW()",
                    [
                        $rowCid,
                        $c,
                        $d,
                        $r['purchase_date'],
                        $specQty,
                        $specWeight,
                        $tQty,
                        $tWeight,
                        $unit,
                        $lastPrice,
                        $tVal,
                        (int)$r['bills_count'],
                        $r['last_bill'] ?: null,
                        $r['last_supplier'] ?: null,
                        $r['last_hsn'] ?: null,
                    ]
                );
            }

            // Prune only stale specs no longer backed by completed roll items (avoids wiping table before upsert)
            $existingRows = $concernId
                ? DB::fetchAll(
                    "SELECT id, concern_id, color, design_name, purchase_date, spec_qty, spec_weight
                     FROM fabric_roll_specs WHERE concern_id = ? FOR UPDATE",
                    [$concernId]
                )
                : DB::fetchAll(
                    "SELECT id, concern_id, color, design_name, purchase_date, spec_qty, spec_weight
                     FROM fabric_roll_specs FOR UPDATE"
                );
            $staleIds = [];
            foreach ($existingRows as $er) {
                $ek = sprintf(
                    '%d|%s|%s|%s|%.2f|%.2f',
                    (int)$er['concern_id'],
                    trim((string)$er['color']),
                    trim((string)$er['design_name']),
                    (string)$er['purchase_date'],
                    round((float)$er['spec_qty'], 2),
                    round((float)$er['spec_weight'], 2)
                );
                if (!isset($activeKeys[$ek])) {
                    $staleIds[] = (int)$er['id'];
                }
            }
            if (!empty($staleIds)) {
                $phStale = implode(',', array_fill(0, count($staleIds), '?'));
                DB::query("DELETE FROM fabric_roll_specs WHERE id IN ({$phStale})", $staleIds);
            }

            $overrideWhere = $concernId ? ' AND fro.concern_id = ?' : '';
            $overrideParams = $concernId ? [$concernId] : [];
            DB::query(
                "UPDATE fabric_roll_spec_overrides fro
                 JOIN fabric_roll_specs frs
                   ON frs.concern_id = fro.concern_id
                  AND frs.color = fro.source_color
                  AND frs.design_name = fro.source_design_name
                  AND frs.purchase_date = fro.source_purchase_date
                  AND frs.spec_qty = fro.source_spec_qty
                  AND frs.spec_weight = fro.source_spec_weight
                 SET fro.qty_adjustment = fro.qty - frs.qty - COALESCE((
                     SELECT SUM(pr.allocated_qty)
                     FROM program_rolls pr
                     JOIN production_programs pp ON pp.id = pr.program_id
                     JOIN purchase_bill_items pbi ON pbi.id = pr.purchase_bill_item_id
                     WHERE pbi.concern_id = fro.concern_id
                       AND pbi.section_type = 'rolls'
                       AND UPPER(TRIM(COALESCE(NULLIF(pbi.color, ''), 'STANDARD'))) = fro.source_color
                       AND UPPER(TRIM(COALESCE(NULLIF(pbi.pattern, ''), pbi.item_name))) = fro.source_design_name
                       AND COALESCE(pbi.purchase_date, '" . self::NO_PURCHASE_DATE . "') = fro.source_purchase_date
                       AND ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0), 2) = fro.source_spec_qty
                       AND ROUND(COALESCE(pbi.net_weight, pbi.gross_weight, 0), 2) = fro.source_spec_weight
                       AND pp.status != 'cancelled'
                       AND pr.created_at > fro.updated_at
                 ), 0.00)
                 WHERE fro.qty_adjustment IS NULL{$overrideWhere}",
                $overrideParams
            );

            if ($startedTx) {
                DB::commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            throw $e;
        }
    }

    /**
     * Incrementally synchronize fabric_roll_specs only for the spec dimensions
     * touched by the given purchase_bill_id.
     */
    public static function syncForBill(int $concernId, int $billId): void {
        self::initTable();
        if ($concernId <= 0 || $billId <= 0) {
            return;
        }
        $items = DB::fetchAll(
            "SELECT id FROM purchase_bill_items
             WHERE concern_id = ? AND purchase_bill_id = ? AND section_type = 'rolls'",
            [$concernId, $billId]
        );
        if (empty($items)) {
            return;
        }
        self::syncForItemIds($concernId, array_map(static fn(array $r): int => (int)$r['id'], $items));
    }

    /**
     * Incrementally synchronize fabric_roll_specs for specific purchase_bill_item IDs.
     * Falls back to concern-scoped syncSpecs only if no matching items remain.
     */
    public static function syncForItemIds(int $concernId, array $itemIds): void {
        self::initTable();
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn(int $v): bool => $v > 0)));
        if ($concernId <= 0 || empty($ids)) {
            return;
        }

        $hasStockOverrides = \App\Core\SchemaGuard::isReady('roll_registry_has_overrides');
        if (!$hasStockOverrides) {
            $hasStockOverrides = (int)DB::fetchValue(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'purchase_stock_item_overrides'"
            ) > 0;
            if ($hasStockOverrides) {
                \App\Core\SchemaGuard::markReady('roll_registry_has_overrides');
            }
        }
        if ($hasStockOverrides) {
            PurchaseStockItemOverrideService::initTable();
        }

        $stockQty = $hasStockOverrides ? 'COALESCE(stock_override.qty, pbi.qty)' : 'pbi.qty';
        $stockColor = $hasStockOverrides
            ? "UPPER(TRIM(COALESCE(NULLIF(stock_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD')))"
            : "UPPER(TRIM(COALESCE(NULLIF(pbi.color, ''), 'STANDARD')))";
        $stockDesign = $hasStockOverrides
            ? "UPPER(TRIM(COALESCE(NULLIF(stock_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name)))"
            : "UPPER(TRIM(COALESCE(NULLIF(pbi.pattern, ''), pbi.item_name)))";
        $stockSpecQty = $hasStockOverrides
            ? "ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), {$stockQty}, 0), 2)"
            : 'ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0), 2)';
        $stockNetWeight = $hasStockOverrides
            ? 'COALESCE(stock_override.net_weight, pbi.net_weight, pbi.gross_weight, 0.00)'
            : 'COALESCE(pbi.net_weight, pbi.gross_weight, 0.00)';
        $overrideJoin = $hasStockOverrides
            ? "LEFT JOIN purchase_stock_item_overrides stock_override
                 ON stock_override.purchase_bill_item_id = pbi.id
                AND stock_override.concern_id = pbi.concern_id
                AND stock_override.section_type = 'rolls'"
            : '';

        $phIds = implode(',', array_fill(0, count($ids), '?'));
        $dims = DB::fetchAll(
            "SELECT DISTINCT
                    {$stockColor} AS color,
                    {$stockDesign} AS design_name,
                    COALESCE(pbi.purchase_date, '" . self::NO_PURCHASE_DATE . "') AS purchase_date,
                    {$stockSpecQty} AS spec_qty,
                    ROUND({$stockNetWeight}, 2) AS spec_weight
             FROM purchase_bill_items pbi
             {$overrideJoin}
             WHERE pbi.concern_id = ?
               AND pbi.section_type = 'rolls'
               AND pbi.id IN ({$phIds})",
            array_merge([$concernId], $ids)
        );
        if (empty($dims)) {
            return;
        }

        foreach ($dims as $dim) {
            self::syncSpecDimension(
                $concernId,
                (string)$dim['color'],
                (string)$dim['design_name'],
                (string)$dim['purchase_date'],
                (float)$dim['spec_qty'],
                (float)$dim['spec_weight']
            );
        }
    }

    /**
     * Transaction-safe incremental upsert/prune for a single fabric_roll_specs key.
     */
    public static function syncSpecDimension(
        int $concernId,
        string $color,
        string $designName,
        ?string $purchaseDate,
        float $specQty,
        float $specWeight
    ): void {
        self::initTable();
        $c = strtoupper(trim($color));
        $d = strtoupper(trim($designName));
        if ($concernId <= 0 || $c === '' || $d === '') {
            return;
        }
        $pDate = trim((string)$purchaseDate) ?: self::NO_PURCHASE_DATE;
        $sQty = round($specQty, 2);
        $sWt = round($specWeight, 2);

        $hasStockOverrides = \App\Core\SchemaGuard::isReady('roll_registry_has_overrides');
        if (!$hasStockOverrides) {
            $hasStockOverrides = (int)DB::fetchValue(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'purchase_stock_item_overrides'"
            ) > 0;
            if ($hasStockOverrides) {
                \App\Core\SchemaGuard::markReady('roll_registry_has_overrides');
            }
        }
        $stockQty = $hasStockOverrides ? 'COALESCE(stock_override.qty, pbi.qty)' : 'pbi.qty';
        $stockUnit = $hasStockOverrides
            ? "COALESCE(NULLIF(TRIM(stock_override.unit), ''), NULLIF(TRIM(pbi.unit), ''), 'Rolls')"
            : "COALESCE(NULLIF(TRIM(pbi.unit), ''), 'Rolls')";
        $stockUnitPrice = $hasStockOverrides
            ? 'COALESCE(stock_override.unit_price, pbi.unit_price)'
            : 'pbi.unit_price';
        $stockColor = $hasStockOverrides
            ? "UPPER(TRIM(COALESCE(NULLIF(stock_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD')))"
            : "UPPER(TRIM(COALESCE(NULLIF(pbi.color, ''), 'STANDARD')))";
        $stockDesign = $hasStockOverrides
            ? "UPPER(TRIM(COALESCE(NULLIF(stock_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name)))"
            : "UPPER(TRIM(COALESCE(NULLIF(pbi.pattern, ''), pbi.item_name)))";
        $stockSpecQty = $hasStockOverrides
            ? "ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), {$stockQty}, 0), 2)"
            : 'ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0), 2)';
        $stockNetWeight = $hasStockOverrides
            ? 'COALESCE(stock_override.net_weight, pbi.net_weight, pbi.gross_weight, 0.00)'
            : 'COALESCE(pbi.net_weight, pbi.gross_weight, 0.00)';
        $stockHsn = $hasStockOverrides
            ? "COALESCE(NULLIF(TRIM(stock_override.hsn_code), ''), NULLIF(TRIM(pbi.hsn_code), ''), '')"
            : "COALESCE(NULLIF(TRIM(pbi.hsn_code), ''), '')";
        $overrideJoin = $hasStockOverrides
            ? "LEFT JOIN purchase_stock_item_overrides stock_override
                 ON stock_override.purchase_bill_item_id = pbi.id
                AND stock_override.concern_id = pbi.concern_id
                AND stock_override.section_type = 'rolls'"
            : '';

        $dateFilter = $pDate === self::NO_PURCHASE_DATE
            ? "pbi.purchase_date IS NULL"
            : "pbi.purchase_date = ?";
        $params = [$concernId, $c, $d];
        if ($pDate !== self::NO_PURCHASE_DATE) {
            $params[] = $pDate;
        }
        $params[] = $sQty;
        $params[] = $sWt;

        $row = DB::fetch(
            "SELECT SUM(GREATEST(0.00, {$stockQty} - COALESCE(prog.allocated_qty, 0.00) - COALESCE(dmg.damaged_qty, 0.00))) AS total_qty,
                    SUM(GREATEST(0.00, {$stockNetWeight} - COALESCE(prog.allocated_weight, 0.00) - COALESCE(dmg.damaged_weight, 0.00))) AS total_weight,
                    SUBSTRING_INDEX(GROUP_CONCAT({$stockUnit} ORDER BY pbi.id DESC), ',', 1) AS unit,
                    SUBSTRING_INDEX(GROUP_CONCAT({$stockUnitPrice} ORDER BY pbi.id DESC), ',', 1) AS last_price,
                    SUM(GREATEST(0.00, (GREATEST(0.00, {$stockQty} - COALESCE(prog.allocated_qty, 0.00) - COALESCE(dmg.damaged_qty, 0.00))) * {$stockUnitPrice})) AS total_val,
                    COUNT(DISTINCT pb.id) AS bills_count,
                    SUBSTRING_INDEX(GROUP_CONCAT(pb.bill_no ORDER BY pb.id DESC), ',', 1) AS last_bill,
                    SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(s.name, '') ORDER BY pb.id DESC), ',', 1) AS last_supplier,
                    SUBSTRING_INDEX(GROUP_CONCAT({$stockHsn} ORDER BY pbi.id DESC), ',', 1) AS last_hsn,
                    COUNT(*) AS item_count
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN suppliers s ON pb.supplier_id = s.id
             {$overrideJoin}
             LEFT JOIN (
                 SELECT pr.purchase_bill_item_id,
                        SUM(pr.allocated_qty) AS allocated_qty,
                        SUM(pr.roll_weight) AS allocated_weight
                 FROM program_rolls pr
                 JOIN production_programs pp ON pr.program_id = pp.id
                 WHERE pp.status != 'cancelled' AND pr.purchase_bill_item_id IS NOT NULL
                 GROUP BY pr.purchase_bill_item_id
             ) prog ON prog.purchase_bill_item_id = pbi.id
             LEFT JOIN (
                 SELECT purchase_bill_item_id,
                        SUM(qty) AS damaged_qty,
                        SUM(damaged_weight) AS damaged_weight
                 FROM purchase_damage_quarantine
                 WHERE item_type = 'rolls' AND purchase_bill_item_id IS NOT NULL
                 GROUP BY purchase_bill_item_id
             ) dmg ON dmg.purchase_bill_item_id = pbi.id
             WHERE pbi.concern_id = ?
               AND pbi.section_type = 'rolls'
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
               " . ($hasStockOverrides ? "AND COALESCE(stock_override.is_deleted, 0) = 0" : "") . "
               AND {$stockColor} = ?
               AND {$stockDesign} = ?
               AND {$dateFilter}
               AND {$stockSpecQty} = ?
               AND ROUND({$stockNetWeight}, 2) = ?",
            $params
        );

        $startedTx = !DB::pdo()->inTransaction();
        if ($startedTx) {
            DB::beginTransaction();
        }
        try {
            if (!$row || (int)($row['item_count'] ?? 0) === 0) {
                DB::query(
                    "DELETE FROM fabric_roll_specs
                     WHERE concern_id = ? AND color = ? AND design_name = ? AND purchase_date = ? AND spec_qty = ? AND spec_weight = ?",
                    [$concernId, $c, $d, $pDate, $sQty, $sWt]
                );
            } else {
                $unit = ($row['unit'] === 'RQ' || empty($row['unit'])) ? 'Rolls' : $row['unit'];
                $tQty = (float)$row['total_qty'];
                $tWeight = (float)$row['total_weight'];
                $tVal = (float)$row['total_val'];
                $lastPrice = (float)$row['last_price'];

                $ud = DB::fetch(
                    "SELECT SUM(qty) AS unlinked_qty,
                            SUM(damaged_weight) AS unlinked_weight,
                            SUM(estimated_loss) AS unlinked_loss
                     FROM purchase_damage_quarantine
                     WHERE concern_id = ?
                       AND item_type = 'rolls'
                       AND (purchase_bill_item_id IS NULL OR purchase_bill_item_id = 0)
                       AND UPPER(TRIM(roll_source_color)) = ?
                       AND UPPER(TRIM(roll_source_design_name)) = ?",
                    [$concernId, $c, $d]
                );
                if ($ud && (float)($ud['unlinked_qty'] ?? 0) > 0) {
                    $tQty = max(0.00, $tQty - (float)$ud['unlinked_qty']);
                    $tWeight = max(0.00, $tWeight - (float)$ud['unlinked_weight']);
                    $tVal = max(0.00, $tVal - (float)($ud['unlinked_loss'] ?: ((float)$ud['unlinked_qty'] * $lastPrice)));
                }

                DB::query(
                    "INSERT INTO fabric_roll_specs
                     (concern_id, color, design_name, purchase_date, spec_qty, spec_weight, qty, net_weight, unit, last_unit_price, total_value, bills_count, last_bill_no, last_supplier_name, hsn_code, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE
                        qty = VALUES(qty),
                        net_weight = VALUES(net_weight),
                        unit = VALUES(unit),
                        last_unit_price = VALUES(last_unit_price),
                        total_value = VALUES(total_value),
                        bills_count = VALUES(bills_count),
                        last_bill_no = VALUES(last_bill_no),
                        last_supplier_name = VALUES(last_supplier_name),
                        hsn_code = VALUES(hsn_code),
                        updated_at = NOW()",
                    [
                        $concernId,
                        $c,
                        $d,
                        $pDate,
                        $sQty,
                        $sWt,
                        $tQty,
                        $tWeight,
                        $unit,
                        $lastPrice,
                        $tVal,
                        (int)$row['bills_count'],
                        $row['last_bill'] ?: null,
                        $row['last_supplier'] ?: null,
                        $row['last_hsn'] ?: null,
                    ]
                );
            }

            if ($startedTx) {
                DB::commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            throw $e;
        }
    }

    /**
     * Record a newly entered roll item into the registry.
     * Accumulates ONLY when concern, color, design_name, date, per-roll qty, and weight match.
     */
    public static function recordRoll(
        int $concernId,
        string $color,
        string $designName,
        float $qty,
        float $netWeight,
        float $unitPrice,
        string $billNo = '',
        string $supplierName = '',
        string $hsnCode = '',
        string $unit = 'Rolls',
        ?string $purchaseDate = null
    ): array {
        self::initTable();

        $c = strtoupper(trim($color));
        $d = strtoupper(trim($designName));
        if (empty($c) || empty($d) || $qty <= 0) {
            return ['success' => false, 'message' => 'Invalid color, design or qty'];
        }

        if ($unit === 'RQ' || empty($unit)) {
            $unit = 'Rolls';
        }

        $specQty = round($qty, 2);
        $specWeight = round($netWeight, 2);
        $purchaseDateKey = trim((string)$purchaseDate) ?: self::NO_PURCHASE_DATE;

        $existing = DB::fetch(
            "SELECT * FROM fabric_roll_specs WHERE concern_id = ? AND color = ? AND design_name = ? AND purchase_date = ? AND spec_qty = ? AND spec_weight = ?",
            [$concernId, $c, $d, $purchaseDateKey, $specQty, $specWeight]
        );

        $prevQty = $existing ? (float)$existing['qty'] : 0.0;
        $prevWeight = $existing ? (float)$existing['net_weight'] : 0.0;

        DB::query(
            "INSERT INTO fabric_roll_specs 
             (concern_id, color, design_name, purchase_date, spec_qty, spec_weight, qty, net_weight, unit, last_unit_price, total_value, bills_count, last_bill_no, last_supplier_name, hsn_code, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE 
                qty = qty + VALUES(qty),
                net_weight = net_weight + VALUES(net_weight),
                total_value = total_value + VALUES(total_value),
                last_unit_price = VALUES(last_unit_price),
                bills_count = bills_count + 1,
                last_bill_no = VALUES(last_bill_no),
                last_supplier_name = VALUES(last_supplier_name),
                hsn_code = COALESCE(VALUES(hsn_code), hsn_code),
                updated_at = NOW()",
            [
                $concernId,
                $c,
                $d,
                $purchaseDateKey,
                $specQty,
                $specWeight,
                $qty,
                $netWeight,
                $unit,
                $unitPrice,
                ($qty * $unitPrice),
                1,
                $billNo ?: null,
                $supplierName ?: null,
                $hsnCode ?: null,
            ]
        );

        return [
            'success'       => true,
            'color'         => $c,
            'design_name'   => $d,
            'previous_qty'  => $prevQty,
            'added_qty'     => $qty,
            'new_total_qty' => $prevQty + $qty,
            'new_weight'    => $prevWeight + $netWeight,
        ];
    }

    /**
     * Get all saved unique roll specifications for matching notices in Purchase Billing Create.
     */
    public static function getSavedSpecs(int $concernId): array {
        self::initTable();
        return DB::fetchAll(
            "SELECT MIN(id) AS id, color, design_name, spec_qty, spec_weight,
                    SUM(qty) AS qty, SUM(net_weight) AS net_weight,
                    SUBSTRING_INDEX(GROUP_CONCAT(unit ORDER BY id DESC), ',', 1) AS unit,
                    MAX(last_unit_price) AS last_unit_price,
                    MAX(hsn_code) AS hsn_code,
                    SUM(bills_count) AS bills_count,
                    SUBSTRING_INDEX(GROUP_CONCAT(last_bill_no ORDER BY id DESC), ',', 1) AS last_bill_no,
                    SUBSTRING_INDEX(GROUP_CONCAT(last_supplier_name ORDER BY id DESC), ',', 1) AS last_supplier_name
             FROM fabric_roll_specs
             WHERE concern_id = ? 
             GROUP BY color, design_name, spec_qty, spec_weight
             ORDER BY design_name ASC, color ASC, spec_qty ASC, spec_weight ASC",
            [$concernId]
        );
    }

    /**
     * Save an edit to a consolidated row without changing its purchase-bill source items.
     */
    public static function saveConsolidatedOverride(
        int $concernId,
        string $sourceColor,
        string $sourceDesignName,
        array $values,
        ?float $sourceSpecQty = null,
        ?float $sourceSpecWeight = null,
        ?string $sourcePurchaseDate = null
    ): ?array {
        self::initTable();
        $sourcePurchaseDateKey = trim((string)$sourcePurchaseDate) ?: self::NO_PURCHASE_DATE;

        if ($sourceSpecQty !== null && $sourceSpecWeight !== null) {
            $source = DB::fetch(
                "SELECT * FROM fabric_roll_specs
                 WHERE concern_id = ? AND color = ? AND design_name = ? AND purchase_date = ? AND spec_qty = ? AND spec_weight = ?",
                [$concernId, $sourceColor, $sourceDesignName, $sourcePurchaseDateKey, round($sourceSpecQty, 2), round($sourceSpecWeight, 2)]
            );
        } else {
            $source = DB::fetch(
                "SELECT * FROM fabric_roll_specs WHERE concern_id = ? AND color = ? AND design_name = ? AND purchase_date = ? ORDER BY id DESC LIMIT 1",
                [$concernId, $sourceColor, $sourceDesignName, $sourcePurchaseDateKey]
            );
        }
        if (!$source) {
            return null;
        }

        $sQty = round((float)$source['spec_qty'], 2);
        $sWeight = round((float)$source['spec_weight'], 2);

        $collisionCount = (int)DB::fetchValue(
            "SELECT COUNT(*)
             FROM fabric_roll_specs frs
             LEFT JOIN fabric_roll_spec_overrides fro
               ON fro.concern_id = frs.concern_id
              AND fro.source_color = frs.color
              AND fro.source_design_name = frs.design_name
              AND fro.source_purchase_date = frs.purchase_date
              AND fro.source_spec_qty = frs.spec_qty
              AND fro.source_spec_weight = frs.spec_weight
             WHERE frs.concern_id = ?
               AND COALESCE(fro.color, frs.color) = ?
               AND COALESCE(fro.design_name, frs.design_name) = ?
               AND frs.purchase_date = ?
               AND frs.spec_qty = ?
               AND frs.spec_weight = ?
               AND NOT (frs.color = ? AND frs.design_name = ? AND frs.purchase_date = ? AND frs.spec_qty = ? AND frs.spec_weight = ?)",
            [
                $concernId,
                $values['color'],
                $values['design_name'],
                $sourcePurchaseDateKey,
                $sQty,
                $sWeight,
                $sourceColor,
                $sourceDesignName,
                $sourcePurchaseDateKey,
                $sQty,
                $sWeight,
            ]
        );
        if ($collisionCount > 0) {
            return null;
        }

        $existing = DB::fetch(
            "SELECT * FROM fabric_roll_spec_overrides
             WHERE concern_id = ? AND source_color = ? AND source_design_name = ? AND source_purchase_date = ? AND source_spec_qty = ? AND source_spec_weight = ?",
            [$concernId, $sourceColor, $sourceDesignName, $sourcePurchaseDateKey, $sQty, $sWeight]
        );
        $before = $existing ?: [
            'color' => $source['color'],
            'design_name' => $source['design_name'],
            'purchase_date' => $source['purchase_date'],
            'hsn_code' => $source['hsn_code'] ?? '',
            'qty' => $source['qty'],
            'net_weight' => $source['net_weight'],
            'unit' => $source['unit'],
            'last_unit_price' => $source['last_unit_price'],
            'total_value' => $source['total_value'],
            'edit_reason' => '',
        ];

        DB::query(
            "INSERT INTO fabric_roll_spec_overrides
             (concern_id, source_color, source_design_name, source_purchase_date, source_spec_qty, source_spec_weight, color, design_name, hsn_code, qty, qty_adjustment, net_weight, unit, last_unit_price, total_value, edit_reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                color = VALUES(color),
                design_name = VALUES(design_name),
                hsn_code = VALUES(hsn_code),
                qty = VALUES(qty),
                qty_adjustment = VALUES(qty_adjustment),
                net_weight = VALUES(net_weight),
                unit = VALUES(unit),
                last_unit_price = VALUES(last_unit_price),
                total_value = VALUES(total_value),
                edit_reason = VALUES(edit_reason),
                updated_at = NOW()",
            [
                $concernId,
                $sourceColor,
                $sourceDesignName,
                $sourcePurchaseDateKey,
                $sQty,
                $sWeight,
                $values['color'],
                $values['design_name'],
                $values['hsn_code'],
                $values['qty'],
                (float)$values['qty'] - (float)$source['qty'],
                $values['net_weight'],
                $values['unit'],
                $values['last_unit_price'],
                $values['total_value'],
                (string)($values['edit_reason'] ?? ''),
            ]
        );

        $saved = DB::fetch(
            "SELECT * FROM fabric_roll_spec_overrides
             WHERE concern_id = ? AND source_color = ? AND source_design_name = ? AND source_purchase_date = ? AND source_spec_qty = ? AND source_spec_weight = ?",
            [$concernId, $sourceColor, $sourceDesignName, $sourcePurchaseDateKey, $sQty, $sWeight]
        );
        if (!$saved) {
            return null;
        }

        return [
            'id' => (int)$saved['id'],
            'before' => $before,
            'after' => $values + ['source_purchase_date' => $sourcePurchaseDateKey],
        ];
    }

    /**
     * Create or update a roll design specification on the fly.
     */
    public static function createOrUpdateSpec(
        int $concernId,
        string $color,
        string $designName,
        float $unitPrice = 0.0,
        string $hsnCode = '',
        float $initialQty = 0.0,
        float $netWeight = 0.0,
        string $supplierName = '',
        ?string $purchaseDate = null
    ): array {
        self::initTable();

        $c = strtoupper(trim($color));
        $d = strtoupper(trim($designName));
        if (empty($c) || empty($d)) {
            return ['success' => false, 'message' => 'Both Color / Shade and Design Name / Pattern are required.'];
        }

        $specQty = round($initialQty, 2);
        $specWeight = round($netWeight, 2);
        $purchaseDateKey = trim((string)$purchaseDate) ?: self::NO_PURCHASE_DATE;

        $existing = DB::fetch(
            "SELECT * FROM fabric_roll_specs WHERE concern_id = ? AND color = ? AND design_name = ? AND purchase_date = ? AND spec_qty = ? AND spec_weight = ?",
            [$concernId, $c, $d, $purchaseDateKey, $specQty, $specWeight]
        );

        if ($existing) {
            $updates = ["updated_at = NOW()"];
            $params = [];
            if ($unitPrice > 0) {
                $updates[] = "last_unit_price = ?";
                $params[] = $unitPrice;
            }
            if (!empty($hsnCode)) {
                $updates[] = "hsn_code = ?";
                $params[] = $hsnCode;
            }
            if ($initialQty > 0) {
                $updates[] = "qty = qty + ?";
                $params[] = $initialQty;
            }
            if ($netWeight > 0) {
                $updates[] = "net_weight = net_weight + ?";
                $params[] = $netWeight;
            }
            if (!empty($supplierName)) {
                $updates[] = "last_supplier_name = ?";
                $params[] = $supplierName;
            }
            $params[] = $existing['id'];
            DB::query("UPDATE fabric_roll_specs SET " . implode(', ', $updates) . " WHERE id = ?", $params);
            $record = DB::fetch("SELECT * FROM fabric_roll_specs WHERE id = ?", [$existing['id']]);
            return ['success' => true, 'action' => 'updated', 'spec' => $record];
        } else {
            DB::query(
                "INSERT INTO fabric_roll_specs 
                 (concern_id, color, design_name, purchase_date, spec_qty, spec_weight, qty, net_weight, unit, last_unit_price, total_value, bills_count, last_supplier_name, hsn_code, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Rolls', ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    $concernId,
                    $c,
                    $d,
                    $purchaseDateKey,
                    $specQty,
                    $specWeight,
                    $initialQty,
                    $netWeight,
                    $unitPrice,
                    ($initialQty * $unitPrice),
                    $initialQty > 0 ? 1 : 0,
                    $supplierName ?: null,
                    $hsnCode ?: null,
                ]
            );
            $newId = (int)DB::lastInsertId();
            $record = DB::fetch("SELECT * FROM fabric_roll_specs WHERE id = ?", [$newId]);
            return ['success' => true, 'action' => 'created', 'spec' => $record];
        }
    }

    /**
     * Get list of unique colors for autocomplete
     */
    public static function getSavedColors(int $concernId): array {
        self::initTable();
        return DB::fetchAll(
            "SELECT DISTINCT color FROM (
                SELECT color FROM fabric_roll_specs WHERE concern_id = ?
                UNION
                SELECT UPPER(TRIM(color)) as color FROM purchase_bill_items WHERE concern_id = ? AND color IS NOT NULL AND TRIM(color) != ''
            ) t ORDER BY color ASC",
            [$concernId, $concernId]
        );
    }

    /**
     * Get list of unique designs / patterns for autocomplete
     */
    public static function getSavedDesigns(int $concernId): array {
        self::initTable();
        return DB::fetchAll(
            "SELECT DISTINCT design_name FROM (
                SELECT design_name FROM fabric_roll_specs WHERE concern_id = ?
                UNION
                SELECT UPPER(TRIM(pattern)) as design_name FROM purchase_bill_items WHERE concern_id = ? AND pattern IS NOT NULL AND TRIM(pattern) != ''
            ) t ORDER BY design_name ASC",
            [$concernId, $concernId]
        );
    }

    /**
     * Fetch consolidated roll stock records for Purchase Stocks module
     */
    public static function getConsolidatedStock(?int $concernId = null, string $search = '', int $supplierId = 0): array {
        self::initTable();
        PurchaseBillSourceService::ensureBrandSchema();
        $hasStockOverrides = \App\Core\SchemaGuard::isReady('roll_registry_has_overrides');
        if (!$hasStockOverrides) {
            $hasStockOverrides = (int)DB::fetchValue(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'purchase_stock_item_overrides'"
            ) > 0;
            if ($hasStockOverrides) {
                \App\Core\SchemaGuard::markReady('roll_registry_has_overrides');
            }
        }
        if ($hasStockOverrides) {
            PurchaseStockItemOverrideService::initTable();
        }
        $latestItemOverrideJoin = $hasStockOverrides
            ? "LEFT JOIN purchase_stock_item_overrides latest_item_override
                 ON latest_item_override.purchase_bill_item_id = latest_item.id
                AND latest_item_override.concern_id = latest_item.concern_id
                AND latest_item_override.section_type = 'rolls'"
            : '';
        $candidateOverrideJoin = $hasStockOverrides
            ? "LEFT JOIN purchase_stock_item_overrides candidate_override
                 ON candidate_override.purchase_bill_item_id = pbi.id
                AND candidate_override.concern_id = pbi.concern_id
                AND candidate_override.section_type = 'rolls'"
            : '';
        $candidateColor = $hasStockOverrides
            ? "COALESCE(NULLIF(candidate_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD')"
            : "COALESCE(NULLIF(pbi.color, ''), 'STANDARD')";
        $candidateDesign = $hasStockOverrides
            ? "COALESCE(NULLIF(candidate_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name)"
            : "COALESCE(NULLIF(pbi.pattern, ''), pbi.item_name)";
        $candidateQty = $hasStockOverrides
            ? 'COALESCE(NULLIF(pbi.rq_qty, 0), candidate_override.qty, pbi.qty, 0)'
            : 'COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0)';
        $candidateWeight = $hasStockOverrides
            ? 'COALESCE(candidate_override.net_weight, pbi.net_weight, pbi.gross_weight, 0)'
            : 'COALESCE(pbi.net_weight, pbi.gross_weight, 0)';
        $latestItemName = $hasStockOverrides
            ? "COALESCE(NULLIF(latest_item_override.item_name, ''), latest_item.item_name)"
            : 'latest_item.item_name';
        $latestItemColor = $hasStockOverrides
            ? "COALESCE(NULLIF(latest_item_override.color, ''), latest_item.color)"
            : 'latest_item.color';
        $latestItemPattern = $hasStockOverrides
            ? "COALESCE(NULLIF(latest_item_override.pattern, ''), latest_item.pattern)"
            : 'latest_item.pattern';
        $latestItemUnitPrice = $hasStockOverrides
            ? 'COALESCE(latest_item_override.unit_price, latest_item.unit_price)'
            : 'latest_item.unit_price';
        $latestItemHsn = $hasStockOverrides
            ? "COALESCE(NULLIF(TRIM(latest_item_override.hsn_code), ''), NULLIF(TRIM(latest_item.hsn_code), ''), '')"
            : "COALESCE(NULLIF(TRIM(latest_item.hsn_code), ''), '')";

        $where = [];
        $params = [];
        if ($concernId) {
            $where[] = "frs.concern_id = ?";
            $params[] = $concernId;
        }

        if (!empty($search)) {
            $like = "%{$search}%";
            $where[] = "(COALESCE(fro.color, frs.color) LIKE ? OR COALESCE(fro.design_name, frs.design_name) LIKE ? OR frs.last_bill_no LIKE ? OR frs.last_supplier_name LIKE ? OR COALESCE(fro.hsn_code, frs.hsn_code) LIKE ?)";
            $params = array_merge($params, [$like, $like, $like, $like, $like]);
        }

        if ($supplierId > 0) {
            $where[] = "EXISTS (
                SELECT 1
                FROM purchase_bill_items pbi
                JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                {$candidateOverrideJoin}
                WHERE pbi.concern_id = frs.concern_id
                  AND pbi.section_type = 'rolls'
                  AND pbi.inward_status = 'completed'
                  AND pb.supplier_id = ?
                  AND UPPER(TRIM({$candidateColor})) = frs.color
                  AND UPPER(TRIM({$candidateDesign})) = frs.design_name
                  AND COALESCE(pbi.purchase_date, '" . self::NO_PURCHASE_DATE . "') = frs.purchase_date
                  AND ROUND({$candidateQty}, 2) = frs.spec_qty
                  AND ROUND({$candidateWeight}, 2) = frs.spec_weight
            )";
            $params[] = $supplierId;
        }

        $whereClause = !empty($where) ? ("WHERE " . implode(' AND ', $where)) : "";

        $rows = DB::fetchAll(
            "SELECT frs.*, c.name AS concern_name, c.code AS concern_code,
                    fro.id AS override_id,
                    fro.color AS override_color,
                    fro.design_name AS override_design_name,
                    fro.hsn_code AS override_hsn_code,
                    fro.qty AS override_qty,
                    fro.qty_adjustment AS override_qty_adjustment,
                    fro.net_weight AS override_net_weight,
                    fro.unit AS override_unit,
                    fro.last_unit_price AS override_last_unit_price,
                    fro.total_value AS override_total_value,
                    fro.edit_reason AS override_edit_reason,
                    latest_item.id AS last_item_id,
                    {$latestItemName} AS last_item_name,
                    latest_item.brand_name AS last_item_brand_name,
                    latest_item.item_code AS last_item_code,
                    {$latestItemColor} AS last_item_color,
                    {$latestItemPattern} AS last_item_pattern,
                    latest_item.specification AS last_item_specification,
                    {$latestItemUnitPrice} AS last_item_unit_price,
                    {$latestItemHsn} AS latest_item_hsn_code,
                    latest_item.mrp AS last_item_mrp,
                    latest_item.purchase_bill_id AS last_item_bill_id,
                    COALESCE(latest_item.purchase_date, latest_bill.bill_date, DATE(latest_bill.created_at)) AS last_item_label_date
             FROM fabric_roll_specs frs
             LEFT JOIN concerns c ON frs.concern_id = c.id
             LEFT JOIN fabric_roll_spec_overrides fro
               ON fro.concern_id = frs.concern_id
              AND fro.source_color = frs.color
              AND fro.source_design_name = frs.design_name
              AND fro.source_purchase_date = frs.purchase_date
              AND fro.source_spec_qty = frs.spec_qty
              AND fro.source_spec_weight = frs.spec_weight
             LEFT JOIN purchase_bill_items latest_item ON latest_item.id = (
                 SELECT pbi.id
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 {$candidateOverrideJoin}
                 WHERE pbi.concern_id = frs.concern_id
                   AND pbi.section_type = 'rolls'
                   AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
                   " . ($hasStockOverrides ? "AND COALESCE(candidate_override.is_deleted, 0) = 0" : "") . "
                   AND UPPER(TRIM({$candidateColor})) = frs.color
                   AND UPPER(TRIM({$candidateDesign})) = frs.design_name
                   AND COALESCE(pbi.purchase_date, '" . self::NO_PURCHASE_DATE . "') = frs.purchase_date
                   AND ROUND({$candidateQty}, 2) = frs.spec_qty
                   AND ROUND({$candidateWeight}, 2) = frs.spec_weight
                 ORDER BY pbi.id DESC
                 LIMIT 1
             )
             {$latestItemOverrideJoin}
             LEFT JOIN purchase_bills latest_bill ON latest_bill.id = latest_item.purchase_bill_id
             {$whereClause}
             ORDER BY COALESCE(fro.qty_adjustment + frs.qty, fro.qty, frs.qty) DESC,
                      COALESCE(fro.design_name, frs.design_name) ASC,
                      COALESCE(fro.color, frs.color) ASC,
                      frs.purchase_date ASC,
                      frs.spec_qty ASC,
                      frs.spec_weight ASC",
            $params
        );

        foreach ($rows as &$row) {
            $row['source_color'] = $row['color'];
            $row['source_design_name'] = $row['design_name'];
            $row['source_purchase_date'] = $row['purchase_date'] ?: self::NO_PURCHASE_DATE;
            $row['purchase_date'] = $row['source_purchase_date'] === self::NO_PURCHASE_DATE ? '' : $row['source_purchase_date'];
            $row['source_spec_qty'] = (float)$row['spec_qty'];
            $row['source_spec_weight'] = (float)$row['spec_weight'];
            if ($row['override_id'] !== null) {
                $row['color'] = $row['override_color'];
                $row['design_name'] = $row['override_design_name'];
                $row['hsn_code'] = trim((string)($row['override_hsn_code'] ?? '')) !== ''
                    ? $row['override_hsn_code']
                    : (trim((string)($row['hsn_code'] ?? '')) !== '' ? $row['hsn_code'] : ($row['latest_item_hsn_code'] ?? ''));
                $row['qty'] = $row['override_qty_adjustment'] !== null
                    ? max(0.0, (float)$row['qty'] + (float)$row['override_qty_adjustment'])
                    : $row['override_qty'];
                $row['net_weight'] = $row['override_net_weight'];
                $row['unit'] = $row['override_unit'];
                $row['last_unit_price'] = $row['override_last_unit_price'];
                $row['total_value'] = $row['override_total_value'];
                $row['edit_reason'] = (string)($row['override_edit_reason'] ?? '');
            } elseif (trim((string)($row['hsn_code'] ?? '')) === '' && trim((string)($row['latest_item_hsn_code'] ?? '')) !== '') {
                $row['hsn_code'] = $row['latest_item_hsn_code'];
            }
        }
        unset($row);

        return $rows;
    }
}
