<?php

namespace App\Services;

use App\Core\DB;
use RuntimeException;

class PurchaseDamageService
{
    private static bool $tableChecked = false;

    public static function initTable(): void
    {
        if (self::$tableChecked || \App\Core\SchemaGuard::isReady('purchase_damage') || DB::pdo()->inTransaction()) {
            self::$tableChecked = true;
            return;
        }

        self::$tableChecked = true;
        DB::query("CREATE TABLE IF NOT EXISTS `purchase_damage_quarantine` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `damage_no` VARCHAR(50) NOT NULL,
            `item_type` VARCHAR(30) NOT NULL,
            `purchase_bill_item_id` INT NULL,
            `variant_id` INT NULL,
            `supplier_name` VARCHAR(150) NULL,
            `item_name` VARCHAR(255) NOT NULL,
            `item_code` VARCHAR(100) NULL,
            `tag_code` VARCHAR(30) NOT NULL,
            `roll_source_color` VARCHAR(100) NULL,
            `roll_source_design_name` VARCHAR(150) NULL,
            `qty` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
            `damaged_weight` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `estimated_loss` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `location` VARCHAR(100) NOT NULL DEFAULT 'Main Store',
            `reason` VARCHAR(255) NOT NULL,
            `notes` TEXT NULL,
            `photo_url` VARCHAR(1000) NULL,
            `status` VARCHAR(30) NOT NULL DEFAULT 'Quarantined',
            `created_by` INT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_pdq_concern_date` (`concern_id`, `created_at`),
            INDEX `idx_pdq_purchase_item` (`purchase_bill_item_id`),
            INDEX `idx_pdq_variant` (`variant_id`),
            CONSTRAINT `fk_pdq_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $columns = DB::fetchAll('SHOW COLUMNS FROM purchase_damage_quarantine');
        $existingColumns = array_column($columns, 'Field');
        if (!in_array('roll_source_color', $existingColumns, true)) {
            DB::query('ALTER TABLE purchase_damage_quarantine ADD COLUMN roll_source_color VARCHAR(100) NULL AFTER tag_code');
        }
        if (!in_array('roll_source_design_name', $existingColumns, true)) {
            DB::query('ALTER TABLE purchase_damage_quarantine ADD COLUMN roll_source_design_name VARCHAR(150) NULL AFTER roll_source_color');
        }
        if (!in_array('photo_url', $existingColumns, true)) {
            DB::query('ALTER TABLE purchase_damage_quarantine ADD COLUMN photo_url VARCHAR(1000) NULL AFTER notes');
        }
        DB::query('CREATE TABLE IF NOT EXISTS `purchase_damage_exchanges` (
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
            INDEX `idx_pde_replacement_item` (`concern_id`, `replacement_purchase_bill_item_id`),
            CONSTRAINT `fk_pde_damage` FOREIGN KEY (`damage_id`) REFERENCES `purchase_damage_quarantine`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_pde_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $exchangeCols = array_column(DB::fetchAll('SHOW COLUMNS FROM purchase_damage_exchanges'), 'Field');
        if (!in_array('replacement_bill_id', $exchangeCols, true)) {
            DB::query('ALTER TABLE purchase_damage_exchanges ADD COLUMN replacement_bill_id INT NULL DEFAULT NULL AFTER concern_id');
        }
        if (!in_array('exchange_notes', $exchangeCols, true)) {
            DB::query('ALTER TABLE purchase_damage_exchanges ADD COLUMN exchange_notes TEXT NULL AFTER roll_source_spec_weight');
        }

        DB::query('CREATE TABLE IF NOT EXISTS `purchase_damage_quarantine_photos` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `damage_id` INT NOT NULL,
            `unit_number` INT NOT NULL,
            `photo_url` VARCHAR(1000) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_pdqp_damage_unit` (`damage_id`, `unit_number`),
            CONSTRAINT `fk_pdqp_damage` FOREIGN KEY (`damage_id`) REFERENCES `purchase_damage_quarantine`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        DB::query('CREATE TABLE IF NOT EXISTS `purchase_damage_reasons` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `concern_id` INT NOT NULL,
            `reason` VARCHAR(255) NOT NULL,
            `created_by` INT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_pdr_concern_reason` (`concern_id`, `reason`),
            CONSTRAINT `fk_pdr_concern` FOREIGN KEY (`concern_id`) REFERENCES `concerns`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        self::backfillRollDamageItemIds();
        \App\Core\SchemaGuard::markReady('purchase_damage');
    }

    public static function backfillRollDamageItemIds(?int $concernId = null): void
    {
        try {
            $where = "item_type = 'rolls' AND (purchase_bill_item_id IS NULL OR purchase_bill_item_id = 0)";
            $params = [];
            if ($concernId) {
                $where .= ' AND concern_id = ?';
                $params[] = $concernId;
            }
            $unlinked = DB::fetchAll("SELECT id, concern_id, tag_code, roll_source_color, roll_source_design_name, item_name, item_code FROM purchase_damage_quarantine WHERE {$where}", $params);
            if (empty($unlinked)) {
                return;
            }

            foreach ($unlinked as $u) {
                $uCid = (int) $u['concern_id'];
                $uTag = strtoupper(trim((string) $u['tag_code']));
                $uColor = strtoupper(trim((string) $u['roll_source_color']));
                $uDesign = strtoupper(trim((string) $u['roll_source_design_name']));
                $uItemName = strtoupper(trim((string) $u['item_name']));

                $pbiList = DB::fetchAll(
                    "SELECT id, item_code, item_name, color, pattern, specification 
                     FROM purchase_bill_items 
                     WHERE concern_id = ? AND section_type = 'rolls' 
                     ORDER BY id DESC",
                    [$uCid]
                );

                $matchedPbiId = null;
                // First pass: Match by tag_code or item_code
                foreach ($pbiList as $pbi) {
                    $candTag = strtoupper(trim(QrService::generateTagCode(
                        $pbi['item_name'] ?: 'Fabric',
                        $pbi['color'] ?? '',
                        $pbi['pattern'] ?: ($pbi['specification'] ?? ''),
                        (string) $pbi['id']
                    )));
                    $pbiCode = strtoupper(trim((string) $pbi['item_code']));
                    if (($uTag !== '' && ($candTag === $uTag || $pbiCode === $uTag)) ||
                            ($u['item_code'] && $pbiCode === strtoupper(trim((string) $u['item_code'])))) {
                        $matchedPbiId = (int) $pbi['id'];
                        break;
                    }
                }

                // Second pass: Match by Color & Design/Pattern or Item Name
                if (!$matchedPbiId) {
                    foreach ($pbiList as $pbi) {
                        $pbiColor = strtoupper(trim((string) $pbi['color']));
                        $pbiDesign = strtoupper(trim((string) ($pbi['pattern'] ?: $pbi['item_name'])));
                        $pbiName = strtoupper(trim((string) $pbi['item_name']));

                        if ($uColor !== '' && $pbiColor === $uColor) {
                            if (($uDesign !== '' && $pbiDesign === $uDesign) || ($uItemName !== '' && $pbiName === $uItemName)) {
                                $matchedPbiId = (int) $pbi['id'];
                                break;
                            }
                        }
                    }
                }

                if ($matchedPbiId) {
                    DB::query(
                        'UPDATE purchase_damage_quarantine SET purchase_bill_item_id = ? WHERE id = ?',
                        [$matchedPbiId, (int) $u['id']]
                    );
                }
            }
        } catch (\Throwable $e) {
            // Silently ignore backfill errors
        }
    }

    public static function getDamageReasons(int $concernId): array
    {
        self::initTable();
        if (!$concernId) {
            return [];
        }

        return DB::fetchAll(
            'SELECT reason FROM purchase_damage_reasons WHERE concern_id = ? ORDER BY reason ASC',
            [$concernId]
        );
    }

    public static function getExchangeProductOptions(int $concernId): array
    {
        self::initTable();
        if ($concernId <= 0) {
            return ['rolls' => [], 'garment_other' => []];
        }

        PurchaseStockItemOverrideService::initTable();
        RollRegistryService::ensureSpecsPopulated($concernId);

        $rollOptions = [];
        foreach (RollRegistryService::getConsolidatedStock($concernId) as $row) {
            $itemId = (int) ($row['last_item_id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }
            $details = array_filter([
                trim((string) ($row['color'] ?? '')),
                trim((string) ($row['design_name'] ?? '')),
                trim((string) ($row['last_bill_no'] ?? '')),
            ], static fn(string $value): bool => $value !== '');
            $rollOptions[] = [
                'id' => $itemId,
                'name' => trim((string) ($row['last_item_name'] ?? '')) ?: 'Fabric Roll',
                'code' => trim((string) ($row['last_item_code'] ?? '')),
                'details' => implode(' | ', $details),
            ];
        }

        $garmentItems = PurchaseStockItemOverrideService::applyToItems(DB::fetchAll(
            "SELECT pbi.*, pb.bill_no
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             WHERE pbi.concern_id = ?
               AND pbi.section_type = 'garment_other'
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
             ORDER BY pbi.id DESC",
            [$concernId]
        ));
        $garmentOptions = [];
        foreach ($garmentItems as $item) {
            $details = array_filter([
                trim((string) ($item['color'] ?? '')),
                trim((string) ($item['specification'] ?? '')),
                trim((string) ($item['bill_no'] ?? '')),
            ], static fn(string $value): bool => $value !== '');
            $garmentOptions[] = [
                'id' => (int) $item['id'],
                'name' => trim((string) ($item['item_name'] ?? '')) ?: 'Other Garment',
                'code' => trim((string) ($item['item_code'] ?? '')),
                'details' => implode(' | ', $details),
            ];
        }

        return [
            'rolls' => $rollOptions,
            'garment_other' => $garmentOptions,
        ];
    }

    public static function addDamageReason(int $concernId, string $reason, ?int $userId): string
    {
        self::initTable();
        $reason = trim($reason);
        if (!$concernId || $reason === '' || strlen($reason) > 255) {
            throw new RuntimeException('Enter a damage reason with a maximum of 255 characters.');
        }

        DB::query(
            'INSERT INTO purchase_damage_reasons (concern_id, reason, created_by)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)',
            [$concernId, $reason, $userId]
        );
        $reasonId = (int) DB::lastInsertId();
        $saved = DB::fetch(
            'SELECT reason FROM purchase_damage_reasons WHERE id = ? AND concern_id = ?',
            [$reasonId, $concernId]
        );
        if (!$saved) {
            throw new RuntimeException('Could not save the damage reason.');
        }

        return $saved['reason'];
    }

    public static function resolveTag(
        int $concernId,
        string $tagCode,
        bool $syncRolls = false,
        bool $includeInternal = false
    ): array {
        self::initTable();
        PurchaseStockItemOverrideService::initTable();

        $tagCode = strtoupper(trim($tagCode));
        if (!$concernId || $tagCode === '' || strlen($tagCode) > 30) {
            throw new RuntimeException('Scan a valid purchase label first.');
        }

        if ($syncRolls) {
            RollRegistryService::syncSpecs($concernId);
        } else {
            RollRegistryService::ensureSpecsPopulated($concernId);
        }

        $rollRows = [];
        foreach (RollRegistryService::getConsolidatedStock($concernId) as $row) {
            $rollRows[self::rollSourceKey(
                (string)$row['source_color'],
                (string)$row['source_design_name'],
                (float)$row['source_spec_qty'],
                (float)$row['source_spec_weight'],
                (string)$row['source_purchase_date']
            )] = $row;
        }

        $purchaseItems = PurchaseStockItemOverrideService::applyToItems(DB::fetchAll(
            "SELECT pbi.*, pb.bill_no, s.name AS supplier_name,
                    v.name AS variant_name, v.product_code AS variant_product_code,
                    COALESCE(stk.qty, 0) AS live_qty,
                    COALESCE(purchases.total_qty, 0) AS purchased_qty,
                    COALESCE(purchases.total_weight, 0) AS purchased_weight,
                    COALESCE(purchases.total_value, 0) AS purchased_value,
                    COALESCE(quarantined.damaged_qty, 0) AS quarantined_qty,
                    COALESCE(quarantined.damaged_weight, 0) AS quarantined_weight,
                    COALESCE(quarantined.estimated_loss, 0) AS quarantined_loss
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             LEFT JOIN suppliers s ON s.id = pb.supplier_id
             LEFT JOIN variants v ON v.id = pbi.variant_id AND v.concern_id = pbi.concern_id
             LEFT JOIN (
                 SELECT concern_id, variant_id, SUM(qty) AS qty
                 FROM stocks
                 WHERE location = 'Main Store'
                 GROUP BY concern_id, variant_id
             ) stk ON stk.concern_id = pbi.concern_id AND stk.variant_id = pbi.variant_id
             LEFT JOIN (
                 SELECT pbi2.concern_id, pbi2.variant_id,
                        SUM(COALESCE(stock_override.qty, pbi2.qty)) AS total_qty,
                        SUM(COALESCE(pbi2.net_weight, 0)) AS total_weight,
                        SUM(COALESCE(stock_override.total_value, pbi2.total_price, 0)) AS total_value
                 FROM purchase_bill_items pbi2
                 JOIN purchase_bills pb2 ON pb2.id = pbi2.purchase_bill_id
                 LEFT JOIN purchase_stock_item_overrides stock_override
                   ON stock_override.concern_id = pbi2.concern_id
                  AND stock_override.purchase_bill_item_id = pbi2.id
                  AND stock_override.section_type = pbi2.section_type
                 WHERE pbi2.section_type = 'finished_goods'
                   AND COALESCE(NULLIF(pbi2.inward_status, ''), pb2.inward_status, 'pending') = 'completed'
                 GROUP BY pbi2.concern_id, pbi2.variant_id
             ) purchases ON purchases.concern_id = pbi.concern_id AND purchases.variant_id = pbi.variant_id
             LEFT JOIN (
                 SELECT concern_id, variant_id, SUM(qty) AS damaged_qty,
                        SUM(damaged_weight) AS damaged_weight, SUM(estimated_loss) AS estimated_loss
                 FROM purchase_damage_quarantine
                 WHERE item_type = 'finished_goods'
                 GROUP BY concern_id, variant_id
             ) quarantined ON quarantined.concern_id = pbi.concern_id AND quarantined.variant_id = pbi.variant_id
             WHERE pbi.concern_id = ?
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
               AND pbi.section_type IN ('rolls', 'garment_other', 'finished_goods')
             ORDER BY pbi.id ASC",
            [$concernId]
        ));

        $otherDamages = DB::fetchAll(
            "SELECT purchase_bill_item_id, SUM(qty) AS damaged_qty,
                    SUM(damaged_weight) AS damaged_weight, SUM(estimated_loss) AS estimated_loss
             FROM purchase_damage_quarantine
             WHERE concern_id = ? AND item_type = 'garment_other'
             GROUP BY purchase_bill_item_id",
            [$concernId]
        );
        $otherDamageByItem = [];
        foreach ($otherDamages as $row) {
            $otherDamageByItem[(int) $row['purchase_bill_item_id']] = $row;
        }

        $selectedLine = preg_match('/^@PBI:([1-9][0-9]*)$/D', $tagCode, $lineMatch) ? (int)$lineMatch[1] : null;
        $parsedFg = QrService::parseFinishedGoodsCode($tagCode);
        $parsedFgVariantId = (int)($parsedFg['variant_id'] ?? 0);

        $matches = [];
        foreach ($purchaseItems as $item) {
            $section = $item['section_type'];
            $tag = self::tagForPurchaseItem($item);
            $itemCode = strtoupper(trim((string) ($item['item_code'] ?? '')));
            $variantProductCode = strtoupper(trim((string) ($item['variant_product_code'] ?? '')));
            $itemVariantId = (int) ($item['variant_id'] ?? 0);
            $isMatch = ($tag === $tagCode)
                || ($itemCode !== '' && $itemCode === $tagCode)
                || ($variantProductCode !== '' && $variantProductCode === $tagCode)
                || ($section === 'finished_goods' && $parsedFgVariantId > 0 && $itemVariantId === $parsedFgVariantId);
            if ($selectedLine !== null ? (int)$item['id'] !== $selectedLine : !$isMatch) {
                continue;
            }

            if ($section === 'rolls') {
                $sourceColor = strtoupper(trim((string) ($item['color'] ?? ''))) ?: 'STANDARD';
                $sourceDesign = strtoupper(trim((string) ($item['pattern'] ?: $item['item_name'])));
                if ($sourceDesign === '') {
                    continue;
                }

                $specQty = (float)($item['rq_qty'] ?? 0);
                if ($specQty <= 0) {
                    $specQty = (float)($item['qty'] ?? 0);
                }
                $specWeight = (float)($item['net_weight'] ?? $item['gross_weight'] ?? 0);
                $sourcePurchaseDate = trim((string)($item['purchase_date'] ?? '')) ?: RollRegistryService::NO_PURCHASE_DATE;
                $sourceKey = self::rollSourceKey($sourceColor, $sourceDesign, $specQty, $specWeight, $sourcePurchaseDate);
                $row = $rollRows[$sourceKey] ?? null;
                $key = hash('sha256', "rolls\0" . $sourceKey);
                $matches[$key] = [
                    'key' => $key,
                    'item_type' => 'rolls',
                    'item_name' => $item['item_name'] ?: 'Fabric Roll',
                    'item_code' => $item['item_code'] ?: ('ROLL-' . $item['id']),
                    'tag_code' => $tag,
                    'available_qty' => $row ? (float) $row['qty'] : 0.0,
                    'unit_weight' => $row && (float) $row['qty'] > 0 ? (float) $row['net_weight'] / (float) $row['qty'] : 0.0,
                    'unit_loss' => $row && (float) $row['qty'] > 0 ? (float) $row['total_value'] / (float) $row['qty'] : 0.0,
                    'supplier_name' => $item['supplier_name'] ?? '',
                    'purchase_bill_item_id' => (int) $item['id'],
                    'variant_id' => null,
                    'roll_row' => $row,
                    'source_items' => [],
                ];
                continue;
            }

            if ($section === 'garment_other') {
                $itemId = (int) $item['id'];
                $priorDamage = $otherDamageByItem[$itemId] ?? ['damaged_qty' => 0, 'damaged_weight' => 0, 'estimated_loss' => 0];
                $qty = max(0.0, (float) $item['qty'] - (float) $priorDamage['damaged_qty']);
                $remainingWeight = max(0.0, (float) $item['net_weight'] - (float) $priorDamage['damaged_weight']);
                $remainingValue = max(0.0, (float) $item['total_price'] - (float) $priorDamage['estimated_loss']);
                $key = hash('sha256', "garment_other\0" . $tag . "\0" . $itemId);

                $matches[$key] = [
                    'key' => $key,
                    'item_type' => 'garment_other',
                    'item_name' => $item['item_name'] ?: 'Garment Supply',
                    'item_code' => $item['item_code'] ?: ('TRIM-' . $itemId),
                    'tag_code' => $tag,
                    'available_qty' => $qty,
                    'unit_weight' => $qty > 0 ? $remainingWeight / $qty : 0.0,
                    'unit_loss' => $qty > 0 ? $remainingValue / $qty : 0.0,
                    'supplier_name' => $item['supplier_name'] ?? '',
                    'purchase_bill_item_id' => $itemId,
                    'variant_id' => null,
                    'source_items' => [[
                        'id' => $itemId,
                        'qty' => $qty,
                        'unit_weight' => $qty > 0 ? $remainingWeight / $qty : 0.0,
                        'unit_loss' => $qty > 0 ? $remainingValue / $qty : 0.0,
                        'item' => $item,
                    ]],
                ];
                continue;
            }

            $variantId = (int) ($item['variant_id'] ?? 0);
            if (!$variantId || !$item['variant_name']) {
                continue;
            }
            $purchasedRemaining = max(0.0, (float) $item['purchased_qty'] - (float) $item['quarantined_qty']);
            $available = min((float) $item['live_qty'], $purchasedRemaining);
            $weightRemaining = max(0.0, (float) $item['purchased_weight'] - (float) $item['quarantined_weight']);
            $valueRemaining = max(0.0, (float) $item['purchased_value'] - (float) $item['quarantined_loss']);
            $key = hash('sha256', "finished_goods\0" . $variantId);

            $matches[$key] = [
                'key' => $key,
                'item_type' => 'finished_goods',
                'item_name' => $item['variant_name'],
                'item_code' => $item['variant_product_code'] ?: ($item['item_code'] ?: ('FG-' . $item['id'])),
                'tag_code' => $tag,
                'available_qty' => $available,
                'unit_weight' => $purchasedRemaining > 0 ? $weightRemaining / $purchasedRemaining : 0.0,
                'unit_loss' => $purchasedRemaining > 0 ? $valueRemaining / $purchasedRemaining : 0.0,
                'supplier_name' => $item['supplier_name'] ?? '',
                'purchase_bill_item_id' => null,
                'variant_id' => $variantId,
                'source_items' => [],
            ];
        }

        if (!$matches) {
            throw new RuntimeException('This label does not match an inwarded Purchase Stock item.');
        }
        if (count($matches) > 1) {
            throw new RuntimeException('This label matches more than one Purchase Stock item. Use a unique label to avoid deducting the wrong stock.');
        }

        $match = reset($matches);
        if ($match['available_qty'] <= 0) {
            throw new RuntimeException('No available Purchase Stock remains for this label.');
        }

        if (!$includeInternal) {
            unset($match['roll_row'], $match['source_items']);
        }
        return $match;
    }

    private static function normalizeDamagePhotoFiles(array $files): array
    {
        if (empty($files)) {
            return [];
        }
        if (!isset($files['name']) || !is_array($files['name'])) {
            throw new RuntimeException('The damage image upload data is invalid.');
        }

        $normalized = [];
        foreach ($files['name'] as $rowKey => $names) {
            $photoKey = filter_var((string) $rowKey, FILTER_VALIDATE_INT);
            if ($photoKey === false || $photoKey < 0) {
                throw new RuntimeException('The damage image upload data is invalid.');
            }
            if (!is_array($names)) {
                $error = $files['error'][$rowKey] ?? UPLOAD_ERR_NO_FILE;
                if ($names === '' && !is_array($error) && (int) $error === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                throw new RuntimeException('The damage image upload data is invalid.');
            }
            foreach ($names as $fileKey => $name) {
                $error = (int) ($files['error'][$rowKey][$fileKey] ?? UPLOAD_ERR_NO_FILE);
                if ($error === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $normalized[$photoKey][] = [
                    'name' => (string) $name,
                    'type' => (string) ($files['type'][$rowKey][$fileKey] ?? ''),
                    'tmp_name' => (string) ($files['tmp_name'][$rowKey][$fileKey] ?? ''),
                    'error' => $error,
                    'size' => (int) ($files['size'][$rowKey][$fileKey] ?? 0),
                ];
            }
        }

        return $normalized;
    }

    public static function saveScannedDamage(
        int $concernId,
        array $scannedItems,
        string $reason,
        string $notes,
        ?int $userId,
        array $uploadedPhotoFiles = []
    ): array {
        self::initTable();
        if (!$concernId || !$scannedItems || trim($reason) === '') {
            throw new RuntimeException('Scan at least one label and enter a damage reason.');
        }

        if (strlen($reason) > 255 || strlen($notes) > 2000) {
            throw new RuntimeException('Damage reason or notes exceed the allowed length.');
        }
        if (!DB::fetch(
            'SELECT id FROM purchase_damage_reasons WHERE concern_id = ? AND reason = ?',
            [$concernId, trim($reason)]
        )) {
            throw new RuntimeException('Select a damage reason configured for this concern.');
        }
        if (count($scannedItems) > 500) {
            throw new RuntimeException('A maximum of 500 labels can be recorded at once.');
        }

        RollRegistryService::syncSpecs($concernId);
        $photoFilesByRow = self::normalizeDamagePhotoFiles($uploadedPhotoFiles);
        $tagQuantities = [];
        $usedPhotoKeys = [];
        foreach ($scannedItems as $scannedItem) {
            if (!is_array($scannedItem)) {
                throw new RuntimeException('The scanned label list contains an invalid entry.');
            }
            $tagCode = $scannedItem['tag_code'] ?? null;
            $rawQty = $scannedItem['qty'] ?? null;
            if ((!is_string($tagCode) && !is_numeric($tagCode)) || !is_scalar($rawQty) || !is_numeric($rawQty)) {
                throw new RuntimeException('The scanned label list contains an invalid value.');
            }
            $tagCode = strtoupper(trim((string) $tagCode));
            if ($tagCode === '' || strlen($tagCode) > 30) {
                throw new RuntimeException('The scanned label list contains an invalid code.');
            }
            $qty = (float) $rawQty;
            if (!is_finite($qty) || $qty <= 0 || abs($qty - round($qty)) > 0.000001) {
                throw new RuntimeException('Enter a whole-number quantity greater than zero.');
            }
            $rawExchangeProductId = $scannedItem['exchange_product_id'] ?? null;
            $exchangeProductId = 0;
            if ($rawExchangeProductId !== null && $rawExchangeProductId !== '') {
                $exchangeProductId = filter_var(
                    is_scalar($rawExchangeProductId) ? (string) $rawExchangeProductId : '',
                    FILTER_VALIDATE_INT
                );
                if ($exchangeProductId === false || $exchangeProductId <= 0) {
                    throw new RuntimeException('Select a valid replacement product.');
                }
            }
            $exchangeWeight = null;
            $rawExchangeWeight = $scannedItem['exchange_weight'] ?? null;
            if ($rawExchangeWeight !== null && $rawExchangeWeight !== '') {
                if (!is_scalar($rawExchangeWeight) || !is_numeric($rawExchangeWeight)) {
                    throw new RuntimeException('Enter a valid replacement roll weight.');
                }
                $exchangeWeight = (float) $rawExchangeWeight;
                if (!is_finite($exchangeWeight) || $exchangeWeight <= 0 || $exchangeWeight >= 10000000000) {
                    throw new RuntimeException('Replacement roll weight must be greater than zero.');
                }
            }
            if ($exchangeProductId <= 0 && $exchangeWeight !== null) {
                throw new RuntimeException('Select an exchange product before entering replacement weight.');
            }
            $rawPhotoKey = $scannedItem['photo_key'] ?? null;
            $photoKey = is_scalar($rawPhotoKey) ? filter_var((string) $rawPhotoKey, FILTER_VALIDATE_INT) : false;
            if ($photoKey === false || $photoKey < 0 || isset($usedPhotoKeys[$photoKey])) {
                throw new RuntimeException('The scanned product list has invalid damage image references.');
            }
            $rowPhotoFiles = $photoFilesByRow[$photoKey] ?? [];
            $unitQty = (int) round($qty);
            if (count($rowPhotoFiles) !== $unitQty) {
                throw new RuntimeException("Select exactly {$unitQty} damage image(s) for {$tagCode}.");
            }
            $usedPhotoKeys[$photoKey] = true;
            if (!isset($tagQuantities[$tagCode])) {
                $tagQuantities[$tagCode] = [
                    'qty' => 0,
                    'photo_files' => [],
                    'exchange_product_id' => $exchangeProductId,
                    'exchange_weight' => $exchangeWeight,
                    'exchange_weight_missing' => $exchangeProductId > 0 && $exchangeWeight === null,
                ];
            } elseif (
                (int) $tagQuantities[$tagCode]['exchange_product_id'] !== $exchangeProductId
            ) {
                throw new RuntimeException('A scanned label cannot have conflicting exchange selections.');
            } elseif ($exchangeProductId > 0 && $exchangeWeight !== null) {
                $tagQuantities[$tagCode]['exchange_weight'] =
                    (float) ($tagQuantities[$tagCode]['exchange_weight'] ?? 0) + $exchangeWeight;
            }
            if ($exchangeProductId > 0 && $exchangeWeight === null) {
                $tagQuantities[$tagCode]['exchange_weight_missing'] = true;
            }
            $tagQuantities[$tagCode]['qty'] += $unitQty;
            $tagQuantities[$tagCode]['photo_files'] = array_merge(
                $tagQuantities[$tagCode]['photo_files'],
                $rowPhotoFiles
            );
        }
        foreach ($photoFilesByRow as $photoKey => $rowPhotoFiles) {
            if (!isset($usedPhotoKeys[$photoKey]) && !empty($rowPhotoFiles)) {
                throw new RuntimeException('A damage image is not linked to a scanned product.');
            }
        }

        $grouped = [];
        foreach ($tagQuantities as $tagCode => $tagData) {
            $item = self::resolveTag($concernId, $tagCode, false, true);
            $exchange = null;
            if ((int) $tagData['exchange_product_id'] > 0) {
                if (!in_array($item['item_type'], ['rolls', 'garment_other'], true)) {
                    throw new RuntimeException('Supplier exchange is available only for raw rolls and other garments.');
                }
                if ($item['item_type'] === 'rolls' && (
                    !empty($tagData['exchange_weight_missing'])
                    || (float) ($tagData['exchange_weight'] ?? 0) <= 0
                )) {
                    throw new RuntimeException("Enter the total received weight for replacement rolls for {$item['item_name']}.");
                }
                if ($item['item_type'] === 'garment_other' && $tagData['exchange_weight'] !== null) {
                    throw new RuntimeException('Replacement weight should be entered only for raw rolls.');
                }
                $exchange = [
                    'product_id' => (int) $tagData['exchange_product_id'],
                    'qty' => (float) $tagData['qty'],
                    'weight' => $item['item_type'] === 'rolls'
                        ? (float) $tagData['exchange_weight']
                        : null,
                ];
            } elseif ($tagData['exchange_weight'] !== null) {
                throw new RuntimeException('Replacement weight was supplied without an exchange product.');
            }
            $key = $item['key'];
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'item' => $item,
                    'qty' => $tagData['qty'],
                    'photo_files' => $tagData['photo_files'],
                    'exchange' => $exchange,
                ];
            } else {
                $existingExchange = $grouped[$key]['exchange'];
                if (($existingExchange === null) !== ($exchange === null)
                    || ($existingExchange !== null && $exchange !== null
                        && $existingExchange['product_id'] !== $exchange['product_id'])) {
                    throw new RuntimeException('Scans for the same product must use the same exchange selection.');
                }
                $grouped[$key]['qty'] += $tagData['qty'];
                $grouped[$key]['photo_files'] = array_merge($grouped[$key]['photo_files'], $tagData['photo_files']);
                if ($existingExchange !== null && $exchange !== null) {
                    $grouped[$key]['exchange']['qty'] += $exchange['qty'];
                    if ($exchange['weight'] !== null) {
                        $grouped[$key]['exchange']['weight'] += $exchange['weight'];
                    }
                }
            }
        }

        foreach ($grouped as &$group) {
            $group['photo_urls'] = [];
            foreach ($group['photo_files'] as $photoFile) {
                $photoUrl = CloudinaryService::uploadImageToCloudinary($photoFile, 'purchase-damage');
                if ($photoUrl === null) {
                    throw new RuntimeException('A damage image could not be uploaded.');
                }
                $group['photo_urls'][] = $photoUrl;
            }
            unset($group['photo_files']);
        }
        unset($group);

        DB::beginTransaction();
        try {
            $damageNo = NumberSeries::getNext($concernId, 'DAMAGE');
            $savedCount = 0;
            $damagedWeight = 0.0;
            $estimatedLoss = 0.0;

            foreach ($grouped as $group) {
                $item = $group['item'];
                $qty = (float) $group['qty'];
                if ($qty - (float) $item['available_qty'] > 0.00001) {
                    throw new RuntimeException("Only {$item['available_qty']} unit(s) remain for {$item['item_name']}.");
                }

                $weight = $item['unit_weight'] * $qty;
                $loss = $item['unit_loss'] * $qty;

                if ($item['item_type'] === 'rolls') {
                    $base = DB::fetch(
                        'SELECT * FROM fabric_roll_specs
                         WHERE id = ? AND concern_id = ? FOR UPDATE',
                        [(int)$item['roll_row']['id'], $concernId]
                    );
                    if (!$base) {
                        throw new RuntimeException('The scanned roll is no longer available in Purchase Stock.');
                    }
                    $current = DB::fetch(
                        'SELECT * FROM fabric_roll_spec_overrides
                         WHERE concern_id = ? AND source_color = ? AND source_design_name = ?
                           AND source_purchase_date = ? AND source_spec_qty = ? AND source_spec_weight = ? FOR UPDATE',
                        [
                            $concernId,
                            $item['roll_row']['source_color'],
                            $item['roll_row']['source_design_name'],
                            $item['roll_row']['source_purchase_date'],
                            $item['roll_row']['source_spec_qty'],
                            $item['roll_row']['source_spec_weight'],
                        ]
                    );
                    if (!$current) {
                        $current = $base;
                    }
                    if ($qty - (float) $current['qty'] > 0.00001) {
                        throw new RuntimeException("Only {$current['qty']} roll(s) remain for {$item['item_name']}.");
                    }
                    $weight = (float) $current['qty'] > 0
                        ? (float) $current['net_weight'] / (float) $current['qty'] * $qty
                        : 0.0;
                    $loss = (float) $current['qty'] > 0
                        ? (float) $current['total_value'] / (float) $current['qty'] * $qty
                        : 0.0;
                    $newQty = max(0.0, (float) $current['qty'] - $qty);
                    $newWeight = max(0.0, (float) $current['net_weight'] - $weight);
                    $newValue = max(0.0, (float) $current['total_value'] - $loss);
                    // syncSpecs() already deducts purchase_damage_quarantine from fabric_roll_specs;
                    // do not write a duplicate negative qty_adjustment to fabric_roll_spec_overrides.
                    if (!empty($current['id']) && $current !== $base) {
                        DB::query(
                            'UPDATE fabric_roll_spec_overrides
                             SET qty = ?, net_weight = ?, total_value = ?, updated_at = NOW()
                             WHERE id = ?',
                            [$newQty, $newWeight, $newValue, (int)$current['id']]
                        );
                    }
                    $damageId = self::insertQuarantineRow(
                        $concernId,
                        $damageNo,
                        $item,
                        $item['purchase_bill_item_id'] ?? null,
                        null,
                        $qty,
                        $weight,
                        $loss,
                        $reason,
                        $notes,
                        $userId,
                        $item['supplier_name'] ?? '',
                        $group['photo_urls'][0] ?? null
                    );
                    self::insertDamagePhotoRows($damageId, $group['photo_urls']);
                    if ($group['exchange'] !== null) {
                        $replacement = self::adjustExchangeStock(
                            $concernId,
                            (int) $group['exchange']['product_id'],
                            'rolls',
                            (float) $group['exchange']['qty'],
                            (float) $group['exchange']['weight'],
                            null,
                            null,
                            $damageId,
                            $qty,
                            $userId,
                            "Supplier exchange received for Purchase Damage {$damageNo}"
                        );
                        self::insertExchangeRecord($damageId, $concernId, $replacement, $userId);
                    }
                    $damagedWeight += $weight;
                    $estimatedLoss += $loss;
                    $savedCount += $qty;
                    continue;
                }

                if ($item['item_type'] === 'garment_other') {
                    $source = DB::fetch(
                        'SELECT pbi.*, s.name AS supplier_name
                         FROM purchase_bill_items pbi
                         JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                         LEFT JOIN suppliers s ON s.id = pb.supplier_id
                         WHERE pbi.id = ? AND pbi.concern_id = ?
                         FOR UPDATE',
                        [$item['purchase_bill_item_id'], $concernId]
                    );
                    $prior = DB::fetch(
                        "SELECT COALESCE(SUM(qty), 0) AS damaged_qty,
                                COALESCE(SUM(damaged_weight), 0) AS damaged_weight,
                                COALESCE(SUM(estimated_loss), 0) AS estimated_loss
                         FROM purchase_damage_quarantine
                         WHERE concern_id = ? AND purchase_bill_item_id = ? AND item_type = 'garment_other'",
                        [$concernId, $item['purchase_bill_item_id']]
                    );
                    $remainingQty = max(0.0, (float) $source['qty'] - (float) $prior['damaged_qty']);
                    if ($qty - $remainingQty > 0.00001) {
                        throw new RuntimeException("Only {$remainingQty} unit(s) remain for {$item['item_name']}.");
                    }
                    $unitWeight = max(0.0, (float) $source['net_weight'] - (float) $prior['damaged_weight']) / $remainingQty;
                    $unitLoss = max(0.0, (float) $source['total_price'] - (float) $prior['estimated_loss']) / $remainingQty;
                    $damageId = self::insertQuarantineRow(
                        $concernId,
                        $damageNo,
                        $item,
                        (int) $source['id'],
                        null,
                        $qty,
                        $unitWeight * $qty,
                        $unitLoss * $qty,
                        $reason,
                        $notes,
                        $userId,
                        $source['supplier_name'] ?? '',
                        $group['photo_urls'][0] ?? null
                    );
                    self::insertDamagePhotoRows($damageId, $group['photo_urls']);
                    if ($group['exchange'] !== null) {
                        $replacement = self::adjustExchangeStock(
                            $concernId,
                            (int) $group['exchange']['product_id'],
                            'garment_other',
                            (float) $group['exchange']['qty'],
                            null,
                            null,
                            null,
                            $damageId,
                            $qty,
                            $userId,
                            "Supplier exchange received for Purchase Damage {$damageNo}"
                        );
                        self::insertExchangeRecord($damageId, $concernId, $replacement, $userId);
                    }
                    $damagedWeight += $unitWeight * $qty;
                    $estimatedLoss += $unitLoss * $qty;
                    $savedCount += $qty;
                    continue;
                }

                $currentQty = StockService::getQty($concernId, (int) $item['variant_id']);
                if ($qty - $currentQty > 0.00001) {
                    throw new RuntimeException("Only {$currentQty} unit(s) remain for {$item['item_name']}.");
                }
                $damageId = self::insertQuarantineRow(
                    $concernId,
                    $damageNo,
                    $item,
                    null,
                    (int) $item['variant_id'],
                    $qty,
                    $weight,
                    $loss,
                    $reason,
                    $notes,
                    $userId,
                    null,
                    $group['photo_urls'][0] ?? null
                );
                self::insertDamagePhotoRows($damageId, $group['photo_urls']);
                StockService::move(
                    $concernId,
                    (int) $item['variant_id'],
                    'Main Store',
                    0.0,
                    $qty,
                    'Purchase Damage',
                    $damageId,
                    "Purchase Damage {$damageNo}: {$reason}",
                    $userId
                );
                $damagedWeight += $weight;
                $estimatedLoss += $loss;
                $savedCount += $qty;
            }

            DB::commit();
            return [
                'damage_no' => $damageNo,
                'count' => $savedCount,
                'damaged_weight' => $damagedWeight,
                'estimated_loss' => $estimatedLoss,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private static function loadExchangePurchaseItem(
        int $concernId,
        int $purchaseBillItemId,
        string $itemType
    ): array {
        if (!in_array($itemType, ['rolls', 'garment_other'], true)) {
            throw new RuntimeException('Supplier exchange is available only for raw rolls and other garments.');
        }

        $item = DB::fetch(
            "SELECT pbi.*, pb.bill_no
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             WHERE pbi.id = ? AND pbi.concern_id = ? AND pbi.section_type = ?
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
             FOR UPDATE",
            [$purchaseBillItemId, $concernId, $itemType]
        );
        if (!$item) {
            throw new RuntimeException('The selected replacement product is no longer available in this concern.');
        }

        return PurchaseStockItemOverrideService::applyToItems([$item])[0];
    }

    private static function rollExchangeCoordinates(array $item): array
    {
        $sourceColor = strtoupper(trim((string) ($item['color'] ?? ''))) ?: 'STANDARD';
        $sourceDesign = strtoupper(trim((string) ($item['pattern'] ?? '')))
            ?: strtoupper(trim((string) ($item['item_name'] ?? '')));
        $sourceSpecQty = (float) ($item['rq_qty'] ?? 0);
        if ($sourceSpecQty <= 0) {
            $sourceSpecQty = (float) ($item['qty'] ?? 0);
        }
        $sourceSpecWeight = (float) ($item['net_weight'] ?? $item['gross_weight'] ?? 0);
        $sourcePurchaseDate = trim((string) ($item['purchase_date'] ?? ''))
            ?: RollRegistryService::NO_PURCHASE_DATE;

        if ($sourceDesign === '' || $sourceSpecQty < 0 || $sourceSpecWeight < 0) {
            throw new RuntimeException('The selected replacement roll cannot be mapped to its stock group.');
        }

        return [
            'source_color' => $sourceColor,
            'source_design_name' => $sourceDesign,
            'source_purchase_date' => $sourcePurchaseDate,
            'source_spec_qty' => round($sourceSpecQty, 2),
            'source_spec_weight' => round($sourceSpecWeight, 2),
        ];
    }

    private static function adjustExchangeStock(
        int $concernId,
        int $purchaseBillItemId,
        string $itemType,
        float $qtyDelta,
        ?float $weightDelta,
        ?float $unitPriceSnapshot,
        ?array $storedExchange,
        int $damageId,
        float $newDamagedQty,
        ?int $userId,
        string $reason
    ): array {
        if ($purchaseBillItemId <= 0 || !is_finite($qtyDelta) || !is_finite($newDamagedQty)) {
            throw new RuntimeException('The supplier exchange details are invalid.');
        }
        $item = self::loadExchangePurchaseItem($concernId, $purchaseBillItemId, $itemType);
        $itemName = trim((string) ($item['item_name'] ?? '')) ?: 'Replacement product';
        $itemCode = trim((string) ($item['item_code'] ?? ''));

        if ($itemType === 'rolls') {
            $coordinates = $storedExchange !== null
                ? [
                    'source_color' => (string) ($storedExchange['roll_source_color'] ?? ''),
                    'source_design_name' => (string) ($storedExchange['roll_source_design_name'] ?? ''),
                    'source_purchase_date' => (string) ($storedExchange['roll_source_purchase_date'] ?? ''),
                    'source_spec_qty' => (float) ($storedExchange['roll_source_spec_qty'] ?? 0),
                    'source_spec_weight' => (float) ($storedExchange['roll_source_spec_weight'] ?? 0),
                ]
                : self::rollExchangeCoordinates($item);
            if ($weightDelta === null || !is_finite($weightDelta)) {
                throw new RuntimeException('Enter the total received weight for replacement rolls.');
            }

            $base = DB::fetch(
                'SELECT * FROM fabric_roll_specs
                 WHERE concern_id = ? AND color = ? AND design_name = ?
                   AND purchase_date = ? AND spec_qty = ? AND spec_weight = ? FOR UPDATE',
                [
                    $concernId,
                    $coordinates['source_color'],
                    $coordinates['source_design_name'],
                    $coordinates['source_purchase_date'],
                    $coordinates['source_spec_qty'],
                    $coordinates['source_spec_weight'],
                ]
            );
            if (!$base) {
                throw new RuntimeException('The selected replacement roll stock group no longer exists.');
            }
            $override = DB::fetch(
                'SELECT * FROM fabric_roll_spec_overrides
                 WHERE concern_id = ? AND source_color = ? AND source_design_name = ?
                   AND source_purchase_date = ? AND source_spec_qty = ? AND source_spec_weight = ? FOR UPDATE',
                [
                    $concernId,
                    $coordinates['source_color'],
                    $coordinates['source_design_name'],
                    $coordinates['source_purchase_date'],
                    $coordinates['source_spec_qty'],
                    $coordinates['source_spec_weight'],
                ]
            );
            $currentQty = $override
                ? ($override['qty_adjustment'] !== null
                    ? (float) $base['qty'] + (float) $override['qty_adjustment']
                    : (float) $override['qty'])
                : (float) $base['qty'];
            $currentWeight = (float) ($override['net_weight'] ?? $base['net_weight']);
            $currentValue = (float) ($override['total_value'] ?? $base['total_value']);
            $currentPrice = (float) ($override['last_unit_price'] ?? $base['last_unit_price']);
            $fallbackPrice = (float) ($item['unit_price'] ?? 0);
            if ($fallbackPrice <= 0 && (float) ($item['qty'] ?? 0) > 0) {
                $fallbackPrice = (float) ($item['total_price'] ?? 0) / (float) $item['qty'];
            }
            $unitPrice = $unitPriceSnapshot ?? ($currentPrice > 0 ? $currentPrice : $fallbackPrice);
            $nextQty = round($currentQty + $qtyDelta, 2);
            $nextWeight = round($currentWeight + $weightDelta, 2);
            $nextValue = round($currentValue + ($qtyDelta * $unitPrice), 2);
            if ($nextQty < -0.00001 || $nextWeight < -0.00001 || $nextValue < -0.00001) {
                throw new RuntimeException('Cannot reverse this exchange because the replacement roll stock has already been used.');
            }

            $saved = RollRegistryService::saveConsolidatedOverride(
                $concernId,
                $coordinates['source_color'],
                $coordinates['source_design_name'],
                [
                    'color' => $override['color'] ?? $base['color'],
                    'design_name' => $override['design_name'] ?? $base['design_name'],
                    'hsn_code' => $override['hsn_code'] ?? ($base['hsn_code'] ?? ''),
                    'qty' => max(0.0, $nextQty),
                    'net_weight' => max(0.0, $nextWeight),
                    'unit' => $override['unit'] ?? $base['unit'],
                    'last_unit_price' => $currentPrice > 0 ? $currentPrice : $fallbackPrice,
                    'total_value' => max(0.0, $nextValue),
                    'edit_reason' => $reason,
                ],
                (float) $coordinates['source_spec_qty'],
                (float) $coordinates['source_spec_weight'],
                (string) $coordinates['source_purchase_date']
            );
            if (!$saved) {
                throw new RuntimeException('Could not update replacement roll stock. Please retry.');
            }

            return [
                'replacement_purchase_bill_item_id' => $purchaseBillItemId,
                'item_type' => $itemType,
                'replacement_item_name' => $itemName,
                'replacement_item_code' => $itemCode,
                'replacement_qty' => abs($qtyDelta),
                'replacement_weight' => abs($weightDelta),
                'replacement_unit_price' => $unitPrice,
                'roll_coordinates' => $coordinates,
            ];
        }

        $currentQty = (float) ($item['qty'] ?? 0);
        $currentWeight = (float) ($item['net_weight'] ?? 0);
        $currentValue = (float) ($item['total_price'] ?? 0);
        $unitWeight = $currentQty > 0 ? $currentWeight / $currentQty : 0.0;
        if ($weightDelta === null) {
            $weightDelta = $qtyDelta * $unitWeight;
        }
        if (!is_finite($weightDelta)) {
            throw new RuntimeException('The replacement garment weight is invalid.');
        }
        $unitPrice = $unitPriceSnapshot ?? (float) ($item['unit_price'] ?? 0);
        if ($unitPrice <= 0 && $currentQty > 0) {
            $unitPrice = $currentValue / $currentQty;
        }
        $nextQty = round($currentQty + $qtyDelta, 2);
        $nextWeight = round($currentWeight + $weightDelta, 2);
        $nextValue = round($currentValue + ($qtyDelta * $unitPrice), 2);

        $damageSql = "SELECT COALESCE(SUM(qty), 0)
                      FROM purchase_damage_quarantine
                      WHERE concern_id = ? AND purchase_bill_item_id = ? AND item_type = 'garment_other'";
        $damageParams = [$concernId, $purchaseBillItemId];
        if ($damageId > 0) {
            $damageSql .= ' AND id <> ?';
            $damageParams[] = $damageId;
        }
        $requiredQty = (float) DB::fetchValue($damageSql, $damageParams) + max(0.0, $newDamagedQty);
        if ($nextQty < $requiredQty - 0.00001 || $nextQty < -0.00001 || $nextWeight < -0.00001 || $nextValue < -0.00001) {
            throw new RuntimeException('Cannot reverse this exchange because the replacement garment stock has already been used or quarantined.');
        }

        $values = [
            'item_name' => (string) ($item['item_name'] ?? ''),
            'pattern' => (string) ($item['pattern'] ?? ''),
            'item_code' => $itemCode,
            'specification' => (string) ($item['specification'] ?? ''),
            'color' => (string) ($item['color'] ?? ''),
            'hsn_code' => $item['hsn_code'] ?? null,
            'gst_rate' => isset($item['gst_rate']) ? (float) $item['gst_rate'] : null,
            'selling_price' => isset($item['selling_price']) ? (float) $item['selling_price'] : null,
            'unit' => (string) ($item['unit'] ?? ''),
            'qty' => max(0.0, $nextQty),
            'net_weight' => max(0.0, $nextWeight),
            'unit_price' => (float) ($item['unit_price'] ?? 0),
            'mrp' => (float) ($item['mrp'] ?? 0),
            'total_value' => max(0.0, $nextValue),
        ];
        $saved = PurchaseStockItemOverrideService::saveItemOverride(
            $concernId,
            $purchaseBillItemId,
            'garment_other',
            $values,
            $userId,
            $reason
        );
        if (!$saved) {
            throw new RuntimeException('Could not update replacement garment stock. Please retry.');
        }
        PurchaseStockItemOverrideService::recordEditHistory(
            $concernId,
            $purchaseBillItemId,
            'garment_other',
            $reason,
            $saved['before'],
            $saved['after'],
            $userId
        );

        return [
            'replacement_purchase_bill_item_id' => $purchaseBillItemId,
            'item_type' => $itemType,
            'replacement_item_name' => $itemName,
            'replacement_item_code' => $itemCode,
            'replacement_qty' => abs($qtyDelta),
            'replacement_weight' => abs($weightDelta),
            'replacement_unit_price' => $unitPrice,
            'roll_coordinates' => null,
        ];
    }

    private static function insertExchangeRecord(
        int $damageId,
        int $concernId,
        array $exchange,
        ?int $userId
    ): void {
        $coordinates = $exchange['roll_coordinates'] ?? null;
        DB::query(
            'INSERT INTO purchase_damage_exchanges
             (damage_id, concern_id, replacement_bill_id, replacement_purchase_bill_item_id, item_type, replacement_item_name,
              replacement_item_code, replacement_qty, replacement_weight, replacement_unit_price,
              roll_source_color, roll_source_design_name, roll_source_purchase_date,
              roll_source_spec_qty, roll_source_spec_weight, exchange_notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $damageId,
                $concernId,
                $exchange['replacement_bill_id'] ?? null,
                $exchange['replacement_purchase_bill_item_id'],
                $exchange['item_type'],
                $exchange['replacement_item_name'],
                ($exchange['replacement_item_code'] ?? '') !== '' ? $exchange['replacement_item_code'] : null,
                $exchange['replacement_qty'],
                $exchange['replacement_weight'],
                $exchange['replacement_unit_price'],
                $coordinates['source_color'] ?? null,
                $coordinates['source_design_name'] ?? null,
                $coordinates['source_purchase_date'] ?? null,
                $coordinates['source_spec_qty'] ?? null,
                $coordinates['source_spec_weight'] ?? null,
                ($exchange['exchange_notes'] ?? '') !== '' ? $exchange['exchange_notes'] : null,
                $userId,
            ]
        );
    }

    /**
     * Create a linked ₹0-charge Replacement Batch under the same Supplier in Product Adding,
     * transitioning the damaged quarantine record to Exchanged so replacement stock goes through
     * Edit (optional) -> Print Labels -> Add to Stock.
     */
    public static function createSupplierExchangeBatch(
        int $concernId,
        int $damageId,
        ?int $userId,
        array $overrides = []
    ): array {
        self::initTable();
        PurchaseBillSourceService::ensureSchema();
        PurchaseStockItemOverrideService::initTable();

        if ($concernId <= 0 || $damageId <= 0) {
            throw new RuntimeException('Select a valid quarantined damage record.');
        }

        DB::beginTransaction();
        try {
            $record = DB::fetch(
                'SELECT * FROM purchase_damage_quarantine WHERE id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );
            if (!$record || ($record['status'] ?? '') !== 'Quarantined') {
                throw new RuntimeException('Only Quarantined damage records can be exchanged.');
            }
            if (!in_array($record['item_type'], ['rolls', 'garment_other', 'finished_goods'], true)) {
                throw new RuntimeException('Supplier exchange is supported for Fabric Rolls, Other Garment Supplies, and Finished Goods.');
            }
            if (DB::fetch(
                'SELECT id FROM purchase_damage_exchanges WHERE damage_id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            )) {
                throw new RuntimeException('A supplier exchange has already been created for this damage record.');
            }

            $source = self::resolveDamageSourceForExchange($concernId, $record);
            $supplierId = !empty($source['supplier_id']) ? (int) $source['supplier_id'] : null;
            if (!$supplierId && !empty($record['supplier_name'])) {
                $matchedSupplierId = DB::fetchValue(
                    'SELECT id FROM suppliers WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) AND status = \'active\' ORDER BY (concern_id = ?) DESC, id ASC LIMIT 1',
                    [(string) $record['supplier_name'], $concernId]
                );
                $supplierId = $matchedSupplierId ? (int) $matchedSupplierId : null;
            }

            $line = self::buildExchangeReplacementLine($concernId, $record, $source, $overrides);

            $billNo = NumberSeries::getNext($concernId, 'PO');
            $baseInv = 'EXC-' . preg_replace('/[^A-Za-z0-9\-]/', '', (string) $record['damage_no']);
            $supplierInvoiceNo = $baseInv;
            $invAttempt = 1;
            while (DB::fetchValue(
                "SELECT id FROM purchase_bills
                 WHERE concern_id = ? AND COALESCE(supplier_id, 0) = ? AND LOWER(TRIM(supplier_invoice_no)) = LOWER(TRIM(?))
                   AND COALESCE(NULLIF(source_module, ''), 'purchase_billing') = 'product_adding'
                 LIMIT 1",
                [$concernId, (int) ($supplierId ?? 0), $supplierInvoiceNo]
            )) {
                $invAttempt++;
                $supplierInvoiceNo = $baseInv . '-' . $invAttempt;
            }

            $exchangeNotes = trim((string) ($overrides['notes'] ?? ''));
            $billNotes = "Supplier Exchange Replacement for {$record['damage_no']}";
            if ($exchangeNotes !== '') {
                $billNotes .= ' — ' . $exchangeNotes;
            }

            DB::query(
                "INSERT INTO purchase_bills (
                    concern_id, bill_no, supplier_invoice_no, source_module, purchase_billing_completed, product_adding_completed,
                    supplier_id, exchange_damage_id, bill_date,
                    total_amount, tax_amount, net_amount, payment_status, payment_method, payment_reference, paid_amount,
                    inward_status, notes, attachment_path, attachment_paths, fabric_description, created_by, created_at
                 ) VALUES (?, ?, ?, 'product_adding', 0, 1, ?, ?, ?, 0.00, 0.00, 0.00, 'paid', 'credit', NULL, 0.00, 'pending', ?, NULL, NULL, NULL, ?, NOW())",
                [
                    $concernId,
                    $billNo,
                    $supplierInvoiceNo,
                    $supplierId,
                    $damageId,
                    date('Y-m-d'),
                    $billNotes,
                    $userId,
                ]
            );
            $replacementBillId = (int) DB::lastInsertId();

            DB::query(
                "INSERT INTO purchase_bill_items (
                    concern_id, purchase_bill_id, catalog_id, variant_id, section_type, item_name, item_code,
                    hsn_code, specification, color, pattern, designs_count, rq_qty, unit,
                    gross_weight, net_weight, qty, inward_status, unit_price, gst_rate, gst_type, tax_mode, total_price, tax_amount,
                    photo_path, category_name, product_type, mrp, selling_price, purchase_date, expiry_date
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, ?, 0.00, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $concernId,
                    $replacementBillId,
                    $line['catalog_id'],
                    $line['variant_id'],
                    $line['section_type'],
                    $line['item_name'],
                    $line['item_code'],
                    $line['hsn_code'],
                    $line['specification'],
                    $line['color'],
                    $line['pattern'],
                    $line['rq_qty'],
                    $line['unit'],
                    $line['gross_weight'],
                    $line['net_weight'],
                    $line['qty'],
                    $line['unit_price'],
                    $line['gst_rate'],
                    $line['gst_type'],
                    $line['tax_mode'],
                    $line['total_price'],
                    $line['photo_path'],
                    $line['category_name'],
                    $line['product_type'],
                    $line['mrp'],
                    $line['selling_price'],
                    $line['purchase_date'],
                    $line['expiry_date'],
                ]
            );
            $replacementBillItemId = (int) DB::lastInsertId();

            DB::query(
                "UPDATE purchase_damage_quarantine SET status = 'Exchanged' WHERE id = ? AND concern_id = ?",
                [$damageId, $concernId]
            );

            self::insertExchangeRecord($damageId, $concernId, [
                'replacement_bill_id' => $replacementBillId,
                'replacement_purchase_bill_item_id' => $replacementBillItemId,
                'item_type' => (string) $record['item_type'],
                'replacement_item_name' => $line['item_name'],
                'replacement_item_code' => $line['item_code'],
                'replacement_qty' => $line['qty'],
                'replacement_weight' => (float) ($line['net_weight'] ?? 0),
                'replacement_unit_price' => $line['unit_price'],
                'exchange_notes' => $exchangeNotes,
                'roll_coordinates' => null,
            ], $userId);

            DB::commit();

            return [
                'damage_id' => $damageId,
                'damage_no' => (string) $record['damage_no'],
                'replacement_bill_id' => $replacementBillId,
                'replacement_bill_no' => $billNo,
                'replacement_invoice_no' => $supplierInvoiceNo,
                'replacement_purchase_bill_item_id' => $replacementBillItemId,
                'supplier_name' => (string) ($source['supplier_name'] ?? ($record['supplier_name'] ?? '')),
                'item_name' => $line['item_name'],
                'qty' => $line['qty'],
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private static function resolveDamageSourceForExchange(int $concernId, array $record): ?array
    {
        $source = null;
        if (!empty($record['purchase_bill_item_id'])) {
            $source = DB::fetch(
                'SELECT pbi.*, pb.supplier_id, pb.bill_no, s.name AS supplier_name
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN suppliers s ON s.id = pb.supplier_id
                 WHERE pbi.id = ? AND pbi.concern_id = ?',
                [(int) $record['purchase_bill_item_id'], $concernId]
            );
        } elseif (($record['item_type'] ?? '') === 'finished_goods' && !empty($record['variant_id'])) {
            $source = DB::fetch(
                "SELECT pbi.*, pb.supplier_id, pb.bill_no, s.name AS supplier_name
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN suppliers s ON s.id = pb.supplier_id
                 WHERE pbi.concern_id = ? AND pbi.variant_id = ? AND pbi.section_type = 'finished_goods'
                 ORDER BY pbi.id DESC LIMIT 1",
                [$concernId, (int) $record['variant_id']]
            );
        }

        if ($source) {
            $source = PurchaseStockItemOverrideService::applyToItems([$source], false)[0];
        }

        return $source ?: null;
    }

    private static function buildExchangeReplacementLine(
        int $concernId,
        array $record,
        ?array $source,
        array $overrides
    ): array {
        $section = (string) $record['item_type'];
        $damagedQty = max(0.01, (float) $record['qty']);
        $qty = isset($overrides['qty']) && is_numeric($overrides['qty'])
            ? (float) $overrides['qty']
            : $damagedQty;
        if (!is_finite($qty) || $qty <= 0 || $qty > 100000) {
            throw new RuntimeException('Replacement quantity must be greater than zero.');
        }

        $unitWeightDefault = (float) $record['damaged_weight'] > 0
            ? (float) $record['damaged_weight']
            : (float) ($source['net_weight'] ?? 0);
        if (isset($overrides['weight']) && $overrides['weight'] !== '' && $overrides['weight'] !== null) {
            if (!is_numeric($overrides['weight']) || (float) $overrides['weight'] < 0) {
                throw new RuntimeException('Replacement weight cannot be negative.');
            }
            $netWeight = round((float) $overrides['weight'], 2);
        } else {
            $netWeight = round($unitWeightDefault, 2);
        }

        $unitPrice = (float) ($source['unit_price'] ?? 0);
        if ($unitPrice <= 0 && (float) ($record['estimated_loss'] ?? 0) > 0) {
            $unitPrice = round((float) $record['estimated_loss'] / $damagedQty, 2);
        }
        if (isset($overrides['unit_price']) && $overrides['unit_price'] !== '' && is_numeric($overrides['unit_price'])) {
            $unitPrice = max(0.0, round((float) $overrides['unit_price'], 2));
        }

        $color = array_key_exists('color', $overrides) && trim((string) $overrides['color']) !== ''
            ? trim((string) $overrides['color'])
            : trim((string) ($source['color'] ?? ($record['roll_source_color'] ?? '')));
        $pattern = array_key_exists('pattern', $overrides) && trim((string) $overrides['pattern']) !== ''
            ? trim((string) $overrides['pattern'])
            : trim((string) ($source['pattern'] ?? ($record['roll_source_design_name'] ?? '')));
        $itemName = array_key_exists('item_name', $overrides) && trim((string) $overrides['item_name']) !== ''
            ? trim((string) $overrides['item_name'])
            : trim((string) ($source['item_name'] ?? ($record['item_name'] ?: 'Replacement Item')));
        $itemCode = trim((string) ($source['item_code'] ?? ($record['item_code'] ?? '')));

        $purchaseDate = array_key_exists('purchase_date', $overrides)
            ? VariantService::normalizeOptionalDate((string) $overrides['purchase_date'])
            : VariantService::normalizeOptionalDate(isset($source['purchase_date']) ? (string) $source['purchase_date'] : null);
        $expiryDate = array_key_exists('expiry_date', $overrides)
            ? VariantService::normalizeOptionalDate((string) $overrides['expiry_date'])
            : VariantService::normalizeOptionalDate(isset($source['expiry_date']) ? (string) $source['expiry_date'] : null);

        $catalogId = !empty($source['catalog_id']) ? (int) $source['catalog_id'] : null;
        $variantId = !empty($record['variant_id'])
            ? (int) $record['variant_id']
            : (!empty($source['variant_id']) ? (int) $source['variant_id'] : null);

        if ($section === 'rolls') {
            $qty = max(1, (int) round($qty));
            if ($itemName === '' && $pattern !== '') {
                $itemName = $pattern . ' Fabric';
            }
            return [
                'catalog_id' => null,
                'variant_id' => null,
                'section_type' => 'rolls',
                'item_name' => $itemName ?: 'Replacement Fabric Roll',
                'item_code' => $itemCode ?: ($itemName ?: 'ROLL-EXC'),
                'hsn_code' => trim((string) ($source['hsn_code'] ?? '')),
                'specification' => $source['specification'] ?? null,
                'color' => $color !== '' ? $color : null,
                'pattern' => $pattern !== '' ? $pattern : null,
                'rq_qty' => $qty,
                'unit' => 'RQ',
                'gross_weight' => $netWeight,
                'net_weight' => $netWeight,
                'qty' => (float) $qty,
                'unit_price' => $unitPrice,
                'gst_rate' => (float) ($source['gst_rate'] ?? 0),
                'gst_type' => trim((string) ($source['gst_type'] ?? 'Exempted')) ?: 'Exempted',
                'tax_mode' => trim((string) ($source['tax_mode'] ?? 'Exclude GST')) ?: 'Exclude GST',
                'total_price' => round((float) $qty * $unitPrice, 2),
                'photo_path' => $source['photo_path'] ?? null,
                'category_name' => 'Fabric Rolls',
                'product_type' => 'Roll',
                'mrp' => null,
                'selling_price' => null,
                'purchase_date' => $purchaseDate,
                'expiry_date' => $expiryDate,
            ];
        }

        if ($section === 'garment_other') {
            return [
                'catalog_id' => null,
                'variant_id' => null,
                'section_type' => 'garment_other',
                'item_name' => $itemName ?: 'Replacement Supply',
                'item_code' => $itemCode,
                'hsn_code' => trim((string) ($source['hsn_code'] ?? '')),
                'specification' => trim((string) ($source['specification'] ?? $itemName)),
                'color' => $color !== '' ? $color : null,
                'pattern' => $pattern !== '' ? $pattern : null,
                'rq_qty' => 1,
                'unit' => trim((string) ($source['unit'] ?? 'Pieces')) ?: 'Pieces',
                'gross_weight' => null,
                'net_weight' => $netWeight > 0 ? $netWeight : null,
                'qty' => round($qty, 2),
                'unit_price' => $unitPrice,
                'gst_rate' => (float) ($source['gst_rate'] ?? 0),
                'gst_type' => trim((string) ($source['gst_type'] ?? 'Exempted')) ?: 'Exempted',
                'tax_mode' => trim((string) ($source['tax_mode'] ?? 'Exclude GST')) ?: 'Exclude GST',
                'total_price' => round($qty * $unitPrice, 2),
                'photo_path' => $source['photo_path'] ?? null,
                'category_name' => 'Garment Other Supplies',
                'product_type' => 'Supply / Trim',
                'mrp' => null,
                'selling_price' => null,
                'purchase_date' => $purchaseDate,
                'expiry_date' => $expiryDate,
            ];
        }

        // finished_goods: preserve or resolve matching variant
        $variantRow = $variantId > 0
            ? DB::fetch('SELECT * FROM variants WHERE id = ? AND concern_id = ?', [$variantId, $concernId])
            : null;
        $vAttrs = ($variantRow && !empty($variantRow['attributes']))
            ? (json_decode((string) $variantRow['attributes'], true) ?: [])
            : [];
        $size = trim((string) ($source['specification'] ?? ($variantRow['size'] ?? 'Free Size'))) ?: 'Free Size';
        $origColor = trim((string) ($source['color'] ?? ($vAttrs['color'] ?? '')));
        $finalColor = $color !== '' ? $color : $origColor;
        $sellingPrice = (float) ($source['selling_price'] ?? ($variantRow['price'] ?? $unitPrice));
        $mrp = (float) ($source['mrp'] ?? ($variantRow['mrp'] ?? $sellingPrice));
        $hsnCode = trim((string) ($source['hsn_code'] ?? ($vAttrs['hsn'] ?? '')));

        if ($variantRow) {
            $catalogId = $catalogId ?: (!empty($variantRow['catalog_id']) ? (int) $variantRow['catalog_id'] : null);
            $origPurchase = VariantService::normalizeOptionalDate(isset($variantRow['creation_date']) ? (string) $variantRow['creation_date'] : null);
            $origExpiry = VariantService::normalizeOptionalDate(isset($variantRow['expiry_date']) ? (string) $variantRow['expiry_date'] : null);
            $attrsChanged = strcasecmp($finalColor, $origColor) !== 0
                || strcasecmp($itemName, trim((string) ($variantRow['name'] ?? ''))) !== 0
                || $purchaseDate !== $origPurchase
                || $expiryDate !== $origExpiry;
            if ($attrsChanged) {
                $resolved = VariantService::findOrCreate($concernId, [
                    'catalog_id' => $catalogId,
                    'name' => $itemName,
                    'category_id' => !empty($variantRow['category_id']) ? (int) $variantRow['category_id'] : null,
                    'subcategory_id' => !empty($variantRow['subcategory_id']) ? (int) $variantRow['subcategory_id'] : null,
                    'sub_sub_category_id' => !empty($variantRow['sub_sub_category_id']) ? (int) $variantRow['sub_sub_category_id'] : null,
                    'size' => $size,
                    'color' => $finalColor,
                    'hsn_code' => $hsnCode,
                    'weight' => $netWeight,
                    'cost_price' => (float) ($variantRow['cost_price'] ?? $unitPrice),
                    'price' => $sellingPrice,
                    'mrp' => $mrp,
                    'creation_date' => $purchaseDate,
                    'expiry_date' => $expiryDate,
                    'allow_empty_creation_date' => true,
                    'custom_attributes' => is_array($vAttrs['custom_attributes'] ?? null) ? $vAttrs['custom_attributes'] : [],
                ]);
                $variantId = (int) $resolved['variant_id'];
                $itemCode = (string) $resolved['product_code'];
            } else {
                $itemCode = $itemCode ?: (string) ($variantRow['product_code'] ?? '');
            }
        }

        return [
            'catalog_id' => $catalogId,
            'variant_id' => $variantId ?: null,
            'section_type' => 'finished_goods',
            'item_name' => $itemName ?: 'Replacement Finished Garment',
            'item_code' => $itemCode,
            'hsn_code' => $hsnCode,
            'specification' => $size,
            'color' => $finalColor !== '' ? $finalColor : null,
            'pattern' => null,
            'rq_qty' => 1,
            'unit' => 'Pieces',
            'gross_weight' => null,
            'net_weight' => $netWeight,
            'qty' => round($qty, 2),
            'unit_price' => $sellingPrice > 0 ? $sellingPrice : $unitPrice,
            'gst_rate' => (float) ($source['gst_rate'] ?? 0),
            'gst_type' => trim((string) ($source['gst_type'] ?? 'Exempted')) ?: 'Exempted',
            'tax_mode' => trim((string) ($source['tax_mode'] ?? 'Exclude GST')) ?: 'Exclude GST',
            'total_price' => round($qty * ($sellingPrice > 0 ? $sellingPrice : $unitPrice), 2),
            'photo_path' => $source['photo_path'] ?? null,
            'category_name' => trim((string) ($source['category_name'] ?? 'Apparel Finished Goods')),
            'product_type' => trim((string) ($source['product_type'] ?? 'Individual Piece')),
            'mrp' => $mrp,
            'selling_price' => $sellingPrice,
            'purchase_date' => $purchaseDate,
            'expiry_date' => $expiryDate,
        ];
    }

    public static function recordQuarantineExchange(
        int $concernId,
        int $damageId,
        int $replacementProductId,
        ?float $replacementWeight,
        ?int $userId
    ): array {
        self::initTable();
        PurchaseStockItemOverrideService::initTable();
        RollRegistryService::ensureSpecsPopulated($concernId);

        if ($concernId <= 0 || $damageId <= 0 || $replacementProductId <= 0) {
            throw new RuntimeException('Select a valid quarantined item and replacement product.');
        }
        if ($replacementWeight !== null && (
            !is_finite($replacementWeight)
            || $replacementWeight <= 0
            || $replacementWeight >= 10000000000
        )) {
            throw new RuntimeException('Enter a valid replacement weight greater than zero.');
        }

        DB::beginTransaction();
        try {
            $record = DB::fetch(
                'SELECT * FROM purchase_damage_quarantine
                 WHERE id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );
            if (!$record || ($record['status'] ?? '') !== 'Quarantined') {
                throw new RuntimeException('This quarantine record is no longer available for exchange.');
            }
            if (!in_array($record['item_type'], ['rolls', 'garment_other'], true)) {
                throw new RuntimeException('Supplier exchange is available only for raw rolls and other garments.');
            }
            if ($record['item_type'] === 'rolls' && $replacementWeight === null) {
                throw new RuntimeException('Enter the total received weight for replacement rolls.');
            }
            if ($record['item_type'] === 'garment_other' && $replacementWeight !== null) {
                throw new RuntimeException('Replacement weight should be entered only for raw rolls.');
            }
            if (DB::fetch(
                'SELECT id FROM purchase_damage_exchanges
                 WHERE damage_id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            )) {
                throw new RuntimeException('A supplier exchange has already been recorded for this damage item.');
            }

            $replacement = self::adjustExchangeStock(
                $concernId,
                $replacementProductId,
                (string) $record['item_type'],
                (float) $record['qty'],
                $replacementWeight,
                null,
                null,
                $damageId,
                (float) $record['qty'],
                $userId,
                "Supplier exchange received for Purchase Damage {$record['damage_no']}"
            );
            self::insertExchangeRecord($damageId, $concernId, $replacement, $userId);
            DB::commit();

            return [
                'damage_no' => (string) $record['damage_no'],
                'qty' => (float) $record['qty'],
                'replacement_item_name' => (string) $replacement['replacement_item_name'],
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public static function updateQuarantineRecord(
        int $concernId,
        int $damageId,
        float $newQty,
        string $reason,
        string $notes,
        ?int $userId
    ): array {
        self::initTable();
        PurchaseStockItemOverrideService::initTable();
        RollRegistryService::ensureSpecsPopulated($concernId);

        if (!$concernId || !$damageId || !is_finite($newQty) || $newQty <= 0 || $newQty > 500) {
            throw new RuntimeException('Enter a valid quarantine quantity.');
        }
        if (trim($reason) === '' || strlen($reason) > 255 || strlen($notes) > 2000) {
            throw new RuntimeException('Enter a valid reason and notes within the allowed length.');
        }

        DB::beginTransaction();
        try {
            $record = DB::fetch(
                'SELECT * FROM purchase_damage_quarantine
                 WHERE id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );
            if (!$record || ($record['status'] ?? '') !== 'Quarantined') {
                throw new RuntimeException('This quarantine record is no longer available to edit.');
            }
            $exchange = DB::fetch(
                'SELECT * FROM purchase_damage_exchanges
                 WHERE damage_id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );

            $photoCount = (int) DB::fetchValue(
                'SELECT COUNT(*) FROM purchase_damage_quarantine_photos WHERE damage_id = ?',
                [$damageId]
            );
            if ($photoCount > 0) {
                if (abs($newQty - round($newQty)) > 0.000001) {
                    throw new RuntimeException('A whole-number quantity is required when each unit has its own damage image.');
                }
                if ($newQty > $photoCount) {
                    throw new RuntimeException('Add the missing unit images by recording the additional damaged quantity separately.');
                }
                if ($newQty < $photoCount) {
                    DB::query(
                        'DELETE FROM purchase_damage_quarantine_photos WHERE damage_id = ? AND unit_number > ?',
                        [$damageId, (int) round($newQty)]
                    );
                }
            }

            $oldQty = (float) $record['qty'];
            $unitWeight = $oldQty > 0 ? (float) $record['damaged_weight'] / $oldQty : 0.0;
            $unitLoss = $oldQty > 0 ? (float) $record['estimated_loss'] / $oldQty : 0.0;
            $newWeight = round($unitWeight * $newQty, 2);
            $newLoss = round($unitLoss * $newQty, 2);

            self::reconcileQuarantineStock($concernId, $record, $newQty, $newWeight, $newLoss, $userId);
            if ($exchange) {
                $oldExchangeQty = (float) $exchange['replacement_qty'];
                $oldExchangeWeight = (float) $exchange['replacement_weight'];
                $newExchangeQty = $newQty;
                $newExchangeWeight = $oldExchangeQty > 0
                    ? round($oldExchangeWeight * $newExchangeQty / $oldExchangeQty, 2)
                    : 0.0;
                $qtyDelta = $newExchangeQty - $oldExchangeQty;
                $weightDelta = $newExchangeWeight - $oldExchangeWeight;
                if (abs($qtyDelta) > 0.00001 || abs($weightDelta) > 0.00001) {
                    self::adjustExchangeStock(
                        $concernId,
                        (int) $exchange['replacement_purchase_bill_item_id'],
                        (string) $exchange['item_type'],
                        $qtyDelta,
                        $weightDelta,
                        (float) $exchange['replacement_unit_price'],
                        $exchange,
                        $damageId,
                        $newQty,
                        $userId,
                        "Purchase Damage {$record['damage_no']} exchange quantity adjustment"
                    );
                }
                DB::query(
                    'UPDATE purchase_damage_exchanges
                     SET replacement_qty = ?, replacement_weight = ?
                     WHERE damage_id = ? AND concern_id = ?',
                    [$newExchangeQty, $newExchangeWeight, $damageId, $concernId]
                );
            }

            DB::query(
                'UPDATE purchase_damage_quarantine
                 SET qty = ?, damaged_weight = ?, estimated_loss = ?, reason = ?, notes = ?
                 WHERE id = ? AND concern_id = ?',
                [
                    $newQty,
                    $newWeight,
                    $newLoss,
                    trim($reason),
                    trim($notes) !== '' ? trim($notes) : null,
                    $damageId,
                    $concernId,
                ]
            );
            $after = DB::fetch(
                'SELECT * FROM purchase_damage_quarantine WHERE id = ? AND concern_id = ?',
                [$damageId, $concernId]
            );
            DB::commit();

            return ['before' => $record, 'after' => $after];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public static function deleteQuarantineRecord(
        int $concernId,
        int $damageId,
        ?int $userId
    ): array {
        self::initTable();
        PurchaseStockItemOverrideService::initTable();
        RollRegistryService::ensureSpecsPopulated($concernId);

        if (!$concernId || !$damageId) {
            throw new RuntimeException('Select a valid quarantine record.');
        }

        DB::beginTransaction();
        try {
            $record = DB::fetch(
                'SELECT * FROM purchase_damage_quarantine
                 WHERE id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );
            if (!$record || ($record['status'] ?? '') !== 'Quarantined') {
                throw new RuntimeException('This quarantine record is no longer available to delete.');
            }

            self::reconcileQuarantineStock($concernId, $record, 0.0, 0.0, 0.0, $userId);
            $exchange = DB::fetch(
                'SELECT * FROM purchase_damage_exchanges
                 WHERE damage_id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );
            if ($exchange) {
                self::adjustExchangeStock(
                    $concernId,
                    (int) $exchange['replacement_purchase_bill_item_id'],
                    (string) $exchange['item_type'],
                    -(float) $exchange['replacement_qty'],
                    -(float) $exchange['replacement_weight'],
                    (float) $exchange['replacement_unit_price'],
                    $exchange,
                    $damageId,
                    0.0,
                    $userId,
                    "Purchase Damage {$record['damage_no']} deleted; reverse supplier exchange"
                );
            }
            DB::query(
                'DELETE FROM purchase_damage_quarantine WHERE id = ? AND concern_id = ?',
                [$damageId, $concernId]
            );
            DB::commit();

            return ['before' => $record];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    public static function writeOffQuarantineRecord(int $concernId, int $damageId, ?int $userId): array
    {
        self::initTable();
        if (!$concernId || !$damageId) {
            throw new RuntimeException('Select a valid quarantine record.');
        }

        DB::beginTransaction();
        try {
            $record = DB::fetch(
                'SELECT * FROM purchase_damage_quarantine
                 WHERE id = ? AND concern_id = ? FOR UPDATE',
                [$damageId, $concernId]
            );
            if (!$record || ($record['status'] ?? '') !== 'Quarantined') {
                throw new RuntimeException('This quarantine record is no longer available to delete.');
            }

            DB::query(
                "UPDATE purchase_damage_quarantine SET status = 'Deleted' WHERE id = ? AND concern_id = ?",
                [$damageId, $concernId]
            );
            $after = DB::fetch('SELECT * FROM purchase_damage_quarantine WHERE id = ?', [$damageId]);
            DB::commit();

            return ['before' => $record, 'after' => $after];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private static function reconcileQuarantineStock(
        int $concernId,
        array $record,
        float $newQty,
        float $newWeight,
        float $newLoss,
        ?int $userId
    ): void {
        $oldQty = (float) $record['qty'];
        $oldWeight = (float) $record['damaged_weight'];
        $oldLoss = (float) $record['estimated_loss'];

        if ($record['item_type'] === 'rolls') {
            [$sourceColor, $sourceDesign, $sourceSpecQty, $sourceSpecWeight, $sourcePurchaseDate] =
                self::rollSourceCoordinates($concernId, $record);
            $base = DB::fetch(
                'SELECT * FROM fabric_roll_specs
                 WHERE concern_id = ? AND color = ? AND design_name = ?
                   AND purchase_date = ? AND spec_qty = ? AND spec_weight = ? FOR UPDATE',
                [$concernId, $sourceColor, $sourceDesign, $sourcePurchaseDate, $sourceSpecQty, $sourceSpecWeight]
            );
            if (!$base) {
                throw new RuntimeException('The source fabric roll specification could not be found.');
            }
            $current = DB::fetch(
                'SELECT * FROM fabric_roll_spec_overrides
                 WHERE concern_id = ? AND source_color = ? AND source_design_name = ?
                   AND source_purchase_date = ? AND source_spec_qty = ? AND source_spec_weight = ? FOR UPDATE',
                [$concernId, $sourceColor, $sourceDesign, $sourcePurchaseDate, $sourceSpecQty, $sourceSpecWeight]
            ) ?: $base;

            $qtyDelta = $newQty - $oldQty;
            if ($qtyDelta > 0 && (float) $current['qty'] < $qtyDelta) {
                throw new RuntimeException('The remaining fabric roll stock is too low for this quantity.');
            }
            // syncSpecs() already reconciles purchase_damage_quarantine against fabric_roll_specs;
            // only update non-adjustment fields if an override row already exists.
            if (!empty($current['id']) && $current !== $base) {
                DB::query(
                    'UPDATE fabric_roll_spec_overrides
                     SET qty = ?, net_weight = ?, total_value = ?, updated_at = NOW()
                     WHERE id = ?',
                    [
                        max(0.0, (float) $current['qty'] - $qtyDelta),
                        max(0.0, (float) $current['net_weight'] - ($newWeight - $oldWeight)),
                        max(0.0, (float) $current['total_value'] - ($newLoss - $oldLoss)),
                        (int)$current['id'],
                    ]
                );
            }

            if (empty($record['roll_source_color']) || empty($record['roll_source_design_name'])) {
                DB::query(
                    'UPDATE purchase_damage_quarantine
                     SET roll_source_color = ?, roll_source_design_name = ?
                     WHERE id = ? AND concern_id = ?',
                    [$sourceColor, $sourceDesign, $record['id'], $concernId]
                );
            }
            return;
        }

        if ($record['item_type'] === 'garment_other') {
            $source = DB::fetch(
                "SELECT pbi.*, pb.inward_status AS bill_inward_status
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 WHERE pbi.id = ? AND pbi.concern_id = ? AND pbi.section_type = 'garment_other'
                 FOR UPDATE",
                [$record['purchase_bill_item_id'], $concernId]
            );
            if (!$source) {
                throw new RuntimeException('The source garment supply could not be found.');
            }
            $source = PurchaseStockItemOverrideService::applyToItems([$source])[0];
            $otherDamagedQty = (float) DB::fetchValue(
                "SELECT COALESCE(SUM(qty), 0)
                 FROM purchase_damage_quarantine
                 WHERE concern_id = ? AND purchase_bill_item_id = ? AND item_type = 'garment_other' AND id <> ?",
                [$concernId, $record['purchase_bill_item_id'], $record['id']]
            );
            if ($newQty > max(0.0, (float) $source['qty'] - $otherDamagedQty)) {
                throw new RuntimeException('The revised quantity exceeds the available supply stock.');
            }
            return;
        }

        if ($record['item_type'] === 'finished_goods') {
            $variantId = (int) $record['variant_id'];
            $purchasedQty = (float) DB::fetchValue(
                "SELECT COALESCE(SUM(COALESCE(stock_override.qty, pbi.qty)), 0)
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN purchase_stock_item_overrides stock_override
                   ON stock_override.concern_id = pbi.concern_id
                  AND stock_override.purchase_bill_item_id = pbi.id
                  AND stock_override.section_type = pbi.section_type
                 WHERE pbi.concern_id = ? AND pbi.variant_id = ? AND pbi.section_type = 'finished_goods'
                   AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'",
                [$concernId, $variantId]
            );
            $otherDamagedQty = (float) DB::fetchValue(
                "SELECT COALESCE(SUM(qty), 0)
                 FROM purchase_damage_quarantine
                 WHERE concern_id = ? AND variant_id = ? AND item_type = 'finished_goods' AND id <> ?",
                [$concernId, $variantId, $record['id']]
            );
            if ($newQty > max(0.0, $purchasedQty - $otherDamagedQty)) {
                throw new RuntimeException('The revised quantity exceeds the available purchased quantity.');
            }

            $qtyDelta = $newQty - $oldQty;
            if (abs($qtyDelta) > 0.00001) {
                StockService::move(
                    $concernId,
                    $variantId,
                    $record['location'] ?: 'Main Store',
                    $qtyDelta < 0 ? abs($qtyDelta) : 0.0,
                    $qtyDelta > 0 ? $qtyDelta : 0.0,
                    'Purchase Damage Correction',
                    (int) $record['id'],
                    "Purchase Damage {$record['damage_no']} quantity adjustment",
                    $userId
                );
            }
            return;
        }

        throw new RuntimeException('This quarantine item type cannot be edited.');
    }

    private static function rollSourceCoordinates(int $concernId, array $record): array
    {
        $purchaseBillItemId = (int)($record['purchase_bill_item_id'] ?? 0);
        if ($purchaseBillItemId > 0) {
            $item = DB::fetch(
                "SELECT pbi.*, pb.inward_status AS bill_inward_status
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 WHERE pbi.id = ? AND pbi.concern_id = ? AND pbi.section_type = 'rolls'",
                [$purchaseBillItemId, $concernId]
            );
            if ($item) {
                $item = PurchaseStockItemOverrideService::applyToItems([$item])[0];
                $sourceColor = strtoupper(trim((string)($item['color'] ?? ''))) ?: 'STANDARD';
                $sourceDesign = strtoupper(trim((string)($item['pattern'] ?: $item['item_name'])));
                $sourceSpecQty = (float)($item['rq_qty'] ?? 0);
                if ($sourceSpecQty <= 0) {
                    $sourceSpecQty = (float)($item['qty'] ?? 0);
                }
                $sourceSpecWeight = (float)($item['net_weight'] ?? $item['gross_weight'] ?? 0);
                $sourcePurchaseDate = trim((string)($item['purchase_date'] ?? '')) ?: RollRegistryService::NO_PURCHASE_DATE;
                return [$sourceColor, $sourceDesign, round($sourceSpecQty, 2), round($sourceSpecWeight, 2), $sourcePurchaseDate];
            }
        }

        $sourceColor = strtoupper(trim((string)($record['roll_source_color'] ?? '')));
        $sourceDesign = strtoupper(trim((string)($record['roll_source_design_name'] ?? '')));
        if ($sourceColor !== '' && $sourceDesign !== '') {
            $sourceRows = DB::fetchAll(
                'SELECT color, design_name, purchase_date, spec_qty, spec_weight
                 FROM fabric_roll_specs
                 WHERE concern_id = ? AND color = ? AND design_name = ?',
                [$concernId, $sourceColor, $sourceDesign]
            );
            if (count($sourceRows) === 1) {
                $source = $sourceRows[0];
                return [
                    $sourceColor,
                    $sourceDesign,
                    (float)$source['spec_qty'],
                    (float)$source['spec_weight'],
                    (string)$source['purchase_date'],
                ];
            }
            if (count($sourceRows) > 1) {
                throw new RuntimeException('This older damage record matches multiple purchase-date stock groups. No stock was changed.');
            }
        }

        $items = DB::fetchAll(
            "SELECT pbi.*
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             WHERE pbi.concern_id = ? AND pbi.section_type = 'rolls'
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
             ORDER BY pbi.id ASC",
            [$concernId]
        );
        $items = PurchaseStockItemOverrideService::applyToItems($items);
        foreach ($items as $item) {
            if (self::tagForPurchaseItem($item) !== strtoupper(trim((string) $record['tag_code']))) {
                continue;
            }
            $sourceColor = strtoupper(trim((string) $item['color']));
            $sourceDesign = strtoupper(trim((string) ($item['pattern'] ?: $item['item_name'])));
            if ($sourceColor === '' || $sourceDesign === '') {
                break;
            }
            $sourceSpecQty = (float)($item['rq_qty'] ?? 0);
            if ($sourceSpecQty <= 0) {
                $sourceSpecQty = (float)($item['qty'] ?? 0);
            }
            $sourceSpecWeight = (float)($item['net_weight'] ?? $item['gross_weight'] ?? 0);
            $sourcePurchaseDate = trim((string)($item['purchase_date'] ?? '')) ?: RollRegistryService::NO_PURCHASE_DATE;
            return [
                $sourceColor,
                $sourceDesign,
                round($sourceSpecQty, 2),
                round($sourceSpecWeight, 2),
                $sourcePurchaseDate,
            ];
        }

        throw new RuntimeException('Could not map this older roll quarantine record to its source stock. No stock was changed.');
    }

    private static function rollSourceKey(
        string $color,
        string $design,
        float $specQty,
        float $specWeight,
        string $purchaseDate
    ): string {
        return strtoupper(trim($color)) . "\0"
            . strtoupper(trim($design)) . "\0"
            . number_format(round($specQty, 2), 2, '.', '') . "\0"
            . number_format(round($specWeight, 2), 2, '.', '') . "\0"
            . (trim($purchaseDate) ?: RollRegistryService::NO_PURCHASE_DATE);
    }

    private static function tagForPurchaseItem(array $item): string
    {
        $section = $item['section_type'];
        if ($section === 'rolls' || $section === 'garment_other') {
            $design = trim((string)($item['pattern'] ?? ''))
                ?: trim((string)($item['specification'] ?? ''))
                ?: ($section === 'rolls' ? 'PLAIN' : 'STANDARD');
            return QrService::generateTagCode(
                $item['item_name'] ?: ($section === 'rolls' ? 'Fabric' : 'Trims'),
                $item['color'] ?? '',
                $design,
                (string) $item['id']
            );
        }

        return QrService::generateTagCode(
            $item['variant_name'] ?: ($item['item_name'] ?: 'Garment'),
            $item['color'] ?? '',
            $item['specification'] ?? '',
            (string) $item['id']
        );
    }

    private static function insertDamagePhotoRows(int $damageId, array $photoUrls): void
    {
        foreach (array_values($photoUrls) as $index => $photoUrl) {
            DB::query(
                'INSERT INTO purchase_damage_quarantine_photos (damage_id, unit_number, photo_url) VALUES (?, ?, ?)',
                [$damageId, $index + 1, $photoUrl]
            );
        }
    }

    private static function insertQuarantineRow(
        int $concernId,
        string $damageNo,
        array $item,
        ?int $purchaseBillItemId,
        ?int $variantId,
        float $qty,
        float $weight,
        float $loss,
        string $reason,
        string $notes,
        ?int $userId,
        ?string $supplierName = null,
        ?string $photoUrl = null
    ): int {
        DB::query(
            "INSERT INTO purchase_damage_quarantine
             (concern_id, damage_no, item_type, purchase_bill_item_id, variant_id, supplier_name,
              item_name, item_code, tag_code, roll_source_color, roll_source_design_name, qty, damaged_weight, estimated_loss, location,
              reason, notes, photo_url, status, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Main Store', ?, ?, ?, 'Quarantined', ?, NOW())",
            [
                $concernId,
                $damageNo,
                $item['item_type'],
                $purchaseBillItemId,
                $variantId,
                $supplierName ?? ($item['supplier_name'] ?? ''),
                $item['item_name'],
                $item['item_code'],
                $item['tag_code'],
                $item['roll_row']['source_color'] ?? null,
                $item['roll_row']['source_design_name'] ?? null,
                $qty,
                $weight,
                $loss,
                $reason,
                $notes !== '' ? $notes : null,
                $photoUrl,
                $userId,
            ]
        );
        return (int) DB::lastInsertId();
    }
}
