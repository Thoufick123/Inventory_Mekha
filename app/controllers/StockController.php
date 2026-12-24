<?php
// app/controllers/StockController.php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Core\ModuleGuard;
use App\Services\VariantLabelPriceSnapshotService;
use App\Services\StockService;
use App\Services\PurchaseStockItemOverrideService;
use App\Services\PurchaseBillSourceService;
use App\Services\StockExpiryAlertService;
use App\Services\StockLowStockAlertService;
use App\Services\VariantService;

class StockController extends Controller {
    private static bool $schemaEnsured = false;
    private static array $columnCache = [];

    private static function ensureVariantSchema(): void {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('stock_variant_schema')) {
            self::$schemaEnsured = true;
            return;
        }
        try {
            $variantColumns = array_column(DB::fetchAll("DESCRIBE variants"), 'Field');
            if (!in_array('cost_price', $variantColumns, true)) {
                DB::query("ALTER TABLE variants ADD COLUMN cost_price DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER attributes");
            }
            if (!in_array('is_complementary', $variantColumns, true)) {
                DB::query("ALTER TABLE variants ADD COLUMN is_complementary TINYINT(1) NOT NULL DEFAULT 0 AFTER mrp");
            }
        } catch (\Throwable $e) {
            // Silently fall through
        }
        self::$schemaEnsured = true;
        \App\Core\SchemaGuard::markReady('stock_variant_schema');
    }

    private static function hasTableColumn(string $table, string $column): bool {
        if (!array_key_exists($table, self::$columnCache)) {
            self::$columnCache[$table] = array_column(DB::fetchAll("SHOW COLUMNS FROM `{$table}`"), 'Field');
        }

        return in_array($column, self::$columnCache[$table], true);
    }

    private static function resolveStockLabelColor(array $variantAttributes, int $variantId, string $variantName, array $variant = []): string {
        $color = trim((string)($variantAttributes['color'] ?? ''));
        if ($color !== '') {
            return $color;
        }

        $colorQueries = [];
        if (self::hasTableColumn('qc_inspection_items', 'color')) {
            $colorQueries[] = [
                "SELECT color FROM qc_inspection_items WHERE variant_id = ? AND color IS NOT NULL AND TRIM(color) != '' ORDER BY id DESC LIMIT 1",
                [$variantId]
            ];
        }
        if (self::hasTableColumn('qc_piece_items', 'color')) {
            $colorQueries[] = [
                "SELECT color FROM qc_piece_items WHERE variant_id = ? AND color IS NOT NULL AND TRIM(color) != '' ORDER BY id DESC LIMIT 1",
                [$variantId]
            ];
        }
        if (self::hasTableColumn('stitching_items', 'color')) {
            $colorQueries[] = [
                "SELECT color FROM stitching_items WHERE variant_id = ? AND color IS NOT NULL AND TRIM(color) != '' ORDER BY id DESC LIMIT 1",
                [$variantId]
            ];
        }
        if (self::hasTableColumn('cutting_items', 'color')) {
            $colorQueries[] = [
                "SELECT color FROM cutting_items WHERE (variant_id = ? OR (catalog_id IS NOT NULL AND catalog_id = ?)) AND color IS NOT NULL AND TRIM(color) != '' ORDER BY id DESC LIMIT 1",
                [$variantId, (int)($variant['catalog_id'] ?? 0)]
            ];
        }

        foreach ($colorQueries as [$sql, $params]) {
            $sourceColor = DB::fetchValue($sql, $params);
            if ($sourceColor !== false && $sourceColor !== null && trim((string)$sourceColor) !== '') {
                return trim((string)$sourceColor);
            }
        }

        if (preg_match('/\(([^)]+)\)/', (string)($variant['name'] ?? ''), $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\(([^)]+)\)/', (string)$variantName, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private static function batchResolveStockLabelColors(array $variantIds): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn($id) => $id > 0)));
        if (empty($ids)) {
            return [];
        }
        $resolved = [];
        $tables = ['qc_inspection_items', 'qc_piece_items', 'stitching_items', 'cutting_items'];
        foreach ($tables as $tbl) {
            $missing = array_values(array_diff($ids, array_keys($resolved)));
            if (empty($missing)) {
                break;
            }
            if (!self::hasTableColumn($tbl, 'color')) {
                continue;
            }
            $ph = implode(',', array_fill(0, count($missing), '?'));
            $rows = DB::fetchAll(
                "SELECT t.variant_id, t.color
                 FROM `{$tbl}` t
                 INNER JOIN (
                     SELECT variant_id, MAX(id) AS max_id
                     FROM `{$tbl}`
                     WHERE variant_id IN ({$ph}) AND color IS NOT NULL AND TRIM(color) != ''
                     GROUP BY variant_id
                 ) latest ON latest.max_id = t.id",
                $missing
            );
            foreach ($rows as $row) {
                $vid = (int)$row['variant_id'];
                $val = trim((string)($row['color'] ?? ''));
                if ($val !== '' && !isset($resolved[$vid])) {
                    $resolved[$vid] = $val;
                }
            }
        }
        return $resolved;
    }

    private static function batchResolveStockLabelDesigns(array $variantIds): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn($id) => $id > 0)));
        if (empty($ids)) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::fetchAll(
            "SELECT si.variant_id, COALESCE(NULLIF(TRIM(pbi.pattern), ''), NULLIF(TRIM(pbi.specification), '')) AS design_val
             FROM stitching_items si
             INNER JOIN (
                 SELECT si2.variant_id, MAX(si2.id) AS max_id
                 FROM stitching_items si2
                 JOIN cutting_items ci2 ON ci2.id = si2.cutting_item_id
                 JOIN program_rolls pr2 ON pr2.id = ci2.program_roll_id
                 JOIN purchase_bill_items pbi2 ON pbi2.id = pr2.purchase_bill_item_id
                 WHERE si2.variant_id IN ({$ph})
                   AND (TRIM(COALESCE(pbi2.pattern, '')) != '' OR TRIM(COALESCE(pbi2.specification, '')) != '')
                 GROUP BY si2.variant_id
             ) latest ON latest.max_id = si.id
             JOIN cutting_items ci ON ci.id = si.cutting_item_id
             JOIN program_rolls pr ON pr.id = ci.program_roll_id
             JOIN purchase_bill_items pbi ON pbi.id = pr.purchase_bill_item_id",
            $ids
        );
        $resolved = [];
        foreach ($rows as $row) {
            $vid = (int)$row['variant_id'];
            $val = trim((string)($row['design_val'] ?? ''));
            if ($val !== '' && !isset($resolved[$vid])) {
                $resolved[$vid] = $val;
            }
        }
        return $resolved;
    }

    private static function resolveStockLabelDesign(array $stock, array $variantAttributes, int $variantId): string {
        $rollDesign = DB::fetchValue(
            "SELECT COALESCE(NULLIF(TRIM(pbi.pattern), ''), NULLIF(TRIM(pbi.specification), ''))
             FROM stitching_items si
             JOIN cutting_items ci ON ci.id = si.cutting_item_id
             JOIN program_rolls pr ON pr.id = ci.program_roll_id
             JOIN purchase_bill_items pbi ON pbi.id = pr.purchase_bill_item_id
             WHERE si.variant_id = ?
               AND (
                   TRIM(COALESCE(pbi.pattern, '')) != ''
                   OR TRIM(COALESCE(pbi.specification, '')) != ''
               )
             ORDER BY si.id DESC
             LIMIT 1",
            [$variantId]
        );
        if ($rollDesign !== false && $rollDesign !== null && trim((string)$rollDesign) !== '') {
            return trim((string)$rollDesign);
        }

        foreach (array_merge($variantAttributes, (array)($variantAttributes['custom_attributes'] ?? [])) as $name => $value) {
            if (in_array(strtolower(trim((string)$name)), ['design', 'pattern'], true) && is_scalar($value) && trim((string)$value) !== '') {
                return trim((string)$value);
            }
        }

        $design = trim((string)($stock['sub_subcategory_name'] ?? ''));
        if ($design === '') {
            $pathParts = array_values(array_filter(array_map('trim', explode('>', (string)($stock['hierarchy_path'] ?? '')))));
            if (count($pathParts) > 1) {
                $design = (string)end($pathParts);
            }
        }
        if ($design === '') {
            $design = trim((string)($stock['subcategory_name'] ?? ''));
        }

        return $design !== '' && $design !== '-' ? $design : 'STANDARD';
    }

    private static function resolveStockDisplayName(array $values, bool $preferCatalogName = false): string {
        $isUsableName = static function ($value): bool {
            $value = strtolower(trim((string)$value));
            return !in_array($value, ['', '-', 'product', 'catalog item', 'catalog garment', 'unnamed product'], true);
        };

        $catalogName = trim((string)($values['catalog_name'] ?? ''));
        $variantName = trim((string)($values['variant_name'] ?? $values['name'] ?? ''));
        if ($preferCatalogName && $isUsableName($catalogName)) {
            return $catalogName;
        }
        if ($isUsableName($variantName)) {
            return $variantName;
        }

        foreach ([
            $values['sub_subcategory_name'] ?? '',
            $values['subcategory_name'] ?? '',
        ] as $candidate) {
            $candidate = trim((string)$candidate);
            if ($isUsableName($candidate)) {
                return $candidate;
            }
        }

        return 'Product';
    }

    /**
     * Resolve display name for a stock ledger row: Product Adding/Purchase items
     * use the variant name first (matching Live Inventory Stocks), while Own Production
     * items prefer the catalog/stitching label name.
     */
    private static function resolveLedgerItemName(array $row): string {
        $isOwnProduction = !empty($row['is_own_production']) || in_array((string)($row['ref_module'] ?? ''), [
            'Production QC',
            'Production QC Rework',
            'Production Inward',
            'Production Stock Adjustment',
            'Production Inward Damage',
        ], true);

        $catalogCandidate = trim((string)($row['catalog_name'] ?? ''));
        if ($catalogCandidate === '') {
            $catalogCandidate = trim((string)($row['stitching_label_name'] ?? ''));
        }

        return self::resolveStockDisplayName([
            'variant_name'         => $row['variant_name'] ?? '',
            'catalog_name'         => $catalogCandidate,
            'sub_subcategory_name' => $row['sub_subcategory_name'] ?? '',
            'subcategory_name'     => $row['subcategory_name'] ?? '',
        ], $isOwnProduction);
    }

    public function index(): void {
        self::ensureVariantSchema();
        VariantService::ensureSchema();
        PurchaseBillSourceService::ensureSchema();
        VariantLabelPriceSnapshotService::ensureSchema();
        \App\Services\StockService::consolidateLegacyLocations();
        $cid = Auth::concernId();

        $sql = "SELECT s.*, v.name AS variant_name, v.product_code, v.size, v.attributes AS variant_attributes, v.is_complementary AS variant_complementary, v.weight, v.weight_unit, v.cost_price, v.price, v.mrp,
                       v.creation_date, v.creation_month, v.creation_year,
                       COALESCE(v.label_price_snapshot, v.price) AS label_price_snapshot,
                       COALESCE(v.label_mrp_snapshot, v.mrp) AS label_mrp_snapshot,
                       v.catalog_id,
                       v.category_id, v.subcategory_id, v.is_complementary,
                       v.attributes AS variant_attributes,
                       COALESCE(c.name, 'General') AS category_name, 
                       COALESCE(sub.name, ssc.name, '-') AS subcategory_name,
                       sub.name AS filter_subcategory_name,
                       ssc.name AS sub_subcategory_name,
                       cat.name AS catalog_name, cat.style_code, cat.short_code AS whole_code, cat.hierarchy_path, cat.hsn_code AS catalog_hsn,
                       cat.gst_rate AS catalog_gst_rate, c.default_hsn AS category_default_hsn,
                       c.default_gst_rate AS category_gst_rate,
                       con.name AS concern_name, con.code AS concern_code,
                       stock_brand.name AS brand_name,
                       latest_inbound.ref_module AS latest_inbound_module,
                       pbi_selected.id AS purchase_item_id,
                       pbi_selected.purchase_date AS purchase_item_purchase_date,
                       pbi_selected.expiry_date AS purchase_item_expiry_date,
                       v.expiry_date,
                       COALESCE(pbi_selected.expiry_date, v.expiry_date) AS resolved_expiry_date,
                       pbi_selected.mrp AS purchase_item_mrp,
                       pbi_selected.selling_price AS purchase_item_selling_price,
                       pbi_selected.hsn_code AS purchase_item_hsn,
                       pbi_selected.gst_rate AS purchase_item_gst_rate,
                       COALESCE(
                           NULLIF(v.mrp, 0),
                           NULLIF((
                               SELECT si_mrp.base_price
                               FROM stitching_items si_mrp
                               JOIN stitching_logs sl_mrp ON sl_mrp.id = si_mrp.stitching_id
                               WHERE sl_mrp.concern_id = s.concern_id
                                 AND (
                                     si_mrp.variant_id = v.id
                                     OR (
                                         v.catalog_id IS NOT NULL
                                         AND si_mrp.catalog_id = v.catalog_id
                                         AND LOWER(TRIM(COALESCE(si_mrp.size, ''))) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(COALESCE(v.size, ''))) COLLATE utf8mb4_unicode_ci
                                     )
                                 )
                                 AND si_mrp.base_price > 0
                               ORDER BY CASE WHEN si_mrp.variant_id = v.id THEN 0 ELSE 1 END, si_mrp.id DESC
                               LIMIT 1
                           ), 0),
                           NULLIF(pbi_selected.mrp, 0),
                           NULLIF(v.label_mrp_snapshot, 0),
                           0
                       ) AS resolved_mrp,
                       COALESCE(
                           NULLIF((SELECT MIN(v_src.id) FROM variants v_src WHERE v_src.product_code = v.product_code AND v.product_code IS NOT NULL AND v.product_code != ''), 0),
                           v.id
                       ) AS canonical_variant_id,
                       COALESCE((
                           SELECT SUM(sl_own.qty_in)
                           FROM stock_ledger sl_own
                           WHERE sl_own.concern_id = s.concern_id
                             AND sl_own.variant_id = s.variant_id
                             AND sl_own.ref_module IN ('Production QC', 'Production QC Rework', 'Production Inward', 'Production Stock Adjustment', 'Production Inward Damage')
                       ), 0) AS own_in_qty,
                       COALESCE((
                           SELECT SUM(sl_pur.qty_in)
                           FROM stock_ledger sl_pur
                           WHERE sl_pur.concern_id = s.concern_id
                             AND sl_pur.variant_id = s.variant_id
                             AND sl_pur.ref_module IN ('Purchase Inward', 'Purchase Inward Item', 'Purchase Stock Adjustment')
                       ), 0) AS purchase_in_qty,
                       CASE
                           WHEN EXISTS (
                               SELECT 1 FROM stock_ledger sl_prod
                               JOIN variants v_prod ON v_prod.id = sl_prod.variant_id
                               WHERE (sl_prod.variant_id = v.id
                                      OR (v.product_code IS NOT NULL AND v.product_code != '' AND v_prod.product_code = v.product_code))
                                 AND sl_prod.ref_module IN ('Production QC', 'Production QC Rework', 'Production Inward', 'Production Stock Adjustment', 'Production Inward Damage')
                                 AND (
                                     sl_prod.concern_id = s.concern_id
                                     OR EXISTS (
                                         SELECT 1 FROM inward_items ii_tr
                                         JOIN inwards inw_tr ON ii_tr.inward_id = inw_tr.id
                                         WHERE ii_tr.variant_id = v.id
                                           AND (inw_tr.outward_id IS NOT NULL OR inw_tr.from_concern_id IS NOT NULL)
                                     )
                                 )
                           ) THEN 'own'
                           WHEN EXISTS (
                               SELECT 1 FROM qc_inspection_items qii_chk
                               JOIN variants v_qii ON v_qii.id = qii_chk.variant_id
                               WHERE qii_chk.variant_id = s.variant_id
                                  OR (v.product_code IS NOT NULL AND v.product_code != '' AND v_qii.product_code = v.product_code
                                      AND EXISTS (
                                          SELECT 1 FROM inward_items ii_tr
                                          JOIN inwards inw_tr ON ii_tr.inward_id = inw_tr.id
                                          WHERE ii_tr.variant_id = v.id
                                            AND (inw_tr.outward_id IS NOT NULL OR inw_tr.from_concern_id IS NOT NULL)
                                      ))
                           ) THEN 'own'
                           WHEN EXISTS (
                               SELECT 1 FROM stitching_items sti_chk
                               JOIN variants v_sti ON v_sti.id = sti_chk.variant_id
                               WHERE sti_chk.variant_id = s.variant_id
                                  OR (v.product_code IS NOT NULL AND v.product_code != '' AND v_sti.product_code = v.product_code
                                      AND EXISTS (
                                          SELECT 1 FROM inward_items ii_tr
                                          JOIN inwards inw_tr ON ii_tr.inward_id = inw_tr.id
                                          WHERE ii_tr.variant_id = v.id
                                            AND (inw_tr.outward_id IS NOT NULL OR inw_tr.from_concern_id IS NOT NULL)
                                      ))
                           ) THEN 'own'
                           WHEN EXISTS (
                               SELECT 1 FROM batches b_chk
                               JOIN variants v_bat ON v_bat.id = b_chk.variant_id
                               WHERE b_chk.variant_id = s.variant_id
                                  OR (v.product_code IS NOT NULL AND v.product_code != '' AND v_bat.product_code COLLATE utf8mb4_unicode_ci = v.product_code COLLATE utf8mb4_unicode_ci
                                      AND EXISTS (
                                          SELECT 1 FROM inward_items ii_tr
                                          JOIN inwards inw_tr ON ii_tr.inward_id = inw_tr.id
                                          WHERE ii_tr.variant_id = v.id
                                            AND (inw_tr.outward_id IS NOT NULL OR inw_tr.from_concern_id IS NOT NULL)
                                      ))
                           ) THEN 'own'
                           ELSE CASE COALESCE(latest_inbound.ref_module, latest_variant_source.ref_module) COLLATE utf8mb4_unicode_ci
                               WHEN 'Production Inward' THEN 'own'
                               WHEN 'Production Stock Adjustment' THEN 'own'
                               WHEN 'Production QC' THEN 'own'
                               WHEN 'Production QC Rework' THEN 'own'
                               WHEN 'Production Inward Damage' THEN 'own'
                               WHEN 'Purchase Inward' THEN 'purchase'
                               WHEN 'Purchase Inward Item' THEN 'purchase'
                               WHEN 'Purchase Stock Adjustment' THEN 'purchase'
                               ELSE CASE
                                   WHEN v.product_code LIKE 'FG-%'
                                     OR cat.style_code LIKE 'FG-%'
                                     OR cat.code LIKE 'FG-%'
                                     OR cat.source_module COLLATE utf8mb4_unicode_ci = 'product_adding'
                                     OR EXISTS (
                                         SELECT 1 FROM purchase_bill_items pbi_fg
                                         WHERE ((pbi_fg.concern_id = s.concern_id AND pbi_fg.variant_id = v.id)
                                                OR pbi_fg.variant_id = v.id
                                                OR (v.product_code IS NOT NULL AND v.product_code != '' AND pbi_fg.item_code COLLATE utf8mb4_unicode_ci = v.product_code COLLATE utf8mb4_unicode_ci))
                                           AND pbi_fg.section_type = 'finished_goods'
                                     )
                                     OR EXISTS (
                                         SELECT 1 FROM inward_items inwi
                                         JOIN inwards inw ON inwi.inward_id = inw.id
                                         WHERE inwi.variant_id = v.id AND inw.inward_type COLLATE utf8mb4_unicode_ci = 'purchase'
                                     )
                                     OR EXISTS (
                                         SELECT 1 FROM purchase_bill_items pbi_chk
                                         WHERE pbi_chk.variant_id = v.id
                                            OR (v.product_code IS NOT NULL AND v.product_code != '' AND pbi_chk.item_code COLLATE utf8mb4_unicode_ci = v.product_code COLLATE utf8mb4_unicode_ci)
                                     ) THEN 'purchase'
                                   ELSE 'other'
                               END
                           END
                       END AS stock_source
                FROM stocks s
                JOIN variants v ON s.variant_id = v.id
                LEFT JOIN catalogs cat ON cat.id = COALESCE(
                    NULLIF(v.catalog_id, 0),
                    (SELECT NULLIF(si_cat.catalog_id, 0) FROM stitching_items si_cat WHERE si_cat.variant_id = v.id AND si_cat.catalog_id IS NOT NULL AND si_cat.catalog_id > 0 ORDER BY si_cat.id DESC LIMIT 1),
                    (SELECT NULLIF(pr_cat.catalog_id, 0) FROM stitching_items si_pr JOIN cutting_items ci_pr ON ci_pr.id = si_pr.cutting_item_id JOIN program_rolls pr_cat ON pr_cat.id = ci_pr.program_roll_id WHERE si_pr.variant_id = v.id AND pr_cat.catalog_id IS NOT NULL AND pr_cat.catalog_id > 0 ORDER BY si_pr.id DESC LIMIT 1),
                    (SELECT NULLIF(pp_cat.catalog_id, 0) FROM stitching_items si_pp JOIN stitching_logs sl_pp ON sl_pp.id = si_pp.stitching_id JOIN production_programs pp_cat ON pp_cat.id = sl_pp.program_id WHERE si_pp.variant_id = v.id AND pp_cat.catalog_id IS NOT NULL AND pp_cat.catalog_id > 0 ORDER BY si_pp.id DESC LIMIT 1),
                    (SELECT NULLIF(b_cat.catalog_id, 0) FROM batches b_src JOIN qc_inspections qi_src ON qi_src.id = b_src.qc_batch_id JOIN stitching_logs sl_b ON sl_b.id = qi_src.stitching_batch_id JOIN production_programs b_cat ON b_cat.id = sl_b.program_id WHERE b_src.variant_id = v.id AND b_cat.catalog_id IS NOT NULL AND b_cat.catalog_id > 0 ORDER BY b_src.id DESC LIMIT 1)
                )
                LEFT JOIN concerns con ON s.concern_id = con.id
                LEFT JOIN brands stock_brand ON stock_brand.id = v.brand_id
                LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
                LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
                LEFT JOIN categories c ON c.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
                LEFT JOIN (
                    SELECT inbound.concern_id, inbound.variant_id, inbound.location, inbound.ref_module, inbound.ref_id
                    FROM stock_ledger inbound
                    JOIN (
                        SELECT concern_id, variant_id, location, MAX(id) AS latest_id
                        FROM stock_ledger
                        WHERE qty_in > 0
                          AND ref_module IN (
                              'Production Inward', 'Production Stock Adjustment', 'Production QC',
                              'Purchase Inward', 'Purchase Inward Item', 'Purchase Stock Adjustment'
                          )
                        GROUP BY concern_id, variant_id, location
                    ) latest ON latest.latest_id = inbound.id
                ) latest_inbound
                  ON latest_inbound.concern_id = s.concern_id
                 AND latest_inbound.variant_id = s.variant_id
                 AND latest_inbound.location COLLATE utf8mb4_unicode_ci = s.location COLLATE utf8mb4_unicode_ci
                LEFT JOIN (
                    SELECT inbound.concern_id, inbound.variant_id, inbound.ref_module, inbound.ref_id
                    FROM stock_ledger inbound
                    JOIN (
                        SELECT concern_id, variant_id, MAX(id) AS latest_id
                        FROM stock_ledger
                        WHERE qty_in > 0
                          AND ref_module IN (
                              'Production Inward', 'Production Stock Adjustment', 'Production QC',
                              'Purchase Inward', 'Purchase Inward Item', 'Purchase Stock Adjustment'
                          )
                        GROUP BY concern_id, variant_id
                    ) latest ON latest.latest_id = inbound.id
                ) latest_variant_source
                  ON latest_variant_source.concern_id = s.concern_id
                 AND latest_variant_source.variant_id = s.variant_id
                LEFT JOIN (
                    SELECT inbound.concern_id, inbound.variant_id, inbound.location, inbound.ref_module, inbound.ref_id
                    FROM stock_ledger inbound
                    JOIN (
                        SELECT concern_id, variant_id, location, MAX(id) AS latest_id
                        FROM stock_ledger
                        WHERE qty_in > 0 AND ref_module IN ('Purchase Inward', 'Purchase Inward Item')
                        GROUP BY concern_id, variant_id, location
                    ) latest ON latest.latest_id = inbound.id
                ) latest_purchase
                  ON latest_purchase.concern_id = s.concern_id
                 AND latest_purchase.variant_id = s.variant_id
                 AND latest_purchase.location COLLATE utf8mb4_unicode_ci = s.location COLLATE utf8mb4_unicode_ci
                LEFT JOIN purchase_bill_items pbi_selected
                  ON pbi_selected.id = (
                      SELECT pbi.id
                      FROM purchase_bill_items pbi
                      WHERE pbi.section_type = 'finished_goods'
                        AND COALESCE(pbi.inward_status, 'pending') = 'completed'
                        AND (
                            (pbi.concern_id = s.concern_id AND pbi.variant_id = v.id)
                            OR (pbi.concern_id = s.concern_id
                                AND v.catalog_id IS NOT NULL
                                AND pbi.catalog_id = v.catalog_id
                                AND LOWER(TRIM(COALESCE(pbi.specification, ''))) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(COALESCE(v.size, ''))) COLLATE utf8mb4_unicode_ci)
                            OR (pbi.concern_id = s.concern_id AND pbi.item_code COLLATE utf8mb4_unicode_ci = v.product_code COLLATE utf8mb4_unicode_ci)
                        )
                        AND (latest_purchase.ref_module IS NULL OR latest_purchase.ref_module <> 'Purchase Inward Item' OR pbi.id = latest_purchase.ref_id)
                        AND (latest_purchase.ref_module IS NULL OR latest_purchase.ref_module <> 'Purchase Inward' OR pbi.purchase_bill_id = latest_purchase.ref_id)
                      ORDER BY CASE
                                 WHEN latest_purchase.ref_module = 'Purchase Inward Item' AND pbi.id = latest_purchase.ref_id THEN 0
                                 WHEN pbi.variant_id = v.id THEN 1
                                 WHEN pbi.item_code COLLATE utf8mb4_unicode_ci = v.product_code COLLATE utf8mb4_unicode_ci THEN 2
                                 WHEN pbi.catalog_id = v.catalog_id
                                   AND LOWER(TRIM(COALESCE(pbi.specification, ''))) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(COALESCE(v.size, ''))) COLLATE utf8mb4_unicode_ci THEN 3
                                 ELSE 4
                               END,
                               pbi.id DESC
                      LIMIT 1
                  )";
        
        $sql .= " WHERE s.qty > 0 
                   AND s.location NOT LIKE '%:DAMAGED%' 
                   AND s.location NOT LIKE '%:QUARANTINE%'
                   AND s.location NOT LIKE '%:RESERVED%'
                   AND s.location NOT LIKE '%IN_TRANSIT%'";
        $params = [];
        if ($cid) {
            $sql .= " AND s.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY COALESCE(NULLIF(TRIM(v.name), ''), NULLIF(TRIM(cat.name), ''), ssc.name, sub.name) ASC, " . self::sizeOrderSql('v.size') . ", s.qty DESC";
        $stocks = DB::fetchAll($sql, $params);
        foreach ($stocks as &$stockRow) {
            if (!empty($stockRow['hierarchy_path'])) {
                $hpParts = array_values(array_filter(array_map('trim', explode('>', (string)$stockRow['hierarchy_path']))));
                if ((empty($stockRow['category_name']) || $stockRow['category_name'] === 'General') && !empty($hpParts[0])) {
                    $stockRow['category_name'] = $hpParts[0];
                }
                if ((empty($stockRow['subcategory_name']) || $stockRow['subcategory_name'] === '-') && !empty($hpParts[1])) {
                    $stockRow['subcategory_name'] = $hpParts[1];
                }
                if (empty($stockRow['filter_subcategory_name']) && !empty($hpParts[1])) {
                    $stockRow['filter_subcategory_name'] = $hpParts[1];
                }
                if ((empty($stockRow['sub_subcategory_name']) || $stockRow['sub_subcategory_name'] === '-') && !empty($hpParts[2])) {
                    $stockRow['sub_subcategory_name'] = $hpParts[2];
                }
            }
        }
        unset($stockRow);
        $lowStockAlertThresholds = StockLowStockAlertService::getThresholds(array_column($stocks, 'concern_id'));
        $lowStockAlertProducts = [];
        foreach ($stocks as $stock) {
            $concernId = (int)$stock['concern_id'];
            $threshold = (int)($lowStockAlertThresholds[$concernId] ?? StockLowStockAlertService::DEFAULT_THRESHOLD);
            if ((float)$stock['qty'] <= $threshold) {
                $stock['low_stock_threshold'] = $threshold;
                $lowStockAlertProducts[] = $stock;
            }
        }
        $expiryAlertDays = StockExpiryAlertService::alertDays($cid ?: null);
        $expiryAlertProducts = StockExpiryAlertService::getExpiringProducts($cid, $expiryAlertDays);
        $expiryAlertByStockKey = [];
        foreach ($expiryAlertProducts as $expiryProduct) {
            $stockKey = (int)$expiryProduct['concern_id'] . ':' . (int)$expiryProduct['variant_id'];
            $expiryAlertByStockKey[$stockKey] = $expiryProduct;
        }
        $purchaseItemIds = array_values(array_unique(array_filter(array_map('intval', array_column($stocks, 'purchase_item_id')))));
        $purchaseWeights = [];
        if ($purchaseItemIds) {
            $placeholders = implode(',', array_fill(0, count($purchaseItemIds), '?'));
            $purchaseWeightRows = DB::fetchAll(
                "SELECT id, net_weight, qty
                 FROM purchase_bill_items
                 WHERE id IN ($placeholders) AND section_type = 'finished_goods' AND net_weight > 0",
                $purchaseItemIds
            );
            foreach ($purchaseWeightRows as $purchaseWeightRow) {
                $purchaseWeights[(int)$purchaseWeightRow['id']] = $purchaseWeightRow;
            }
        }
        $hsnMasterRows = DB::fetchAll(
            "SELECT concern_id, hsn_code, gst_rate
             FROM hsn_masters
             WHERE is_active = 1 AND code_type = 'HSN'" . ($cid ? " AND (concern_id = ? OR concern_id IS NULL OR concern_id = 0)" : "") . "
             ORDER BY concern_id IS NULL ASC, id DESC",
            $cid ? [$cid] : []
        );
        $hsnRates = [];
        foreach ($hsnMasterRows as $hsnRow) {
            $scopeId = (int)($hsnRow['concern_id'] ?? 0);
            $code = strtoupper(trim((string)$hsnRow['hsn_code']));
            if ($code !== '' && !array_key_exists($code, $hsnRates[$scopeId] ?? [])) {
                $hsnRates[$scopeId][$code] = $hsnRow['gst_rate'];
            }
        }
        $allStockVariantIds = array_column($stocks, 'variant_id');
        $preResolvedColors = self::batchResolveStockLabelColors($allStockVariantIds);
        $preResolvedDesigns = self::batchResolveStockLabelDesigns($allStockVariantIds);
        foreach ($stocks as &$stock) {
            $variantAttributes = json_decode((string)($stock['variant_attributes'] ?? ''), true);
            $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
            $resolvedWeight = (float)($stock['weight'] ?? 0);
            $resolvedWeightUnit = trim((string)($stock['weight_unit'] ?? '')) ?: 'kg';
            if ($resolvedWeight <= 0 && isset($variantAttributes['weight']) && is_numeric($variantAttributes['weight'])) {
                $resolvedWeight = (float)$variantAttributes['weight'];
            }
            if ($resolvedWeight <= 0) {
                $purchaseWeightRow = $purchaseWeights[(int)($stock['purchase_item_id'] ?? 0)] ?? null;
                if ($purchaseWeightRow && (float)$purchaseWeightRow['net_weight'] > 0) {
                    $resolvedWeight = round(
                        (float)$purchaseWeightRow['net_weight'] / max(1.0, (float)$purchaseWeightRow['qty']),
                        3
                    );
                    $resolvedWeightUnit = 'kg';
                }
            }
            $stock['resolved_weight'] = $resolvedWeight;
            $stock['resolved_weight_unit'] = $resolvedWeightUnit;
            $resolvedPrice = (float)($stock['price'] ?? 0);
            if ($resolvedPrice <= 0 && (float)($stock['purchase_item_selling_price'] ?? 0) > 0) {
                $resolvedPrice = (float)$stock['purchase_item_selling_price'];
            }
            if ($resolvedPrice <= 0 && (float)($stock['label_price_snapshot'] ?? 0) > 0) {
                $resolvedPrice = (float)$stock['label_price_snapshot'];
            }
            $stock['resolved_price'] = $resolvedPrice;
            $stockHsn = trim((string)($variantAttributes['hsn'] ?? ''));
            if ($stockHsn === '') {
                $stockHsn = trim((string)($stock['purchase_item_hsn'] ?? ''));
            }
            if ($stockHsn === '') {
                $stockHsn = trim((string)($stock['catalog_hsn'] ?? ''));
            }
            if ($stockHsn === '') {
                $stockHsn = trim((string)($stock['category_default_hsn'] ?? ''));
            }
            $stock['resolved_hsn'] = $stockHsn;
            $concernHsnRates = $hsnRates[(int)$stock['concern_id']] ?? [];
            $masterHsnRates = $hsnRates[0] ?? [];
            $resolvedGstRate = $concernHsnRates[strtoupper($stockHsn)] ?? $masterHsnRates[strtoupper($stockHsn)] ?? null;
            if ($resolvedGstRate === null || $resolvedGstRate === '') {
                $resolvedGstRate = $stock['purchase_item_gst_rate'] ?? null;
            }
            if ($resolvedGstRate === null || $resolvedGstRate === '') {
                $resolvedGstRate = $stock['catalog_gst_rate'] ?? $stock['category_gst_rate'] ?? null;
            }
            $stock['resolved_gst_rate'] = is_numeric($resolvedGstRate) && (float)$resolvedGstRate >= 0 && (float)$resolvedGstRate <= 100
                ? (float)$resolvedGstRate
                : '';
            $vidInt = (int)$stock['variant_id'];
            $attrColor = trim((string)($variantAttributes['color'] ?? ''));
            if ($attrColor !== '') {
                $stock['resolved_color'] = $attrColor;
            } elseif (isset($preResolvedColors[$vidInt])) {
                $stock['resolved_color'] = $preResolvedColors[$vidInt];
            } elseif (preg_match('/\(([^)]+)\)/', (string)($stock['variant_name'] ?? ''), $m)) {
                $stock['resolved_color'] = trim($m[1]);
            } else {
                $stock['resolved_color'] = '';
            }
            $stock['product_name'] = self::resolveStockDisplayName([
                'variant_name' => $stock['variant_name'] ?? '',
                'catalog_name' => $stock['catalog_name'] ?? '',
                'sub_subcategory_name' => $stock['sub_subcategory_name'] ?? '',
                'subcategory_name' => $stock['subcategory_name'] ?? '',
            ], in_array((string)($stock['latest_inbound_module'] ?? ''), [
                'Production QC',
                'Production QC Rework',
                'Production Inward',
                'Production Stock Adjustment',
            ], true) || ($stock['stock_source'] ?? '') === 'own');
            $stock['display_name'] = $stock['product_name'];
            if (isset($preResolvedDesigns[$vidInt])) {
                $stock['design_name'] = $preResolvedDesigns[$vidInt];
            } else {
                $fallbackDesign = '';
                foreach (array_merge($variantAttributes, (array)($variantAttributes['custom_attributes'] ?? [])) as $attrName => $attrVal) {
                    if (in_array(strtolower(trim((string)$attrName)), ['design', 'pattern'], true) && is_scalar($attrVal) && trim((string)$attrVal) !== '') {
                        $fallbackDesign = trim((string)$attrVal);
                        break;
                    }
                }
                if ($fallbackDesign === '') {
                    $fallbackDesign = trim((string)($stock['subcategory_name'] ?? '')) ?: (trim((string)($stock['category_name'] ?? '')) ?: '-');
                }
                $stock['design_name'] = $fallbackDesign;
            }
        }
        unset($stock);
        $totalUnits = array_sum(array_column($stocks, 'qty'));
        $totalValuation = array_reduce($stocks, fn($sum, $item) => $sum + ((float)$item['qty'] * (float)$item['resolved_price']), 0);
        $stockSourceMetrics = [
            'own' => ['units' => 0.0, 'valuation' => 0.0, 'variants' => []],
            'purchase' => ['units' => 0.0, 'valuation' => 0.0, 'variants' => []],
            'other' => ['units' => 0.0, 'valuation' => 0.0, 'variants' => []],
        ];
        $uniqueVariantKeys = [];
        foreach ($stocks as $stock) {
            $source = (string)($stock['stock_source'] ?? 'other');
            if (!isset($stockSourceMetrics[$source])) {
                $source = 'other';
            }
            $variantKey = (int)$stock['concern_id'] . ':' . (int)$stock['variant_id'];
            $quantity = (float)$stock['qty'];
            $value = $quantity * (float)$stock['resolved_price'];
            $stockSourceMetrics[$source]['units'] += $quantity;
            $stockSourceMetrics[$source]['valuation'] += $value;
            $stockSourceMetrics[$source]['variants'][$variantKey] = true;
            $uniqueVariantKeys[$variantKey] = true;
        }
        foreach ($stockSourceMetrics as &$sourceMetrics) {
            $sourceMetrics['variant_count'] = count($sourceMetrics['variants']);
            unset($sourceMetrics['variants']);
        }
        unset($sourceMetrics);
        $uniqueVariantCount = count($uniqueVariantKeys);

        $categories = DB::fetchAll(
            "SELECT id, name, concern_id FROM categories WHERE status = 1" . ($cid ? " AND concern_id = ?" : "") . " ORDER BY name ASC",
            $cid ? [$cid] : []
        );
        $subcategories = DB::fetchAll(
            "SELECT id, category_id, name, concern_id FROM subcategories WHERE status = 1" . ($cid ? " AND concern_id = ?" : "") . " ORDER BY name ASC",
            $cid ? [$cid] : []
        );

        $this->render('concern/stocks', [
            'pageTitle'      => 'Live Inventory Stocks',
            'currentModule'  => 'stocks',
            'stocks'         => $stocks,
            'totalUnits'     => $totalUnits,
            'totalValuation' => $totalValuation,
            'stockSourceMetrics' => $stockSourceMetrics,
            'uniqueVariantCount' => $uniqueVariantCount,
            'selectedCid'    => $cid,
            'lowStockAlertThresholds' => $lowStockAlertThresholds,
            'lowStockAlertProducts' => $lowStockAlertProducts,
            'expiryAlertDays' => $expiryAlertDays,
            'expiryAlertProducts' => $expiryAlertProducts,
            'expiryAlertByStockKey' => $expiryAlertByStockKey,
            'canEditStock'   => Auth::isSuperAdmin() || Auth::can('stocks', 'edit'),
            'canDeleteStock' => Auth::isSuperAdmin() || Auth::can('stocks', 'delete'),
            'categories'     => $categories,
            'subcategories'  => $subcategories,
        ]);
    }

    public function details(): void
    {
        self::ensureVariantSchema();
        try {
            $variantId = filter_var($_GET['variant_id'] ?? null, FILTER_VALIDATE_INT);
            $rawConcernId = $_GET['concern_id'] ?? null;
            $concernId = is_scalar($rawConcernId) ? filter_var($rawConcernId, FILTER_VALIDATE_INT) : null;
            $location = trim((string)($_GET['location'] ?? ''));

            if (!$variantId || $variantId < 1) {
                $this->renderJson(['success' => false, 'message' => 'Invalid variant ID.'], 400);
                return;
            }

            $sessionConcernId = Auth::concernId();
            if (!Auth::isSuperAdmin() && $sessionConcernId) {
                if ($concernId && (int)$sessionConcernId !== (int)$concernId) {
                    $this->renderJson(['success' => false, 'message' => 'Unauthorized concern access.'], 403);
                    return;
                }
                $concernId = (int)$sessionConcernId;
            }

            $variant = DB::fetch(
                "SELECT v.*, 
                        c.name AS category_name, c.code AS category_code,
                        c.default_hsn AS category_default_hsn, c.default_gst_rate AS category_default_gst_rate,
                        sub.name AS subcategory_name, sub.code AS subcategory_code,
                        ssc.name AS sub_subcategory_name, ssc.code AS sub_subcategory_code,
                        cat.id AS catalog_style_id, cat.style_code, cat.short_code AS whole_code, cat.name AS style_name,
                        cat.hierarchy_path, cat.hsn_code AS catalog_hsn, cat.gst_rate AS catalog_gst_rate,
                        con.name AS concern_name, con.code AS concern_code
                 FROM variants v
                 LEFT JOIN catalogs cat ON cat.id = COALESCE(
                     NULLIF(v.catalog_id, 0),
                     (SELECT NULLIF(si_cat.catalog_id, 0) FROM stitching_items si_cat WHERE si_cat.variant_id = v.id AND si_cat.catalog_id IS NOT NULL AND si_cat.catalog_id > 0 ORDER BY si_cat.id DESC LIMIT 1),
                     (SELECT NULLIF(pr_cat.catalog_id, 0) FROM stitching_items si_pr JOIN cutting_items ci_pr ON ci_pr.id = si_pr.cutting_item_id JOIN program_rolls pr_cat ON pr_cat.id = ci_pr.program_roll_id WHERE si_pr.variant_id = v.id AND pr_cat.catalog_id IS NOT NULL AND pr_cat.catalog_id > 0 ORDER BY si_pr.id DESC LIMIT 1),
                     (SELECT NULLIF(pp_cat.catalog_id, 0) FROM stitching_items si_pp JOIN stitching_logs sl_pp ON sl_pp.id = si_pp.stitching_id JOIN production_programs pp_cat ON pp_cat.id = sl_pp.program_id WHERE si_pp.variant_id = v.id AND pp_cat.catalog_id IS NOT NULL AND pp_cat.catalog_id > 0 ORDER BY si_pp.id DESC LIMIT 1),
                     (SELECT NULLIF(b_cat.catalog_id, 0) FROM batches b_src JOIN qc_inspections qi_src ON qi_src.id = b_src.qc_batch_id JOIN stitching_logs sl_b ON sl_b.id = qi_src.stitching_batch_id JOIN production_programs b_cat ON b_cat.id = sl_b.program_id WHERE b_src.variant_id = v.id AND b_cat.catalog_id IS NOT NULL AND b_cat.catalog_id > 0 ORDER BY b_src.id DESC LIMIT 1)
                 )
                 LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
                 LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
                 LEFT JOIN categories c ON c.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
                 LEFT JOIN concerns con ON v.concern_id = con.id
                 WHERE v.id = ?" . ($concernId ? " AND (v.concern_id = ? OR EXISTS (SELECT 1 FROM stocks s_chk WHERE s_chk.variant_id = v.id AND s_chk.concern_id = ?))" : ""),
                $concernId ? [$variantId, $concernId, $concernId] : [$variantId]
            );

            if (!$variant) {
                $this->renderJson(['success' => false, 'message' => 'Product variant not found.'], 404);
                return;
            }

            $concernId = (int)$variant['concern_id'];

            // Attempt to resolve catalog if catalog_id was missing on variant
            $catId = (int)($variant['catalog_id'] ?? ($variant['catalog_style_id'] ?? 0));
            if (!$catId && !empty($variant['product_code'])) {
                $lastDash = strrpos($variant['product_code'], '-');
                $candidateStyleCode = $lastDash !== false ? substr($variant['product_code'], 0, $lastDash) : $variant['product_code'];
                $matchedCat = DB::fetch(
                    "SELECT cat.*, c.name AS category_name, sub.name AS subcategory_name, ssc.name AS sub_subcategory_name
                     FROM catalogs cat
                     LEFT JOIN categories c ON cat.category_id = c.id
                     LEFT JOIN subcategories sub ON cat.subcategory_id = sub.id
                     LEFT JOIN sub_subcategories ssc ON cat.sub_sub_category_id = ssc.id
                     WHERE (cat.style_code = ? OR cat.code = ?) " . ($concernId ? "AND (cat.concern_id = ? OR cat.concern_id = 1 OR cat.concern_id IS NULL) " : "") . "LIMIT 1",
                    $concernId ? [$candidateStyleCode, $candidateStyleCode, $concernId] : [$candidateStyleCode, $candidateStyleCode]
                );
                if ($matchedCat) {
                    $catId = (int)$matchedCat['id'];
                    $variant['catalog_id'] = $catId;
                    $variant['style_code'] = $matchedCat['style_code'];
                    $variant['whole_code'] = $matchedCat['short_code'];
                    $variant['style_name'] = $matchedCat['name'];
                    $variant['hierarchy_path'] = $matchedCat['hierarchy_path'];
                    $variant['catalog_hsn'] = $matchedCat['hsn_code'];
                    $variant['catalog_gst_rate'] = $matchedCat['gst_rate'];
                    if (empty($variant['category_name']) || $variant['category_name'] === 'General') {
                        $variant['category_name'] = $matchedCat['category_name'];
                    }
                    if (empty($variant['subcategory_name']) || $variant['subcategory_name'] === '-') {
                        $variant['subcategory_name'] = $matchedCat['subcategory_name'];
                    }
                    if (empty($variant['sub_sub_category_name']) || $variant['sub_sub_category_name'] === '-') {
                        $variant['sub_sub_category_name'] = $matchedCat['sub_sub_category_name'];
                    }
                }
            }

            // Fallback for subcategory / sub-subcategory from hierarchy_path
            if (!empty($variant['hierarchy_path'])) {
                $hpParts = array_values(array_filter(array_map('trim', explode('>', (string)$variant['hierarchy_path']))));
                if ((empty($variant['category_name']) || $variant['category_name'] === 'General') && !empty($hpParts[0])) {
                    $variant['category_name'] = $hpParts[0];
                }
                if ((empty($variant['subcategory_name']) || $variant['subcategory_name'] === '-') && !empty($hpParts[1])) {
                    $variant['subcategory_name'] = $hpParts[1];
                }
                if ((empty($variant['sub_subcategory_name']) || $variant['sub_subcategory_name'] === '-') && !empty($hpParts[2])) {
                    $variant['sub_subcategory_name'] = $hpParts[2];
                }
                if ((empty($variant['sub_sub_category_name']) || $variant['sub_sub_category_name'] === '-') && !empty($hpParts[2])) {
                    $variant['sub_sub_category_name'] = $hpParts[2];
                }
            }

            $variantCatalogId = (int)($variant['catalog_id'] ?? $catId);
            $variantSize = trim((string)($variant['size'] ?? ''));
            $variantProductCode = trim((string)($variant['product_code'] ?? ''));
            $purchaseInvoiceHistory = DB::fetchAll(
                "SELECT pbi.id, pbi.id AS item_id, pbi.section_type, pbi.item_name, pbi.item_code,
                        pbi.specification, pbi.color, pbi.total_price, pb.id AS purchase_bill_id, pb.bill_no,
                        pb.supplier_invoice_no, pb.bill_date, pb.source_module,
                        COALESCE(s.name, 'Direct Entry') AS supplier_name,
                        pbi.qty, pbi.unit, pbi.unit_price, pbi.net_weight,
                        pbi.hsn_code, pbi.gst_rate, pbi.selling_price, pbi.mrp,
                        pbi.purchase_date, pbi.expiry_date,
                        pbi.inward_status,
                        pbi_v.cost_price AS variant_cost_price
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN suppliers s ON s.id = pb.supplier_id
                 LEFT JOIN variants pbi_v ON pbi_v.id = pbi.variant_id
                 WHERE pbi.concern_id = ? AND pbi.section_type = 'finished_goods'
                   AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
                   AND (
                       pbi.variant_id = ?
                       OR (pbi.catalog_id = ? AND ? > 0 AND ? <> ''
                           AND LOWER(TRIM(COALESCE(pbi.specification, ''))) = LOWER(TRIM(?)))
                       OR (pbi.item_code = ? AND ? <> '')
                   )
                 ORDER BY CASE
                            WHEN pbi.variant_id = ? THEN 0
                            WHEN pbi.item_code = ? AND ? <> '' THEN 1
                            ELSE 2
                          END,
                          pb.bill_date DESC, pb.id DESC, pbi.id DESC
                 LIMIT 100",
                [
                    $concernId, $variantId, $variantCatalogId, $variantCatalogId,
                    $variantSize, $variantSize, $variantProductCode, $variantProductCode,
                    $variantId, $variantProductCode, $variantProductCode,
                ]
            );
            $purchaseInvoiceHistory = PurchaseStockItemOverrideService::applyToItems($purchaseInvoiceHistory, false);
            $fallbackVariantCost = (float)($variant['cost_price'] ?? 0);
            foreach ($purchaseInvoiceHistory as &$invRow) {
                $rowVariantCost = (float)($invRow['variant_cost_price'] ?? 0);
                if ($rowVariantCost <= 0) {
                    $rowVariantCost = $fallbackVariantCost;
                }
                $rowUnitPrice = (float)($invRow['unit_price'] ?? 0);
                $rowSellingPrice = (float)($invRow['selling_price'] ?? 0);
                $invRow['purchase_rate'] = (
                    $rowVariantCost > 0 &&
                    ($rowUnitPrice <= 0 || ($rowSellingPrice > 0 && abs($rowUnitPrice - $rowSellingPrice) < 0.005 && abs($rowVariantCost - $rowUnitPrice) >= 0.005))
                )
                    ? $rowVariantCost
                    : ($rowUnitPrice > 0 ? $rowUnitPrice : $rowVariantCost);
            }
            unset($invRow);

            $inwardHistory = DB::fetchAll(
                "SELECT ii.id, i.id AS inward_id, i.inward_no, i.grn_number, i.inward_type,
                        i.inward_date, i.location, i.status, i.remarks,
                        ii.qty, ii.accepted_qty, ii.rejected_qty, ii.unit_cost,
                        COALESCE(s.name, fc.name, 'Direct') AS source_name,
                        pb.bill_no AS purchase_bill_no
                 FROM inward_items ii
                 JOIN inwards i ON i.id = ii.inward_id
                 LEFT JOIN suppliers s ON s.id = i.supplier_id
                 LEFT JOIN concerns fc ON fc.id = i.from_concern_id
                 LEFT JOIN purchase_bills pb ON pb.id = i.purchase_bill_id
                 WHERE ii.concern_id = ? AND ii.variant_id = ?
                 ORDER BY i.inward_date DESC, i.id DESC, ii.id DESC
                 LIMIT 100",
                [$concernId, $variantId]
            );

            $stock = null;
            if ($location !== '') {
                $stock = DB::fetch(
                    "SELECT s.*,
                            (SELECT inbound.ref_module
                             FROM stock_ledger inbound
                             WHERE inbound.concern_id = s.concern_id
                               AND inbound.variant_id = s.variant_id
                               AND inbound.location = s.location
                               AND inbound.qty_in > 0
                             ORDER BY inbound.id DESC
                             LIMIT 1) AS latest_inbound_module
                     FROM stocks s
                     WHERE s.concern_id = ? AND s.variant_id = ? AND s.location = ?",
                    [$concernId, $variantId, $location]
                );
            }

            $totalStock = DB::fetch(
                "SELECT COALESCE(SUM(qty), 0) AS total_qty
                 FROM stocks
                 WHERE concern_id = ? AND variant_id = ? AND qty > 0
                   AND location NOT LIKE '%:DAMAGED%'
                   AND location NOT LIKE '%:QUARANTINE%'
                   AND location NOT LIKE '%:RESERVED%'
                   AND location NOT LIKE '%IN_TRANSIT%'",
                [$concernId, $variantId]
            );

            $variantAttributes = json_decode((string)($variant['attributes'] ?? ''), true);
            $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];

            $color = self::resolveStockLabelColor($variantAttributes, $variantId, (string)$variant['name']);

            // Resolve HSN Code
            $hsn = trim((string)($variantAttributes['hsn'] ?? ''));
            if ($hsn === '' && !empty($variant['hsn_code'])) {
                $hsn = trim((string)$variant['hsn_code']);
            }
            if ($hsn === '' && !empty($variant['catalog_hsn'])) {
                $hsn = trim((string)$variant['catalog_hsn']);
            }
            if ($hsn === '') {
                foreach ($purchaseInvoiceHistory as $purchaseInvoice) {
                    $hsn = trim((string)($purchaseInvoice['hsn_code'] ?? ''));
                    if ($hsn !== '') {
                        break;
                    }
                }
            }
            if ($hsn === '' && !empty($variant['category_default_hsn'])) {
                $hsn = trim((string)$variant['category_default_hsn']);
            }

            // Resolve the GST rate from the selected HSN before applying catalog defaults.
            $gstRate = null;
            if ($hsn !== '') {
                $hsnMaster = DB::fetch(
                    "SELECT gst_rate
                     FROM hsn_masters
                     WHERE is_active = 1 AND code_type = 'HSN' AND hsn_code = ?
                       AND (concern_id = ? OR concern_id IS NULL OR concern_id = 0)
                     ORDER BY CASE WHEN concern_id = ? THEN 0 ELSE 1 END, concern_id IS NULL ASC, id DESC
                     LIMIT 1",
                    [$hsn, $concernId, $concernId]
                );
                if ($hsnMaster && $hsnMaster['gst_rate'] !== null && $hsnMaster['gst_rate'] !== '') {
                    $gstRate = (float)$hsnMaster['gst_rate'];
                }
            }
            if ($gstRate === null) {
                foreach ($purchaseInvoiceHistory as $purchaseInvoice) {
                    if (trim((string)($purchaseInvoice['hsn_code'] ?? '')) === $hsn
                        && $purchaseInvoice['gst_rate'] !== null
                        && $purchaseInvoice['gst_rate'] !== '') {
                        $gstRate = (float)$purchaseInvoice['gst_rate'];
                        break;
                    }
                }
            }
            if ($gstRate === null && isset($variant['catalog_gst_rate']) && $variant['catalog_gst_rate'] !== null) {
                $gstRate = (float)$variant['catalog_gst_rate'];
            }
            if ($gstRate === null && $variant['category_default_gst_rate'] !== null) {
                $gstRate = (float)$variant['category_default_gst_rate'];
            }

            // QR Code Data
            $qrPayload = \App\Services\QrService::formatBrandVariantCode($variantId);
            if (!$qrPayload) {
                $qrPayload = $variant['product_code'];
            }
            $qrData = [
                'payload'    => $qrPayload,
                'tag_code'   => $qrPayload,
                'product_code'   => $variant['product_code'],
                'whole_code' => $variant['whole_code'] ?? '',
                'style_code' => $variant['style_code'] ?? '',
                'print_url'  => \App\Core\Controller::url('/m/label_generation?variant_id=' . $variantId),
            ];

            // Production & Manufacturing Journey Data
            $qcRecord = DB::fetch(
                "SELECT qi.*, u.name AS inspector_name,
                        qii.color AS item_color, qii.size AS item_size, qii.inspected_qty AS item_inspected_qty,
                        qii.passed_qty AS item_passed_qty, qii.rejected_qty AS item_rejected_qty,
                        qii.rework_qty AS item_rework_qty, qii.defect_notes AS item_defect_notes
                 FROM qc_inspections qi
                 JOIN qc_inspection_items qii ON qii.qc_id = qi.id
                 LEFT JOIN users u ON qi.inspector_id = u.id
                 WHERE qii.variant_id = ?
                 ORDER BY qi.id DESC LIMIT 1",
                [$variantId]
            );

            $stitchingRecord = DB::fetch(
                "SELECT sl.*, sm.name AS master_tailor_name, sm.phone AS tailor_phone,
                        si.color AS item_color, si.size AS item_size, si.stitching_qty AS item_stitched_qty,
                        si.cut_qty AS item_cut_qty, si.per_pc_weight, si.total_weight AS item_total_weight,
                        si.base_price AS item_base_price, si.discount_price AS item_discount_price
                 FROM stitching_logs sl
                 LEFT JOIN stitching_items si ON si.stitching_id = sl.id
                    AND (si.variant_id = ? OR (? > 0 AND si.catalog_id = ? AND LOWER(TRIM(COALESCE(si.size, ''))) = LOWER(TRIM(?))))
                 LEFT JOIN stitching_masters sm ON sl.tailor_id = sm.id
                 WHERE si.id IS NOT NULL OR sl.produced_variant_id = ?
                 ORDER BY CASE WHEN si.variant_id = ? THEN 0 ELSE 1 END, sl.id DESC LIMIT 1",
                [$variantId, $catId, $catId, (string)($variant['size'] ?? ''), $variantId, $variantId]
            );

            $cuttingId = $stitchingRecord['cutting_id'] ?? ($qcRecord['cutting_batch_id'] ?? null);
            $cuttingRecord = null;
            if ($cuttingId) {
                $cuttingRecord = DB::fetch(
                    "SELECT cl.*, cm.name AS master_cutter_name, ci.cut_pieces AS item_cut_qty, NULL AS item_color
                     FROM cutting_logs cl
                     LEFT JOIN cutting_masters cm ON cl.cutting_master_id = cm.id
                     LEFT JOIN cutting_items ci ON ci.cutting_id = cl.id AND ci.variant_id = ?
                     WHERE cl.id = ? LIMIT 1",
                    [$variantId, $cuttingId]
                );
            }
            if (!$cuttingRecord) {
                $cuttingRecord = DB::fetch(
                    "SELECT cl.*, cm.name AS master_cutter_name, ci.cut_pieces AS item_cut_qty, NULL AS item_color
                     FROM cutting_logs cl
                     LEFT JOIN cutting_masters cm ON cl.cutting_master_id = cm.id
                     JOIN cutting_items ci ON ci.cutting_id = cl.id
                     WHERE ci.variant_id = ?
                     ORDER BY cl.id DESC LIMIT 1",
                    [$variantId]
                );
            }

            $programId = $qcRecord['program_id'] ?? ($stitchingRecord['program_id'] ?? ($cuttingRecord['program_id'] ?? null));
            $programRecord = null;
            if ($programId) {
                $programRecord = DB::fetch(
                    "SELECT pp.*, c.name AS catalog_name, con.name AS concern_name
                     FROM production_programs pp
                     LEFT JOIN catalogs c ON pp.catalog_id = c.id
                     LEFT JOIN concerns con ON pp.concern_id = con.id
                     WHERE pp.id = ? LIMIT 1",
                    [$programId]
                );
            }

            $batchRecord = DB::fetch(
                "SELECT b.*, con.name AS concern_name
                 FROM batches b
                 LEFT JOIN concerns con ON b.concern_id = con.id
                 WHERE b.variant_id = ?
                 ORDER BY b.id DESC LIMIT 1",
                [$variantId]
            );

            $prodLedger = DB::fetch(
                "SELECT sl.*, u.name AS user_name
                 FROM stock_ledger sl
                 LEFT JOIN users u ON sl.created_by = u.id
                 WHERE sl.variant_id = ? AND sl.concern_id = ? AND sl.ref_module IN ('Production QC', 'Production Inward', 'Production Stock Adjustment')
                 ORDER BY sl.id DESC LIMIT 1",
                [$variantId, $concernId]
            );

            $productionJourney = null;
            if ($qcRecord || $stitchingRecord || $cuttingRecord || $programRecord || $batchRecord || $catId > 0) {
                $productionJourney = [
                    'has_production' => true,
                    'catalog' => [
                        'id'             => $catId,
                        'style_code'     => $variant['style_code'] ?? '-',
                        'style_name'     => $variant['style_name'] ?? $variant['name'],
                        'whole_code'     => $variant['whole_code'] ?? '-',
                        'hierarchy_path' => $variant['hierarchy_path'] ?? '-',
                    ],
                    'program' => $programRecord ? [
                        'id'           => (int)$programRecord['id'],
                        'program_no'   => $programRecord['program_no'],
                        'style_name'   => $programRecord['program_name'] ?: ($programRecord['catalog_name'] ?: ($variant['style_name'] ?? '-')),
                        'order_qty'    => (float)($programRecord['planned_qty'] ?? 0),
                        'status'       => $programRecord['status'] ?: 'Completed',
                        'start_date'   => $programRecord['start_date'] ?: null,
                        'delivery_date'=> $programRecord['target_date'] ?: null,
                    ] : null,
                    'cutting' => $cuttingRecord ? [
                        'id'              => (int)$cuttingRecord['id'],
                        'batch_no'        => $cuttingRecord['batch_no'],
                        'master_name'     => $cuttingRecord['master_cutter_name'] ?: ($cuttingRecord['cutting_name'] ?: 'Master Cutter'),
                        'cut_pieces'      => (float)($cuttingRecord['item_cut_qty'] ?: $cuttingRecord['cut_pieces']),
                        'total_cut_pieces'=> (float)$cuttingRecord['cut_pieces'],
                        'fabric_consumed' => (float)($cuttingRecord['consumed_qty'] ?: $cuttingRecord['total_roll_weight']),
                        'cost_per_piece'  => (float)($cuttingRecord['fabric_cost_per_piece'] ?? 0),
                        'status'          => $cuttingRecord['status'] ?: 'Completed',
                        'date'            => $cuttingRecord['created_at'],
                    ] : null,
                    'stitching' => $stitchingRecord ? [
                        'id'              => (int)$stitchingRecord['id'],
                        'batch_no'        => $stitchingRecord['batch_no'],
                        'tailor_name'     => $stitchingRecord['master_tailor_name'] ?: 'Production Tailor',
                        'tailor_phone'    => $stitchingRecord['tailor_phone'] ?: '-',
                        'machine_no'      => $stitchingRecord['machine_no'] ?? '-',
                        'stitched_pieces' => (float)($stitchingRecord['item_stitched_qty'] ?: $stitchingRecord['stitched_pieces']),
                        'total_stitched'  => (float)$stitchingRecord['stitched_pieces'],
                        'stitch_weight'   => (float)($stitchingRecord['item_total_weight'] ?: $stitchingRecord['stitch_weight']),
                        'status'          => $stitchingRecord['status'] ?: 'Completed',
                        'date'            => $stitchingRecord['created_at'],
                    ] : null,
                    'qc' => $qcRecord ? [
                        'id'              => (int)$qcRecord['id'],
                        'qc_no'           => $qcRecord['qc_no'],
                        'inspector_name'  => $qcRecord['inspector_name'] ?: 'Quality Inspector',
                        'status'          => $qcRecord['status'] ?: 'PASSED',
                        'inspected_qty'   => (float)($qcRecord['item_inspected_qty'] ?: $qcRecord['inspected_qty']),
                        'passed_qty'      => (float)($qcRecord['item_passed_qty'] ?: $qcRecord['passed_qty']),
                        'rework_qty'      => (float)($qcRecord['item_rework_qty'] ?: $qcRecord['rework_qty']),
                        'rejected_qty'    => (float)($qcRecord['item_rejected_qty'] ?: $qcRecord['rejected_qty']),
                        'location'        => $qcRecord['location'] ?: 'Main Store',
                        'defect_notes'    => $qcRecord['defect_notes'] ?: ($qcRecord['item_defect_notes'] ?: ''),
                        'date'            => $qcRecord['created_at'],
                    ] : null,
                    'batch' => $batchRecord ? [
                        'id'              => (int)$batchRecord['id'],
                        'batch_no'        => $batchRecord['batch_no'],
                        'batch_qty'       => (float)$batchRecord['batch_qty'],
                        'warehouse_name'  => $batchRecord['warehouse_name'] ?: 'Main Store',
                        'status'          => $batchRecord['status'] ?: 'APPROVED',
                        'mfg_date'        => $batchRecord['mfg_date'] ?: null,
                    ] : null,
                    'ledger' => $prodLedger ? [
                        'module'          => $prodLedger['ref_module'],
                        'ref_id'          => $prodLedger['ref_id'],
                        'qty_in'          => (float)$prodLedger['qty_in'],
                        'note'            => $prodLedger['note'] ?: '-',
                        'created_at'      => $prodLedger['created_at'],
                        'user_name'       => $prodLedger['user_name'] ?: 'System',
                    ] : null,
                ];
            }

            $qcHistory = DB::fetchAll(
                "SELECT 'Quality Control' AS source_type, qi.qc_no AS reference_no,
                        qi.batch_no, qi.status, qii.passed_qty AS quantity,
                        qi.created_at,
                        CONCAT('Passed ', qii.passed_qty, ' of ', qii.inspected_qty, ' inspected') AS details
                 FROM qc_inspection_items qii
                 JOIN qc_inspections qi ON qi.id = qii.qc_id
                 WHERE qii.variant_id = ? AND qi.concern_id = ?
                 ORDER BY qi.created_at DESC, qi.id DESC
                 LIMIT 50",
                [$variantId, $concernId]
            );
            $productionHistory = $qcHistory;
            $stockEditHistory = DB::fetchAll(
                "SELECT sl.id, sl.ref_module, sl.ref_id, sl.qty_in, sl.qty_out, sl.note,
                        sl.created_at, COALESCE(u.name, 'System') AS user_name
                 FROM stock_ledger sl
                 LEFT JOIN users u ON u.id = sl.created_by
                 WHERE sl.concern_id = ? AND sl.variant_id = ?
                   AND (
                       sl.ref_module IN ('Stock Details Edit', 'Purchase Stock Adjustment')
                       OR sl.note LIKE 'Reason: %'
                   )
                 ORDER BY sl.created_at DESC, sl.id DESC
                 LIMIT 50",
                [$concernId, $variantId]
            );

            $effectiveWeight = (float)($variant['weight'] ?? 0);
            $effectiveWeightUnit = $variant['weight_unit'] ?: 'kg';
            if ($effectiveWeight <= 0 && !empty($stitchingRecord['per_pc_weight'])) {
                $effectiveWeight = (float)$stitchingRecord['per_pc_weight'];
                $effectiveWeightUnit = 'kg';
            }
            if ($effectiveWeight <= 0 && !empty($stitchingRecord['item_total_weight']) && !empty($stitchingRecord['item_stitched_qty'])) {
                $effectiveWeight = round((float)$stitchingRecord['item_total_weight'] / (float)$stitchingRecord['item_stitched_qty'], 3);
                $effectiveWeightUnit = 'kg';
            }
            if ($effectiveWeight <= 0 && !empty($stitchingRecord['stitch_weight']) && !empty($stitchingRecord['stitched_pieces'])) {
                $effectiveWeight = round((float)$stitchingRecord['stitch_weight'] / (float)$stitchingRecord['stitched_pieces'], 3);
                $effectiveWeightUnit = 'kg';
            }
            if ($effectiveWeight <= 0 && !empty($variantAttributes['weight'])) {
                $effectiveWeight = (float)$variantAttributes['weight'];
            }
            if ($effectiveWeight <= 0) {
                $variantCatalogId = (int)($variant['catalog_id'] ?? $catId ?? 0);
                $variantSize = trim((string)($variant['size'] ?? ''));
                $variantProductCode = trim((string)($variant['product_code'] ?? ''));
                $pbiWeightRow = DB::fetch(
                    "SELECT net_weight, qty
                     FROM purchase_bill_items
                     WHERE concern_id = ? AND section_type = 'finished_goods' AND net_weight > 0
                       AND (
                           variant_id = ?
                           OR (catalog_id = ? AND ? <> ''
                               AND LOWER(TRIM(COALESCE(specification, ''))) = LOWER(TRIM(?)))
                           OR (item_code = ? AND ? <> '')
                       )
                     ORDER BY CASE
                                WHEN variant_id = ? THEN 0
                                WHEN item_code = ? THEN 1
                                ELSE 2
                              END,
                              CASE WHEN COALESCE(inward_status, 'pending') = 'completed' THEN 0 ELSE 1 END,
                              id DESC
                     LIMIT 1",
                    [
                        $concernId,
                        $variantId,
                        $variantCatalogId,
                        $variantSize,
                        $variantSize,
                        $variantProductCode,
                        $variantProductCode,
                        $variantId,
                        $variantProductCode,
                    ]
                );
                if ($pbiWeightRow && (float)$pbiWeightRow['net_weight'] > 0) {
                    $pbiQty = max(1.0, (float)($pbiWeightRow['qty'] ?? 1));
                    $effectiveWeight = round((float)$pbiWeightRow['net_weight'] / $pbiQty, 3);
                    $effectiveWeightUnit = 'kg';
                }
            }

            $effectivePrice = (float)($variant['price'] ?? 0);
            if ($effectivePrice <= 0 && (float)($stitchingRecord['item_discount_price'] ?? 0) > 0) {
                $effectivePrice = (float)$stitchingRecord['item_discount_price'];
            }
            if ($effectivePrice <= 0) {
                foreach ($purchaseInvoiceHistory as $purchaseInvoice) {
                    if ((float)($purchaseInvoice['selling_price'] ?? 0) > 0) {
                        $effectivePrice = (float)$purchaseInvoice['selling_price'];
                        break;
                    }
                }
            }
            if ($effectivePrice <= 0 && (float)($variant['label_price_snapshot'] ?? 0) > 0) {
                $effectivePrice = (float)$variant['label_price_snapshot'];
            }

            $effectiveMrp = (float)($variant['mrp'] ?? 0);
            if ($effectiveMrp <= 0 && (float)($stitchingRecord['item_base_price'] ?? 0) > 0) {
                $effectiveMrp = (float)$stitchingRecord['item_base_price'];
            }
            if ($effectiveMrp <= 0) {
                foreach ($purchaseInvoiceHistory as $purchaseInvoice) {
                    if ((float)($purchaseInvoice['mrp'] ?? 0) > 0) {
                        $effectiveMrp = (float)$purchaseInvoice['mrp'];
                        break;
                    }
                }
            }
            if ($effectiveMrp <= 0 && (float)($variant['label_mrp_snapshot'] ?? 0) > 0) {
                $effectiveMrp = (float)$variant['label_mrp_snapshot'];
            }

            $isProductionStock = !empty($qcRecord)
                || in_array((string)($stock['latest_inbound_module'] ?? ''), [
                    'Production QC',
                    'Production Inward',
                    'Production Stock Adjustment',
                ], true);
            $variantDisplayName = self::resolveStockDisplayName([
                'name' => $variant['name'] ?? '',
                'catalog_name' => $variant['style_name'] ?? '',
                'sub_subcategory_name' => $variant['sub_sub_category_name'] ?? '',
                'subcategory_name' => $variant['subcategory_name'] ?? '',
            ], $isProductionStock);

            echo json_encode([
                'success' => true,
                'variant' => [
                    'id'                    => (int)$variant['id'],
                    'concern_id'            => (int)$variant['concern_id'],
                    'concern_name'          => $variant['concern_name'] ?? 'Concern #' . $variant['concern_id'],
                    'concern_code'          => $variant['concern_code'] ?? '',
                    'name'                  => $variantDisplayName,
                    'product_code'              => $variant['product_code'],
                    'catalog_id'            => $catId ?: null,
                    'style_code'            => $variant['style_code'] ?? '',
                    'whole_code'            => $variant['whole_code'] ?? '',
                    'style_name'            => $variant['style_name'] ?? '',
                    'hierarchy_path'        => $variant['hierarchy_path'] ?? '',
                    'category_id'           => $variant['category_id'] ? (int)$variant['category_id'] : null,
                    'category_name'         => $variant['category_name'] ?? 'General',
                    'subcategory_id'        => $variant['subcategory_id'] ? (int)$variant['subcategory_id'] : null,
                    'subcategory_name'      => $variant['subcategory_name'] ?? '-',
                    'sub_subcategory_name'  => $variant['sub_subcategory_name'] ?? ($variant['sub_sub_category_name'] ?? '-'),
                    'sub_sub_category_name' => $variant['sub_subcategory_name'] ?? ($variant['sub_sub_category_name'] ?? '-'),
                    'size'                  => $variant['size'] ?: 'Free',
                    'weight'                => $effectiveWeight,
                    'weight_unit'           => $effectiveWeightUnit,
                    'cost_price'            => (float)$variant['cost_price'],
                    'price'                 => $effectivePrice,
                    'mrp'                   => $effectiveMrp,
                    'color'                 => $color !== '' ? $color : '-',
                    'hsn'                   => $hsn !== '' ? $hsn : '-',
                    'gst_rate'              => $gstRate,
                    'creation_month'        => !empty($variant['creation_month']) ? (int)$variant['creation_month'] : (!empty($variant['creation_date']) ? (int)date('n', strtotime((string)$variant['creation_date'])) : null),
                    'creation_year'         => !empty($variant['creation_year']) ? (int)$variant['creation_year'] : (!empty($variant['creation_date']) ? (int)date('Y', strtotime((string)$variant['creation_date'])) : null),
                    'purchase_date'         => !empty($variant['creation_date'])
                        ? date('Y-m-d', strtotime((string)$variant['creation_date']))
                        : (!empty($purchaseInvoiceHistory[0]['purchase_date'])
                            ? date('Y-m-d', strtotime((string)$purchaseInvoiceHistory[0]['purchase_date']))
                            : (!empty($purchaseInvoiceHistory[0]['bill_date']) ? date('Y-m-d', strtotime((string)$purchaseInvoiceHistory[0]['bill_date'])) : null)),
                    'expiry_date'           => !empty($variant['expiry_date'])
                        ? date('Y-m-d', strtotime((string)$variant['expiry_date']))
                        : (!empty($purchaseInvoiceHistory[0]['expiry_date']) ? date('Y-m-d', strtotime((string)$purchaseInvoiceHistory[0]['expiry_date'])) : null),
                    'attributes'            => $variantAttributes,
                ],
                'stock' => $stock ? [
                    'location'              => $stock['location'],
                    'qty'                   => (float)$stock['qty'],
                    'net_value'             => (float)$stock['qty'] * $effectivePrice,
                    'latest_inbound_module' => $stock['latest_inbound_module'],
                ] : null,
                'total_stock_qty'    => (float)($totalStock['total_qty'] ?? 0),
                'qr'                 => $qrData,
                'production_journey' => $productionJourney,
                'source_history' => [
                    'purchase_invoices' => $purchaseInvoiceHistory,
                    'inward_records' => $inwardHistory,
                    'production_records' => $productionHistory,
                    'stock_adjustments' => $stockEditHistory,
                ],
            ]);
        } catch (\Throwable $e) {
            $this->renderJson(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    public function updateDetails(): void
    {
        ModuleGuard::enforce('stocks', 'edit');
        $this->validateCsrf();

        try {
            VariantLabelPriceSnapshotService::ensureSchema();
            $concernId = $this->resolveStockActionConcern();
            $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
            $rawLocation = $_POST['location'] ?? null;
            if (!is_string($rawLocation)) {
                throw new \InvalidArgumentException('Select a valid stock location.');
            }
            $location = trim($rawLocation);
            if (!$variantId || $variantId < 1 || $location === '' || strlen($location) > 50) {
                throw new \InvalidArgumentException('Select a valid stock line.');
            }

            $rawHsnCode = $_POST['hsn_code'] ?? '';
            if (!is_scalar($rawHsnCode)) {
                throw new \InvalidArgumentException('Enter a valid HSN code.');
            }
            $hsnCode = trim((string)$rawHsnCode);
            if (strlen($hsnCode) > 50) {
                throw new \InvalidArgumentException('HSN code cannot exceed 50 characters.');
            }

            $rawReason = $_POST['edit_reason'] ?? null;
            if (!is_string($rawReason) || trim($rawReason) === '' || strlen(trim($rawReason)) > 1000) {
                throw new \InvalidArgumentException('Enter an edit reason (up to 1,000 characters).');
            }
            $editReason = trim($rawReason);

            $rawPurchaseItemId = $_POST['purchase_item_id'] ?? '';
            if (!is_scalar($rawPurchaseItemId) || ($rawPurchaseItemId !== '' && !preg_match('/^\d+$/D', (string)$rawPurchaseItemId))) {
                throw new \InvalidArgumentException('Select a valid purchase invoice line.');
            }
            $purchaseItemId = $rawPurchaseItemId === '' ? 0 : (int)$rawPurchaseItemId;

            $rawGstRate = $_POST['gst_rate'] ?? '';
            if ($rawGstRate === '' || $rawGstRate === null) {
                $gstRate = 0.0;
            } elseif (!is_scalar($rawGstRate) || !is_numeric($rawGstRate)) {
                throw new \InvalidArgumentException('Select a valid GST rate for the HSN code.');
            } else {
                $gstRate = (float)$rawGstRate;
            }
            if (!is_finite($gstRate) || $gstRate < 0 || $gstRate > 100) {
                throw new \InvalidArgumentException('GST rate must be between 0 and 100 percent.');
            }

            $rawWeight = $_POST['weight'] ?? null;
            if (!is_scalar($rawWeight) || !preg_match('/^\d+(?:\.\d{1,3})?$/D', trim((string)$rawWeight))) {
                throw new \InvalidArgumentException('Enter a valid unit weight with up to 3 decimal places.');
            }
            $weight = filter_var(trim((string)$rawWeight), FILTER_VALIDATE_FLOAT);
            if ($weight === false || !is_finite((float)$weight) || $weight < 0 || $weight > 9999999.999) {
                throw new \InvalidArgumentException('Unit weight must be between 0 and 9,999,999.999.');
            }

            $rawWeightUnit = $_POST['weight_unit'] ?? 'kg';
            if (!is_string($rawWeightUnit)) {
                throw new \InvalidArgumentException('Select a valid unit weight unit.');
            }
            $weightUnit = trim($rawWeightUnit);
            if (!in_array($weightUnit, ['kg', 'g', 'pcs', 'm', 'roll'], true)) {
                throw new \InvalidArgumentException('Select a valid unit weight unit.');
            }

            $readPrice = static function (string $field, string $label): float {
                $rawValue = $_POST[$field] ?? null;
                if (!is_scalar($rawValue) || trim((string)$rawValue) === '') {
                    throw new \InvalidArgumentException("{$label} is required.");
                }
                $rawValue = trim((string)$rawValue);
                $value = filter_var($rawValue, FILTER_VALIDATE_FLOAT);
                if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $rawValue)
                    || $value === false
                    || !is_finite((float)$value)
                    || $value < 0
                    || $value > 9999999999.99) {
                    throw new \InvalidArgumentException("Enter a valid {$label} between ₹0.00 and ₹9,999,999,999.99.");
                }
                return (float)$value;
            };
            $price = $readPrice('price', 'selling price');
            $mrp = $readPrice('mrp', 'MRP');

            $rawQuantity = $_POST['qty'] ?? null;
            $newQuantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
            if ($newQuantity === false || $newQuantity < 0 || $newQuantity > 9999999999) {
                throw new \InvalidArgumentException('Quantity must be a whole number between 0 and 9,999,999,999.');
            }

            PurchaseStockItemOverrideService::initTable();
            DB::beginTransaction();

            $stock = DB::fetch(
                "SELECT s.qty,
                        (SELECT inbound.ref_module
                         FROM stock_ledger inbound
                         WHERE inbound.concern_id = s.concern_id
                           AND inbound.variant_id = s.variant_id
                           AND inbound.location = s.location
                           AND inbound.qty_in > 0
                         ORDER BY inbound.id DESC
                         LIMIT 1) AS latest_inbound_module
                 FROM stocks s
                 JOIN variants v ON v.id = s.variant_id
                 WHERE s.concern_id = ? AND s.variant_id = ? AND s.location = ?
                 FOR UPDATE",
                [$concernId, $variantId, $location]
            );
            if (!$stock) {
                throw new \RuntimeException('This stock line was not found for the selected concern.');
            }

            $currentVariant = DB::fetch(
                "SELECT attributes, cost_price, catalog_id, product_code, size
                 FROM variants
                 WHERE id = ? AND concern_id = ?
                 FOR UPDATE",
                [$variantId, $concernId]
            );
            if (!$currentVariant) {
                throw new \RuntimeException('This product variant was not found for the selected concern.');
            }

            $variantCatalogId = (int)($currentVariant['catalog_id'] ?? 0);
            $variantCode = (string)($currentVariant['product_code'] ?? '');
            $variantSize = (string)($currentVariant['size'] ?? '');
            if ($variantCatalogId <= 0 && $variantCode !== '') {
                $lastDash = strrpos($variantCode, '-');
                $candidateStyleCode = $lastDash !== false ? substr($variantCode, 0, $lastDash) : $variantCode;
                $variantCatalogId = (int)DB::fetchValue(
                    "SELECT id
                     FROM catalogs
                     WHERE (style_code = ? OR code = ?)
                       AND (concern_id = ? OR concern_id = 1 OR concern_id IS NULL)
                     LIMIT 1",
                    [$candidateStyleCode, $candidateStyleCode, $concernId]
                );
            }
            $matchingPurchaseItems = DB::fetchAll(
                "SELECT pbi.*, pb.bill_no, pb.supplier_invoice_no, pb.bill_date,
                        COALESCE(s.name, 'Direct Entry') AS supplier_name
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id
                 LEFT JOIN suppliers s ON s.id = pb.supplier_id
                 WHERE pbi.concern_id = ? AND pbi.section_type = 'finished_goods'
                   AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed'
                   AND (
                       pbi.variant_id = ?
                       OR (pbi.catalog_id = ? AND ? > 0 AND ? <> ''
                           AND LOWER(TRIM(COALESCE(pbi.specification, ''))) = LOWER(TRIM(?)))
                       OR (pbi.item_code = ? AND ? <> '')
                   )
                 ORDER BY pbi.id DESC
                 FOR UPDATE",
                [
                    $concernId, $variantId, $variantCatalogId, $variantCatalogId,
                    $variantSize, $variantSize, $variantCode, $variantCode,
                ]
            );
            $matchingPurchaseItems = PurchaseStockItemOverrideService::applyToItems($matchingPurchaseItems, false);
            $editSource = trim((string)($_POST['edit_source'] ?? ''));
            if ($matchingPurchaseItems && $purchaseItemId === 0 && $editSource !== 'production') {
                throw new \InvalidArgumentException('Select the purchase invoice line you want to edit.');
            }
            $selectedPurchaseItem = null;
            foreach ($matchingPurchaseItems as $purchaseItem) {
                if ((int)$purchaseItem['id'] === $purchaseItemId) {
                    $selectedPurchaseItem = $purchaseItem;
                    break;
                }
            }
            if ($purchaseItemId > 0 && !$selectedPurchaseItem) {
                throw new \InvalidArgumentException('The selected purchase invoice line is not linked to this stock variant.');
            }
            VariantLabelPriceSnapshotService::preservePrintedVariantPrices($concernId, $variantId);

            $costPrice = isset($_POST['cost_price']) && $_POST['cost_price'] !== ''
                ? round((float)$_POST['cost_price'], 2)
                : (float)$currentVariant['cost_price'];
            if ($costPrice < 0 || !($costPrice < $price && $price < $mrp)) {
                throw new \InvalidArgumentException('Prices must follow: Cost Price < Selling Price < MRP.');
            }

            $attributes = json_decode((string)($currentVariant['attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            if ($hsnCode !== '') {
                $attributes['hsn'] = $hsnCode;
            } else {
                unset($attributes['hsn']);
            }
            $attributes['weight'] = $weight;
            $attributes['gst_rate'] = $gstRate;

            $rawPurchaseDate = trim((string)($_POST['purchase_date'] ?? ''));
            $rawExpiryDate = trim((string)($_POST['expiry_date'] ?? ''));
            $purchaseDateVal = null;
            if ($rawPurchaseDate !== '') {
                $pDt = \DateTime::createFromFormat('Y-m-d', $rawPurchaseDate);
                if (!$pDt || $pDt->format('Y-m-d') !== $rawPurchaseDate) {
                    throw new \InvalidArgumentException('Enter a valid Purchase Date (YYYY-MM-DD).');
                }
                $purchaseDateVal = $rawPurchaseDate;
            }
            $expiryDateVal = null;
            if ($rawExpiryDate !== '') {
                $eDt = \DateTime::createFromFormat('Y-m-d', $rawExpiryDate);
                if (!$eDt || $eDt->format('Y-m-d') !== $rawExpiryDate) {
                    throw new \InvalidArgumentException('Enter a valid Expiry Date (YYYY-MM-DD).');
                }
                $expiryDateVal = $rawExpiryDate;
            }

            $updateFields = [
                'weight = ?',
                'weight_unit = ?',
                'cost_price = ?',
                'price = ?',
                'mrp = ?',
                'attributes = ?',
            ];
            $updateParams = [$weight, $weightUnit, $costPrice, $price, $mrp, json_encode($attributes)];
            if (array_key_exists('purchase_date', $_POST)) {
                $updateFields[] = 'creation_date = ?';
                $updateParams[] = $purchaseDateVal;
                $updateFields[] = 'creation_month = ?';
                $updateParams[] = $purchaseDateVal ? (int)date('n', strtotime($purchaseDateVal)) : null;
                $updateFields[] = 'creation_year = ?';
                $updateParams[] = $purchaseDateVal ? (int)date('Y', strtotime($purchaseDateVal)) : null;
            }
            if (array_key_exists('expiry_date', $_POST)) {
                $updateFields[] = 'expiry_date = ?';
                $updateParams[] = $expiryDateVal;
            }
            $updateParams[] = $variantId;
            $updateParams[] = $concernId;

            DB::query(
                "UPDATE variants SET " . implode(', ', $updateFields) . " WHERE id = ? AND concern_id = ?",
                $updateParams
            );
            if ($selectedPurchaseItem && (array_key_exists('purchase_date', $_POST) || array_key_exists('expiry_date', $_POST))) {
                $pbiSet = [];
                $pbiParams = [];
                if (array_key_exists('purchase_date', $_POST)) {
                    $pbiSet[] = 'purchase_date = ?';
                    $pbiParams[] = $purchaseDateVal;
                }
                if (array_key_exists('expiry_date', $_POST)) {
                    $pbiSet[] = 'expiry_date = ?';
                    $pbiParams[] = $expiryDateVal;
                }
                if ($pbiSet) {
                    $pbiParams[] = $purchaseItemId;
                    DB::query('UPDATE purchase_bill_items SET ' . implode(', ', $pbiSet) . ' WHERE id = ?', $pbiParams);
                }
            }

            $invoiceTotalQty = 0.0;
            foreach ($matchingPurchaseItems as $purchaseItem) {
                $invoiceTotalQty += (float)($purchaseItem['qty'] ?? 0);
            }
            $currentQuantity = $selectedPurchaseItem
                ? (float)$selectedPurchaseItem['qty']
                : ($editSource === 'production' && $matchingPurchaseItems
                    ? max(0.0, (float)$stock['qty'] - $invoiceTotalQty)
                    : (float)$stock['qty']);
            $targetQuantity = (float)$newQuantity;
            $difference = $targetQuantity - $currentQuantity;
            if ($selectedPurchaseItem) {
                $weightInKg = $weightUnit === 'g'
                    ? $weight / 1000
                    : ($weightUnit === 'kg' ? $weight : null);
                $netWeight = $weightInKg === null
                    ? (float)($selectedPurchaseItem['net_weight'] ?? 0)
                    : round($weightInKg * $targetQuantity, 2);
                $purchaseOverride = PurchaseStockItemOverrideService::saveItemOverride(
                    $concernId,
                    $purchaseItemId,
                    'finished_goods',
                    [
                        'item_name' => (string)($selectedPurchaseItem['item_name'] ?? ''),
                        'item_code' => (string)($selectedPurchaseItem['item_code'] ?? ''),
                        'specification' => (string)($selectedPurchaseItem['specification'] ?? ''),
                        'color' => (string)($selectedPurchaseItem['color'] ?? ''),
                        'unit' => (string)($selectedPurchaseItem['unit'] ?? 'Pieces'),
                        'qty' => $targetQuantity,
                        'net_weight' => $netWeight,
                        'unit_price' => (float)($selectedPurchaseItem['unit_price'] ?? 0),
                        'mrp' => $mrp,
                        'selling_price' => $price,
                        'total_value' => round($targetQuantity * (float)($selectedPurchaseItem['unit_price'] ?? 0), 2),
                        'hsn_code' => $hsnCode,
                        'gst_rate' => $gstRate,
                    ],
                    Auth::id(),
                    $editReason
                );
                if (!$purchaseOverride) {
                    throw new \RuntimeException('Unable to save the selected purchase invoice line.');
                }
                PurchaseStockItemOverrideService::recordEditHistory(
                    $concernId,
                    $purchaseItemId,
                    'finished_goods',
                    $editReason,
                    $selectedPurchaseItem,
                    $purchaseOverride['after'],
                    Auth::id()
                );
            }
            if (abs($difference) > 0.00001) {
                $refModule = $this->stockAdjustmentModule((string)$stock['latest_inbound_module'], $concernId, $variantId);
                StockService::move(
                    $concernId,
                    $variantId,
                    $location,
                    max(0, $difference),
                    max(0, -$difference),
                    $refModule,
                    null,
                    "Reason: {$editReason} | Stock balance adjusted from {$currentQuantity} to {$targetQuantity}.",
                    Auth::id()
                );
            } else {
                StockService::recordAudit(
                    $concernId,
                    $variantId,
                    $location,
                    'Stock Details Edit',
                    $purchaseItemId ?: null,
                    "Reason: {$editReason}",
                    Auth::id()
                );
            }

            DB::commit();
            $this->flash('success', 'Product details and stock balance updated successfully.');
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Unable to update stock details: ' . $e->getMessage());
        }

        $this->redirect('/m/stocks');
    }

    public function updateQuantity(): void
    {
        $this->changeStockQuantity(false);
    }

    public function deleteStockLine(): void
    {
        $this->changeStockQuantity(true);
    }

    public function bulkDeleteStockLines(): void
    {
        ModuleGuard::enforce('stocks', 'delete');
        $this->validateCsrf();

        try {
            $rawJson = $_POST['items_json'] ?? '';
            if (!is_string($rawJson) || trim($rawJson) === '') {
                throw new \InvalidArgumentException('No stock lines selected.');
            }
            $decoded = json_decode($rawJson, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || empty($decoded)) {
                throw new \InvalidArgumentException('Invalid stock line selection.');
            }

            $isSuperAdmin = Auth::isSuperAdmin();
            $sessionConcernId = Auth::concernId();
            $targets = [];
            foreach ($decoded as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $vid = filter_var($entry['variant_id'] ?? null, FILTER_VALIDATE_INT);
                $cid = filter_var($entry['concern_id'] ?? null, FILTER_VALIDATE_INT);
                $loc = is_string($entry['location'] ?? null) ? trim($entry['location']) : '';
                if (!$isSuperAdmin) {
                    if (!$sessionConcernId || ($cid && (int)$cid !== (int)$sessionConcernId)) {
                        throw new \RuntimeException('Cross-concern stock deletion is not permitted.');
                    }
                    $cid = (int)$sessionConcernId;
                }
                if (!$vid || $vid < 1 || !$cid || $cid < 1 || $loc === '' || strlen($loc) > 50) {
                    throw new \InvalidArgumentException('One or more selected stock lines are invalid.');
                }
                $key = "{$cid}\0{$vid}\0{$loc}";
                $targets[$key] = [
                    'concern_id' => (int)$cid,
                    'variant_id' => (int)$vid,
                    'location'   => $loc,
                ];
            }
            if (empty($targets)) {
                throw new \InvalidArgumentException('No valid stock lines selected.');
            }

            $orderedTargets = array_values($targets);
            usort($orderedTargets, static function (array $a, array $b): int {
                if ($a['concern_id'] !== $b['concern_id']) {
                    return $a['concern_id'] <=> $b['concern_id'];
                }
                if ($a['variant_id'] !== $b['variant_id']) {
                    return $a['variant_id'] <=> $b['variant_id'];
                }
                return strcmp($a['location'], $b['location']);
            });

            DB::beginTransaction();
            $zeroedCount = 0;
            $affectedVariants = [];
            $userId = Auth::id();

            foreach ($orderedTargets as $t) {
                $concernId = $t['concern_id'];
                $variantId = $t['variant_id'];
                $location = $t['location'];

                $stock = DB::fetch(
                    "SELECT s.qty,
                            (SELECT inbound.ref_module
                             FROM stock_ledger inbound
                             WHERE inbound.concern_id = s.concern_id
                               AND inbound.variant_id = s.variant_id
                               AND inbound.location = s.location
                               AND inbound.qty_in > 0
                             ORDER BY inbound.id DESC
                             LIMIT 1) AS latest_inbound_module
                     FROM stocks s
                     JOIN variants v ON v.id = s.variant_id
                     WHERE s.concern_id = ? AND s.variant_id = ? AND s.location = ?
                     FOR UPDATE",
                    [$concernId, $variantId, $location]
                );
                if (!$stock) {
                    continue;
                }

                $currentQuantity = (float)$stock['qty'];
                if ($currentQuantity > 0.00001) {
                    $refModule = $this->stockAdjustmentModule((string)$stock['latest_inbound_module'], $concernId, $variantId);
                    StockService::move(
                        $concernId,
                        $variantId,
                        $location,
                        0.0,
                        $currentQuantity,
                        $refModule,
                        null,
                        "Bulk live stock line removed; balance adjusted from {$currentQuantity} to zero.",
                        $userId
                    );
                }
                $zeroedCount++;
                $affectedVariants["{$concernId}\0{$variantId}"] = [$concernId, $variantId];
            }

            if ($zeroedCount === 0) {
                throw new \RuntimeException('None of the selected stock lines were found.');
            }

            $affectedBillIds = [];
            foreach ($affectedVariants as [$concernId, $variantId]) {
                $remainingStock = (float)(DB::fetchValue(
                    'SELECT COALESCE(SUM(qty), 0) FROM stocks WHERE concern_id = ? AND variant_id = ?',
                    [$concernId, $variantId]
                ) ?? 0);
                if ($remainingStock <= 0.0001) {
                    $affectedItems = DB::fetchAll(
                        "SELECT id, purchase_bill_id
                         FROM purchase_bill_items
                         WHERE concern_id = ? AND variant_id = ? AND inward_status = 'completed'",
                        [$concernId, $variantId]
                    );
                    if (!empty($affectedItems)) {
                        DB::query(
                            "UPDATE purchase_bill_items
                             SET inward_status = 'pending'
                             WHERE concern_id = ? AND variant_id = ? AND inward_status = 'completed'",
                            [$concernId, $variantId]
                        );
                        foreach ($affectedItems as $row) {
                            $bid = (int)($row['purchase_bill_id'] ?? 0);
                            if ($bid > 0) {
                                $affectedBillIds[$bid] = $bid;
                            }
                        }
                    }
                }
            }

            foreach ($affectedBillIds as $affectedBillId) {
                $counts = DB::fetch(
                    "SELECT COUNT(*) AS total_cnt,
                            SUM(CASE WHEN inward_status = 'completed' THEN 1 ELSE 0 END) AS completed_cnt
                     FROM purchase_bill_items
                     WHERE purchase_bill_id = ?",
                    [$affectedBillId]
                );
                $totalCnt = (int)($counts['total_cnt'] ?? 0);
                $completedCnt = (int)($counts['completed_cnt'] ?? 0);
                $newBillStatus = $totalCnt > 0 && $completedCnt >= $totalCnt
                    ? 'completed'
                    : ($completedCnt > 0 ? 'partial' : 'pending');
                DB::query(
                    'UPDATE purchase_bills SET inward_status = ? WHERE id = ?',
                    [$newBillStatus, $affectedBillId]
                );
            }

            DB::commit();
            $this->flash('success', "{$zeroedCount} stock line(s) were zeroed. Their movement history remains in the stock ledger.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Unable to bulk delete stock lines: ' . $e->getMessage());
        }

        $this->redirect('/m/stocks');
    }

    private function changeStockQuantity(bool $remove): void
    {
        ModuleGuard::enforce('stocks', $remove ? 'delete' : 'edit');
        $this->validateCsrf();

        try {
            $concernId = $this->resolveStockActionConcern();
            $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
            $rawLocation = $_POST['location'] ?? null;
            if (!is_string($rawLocation)) {
                throw new \InvalidArgumentException('Select a valid stock location.');
            }
            $location = trim($rawLocation);
            if (!$variantId || $variantId < 1 || $location === '' || strlen($location) > 50) {
                throw new \InvalidArgumentException('Select a valid stock line.');
            }

            $newQuantity = 0;
            if (!$remove) {
                $rawQuantity = $_POST['qty'] ?? null;
                $newQuantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
                if ($newQuantity === false || $newQuantity < 0 || $newQuantity > 9999999999) {
                    throw new \InvalidArgumentException('Quantity must be a whole number between 0 and 9,999,999,999.');
                }
            }

            DB::beginTransaction();
            $stock = DB::fetch(
                "SELECT s.qty,
                        (SELECT inbound.ref_module
                         FROM stock_ledger inbound
                         WHERE inbound.concern_id = s.concern_id
                           AND inbound.variant_id = s.variant_id
                           AND inbound.location = s.location
                           AND inbound.qty_in > 0
                         ORDER BY inbound.id DESC
                         LIMIT 1) AS latest_inbound_module
                 FROM stocks s
                 JOIN variants v ON v.id = s.variant_id
                 WHERE s.concern_id = ? AND s.variant_id = ? AND s.location = ?
                 FOR UPDATE",
                [$concernId, $variantId, $location]
            );
            if (!$stock) {
                throw new \RuntimeException('This stock line was not found for the selected concern.');
            }

            $currentQuantity = (float)$stock['qty'];
            $targetQuantity = $remove ? 0.0 : (float)$newQuantity;
            $difference = $targetQuantity - $currentQuantity;
            if (abs($difference) > 0.00001) {
                $refModule = $this->stockAdjustmentModule((string)$stock['latest_inbound_module'], $concernId, $variantId);
                StockService::move(
                    $concernId,
                    $variantId,
                    $location,
                    max(0, $difference),
                    max(0, -$difference),
                    $refModule,
                    null,
                    $remove
                        ? "Live stock line removed; balance adjusted from {$currentQuantity} to zero."
                        : "Live stock quantity adjusted from {$currentQuantity} to {$targetQuantity}.",
                    Auth::id()
                );
            }

            if ($remove) {
                $remainingStock = (float)(DB::fetchValue(
                    'SELECT COALESCE(SUM(qty), 0) FROM stocks WHERE concern_id = ? AND variant_id = ?',
                    [$concernId, $variantId]
                ) ?? 0);
                if ($remainingStock <= 0.0001) {
                    $affectedItems = DB::fetchAll(
                        "SELECT id, purchase_bill_id
                         FROM purchase_bill_items
                         WHERE concern_id = ? AND variant_id = ? AND inward_status = 'completed'",
                        [$concernId, $variantId]
                    );
                    if (!empty($affectedItems)) {
                        DB::query(
                            "UPDATE purchase_bill_items
                             SET inward_status = 'pending'
                             WHERE concern_id = ? AND variant_id = ? AND inward_status = 'completed'",
                            [$concernId, $variantId]
                        );
                        $billIds = array_values(array_unique(array_map(
                            static fn(array $row): int => (int)($row['purchase_bill_id'] ?? 0),
                            $affectedItems
                        )));
                        foreach ($billIds as $affectedBillId) {
                            if ($affectedBillId <= 0) {
                                continue;
                            }
                            $counts = DB::fetch(
                                "SELECT COUNT(*) AS total_cnt,
                                        SUM(CASE WHEN inward_status = 'completed' THEN 1 ELSE 0 END) AS completed_cnt
                                 FROM purchase_bill_items
                                 WHERE purchase_bill_id = ?",
                                [$affectedBillId]
                            );
                            $totalCnt = (int)($counts['total_cnt'] ?? 0);
                            $completedCnt = (int)($counts['completed_cnt'] ?? 0);
                            $newBillStatus = $totalCnt > 0 && $completedCnt >= $totalCnt
                                ? 'completed'
                                : ($completedCnt > 0 ? 'partial' : 'pending');
                            DB::query(
                                'UPDATE purchase_bills SET inward_status = ? WHERE id = ?',
                                [$newBillStatus, $affectedBillId]
                            );
                        }
                    }
                }
            }

            DB::commit();
            $this->flash(
                'success',
                $remove
                    ? 'Stock line was zeroed. Its movement history remains in the stock ledger.'
                    : 'Stock quantity updated and recorded in the stock ledger.'
            );
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Unable to update stock: ' . $e->getMessage());
        }

        $this->redirect('/m/stocks');
    }

    public function bulkUpdatePrice(): void
    {
        ModuleGuard::enforce('stocks', 'edit');
        $this->validateCsrf();

        try {
            $concernId = $this->resolveStockActionConcern();

            $rawIds = $_POST['variant_ids'] ?? [];
            if (!is_array($rawIds) || empty($rawIds)) {
                throw new \InvalidArgumentException('No products selected.');
            }
            $variantIds = array_values(array_filter(
                array_map(fn($id) => filter_var($id, FILTER_VALIDATE_INT), $rawIds),
                fn($id) => $id !== false && $id > 0
            ));
            if (empty($variantIds)) {
                throw new \InvalidArgumentException('Invalid product selection.');
            }
            $variantIds = array_values(array_unique($variantIds));

            $rawNewPrice = $_POST['price'] ?? null;
            if (!is_scalar($rawNewPrice)) {
                throw new \InvalidArgumentException('Enter a valid selling price (≥ 0).');
            }
            $newPrice = filter_var(trim((string)$rawNewPrice), FILTER_VALIDATE_FLOAT);
            if ($newPrice === false || !preg_match('/^\d+(?:\.\d{1,2})?$/D', trim((string)$rawNewPrice)) || $newPrice < 0 || $newPrice > 9999999999.99) {
                throw new \InvalidArgumentException('Enter a valid selling price (≥ 0).');
            }

            $newMrp = null;
            $rawNewMrp = $_POST['mrp'] ?? null;
            if ($rawNewMrp !== null && !is_scalar($rawNewMrp)) {
                throw new \InvalidArgumentException('Enter a valid MRP (≥ 0).');
            }
            if (is_scalar($rawNewMrp) && trim((string)$rawNewMrp) !== '') {
                $rawNewMrp = trim((string)$rawNewMrp);
                $newMrp = filter_var($rawNewMrp, FILTER_VALIDATE_FLOAT);
                if ($newMrp === false
                    || !preg_match('/^\d+(?:\.\d{1,2})?$/D', $rawNewMrp)
                    || $newMrp < 0
                    || $newMrp > 9999999999.99) {
                    throw new \InvalidArgumentException('Enter a valid MRP (≥ 0).');
                }
            }

            $placeholders = implode(',', array_fill(0, count($variantIds), '?'));
            $selectedVariants = DB::fetchAll(
                "SELECT id, cost_price, mrp FROM variants WHERE concern_id = ? AND id IN ({$placeholders})",
                array_merge([$concernId], $variantIds)
            );
            if (count($selectedVariants) !== count($variantIds)) {
                throw new \InvalidArgumentException('One or more selected products are not available in this concern.');
            }
            foreach ($selectedVariants as $selectedVariant) {
                $targetMrp = $newMrp ?? (float)$selectedVariant['mrp'];
                if (!((float)$selectedVariant['cost_price'] < $newPrice && $newPrice < $targetMrp)) {
                    throw new \InvalidArgumentException('Bulk prices must follow Cost Price < Selling Price < MRP for every selected product.');
                }
            }

            foreach ($variantIds as $variantId) {
                VariantLabelPriceSnapshotService::preservePrintedVariantPrices($concernId, (int)$variantId);
            }

            if ($newMrp !== null) {
                $params = array_merge([$newPrice, $newMrp], $variantIds, [$concernId]);
                DB::query("UPDATE variants SET price = ?, mrp = ? WHERE id IN ({$placeholders}) AND concern_id = ?", $params);
            } else {
                $params = array_merge([$newPrice], $variantIds, [$concernId]);
                DB::query("UPDATE variants SET price = ? WHERE id IN ({$placeholders}) AND concern_id = ?", $params);
            }

            $count = count($variantIds);
            $this->flash('success', "Price updated to ₹" . number_format($newPrice, 2) . " for {$count} product(s).");
        } catch (\Throwable $e) {
            $this->flash('error', 'Unable to update prices: ' . $e->getMessage());
        }

        $this->redirect('/m/stocks');
    }

    private function resolveStockActionConcern(): int
    {
        $rawConcernId = $_POST['concern_id'] ?? null;
        $postedConcernId = is_scalar($rawConcernId)
            ? filter_var($rawConcernId, FILTER_VALIDATE_INT)
            : false;
        if (Auth::isSuperAdmin()) {
            if ($postedConcernId === false || $postedConcernId < 1) {
                throw new \InvalidArgumentException('Select a concern for this stock action.');
            }
            return $postedConcernId;
        }

        $concernId = (int)(Auth::concernId() ?? 0);
        if (
            $concernId < 1 ||
            ($postedConcernId !== false && $postedConcernId > 0 && $postedConcernId !== $concernId)
        ) {
            throw new \InvalidArgumentException('This stock line is outside your concern.');
        }
        return $concernId;
    }

    private function stockAdjustmentModule(string $latestInboundModule, ?int $concernId = null, ?int $variantId = null): string
    {
        if (in_array($latestInboundModule, ['Production Inward', 'Production Stock Adjustment', 'Production QC'], true)) {
            return 'Production Stock Adjustment';
        }
        if (in_array($latestInboundModule, ['Purchase Inward', 'Purchase Inward Item', 'Purchase Stock Adjustment'], true)) {
            return 'Purchase Stock Adjustment';
        }
        if ($concernId && $variantId) {
            $hasProd = DB::fetchValue(
                "SELECT 1 FROM stock_ledger WHERE concern_id = ? AND variant_id = ? AND ref_module IN ('Production QC', 'Production Inward', 'Production Stock Adjustment') LIMIT 1",
                [$concernId, $variantId]
            );
            if ($hasProd) {
                return 'Production Stock Adjustment';
            }
            $hasPurch = DB::fetchValue(
                "SELECT 1 FROM stock_ledger WHERE concern_id = ? AND variant_id = ? AND ref_module IN ('Purchase Inward', 'Purchase Inward Item', 'Purchase Stock Adjustment') LIMIT 1",
                [$concernId, $variantId]
            );
            if ($hasPurch) {
                return 'Purchase Stock Adjustment';
            }
        }
        throw new \RuntimeException('Only own-product and purchase-product stock can be adjusted here.');
    }

    public function ledger(): void {
        $cid = Auth::concernId();

        $sql = "SELECT sl.*, v.name AS variant_name, v.product_code, v.weight_unit, u.name AS user_name,
                       con.name AS concern_name, con.code AS concern_code,
                       cat.name AS catalog_name,
                       ssc.name AS sub_subcategory_name,
                       sub.name AS subcategory_name,
                       (SELECT si_lbl.catalog_label_name FROM stitching_items si_lbl WHERE si_lbl.variant_id = v.id AND si_lbl.catalog_label_name IS NOT NULL AND TRIM(si_lbl.catalog_label_name) != '' ORDER BY si_lbl.id DESC LIMIT 1) AS stitching_label_name,
                       EXISTS(SELECT 1 FROM stock_ledger sl_own WHERE sl_own.concern_id = sl.concern_id AND sl_own.variant_id = sl.variant_id AND sl_own.ref_module IN ('Production QC', 'Production QC Rework', 'Production Inward', 'Production Stock Adjustment', 'Production Inward Damage')) AS is_own_production,
                       COALESCE(stk.current_stock, 0) AS current_stock
                FROM stock_ledger sl
                JOIN variants v ON sl.variant_id = v.id
                LEFT JOIN catalogs cat ON cat.id = COALESCE(
                    NULLIF(v.catalog_id, 0),
                    (SELECT NULLIF(si_cat.catalog_id, 0) FROM stitching_items si_cat WHERE si_cat.variant_id = v.id AND si_cat.catalog_id IS NOT NULL AND si_cat.catalog_id > 0 ORDER BY si_cat.id DESC LIMIT 1),
                    (SELECT NULLIF(pr_cat.catalog_id, 0) FROM stitching_items si_pr JOIN cutting_items ci_pr ON ci_pr.id = si_pr.cutting_item_id JOIN program_rolls pr_cat ON pr_cat.id = ci_pr.program_roll_id WHERE si_pr.variant_id = v.id AND pr_cat.catalog_id IS NOT NULL AND pr_cat.catalog_id > 0 ORDER BY si_pr.id DESC LIMIT 1),
                    (SELECT NULLIF(pp_cat.catalog_id, 0) FROM stitching_items si_pp JOIN stitching_logs sl_pp ON sl_pp.id = si_pp.stitching_id JOIN production_programs pp_cat ON pp_cat.id = sl_pp.program_id WHERE si_pp.variant_id = v.id AND pp_cat.catalog_id IS NOT NULL AND pp_cat.catalog_id > 0 ORDER BY si_pp.id DESC LIMIT 1),
                    (SELECT NULLIF(b_cat.catalog_id, 0) FROM batches b_src JOIN qc_inspections qi_src ON qi_src.id = b_src.qc_batch_id JOIN stitching_logs sl_b ON sl_b.id = qi_src.stitching_batch_id JOIN production_programs b_cat ON b_cat.id = sl_b.program_id WHERE b_src.variant_id = v.id AND b_cat.catalog_id IS NOT NULL AND b_cat.catalog_id > 0 ORDER BY b_src.id DESC LIMIT 1)
                )
                LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(
                    NULLIF(v.sub_sub_category_id, 0),
                    NULLIF(cat.sub_sub_category_id, 0),
                    (SELECT NULLIF(pr_ssc.sub_sub_category_id, 0) FROM stitching_items si_ssc JOIN cutting_items ci_ssc ON ci_ssc.id = si_ssc.cutting_item_id JOIN program_rolls pr_ssc ON pr_ssc.id = ci_ssc.program_roll_id WHERE si_ssc.variant_id = v.id AND pr_ssc.sub_sub_category_id IS NOT NULL AND pr_ssc.sub_sub_category_id > 0 ORDER BY si_ssc.id DESC LIMIT 1)
                )
                LEFT JOIN subcategories sub ON sub.id = COALESCE(
                    NULLIF(v.subcategory_id, 0),
                    NULLIF(cat.subcategory_id, 0),
                    NULLIF(ssc.subcategory_id, 0)
                )
                LEFT JOIN concerns con ON sl.concern_id = con.id
                LEFT JOIN users u ON sl.created_by = u.id
                LEFT JOIN (
                    SELECT concern_id, variant_id, COALESCE(SUM(CASE WHEN qty > 0 THEN qty ELSE 0 END), 0) AS current_stock
                    FROM stocks
                    WHERE location NOT LIKE '%:DAMAGED%'
                      AND location NOT LIKE '%:QUARANTINE%'
                      AND location NOT LIKE '%:RESERVED%'
                      AND location NOT LIKE '%IN_TRANSIT%'
                    GROUP BY concern_id, variant_id
                ) stk ON stk.concern_id = sl.concern_id AND stk.variant_id = sl.variant_id";
        
        $params = [];
        $where = [
            "sl.location NOT LIKE '%:DAMAGED%'",
            "sl.location NOT LIKE '%:QUARANTINE%'",
            "sl.location NOT LIKE '%:RESERVED%'",
            "sl.location NOT LIKE '%IN_TRANSIT%'"
        ];
        if ($cid) {
            $where[] = "sl.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " WHERE " . implode(" AND ", $where);
        $sql .= " ORDER BY sl.id DESC";
        $ledger = DB::fetchAll($sql, $params);
        $unifiedCodes = [];
        $runningBalanceByKey = [];
        foreach ($ledger as &$entry) {
            $variantId = (int)$entry['variant_id'];
            if (!array_key_exists($variantId, $unifiedCodes)) {
                $unifiedCodes[$variantId] = \App\Services\QrService::formatBrandVariantCode($variantId) ?: ($entry['product_code'] ?? '');
            }
            $entry['product_code'] = $unifiedCodes[$variantId];
            $entry['variant_name'] = self::resolveLedgerItemName($entry);

            $balKey = (int)($entry['concern_id'] ?? 0) . ':' . $variantId;
            if (!array_key_exists($balKey, $runningBalanceByKey)) {
                $runningBalanceByKey[$balKey] = (float)($entry['current_stock'] ?? 0);
            }
            $entry['running_balance'] = round($runningBalanceByKey[$balKey], 4);
            $runningBalanceByKey[$balKey] -= (float)($entry['qty_in'] ?? 0);
            $runningBalanceByKey[$balKey] += (float)($entry['qty_out'] ?? 0);
        }
        unset($entry);

        $this->render('concern/stock_ledger', [
            'pageTitle'     => 'Stock Movement Ledger (Audit Trail)',
            'currentModule' => 'stocks',
            'ledger'        => $ledger,
            'selectedCid'   => $cid,
        ]);
    }

    public function exportAlerts(): void {
        self::ensureVariantSchema();
        $cid = Auth::concernId();
        $alertType = strtolower((string)($_GET['alert'] ?? ''));
        $format = strtolower((string)($_GET['format'] ?? 'excel'));
        if (!in_array($alertType, ['low_stock', 'expiry'], true)) {
            http_response_code(400);
            echo 'Unsupported stock alert export type.';
            return;
        }

        $rows = [];
        $totalUnits = 0.0;
        if ($alertType === 'expiry') {
            $alertDays = StockExpiryAlertService::alertDays($cid ?: null);
            $products = StockExpiryAlertService::getExpiringProducts($cid, $alertDays);
            $headers = ['Variant ID', 'Alert Type', 'Concern', 'Product Code', 'Product', 'Category', 'Subcategory', 'Size', 'Current Stock', 'Expiry Date', 'Days to Expiry'];
            foreach ($products as $product) {
                $daysToExpiry = (int)$product['days_to_expiry'];
                $quantity = (float)$product['current_qty'];
                $totalUnits += $quantity;
                $rows[] = [
                    (int)$product['variant_id'],
                    $daysToExpiry < 0 ? 'Expired' : 'Expiring',
                    $product['concern_name'] ?? 'Consolidated',
                    $product['product_code'] ?? '',
                    $product['variant_name'] ?? '',
                    $product['category_name'] ?? 'General',
                    $product['subcategory_name'] ?? '-',
                    $product['size'] ?? '',
                    $quantity,
                    date('d/m/Y', strtotime((string)$product['expiry_date'])),
                    $daysToExpiry,
                ];
            }
            $reportTitle = 'Stock Expiry Alerts';
            $metadata = [
                'Report Title' => $reportTitle,
                'Warning Window' => $alertDays . ' days',
                'Generated At' => date('d M Y, h:i A'),
                'Alert Lines' => count($rows),
                'Total Units' => number_format($totalUnits, 2),
            ];
        } else {
            $sql = "SELECT s.concern_id, s.variant_id, s.location, s.qty,
                           v.name AS variant_name, v.product_code, v.size, v.weight_unit,
                           COALESCE(c.name, 'General') AS category_name,
                           COALESCE(con.name, 'Consolidated') AS concern_name
                    FROM stocks s
                    JOIN variants v ON v.id = s.variant_id
                    LEFT JOIN catalogs cat ON cat.id = v.catalog_id
                    LEFT JOIN categories c ON c.id = COALESCE(v.category_id, cat.category_id)
                    LEFT JOIN concerns con ON con.id = s.concern_id
                    WHERE s.qty > 0
                      AND s.location NOT LIKE '%:DAMAGED%'
                      AND s.location NOT LIKE '%:QUARANTINE%'
                      AND s.location NOT LIKE '%:RESERVED%'
                      AND s.location NOT LIKE '%IN_TRANSIT%'";
            $params = [];
            if ($cid) {
                $sql .= ' AND s.concern_id = ?';
                $params[] = $cid;
            }
            $sql .= ' ORDER BY s.qty ASC, v.name ASC';
            $stockRows = DB::fetchAll($sql, $params);
            $thresholds = StockLowStockAlertService::getThresholds(array_column($stockRows, 'concern_id'));
            $headers = ['Variant ID', 'Alert Type', 'Concern', 'Product Code', 'Product', 'Category', 'Size', 'Location', 'Stock', 'Alert Threshold'];
            foreach ($stockRows as $stock) {
                $concernId = (int)$stock['concern_id'];
                $threshold = (int)($thresholds[$concernId] ?? StockLowStockAlertService::DEFAULT_THRESHOLD);
                $quantity = (float)$stock['qty'];
                if ($quantity > $threshold) {
                    continue;
                }
                $totalUnits += $quantity;
                $unit = trim((string)($stock['weight_unit'] ?? '')) ?: 'Pcs';
                $rows[] = [
                    (int)$stock['variant_id'],
                    'Low Stock',
                    $stock['concern_name'],
                    $stock['product_code'] ?? '',
                    $stock['variant_name'] ?? '',
                    $stock['category_name'] ?? 'General',
                    $stock['size'] ?? '',
                    $stock['location'] ?? 'Main Store',
                    number_format($quantity, 2) . ' ' . $unit,
                    '≤ ' . $threshold,
                ];
            }
            $reportTitle = 'Low Stock Alerts';
            $metadata = [
                'Report Title' => $reportTitle,
                'Threshold Scope' => 'Concern-specific configured quantities',
                'Generated At' => date('d M Y, h:i A'),
                'Alert Lines' => count($rows),
                'Total Units' => number_format($totalUnits, 2),
            ];
        }

        $filename = $alertType . '_alerts_' . date('Ymd_His');
        $totals = array_fill(0, count($headers), '');
        $totals[0] = 'Total alert lines: ' . count($rows);
        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView($reportTitle, $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, $reportTitle, $metadata, $headers, $rows, $totals);
        }
    }

    public function exportStocks(): void {
        self::ensureVariantSchema();
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT s.*, v.name AS variant_name, v.product_code, v.size, v.attributes AS variant_attributes, v.is_complementary AS variant_complementary, v.weight, v.weight_unit, v.cost_price, v.price, v.mrp, v.creation_date, v.expiry_date,
                       COALESCE(
                           v.creation_date,
                           (
                               SELECT pb_d.bill_date
                               FROM purchase_bill_items pbi_d
                               JOIN purchase_bills pb_d ON pb_d.id = pbi_d.purchase_bill_id
                               WHERE pbi_d.variant_id = v.id
                                 AND pb_d.bill_date IS NOT NULL
                               ORDER BY pb_d.bill_date DESC, pbi_d.id DESC
                               LIMIT 1
                           )
                       ) AS resolved_purchase_date,
                       COALESCE(
                           v.expiry_date,
                           (
                               SELECT pbi_e.expiry_date
                               FROM purchase_bill_items pbi_e
                               WHERE pbi_e.variant_id = v.id
                                 AND pbi_e.expiry_date IS NOT NULL
                               ORDER BY pbi_e.id DESC
                               LIMIT 1
                           )
                       ) AS resolved_expiry_date,
                       COALESCE(
                           NULLIF(v.cost_price, 0),
                           NULLIF((
                               SELECT si_c.purchase_cost
                               FROM stitching_items si_c
                               JOIN stitching_logs sl_c ON sl_c.id = si_c.stitching_id
                               WHERE sl_c.concern_id = s.concern_id
                                 AND si_c.variant_id = v.id
                                 AND si_c.purchase_cost > 0
                               ORDER BY si_c.id DESC
                               LIMIT 1
                           ), 0),
                           0
                       ) AS resolved_cost_price,
                       COALESCE(
                           NULLIF(v.price, 0),
                           NULLIF(v.label_price_snapshot, 0),
                           NULLIF((
                               SELECT si_p.discount_price
                               FROM stitching_items si_p
                               JOIN stitching_logs sl_p ON sl_p.id = si_p.stitching_id
                               WHERE sl_p.concern_id = s.concern_id
                                 AND (
                                     si_p.variant_id = v.id
                                     OR (
                                         v.catalog_id IS NOT NULL
                                         AND si_p.catalog_id = v.catalog_id
                                         AND LOWER(TRIM(COALESCE(si_p.size, ''))) = LOWER(TRIM(COALESCE(v.size, '')))
                                     )
                                 )
                                 AND si_p.discount_price > 0
                               ORDER BY CASE WHEN si_p.variant_id = v.id THEN 0 ELSE 1 END, si_p.id DESC
                               LIMIT 1
                           ), 0),
                           NULLIF((
                               SELECT pbi_p.selling_price
                               FROM purchase_bill_items pbi_p
                               WHERE (
                                   pbi_p.variant_id = v.id
                                   OR (v.catalog_id IS NOT NULL AND pbi_p.catalog_id = v.catalog_id)
                                   OR pbi_p.item_code = v.product_code
                               )
                                 AND pbi_p.selling_price > 0
                               ORDER BY CASE WHEN pbi_p.variant_id = v.id THEN 0 ELSE 1 END, pbi_p.id DESC
                               LIMIT 1
                           ), 0),
                           0
                       ) AS resolved_price,
                       COALESCE(
                           NULLIF(v.mrp, 0),
                           NULLIF((
                               SELECT si_m.base_price
                               FROM stitching_items si_m
                               JOIN stitching_logs sl_m ON sl_m.id = si_m.stitching_id
                               WHERE sl_m.concern_id = s.concern_id
                                 AND (
                                     si_m.variant_id = v.id
                                     OR (
                                         v.catalog_id IS NOT NULL
                                         AND si_m.catalog_id = v.catalog_id
                                         AND LOWER(TRIM(COALESCE(si_m.size, ''))) = LOWER(TRIM(COALESCE(v.size, '')))
                                     )
                                 )
                                 AND si_m.base_price > 0
                               ORDER BY CASE WHEN si_m.variant_id = v.id THEN 0 ELSE 1 END, si_m.id DESC
                               LIMIT 1
                           ), 0),
                           NULLIF((
                               SELECT pbi_m.mrp
                               FROM purchase_bill_items pbi_m
                               WHERE (
                                   pbi_m.variant_id = v.id
                                   OR (v.catalog_id IS NOT NULL AND pbi_m.catalog_id = v.catalog_id)
                                   OR pbi_m.item_code = v.product_code
                               )
                                 AND pbi_m.mrp > 0
                               ORDER BY CASE WHEN pbi_m.variant_id = v.id THEN 0 ELSE 1 END, pbi_m.id DESC
                               LIMIT 1
                           ), 0),
                           NULLIF(v.label_mrp_snapshot, 0),
                           0
                       ) AS resolved_mrp,
                       COALESCE(c.name, 'General') AS category_name, COALESCE(sub.name, '-') AS subcategory_name,
                       COALESCE(ssc.name, '-') AS sub_subcategory_name,
                       stock_brand.name AS brand_name,
                       con.name AS concern_name, con.code AS concern_code
                FROM stocks s
                JOIN variants v ON s.variant_id = v.id
                LEFT JOIN catalogs cat ON v.catalog_id = cat.id
                LEFT JOIN brands stock_brand ON stock_brand.id = v.brand_id
                LEFT JOIN concerns con ON s.concern_id = con.id
                LEFT JOIN categories c ON COALESCE(v.category_id, cat.category_id) = c.id
                LEFT JOIN subcategories sub ON COALESCE(v.subcategory_id, cat.subcategory_id) = sub.id
                LEFT JOIN sub_subcategories ssc ON cat.sub_sub_category_id = ssc.id";
        
        $params = [];
        $where = [
            "s.qty > 0",
            "s.location NOT LIKE '%:DAMAGED%'",
            "s.location NOT LIKE '%:QUARANTINE%'",
            "s.location NOT LIKE '%:RESERVED%'",
            "s.location NOT LIKE '%IN_TRANSIT%'"
        ];
        if ($cid) {
            $where[] = "s.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "s.updated_at >= ? AND s.updated_at <= ?";
            $params[] = $dateScope['start_date'] . ' 00:00:00';
            $params[] = $dateScope['end_date'] . ' 23:59:59';
        }
        \App\Services\ExportService::applySearchFilter($where, $params, ['v.name', 'v.product_code', 'v.size', 'v.attributes', 'c.name', 'sub.name', 'ssc.name', 's.location']);
        \App\Services\ExportService::applyExactFilter($where, $params, 'category_id', 'COALESCE(v.category_id, cat.category_id)', true);
        \App\Services\ExportService::applyExactFilter($where, $params, 'location', 's.location');

        $concernFilter = strtolower(trim((string)($_GET['concern'] ?? '')));
        if ($concernFilter !== '') {
            $where[] = "LOWER(COALESCE(con.name, '')) LIKE ?";
            $params[] = '%' . $concernFilter . '%';
        }
        $categoryNameFilter = strtolower(trim((string)($_GET['category'] ?? '')));
        if ($categoryNameFilter !== '') {
            $where[] = "LOWER(COALESCE(c.name, 'General')) LIKE ?";
            $params[] = '%' . $categoryNameFilter . '%';
        }
        $subcategoryNameFilter = strtolower(trim((string)($_GET['subcategory'] ?? '')));
        if ($subcategoryNameFilter !== '') {
            $where[] = "LOWER(COALESCE(sub.name, '')) LIKE ?";
            $params[] = '%' . $subcategoryNameFilter . '%';
        }
        $subSubcategoryNameFilter = strtolower(trim((string)($_GET['sub_subcategory'] ?? '')));
        if ($subSubcategoryNameFilter !== '') {
            $where[] = "LOWER(COALESCE(ssc.name, '')) LIKE ?";
            $params[] = '%' . $subSubcategoryNameFilter . '%';
        }
        $stockStatusFilter = strtolower(trim((string)($_GET['stock_status'] ?? '')));
        if ($stockStatusFilter !== '') {
            if (str_contains('in stock (> 0)', $stockStatusFilter)) {
                $where[] = "s.qty > 0";
            } elseif (str_contains('low stock (concern threshold)', $stockStatusFilter)) {
                $lowThresholdMap = \App\Services\StockLowStockAlertService::getThresholdsForConcerns(
                    $cid ? [$cid] : array_map(static fn($cRow) => (int)$cRow['id'], Auth::allConcerns())
                );
                $defaultLowThreshold = !empty($lowThresholdMap) ? (int)reset($lowThresholdMap) : 5;
                $where[] = "s.qty <= ?";
                $params[] = $defaultLowThreshold;
            } elseif (str_contains('complementary', $stockStatusFilter)) {
                $where[] = "COALESCE(v.is_complementary, 0) = 1";
            }
        }
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY s.qty DESC";
        $stocks = DB::fetchAll($sql, $params);
        foreach ($stocks as &$stockRow) {
            if (!empty($stockRow['hierarchy_path'])) {
                $hpParts = array_values(array_filter(array_map('trim', explode('>', (string)$stockRow['hierarchy_path']))));
                if ((empty($stockRow['category_name']) || $stockRow['category_name'] === 'General') && !empty($hpParts[0])) {
                    $stockRow['category_name'] = $hpParts[0];
                }
                if ((empty($stockRow['subcategory_name']) || $stockRow['subcategory_name'] === '-') && !empty($hpParts[1])) {
                    $stockRow['subcategory_name'] = $hpParts[1];
                }
                if (empty($stockRow['filter_subcategory_name']) && !empty($hpParts[1])) {
                    $stockRow['filter_subcategory_name'] = $hpParts[1];
                }
                if ((empty($stockRow['sub_subcategory_name']) || $stockRow['sub_subcategory_name'] === '-') && !empty($hpParts[2])) {
                    $stockRow['sub_subcategory_name'] = $hpParts[2];
                }
            }
        }
        unset($stockRow);

        $attributeFilter = strtolower(trim((string)($_GET['attribute'] ?? '')));
        if ($attributeFilter !== '') {
            $stocks = array_values(array_filter($stocks, static function (array $s) use ($attributeFilter): bool {
                $attrs = [];
                $decoded = json_decode((string)($s['variant_attributes'] ?? ''), true);
                if (is_array($decoded)) {
                    foreach ($decoded as $k => $v) {
                        if ($k === 'custom_attributes' && is_array($v)) {
                            foreach ($v as $ck => $cv) {
                                if (is_scalar($cv) && trim((string)$cv) !== '') {
                                    $attrs[] = strtolower(trim((string)$ck) . ': ' . trim((string)$cv));
                                }
                            }
                            continue;
                        }
                        if (is_scalar($v) && trim((string)$v) !== '') {
                            $attrs[] = strtolower(trim((string)$k) . ': ' . trim((string)$v));
                        }
                    }
                }
                if (trim((string)($s['size'] ?? '')) !== '') {
                    $attrs[] = 'size: ' . strtolower(trim((string)$s['size']));
                }
                if (strpos($attributeFilter, ':') !== false) {
                    [$kq, $vq] = array_map('trim', explode(':', $attributeFilter, 2));
                    foreach ($attrs as $attrStr) {
                        [$ak, $av] = array_map('trim', explode(':', $attrStr, 2));
                        if (str_starts_with($ak, $kq) && ($vq === '' || $av === $vq || str_starts_with($av, $vq))) {
                            return true;
                        }
                    }
                    return false;
                }
                foreach ($attrs as $attrStr) {
                    [, $av] = array_map('trim', explode(':', $attrStr, 2));
                    if ($av === $attributeFilter) {
                        return true;
                    }
                }
                return strlen($attributeFilter) > 1 && array_reduce($attrs, static function ($carry, $attrStr) use ($attributeFilter) {
                    [, $av] = array_map('trim', explode(':', $attrStr, 2));
                    return $carry || str_starts_with($av, $attributeFilter);
                }, false);
            }));
        }

        $modalFilterCat = trim((string)($_GET['filter_category'] ?? ''));
        $modalFilterSub = trim((string)($_GET['filter_subcategory'] ?? ''));
        $modalFilterProd = trim((string)($_GET['filter_product'] ?? ''));
        if ($modalFilterCat !== '' || $modalFilterSub !== '' || $modalFilterProd !== '') {
            $stocks = array_values(array_filter($stocks, static function (array $s) use ($modalFilterCat, $modalFilterSub, $modalFilterProd): bool {
                if ($modalFilterCat !== '' && strcasecmp(trim((string)($s['category_name'] ?? 'General')), $modalFilterCat) !== 0) {
                    return false;
                }
                if ($modalFilterSub !== '' && strcasecmp(trim((string)($s['subcategory_name'] ?? '-')), $modalFilterSub) !== 0) {
                    return false;
                }
                if ($modalFilterProd !== '' && strcasecmp(trim((string)($s['variant_name'] ?? '')), $modalFilterProd) !== 0) {
                    return false;
                }
                return true;
            }));
        }

        $attributeColumns = [];
        $attributeMaps = [];
        foreach ($stocks as $idx => $s) {
            $attrMap = self::extractVariantAttributeMap($s['size'] ?? '', $s['variant_attributes'] ?? '');
            $attributeMaps[$idx] = $attrMap;
            foreach (array_keys($attrMap) as $colLabel) {
                $attributeColumns[$colLabel] = true;
            }
        }
        $orderedAttrCols = [];
        if (isset($attributeColumns['Size'])) {
            $orderedAttrCols[] = 'Size';
            unset($attributeColumns['Size']);
        }
        if (isset($attributeColumns['Color'])) {
            $orderedAttrCols[] = 'Color';
            unset($attributeColumns['Color']);
        }
        $extraAttrCols = array_keys($attributeColumns);
        sort($extraAttrCols, SORT_NATURAL | SORT_FLAG_CASE);
        $orderedAttrCols = array_merge($orderedAttrCols, $extraAttrCols);

        $headers = array_merge(
            ['Product Code', 'Variant Name', 'Brand', 'Category', 'Subcategory'],
            $orderedAttrCols,
            ['Purchase Date', 'Expiry Date', 'Quantity', 'Cost Price (₹)', 'Selling Price (₹)', 'Selling MRP (₹)', 'Selling Valuation (₹)', 'Concern']
        );

        $rows = [];
        $totalQty = 0;
        $totalVal = 0;
        foreach ($stocks as $idx => $s) {
            $costPrice = (float)($s['resolved_cost_price'] ?? $s['cost_price'] ?? 0);
            $sellingPrice = (float)($s['resolved_price'] ?? $s['price'] ?? 0);
            $mrpPrice = (float)($s['resolved_mrp'] ?? $s['mrp'] ?? 0);
            $attrMap = $attributeMaps[$idx] ?? [];
            $purchaseRaw = trim((string)($s['resolved_purchase_date'] ?? $s['creation_date'] ?? ''));
            $purchaseFormatted = $purchaseRaw !== '' ? date('d M Y', strtotime($purchaseRaw)) : '-';
            $expiryRaw = trim((string)($s['resolved_expiry_date'] ?? $s['expiry_date'] ?? ''));
            $expiryFormatted = $expiryRaw !== '' ? date('d M Y', strtotime($expiryRaw)) : '-';
            $val = (float)$s['qty'] * $sellingPrice;
            $totalQty += (float)$s['qty'];
            $totalVal += $val;
            $row = [
                \App\Services\QrService::formatBrandVariantCode((int)($s['variant_id'] ?? 0)) ?: $s['product_code'],
                $s['variant_name'],
                trim((string)($s['brand_name'] ?? '')) ?: '-',
                $s['category_name'] ?? 'General',
                $s['subcategory_name'] ?? '-',
            ];
            foreach ($orderedAttrCols as $colLabel) {
                $row[] = $attrMap[$colLabel] ?? '-';
            }
            $row[] = $purchaseFormatted;
            $row[] = $expiryFormatted;
            $row[] = (int)round((float)$s['qty']);
            $row[] = '₹' . number_format($costPrice, 2);
            $row[] = '₹' . number_format($sellingPrice, 2);
            $row[] = '₹' . number_format($mrpPrice, 2);
            $row[] = '₹' . number_format($val, 2);
            $row[] = $s['concern_name'] ?? 'Consolidated';
            $rows[] = $row;
        }

        $totals = array_merge(
            ['Total', '', '', '', ''],
            array_fill(0, count($orderedAttrCols), ''),
            ['', '', (int)round($totalQty), '', '', '', '₹' . number_format($totalVal, 2), '']
        );
        $metadata = [
            'Report Title' => 'Current Live Stock Balances & Valuation',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Products' => count($stocks),
            'Total Units' => number_format($totalQty, 0),
            'Total Selling Valuation' => '₹' . number_format($totalVal, 2)
        ];

        $filename = 'stocks_report_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Stocks Inventory & Valuation Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Stocks Inventory & Valuation Report', $metadata, $headers, $rows, $totals);
        }
    }

    public static function extractVariantAttributeMap(?string $size, ?string $attributesJson): array {
        $map = [];
        $sizeVal = trim((string)$size);
        if ($sizeVal !== '') {
            $map['Size'] = $sizeVal;
        }
        $decoded = json_decode((string)$attributesJson, true);
        if (is_array($decoded)) {
            foreach ($decoded as $k => $v) {
                $keyLower = strtolower(trim((string)$k));
                if ($keyLower === 'custom_attributes' && is_array($v)) {
                    foreach ($v as $ck => $cv) {
                        $ckLabel = ucwords(str_replace(['_', '-'], ' ', trim((string)$ck)));
                        if ($ckLabel !== '' && is_scalar($cv) && trim((string)$cv) !== '') {
                            $map[$ckLabel] = trim((string)$cv);
                        }
                    }
                    continue;
                }
                if (in_array($keyLower, ['', 'size', 'hsn', 'hsn_code', 'weight', 'allocated_qty'], true)) {
                    continue;
                }
                if (is_scalar($v) && trim((string)$v) !== '') {
                    $label = ucwords(str_replace(['_', '-'], ' ', $keyLower));
                    $map[$label] = trim((string)$v);
                }
            }
        }
        return $map;
    }

    public static function formatVariantAttributesForExport(?string $size, ?string $attributesJson): string {
        $map = self::extractVariantAttributeMap($size, $attributesJson);
        if (empty($map)) {
            return '-';
        }
        $parts = [];
        foreach ($map as $label => $val) {
            $parts[] = $label . ': ' . $val;
        }
        return implode(', ', $parts);
    }

    public function exportLedger(): void {
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT sl.id, sl.concern_id, sl.variant_id, sl.ref_module, sl.ref_id, sl.qty_in, sl.qty_out, sl.note, sl.created_at,
                       v.name AS variant_name, v.product_code, v.weight_unit, u.name AS user_name,
                       con.name AS concern_name, con.code AS concern_code,
                       cat.name AS catalog_name,
                       ssc.name AS sub_subcategory_name,
                       sub.name AS subcategory_name,
                       (SELECT si_lbl.catalog_label_name FROM stitching_items si_lbl WHERE si_lbl.variant_id = v.id AND si_lbl.catalog_label_name IS NOT NULL AND TRIM(si_lbl.catalog_label_name) != '' ORDER BY si_lbl.id DESC LIMIT 1) AS stitching_label_name,
                       EXISTS(SELECT 1 FROM stock_ledger sl_own WHERE sl_own.concern_id = sl.concern_id AND sl_own.variant_id = sl.variant_id AND sl_own.ref_module IN ('Production QC', 'Production QC Rework', 'Production Inward', 'Production Stock Adjustment', 'Production Inward Damage')) AS is_own_production,
                       COALESCE(stk.current_stock, 0) AS current_stock
                FROM stock_ledger sl
                JOIN variants v ON sl.variant_id = v.id
                LEFT JOIN catalogs cat ON cat.id = COALESCE(
                    NULLIF(v.catalog_id, 0),
                    (SELECT NULLIF(si_cat.catalog_id, 0) FROM stitching_items si_cat WHERE si_cat.variant_id = v.id AND si_cat.catalog_id IS NOT NULL AND si_cat.catalog_id > 0 ORDER BY si_cat.id DESC LIMIT 1),
                    (SELECT NULLIF(pr_cat.catalog_id, 0) FROM stitching_items si_pr JOIN cutting_items ci_pr ON ci_pr.id = si_pr.cutting_item_id JOIN program_rolls pr_cat ON pr_cat.id = ci_pr.program_roll_id WHERE si_pr.variant_id = v.id AND pr_cat.catalog_id IS NOT NULL AND pr_cat.catalog_id > 0 ORDER BY si_pr.id DESC LIMIT 1),
                    (SELECT NULLIF(pp_cat.catalog_id, 0) FROM stitching_items si_pp JOIN stitching_logs sl_pp ON sl_pp.id = si_pp.stitching_id JOIN production_programs pp_cat ON pp_cat.id = sl_pp.program_id WHERE si_pp.variant_id = v.id AND pp_cat.catalog_id IS NOT NULL AND pp_cat.catalog_id > 0 ORDER BY si_pp.id DESC LIMIT 1),
                    (SELECT NULLIF(b_cat.catalog_id, 0) FROM batches b_src JOIN qc_inspections qi_src ON qi_src.id = b_src.qc_batch_id JOIN stitching_logs sl_b ON sl_b.id = qi_src.stitching_batch_id JOIN production_programs b_cat ON b_cat.id = sl_b.program_id WHERE b_src.variant_id = v.id AND b_cat.catalog_id IS NOT NULL AND b_cat.catalog_id > 0 ORDER BY b_src.id DESC LIMIT 1)
                )
                LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(
                    NULLIF(v.sub_sub_category_id, 0),
                    NULLIF(cat.sub_sub_category_id, 0),
                    (SELECT NULLIF(pr_ssc.sub_sub_category_id, 0) FROM stitching_items si_ssc JOIN cutting_items ci_ssc ON ci_ssc.id = si_ssc.cutting_item_id JOIN program_rolls pr_ssc ON pr_ssc.id = ci_ssc.program_roll_id WHERE si_ssc.variant_id = v.id AND pr_ssc.sub_sub_category_id IS NOT NULL AND pr_ssc.sub_sub_category_id > 0 ORDER BY si_ssc.id DESC LIMIT 1)
                )
                LEFT JOIN subcategories sub ON sub.id = COALESCE(
                    NULLIF(v.subcategory_id, 0),
                    NULLIF(cat.subcategory_id, 0),
                    NULLIF(ssc.subcategory_id, 0)
                )
                LEFT JOIN concerns con ON sl.concern_id = con.id
                LEFT JOIN users u ON sl.created_by = u.id
                LEFT JOIN (
                    SELECT concern_id, variant_id, COALESCE(SUM(CASE WHEN qty > 0 THEN qty ELSE 0 END), 0) AS current_stock
                    FROM stocks
                    WHERE location NOT LIKE '%:DAMAGED%'
                      AND location NOT LIKE '%:QUARANTINE%'
                      AND location NOT LIKE '%:RESERVED%'
                      AND location NOT LIKE '%IN_TRANSIT%'
                    GROUP BY concern_id, variant_id
                ) stk ON stk.concern_id = sl.concern_id AND stk.variant_id = sl.variant_id";

        $params = [];
        $where = [
            "sl.location NOT LIKE '%:DAMAGED%'",
            "sl.location NOT LIKE '%:QUARANTINE%'",
            "sl.location NOT LIKE '%:RESERVED%'",
            "sl.location NOT LIKE '%IN_TRANSIT%'"
        ];
        if ($cid) {
            $where[] = "sl.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "sl.created_at >= ? AND sl.created_at <= ?";
            $params[] = $dateScope['start_date'] . ' 00:00:00';
            $params[] = $dateScope['end_date'] . ' 23:59:59';
        }
        \App\Services\ExportService::applySearchFilter($where, $params, ['v.name', 'v.product_code', 'sl.ref_module', 'sl.notes', 'sl.location']);
        \App\Services\ExportService::applyExactFilter($where, $params, 'location', 'sl.location');
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY sl.id DESC";
        $ledger = DB::fetchAll($sql, $params);
        $unifiedCodes = [];
        $runningBalanceByKey = [];

        $rows = [];
        $totIn = 0;
        $totOut = 0;
        foreach ($ledger as $l) {
            $variantId = (int)$l['variant_id'];
            if (!array_key_exists($variantId, $unifiedCodes)) {
                $unifiedCodes[$variantId] = \App\Services\QrService::formatBrandVariantCode($variantId) ?: ($l['product_code'] ?? '');
            }
            $in = (float)($l['qty_in'] ?? 0);
            $out = (float)($l['qty_out'] ?? 0);
            $totIn += $in;
            $totOut += $out;

            $balKey = (int)($l['concern_id'] ?? 0) . ':' . $variantId;
            if (!array_key_exists($balKey, $runningBalanceByKey)) {
                $runningBalanceByKey[$balKey] = (float)($l['current_stock'] ?? 0);
            }
            $stockBal = round($runningBalanceByKey[$balKey], 4);
            $runningBalanceByKey[$balKey] -= $in;
            $runningBalanceByKey[$balKey] += $out;

            $dispIn = ($in == (int)$in) ? (int)$in : round($in, 2);
            $dispOut = ($out == (int)$out) ? (int)$out : round($out, 2);
            $dispBal = ($stockBal == (int)$stockBal) ? (int)$stockBal : round($stockBal, 2);

            $rows[] = [
                '#' . $l['id'],
                date('d M Y, h:i A', strtotime($l['created_at'])),
                $unifiedCodes[$variantId],
                self::resolveLedgerItemName($l),
                $l['ref_module'] ?: 'Movement',
                $dispIn,
                $dispOut,
                $dispBal,
                $l['ref_id'] ? '#' . $l['ref_id'] : '-',
                $l['note'] ?: '-',
                $l['user_name'] ?? 'System',
                $l['concern_name'] ?? 'Consolidated'
            ];
        }

        $headers = [
            'ID', 'Date & Time', 'Product Code', 'Variant Name', 'Module',
            'Qty In (+)', 'Qty Out (-)', 'Stock Balance', 'Ref ID', 'Notes', 'User', 'Concern'
        ];

        $dispTotIn = ($totIn == (int)$totIn) ? (int)$totIn : round($totIn, 2);
        $dispTotOut = ($totOut == (int)$totOut) ? (int)$totOut : round($totOut, 2);
        $totals = ['Total: ' . count($ledger) . ' Records', '', '', '', '', $dispTotIn, $dispTotOut, '', '', '', '', ''];
        $metadata = [
            'Report Title' => 'Stock Movement Ledger (Audit Trail)',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Transactions' => count($ledger)
        ];

        $filename = 'stock_ledger_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Stock Movement Ledger Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Stock Movement Ledger Report', $metadata, $headers, $rows, $totals);
        }
    }
}
