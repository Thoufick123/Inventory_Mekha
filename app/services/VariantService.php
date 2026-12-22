<?php
// app/services/VariantService.php

namespace App\Services;

use App\Core\DB;

class VariantService
{
    private static bool $schemaEnsured = false;
    private static ?array $batchCache = null;

    public static function beginBatchCache(): void
    {
        self::ensureSchema();
        self::$batchCache = [
            'brands_loaded' => false,
            'brands_by_id' => [],
            'brands_by_name' => [],
            'used_ids' => null,
            'next_id_cursor' => 1,
            'candidates' => [],
        ];
    }

    public static function endBatchCache(): void
    {
        self::$batchCache = null;
    }

    public static function ensureSchema(): void
    {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('variant_service')) {
            self::$schemaEnsured = true;
            return;
        }
        try {
            $columnRows = DB::fetchAll("SHOW COLUMNS FROM variants");
            $cols = array_column($columnRows, 'Field');
            foreach ($columnRows as $colRow) {
                if ($colRow['Field'] === 'creation_date' && ($colRow['Null'] ?? '') !== 'YES') {
                    DB::query("ALTER TABLE variants MODIFY creation_date DATE NULL DEFAULT NULL");
                }
            }
            if (!in_array('creation_month', $cols, true)) {
                DB::query("ALTER TABLE variants ADD COLUMN creation_month TINYINT UNSIGNED NULL AFTER creation_date");
            }
            if (!in_array('creation_year', $cols, true)) {
                DB::query("ALTER TABLE variants ADD COLUMN creation_year SMALLINT UNSIGNED NULL AFTER creation_month");
            }
            if (!in_array('expiry_date', $cols, true)) {
                DB::query("ALTER TABLE variants ADD COLUMN expiry_date DATE NULL DEFAULT NULL AFTER creation_date");
            }
            self::$schemaEnsured = true;
            \App\Core\SchemaGuard::markReady('variant_service');
        } catch (\Throwable $e) {
            // Silently handled
        }
    }

    public static function normalizeOptionalDate(?string $raw): ?string
    {
        $val = trim((string)$raw);
        if ($val === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $val, $m)) {
            if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
            }
        }
        $ts = strtotime($val);
        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    /**
     * Find an existing active variant in the same concern whose details match identically,
     * or create a new variant with product_code equal to its variant ID.
     *
     * Matching identity: category hierarchy (category, subcategory, sub-subcategory),
     * size, color, custom attributes, and selling price.
     * Name, HSN, and weight are descriptive/accounting details and do not split Variant IDs.
     */
    public static function findOrCreate(int $concernId, array $data): array
    {
        self::ensureSchema();
        $name = trim((string)($data['name'] ?? 'Product'));
        $catalogId = !empty($data['catalog_id']) ? (int)$data['catalog_id'] : null;
        $categoryId = (int)($data['category_id'] ?? 0);
        $subcategoryId = !empty($data['subcategory_id']) ? (int)$data['subcategory_id'] : null;
        $subSubcategoryId = !empty($data['sub_sub_category_id']) ? (int)$data['sub_sub_category_id'] : null;
        $brandId = !empty($data['brand_id']) ? (int)$data['brand_id'] : null;
        $brandName = trim((string)($data['brand_name'] ?? ''));
        if (self::$batchCache !== null) {
            if (!self::$batchCache['brands_loaded']) {
                $brandRows = DB::fetchAll("SELECT id, name, status FROM brands ORDER BY id ASC");
                foreach ($brandRows as $br) {
                    $bid = (int)$br['id'];
                    $bname = trim((string)($br['name'] ?? ''));
                    self::$batchCache['brands_by_id'][$bid] = $bname;
                    if (($br['status'] ?? '') === 'active' && $bname !== '') {
                        $bkey = mb_strtolower($bname, 'UTF-8');
                        if (!isset(self::$batchCache['brands_by_name'][$bkey])) {
                            self::$batchCache['brands_by_name'][$bkey] = $bid;
                        }
                    }
                }
                self::$batchCache['brands_loaded'] = true;
            }
            if ($brandId && $brandName === '') {
                $brandName = self::$batchCache['brands_by_id'][$brandId] ?? '';
            }
            if (!$brandId && $brandName !== '') {
                $bkey = mb_strtolower($brandName, 'UTF-8');
                if (isset(self::$batchCache['brands_by_name'][$bkey])) {
                    $brandId = self::$batchCache['brands_by_name'][$bkey];
                } else {
                    DB::query("INSERT INTO brands (concern_id, name, status) VALUES (?, ?, 'active')", [$concernId, $brandName]);
                    $brandId = (int)DB::lastInsertId();
                    self::$batchCache['brands_by_id'][$brandId] = $brandName;
                    self::$batchCache['brands_by_name'][$bkey] = $brandId;
                }
            }
        } else {
            if ($brandId && $brandName === '') {
                $brandName = trim((string)(DB::fetchValue("SELECT name FROM brands WHERE id = ?", [$brandId]) ?? ''));
            }
            if (!$brandId && $brandName !== '') {
                $existingBrandId = DB::fetchValue(
                    "SELECT id FROM brands WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) AND status = 'active' ORDER BY id ASC LIMIT 1",
                    [$brandName]
                );
                if ($existingBrandId) {
                    $brandId = (int)$existingBrandId;
                } else {
                    DB::query("INSERT INTO brands (concern_id, name, status) VALUES (?, ?, 'active')", [$concernId, $brandName]);
                    $brandId = (int)DB::lastInsertId();
                }
            }
        }
        $size = trim((string)($data['size'] ?? '')) ?: 'Free Size';
        $color = trim((string)($data['color'] ?? '')) ?: 'Standard';
        $hsnCode = strtoupper(trim((string)($data['hsn_code'] ?? '')));
        $weight = round((float)($data['weight'] ?? 0), 3);
        $weightUnit = trim((string)($data['weight_unit'] ?? 'kg')) ?: 'kg';
        $costPrice = round(max(0.0, (float)($data['cost_price'] ?? 0)), 2);
        $price = round((float)($data['price'] ?? 0), 2);
        $mrp = round(max(0.0, (float)($data['mrp'] ?? 0)), 2);

        $allowEmptyCreationDate = !empty($data['allow_empty_creation_date']);
        $rawCreationDate = trim((string)($data['creation_date'] ?? ''));
        $normalizedCreationDate = self::normalizeOptionalDate($rawCreationDate);
        $expiryDate = self::normalizeOptionalDate(isset($data['expiry_date']) ? (string)$data['expiry_date'] : null);

        if ($allowEmptyCreationDate && $normalizedCreationDate === null && empty($data['creation_month']) && empty($data['creation_year'])) {
            $creationDate = null;
            $creationMonth = null;
            $creationYear = null;
        } else {
            $ts = $normalizedCreationDate !== null
                ? strtotime($normalizedCreationDate)
                : ($rawCreationDate !== '' ? strtotime($rawCreationDate) : false);
            $baseDate = $ts !== false ? $ts : time();
            $creationMonth = !empty($data['creation_month'])
                ? max(1, min(12, (int)$data['creation_month']))
                : (int)date('n', $baseDate);
            $creationYear = !empty($data['creation_year'])
                ? max(2000, (int)$data['creation_year'])
                : (int)date('Y', $baseDate);
            $creationDate = $normalizedCreationDate ?? sprintf('%04d-%02d-01', $creationYear, $creationMonth);
        }

        $customAttrs = self::normalizeCustomAttributes($data['custom_attributes'] ?? []);

        // Search active variants globally across all concerns so identical items share the same Variant ID.
        // Brand name and purchase/creation date do not create a new Variant ID.
        $identityKey = null;
        if (self::$batchCache !== null) {
            $identityKey = implode('|', [
                $concernId,
                $categoryId,
                $subcategoryId ?? 0,
                $subSubcategoryId ?? 0,
                strtolower(trim($size)),
                number_format($weight, 3, '.', ''),
                number_format($price, 2, '.', ''),
                number_format($mrp, 2, '.', ''),
                $expiryDate ?? '',
            ]);
            if (isset(self::$batchCache['candidates'][$identityKey])) {
                $candidates = self::$batchCache['candidates'][$identityKey];
            } else {
                $sql = "SELECT v.*
                     FROM variants v
                     LEFT JOIN catalogs c ON c.id = v.catalog_id
                     WHERE v.status = 'active'
                       AND v.category_id = ?
                       AND COALESCE(v.subcategory_id, 0) = ?
                       AND COALESCE(v.sub_sub_category_id, c.sub_sub_category_id, 0) = ?
                       AND LOWER(TRIM(COALESCE(v.size, ''))) = LOWER(TRIM(?))
                       AND ROUND(COALESCE(v.weight, 0), 3) = ROUND(?, 3)
                       AND ROUND(v.price, 2) = ?
                       AND ROUND(COALESCE(v.mrp, 0), 2) = ?";
                $params = [
                    $categoryId,
                    $subcategoryId ?? 0,
                    $subSubcategoryId ?? 0,
                    $size,
                    $weight,
                    $price,
                    $mrp,
                ];
                if ($expiryDate !== null) {
                    $sql .= " AND DATE(v.expiry_date) = ?";
                    $params[] = $expiryDate;
                } else {
                    $sql .= " AND v.expiry_date IS NULL";
                }
                $sql .= " ORDER BY (v.concern_id = ?) DESC, v.id ASC";
                $params[] = $concernId;
                $candidates = DB::fetchAll($sql, $params);
                self::$batchCache['candidates'][$identityKey] = $candidates;
            }
        } else {
            $sql = "SELECT v.*
                 FROM variants v
                 LEFT JOIN catalogs c ON c.id = v.catalog_id
                 WHERE v.status = 'active'
                   AND v.category_id = ?
                   AND COALESCE(v.subcategory_id, 0) = ?
                   AND COALESCE(v.sub_sub_category_id, c.sub_sub_category_id, 0) = ?
                   AND LOWER(TRIM(COALESCE(v.size, ''))) = LOWER(TRIM(?))
                   AND ROUND(COALESCE(v.weight, 0), 3) = ROUND(?, 3)
                   AND ROUND(v.price, 2) = ?
                   AND ROUND(COALESCE(v.mrp, 0), 2) = ?";
            $params = [
                $categoryId,
                $subcategoryId ?? 0,
                $subSubcategoryId ?? 0,
                $size,
                $weight,
                $price,
                $mrp,
            ];
            if ($expiryDate !== null) {
                $sql .= " AND DATE(v.expiry_date) = ?";
                $params[] = $expiryDate;
            } else {
                $sql .= " AND v.expiry_date IS NULL";
            }
            $sql .= " ORDER BY (v.concern_id = ?) DESC, v.id ASC";
            $params[] = $concernId;
            $candidates = DB::fetchAll($sql, $params);
        }

        foreach ($candidates as $cand) {
            $candAttrs = json_decode((string)($cand['attributes'] ?? ''), true);
            $candAttrs = is_array($candAttrs) ? $candAttrs : [];

            $candColor = trim((string)($candAttrs['color'] ?? 'Standard'));
            $candCustom = self::extractCustomAttributes($candAttrs);

            if (
                strcasecmp($candColor, $color) === 0
                && $candCustom === $customAttrs
            ) {
                $existingId = (int)$cand['id'];
                if ((string)($cand['product_code'] ?? '') !== (string)$existingId) {
                    DB::query("UPDATE variants SET product_code = ? WHERE id = ?", [(string)$existingId, $existingId]);
                }
                if ($creationMonth !== null && $creationYear !== null && (empty($cand['creation_month']) || empty($cand['creation_year']))) {
                    DB::query(
                        "UPDATE variants
                         SET creation_date = COALESCE(creation_date, ?),
                             creation_month = COALESCE(creation_month, ?),
                             creation_year = COALESCE(creation_year, ?)
                         WHERE id = ?",
                        [$creationDate, $creationMonth, $creationYear, $existingId]
                    );
                }
                return [
                    'variant_id' => $existingId,
                    'catalog_id' => !empty($cand['catalog_id']) ? (int)$cand['catalog_id'] : $catalogId,
                    'product_code' => (string)$existingId,
                    'creation_date' => $cand['creation_date'] ?? $creationDate,
                    'creation_month' => !empty($cand['creation_month']) ? (int)$cand['creation_month'] : $creationMonth,
                    'creation_year' => !empty($cand['creation_year']) ? (int)$cand['creation_year'] : $creationYear,
                    'expiry_date' => $cand['expiry_date'] ?? $expiryDate,
                    'reused' => true,
                ];
            }
        }

        // No identical variant found -> create a new variant and set product_code = variant_id
        $variantAttributes = array_merge(
            [
                'size' => $size,
                'color' => $color,
                'hsn' => $hsnCode,
                'weight' => $weight,
                'custom_attributes' => $customAttrs,
            ],
            $customAttrs
        );

        $variantId = 0;
        $productCode = '';
        $maxAttempts = 3;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $candidateId = self::findLowestAvailableVariantId();
            $productCode = (string)$candidateId;
            try {
                DB::query(
                    "INSERT INTO variants (
                        id, concern_id, catalog_id, product_code, name, category_id, subcategory_id, sub_sub_category_id, brand_id, size,
                        weight, weight_unit, attributes, cost_price, price, mrp, is_complementary,
                        creation_date, expiry_date, creation_month, creation_year, status, created_at
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 'active', NOW())",
                    [
                        $candidateId,
                        $concernId,
                        $catalogId,
                        $productCode,
                        $name,
                        $categoryId,
                        $subcategoryId,
                        $subSubcategoryId,
                        $brandId,
                        $size,
                        $weight,
                        $weightUnit,
                        json_encode($variantAttributes),
                        $costPrice,
                        $price,
                        $mrp,
                        $creationDate,
                        $expiryDate,
                        $creationMonth,
                        $creationYear,
                    ]
                );
                $variantId = $candidateId;
                if (self::$batchCache !== null) {
                    self::$batchCache['used_ids'][$candidateId] = true;
                    if ($identityKey !== null) {
                        self::$batchCache['candidates'][$identityKey][] = [
                            'id' => $variantId,
                            'concern_id' => $concernId,
                            'catalog_id' => $catalogId,
                            'product_code' => $productCode,
                            'attributes' => json_encode($variantAttributes),
                            'creation_date' => $creationDate,
                            'creation_month' => $creationMonth,
                            'creation_year' => $creationYear,
                            'expiry_date' => $expiryDate,
                        ];
                    }
                }
                break;
            } catch (\PDOException $e) {
                $isDuplicate = (string)$e->getCode() === '23000' || str_contains($e->getMessage(), '1062');
                if ($isDuplicate && self::$batchCache !== null) {
                    self::$batchCache['used_ids'][$candidateId] = true;
                }
                if (!$isDuplicate || $attempt === $maxAttempts) {
                    throw $e;
                }
            }
        }
        VariantAttributeService::syncFromAttributes($variantId, $variantAttributes, true);

        return [
            'variant_id' => $variantId,
            'catalog_id' => $catalogId,
            'product_code' => $productCode,
            'creation_date' => $creationDate,
            'creation_month' => $creationMonth,
            'creation_year' => $creationYear,
            'expiry_date' => $expiryDate,
            'reused' => false,
        ];
    }

    /**
     * Find the lowest missing positive integer ID in `variants` (e.g. 6 if 1..5, 7..10 exist),
     * or MAX(id) + 1 when there are no gaps.
     */
    private static function findLowestAvailableVariantId(): int
    {
        if (self::$batchCache !== null) {
            if (self::$batchCache['used_ids'] === null) {
                $rows = DB::fetchAll("SELECT id FROM variants ORDER BY id ASC");
                $used = [];
                foreach ($rows as $row) {
                    $id = (int)$row['id'];
                    if ($id > 0) {
                        $used[$id] = true;
                    }
                }
                self::$batchCache['used_ids'] = $used;
                self::$batchCache['next_id_cursor'] = 1;
            }
            $cursor = self::$batchCache['next_id_cursor'];
            while (isset(self::$batchCache['used_ids'][$cursor])) {
                $cursor++;
            }
            self::$batchCache['next_id_cursor'] = $cursor + 1;
            return $cursor;
        }

        $rows = DB::fetchAll("SELECT id FROM variants ORDER BY id ASC");
        $expected = 1;
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if ($id <= 0) {
                continue;
            }
            if ($id > $expected) {
                return $expected;
            }
            $expected = $id + 1;
        }
        return $expected;
    }

    private static function normalizeCustomAttributes(array $attrs): array
    {
        $normalized = [];
        foreach ($attrs as $k => $v) {
            $key = strtolower(trim((string)$k));
            $val = is_scalar($v) ? trim((string)$v) : '';
            if ($key === '' || $val === '' || in_array($key, ['size', 'color', 'hsn', 'weight', 'custom_attributes'], true)) {
                continue;
            }
            $normalized[$key] = strtolower($val);
        }
        ksort($normalized);
        return $normalized;
    }

    private static function extractCustomAttributes(array $decodedAttrs): array
    {
        $raw = [];
        if (!empty($decodedAttrs['custom_attributes']) && is_array($decodedAttrs['custom_attributes'])) {
            $raw = $decodedAttrs['custom_attributes'];
        }
        foreach ($decodedAttrs as $k => $v) {
            if (!in_array((string)$k, ['size', 'color', 'hsn', 'weight', 'custom_attributes'], true) && is_scalar($v)) {
                $raw[(string)$k] = $v;
            }
        }
        return self::normalizeCustomAttributes($raw);
    }

    /**
     * Fetch full Variant ID details with 3-tier hierarchy, attributes, pricing, created date, and live stock.
     */
    public static function getVariantDetailsList(?int $cid): array
    {
        self::ensureSchema();
        $sql = "SELECT v.id AS variant_id, v.concern_id, v.brand_id, v.product_code, v.name, v.size,
                       v.weight, v.weight_unit, v.attributes, v.cost_price, v.price, v.mrp,
                       v.creation_date, v.expiry_date, v.creation_month, v.creation_year, v.status, v.created_at,
                       cat.name AS category_name, sub.name AS subcategory_name, ssc.name AS sub_subcategory_name,
                       cat.code AS main_category_code, sub.code AS sub_category_code, ssc.code AS sub_sub_category_code,
                       c.style_code, c.hsn_code AS catalog_hsn, c.gst_rate AS catalog_gst_rate, c.hierarchy_path,
                       br.name AS brand_name,
                       con.name AS concern_name,
                       COALESCE(stk.total_qty, 0) AS stock_qty
                FROM variants v
                LEFT JOIN categories cat ON cat.id = v.category_id
                LEFT JOIN subcategories sub ON sub.id = v.subcategory_id
                LEFT JOIN catalogs c ON c.id = v.catalog_id
                LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(v.sub_sub_category_id, c.sub_sub_category_id)
                LEFT JOIN brands br ON br.id = v.brand_id
                LEFT JOIN concerns con ON con.id = v.concern_id
                LEFT JOIN (
                    SELECT variant_id, SUM(qty) AS total_qty
                    FROM stocks
                    GROUP BY variant_id
                ) stk ON stk.variant_id = v.id
                WHERE 1=1";
        $params = [];
        if ($cid) {
            $sql .= " AND v.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY v.id DESC";

        $rows = DB::fetchAll($sql, $params);
        foreach ($rows as &$r) {
            $attrs = json_decode((string)($r['attributes'] ?? ''), true);
            $attrs = is_array($attrs) ? $attrs : [];
            $r['color'] = trim((string)($attrs['color'] ?? ''));
            $r['hsn_code'] = trim((string)($r['catalog_hsn'] ?? '')) ?: trim((string)($attrs['hsn'] ?? ''));
            if (empty($r['hierarchy_path'])) {
                $r['hierarchy_path'] = implode(' › ', array_filter([
                    $r['category_name'] ?? '',
                    $r['subcategory_name'] ?? '',
                    $r['sub_subcategory_name'] ?? '',
                ]));
            } else {
                $r['hierarchy_path'] = str_replace(' > ', ' › ', (string)$r['hierarchy_path']);
            }
            $custom = $attrs['custom_attributes'] ?? [];
            if (!is_array($custom)) {
                $custom = [];
            }
            foreach ($attrs as $k => $v) {
                if (!in_array((string)$k, ['size', 'color', 'hsn', 'weight', 'custom_attributes'], true) && is_scalar($v) && trim((string)$v) !== '') {
                    $custom[(string)$k] = trim((string)$v);
                }
            }
            $r['custom_attributes'] = $custom;
            $r['qr_code'] = QrService::formatBrandVariantCode((int)$r['variant_id']);
        }
        unset($r);
        return $rows;
    }

    /**
     * Auto-delete a Variant ID from the catalog (`variants`) if it has no live stock
     * and no remaining references in bills, sales, production, or stock requests.
     */
    public static function deleteIfUnused(int $variantId): array
    {
        if ($variantId <= 0) {
            return ['deleted' => false, 'id' => $variantId, 'code' => '', 'reason' => 'Invalid Variant ID'];
        }

        $variant = DB::fetch('SELECT id, product_code FROM variants WHERE id = ?', [$variantId]);
        if (!$variant) {
            return ['deleted' => false, 'id' => $variantId, 'code' => '', 'reason' => 'Variant ID not found'];
        }

        $code = trim((string) ($variant['product_code'] ?? ''));

        $stockQty = (float) DB::fetchValue('SELECT COALESCE(SUM(qty), 0) FROM stocks WHERE variant_id = ?', [$variantId]);
        if ($stockQty > 0) {
            return [
                'deleted' => false,
                'id' => $variantId,
                'code' => $code,
                'reason' => 'has live stock (' . number_format($stockQty, 0) . ' pcs)',
            ];
        }

        $refChecks = [
            'purchase bills' => ['SELECT COUNT(*) FROM purchase_bill_items WHERE variant_id = ?', [$variantId]],
            'sales invoices' => ['SELECT COUNT(*) FROM sales_invoice_items WHERE variant_id = ?', [$variantId]],
            'production batches' => ['SELECT COUNT(*) FROM batches WHERE variant_id = ?', [$variantId]],
            'batch items' => ['SELECT COUNT(*) FROM batch_items WHERE variant_id = ?', [$variantId]],
            'inward records' => ['SELECT COUNT(*) FROM inward_items WHERE variant_id = ?', [$variantId]],
            'outward records' => ['SELECT COUNT(*) FROM outward_items WHERE variant_id = ?', [$variantId]],
            'damages' => ['SELECT COUNT(*) FROM damages WHERE variant_id = ? OR replacement_variant_id = ?', [$variantId, $variantId]],
            'purchase damages' => ['SELECT COUNT(*) FROM purchase_damages WHERE variant_id = ?', [$variantId]],
            'QC inspections' => ['SELECT COUNT(*) FROM qc_inspections WHERE variant_id = ?', [$variantId]],
            'returns & exchanges' => ['SELECT COUNT(*) FROM returns_exchanges WHERE returned_variant_id = ? OR exchange_variant_id = ?', [$variantId, $variantId]],
            'production returns' => ['SELECT COUNT(*) FROM production_return_items WHERE variant_id = ?', [$variantId]],
            'production return exchanges' => ['SELECT COUNT(*) FROM production_return_exchange_items WHERE variant_id = ?', [$variantId]],
            'stock requests' => ['SELECT COUNT(*) FROM production_stock_request_items WHERE variant_id = ?', [$variantId]],
            'customer requests' => ['SELECT COUNT(*) FROM customer_requests WHERE variant_id = ?', [$variantId]],
        ];

        $usedIn = [];
        foreach ($refChecks as $refLabel => [$sql, $params]) {
            if ((int) DB::fetchValue($sql, $params) > 0) {
                $usedIn[] = $refLabel;
            }
        }

        if (!empty($usedIn)) {
            return [
                'deleted' => false,
                'id' => $variantId,
                'code' => $code,
                'reason' => 'referenced in ' . implode(', ', $usedIn),
            ];
        }

        try {
            DB::query('DELETE FROM variant_attribute_values WHERE variant_id = ?', [$variantId]);
        } catch (\Throwable $e) {
            // Table may not exist yet in older schemas
        }
        DB::query('DELETE FROM variants WHERE id = ?', [$variantId]);

        return ['deleted' => true, 'id' => $variantId, 'code' => $code, 'reason' => ''];
    }

    /**
     * Collect active variant attribute types and values grouped by hierarchy
     * (sub_sub_category_id and category_id) for Product Adding filtering.
     */
    public static function getVariantAttributesByHierarchy(): array
    {
        $rows = DB::fetchAll(
            "SELECT v.category_id, v.subcategory_id, COALESCE(v.sub_sub_category_id, c.sub_sub_category_id) AS sub_sub_category_id,
                    v.size, v.attributes
             FROM variants v
             LEFT JOIN catalogs c ON c.id = v.catalog_id
             WHERE v.status = 'active'
               AND (v.category_id IS NOT NULL OR v.sub_sub_category_id IS NOT NULL OR c.sub_sub_category_id IS NOT NULL)"
        );

        $bySubSub = [];
        $byCategory = [];
        $addVal = static function (array &$bucket, int $keyId, string $type, string $val): void {
            if ($keyId <= 0 || $type === '' || $val === '') {
                return;
            }
            if (!isset($bucket[$keyId][$type])) {
                $bucket[$keyId][$type] = [];
            }
            foreach ($bucket[$keyId][$type] as $existing) {
                if (strcasecmp($existing, $val) === 0) {
                    return;
                }
            }
            $bucket[$keyId][$type][] = $val;
        };

        foreach ($rows as $row) {
            $catId = (int) ($row['category_id'] ?? 0);
            $subSubId = (int) ($row['sub_sub_category_id'] ?? 0);
            $sizeVal = trim((string) ($row['size'] ?? ''));
            if ($sizeVal !== '') {
                $addVal($bySubSub, $subSubId, 'size', $sizeVal);
                $addVal($byCategory, $catId, 'size', $sizeVal);
            }
            $attrs = json_decode((string) ($row['attributes'] ?? ''), true);
            if (!is_array($attrs)) {
                continue;
            }
            $colorVal = trim((string) ($attrs['color'] ?? ''));
            if ($colorVal !== '') {
                $addVal($bySubSub, $subSubId, 'color', $colorVal);
                $addVal($byCategory, $catId, 'color', $colorVal);
            }
            $custom = $attrs['custom_attributes'] ?? [];
            if (is_array($custom)) {
                foreach ($custom as $k => $v) {
                    $kNorm = strtolower(trim((string) $k));
                    $vStr = is_scalar($v) ? trim((string) $v) : '';
                    if ($kNorm !== '' && $vStr !== '' && !in_array($kNorm, ['hsn', 'weight', 'custom_attributes'], true)) {
                        $addVal($bySubSub, $subSubId, $kNorm, $vStr);
                        $addVal($byCategory, $catId, $kNorm, $vStr);
                    }
                }
            }
            foreach ($attrs as $k => $v) {
                $kNorm = strtolower(trim((string) $k));
                if ($kNorm !== '' && !in_array($kNorm, ['size', 'color', 'hsn', 'weight', 'custom_attributes'], true) && is_scalar($v)) {
                    $vStr = trim((string) $v);
                    if ($vStr !== '') {
                        $addVal($bySubSub, $subSubId, $kNorm, $vStr);
                        $addVal($byCategory, $catId, $kNorm, $vStr);
                    }
                }
            }
        }

        return [
            'bySubSubcategory' => $bySubSub,
            'byCategory' => $byCategory,
        ];
    }
}
