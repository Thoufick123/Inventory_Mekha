<?php
// app/controllers/DamageController.php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Core\ModuleGuard;
use App\Services\QrService;
use App\Services\StockService;
use App\Services\DamageService;
use App\Services\CloudinaryService;
use Exception;

class DamageController extends Controller {
    private static bool $damageOutwardSchemaEnsured = false;

    public function index(): void {
        \App\Services\StockService::consolidateLegacyLocations();
        $cid = $this->requestConcernId();
        $rawSearch = $_GET['search'] ?? '';
        $rawSourceType = $_GET['source'] ?? '';
        $rawLocation = $_GET['location'] ?? '';
        $rawStatus = $_GET['status'] ?? '';
        $search = is_scalar($rawSearch) ? trim((string)$rawSearch) : '';
        $sourceType = is_scalar($rawSourceType) ? strtolower(trim((string)$rawSourceType)) : '';
        $location = is_scalar($rawLocation) ? trim((string)$rawLocation) : '';
        $status = is_scalar($rawStatus) ? strtoupper(trim((string)$rawStatus)) : '';

        $sql = "SELECT cd.*, v.name AS variant_name, v.product_code, v.size, v.price AS unit_price, v.mrp,
                       c.name AS category_name, u.name AS user_name,
                       COALESCE(cd.status, 'LOGGED') AS current_status,
                       EXISTS(
                           SELECT 1 FROM stock_ledger damage_credit
                           WHERE damage_credit.ref_module = 'Concern Damage'
                             AND damage_credit.ref_id = cd.id
                             AND damage_credit.qty_in > 0
                       ) AS has_quarantine,
                       origin.ref_module AS origin_module, origin.ref_id AS origin_ref_id,
                       con.name AS concern_name, con.code AS concern_code
                FROM damages cd
                JOIN variants v ON cd.variant_id = v.id
                LEFT JOIN categories c ON v.category_id = c.id
                LEFT JOIN concerns con ON cd.concern_id = con.id
                LEFT JOIN users u ON cd.created_by = u.id
                LEFT JOIN (
                    SELECT inbound.concern_id, inbound.variant_id, inbound.location, inbound.ref_module, inbound.ref_id
                    FROM stock_ledger inbound
                    JOIN (
                        SELECT concern_id, variant_id, location, MAX(id) AS latest_id
                        FROM stock_ledger
                        WHERE qty_in > 0
                          AND ref_module NOT IN ('Concern Damage', 'Warehouse Damage', 'Shop Damage')
                        GROUP BY concern_id, variant_id, location
                    ) latest ON latest.latest_id = inbound.id
                ) origin
                  ON origin.concern_id = cd.concern_id
                 AND origin.variant_id = cd.variant_id
                 AND origin.location = cd.location
                WHERE 1 = 1";
        $params = [];
        if ($cid) {
            $sql .= " AND cd.concern_id = ?";
            $params[] = $cid;
        }
        if ($search !== '') {
            $sql .= " AND (cd.damage_no LIKE ? OR v.product_code LIKE ? OR v.name LIKE ? OR cd.reason LIKE ?)";
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($location !== '') {
            $sql .= " AND cd.location = ?";
            $params[] = $location;
        }
        if (in_array($status, ['LOGGED', 'INSPECTED', 'RESOLVED', 'CANCELLED'], true)) {
            $sql .= " AND COALESCE(cd.status, 'LOGGED') = ?";
            $params[] = $status;
        } else {
            $sql .= " AND NOT (COALESCE(cd.status, 'LOGGED') = 'RESOLVED' AND COALESCE(cd.resolution_reason, '') LIKE 'Outwarded under %')";
        }
        if ($sourceType === 'purchase') {
            $sql .= " AND origin.ref_module IN ('Purchase Inward', 'Purchase Inward Item')";
        } elseif ($sourceType === 'own') {
            $sql .= " AND origin.ref_module IN ('Production Inward', 'Production Stock Adjustment', 'Production QC')";
        }
        $sql .= " ORDER BY cd.id DESC LIMIT 500";
        $damages = DB::fetchAll($sql, $params);

        $metricsSql = "SELECT
                           COALESCE(SUM(CASE WHEN COALESCE(cd.status, 'LOGGED') IN ('LOGGED', 'INSPECTED') THEN cd.qty ELSE 0 END), 0) AS damaged_qty,
                           COALESCE(SUM(CASE WHEN COALESCE(cd.status, 'LOGGED') = 'RESOLVED' AND cd.resolution_action = 'REWORK' THEN cd.qty ELSE 0 END), 0) AS rework_qty,
                           COALESCE(SUM(CASE WHEN COALESCE(cd.status, 'LOGGED') IN ('LOGGED', 'INSPECTED') THEN cd.qty * COALESCE(NULLIF(v.price, 0), v.mrp, 0) ELSE 0 END), 0) AS estimated_loss,
                           COALESCE(SUM(CASE WHEN COALESCE(cd.status, 'LOGGED') = 'RESOLVED' AND cd.resolution_action IN ('SALVAGE', 'REPAIR') THEN cd.qty ELSE 0 END), 0) AS recovered_qty,
                           COALESCE(SUM(CASE WHEN COALESCE(cd.status, 'LOGGED') = 'RESOLVED' AND cd.resolution_action IN ('SALVAGE', 'REPAIR') THEN cd.qty * COALESCE(NULLIF(v.price, 0), v.mrp, 0) ELSE 0 END), 0) AS recovered_value
                       FROM damages cd
                       JOIN variants v ON v.id = cd.variant_id";
        $metricsParams = [];
        if ($cid) {
            $metricsSql .= " WHERE cd.concern_id = ?";
            $metricsParams[] = $cid;
        }
        $metrics = DB::fetch($metricsSql, $metricsParams) ?: [];

        $locations = $this->getAvailableLocations($cid);
        $damageLocationsSql = "SELECT DISTINCT cd.location FROM damages cd";
        $damageLocationParams = [];
        if ($cid) {
            $damageLocationsSql .= " WHERE cd.concern_id = ?";
            $damageLocationParams[] = $cid;
        }
        $damageLocations = DB::fetchAll($damageLocationsSql . " ORDER BY cd.location ASC", $damageLocationParams);
        foreach ($damageLocations as $damageLocation) {
            $value = trim((string)$damageLocation['location']);
            if ($value !== '' && !in_array($value, $locations, true)) {
                $locations[] = $value;
            }
        }
        sort($locations, SORT_NATURAL | SORT_FLAG_CASE);

        $this->render('concern/concern_damage', [
            'pageTitle'     => 'Concern Damage & Rework',
            'currentModule' => 'concern_damage',
            'damages'       => $damages,
            'metrics'       => $metrics,
            'locations'     => $locations,
            'selectedCid'   => $cid,
            'search'        => $search,
            'sourceType'    => $sourceType,
            'selectedLocation' => $location,
            'status'        => $status,
            'canAddDamage'  => Auth::isSuperAdmin() || Auth::can('concern_damage', 'add'),
            'canEditDamage' => Auth::isSuperAdmin() || Auth::can('concern_damage', 'edit'),
            'canDeleteDamage' => Auth::isSuperAdmin() || Auth::can('concern_damage', 'delete'),
        ]);
    }

    public function entry(): void {
        ModuleGuard::enforce('concern_damage', 'add');
        \App\Services\StockService::consolidateLegacyLocations();
        $cid = $this->requestConcernId();
        $locations = $cid ? $this->getAvailableLocations($cid) : [];
        $concernName = $cid
            ? (string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [$cid])
            : '';
        $this->render('concern/concern_damage_entry', [
            'pageTitle' => 'Log Concern Damage',
            'currentModule' => 'concern_damage',
            'selectedCid' => $cid,
            'concernName' => $concernName,
            'locations' => $locations,
        ]);
    }

    public function edit(): void {
        ModuleGuard::enforce('concern_damage', 'edit');
        $id = (int)($_GET['id'] ?? 0);
        $cid = $this->requestConcernId();
        $dmg = DB::fetch(
            "SELECT cd.*, v.product_code, v.name AS variant_name, v.size, v.price, v.cost_price,
                    COALESCE(cat.name, 'General') AS category_name,
                    con.name AS concern_name
             FROM damages cd
             JOIN variants v ON v.id = cd.variant_id
             LEFT JOIN categories cat ON cat.id = v.category_id
             LEFT JOIN concerns con ON con.id = cd.concern_id
             WHERE cd.id = ?" . ($cid ? " AND cd.concern_id = ?" : ""),
            $cid ? [$id, $cid] : [$id]
        );
        if (!$dmg || !in_array(strtoupper((string)$dmg['status']), ['LOGGED', 'INSPECTED'], true)) {
            $this->flash('error', 'Damage record not found or cannot be edited.');
            $this->redirect('/m/concern_damage');
            return;
        }
        $liveAvailable = (float)(DB::fetchValue(
            "SELECT COALESCE(qty, 0) FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ? LIMIT 1",
            [(int)$dmg['concern_id'], (int)$dmg['variant_id'], (string)$dmg['location']]
        ) ?: 0);
        $unitPrice = (float)($dmg['price'] ?: $dmg['cost_price'] ?: 0);
        $editItem = [
            'variant_id' => (int)$dmg['variant_id'],
            'tag_code' => (string)($dmg['product_code'] ?: ('#' . $dmg['variant_id'])),
            'category_name' => (string)($dmg['category_name'] ?? 'General'),
            'variant_name' => (string)$dmg['variant_name'],
            'size' => (string)($dmg['size'] ?? ''),
            'available_qty' => $liveAvailable + (float)$dmg['qty'],
            'qty' => (float)$dmg['qty'],
            'reason' => (string)$dmg['reason'],
            'unit_price' => $unitPrice,
            'photo_url' => !empty($dmg['photo_url']) ? CloudinaryService::url((string)$dmg['photo_url']) : '',
        ];
        $locations = $this->getAvailableLocations((int)$dmg['concern_id']);
        if (!in_array((string)$dmg['location'], $locations, true)) {
            $locations[] = (string)$dmg['location'];
        }
        $this->render('concern/concern_damage_entry', [
            'pageTitle' => 'Edit Concern Damage',
            'currentModule' => 'concern_damage',
            'selectedCid' => (int)$dmg['concern_id'],
            'concernName' => (string)($dmg['concern_name'] ?? ''),
            'locations' => $locations,
            'editDamage' => $dmg,
            'editItem' => $editItem,
        ]);
    }

    public function outward(): void {
        ModuleGuard::enforce('concern_damage', 'add');
        $this->ensureDamageOutwardSchema();
        $cid = $this->requestConcernId();
        $allConcerns = DB::fetchAll(
            "SELECT id, name, code FROM concerns WHERE status = 'active' ORDER BY name ASC"
        );
        $outwardSql = "SELECT o.id, o.outward_no, o.destination_concern_id, o.status, o.created_at,
                              c.name AS destination_name,
                              COALESCE(SUM(oi.qty), 0) AS total_qty,
                              GROUP_CONCAT(DISTINCT CASE WHEN TRIM(COALESCE(v.product_code, '')) REGEXP '^[0-9]+$' THEN CONCAT('GRMV', LPAD(TRIM(v.product_code), 3, '0')) ELSE NULLIF(TRIM(v.product_code), '') END ORDER BY oi.id SEPARATOR ', ') AS scanned_codes
                       FROM outwards o
                       LEFT JOIN concerns c ON c.id = o.destination_concern_id
                       LEFT JOIN outward_items oi ON oi.outward_id = o.id
                       LEFT JOIN variants v ON v.id = oi.variant_id
                       WHERE o.damage_transfer = 1";
        $outwardParams = [];
        if ($cid) {
            $outwardSql .= " AND o.concern_id = ?";
            $outwardParams[] = $cid;
        }
        $outwardSql .= " GROUP BY o.id ORDER BY o.id DESC LIMIT 50";

        $availableDamagedStocks = [];
        if ($cid) {
            $availableDamagedStocks = DB::fetchAll(
                "SELECT sl.variant_id, v.product_code, v.name AS variant_name, v.size,
                        SUM(sl.qty_in - sl.qty_out) AS available_qty
                 FROM stock_ledger sl
                 JOIN variants v ON v.id = sl.variant_id
                 WHERE sl.concern_id = ?
                   AND sl.location LIKE '%:DAMAGED'
                 GROUP BY sl.variant_id, v.product_code, v.name, v.size
                 HAVING available_qty > 0
                 ORDER BY v.name ASC, v.size ASC",
                [$cid]
            );
            foreach ($availableDamagedStocks as &$dmgStock) {
                $rawPhoto = $this->getExistingDamagePhotoUrl((int)$cid, (int)$dmgStock['variant_id']);
                $dmgStock['damage_photo_url'] = $rawPhoto ? CloudinaryService::url($rawPhoto) : '';
            }
            unset($dmgStock);
        }

        $this->render('concern/concern_damage_outward', [
            'pageTitle' => 'Damage Outward',
            'currentModule' => 'concern_damage',
            'selectedCid' => $cid,
            'allConcerns' => $allConcerns,
            'availableDamagedStocks' => $availableDamagedStocks,
            'outwards' => DB::fetchAll($outwardSql, $outwardParams),
        ]);
    }

    public function scanOutward(): void {
        ModuleGuard::enforce('concern_damage', 'add');
        $this->validateCsrf();
        $this->ensureDamageOutwardSchema();
        $concernId = $this->requestConcernId();
        $rawTagCode = $_POST['tag_code'] ?? '';
        $tagCode = is_scalar($rawTagCode) ? strtoupper(trim((string)$rawTagCode)) : '';
        if (!$concernId || $tagCode === '' || strlen($tagCode) > 100) {
            $this->renderJson(['success' => false, 'message' => 'Select a concern and scan a damaged-stock label.'], 422);
            return;
        }

        try {
            $variant = $this->resolveConcernDamageTag($concernId, $tagCode);
            $stockRows = $this->getVariantDamagedStockRows($concernId, (int)$variant['id']);
            $availableQty = (int)floor(array_sum(array_map(
                static fn(array $stock): float => (float)$stock['qty'],
                $stockRows
            )));
            if ($availableQty <= 0) {
                throw new \RuntimeException('This label has no available damaged stock in the selected concern.');
            }
            $rawPhotoUrl = $this->getExistingDamagePhotoUrl($concernId, (int)$variant['id']);
            $this->renderJson([
                'success' => true,
                'item' => [
                    'variant_id' => (int)$variant['id'],
                    'tag_code' => $tagCode,
                    'product_code' => (string)$variant['product_code'],
                    'variant_name' => (string)$variant['name'],
                    'category_name' => (string)($variant['category_name'] ?? 'General'),
                    'size' => (string)($variant['size'] ?? ''),
                    'available_qty' => $availableQty,
                    'damage_photo_url' => $rawPhotoUrl ? CloudinaryService::url($rawPhotoUrl) : '',
                ],
            ]);
        } catch (\RuntimeException $e) {
            $this->renderJson(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function storeOutward(): void {
        ModuleGuard::enforce('concern_damage', 'add');
        $this->validateCsrf();
        $this->ensureDamageOutwardSchema();
        $concernId = $this->requestConcernId();
        $destinationConcernId = (int)($_POST['destination_concern_id'] ?? 0);
        $vehicleNumber = trim((string)($_POST['vehicle_number'] ?? ''));
        $driverName = trim((string)($_POST['driver_name'] ?? ''));
        $driverContact = trim((string)($_POST['driver_contact'] ?? ''));
        $transporterName = trim((string)($_POST['transporter_name'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $rawTotalBoxes = $_POST['total_boxes'] ?? '';
        $rawItems = $_POST['scanned_items_json'] ?? '';
        $items = is_string($rawItems) ? json_decode($rawItems, true) : null;

        $redirectUrl = '/m/concern_damage/outward' . (Auth::isSuperAdmin() && $concernId ? '?concern_id=' . $concernId : '');
        $transactionStarted = false;
        try {
            $compactVehicleNumber = preg_replace('/[\s-]+/', '', strtoupper($vehicleNumber));
            if (
                !$concernId ||
                $destinationConcernId <= 0 ||
                $destinationConcernId === $concernId
            ) {
                throw new \RuntimeException('Select a source concern and a different destination concern.');
            }
            if (
                $vehicleNumber !== ''
                && ($compactVehicleNumber === null
                    || !preg_match('/^(?:[A-Z]{2}\d{1,2}[A-Z]{1,3}\d{1,4}|\d{2}BH\d{4}[A-Z]{1,2})$/D', $compactVehicleNumber))
            ) {
                throw new \RuntimeException('Enter a valid vehicle registration number, such as TN 12 AB 1234.');
            }
            if ($driverName !== '' && !preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'-]{0,99}$/u", $driverName)) {
                throw new \RuntimeException('Driver name must contain only letters, spaces, apostrophes, periods, or hyphens.');
            }
            if ($driverContact !== '' && !preg_match('/^[6-9][0-9]{9}$/D', $driverContact)) {
                throw new \RuntimeException('Driver contact must be a valid 10-digit Indian mobile number.');
            }
            if (strlen($transporterName) > 150 || strlen($notes) > 2000) {
                throw new \RuntimeException('Transporter name or notes exceed the allowed length.');
            }
            if (!is_scalar($rawTotalBoxes) || !preg_match('/^\d+$/D', trim((string)$rawTotalBoxes)) ||
                (int)$rawTotalBoxes < 1 || (int)$rawTotalBoxes > 99999) {
                throw new \RuntimeException('Total boxes/cartons must be a whole number between 1 and 99999.');
            }
            if (!is_array($items) || !$items || count($items) > 500) {
                throw new \RuntimeException('Scan at least one damaged-stock item before dispatching.');
            }
            if (!DB::fetch("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$destinationConcernId])) {
                throw new \RuntimeException('The selected destination concern does not exist or is inactive.');
            }

            $quantitiesByVariant = [];
            foreach ($items as $item) {
                if (!is_array($item) || !is_scalar($item['variant_id'] ?? null) || !is_scalar($item['qty'] ?? null) ||
                    !is_numeric($item['qty'])) {
                    throw new \RuntimeException('The scanned damage outward items are invalid. Please scan them again.');
                }
                $variantId = filter_var($item['variant_id'], FILTER_VALIDATE_INT);
                $qty = (float)$item['qty'];
                if (!$variantId || $variantId < 1 || !is_finite($qty) || $qty < 1 || abs($qty - round($qty)) > 0.000001) {
                    throw new \RuntimeException('Each damaged-stock quantity must be a whole number greater than zero.');
                }
                $quantitiesByVariant[(int)$variantId] = ($quantitiesByVariant[(int)$variantId] ?? 0) + $qty;
            }

            $damagePhotoUrlsByVariant = [];
            foreach ($quantitiesByVariant as $variantId => $_requestedQty) {
                $damageImage = $this->getDamageImageUpload('damage_images', (int)$variantId);
                if ($damageImage) {
                    $damagePhotoUrlsByVariant[$variantId] = CloudinaryService::uploadImageToCloudinary($damageImage, 'damage-outward');
                } else {
                    $damagePhotoUrlsByVariant[$variantId] = $this->getExistingDamagePhotoUrl($concernId, (int)$variantId);
                }
            }
            DB::beginTransaction();
            $transactionStarted = true;
            $source = DB::fetch(
                "SELECT id FROM concerns WHERE id = ? AND status = 'active' FOR UPDATE",
                [$concernId]
            );
            $destination = DB::fetch(
                "SELECT id, name FROM concerns WHERE id = ? AND status = 'active' FOR UPDATE",
                [$destinationConcernId]
            );
            if (!$source) {
                throw new \RuntimeException('The selected source concern is no longer active.');
            }
            if (!$destination || $destinationConcernId === $concernId) {
                throw new \RuntimeException('The selected destination concern is no longer available.');
            }

            $today = date('Ymd');
            $outwardNo = OutwardController::nextOutwardNo();
            $gatePassNo = 'GP-' . $today . '-' . substr($outwardNo, 4);
            $productionUnitId = (int)DB::fetchValue(
                "SELECT id FROM production_units WHERE concern_id = ? ORDER BY id ASC LIMIT 1",
                [$concernId]
            ) ?: 1;

            DB::query(
                "INSERT INTO outwards (
                    concern_id, production_unit_id, outward_no, gate_pass_no, transfer_type,
                    destination_concern_id, outward_date, location, warehouse_name, total_boxes,
                    vehicle_number, driver_name, driver_contact, transporter_name, notes,
                    status, dispatched_at, created_by, damage_transfer, damage_photo_url, created_at
                 ) VALUES (?, ?, ?, ?, 'concern', ?, CURDATE(), 'Damage Stock', ?, ?, ?, ?, ?, ?, ?, 'DISPATCHED', NOW(), ?, 1, NULL, NOW())",
                [
                    $concernId, $productionUnitId, $outwardNo, $gatePassNo,
                    $destinationConcernId, $destination['name'], (int)$rawTotalBoxes,
                    $vehicleNumber, $driverName, $driverContact, $transporterName,
                    $notes, Auth::id(),
                ]
            );
            $outwardId = (int)DB::lastInsertId();

            foreach ($quantitiesByVariant as $variantId => $requestedQty) {
                $variant = DB::fetch(
                    "SELECT id FROM variants WHERE id = ? AND concern_id = ? FOR UPDATE",
                    [$variantId, $concernId]
                );
                if (!$variant) {
                    throw new \RuntimeException('A scanned item does not belong to the selected source concern.');
                }
                $stockRows = $this->getVariantDamagedStockRows($concernId, $variantId, true);
                $availableQty = array_sum(array_map(
                    static fn(array $stock): float => (float)$stock['qty'],
                    $stockRows
                ));
                if ($requestedQty > $availableQty + 0.0001) {
                    throw new \RuntimeException("Only {$availableQty} damaged piece(s) remain for variant #{$variantId}.");
                }

                DB::query(
                    "INSERT INTO outward_items (concern_id, outward_id, variant_id, qty, damage_photo_url) VALUES (?, ?, ?, ?, ?)",
                    [$concernId, $outwardId, $variantId, $requestedQty, $damagePhotoUrlsByVariant[$variantId] ?? null]
                );

                $remainingQty = $requestedQty;
                foreach ($stockRows as $stock) {
                    if ($remainingQty <= 0.00001) {
                        break;
                    }
                    $dispatchQty = min($remainingQty, (float)$stock['qty']);
                    if ($dispatchQty <= 0) {
                        continue;
                    }
                    StockService::move(
                        $concernId,
                        $variantId,
                        (string)$stock['location'],
                        0.00,
                        $dispatchQty,
                        'Damage Outward',
                        $outwardId,
                        "Damaged stock dispatched under {$outwardNo} to {$destination['name']}"
                    );
                    $remainingQty -= $dispatchQty;
                }
                if ($remainingQty > 0.0001) {
                    throw new \RuntimeException("Damaged stock changed while dispatching variant #{$variantId}.");
                }
                StockService::move(
                    $concernId,
                    $variantId,
                    "IN_TRANSIT:OUTWARD:{$outwardId}",
                    $requestedQty,
                    0.00,
                    'Outward Transit',
                    $outwardId,
                    "Damaged stock in transit under {$outwardNo}"
                );

                // Mark or reduce matching open damages records for this concern & variant
                $toConsume = $requestedQty;
                $openDamageRows = DB::fetchAll(
                    "SELECT id, qty FROM damages
                     WHERE concern_id = ? AND variant_id = ?
                       AND COALESCE(status, 'LOGGED') IN ('LOGGED', 'INSPECTED')
                       AND qty > 0
                     ORDER BY id ASC
                     FOR UPDATE",
                    [$concernId, $variantId]
                );
                foreach ($openDamageRows as $openDmg) {
                    if ($toConsume <= 0.00001) {
                        break;
                    }
                    $openQty = (float)$openDmg['qty'];
                    if ($openQty <= $toConsume + 0.00001) {
                        DB::query(
                            "UPDATE damages
                             SET status = 'RESOLVED',
                                 resolution_reason = ?,
                                 resolved_by = ?,
                                 resolved_at = NOW()
                             WHERE id = ?",
                            ["Outwarded under {$outwardNo} to {$destination['name']}", Auth::id(), (int)$openDmg['id']]
                        );
                        $toConsume -= $openQty;
                    } else {
                        DB::query(
                            "UPDATE damages SET qty = ? WHERE id = ?",
                            [round($openQty - $toConsume, 2), (int)$openDmg['id']]
                        );
                        $toConsume = 0.0;
                    }
                }
            }

            DB::commit();
            $transactionStarted = false;
            $this->flash('success', "Damage outward {$outwardNo} dispatched to {$destination['name']}.");
        } catch (\Throwable $e) {
            if ($transactionStarted) {
                DB::rollBack();
            }
            $this->flash('error', 'Damage outward failed: ' . $e->getMessage());
        }

        $this->redirect($redirectUrl);
    }

    public function scan(): void {
        ModuleGuard::enforce('concern_damage', 'add');
        $this->validateCsrf();
        $concernId = $this->requestConcernId();
        $rawTagCode = $_POST['tag_code'] ?? '';
        $tagCode = is_scalar($rawTagCode) ? strtoupper(trim((string)$rawTagCode)) : '';
        if (!$concernId || $tagCode === '' || strlen($tagCode) > 100) {
            $this->renderJson(['success' => false, 'message' => 'Select a concern and scan a product label.'], 422);
            return;
        }

        try {
            $variant = $this->resolveConcernDamageTag($concernId, $tagCode);
            $availableStockRows = $this->getVariantAvailableStockRows($concernId, (int)$variant['id']);
            $availableQty = array_sum(array_map(
                static fn(array $stock): float => (float)$stock['qty'],
                $availableStockRows
            ));
            if ($availableQty <= 0) {
                throw new \RuntimeException('No available stock for this label in the selected concern.');
            }
            $this->renderJson([
                'success' => true,
                'item' => [
                    'variant_id' => (int)$variant['id'],
                    'tag_code' => $tagCode,
                    'product_code' => (string)$variant['product_code'],
                    'variant_name' => (string)$variant['name'],
                    'category_name' => (string)($variant['category_name'] ?? 'General'),
                    'size' => (string)($variant['size'] ?? ''),
                    'available_qty' => $availableQty,
                    'unit_price' => (float)($variant['price'] ?: $variant['mrp']),
                ],
            ]);
        } catch (\RuntimeException $e) {
            $this->renderJson(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function store(): void {
        ModuleGuard::enforce('concern_damage', 'add');
        $this->validateCsrf();
        $cid = $this->requestConcernId();
        $rawItems = $_POST['scanned_items'] ?? '';
        $items = is_string($rawItems) ? json_decode($rawItems, true) : null;
        if (!$cid || !$this->getAvailableLocations($cid) || !is_array($items) || !$items || count($items) > 500) {
            $this->flash('error', 'Select a concern with available stock and scan at least one product label.');
            $this->redirect('/m/concern_damage/new' . (Auth::isSuperAdmin() && $cid ? '?concern_id=' . $cid : ''));
            return;
        }

        try {
            $validatedItems = $this->validateScannedDamageItems($cid, $items);
            $photoUrlsByVariant = [];
            foreach ($validatedItems as $item) {
                $variantId = (int)$item['variant_id'];
                $damageImage = $this->getDamageImageUpload('concern_damage_images', $variantId);
                $photoUrlsByVariant[$variantId] = CloudinaryService::uploadImageToCloudinary($damageImage, 'concern-damage');
            }
            DB::beginTransaction();
            foreach ($validatedItems as $item) {
                $remainingQty = (float)$item['qty'];
                $stockRows = $this->getVariantAvailableStockRows($cid, $item['variant_id'], true);
                foreach ($stockRows as $stock) {
                    if ($remainingQty <= 0.00001) {
                        break;
                    }
                    $damageQty = min($remainingQty, (float)$stock['qty']);
                    if ($damageQty <= 0) {
                        continue;
                    }
                    DamageService::log(
                        $cid,
                        $item['variant_id'],
                        'EXACT',
                        (string)$stock['location'],
                        $damageQty,
                        $item['reason'],
                        null,
                        Auth::id(),
                        $photoUrlsByVariant[$item['variant_id']] ?? null,
                        'MODERATE',
                        'CONCERN',
                        true
                    );
                    $remainingQty -= $damageQty;
                }
                if ($remainingQty > 0.00001) {
                    throw new \RuntimeException(
                        "Only " . ((float)$item['qty'] - $remainingQty) . " piece(s) remain for {$item['variant_name']} in this concern."
                    );
                }
            }
            DB::commit();
            $this->flash('success', count($validatedItems) . ' damage case(s) logged; stock moved to quarantine.');
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to record concern damage: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage' . (Auth::isSuperAdmin() && $cid ? '?concern_id=' . $cid : ''));
    }

    private function requestConcernId(): ?int {
        if (Auth::isSuperAdmin()) {
            if (array_key_exists('concern_id', $_GET) || array_key_exists('concern_id', $_POST)) {
                $rawConcernId = array_key_exists('concern_id', $_GET)
                    ? $_GET['concern_id']
                    : $_POST['concern_id'];
                if (!is_scalar($rawConcernId) || trim((string)$rawConcernId) === '') {
                    return null;
                }
                $concernId = filter_var($rawConcernId, FILTER_VALIDATE_INT);
                return $concernId && $concernId > 0 ? (int)$concernId : null;
            }

            $concernId = Auth::concernId();
            return $concernId ? (int)$concernId : null;
        }

        $concernId = Auth::concernId();
        return $concernId ? (int)$concernId : null;
    }

    private function getAvailableLocations(?int $concernId): array {
        if (!$concernId) {
            return [];
        }

        $rows = DB::fetchAll(
            "SELECT DISTINCT location
             FROM stocks
             WHERE concern_id = ? AND qty > 0
               AND CHAR_LENGTH(location) <= 50
               AND location NOT LIKE '%:DAMAGED'
               AND location NOT LIKE '%:RESERVED'
               AND location NOT LIKE '%IN_TRANSIT%'
             ORDER BY location ASC",
            [$concernId]
        );
        return array_values(array_filter(array_map(
            static fn(array $row): string => trim((string)$row['location']),
            $rows
        )));
    }

    private function ensureDamageOutwardSchema(): void {
        if (self::$damageOutwardSchemaEnsured || \App\Core\SchemaGuard::isReady('damage_outward_schema')) {
            self::$damageOutwardSchemaEnsured = true;
            return;
        }
        $columns = array_column(DB::fetchAll("DESCRIBE `outwards`"), 'Field');
        if (!in_array('damage_transfer', $columns, true)) {
            DB::query("ALTER TABLE `outwards` ADD COLUMN `damage_transfer` TINYINT(1) NOT NULL DEFAULT 0 AFTER `destination_concern_id`");
        }
        if (!in_array('damage_photo_url', $columns, true)) {
            DB::query("ALTER TABLE `outwards` ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `damage_transfer`");
        }
        $outwardItemColumns = array_column(DB::fetchAll("DESCRIBE `outward_items`"), 'Field');
        if (!in_array('damage_photo_url', $outwardItemColumns, true)) {
            DB::query("ALTER TABLE `outward_items` ADD COLUMN `damage_photo_url` VARCHAR(1000) NULL AFTER `qty`");
        }
        self::$damageOutwardSchemaEnsured = true;
        \App\Core\SchemaGuard::markReady('damage_outward_schema');
    }

    private function getExistingDamagePhotoUrl(int $concernId, int $variantId): ?string {
        $photo = DB::fetchValue(
            "SELECT cd.photo_url
             FROM damages cd
             WHERE cd.concern_id = ? AND cd.variant_id = ?
               AND cd.photo_url IS NOT NULL AND TRIM(cd.photo_url) <> ''
               AND cd.status != 'CANCELLED'
             ORDER BY cd.id DESC
             LIMIT 1",
            [$concernId, $variantId]
        );
        if (is_string($photo) && trim($photo) !== '') {
            return trim($photo);
        }
        $inwardPhoto = DB::fetchValue(
            "SELECT oi.damage_photo_url
             FROM outward_items oi
             JOIN outwards o ON o.id = oi.outward_id
             WHERE o.destination_concern_id = ? AND o.damage_transfer = 1
               AND oi.variant_id = ?
               AND oi.damage_photo_url IS NOT NULL AND TRIM(oi.damage_photo_url) <> ''
             ORDER BY oi.id DESC
             LIMIT 1",
            [$concernId, $variantId]
        );
        return (is_string($inwardPhoto) && trim($inwardPhoto) !== '') ? trim($inwardPhoto) : null;
    }

    private function getDamageImageUpload(string $fieldName, int $variantId): ?array {
        $files = $_FILES[$fieldName] ?? null;
        if ($files === null) {
            return null;
        }
        if (!is_array($files)) {
            throw new \RuntimeException('Damage image upload data is invalid.');
        }

        $upload = [];
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $field) {
            if (!isset($files[$field]) || !is_array($files[$field])) {
                throw new \RuntimeException('Damage image upload data is incomplete.');
            }
            $upload[$field] = $files[$field][$variantId] ?? ($field === 'error' ? UPLOAD_ERR_NO_FILE : '');
        }

        return (int)$upload['error'] === UPLOAD_ERR_NO_FILE ? null : $upload;
    }

    private function getVariantDamagedStockRows(int $concernId, int $variantId, bool $forUpdate = false): array {
        $sql = "SELECT location, qty
                FROM stocks
                WHERE concern_id = ? AND variant_id = ? AND qty > 0
                  AND location LIKE '%:DAMAGED'
                ORDER BY location ASC";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        return DB::fetchAll($sql, [$concernId, $variantId]);
    }

    private function getVariantAvailableStockRows(int $concernId, int $variantId, bool $forUpdate = false): array {
        $sql = "SELECT location, qty
                FROM stocks
                WHERE concern_id = ? AND variant_id = ? AND qty > 0
                  AND location NOT LIKE '%:DAMAGED'
                  AND location NOT LIKE '%:RESERVED'
                  AND location NOT LIKE '%IN_TRANSIT%'
                ORDER BY CASE
                    WHEN location = 'Main Store' THEN 0
                    WHEN location = 'Main Store (WH-01)' THEN 1
                    ELSE 2
                END, qty DESC, location ASC";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return DB::fetchAll($sql, [$concernId, $variantId]);
    }

    private function resolveConcernDamageTag(int $concernId, string $tagCode): array {
        $finishedGoodsCode = QrService::parseFinishedGoodsCode($tagCode);
        if ($finishedGoodsCode) {
            $variant = QrService::lookupVariant($tagCode, $concernId);
            if ($variant) {
                return $variant;
            }

            $variant = DB::fetch(
                "SELECT v.id, v.name, v.product_code, v.size, v.price, v.mrp, c.name AS category_name
                 FROM variants v
                 LEFT JOIN categories c ON c.id = v.category_id
                 WHERE v.id = ? AND v.concern_id = ?",
                [(int)$finishedGoodsCode['variant_id'], $concernId]
            );
            if ($variant) {
                return $variant;
            }
        }

        $variantId = QrService::parseVariantId($tagCode);
        if ($variantId) {
            $variant = DB::fetch(
                "SELECT v.id, v.name, v.product_code, v.size, v.price, v.mrp, c.name AS category_name
                 FROM variants v
                 LEFT JOIN categories c ON c.id = v.category_id
                 WHERE v.id = ? AND v.concern_id = ?",
                [$variantId, $concernId]
            );
            if ($variant) {
                return $variant;
            }
        }

        $parsed = QrService::parsePayload($tagCode);
        if ($parsed) {
            $variant = DB::fetch(
                "SELECT v.id, v.name, v.product_code, v.size, v.price, v.mrp, c.name AS category_name
                 FROM variants v
                 LEFT JOIN categories c ON c.id = v.category_id
                 WHERE v.id = ? AND v.concern_id = ? AND v.category_id = ? AND v.subcategory_id = ?",
                [$parsed['variant_id'], $concernId, $parsed['category_id'], $parsed['subcategory_id']]
            );
            if ($variant) {
                return $variant;
            }
        }

        $variants = DB::fetchAll(
            "SELECT v.id, v.name, v.product_code, v.size, v.price, v.mrp, v.attributes,
                    (SELECT pbi.color
                     FROM purchase_bill_items pbi
                     WHERE pbi.concern_id = v.concern_id
                       AND pbi.section_type = 'finished_goods'
                       AND (pbi.variant_id = v.id OR (v.catalog_id IS NOT NULL AND pbi.catalog_id = v.catalog_id))
                       AND COALESCE(pbi.color, '') <> ''
                     ORDER BY pbi.id DESC
                     LIMIT 1) AS purchase_color,
                    c.name AS category_name, sc.name AS subcategory_name
             FROM variants v
             LEFT JOIN categories c ON c.id = v.category_id
             LEFT JOIN subcategories sc ON sc.id = v.subcategory_id
             WHERE v.concern_id = ?",
            [$concernId]
        );
        $matches = [];
        foreach ($variants as $variant) {
            if (strtoupper(trim((string)$variant['product_code'])) === $tagCode) {
                $matches[(int)$variant['id']] = $variant;
                continue;
            }

            $attributes = json_decode((string)($variant['attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            $color = trim((string)($attributes['color'] ?? ''));
            $purchaseColor = trim((string)($variant['purchase_color'] ?? ''));
            $colors = array_unique([$color, $purchaseColor, '', 'STANDARD']);
            $designs = array_unique([
                trim((string)($variant['size'] ?? '')),
                trim((string)($variant['subcategory_name'] ?? '')),
                '',
            ]);
            foreach ($colors as $candidateColor) {
                foreach ($designs as $candidateDesign) {
                    if (QrService::generateTagCode(
                        (string)$variant['name'],
                        $candidateColor,
                        $candidateDesign,
                        (string)$variant['id']
                    ) === $tagCode) {
                        $matches[(int)$variant['id']] = $variant;
                    }
                }
            }
        }

        if (!$matches) {
            throw new \RuntimeException('This QR tag does not match a product in this concern.');
        }
        if (count($matches) !== 1) {
            throw new \RuntimeException('This QR tag matches multiple variants. Scan a unique product label.');
        }

        return reset($matches);
    }

    private function validateScannedDamageItems(int $concernId, array $items): array {
        $validated = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new \RuntimeException('The scanned queue contains an invalid item.');
            }
            $rawVariantId = $item['variant_id'] ?? null;
            $rawQty = $item['qty'] ?? null;
            $rawReason = $item['reason'] ?? null;
            if (!is_scalar($rawVariantId) || !is_scalar($rawReason) || !is_scalar($rawQty) || !is_numeric($rawQty)) {
                throw new \RuntimeException('Each queued item must include a valid variant, quantity, and reason.');
            }
            $variantId = filter_var($rawVariantId, FILTER_VALIDATE_INT);
            $reason = trim((string)$rawReason);
            if (!$variantId || $variantId < 1) {
                throw new \RuntimeException('Each queued item must include a valid variant and quantity.');
            }
            $qty = (float)$rawQty;
            if (!is_finite($qty) || $qty < 1 || abs($qty - round($qty)) > 0.000001) {
                throw new \RuntimeException('Damage quantities must be whole pieces greater than zero.');
            }
            if ($reason === '' || strlen($reason) > 255) {
                throw new \RuntimeException('Enter a damage reason of at most 255 characters for every queued item.');
            }

            $variant = DB::fetch(
                "SELECT id, name FROM variants WHERE id = ? AND concern_id = ?",
                [$variantId, $concernId]
            );
            if (!$variant) {
                throw new \RuntimeException('A queued variant does not belong to this concern.');
            }

            $validated[] = [
                'variant_id' => (int)$variant['id'],
                'variant_name' => (string)$variant['name'],
                'qty' => $qty,
                'reason' => $reason,
            ];
        }

        return $validated;
    }

    public function update(): void {
        ModuleGuard::enforce('concern_damage', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $dmg = DB::fetch("SELECT * FROM damages WHERE id = ?", [$id]);
        if (!$dmg) {
            $this->flash('error', 'Damage record not found.');
            $this->redirect('/m/concern_damage');
        }

        $scannedRaw = $_POST['scanned_items'] ?? '';
        $scannedItems = is_string($scannedRaw) && $scannedRaw !== '' ? json_decode($scannedRaw, true) : null;
        $firstItem = is_array($scannedItems) && !empty($scannedItems[0]) && is_array($scannedItems[0]) ? $scannedItems[0] : null;

        $location = trim($_POST['location'] ?? $dmg['location']);
        $reason   = trim((string)($firstItem['reason'] ?? ($_POST['reason'] ?? $dmg['reason'])));
        $newQty   = (float)($firstItem['qty'] ?? ($_POST['qty'] ?? $dmg['qty']));

        $photoUrl = $dmg['photo_url'] ?? null;
        try {
            $uploadedImage = $this->getDamageImageUpload('concern_damage_images', (int)$dmg['variant_id']);
            if ($uploadedImage) {
                $photoUrl = CloudinaryService::uploadImageToCloudinary($uploadedImage, 'concern-damage');
            }
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed to upload damage image: ' . $e->getMessage());
            $this->redirect('/m/concern_damage/edit?id=' . $id);
            return;
        }

        DB::beginTransaction();
        try {
            $diff = $newQty - (float)$dmg['qty'];
            if (abs($diff) > 0.00001) {
                $damagedLoc = rtrim($location, ':DAMAGED') . ':DAMAGED';
                if (str_ends_with($location, ':DAMAGED')) {
                    $damagedLoc = $location;
                } else {
                    $damagedLoc = $location . ':DAMAGED';
                }
                if ($diff > 0) {
                    StockService::move((int)$dmg['concern_id'], (int)$dmg['variant_id'], $location, 0.00, $diff, 'Concern Damage', $id, "Updated Damage [{$dmg['damage_no']}]: Additional deduction", Auth::id());
                    StockService::move((int)$dmg['concern_id'], (int)$dmg['variant_id'], $damagedLoc, $diff, 0.00, 'Concern Damage', $id, "Updated Damage [{$dmg['damage_no']}]: Additional quarantine", Auth::id());
                } else {
                    StockService::move((int)$dmg['concern_id'], (int)$dmg['variant_id'], $damagedLoc, 0.00, abs($diff), 'Concern Damage', $id, "Updated Damage [{$dmg['damage_no']}]: Reduced quarantine", Auth::id());
                    StockService::move((int)$dmg['concern_id'], (int)$dmg['variant_id'], $location, abs($diff), 0.00, 'Concern Damage', $id, "Updated Damage [{$dmg['damage_no']}]: Restored partial stock", Auth::id());
                }
            }

            DB::query("UPDATE damages SET qty = ?, location = ?, reason = ?, photo_url = ? WHERE id = ?", [$newQty, $location, $reason, $photoUrl, $id]);
            DB::commit();
            $this->flash('success', "Internal damage '{$dmg['damage_no']}' updated successfully.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to update damage: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage');
    }

    public function delete(): void {
        ModuleGuard::enforce('concern_damage', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $dmg = DB::fetch("SELECT * FROM damages WHERE id = ?", [$id]);
        if (!$dmg) {
            $this->flash('error', 'Damage record not found.');
            $this->redirect('/m/concern_damage');
            return;
        }
        if (in_array(strtoupper((string)($dmg['status'] ?? 'LOGGED')), ['RESOLVED', 'CANCELLED'], true)) {
            $this->flash('error', 'Resolved or cancelled damage cases cannot be deleted.');
            $this->redirect('/m/concern_damage');
            return;
        }

        DB::beginTransaction();
        try {
            $hasQuarantine = (int)DB::fetchValue(
                "SELECT COUNT(*) FROM stock_ledger
                 WHERE ref_module = 'Concern Damage' AND ref_id = ? AND qty_in > 0",
                [$id]
            ) > 0;
            if ($hasQuarantine) {
                DamageService::cancel($id, 'Cancelled while removing the damage record.', Auth::id(), 'CONCERN');
            } else {
                StockService::move(
                    (int)$dmg['concern_id'],
                    (int)$dmg['variant_id'],
                    (string)$dmg['location'],
                    (float)$dmg['qty'],
                    0.00,
                    'Concern Damage',
                    $id,
                    "Reversal of deleted Damage [{$dmg['damage_no']}]",
                    Auth::id()
                );
            }
            DB::query("DELETE FROM damages WHERE id = ?", [$id]);
            DB::commit();
            $this->flash('success', "Damage record '{$dmg['damage_no']}' deleted and {$dmg['qty']} units restored to live stock.");
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete damage: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage');
    }

    public function destroy(): void {
        ModuleGuard::enforce('concern_damage', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $dmg = DB::fetch("SELECT * FROM damages WHERE id = ?", [$id]);
        if (!$dmg) {
            $this->flash('error', 'Damage record not found.');
            $this->redirect('/m/concern_damage');
            return;
        }

        $concernId = (int)$dmg['concern_id'];
        $variantId = (int)$dmg['variant_id'];
        $qty = (float)$dmg['qty'];
        $sourceLocation = $dmg['location'] ?: 'Main Store';
        $damagedLocation = DamageService::locationWithState($sourceLocation, 'DAMAGED');
        $status = strtoupper((string)($dmg['status'] ?? 'LOGGED'));

        DB::beginTransaction();
        try {
            // If the damage is in LOGGED or INSPECTED status, deduct the quarantine stock completely
            // so this product quantity is permanently removed from inventory (never restored to live stock).
            if (in_array($status, ['LOGGED', 'INSPECTED'], true)) {
                $hasQuarantine = (int)DB::fetchValue(
                    "SELECT COUNT(*) FROM stock_ledger
                     WHERE ref_module = 'Concern Damage' AND ref_id = ? AND qty_in > 0",
                    [$id]
                ) > 0;

                if ($hasQuarantine) {
                    $currDamagedStock = (float)DB::fetchValue(
                        "SELECT qty FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ? FOR UPDATE",
                        [$concernId, $variantId, $damagedLocation]
                    );
                    $deductQty = min($qty, max(0.0, $currDamagedStock));
                    if ($deductQty > 0.00001) {
                        StockService::move(
                            $concernId,
                            $variantId,
                            $damagedLocation,
                            0.00,
                            $deductQty,
                            'Concern Damage',
                            $id,
                            "Permanently deleted damage case [{$dmg['damage_no']}]; {$deductQty} unit(s) completely removed from inventory.",
                            Auth::id()
                        );
                    }
                }
            }

            // Clean up any zero-balance damaged quarantine stock
            DB::query(
                "DELETE FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ? AND qty <= 0",
                [$concernId, $variantId, $damagedLocation]
            );

            // Permanently delete the damage record from damages
            DB::query("DELETE FROM damages WHERE id = ?", [$id]);

            DB::commit();
            $this->flash('success', "Damage record '{$dmg['damage_no']}' deleted and {$qty} unit(s) completely removed from inventory.");
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to completely delete damage: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage');
    }

    public function resolve(): void {
        ModuleGuard::enforce('concern_damage', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $action = strtoupper(trim($_POST['resolution_action'] ?? ''));
        $reason = trim($_POST['resolution_reason'] ?? '');
        $notes = trim($_POST['resolution_notes'] ?? '');
        $lossAmount = (float)($_POST['loss_amount'] ?? 0);
        $replacementQr = trim($_POST['replacement_qr'] ?? '');

        if (!$id || $action === '') {
            $this->flash('error', 'Invalid resolution parameters.');
            $this->redirect('/m/concern_damage');
            return;
        }

        try {
            if (!(int)DB::fetchValue(
                "SELECT COUNT(*) FROM stock_ledger
                 WHERE ref_module = 'Concern Damage' AND ref_id = ? AND qty_in > 0",
                [$id]
            )) {
                throw new \RuntimeException('This legacy write-off has no quarantined stock to resolve.');
            }
            DamageService::resolve(
                $id,
                $action,
                [
                    'resolution_reason' => $reason,
                    'resolution_notes'  => $notes,
                    'loss_amount'       => $lossAmount,
                    'replacement_qr'    => $replacementQr
                ],
                Auth::id(),
                'CONCERN'
            );
            $this->flash('success', "Concern damage resolved via action '{$action}'.");
        } catch (\Throwable $e) {
            $this->flash('error', 'Resolution failed: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage');
    }

    public function inwardReplacement(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $scannedQr = trim($_POST['scanned_qr'] ?? '');
        $qty = (float)($_POST['inward_qty'] ?? 1);

        if (!$id || $scannedQr === '' || $qty <= 0) {
            $this->flash('error', 'Please provide a valid replacement QR and inward quantity.');
            $this->redirect('/m/concern_damage');
            return;
        }

        try {
            DamageService::inwardReplacement($id, $scannedQr, $qty, Auth::id(), 'CONCERN');
            $this->flash('success', "Replacement inwarded successfully into live AVAILABLE stock.");
        } catch (\Throwable $e) {
            $this->flash('error', 'Inward replacement failed: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage');
    }

    public function cancel(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $reason = trim($_POST['cancel_reason'] ?? 'Cancelled by user');

        try {
            DamageService::cancel($id, $reason, Auth::id(), 'CONCERN');
            $this->flash('success', "Damage record was cancelled and stock restored to AVAILABLE.");
        } catch (\Throwable $e) {
            $this->flash('error', 'Cancellation failed: ' . $e->getMessage());
        }

        $this->redirect('/m/concern_damage');
    }

    public function exportConcernDamage(): void {
        $cid = $this->requestConcernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT cd.*, v.name AS variant_name, v.product_code, v.size, v.price, u.name AS user_name,
                       con.name AS concern_name, con.code AS concern_code
                FROM damages cd
                JOIN variants v ON cd.variant_id = v.id
                LEFT JOIN concerns con ON cd.concern_id = con.id
                LEFT JOIN users u ON cd.created_by = u.id";
        $params = [];
        $where = [];
        if ($cid) {
            $where[] = "cd.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(cd.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        \App\Services\ExportService::applySearchFilter($where, $params, ['cd.damage_no', 'v.name', 'v.product_code', 'cd.reason', 'cd.location']);
        $reqStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
        if (in_array($reqStatus, ['LOGGED', 'INSPECTED', 'RESOLVED', 'CANCELLED'], true)) {
            $where[] = "COALESCE(cd.status, 'LOGGED') = ?";
            $params[] = $reqStatus;
        } else {
            $where[] = "NOT (COALESCE(cd.status, 'LOGGED') = 'RESOLVED' AND COALESCE(cd.resolution_reason, '') LIKE 'Outwarded under %')";
        }
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY cd.id DESC";
        $damages = DB::fetchAll($sql, $params);

        $headers = [
            'Damage No', 'Date', 'Product Code', 'Variant Name', 'Size', 
            'Damaged Qty', 'Unit Cost (₹)', 'Est. Loss (₹)', 'Reason', 'Logged By', 'Concern'
        ];

        $rows = [];
        $totQty = 0;
        $totLoss = 0;
        foreach ($damages as $d) {
            $loss = (float)$d['qty'] * (float)($d['price'] ?? 0);
            $totQty += (float)$d['qty'];
            $totLoss += $loss;
            $rows[] = [
                $d['damage_no'],
                date('d M Y, h:i A', strtotime($d['created_at'])),
                \App\Services\QrService::formatBrandVariantCode((int)($d['variant_id'] ?? 0)) ?: $d['product_code'],
                $d['variant_name'],
                $d['size'] ?? '-',
                (float)$d['qty'],
                '₹' . number_format((float)($d['price'] ?? 0), 2),
                '₹' . number_format($loss, 2),
                $d['reason'] ?? '-',
                $d['user_name'] ?? 'System',
                $d['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = ['Total: ' . count($damages) . ' Records', '', '', '', '', $totQty, '', '₹' . number_format($totLoss, 2), '', '', ''];
        $metadata = [
            'Report Title' => 'Internal Concern Damages & Scrap Write-offs',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Incident Records' => count($damages),
            'Total Damaged Units' => number_format($totQty, 2),
            'Total Valuation Loss' => '₹' . number_format($totLoss, 2)
        ];

        $filename = 'damages_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Internal Damage & Write-offs Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Internal Damage & Write-offs Report', $metadata, $headers, $rows, $totals);
        }
    }
}
