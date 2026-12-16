<?php
// app/controllers/InwardController.php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Services\StockService;
use App\Services\DamageService;
use App\Services\WarehouseService;
use App\Services\NumberSeries;
use App\Services\QrService;
use App\Services\AssetTransferSchema;
use App\Models\Inward;
use Exception;

class InwardController extends Controller {
    private static bool $schemaEnsured = false;

    protected function ensureSchema(): void {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('inward_v2')) {
            self::$schemaEnsured = true;
            AssetTransferSchema::ensure();
            return;
        }

        try {
            AssetTransferSchema::ensure();
            // Ensure production_units exists
            DB::query("
                CREATE TABLE IF NOT EXISTS `production_units` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `concern_id` INT NOT NULL DEFAULT 1,
                    `code` VARCHAR(50) UNIQUE NOT NULL,
                    `name` VARCHAR(150) NOT NULL,
                    `location` VARCHAR(255) NULL,
                    `manager_id` INT NULL,
                    `manager_name` VARCHAR(150) NULL,
                    `capacity_per_day` INT DEFAULT 0,
                    `is_active` TINYINT(1) DEFAULT 1,
                    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_pu_concern` (`concern_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            // Seed default unit if empty
            $unitCount = (int)DB::fetchValue("SELECT COUNT(*) FROM `production_units`");
            if ($unitCount === 0) {
                $concerns = DB::fetchAll("SELECT id, name, code FROM `concerns` WHERE status = 'active'");
                foreach ($concerns as $c) {
                    $uCode = 'PU-' . strtoupper(str_replace(' ', '', $c['code'] ?? '01'));
                    DB::query("INSERT INTO `production_units` (`concern_id`, `code`, `name`, `location`, `capacity_per_day`, `is_active`) VALUES (?, ?, ?, 'Main Facility', 500, 1)", [$c['id'], $uCode, $c['name'] . ' Production Unit 1']);
                }
            }

            // Ensure production_outward_batches exists
            DB::query("
                CREATE TABLE IF NOT EXISTS `production_outward_batches` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `concern_id` INT NOT NULL DEFAULT 1,
                    `outward_id` INT NOT NULL,
                    `batch_id` INT NOT NULL,
                    `cartons_count` INT DEFAULT 0,
                    `pieces_count` DECIMAL(12,2) DEFAULT 0.00,
                    `notes` VARCHAR(255) NULL,
                    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_pob_outward` (`outward_id`),
                    INDEX `idx_pob_batch` (`batch_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $inCols = array_column(DB::fetchAll("DESCRIBE `inwards`"), 'Field');
            if (!in_array('production_unit_id', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `production_unit_id` INT NULL AFTER `concern_id`");
            }
            if (!in_array('grn_number', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `grn_number` VARCHAR(50) NULL AFTER `inward_no`");
            }
            if (!in_array('vehicle_number', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `vehicle_number` VARCHAR(50) NULL AFTER `location`");
            }
            if (!in_array('status', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `status` VARCHAR(50) DEFAULT 'VERIFIED' AFTER `remarks`");
            }
            if (!in_array('outward_id', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `outward_id` INT NULL AFTER `purchase_bill_id`");
            }
            if (!in_array('from_concern_id', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `from_concern_id` INT NULL AFTER `outward_id`");
            }
            if (!in_array('inward_type', $inCols)) {
                DB::query("ALTER TABLE `inwards` ADD COLUMN `inward_type` ENUM('purchase', 'transfer') NOT NULL DEFAULT 'purchase' AFTER `from_concern_id`");
            }

            $inItemCols = array_column(DB::fetchAll("DESCRIBE `inward_items`"), 'Field');
            if (!in_array('inward_id', $inItemCols, true)) {
                DB::query("ALTER TABLE `inward_items` ADD COLUMN `inward_id` INT NULL AFTER `concern_id`");
                DB::query("ALTER TABLE `inward_items` ADD INDEX `idx_ini_inward` (`inward_id`)");
            }
            if (!in_array('accepted_qty', $inItemCols)) {
                DB::query("ALTER TABLE `inward_items` ADD COLUMN `accepted_qty` DECIMAL(12,2) DEFAULT 0.00 AFTER `qty`");
            }
            if (!in_array('rejected_qty', $inItemCols)) {
                DB::query("ALTER TABLE `inward_items` ADD COLUMN `rejected_qty` DECIMAL(12,2) DEFAULT 0.00 AFTER `accepted_qty`");
            }
            if (!in_array('rejection_reason', $inItemCols)) {
                DB::query("ALTER TABLE `inward_items` ADD COLUMN `rejection_reason` VARCHAR(255) NULL AFTER `rejected_qty`");
            }

            $outCols = array_column(DB::fetchAll("DESCRIBE `outwards`"), 'Field');
            if (!in_array('transfer_type', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `transfer_type` ENUM('customer', 'concern') NOT NULL DEFAULT 'customer' AFTER `customer_id`");
            }
            if (!in_array('destination_concern_id', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `destination_concern_id` INT NULL AFTER `transfer_type`");
            }
            if (!in_array('damage_transfer', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `damage_transfer` TINYINT(1) NOT NULL DEFAULT 0 AFTER `destination_concern_id`");
            }
            if (!in_array('damage_photo_url', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `damage_transfer`");
            }
            $outwardItemCols = array_column(DB::fetchAll("DESCRIBE `outward_items`"), 'Field');
            if (!in_array('damage_photo_url', $outwardItemCols, true)) {
                DB::query("ALTER TABLE `outward_items` ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `qty`");
            }
            if (!in_array('gate_pass_no', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `gate_pass_no` VARCHAR(50) NULL AFTER `lr_number`");
            }
            if (!in_array('vehicle_number', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `vehicle_number` VARCHAR(100) NULL AFTER `warehouse_id`");
            }
            if (!in_array('driver_name', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `driver_name` VARCHAR(150) NULL AFTER `vehicle_number`");
            }
            if (!in_array('transporter_name', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `transporter_name` VARCHAR(150) NULL AFTER `driver_contact`");
            }
            if (!in_array('lr_number', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `lr_number` VARCHAR(100) NULL AFTER `transporter_name`");
            }
            if (!in_array('dispatched_at', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `dispatched_at` DATETIME NULL AFTER `status`");
            }
            if (!in_array('received_at', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `received_at` DATETIME NULL AFTER `dispatched_at`");
            }
            if (!in_array('cutting_id', $outCols)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `cutting_id` INT NULL AFTER `destination_concern_id`");
            }
            if (!in_array('inward_authorized_path', $outCols, true)) {
                DB::query("ALTER TABLE `outwards` ADD COLUMN `inward_authorized_path` VARCHAR(255) NULL");
            }

            $cutCols = array_column(DB::fetchAll("DESCRIBE `cutting_logs`"), 'Field');
            if (!in_array('inward_source_outward_id', $cutCols)) {
                DB::query("ALTER TABLE `cutting_logs` ADD COLUMN `inward_source_outward_id` INT NULL");
            }

            self::$schemaEnsured = true;
            \App\Core\SchemaGuard::markReady('inward_v2');
        } catch (\Throwable $e) {
            // Ignore if columns exist
        }
    }

    public function index(): void {
        $this->ensureSchema();
        $cid = Auth::concernId();
        $selectedCid = !empty($_GET['concern_id']) ? (int)$_GET['concern_id'] : $cid;
        $activeScopeCid = $cid ?: $selectedCid;

        $currentConcern = null;
        if ($activeScopeCid) {
            $currentConcern = DB::fetch("SELECT id, name, code FROM concerns WHERE id = ?", [$activeScopeCid]);
        }

        // 1. Fetch only Outward Dispatches sent to this concern (STRICT RESTRICTION: destination_concern_id)
        $scopeWhere = "";
        $batchParams = [];
        if ($activeScopeCid) {
            // Cross-concern handshake: dispatches sent explicitly to this concern OR matching warehouse destination
            $scopeWhere = "WHERE (o.destination_concern_id = ? OR (o.destination_concern_id IS NULL AND (b.warehouse_id = ? OR o.warehouse_id = ?)))";
            $batchParams[] = $activeScopeCid;
            $batchParams[] = $activeScopeCid;
            $batchParams[] = $activeScopeCid;
        } else {
            // Super Admin consolidated view: show concern transfers
            $scopeWhere = "WHERE (o.destination_concern_id IS NOT NULL OR b.warehouse_id IS NOT NULL)";
        }

        $batchSql = "
            SELECT o.id AS outward_id,
                   o.outward_no,
                   o.inward_authorized_path,
                   o.gate_pass_no,
                   o.vehicle_number,
                   o.driver_name,
                   o.driver_contact,
                   o.transporter_name,
                   o.outward_date,
                   o.location,
                   o.warehouse_name,
                   o.notes,
                   o.created_at,
                   o.status AS outward_status,
                   o.destination_concern_id,
                   o.damage_photo_url,
                   (SELECT GROUP_CONCAT(DISTINCT NULLIF(oi_photo.damage_photo_url, '') SEPARATOR '||')
                    FROM outward_items oi_photo
                    WHERE oi_photo.outward_id = o.id AND oi_photo.damage_photo_url IS NOT NULL) AS damage_item_photo_urls,
                   COALESCE(o.cutting_id, 0) AS cutting_id,
                   cl_src.batch_no AS cutting_batch_no,
                   cl_src.cutting_name AS cutting_name,
                   (SELECT cl_dst.id FROM cutting_logs cl_dst WHERE cl_dst.inward_source_outward_id = o.id LIMIT 1) AS received_cutting_id,
                   COALESCE(o.damage_transfer, 0) AS damage_transfer,
                   coalesce(pob.cartons_count, b.total_boxes, 1) AS total_boxes,
                   coalesce(oat.asset_names, (SELECT v2.name FROM outward_items oi2 JOIN variants v2 ON oi2.variant_id = v2.id WHERE oi2.outward_id = o.id LIMIT 1), cl_src.cutting_name, 'Garments') AS product_name,
                   coalesce(src_con.name, '—') AS source_concern_name,
                   coalesce(src_con.code, '') AS source_concern_code,
                   coalesce(dest_con.name, o.warehouse_name, 'Warehouse') AS dest_warehouse_name,
                   coalesce(dest_con.code, 'WH-01') AS dest_warehouse_code,
                   coalesce(NULLIF((SELECT sum(oi.qty) FROM outward_items oi WHERE oi.outward_id = o.id), 0), pob.pieces_count, b.batch_qty, cl_src.cut_pieces, oat.asset_count, 0) AS total_qty,
                   coalesce((SELECT sum(ii.accepted_qty)
                             FROM inwards inw
                             JOIN inward_items ii ON inw.id = ii.inward_id
                             WHERE inw.outward_id = o.id
                               AND inw.concern_id = o.destination_concern_id), oat.asset_received_count, 0) AS credited_qty,
                   coalesce((SELECT sum(ii.rejected_qty)
                              FROM inwards inw
                              JOIN inward_items ii ON inw.id = ii.inward_id
                              WHERE inw.outward_id = o.id
                                AND inw.concern_id = o.destination_concern_id), 0) AS damaged_qty,
                   coalesce((SELECT sum(ii.accepted_qty + ii.rejected_qty)
                              FROM inwards inw
                              JOIN inward_items ii ON inw.id = ii.inward_id
                              WHERE inw.outward_id = o.id
                                AND inw.concern_id = o.destination_concern_id), oat.asset_received_count, 0) AS received_qty,
                   (SELECT inw.id
                    FROM inwards inw
                    WHERE inw.outward_id = o.id
                    ORDER BY inw.id DESC
                    LIMIT 1) AS received_inward_id,
                   coalesce(oat.asset_count, 0) AS asset_count,
                   oat.asset_codes AS asset_codes,
                   coalesce(oat.asset_received_count, 0) AS asset_received_count
            FROM outwards o
            LEFT JOIN (
                SELECT outward_id,
                       MIN(batch_id) AS batch_id,
                       SUM(cartons_count) AS cartons_count,
                       SUM(pieces_count) AS pieces_count
                FROM production_outward_batches
                GROUP BY outward_id
            ) pob ON o.id = pob.outward_id
            LEFT JOIN (
                SELECT oai.outward_id,
                       COALESCE(SUM(COALESCE(oai.qty, 1)), 0) AS asset_count,
                       GROUP_CONCAT(a.name ORDER BY a.id SEPARATOR ', ') AS asset_names,
                       GROUP_CONCAT(a.asset_code ORDER BY a.id SEPARATOR ', ') AS asset_codes,
                       COALESCE(SUM(CASE WHEN iai.id IS NOT NULL THEN COALESCE(iai.qty, COALESCE(oai.qty, 1)) ELSE 0 END), 0) AS asset_received_count
                FROM outward_asset_items oai
                JOIN assets a ON a.id = oai.asset_id
                LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                GROUP BY oai.outward_id
            ) oat ON oat.outward_id = o.id
            LEFT JOIN batches b ON pob.batch_id = b.id
            LEFT JOIN production_programs pp ON b.program_id = pp.id
            LEFT JOIN cutting_logs cl_src ON o.cutting_id = cl_src.id
            LEFT JOIN production_units pu ON o.production_unit_id = pu.id
            LEFT JOIN concerns src_con ON o.concern_id = src_con.id
            LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
            {$scopeWhere}
            ORDER BY o.id DESC
        ";
        $inwardBatches = DB::fetchAll($batchSql, $batchParams);

        $assetOutwardIds = [];
        foreach ($inwardBatches as $batch) {
            if ((int)$batch['asset_count'] > 0) {
                $assetOutwardIds[] = (int)$batch['outward_id'];
            }
        }
        $assetItemsByOutward = [];
        if ($assetOutwardIds) {
            $assetPlaceholders = implode(', ', array_fill(0, count($assetOutwardIds), '?'));
            $assetItems = DB::fetchAll(
                "SELECT oai.outward_id, COALESCE(oai.qty, 1) AS qty, oai.unit_codes, oai.is_partial,
                        a.id, a.name, a.asset_code, a.category, a.location,
                        COALESCE(NULLIF(a.label_concern_name, ''), src_c.name, c.name) AS concern_name
                 FROM outward_asset_items oai
                 JOIN assets a ON a.id = oai.asset_id
                 LEFT JOIN concerns src_c ON src_c.id = oai.asset_source_concern_id
                 LEFT JOIN concerns c ON c.id = a.concern_id
                 WHERE oai.outward_id IN ({$assetPlaceholders})
                 ORDER BY oai.outward_id, a.id",
                $assetOutwardIds
            );
            foreach ($assetItems as $assetItem) {
                $decodedUnits = json_decode((string)($assetItem['unit_codes'] ?? ''), true);
                if (is_array($decodedUnits) && !empty($decodedUnits)) {
                    foreach ($decodedUnits as $uCode) {
                        $rowItem = $assetItem;
                        $rowItem['unit_label_code'] = (string)$uCode;
                        $assetItemsByOutward[(int)$assetItem['outward_id']][] = $rowItem;
                    }
                } else {
                    $q = max(1, (int)($assetItem['qty'] ?? 1));
                    for ($u = 1; $u <= $q; $u++) {
                        $rowItem = $assetItem;
                        $rowItem['unit_label_code'] = (string)$assetItem['asset_code'] . " - {$u}/{$q}";
                        $assetItemsByOutward[(int)$assetItem['outward_id']][] = $rowItem;
                    }
                }
            }
        }

        // Compute row-level status and stats
        $awaitingBatchesCount = 0;
        $pendingPcsSum = 0;
        $receivedBatchesCount = 0;
        $warehouseStockPcsSum = 0;
        $totalDispatchesCount = count($inwardBatches);
        $totalDispatchedPcsSum = 0;

        foreach ($inwardBatches as &$batch) {
            $batch['asset_items'] = $assetItemsByOutward[(int)$batch['outward_id']] ?? [];
            $dispQty = (float)$batch['total_qty'];
            $credQty = (float)$batch['credited_qty'];
            $receivedQty = (float)$batch['received_qty'];
            $damagedQty = (float)$batch['damaged_qty'];
            $batch['asset_transfer'] = (int)$batch['asset_count'] > 0;

            $totalDispatchedPcsSum += $dispQty;

            if ($batch['asset_transfer']) {
                $shortQty = max(0, $dispQty - $receivedQty);
                $batch['short_qty'] = $shortQty;
                if ($shortQty > 0) {
                    $awaitingBatchesCount++;
                    $pendingPcsSum += $shortQty;
                    $batch['status_badge'] = 'awaiting';
                    $batch['status_label'] = 'Awaiting Asset Inward';
                } else {
                    $receivedBatchesCount++;
                    $batch['status_badge'] = 'completed';
                    $batch['status_label'] = 'Assets Restocked';
                }
                continue;
            }

            if (!empty($batch['cutting_id'])) {
                if (!empty($batch['received_cutting_id'])) {
                    $batch['short_qty'] = 0;
                    $receivedBatchesCount++;
                    $warehouseStockPcsSum += $dispQty;
                    $batch['status_badge'] = 'completed';
                    $batch['status_label'] = 'Received in Cutting';
                } else {
                    $batch['short_qty'] = $dispQty;
                    $awaitingBatchesCount++;
                    $pendingPcsSum += $dispQty;
                    $batch['status_badge'] = 'awaiting';
                    $batch['status_label'] = "Awaiting Cutting Inward ({$dispQty} pcs)";
                }
                continue;
            }

            $shortQty = max(0, $dispQty - $receivedQty);
            $batch['short_qty'] = $shortQty;

            if ($receivedQty > 0) {
                $receivedBatchesCount++;
                $warehouseStockPcsSum += $credQty;
            }

            if ($shortQty > 0) {
                $pendingPcsSum += $shortQty;
                if ($credQty == 0) {
                    $awaitingBatchesCount++;
                    $batch['status_badge'] = 'awaiting';
                    $batch['status_label'] = "Awaiting Scan ({$dispQty} Pending)";
                } else {
                    $batch['status_badge'] = 'partial';
                    $batch['status_label'] = "Partial ({$shortQty} Short)";
                }
            } else {
                $batch['status_badge'] = 'completed';
                $batch['status_label'] = $damagedQty > 0
                    ? "Received; {$damagedQty} Quarantined"
                    : 'Credited & Intact';
            }
        }
        unset($batch);

        $allConcerns = DB::fetchAll("SELECT id, name, code FROM concerns WHERE status = 'active' ORDER BY name ASC");

        $unitSql = "SELECT id, name, code FROM production_units WHERE is_active = 1";
        $unitParams = [];
        if ($activeScopeCid) {
            $unitSql .= " AND concern_id = ?";
            $unitParams[] = $activeScopeCid;
        }
        $unitSql .= " ORDER BY name ASC";
        $productionUnits = DB::fetchAll($unitSql, $unitParams);

        $forceDeleteConfirm = $_SESSION['_inward_force_delete_confirm'] ?? null;
        unset($_SESSION['_inward_force_delete_confirm']);

        $docHistoryMap = [];
        try {
            if (DB::fetchValue("SHOW TABLES LIKE 'dispatch_doc_history'")) {
                $histRows = DB::fetchAll(
                    "SELECT h.outward_id, h.old_url, h.new_url, h.reason, h.created_at, COALESCE(u.name, 'System') AS changed_by_name
                     FROM dispatch_doc_history h
                     LEFT JOIN users u ON u.id = h.changed_by
                     WHERE h.doc_type = 'inward_authorized'
                     ORDER BY h.id DESC"
                );
                foreach ($histRows as $hr) {
                    $docHistoryMap[(string) $hr['outward_id']][] = $hr;
                }
            }
        } catch (\Throwable $e) {
        }

        $this->render('concern/inward', [
            'docHistoryMap' => $docHistoryMap,
            'pageTitle'              => 'Inward',
            'currentModule'          => 'inward',
            'inwardBatches'          => $inwardBatches,
            'awaitingBatchesCount'   => $awaitingBatchesCount,
            'pendingPcsSum'          => $pendingPcsSum,
            'receivedBatchesCount'   => $receivedBatchesCount,
            'warehouseStockPcsSum'   => $warehouseStockPcsSum,
            'totalDispatchesCount'   => $totalDispatchesCount,
            'totalDispatchedPcsSum'  => $totalDispatchedPcsSum,
            'pendingTransfers'       => $inwardBatches,
            'allConcerns'            => $allConcerns,
            'productionUnits'        => $productionUnits,
            'selectedCid'            => $activeScopeCid,
            'currentConcern'         => $currentConcern,
            'forceDeleteConfirm'     => $forceDeleteConfirm,
        ]);
    }

    public function receiveAssetTransfer(): void {
        $this->validateCsrf();
        $this->ensureSchema();
        $outwardId = (int)($_POST['outward_id'] ?? 0);
        $authConcernId = Auth::concernId();
        $postedConcernId = (int)($_POST['destination_concern_id'] ?? 0);
        $destinationConcernId = Auth::isSuperAdmin()
            ? ($postedConcernId ?: (int)($authConcernId ?? 0))
            : (int)($authConcernId ?? 0);
        if ($outwardId <= 0 || !$destinationConcernId) {
            $this->flash('error', 'Select a destination concern and a valid outward transfer.');
            $this->redirect('/m/inward');
            return;
        }
        if (!Auth::isSuperAdmin() && $authConcernId && $postedConcernId > 0 && $postedConcernId !== $authConcernId) {
            $this->flash('error', 'You can only receive assets into your assigned concern.');
            $this->redirect('/m/inward');
            return;
        }

        try {
            DB::beginTransaction();
            $outward = DB::fetch(
                "SELECT id, concern_id, destination_concern_id, outward_no
                 FROM outwards
                 WHERE id = ? AND transfer_type = 'concern'
                 FOR UPDATE",
                [$outwardId]
            );
            if (!$outward || (int)$outward['destination_concern_id'] !== $destinationConcernId) {
                throw new Exception('This asset outward is not assigned to the active destination concern.');
            }

            $items = DB::fetchAll(
                "SELECT oai.id AS outward_asset_item_id, oai.asset_id, oai.asset_source_concern_id,
                        COALESCE(oai.qty, 1) AS qty, oai.unit_codes, COALESCE(oai.is_partial, 0) AS is_partial,
                        a.asset_code, a.label_concern_name, a.name, a.category, a.purchase_date, a.purchase_cost, a.current_value,
                        a.location, a.notes, a.quantity AS source_qty, a.concern_id AS current_concern_id,
                        iai.id AS received_item_id
                 FROM outward_asset_items oai
                 JOIN assets a ON a.id = oai.asset_id
                 LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                 WHERE oai.outward_id = ?
                 ORDER BY oai.id
                 FOR UPDATE",
                [$outwardId]
            );
            $pendingItems = array_values(array_filter(
                $items,
                static fn(array $item): bool => empty($item['received_item_id'])
            ));
            if (!$pendingItems) {
                throw new Exception('This asset transfer has already been received or contains no assets.');
            }

            foreach ($pendingItems as $item) {
                $previousConcernId = $item['asset_source_concern_id'] === null ? null : (int)$item['asset_source_concern_id'];
                $currentConcernId = $item['current_concern_id'] === null ? null : (int)$item['current_concern_id'];
                if ($currentConcernId !== $previousConcernId) {
                    throw new Exception("Asset {$item['asset_code']} assignment changed after dispatch; verify the transfer before receiving.");
                }
            }

            $inwardNo = \App\Services\DocumentNumberService::generate('INWARD_ASSET', $destinationConcernId, 'INW-AST');
            DB::query(
                "INSERT INTO inwards
                    (concern_id, outward_id, from_concern_id, inward_type, inward_no, inward_date,
                     vehicle_number, status, remarks, created_by)
                 SELECT ?, id, concern_id, 'transfer', ?, CURDATE(), vehicle_number, 'VERIFIED', ?, ?
                 FROM outwards WHERE id = ?",
                [
                    $destinationConcernId,
                    $inwardNo,
                    "Fixed asset inward for outward {$outward['outward_no']}",
                    Auth::id(),
                    $outwardId,
                ]
            );
            $inwardId = (int)DB::lastInsertId();

            $hasUnitTable = (bool)DB::fetchValue("SHOW TABLES LIKE 'asset_unit_assignments'");
            $hasLedgerTable = (bool)DB::fetchValue("SHOW TABLES LIKE 'asset_ledger'");
            $receivedUnitsTotal = 0;

            foreach ($pendingItems as $item) {
                $recvQty = max(1, (int)($item['qty'] ?? 1));
                $unitCodesJson = $item['unit_codes'] ?: null;
                $isPartial = !empty($item['is_partial']);
                $receivedUnitsTotal += $recvQty;

                if ($isPartial) {
                    $newCode = (string)$item['asset_code'];
                    $srcTotalUnits = max(1, (int)($item['source_qty'] ?? 1) + $recvQty);
                    $unitCost = round(((float)$item['purchase_cost'] / $srcTotalUnits) * $recvQty, 2);
                    $unitVal = round(((float)$item['current_value'] / $srcTotalUnits) * $recvQty, 2);
                    $frozenLabelConcern = trim((string)($item['label_concern_name'] ?? ''));
                    if ($frozenLabelConcern === '' && !empty($item['asset_source_concern_id'])) {
                        $frozenLabelConcern = (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [(int)$item['asset_source_concern_id']]);
                    }

                    DB::query(
                        "INSERT INTO assets (concern_id, label_concern_name, source_asset_id, asset_code, name, quantity, category, purchase_date, purchase_cost, current_value, location, status, notes)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)",
                        [
                            $destinationConcernId,
                            $frozenLabelConcern !== '' ? $frozenLabelConcern : null,
                            (int)$item['asset_id'],
                            $newCode,
                            (string)$item['name'],
                            $recvQty,
                            $item['category'],
                            $item['purchase_date'],
                            $unitCost,
                            $unitVal,
                            $item['location'],
                            $item['notes'],
                        ]
                    );
                    $destAssetId = (int)DB::lastInsertId();
                    DB::query("UPDATE outward_asset_items SET destination_asset_id = ? WHERE id = ?", [$destAssetId, (int)$item['outward_asset_item_id']]);
                    DB::query(
                        "INSERT INTO inward_asset_items (concern_id, inward_id, outward_asset_item_id, asset_id, qty, unit_codes)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$destinationConcernId, $inwardId, (int)$item['outward_asset_item_id'], $destAssetId, $recvQty, $unitCodesJson]
                    );
                    $decodedUnitCodes = json_decode((string)$unitCodesJson, true);
                    $decodedUnitCodes = is_array($decodedUnitCodes) ? array_values($decodedUnitCodes) : [];
                    if ($hasUnitTable) {
                        for ($u = 1; $u <= $recvQty; $u++) {
                            $immLabel = trim((string)($decodedUnitCodes[$u - 1] ?? '')) ?: "{$newCode} - {$u}/{$recvQty}";
                            DB::query(
                                "INSERT INTO asset_unit_assignments (asset_id, unit_no, label_code, staff_user_id, staff_name) VALUES (?, ?, ?, NULL, NULL)",
                                [$destAssetId, $u, $immLabel]
                            );
                        }
                    }
                    if ($hasLedgerTable) {
                        $ledgerUnits = !empty($decodedUnitCodes) ? $decodedUnitCodes : ["{$newCode} - 1/{$recvQty}"];
                        foreach ($ledgerUnits as $lu) {
                            DB::query(
                                "INSERT INTO asset_ledger (asset_id, concern_id, event_type, asset_code, asset_name, quantity, details, reason, performed_by)
                                 VALUES (?, ?, 'INWARD RECEIVED', ?, ?, ?, ?, ?, ?)",
                                [
                                    $destAssetId,
                                    $destinationConcernId,
                                    $newCode,
                                    (string)$item['name'],
                                    $recvQty,
                                    "{$lu}: Received via Outward #{$outward['outward_no']}",
                                    "Inward #{$inwardNo}",
                                    Auth::id(),
                                ]
                            );
                        }
                    }
                } else {
                    DB::query(
                        "INSERT INTO inward_asset_items (concern_id, inward_id, outward_asset_item_id, asset_id, qty, unit_codes)
                         VALUES (?, ?, ?, ?, ?, ?)",
                        [$destinationConcernId, $inwardId, (int)$item['outward_asset_item_id'], (int)$item['asset_id'], $recvQty, $unitCodesJson]
                    );
                    $frozenLabelConcern = trim((string)($item['label_concern_name'] ?? ''));
                    if ($frozenLabelConcern === '' && !empty($item['asset_source_concern_id'])) {
                        $frozenLabelConcern = (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [(int)$item['asset_source_concern_id']]);
                    }
                    DB::query(
                        "UPDATE assets SET concern_id = ?, label_concern_name = COALESCE(NULLIF(label_concern_name, ''), ?) WHERE id = ?",
                        [$destinationConcernId, $frozenLabelConcern !== '' ? $frozenLabelConcern : null, (int)$item['asset_id']]
                    );
                    if ($hasLedgerTable) {
                        DB::query(
                            "INSERT INTO asset_ledger (asset_id, concern_id, event_type, asset_code, asset_name, quantity, details, reason, performed_by)
                             VALUES (?, ?, 'INWARD RECEIVED', ?, ?, ?, ?, ?, ?)",
                            [
                                (int)$item['asset_id'],
                                $destinationConcernId,
                                (string)$item['asset_code'],
                                (string)$item['name'],
                                $recvQty,
                                "Received {$recvQty} unit(s) via Outward #{$outward['outward_no']}",
                                "Inward #{$inwardNo}",
                                Auth::id(),
                            ]
                        );
                    }
                }
            }

            DB::query("UPDATE outwards SET status = 'received', received_at = NOW() WHERE id = ?", [$outwardId]);
            DB::commit();
            $this->flash('success', $receivedUnitsTotal . ' asset unit(s) received and assigned to this concern.');
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to receive asset transfer: ' . $e->getMessage());
        }

        $this->redirect('/m/inward');
    }

    public function scanView(string|int $id): void {
        $this->ensureSchema();
        $cid = Auth::concernId();
        $outwardId = (int)$id;

        // Fetch outward dispatch
        $outward = DB::fetch("
            SELECT o.*,
                   COALESCE(NULLIF(pu.name, ''), '—') AS source_unit_name,
                   COALESCE(NULLIF(pu.code, ''), '—') AS source_unit_code,
                   COALESCE(NULLIF(pu.location, ''), '—') AS source_unit_location,
                   COALESCE(NULLIF(pu.manager_name, ''), '—') AS manager_name,
                   COALESCE(NULLIF(src_con.name, ''), '—') AS source_concern_name,
                   COALESCE(NULLIF(src_con.code, ''), '—') AS source_concern_code,
                   COALESCE(NULLIF(dest_con.name, ''), '—') AS dest_warehouse_name,
                   COALESCE(NULLIF(dest_con.code, ''), '—') AS dest_warehouse_code,
                   coalesce(b.batch_no, (SELECT batch_no FROM batches WHERE id = (SELECT batch_id FROM production_outward_batches WHERE outward_id = o.id LIMIT 1)), cl.batch_no, concat('BAT-', date_format(o.created_at, '%Y%m%d'), '-', lpad(o.id, 4, '0'))) AS batch_no,
                   COALESCE(NULLIF(pp.program_no, ''), NULLIF(cl_pp.program_no, ''), '—') AS program_no,
                   COALESCE(NULLIF(pp.program_name, ''), NULLIF(cl_pp.program_name, ''), NULLIF(cl.cutting_name, ''), '—') AS program_name
            FROM outwards o
            LEFT JOIN production_units pu ON o.production_unit_id = pu.id
            LEFT JOIN concerns src_con ON o.concern_id = src_con.id
            LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
            LEFT JOIN production_outward_batches pob ON o.id = pob.outward_id
            LEFT JOIN batches b ON pob.batch_id = b.id
            LEFT JOIN production_programs pp ON b.program_id = pp.id
            LEFT JOIN cutting_logs cl ON o.cutting_id = cl.id
            LEFT JOIN production_programs cl_pp ON cl.program_id = cl_pp.id
            WHERE o.id = ?
        ", [$outwardId]);

        if (!$outward) {
            $this->flash('error', "Outward consignment #{$outwardId} not found.");
            $this->redirect('/m/inward');
            return;
        }

        // STRICT CONCERN RESTRICTION: Only destination concern can view & receive this inward consignment!
        if (empty($outward['destination_concern_id'])) {
            $this->flash('error', "Access Denied: Outward consignment #{$outwardId} does not have a destination concern assigned.");
            $this->redirect('/m/inward');
            return;
        }

        if ($cid && (int)$outward['destination_concern_id'] !== (int)$cid) {
            $destName = $outward['dest_warehouse_name'] ?: "Concern #{$outward['destination_concern_id']}";
            $this->flash('error', "Access Denied: Outward consignment #{$outwardId} was dispatched to {$destName} and cannot be viewed or received by this concern.");
            $this->redirect('/m/inward');
            return;
        }

        // Fetch the exact dispatched variants, aggregated by variant ID.
        $items = DB::fetchAll("
            SELECT oi.variant_id, SUM(oi.qty) AS qty,
                   NULL AS outward_qr_codes,
                   v.name AS variant_name, v.product_code, v.size, v.price,
                   COALESCE(NULLIF(v.mrp, 0), (SELECT pbi.mrp FROM purchase_bill_items pbi WHERE pbi.variant_id = v.id AND pbi.mrp > 0 ORDER BY pbi.id DESC LIMIT 1), 0) AS mrp,
                   v.attributes AS variant_attributes,
                   c.name AS category_name,
                   COALESCE((SELECT SUM(ii.accepted_qty)
                             FROM inwards inw
                             JOIN inward_items ii ON inw.id = ii.inward_id
                             JOIN variants iv ON ii.variant_id = iv.id
                             JOIN outwards ow ON ow.id = inw.outward_id AND inw.concern_id = ow.destination_concern_id
                             WHERE inw.outward_id = oi.outward_id
                               AND (ii.variant_id = oi.variant_id OR iv.product_code = v.product_code)), 0) AS credited_qty,
                   COALESCE((SELECT SUM(ii.rejected_qty)
                             FROM inwards inw
                             JOIN inward_items ii ON inw.id = ii.inward_id
                             JOIN variants iv ON ii.variant_id = iv.id
                             JOIN outwards ow ON ow.id = inw.outward_id AND inw.concern_id = ow.destination_concern_id
                             WHERE inw.outward_id = oi.outward_id
                               AND (ii.variant_id = oi.variant_id OR iv.product_code = v.product_code)), 0) AS damaged_qty,
                   MAX(oi.damage_photo_url) AS damage_photo_url
            FROM outward_items oi
            JOIN variants v ON oi.variant_id = v.id
            LEFT JOIN categories c ON v.category_id = c.id
            WHERE oi.outward_id = ?
            GROUP BY oi.outward_id, oi.variant_id, v.name, v.product_code, v.size, v.price, v.mrp, v.attributes, c.name
        ", [$outwardId]);

        if (empty($items)) {
            // Legacy batch outward records may have no outward_items row; use only the batch explicitly linked to this outward.
            $batchRow = DB::fetch("
                SELECT b.variant_id, b.batch_qty AS qty,
                       NULL AS outward_qr_codes,
                       v.name AS variant_name, v.product_code, v.size, v.price,
                       COALESCE(NULLIF(v.mrp, 0), (SELECT pbi.mrp FROM purchase_bill_items pbi WHERE pbi.variant_id = v.id AND pbi.mrp > 0 ORDER BY pbi.id DESC LIMIT 1), 0) AS mrp,
                       v.attributes AS variant_attributes, c.name AS category_name,
                       COALESCE((
                           SELECT SUM(ii.accepted_qty)
                           FROM inwards inw
                           JOIN inward_items ii ON inw.id = ii.inward_id
                           JOIN variants iv ON ii.variant_id = iv.id
                           JOIN outwards ow ON ow.id = inw.outward_id
                           WHERE inw.outward_id = pob.outward_id
                             AND inw.concern_id = ow.destination_concern_id
                             AND (ii.variant_id = b.variant_id OR iv.product_code = v.product_code)
                       ), 0) AS credited_qty,
                       COALESCE((
                           SELECT SUM(ii.rejected_qty)
                           FROM inwards inw
                           JOIN inward_items ii ON inw.id = ii.inward_id
                           JOIN variants iv ON ii.variant_id = iv.id
                           JOIN outwards ow ON ow.id = inw.outward_id
                           WHERE inw.outward_id = pob.outward_id
                             AND inw.concern_id = ow.destination_concern_id
                             AND (ii.variant_id = b.variant_id OR iv.product_code = v.product_code)
                       ), 0) AS damaged_qty
                FROM production_outward_batches pob
                JOIN batches b ON b.id = pob.batch_id
                JOIN variants v ON v.id = b.variant_id
                LEFT JOIN categories c ON c.id = v.category_id
                WHERE pob.outward_id = ?
                ORDER BY pob.id ASC
                LIMIT 1
            ", [$outwardId]);
            if ($batchRow) {
                $items = [$batchRow];
            }
        }

        if (empty($items) && !empty($outward['cutting_id'])) {
            $cuttingId = (int)$outward['cutting_id'];
            $items = DB::fetchAll("
                SELECT COALESCE(ci.variant_id, 0) AS variant_id,
                       ci.cut_pieces AS qty,
                       NULL AS outward_qr_codes,
                       COALESCE(NULLIF(ci.variant_name, ''), NULLIF(v.name, ''), NULLIF(cl.cutting_name, ''), 'Cut Garment') AS variant_name,
                       COALESCE(NULLIF(ci.product_code, ''), NULLIF(v.product_code, ''), NULLIF(cl.batch_no, ''), '') AS product_code,
                       COALESCE(NULLIF(ci.size, ''), NULLIF(v.size, ''), '') AS size,
                       COALESCE(NULLIF(v.price, 0), cl.fabric_cost_per_piece, 0) AS price,
                       COALESCE(NULLIF(v.mrp, 0), 0) AS mrp,
                       v.attributes AS variant_attributes,
                       COALESCE(NULLIF(c.name, ''), 'Cutting') AS category_name,
                       CASE
                           WHEN EXISTS (SELECT 1 FROM cutting_logs cl_dst WHERE cl_dst.inward_source_outward_id = ?) THEN ci.cut_pieces
                           ELSE 0
                       END AS credited_qty,
                       0 AS damaged_qty
                FROM cutting_items ci
                JOIN cutting_logs cl ON cl.id = ci.cutting_id
                LEFT JOIN program_rolls pr ON pr.id = ci.program_roll_id
                LEFT JOIN catalogs cat ON cat.id = pr.catalog_id
                LEFT JOIN variants v ON v.id = ci.variant_id
                LEFT JOIN categories c ON c.id = COALESCE(v.category_id, cat.category_id)
                WHERE ci.cutting_id = ?
                  AND ci.cut_pieces > 0
                ORDER BY ci.id ASC
            ", [$outwardId, $cuttingId]);

            if (empty($items)) {
                $cuttingRow = DB::fetch("
                    SELECT 0 AS variant_id,
                           cl.cut_pieces AS qty,
                           NULL AS outward_qr_codes,
                           COALESCE(NULLIF(cl.cutting_name, ''), cl.batch_no, 'Cut Garment') AS variant_name,
                           COALESCE(NULLIF(cl.batch_no, ''), NULLIF(cl.log_no, ''), '') AS product_code,
                           '' AS size,
                           COALESCE(cl.fabric_cost_per_piece, 0) AS price,
                           0 AS mrp,
                           NULL AS variant_attributes,
                           'Cutting' AS category_name,
                           CASE
                               WHEN EXISTS (SELECT 1 FROM cutting_logs cl_dst WHERE cl_dst.inward_source_outward_id = ?) THEN cl.cut_pieces
                               ELSE 0
                           END AS credited_qty,
                           0 AS damaged_qty
                    FROM cutting_logs cl
                    WHERE cl.id = ?
                      AND cl.cut_pieces > 0
                    LIMIT 1
                ", [$outwardId, $cuttingId]);
                if ($cuttingRow) {
                    $items = [$cuttingRow];
                }
            }
        }

        if (empty($items)) {
            $this->flash('error', 'No exact dispatched items were found for this outward consignment.');
            $this->redirect('/m/inward');
            return;
        }

        // Compute variant stats and pieces metadata
        $totalDispatched = 0;
        $totalCredited = 0;
        $totalDamaged = 0;

        foreach ($items as &$item) {
            $disp = (float)$item['qty'];
            $cred = (float)$item['credited_qty'];
            $damaged = (float)($item['damaged_qty'] ?? 0);
            $rem = max(0, $disp - $cred - $damaged);
            $item['dispatched_qty'] = $disp;
            $item['credited_qty']   = $cred;
            $item['damaged_qty']    = $damaged;
            $item['remaining_qty']  = $rem;

            $totalDispatched += $disp;
            $totalCredited   += $cred;
            $totalDamaged    += $damaged;

            $attributes = json_decode((string)($item['variant_attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            $item['color'] = trim((string)($attributes['color'] ?? ($attributes['Color'] ?? ($item['color'] ?? ''))));
            $extraAttrs = [];
            foreach ($attributes as $ak => $av) {
                $akNorm = strtolower(trim((string)$ak));
                if (in_array($akNorm, ['size', 'color'], true)) continue;
                $avStr = is_array($av) ? implode(', ', $av) : trim((string)$av);
                if ($avStr !== '') {
                    $extraAttrs[ucwords(str_replace('_', ' ', (string)$ak))] = $avStr;
                }
            }
            $item['extra_attributes'] = $extraAttrs;
            $outwardQr = trim((string)($item['outward_qr_codes'] ?? ''));
            $variantBrandCode = (int)$item['variant_id'] > 0 ? QrService::formatBrandVariantCode((int)$item['variant_id']) : '';
            $item['tag_code'] = $outwardQr !== '' ? $outwardQr : ($variantBrandCode ?: (string)($item['product_code'] ?? ''));
        }
        unset($item);

        $pendingMissing = max(0, $totalDispatched - $totalCredited - $totalDamaged);
        $isDamageTransfer = (int)($outward['damage_transfer'] ?? 0) === 1;
        $receivedQtyForMatch = $isDamageTransfer ? $totalDamaged : $totalCredited;
        $verificationMatch = $totalDispatched > 0 ? round(($receivedQtyForMatch / $totalDispatched) * 100) : 0;

        $this->render('concern/inward_scan', [
            'pageTitle'          => "Cross-Check Outward #{$outward['outward_no']}",
            'currentModule'      => 'inward',
            'outward'            => $outward,
            'items'              => $items,
            'totalDispatched'    => $totalDispatched,
            'totalCredited'      => $totalCredited,
            'totalDamaged'       => $totalDamaged,
            'pendingMissing'     => $pendingMissing,
            'verificationMatch'  => $verificationMatch,
        ]);
    }

    public function piecesJson(string|int $id): void {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        try {
            $this->ensureSchema();
            $cid = Auth::concernId();
            $outwardId = (int)$id;
            $variantId = (int)($_GET['variant_id'] ?? 0);

            if ($outwardId <= 0 || $variantId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'A valid outward and variant ID are required']);
                return;
            }

            $outward = DB::fetch("SELECT * FROM outwards WHERE id = ?", [$outwardId]);
            if (!$outward) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Outward dispatch not found']);
                return;
            }

            // STRICT TENANT ISOLATION: Consignment must belong to this destination concern
            if (empty($outward['destination_concern_id']) || ($cid && (int)$outward['destination_concern_id'] !== (int)$cid)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Access Denied: Consignment belongs to a different destination concern']);
                return;
            }

            $item = DB::fetch("
                SELECT oi.variant_id, SUM(oi.qty) AS qty,
                       v.name AS variant_name, v.product_code, v.size, v.price, v.mrp,
                       v.attributes AS variant_attributes,
                       COALESCE((
                           SELECT SUM(ii.accepted_qty)
                           FROM inwards inw
                           JOIN inward_items ii ON inw.id = ii.inward_id
                           JOIN variants iv ON ii.variant_id = iv.id
                           JOIN outwards ow ON ow.id = inw.outward_id
                           WHERE inw.outward_id = oi.outward_id
                             AND inw.concern_id = ow.destination_concern_id
                             AND (ii.variant_id = oi.variant_id OR iv.product_code = v.product_code)
                       ), 0) AS credited_qty,
                       COALESCE((
                           SELECT SUM(ii.rejected_qty)
                           FROM inwards inw
                           JOIN inward_items ii ON inw.id = ii.inward_id
                           JOIN variants iv ON ii.variant_id = iv.id
                           JOIN outwards ow ON ow.id = inw.outward_id
                           WHERE inw.outward_id = oi.outward_id
                             AND inw.concern_id = ow.destination_concern_id
                             AND (ii.variant_id = oi.variant_id OR iv.product_code = v.product_code)
                       ), 0) AS damaged_qty
                FROM outward_items oi
                JOIN variants v ON oi.variant_id = v.id
                WHERE oi.outward_id = ? AND oi.variant_id = ?
                GROUP BY oi.outward_id, oi.variant_id, v.name, v.product_code, v.size, v.price, v.mrp, v.attributes
            ", [$outwardId, $variantId]);

            // Legacy batch records may lack outward_items; only use the exact linked batch variant.
            if (!$item) {
                $batchRow = DB::fetch("
                    SELECT b.variant_id, b.batch_qty AS qty,
                           v.name AS variant_name, v.product_code, v.size, v.price, v.mrp,
                           v.attributes AS variant_attributes,
                           COALESCE((
                               SELECT SUM(ii.accepted_qty)
                               FROM inwards inw
                               JOIN inward_items ii ON inw.id = ii.inward_id
                               JOIN variants iv ON ii.variant_id = iv.id
                               JOIN outwards ow ON ow.id = inw.outward_id
                               WHERE inw.outward_id = pob.outward_id
                                 AND inw.concern_id = ow.destination_concern_id
                                 AND (ii.variant_id = b.variant_id OR iv.product_code = v.product_code)
                           ), 0) AS credited_qty,
                           COALESCE((
                               SELECT SUM(ii.rejected_qty)
                               FROM inwards inw
                               JOIN inward_items ii ON inw.id = ii.inward_id
                               JOIN variants iv ON ii.variant_id = iv.id
                               JOIN outwards ow ON ow.id = inw.outward_id
                               WHERE inw.outward_id = pob.outward_id
                                 AND inw.concern_id = ow.destination_concern_id
                                 AND (ii.variant_id = b.variant_id OR iv.product_code = v.product_code)
                           ), 0) AS damaged_qty
                    FROM production_outward_batches pob
                    JOIN batches b ON b.id = pob.batch_id
                    JOIN variants v ON v.id = b.variant_id
                    WHERE pob.outward_id = ? AND b.variant_id = ?
                    ORDER BY pob.id ASC
                    LIMIT 1
                ", [$outwardId, $variantId]);
                $item = $batchRow ?: null;
            }

            if (!$item) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'This variant is not part of the selected outward consignment']);
                return;
            }

            $totalPieces = (int)floor((float)$item['qty']);
            if ($totalPieces <= 0) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'The selected outward item has no dispatched quantity']);
                return;
            }
            $creditedCount = max(0, min($totalPieces, (int)$item['credited_qty']));
            $damagedCount = max(0, min($totalPieces - $creditedCount, (int)$item['damaged_qty']));
            $productName = (string)$item['variant_name'];
            $productCode = (string)$item['product_code'];
            $size = (string)($item['size'] ?? '');
            $attributes = json_decode((string)($item['variant_attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            $color = trim((string)($attributes['color'] ?? ''));
            $price = (float)$item['price'];
            $mrp = (float)$item['mrp'];
            $tagCode = QrService::formatBrandVariantCode($variantId);
            if (!$tagCode) {
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'A valid QR code could not be generated for this outward variant']);
                return;
            }

            $pieces = [];
            for ($i = 1; $i <= $totalPieces; $i++) {
                $pieces[] = [
                    'index'          => $i,
                    'tag_code'       => $tagCode,
                    'variant_id'     => $variantId,
                    'product_name'   => $productName,
                    'product_code'       => $productCode,
                    'size'           => $size,
                    'color'          => $color,
                    'mrp'            => $mrp,
                    'discount_price' => $price,
                    'status'         => $i <= $creditedCount
                        ? 'verified'
                        : ($i <= $creditedCount + $damagedCount ? 'damaged' : 'unverified'),
                ];
            }

            echo json_encode([
                'success'       => true,
                'product_name'  => $productName,
                'product_code'      => $productCode,
                'size'          => $size,
                'color'         => $color,
                'mrp'           => $mrp,
                'discount_price'=> $price,
                'variant_id'    => $variantId,
                'tag_code'      => $tagCode,
                'total_pieces'  => $totalPieces,
                'credited_count'=> $creditedCount,
                'damaged_count' => $damagedCount,
                'pending_count' => max(0, $totalPieces - $creditedCount - $damagedCount),
                'next_tag'      => $tagCode,
                'pieces'        => $pieces,
            ]);
            return;
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error'   => 'Database error: ' . $e->getMessage()
            ]);
            return;
        }
    }

    /**
     * Resolve or replicate a product variant for destination concern tenant isolation
     */
    protected function resolveVariantForConcern(int $destConcernId, int $sourceVariantId): int {
        $var = DB::fetch("SELECT * FROM variants WHERE id = ?", [$sourceVariantId]);
        if (!$var) {
            throw new Exception("Variant #{$sourceVariantId} not found.");
        }
        if ((int)$var['concern_id'] === $destConcernId) {
            return $sourceVariantId;
        }

        // Check if destination concern already has a variant with this Product code
        $existing = DB::fetch(
            "SELECT id FROM variants WHERE concern_id = ? AND product_code = ?",
            [$destConcernId, $var['product_code']]
        );
        if ($existing) {
            return (int)$existing['id'];
        }

        $sourceConcernId = (int)$var['concern_id'];
        $sourceCategory = DB::fetch(
            "SELECT name, code, default_hsn, default_gst_rate
             FROM categories WHERE id = ? AND concern_id = ?",
            [(int)$var['category_id'], $sourceConcernId]
        );
        if (!$sourceCategory) {
            throw new Exception("Source category for variant #{$sourceVariantId} is unavailable.");
        }
        $catId = (int)DB::fetchValue(
            "SELECT id FROM categories WHERE concern_id = ? AND name = ? LIMIT 1",
            [$destConcernId, $sourceCategory['name']]
        );
        if (!$catId) {
            DB::query(
                "INSERT INTO categories (concern_id, name, code, default_hsn, default_gst_rate, status)
                 VALUES (?, ?, ?, ?, ?, 'active')",
                [$destConcernId, $sourceCategory['name'], $sourceCategory['code'], $sourceCategory['default_hsn'], $sourceCategory['default_gst_rate']]
            );
            $catId = (int)DB::lastInsertId();
        }

        $subId = null;
        if (!empty($var['subcategory_id'])) {
            $sourceSubcategory = DB::fetch(
                "SELECT name, code FROM subcategories WHERE id = ? AND concern_id = ?",
                [(int)$var['subcategory_id'], $sourceConcernId]
            );
            if ($sourceSubcategory) {
                $subId = (int)DB::fetchValue(
                    "SELECT id FROM subcategories WHERE concern_id = ? AND category_id = ? AND name = ? LIMIT 1",
                    [$destConcernId, $catId, $sourceSubcategory['name']]
                );
                if (!$subId) {
                    DB::query(
                        "INSERT INTO subcategories (concern_id, category_id, name, code, status)
                         VALUES (?, ?, ?, ?, 'active')",
                        [$destConcernId, $catId, $sourceSubcategory['name'], $sourceSubcategory['code']]
                    );
                    $subId = (int)DB::lastInsertId();
                }
            }
        }

        $brandId = null;
        if (!empty($var['brand_id'])) {
            $brand = DB::fetch(
                "SELECT id, name, concern_id FROM brands WHERE id = ?",
                [(int)$var['brand_id']]
            );
            if ($brand) {
                if ($brand['concern_id'] === null) {
                    $brandId = (int)$brand['id'];
                } else {
                    $brandId = (int)DB::fetchValue(
                        "SELECT id FROM brands WHERE (concern_id = ? OR concern_id IS NULL) AND name = ? LIMIT 1",
                        [$destConcernId, $brand['name']]
                    );
                    if (!$brandId) {
                        DB::query("INSERT INTO brands (concern_id, name, status) VALUES (?, ?, 'active')", [$destConcernId, $brand['name']]);
                        $brandId = (int)DB::lastInsertId();
                    }
                }
            }
        }

        $catalogId = null;
        if (!empty($var['catalog_id'])) {
            $catalog = DB::fetch(
                "SELECT name, source_module FROM catalogs WHERE id = ? AND concern_id = ?",
                [(int)$var['catalog_id'], $sourceConcernId]
            );
            if ($catalog) {
                $catalogId = (int)DB::fetchValue(
                    "SELECT id FROM catalogs WHERE concern_id = ? AND name = ? AND source_module = ? LIMIT 1",
                    [$destConcernId, $catalog['name'], $catalog['source_module']]
                );
                if (!$catalogId) {
                    DB::query(
                        "INSERT INTO catalogs (concern_id, category_id, subcategory_id, name, status, source_module)
                         VALUES (?, ?, ?, ?, 'in_house', ?)",
                        [$destConcernId, $catId, $subId, $catalog['name'], $catalog['source_module']]
                    );
                    $catalogId = (int)DB::lastInsertId();
                }
            }
        }

        DB::query("
            INSERT INTO variants (
                concern_id, catalog_id, product_code, name, category_id, subcategory_id,
                brand_id, size, weight, weight_unit, attributes, cost_price, price, mrp,
                creation_date, status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), 'active', NOW())
        ", [
            $destConcernId,
            $catalogId,
            $var['product_code'],
            $var['name'],
            $catId,
            $subId,
            $brandId,
            $var['size'] ?: 'Standard',
            $var['weight'] ?: 0.00,
            $var['weight_unit'] ?: 'pcs',
            $var['attributes'],
            $var['cost_price'] ?: 0.00,
            $var['price'] ?: 0.00,
            $var['mrp'] ?: 0.00
        ]);

        return (int)DB::lastInsertId();
    }

    public function receiveCuttingInward(): void {
        \App\Core\ModuleGuard::enforce('inward', 'add');
        $this->ensureSchema();
        $this->validateCsrf();

        $cid = Auth::concernId();
        $outwardId = (int)($_POST['outward_id'] ?? 0);
        if ($outwardId <= 0) {
            $this->flash('error', 'Invalid cutting outward ID.');
            $this->redirect('/m/inward');
            return;
        }

        $outward = DB::fetch(
            "SELECT * FROM outwards WHERE id = ?" . ($cid ? " AND destination_concern_id = ?" : ""),
            $cid ? [$outwardId, $cid] : [$outwardId]
        );
        if (!$outward || empty($outward['cutting_id'])) {
            $this->flash('error', 'Cutting outward dispatch not found.');
            $this->redirect('/m/inward');
            return;
        }

        $destCid = $cid ?: (int)$outward['destination_concern_id'];
        $existingDest = DB::fetch("SELECT id FROM cutting_logs WHERE inward_source_outward_id = ? LIMIT 1", [$outwardId]);
        if ($existingDest) {
            $this->flash('info', 'This cutting batch has already been added to the Cutting module.');
            $this->redirect('/production/cutting');
            return;
        }

        $srcCutting = DB::fetch("SELECT * FROM cutting_logs WHERE id = ?", [(int)$outward['cutting_id']]);
        if (!$srcCutting) {
            $this->flash('error', 'Source cutting batch record not found.');
            $this->redirect('/m/inward');
            return;
        }
        $srcItems = DB::fetchAll("SELECT * FROM cutting_items WHERE cutting_id = ? ORDER BY id ASC", [(int)$srcCutting['id']]);

        DB::beginTransaction();
        try {
            $newLogNo = \App\Services\DocumentNumberService::generate('CUT_INWARD', $destCid, 'CUT-IN');
            $newBatchNo = $srcCutting['batch_no'] ?: $newLogNo;
            $dupBatch = DB::fetch("SELECT id FROM cutting_logs WHERE concern_id = ? AND batch_no = ? LIMIT 1", [$destCid, $newBatchNo]);
            if ($dupBatch) {
                $newBatchNo = $newBatchNo . '-IN';
            }

            DB::query(
                "INSERT INTO cutting_logs (
                    concern_id, program_id, raw_variant_id, log_no, batch_no, lot_no, cutting_name,
                    status, cutting_master_id, consumed_qty, total_roll_weight,
                    total_roll_price, fabric_rate_per_kg, cut_pieces, wastage_qty, wastage_cost,
                    wastage_percent, used_weight, fabric_cost_per_piece, wastage_unit, sold_wastage_qty,
                    outward_status, inward_source_outward_id, notes, created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'completed', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, 'RECEIVED_FROM_CONCERN', ?, ?, ?, NOW())",
                [
                    $destCid,
                    $srcCutting['program_id'] ?? null,
                    $srcCutting['raw_variant_id'] ?? null,
                    $newLogNo,
                    $newBatchNo,
                    $srcCutting['lot_no'] ?? null,
                    $srcCutting['cutting_name'] ?? ('Inward Cutting ' . $newBatchNo),
                    $srcCutting['cutting_master_id'] ?? null,
                    (float)($srcCutting['consumed_qty'] ?? 0),
                    (float)($srcCutting['total_roll_weight'] ?? 0),
                    (float)($srcCutting['total_roll_price'] ?? 0),
                    (float)($srcCutting['fabric_rate_per_kg'] ?? 0),
                    (int)($srcCutting['cut_pieces'] ?? 0),
                    (float)($srcCutting['wastage_qty'] ?? 0),
                    (float)($srcCutting['wastage_cost'] ?? 0),
                    (float)($srcCutting['wastage_percent'] ?? 0),
                    (float)($srcCutting['used_weight'] ?? 0),
                    (float)($srcCutting['fabric_cost_per_piece'] ?? 0),
                    $srcCutting['wastage_unit'] ?? 'kg',
                    $outwardId,
                    $srcCutting['notes'] ?? ("Received from outward {$outward['outward_no']}"),
                    Auth::id(),
                ]
            );
            $newCuttingId = (int)DB::lastInsertId();

            foreach ($srcItems as $si) {
                DB::query(
                    "INSERT INTO cutting_items (cutting_id, program_roll_id, variant_id, size, product_code, variant_name, cut_pieces, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                    [
                        $newCuttingId,
                        $si['program_roll_id'] ?? null,
                        $si['variant_id'] ?? null,
                        $si['size'] ?? null,
                        $si['product_code'] ?? null,
                        $si['variant_name'] ?? null,
                        (int)($si['cut_pieces'] ?? 0),
                    ]
                );
            }

            $inwardNo = \App\Services\DocumentNumberService::generate('INWARD_CUT', $destCid, 'INW-CUT');
            DB::query(
                "INSERT INTO inwards (concern_id, outward_id, from_concern_id, inward_type, inward_no, inward_date, status, remarks, created_by, created_at)
                 VALUES (?, ?, ?, 'transfer', ?, CURDATE(), 'VERIFIED', ?, ?, NOW())",
                [
                    $destCid,
                    $outwardId,
                    (int)$outward['concern_id'],
                    $inwardNo,
                    "Cutting inward transferred to Cutting module ({$newBatchNo})",
                    Auth::id(),
                ]
            );

            DB::query("UPDATE outwards SET status = 'received', received_at = NOW() WHERE id = ?", [$outwardId]);
            DB::query("UPDATE cutting_logs SET outward_status = 'RECEIVED' WHERE id = ?", [(int)$srcCutting['id']]);

            DB::commit();
            $this->flash('success', "Cutting batch {$newBatchNo} accepted and moved directly to your Cutting module.");
            $this->redirect('/production/cutting');
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to receive cutting batch: ' . $e->getMessage());
            $this->redirect('/m/inward');
        }
    }

    public function creditStock(): void {
        if (!Auth::can('inward', 'add|edit')) {
            $this->flash('error', 'View-only access: you do not have permission to receive or modify inward quantities.');
            $this->redirect('/m/inward');
            return;
        }
        $this->validateCsrf();
        $this->ensureSchema();
        $cid = Auth::concernId();
        $outwardId = (int)($_POST['outward_id'] ?? 0);
        $damageReason     = trim($_POST['damage_reason'] ?? 'Damaged during transit / handling');
        $requestedItems = [];

        if (array_key_exists('items_json', $_POST)) {
            $decodedItems = json_decode((string)$_POST['items_json'], true);
            if (!is_array($decodedItems)) {
                $this->flash('error', 'The inward item quantities are invalid. Please refresh and try again.');
                $this->redirect($outwardId > 0 ? "/m/inward/scan/{$outwardId}" : '/m/inward');
                return;
            }
            foreach ($decodedItems as $entry) {
                if (!is_array($entry)) {
                    $this->flash('error', 'The inward item quantities are invalid. Please refresh and try again.');
                    $this->redirect($outwardId > 0 ? "/m/inward/scan/{$outwardId}" : '/m/inward');
                    return;
                }
                $variantId = (int)($entry['variant_id'] ?? 0);
                $rawVerifiedQty = $entry['verified_qty'] ?? 0;
                $rawDamagedQty = $entry['damaged_qty'] ?? 0;
                if (
                    $variantId <= 0 ||
                    !is_numeric($rawVerifiedQty) ||
                    !is_numeric($rawDamagedQty) ||
                    !is_finite((float)$rawVerifiedQty) ||
                    !is_finite((float)$rawDamagedQty) ||
                    (float)$rawVerifiedQty < 0 ||
                    (float)$rawDamagedQty < 0
                ) {
                    $this->flash('error', 'The inward item quantities are invalid. Please refresh and try again.');
                    $this->redirect($outwardId > 0 ? "/m/inward/scan/{$outwardId}" : '/m/inward');
                    return;
                }
                $requestedItems[$variantId] = [
                    'verified_qty' => ($requestedItems[$variantId]['verified_qty'] ?? 0) + (float)$rawVerifiedQty,
                    'damaged_qty' => ($requestedItems[$variantId]['damaged_qty'] ?? 0) + (float)$rawDamagedQty,
                ];
            }
        } else {
            $variantId = (int)($_POST['variant_id'] ?? 0);
            if ($variantId > 0) {
                $requestedItems[$variantId] = [
                    'verified_qty' => max(0, (float)($_POST['verified_qty'] ?? 0)),
                    'damaged_qty' => max(0, (float)($_POST['damaged_qty'] ?? 0)),
                ];
            }
        }

        $verifiedQtyInput = array_sum(array_column($requestedItems, 'verified_qty'));
        $damagedQtyInput = array_sum(array_column($requestedItems, 'damaged_qty'));

        if (!$outwardId) {
            $this->flash('error', 'Invalid outward shipment ID.');
            $this->redirect('/m/inward');
            return;
        }

        if (!$cid) {
            $this->flash('error', 'Select an active concern before receiving an outward shipment.');
            $this->redirect('/m/inward');
            return;
        }

        $outward = DB::fetch("SELECT * FROM outwards WHERE id = ?", [$outwardId]);
        if (!$outward) {
            $this->flash('error', "Outward consignment #{$outwardId} not found.");
            $this->redirect('/m/inward');
            return;
        }

        // STRICT CONCERN RESTRICTION: Only destination concern can receive this inward
        if (empty($outward['destination_concern_id'])) {
            $this->flash('error', "Outward consignment #{$outwardId} has no destination concern assigned.");
            $this->redirect('/m/inward');
            return;
        }

        if ((int)$outward['destination_concern_id'] !== (int)$cid) {
            $this->flash('error', "Access Denied: Outward consignment #{$outwardId} was dispatched to a different concern and cannot be received by your concern.");
            $this->redirect('/m/inward');
            return;
        }

        if ($verifiedQtyInput <= 0 && $damagedQtyInput <= 0) {
            $this->flash('error', 'Please verify or record at least 1 piece before crediting stock.');
            $this->redirect("/m/inward/scan/{$outwardId}");
            return;
        }

        $destConcernId = (int)$outward['destination_concern_id'];

        DB::beginTransaction();
        try {
            $outward = DB::fetch("SELECT * FROM outwards WHERE id = ? FOR UPDATE", [$outwardId]);
            if (
                !$outward ||
                empty($outward['destination_concern_id']) ||
                (int)$outward['destination_concern_id'] !== (int)$cid
            ) {
                throw new Exception('This outward shipment is not assigned to the active destination concern.');
            }
            if (!in_array(strtolower((string)$outward['status']), ['dispatched', 'partial'], true)) {
                throw new Exception('Only dispatched or partially received outward shipments can be inwarded.');
            }
            $destConcernId = (int)$outward['destination_concern_id'];

            $dispatchedItems = DB::fetchAll(
                "SELECT oi.variant_id, SUM(oi.qty) AS qty, v.product_code
                 FROM outward_items oi
                 JOIN variants v ON v.id = oi.variant_id
                 WHERE oi.outward_id = ?
                 GROUP BY oi.variant_id, v.product_code",
                [$outwardId]
            );
            if (!$dispatchedItems) {
                $batchItem = DB::fetch(
                    "SELECT b.variant_id, b.batch_qty AS qty, v.product_code
                     FROM production_outward_batches pob
                     JOIN batches b ON b.id = pob.batch_id
                     JOIN variants v ON v.id = b.variant_id
                     WHERE pob.outward_id = ?
                     ORDER BY pob.id ASC
                     LIMIT 1",
                    [$outwardId]
                );
                $dispatchedItems = $batchItem ? [$batchItem] : [];
            }
            if (!$dispatchedItems) {
                throw new Exception('No exact dispatched items were found for this outward consignment.');
            }

            $dispatchedByVariant = [];
            $totalDispatched = 0.0;
            foreach ($dispatchedItems as $dispatchedItem) {
                $sourceVariantId = (int)$dispatchedItem['variant_id'];
                $dispatchedByVariant[$sourceVariantId] = [
                    'qty' => (float)$dispatchedItem['qty'],
                    'product_code' => (string)$dispatchedItem['product_code'],
                ];
                $totalDispatched += (float)$dispatchedItem['qty'];
            }

            $itemsToInward = [];
            foreach ($requestedItems as $sourceVariantId => $quantities) {
                $sourceVariantId = (int)$sourceVariantId;
                $verifiedQty = (float)$quantities['verified_qty'];
                $damagedQty = (float)$quantities['damaged_qty'];
                if ($verifiedQty <= 0 && $damagedQty <= 0) {
                    continue;
                }
                if (!isset($dispatchedByVariant[$sourceVariantId])) {
                    throw new Exception("Variant #{$sourceVariantId} is not part of this outward consignment.");
                }

                $dispatchedItem = $dispatchedByVariant[$sourceVariantId];
                $previousInward = DB::fetch(
                    "SELECT COALESCE(SUM(ii.accepted_qty), 0) AS accepted_qty,
                            COALESCE(SUM(ii.rejected_qty), 0) AS damaged_qty
                     FROM inwards inw
                     JOIN inward_items ii ON ii.inward_id = inw.id
                     JOIN variants iv ON iv.id = ii.variant_id
                     WHERE inw.outward_id = ? AND inw.concern_id = ?
                       AND (ii.variant_id = ? OR iv.product_code = ?)",
                    [$outwardId, $destConcernId, $sourceVariantId, $dispatchedItem['product_code']]
                );
                $remainingQty = max(
                    0.0,
                    $dispatchedItem['qty'] -
                        (float)($previousInward['accepted_qty'] ?? 0) -
                        (float)($previousInward['damaged_qty'] ?? 0)
                );
                if ($verifiedQty + $damagedQty > $remainingQty + 0.0001) {
                    throw new Exception(
                        "Received quantity for {$dispatchedItem['product_code']} exceeds its remaining outward quantity ({$remainingQty})."
                    );
                }

                $targetVariantId = $this->resolveVariantForConcern($destConcernId, $sourceVariantId);
                if (!$targetVariantId) {
                    throw new Exception("Unable to resolve product variant #{$sourceVariantId} for destination concern #{$destConcernId}.");
                }
                $itemsToInward[] = [
                    'source_variant_id' => $sourceVariantId,
                    'target_variant_id' => $targetVariantId,
                    'verified_qty' => $verifiedQty,
                    'damaged_qty' => $damagedQty,
                ];
            }
            if (!$itemsToInward) {
                throw new Exception('Please verify or record at least 1 dispatched item.');
            }

            $totalPreviouslyInwarded = (float)(DB::fetchValue(
                "SELECT COALESCE(SUM(ii.accepted_qty + ii.rejected_qty), 0)
                 FROM inwards inw
                 JOIN inward_items ii ON ii.inward_id = inw.id
                 WHERE inw.outward_id = ? AND inw.concern_id = ?",
                [$outwardId, $destConcernId]
            ) ?: 0);
            $shipmentRemaining = max(0.0, $totalDispatched - $totalPreviouslyInwarded);
            $requestedTotal = array_reduce(
                $itemsToInward,
                static fn(float $carry, array $it): float => $carry + (float)$it['verified_qty'] + (float)$it['damaged_qty'],
                0.0
            );
            if ($requestedTotal > $shipmentRemaining + 0.0001) {
                throw new Exception("Total received quantity ({$requestedTotal}) exceeds remaining outward quantity ({$shipmentRemaining}).");
            }

            $res = WarehouseService::receiveProductionBatch(
                $outwardId,
                $destConcernId,
                $itemsToInward,
                $damageReason,
                Auth::id()
            );

            DB::commit();

            $moveToLabels = !empty($_POST['move_to_labels']) || !empty($_POST['redirect_to_labels']);
            if ($moveToLabels) {
                $this->flash('success', "Inward recorded successfully! Credited +{$res['verified_qty']} pcs and recorded {$res['damaged_qty']} damaged pcs under {$res['grn_number']}. Moving to Label Generation...");
                $this->redirect("/m/label_generation?inward_id={$res['inward_id']}&outward_id={$outwardId}");
                return;
            }

            $this->flash('success', "Inward recorded successfully! Credited +{$res['verified_qty']} pcs and recorded {$res['damaged_qty']} damaged pcs under {$res['grn_number']}.");
            $this->redirect("/m/inward/scan/{$outwardId}");
            return;
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to credit inward stock: ' . $e->getMessage());
            $this->redirect("/m/inward/scan/{$outwardId}");
            return;
        }
    }

    public function update(): void {
        $this->validateCsrf();
        $cid = Auth::concernId();
        $outwardId = (int)($_POST['outward_id'] ?? $_POST['id'] ?? 0);
        $outward = $outwardId > 0 ? DB::fetch("SELECT * FROM outwards WHERE id = ?", [$outwardId]) : null;
        $inward = $outward
            ? DB::fetch("SELECT * FROM inwards WHERE outward_id = ? ORDER BY id DESC LIMIT 1", [$outwardId])
            : DB::fetch("SELECT * FROM inwards WHERE id = ?", [$outwardId]);

        if (!$outward && !$inward) {
            $this->flash('error', 'Inward consignment record not found.');
            $this->redirect('/m/inward');
            return;
        }

        $allowedConcern = true;
        if ($cid) {
            if ($outward) {
                $allowedConcern = ((int)$outward['concern_id'] === (int)$cid)
                    || ((int)($outward['destination_concern_id'] ?? 0) === (int)$cid);
            } elseif ($inward) {
                $allowedConcern = ((int)$inward['concern_id'] === (int)$cid);
            }
        }
        if (!$allowedConcern) {
            $this->flash('error', 'Access Denied: You cannot modify inward consignments of another concern.');
            $this->redirect('/m/inward');
            return;
        }

        $vehicleNumber = trim((string)($_POST['vehicle_number'] ?? ($outward['vehicle_number'] ?? '')));
        $location      = trim((string)($_POST['location'] ?? ($inward['location'] ?? $outward['location'] ?? '')));
        $locationSubmitted = array_key_exists('location', $_POST);
        $remarks       = trim((string)($_POST['remarks'] ?? $_POST['notes'] ?? ($inward['remarks'] ?? $outward['notes'] ?? '')));
        $inwardDate    = trim((string)($_POST['inward_date'] ?? $_POST['outward_date'] ?? ''));

        DB::beginTransaction();
        try {
            if ($outward) {
                $updDate = $inwardDate !== '' ? $inwardDate : $outward['outward_date'];
                $outwardLocation = $locationSubmitted
                    ? ($location !== '' ? $location : $outward['location'])
                    : $outward['location'];
                DB::query(
                    "UPDATE outwards SET vehicle_number = ?, location = ?, notes = ?, outward_date = ? WHERE id = ?",
                    [$vehicleNumber !== '' ? $vehicleNumber : null, $outwardLocation, $remarks !== '' ? $remarks : null, $updDate, (int)$outward['id']]
                );
            }
            if ($inward) {
                $supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : $inward['supplier_id'];
                $updInwDate = $inwardDate !== '' ? $inwardDate : $inward['inward_date'];
                $inwardLocation = $locationSubmitted
                    ? ($location !== '' ? $location : $inward['location'])
                    : $inward['location'];
                DB::query(
                    "UPDATE inwards SET supplier_id = ?, location = ?, remarks = ?, inward_date = ? WHERE id = ?",
                    [$supplierId, $inwardLocation, $remarks !== '' ? $remarks : null, $updInwDate, (int)$inward['id']]
                );
            }
            DB::commit();
            $label = $outward['outward_no'] ?? $inward['inward_no'] ?? ('#' . $outwardId);
            $this->flash('success', "Inward consignment '{$label}' updated successfully.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update inward: ' . $e->getMessage());
        }

        $this->redirect('/m/inward');
    }

    public function delete(): void {
        $this->validateCsrf();
        AssetTransferSchema::ensure();
        $cid = Auth::concernId();
        $id = (int)($_POST['id'] ?? 0);
        $forceDelete = ($_POST['force_delete'] ?? '') === '1';
        $inward = $id > 0 ? DB::fetch("SELECT * FROM inwards WHERE id = ?", [$id]) : null;
        if (!$inward) {
            $this->flash('error', 'Inward record not found.');
            $this->redirect('/m/inward');
            return;
        }

        if ($cid && (int)$inward['concern_id'] !== (int)$cid) {
            $this->flash('error', 'Access Denied: You cannot delete inward consignments of another concern.');
            $this->redirect('/m/inward');
            return;
        }

        DB::beginTransaction();
        try {
            $inward = DB::fetch("SELECT * FROM inwards WHERE id = ? FOR UPDATE", [$id]);
            if (!$inward) {
                throw new Exception('Inward record not found.');
            }
            if ($cid && (int)$inward['concern_id'] !== (int)$cid) {
                throw new Exception('Access Denied: You cannot delete inward consignments of another concern.');
            }

            $assetItems = DB::fetchAll(
                "SELECT iai.outward_asset_item_id, iai.asset_id, iai.concern_id AS received_concern_id,
                        a.asset_code, a.concern_id AS current_concern_id,
                        COALESCE(oai.asset_source_concern_id, inw.from_concern_id) AS source_concern_id
                 FROM inward_asset_items iai
                 JOIN assets a ON a.id = iai.asset_id
                 JOIN outward_asset_items oai ON oai.id = iai.outward_asset_item_id
                 JOIN inwards inw ON inw.id = iai.inward_id
                 WHERE iai.inward_id = ?
                 FOR UPDATE",
                [$id]
            );
            foreach ($assetItems as $assetItem) {
                if ((int)$assetItem['current_concern_id'] !== (int)$assetItem['received_concern_id']) {
                    throw new Exception("Asset {$assetItem['asset_code']} has changed concern since receipt; its inward record cannot be deleted.");
                }
                if ($assetItem['source_concern_id'] === null) {
                    throw new Exception("Asset {$assetItem['asset_code']} has no recorded source concern and cannot be safely returned.");
                }
                $laterTransfer = DB::fetchValue(
                    "SELECT id FROM outward_asset_items WHERE asset_id = ? AND id > ? LIMIT 1",
                    [(int)$assetItem['asset_id'], (int)$assetItem['outward_asset_item_id']]
                );
                if ($laterTransfer) {
                    throw new Exception("Asset {$assetItem['asset_code']} has a later transfer; its earlier inward record cannot be deleted.");
                }
            }

            foreach ($assetItems as $assetItem) {
                DB::query(
                    "UPDATE assets SET concern_id = ? WHERE id = ?",
                    [(int)$assetItem['source_concern_id'], (int)$assetItem['asset_id']]
                );
            }

            $items = DB::fetchAll("SELECT * FROM inward_items WHERE inward_id = ? FOR UPDATE", [$id]);
            foreach ($items as $item) {
                $qtyToReverse = (float)$item['qty'];
                if ($forceDelete) {
                    $availQty = (float)(DB::fetchValue(
                        "SELECT COALESCE(qty, 0) FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ?",
                        [(int)$inward['concern_id'], (int)$item['variant_id'], (string)$inward['location']]
                    ) ?: 0);
                    $qtyToReverse = min($availQty, $qtyToReverse);
                }
                if ($qtyToReverse > 0) {
                    StockService::move(
                        $inward['concern_id'],
                        $item['variant_id'],
                        $inward['location'],
                        0.00,
                        $qtyToReverse,
                        'Inward',
                        $id,
                        "Reversal of deleted Inward [{$inward['inward_no']}]",
                        Auth::id()
                    );
                }
            }

            $linkedDamages = DB::fetchAll(
                "SELECT id, concern_id, variant_id, qty, damage_no, status FROM damages WHERE inward_id = ? FOR UPDATE",
                [$id]
            );
            foreach ($linkedDamages as $dmg) {
                $dmgAvail = (float)(DB::fetchValue(
                    "SELECT COALESCE(qty, 0) FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = 'Main Store:DAMAGED'",
                    [(int)$dmg['concern_id'], (int)$dmg['variant_id']]
                ) ?: 0);
                $dmgReverse = min($dmgAvail, (float)$dmg['qty']);
                if ($dmgReverse > 0) {
                    StockService::move(
                        (int)$dmg['concern_id'],
                        (int)$dmg['variant_id'],
                        'Main Store:DAMAGED',
                        0.00,
                        $dmgReverse,
                        'Inward',
                        $id,
                        "Reversal of inward damage [{$dmg['damage_no']}] on deleted Inward [{$inward['inward_no']}]",
                        Auth::id()
                    );
                }
                DB::query("DELETE FROM damages WHERE id = ?", [(int)$dmg['id']]);
            }

            DB::query("DELETE FROM inward_items WHERE inward_id = ?", [$id]);
            DB::query("DELETE FROM inwards WHERE id = ?", [$id]);

            if (!empty($inward['outward_id'])) {
                $outwardId = (int)$inward['outward_id'];
                if ($assetItems) {
                    $totalAssets = (int)DB::fetchValue(
                        "SELECT COUNT(*) FROM outward_asset_items WHERE outward_id = ?",
                        [$outwardId]
                    );
                    $receivedAssets = (int)DB::fetchValue(
                        "SELECT COUNT(*)
                         FROM inward_asset_items iai
                         JOIN outward_asset_items oai ON oai.id = iai.outward_asset_item_id
                         WHERE oai.outward_id = ?",
                        [$outwardId]
                    );
                    $outwardStatus = $totalAssets > 0 && $receivedAssets >= $totalAssets ? 'received' : 'dispatched';
                    DB::query(
                        "UPDATE outwards
                         SET status = ?, received_at = CASE WHEN ? = 'received' THEN received_at ELSE NULL END
                         WHERE id = ?",
                        [$outwardStatus, $outwardStatus, $outwardId]
                    );
                } else {
                    $remainingInwardCount = (int)DB::fetchValue("SELECT COUNT(*) FROM inwards WHERE outward_id = ?", [$outwardId]);
                    if ($remainingInwardCount === 0) {
                        DB::query("UPDATE outwards SET status = 'dispatched', received_at = NULL WHERE id = ?", [$outwardId]);
                    } else {
                        $totalDispatched = (float)(DB::fetchValue("SELECT COALESCE(SUM(qty), 0) FROM outward_items WHERE outward_id = ?", [$outwardId]) ?: 0);
                        $totalCredited = (float)(DB::fetchValue(
                            "SELECT COALESCE(SUM(ii.qty), 0) FROM inward_items ii JOIN inwards i ON i.id = ii.inward_id WHERE i.outward_id = ?",
                            [$outwardId]
                        ) ?: 0);
                        $totalDamaged = (float)(DB::fetchValue(
                            "SELECT COALESCE(SUM(d.qty), 0) FROM damages d JOIN inwards i ON i.id = d.inward_id WHERE i.outward_id = ?",
                            [$outwardId]
                        ) ?: 0);
                        $nextStatus = ($totalDispatched > 0 && ($totalCredited + $totalDamaged) >= $totalDispatched) ? 'received' : 'partial';
                        DB::query(
                            "UPDATE outwards SET status = ?, received_at = CASE WHEN ? = 'received' THEN received_at ELSE NULL END WHERE id = ?",
                            [$nextStatus, $nextStatus, $outwardId]
                        );
                    }
                }
            }

            DB::commit();
            $this->flash('success', "Inward consignment '{$inward['inward_no']}' deleted and stock reversed.");
        } catch (Exception $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            if (!$forceDelete && str_contains($e->getMessage(), 'Insufficient stock')) {
                $_SESSION['_inward_force_delete_confirm'] = [
                    'id' => $id,
                    'message' => $e->getMessage(),
                ];
            } else {
                $this->flash('error', 'Failed to delete inward: ' . $e->getMessage());
            }
        }

        $this->redirect('/m/inward');
    }

    public function exportInward(): void {
        $this->ensureSchema();
        $cid = Auth::concernId();
        $selectedCid = !empty($_GET['concern_id']) ? (int)$_GET['concern_id'] : $cid;
        $activeScopeCid = $cid ?: $selectedCid;
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $where = [];
        $params = [];
        if ($activeScopeCid) {
            $where[] = "(o.destination_concern_id = ? OR (o.destination_concern_id IS NULL AND (b.warehouse_id = ? OR o.warehouse_id = ?)))";
            $params[] = $activeScopeCid;
            $params[] = $activeScopeCid;
            $params[] = $activeScopeCid;
        } else {
            $where[] = "(o.destination_concern_id IS NOT NULL OR b.warehouse_id IS NOT NULL)";
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(o.outward_date) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        \App\Services\ExportService::applySearchFilter(
            $where,
            $params,
            ['o.outward_no', 'o.gate_pass_no', 'o.vehicle_number', 'o.transporter_name', 'src_con.name', 'dest_con.name']
        );
        $whereSql = !empty($where) ? (' WHERE ' . implode(' AND ', $where)) : '';

        $sql = "SELECT o.id AS outward_id,
                       o.outward_no,
                   o.inward_authorized_path,
                       o.gate_pass_no,
                       o.vehicle_number,
                       o.transporter_name,
                       o.outward_date,
                       o.notes,
                       o.status AS outward_status,
                       COALESCE(o.damage_transfer, 0) AS damage_transfer,
                       COALESCE(
                           oat.asset_names,
                           (SELECT GROUP_CONCAT(DISTINCT v2.name ORDER BY oi2.id SEPARATOR ', ')
                            FROM outward_items oi2
                            JOIN variants v2 ON oi2.variant_id = v2.id
                            WHERE oi2.outward_id = o.id),
                           cl_src.cutting_name,
                           'Garments'
                       ) AS product_name,
                       COALESCE(src_con.name, '—') AS source_concern_name,
                       COALESCE(dest_con.name, o.warehouse_name, 'Warehouse') AS dest_warehouse_name,
                       COALESCE(
                           NULLIF((SELECT SUM(oi.qty) FROM outward_items oi WHERE oi.outward_id = o.id), 0),
                           pob.pieces_count,
                           b.batch_qty,
                           cl_src.cut_pieces,
                           oat.asset_count,
                           0
                       ) AS total_qty,
                       COALESCE(
                           (SELECT SUM(ii.accepted_qty)
                            FROM inwards inw
                            JOIN inward_items ii ON inw.id = ii.inward_id
                            WHERE inw.outward_id = o.id
                              AND inw.concern_id = o.destination_concern_id),
                           oat.asset_received_count,
                           0
                       ) AS credited_qty,
                       COALESCE(
                           (SELECT SUM(ii.rejected_qty)
                            FROM inwards inw
                            JOIN inward_items ii ON inw.id = ii.inward_id
                            WHERE inw.outward_id = o.id
                              AND inw.concern_id = o.destination_concern_id),
                           0
                       ) AS damaged_qty,
                       COALESCE(
                           (SELECT SUM(ii.accepted_qty + ii.rejected_qty)
                            FROM inwards inw
                            JOIN inward_items ii ON inw.id = ii.inward_id
                            WHERE inw.outward_id = o.id
                              AND inw.concern_id = o.destination_concern_id),
                           oat.asset_received_count,
                           0
                       ) AS received_qty,
                       (SELECT inw.inward_no
                        FROM inwards inw
                        WHERE inw.outward_id = o.id
                        ORDER BY inw.id DESC
                        LIMIT 1) AS inward_no,
                       (SELECT u.name
                        FROM inwards inw
                        LEFT JOIN users u ON u.id = inw.created_by
                        WHERE inw.outward_id = o.id
                        ORDER BY inw.id DESC
                        LIMIT 1) AS received_by_name
                FROM outwards o
                LEFT JOIN (
                    SELECT outward_id,
                           MIN(batch_id) AS batch_id,
                           SUM(pieces_count) AS pieces_count
                    FROM production_outward_batches
                    GROUP BY outward_id
                ) pob ON o.id = pob.outward_id
                LEFT JOIN (
                    SELECT oai.outward_id,
                           COALESCE(SUM(COALESCE(oai.qty, 1)), 0) AS asset_count,
                           GROUP_CONCAT(a.name ORDER BY a.id SEPARATOR ', ') AS asset_names,
                           COALESCE(SUM(CASE WHEN iai.id IS NOT NULL THEN COALESCE(iai.qty, COALESCE(oai.qty, 1)) ELSE 0 END), 0) AS asset_received_count
                    FROM outward_asset_items oai
                    JOIN assets a ON a.id = oai.asset_id
                    LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                    GROUP BY oai.outward_id
                ) oat ON oat.outward_id = o.id
                LEFT JOIN batches b ON pob.batch_id = b.id
                LEFT JOIN cutting_logs cl_src ON o.cutting_id = cl_src.id
                LEFT JOIN concerns src_con ON o.concern_id = src_con.id
                LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
                {$whereSql}
                ORDER BY o.id DESC";
        $dispatches = DB::fetchAll($sql, $params);

        $headers = [
            'Outward No', 'Inward No', 'Date', 'Product / Asset', 'From Concern',
            'Destination Concern', 'Dispatched Qty', 'In Stock Qty', 'Damaged Qty',
            'Pending Qty', 'Status', 'Carrier / Gate Pass', 'Received By'
        ];

        $rows = [];
        $totDispatched = 0.0;
        $totCredited = 0.0;
        $totDamaged = 0.0;
        $totPending = 0.0;
        foreach ($dispatches as $d) {
            $dispatched = (float)($d['total_qty'] ?? 0);
            $credited = (float)($d['credited_qty'] ?? 0);
            $damaged = (float)($d['damaged_qty'] ?? 0);
            $received = (float)($d['received_qty'] ?? 0);
            $pending = max(0.0, $dispatched - $received);
            $totDispatched += $dispatched;
            $totCredited += $credited;
            $totDamaged += $damaged;
            $totPending += $pending;

            if ($received <= 0) {
                $statusLabel = 'Pending';
            } elseif ($pending > 0) {
                $statusLabel = 'Partial';
            } else {
                $statusLabel = 'Credited';
            }

            $refParts = array_filter([
                trim((string)($d['gate_pass_no'] ?? '')),
                trim((string)($d['vehicle_number'] ?? '')),
                trim((string)($d['transporter_name'] ?? '')),
            ]);

            $rows[] = [
                $d['outward_no'] ?: '-',
                $d['inward_no'] ?: 'Pending',
                !empty($d['outward_date']) ? date('d M Y', strtotime($d['outward_date'])) : '-',
                $d['product_name'] ?: '-',
                $d['source_concern_name'] ?: '-',
                $d['dest_warehouse_name'] ?: '-',
                $dispatched,
                $credited,
                $damaged,
                $pending,
                $statusLabel,
                !empty($refParts) ? implode(' / ', $refParts) : '-',
                $d['received_by_name'] ?: ($received > 0 ? 'System' : '-'),
            ];
        }

        $totals = [
            'Total Dispatches: ' . count($dispatches), '', '', '', '', '',
            $totDispatched, $totCredited, $totDamaged, $totPending, '', '', ''
        ];
        $metadata = [
            'Report Title' => 'Inward Stock Consignments & Material Receipts',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Dispatches' => count($dispatches),
            'Total Dispatched Qty' => number_format($totDispatched, 2),
            'Total In Stock Qty' => number_format($totCredited, 2),
        ];

        $filename = 'inwards_report_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Inward Stock Consignments Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Inward Stock Consignments Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function uploadAuthorizedDoc(): void
    {
        \App\Core\ModuleGuard::enforce('inward', 'add|edit');
        \App\Core\Csrf::verify($_POST['csrf_token'] ?? '');

        $outwardId = (int) ($_POST['outward_id'] ?? 0);
        if ($outwardId <= 0) {
            $this->flash('error', 'Invalid inward dispatch selected.');
            $this->redirect('/m/inward');
            return;
        }

        if (!DB::fetchValue("SHOW COLUMNS FROM outwards LIKE 'inward_authorized_path'")) {
            DB::query("ALTER TABLE outwards ADD COLUMN inward_authorized_path VARCHAR(255) NULL");
        }
        DB::query("CREATE TABLE IF NOT EXISTS dispatch_doc_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            outward_id INT NOT NULL,
            doc_type ENUM('outward_signed','inward_authorized') NOT NULL,
            old_url VARCHAR(500) NULL,
            new_url VARCHAR(500) NOT NULL,
            reason TEXT NULL,
            changed_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_outward_doc (outward_id, doc_type)
        )");

        if (empty($_FILES['authorized_doc']['name']) || ($_FILES['authorized_doc']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Please select a valid image or PDF file to upload.');
            $this->redirect('/m/inward');
            return;
        }

        $oldUrl = (string) (DB::fetchValue("SELECT inward_authorized_path FROM outwards WHERE id = ?", [$outwardId]) ?: '');
        $reason = trim((string) ($_POST['change_reason'] ?? ''));
        if ($oldUrl !== '' && $reason === '') {
            $this->flash('error', 'Please enter a reason for changing the existing inward authorized content.');
            $this->redirect('/m/inward');
            return;
        }

        try {
            $savedUrl = \App\Services\CloudinaryService::saveUploadedFile($_FILES['authorized_doc'], 'dispatch_docs', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
            if (!$savedUrl) {
                throw new Exception('Failed to upload file to Cloudinary.');
            }
            DB::query("UPDATE outwards SET inward_authorized_path = ? WHERE id = ?", [$savedUrl, $outwardId]);
            DB::query(
                "INSERT INTO dispatch_doc_history (outward_id, doc_type, old_url, new_url, reason, changed_by) VALUES (?, 'inward_authorized', ?, ?, ?, ?)",
                [$outwardId, $oldUrl !== '' ? $oldUrl : null, $savedUrl, $reason !== '' ? $reason : 'Initial upload', Auth::id()]
            );
            $this->flash('success', 'Inward authorized content uploaded successfully.');
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }
        $this->redirect('/m/inward');
    }

    public function docHistoryJson($id): void
    {
        \App\Core\ModuleGuard::enforce('inward', 'view');
        $outwardId = (int) $id;
        $rows = [];
        if ($outwardId > 0 && DB::fetchValue("SHOW TABLES LIKE 'dispatch_doc_history'")) {
            $rows = DB::fetchAll(
                "SELECT h.*, COALESCE(u.name, 'System') AS changed_by_name
                 FROM dispatch_doc_history h
                 LEFT JOIN users u ON u.id = h.changed_by
                 WHERE h.outward_id = ? AND h.doc_type = 'inward_authorized'
                 ORDER BY h.id DESC",
                [$outwardId]
            );
        }
        $this->json(['success' => true, 'history' => $rows]);
    }
}
