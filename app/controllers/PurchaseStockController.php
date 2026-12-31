<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Auth;
use App\Core\DB;
use App\Core\ModuleGuard;
use App\Services\AuditLog;
use App\Services\PurchaseBillSourceService;
use App\Services\PurchaseDamageService;
use App\Services\PurchaseStockItemOverrideService;
use App\Services\RollRegistryService;
use App\Services\StockService;

class PurchaseStockController extends Controller {

    public function index(): void {
        ModuleGuard::enforce('purchase_stocks', 'view');

        $isSuperAdmin = Auth::isSuperAdmin();
        $selectedCid = Auth::concernId();

        $activeTab = trim($_GET['tab'] ?? 'rolls');
        if (!in_array($activeTab, ['rolls', 'garment_other', 'damage', 'ledger'], true)) {
            $activeTab = 'rolls';
        }

        $search = trim($_GET['q'] ?? '');
        $supplierFilter = (int)($_GET['supplier_id'] ?? 0);
        $statusFilter = trim($_GET['status'] ?? '');
        PurchaseDamageService::initTable();
        PurchaseStockItemOverrideService::initTable();

        // Base where condition builder
        $buildWhere = function(string $secType) use ($selectedCid, $search, $supplierFilter, $statusFilter) {
            $where = ["pbi.section_type = ?"];
            $params = [$secType];

            // Purchase Stocks strictly shows items added to stock via the "Add to Stock" action (inward_status = 'completed')
            if ($statusFilter === 'pending') {
                $where[] = "COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'pending'";
            } elseif ($statusFilter === 'all') {
                // Shows all items regardless of inward status
            } else {
                // Default & 'in_stock': strictly only items where Add to Stock was clicked (inward_status = 'completed')
                $where[] = "COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'";
            }

            if ($selectedCid) {
                $where[] = "pbi.concern_id = ?";
                $params[] = $selectedCid;
            }

            if (!empty($search)) {
                $like = "%{$search}%";
                $where[] = "(pbi.item_code LIKE ? OR pbi.item_name LIKE ? OR pbi.pattern LIKE ? OR pbi.color LIKE ? OR pbi.specification LIKE ? OR pb.bill_no LIKE ? OR s.name LIKE ? OR s.company_name LIKE ?)";
                $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like]);
            }

            if ($supplierFilter > 0) {
                $where[] = "pb.supplier_id = ?";
                $params[] = $supplierFilter;
            }

            return ['sql' => implode(' AND ', $where), 'params' => $params];
        };

        // 1. Fetch Fabric Rolls (Individual batches)
        PurchaseBillSourceService::ensureBrandSchema();
        $rollsWhere = $buildWhere('rolls');
        $rolls = DB::fetchAll(
            "SELECT pbi.*, pb.bill_no, pb.bill_date, pb.supplier_invoice_no, COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') AS inward_status, pb.payment_status,
                    COALESCE(prog.allocated_qty, 0) AS allocated_qty,
                    COALESCE(prog.allocated_weight, 0) AS allocated_weight,
                    COALESCE(damage.damaged_qty, 0) AS damaged_qty,
                    COALESCE(damage.damaged_weight, 0) AS damaged_weight,
                    s.name AS supplier_name, s.company_name AS supplier_company,
                    c.name AS concern_name, c.code AS concern_code
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN suppliers s ON pb.supplier_id = s.id
             LEFT JOIN concerns c ON pbi.concern_id = c.id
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
             ) damage ON damage.purchase_bill_item_id = pbi.id
             WHERE {$rollsWhere['sql']}
             ORDER BY pbi.id DESC",
            $rollsWhere['params']
        );
        $rolls = PurchaseStockItemOverrideService::applyToItems($rolls);
        $rolls = array_values(array_filter($rolls, static fn(array $r): bool => empty($r['is_deleted'])));
        foreach ($rolls as &$r) {
            $r['available_qty'] = max(0.0, (float)$r['qty'] - (float)$r['allocated_qty'] - (float)$r['damaged_qty']);
            $r['available_weight'] = max(0.0, (float)($r['net_weight'] ?? 0) - (float)$r['allocated_weight'] - (float)$r['damaged_weight']);
            $r['available_value'] = max(0.0, (float)$r['available_qty'] * (float)($r['unit_price'] ?? 0));
        }
        unset($r);

        // Fetch Consolidated Color & Design Roll Stock Registry (read-only; syncSpecs runs on writes)
        RollRegistryService::ensureSpecsPopulated($selectedCid);
        $consolidatedRolls = RollRegistryService::getConsolidatedStock($selectedCid, $search, $supplierFilter);
        $rollViewMode = trim($_GET['view'] ?? 'consolidated');

        // 2. Fetch Other Garment Supplies & Trims
        $otherWhere = $buildWhere('garment_other');
        $garmentOther = DB::fetchAll(
            "SELECT pbi.*, pb.bill_no, pb.bill_date, DATE(pb.created_at) AS bill_created_date, pb.supplier_invoice_no, COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') AS inward_status, pb.payment_status,
                    COALESCE(damage.damaged_qty, 0) AS damaged_qty,
                    COALESCE(damage.damaged_weight, 0) AS damaged_weight,
                    COALESCE(damage.estimated_loss, 0) AS estimated_loss,
                    s.name AS supplier_name, s.company_name AS supplier_company,
                    c.name AS concern_name, c.code AS concern_code
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN suppliers s ON pb.supplier_id = s.id
             LEFT JOIN concerns c ON pbi.concern_id = c.id
             LEFT JOIN (
                 SELECT purchase_bill_item_id, SUM(qty) AS damaged_qty,
                        SUM(damaged_weight) AS damaged_weight, SUM(estimated_loss) AS estimated_loss
                 FROM purchase_damage_quarantine
                 WHERE item_type = 'garment_other'
                 GROUP BY purchase_bill_item_id
             ) damage ON damage.purchase_bill_item_id = pbi.id
             WHERE {$otherWhere['sql']}
             ORDER BY pbi.id DESC",
            $otherWhere['params']
        );
        $garmentOther = PurchaseStockItemOverrideService::applyToItems($garmentOther);
        $garmentOther = array_values(array_filter($garmentOther, static fn(array $r): bool => empty($r['is_deleted'])));
        foreach ($garmentOther as &$item) {
            $item['available_qty'] = max(0.0, (float)$item['qty'] - (float)$item['damaged_qty']);
            $item['available_weight'] = max(0.0, (float)($item['net_weight'] ?? 0) - (float)$item['damaged_weight']);
            $item['available_value'] = max(0.0, (float)$item['total_price'] - (float)$item['estimated_loss']);
        }
        unset($item);

        // 3. Fetch Finished Goods
        $finishedWhere = $buildWhere('finished_goods');
        $finishedGoods = DB::fetchAll(
            "SELECT pbi.*, pb.bill_no, pb.bill_date, pb.supplier_invoice_no, COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') AS inward_status, pb.payment_status,
                    s.name AS supplier_name, s.company_name AS supplier_company,
                    c.name AS concern_name, c.code AS concern_code,
                    v.product_code AS variant_product_code, v.name AS variant_name, v.size AS variant_size, v.attributes AS variant_attributes, v.mrp AS variant_mrp,
                    cat.name AS category_name,
                    subcat.name AS subcategory_name,
                    COALESCE(NULLIF(variant_catalog.main_category_code, ''), cat.code) AS main_category_code,
                    COALESCE(NULLIF(variant_catalog.sub_category_code, ''), subcat.code) AS sub_category_code,
                    COALESCE(NULLIF(variant_catalog.sub_sub_category_code, ''), subsub.code) AS sub_sub_category_code,
                    subsub.name AS sub_subcategory_name,
                    (SELECT st.qty FROM stocks st WHERE st.variant_id = pbi.variant_id AND st.concern_id = pbi.concern_id AND st.location = 'Main Store' LIMIT 1) AS live_variant_stock,
                    COALESCE(label_jobs.generated_qty, 0) AS label_generated_qty,
                    label_jobs.label_latest_job_id AS label_latest_job_id,
                    (SELECT lj.qr_payload FROM label_jobs lj
                     WHERE lj.concern_id = pbi.concern_id AND lj.ref_id = pbi.id AND lj.label_type = 'purchase_fg'
                       AND lj.id > COALESCE((SELECT stock_override.label_job_baseline_id
                                             FROM purchase_stock_item_overrides stock_override
                                             WHERE stock_override.concern_id = pbi.concern_id
                                               AND stock_override.purchase_bill_item_id = pbi.id), 0)
                     ORDER BY lj.id DESC LIMIT 1) AS fg_label_qr_payload,
                    (SELECT lj.item_title FROM label_jobs lj
                     WHERE lj.concern_id = pbi.concern_id AND lj.ref_id = pbi.id AND lj.label_type = 'purchase_fg'
                       AND lj.id > COALESCE((SELECT stock_override.label_job_baseline_id
                                             FROM purchase_stock_item_overrides stock_override
                                             WHERE stock_override.concern_id = pbi.concern_id
                                               AND stock_override.purchase_bill_item_id = pbi.id), 0)
                     ORDER BY lj.id DESC LIMIT 1) AS fg_label_title,
                    (SELECT lj.item_code FROM label_jobs lj
                     WHERE lj.concern_id = pbi.concern_id AND lj.ref_id = pbi.id AND lj.label_type = 'purchase_fg'
                       AND lj.id > COALESCE((SELECT stock_override.label_job_baseline_id
                                             FROM purchase_stock_item_overrides stock_override
                                             WHERE stock_override.concern_id = pbi.concern_id
                                               AND stock_override.purchase_bill_item_id = pbi.id), 0)
                     ORDER BY lj.id DESC LIMIT 1) AS fg_label_code
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN suppliers s ON pb.supplier_id = s.id
             LEFT JOIN concerns c ON pbi.concern_id = c.id
             LEFT JOIN variants v ON pbi.variant_id = v.id
             LEFT JOIN categories cat ON v.category_id = cat.id
             LEFT JOIN subcategories subcat ON v.subcategory_id = subcat.id
             LEFT JOIN catalogs variant_catalog ON variant_catalog.id = v.catalog_id
             LEFT JOIN sub_subcategories subsub ON subsub.id = variant_catalog.sub_sub_category_id
             LEFT JOIN (
                 SELECT lj.concern_id, lj.ref_id, SUM(lj.qty) AS generated_qty,
                        MAX(lj.id) AS label_latest_job_id
                 FROM label_jobs lj
                 LEFT JOIN purchase_stock_item_overrides stock_override
                   ON stock_override.concern_id = lj.concern_id
                  AND stock_override.purchase_bill_item_id = lj.ref_id
                  AND stock_override.section_type = 'finished_goods'
                 WHERE lj.label_type = 'purchase_fg'
                   AND lj.id > COALESCE(stock_override.label_job_baseline_id, 0)
                 GROUP BY lj.concern_id, lj.ref_id
             ) label_jobs ON label_jobs.concern_id = pbi.concern_id AND label_jobs.ref_id = pbi.id
             WHERE {$finishedWhere['sql']}
             ORDER BY pbi.id DESC",
            $finishedWhere['params']
        );
        $finishedGoods = PurchaseStockItemOverrideService::applyToItems($finishedGoods);
        $finishedGoods = array_values(array_filter($finishedGoods, static fn(array $r): bool => empty($r['is_deleted'])));
        foreach ($finishedGoods as &$item) {
            $item['label_generation_complete'] =
                (float)$item['qty'] > 0 &&
                (float)$item['label_generated_qty'] >= (float)$item['qty'] &&
                !empty($item['fg_label_qr_payload']) &&
                (int)($item['label_latest_job_id'] ?? 0) > (int)($item['label_job_baseline_id'] ?? 0);
        }
        unset($item);

        // Calculate KPI Metrics across current concern scope (strictly inwarded stocks: inward_status = 'completed')
        $metricWhere = ["COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'"];
        $metricParams = [];
        if ($selectedCid) {
            $metricWhere[] = "pbi.concern_id = ?";
            $metricParams[] = $selectedCid;
        }

        $allMetrics = DB::fetchAll(
            "SELECT pbi.section_type,
                    SUM(COALESCE(stock_override.qty, pbi.qty)) AS total_qty,
                    SUM(COALESCE(pbi.net_weight, 0)) AS total_weight,
                    SUM(COALESCE(stock_override.total_value, pbi.total_price)) AS total_val,
                    SUM(COALESCE(stock_override.mrp, pbi.mrp, 0) * COALESCE(stock_override.qty, pbi.qty)) AS total_mrp_val,
                    COUNT(pbi.id) AS item_count
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN purchase_stock_item_overrides stock_override
               ON stock_override.concern_id = pbi.concern_id
              AND stock_override.purchase_bill_item_id = pbi.id
              AND stock_override.section_type = pbi.section_type
             WHERE " . implode(' AND ', $metricWhere) . "
             GROUP BY pbi.section_type",
            $metricParams
        );

        $metrics = [
            'rolls_qty'        => 0.0,
            'rolls_weight'     => 0.0,
            'rolls_value'      => 0.0,
            'rolls_count'      => 0,
            'other_qty'        => 0.0,
            'other_count'      => 0,
            'other_value'      => 0.0,
            'finished_qty'     => 0.0,
            'finished_count'   => 0,
            'finished_value'   => 0.0,
            'finished_mrp_val' => 0.0,
            'grand_value'      => 0.0,
        ];

        $consolidatedRollMetrics = RollRegistryService::getConsolidatedStock($selectedCid);
        $metrics['rolls_qty']    = 0.0;
        $metrics['rolls_weight'] = 0.0;
        $metrics['rolls_value']  = 0.0;
        $metrics['rolls_count']  = 0;
        foreach ($consolidatedRollMetrics as $crm) {
            $metrics['rolls_qty']    += (float)$crm['qty'];
            $metrics['rolls_weight'] += (float)$crm['net_weight'];
            $metrics['rolls_value']  += (float)$crm['total_value'];
            if ((float)$crm['qty'] > 0) {
                $metrics['rolls_count']++;
            }
        }

        foreach ($allMetrics as $m) {
            $t = $m['section_type'];
            if ($t === 'garment_other') {
                $metrics['other_qty']   = (float)$m['total_qty'];
                $metrics['other_value'] = (float)$m['total_val'];
                $metrics['other_count'] = (int)$m['item_count'];
            } elseif ($t === 'finished_goods') {
                $metrics['finished_qty']     = (float)$m['total_qty'];
                $metrics['finished_value']   = (float)$m['total_val'];
                $metrics['finished_mrp_val'] = (float)$m['total_mrp_val'];
                $metrics['finished_count']   = (int)$m['item_count'];
            }
        }
        $damageMetrics = DB::fetchAll(
            "SELECT item_type, SUM(qty) AS damaged_qty, SUM(estimated_loss) AS estimated_loss
             FROM purchase_damage_quarantine
             WHERE (? = 0 OR concern_id = ?)
             GROUP BY item_type",
            [$selectedCid ?: 0, $selectedCid ?: 0]
        );
        foreach ($damageMetrics as $damageMetric) {
            $damagedQty = (float)$damageMetric['damaged_qty'];
            $estimatedLoss = (float)$damageMetric['estimated_loss'];
            if ($damageMetric['item_type'] === 'garment_other') {
                $metrics['other_qty'] = max(0.0, $metrics['other_qty'] - $damagedQty);
                $metrics['other_value'] = max(0.0, $metrics['other_value'] - $estimatedLoss);
            } elseif ($damageMetric['item_type'] === 'finished_goods') {
                $metrics['finished_qty'] = max(0.0, $metrics['finished_qty'] - $damagedQty);
                $metrics['finished_value'] = max(0.0, $metrics['finished_value'] - $estimatedLoss);
            }
        }
        $metrics['grand_value'] = $metrics['rolls_value'] + $metrics['other_value'];
        $damagedFinishedMrp = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(q.qty * COALESCE(v.mrp, 0)), 0)
             FROM purchase_damage_quarantine q
             LEFT JOIN variants v ON v.id = q.variant_id
             WHERE q.item_type = 'finished_goods'
               AND (? = 0 OR q.concern_id = ?)",
            [$selectedCid ?: 0, $selectedCid ?: 0]
        );
        $metrics['finished_mrp_val'] = max(0.0, $metrics['finished_mrp_val'] - $damagedFinishedMrp);
        $sourceRollValue = $metrics['rolls_value'];
        $metrics['rolls_qty'] = array_sum(array_map(
            static fn(array $roll): float => (float)$roll['qty'],
            $consolidatedRollMetrics
        ));
        $metrics['rolls_weight'] = array_sum(array_map(
            static fn(array $roll): float => (float)$roll['net_weight'],
            $consolidatedRollMetrics
        ));
        $metrics['rolls_value'] = array_sum(array_map(
            static fn(array $roll): float => (float)$roll['total_value'],
            $consolidatedRollMetrics
        ));
        $metrics['rolls_count'] = count($consolidatedRollMetrics);
        $metrics['grand_value'] += $metrics['rolls_value'] - $sourceRollValue;

        // Supplier filter list
        $supSql = "SELECT id, name, company_name FROM suppliers";
        $supSql .= " ORDER BY name ASC";
        $suppliers = DB::fetchAll($supSql);

        $allConcerns = $isSuperAdmin ? DB::fetchAll("SELECT id, name, code FROM concerns ORDER BY name ASC") : [];
        $canEditRollStock = Auth::can('purchase_stocks', 'edit');
        $canEditPurchaseStock = $canEditRollStock;
        $canAddPurchaseStock = Auth::can('purchase_stocks', 'add');
        $canDeletePurchaseStock = Auth::can('purchase_stocks', 'delete');
        $damageData = PurchaseController::fetchPurchaseDamageData($selectedCid);
        $purchaseLedger = $this->fetchPurchaseStockLedger($selectedCid, $search, $supplierFilter);
        $hsnList = DB::fetchAll(
            "SELECT code_type, hsn_code, description, category, gst_rate, rate_note
             FROM hsn_masters
             WHERE is_active = 1 AND code_type = 'HSN' AND (? = 0 OR concern_id = ? OR concern_id IS NULL)
             ORDER BY hsn_code ASC",
            [$selectedCid ?: 0, $selectedCid ?: 0]
        );

        $this->render('concern/purchase_stocks', [
            'pageTitle'              => 'Purchase Stocks & Inventory',
            'currentModule'          => 'purchase_stocks',
            'activeTab'              => $activeTab,
            'rolls'                  => $rolls,
            'consolidatedRolls'      => $consolidatedRolls,
            'rollViewMode'           => $rollViewMode,
            'garmentOther'           => $garmentOther,
            'finishedGoods'          => $finishedGoods,
            'metrics'                => $metrics,
            'suppliers'              => $suppliers,
            'hsnList'                => $hsnList,
            'allConcerns'            => $allConcerns,
            'selectedCid'            => $selectedCid,
            'isSuperAdmin'           => $isSuperAdmin,
            'canEditRollStock'       => $canEditRollStock,
            'canEditPurchaseStock'   => $canEditPurchaseStock,
            'canAddPurchaseStock'    => $canAddPurchaseStock,
            'canDeletePurchaseStock' => $canDeletePurchaseStock,
            'damages'                => $damageData['damages'],
            'damageReasons'          => $damageData['damageReasons'],
            'purchaseLedger'         => $purchaseLedger,
            'canAddDamage'           => $canAddPurchaseStock,
            'canEditDamage'          => $canEditPurchaseStock,
            'canDeleteDamage'        => $canDeletePurchaseStock,
            'search'                 => $search,
            'supplierFilter'         => $supplierFilter,
            'statusFilter'           => $statusFilter,
        ]);
    }

    public function viewItem(): void {
        ModuleGuard::enforce('purchase_stocks', 'view');

        $sectionType = trim((string)($_GET['section_type'] ?? 'rolls'));
        $concernId = Auth::isSuperAdmin()
            ? (int)($_GET['concern_id'] ?? 0)
            : (int)Auth::concernId();

        if ($sectionType === 'rolls') {
            $color = strtoupper(trim((string)($_GET['color'] ?? '')));
            $design = strtoupper(trim((string)($_GET['design'] ?? '')));
            $sourcePurchaseDate = trim((string)($_GET['purchase_date'] ?? ''));
            if (!$concernId || $color === '' || $design === '') {
                $this->renderJson(['success' => false, 'message' => 'Invalid roll specification.'], 400);
                return;
            }

            RollRegistryService::ensureSpecsPopulated($concernId);
            $rows = RollRegistryService::getConsolidatedStock($concernId);
            $matched = null;
            foreach ($rows as $row) {
                if (
                    strtoupper(trim((string)($row['source_color'] ?? $row['color'] ?? ''))) === $color &&
                    strtoupper(trim((string)($row['source_design_name'] ?? $row['design_name'] ?? ''))) === $design &&
                    ($sourcePurchaseDate === '' || (string)($row['source_purchase_date'] ?? '') === $sourcePurchaseDate)
                ) {
                    $matched = $row;
                    break;
                }
            }
            if (!$matched) {
                $this->renderJson(['success' => false, 'message' => 'Fabric roll stock not found.'], 404);
                return;
            }

            PurchaseStockItemOverrideService::initTable();
            $batches = DB::fetchAll(
                "SELECT pbi.id, pbi.section_type, pbi.purchase_bill_id, pbi.item_code, pbi.item_name, pbi.pattern,
                        pbi.hsn_code, pbi.qty, pbi.net_weight, pbi.unit, pbi.unit_price, pbi.total_price, pbi.purchase_date,
                        pb.bill_no, pb.supplier_invoice_no, pb.bill_date, pb.payment_status,
                        COALESCE(s.company_name, s.name, 'Direct Entry') AS supplier_name
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                 LEFT JOIN suppliers s ON pb.supplier_id = s.id
                 LEFT JOIN purchase_stock_item_overrides stock_override
                   ON stock_override.purchase_bill_item_id = pbi.id
                  AND stock_override.concern_id = pbi.concern_id
                  AND stock_override.section_type = 'rolls'
                 WHERE pbi.concern_id = ?
                   AND pbi.section_type = 'rolls'
                   AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
                   AND COALESCE(stock_override.is_deleted, 0) = 0
                   AND UPPER(TRIM(COALESCE(NULLIF(stock_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD'))) = ?
                   AND UPPER(TRIM(COALESCE(NULLIF(stock_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name))) = ?
                   AND (? = '' OR COALESCE(pbi.purchase_date, '" . RollRegistryService::NO_PURCHASE_DATE . "') = ?)
                 ORDER BY pbi.id DESC",
                [$concernId, $color, $design, $sourcePurchaseDate, $sourcePurchaseDate]
            );
            foreach ($batches as &$rawBatch) {
                $rawBatch['original_qty'] = $rawBatch['qty'] ?? 0;
                $rawBatch['original_net_weight'] = $rawBatch['net_weight'] ?? 0;
                $rawBatch['original_unit'] = $rawBatch['unit'] ?? 'Rolls';
                $rawBatch['original_unit_price'] = $rawBatch['unit_price'] ?? 0;
            }
            unset($rawBatch);
            $batches = PurchaseStockItemOverrideService::applyToItems($batches);
            $editHistory = PurchaseStockItemOverrideService::getEditHistory(
                array_column($batches, 'id'),
                $concernId
            );
            $aggregatedHistory = [];
            foreach ($batches as &$batch) {
                $bHist = $editHistory[(int)$batch['id']] ?? [];
                $batch['edit_history'] = $bHist;
                foreach ($bHist as $hEntry) {
                    $aggregatedHistory[] = $hEntry;
                }
            }
            unset($batch);
            usort($aggregatedHistory, static fn(array $a, array $b): int => ((int)($b['id'] ?? 0)) <=> ((int)($a['id'] ?? 0)));
            $matched['edit_history'] = $aggregatedHistory;

            $this->renderJson([
                'success' => true,
                'section_type' => 'rolls',
                'item' => $matched,
                'batches' => $batches,
            ]);
            return;
        }

        $itemId = (int)($_GET['item_id'] ?? 0);
        if (!$itemId || !in_array($sectionType, ['garment_other', 'finished_goods'], true)) {
            $this->renderJson(['success' => false, 'message' => 'Invalid stock item requested.'], 400);
            return;
        }

        $sql = "SELECT pbi.*, pb.bill_no, pb.bill_date, pb.supplier_invoice_no, pb.payment_status,
                       COALESCE(s.company_name, s.name, 'Direct Entry') AS supplier_name,
                       c.name AS concern_name
                FROM purchase_bill_items pbi
                JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                LEFT JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN concerns c ON pbi.concern_id = c.id
                WHERE pbi.id = ? AND pbi.section_type = ?";
        $params = [$itemId, $sectionType];
        if ($concernId) {
            $sql .= " AND pbi.concern_id = ?";
            $params[] = $concernId;
        }

        $row = DB::fetch($sql, $params);
        if (!$row) {
            $this->renderJson(['success' => false, 'message' => 'Purchase stock item not found.'], 404);
            return;
        }

        $row['original_qty'] = $row['qty'] ?? 0;
        $row['original_unit'] = $row['unit'] ?? 'Pieces';
        $row['original_unit_price'] = $row['unit_price'] ?? 0;
        $row['original_total_price'] = $row['total_price'] ?? 0;

        PurchaseStockItemOverrideService::initTable();
        $rows = PurchaseStockItemOverrideService::applyToItems([$row]);
        $item = $rows[0];
        $editHistory = PurchaseStockItemOverrideService::getEditHistory([(int)$item['id']], (int)$item['concern_id']);
        $item['edit_history'] = $editHistory[(int)$item['id']] ?? [];

        $this->renderJson([
            'success' => true,
            'section_type' => $sectionType,
            'item' => $item,
            'batches' => [$item],
        ]);
    }

    public function rollEditCandidates(): void {
        ModuleGuard::enforce('purchase_stocks', 'view');

        $concernId = Auth::isSuperAdmin()
            ? (int)($_GET['concern_id'] ?? 0)
            : (int)Auth::concernId();
        $color = strtoupper(trim((string)($_GET['color'] ?? '')));
        $design = strtoupper(trim((string)($_GET['design'] ?? '')));
        $purchaseDate = trim((string)($_GET['purchase_date'] ?? ''));
        $specQty = $_GET['spec_qty'] ?? null;
        $specWeight = $_GET['spec_weight'] ?? null;
        if (
            !$concernId || $color === '' || $design === '' ||
            ($purchaseDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) ||
            !is_scalar($specQty) || !is_numeric($specQty) ||
            !is_scalar($specWeight) || !is_numeric($specWeight)
        ) {
            $this->renderJson(['success' => false, 'message' => 'Select a valid fabric stock specification.'], 400);
            return;
        }

        PurchaseStockItemOverrideService::initTable();
        $batches = DB::fetchAll(
            "SELECT pbi.*, pb.bill_no, pb.supplier_invoice_no, pb.bill_date,
                    COALESCE(s.company_name, s.name, 'Direct Entry') AS supplier_name,
                    COALESCE(NULLIF(TRIM(stock_override.hsn_code), ''),
                             NULLIF(TRIM(pbi.hsn_code), ''),
                             NULLIF(TRIM(item_catalog.hsn_code), ''),
                             '') AS edit_hsn_code,
                    COALESCE(stock_override.gst_rate, CASE
                        WHEN NULLIF(TRIM(stock_override.hsn_code), '') IS NOT NULL
                             AND TRIM(stock_override.hsn_code) <> TRIM(COALESCE(pbi.hsn_code, ''))
                            THEN COALESCE(
                                (SELECT hm.gst_rate
                                 FROM hsn_masters hm
                                 WHERE hm.code_type = 'HSN'
                                   AND hm.is_active = 1
                                   AND hm.hsn_code = stock_override.hsn_code
                                   AND (hm.concern_id = pbi.concern_id OR hm.concern_id IS NULL OR hm.concern_id = 0)
                                 ORDER BY (hm.concern_id = pbi.concern_id) DESC, hm.id DESC
                                 LIMIT 1),
                                pbi.gst_rate
                            )
                        WHEN NULLIF(TRIM(pbi.hsn_code), '') IS NOT NULL
                            THEN pbi.gst_rate
                        WHEN NULLIF(TRIM(item_catalog.hsn_code), '') IS NOT NULL
                            THEN COALESCE(
                                item_catalog.gst_rate,
                                (SELECT hm.gst_rate
                                 FROM hsn_masters hm
                                 WHERE hm.code_type = 'HSN'
                                   AND hm.is_active = 1
                                   AND hm.hsn_code = item_catalog.hsn_code
                                   AND (hm.concern_id = pbi.concern_id OR hm.concern_id IS NULL OR hm.concern_id = 0)
                                 ORDER BY (hm.concern_id = pbi.concern_id) DESC, hm.id DESC
                                 LIMIT 1),
                                pbi.gst_rate
                            )
                        ELSE pbi.gst_rate
                    END) AS edit_gst_rate
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN suppliers s ON pb.supplier_id = s.id
             LEFT JOIN variants item_variant ON item_variant.id = pbi.variant_id
             LEFT JOIN catalogs item_catalog ON item_catalog.id = COALESCE(pbi.catalog_id, item_variant.catalog_id)
             LEFT JOIN purchase_stock_item_overrides stock_override
               ON stock_override.purchase_bill_item_id = pbi.id
              AND stock_override.concern_id = pbi.concern_id
              AND stock_override.section_type = 'rolls'
             WHERE pbi.concern_id = ?
               AND pbi.section_type = 'rolls'
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
               AND UPPER(TRIM(COALESCE(NULLIF(stock_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD'))) = ?
               AND UPPER(TRIM(COALESCE(NULLIF(stock_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name))) = ?
               AND ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), stock_override.qty, pbi.qty, 0), 2) = ?
               AND ROUND(COALESCE(stock_override.net_weight, pbi.net_weight, pbi.gross_weight, 0), 2) = ?
               AND COALESCE(pbi.purchase_date, '" . RollRegistryService::NO_PURCHASE_DATE . "') = ?
             ORDER BY pbi.id DESC",
            [
                $concernId,
                $color,
                $design,
                round((float)$specQty, 2),
                round((float)$specWeight, 2),
                $purchaseDate !== '' ? $purchaseDate : RollRegistryService::NO_PURCHASE_DATE,
            ]
        );
        $batches = PurchaseStockItemOverrideService::applyToItems($batches);

        $this->renderJson([
            'success' => true,
            'batches' => $batches,
        ]);
    }

    public function createStock(): void {
        ModuleGuard::enforce('purchase_stocks', 'add');
        $this->validateCsrf();

        $concernId = Auth::isSuperAdmin()
            ? (int)($_POST['concern_id'] ?? 0)
            : (int)Auth::concernId();

        $sectionType = trim((string)($_POST['section_type'] ?? 'rolls'));
        if (!in_array($sectionType, ['rolls', 'garment_other', 'finished_goods'], true)) {
            $sectionType = 'rolls';
        }

        $returnUrl = '/m/purchase_stocks?tab=' . rawurlencode($sectionType);
        if (Auth::isSuperAdmin() && $concernId) {
            $returnUrl .= '&concern_id=' . $concernId;
        }

        if (!$concernId) {
            $this->flash('error', 'Please select a concern before creating stock.');
            $this->redirect($returnUrl);
            return;
        }

        $supplierId = (int)($_POST['supplier_id'] ?? 0);
        if ($supplierId <= 0) {
            $supplierId = null;
        } else {
            $validSup = DB::fetchValue("SELECT id FROM suppliers WHERE id = ? AND status = 'active'", [$supplierId]);
            if (!$validSup) {
                $supplierId = null;
            }
        }

        $itemName = trim((string)($_POST['item_name'] ?? ''));
        $itemCode = trim((string)($_POST['item_code'] ?? ''));
        $pattern = strtoupper(trim((string)($_POST['pattern'] ?? '')));
        $color = strtoupper(trim((string)($_POST['color'] ?? '')));
        $specification = trim((string)($_POST['specification'] ?? ''));
        $hsnCode = trim((string)($_POST['hsn_code'] ?? ''));
        $gstRate = (float)($_POST['gst_rate'] ?? 0);
        if ($gstRate < 0) $gstRate = 0.0;
        $unit = trim((string)($_POST['unit'] ?? ($sectionType === 'rolls' ? 'Rolls' : 'Pieces')));

        $qty = (float)($_POST['qty'] ?? 0);
        $netWeight = (float)($_POST['net_weight'] ?? 0);
        $unitPrice = (float)($_POST['unit_price'] ?? 0);
        $mrp = (float)($_POST['mrp'] ?? 0);
        $totalPrice = isset($_POST['total_value']) && is_numeric($_POST['total_value'])
            ? (float)$_POST['total_value']
            : ($qty * $unitPrice);

        if ($sectionType === 'rolls') {
            if ($itemName === '' && $pattern !== '') {
                $itemName = $pattern . ' Fabric';
            }
            if ($pattern === '' && $itemName !== '') {
                $pattern = strtoupper($itemName);
            }
            if ($color === '' || $pattern === '') {
                $this->flash('error', 'Color / Shade and Design / Pattern are required for Fabric Rolls.');
                $this->redirect($returnUrl);
                return;
            }
            if ($itemCode === '') {
                $itemCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $itemName ?: 'ROLL'), 0, 12));
            }
        } else {
            if ($itemName === '') {
                $this->flash('error', 'Item name is required.');
                $this->redirect($returnUrl);
                return;
            }
        }

        if ($qty <= 0 || $unitPrice < 0 || $netWeight < 0 || $mrp < 0 || $totalPrice < 0) {
            $this->flash('error', 'Quantity must be greater than 0 and prices/weights cannot be negative.');
            $this->redirect($returnUrl);
            return;
        }

        if ($hsnCode !== '' && !preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsnCode)) {
            $this->flash('error', 'HSN code must be 4, 6, or 8 digits.');
            $this->redirect($returnUrl);
            return;
        }

        DB::beginTransaction();
        try {
            $taxAmount = $gstRate > 0 ? round($totalPrice * ($gstRate / 100), 2) : 0.00;
            $gstType = $gstRate > 0 ? 'GST' : 'Exempted';
            $netAmount = $totalPrice + $taxAmount;
            $billNo = \App\Services\DocumentNumberService::generate('PO_DIRECT', $concernId, 'STK');
            DB::query(
                "INSERT INTO purchase_bills (concern_id, supplier_id, bill_no, bill_date, total_amount, tax_amount, net_amount, payment_status, inward_status, notes, created_by)
                 VALUES (?, ?, ?, CURDATE(), ?, ?, ?, 'Paid', 'completed', 'Direct Purchase Stock Entry', ?)",
                [$concernId, $supplierId, $billNo, $totalPrice, $taxAmount, $netAmount, Auth::id()]
            );
            $billId = (int)DB::lastInsertId();

            DB::query(
                "INSERT INTO purchase_bill_items (concern_id, purchase_bill_id, section_type, item_name, item_code, hsn_code, color, pattern, specification, qty, net_weight, unit, unit_price, mrp, gst_type, gst_rate, tax_amount, total_price, inward_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'completed')",
                [
                    $concernId,
                    $billId,
                    $sectionType,
                    $itemName,
                    $itemCode ?: null,
                    $hsnCode ?: null,
                    $color ?: null,
                    $pattern ?: null,
                    $specification ?: null,
                    $qty,
                    $netWeight,
                    $unit ?: ($sectionType === 'rolls' ? 'Rolls' : 'Pieces'),
                    $unitPrice,
                    $mrp,
                    $gstType,
                    $gstRate,
                    $taxAmount,
                    $totalPrice,
                ]
            );
            $itemId = (int)DB::lastInsertId();

            DB::commit();

            if ($sectionType === 'rolls') {
                try {
                $srcColor = strtoupper(trim((string)($source['color'] ?: 'STANDARD')));
                $srcDesign = strtoupper(trim((string)($source['pattern'] ?: $source['item_name'])));
                DB::query(
                    "DELETE FROM fabric_roll_spec_overrides
                     WHERE concern_id = ? AND source_color = ? AND source_design_name = ?",
                    [$concernId, $srcColor, $srcDesign]
                );
            } catch (\Throwable $ignore) {
            }
            RollRegistryService::syncSpecs($concernId);
            }

            AuditLog::log('CREATE', 'purchase_bill_items', $itemId, null, [
                'concern_id' => $concernId,
                'bill_no' => $billNo,
                'section_type' => $sectionType,
                'item_name' => $itemName,
                'qty' => $qty,
                'total_price' => $totalPrice,
            ]);

            $this->flash('success', "Stock entry ({$billNo}) created and added to Purchase Stocks.");
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to create stock entry: ' . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function deleteStock(): void {
        ModuleGuard::enforce('purchase_stocks', 'delete');
        $this->validateCsrf();

        $sectionType = trim((string)($_POST['section_type'] ?? 'rolls'));
        $concernId = Auth::isSuperAdmin()
            ? (int)($_POST['concern_id'] ?? 0)
            : (int)Auth::concernId();

        $returnUrl = '/m/purchase_stocks?tab=' . rawurlencode(in_array($sectionType, ['rolls', 'garment_other', 'finished_goods'], true) ? $sectionType : 'rolls');
        if (Auth::isSuperAdmin() && $concernId) {
            $returnUrl .= '&concern_id=' . $concernId;
        }

        if (!$concernId) {
            $this->flash('error', 'Select a concern before deleting stock.');
            $this->redirect($returnUrl);
            return;
        }

        PurchaseDamageService::initTable();
        PurchaseStockItemOverrideService::initTable();

        if ($sectionType === 'rolls') {
            $sourceColor = strtoupper(trim((string)($_POST['source_color'] ?? '')));
            $sourceDesign = strtoupper(trim((string)($_POST['source_design_name'] ?? '')));
            $sourcePurchaseDate = trim((string)($_POST['source_purchase_date'] ?? RollRegistryService::NO_PURCHASE_DATE));
            $hasSpecDims = isset($_POST['source_spec_qty']) && $_POST['source_spec_qty'] !== '' && isset($_POST['source_spec_weight']) && $_POST['source_spec_weight'] !== '';
            $sourceSpecQty = $hasSpecDims ? round((float)$_POST['source_spec_qty'], 2) : null;
            $sourceSpecWeight = $hasSpecDims ? round((float)$_POST['source_spec_weight'], 2) : null;
            if (
                $sourceColor === '' || $sourceDesign === '' ||
                ($sourcePurchaseDate !== RollRegistryService::NO_PURCHASE_DATE && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sourcePurchaseDate))
            ) {
                $this->flash('error', 'Invalid fabric roll specification selected for deletion.');
                $this->redirect($returnUrl);
                return;
            }

            $specSql = "SELECT pbi.*, pb.bill_no
                        FROM purchase_bill_items pbi
                        JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                        LEFT JOIN purchase_stock_item_overrides stock_override
                          ON stock_override.purchase_bill_item_id = pbi.id
                         AND stock_override.concern_id = pbi.concern_id
                         AND stock_override.section_type = 'rolls'
                        WHERE pbi.concern_id = ?
                          AND pbi.section_type = 'rolls'
                          AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
                          AND COALESCE(stock_override.is_deleted, 0) = 0
                          AND UPPER(TRIM(COALESCE(NULLIF(stock_override.color, ''), NULLIF(pbi.color, ''), 'STANDARD'))) = ?
                          AND UPPER(TRIM(COALESCE(NULLIF(stock_override.pattern, ''), NULLIF(pbi.pattern, ''), pbi.item_name))) = ?
                          AND COALESCE(pbi.purchase_date, '" . RollRegistryService::NO_PURCHASE_DATE . "') = ?";
            $specParams = [$concernId, $sourceColor, $sourceDesign, $sourcePurchaseDate];
            if ($hasSpecDims) {
                $specSql .= " AND ROUND(COALESCE(NULLIF(pbi.rq_qty, 0), stock_override.qty, pbi.qty, 0), 2) = ?
                              AND ROUND(COALESCE(stock_override.net_weight, pbi.net_weight, pbi.gross_weight, 0), 2) = ?";
                $specParams[] = $sourceSpecQty;
                $specParams[] = $sourceSpecWeight;
            }
            $matchingItems = DB::fetchAll($specSql, $specParams);

            DB::beginTransaction();
            try {
                RollRegistryService::initTable();
                if ($hasSpecDims) {
                    DB::query(
                        "DELETE FROM fabric_roll_spec_overrides WHERE concern_id = ? AND source_color = ? AND source_design_name = ? AND source_purchase_date = ? AND source_spec_qty = ? AND source_spec_weight = ?",
                        [$concernId, $sourceColor, $sourceDesign, $sourcePurchaseDate, $sourceSpecQty, $sourceSpecWeight]
                    );
                } else {
                    DB::query(
                        "DELETE FROM fabric_roll_spec_overrides WHERE concern_id = ? AND source_color = ? AND source_design_name = ? AND source_purchase_date = ?",
                        [$concernId, $sourceColor, $sourceDesign, $sourcePurchaseDate]
                    );
                }

                foreach ($matchingItems as $mi) {
                    $iid = (int)$mi['id'];
                    $bid = (int)$mi['purchase_bill_id'];
                    $allocRow = DB::fetch(
                        "SELECT COALESCE(SUM(pr.allocated_qty), 0) AS qty, COALESCE(SUM(pr.roll_weight), 0) AS weight
                         FROM program_rolls pr
                         JOIN production_programs pp ON pr.program_id = pp.id
                         WHERE pp.status != 'cancelled' AND pr.purchase_bill_item_id = ?",
                        [$iid]
                    );
                    $dmgRow = DB::fetch(
                        "SELECT COALESCE(SUM(qty), 0) AS qty, COALESCE(SUM(damaged_weight), 0) AS weight
                         FROM purchase_damage_quarantine
                         WHERE item_type = 'rolls' AND purchase_bill_item_id = ?",
                        [$iid]
                    );
                    $retainedQty = (float)($allocRow['qty'] ?? 0) + (float)($dmgRow['qty'] ?? 0);
                    $retainedWeight = (float)($allocRow['weight'] ?? 0) + (float)($dmgRow['weight'] ?? 0);

                    if (str_starts_with((string)$mi['bill_no'], 'STK-') && $retainedQty <= 0.0001) {
                        DB::query(
                            "DELETE FROM purchase_stock_item_overrides WHERE concern_id = ? AND purchase_bill_item_id = ? AND section_type = 'rolls'",
                            [$concernId, $iid]
                        );
                        DB::query("DELETE FROM purchase_bill_items WHERE id = ?", [$iid]);
                        $rem = (int)DB::fetchValue("SELECT COUNT(*) FROM purchase_bill_items WHERE purchase_bill_id = ?", [$bid]);
                        if ($rem === 0) {
                            DB::query("DELETE FROM purchase_bills WHERE id = ?", [$bid]);
                        }
                    } else {
                        PurchaseStockItemOverrideService::markDeleted($mi, $retainedQty, $retainedWeight, Auth::id());
                    }
                }

                DB::commit();
                try {
                $srcColor = strtoupper(trim((string)($source['color'] ?: 'STANDARD')));
                $srcDesign = strtoupper(trim((string)($source['pattern'] ?: $source['item_name'])));
                DB::query(
                    "DELETE FROM fabric_roll_spec_overrides
                     WHERE concern_id = ? AND source_color = ? AND source_design_name = ?",
                    [$concernId, $srcColor, $srcDesign]
                );
            } catch (\Throwable $ignore) {
            }
            RollRegistryService::syncSpecs($concernId);

                AuditLog::log('DELETE', 'fabric_roll_specs', 0, [
                    'concern_id' => $concernId,
                    'color' => $sourceColor,
                    'design_name' => $sourceDesign,
                    'purchase_date' => $sourcePurchaseDate === RollRegistryService::NO_PURCHASE_DATE ? null : $sourcePurchaseDate,
                ], null);

                $this->flash('success', "Fabric roll stock ({$sourceDesign} - {$sourceColor}) removed from Purchase Stocks.");
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->flash('error', 'Failed to delete roll stock: ' . $e->getMessage());
            }

            $this->redirect($returnUrl);
            return;
        }

        $itemId = (int)($_POST['item_id'] ?? 0);
        if (!$itemId || !in_array($sectionType, ['garment_other', 'finished_goods'], true)) {
            $this->flash('error', 'Invalid stock item selected for deletion.');
            $this->redirect($returnUrl);
            return;
        }

        $row = DB::fetch(
            "SELECT pbi.*, pb.bill_no
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             WHERE pbi.id = ? AND pbi.concern_id = ? AND pbi.section_type = ?",
            [$itemId, $concernId, $sectionType]
        );
        if (!$row) {
            $this->flash('error', 'Purchase stock item not found in the selected concern.');
            $this->redirect($returnUrl);
            return;
        }

        $damagedRow = DB::fetch(
            "SELECT COALESCE(SUM(qty), 0) AS qty, COALESCE(SUM(damaged_weight), 0) AS weight
             FROM purchase_damage_quarantine
             WHERE concern_id = ? AND purchase_bill_item_id = ? AND item_type = ?",
            [$concernId, $itemId, $sectionType]
        );
        $retainedQty = (float)($damagedRow['qty'] ?? 0);
        $retainedWeight = (float)($damagedRow['weight'] ?? 0);

        DB::beginTransaction();
        try {
            if (str_starts_with((string)$row['bill_no'], 'STK-') && $retainedQty <= 0.0001) {
                DB::query(
                    "DELETE FROM purchase_stock_item_overrides WHERE concern_id = ? AND purchase_bill_item_id = ? AND section_type = ?",
                    [$concernId, $itemId, $sectionType]
                );
                DB::query("DELETE FROM purchase_bill_items WHERE id = ?", [$itemId]);
                $rem = (int)DB::fetchValue("SELECT COUNT(*) FROM purchase_bill_items WHERE purchase_bill_id = ?", [(int)$row['purchase_bill_id']]);
                if ($rem === 0) {
                    DB::query("DELETE FROM purchase_bills WHERE id = ?", [(int)$row['purchase_bill_id']]);
                }
            } else {
                PurchaseStockItemOverrideService::markDeleted($row, $retainedQty, $retainedWeight, Auth::id());
            }

            DB::commit();

            AuditLog::log('DELETE', 'purchase_bill_items', $itemId, [
                'concern_id' => $concernId,
                'section_type' => $sectionType,
                'item_name' => $row['item_name'],
            ], null);

            $this->flash('success', "Stock item '{$row['item_name']}' removed from Purchase Stocks.");
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete stock item: ' . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function updateConsolidatedRoll(): void {
        ModuleGuard::enforce('purchase_stocks', 'edit');
        $this->validateCsrf();

        if ((int)($_POST['item_id'] ?? 0) > 0) {
            $this->updateRollStockItem();
            return;
        }

        if (Auth::isSuperAdmin()) {
            $concernId = (int)($_POST['concern_id'] ?? 0);
        } else {
            $concernId = Auth::concernId();
        }
        if (!$concernId) {
            $this->flash('error', 'Select a concern before editing consolidated fabric stock.');
            $this->redirect('/m/purchase_stocks?tab=rolls&view=consolidated');
            return;
        }

        $returnUrl = '/m/purchase_stocks?tab=rolls&view=consolidated';
        if (Auth::isSuperAdmin()) {
            $returnUrl .= '&concern_id=' . $concernId;
        }

        $sourceColor = strtoupper(trim((string)($_POST['source_color'] ?? '')));
        $sourceDesignName = strtoupper(trim((string)($_POST['source_design_name'] ?? '')));
        $sourcePurchaseDate = trim((string)($_POST['source_purchase_date'] ?? RollRegistryService::NO_PURCHASE_DATE));
        $hasSourceDims = isset($_POST['source_spec_qty']) && $_POST['source_spec_qty'] !== '' && isset($_POST['source_spec_weight']) && $_POST['source_spec_weight'] !== '';
        $sourceSpecQty = $hasSourceDims ? round((float)$_POST['source_spec_qty'], 2) : null;
        $sourceSpecWeight = $hasSourceDims ? round((float)$_POST['source_spec_weight'], 2) : null;
        $color = strtoupper(trim((string)($_POST['color'] ?? '')));
        $designName = strtoupper(trim((string)($_POST['design_name'] ?? '')));
        $hsnCode = trim((string)($_POST['hsn_code'] ?? ''));
        $unit = trim((string)($_POST['unit'] ?? 'Rolls'));
        $rawReason = $_POST['edit_reason'] ?? null;
        if (!is_string($rawReason) || trim($rawReason) === '' || strlen(trim($rawReason)) > 1000) {
            $this->flash('error', 'Enter an edit reason (up to 1,000 characters).');
            $this->redirect($returnUrl);
            return;
        }
        $editReason = trim($rawReason);

        if (
            $sourceColor === '' || strlen($sourceColor) > 100 ||
            $sourceDesignName === '' || strlen($sourceDesignName) > 150 ||
            ($sourcePurchaseDate !== RollRegistryService::NO_PURCHASE_DATE && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sourcePurchaseDate)) ||
            $color === '' || strlen($color) > 100 ||
            $designName === '' || strlen($designName) > 150 ||
            ($hsnCode !== '' && !preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsnCode)) ||
            $unit === '' || strlen($unit) > 50
        ) {
            $this->flash('error', 'Enter valid fabric name, design, color, HSN, and unit values.');
            $this->redirect($returnUrl);
            return;
        }

        $numericFields = [
            'qty' => 'Quantity',
            'net_weight' => 'Weight',
            'last_unit_price' => 'Unit rate',
            'total_value' => 'Total valuation',
        ];
        $numbers = [];
        foreach ($numericFields as $field => $label) {
            $rawValue = $_POST[$field] ?? null;
            if (!is_scalar($rawValue) || !is_numeric($rawValue)) {
                $this->flash('error', "{$label} must be a valid number.");
                $this->redirect($returnUrl);
                return;
            }
            $number = (float)$rawValue;
            if (!is_finite($number) || $number < 0 || $number > 9999999999.99) {
                $this->flash('error', "{$label} must be between 0 and 9,999,999,999.99.");
                $this->redirect($returnUrl);
                return;
            }
            $numbers[$field] = $number;
        }

        RollRegistryService::syncSpecs($concernId);
        $result = RollRegistryService::saveConsolidatedOverride(
            $concernId,
            $sourceColor,
            $sourceDesignName,
            [
                'color' => $color,
                'design_name' => $designName,
                'hsn_code' => $hsnCode,
                'qty' => $numbers['qty'],
                'net_weight' => $numbers['net_weight'],
                'unit' => $unit,
                'last_unit_price' => $numbers['last_unit_price'],
                'total_value' => $numbers['total_value'],
                'edit_reason' => $editReason,
            ],
            $sourceSpecQty,
            $sourceSpecWeight,
            $sourcePurchaseDate
        );

        if (!$result) {
            $this->flash('error', 'This stock row could not be updated. It may have changed, or another row already uses that design and color.');
            $this->redirect($returnUrl);
            return;
        }

        AuditLog::log(
            'UPDATE',
            'fabric_roll_spec_overrides',
            $result['id'],
            $result['before'],
            $result['after']
        );
        $this->flash('success', 'Consolidated fabric stock updated. Purchase bill history was not changed.');
        $this->redirect($returnUrl);
    }

    private function updateRollStockItem(): void {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $concernId = Auth::isSuperAdmin()
            ? (int)($_POST['concern_id'] ?? 0)
            : (int)Auth::concernId();
        $returnUrl = '/m/purchase_stocks?tab=rolls&view=consolidated';
        if (Auth::isSuperAdmin() && $concernId) {
            $returnUrl .= '&concern_id=' . $concernId;
        }
        if (!$itemId || !$concernId) {
            $this->flash('error', 'Select a valid purchase stock bill line before editing.');
            $this->redirect($returnUrl);
            return;
        }

        $source = DB::fetch(
            "SELECT pbi.*, pb.inward_status AS bill_inward_status
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
             WHERE pbi.id = ? AND pbi.concern_id = ? AND pbi.section_type = 'rolls'
               AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'",
            [$itemId, $concernId]
        );
        if (!$source) {
            $this->flash('error', 'This fabric stock line was not found or is not inwarded.');
            $this->redirect($returnUrl);
            return;
        }
        $source = PurchaseStockItemOverrideService::applyToItems([$source])[0];

        $textFields = [
            'item_name' => ['Fabric name', 255],
            'pattern' => ['Design / pattern', 255],
            'color' => ['Color', 100],
            'hsn_code' => ['HSN code', 50],
            'unit' => ['Unit', 50],
        ];
        $values = [
            'item_code' => (string)($source['item_code'] ?? ''),
            'specification' => (string)($source['specification'] ?? ''),
            'mrp' => (float)($source['mrp'] ?? 0),
        ];
        $rawReason = $_POST['edit_reason'] ?? null;
        if (!is_string($rawReason) || trim($rawReason) === '' || strlen(trim($rawReason)) > 1000) {
            $this->flash('error', 'Enter an edit reason (up to 1,000 characters).');
            $this->redirect($returnUrl);
            return;
        }
        $editReason = trim($rawReason);
        foreach ($textFields as $field => [$label, $maxLength]) {
            $rawValue = $_POST[$field] ?? '';
            if (!is_scalar($rawValue)) {
                $this->flash('error', "{$label} is invalid.");
                $this->redirect($returnUrl);
                return;
            }
            $value = trim((string)$rawValue);
            if (in_array($field, ['item_name', 'pattern', 'color', 'unit'], true) && $value === '') {
                $this->flash('error', "{$label} is required.");
                $this->redirect($returnUrl);
                return;
            }
            if (strlen($value) > $maxLength) {
                $this->flash('error', "{$label} is too long.");
                $this->redirect($returnUrl);
                return;
            }
            $values[$field] = in_array($field, ['pattern', 'color'], true)
                ? strtoupper(trim($value))
                : trim($value);
        }
        if ($values['hsn_code'] !== '' && !preg_match('/^\d{4}(?:\d{2}){0,2}$/', $values['hsn_code'])) {
            $this->flash('error', 'Enter a valid HSN code.');
            $this->redirect($returnUrl);
            return;
        }

        $rawGstRate = $_POST['gst_rate'] ?? null;
        if (is_scalar($rawGstRate) && is_numeric($rawGstRate)) {
            $gstRate = (float)$rawGstRate;
        } elseif ($values['hsn_code'] === '') {
            $gstRate = (float)($source['gst_rate'] ?? 0);
        } else {
            $this->flash('error', 'Select a valid HSN code with a GST rate.');
            $this->redirect($returnUrl);
            return;
        }
        if (!is_finite($gstRate) || $gstRate < 0 || $gstRate > 100) {
            $this->flash('error', 'GST rate must be between 0 and 100 percent.');
            $this->redirect($returnUrl);
            return;
        }
        $values['gst_rate'] = $gstRate;

        foreach ([
            'qty' => 'Quantity',
            'net_weight' => 'Fabric weight',
            'unit_price' => 'Unit rate',
            'total_value' => 'Total valuation',
        ] as $field => $label) {
            $rawValue = $_POST[$field] ?? null;
            if (!is_scalar($rawValue) || !is_numeric($rawValue)) {
                $this->flash('error', "{$label} must be a valid number.");
                $this->redirect($returnUrl);
                return;
            }
            $number = (float)$rawValue;
            if (!is_finite($number) || $number < 0 || $number > 9999999999.99) {
                $this->flash('error', "{$label} must be between 0 and 9,999,999,999.99.");
                $this->redirect($returnUrl);
                return;
            }
            $values[$field] = $number;
        }

        PurchaseDamageService::initTable();
        $allocated = DB::fetch(
            "SELECT COALESCE(SUM(pr.allocated_qty), 0) AS allocated_qty,
                    COALESCE(SUM(pr.roll_weight), 0) AS allocated_weight
             FROM program_rolls pr
             JOIN production_programs pp ON pp.id = pr.program_id
             WHERE pr.purchase_bill_item_id = ? AND pp.status != 'cancelled'",
            [$itemId]
        );
        $damaged = DB::fetch(
            "SELECT COALESCE(SUM(qty), 0) AS damaged_qty,
                    COALESCE(SUM(damaged_weight), 0) AS damaged_weight
             FROM purchase_damage_quarantine
             WHERE purchase_bill_item_id = ? AND item_type = 'rolls'",
            [$itemId]
        );
        if (
            $values['qty'] + 0.001 < (float)$allocated['allocated_qty'] + (float)$damaged['damaged_qty'] ||
            $values['net_weight'] + 0.001 < (float)$allocated['allocated_weight'] + (float)$damaged['damaged_weight']
        ) {
            $this->flash('error', 'Quantity and weight cannot be lower than the amount already allocated to programs or damage.');
            $this->redirect($returnUrl);
            return;
        }

        PurchaseStockItemOverrideService::initTable();
        DB::beginTransaction();
        try {
            $result = PurchaseStockItemOverrideService::saveItemOverride(
                $concernId,
                $itemId,
                'rolls',
                $values,
                Auth::id(),
                $editReason
            );
            if (!$result) {
                throw new \RuntimeException('This fabric stock line could not be updated. Please refresh and try again.');
            }
            PurchaseStockItemOverrideService::recordEditHistory(
                $concernId,
                $itemId,
                'rolls',
                $editReason,
                $source,
                $result['after'],
                Auth::id()
            );
            if ((int)($source['variant_id'] ?? 0) > 0) {
                StockService::recordAudit(
                    $concernId,
                    (int)$source['variant_id'],
                    'Main Store',
                    'Purchase Stock Adjustment',
                    $itemId,
                    "Reason: {$editReason}",
                    Auth::id()
                );
            }
            try {
                $srcColor = strtoupper(trim((string)($source['color'] ?: 'STANDARD')));
                $srcDesign = strtoupper(trim((string)($source['pattern'] ?: $source['item_name'])));
                DB::query(
                    "DELETE FROM fabric_roll_spec_overrides
                     WHERE concern_id = ? AND source_color = ? AND source_design_name = ?",
                    [$concernId, $srcColor, $srcDesign]
                );
            } catch (\Throwable $ignore) {
            }
            RollRegistryService::syncSpecs($concernId);
            DB::commit();
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', $e->getMessage());
            $this->redirect($returnUrl);
            return;
        }
        if (!$result) {
            $this->flash('error', 'This fabric stock line could not be updated. Please refresh and try again.');
            $this->redirect($returnUrl);
            return;
        }

        AuditLog::log('UPDATE', 'purchase_stock_item_overrides', $result['id'], $result['before'], $result['after']);
        $this->flash('success', 'This purchase stock line was updated. The bill record is unchanged, and the Program stock picker now uses the updated values.');
        $this->redirect($returnUrl);
    }

    public function updateStockItem(): void {
        ModuleGuard::enforce('purchase_stocks', 'edit');
        $this->validateCsrf();

        $itemId = (int)($_POST['item_id'] ?? 0);
        $sectionType = trim((string)($_POST['section_type'] ?? ''));
        $concernId = Auth::isSuperAdmin()
            ? (int)($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        $returnUrl = '/m/purchase_stocks?tab=' . rawurlencode($sectionType);
        if (Auth::isSuperAdmin() && $concernId) {
            $returnUrl .= '&concern_id=' . $concernId;
        }

        if (!$itemId || !$concernId || !in_array($sectionType, ['garment_other', 'finished_goods'], true)) {
            $this->flash('error', 'Select a valid purchase stock item before editing.');
            $this->redirect('/m/purchase_stocks?tab=garment_other');
            return;
        }

        $sourceItem = DB::fetch(
            "SELECT id, concern_id, section_type, qty, variant_id
             FROM purchase_bill_items
             WHERE id = ? AND concern_id = ? AND section_type = ?",
            [$itemId, $concernId, $sectionType]
        );
        if (!$sourceItem) {
            $this->flash('error', 'This purchase stock item was not found or is outside the selected concern.');
            $this->redirect($returnUrl);
            return;
        }

        $rawReason = $_POST['edit_reason'] ?? null;
        if (!is_string($rawReason) || trim($rawReason) === '' || strlen(trim($rawReason)) > 1000) {
            $this->flash('error', 'Enter an edit reason (up to 1,000 characters).');
            $this->redirect($returnUrl);
            return;
        }
        $editReason = trim($rawReason);

        $textFields = [
            'item_name' => ['Item name', 255],
            'item_code' => ['Item code', 100],
            'specification' => ['Specification', 255],
            'color' => ['Color', 100],
            'unit' => ['Unit', 50],
        ];
        $values = [];
        foreach ($textFields as $field => [$label, $maxLength]) {
            $rawValue = $_POST[$field] ?? '';
            if (!is_scalar($rawValue)) {
                $this->flash('error', "{$label} is invalid.");
                $this->redirect($returnUrl);
                return;
            }
            $value = trim((string)$rawValue);
            if (($field === 'item_name' || $field === 'unit') && $value === '') {
                $this->flash('error', "{$label} is required.");
                $this->redirect($returnUrl);
                return;
            }
            if (strlen($value) > $maxLength) {
                $this->flash('error', "{$label} is too long.");
                $this->redirect($returnUrl);
                return;
            }
            $values[$field] = $value;
        }

        foreach ([
            'qty' => 'Quantity',
            'unit_price' => 'Unit price',
            'mrp' => 'MRP',
            'total_value' => 'Stock value',
        ] as $field => $label) {
            $rawValue = $_POST[$field] ?? null;
            if (!is_scalar($rawValue) || !is_numeric($rawValue)) {
                $this->flash('error', "{$label} must be a valid number.");
                $this->redirect($returnUrl);
                return;
            }
            $number = (float)$rawValue;
            if (!is_finite($number) || $number < 0 || $number > 9999999999.99) {
                $this->flash('error', "{$label} must be between 0 and 9,999,999,999.99.");
                $this->redirect($returnUrl);
                return;
            }
            $values[$field] = $number;
        }

        if ($sectionType === 'garment_other') {
            PurchaseDamageService::initTable();
            $damagedQty = (float)DB::fetchValue(
                "SELECT COALESCE(SUM(qty), 0) FROM purchase_damage_quarantine
                 WHERE concern_id = ? AND purchase_bill_item_id = ? AND item_type = 'garment_other'",
                [$concernId, $itemId]
            );
            if ($values['qty'] < $damagedQty) {
                $this->flash('error', 'Quantity cannot be lower than the amount already in damage quarantine.');
                $this->redirect($returnUrl);
                return;
            }
        }

        PurchaseStockItemOverrideService::initTable();
        $sourceItem = PurchaseStockItemOverrideService::applyToItems([$sourceItem])[0];
        DB::beginTransaction();
        try {
            $result = PurchaseStockItemOverrideService::saveItemOverride(
                $concernId,
                $itemId,
                $sectionType,
                $values,
                Auth::id(),
                $editReason
            );
            if (!$result) {
                throw new \RuntimeException('This stock item could not be updated. Please refresh and try again.');
            }
            PurchaseStockItemOverrideService::recordEditHistory(
                $concernId,
                $itemId,
                $sectionType,
                $editReason,
                $sourceItem,
                $result['after'],
                Auth::id()
            );
            if ((int)($sourceItem['variant_id'] ?? 0) > 0) {
                StockService::recordAudit(
                    $concernId,
                    (int)$sourceItem['variant_id'],
                    'Main Store',
                    'Purchase Stock Adjustment',
                    $itemId,
                    "Reason: {$editReason}",
                    Auth::id()
                );
            }
            DB::commit();
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', $e->getMessage());
            $this->redirect($returnUrl);
            return;
        }
        if (!$result) {
            $this->flash('error', 'This stock item could not be updated. Please refresh and try again.');
            $this->redirect($returnUrl);
            return;
        }

        AuditLog::log(
            'UPDATE',
            'purchase_stock_item_overrides',
            $result['id'],
            $result['before'],
            $result['after']
        );
        $this->flash('success', 'Purchase stock item updated. Purchase bill history was not changed.');
        $this->redirect($returnUrl);
    }

    private function fetchPurchaseStockLedger(?int $selectedCid, string $search = '', int $supplierFilter = 0): array {
        $ledger = [];
        try {
            // 1. Purchase Inwards (+)
            $inWhere = [
                "pbi.section_type IN ('rolls', 'garment_other')",
                "COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'"
            ];
            $inParams = [];
            if ($selectedCid) {
                $inWhere[] = "pbi.concern_id = ?";
                $inParams[] = $selectedCid;
            }
            if ($supplierFilter > 0) {
                $inWhere[] = "pb.supplier_id = ?";
                $inParams[] = $supplierFilter;
            }
            $inRows = DB::fetchAll(
                "SELECT pbi.id AS sort_id,
                        COALESCE(pbi.purchase_date, pb.bill_date, DATE(pb.created_at)) AS txn_date,
                        pb.created_at AS sort_ts,
                        'INWARD' AS movement_type,
                        pb.bill_no AS ref_no,
                        COALESCE(pb.supplier_invoice_no, '') AS sub_ref,
                        pbi.section_type,
                        pbi.item_name,
                        COALESCE(pbi.item_code, '') AS item_code,
                        COALESCE(pbi.color, '') AS color,
                        COALESCE(pbi.pattern, '') AS pattern,
                        pbi.qty AS qty,
                        COALESCE(pbi.unit, 'pcs') AS unit,
                        COALESCE(NULLIF(pbi.net_weight, 0), pbi.gross_weight, 0) AS weight,
                        COALESCE(c.name, '-') AS concern_name,
                        COALESCE(s.name, 'Direct Entry') AS party_name,
                        'Purchase stock inwarded' AS remarks
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN suppliers s ON s.id = pb.supplier_id
                 LEFT JOIN concerns c ON c.id = pbi.concern_id
                 WHERE " . implode(' AND ', $inWhere) . "
                 ORDER BY txn_date DESC, pbi.id DESC
                 LIMIT 1000",
                $inParams
            );
            foreach ($inRows as $r) {
                $ledger[] = $r;
            }

            // 2. Production Program Roll Issues (-)
            if ($supplierFilter <= 0) {
                $prWhere = ["pp.status != 'cancelled'"];
                $prParams = [];
                if ($selectedCid) {
                    $prWhere[] = "pr.concern_id = ?";
                    $prParams[] = $selectedCid;
                }
                $prRows = DB::fetchAll(
                    "SELECT pr.id AS sort_id,
                            DATE(pr.created_at) AS txn_date,
                            pr.created_at AS sort_ts,
                            'PROGRAM_ISSUE' AS movement_type,
                            pp.program_no AS ref_no,
                            COALESCE(pr.roll_piece_tag, '') AS sub_ref,
                            'rolls' AS section_type,
                            COALESCE(NULLIF(pbi.item_name, ''), pr.fabric_name, 'Fabric Roll') AS item_name,
                            COALESCE(NULLIF(pbi.item_code, ''), pr.roll_piece_tag, '') AS item_code,
                            COALESCE(NULLIF(pbi.color, ''), pr.color, '') AS color,
                            COALESCE(pbi.pattern, '') AS pattern,
                            pr.allocated_qty AS qty,
                            COALESCE(pr.unit, 'rolls') AS unit,
                            COALESCE(pr.roll_weight, 0) AS weight,
                            COALESCE(c.name, '-') AS concern_name,
                            COALESCE(pp.program_name, pp.program_no) AS party_name,
                            'Allocated to production program' AS remarks
                     FROM program_rolls pr
                     JOIN production_programs pp ON pp.id = pr.program_id
                     LEFT JOIN purchase_bill_items pbi ON pbi.id = pr.purchase_bill_item_id
                     LEFT JOIN concerns c ON c.id = pr.concern_id
                     WHERE " . implode(' AND ', $prWhere) . "
                     ORDER BY pr.created_at DESC, pr.id DESC
                     LIMIT 1000",
                    $prParams
                );
                foreach ($prRows as $r) {
                    $ledger[] = $r;
                }

                // 3. Purchase Damage Quarantine (-)
                $dmgWhere = ["pdq.item_type IN ('rolls', 'garment_other')"];
                $dmgParams = [];
                if ($selectedCid) {
                    $dmgWhere[] = "pdq.concern_id = ?";
                    $dmgParams[] = $selectedCid;
                }
                $dmgRows = DB::fetchAll(
                    "SELECT pdq.id AS sort_id,
                            DATE(pdq.created_at) AS txn_date,
                            pdq.created_at AS sort_ts,
                            'DAMAGE' AS movement_type,
                            pdq.damage_no AS ref_no,
                            COALESCE(pdq.tag_code, '') AS sub_ref,
                            pdq.item_type AS section_type,
                            pdq.item_name,
                            COALESCE(pdq.item_code, pdq.tag_code, '') AS item_code,
                            COALESCE(pdq.roll_source_color, '') AS color,
                            COALESCE(pdq.roll_source_design_name, '') AS pattern,
                            pdq.qty AS qty,
                            'pcs' AS unit,
                            COALESCE(pdq.damaged_weight, 0) AS weight,
                            COALESCE(c.name, '-') AS concern_name,
                            COALESCE(pdq.supplier_name, '-') AS party_name,
                            COALESCE(pdq.reason, 'Purchase damage') AS remarks
                     FROM purchase_damage_quarantine pdq
                     LEFT JOIN concerns c ON c.id = pdq.concern_id
                     WHERE " . implode(' AND ', $dmgWhere) . "
                     ORDER BY pdq.created_at DESC, pdq.id DESC
                     LIMIT 1000",
                    $dmgParams
                );
                foreach ($dmgRows as $r) {
                    $ledger[] = $r;
                }

                // 4. Restored & Deleted (Write-Off) Purchase Damage Quarantine records from audit_log
                $delSql = "SELECT al.id AS audit_id, al.action, al.row_id, al.concern_id AS audit_cid, al.old_json, al.created_at AS action_at,
                                  COALESCE(c.name, '-') AS concern_name
                           FROM audit_log al
                           LEFT JOIN concerns c ON c.id = al.concern_id
                           WHERE al.table_name = 'purchase_damage_quarantine' AND al.action IN ('DELETE', 'WRITE_OFF')
                           ORDER BY al.created_at DESC, al.id DESC
                           LIMIT 200";
                $delRows = DB::fetchAll($delSql);
                foreach ($delRows as $dr) {
                    $old = json_decode((string)($dr['old_json'] ?? ''), true);
                    if (!is_array($old)) {
                        continue;
                    }
                    $oldItemType = (string)($old['item_type'] ?? '');
                    if (!in_array($oldItemType, ['rolls', 'garment_other'], true)) {
                        continue;
                    }
                    $oldCid = (int)($old['concern_id'] ?? $dr['audit_cid'] ?? 0);
                    if ($selectedCid && $oldCid !== $selectedCid) {
                        continue;
                    }
                    $concernLabel = $dr['concern_name'] !== '-'
                        ? $dr['concern_name']
                        : ((string)DB::fetchValue("SELECT name FROM concerns WHERE id = ?", [$oldCid]) ?: '-');
                    $origTs = (string)($old['created_at'] ?? $dr['action_at']);
                    $origDate = substr($origTs, 0, 10);
                    $actTs = (string)($dr['action_at'] ?? $origTs);
                    $actDate = substr($actTs, 0, 10);

                    if ($dr['action'] === 'DELETE') {
                        // Original Damage (-) entry (since row was physically deleted on restore)
                        $ledger[] = [
                            'sort_id'       => (int)($old['id'] ?? $dr['row_id'] ?? 0),
                            'txn_date'      => $origDate,
                            'sort_ts'       => $origTs,
                            'movement_type' => 'DAMAGE',
                            'ref_no'        => (string)($old['damage_no'] ?? '-'),
                            'sub_ref'       => (string)($old['tag_code'] ?? ''),
                            'section_type'  => $oldItemType,
                            'item_name'     => (string)($old['item_name'] ?? '-'),
                            'item_code'     => (string)($old['item_code'] ?? $old['tag_code'] ?? ''),
                            'color'         => (string)($old['roll_source_color'] ?? ''),
                            'pattern'       => (string)($old['roll_source_design_name'] ?? ''),
                            'qty'           => (float)($old['qty'] ?? 0),
                            'unit'          => 'pcs',
                            'weight'        => (float)($old['damaged_weight'] ?? 0),
                            'concern_name'  => $concernLabel,
                            'party_name'    => (string)($old['supplier_name'] ?? '-'),
                            'remarks'       => (string)($old['reason'] ?? 'Purchase damage'),
                        ];

                        // Restore (+) entry
                        $ledger[] = [
                            'sort_id'       => (int)$dr['audit_id'],
                            'txn_date'      => $actDate,
                            'sort_ts'       => $actTs,
                            'movement_type' => 'DAMAGE_REVERSED',
                            'ref_no'        => (string)($old['damage_no'] ?? '-'),
                            'sub_ref'       => (string)($old['tag_code'] ?? ''),
                            'section_type'  => $oldItemType,
                            'item_name'     => (string)($old['item_name'] ?? '-'),
                            'item_code'     => (string)($old['item_code'] ?? $old['tag_code'] ?? ''),
                            'color'         => (string)($old['roll_source_color'] ?? ''),
                            'pattern'       => (string)($old['roll_source_design_name'] ?? ''),
                            'qty'           => (float)($old['qty'] ?? 0),
                            'unit'          => 'pcs',
                            'weight'        => (float)($old['damaged_weight'] ?? 0),
                            'concern_name'  => $concernLabel,
                            'party_name'    => (string)($old['supplier_name'] ?? '-'),
                            'remarks'       => 'Damage restored to good stock (' . (string)($old['reason'] ?? 'Restored') . ')',
                        ];
                    } else {
                        // Permanent Delete / Write-Off entry (original Damage (-) stays in purchase_damage_quarantine)
                        $ledger[] = [
                            'sort_id'       => (int)$dr['audit_id'],
                            'txn_date'      => $actDate,
                            'sort_ts'       => $actTs,
                            'movement_type' => 'DAMAGE_WRITEOFF',
                            'ref_no'        => (string)($old['damage_no'] ?? '-'),
                            'sub_ref'       => (string)($old['tag_code'] ?? ''),
                            'section_type'  => $oldItemType,
                            'item_name'     => (string)($old['item_name'] ?? '-'),
                            'item_code'     => (string)($old['item_code'] ?? $old['tag_code'] ?? ''),
                            'color'         => (string)($old['roll_source_color'] ?? ''),
                            'pattern'       => (string)($old['roll_source_design_name'] ?? ''),
                            'qty'           => (float)($old['qty'] ?? 0),
                            'unit'          => 'pcs',
                            'weight'        => (float)($old['damaged_weight'] ?? 0),
                            'concern_name'  => $concernLabel,
                            'party_name'    => (string)($old['supplier_name'] ?? '-'),
                            'remarks'       => 'Damage record deleted (not restored to good stock)',
                        ];
                    }
                }
                // 5. Purchase Stock Edits & Deletions from purchase_stock_edit_history
                $editWhere = ["pseh.section_type IN ('rolls', 'garment_other')"];
                $editParams = [];
                if ($selectedCid) {
                    $editWhere[] = "pseh.concern_id = ?";
                    $editParams[] = $selectedCid;
                }
                if ($supplierFilter > 0) {
                    $editWhere[] = "pb.supplier_id = ?";
                    $editParams[] = $supplierFilter;
                }
                $editRows = DB::fetchAll(
                    "SELECT pseh.id AS sort_id,
                            DATE(pseh.created_at) AS txn_date,
                            pseh.created_at AS sort_ts,
                            pseh.section_type,
                            pseh.reason,
                            pseh.before_data,
                            pseh.after_data,
                            pb.bill_no AS ref_no,
                            COALESCE(pb.supplier_invoice_no, '') AS sub_ref,
                            pbi.item_name,
                            COALESCE(pbi.item_code, '') AS item_code,
                            COALESCE(pbi.color, '') AS color,
                            COALESCE(pbi.pattern, '') AS pattern,
                            COALESCE(pbi.unit, 'pcs') AS unit,
                            COALESCE(c.name, '-') AS concern_name,
                            COALESCE(u.name, 'Admin') AS party_name
                     FROM purchase_stock_edit_history pseh
                     JOIN purchase_bill_items pbi ON pbi.id = pseh.purchase_bill_item_id
                     JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                     LEFT JOIN concerns c ON c.id = pseh.concern_id
                     LEFT JOIN users u ON u.id = pseh.user_id
                     WHERE " . implode(' AND ', $editWhere) . "
                     ORDER BY pseh.created_at DESC, pseh.id DESC
                     LIMIT 1000",
                    $editParams
                );
                foreach ($editRows as $er) {
                    $before = json_decode((string)($er['before_data'] ?? ''), true) ?: [];
                    $after = json_decode((string)($er['after_data'] ?? ''), true) ?: [];
                    $qtyDiff = round((float)($after['qty'] ?? 0) - (float)($before['qty'] ?? 0), 2);
                    $wtDiff = round((float)($after['net_weight'] ?? 0) - (float)($before['net_weight'] ?? 0), 2);
                    if (abs($qtyDiff) <= 0.0001 && abs($wtDiff) <= 0.0001) {
                        continue;
                    }
                    $reasonStr = trim((string)($er['reason'] ?? 'Stock adjusted'));
                    $isDel = stripos($reasonStr, 'Deleted from Purchase Stock') !== false;
                    $rowWeight = abs($wtDiff) > 0.0001
                        ? abs($wtDiff)
                        : ((string)$er['section_type'] === 'rolls'
                            ? (float)($after['net_weight'] ?? $before['net_weight'] ?? 0)
                            : 0.0);
                    $ledger[] = [
                        'sort_id'       => (int)$er['sort_id'],
                        'txn_date'      => (string)$er['txn_date'],
                        'sort_ts'       => (string)$er['sort_ts'],
                        'movement_type' => $isDel ? 'STOCK_DELETE' : ($qtyDiff >= 0 ? 'STOCK_EDIT_PLUS' : 'STOCK_EDIT_MINUS'),
                        'ref_no'        => (string)($er['ref_no'] ?? '-'),
                        'sub_ref'       => (string)($er['sub_ref'] ?? ''),
                        'section_type'  => (string)$er['section_type'],
                        'item_name'     => (string)($er['item_name'] ?? '-'),
                        'item_code'     => (string)($er['item_code'] ?? ''),
                        'color'         => (string)($er['color'] ?? ''),
                        'pattern'       => (string)($er['pattern'] ?? ''),
                        'qty'           => abs($qtyDiff),
                        'unit'          => (string)($er['unit'] ?? 'pcs'),
                        'weight'        => $rowWeight,
                        'concern_name'  => (string)($er['concern_name'] ?? '-'),
                        'party_name'    => (string)($er['party_name'] ?? 'Admin'),
                        'remarks'       => $reasonStr,
                    ];
                }
            }
        } catch (\Throwable $e) {
        }

        if ($search !== '') {
            $q = strtolower($search);
            $ledger = array_values(array_filter($ledger, static function (array $row) use ($q): bool {
                $haystack = strtolower(implode(' ', [
                    $row['ref_no'] ?? '',
                    $row['sub_ref'] ?? '',
                    $row['item_name'] ?? '',
                    $row['item_code'] ?? '',
                    $row['color'] ?? '',
                    $row['pattern'] ?? '',
                    $row['party_name'] ?? '',
                    $row['remarks'] ?? '',
                ]));
                return str_contains($haystack, $q);
            }));
        }

        // Compute running available quantity before and after each movement chronologically
        usort($ledger, static function (array $a, array $b): int {
            $cmp = strcmp((string)($a['sort_ts'] ?? $a['txn_date'] ?? ''), (string)($b['sort_ts'] ?? $b['txn_date'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int)$a['sort_id'] <=> (int)$b['sort_id']);
        });
        $runningBalances = [];
        foreach ($ledger as &$row) {
            $balKey = strtolower(
                trim((string)($row['concern_name'] ?? '')) . '|'
                . trim((string)($row['section_type'] ?? '')) . '|'
                . trim((string)($row['item_name'] ?? '')) . '|'
                . trim((string)($row['color'] ?? '')) . '|'
                . trim((string)($row['pattern'] ?? ''))
            );
            $before = (float)($runningBalances[$balKey] ?? 0.0);
            $mType = (string)($row['movement_type'] ?? 'INWARD');
            $qty = (float)($row['qty'] ?? 0.0);
            if (in_array($mType, ['INWARD', 'DAMAGE_REVERSED', 'STOCK_EDIT_PLUS'], true)) {
                $delta = $qty;
            } elseif ($mType === 'DAMAGE_WRITEOFF') {
                $delta = 0.0;
            } else {
                $delta = -$qty;
            }
            $after = $before + $delta;
            $runningBalances[$balKey] = $after;
            $row['qty_before'] = $before;
            $row['qty_after'] = $after;
        }
        unset($row);

        usort($ledger, static function (array $a, array $b): int {
            $cmp = strcmp((string)($b['sort_ts'] ?? $b['txn_date'] ?? ''), (string)($a['sort_ts'] ?? $a['txn_date'] ?? ''));
            return $cmp !== 0 ? $cmp : ((int)$b['sort_id'] <=> (int)$a['sort_id']);
        });

        return $ledger;
    }

    public function export(): void {
        ModuleGuard::enforce('purchase_stocks', 'view');
        PurchaseDamageService::initTable();

        $selectedCid = Auth::exportConcernId();

        $tab = trim($_GET['tab'] ?? 'rolls');
        if (!in_array($tab, ['rolls', 'garment_other', 'finished_goods'], true)) {
            $tab = 'rolls';
        }

        $where = [
            "pbi.section_type = ?",
            "COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'"
        ];
        $params = [$tab];
        if ($selectedCid) {
            $where[] = "pbi.concern_id = ?";
            $params[] = $selectedCid;
        }

        $items = DB::fetchAll(
            "SELECT pbi.*, pb.bill_no, pb.bill_date, pb.supplier_invoice_no, COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') AS inward_status,
                    COALESCE(prog.allocated_qty, 0) AS prog_allocated_qty,
                    s.name AS supplier_name, s.company_name AS supplier_company,
                    c.name AS concern_name, c.code AS concern_code,
                    COALESCE(damage.damaged_qty, 0) AS damaged_qty,
                    GREATEST(0, pbi.qty - COALESCE(prog.allocated_qty, 0) - COALESCE(damage.damaged_qty, 0)) AS available_qty,
                    GREATEST(0, pbi.total_price - COALESCE(damage.estimated_loss, 0)) AS available_value
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
             LEFT JOIN suppliers s ON pb.supplier_id = s.id
             LEFT JOIN concerns c ON pbi.concern_id = c.id
             LEFT JOIN (
                 SELECT pr.purchase_bill_item_id, SUM(pr.allocated_qty) AS allocated_qty
                 FROM program_rolls pr
                 JOIN production_programs pp ON pr.program_id = pp.id
                 WHERE pp.status != 'cancelled' AND pr.purchase_bill_item_id IS NOT NULL
                 GROUP BY pr.purchase_bill_item_id
             ) prog ON prog.purchase_bill_item_id = pbi.id
             LEFT JOIN (
                 SELECT purchase_bill_item_id, SUM(qty) AS damaged_qty,
                        SUM(estimated_loss) AS estimated_loss
                 FROM purchase_damage_quarantine
                 WHERE item_type = ?
                 GROUP BY purchase_bill_item_id
             ) damage ON damage.purchase_bill_item_id = pbi.id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY pbi.id DESC",
            array_merge([$tab], $params)
        );

        $format = strtolower(trim((string)($_GET['format'] ?? 'csv')));
        $filename = "purchase_stocks_{$tab}_" . date('Ymd_His');
        $title = 'Purchase Stocks - ' . ucwords(str_replace('_', ' ', $tab));
        $csvHeaders = [];
        $exportRows = [];

        if ($tab === 'rolls') {
            $isDetailed = (trim($_GET['mode'] ?? '') === 'detailed');
            if ($isDetailed) {
                $csvHeaders = ['Roll Code', 'Fabric Name', 'Color / Shade', 'Pattern', 'HSN', 'Gross Wt (kg)', 'Net Wt (kg)', 'Qty (Rolls)', 'Unit Price (INR)', 'Total Value (INR)', 'Bill No', 'Bill Date', 'Supplier', 'Inward Status'];
                foreach ($items as $r) {
                    $exportRows[] = [
                        $r['item_code'] ?: '-',
                        $r['item_name'] ?: '-',
                        $r['color'] ?: '-',
                        $r['pattern'] ?: '-',
                        $r['hsn_code'] ?: '-',
                        $r['gross_weight'] ?? 0,
                        $r['net_weight'] ?? 0,
                        $r['qty'],
                        $r['unit_price'],
                        $r['total_price'],
                        $r['bill_no'],
                        $r['bill_date'],
                        $r['supplier_name'] ?: '-',
                        strtoupper($r['inward_status'] ?? 'PENDING')
                    ];
                }
            } else {
                // Consolidated Color & Design Stock Report (read-only; syncSpecs runs on writes)
                RollRegistryService::ensureSpecsPopulated($selectedCid);
                $consRolls = RollRegistryService::getConsolidatedStock($selectedCid);
                $csvHeaders = [
                    'Concern',
                    'Fabric Name',
                    'Design / Pattern',
                    'Color',
                    'Purchase Date',
                    'HSN',
                    'Stock (Rolls)',
                    'Weight (kg)',
                    'Unit Rate (INR)',
                    'Valuation (INR)',
                    'Status'
                ];
                foreach ($consRolls as $cr) {
                    $qtyVal = (float) ($cr['qty'] ?? 0);
                    $dispQty = ($qtyVal == (int) $qtyVal) ? (int) $qtyVal : round($qtyVal, 2);
                    $exportRows[] = [
                        $cr['concern_name'] ?: '-',
                        trim((string) ($cr['last_item_name'] ?? '')) ?: 'Purchase Item',
                        $cr['design_name'] ?: '-',
                        $cr['color'] ?: '-',
                        !empty($cr['purchase_date']) ? $cr['purchase_date'] : 'No date',
                        $cr['hsn_code'] ?: '-',
                        $dispQty,
                        number_format((float) ($cr['net_weight'] ?? 0), 2, '.', ''),
                        $cr['last_unit_price'],
                        $cr['total_value'],
                        $qtyVal > 0 ? 'IN STOCK' : 'OUT OF STOCK'
                    ];
                }
            }
        } elseif ($tab === 'garment_other') {
            $csvHeaders = [
                'Concern',
                'Code',
                'Supply Item',
                'Specification',
                'Unit',
                'Inwarded',
                'Available',
                'Unit Price (INR)',
                'Valuation (INR)',
                'Status'
            ];
            foreach ($items as $g) {
                $inwQty = (float) ($g['qty'] ?? 0);
                $availQty = (float) ($g['available_qty'] ?? 0);
                $dispInw = ($inwQty == (int) $inwQty) ? (int) $inwQty : round($inwQty, 2);
                $dispAvail = ($availQty == (int) $availQty) ? (int) $availQty : round($availQty, 2);
                $exportRows[] = [
                    $g['concern_name'] ?: '-',
                    $g['item_code'] ?: '-',
                    $g['item_name'] ?: '-',
                    $g['specification'] ?: '-',
                    $g['unit'] ?: 'Pcs',
                    $dispInw,
                    $dispAvail,
                    $g['unit_price'],
                    $g['available_value'],
                    $availQty > 0 ? 'IN STOCK' : 'OUT OF STOCK'
                ];
            }
        } else {
            $csvHeaders = ['Product Code', 'Garment Product', 'Category', 'Specification / Size', 'Color', 'MRP (INR)', 'Purchase Price (INR)', 'Available Qty', 'Total Value (INR)', 'Bill No', 'Bill Date', 'Supplier', 'Inward Status'];
            foreach ($items as $f) {
                $exportRows[] = [
                    $f['item_code'] ?: '-',
                    $f['item_name'] ?: '-',
                    $f['category_name'] ?: '-',
                    $f['specification'] ?: '-',
                    $f['color'] ?: '-',
                    $f['mrp'] ?? 0,
                    $f['unit_price'],
                    $f['qty'],
                    $f['total_price'],
                    $f['bill_no'],
                    $f['bill_date'],
                    $f['supplier_name'] ?: '-',
                    strtoupper($f['inward_status'] ?? 'PENDING')
                ];
            }
        }

        $metadata = [
            'Scope'         => $selectedCid ? 'Concern #' . $selectedCid : 'All Concerns',
            'Tab'           => ucwords(str_replace('_', ' ', $tab)),
            'Total Records' => count($exportRows),
        ];

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView($title, $metadata, $csvHeaders, $exportRows);
        } elseif ($format === 'excel') {
            \App\Services\ExportService::downloadExcel($filename . '.xls', $title, $metadata, $csvHeaders, $exportRows);
        } else {
            \App\Services\ExportService::downloadCsv($filename . '.csv', $csvHeaders, $exportRows);
        }
    }
}
