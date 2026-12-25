<?php
// app/services/ExportCenterService.php - Dynamic Panel-Module Data Export Center Engine

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

class ExportCenterService {
    public const VALID_FORMATS = ['csv', 'xls', 'print'];
    public const VALID_DETAIL_LEVELS = ['SUMMARY', 'DETAILED', 'VARIANT'];
    public const PRINT_MAX_ROWS = 500;

    /**
     * Single source of truth for all Export Center module definitions, permissions,
     * date/unit predicates, snapshot flags, and variant support.
     */
    public static function getModuleQuerySpecs(): array {
        return [
            'purchase_billing' => [
                'title'            => 'Purchase Billing',
                'group'            => 'PURCHASE',
                'icon'             => 'bi-receipt',
                'module_code'      => 'purchase_billing',
                'description'      => 'Purchase bills, supplier invoices, ordered quantities, tax & net payable totals.',
                'table'            => 'purchase_bills',
                'date_col'         => 'bill_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'purchase_stocks' => [
                'title'            => 'Purchase Stocks',
                'group'            => 'PURCHASE',
                'icon'             => 'bi-boxes',
                'module_code'      => 'purchase_stocks',
                'description'      => 'Procured line items, ordered quantities, unit rates & tax breakdowns.',
                'table'            => 'purchase_bill_items',
                'date_col'         => 'pb.bill_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'fabric_rolls' => [
                'title'            => 'Fabric Rolls & Specs',
                'group'            => 'PURCHASE',
                'icon'             => 'bi-layers-half',
                'module_code'      => 'purchase_stocks',
                'description'      => 'Fabric roll specifications, weights, remaining allocated quantities & valuations.',
                'table'            => 'fabric_roll_specs',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => true,
                'supports_variant' => false,
            ],
            'catalog_mapping' => [
                'title'            => 'Catalog Hierarchy',
                'group'            => 'PURCHASE',
                'icon'             => 'bi-diagram-3-fill',
                'module_code'      => 'catalog_mapping',
                'description'      => '3-tier catalog hierarchy (Categories, Subcategories, Sub-Subcategories), HSN & GST mappings.',
                'table'            => 'categories',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => true,
                'supports_variant' => false,
            ],
            'product_adding' => [
                'title'            => 'Product & Variants Catalog',
                'group'            => 'PURCHASE',
                'icon'             => 'bi-plus-square-dotted',
                'module_code'      => 'product_adding',
                'description'      => 'Product variants, product codes, sizes, MRP, cost & selling prices.',
                'table'            => 'variants',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => true,
                'supports_variant' => true,
            ],
            'catalog_program' => [
                'title'            => 'Production Programs',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-journal-bookmark',
                'module_code'      => 'catalog_program',
                'description'      => 'Production programs, planned quantities, allocated rolls, target dates & statuses.',
                'table'            => 'production_programs',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'cutting_wastage' => [
                'title'            => 'Cutting & Wastage',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-scissors',
                'module_code'      => 'cutting_wastage',
                'description'      => 'Cutting logs, roll weight, cut pieces, wastage & variant-wise cut breakdown.',
                'table'            => 'cutting_logs',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'cutting_outwards' => [
                'title'            => 'Cutting Outwards',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-truck',
                'module_code'      => 'cutting_wastage',
                'description'      => 'Cutting-linked outward transfers to stitching units and destination concerns.',
                'table'            => 'outwards',
                'date_col'         => 'outward_date',
                'is_datetime'      => false,
                'unit_col'         => 'production_unit_id',
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'stitching_wastage' => [
                'title'            => 'Stitching & Wastage',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-layers',
                'module_code'      => 'stitching_wastage',
                'description'      => 'Stitching batches, tailor assignments, cut/stitched pieces & wastage.',
                'table'            => 'stitching_logs',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'qc_stocks' => [
                'title'            => 'QC Inspections',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-shield-check',
                'module_code'      => 'qc_stocks',
                'description'      => 'QC inspections: inspected, passed, rework & rejected piece counts.',
                'table'            => 'qc_inspections',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'label_generation' => [
                'title'            => 'QR & Label Generations',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-qr-code',
                'module_code'      => 'label_generation',
                'description'      => 'Item-level QR/label jobs with variant SKU, payload, creation & expiry dates.',
                'table'            => 'label_jobs',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'inward' => [
                'title'            => 'Goods Inward',
                'group'            => 'MODULES',
                'icon'             => 'bi-box-arrow-in-down',
                'module_code'      => 'inward',
                'description'      => 'Warehouse & factory receipts with inwarded, accepted, rejected & remaining quantities.',
                'table'            => 'inwards',
                'date_col'         => 'inward_date',
                'is_datetime'      => false,
                'unit_col'         => 'production_unit_id',
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'stocks' => [
                'title'            => 'Stocks',
                'group'            => 'MODULES',
                'icon'             => 'bi-boxes',
                'module_code'      => 'stocks',
                'description'      => 'Current live on-hand stock balances by variant, location & valuation (snapshot as of export time).',
                'table'            => 'stocks',
                'date_col'         => 'updated_at',
                'is_datetime'      => true,
                'unit_col'         => 'location',
                'is_snapshot'      => true,
                'supports_variant' => true,
            ],
            'stock_ledger' => [
                'title'            => 'Stock Ledger',
                'group'            => 'MODULES',
                'icon'             => 'bi-journal-text',
                'module_code'      => 'stocks',
                'description'      => 'Chronological stock movement ledger (qty in, qty out, unit cost & reference module).',
                'table'            => 'stock_ledger',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => 'location',
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'stock_opening_closing' => [
                'title'            => 'Stock Opening & Closing Analysis',
                'group'            => 'ANALYSIS REPORTS',
                'icon'             => 'bi-clipboard2-data',
                'module_code'      => 'stocks',
                'description'      => 'Stock-wise opening count, inward, outward & closing count analysis with valuation for the selected period.',
                'table'            => 'stock_ledger',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => 'location',
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'concern_damage' => [
                'title'            => 'Concern Damages',
                'group'            => 'MODULES',
                'icon'             => 'bi-x-octagon',
                'module_code'      => 'concern_damage',
                'description'      => 'Quarantined concern damaged pieces, severity, resolution & loss valuation.',
                'table'            => 'damages',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'purchase_damage' => [
                'title'            => 'Purchase Damages',
                'group'            => 'PURCHASE',
                'icon'             => 'bi-shield-exclamation',
                'module_code'      => 'purchase_billing',
                'description'      => 'Supplier/purchase damage records and quarantine actions.',
                'table'            => 'purchase_damages',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'return_exchange' => [
                'title'            => 'Returns & Exchanges',
                'group'            => 'MODULES',
                'icon'             => 'bi-arrow-left-right',
                'module_code'      => 'return_exchange',
                'description'      => 'Customer returns, exchanges, returned/exchange quantities & reasons.',
                'table'            => 'returns_exchanges',
                'date_col'         => 'return_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'billing' => [
                'title'            => 'Standard Billing (POS / B2B)',
                'group'            => 'MODULES',
                'icon'             => 'bi-calculator',
                'module_code'      => 'billing',
                'description'      => 'Standard POS & B2B sales invoices (excluding Direct Bills), sold qty, discounts & GST.',
                'table'            => 'sales_invoices',
                'date_col'         => 'invoice_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'profit_loss' => [
                'title'            => 'Profit and Loss',
                'group'            => 'ANALYSIS REPORTS',
                'icon'             => 'bi-graph-up-arrow',
                'module_code'      => 'billing',
                'description'      => 'Concern-wise and consolidated batch profit, realized sales, and paid/pending operating expenses.',
                'table'            => 'batches',
                'date_col'         => 'b.created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
                'show_for_super_admin_when_module_disabled' => true,
            ],
            'direct_billing' => [
                'title'            => 'Direct Billing',
                'group'            => 'MODULES',
                'icon'             => 'bi-receipt-cutoff',
                'module_code'      => 'billing',
                'description'      => 'Direct Bills (is_direct_bill = 1) strictly separated from standard POS/B2B billing.',
                'table'            => 'sales_invoices',
                'date_col'         => 'invoice_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'coupons' => [
                'title'            => 'POS Coupons',
                'group'            => 'MODULES',
                'icon'             => 'bi-ticket-perforated',
                'module_code'      => 'coupons',
                'description'      => 'POS discount coupons, discount values, usage limits, expiry & status.',
                'table'            => 'pos_coupons',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => false,
            ],
            'request' => [
                'title'            => 'Stock Requests',
                'group'            => 'MODULES',
                'icon'             => 'bi-file-earmark-text',
                'module_code'      => 'request',
                'description'      => 'Stock transfer requests with requested, dispatched, received, shortage & remaining quantities.',
                'table'            => 'production_stock_requests',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'outward' => [
                'title'            => 'Outward Dispatches',
                'group'            => 'MODULES',
                'icon'             => 'bi-box-arrow-up-right',
                'module_code'      => 'outward',
                'description'      => 'Inter-concern & warehouse dispatches, boxes, dispatched quantities & vehicles.',
                'table'            => 'outwards',
                'date_col'         => 'outward_date',
                'is_datetime'      => false,
                'unit_col'         => 'production_unit_id',
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'outward_vs_inward' => [
                'title'            => 'Outward vs Inward',
                'group'            => 'ANALYSIS REPORTS',
                'icon'             => 'bi-arrow-left-right',
                'module_code'      => 'outward',
                'alt_module_codes' => ['inward'],
                'description'      => 'Reconciliation of each outward batch against inward receipts, credited stock, damages & pending quantities.',
                'table'            => 'outwards',
                'date_col'         => 'outward_date',
                'is_datetime'      => false,
                'unit_col'         => 'production_unit_id',
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'dispatch' => [
                'title'            => 'Logistics & Dispatches',
                'group'            => 'MODULES',
                'icon'             => 'bi-send',
                'module_code'      => 'dispatch',
                'description'      => 'Transporter dispatches, LR/tracking numbers, vehicles & delivery statuses.',
                'table'            => 'dispatches',
                'date_col'         => 'dispatch_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => true,
            ],
            'wastage_sales' => [
                'title'            => 'Wastage Sales',
                'group'            => 'PRODUCTION',
                'icon'             => 'bi-recycle',
                'module_code'      => 'cutting_wastage',
                'description'      => 'Cutting & stitching wastage sales, buyer details, weights & realizations.',
                'table'            => 'cutting_wastage_sales',
                'date_col'         => 'sale_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => false,
            ],
            'expense' => [
                'title'            => 'Expenses',
                'group'            => 'MODULES',
                'icon'             => 'bi-wallet2',
                'module_code'      => 'expense',
                'description'      => 'Operating expense entries by category, payee & payment mode.',
                'table'            => 'expenses',
                'date_col'         => 'expense_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => false,
            ],
            'cash_flow' => [
                'title'            => 'Cash Flow',
                'group'            => 'MODULES',
                'icon'             => 'bi-cash-coin',
                'module_code'      => 'cash_flow',
                'description'      => 'Cash & bank transactions across inflows, outflows & reference modules.',
                'table'            => 'cash_transactions',
                'date_col'         => 'txn_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => false,
                'supports_variant' => false,
            ],
            'admin_concerns' => [
                'title'             => 'Concern Management',
                'group'             => 'SUPER ADMIN',
                'icon'              => 'bi-buildings',
                'module_code'       => 'admin_concerns',
                'description'       => 'Business concerns directory, GSTIN, contact info, active units & status (snapshot).',
                'table'             => 'concerns',
                'date_col'          => 'created_at',
                'is_datetime'       => true,
                'unit_col'          => null,
                'is_snapshot'       => true,
                'supports_variant'  => false,
                'is_super_admin_only' => true,
            ],
            'admin_assets' => [
                'title'            => 'Assets Register',
                'group'            => 'SUPER ADMIN',
                'icon'             => 'bi-building-gear',
                'module_code'      => 'admin_assets',
                'description'      => 'Fixed assets register, purchase cost, selling value & location (asset_maintenance table not present in schema).',
                'table'            => 'assets',
                'date_col'         => 'purchase_date',
                'is_datetime'      => false,
                'unit_col'         => null,
                'is_snapshot'      => true,
                'supports_variant' => false,
            ],
            'staff' => [
                'title'            => 'Staff Directory',
                'group'            => 'STAFF',
                'icon'             => 'bi-people-fill',
                'module_code'      => 'staff',
                'description'      => 'Staff directory, designations, departments & salary details (snapshot).',
                'table'            => 'staff',
                'date_col'         => 'created_at',
                'is_datetime'      => true,
                'unit_col'         => null,
                'is_snapshot'      => true,
                'supports_variant' => false,
            ],
        ];
    }

    /**
     * Resolve user scope, concerns, warehouses/units, and enabled concern modules.
     */
    public static function resolveContext(array $requestedConcernIds = [], array $requestedUnitIds = []): array {
        $isSuperAdmin = Auth::isSuperAdmin();
        $userCid = Auth::concernId();

        $allConcerns = (!$isSuperAdmin && $userCid)
            ? DB::fetchAll("SELECT id, code, name, gstin, address, status FROM concerns WHERE id = ? ORDER BY name ASC", [$userCid])
            : DB::fetchAll("SELECT id, code, name, gstin, address, status FROM concerns ORDER BY name ASC");

        $allowedIds = array_map(static fn($c) => (int)$c['id'], $allConcerns);
        $requestedConcernIds = array_values(array_unique(array_filter(array_map('intval', $requestedConcernIds))));
        $unauthorizedConcerns = array_values(array_diff($requestedConcernIds, $allowedIds));

        $concernIds = array_values(array_intersect($requestedConcernIds, $allowedIds));
        if (!$isSuperAdmin) {
            $concernIds = $userCid ? [$userCid] : [];
        }

        // Consignee / Destination Warehouses (production_units)
        if (!empty($concernIds)) {
            $ph = implode(',', array_fill(0, count($concernIds), '?'));
            $warehouses = DB::fetchAll(
                "SELECT pu.id, pu.concern_id, pu.code, pu.name, pu.location, c.code AS concern_code
                 FROM production_units pu
                 JOIN concerns c ON pu.concern_id = c.id
                 WHERE pu.is_active = 1 AND pu.concern_id IN ($ph)
                 ORDER BY c.name ASC, pu.name ASC",
                $concernIds
            );
        } elseif (!$isSuperAdmin && $userCid) {
            $warehouses = DB::fetchAll(
                "SELECT pu.id, pu.concern_id, pu.code, pu.name, pu.location, c.code AS concern_code
                 FROM production_units pu
                 JOIN concerns c ON pu.concern_id = c.id
                 WHERE pu.is_active = 1 AND pu.concern_id = ?
                 ORDER BY pu.name ASC",
                [$userCid]
            );
        } else {
            $warehouses = DB::fetchAll(
                "SELECT pu.id, pu.concern_id, pu.code, pu.name, pu.location, c.code AS concern_code
                 FROM production_units pu
                 JOIN concerns c ON pu.concern_id = c.id
                 WHERE pu.is_active = 1
                 ORDER BY c.name ASC, pu.name ASC"
            );
        }

        $allowedUnitIds = array_map(static fn($w) => (int)$w['id'], $warehouses);
        $requestedUnitIds = array_values(array_unique(array_filter(array_map('intval', $requestedUnitIds))));
        $unauthorizedUnits = array_values(array_diff($requestedUnitIds, $allowedUnitIds));
        $unitIds = array_values(array_intersect($requestedUnitIds, $allowedUnitIds));

        // Enabled concern module codes for selected concerns (or user's concern)
        $enabledCodes = [];
        $targetCids = !empty($concernIds) ? $concernIds : ($userCid ? [$userCid] : $allowedIds);
        if (!empty($targetCids)) {
            $ph = implode(',', array_fill(0, count($targetCids), '?'));
            $rows = DB::fetchAll(
                "SELECT DISTINCT m.code
                 FROM concern_modules cm
                 JOIN modules m ON cm.module_id = m.id
                 WHERE cm.enabled = 1 AND cm.concern_id IN ($ph)",
                $targetCids
            );
            $enabledCodes = array_column($rows, 'code');
        }

        $activeConcern = null;
        if (!$isSuperAdmin && !empty($allConcerns)) {
            $activeConcern = $allConcerns[0];
        } elseif (count($concernIds) === 1) {
            foreach ($allConcerns as $c) {
                if ((int)$c['id'] === $concernIds[0]) {
                    $activeConcern = $c;
                    break;
                }
            }
        }

        return [
            'is_super_admin'        => $isSuperAdmin,
            'concerns'              => $allConcerns,
            'allowed_concern_ids'   => $allowedIds,
            'concern_ids'           => $concernIds,
            'unauthorized_concerns' => $unauthorizedConcerns,
            'active_concern'        => $activeConcern,
            'warehouses'            => $warehouses,
            'allowed_unit_ids'      => $allowedUnitIds,
            'unit_ids'              => $unitIds,
            'unauthorized_units'    => $unauthorizedUnits,
            'enabled_codes'         => $enabledCodes,
        ];
    }

    /**
     * Validate YYYY-MM-DD calendar date strictly.
     */
    public static function isValidDate(string $date): bool {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }

    /**
     * Resolve date range from Month-Wise or Custom Date Range selection.
     * Throws InvalidArgumentException on invalid custom dates when $strict is true.
     */
    public static function resolveDatePeriod(string $mode, int $month, int $year, string $fromDate, string $toDate, bool $strict = false): array {
        $mode = ($mode === 'custom') ? 'custom' : 'month';
        if ($mode === 'month') {
            $month = max(1, min(12, $month ?: (int)date('n')));
            $year = max(2020, min(2100, $year ?: (int)date('Y')));
            $start = sprintf('%04d-%02d-01', $year, $month);
            $end = date('Y-m-t', strtotime($start));
            return [
                'mode'       => 'month',
                'month'      => $month,
                'year'       => $year,
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => date('F Y', strtotime($start)),
            ];
        }

        if ($strict) {
            if (!self::isValidDate($fromDate) || !self::isValidDate($toDate)) {
                throw new \InvalidArgumentException('Invalid date format. Expected YYYY-MM-DD.');
            }
            if ($fromDate > $toDate) {
                throw new \InvalidArgumentException('From Date cannot be greater than To Date.');
            }
            $start = $fromDate;
            $end = $toDate;
        } else {
            $start = self::isValidDate($fromDate) ? $fromDate : date('Y-m-01');
            $end = self::isValidDate($toDate) ? $toDate : date('Y-m-d');
            if ($start > $end) {
                [$start, $end] = [$end, $start];
            }
        }

        return [
            'mode'       => 'custom',
            'month'      => (int)date('n', strtotime($start)),
            'year'       => (int)date('Y', strtotime($start)),
            'start_date' => $start,
            'end_date'   => $end,
            'label'      => date('d M Y', strtotime($start)) . ' to ' . date('d M Y', strtotime($end)),
        ];
    }

    /**
     * Validate an export or preview request (Phase 1).
     */
    public static function validateExportRequest(array $input, bool $requireModules = true): array {
        $errors = [];
        $format = strtolower(trim((string)($input['format'] ?? 'csv')));
        if (!in_array($format, self::VALID_FORMATS, true)) {
            $errors[] = 'Invalid export format. Allowed: CSV, XLS, PRINT.';
        }

        $detailLevel = strtoupper(trim((string)($input['detail_level'] ?? 'SUMMARY')));
        if (!in_array($detailLevel, self::VALID_DETAIL_LEVELS, true)) {
            $errors[] = 'Invalid detail level. Allowed: SUMMARY, DETAILED, VARIANT.';
        }

        $periodMode = trim((string)($input['period_mode'] ?? 'month'));
        $month = (int)($input['month'] ?? date('n'));
        $year = (int)($input['year'] ?? date('Y'));
        $fromDate = trim((string)($input['from_date'] ?? date('Y-m-01')));
        $toDate = trim((string)($input['to_date'] ?? date('Y-m-d')));

        $dateRange = null;
        try {
            $dateRange = self::resolveDatePeriod($periodMode, $month, $year, $fromDate, $toDate, true);
        } catch (\InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
            $dateRange = self::resolveDatePeriod('month', (int)date('n'), (int)date('Y'), date('Y-m-01'), date('Y-m-d'), false);
        }

        $requestedCids = array_values(array_unique(array_filter(array_map('intval', (array)($input['concern_ids'] ?? [])))));
        $requestedUnitIds = array_values(array_unique(array_filter(array_map('intval', (array)($input['unit_ids'] ?? [])))));
        $ctx = self::resolveContext($requestedCids, $requestedUnitIds);

        if (!empty($ctx['unauthorized_concerns'])) {
            $errors[] = 'Unauthorized or invalid business concern selected.';
        }
        if (!empty($ctx['unauthorized_units'])) {
            $errors[] = 'Unauthorized or invalid warehouse/production unit selected.';
        }

        $requestedModules = array_values(array_unique(array_filter(array_map('trim', (array)($input['modules'] ?? [])))));
        if ($requireModules && empty($requestedModules)) {
            $errors[] = 'Please select at least one data module to export.';
        }

        $allowedMap = self::getFlatModuleMap($ctx['concern_ids'], true);
        $invalidModules = array_values(array_diff($requestedModules, array_keys($allowedMap)));
        if (!empty($invalidModules)) {
            $errors[] = 'One or more selected modules are not enabled or permitted for your scope: ' . implode(', ', $invalidModules);
        }

        $validAttrKeys = array_keys(self::getVariantAttributeOptions());
        $requestedAttrs = array_values(array_unique(array_filter(array_map('trim', (array)($input['variant_attrs'] ?? [])))));
        $selectedAttrs = array_values(array_intersect($requestedAttrs, $validAttrKeys));

        return [
            'valid'        => empty($errors),
            'errors'       => $errors,
            'format'       => $format,
            'detail_level' => $detailLevel,
            'date_range'   => $dateRange,
            'ctx'          => $ctx,
            'modules'      => array_values(array_intersect($requestedModules, array_keys($allowedMap))),
            'variant_attrs'=> $selectedAttrs,
        ];
    }

    /**
     * Dynamically load operational panel modules from the single source of truth,
     * filtered by concern enablement and user permissions.
     */
    public static function getModuleDefinitions(array $concernIds = [], bool $enforcePermissions = false): array {
        $specs = self::getModuleQuerySpecs();

        // Determine enabled module codes from concern_modules when concerns are scoped
        $enabledCodes = null;
        if (!empty($concernIds)) {
            $phCids = implode(',', array_fill(0, count($concernIds), '?'));
            $rows = DB::fetchAll(
                "SELECT DISTINCT m.code
                 FROM concern_modules cm
                 JOIN modules m ON cm.module_id = m.id
                 WHERE cm.enabled = 1 AND cm.concern_id IN ($phCids)",
                $concernIds
            );
            $enabledCodes = array_column($rows, 'code');
        }

        $isSuperAdmin = Auth::isSuperAdmin();
        $grouped = [];

        $nonSidebarKeys = [
            'dispatch',
            'purchase_damage',
            'label_generation',
            'fabric_rolls',
            'cutting_outwards',
            'wastage_sales',
            'admin_concerns',
        ];

        foreach ($specs as $key => $spec) {
            if (in_array($key, $nonSidebarKeys, true)) {
                continue;
            }
            if (!empty($spec['is_super_admin_only']) && !$isSuperAdmin) {
                continue;
            }
            $modCode = $spec['module_code'];
            $altCodes = (array)($spec['alt_module_codes'] ?? []);
            $allCheckCodes = array_values(array_unique(array_merge([$modCode], $altCodes)));
            if (empty($spec['is_super_admin_only']) && $enabledCodes !== null) {
                $hasEnabled = false;
                foreach ($allCheckCodes as $chkCode) {
                    if (in_array($chkCode, $enabledCodes, true)) {
                        $hasEnabled = true;
                        break;
                    }
                }
                if (!$hasEnabled && (!$isSuperAdmin || empty($spec['show_for_super_admin_when_module_disabled']))) {
                    continue;
                }
            }
            if ($enforcePermissions && !$isSuperAdmin) {
                $hasPerm = false;
                foreach ($allCheckCodes as $chkCode) {
                    if (Auth::can($chkCode, 'view')) {
                        $hasPerm = true;
                        break;
                    }
                }
                if (!$hasPerm) {
                    continue;
                }
            }

            $group = strtoupper($spec['group']);
            $grouped[$group][] = [
                'key'              => $key,
                'title'            => $spec['title'],
                'description'      => $spec['description'],
                'icon'             => $spec['icon'],
                'module_code'      => $modCode,
                'table'            => $spec['table'],
                'date_col'         => $spec['date_col'],
                'is_datetime'      => $spec['is_datetime'],
                'unit_col'         => $spec['unit_col'],
                'is_snapshot'      => $spec['is_snapshot'],
                'supports_variant' => $spec['supports_variant'],
            ];
        }

        $ordered = [];
        foreach (['SUPER ADMIN', 'PURCHASE', 'PRODUCTION', 'MODULES', 'ANALYSIS REPORTS', 'STAFF'] as $groupOrderName) {
            if (!empty($grouped[$groupOrderName])) {
                $ordered[$groupOrderName] = $grouped[$groupOrderName];
                unset($grouped[$groupOrderName]);
            }
        }
        foreach ($grouped as $remainingGroup => $mods) {
            $ordered[$remainingGroup] = $mods;
        }

        return $ordered;
    }

    /**
     * Flat map of module key => definition.
     */
    public static function getFlatModuleMap(array $concernIds = [], bool $enforcePermissions = false): array {
        $map = [];
        foreach (self::getModuleDefinitions($concernIds, $enforcePermissions) as $items) {
            foreach ($items as $item) {
                $map[$item['key']] = $item;
            }
        }
        return $map;
    }

    /**
     * Build SARGable date + concern + unit WHERE clause.
     */
    private static function buildWhere(
        string $concernCol,
        ?string $dateCol,
        bool $isDatetime,
        string $startDate,
        string $endDate,
        array $concernIds,
        ?string $unitCol = null,
        array $unitIds = [],
        array $extraWhere = []
    ): array {
        $where = $extraWhere;
        $params = [];

        if (!empty($concernIds)) {
            $ph = implode(',', array_fill(0, count($concernIds), '?'));
            $where[] = "$concernCol IN ($ph)";
            array_push($params, ...$concernIds);
        }

        if ($unitCol !== null && !empty($unitIds)) {
            if ($unitCol === 'location') {
                $unitLocations = self::resolveUnitLocations($unitIds);
                if (!empty($unitLocations)) {
                    $ph = implode(',', array_fill(0, count($unitLocations), '?'));
                    $where[] = "location IN ($ph)";
                    array_push($params, ...$unitLocations);
                } else {
                    $where[] = '1 = 0';
                }
            } else {
                $ph = implode(',', array_fill(0, count($unitIds), '?'));
                $where[] = "$unitCol IN ($ph)";
                array_push($params, ...$unitIds);
            }
        }

        if ($dateCol !== null) {
            if ($isDatetime) {
                $where[] = "$dateCol >= ? AND $dateCol < DATE_ADD(?, INTERVAL 1 DAY)";
                $params[] = $startDate . ' 00:00:00';
                $params[] = $endDate;
            } else {
                $where[] = "$dateCol >= ? AND $dateCol <= ?";
                $params[] = $startDate;
                $params[] = $endDate;
            }
        }

        $sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
        return [$sql, $params];
    }

    /**
     * Resolve location/name strings for selected production_units for location-based stock matching.
     */
    private static function resolveUnitLocations(array $unitIds): array {
        if (empty($unitIds)) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($unitIds), '?'));
        $rows = DB::fetchAll("SELECT name, location, code FROM production_units WHERE id IN ($ph)", $unitIds);
        $locs = [];
        foreach ($rows as $r) {
            foreach (['name', 'location', 'code'] as $k) {
                $v = trim((string)($r[$k] ?? ''));
                if ($v !== '') {
                    $locs[] = $v;
                }
            }
        }
        return array_values(array_unique($locs));
    }

    /**
     * Compute live record counts per active panel module aligned with fetchModuleDataset().
     */
    public static function getModuleCounts(string $startDate, string $endDate, array $concernIds, array $unitIds = [], string $detailLevel = 'SUMMARY', array $stockFilters = []): array {
        $counts = [];
        $detailLevel = strtoupper(trim($detailLevel));
        foreach (self::getFlatModuleMap($concernIds, true) as $key => $def) {
            try {
                // Use the exact same dataset query logic (wrapped in COUNT or row count) for guaranteed alignment
                $ds = self::fetchModuleDataset($key, $startDate, $endDate, $concernIds, $unitIds, $detailLevel, $stockFilters);
                $counts[$key] = count($ds['rows']);
                if ($key === 'profit_loss' && $counts[$key] >= 3) {
                    $lastRow = $ds['rows'][$counts[$key] - 1] ?? [];
                    if (str_starts_with((string)($lastRow[0] ?? ''), 'FINAL NET')) {
                        $counts[$key] -= 3;
                    }
                }
            } catch (\Throwable $e) {
                $counts[$key] = 0;
            }
        }
        return $counts;
    }

    /**
     * Fetch dataset headers & rows for a single module at SUMMARY, DETAILED, or VARIANT level.
     */
    public static function fetchModuleDataset(
        string $key,
        string $startDate,
        string $endDate,
        array $concernIds,
        array $unitIds = [],
        string $detailLevel = 'SUMMARY',
        array $stockFilters = []
    ): array {
        $map = self::getFlatModuleMap();
        if (!isset($map[$key])) {
            return ['key' => $key, 'title' => $key, 'detail_level' => $detailLevel, 'is_snapshot' => false, 'grain' => 'Record', 'note' => '', 'headers' => [], 'rows' => []];
        }
        $def = $map[$key];
        $hasStockFilter = false;
        $detailLevel = in_array(strtoupper($detailLevel), self::VALID_DETAIL_LEVELS, true) ? strtoupper($detailLevel) : 'SUMMARY';
        $isSnapshot = !empty($def['is_snapshot']);
        $snapshotNote = $isSnapshot ? ('Current live snapshot as of ' . date('d M Y, h:i A')) : '';
        $variantNote = ($detailLevel === 'VARIANT' && empty($def['supports_variant']))
            ? 'Variant breakdown not applicable for this module; showing record-level data.'
            : '';

        $headers = [];
        $rows = [];
        $grain = $detailLevel;
        $datasetNote = '';

        $staffId = (int)($stockFilters['staff_id'] ?? 0);
        $staffExtra = static function (string $col) use ($staffId): array {
            return $staffId > 0 ? ["{$col} = {$staffId}"] : [];
        };

        switch ($key) {
            case 'purchase_billing':
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Purchase Bill (pre-aggregated items)';
                    [$w, $p] = self::buildWhere('pb.concern_id', 'pb.bill_date', false, $startDate, $endDate, $concernIds, null, [], $staffExtra('pb.created_by'));
                    $headers = ['Bill No', 'Bill Date', 'Concern', 'Supplier', 'Line Items', 'Ordered Qty', 'Subtotal', 'Tax', 'Net Amount', 'Paid Amount', 'Payment Status'];
                    $rows = DB::fetchAll(
                        "SELECT pb.bill_no, pb.bill_date, c.name AS concern, s.name AS supplier,
                                COALESCE(agg.line_items, 0) AS line_items,
                                COALESCE(agg.ordered_qty, 0) AS ordered_qty,
                                pb.total_amount, pb.tax_amount, pb.net_amount, pb.paid_amount, pb.payment_status
                         FROM purchase_bills pb
                         LEFT JOIN concerns c ON pb.concern_id = c.id
                         LEFT JOIN suppliers s ON pb.supplier_id = s.id
                         LEFT JOIN (
                             SELECT purchase_bill_id, COUNT(*) AS line_items, SUM(qty) AS ordered_qty
                             FROM purchase_bill_items
                             GROUP BY purchase_bill_id
                         ) agg ON agg.purchase_bill_id = pb.id
                         $w ORDER BY pb.bill_date DESC, pb.id DESC",
                        $p
                    );
                } elseif ($detailLevel === 'DETAILED') {
                    $grain = 'One row per Purchase Bill Line Item';
                    [$w, $p] = self::buildWhere('pb.concern_id', 'pb.bill_date', false, $startDate, $endDate, $concernIds, null, [], $staffExtra('pb.created_by'));
                    $headers = ['Bill No', 'Bill Date', 'Concern', 'Supplier', 'Section', 'Item Name', 'Design', 'Color', 'Ordered Qty', 'Unit', 'Unit Price', 'Tax', 'Total Price', 'Inward Status'];
                    $rows = DB::fetchAll(
                        "SELECT pb.bill_no, pb.bill_date, c.name AS concern, s.name AS supplier,
                                pbi.section_type, pbi.item_name, pbi.design_name, pbi.color,
                                pbi.qty, pbi.unit, pbi.unit_price, pbi.tax_amount, pbi.total_price, pbi.inward_status
                         FROM purchase_bill_items pbi
                         JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                         LEFT JOIN concerns c ON pb.concern_id = c.id
                         LEFT JOIN suppliers s ON pb.supplier_id = s.id
                         $w ORDER BY pb.bill_date DESC, pbi.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Purchase Quantities';
                    [$w, $p] = self::buildWhere('pb.concern_id', 'pb.bill_date', false, $startDate, $endDate, $concernIds, null, [], $staffExtra('pb.created_by'));
                    $headers = ['Concern', 'Product Code', 'Variant Name', 'Size', 'Color', 'Ordered Qty', 'Total Value'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, COALESCE(v.product_code, pbi.item_code, '-') AS product_code,
                                COALESCE(v.name, pbi.item_name) AS variant_name, COALESCE(v.size, '-') AS size,
                                COALESCE(pbi.color, '-') AS color, SUM(pbi.qty) AS ordered_qty, SUM(pbi.total_price) AS total_value
                         FROM purchase_bill_items pbi
                         JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                         LEFT JOIN variants v ON pbi.variant_id = v.id
                         LEFT JOIN concerns c ON pb.concern_id = c.id
                         $w
                         GROUP BY pb.concern_id, COALESCE(v.product_code, pbi.item_code, '-'), COALESCE(v.name, pbi.item_name), COALESCE(v.size, '-'), COALESCE(pbi.color, '-')
                         ORDER BY ordered_qty DESC",
                        $p
                    );
                }
                break;

            case 'purchase_stocks':
                [$w, $p] = self::buildWhere('pb.concern_id', 'pb.bill_date', false, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'Aggregated by Item / Design / Color';
                    $headers = ['Concern', 'Item Code', 'Item Name', 'Design', 'Color', 'Ordered Qty', 'Net Weight', 'Total Value'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, COALESCE(pbi.item_code, '-') AS item_code, pbi.item_name,
                                COALESCE(
                                    NULLIF(TRIM(pbi.design_name), ''),
                                    NULLIF(TRIM(pbi.pattern), ''),
                                    NULLIF(TRIM(pbi.specification), ''),
                                    NULLIF(TRIM(cat.style_code), ''),
                                    '-'
                                ) AS design_name,
                                COALESCE(NULLIF(TRIM(pbi.color), ''), '-') AS color,
                                SUM(pbi.qty) AS ordered_qty, SUM(pbi.net_weight) AS net_weight, SUM(pbi.total_price) AS total_value
                         FROM purchase_bill_items pbi
                         JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                         LEFT JOIN concerns c ON pb.concern_id = c.id
                         LEFT JOIN variants v ON pbi.variant_id = v.id
                         LEFT JOIN catalogs cat ON cat.id = COALESCE(pbi.catalog_id, v.catalog_id)
                         $w
                         GROUP BY pb.concern_id, pbi.item_code, pbi.item_name,
                                  COALESCE(
                                      NULLIF(TRIM(pbi.design_name), ''),
                                      NULLIF(TRIM(pbi.pattern), ''),
                                      NULLIF(TRIM(pbi.specification), ''),
                                      NULLIF(TRIM(cat.style_code), ''),
                                      '-'
                                  ),
                                  COALESCE(NULLIF(TRIM(pbi.color), ''), '-')
                         ORDER BY total_value DESC",
                        $p
                    );
                } elseif ($detailLevel === 'DETAILED') {
                    $grain = 'One row per Procured Line Item';
                    $headers = ['Bill No', 'Bill Date', 'Concern', 'Section', 'Item Code', 'Item Name', 'Design', 'Color', 'Ordered Qty', 'Net Weight', 'Unit Price', 'MRP', 'Selling Price', 'Total Price', 'Inward Status'];
                    $rows = DB::fetchAll(
                        "SELECT pb.bill_no, pb.bill_date, c.name AS concern, pbi.section_type, pbi.item_code, pbi.item_name,
                                COALESCE(
                                    NULLIF(TRIM(pbi.design_name), ''),
                                    NULLIF(TRIM(pbi.pattern), ''),
                                    NULLIF(TRIM(pbi.specification), ''),
                                    NULLIF(TRIM(cat.style_code), ''),
                                    '-'
                                ) AS design_name,
                                COALESCE(NULLIF(TRIM(pbi.color), ''), '-') AS color,
                                pbi.qty, pbi.net_weight, pbi.unit_price, pbi.mrp, pbi.selling_price, pbi.total_price, pbi.inward_status
                         FROM purchase_bill_items pbi
                         JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                         LEFT JOIN concerns c ON pb.concern_id = c.id
                         LEFT JOIN variants v ON pbi.variant_id = v.id
                         LEFT JOIN catalogs cat ON cat.id = COALESCE(pbi.catalog_id, v.catalog_id)
                         $w ORDER BY pb.bill_date DESC, pbi.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Procured Stock';
                    $headers = ['Bill No', 'Bill Date', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Design', 'Color', 'Ordered Qty', 'Unit Price', 'Total Price'];
                    $rows = DB::fetchAll(
                        "SELECT pb.bill_no, pb.bill_date, c.name AS concern, COALESCE(v.product_code, pbi.item_code) AS product_code,
                                COALESCE(v.name, pbi.item_name) AS variant_name, COALESCE(v.size, '-') AS size,
                                COALESCE(
                                    NULLIF(TRIM(pbi.design_name), ''),
                                    NULLIF(TRIM(pbi.pattern), ''),
                                    NULLIF(TRIM(pbi.specification), ''),
                                    NULLIF(TRIM(cat.style_code), ''),
                                    '-'
                                ) AS design_name,
                                COALESCE(NULLIF(TRIM(pbi.color), ''), '-') AS color,
                                pbi.qty, pbi.unit_price, pbi.total_price
                         FROM purchase_bill_items pbi
                         JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                         LEFT JOIN variants v ON pbi.variant_id = v.id
                         LEFT JOIN catalogs cat ON cat.id = COALESCE(pbi.catalog_id, v.catalog_id)
                         LEFT JOIN concerns c ON pb.concern_id = c.id
                         $w ORDER BY pb.bill_date DESC, pbi.id DESC",
                        $p
                    );
                }
                break;

            case 'fabric_rolls':
                RollRegistryService::initTable();
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    if ($concernIds) {
                        foreach ($concernIds as $concernId) {
                            RollRegistryService::ensureSpecsPopulated((int)$concernId);
                        }
                    } else {
                        RollRegistryService::ensureSpecsPopulated();
                    }
                    $grain = 'Live Snapshot per Fabric Roll Spec';
                    [$w, $p] = self::buildWhere('frs.concern_id', null, false, $startDate, $endDate, $concernIds);
                    $headers = ['Concern', 'Color', 'Design Name', 'Purchase Date', 'HSN', 'Roll Qty', 'Net Weight', 'Unit', 'Last Unit Price', 'Total Value', 'Bills Count', 'Last Bill No', 'Last Supplier'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, frs.color, frs.design_name,
                                NULLIF(frs.purchase_date, '" . \App\Services\RollRegistryService::NO_PURCHASE_DATE . "') AS purchase_date,
                                frs.hsn_code, frs.qty, frs.net_weight,
                                frs.unit, frs.last_unit_price, frs.total_value, frs.bills_count, frs.last_bill_no, frs.last_supplier_name
                         FROM fabric_roll_specs frs
                         LEFT JOIN concerns c ON frs.concern_id = c.id
                         $w ORDER BY c.name ASC, frs.design_name ASC",
                        $p
                    );
                } else {
                    $grain = 'Program Roll Allocations';
                    [$w, $p] = self::buildWhere('pr.concern_id', 'pr.created_at', true, $startDate, $endDate, $concernIds);
                    $headers = ['Program No', 'Concern', 'Roll Tag', 'Fabric Name', 'Color', 'Total Roll Qty', 'Allocated Qty', 'Remaining Qty', 'Roll Weight', 'Target Pieces', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT pp.program_no, c.name AS concern, pr.roll_piece_tag, pr.fabric_name, pr.color,
                                pr.total_roll_qty, pr.allocated_qty, (pr.total_roll_qty - pr.allocated_qty) AS remaining_qty,
                                pr.roll_weight, pr.target_pieces, pr.created_at
                         FROM program_rolls pr
                         LEFT JOIN production_programs pp ON pr.program_id = pp.id
                         LEFT JOIN concerns c ON pr.concern_id = c.id
                         $w ORDER BY pr.id DESC",
                        $p
                    );
                }
                break;

            case 'catalog_mapping':
                [$w, $p] = self::buildWhere('cat.concern_id', null, true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'Snapshot grouped by Main Category';
                    $headers = ['Concern', 'Main Category', 'Code', 'HSN Code', 'GST Rate (%)', 'Subcategories', 'Sub-Subcategories', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT COALESCE(c.name, 'Global') AS concern,
                                cat.name AS category_name,
                                COALESCE(cat.code, '') AS code,
                                COALESCE(cat.default_hsn, '') AS hsn_code,
                                COALESCE(cat.default_gst_rate, 0) AS gst_rate,
                                COUNT(DISTINCT sub.id) AS subcategories_count,
                                COUNT(DISTINCT ss.id) AS sub_subcategories_count,
                                cat.status
                         FROM categories cat
                         LEFT JOIN concerns c ON cat.concern_id = c.id
                         LEFT JOIN subcategories sub ON sub.category_id = cat.id
                         LEFT JOIN sub_subcategories ss ON ss.subcategory_id = sub.id
                         $w
                         GROUP BY cat.id, c.name, cat.name, cat.code, cat.default_hsn, cat.default_gst_rate, cat.status
                         ORDER BY cat.name ASC, concern ASC",
                        $p
                    );
                } else {
                    $grain = 'Snapshot per 3-Tier Category Hierarchy Path';
                    $headers = ['Category ID', 'Concern', 'Main Category', 'Category Code', 'Subcategory', 'Subcategory Code', 'Sub-Subcategory', 'Sub-Subcategory Code', 'HSN Code', 'GST Rate (%)', 'Complementary', 'Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT cat.id,
                                COALESCE(c.name, 'Global') AS concern,
                                cat.name AS category_name,
                                COALESCE(cat.code, '') AS category_code,
                                COALESCE(sub.name, '-') AS subcategory_name,
                                COALESCE(sub.code, '') AS subcategory_code,
                                COALESCE(ss.name, '-') AS sub_subcategory_name,
                                COALESCE(ss.code, '') AS sub_subcategory_code,
                                COALESCE(cat.default_hsn, '') AS hsn_code,
                                COALESCE(cat.default_gst_rate, 0) AS gst_rate,
                                CASE WHEN COALESCE(ss.is_complementary, sub.is_complementary, cat.is_complementary, 0) = 1 THEN 'Yes' ELSE 'No' END AS is_complementary,
                                cat.status,
                                cat.created_at
                         FROM categories cat
                         LEFT JOIN concerns c ON cat.concern_id = c.id
                         LEFT JOIN subcategories sub ON sub.category_id = cat.id
                         LEFT JOIN sub_subcategories ss ON ss.subcategory_id = sub.id
                         $w
                         ORDER BY cat.name ASC, sub.name ASC, ss.name ASC",
                        $p
                    );
                }
                break;

            case 'product_adding':
                [$w, $p] = self::buildWhere('v.concern_id', null, true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'Snapshot grouped by Catalog';
                    $headers = ['Concern', 'Catalog', 'Variants Count', 'Avg Selling Price', 'Min Price', 'Max Price'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, COALESCE(cat.name, 'Uncategorized') AS catalog_name,
                                COUNT(v.id) AS variant_count, ROUND(AVG(v.price), 2) AS avg_price,
                                MIN(v.price) AS min_price, MAX(v.price) AS max_price
                         FROM variants v
                         LEFT JOIN concerns c ON v.concern_id = c.id
                         LEFT JOIN catalogs cat ON v.catalog_id = cat.id
                         $w GROUP BY v.concern_id, COALESCE(cat.name, 'Uncategorized')
                         ORDER BY variant_count DESC",
                        $p
                    );
                } else {
                    $grain = 'Snapshot per Product Variant';
                    $headers = ['Product Code', 'Variant Name', 'Concern', 'Catalog', 'Brand', 'Size', 'Weight', 'Cost Price', 'MRP', 'Selling Price', 'Creation Date', 'Expiry Date', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT v.product_code, v.name, c.name AS concern, cat.name AS catalog_name, b.name AS brand_name,
                                v.size, v.weight, v.cost_price, v.mrp, v.price, v.creation_date, v.expiry_date, v.status
                         FROM variants v
                         LEFT JOIN concerns c ON v.concern_id = c.id
                         LEFT JOIN catalogs cat ON v.catalog_id = cat.id
                         LEFT JOIN brands b ON v.brand_id = b.id
                         $w ORDER BY v.id DESC",
                        $p
                    );
                }
                break;

            case 'catalog_program':
                [$w, $p] = self::buildWhere('pp.concern_id', 'pp.created_at', true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Production Program (pre-aggregated rolls)';
                    $headers = ['Program No', 'Program Name', 'Concern', 'Planner', 'Planned Qty', 'Rolls Count', 'Allocated Roll Qty', 'Start Date', 'Target Date', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT pp.program_no, pp.program_name, c.name AS concern, pp.planner_name, pp.planned_qty,
                                COALESCE(pr.rolls_count, 0) AS rolls_count, COALESCE(pr.allocated_qty, 0) AS allocated_qty,
                                pp.start_date, pp.target_date, pp.status
                         FROM production_programs pp
                         LEFT JOIN concerns c ON pp.concern_id = c.id
                         LEFT JOIN (
                             SELECT program_id, COUNT(*) AS rolls_count, SUM(allocated_qty) AS allocated_qty
                             FROM program_rolls GROUP BY program_id
                         ) pr ON pr.program_id = pp.id
                         $w ORDER BY pp.id DESC",
                        $p
                    );
                } elseif ($detailLevel === 'DETAILED') {
                    $grain = 'Program Roll Allocations';
                    $headers = ['Program No', 'Program Name', 'Concern', 'Planned Qty', 'Roll Tag', 'Fabric Name', 'Color', 'Allocated Qty', 'Target Pieces', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT pp.program_no, pp.program_name, c.name AS concern, pp.planned_qty,
                                pr.roll_piece_tag, pr.fabric_name, pr.color, pr.allocated_qty, pr.target_pieces, pp.status
                         FROM production_programs pp
                         LEFT JOIN program_rolls pr ON pr.program_id = pp.id
                         LEFT JOIN concerns c ON pp.concern_id = c.id
                         $w ORDER BY pp.id DESC, pr.id ASC",
                        $p
                    );
                } else {
                    $grain = 'Program Target Variant Breakdown';
                    $headers = ['Program No', 'Program Name', 'Concern', 'Catalog', 'Target Product Code', 'Target Variant', 'Size', 'Planned Qty', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT pp.program_no, pp.program_name, c.name AS concern, cat.name AS catalog_name,
                                v.product_code, v.name AS variant_name, v.size, pp.planned_qty, pp.status
                         FROM production_programs pp
                         LEFT JOIN concerns c ON pp.concern_id = c.id
                         LEFT JOIN catalogs cat ON pp.catalog_id = cat.id
                         LEFT JOIN variants v ON pp.target_variant_id = v.id
                         $w ORDER BY pp.id DESC",
                        $p
                    );
                }
                break;

            case 'cutting_wastage':
                [$w, $p] = self::buildWhere('cl.concern_id', 'cl.created_at', true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Cutting Log';
                    $headers = ['Log No', 'Batch No', 'Cutting Name', 'Concern', 'Master', 'Roll Wt (kg)', 'Consumed Qty', 'Cut Pcs', 'Wastage Qty', 'Sold Wastage', 'Cost/Pc', 'Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT cl.log_no, cl.batch_no, cl.cutting_name, c.name AS concern, COALESCE(cm.name, '') AS cutting_master_name,
                                cl.total_roll_weight, cl.consumed_qty, cl.cut_pieces, cl.wastage_qty, cl.sold_wastage_qty,
                                cl.fabric_cost_per_piece, cl.status, cl.created_at
                         FROM cutting_logs cl
                         LEFT JOIN concerns c ON cl.concern_id = c.id
                         LEFT JOIN cutting_masters cm ON cl.cutting_master_id = cm.id
                         $w ORDER BY cl.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Cutting Items';
                    $headers = ['Log No', 'Batch No', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Cut Pieces', 'Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT cl.log_no, cl.batch_no, c.name AS concern, COALESCE(v.product_code, ci.product_code) AS product_code,
                                COALESCE(v.name, ci.variant_name) AS variant_name, COALESCE(v.size, ci.size) AS size,
                                ci.cut_pieces, cl.status, ci.created_at
                         FROM cutting_items ci
                         JOIN cutting_logs cl ON ci.cutting_id = cl.id
                         LEFT JOIN variants v ON ci.variant_id = v.id
                         LEFT JOIN concerns c ON cl.concern_id = c.id
                         $w ORDER BY cl.id DESC, ci.id ASC",
                        $p
                    );
                }
                break;

            case 'cutting_outwards':
                [$w, $p] = self::buildWhere('o.concern_id', 'o.outward_date', false, $startDate, $endDate, $concernIds, 'o.production_unit_id', $unitIds, ['o.cutting_id IS NOT NULL']);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Cutting Outward (pre-aggregated items)';
                    $headers = ['Outward No', 'Date', 'Concern', 'Cutting Log', 'Boxes', 'Dispatched Qty', 'Vehicle', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT o.outward_no, o.outward_date, c.name AS concern, cl.log_no AS cutting_log,
                                o.total_boxes, COALESCE(oi.total_qty, 0) AS dispatched_qty, o.vehicle_number, o.status
                         FROM outwards o
                         LEFT JOIN cutting_logs cl ON o.cutting_id = cl.id
                         LEFT JOIN concerns c ON o.concern_id = c.id
                         LEFT JOIN (SELECT outward_id, SUM(qty) AS total_qty FROM outward_items GROUP BY outward_id) oi ON oi.outward_id = o.id
                         $w ORDER BY o.outward_date DESC, o.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Cutting Outward Items';
                    $headers = ['Outward No', 'Date', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Dispatched Qty', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT o.outward_no, o.outward_date, c.name AS concern, v.product_code, v.name AS variant_name,
                                v.size, oi.qty AS dispatched_qty, o.status
                         FROM outward_items oi
                         JOIN outwards o ON oi.outward_id = o.id
                         LEFT JOIN variants v ON oi.variant_id = v.id
                         LEFT JOIN concerns c ON o.concern_id = c.id
                         $w ORDER BY o.outward_date DESC, oi.id DESC",
                        $p
                    );
                }
                break;

            case 'stitching_wastage':
                [$w, $p] = self::buildWhere('sl.concern_id', 'sl.created_at', true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Stitching Log';
                    $headers = ['Log No', 'Batch No', 'Stitching Name', 'Concern', 'Tailor', 'Cut Pcs', 'Stitched Pcs', 'Wastage Pcs', 'Sold Wastage', 'Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT sl.log_no, sl.batch_no, sl.stitching_name, c.name AS concern, COALESCE(sm.name, '') AS tailor_name,
                                sl.cut_pieces, sl.stitched_pieces, sl.wastage_pieces, sl.sold_wastage_qty, sl.status, sl.created_at
                         FROM stitching_logs sl
                         LEFT JOIN concerns c ON sl.concern_id = c.id
                         LEFT JOIN stitching_masters sm ON sl.tailor_id = sm.id
                         $w ORDER BY sl.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Stitching Items';
                    $headers = ['Log No', 'Batch No', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Color', 'Cut Qty', 'Stitched Qty', 'Inward Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT sl.log_no, sl.batch_no, c.name AS concern, COALESCE(v.product_code, si.product_code) AS product_code,
                                COALESCE(v.name, si.variant_name) AS variant_name, COALESCE(v.size, si.size) AS size,
                                si.color, si.cut_qty, si.stitching_qty, si.inward_status, si.created_at
                         FROM stitching_items si
                         JOIN stitching_logs sl ON si.stitching_id = sl.id
                         LEFT JOIN variants v ON si.variant_id = v.id
                         LEFT JOIN concerns c ON sl.concern_id = c.id
                         $w ORDER BY sl.id DESC, si.id ASC",
                        $p
                    );
                }
                break;

            case 'qc_stocks':
                [$w, $p] = self::buildWhere('qc.concern_id', 'qc.created_at', true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per QC Inspection';
                    $headers = ['QC No', 'Batch No', 'Concern', 'Inspected', 'Passed', 'Rework', 'Rejected', 'Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT qc.qc_no, qc.batch_no, c.name AS concern, qc.inspected_qty, qc.passed_qty, qc.rework_qty, qc.rejected_qty, qc.status, qc.created_at
                         FROM qc_inspections qc LEFT JOIN concerns c ON qc.concern_id = c.id $w ORDER BY qc.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise QC Inspection Items';
                    $headers = ['QC No', 'Batch No', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Color', 'Inspected', 'Passed', 'Rework', 'Rejected', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT qc.qc_no, qc.batch_no, c.name AS concern, COALESCE(v.product_code, qci.product_code) AS product_code,
                                COALESCE(v.name, qci.variant_name) AS variant_name, COALESCE(v.size, qci.size) AS size,
                                qci.color, qci.inspected_qty, qci.passed_qty, qci.rework_qty, qci.rejected_qty, qc.status
                         FROM qc_inspection_items qci
                         JOIN qc_inspections qc ON qci.qc_id = qc.id
                         LEFT JOIN variants v ON qci.variant_id = v.id
                         LEFT JOIN concerns c ON qc.concern_id = c.id
                         $w ORDER BY qc.id DESC, qci.id ASC",
                        $p
                    );
                }
                break;

            case 'label_generation':
                [$w, $p] = self::buildWhere('lj.concern_id', 'lj.created_at', true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Label/QR Job';
                    $headers = ['Job ID', 'Concern', 'Label Type', 'Source Module', 'Item Code', 'Item Title', 'Qty', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT lj.id, c.name AS concern, lj.label_type, lj.source_module, lj.item_code, lj.item_title, lj.qty, lj.created_at
                         FROM label_jobs lj LEFT JOIN concerns c ON lj.concern_id = c.id $w ORDER BY lj.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Item-level QR/Label Rows with Variant & Dates';
                    $headers = ['Job ID', 'Concern', 'Label Type', 'Source Module', 'Product Code', 'Variant Name', 'Size', 'QR Payload', 'Qty', 'Purchased/Creation Date', 'Expiry Date', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT lj.id, c.name AS concern, lj.label_type, lj.source_module,
                                COALESCE(v.product_code, lj.item_code) AS product_code,
                                COALESCE(v.name, lj.item_title) AS variant_name,
                                COALESCE(v.size, '-') AS size,
                                lj.qr_payload, lj.qty, v.creation_date AS purchased_date, v.expiry_date, lj.created_at
                         FROM label_jobs lj
                         LEFT JOIN variants v ON lj.variant_id = v.id
                         LEFT JOIN concerns c ON lj.concern_id = c.id
                         $w ORDER BY lj.id DESC",
                        $p
                    );
                }
                break;

            case 'inward':
                [$w, $p] = self::buildWhere('i.concern_id', 'i.inward_date', false, $startDate, $endDate, $concernIds, 'i.production_unit_id', $unitIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Inward Receipt (pre-aggregated items)';
                    $headers = ['Inward No', 'GRN', 'Date', 'Concern', 'Type', 'Inwarded Qty', 'Accepted Qty', 'Rejected Qty', 'Remaining Qty', 'Vehicle', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT i.inward_no, i.grn_number, i.inward_date, c.name AS concern, i.inward_type,
                                COALESCE(agg.qty, 0) AS inwarded_qty, COALESCE(agg.accepted_qty, 0) AS accepted_qty,
                                COALESCE(agg.rejected_qty, 0) AS rejected_qty,
                                (COALESCE(agg.qty, 0) - COALESCE(agg.accepted_qty, 0) - COALESCE(agg.rejected_qty, 0)) AS remaining_qty,
                                i.vehicle_number, i.status
                         FROM inwards i
                         LEFT JOIN concerns c ON i.concern_id = c.id
                         LEFT JOIN (
                             SELECT inward_id, SUM(qty) AS qty, SUM(accepted_qty) AS accepted_qty, SUM(rejected_qty) AS rejected_qty
                             FROM inward_items GROUP BY inward_id
                         ) agg ON agg.inward_id = i.id
                         $w ORDER BY i.inward_date DESC, i.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Inward Receipt Items';
                    $headers = ['Inward No', 'GRN', 'Date', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Inwarded Qty', 'Accepted Qty', 'Rejected Qty', 'Remaining Qty', 'Unit Cost', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT i.inward_no, i.grn_number, i.inward_date, c.name AS concern, v.product_code, v.name AS variant_name,
                                v.size, ii.qty AS inwarded_qty, ii.accepted_qty, ii.rejected_qty,
                                (ii.qty - ii.accepted_qty - ii.rejected_qty) AS remaining_qty, ii.unit_cost, i.status
                         FROM inward_items ii
                         JOIN inwards i ON ii.inward_id = i.id
                         LEFT JOIN variants v ON ii.variant_id = v.id
                         LEFT JOIN concerns c ON i.concern_id = c.id
                         $w ORDER BY i.inward_date DESC, ii.id DESC",
                        $p
                    );
                }
                break;

            case 'stocks':
                $extraStockConds = ['s.qty > 0'];
                $extraStockParams = [];
                if (!empty($stockFilters['category_id'])) {
                    $extraStockConds[] = 'COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0)) = ?';
                    $extraStockParams[] = (int)$stockFilters['category_id'];
                }
                if (!empty($stockFilters['subcategory_id'])) {
                    $extraStockConds[] = 'COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0)) = ?';
                    $extraStockParams[] = (int)$stockFilters['subcategory_id'];
                }
                if (!empty($stockFilters['sub_sub_category_id'])) {
                    $extraStockConds[] = 'COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0)) = ?';
                    $extraStockParams[] = (int)$stockFilters['sub_sub_category_id'];
                }
                if (!empty($stockFilters['variant_id'])) {
                    $extraStockConds[] = 's.variant_id = ?';
                    $extraStockParams[] = (int)$stockFilters['variant_id'];
                }
                [$w, $p] = self::buildWhere('s.concern_id', null, true, $startDate, $endDate, $concernIds, 'location', $unitIds, $extraStockConds);
                $p = array_merge($p, $extraStockParams);
                $stockJoins = "
                         JOIN variants v ON s.variant_id = v.id
                         LEFT JOIN catalogs cat ON v.catalog_id = cat.id
                         LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
                         LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
                         LEFT JOIN categories c_cat ON c_cat.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
                         LEFT JOIN concerns c ON s.concern_id = c.id";
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'Live Snapshot grouped by Concern';
                    $headers = ['Concern', 'Variant SKUs', 'On-Hand Qty', 'Stock Valuation'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, COUNT(DISTINCT s.variant_id) AS sku_count,
                                SUM(s.qty) AS on_hand_qty, ROUND(SUM(s.qty * v.price), 2) AS stock_value
                         FROM stocks s
                         $stockJoins
                         $w GROUP BY s.concern_id ORDER BY c.name ASC",
                        $p
                    );
                } else {
                    $grain = 'Live Snapshot per Variant';
                    $rawRows = DB::fetchAll(
                        "SELECT v.product_code, v.name AS variant_name, cat.name AS catalog_name,
                                c_cat.name AS category_name, sub.name AS subcategory_name, ssc.name AS sub_subcategory_name,
                                b.name AS brand_name, v.size, v.attributes AS variant_attributes,
                                COALESCE(v.creation_date, '') AS purchase_date,
                                COALESCE(v.expiry_date, '') AS expiry_date,
                                c.name AS concern, s.qty AS on_hand_qty, v.cost_price, v.price, v.mrp,
                                ROUND(s.qty * v.price, 2) AS stock_value, s.updated_at
                         FROM stocks s
                         $stockJoins
                         LEFT JOIN brands b ON v.brand_id = b.id
                         $w ORDER BY c.name ASC, v.name ASC",
                        $p
                    );
                    $attrMaps = [];
                    $attrColsSet = [];
                    foreach ($rawRows as $idx => $r) {
                        $m = \App\Controllers\StockController::extractVariantAttributeMap(
                            $r['size'] ?? '',
                            $r['variant_attributes'] ?? ''
                        );
                        unset($m['Size']);
                        $attrMaps[$idx] = $m;
                        foreach (array_keys($m) as $colLabel) {
                            $attrColsSet[$colLabel] = true;
                        }
                    }
                    $orderedAttrCols = [];
                    if (isset($attrColsSet['Color'])) {
                        $orderedAttrCols[] = 'Color';
                        unset($attrColsSet['Color']);
                    }
                    $extraCols = array_keys($attrColsSet);
                    sort($extraCols, SORT_NATURAL | SORT_FLAG_CASE);
                    $orderedAttrCols = array_merge($orderedAttrCols, $extraCols);
                    $headers = array_merge(
                        ['Product Code', 'Variant Name', 'Catalog', 'Category', 'Sub Category', 'Sub-Sub Category', 'Brand', 'Size'],
                        $orderedAttrCols,
                        ['Purchase Date', 'Expiry Date', 'Concern', 'On-Hand Qty', 'Cost Price', 'Selling Price', 'MRP', 'Selling Valuation', 'Updated At']
                    );
                    $rows = [];
                    foreach ($rawRows as $idx => $r) {
                        $m = $attrMaps[$idx] ?? [];
                        $rowOut = [
                            'product_code' => $r['product_code'],
                            'variant_name' => $r['variant_name'],
                            'catalog_name' => $r['catalog_name'],
                            'category_name' => $r['category_name'],
                            'subcategory_name' => $r['subcategory_name'],
                            'sub_subcategory_name' => $r['sub_subcategory_name'],
                            'brand_name' => $r['brand_name'],
                            'size' => $r['size'],
                        ];
                        foreach ($orderedAttrCols as $colIdx => $colLabel) {
                            $rowOut['attr_' . $colIdx] = $m[$colLabel] ?? '-';
                        }
                        $rowOut['purchase_date'] = $r['purchase_date'];
                        $rowOut['expiry_date'] = $r['expiry_date'];
                        $rowOut['concern'] = $r['concern'];
                        $rowOut['on_hand_qty'] = $r['on_hand_qty'];
                        $rowOut['cost_price'] = $r['cost_price'];
                        $rowOut['price'] = $r['price'];
                        $rowOut['mrp'] = $r['mrp'];
                        $rowOut['stock_value'] = $r['stock_value'];
                        $rowOut['updated_at'] = $r['updated_at'];
                        $rows[] = $rowOut;
                    }
                }
                break;

            case 'stock_ledger':
                [$w, $p] = self::buildWhere('sl.concern_id', 'sl.created_at', true, $startDate, $endDate, $concernIds, 'location', $unitIds, $staffExtra('sl.created_by'));
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'Aggregated Movements by Reference Module';
                    $headers = ['Concern', 'Ref Module', 'Entries', 'Total Qty In', 'Total Qty Out', 'Net Change'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, sl.ref_module, COUNT(*) AS entries,
                                SUM(sl.qty_in) AS total_in, SUM(sl.qty_out) AS total_out, SUM(sl.qty_in - sl.qty_out) AS net_change
                         FROM stock_ledger sl LEFT JOIN concerns c ON sl.concern_id = c.id
                         $w GROUP BY sl.concern_id, sl.ref_module ORDER BY c.name ASC, sl.ref_module ASC",
                        $p
                    );
                } else {
                    $grain = 'One row per Stock Ledger Entry';
                    $headers = ['Date', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Qty In', 'Qty Out', 'Unit Cost', 'Selling Price', 'Ref Module', 'Ref ID', 'Note'];
                    $rows = DB::fetchAll(
                        "SELECT sl.created_at, c.name AS concern, v.product_code, v.name AS variant_name, v.size,
                                sl.qty_in, sl.qty_out, sl.unit_cost, sl.selling_price, sl.ref_module, sl.ref_id, sl.note
                         FROM stock_ledger sl
                         LEFT JOIN variants v ON sl.variant_id = v.id
                         LEFT JOIN concerns c ON sl.concern_id = c.id
                         $w ORDER BY sl.id DESC",
                        $p
                    );
                }
                break;

            case 'stock_opening_closing':
                $hasStart = trim($startDate) !== '';
                $hasEnd = trim($endDate) !== '';
                $startDt = $hasStart ? ($startDate . ' 00:00:00') : '';
                $endDt = $hasEnd ? ($endDate . ' 23:59:59') : date('Y-m-d 23:59:59');

                $extraConds = [];
                $extraParams = [];
                if (!empty($stockFilters['category_id'])) {
                    $extraConds[] = 'COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0)) = ?';
                    $extraParams[] = (int)$stockFilters['category_id'];
                }
                if (!empty($stockFilters['subcategory_id'])) {
                    $extraConds[] = 'COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0)) = ?';
                    $extraParams[] = (int)$stockFilters['subcategory_id'];
                }
                if (!empty($stockFilters['sub_sub_category_id'])) {
                    $extraConds[] = 'COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0)) = ?';
                    $extraParams[] = (int)$stockFilters['sub_sub_category_id'];
                }
                if (!empty($stockFilters['variant_id'])) {
                    $extraConds[] = 'sl.variant_id = ?';
                    $extraParams[] = (int)$stockFilters['variant_id'];
                }
                $extraConds[] = "COALESCE(sl.location, '') NOT LIKE 'IN_TRANSIT:%'";
                [$w, $wParams] = self::buildWhere('sl.concern_id', null, true, '', '', $concernIds, 'location', $unitIds, $extraConds);

                $billingRefs = "('Billing', 'Billing Edit Reversal', 'Billing Void Reversal')";
                $productAddingRefs = "('Purchase Inward Item', 'Product Adding', 'Stock Details Edit')";
                $ocJoins = "
                         JOIN variants v ON sl.variant_id = v.id
                         LEFT JOIN catalogs cat ON v.catalog_id = cat.id
                         LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
                         LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
                         LEFT JOIN categories c_cat ON c_cat.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
                         LEFT JOIN concerns c ON sl.concern_id = c.id";

                $baseConds = $extraConds;
                $baseParams = array_merge($wParams, $extraParams);

                // 1. Opening balance per concern strictly before startDate
                $openingByConcern = [];
                if ($hasStart) {
                    $openW = ($w !== '' ? ($w . ' AND ') : 'WHERE ') . 'sl.created_at < ?';
                    $openRows = DB::fetchAll(
                        "SELECT sl.concern_id,
                                c.name AS concern,
                                COALESCE(SUM(sl.qty_in - sl.qty_out), 0) AS opening_qty,
                                COALESCE(SUM((sl.qty_in - sl.qty_out) * COALESCE(NULLIF(v.cost_price, 0), v.price, 0)), 0) AS opening_cost_value,
                                COALESCE(SUM((sl.qty_in - sl.qty_out) * COALESCE(v.price, 0)), 0) AS opening_selling_value
                         FROM stock_ledger sl
                         $ocJoins
                         $openW
                         GROUP BY sl.concern_id, c.name",
                        array_merge($baseParams, [$startDt])
                    );
                    foreach ($openRows as $or) {
                        $openingByConcern[(int)$or['concern_id']] = [
                            'concern'               => (string)($or['concern'] ?? ''),
                            'qty'                   => (float)$or['opening_qty'],
                            'cost_value'            => (float)$or['opening_cost_value'],
                            'selling_value'         => (float)$or['opening_selling_value'],
                        ];
                    }
                }

                // 2. Date-wise movements within [startDate, endDate]
                $dailyWhereParts = [];
                $dailyParams = $baseParams;
                if ($hasStart) {
                    $dailyWhereParts[] = 'sl.created_at >= ?';
                    $dailyParams[] = $startDt;
                }
                if ($hasEnd) {
                    $dailyWhereParts[] = 'sl.created_at <= ?';
                    $dailyParams[] = $endDt;
                }
                $dailyW = $w;
                if (!empty($dailyWhereParts)) {
                    $dailyW = ($dailyW !== '' ? ($dailyW . ' AND ') : 'WHERE ') . implode(' AND ', $dailyWhereParts);
                }

                $dailyRows = DB::fetchAll(
                    "SELECT sl.concern_id,
                            c.name AS concern,
                            DATE(sl.created_at) AS tx_date,
                            COALESCE(SUM(CASE WHEN COALESCE(sl.ref_module, '') IN {$productAddingRefs} THEN sl.qty_in ELSE 0 END), 0) AS added_stock,
                            COALESCE(SUM(CASE WHEN COALESCE(sl.ref_module, '') NOT IN {$billingRefs} AND COALESCE(sl.ref_module, '') NOT IN {$productAddingRefs} THEN sl.qty_in ELSE 0 END), 0) AS inward_items,
                            COALESCE(SUM(CASE WHEN COALESCE(sl.ref_module, '') IN {$billingRefs} THEN (sl.qty_out - sl.qty_in) ELSE 0 END), 0) AS billed_items,
                            COALESCE(SUM(CASE WHEN COALESCE(sl.ref_module, '') NOT IN {$billingRefs} AND COALESCE(sl.ref_module, '') NOT IN {$productAddingRefs} THEN sl.qty_out ELSE 0 END), 0) AS outward_items,
                            COALESCE(SUM(CASE WHEN COALESCE(sl.ref_module, '') IN {$productAddingRefs} THEN sl.qty_out ELSE 0 END), 0) AS added_out,
                            COALESCE(SUM((sl.qty_in - sl.qty_out) * COALESCE(NULLIF(v.cost_price, 0), v.price, 0)), 0) AS net_cost_value,
                            COALESCE(SUM((sl.qty_in - sl.qty_out) * COALESCE(v.price, 0)), 0) AS net_selling_value
                     FROM stock_ledger sl
                     $ocJoins
                     $dailyW
                     GROUP BY sl.concern_id, c.name, DATE(sl.created_at)
                     ORDER BY c.name ASC, tx_date ASC",
                    $dailyParams
                );

                $grain = 'Date-wise Stock Opening & Closing Count';
                $headers = [
                    'Date', 'Concern', 'Opening Stock', 'Added Stock', 'Inward Items', 'Billed Items',
                    'Outward Items', 'Net Change', 'Closing Stock',
                    'Opening Cost Value', 'Closing Cost Value', 'Closing Selling Value'
                ];

                $running = $openingByConcern;
                $rows = [];
                foreach ($dailyRows as $dr) {
                    $cidKey = (int)$dr['concern_id'];
                    if (!isset($running[$cidKey])) {
                        $running[$cidKey] = [
                            'concern'       => (string)($dr['concern'] ?? ''),
                            'qty'           => 0.0,
                            'cost_value'    => 0.0,
                            'selling_value' => 0.0,
                        ];
                    }
                    $openQty = $running[$cidKey]['qty'];
                    $openCost = $running[$cidKey]['cost_value'];
                    $openSell = $running[$cidKey]['selling_value'];

                    $addedStock = (float)$dr['added_stock'];
                    $inItems = (float)$dr['inward_items'];
                    $billedItems = (float)$dr['billed_items'];
                    $outItems = (float)$dr['outward_items'] + (float)$dr['added_out'];
                    $netChange = $addedStock + $inItems - $billedItems - $outItems;
                    $closeQty = $openQty + $netChange;

                    $closeCost = $openCost + (float)$dr['net_cost_value'];
                    $closeSell = $openSell + (float)$dr['net_selling_value'];

                    $running[$cidKey]['qty'] = $closeQty;
                    $running[$cidKey]['cost_value'] = $closeCost;
                    $running[$cidKey]['selling_value'] = $closeSell;

                    $rows[] = [
                        'date'                  => (string)$dr['tx_date'],
                        'concern'               => (string)($dr['concern'] ?? ''),
                        'opening_stock'         => number_format($openQty, 2, '.', ''),
                        'added_stock'           => number_format($addedStock, 2, '.', ''),
                        'inward_items'          => number_format($inItems, 2, '.', ''),
                        'billed_items'          => number_format($billedItems, 2, '.', ''),
                        'outward_items'         => number_format($outItems, 2, '.', ''),
                        'net_change'            => number_format($netChange, 2, '.', ''),
                        'closing_stock'         => number_format($closeQty, 2, '.', ''),
                        'opening_cost_value'    => number_format($openCost, 2, '.', ''),
                        'closing_cost_value'    => number_format($closeCost, 2, '.', ''),
                        'closing_selling_value' => number_format($closeSell, 2, '.', ''),
                    ];
                }
                break;

            case 'concern_damage':
                [$w, $p] = self::buildWhere('cd.concern_id', 'cd.created_at', true, $startDate, $endDate, $concernIds, null, [], ["cd.source_scope = 'CONCERN'"]);
                $grain = ($detailLevel === 'SUMMARY') ? 'One row per Concern Damage Record' : 'Variant-wise Concern Damage';
                $headers = ['Damage No', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Damaged Qty', 'Severity', 'Status', 'Loss Amount', 'Reason', 'Created At'];
                $rows = DB::fetchAll(
                    "SELECT cd.damage_no, c.name AS concern, v.product_code, v.name AS variant_name, v.size,
                            cd.qty, cd.severity, cd.status, cd.loss_amount, cd.reason, cd.created_at
                     FROM damages cd
                     LEFT JOIN concerns c ON cd.concern_id = c.id
                     LEFT JOIN variants v ON cd.variant_id = v.id
                     $w ORDER BY cd.id DESC",
                    $p
                );
                break;

            case 'purchase_damage':
                [$wQ, $pQ] = self::buildWhere('q.concern_id', 'q.created_at', true, $startDate, $endDate, $concernIds, null, [], ["q.status != 'Deleted'"]);
                [$wPd, $pPd] = self::buildWhere('pd.concern_id', 'pd.created_at', true, $startDate, $endDate, $concernIds);
                $grain = ($detailLevel === 'SUMMARY') ? 'One row per Purchase Damage' : 'Variant-wise Purchase Damage';
                $headers = ['Damage No', 'Concern', 'Supplier', 'Product Code', 'Variant / Item Name', 'Size / Type', 'Damaged Qty', 'Reason', 'Action / Status', 'Created At'];
                $rows = DB::fetchAll(
                    "SELECT * FROM (
                        SELECT q.damage_no COLLATE utf8mb4_unicode_ci AS damage_no,
                               c.name COLLATE utf8mb4_unicode_ci AS concern,
                               q.supplier_name COLLATE utf8mb4_unicode_ci AS supplier,
                               q.item_code COLLATE utf8mb4_unicode_ci AS product_code,
                               q.item_name COLLATE utf8mb4_unicode_ci AS variant_name,
                               COALESCE(q.tag_code, q.item_type, '') COLLATE utf8mb4_unicode_ci AS size,
                               q.qty,
                               q.reason COLLATE utf8mb4_unicode_ci AS reason,
                               q.status COLLATE utf8mb4_unicode_ci AS action_taken,
                               q.created_at
                        FROM purchase_damage_quarantine q
                        LEFT JOIN concerns c ON q.concern_id = c.id
                        $wQ
                        UNION ALL
                        SELECT pd.damage_no COLLATE utf8mb4_unicode_ci AS damage_no,
                               c.name COLLATE utf8mb4_unicode_ci AS concern,
                               s.name COLLATE utf8mb4_unicode_ci AS supplier,
                               v.product_code COLLATE utf8mb4_unicode_ci AS product_code,
                               v.name COLLATE utf8mb4_unicode_ci AS variant_name,
                               v.size COLLATE utf8mb4_unicode_ci AS size,
                               pd.qty,
                               pd.reason COLLATE utf8mb4_unicode_ci AS reason,
                               pd.action_taken COLLATE utf8mb4_unicode_ci AS action_taken,
                               pd.created_at
                        FROM purchase_damages pd
                        LEFT JOIN concerns c ON pd.concern_id = c.id
                        LEFT JOIN suppliers s ON pd.supplier_id = s.id
                        LEFT JOIN variants v ON pd.variant_id = v.id
                        $wPd
                    ) combined_damages
                    ORDER BY created_at DESC",
                    array_merge($pQ, $pPd)
                );
                break;

            case 'return_exchange':
                [$w, $p] = self::buildWhere('re.concern_id', 're.return_date', false, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Return/Exchange Header';
                    $headers = ['Return No', 'Date', 'Concern', 'Type', 'Returned Qty', 'Exchange Qty', 'Reason', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT re.return_no, re.return_date, c.name AS concern, re.type, re.returned_qty, re.exchange_qty, re.reason, re.created_at
                         FROM returns_exchanges re LEFT JOIN concerns c ON re.concern_id = c.id $w ORDER BY re.return_date DESC, re.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Return & Exchange Items';
                    $headers = ['Return No', 'Date', 'Concern', 'Direction', 'Product Code', 'Variant Name', 'Size', 'Qty', 'Unit Price', 'Total Amount', 'Condition', 'Restock Action'];
                    $rows = DB::fetchAll(
                        "SELECT re.return_no, re.return_date, c.name AS concern, rei.direction, v.product_code, v.name AS variant_name,
                                v.size, rei.qty, rei.unit_price, rei.total_amount, rei.condition_state, rei.restock_action
                         FROM return_exchange_items rei
                         JOIN returns_exchanges re ON rei.return_id = re.id
                         LEFT JOIN variants v ON rei.variant_id = v.id
                         LEFT JOIN concerns c ON re.concern_id = c.id
                         $w ORDER BY re.return_date DESC, rei.id DESC",
                        $p
                    );
                }
                break;

            case 'billing':
            case 'direct_billing':
                $isDirect = ($key === 'direct_billing') ? 1 : 0;
                [$w, $p] = self::buildWhere(
                    'si.concern_id',
                    'si.invoice_date',
                    false,
                    $startDate,
                    $endDate,
                    $concernIds,
                    null,
                    [],
                    array_merge(["si.is_direct_bill = $isDirect", 'si.voided_at IS NULL'], $staffExtra('si.created_by'))
                );
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Invoice (pre-aggregated sold qty)';
                    $headers = ['Invoice No', 'Date', 'Concern', 'Bill Type', 'Channel', 'Payment Method', 'Sold Qty', 'Subtotal', 'Discount', 'Tax', 'Net Amount', 'Paid Amount'];
                    $rows = DB::fetchAll(
                        "SELECT si.invoice_no, si.invoice_date, c.name AS concern,
                                IF(si.is_direct_bill = 1, 'DIRECT', 'STANDARD') AS invoice_type,
                                si.customer_channel, si.payment_method, COALESCE(agg.sold_qty, 0) AS sold_qty,
                                si.total_amount, si.discount_amount, si.tax_amount, si.net_amount, si.paid_amount
                         FROM sales_invoices si
                         LEFT JOIN concerns c ON si.concern_id = c.id
                         LEFT JOIN (SELECT sales_invoice_id, SUM(qty) AS sold_qty FROM sales_invoice_items GROUP BY sales_invoice_id) agg ON agg.sales_invoice_id = si.id
                         $w ORDER BY si.invoice_date DESC, si.id DESC",
                        $p
                    );
                } elseif ($detailLevel === 'DETAILED') {
                    $grain = 'One row per Invoice Line Item';
                    $headers = ['Invoice No', 'Date', 'Concern', 'Channel', 'Product Code', 'Variant Name', 'Size', 'Sold Qty', 'Unit Price', 'GST Amount', 'Total Price'];
                    $rows = DB::fetchAll(
                        "SELECT si.invoice_no, si.invoice_date, c.name AS concern, si.customer_channel,
                                v.product_code, v.name AS variant_name, v.size, sii.qty AS sold_qty,
                                sii.unit_price, sii.gst_amount, sii.total_price
                         FROM sales_invoice_items sii
                         JOIN sales_invoices si ON sii.sales_invoice_id = si.id
                         LEFT JOIN variants v ON sii.variant_id = v.id
                         LEFT JOIN concerns c ON si.concern_id = c.id
                         $w ORDER BY si.invoice_date DESC, sii.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Sold Quantities';
                    $headers = ['Concern', 'Product Code', 'Variant Name', 'Size', 'Sold Qty', 'Total Tax', 'Total Sales'];
                    $rows = DB::fetchAll(
                        "SELECT c.name AS concern, v.product_code, v.name AS variant_name, v.size,
                                SUM(sii.qty) AS sold_qty, SUM(sii.gst_amount) AS total_tax, SUM(sii.total_price) AS total_sales
                         FROM sales_invoice_items sii
                         JOIN sales_invoices si ON sii.sales_invoice_id = si.id
                         LEFT JOIN variants v ON sii.variant_id = v.id
                         LEFT JOIN concerns c ON si.concern_id = c.id
                         $w GROUP BY si.concern_id, v.id, v.product_code, v.name, v.size
                         ORDER BY sold_qty DESC",
                        $p
                    );
                }
                break;

            case 'profit_loss':
                $profitLossDataset = self::fetchProfitLossDataset(
                    $startDate,
                    $endDate,
                    $concernIds,
                    'DETAILED',
                    !empty($stockFilters['include_unsold_stock']),
                    !empty($stockFilters['pnl_only_costed'])
                );
                $grain = $profitLossDataset['grain'];
                $headers = $profitLossDataset['headers'];
                $rows = $profitLossDataset['rows'];
                $datasetNote = $profitLossDataset['note'] ?? '';
                break;

            case 'coupons':
                CouponService::ensureSchema();
                [$w, $p] = self::buildWhere('pc.concern_id', 'pc.created_at', true, $startDate, $endDate, $concernIds);
                $grain = 'One row per Coupon';
                $headers = ['Coupon Code', 'Title', 'Concern', 'Discount Type', 'Discount Value', 'Min Redemption', 'Max Uses', 'Used Count', 'Expires At', 'Status', 'Created At'];
                $rows = DB::fetchAll(
                    "SELECT pc.code, pc.title, c.name AS concern, pc.discount_type, pc.discount_value, pc.min_redemption_amount, pc.max_uses, pc.used_count, pc.expires_at, pc.status, pc.created_at
                     FROM pos_coupons pc LEFT JOIN concerns c ON pc.concern_id = c.id $w ORDER BY pc.id DESC",
                    $p
                );
                break;

            case 'request':
                [$w, $p] = self::buildWhere('psr.concern_id', 'psr.created_at', true, $startDate, $endDate, $concernIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Stock Request';
                    $headers = ['Request No', 'Concern', 'Type', 'Requested Qty', 'Dispatched Qty', 'In Transit', 'Received Qty', 'Shortage Qty', 'Remaining Qty', 'Status', 'Created At'];
                    $rows = DB::fetchAll(
                        "SELECT psr.request_no, c.name AS concern, psr.request_type, psr.requested_qty, psr.dispatched_qty,
                                psr.in_transit_qty, psr.received_qty, psr.shortage_qty,
                                GREATEST(0, psr.requested_qty - psr.received_qty) AS remaining_qty,
                                psr.status, psr.created_at
                         FROM production_stock_requests psr LEFT JOIN concerns c ON psr.concern_id = c.id $w ORDER BY psr.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Stock Request Items';
                    $headers = ['Request No', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Requested Qty', 'Dispatched Qty', 'Received Qty', 'Shortage Qty', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT psr.request_no, c.name AS concern, v.product_code, v.name AS variant_name, v.size,
                                psri.requested_qty, psri.dispatched_qty, psri.received_qty, psri.shortage_qty, psri.status
                         FROM production_stock_request_items psri
                         JOIN production_stock_requests psr ON psri.request_id = psr.id
                         LEFT JOIN variants v ON psri.variant_id = v.id
                         LEFT JOIN concerns c ON psr.concern_id = c.id
                         $w ORDER BY psr.id DESC, psri.id ASC",
                        $p
                    );
                }
                break;

            case 'outward':
                [$w, $p] = self::buildWhere('o.concern_id', 'o.outward_date', false, $startDate, $endDate, $concernIds, 'o.production_unit_id', $unitIds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);
                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Outward Dispatch (pre-aggregated items)';
                    $headers = ['Outward No', 'Date', 'Concern', 'Transfer Type', 'Boxes', 'Dispatched Qty', 'Vehicle', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT o.outward_no, o.outward_date, c.name AS concern, o.transfer_type, o.total_boxes,
                                COALESCE(agg.dispatched_qty, 0) AS dispatched_qty, o.vehicle_number, o.status
                         FROM outwards o
                         LEFT JOIN concerns c ON o.concern_id = c.id
                         LEFT JOIN (SELECT outward_id, SUM(qty) AS dispatched_qty FROM outward_items GROUP BY outward_id) agg ON agg.outward_id = o.id
                         $w ORDER BY o.outward_date DESC, o.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Outward Items';
                    $headers = ['Outward No', 'Date', 'Concern', 'Product Code', 'Variant Name', 'Size', 'Dispatched Qty', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT o.outward_no, o.outward_date, c.name AS concern, v.product_code, v.name AS variant_name, v.size,
                                oi.qty AS dispatched_qty, o.status
                         FROM outward_items oi
                         JOIN outwards o ON oi.outward_id = o.id
                         LEFT JOIN variants v ON oi.variant_id = v.id
                         LEFT JOIN concerns c ON o.concern_id = c.id
                         $w ORDER BY o.outward_date DESC, oi.id DESC",
                        $p
                    );
                }
                break;

            case 'outward_vs_inward':
                $conds = ["DATE(COALESCE(o.outward_date, o.created_at)) BETWEEN ? AND ?"];
                $p = [$startDate, $endDate];
                if (!empty($concernIds)) {
                    $cPh = implode(',', array_fill(0, count($concernIds), '?'));
                    $conds[] = "(o.concern_id IN ($cPh) OR o.destination_concern_id IN ($cPh))";
                    foreach ($concernIds as $cidVal) {
                        $p[] = (int)$cidVal;
                    }
                    foreach ($concernIds as $cidVal) {
                        $p[] = (int)$cidVal;
                    }
                }
                if (!empty($unitIds)) {
                    $uPh = implode(',', array_fill(0, count($unitIds), '?'));
                    $conds[] = "o.production_unit_id IN ($uPh)";
                    foreach ($unitIds as $uidVal) {
                        $p[] = (int)$uidVal;
                    }
                }
                $wOvi = 'WHERE ' . implode(' AND ', $conds);
                $hasStockFilter = !empty($stockFilters['category_id']) || !empty($stockFilters['subcategory_id']) || !empty($stockFilters['sub_sub_category_id']) || !empty($stockFilters['variant_id']);

                if ($detailLevel === 'SUMMARY' && !$hasStockFilter) {
                    $grain = 'One row per Outward Consignment (Outward vs Inward Reconciliation)';
                    $headers = [
                        'Outward No', 'Outward Date', 'Outward Type', 'Source Concern', 'Destination Concern',
                        'Batch / Program', 'Inward GRN / Ref', 'Last Inward Date',
                        'Outward Qty', 'Credited Qty', 'Inward Damaged Qty', 'Pending / Left Qty',
                        'Match %', 'Status', 'Vehicle No', 'Dispatched By'
                    ];
                    $summaryRows = DB::fetchAll(
                        "SELECT o.id, o.outward_no, COALESCE(o.outward_date, DATE(o.created_at)) AS outward_date,
                                COALESCE(o.cutting_id, 0) AS cutting_id,
                                COALESCE(o.damage_transfer, 0) AS damage_transfer,
                                COALESCE(NULLIF(src_con.name, ''), '—') AS source_concern,
                                COALESCE(NULLIF(dest_con.name, ''), NULLIF(o.warehouse_name, ''), '—') AS dest_concern,
                                COALESCE(NULLIF(b.batch_no, ''), NULLIF(cl_src.batch_no, ''), NULLIF(pp.program_no, ''), '—') AS batch_ref,
                                COALESCE(NULLIF((SELECT SUM(oi.qty) FROM outward_items oi WHERE oi.outward_id = o.id), 0),
                                         NULLIF(pob_agg.pieces_count, 0),
                                         NULLIF(b.batch_qty, 0),
                                         NULLIF(cl_src.cut_pieces, 0),
                                         NULLIF(oai_agg.asset_count, 0), 0) AS outward_qty,
                                COALESCE(oai_agg.asset_count, 0) AS asset_count,
                                COALESCE(inw_agg.accepted_qty, cl_dst_agg.cut_pieces, oai_agg.asset_received_count, 0) AS credited_qty,
                                COALESCE(inw_agg.rejected_qty, 0) AS damaged_qty,
                                COALESCE(NULLIF(inw_agg.grn_refs, ''), NULLIF(cl_dst_agg.log_nos, ''), '') AS inward_refs,
                                COALESCE(inw_agg.last_inward_date, cl_dst_agg.last_date, oai_agg.last_asset_date, '') AS last_inward_date,
                                COALESCE(NULLIF(o.vehicle_number, ''), '—') AS vehicle_number,
                                COALESCE(NULLIF(o.dispatched_by_name, ''), '—') AS dispatched_by_name
                         FROM outwards o
                         LEFT JOIN concerns src_con ON o.concern_id = src_con.id
                         LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
                         LEFT JOIN (
                             SELECT outward_id, MIN(batch_id) AS batch_id, SUM(pieces_count) AS pieces_count
                             FROM production_outward_batches GROUP BY outward_id
                         ) pob_agg ON pob_agg.outward_id = o.id
                         LEFT JOIN batches b ON pob_agg.batch_id = b.id
                         LEFT JOIN production_programs pp ON b.program_id = pp.id
                         LEFT JOIN cutting_logs cl_src ON o.cutting_id = cl_src.id
                         LEFT JOIN (
                             SELECT inw.outward_id,
                                    GROUP_CONCAT(DISTINCT COALESCE(NULLIF(inw.grn_number, ''), inw.inward_no) ORDER BY inw.id SEPARATOR ', ') AS grn_refs,
                                    MAX(inw.inward_date) AS last_inward_date,
                                    COALESCE(SUM(ii.accepted_qty), 0) AS accepted_qty,
                                    COALESCE(SUM(ii.rejected_qty), 0) AS rejected_qty
                             FROM inwards inw
                             LEFT JOIN inward_items ii ON ii.inward_id = inw.id
                             WHERE inw.outward_id IS NOT NULL
                             GROUP BY inw.outward_id
                         ) inw_agg ON inw_agg.outward_id = o.id
                         LEFT JOIN (
                             SELECT inward_source_outward_id,
                                    GROUP_CONCAT(DISTINCT log_no ORDER BY id SEPARATOR ', ') AS log_nos,
                                    SUM(cut_pieces) AS cut_pieces,
                                    MAX(DATE(created_at)) AS last_date
                             FROM cutting_logs
                             WHERE inward_source_outward_id IS NOT NULL
                             GROUP BY inward_source_outward_id
                         ) cl_dst_agg ON cl_dst_agg.inward_source_outward_id = o.id
                         LEFT JOIN (
                             SELECT oai.outward_id,
                                    COUNT(*) AS asset_count,
                                    COUNT(iai.id) AS asset_received_count,
                                    MAX(inw_a.inward_date) AS last_asset_date
                             FROM outward_asset_items oai
                             LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                             LEFT JOIN inwards inw_a ON iai.inward_id = inw_a.id
                             GROUP BY oai.outward_id
                         ) oai_agg ON oai_agg.outward_id = o.id
                         $wOvi
                         ORDER BY COALESCE(o.outward_date, DATE(o.created_at)) DESC, o.id DESC",
                        $p
                    );
                    foreach ($summaryRows as $sr) {
                        $outQty = (int)$sr['outward_qty'];
                        $credQty = (int)$sr['credited_qty'];
                        $dmgQty = (int)$sr['damaged_qty'];
                        $leftQty = max(0, $outQty - $credQty - $dmgQty);
                        $isDmg = (int)$sr['damage_transfer'] === 1;
                        $typeLabel = (int)$sr['cutting_id'] > 0
                            ? 'Cutting Outward'
                            : ($isDmg ? 'Damage Outward' : ((int)$sr['asset_count'] > 0 ? 'Asset Outward' : 'Normal Outward'));
                        $matchedNum = $isDmg ? $dmgQty : $credQty;
                        $matchPct = $outQty > 0 ? round(($matchedNum / $outQty) * 100, 1) . '%' : '0%';
                        if ($outQty > 0 && $leftQty === 0) {
                            $statusLabel = ($dmgQty > 0 && $credQty === 0) ? 'Damaged' : 'Matched';
                        } elseif ($credQty > 0 || $dmgQty > 0) {
                            $statusLabel = 'Partial';
                        } else {
                            $statusLabel = 'Pending';
                        }
                        $rows[] = [
                            $sr['outward_no'],
                            $sr['outward_date'],
                            $typeLabel,
                            $sr['source_concern'],
                            $sr['dest_concern'],
                            $sr['batch_ref'],
                            $sr['inward_refs'] !== '' ? $sr['inward_refs'] : '—',
                            $sr['last_inward_date'] !== '' ? $sr['last_inward_date'] : '—',
                            $outQty,
                            $credQty,
                            $dmgQty,
                            $leftQty,
                            $matchPct,
                            $statusLabel,
                            $sr['vehicle_number'],
                            $sr['dispatched_by_name'],
                        ];
                    }
                } else {
                    $grain = 'One row per Variant / Item inside each Outward (Outward vs Inward Reconciliation)';
                    $headers = [
                        'Outward No', 'Outward Date', 'Outward Type', 'Source Concern', 'Destination Concern',
                        'Inward GRN / Ref', 'Product / Asset Name', 'Product / Asset Code', 'Category',
                        'Size', 'Color', 'Outward Qty', 'Credited Qty', 'Inward Damaged Qty',
                        'Pending / Left Qty', 'Item Status'
                    ];
                    $outwardList = DB::fetchAll(
                        "SELECT o.id, o.outward_no, COALESCE(o.outward_date, DATE(o.created_at)) AS outward_date,
                                COALESCE(o.cutting_id, 0) AS cutting_id,
                                COALESCE(o.damage_transfer, 0) AS damage_transfer,
                                o.destination_concern_id,
                                COALESCE(NULLIF(src_con.name, ''), '—') AS source_concern,
                                COALESCE(NULLIF(dest_con.name, ''), NULLIF(o.warehouse_name, ''), '—') AS dest_concern
                         FROM outwards o
                         LEFT JOIN concerns src_con ON o.concern_id = src_con.id
                         LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
                         $wOvi
                         ORDER BY COALESCE(o.outward_date, DATE(o.created_at)) DESC, o.id DESC",
                        $p
                    );
                    foreach ($outwardList as $ow) {
                        $owId = (int)$ow['id'];
                        $isDmg = (int)$ow['damage_transfer'] === 1;
                        $isCut = (int)$ow['cutting_id'] > 0;

                        $grnRefs = (string)(DB::fetchValue(
                            "SELECT GROUP_CONCAT(DISTINCT COALESCE(NULLIF(grn_number, ''), inward_no) ORDER BY id SEPARATOR ', ')
                             FROM inwards WHERE outward_id = ?",
                            [$owId]
                        ) ?? '');

                        $itemRows = DB::fetchAll(
                            "SELECT oi.variant_id, SUM(oi.qty) AS outward_qty,
                                    v.name AS product_name, v.product_code, v.size, v.attributes,
                                    v.category_id, v.subcategory_id, v.sub_sub_category_id,
                                    COALESCE(NULLIF(c.name, ''), '—') AS category_name,
                                    COALESCE((SELECT SUM(ii.accepted_qty)
                                              FROM inwards inw
                                              JOIN inward_items ii ON inw.id = ii.inward_id
                                              JOIN variants iv ON ii.variant_id = iv.id
                                              WHERE inw.outward_id = oi.outward_id
                                                AND (inw.concern_id = ? OR ? IS NULL)
                                                AND (ii.variant_id = oi.variant_id OR iv.product_code = v.product_code)), 0) AS credited_qty,
                                    COALESCE((SELECT SUM(ii.rejected_qty)
                                              FROM inwards inw
                                              JOIN inward_items ii ON inw.id = ii.inward_id
                                              JOIN variants iv ON ii.variant_id = iv.id
                                              WHERE inw.outward_id = oi.outward_id
                                                AND (inw.concern_id = ? OR ? IS NULL)
                                                AND (ii.variant_id = oi.variant_id OR iv.product_code = v.product_code)), 0) AS damaged_qty
                             FROM outward_items oi
                             JOIN variants v ON oi.variant_id = v.id
                             LEFT JOIN categories c ON v.category_id = c.id
                             WHERE oi.outward_id = ?
                             GROUP BY oi.outward_id, oi.variant_id, v.name, v.product_code, v.size, v.attributes, v.category_id, v.subcategory_id, v.sub_sub_category_id, c.name",
                            [$ow['destination_concern_id'], $ow['destination_concern_id'], $ow['destination_concern_id'], $ow['destination_concern_id'], $owId]
                        );
                        $typeLabel = $isDmg ? 'Damage Outward' : ($isCut ? 'Cutting Outward' : 'Normal Outward');

                        if (empty($itemRows) && !$isCut) {
                            $itemRows = DB::fetchAll(
                                "SELECT b.variant_id, b.batch_qty AS outward_qty,
                                        v.name AS product_name, v.product_code, v.size, v.attributes,
                                        v.category_id, v.subcategory_id, v.sub_sub_category_id,
                                        COALESCE(NULLIF(c.name, ''), '—') AS category_name,
                                        COALESCE((SELECT SUM(ii.accepted_qty)
                                                  FROM inwards inw
                                                  JOIN inward_items ii ON inw.id = ii.inward_id
                                                  JOIN variants iv ON ii.variant_id = iv.id
                                                  WHERE inw.outward_id = pob.outward_id
                                                    AND (ii.variant_id = b.variant_id OR iv.product_code = v.product_code)), 0) AS credited_qty,
                                        COALESCE((SELECT SUM(ii.rejected_qty)
                                                  FROM inwards inw
                                                  JOIN inward_items ii ON inw.id = ii.inward_id
                                                  JOIN variants iv ON ii.variant_id = iv.id
                                                  WHERE inw.outward_id = pob.outward_id
                                                    AND (ii.variant_id = b.variant_id OR iv.product_code = v.product_code)), 0) AS damaged_qty
                                 FROM production_outward_batches pob
                                 JOIN batches b ON b.id = pob.batch_id
                                 JOIN variants v ON v.id = b.variant_id
                                 LEFT JOIN categories c ON c.id = v.category_id
                                 WHERE pob.outward_id = ?",
                                [$owId]
                            );
                        }

                        if (empty($itemRows) && $isCut) {
                            $cutRef = (string)(DB::fetchValue(
                                "SELECT GROUP_CONCAT(DISTINCT log_no ORDER BY id SEPARATOR ', ') FROM cutting_logs WHERE inward_source_outward_id = ?",
                                [$owId]
                            ) ?? '');
                            if ($cutRef !== '') {
                                $grnRefs = $cutRef;
                            }
                            $itemRows = DB::fetchAll(
                                "SELECT COALESCE(ci.variant_id, 0) AS variant_id, ci.cut_pieces AS outward_qty,
                                        COALESCE(NULLIF(ci.variant_name, ''), NULLIF(v.name, ''), NULLIF(cl.cutting_name, ''), 'Cut Garment') AS product_name,
                                        COALESCE(NULLIF(ci.product_code, ''), NULLIF(v.product_code, ''), NULLIF(cl.batch_no, ''), '') AS product_code,
                                        COALESCE(NULLIF(ci.size, ''), NULLIF(v.size, ''), '') AS size,
                                        v.attributes,
                                        COALESCE(v.category_id, cat.category_id) AS category_id,
                                        COALESCE(v.subcategory_id, cat.subcategory_id) AS subcategory_id,
                                        COALESCE(v.sub_sub_category_id, cat.sub_sub_category_id) AS sub_sub_category_id,
                                        COALESCE(NULLIF(c.name, ''), 'Cutting') AS category_name,
                                        CASE WHEN EXISTS (SELECT 1 FROM cutting_logs cl_dst WHERE cl_dst.inward_source_outward_id = ?) THEN ci.cut_pieces ELSE 0 END AS credited_qty,
                                        0 AS damaged_qty
                                 FROM cutting_items ci
                                 JOIN cutting_logs cl ON cl.id = ci.cutting_id
                                 LEFT JOIN program_rolls pr ON pr.id = ci.program_roll_id
                                 LEFT JOIN catalogs cat ON cat.id = pr.catalog_id
                                 LEFT JOIN variants v ON v.id = ci.variant_id
                                 LEFT JOIN categories c ON c.id = COALESCE(v.category_id, cat.category_id)
                                 WHERE ci.cutting_id = ? AND ci.cut_pieces > 0
                                 ORDER BY ci.id ASC",
                                [$owId, (int)$ow['cutting_id']]
                            );
                            if (empty($itemRows)) {
                                $itemRows = DB::fetchAll(
                                    "SELECT 0 AS variant_id, cl.cut_pieces AS outward_qty,
                                            COALESCE(NULLIF(cl.cutting_name, ''), cl.batch_no, 'Cut Garment') AS product_name,
                                            COALESCE(NULLIF(cl.batch_no, ''), NULLIF(cl.log_no, ''), '') AS product_code,
                                            '' AS size, NULL AS attributes,
                                            NULL AS category_id, NULL AS subcategory_id, NULL AS sub_sub_category_id,
                                            'Cutting' AS category_name,
                                            CASE WHEN EXISTS (SELECT 1 FROM cutting_logs cl_dst WHERE cl_dst.inward_source_outward_id = ?) THEN cl.cut_pieces ELSE 0 END AS credited_qty,
                                            0 AS damaged_qty
                                     FROM cutting_logs cl
                                     WHERE cl.id = ? AND cl.cut_pieces > 0
                                     LIMIT 1",
                                    [$owId, (int)$ow['cutting_id']]
                                );
                            }
                        }

                        if (empty($itemRows) && !$hasStockFilter) {
                            $assetItems = DB::fetchAll(
                                "SELECT a.name AS product_name, a.asset_code AS product_code,
                                        COALESCE(NULLIF(a.category, ''), 'Fixed Asset') AS category_name,
                                        1 AS outward_qty,
                                        CASE WHEN iai.id IS NOT NULL THEN 1 ELSE 0 END AS credited_qty,
                                        0 AS damaged_qty,
                                        COALESCE(NULLIF(inw_a.grn_number, ''), inw_a.inward_no, '') AS asset_grn
                                 FROM outward_asset_items oai
                                 JOIN assets a ON a.id = oai.asset_id
                                 LEFT JOIN inward_asset_items iai ON iai.outward_asset_item_id = oai.id
                                 LEFT JOIN inwards inw_a ON iai.inward_id = inw_a.id
                                 WHERE oai.outward_id = ?",
                                [$owId]
                            );
                            if (!empty($assetItems)) {
                                $typeLabel = 'Asset Outward';
                                foreach ($assetItems as $ai) {
                                    $oQty = (int)$ai['outward_qty'];
                                    $cQty = (int)$ai['credited_qty'];
                                    $dQty = (int)$ai['damaged_qty'];
                                    $lQty = max(0, $oQty - $cQty - $dQty);
                                    $rows[] = [
                                        $ow['outward_no'],
                                        $ow['outward_date'],
                                        $typeLabel,
                                        $ow['source_concern'],
                                        $ow['dest_concern'],
                                        ($ai['asset_grn'] !== '' ? $ai['asset_grn'] : ($grnRefs !== '' ? $grnRefs : '—')),
                                        $ai['product_name'],
                                        $ai['product_code'],
                                        $ai['category_name'],
                                        '—',
                                        '—',
                                        $oQty,
                                        $cQty,
                                        $dQty,
                                        $lQty,
                                        $lQty === 0 ? 'Matched' : 'Pending',
                                    ];
                                }
                                continue;
                            }
                        }

                        foreach ($itemRows as $ir) {
                            if (!empty($stockFilters['category_id']) && (int)($ir['category_id'] ?? 0) !== (int)$stockFilters['category_id']) continue;
                            if (!empty($stockFilters['subcategory_id']) && (int)($ir['subcategory_id'] ?? 0) !== (int)$stockFilters['subcategory_id']) continue;
                            if (!empty($stockFilters['sub_sub_category_id']) && (int)($ir['sub_sub_category_id'] ?? 0) !== (int)$stockFilters['sub_sub_category_id']) continue;
                            if (!empty($stockFilters['variant_id']) && (int)($ir['variant_id'] ?? 0) !== (int)$stockFilters['variant_id']) continue;

                            $attrs = json_decode((string)($ir['attributes'] ?? ''), true) ?: [];
                            $colorVal = trim((string)($attrs['color'] ?? ($attrs['Color'] ?? '')));
                            $oQty = (int)$ir['outward_qty'];
                            $cQty = (int)$ir['credited_qty'];
                            $dQty = (int)$ir['damaged_qty'];
                            $lQty = max(0, $oQty - $cQty - $dQty);
                            $itemStatus = $lQty === 0
                                ? ($dQty > 0 && $cQty === 0 ? 'Damaged' : 'Matched')
                                : (($cQty > 0 || $dQty > 0) ? "Short ({$lQty})" : 'Pending');

                            $rows[] = [
                                $ow['outward_no'],
                                $ow['outward_date'],
                                $typeLabel,
                                $ow['source_concern'],
                                $ow['dest_concern'],
                                $grnRefs !== '' ? $grnRefs : '—',
                                $ir['product_name'],
                                $ir['product_code'] ?: '—',
                                $ir['category_name'],
                                ($ir['size'] ?? '') !== '' ? $ir['size'] : '—',
                                $colorVal !== '' ? $colorVal : '—',
                                $oQty,
                                $cQty,
                                $dQty,
                                $lQty,
                                $itemStatus,
                            ];
                        }
                    }
                }
                break;

            case 'dispatch':
                [$w, $p] = self::buildWhere('d.concern_id', 'd.dispatch_date', false, $startDate, $endDate, $concernIds);
                if ($detailLevel === 'SUMMARY' || $detailLevel === 'DETAILED') {
                    $grain = 'One row per Logistics Dispatch';
                    $headers = ['Dispatch No', 'Dispatch Date', 'Concern', 'Outward No', 'Transporter', 'Vehicle No', 'Tracking No', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT d.dispatch_no, d.dispatch_date, c.name AS concern, o.outward_no, d.transporter_name, d.vehicle_no, d.tracking_no, d.status
                         FROM dispatches d
                         LEFT JOIN outwards o ON d.outward_id = o.id
                         LEFT JOIN concerns c ON d.concern_id = c.id
                         $w ORDER BY d.dispatch_date DESC, d.id DESC",
                        $p
                    );
                } else {
                    $grain = 'Variant-wise Dispatched Items';
                    $headers = ['Dispatch No', 'Dispatch Date', 'Concern', 'Outward No', 'Product Code', 'Variant Name', 'Size', 'Dispatched Qty', 'Status'];
                    $rows = DB::fetchAll(
                        "SELECT d.dispatch_no, d.dispatch_date, c.name AS concern, o.outward_no, v.product_code, v.name AS variant_name, v.size,
                                oi.qty AS dispatched_qty, d.status
                         FROM dispatches d
                         JOIN outwards o ON d.outward_id = o.id
                         JOIN outward_items oi ON oi.outward_id = o.id
                         LEFT JOIN variants v ON oi.variant_id = v.id
                         LEFT JOIN concerns c ON d.concern_id = c.id
                         $w ORDER BY d.dispatch_date DESC, d.id DESC",
                        $p
                    );
                }
                break;

            case 'wastage_sales':
                [$w1, $p1] = self::buildWhere('cws.concern_id', 'cws.sale_date', false, $startDate, $endDate, $concernIds);
                [$w2, $p2] = self::buildWhere('sws.concern_id', 'sws.sale_date', false, $startDate, $endDate, $concernIds);
                $grain = 'Cutting & Stitching Wastage Sales';
                $headers = ['Source', 'Sale No', 'Sale Date', 'Concern', 'Buyer', 'Category', 'Quantity/Weight', 'Selling Rate', 'Total Price', 'Received', 'Payment Status'];
                $rows = DB::fetchAll(
                    "SELECT 'Cutting' AS source, cws.sale_no, cws.sale_date, c.name AS concern, cws.buyer_name, cws.wastage_category,
                            cws.wastage_weight AS qty_or_wt, cws.selling_rate, cws.total_price, cws.amount_received, cws.payment_status
                     FROM cutting_wastage_sales cws LEFT JOIN concerns c ON cws.concern_id = c.id $w1
                     UNION ALL
                     SELECT 'Stitching' AS source, sws.sale_no, sws.sale_date, c.name AS concern, sws.buyer_name, sws.wastage_category,
                            sws.quantity AS qty_or_wt, sws.selling_rate, sws.total_price, sws.amount_received, sws.payment_status
                     FROM stitching_wastage_sales sws LEFT JOIN concerns c ON sws.concern_id = c.id $w2
                     ORDER BY sale_date DESC",
                    array_merge($p1, $p2)
                );
                break;

            case 'expense':
                [$w, $p] = self::buildWhere('e.concern_id', 'e.expense_date', false, $startDate, $endDate, $concernIds, null, [], $staffExtra('e.created_by'));
                $grain = 'One row per Expense Entry';
                $headers = ['Expense No', 'Date', 'Concern', 'Category', 'Paid To', 'Payment Mode', 'Amount', 'Description'];
                $rows = DB::fetchAll(
                    "SELECT e.expense_no, e.expense_date, c.name AS concern, COALESCE(e.category, 'General') AS category, e.paid_to, e.payment_mode, e.amount, e.description
                     FROM expenses e LEFT JOIN concerns c ON e.concern_id = c.id $w ORDER BY e.expense_date DESC, e.id DESC",
                    $p
                );
                break;

            case 'cash_flow':
                [$w, $p] = self::buildWhere('ct.concern_id', 'ct.txn_date', false, $startDate, $endDate, $concernIds, null, [], $staffExtra('ct.created_by'));
                $grain = 'One row per Cash Transaction';
                $headers = ['Date', 'Concern', 'Type', 'Amount', 'Module', 'Description', 'Created At'];
                $rows = DB::fetchAll(
                    "SELECT ct.txn_date, c.name AS concern, ct.type, ct.amount, ct.ref_module, ct.description, ct.created_at
                     FROM cash_transactions ct LEFT JOIN concerns c ON ct.concern_id = c.id $w ORDER BY ct.txn_date DESC, ct.id DESC",
                    $p
                );
                break;

            case 'admin_concerns':
                [$w, $p] = self::buildWhere('c.id', null, true, $startDate, $endDate, $concernIds);
                $grain = 'Live Snapshot per Business Concern';
                $headers = ['Code', 'Concern Name', 'GSTIN', 'Phone', 'Email', 'Address', 'Active Units', 'Users', 'Status', 'Created At'];
                $rows = DB::fetchAll(
                    "SELECT c.code, c.name, c.gstin, c.phone, c.email, c.address,
                            COALESCE(pu.unit_count, 0) AS active_units,
                            COALESCE(u.user_count, 0) AS users_count,
                            c.status, c.created_at
                     FROM concerns c
                     LEFT JOIN (SELECT concern_id, COUNT(*) AS unit_count FROM production_units WHERE is_active = 1 GROUP BY concern_id) pu ON pu.concern_id = c.id
                     LEFT JOIN (SELECT concern_id, COUNT(*) AS user_count FROM users WHERE concern_id IS NOT NULL GROUP BY concern_id) u ON u.concern_id = c.id
                     $w ORDER BY c.name ASC",
                    $p
                );
                break;

            case 'admin_assets':
                [$w, $p] = self::buildWhere('a.concern_id', null, false, $startDate, $endDate, $concernIds);
                $grain = 'Live Snapshot per Asset';
                $headers = ['Asset Code', 'Asset Name', 'Concern', 'Category', 'Purchase Date', 'Purchase Cost', 'Selling Value', 'Status'];
                $rows = DB::fetchAll(
                    "SELECT a.asset_code, a.name, c.name AS concern, a.category, a.purchase_date, a.purchase_cost, a.current_value, a.status
                     FROM assets a LEFT JOIN concerns c ON a.concern_id = c.id $w ORDER BY a.asset_code ASC",
                    $p
                );
                break;

            case 'staff':
                [$w, $p] = self::buildWhere('st.concern_id', null, true, $startDate, $endDate, $concernIds, null, [], $staffExtra('st.user_id'));
                $grain = 'Live Snapshot per Staff Member';
                $headers = ['Staff Code', 'Name', 'Concern', 'Role', 'Designation', 'Department', 'Phone', 'Status'];
                $rows = DB::fetchAll(
                    "SELECT st.staff_code, st.name, c.name AS concern,
                            CASE
                                WHEN r.name IS NOT NULL AND TRIM(r.name) != '' THEN r.name
                                WHEN EXISTS (
                                    SELECT 1 FROM user_permissions up
                                    WHERE up.user_id = st.user_id
                                      AND (up.can_view = 1 OR up.can_add = 1 OR up.can_edit = 1 OR up.can_delete = 1)
                                ) THEN 'Custom Permissions'
                                ELSE 'No Role Assigned'
                            END AS role_name,
                            st.designation, st.department, st.phone, st.status
                     FROM staff st
                     LEFT JOIN concerns c ON st.concern_id = c.id
                     LEFT JOIN users u ON st.user_id = u.id
                     LEFT JOIN roles r ON u.role_id = r.id
                     $w ORDER BY st.name ASC",
                    $p
                );
                break;
        }

        return [
            'key'          => $key,
            'title'        => $def['title'],
            'detail_level' => $detailLevel,
            'is_snapshot'  => $isSnapshot,
            'grain'        => $grain,
            'note'         => trim(implode(' | ', array_filter([$snapshotNote, $variantNote, $datasetNote]))),
            'headers'      => $headers,
            'rows'         => $rows,
        ];
    }

    private static function fetchProfitLossDataset(
        string $startDate,
        string $endDate,
        array $concernIds,
        string $detailLevel,
        bool $includeUnsoldStock = false,
        bool $onlyCosted = false
    ): array {
        [$batchWhere, $batchParams] = self::buildWhere(
            'b.concern_id',
            'b.created_at',
            true,
            $startDate,
            $endDate,
            $concernIds
        );
        [$salesWhere, $salesParams] = self::buildWhere(
            'si.concern_id',
            'si.invoice_date',
            false,
            $startDate,
            $endDate,
            $concernIds,
            null,
            [],
            ['si.voided_at IS NULL']
        );
        [$concernWhere, $concernParams] = self::buildWhere(
            'c.id',
            null,
            false,
            $startDate,
            $endDate,
            $concernIds
        );
        [$expenseWhere, $expenseParams] = self::buildWhere(
            'e.concern_id',
            'e.expense_date',
            false,
            $startDate,
            $endDate,
            $concernIds
        );

        $batchRows = DB::fetchAll(
            "SELECT b.id AS batch_id, b.concern_id, c.name AS concern, b.batch_no,
                    DATE(b.created_at) AS batch_date,
                    COALESCE(bi.variant_id, b.variant_id) AS variant_id,
                    COALESCE(NULLIF(bi.product_code, ''), v.product_code, '-') AS product_code,
                    COALESCE(NULLIF(v.name, ''), '-') AS variant_name,
                    COALESCE(NULLIF(bi.size, ''), v.size, '-') AS size,
                    COALESCE(NULLIF(bi.color, ''), '-') AS color,
                    COALESCE(br.name, '') AS brand_name,
                    COALESCE(cat.hsn_code, '') AS catalog_hsn,
                    COALESCE(v.attributes, '') AS variant_attributes,
                    COALESCE(p.hsn_code, '') AS purchase_hsn,
                    COALESCE(catg.default_hsn, '') AS category_hsn,
                    COALESCE(p.supplier_names, '') AS supplier_names,
                    COALESCE(sales.buyer_refs, '') AS buyer_refs,
                    COALESCE(bi.generated_qty, b.batch_qty, 0) AS generated_qty,
                    COALESCE(NULLIF(v.cost_price, 0), NULLIF(p.purchase_rate, 0)) AS purchase_rate,
                    COALESCE(v.price, 0) AS selling_price,
                    COALESCE(sales.sold_qty, 0) AS sold_qty,
                    COALESCE(sales.realized_sales, 0) AS realized_sales,
                    COALESCE(sales.gst_amount, 0) AS gst_amount,
                    b.status
             FROM batches b
             LEFT JOIN (
                 SELECT batch_id, variant_id, SUM(qty) AS generated_qty,
                        MAX(product_code) AS product_code,
                        MAX(size) AS size, MAX(color) AS color
                 FROM batch_items
                 GROUP BY batch_id, variant_id
             ) bi ON bi.batch_id = b.id
             LEFT JOIN variants v ON v.id = COALESCE(bi.variant_id, b.variant_id)
             LEFT JOIN brands br ON br.id = v.brand_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories catg ON catg.id = v.category_id
             LEFT JOIN concerns c ON c.id = b.concern_id
             LEFT JOIN (
                 SELECT pbi.concern_id, pbi.variant_id, MAX(pbi.hsn_code) AS hsn_code,
                        SUBSTRING_INDEX(
                            GROUP_CONCAT(NULLIF(pbi.unit_price, 0) ORDER BY pb.bill_date DESC, pb.id DESC),
                            ',',
                            1
                        ) AS purchase_rate,
                        GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') AS supplier_names
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN suppliers s ON s.id = pb.supplier_id
                 WHERE pbi.variant_id IS NOT NULL
                 GROUP BY pbi.concern_id, pbi.variant_id
             ) p ON p.concern_id = b.concern_id AND p.variant_id = COALESCE(bi.variant_id, b.variant_id)
             LEFT JOIN (
                 SELECT sii.production_batch_id, sii.variant_id,
                        SUM(sii.qty) AS sold_qty,
                        SUM(GREATEST(
                            0,
                            sii.total_price - CASE
                                WHEN si.total_amount > 0
                                THEN sii.total_price * COALESCE(si.coupon_discount_amount, 0) / si.total_amount
                                ELSE 0
                            END
                        )) AS realized_sales,
                        SUM(COALESCE(sii.gst_amount, 0)) AS gst_amount,
                        GROUP_CONCAT(
                            DISTINCT CONCAT(
                                COALESCE(NULLIF(si.billing_company_name, ''), cust.name, 'Customer'),
                                ' (', si.invoice_no, ')'
                            )
                            ORDER BY si.invoice_no SEPARATOR ', '
                        ) AS buyer_refs
                 FROM sales_invoice_items sii
                 JOIN sales_invoices si ON si.id = sii.sales_invoice_id
                 LEFT JOIN customers cust ON cust.id = si.customer_id
                 $salesWhere
                 GROUP BY sii.production_batch_id, sii.variant_id
             ) sales ON sales.production_batch_id = b.id
                    AND sales.variant_id = COALESCE(bi.variant_id, b.variant_id)
             $batchWhere
             ORDER BY c.name ASC, b.created_at ASC, b.batch_no ASC, product_code ASC",
            array_merge($salesParams, $batchParams)
        );
        $unlinkedSalesRows = DB::fetchAll(
            "SELECT sii.concern_id, sii.variant_id, si.invoice_date AS sale_date,
                    SUM(sii.qty) AS sold_qty,
                    SUM(GREATEST(
                        0,
                        sii.total_price - CASE
                            WHEN si.total_amount > 0
                            THEN sii.total_price * COALESCE(si.coupon_discount_amount, 0) / si.total_amount
                            ELSE 0
                        END
                    )) AS realized_sales,
                    SUM(COALESCE(sii.gst_amount, 0)) AS gst_amount,
                    GROUP_CONCAT(
                        DISTINCT CONCAT(
                            COALESCE(NULLIF(si.billing_company_name, ''), cust.name, 'Customer'),
                            ' (', si.invoice_no, ')'
                        )
                        ORDER BY si.invoice_no SEPARATOR ', '
                    ) AS buyer_refs
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             LEFT JOIN customers cust ON cust.id = si.customer_id
             $salesWhere
               AND sii.production_batch_id IS NULL
             GROUP BY sii.concern_id, sii.variant_id, si.invoice_date
             ORDER BY sii.concern_id ASC, sii.variant_id ASC, si.invoice_date ASC",
            $salesParams
        );
        $unlinkedSalesByVariant = [];
        foreach ($unlinkedSalesRows as $unlinkedSalesRow) {
            $key = (int)$unlinkedSalesRow['concern_id'] . ':' . (int)$unlinkedSalesRow['variant_id'];
            $unlinkedSalesByVariant[$key][] = [
                'sale_date' => (string)$unlinkedSalesRow['sale_date'],
                'sold_qty' => (float)$unlinkedSalesRow['sold_qty'],
                'realized_sales' => (float)$unlinkedSalesRow['realized_sales'],
                'gst_amount' => (float)($unlinkedSalesRow['gst_amount'] ?? 0),
                'buyer_refs' => (string)($unlinkedSalesRow['buyer_refs'] ?? ''),
            ];
        }
        $usedFifoAllocation = false;
        $batchIndexesByVariant = [];
        $remainingBatchQty = [];
        foreach ($batchRows as $batchIndex => $batchRow) {
            $key = (int)$batchRow['concern_id'] . ':' . (int)$batchRow['variant_id'];
            $batchIndexesByVariant[$key][] = $batchIndex;
            $remainingBatchQty[$batchIndex] = max(
                0.0,
                (float)$batchRow['generated_qty'] - (float)$batchRow['sold_qty']
            );
        }

        $unbatchedRemainingBuckets = [];
        foreach ($unlinkedSalesByVariant as $key => $saleBuckets) {
            foreach ($saleBuckets as $saleBucket) {
                if ($saleBucket['sold_qty'] <= 0) {
                    continue;
                }
                $remainingSaleQty = $saleBucket['sold_qty'];
                $realizedPerUnit = $saleBucket['realized_sales'] / $saleBucket['sold_qty'];
                $gstPerUnit = ($saleBucket['gst_amount'] ?? 0.0) / $saleBucket['sold_qty'];
                foreach ($batchIndexesByVariant[$key] ?? [] as $batchIndex) {
                    if ((string)$batchRows[$batchIndex]['batch_date'] > $saleBucket['sale_date']) {
                        break;
                    }
                    $allocatedQty = min($remainingSaleQty, $remainingBatchQty[$batchIndex]);
                    if ($allocatedQty <= 0) {
                        continue;
                    }
                    $allocatedSales = $allocatedQty * $realizedPerUnit;
                    $allocatedGst = $allocatedQty * $gstPerUnit;
                    $batchRows[$batchIndex]['sold_qty'] = (float)$batchRows[$batchIndex]['sold_qty'] + $allocatedQty;
                    $batchRows[$batchIndex]['realized_sales'] = (float)$batchRows[$batchIndex]['realized_sales'] + $allocatedSales;
                    $batchRows[$batchIndex]['gst_amount'] = (float)($batchRows[$batchIndex]['gst_amount'] ?? 0) + $allocatedGst;
                    $buyerRefs = array_values(array_unique(array_filter([
                        trim((string)$batchRows[$batchIndex]['buyer_refs']),
                        trim($saleBucket['buyer_refs']),
                    ])));
                    $batchRows[$batchIndex]['buyer_refs'] = implode("\n", $buyerRefs);
                    $remainingBatchQty[$batchIndex] -= $allocatedQty;
                    $remainingSaleQty -= $allocatedQty;
                    $usedFifoAllocation = true;
                    if ($remainingSaleQty <= 0) {
                        break;
                    }
                }
                if ($remainingSaleQty > 0.0001) {
                    $unbatchedRemainingBuckets[] = [
                        'key' => $key,
                        'sale_date' => $saleBucket['sale_date'],
                        'sold_qty' => $remainingSaleQty,
                        'realized_sales' => $remainingSaleQty * $realizedPerUnit,
                        'gst_amount' => $remainingSaleQty * $gstPerUnit,
                        'buyer_refs' => $saleBucket['buyer_refs'],
                    ];
                }
            }
        }

        if (!empty($unbatchedRemainingBuckets)) {
            $unbatchedMetaCache = [];
            $synthIdx = 0;
            foreach ($unbatchedRemainingBuckets as $bucket) {
                [$uCidStr, $uVidStr] = explode(':', $bucket['key'], 2);
                $uCid = (int)$uCidStr;
                $uVid = (int)$uVidStr;
                if (!isset($unbatchedMetaCache[$bucket['key']])) {
                    $unbatchedMetaCache[$bucket['key']] = DB::fetch(
                        "SELECT v.id AS variant_id,
                                COALESCE(NULLIF(v.product_code, ''), '-') AS product_code,
                                COALESCE(NULLIF(v.name, ''), '-') AS variant_name,
                                COALESCE(NULLIF(v.size, ''), '-') AS size,
                                COALESCE(br.name, '') AS brand_name,
                                COALESCE(cat.hsn_code, '') AS catalog_hsn,
                                COALESCE(v.attributes, '') AS variant_attributes,
                                COALESCE(catg.default_hsn, '') AS category_hsn,
                                COALESCE(c.name, CONCAT('Concern #', ?)) AS concern,
                                COALESCE(p.hsn_code, '') AS purchase_hsn,
                                COALESCE(p.supplier_names, '') AS supplier_names,
                                NULLIF(v.cost_price, 0) AS purchase_rate,
                                COALESCE(v.price, 0) AS selling_price
                         FROM variants v
                         LEFT JOIN concerns c ON c.id = ?
                         LEFT JOIN brands br ON br.id = v.brand_id
                         LEFT JOIN catalogs cat ON cat.id = v.catalog_id
                         LEFT JOIN categories catg ON catg.id = v.category_id
                         LEFT JOIN (
                             SELECT pbi.concern_id, pbi.variant_id, MAX(pbi.hsn_code) AS hsn_code,
                                    SUBSTRING_INDEX(
                                        GROUP_CONCAT(NULLIF(pbi.unit_price, 0) ORDER BY pb.bill_date DESC, pb.id DESC),
                                        ',',
                                        1
                                    ) AS purchase_rate,
                                    GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR ', ') AS supplier_names
                             FROM purchase_bill_items pbi
                             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                             LEFT JOIN suppliers s ON s.id = pb.supplier_id
                             WHERE pbi.variant_id IS NOT NULL
                             GROUP BY pbi.concern_id, pbi.variant_id
                         ) p ON p.concern_id = ? AND p.variant_id = v.id
                         WHERE v.id = ?
                         LIMIT 1",
                        [$uCid, $uCid, $uCid, $uVid]
                    ) ?: [];
                }
                $meta = $unbatchedMetaCache[$bucket['key']];
                $synthIdx--;
                $batchRows[] = [
                    'batch_id' => $synthIdx,
                    'concern_id' => $uCid,
                    'concern' => (string)($meta['concern'] ?? ('Concern #' . $uCid)),
                    'batch_no' => 'POS / DIRECT STOCK',
                    'batch_date' => $bucket['sale_date'],
                    'variant_id' => $uVid,
                    'product_code' => (string)($meta['product_code'] ?? '-'),
                    'variant_name' => (string)($meta['variant_name'] ?? '-'),
                    'size' => (string)($meta['size'] ?? '-'),
                    'color' => '-',
                    'brand_name' => (string)($meta['brand_name'] ?? ''),
                    'catalog_hsn' => (string)($meta['catalog_hsn'] ?? ''),
                    'variant_attributes' => (string)($meta['variant_attributes'] ?? ''),
                    'purchase_hsn' => (string)($meta['purchase_hsn'] ?? ''),
                    'category_hsn' => (string)($meta['category_hsn'] ?? ''),
                    'supplier_names' => (string)($meta['supplier_names'] ?? ''),
                    'buyer_refs' => (string)$bucket['buyer_refs'],
                    'generated_qty' => (float)$bucket['sold_qty'],
                    'purchase_rate' => $meta['purchase_rate'] ?? null,
                    'selling_price' => (float)($meta['selling_price'] ?? 0),
                    'sold_qty' => (float)$bucket['sold_qty'],
                    'realized_sales' => (float)$bucket['realized_sales'],
                    'gst_amount' => (float)($bucket['gst_amount'] ?? 0),
                    'status' => 'POS SALE',
                ];
            }
        }

        $concerns = DB::fetchAll(
            "SELECT c.id, c.name FROM concerns c $concernWhere ORDER BY c.name ASC, c.id ASC",
            $concernParams
        );
        $expenseRows = DB::fetchAll(
            "SELECT e.concern_id, COUNT(*) AS expense_entries,
                    SUM(CASE WHEN LOWER(TRIM(e.status)) = 'paid' THEN 1 ELSE 0 END) AS paid_entries,
                    COALESCE(SUM(CASE WHEN LOWER(TRIM(e.status)) = 'paid' THEN e.amount ELSE 0 END), 0) AS paid_expenses,
                    SUM(CASE WHEN LOWER(TRIM(e.status)) <> 'paid' THEN 1 ELSE 0 END) AS pending_entries,
                    COALESCE(SUM(CASE WHEN LOWER(TRIM(e.status)) <> 'paid' THEN e.amount ELSE 0 END), 0) AS pending_expenses
             FROM expenses e
             $expenseWhere
             GROUP BY e.concern_id",
            $expenseParams
        );

        $emptyMetrics = [
            'batch_ids' => [],
            'generated_qty' => 0.0,
            'sold_qty' => 0.0,
            'total_cost' => 0.0,
            'total_selling' => 0.0,
            'gst_amount' => 0.0,
            'costed_total_selling' => 0.0,
            'expected_profit' => 0.0,
            'realized_profit' => 0.0,
            'uncosted_batch_ids' => [],
            'expense_entries' => 0,
            'paid_entries' => 0,
            'paid_expenses' => 0.0,
            'pending_entries' => 0,
            'pending_expenses' => 0.0,
        ];
        $metricsByConcern = [];
        $concernNames = [];
        foreach ($concerns as $concern) {
            $concernId = (int)$concern['id'];
            $metricsByConcern[$concernId] = $emptyMetrics;
            $concernNames[$concernId] = (string)$concern['name'];
        }

        $detailRows = [];
        foreach ($batchRows as $batchRow) {
            $concernId = (int)$batchRow['concern_id'];
            if (!isset($metricsByConcern[$concernId])) {
                $metricsByConcern[$concernId] = $emptyMetrics;
                $concernNames[$concernId] = (string)$batchRow['concern'];
            }

            $generatedQty = (float)$batchRow['generated_qty'];
            $soldQty = (float)$batchRow['sold_qty'];
            $purchaseRate = is_numeric($batchRow['purchase_rate'] ?? null)
                ? (float)$batchRow['purchase_rate']
                : null;
            $sellingPrice = (float)$batchRow['selling_price'];
            $costKnown = $purchaseRate !== null && $purchaseRate > 0;
            if ($onlyCosted && !$costKnown) {
                continue;
            }
            $unitProfit = $costKnown ? $sellingPrice - $purchaseRate : null;
            $totalCost = $costKnown ? $purchaseRate * $generatedQty : null;
            $totalSelling = $sellingPrice * $generatedQty;
            $gstAmount = round((float)($batchRow['gst_amount'] ?? 0), 2);
            $expectedProfit = $costKnown ? $unitProfit * $generatedQty : null;
            $realizedProfit = $soldQty <= 0
                ? 0.0
                : ($costKnown ? (float)$batchRow['realized_sales'] - ($purchaseRate * $soldQty) : null);
            $parties = [];
            if (trim((string)$batchRow['supplier_names']) !== '') {
                $parties[] = 'Suppliers: ' . $batchRow['supplier_names'];
            }
            if (trim((string)$batchRow['buyer_refs']) !== '') {
                $parties[] = 'Buyers: ' . $batchRow['buyer_refs'];
            }
            if (empty($parties)) {
                $parties[] = 'No supplier or buyer linked';
            }
            $variantAttributes = json_decode((string)$batchRow['variant_attributes'], true);
            $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
            $hsnCode = '';
            foreach ([
                $batchRow['catalog_hsn'],
                $variantAttributes['hsn'] ?? '',
                $batchRow['purchase_hsn'],
                $batchRow['category_hsn'],
            ] as $candidateHsn) {
                $candidateHsn = trim((string)$candidateHsn);
                if ($candidateHsn !== '' && $candidateHsn !== '-') {
                    $hsnCode = $candidateHsn;
                    break;
                }
            }
            $productIdentity = array_values(array_filter(
                [
                    (string)$batchRow['product_code'],
                    (string)$batchRow['size'],
                    (string)$batchRow['color'],
                ],
                static fn(string $part): bool => $part !== '' && $part !== '-'
            ));
            $productParts = array_values(array_filter([
                (string)$batchRow['variant_name'],
                (string)$batchRow['brand_name'],
                implode(' ', $productIdentity),
            ], static fn(string $part): bool => $part !== '' && $part !== '-'));
            $fullVariantCode = QrService::formatBrandVariantCode((int)($batchRow['variant_id'] ?? 0))
                ?: (string)($batchRow['product_code'] ?? '-');
            $attrParts = [];
            $sizeStr = trim((string)($batchRow['size'] ?? ''));
            if ($sizeStr !== '' && $sizeStr !== '-') {
                $attrParts[] = 'Size: ' . $sizeStr;
            }
            $colorStr = trim((string)($batchRow['color'] ?? ($variantAttributes['color'] ?? '')));
            if ($colorStr !== '' && $colorStr !== '-') {
                $attrParts[] = 'Color: ' . $colorStr;
            }
            foreach ($variantAttributes as $ak => $av) {
                $akLower = strtolower((string)$ak);
                if (in_array($akLower, ['hsn', 'hsn_code', 'size', 'color', 'custom_attributes'], true)) {
                    continue;
                }
                if (is_scalar($av) && trim((string)$av) !== '') {
                    $attrParts[] = ucfirst(str_replace('_', ' ', (string)$ak)) . ': ' . trim((string)$av);
                }
            }
            if (!empty($variantAttributes['custom_attributes']) && is_array($variantAttributes['custom_attributes'])) {
                foreach ($variantAttributes['custom_attributes'] as $ck => $cv) {
                    if (is_scalar($cv) && trim((string)$cv) !== '') {
                        $attrParts[] = ucfirst(str_replace('_', ' ', (string)$ck)) . ': ' . trim((string)$cv);
                    }
                }
            }
            $attrDisplay = !empty($attrParts) ? implode(', ', $attrParts) : '-';

            $metrics = &$metricsByConcern[$concernId];
            $metrics['batch_ids'][(int)$batchRow['batch_id']] = true;
            $metrics['generated_qty'] += $generatedQty;
            $metrics['sold_qty'] += $soldQty;
            $metrics['total_selling'] += $totalSelling;
            $metrics['gst_amount'] += $gstAmount;
            if ($costKnown) {
                $metrics['total_cost'] += $totalCost;
                $metrics['costed_total_selling'] += $totalSelling;
                $metrics['expected_profit'] += $expectedProfit;
            } else {
                $metrics['uncosted_batch_ids'][(int)$batchRow['batch_id']] = true;
            }
            if ($realizedProfit !== null) {
                $metrics['realized_profit'] += $realizedProfit;
            }
            unset($metrics);

            $detailRows[] = [
                'batch_id' => (int)$batchRow['batch_id'],
                'concern' => (string)$batchRow['concern'],
                'batch_no' => (string)$batchRow['batch_no'],
                'batch_date' => (string)$batchRow['batch_date'],
                'item_name' => (string)($batchRow['variant_name'] ?: '-'),
                'brand_name' => trim((string)($batchRow['brand_name'] ?? '')) ?: '-',
                'variant_code' => $fullVariantCode,
                'attributes' => $attrDisplay,
                'product' => empty($productParts) ? '-' : implode("\n", $productParts),
                'hsn_code' => $hsnCode !== '' ? $hsnCode : '-',
                'supplier_buyers' => implode("\n", $parties),
                'generated_qty' => $generatedQty,
                'sold_qty' => $soldQty,
                'purchase_rate' => $costKnown ? $purchaseRate : 'COST NOT SET',
                'selling_price' => $sellingPrice,
                'unit_profit' => $costKnown ? $unitProfit : 'COST NOT SET',
                'margin_percent' => $costKnown
                    ? ($sellingPrice > 0 ? ($unitProfit / $sellingPrice) * 100 : 0.0)
                    : 'COST NOT SET',
                'total_cost' => $costKnown ? $totalCost : 'COST NOT SET',
                'total_selling' => $totalSelling,
                'gst_amount' => $gstAmount,
                'expected_profit' => $costKnown ? $expectedProfit : 'COST NOT SET',
                'realized_profit' => $realizedProfit ?? 'COST NOT SET',
                'status' => !$costKnown
                    ? 'COST NOT SET'
                    : ($expectedProfit > 0 ? 'PROFIT' : ($expectedProfit < 0 ? 'LOSS' : 'BREAK-EVEN')),
            ];
        }

        foreach ($expenseRows as $expenseRow) {
            $concernId = (int)$expenseRow['concern_id'];
            if (!isset($metricsByConcern[$concernId])) {
                continue;
            }
            $metricsByConcern[$concernId]['expense_entries'] = (int)$expenseRow['expense_entries'];
            $metricsByConcern[$concernId]['paid_entries'] = (int)$expenseRow['paid_entries'];
            $metricsByConcern[$concernId]['paid_expenses'] = (float)$expenseRow['paid_expenses'];
            $metricsByConcern[$concernId]['pending_entries'] = (int)$expenseRow['pending_entries'];
            $metricsByConcern[$concernId]['pending_expenses'] = (float)$expenseRow['pending_expenses'];
        }

        $overall = $emptyMetrics;
        foreach ($metricsByConcern as &$metrics) {
            foreach (['generated_qty', 'sold_qty', 'total_cost', 'total_selling', 'gst_amount', 'costed_total_selling', 'expected_profit', 'realized_profit', 'expense_entries', 'paid_entries', 'paid_expenses', 'pending_entries', 'pending_expenses'] as $field) {
                $overall[$field] += $metrics[$field];
            }
            foreach ($metrics['batch_ids'] as $batchId => $_) {
                $overall['batch_ids'][$batchId] = true;
            }
            foreach ($metrics['uncosted_batch_ids'] as $batchId => $_) {
                $overall['uncosted_batch_ids'][$batchId] = true;
            }
        }
        unset($metrics);

        $expectedProfitByBatch = [];
        foreach ($detailRows as $detailRow) {
            if (!is_numeric($detailRow['expected_profit'])) {
                continue;
            }
            $batchId = $detailRow['batch_id'];
            $expectedProfitByBatch[$batchId] = ($expectedProfitByBatch[$batchId] ?? 0.0) + $detailRow['expected_profit'];
        }
        $profitBatchCount = 0;
        $lossBatchCount = 0;
        foreach ($expectedProfitByBatch as $expectedBatchProfit) {
            if ($expectedBatchProfit > 0) {
                $profitBatchCount++;
            } elseif ($expectedBatchProfit < 0) {
                $lossBatchCount++;
            }
        }
        $reportNotes = [];
        $uncostedBatchCount = count($overall['uncosted_batch_ids']);
        if ($uncostedBatchCount > 0) {
            $reportNotes[] = $uncostedBatchCount . ' batch(es) have no cost price. Totals and margins include only batches with a known cost; set a variant cost price or record a purchase to complete the report.';
        }
        if ($usedFifoAllocation) {
            $reportNotes[] = 'POS sales without a batch link were allocated FIFO to the oldest matching batches by variant.';
        }
        $reportNote = implode(' ', $reportNotes);

        if ($detailLevel === 'SUMMARY') {
            $headers = ['Concern', 'Batches', 'Generated Qty', 'Sold Qty', 'Total Cost', 'Total Selling', 'GST Amount', 'Expected P/L', 'Realized P/L', 'Expense Entries', 'Paid Expense Entries', 'Paid Expenses', 'Pending Expense Entries', 'Pending Expenses', 'Net P/L', 'Status'];
            $rows = [];
            foreach ($metricsByConcern as $concernId => $metrics) {
                $netProfit = $metrics['realized_profit'] - $metrics['paid_expenses'];
                $rows[] = [
                    $concernNames[$concernId],
                    count($metrics['batch_ids']),
                    $metrics['generated_qty'],
                    $metrics['sold_qty'],
                    $metrics['total_cost'],
                    $metrics['total_selling'],
                    $metrics['gst_amount'],
                    $metrics['expected_profit'],
                    $metrics['realized_profit'],
                    $metrics['expense_entries'],
                    $metrics['paid_entries'],
                    $metrics['paid_expenses'],
                    $metrics['pending_entries'],
                    $metrics['pending_expenses'],
                    $netProfit,
                    $netProfit > 0 ? 'PROFIT' : ($netProfit < 0 ? 'LOSS' : 'BREAK-EVEN'),
                ];
            }
            if (count($metricsByConcern) > 1) {
                $overallNet = $overall['realized_profit'] - $overall['paid_expenses'];
                $rows[] = [
                    'OVERALL',
                    count($overall['batch_ids']),
                    $overall['generated_qty'],
                    $overall['sold_qty'],
                    $overall['total_cost'],
                    $overall['total_selling'],
                    $overall['gst_amount'],
                    $overall['expected_profit'],
                    $overall['realized_profit'],
                    $overall['expense_entries'],
                    $overall['paid_entries'],
                    $overall['paid_expenses'],
                    $overall['pending_entries'],
                    $overall['pending_expenses'],
                    $overallNet,
                    $overallNet > 0 ? 'PROFIT' : ($overallNet < 0 ? 'LOSS' : 'BREAK-EVEN'),
                ];
            }
            return [
                'grain' => 'Concern-wise summary with an overall total when multiple concerns are selected',
                'headers' => $headers,
                'rows' => $rows,
                'profit_batch_count' => $profitBatchCount,
                'loss_batch_count' => $lossBatchCount,
                'uncosted_batch_count' => $uncostedBatchCount,
                'costed_selling_value' => $overall['costed_total_selling'],
                'fifo_allocation_used' => $usedFifoAllocation,
                'note' => $reportNote,
            ];
        }

        $showConcernColumn = count($metricsByConcern) > 1;
        $headers = ['BATCH CODE'];
        if ($showConcernColumn) {
            $headers[] = 'CONCERN';
        }
        $headers = array_merge($headers, [
            'ITEM NAME', 'BRAND NAME', 'VARIANT CODE', 'ATTRIBUTES', 'HSN CODE', 'SUPPLIER / BUYERS', 'IN STOCK', 'SOLD',
            'PURCHASE RATE', 'SELLING PRICE', 'UNIT P/L', 'MARGIN %',
            'TOTAL COST', 'TOTAL SELLING', 'GST AMOUNT', 'EXPECTED P/L', 'REALIZED P/L', 'STATUS',
        ]);
        $formatQty = static function (float $qty): string {
            return abs($qty - round($qty)) < 0.00001
                ? number_format($qty, 0)
                : rtrim(rtrim(number_format($qty, 2), '0'), '.');
        };
        $toRow = static function (array $fields) use ($headers): array {
            return array_map(static function (string $header) use ($fields) {
                return $fields[$header] ?? '';
            }, $headers);
        };

        // Pre-load current on-hand stock per (concern_id, variant_id)
        $stockWhere = 'WHERE s.qty > 0';
        $stockParams = [];
        if (!empty($concernIds)) {
            $phS = implode(',', array_fill(0, count($concernIds), '?'));
            $stockWhere .= " AND s.concern_id IN ($phS)";
            $stockParams = array_values($concernIds);
        }
        $liveStockRows = DB::fetchAll(
            "SELECT s.concern_id, s.variant_id, SUM(s.qty) AS qty,
                    MAX(v.product_code) AS product_code, MAX(v.name) AS variant_name, MAX(v.size) AS size,
                    MAX(COALESCE(br.name, '')) AS brand_name, MAX(COALESCE(v.attributes, '')) AS variant_attributes,
                    MAX(v.cost_price) AS cost_price, MAX(v.price) AS price,
                    MAX(COALESCE(NULLIF(cat.hsn_code, ''), NULLIF(catg.default_hsn, ''), '')) AS hsn_code,
                    MAX(c.name) AS concern_name
             FROM stocks s
             JOIN variants v ON s.variant_id = v.id
             LEFT JOIN brands br ON br.id = v.brand_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories catg ON catg.id = COALESCE(v.category_id, cat.category_id)
             LEFT JOIN concerns c ON s.concern_id = c.id
             $stockWhere
             GROUP BY s.concern_id, s.variant_id",
            $stockParams
        );
        $stockMap = [];
        $stockByName = [];
        foreach ($liveStockRows as $sr) {
            $sKey = (int)$sr['concern_id'] . ':' . (int)$sr['variant_id'];
            $stockMap[$sKey] = $sr;
            $cNameKey = strtolower(trim((string)($sr['concern_name'] ?? '')));
            $vNameKey = strtolower(trim((string)($sr['variant_name'] ?? '')));
            if ($vNameKey !== '') {
                $nk = $cNameKey . '|' . $vNameKey;
                if (!isset($stockByName[$nk])) {
                    $stockByName[$nk] = ['qty' => 0.0, 'keys' => []];
                }
                $stockByName[$nk]['qty'] += (float)$sr['qty'];
                $stockByName[$nk]['keys'][] = $sKey;
            }
        }
        $seenStockKeys = [];

        $rows = [];
        $extraStockCost = 0.0;
        $extraStockSelling = 0.0;
        $extraStockExpPl = 0.0;
        foreach ($detailRows as $row) {
            $cNameKey = strtolower(trim((string)($row['concern'] ?? '')));
            $vNameKey = strtolower(trim(explode("\n", (string)($row['product'] ?? ''))[0] ?? ''));
            $nk = $cNameKey . '|' . $vNameKey;
            $curStock = 0.0;
            if (isset($stockByName[$nk])) {
                $curStock = (float)$stockByName[$nk]['qty'];
                foreach ($stockByName[$nk]['keys'] as $sk) {
                    $seenStockKeys[$sk] = true;
                }
            }
            $rateNum = is_numeric($row['purchase_rate']) ? (float)$row['purchase_rate'] : 0.0;
            $sellNum = is_numeric($row['selling_price']) ? (float)$row['selling_price'] : 0.0;
            $unitPlNum = is_numeric($row['unit_profit']) ? (float)$row['unit_profit'] : 0.0;
            $stockVal = round($curStock * $rateNum, 2);
            $stockSellVal = round($curStock * $sellNum, 2);
            $stockExpPl = round($curStock * $unitPlNum, 2);
            $extraStockCost += $stockVal;
            $extraStockSelling += $stockSellVal;
            $extraStockExpPl += $stockExpPl;
            $rowTotalCost = is_numeric($row['total_cost']) ? round((float)$row['total_cost'] + $stockVal, 2) : $row['total_cost'];
            $rowTotalSelling = round((float)$row['total_selling'] + $stockSellVal, 2);
            $rowExpectedPl = is_numeric($row['expected_profit']) ? round((float)$row['expected_profit'] + $stockExpPl, 2) : $row['expected_profit'];
            $genQty = max((float)$row['generated_qty'], (float)$row['sold_qty'] + $curStock);
            $rows[] = $toRow([
                'BATCH CODE' => $row['batch_no'] . "\n" . $row['batch_date'],
                'CONCERN' => $row['concern'],
                'ITEM NAME' => $row['item_name'],
                'BRAND NAME' => $row['brand_name'],
                'VARIANT CODE' => $row['variant_code'],
                'ATTRIBUTES' => $row['attributes'],
                'HSN CODE' => $row['hsn_code'],
                'SUPPLIER / BUYERS' => $row['supplier_buyers'],
                'IN STOCK' => $formatQty($genQty),
                'SOLD' => $formatQty($row['sold_qty']),
                'CURRENT STOCK' => $formatQty($curStock),
                'STOCK VALUE' => $stockVal,
                'STOCK EXPECTED P/L' => $stockExpPl,
                'PURCHASE RATE' => $row['purchase_rate'],
                'SELLING PRICE' => $row['selling_price'],
                'UNIT P/L' => $row['unit_profit'],
                'MARGIN %' => $row['margin_percent'],
                'TOTAL COST' => $rowTotalCost,
                'TOTAL SELLING' => $rowTotalSelling,
                'GST AMOUNT' => $row['gst_amount'],
                'EXPECTED P/L' => $rowExpectedPl,
                'REALIZED P/L' => $row['realized_profit'],
                'STATUS' => $row['status'],
            ]);
        }

        if ($includeUnsoldStock) {
            foreach ($stockMap as $sKey => $sr) {
                if (isset($seenStockKeys[$sKey])) continue;
                $curStock = (float)$sr['qty'];
                $cost = (float)$sr['cost_price'];
                $sell = (float)$sr['price'];
                $costKnown = $cost > 0;
                if ($onlyCosted && !$costKnown) {
                    continue;
                }
                $uSell = round($curStock * $sell, 2);
                $extraStockSelling += $uSell;
                if ($costKnown) {
                    $unitPl = round($sell - $cost, 2);
                    $margin = $sell > 0 ? round(($unitPl / $sell) * 100, 2) : 0.0;
                    $uCost = round($curStock * $cost, 2);
                    $uExpPl = round($curStock * $unitPl, 2);
                    $extraStockCost += $uCost;
                    $extraStockExpPl += $uExpPl;
                } else {
                    $unitPl = 'COST MISSING';
                    $margin = 'COST MISSING';
                    $uCost = 'COST MISSING';
                    $uExpPl = 'COST MISSING';
                }
                $uFullCode = QrService::formatBrandVariantCode((int)($sr['variant_id'] ?? 0))
                    ?: (string)($sr['product_code'] ?? '-');
                $uAttrs = json_decode((string)($sr['variant_attributes'] ?? ''), true);
                $uAttrs = is_array($uAttrs) ? $uAttrs : [];
                $uAttrParts = [];
                if (!empty($sr['size']) && $sr['size'] !== '-') {
                    $uAttrParts[] = 'Size: ' . $sr['size'];
                }
                if (!empty($uAttrs['color']) && $uAttrs['color'] !== '-') {
                    $uAttrParts[] = 'Color: ' . $uAttrs['color'];
                }
                $rows[] = $toRow([
                    'BATCH CODE' => 'UNSOLD STOCK',
                    'CONCERN' => $sr['concern_name'] ?? '',
                    'ITEM NAME' => (string)($sr['variant_name'] ?? '-'),
                    'BRAND NAME' => trim((string)($sr['brand_name'] ?? '')) ?: '-',
                    'VARIANT CODE' => $uFullCode,
                    'ATTRIBUTES' => !empty($uAttrParts) ? implode(', ', $uAttrParts) : '-',
                    'HSN CODE' => $sr['hsn_code'] ?? '',
                    'SUPPLIER / BUYERS' => 'In Stock (Not Sold)',
                    'IN STOCK' => $formatQty($curStock),
                    'SOLD' => '0',
                    'CURRENT STOCK' => $formatQty($curStock),
                    'STOCK VALUE' => $uCost,
                    'STOCK EXPECTED P/L' => $uExpPl,
                    'PURCHASE RATE' => $costKnown ? $cost : 'COST MISSING',
                    'SELLING PRICE' => $sell,
                    'UNIT P/L' => $unitPl,
                    'MARGIN %' => $margin,
                    'TOTAL COST' => $uCost,
                    'TOTAL SELLING' => $uSell,
                    'GST AMOUNT' => 0,
                    'EXPECTED P/L' => $uExpPl,
                    'REALIZED P/L' => 0,
                    'STATUS' => $costKnown ? 'In Stock (Unsold)' : 'In Stock (Cost Missing)',
                ]);
            }
        }
        $overall['total_cost'] += $extraStockCost;
        $overall['total_selling'] += $extraStockSelling;
        $overall['expected_profit'] += $extraStockExpPl;

        $overallNetProfit = $overall['realized_profit'] - $overall['paid_expenses'];
        $missingCostLabel = $uncostedBatchCount > 0
            ? '; Cost missing: ' . $uncostedBatchCount . ' batch(es)'
            : '';
        if (!empty($rows) || $overall['expense_entries'] > 0) {
            $overallMargin = $overall['costed_total_selling'] > 0
                ? ($overall['expected_profit'] / $overall['costed_total_selling']) * 100
                : 0.0;
            $rows[] = $toRow([
                'BATCH CODE' => 'TOTAL GROSS (' . count($overall['batch_ids']) . ' Batches' . $missingCostLabel . ')',
                'CONCERN' => 'OVERALL',
                'IN STOCK' => $formatQty($overall['generated_qty']),
                'SOLD' => $formatQty($overall['sold_qty']),
                'MARGIN %' => $overallMargin,
                'TOTAL COST' => $overall['total_cost'],
                'TOTAL SELLING' => $overall['total_selling'],
                'GST AMOUNT' => $overall['gst_amount'],
                'EXPECTED P/L' => $overall['expected_profit'],
                'REALIZED P/L' => $overall['realized_profit'],
                'STATUS' => ($overall['expected_profit'] >= 0 ? 'GROSS PROFIT' : 'GROSS LOSS')
                    . ($uncostedBatchCount > 0 ? ' (COST MISSING)' : ''),
            ]);
            $rows[] = $toRow([
                'BATCH CODE' => 'LESS: OPERATING EXPENSES (' . $overall['expense_entries'] . ' entries; Paid: ₹' . number_format($overall['paid_expenses'], 2) . '; Pending: ₹' . number_format($overall['pending_expenses'], 2) . ')',
                'CONCERN' => 'OVERALL',
                'REALIZED P/L' => -$overall['paid_expenses'],
                'STATUS' => 'EXPENSES',
            ]);
            $rows[] = $toRow([
                'BATCH CODE' => 'FINAL NET PROFIT / LOSS (AFTER REDUCING EXPENSES)',
                'CONCERN' => 'OVERALL',
                'EXPECTED P/L' => $overall['expected_profit'],
                'REALIZED P/L' => $overallNetProfit,
                'STATUS' => $overallNetProfit > 0 ? 'NET PROFIT' : ($overallNetProfit < 0 ? 'NET LOSS' : 'BREAK-EVEN'),
            ]);
        }

        return [
            'grain' => 'Batch-wise P&L with gross, expense, and net totals',
            'note' => $reportNote,
            'headers' => $headers,
            'rows' => $rows,
            'profit_batch_count' => $profitBatchCount,
            'loss_batch_count' => $lossBatchCount,
            'uncosted_batch_count' => $uncostedBatchCount,
            'costed_selling_value' => $overall['costed_total_selling'],
            'fifo_allocation_used' => $usedFifoAllocation,
        ];
    }

    /**
     * Build a live overview from the selected modules and the same concern/date/unit scope as exports.
     */
    public static function buildLiveReportSummary(
        array $moduleKeys,
        string $startDate,
        string $endDate,
        array $concernIds,
        array $unitIds = [],
        array $stockFilters = []
    ): array {
        $selectedModules = array_fill_keys(array_values(array_unique($moduleKeys)), true);
        $financialRows = [];
        $operationRows = [];
        $cards = [];
        $revenue = 0.0;
        $expenditure = 0.0;
        $hasRevenue = false;
        $hasExpenditure = false;
        $expenditureSources = [];

        if (isset($selectedModules['profit_loss'])) {
            $profitLoss = self::fetchProfitLossDataset(
                $startDate,
                $endDate,
                $concernIds,
                'SUMMARY',
                !empty($stockFilters['include_unsold_stock']),
                !empty($stockFilters['pnl_only_costed'])
            );
            $profitLossSummary = null;
            foreach ($profitLoss['rows'] as $row) {
                if (($row[0] ?? '') === 'OVERALL') {
                    $profitLossSummary = $row;
                    break;
                }
            }
            if ($profitLossSummary === null && !empty($profitLoss['rows'])) {
                $profitLossSummary = $profitLoss['rows'][0];
            }

            if ($profitLossSummary !== null) {
                $batchCount = (int)$profitLossSummary[1];
                $generatedQty = (float)$profitLossSummary[2];
                $soldQty = (float)$profitLossSummary[3];
                $costedSelling = (float)($profitLoss['costed_selling_value'] ?? $profitLossSummary[5]);
                $expectedProfit = (float)$profitLossSummary[6];
                $realizedProfit = (float)$profitLossSummary[7];
                $uncostedBatchCount = (int)($profitLoss['uncosted_batch_count'] ?? 0);
                $paidExpenseEntries = (int)$profitLossSummary[9];
                $paidExpenses = (float)$profitLossSummary[10];
                $pendingExpenseEntries = (int)$profitLossSummary[11];
                $pendingExpenses = (float)$profitLossSummary[12];
                $netProfit = (float)$profitLossSummary[13];

                $cards[] = [
                    'label' => 'Generated Pieces',
                    'value' => $generatedQty,
                    'format' => 'quantity',
                    'detail' => number_format($soldQty) . ' sold',
                    'tone' => 'primary',
                ];
                $cards[] = [
                    'label' => 'Overall Margin',
                    'value' => $costedSelling > 0 ? ($expectedProfit / $costedSelling) * 100 : 0,
                    'format' => 'percentage',
                    'detail' => 'Expected profit as a percentage of selling value for costed batches'
                        . ($uncostedBatchCount > 0 ? '; ' . number_format($uncostedBatchCount) . ' batch(es) missing cost' : ''),
                    'tone' => 'primary',
                ];
                $cards[] = [
                    'label' => 'Gross Realized P/L',
                    'value' => $realizedProfit,
                    'format' => 'currency',
                    'detail' => number_format((int)($profitLoss['profit_batch_count'] ?? 0)) . ' Profit · '
                        . number_format((int)($profitLoss['loss_batch_count'] ?? 0)) . ' Loss · Net after expenses: ₹'
                        . number_format($netProfit, 2)
                        . ($uncostedBatchCount > 0 ? ' · ' . number_format($uncostedBatchCount) . ' batch(es) missing cost' : '')
                        . (!empty($profitLoss['fifo_allocation_used']) ? ' · FIFO used for unlinked POS sales' : ''),
                    'tone' => $realizedProfit >= 0 ? 'success' : 'danger',
                ];
                $cards[] = [
                    'label' => 'Operating Expenses',
                    'value' => $paidExpenses,
                    'format' => 'currency',
                    'detail' => number_format($paidExpenseEntries) . ' paid · ' . number_format($pendingExpenseEntries) . ' pending (₹' . number_format($pendingExpenses, 2) . ')',
                    'tone' => 'warning',
                ];

                $financialRows[] = ['label' => 'Expected batch P/L', 'records' => $batchCount, 'amount' => $expectedProfit];
                $financialRows[] = ['label' => 'Gross realized P/L', 'records' => $batchCount, 'amount' => $realizedProfit];
                $financialRows[] = ['label' => 'Paid operating expenses', 'records' => $paidExpenseEntries, 'amount' => $paidExpenses];
                $financialRows[] = ['label' => 'Pending operating expenses', 'records' => $pendingExpenseEntries, 'amount' => $pendingExpenses];
                $financialRows[] = ['label' => 'Net realized P/L', 'records' => $batchCount, 'amount' => $netProfit];
            }
        }

        $billTypes = [];
        if (isset($selectedModules['billing'])) {
            $billTypes[] = 0;
        }
        if (isset($selectedModules['direct_billing'])) {
            $billTypes[] = 1;
        }
        if (!empty($billTypes)) {
            $typeList = implode(',', $billTypes);
            [$where, $params] = self::buildWhere(
                'si.concern_id',
                'si.invoice_date',
                false,
                $startDate,
                $endDate,
                $concernIds,
                null,
                [],
                ['si.voided_at IS NULL', "si.is_direct_bill IN ($typeList)"]
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(si.net_amount), 0) AS amount
                 FROM sales_invoices si $where",
                $params
            )[0] ?? [];
            $invoiceCount = (int)($aggregate['record_count'] ?? 0);
            $revenue = (float)($aggregate['amount'] ?? 0);
            $hasRevenue = true;
            $financialRows[] = [
                'label' => 'Sales invoices',
                'records' => $invoiceCount,
                'amount' => $revenue,
            ];
            $cards[] = [
                'label' => 'Sales Revenue',
                'value' => $revenue,
                'format' => 'currency',
                'detail' => number_format($invoiceCount) . ' non-voided invoice(s)',
                'tone' => 'success',
            ];
        }

        if (isset($selectedModules['purchase_billing']) || isset($selectedModules['purchase_stocks'])) {
            [$where, $params] = self::buildWhere(
                'pb.concern_id',
                'pb.bill_date',
                false,
                $startDate,
                $endDate,
                $concernIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(pb.net_amount), 0) AS amount
                 FROM purchase_bills pb $where",
                $params
            )[0] ?? [];
            $billCount = (int)($aggregate['record_count'] ?? 0);
            $amount = (float)($aggregate['amount'] ?? 0);
            $expenditure += $amount;
            $hasExpenditure = true;
            $expenditureSources[] = 'Purchase bills';
            $financialRows[] = [
                'label' => 'Purchase bills',
                'records' => $billCount,
                'amount' => $amount,
            ];
        }

        if (isset($selectedModules['expense'])) {
            [$where, $params] = self::buildWhere(
                'e.concern_id',
                'e.expense_date',
                false,
                $startDate,
                $endDate,
                $concernIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(e.amount), 0) AS amount
                 FROM expenses e $where",
                $params
            )[0] ?? [];
            $expenseCount = (int)($aggregate['record_count'] ?? 0);
            $amount = (float)($aggregate['amount'] ?? 0);
            $expenditure += $amount;
            $hasExpenditure = true;
            $expenditureSources[] = 'Operating expenses';
            $financialRows[] = [
                'label' => 'Operating expenses',
                'records' => $expenseCount,
                'amount' => $amount,
            ];
        }

        if ($hasExpenditure) {
            $cards[] = [
                'label' => 'Recorded Expenditure',
                'value' => $expenditure,
                'format' => 'currency',
                'detail' => implode(' + ', $expenditureSources),
                'tone' => 'danger',
            ];
        }

        if ($hasRevenue || $hasExpenditure) {
            $cards[] = [
                'label' => 'Net Operating Balance',
                'value' => $revenue - $expenditure,
                'format' => 'currency',
                'detail' => $hasExpenditure
                    ? 'Sales less selected purchase bills and expense vouchers'
                    : 'No purchase or expense modules included',
                'tone' => ($revenue - $expenditure) >= 0 ? 'primary' : 'warning',
            ];
        }

        if (isset($selectedModules['cutting_wastage'])) {
            [$where, $params] = self::buildWhere(
                'cl.concern_id',
                'cl.created_at',
                true,
                $startDate,
                $endDate,
                $concernIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(cl.cut_pieces), 0) AS output_qty,
                        COALESCE(SUM(cl.wastage_qty), 0) AS secondary_qty
                 FROM cutting_logs cl $where",
                $params
            )[0] ?? [];
            $operationRows[] = [
                'label' => 'Cutting',
                'records' => (int)($aggregate['record_count'] ?? 0),
                'output_label' => 'Cut pieces',
                'output_qty' => (float)($aggregate['output_qty'] ?? 0),
                'output_format' => 'quantity',
                'secondary_label' => 'Wastage',
                'secondary_qty' => (float)($aggregate['secondary_qty'] ?? 0),
                'secondary_format' => 'quantity',
            ];
        }

        if (isset($selectedModules['stitching_wastage'])) {
            [$where, $params] = self::buildWhere(
                'sl.concern_id',
                'sl.created_at',
                true,
                $startDate,
                $endDate,
                $concernIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(sl.stitched_pieces), 0) AS output_qty,
                        COALESCE(SUM(sl.wastage_pieces), 0) AS secondary_qty
                 FROM stitching_logs sl $where",
                $params
            )[0] ?? [];
            $operationRows[] = [
                'label' => 'Stitching',
                'records' => (int)($aggregate['record_count'] ?? 0),
                'output_label' => 'Stitched pieces',
                'output_qty' => (float)($aggregate['output_qty'] ?? 0),
                'output_format' => 'quantity',
                'secondary_label' => 'Wastage',
                'secondary_qty' => (float)($aggregate['secondary_qty'] ?? 0),
                'secondary_format' => 'quantity',
            ];
        }

        if (isset($selectedModules['qc_stocks'])) {
            [$where, $params] = self::buildWhere(
                'qc.concern_id',
                'qc.created_at',
                true,
                $startDate,
                $endDate,
                $concernIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(qc.passed_qty), 0) AS output_qty,
                        COALESCE(SUM(qc.rejected_qty), 0) AS secondary_qty
                 FROM qc_inspections qc $where",
                $params
            )[0] ?? [];
            $operationRows[] = [
                'label' => 'Quality control',
                'records' => (int)($aggregate['record_count'] ?? 0),
                'output_label' => 'Passed pieces',
                'output_qty' => (float)($aggregate['output_qty'] ?? 0),
                'output_format' => 'quantity',
                'secondary_label' => 'Rejected',
                'secondary_qty' => (float)($aggregate['secondary_qty'] ?? 0),
                'secondary_format' => 'quantity',
            ];
        }

        if (isset($selectedModules['inward'])) {
            [$where, $params] = self::buildWhere(
                'i.concern_id',
                'i.inward_date',
                false,
                $startDate,
                $endDate,
                $concernIds,
                'i.production_unit_id',
                $unitIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(DISTINCT i.id) AS record_count,
                        COALESCE(SUM(ii.accepted_qty), 0) AS output_qty,
                        COALESCE(SUM(ii.rejected_qty), 0) AS secondary_qty
                 FROM inwards i
                 LEFT JOIN inward_items ii ON ii.inward_id = i.id
                 $where",
                $params
            )[0] ?? [];
            $operationRows[] = [
                'label' => 'Goods inward',
                'records' => (int)($aggregate['record_count'] ?? 0),
                'output_label' => 'Accepted quantity',
                'output_qty' => (float)($aggregate['output_qty'] ?? 0),
                'output_format' => 'quantity',
                'secondary_label' => 'Rejected quantity',
                'secondary_qty' => (float)($aggregate['secondary_qty'] ?? 0),
                'secondary_format' => 'quantity',
            ];
        }

        if (isset($selectedModules['outward']) || isset($selectedModules['cutting_outwards'])) {
            $extraWhere = isset($selectedModules['outward']) || !isset($selectedModules['cutting_outwards'])
                ? []
                : ['o.cutting_id IS NOT NULL'];
            [$where, $params] = self::buildWhere(
                'o.concern_id',
                'o.outward_date',
                false,
                $startDate,
                $endDate,
                $concernIds,
                'o.production_unit_id',
                $unitIds,
                $extraWhere
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(DISTINCT o.id) AS record_count, COALESCE(SUM(oi.total_qty), 0) AS output_qty
                 FROM outwards o
                 LEFT JOIN (
                     SELECT outward_id, SUM(qty) AS total_qty
                     FROM outward_items
                     GROUP BY outward_id
                 ) oi ON oi.outward_id = o.id
                 $where",
                $params
            )[0] ?? [];
            $operationRows[] = [
                'label' => 'Outward dispatches',
                'records' => (int)($aggregate['record_count'] ?? 0),
                'output_label' => 'Dispatched quantity',
                'output_qty' => (float)($aggregate['output_qty'] ?? 0),
                'output_format' => 'quantity',
                'secondary_label' => '',
                'secondary_qty' => 0.0,
                'secondary_format' => 'quantity',
            ];
        }

        if (isset($selectedModules['return_exchange'])) {
            [$where, $params] = self::buildWhere(
                're.concern_id',
                're.return_date',
                false,
                $startDate,
                $endDate,
                $concernIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(*) AS record_count, COALESCE(SUM(re.returned_qty), 0) AS output_qty,
                        COALESCE(SUM(re.exchange_qty), 0) AS secondary_qty
                 FROM returns_exchanges re $where",
                $params
            )[0] ?? [];
            $operationRows[] = [
                'label' => 'Customer returns / exchanges',
                'records' => (int)($aggregate['record_count'] ?? 0),
                'output_label' => 'Returned quantity',
                'output_qty' => (float)($aggregate['output_qty'] ?? 0),
                'output_format' => 'quantity',
                'secondary_label' => 'Exchange quantity',
                'secondary_qty' => (float)($aggregate['secondary_qty'] ?? 0),
                'secondary_format' => 'quantity',
            ];
        }

        if (isset($selectedModules['stocks'])) {
            [$where, $params] = self::buildWhere(
                's.concern_id',
                null,
                false,
                $startDate,
                $endDate,
                $concernIds,
                'location',
                $unitIds
            );
            $aggregate = DB::fetchAll(
                "SELECT COUNT(DISTINCT s.variant_id) AS sku_count, COALESCE(SUM(s.qty), 0) AS on_hand_qty,
                        COALESCE(SUM(s.qty * v.price), 0) AS valuation
                 FROM stocks s
                 JOIN variants v ON s.variant_id = v.id
                 $where",
                $params
            )[0] ?? [];
            $onHandQty = (float)($aggregate['on_hand_qty'] ?? 0);
            $valuation = (float)($aggregate['valuation'] ?? 0);
            $skuCount = (int)($aggregate['sku_count'] ?? 0);
            $cards[] = [
                'label' => 'Current Stock',
                'value' => $onHandQty,
                'format' => 'quantity',
                'detail' => number_format($skuCount) . ' variant(s) · ₹' . number_format($valuation, 2) . ' at selling price',
                'tone' => 'primary',
            ];
            $operationRows[] = [
                'label' => 'Live stock snapshot',
                'records' => $skuCount,
                'output_label' => 'On-hand quantity',
                'output_qty' => $onHandQty,
                'output_format' => 'quantity',
                'secondary_label' => 'Selling-price value',
                'secondary_qty' => $valuation,
                'secondary_format' => 'currency',
            ];
        }

        return [
            'cards' => $cards,
            'financial_rows' => $financialRows,
            'operation_rows' => $operationRows,
            'financial_note' => isset($selectedModules['profit_loss'])
                ? 'Expected P/L uses batch quantity and variant cost/selling prices. Realized P/L uses batch-linked sales less the cost of sold items; paid operating expenses are deducted from net P/L, while pending expenses are shown separately.'
                : 'Net operating balance is sales less selected purchase bills and expense vouchers. Returns/exchanges are shown as quantities because a consistent credit value is not available for every record.',
            'stock_note' => 'Stock figures are current live balances and are not restricted by the selected date range.',
        ];
    }

    /**
     * Selectable column/attribute groups for Variant-wise and custom column exports.
     */
    public static function getVariantAttributeOptions(): array {
        return [
            'doc_ref'       => ['label' => 'Document / Batch / Concern', 'icon' => 'bi-hash'],
            'product_code'  => ['label' => 'Product Code / SKU', 'icon' => 'bi-upc-scan'],
            'variant_name'  => ['label' => 'Variant / Item Name', 'icon' => 'bi-tag'],
            'size'          => ['label' => 'Size', 'icon' => 'bi-rulers'],
            'color'         => ['label' => 'Color', 'icon' => 'bi-palette'],
            'catalog_brand' => ['label' => 'Catalog / Brand / Design', 'icon' => 'bi-diagram-3'],
            'weight'        => ['label' => 'Weight', 'icon' => 'bi-speedometer2'],
            'cost_price'    => ['label' => 'Cost / Unit Price', 'icon' => 'bi-cash'],
            'selling_price' => ['label' => 'Selling Price', 'icon' => 'bi-currency-rupee'],
            'mrp'           => ['label' => 'MRP', 'icon' => 'bi-tags'],
            'quantities'    => ['label' => 'Quantities (Stock/Cut/Sold/etc.)', 'icon' => 'bi-123'],
            'valuation'     => ['label' => 'Amounts / Tax / Valuation', 'icon' => 'bi-calculator'],
            'dates_status'  => ['label' => 'Dates / Location / Status', 'icon' => 'bi-calendar-check'],
        ];
    }

    /**
     * Map any dataset column header to its attribute group key.
     */
    public static function classifyHeaderAttribute(string $header): string {
        $h = strtolower(trim($header));
        if (preg_match('/^(product code|target product code|item code|code|sku|coupon code|asset code|staff code)$/', $h)) {
            return 'product_code';
        }
        if (preg_match('/(variant|item name|target variant|title|asset name|program name|cutting name|stitching name|^name$)/', $h)) {
            return 'variant_name';
        }
        if (preg_match('/(^size$|selected sizes)/', $h)) {
            return 'size';
        }
        if (str_contains($h, 'color')) {
            return 'color';
        }
        if (preg_match('/(catalog|brand|design|style code|category|department|designation)/', $h)) {
            return 'catalog_brand';
        }
        if (preg_match('/(weight|\bwt\b)/', $h)) {
            return 'weight';
        }
        if (preg_match('/(^mrp$)/', $h)) {
            return 'mrp';
        }
        if (preg_match('/(cost price|unit price|unit cost|cost\/pc|last unit price|selling rate|base salary)/', $h)) {
            return 'cost_price';
        }
        if (preg_match('/(selling price|avg selling price|min price|max price)/', $h)) {
            return 'selling_price';
        }
        if (preg_match('/(qty|quantity|pieces|pcs|inspected|passed|rework|rejected|in transit|boxes|count|skus|entries|rolls count|used count|max uses)/', $h)) {
            return 'quantities';
        }
        if (preg_match('/(amount|total|valuation|value|subtotal|tax|gst|discount|loss|received|min redemption|current value|purchase cost)/', $h)) {
            return 'valuation';
        }
        if (preg_match('/(date|created at|updated at|expires at|status|location|warehouse|severity|condition|restock|reason|action|qr payload|note|description)/', $h)) {
            return 'dates_status';
        }
        return 'doc_ref';
    }

    /**
     * Filter a dataset's headers & rows to only include columns belonging to $selectedAttrs.
     */
    public static function applyColumnFilter(array $dataset, array $selectedAttrs): array {
        if (empty($selectedAttrs) || empty($dataset['headers'])) {
            return $dataset;
        }
        $keepIndexes = [];
        $newHeaders = [];
        foreach ($dataset['headers'] as $idx => $hdr) {
            $attrKey = self::classifyHeaderAttribute((string)$hdr);
            if (in_array($attrKey, $selectedAttrs, true)) {
                $keepIndexes[] = $idx;
                $newHeaders[] = $hdr;
            }
        }
        if (empty($keepIndexes)) {
            return [
                'key'          => $dataset['key'] ?? '',
                'title'        => $dataset['title'] ?? '',
                'detail_level' => $dataset['detail_level'] ?? 'SUMMARY',
                'is_snapshot'  => $dataset['is_snapshot'] ?? false,
                'grain'        => $dataset['grain'] ?? '',
                'note'         => trim(($dataset['note'] ? $dataset['note'] . ' | ' : '') . 'None of the selected attribute columns apply to this module.'),
                'headers'      => [],
                'rows'         => [],
            ];
        }
        $newRows = [];
        foreach ($dataset['rows'] as $row) {
            $vals = array_values($row);
            $filtered = [];
            foreach ($keepIndexes as $idx) {
                $filtered[] = $vals[$idx] ?? '';
            }
            $newRows[] = $filtered;
        }
        $dataset['headers'] = $newHeaders;
        $dataset['rows'] = $newRows;
        return $dataset;
    }

    /**
     * Formula-injection-safe CSV cell escaping + unformatted numeric decimals (Phase 4).
     */
    public static function sanitizeCsvCell($value): string {
        if ($value === null) {
            return '';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        $str = (string)$value;
        // Keep pure numeric strings unformatted (no ₹ or commas) for spreadsheet math
        if (preg_match('/^[+-]?\d+(?:\.\d+)?$/', trim($str))) {
            return trim($str);
        }
        // Neutralize spreadsheet formula injection (=, +, -, @, tab, CR)
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Build scope metadata for export headers & print view.
     */
    public static function buildScopeMetadata(string $startDate, string $endDate, array $concernIds, array $unitIds, string $detailLevel): array {
        $scopeLabel = 'All Business Concerns (Consolidated)';
        if (!empty($concernIds)) {
            $ph = implode(',', array_fill(0, count($concernIds), '?'));
            $cRows = DB::fetchAll("SELECT name, code FROM concerns WHERE id IN ($ph) ORDER BY name ASC", $concernIds);
            if (!empty($cRows)) {
                $scopeLabel = implode(', ', array_map(static fn($c) => $c['name'] . ' (' . $c['code'] . ')', $cRows));
            }
        }

        $unitLabel = 'All Warehouses / Units';
        if (!empty($unitIds)) {
            $ph = implode(',', array_fill(0, count($unitIds), '?'));
            $uRows = DB::fetchAll("SELECT name, code FROM production_units WHERE id IN ($ph) ORDER BY name ASC", $unitIds);
            if (!empty($uRows)) {
                $unitLabel = implode(', ', array_map(static fn($u) => $u['name'] . ' (' . $u['code'] . ')', $uRows));
            }
        }

        return [
            'scope'        => $scopeLabel,
            'warehouses'   => $unitLabel,
            'period'       => date('d M Y', strtotime($startDate)) . ' to ' . date('d M Y', strtotime($endDate)),
            'period_raw'   => $startDate . ' to ' . $endDate,
            'detail_level' => strtoupper($detailLevel),
            'generated_by' => Auth::user()['name'] ?? 'System User',
            'generated_at' => date('d M Y, h:i A'),
        ];
    }

    /**
     * Fetch cascading filter options (categories, subcategories, sub-subcategories, products)
     * for on-hand stocks (s.qty > 0) within the selected concerns.
     */
    public static function getStockFilterOptions(array $concernIds): array {
        $where = 'WHERE s.qty > 0';
        $params = [];
        if (!empty($concernIds)) {
            $ph = implode(',', array_fill(0, count($concernIds), '?'));
            $where .= " AND s.concern_id IN ($ph)";
            $params = array_values($concernIds);
        }

        $rows = DB::fetchAll(
            "SELECT DISTINCT
                v.id AS variant_id,
                v.product_code,
                v.name AS variant_name,
                v.size,
                COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0)) AS category_id,
                c_cat.name AS category_name,
                COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0)) AS subcategory_id,
                sub.name AS subcategory_name,
                COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0)) AS sub_sub_category_id,
                ssc.name AS sub_subcategory_name
             FROM stocks s
             JOIN variants v ON s.variant_id = v.id
             LEFT JOIN catalogs cat ON v.catalog_id = cat.id
             LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
             LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
             LEFT JOIN categories c_cat ON c_cat.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
             $where
             ORDER BY v.name ASC",
            $params
        );

        $categories = [];
        $subcategories = [];
        $subSubcategories = [];
        $products = [];

        foreach ($rows as $r) {
            $cid = (int)($r['category_id'] ?? 0);
            $scid = (int)($r['subcategory_id'] ?? 0);
            $sscid = (int)($r['sub_sub_category_id'] ?? 0);
            $vid = (int)$r['variant_id'];

            if ($cid > 0 && !empty($r['category_name'])) {
                $categories[$cid] = ['id' => $cid, 'name' => $r['category_name']];
            }
            if ($scid > 0 && !empty($r['subcategory_name'])) {
                $subcategories[$scid] = ['id' => $scid, 'name' => $r['subcategory_name'], 'category_id' => $cid];
            }
            if ($sscid > 0 && !empty($r['sub_subcategory_name'])) {
                $subSubcategories[$sscid] = ['id' => $sscid, 'name' => $r['sub_subcategory_name'], 'subcategory_id' => $scid, 'category_id' => $cid];
            }
            $label = trim(($r['product_code'] ? $r['product_code'] . ' - ' : '') . $r['variant_name'] . ($r['size'] ? ' (' . $r['size'] . ')' : ''));
            $products[$vid] = [
                'id'                  => $vid,
                'name'                => $label,
                'category_id'         => $cid,
                'subcategory_id'      => $scid,
                'sub_sub_category_id' => $sscid,
            ];
        }

        usort($categories, static fn($a, $b) => strcmp($a['name'], $b['name']));
        usort($subcategories, static fn($a, $b) => strcmp($a['name'], $b['name']));
        usort($subSubcategories, static fn($a, $b) => strcmp($a['name'], $b['name']));

        return [
            'categories'        => array_values($categories),
            'subcategories'     => array_values($subcategories),
            'sub_subcategories' => array_values($subSubcategories),
            'products'          => array_values($products),
        ];
    }

    /**
     * Stream a consolidated multi-module UTF-8 BOM CSV, Excel (.xls), or Printable HTML view.
     */
    public static function streamExport(
        array $moduleKeys,
        string $startDate,
        string $endDate,
        array $concernIds,
        array $unitIds,
        string $format = 'csv',
        string $detailLevel = 'SUMMARY',
        array $selectedAttrs = [],
        array $stockFilters = []
    ): void {
        $format = strtolower(trim($format));
        $detailLevel = strtoupper(trim($detailLevel));
        $filenameBase = 'Data_Export_Center_' . $detailLevel . '_' . $startDate . '_to_' . $endDate;

        $datasets = [];
        $totalRows = 0;
        foreach ($moduleKeys as $key) {
            $ds = self::fetchModuleDataset($key, $startDate, $endDate, $concernIds, $unitIds, $detailLevel, $stockFilters);
            if ($key !== 'profit_loss' && !empty($selectedAttrs)) {
                $ds = self::applyColumnFilter($ds, $selectedAttrs);
            }
            $totalRows += count($ds['rows']);
            $datasets[] = $ds;
        }

        $meta = self::buildScopeMetadata($startDate, $endDate, $concernIds, $unitIds, $detailLevel);

        if ($format === 'print') {
            $printOverview = self::buildLiveReportSummary(
                $moduleKeys,
                $startDate,
                $endDate,
                $concernIds,
                $unitIds
            );
            $oversized = $totalRows > self::PRINT_MAX_ROWS;
            $printDatasets = $datasets;
            $printMeta = $meta;
            $printTotalRows = $totalRows;
            $printMaxRows = self::PRINT_MAX_ROWS;
            $printOversized = $oversized;
            require dirname(__DIR__) . '/views/export_center/print.php';
            exit;
        }

        if ($format === 'xls') {
            if (!headers_sent()) {
                header('Content-Type: application/vnd.ms-excel; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filenameBase . '.xls"');
                header('Cache-Control: max-age=0');
            }
            echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40"><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">';
            echo '<style>
                body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; color: #1e293b; }
                .title { font-size: 16pt; font-weight: bold; color: #1e3a8a; }
                .sub { font-size: 10pt; color: #64748b; }
                .meta-lbl { font-weight: bold; color: #334155; width: 140px; }
                .sec-hdr { font-size: 12pt; font-weight: bold; color: #1e3a8a; background: #eff6ff; padding: 6px; border: 1px solid #bfdbfe; }
                .sec-note { font-size: 9.5pt; color: #475569; background: #f8fafc; padding: 4px 6px; border: 1px solid #e2e8f0; }
                th { background: #1d4ed8; color: #ffffff; font-weight: bold; border: 1px solid #1e40af; padding: 6px 8px; text-align: left; }
                td { border: 1px solid #cbd5e1; padding: 5px 8px; vertical-align: top; }
                .alt { background: #f8fafc; }
                .num { text-align: right; white-space: nowrap; }
                .pnl-gross td { background: #e9f8ee; color: #166534; font-weight: bold; }
                .pnl-exp td { background: #fff7ed; color: #9a3412; font-weight: bold; }
                .pnl-net td { background: #eff6ff; color: #1e3a8a; font-weight: bold; border-top: 2px solid #93c5fd; }
                .empty { color: #64748b; font-style: italic; }
            </style></head><body>';
            echo '<table><tr><td colspan="6" class="title" style="border:none;">Data Export Center - Consolidated Modules Report</td></tr>';
            echo '<tr><td colspan="6" class="sub" style="border:none;">Generated on ' . htmlspecialchars($meta['generated_at']) . '</td></tr>';
            echo '<tr><td class="meta-lbl" style="border:none;">Scope:</td><td colspan="5" style="border:none;">' . htmlspecialchars($meta['scope']) . '</td></tr>';
            echo '<tr><td class="meta-lbl" style="border:none;">Warehouses:</td><td colspan="5" style="border:none;">' . htmlspecialchars($meta['warehouses']) . '</td></tr>';
            echo '<tr><td class="meta-lbl" style="border:none;">Period Scope:</td><td colspan="5" style="border:none;">' . htmlspecialchars($meta['period']) . '</td></tr>';
            echo '<tr><td class="meta-lbl" style="border:none;">Detail Level:</td><td colspan="5" style="border:none;">' . htmlspecialchars($meta['detail_level']) . '</td></tr>';
            echo '<tr><td class="meta-lbl" style="border:none;">Generated By:</td><td colspan="5" style="border:none;">' . htmlspecialchars($meta['generated_by']) . '</td></tr></table><br>';

            foreach ($datasets as $ds) {
                $colSpan = max(1, count($ds['headers']));
                echo '<table cellspacing="0" cellpadding="4">';
                echo '<tr><td colspan="' . $colSpan . '" class="sec-hdr">' . htmlspecialchars($ds['title']) . ' (' . count($ds['rows']) . ' records &bull; ' . htmlspecialchars($ds['grain']) . ')</td></tr>';
                if (!empty($ds['note'])) {
                    echo '<tr><td colspan="' . $colSpan . '" class="sec-note">' . htmlspecialchars($ds['note']) . '</td></tr>';
                }
                if (!empty($ds['headers'])) {
                    echo '<tr>';
                    foreach ($ds['headers'] as $h) {
                        echo '<th>' . htmlspecialchars((string)$h) . '</th>';
                    }
                    echo '</tr>';
                }
                if (empty($ds['rows'])) {
                    echo '<tr><td colspan="' . $colSpan . '" class="empty">No records found for selected filters.</td></tr>';
                } else {
                    $isPnlDataset = ($ds['key'] ?? '') === 'profit_loss';
                    foreach ($ds['rows'] as $idx => $row) {
                        $rawCells = array_values($row);
                        $firstLabel = (string)($rawCells[0] ?? '');
                        $rowCls = ($idx % 2 === 1) ? ' class="alt"' : '';
                        if ($isPnlDataset) {
                            if (str_starts_with($firstLabel, 'TOTAL GROSS')) {
                                $rowCls = ' class="pnl-gross"';
                            } elseif (str_starts_with($firstLabel, 'LESS: OPERATING EXPENSES')) {
                                $rowCls = ' class="pnl-exp"';
                            } elseif (str_starts_with($firstLabel, 'FINAL NET PROFIT / LOSS')) {
                                $rowCls = ' class="pnl-net"';
                            }
                        }
                        echo '<tr' . $rowCls . '>';
                        $formattedCells = \App\Core\MoneyFormatter::formatExportRow($row, $ds['headers']);
                        foreach ($formattedCells as $cIdx => $cell) {
                            $hdr = strtoupper(trim((string)($ds['headers'][$cIdx] ?? '')));
                            $cellStr = (string)($cell ?? '');
                            if ($hdr === 'MARGIN %' && $cellStr !== '' && is_numeric($cellStr)) {
                                $cellStr = number_format((float)$cellStr, 2) . '%';
                            }
                            $isNumericCol = in_array($hdr, [
                                'PURCHASE RATE', 'SELLING PRICE', 'UNIT P/L', 'MARGIN %',
                                'TOTAL COST', 'TOTAL SELLING', 'GST AMOUNT', 'EXPECTED P/L', 'REALIZED P/L',
                                'STOCK VALUE', 'STOCK EXPECTED P/L', 'PAID EXPENSES', 'PENDING EXPENSES', 'NET P/L'
                            ], true) || (preg_match('/(AMOUNT|TOTAL|COST|PRICE|SELLING|P\/L|GST|TAX|EXPENSES)/', $hdr) === 1);
                            $tdAttr = $isNumericCol ? ' class="num"' : '';
                            $rendered = str_replace(["\r\n", "\n", "\r"], '<br style="mso-data-placement:same-cell;">', htmlspecialchars($cellStr));
                            echo '<td' . $tdAttr . '>' . $rendered . '</td>';
                        }
                        echo '</tr>';
                    }
                }
                echo '</table><br>';
            }
            echo '</body></html>';
            exit;
        }

        // Default: UTF-8 BOM CSV with unformatted numeric decimals & formula-injection protection
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filenameBase . '.csv"');
        }
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Data Export Center - Consolidated Modules Report']);
        fputcsv($out, ['Scope', self::sanitizeCsvCell($meta['scope'])]);
        fputcsv($out, ['Warehouses', self::sanitizeCsvCell($meta['warehouses'])]);
        fputcsv($out, ['Period', $meta['period_raw']]);
        fputcsv($out, ['Detail Level', $meta['detail_level']]);
        fputcsv($out, ['Generated By', self::sanitizeCsvCell($meta['generated_by'])]);
        fputcsv($out, ['Generated At', $meta['generated_at']]);
        fputcsv($out, []);

        foreach ($datasets as $ds) {
            fputcsv($out, ['=== ' . strtoupper($ds['title']) . ' (' . count($ds['rows']) . ' records | Grain: ' . $ds['grain'] . ') ===']);
            if (!empty($ds['note'])) {
                fputcsv($out, ['Note', self::sanitizeCsvCell($ds['note'])]);
            }
            if (!empty($ds['headers'])) {
                fputcsv($out, $ds['headers']);
            }
            if (empty($ds['rows'])) {
                fputcsv($out, ['No records found for selected filters.']);
            } else {
                foreach ($ds['rows'] as $row) {
                    $csvRow = [];
                    foreach (array_values($row) as $cell) {
                        $csvRow[] = self::sanitizeCsvCell($cell);
                    }
                    fputcsv($out, $csvRow);
                }
            }
            fputcsv($out, []);
        }
        fclose($out);
        exit;
    }
}
