<?php
namespace App\Services;

use App\Core\DB;

class PurchaseStockItemOverrideService {
    private static bool $tableChecked = false;

    public static function initTable(): void {
        if (self::$tableChecked || \App\Core\SchemaGuard::isReady('purchase_stock_override') || DB::pdo()->inTransaction()) {
            self::$tableChecked = true;
            return;
        }

        self::$tableChecked = true;
        DB::query("CREATE TABLE IF NOT EXISTS `purchase_stock_item_overrides` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `purchase_bill_item_id` INT NOT NULL,
            `section_type` VARCHAR(30) NOT NULL,
            `item_name` VARCHAR(255) NOT NULL DEFAULT '',
            `pattern` VARCHAR(255) NOT NULL DEFAULT '',
            `item_code` VARCHAR(100) NOT NULL DEFAULT '',
            `specification` VARCHAR(255) NOT NULL DEFAULT '',
            `color` VARCHAR(100) NOT NULL DEFAULT '',
            `hsn_code` VARCHAR(50) NULL DEFAULT NULL,
            `gst_rate` DECIMAL(5,2) NULL DEFAULT NULL,
            `selling_price` DECIMAL(12,2) NULL DEFAULT NULL,
            `unit` VARCHAR(50) NOT NULL DEFAULT '',
            `qty` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `net_weight` DECIMAL(12,2) NULL DEFAULT NULL,
            `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `mrp` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `label_job_baseline_id` INT NOT NULL DEFAULT 0,
            `edit_reason` VARCHAR(1000) NOT NULL DEFAULT '',
            `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
            `updated_by` INT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_psio_item` (`concern_id`, `purchase_bill_item_id`),
            INDEX `idx_psio_section` (`concern_id`, `section_type`),
            CONSTRAINT `fk_psio_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_psio_item` FOREIGN KEY (`purchase_bill_item_id`) REFERENCES `purchase_bill_items`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $columns = array_column(DB::fetchAll('SHOW COLUMNS FROM `purchase_stock_item_overrides`'), 'Field');
        foreach ([
            'pattern' => "VARCHAR(255) NOT NULL DEFAULT '' AFTER `item_name`",
            'hsn_code' => 'VARCHAR(50) NULL DEFAULT NULL AFTER `color`',
            'gst_rate' => 'DECIMAL(5,2) NULL DEFAULT NULL AFTER `hsn_code`',
            'net_weight' => 'DECIMAL(12,2) NULL DEFAULT NULL AFTER `qty`',
            'selling_price' => 'DECIMAL(12,2) NULL DEFAULT NULL AFTER `gst_rate`',
            'edit_reason' => "VARCHAR(1000) NOT NULL DEFAULT '' AFTER `label_job_baseline_id`",
            'is_deleted' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `edit_reason`',
        ] as $column => $definition) {
            if (!in_array($column, $columns, true)) {
                DB::query("ALTER TABLE `purchase_stock_item_overrides` ADD COLUMN `{$column}` {$definition}");
            }
        }

        DB::query("CREATE TABLE IF NOT EXISTS `purchase_stock_edit_history` (
            `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `purchase_bill_item_id` INT NOT NULL,
            `section_type` VARCHAR(30) NOT NULL,
            `reason` VARCHAR(1000) NOT NULL,
            `before_data` LONGTEXT NULL,
            `after_data` LONGTEXT NULL,
            `user_id` INT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ps_edit_history_item` (`concern_id`, `purchase_bill_item_id`, `created_at`),
            CONSTRAINT `fk_ps_edit_history_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_ps_edit_history_item` FOREIGN KEY (`purchase_bill_item_id`) REFERENCES `purchase_bill_items`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        \App\Core\SchemaGuard::markReady('purchase_stock_override');
    }

    public static function applyToItems(array $items, bool $initializeTable = true): array {
        if (!$items) {
            return $items;
        }

        if ($initializeTable) {
            self::initTable();
        } elseif (!\App\Core\SchemaGuard::isReady('purchase_stock_override') && !(int)DB::fetchValue(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = 'purchase_stock_item_overrides'"
        )) {
            return $items;
        }
        $ids = array_values(array_unique(array_map(
            static fn(array $item): int => (int)$item['id'],
            $items
        )));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $overrides = DB::fetchAll(
            "SELECT * FROM purchase_stock_item_overrides WHERE purchase_bill_item_id IN ({$placeholders})",
            $ids
        );
        $byItemId = [];
        foreach ($overrides as $override) {
            $byItemId[(int)$override['purchase_bill_item_id']] = $override;
        }

        foreach ($items as &$item) {
            $override = $byItemId[(int)$item['id']] ?? null;
            if (!$override || $override['section_type'] !== $item['section_type']) {
                continue;
            }

            foreach (['item_name', 'item_code', 'specification', 'color', 'unit', 'qty', 'unit_price', 'mrp'] as $field) {
                $item[$field] = $override[$field];
            }
            foreach (['hsn_code', 'gst_rate', 'net_weight', 'selling_price'] as $field) {
                if (array_key_exists($field, $override) && $override[$field] !== null) {
                    $item[$field] = $override[$field];
                }
            }
            $item['edit_reason'] = (string)($override['edit_reason'] ?? '');
            if (array_key_exists('total_qty', $item)) {
                $item['total_qty'] = $override['qty'];
            }
            if ($item['section_type'] === 'rolls') {
                foreach (['pattern'] as $field) {
                    if (!array_key_exists($field, $override) || $override[$field] === null || $override[$field] === '') {
                        continue;
                    }
                    $item[$field] = $override[$field];
                }
            }
            $item['total_price'] = $override['total_value'];
            $item['is_deleted'] = (int)($override['is_deleted'] ?? 0);
            if (array_key_exists('label_job_baseline_id', $override)) {
                $item['label_job_baseline_id'] = (int)$override['label_job_baseline_id'];
            }
        }
        unset($item);

        return $items;
    }

    public static function markDeleted(array $item, float $retainedQty, ?float $retainedWeight, ?int $userId, string $reason = 'Deleted from Purchase Stock'): void {
        self::initTable();
        $concernId = (int)$item['concern_id'];
        $itemId = (int)$item['id'];
        $existingOverride = DB::fetch(
            "SELECT qty, net_weight, unit_price, total_value FROM purchase_stock_item_overrides WHERE concern_id = ? AND purchase_bill_item_id = ?",
            [$concernId, $itemId]
        );
        $beforeQty = $existingOverride ? (float)$existingOverride['qty'] : (float)($item['qty'] ?? 0);
        $beforeWeight = $existingOverride && $existingOverride['net_weight'] !== null
            ? (float)$existingOverride['net_weight']
            : (float)($item['net_weight'] ?? $item['gross_weight'] ?? 0);
        $beforeUnitPrice = $existingOverride ? (float)$existingOverride['unit_price'] : (float)($item['unit_price'] ?? 0);
        $beforeTotal = $existingOverride ? (float)$existingOverride['total_value'] : (float)($item['total_price'] ?? 0);

        $qty = max(0.0, round($retainedQty, 2));
        $netWeight = $retainedWeight !== null ? max(0.0, round($retainedWeight, 2)) : null;
        $unitPrice = round((float)($item['unit_price'] ?? 0), 2);
        $totalValue = round($qty * $unitPrice, 2);

        DB::query(
            "INSERT INTO purchase_stock_item_overrides
             (concern_id, purchase_bill_item_id, section_type, item_name, pattern, item_code, specification, color, hsn_code, gst_rate, selling_price, unit, qty, net_weight, unit_price, mrp, total_value, edit_reason, is_deleted, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
                section_type = VALUES(section_type),
                qty = VALUES(qty),
                net_weight = VALUES(net_weight),
                total_value = VALUES(total_value),
                edit_reason = VALUES(edit_reason),
                is_deleted = 1,
                updated_by = VALUES(updated_by)",
            [
                $concernId,
                $itemId,
                (string)$item['section_type'],
                (string)($item['item_name'] ?? ''),
                (string)($item['pattern'] ?? ''),
                (string)($item['item_code'] ?? ''),
                (string)($item['specification'] ?? ''),
                (string)($item['color'] ?? ''),
                (string)($item['hsn_code'] ?? ''),
                $item['gst_rate'] ?? null,
                $item['selling_price'] ?? null,
                (string)($item['unit'] ?? ''),
                $qty,
                $netWeight,
                $unitPrice,
                round((float)($item['mrp'] ?? 0), 2),
                $totalValue,
                $reason,
                $userId,
            ]
        );

        DB::query(
            "INSERT INTO purchase_stock_edit_history
             (concern_id, purchase_bill_item_id, section_type, reason, before_data, after_data, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $concernId,
                $itemId,
                (string)$item['section_type'],
                $reason,
                json_encode([
                    'qty' => $beforeQty,
                    'net_weight' => $beforeWeight,
                    'unit_price' => $beforeUnitPrice,
                    'total_value' => $beforeTotal,
                ]),
                json_encode([
                    'qty' => $qty,
                    'net_weight' => $netWeight ?? 0,
                    'unit_price' => $unitPrice,
                    'total_value' => $totalValue,
                ]),
                $userId,
            ]
        );
    }

    public static function saveInwardQuantity(array $item, float $quantity, ?int $userId): void {
        $concernId = (int)($item['concern_id'] ?? 0);
        $itemId = (int)($item['id'] ?? 0);
        $sectionType = (string)($item['section_type'] ?? '');
        $quantity = round($quantity, 2);
        if ($concernId <= 0 || $itemId <= 0 || $quantity <= 0) {
            throw new \InvalidArgumentException('A valid purchase line and positive inward quantity are required.');
        }

        self::initTable();
        $existing = DB::fetch(
            "SELECT * FROM purchase_stock_item_overrides
             WHERE concern_id = ? AND purchase_bill_item_id = ?",
            [$concernId, $itemId]
        );
        if ($existing) {
            if ($existing['section_type'] !== $sectionType) {
                throw new \RuntimeException('The stock override section does not match the purchase line.');
            }
            $unitPrice = (float)$existing['unit_price'];
            DB::query(
                "UPDATE purchase_stock_item_overrides
                 SET qty = ?, total_value = ?, updated_by = ?
                 WHERE concern_id = ? AND purchase_bill_item_id = ?",
                [$quantity, round($quantity * $unitPrice, 2), $userId, $concernId, $itemId]
            );
            return;
        }

        $unitPrice = (float)($item['unit_price'] ?? 0);
        DB::query(
            "INSERT INTO purchase_stock_item_overrides
                (concern_id, purchase_bill_item_id, section_type, item_name, item_code, specification, color, unit,
                 qty, unit_price, mrp, total_value, label_job_baseline_id, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)",
            [
                $concernId,
                $itemId,
                $sectionType,
                (string)($item['item_name'] ?? ''),
                (string)($item['item_code'] ?? ''),
                (string)($item['specification'] ?? ''),
                (string)($item['color'] ?? ''),
                (string)($item['unit'] ?? ''),
                $quantity,
                $unitPrice,
                (float)($item['mrp'] ?? 0),
                round($quantity * $unitPrice, 2),
                $userId,
            ]
        );
    }

    /**
     * Batch-load and persist inward quantities for multiple purchase bill items,
     * preserving exact per-item validation, override precedence, and audit timestamps.
     *
     * @param int $concernId
     * @param array<int, array{item: array, quantity: float}> $entries
     * @param int|null $userId
     * @return array<int, array> Override rows keyed by purchase_bill_item_id
     */
    public static function saveInwardQuantitiesBatch(int $concernId, array $entries, ?int $userId): array {
        if ($concernId <= 0 || empty($entries)) {
            return [];
        }
        self::initTable();

        $itemIds = [];
        foreach ($entries as $entry) {
            $item = $entry['item'] ?? [];
            $itemId = (int)($item['id'] ?? 0);
            $itemConcernId = (int)($item['concern_id'] ?? 0);
            $qty = round((float)($entry['quantity'] ?? 0), 2);
            if ($itemConcernId !== $concernId || $itemId <= 0 || $qty <= 0) {
                throw new \InvalidArgumentException('A valid purchase line and positive inward quantity are required.');
            }
            $itemIds[] = $itemId;
        }
        $itemIds = array_values(array_unique($itemIds));
        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        $existingRows = DB::fetchAll(
            "SELECT * FROM purchase_stock_item_overrides
             WHERE concern_id = ? AND purchase_bill_item_id IN ({$placeholders})",
            array_merge([$concernId], $itemIds)
        );
        $existingByItemId = [];
        foreach ($existingRows as $row) {
            $existingByItemId[(int)$row['purchase_bill_item_id']] = $row;
        }

        $pdo = DB::pdo();
        $updateStmt = $pdo->prepare(
            "UPDATE purchase_stock_item_overrides
             SET qty = ?, total_value = ?, updated_by = ?
             WHERE concern_id = ? AND purchase_bill_item_id = ?"
        );
        $toInsert = [];
        $resultByItemId = $existingByItemId;

        foreach ($entries as $entry) {
            $item = $entry['item'];
            $itemId = (int)$item['id'];
            $sectionType = (string)($item['section_type'] ?? '');
            $quantity = round((float)$entry['quantity'], 2);

            if (isset($existingByItemId[$itemId])) {
                $existing = $existingByItemId[$itemId];
                if ($existing['section_type'] !== $sectionType) {
                    throw new \RuntimeException('The stock override section does not match the purchase line.');
                }
                $unitPrice = (float)$existing['unit_price'];
                $totalValue = round($quantity * $unitPrice, 2);
                $updateStmt->execute([$quantity, $totalValue, $userId, $concernId, $itemId]);
                $resultByItemId[$itemId]['qty'] = $quantity;
                $resultByItemId[$itemId]['total_value'] = $totalValue;
            } else {
                $unitPrice = (float)($item['unit_price'] ?? 0);
                $totalValue = round($quantity * $unitPrice, 2);
                $rowParams = [
                    $concernId,
                    $itemId,
                    $sectionType,
                    (string)($item['item_name'] ?? ''),
                    (string)($item['item_code'] ?? ''),
                    (string)($item['specification'] ?? ''),
                    (string)($item['color'] ?? ''),
                    (string)($item['unit'] ?? ''),
                    $quantity,
                    $unitPrice,
                    (float)($item['mrp'] ?? 0),
                    $totalValue,
                    $userId,
                ];
                $toInsert[] = $rowParams;
                $resultByItemId[$itemId] = [
                    'concern_id' => $concernId,
                    'purchase_bill_item_id' => $itemId,
                    'section_type' => $sectionType,
                    'item_name' => $rowParams[3],
                    'item_code' => $rowParams[4],
                    'specification' => $rowParams[5],
                    'color' => $rowParams[6],
                    'unit' => $rowParams[7],
                    'qty' => $quantity,
                    'unit_price' => $unitPrice,
                    'mrp' => $rowParams[10],
                    'total_value' => $totalValue,
                    'label_job_baseline_id' => 0,
                ];
            }
        }

        foreach (array_chunk($toInsert, 100) as $chunk) {
            $rowPlaceholders = implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)'));
            $flatParams = [];
            foreach ($chunk as $rp) {
                array_push($flatParams, ...$rp);
            }
            DB::query(
                "INSERT INTO purchase_stock_item_overrides
                    (concern_id, purchase_bill_item_id, section_type, item_name, item_code, specification, color, unit,
                     qty, unit_price, mrp, total_value, label_job_baseline_id, updated_by)
                 VALUES {$rowPlaceholders}",
                $flatParams
            );
        }

        return $resultByItemId;
    }

    public static function saveItemOverride(
        int $concernId,
        int $itemId,
        string $sectionType,
        array $values,
        ?int $userId,
        string $editReason = ''
    ): ?array {
        self::initTable();
        $before = DB::fetch(
            "SELECT * FROM purchase_stock_item_overrides
             WHERE concern_id = ? AND purchase_bill_item_id = ?",
            [$concernId, $itemId]
        );
        $labelJobBaselineId = (int)DB::fetchValue(
            "SELECT COALESCE(MAX(id), 0)
             FROM label_jobs
             WHERE concern_id = ? AND ref_id = ? AND label_type = 'purchase_fg'",
            [$concernId, $itemId]
        );

        DB::query(
            "INSERT INTO purchase_stock_item_overrides
                (concern_id, purchase_bill_item_id, section_type, item_name, pattern, item_code, specification, color,
                 hsn_code, gst_rate, selling_price, unit, qty, net_weight, unit_price, mrp, total_value, label_job_baseline_id, edit_reason, updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                section_type = VALUES(section_type),
                item_name = VALUES(item_name),
                pattern = VALUES(pattern),
                item_code = VALUES(item_code),
                specification = VALUES(specification),
                color = VALUES(color),
                hsn_code = VALUES(hsn_code),
                gst_rate = VALUES(gst_rate),
                selling_price = VALUES(selling_price),
                unit = VALUES(unit),
                qty = VALUES(qty),
                net_weight = VALUES(net_weight),
                unit_price = VALUES(unit_price),
                mrp = VALUES(mrp),
                total_value = VALUES(total_value),
                label_job_baseline_id = VALUES(label_job_baseline_id),
                edit_reason = VALUES(edit_reason),
                updated_by = VALUES(updated_by)",
            [
                $concernId,
                $itemId,
                $sectionType,
                $values['item_name'],
                (string)($values['pattern'] ?? ''),
                $values['item_code'],
                $values['specification'],
                $values['color'],
                array_key_exists('hsn_code', $values) ? (string)$values['hsn_code'] : (string)($before['hsn_code'] ?? ''),
                array_key_exists('gst_rate', $values) ? (float)$values['gst_rate'] : null,
                array_key_exists('selling_price', $values) ? (float)$values['selling_price'] : null,
                $values['unit'],
                $values['qty'],
                array_key_exists('net_weight', $values) ? (float)$values['net_weight'] : null,
                $values['unit_price'],
                $values['mrp'],
                $values['total_value'],
                $labelJobBaselineId,
                $editReason,
                $userId
            ]
        );

        $after = DB::fetch(
            "SELECT * FROM purchase_stock_item_overrides
             WHERE concern_id = ? AND purchase_bill_item_id = ?",
            [$concernId, $itemId]
        );
        if (!$after) {
            return null;
        }

        return [
            'id' => (int)$after['id'],
            'before' => $before,
            'after' => $after,
        ];
    }

    public static function recordEditHistory(
        int $concernId,
        int $itemId,
        string $sectionType,
        string $reason,
        ?array $before,
        array $after,
        ?int $userId
    ): void {
        DB::query(
            "INSERT INTO purchase_stock_edit_history
                (concern_id, purchase_bill_item_id, section_type, reason, before_data, after_data, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $concernId,
                $itemId,
                $sectionType,
                $reason,
                $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
                json_encode($after, JSON_UNESCAPED_UNICODE),
                $userId,
            ]
        );
    }

    public static function getEditHistory(array $itemIds, int $concernId): array {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn(int $id): bool => $id > 0)));
        if (!$itemIds || $concernId <= 0) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        $rows = DB::fetchAll(
            "SELECT h.id, h.purchase_bill_item_id, h.reason, h.before_data, h.after_data,
                    h.created_at, COALESCE(u.name, 'System') AS user_name
             FROM purchase_stock_edit_history h
             LEFT JOIN users u ON u.id = h.user_id
             WHERE h.concern_id = ? AND h.purchase_bill_item_id IN ({$placeholders})
             ORDER BY h.created_at DESC, h.id DESC",
            array_merge([$concernId], $itemIds)
        );

        $byItemId = [];
        foreach ($rows as $row) {
            $itemId = (int)$row['purchase_bill_item_id'];
            $row['before_data'] = json_decode((string)($row['before_data'] ?? ''), true);
            $row['after_data'] = json_decode((string)($row['after_data'] ?? ''), true);
            $byItemId[$itemId][] = $row;
        }

        return $byItemId;
    }
}
