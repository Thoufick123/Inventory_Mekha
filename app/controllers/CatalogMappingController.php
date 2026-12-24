<?php
// app/controllers/CatalogMappingController.php - Catalog Mapping Module for Finished Goods, 3-Tier Categories & Attributes

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Services\AuditLog;
use Exception;

class CatalogMappingController extends Controller
{
    private static bool $schemaEnsured = false;

    /**
     * Self-healing schema guard for catalog mapping tables and catalog columns
     */
    protected function ensureSchema(): void
    {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('catalog_mapping_schema')) {
            self::$schemaEnsured = true;
            return;
        }

        try {
            // 1. Ensure catalog_id on purchase_bill_items
            $pbiCols = array_column(DB::fetchAll('DESCRIBE `purchase_bill_items`'), 'Field');
            if (!in_array('catalog_id', $pbiCols)) {
                DB::query('ALTER TABLE `purchase_bill_items` ADD COLUMN `catalog_id` INT NULL AFTER `variant_id`');
            }

            // 2. Ensure the third-level category table used by catalog mapping queries
            DB::query("CREATE TABLE IF NOT EXISTS `sub_subcategories` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `concern_id` INT NOT NULL,
                `subcategory_id` INT NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `code` VARCHAR(20) NULL,
                `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_subsubcat_concern` (`concern_id`),
                INDEX `idx_subsubcat_subcat` (`subcategory_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // 3. Ensure the catalog fields used by mapping views and forms
            $catalogColumns = array_column(DB::fetchAll('DESCRIBE `catalogs`'), 'Field');
            $catalogColumnChanges = [
                'style_code' => 'ADD COLUMN style_code VARCHAR(50) NULL AFTER code',
                'short_code' => 'ADD COLUMN short_code VARCHAR(50) NULL AFTER style_code',
                'category_id' => 'ADD COLUMN category_id INT NULL AFTER short_code',
                'subcategory_id' => 'ADD COLUMN subcategory_id INT NULL AFTER category_id',
                'sub_sub_category_id' => 'ADD COLUMN sub_sub_category_id INT NULL AFTER subcategory_id',
                'main_category_code' => 'ADD COLUMN main_category_code VARCHAR(20) NULL AFTER sub_sub_category_id',
                'sub_category_code' => 'ADD COLUMN sub_category_code VARCHAR(20) NULL AFTER main_category_code',
                'sub_sub_category_code' => 'ADD COLUMN sub_sub_category_code VARCHAR(20) NULL AFTER sub_category_code',
                'hierarchy_path' => 'ADD COLUMN hierarchy_path VARCHAR(255) NULL AFTER sub_sub_category_code',
                'hsn_code' => 'ADD COLUMN hsn_code VARCHAR(50) NULL AFTER hierarchy_path',
                'gst_rate' => 'ADD COLUMN gst_rate DECIMAL(5,2) NULL DEFAULT NULL AFTER hsn_code',
                'sizes' => 'ADD COLUMN sizes TEXT NULL AFTER gst_rate',
                'status' => "ADD COLUMN status ENUM('active', 'inactive', 'in_house') NOT NULL DEFAULT 'in_house' AFTER sizes",
                'updated_at' => 'ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
            ];
            foreach ($catalogColumnChanges as $column => $definition) {
                if (!in_array($column, $catalogColumns, true)) {
                    DB::query("ALTER TABLE `catalogs` {$definition}");
                    $catalogColumns[] = $column;
                }
            }
            DB::query('ALTER TABLE `catalogs` MODIFY COLUMN gst_rate DECIMAL(5,2) NULL DEFAULT NULL');

            // 4. Ensure category fields used by hierarchy management
            $categoryColumns = array_column(DB::fetchAll('DESCRIBE `categories`'), 'Field');
            if (!in_array('code', $categoryColumns, true)) {
                DB::query('ALTER TABLE `categories` ADD COLUMN code VARCHAR(20) NULL AFTER name');
            }
            if (!in_array('default_hsn', $categoryColumns, true)) {
                DB::query('ALTER TABLE `categories` ADD COLUMN default_hsn VARCHAR(50) NULL AFTER code');
            }
            if (!in_array('default_gst_rate', $categoryColumns, true)) {
                DB::query('ALTER TABLE `categories` ADD COLUMN default_gst_rate DECIMAL(5,2) NULL DEFAULT NULL AFTER default_hsn');
            }
            DB::query('ALTER TABLE `categories` MODIFY COLUMN default_gst_rate DECIMAL(5,2) NULL DEFAULT NULL');

            $subcategoryColumns = array_column(DB::fetchAll('DESCRIBE `subcategories`'), 'Field');
            if (!in_array('code', $subcategoryColumns, true)) {
                DB::query('ALTER TABLE `subcategories` ADD COLUMN code VARCHAR(20) NULL AFTER name');
            }

            foreach (['subcategories', 'sub_subcategories'] as $table) {
                if (!DB::fetch("SHOW COLUMNS FROM `{$table}` LIKE 'default_hsn'")) {
                    DB::query("ALTER TABLE `{$table}` ADD COLUMN default_hsn VARCHAR(50) NULL");
                }
            }

            // 5. Ensure variant fields used when creating catalog size variants
            $variantColumns = array_column(DB::fetchAll('DESCRIBE `variants`'), 'Field');
            if (!in_array('catalog_id', $variantColumns, true)) {
                DB::query('ALTER TABLE `variants` ADD COLUMN catalog_id INT NULL AFTER concern_id');
                DB::query('ALTER TABLE `variants` ADD INDEX idx_var_catalog (catalog_id)');
            }
            DB::query('ALTER TABLE `variants` MODIFY COLUMN subcategory_id INT NULL');

            // 6. Ensure catalog_mappings table
            DB::query("CREATE TABLE IF NOT EXISTS `catalog_mappings` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `concern_id` INT NOT NULL,
                `purchase_bill_item_id` INT NOT NULL,
                `catalog_id` INT NOT NULL,
                `variant_id` INT NULL,
                `category_id` INT NULL,
                `subcategory_id` INT NULL,
                `sub_sub_category_id` INT NULL,
                `selected_sizes` TEXT NULL,
                `selected_color` VARCHAR(100) NULL,
                `status` ENUM('mapped', 'unmapped') NOT NULL DEFAULT 'mapped',
                `notes` TEXT NULL,
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_cmap_concern` (`concern_id`),
                INDEX `idx_cmap_pbi` (`purchase_bill_item_id`),
                INDEX `idx_cmap_catalog` (`catalog_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // 7. Ensure product_attributes table
            DB::query("CREATE TABLE IF NOT EXISTS `product_attributes` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `concern_id` INT NOT NULL,
                `attribute_type` VARCHAR(50) NOT NULL DEFAULT 'size',
                `attribute_name` VARCHAR(100) NOT NULL,
                `attribute_value` VARCHAR(100) NOT NULL,
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_pattr_concern` (`concern_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            // 8. Ensure module registered in `modules`
            $existMod = DB::fetch("SELECT id FROM `modules` WHERE `code` = 'catalog_mapping'");
            if (!$existMod) {
                DB::query(
                    "INSERT INTO `modules` (`code`, `name`, `icon`, `sort_order`, `group_name`, `is_super_admin_only`)
                     VALUES ('catalog_mapping', 'Catalog Management', 'bi-diagram-3-fill', 24, 'Purchase', 0)"
                );
            } else {
                DB::query(
                    "UPDATE `modules` SET `name` = 'Catalog Management', `sort_order` = 24, `group_name` = 'Purchase', `icon` = 'bi-diagram-3-fill' WHERE id = ?",
                    [(int) $existMod['id']]
                );
            }

            self::$schemaEnsured = true;
            \App\Core\SchemaGuard::markReady('catalog_mapping_schema');
        } catch (\Throwable $e) {
            error_log('CatalogMapping schema check error: ' . $e->getMessage());
        }
    }

    /**
     * Main View: 3-Tier Category Hierarchy, Product Attributes & HSN Master
     */
    public function index(): void
    {
        $this->ensureSchema();
        $cid = Auth::concernId();

        // Load 2-Tier Hierarchy (shared across all concerns, deduplicated), Attributes & HSN Master
        if ($cid) {
            $rawCategories = DB::fetchAll(
                'SELECT c.* FROM categories c ORDER BY c.name ASC, (c.concern_id = ?) DESC, c.id ASC',
                [$cid]
            );
            $rawSubcategories = DB::fetchAll(
                'SELECT s.*, c.default_hsn AS category_hsn, c.name AS category_name FROM subcategories s JOIN categories c ON s.category_id = c.id ORDER BY s.name ASC, (s.concern_id = ?) DESC, s.id ASC',
                [$cid]
            );
            $rawAttributes = DB::fetchAll(
                'SELECT * FROM product_attributes ORDER BY attribute_type ASC, (concern_id = ?) DESC, sort_order ASC, id ASC',
                [$cid]
            );
        } else {
            $rawCategories = DB::fetchAll('SELECT c.*, con.name AS concern_name, con.code AS concern_code FROM categories c LEFT JOIN concerns con ON con.id = c.concern_id ORDER BY c.name ASC, con.id ASC');
            $rawSubcategories = DB::fetchAll('SELECT s.*, c.default_hsn AS category_hsn, c.name AS category_name, con.name AS concern_name, con.code AS concern_code FROM subcategories s JOIN categories c ON s.category_id = c.id LEFT JOIN concerns con ON con.id = s.concern_id ORDER BY s.name ASC, con.id ASC');
            $rawAttributes = DB::fetchAll('SELECT * FROM product_attributes ORDER BY attribute_type ASC, sort_order ASC, id ASC');
        }

        $attributes = [];
        $seenAttrValues = [];
        foreach ($rawAttributes as $attrRow) {
            $aType = strtolower(trim((string) ($attrRow['attribute_type'] ?? '')));
            $splitVals = array_values(array_filter(array_map('trim', preg_split('/[,;|]+/', (string) ($attrRow['attribute_value'] ?? '')))));
            if (empty($splitVals)) {
                continue;
            }
            $uniqueVals = [];
            foreach ($splitVals as $sv) {
                $normVal = strtolower($sv);
                if (!isset($seenAttrValues[$aType][$normVal])) {
                    $seenAttrValues[$aType][$normVal] = true;
                    $uniqueVals[] = $sv;
                }
            }
            if (!empty($uniqueVals)) {
                $attrRow['attribute_value'] = implode(', ', $uniqueVals);
                $attributes[] = $attrRow;
            }
        }

        $categories = [];
        $seenCat = [];
        foreach ($rawCategories as $row) {
            $key = strtolower(trim((string) ($row['name'] ?? '')));
            if (!isset($seenCat[$key])) {
                $seenCat[$key] = true;
                $categories[] = $row;
            }
        }

        $subcategories = [];
        $seenSub = [];
        foreach ($rawSubcategories as $row) {
            $key = strtolower(trim((string) ($row['category_name'] ?? ''))) . '|' . strtolower(trim((string) ($row['name'] ?? '')));
            if (!isset($seenSub[$key])) {
                $seenSub[$key] = true;
                $subcategories[] = $row;
            }
        }

        $subSubcategories = [];
        $rawSubSubcategories = $cid
            ? DB::fetchAll(
                'SELECT ss.*, s.default_hsn AS subcategory_hsn, c.default_hsn AS category_hsn, s.name AS subcategory_name, c.name AS category_name FROM sub_subcategories ss LEFT JOIN subcategories s ON ss.subcategory_id = s.id LEFT JOIN categories c ON s.category_id = c.id ORDER BY ss.name ASC, (ss.concern_id = ?) DESC, ss.id ASC',
                [$cid]
            )
            : DB::fetchAll('SELECT ss.*, s.default_hsn AS subcategory_hsn, c.default_hsn AS category_hsn, s.name AS subcategory_name, c.name AS category_name, con.name AS concern_name, con.code AS concern_code FROM sub_subcategories ss LEFT JOIN subcategories s ON ss.subcategory_id = s.id LEFT JOIN categories c ON s.category_id = c.id LEFT JOIN concerns con ON con.id = ss.concern_id ORDER BY ss.name ASC, con.id ASC');
        $seenSubSub = [];
        foreach ($rawSubSubcategories as $row) {
            $key = strtolower(trim((string) ($row['category_name'] ?? ''))) . '|' . strtolower(trim((string) ($row['subcategory_name'] ?? ''))) . '|' . strtolower(trim((string) ($row['name'] ?? '')));
            if (!isset($seenSubSub[$key])) {
                $seenSubSub[$key] = true;
                $subSubcategories[] = $row;
            }
        }

        $hsnSql = "SELECT hm.id, hm.concern_id, hm.code_type, hm.hsn_code, hm.description, hm.category, hm.gst_rate, hm.rate_note, hm.is_active,
                          COALESCE(con.name, 'Global') AS concern_name
                   FROM hsn_masters hm
                   LEFT JOIN concerns con ON con.id = hm.concern_id
                   WHERE hm.is_active = 1 AND hm.code_type = 'HSN'
                   ORDER BY hm.hsn_code ASC" . ($cid ? ', (hm.concern_id = ?) DESC' : '') . ", hm.concern_id IS NULL DESC, hm.concern_id ASC";
        $rawHsnCodes = DB::fetchAll($hsnSql, $cid ? [$cid] : []);
        $hsnCodes = [];
        $seenHsn = [];
        foreach ($rawHsnCodes as $hsnRow) {
            $hKey = strtoupper(trim((string) ($hsnRow['hsn_code'] ?? '')));
            if ($hKey !== '' && !isset($seenHsn[$hKey])) {
                $seenHsn[$hKey] = true;
                $hsnCodes[] = $hsnRow;
            }
        }

        $hsnCategories = array_values(array_filter(array_unique(array_column($hsnCodes, 'category'))));
        sort($hsnCategories);

        $attributeTypes = array_values(array_unique(array_filter(array_column($attributes, 'attribute_type'))));
        sort($attributeTypes);

        $variantDetails = \App\Services\VariantService::getVariantDetailsList($cid);

        $stockAlertCid = (int) ($_GET['stock_alert_concern_id'] ?? $cid ?? 0);

        $expiryKey = $stockAlertCid > 0 ? ('expiry_alert_days_concern_' . $stockAlertCid) : 'expiry_alert_days';
        $lowStockKey = $stockAlertCid > 0 ? ('low_stock_alert_threshold_concern_' . $stockAlertCid) : 'low_stock_alert_threshold';
        $savedExpiryDays = DB::fetchValue("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1", [$expiryKey]);
        if ($savedExpiryDays === null || $savedExpiryDays === false) {
            $savedExpiryDays = DB::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'expiry_alert_days' LIMIT 1");
        }
        $savedLowStock = DB::fetchValue("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1", [$lowStockKey]);
        if ($savedLowStock === null || $savedLowStock === false) {
            $savedLowStock = DB::fetchValue("SELECT setting_value FROM settings WHERE setting_key = 'low_stock_alert_threshold' LIMIT 1");
        }

        $this->render('concern/catalog_mapping', [
            'pageTitle' => 'Catalog Management',
            'currentModule' => 'catalog_mapping',
            'categories' => $categories,
            'subcategories' => $subcategories,
            'subSubcategories' => $subSubcategories,
            'attributes' => $attributes,
            'hsnCodes' => $hsnCodes,
            'hsnCategories' => $hsnCategories,
            'attributeTypes' => $attributeTypes,
            'variantDetails' => $variantDetails,
            'selectedCid' => $cid,
            'allConcerns' => Auth::isSuperAdmin() ? Auth::allConcerns() : [],
            'canEditExpiryAlert' => Auth::can('catalog_mapping', 'edit') || Auth::isSuperAdmin(),
            'canEditLowStockAlert' => Auth::can('catalog_mapping', 'edit') || Auth::isSuperAdmin(),
            'selectedStockAlertConcernId' => $stockAlertCid,
            'stockAlertConcernId' => $stockAlertCid,
            'stockAlertConcerns' => Auth::isSuperAdmin() ? Auth::allConcerns() : [],
            'expiryAlertDays' => ($savedExpiryDays !== null && $savedExpiryDays !== false) ? (int) $savedExpiryDays : 30,
            'lowStockAlertThreshold' => ($savedLowStock !== null && $savedLowStock !== false) ? (int) $savedLowStock : 5,
        ]);
    }

    /**
     * Map Finished Good Item Form
     */
    public function mapItemForm(): void
    {
        $this->ensureSchema();
        $cid = Auth::concernId();
        $itemId = (int) ($_GET['id'] ?? 0);

        if (!$itemId) {
            $this->flash('error', 'Invalid Finished Good Item ID.');
            $this->redirect('/production/catalog-mapping');
        }

        $sql = 'SELECT pbi.*, 
                       pb.bill_no, pb.bill_date, pb.supplier_id, pb.supplier_invoice_no, pb.payment_status, pb.inward_status AS bill_inward_status,
                       pb.payment_method, pb.paid_amount, pb.total_amount AS bill_total_amount, pb.tax_amount AS bill_tax_amount,
                       s.name AS supplier_name, s.phone AS supplier_phone, s.email AS supplier_email, s.gstin AS supplier_gstin, s.city AS supplier_city, s.state AS supplier_state, s.address AS supplier_address,
                       cm.id AS mapping_id, COALESCE(cm.catalog_id, pbi.catalog_id) AS mapped_catalog_id, cm.selected_sizes, cm.selected_color,
                       c.name AS catalog_name, c.style_code AS catalog_style_code, c.short_code AS catalog_short_code,
                       c.hierarchy_path, c.sizes AS catalog_sizes, c.hsn_code AS catalog_hsn_code, c.gst_rate AS catalog_gst_rate,
                       c.main_category_code AS mapped_main_category_code, c.sub_category_code AS mapped_sub_category_code,
                       c.sub_sub_category_code AS mapped_sub_sub_category_code,
                       c.category_id AS mapped_cat_id, c.subcategory_id AS mapped_subcat_id, c.sub_sub_category_id AS mapped_subsub_id
                FROM purchase_bill_items pbi
                JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                LEFT JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN catalog_mappings cm ON cm.purchase_bill_item_id = pbi.id
                LEFT JOIN catalogs c ON COALESCE(cm.catalog_id, pbi.catalog_id) = c.id
                WHERE pbi.id = ?' . ($cid ? ' AND pbi.concern_id = ?' : '');
        $item = DB::fetch($sql, $cid ? [$itemId, $cid] : [$itemId]);

        if (!$item) {
            $this->flash('error', 'Finished good item not found or access denied.');
            $this->redirect('/production/catalog-mapping');
        }

        $isMapped = (!empty($item['mapping_id']) && $item['mapping_status'] === 'mapped') || (!empty($item['catalog_id']) && !empty($item['variant_id'])) || !empty($item['mapped_catalog_id']);
        if ($isMapped && !Auth::can('catalog_mapping', 'edit')) {
            $this->flash('error', 'You do not have permission to edit catalog mappings.');
            $this->redirect('/production/catalog-mapping');
        }
        if (!$isMapped && !Auth::can('catalog_mapping', 'add')) {
            $this->flash('error', 'You do not have permission to create catalog mappings.');
            $this->redirect('/production/catalog-mapping');
        }

        $cid = $cid ?: (int) ($item['concern_id'] ?? 1);

        $existingVariantRows = [];
        $catalogId = (int) ($item['mapped_catalog_id'] ?? 0);
        if ($catalogId > 0) {
            $savedVariants = DB::fetchAll(
                "SELECT product_code, name, size, weight, price, mrp, attributes
                 FROM variants
                 WHERE concern_id = ? AND catalog_id = ? AND status = 'active'
                 ORDER BY id ASC",
                [$cid, $catalogId]
            );
            foreach ($savedVariants as $variant) {
                $variantAttributes = json_decode((string) ($variant['attributes'] ?? ''), true);
                $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
                $normalizedCustomAttributes = [];
                foreach ($variantAttributes as $type => $value) {
                    $type = strtolower(trim((string) $type));
                    if (
                        $type === '' ||
                        in_array($type, ['color', 'size', 'hsn', 'weight', 'allocated_qty', 'custom_attributes'], true) ||
                        !is_scalar($value)
                    ) {
                        continue;
                    }
                    $normalizedCustomAttributes[$type] = trim((string) $value);
                }
                $customAttributes = $variantAttributes['custom_attributes'] ?? [];
                $customAttributes = is_array($customAttributes) ? $customAttributes : [];
                foreach ($customAttributes as $type => $value) {
                    $type = strtolower(trim((string) $type));
                    if (!is_scalar($value)) {
                        continue;
                    }
                    $value = trim((string) $value);
                    if ($type !== '' && $value !== '') {
                        $normalizedCustomAttributes[$type] = $value;
                    }
                }
                $existingVariantRows[] = [
                    'sku' => (string) ($variant['product_code'] ?? ''),
                    'name' => (string) ($variant['name'] ?? ''),
                    'size' => (string) ($variant['size'] ?? ''),
                    'color' => (string) ($variantAttributes['color'] ?? ''),
                    'weight' => (string) ($variant['weight'] ?? ''),
                    'hsn' => (string) ($variantAttributes['hsn'] ?? ''),
                    'mrp' => (string) ($variant['mrp'] ?? ''),
                    'selling_price' => (string) ($variant['price'] ?? ''),
                    'qty' => isset($variantAttributes['allocated_qty']) ? (float) $variantAttributes['allocated_qty'] : null,
                    'custom_attributes' => $normalizedCustomAttributes,
                ];
            }
        }

        // Use values already entered on the purchase item; do not infer preset colors.
        $resolvedColor = !empty($item['selected_color'])
            ? $item['selected_color']
            : (!empty($item['color'])
                ? $item['color']
                : ($item['specification'] ?? ''));

        // Generate suggested style code: GRM-STY-XXXX
        $styleCount = (int) DB::fetchValue('SELECT COUNT(*) FROM catalogs WHERE concern_id = ?', [$cid]) + 1;
        $conCode = Auth::concern()['code'] ?? 'GRM';
        $suggestedStyleCode = sprintf('%s-STY-%04d', $conCode, $styleCount);

        // Fetch Categories & Attributes
        $categories = DB::fetchAll("SELECT * FROM categories WHERE status = 'active' ORDER BY name ASC");
        $subcategories = DB::fetchAll("SELECT * FROM subcategories WHERE status = 'active' ORDER BY name ASC");
        $subSubcategories = DB::fetchAll('SELECT * FROM sub_subcategories ORDER BY name ASC');
        $attributes = DB::fetchAll('SELECT * FROM product_attributes ORDER BY attribute_type ASC, sort_order ASC');
        $allSizes = [];
        foreach ($attributes as $attribute) {
            if (strtolower(trim($attribute['attribute_type'] ?? '')) !== 'size') {
                continue;
            }
            foreach (preg_split('/[,;|]+/', (string) ($attribute['attribute_value'] ?? '')) as $size) {
                $size = trim($size);
                if ($size !== '' && !in_array($size, $allSizes, true)) {
                    $allSizes[] = $size;
                }
            }
        }
        $storedSizes = json_decode((string) ($item['selected_sizes'] ?? ''), true);
        if (!is_array($storedSizes)) {
            $storedSizes = preg_split('/[,;|]+/', (string) ($item['selected_sizes'] ?? ''));
        }
        $catalogSizes = json_decode((string) ($item['catalog_sizes'] ?? ''), true);
        if (!is_array($catalogSizes)) {
            $catalogSizes = preg_split('/[,;|]+/', (string) ($item['catalog_sizes'] ?? ''));
        }
        $selectedSizes = [];
        foreach (array_merge($storedSizes, $catalogSizes) as $size) {
            $size = trim((string) $size);
            if ($size !== '' && !in_array($size, $selectedSizes, true)) {
                $selectedSizes[] = $size;
            }
        }
        foreach ($existingVariantRows as $variant) {
            $size = trim($variant['size']);
            if ($size !== '' && !in_array($size, $selectedSizes, true)) {
                $selectedSizes[] = $size;
            }
        }
        foreach ($selectedSizes as $size) {
            if (!in_array($size, $allSizes, true)) {
                $allSizes[] = $size;
            }
        }

        // Extract distinct saved color attributes
        $colorAttributes = [];
        $colorAttributeKeys = [];
        foreach ($attributes as $a) {
            if (strtolower($a['attribute_type'] ?? '') === 'color') {
                $rawVals = preg_split('/[,;|]+/', (string) ($a['attribute_value'] ?? ''));
                foreach ($rawVals as $rv) {
                    $rv = trim($rv);
                    $key = strtolower($rv);
                    if ($rv !== '' && !isset($colorAttributeKeys[$key])) {
                        $colorAttributes[] = $rv;
                        $colorAttributeKeys[$key] = true;
                    }
                }
            }
        }
        $resolvedColors = [];
        foreach (preg_split('/[,;|]+/', (string) $resolvedColor) as $rawColor) {
            $rawColor = trim($rawColor);
            $key = strtolower($rawColor);
            if ($rawColor === '') {
                continue;
            }
            $resolvedColors[$key] = true;
            if (!isset($colorAttributeKeys[$key])) {
                $colorAttributes[] = $rawColor;
                $colorAttributeKeys[$key] = true;
            }
        }
        foreach ($existingVariantRows as $variant) {
            $color = trim($variant['color']);
            $key = strtolower($color);
            if ($color === '') {
                continue;
            }
            $resolvedColors[$key] = true;
            if (!isset($colorAttributeKeys[$key])) {
                $colorAttributes[] = $color;
                $colorAttributeKeys[$key] = true;
            }
        }

        // Group all other dynamic attribute types
        $otherAttributes = [];
        foreach ($attributes as $a) {
            $t = strtolower(trim($a['attribute_type'] ?? ''));
            if ($t === 'size' || $t === 'color' || $t === '')
                continue;
            $rawVals = preg_split('/[,;|]+/', (string) ($a['attribute_value'] ?? ''));
            foreach ($rawVals as $rv) {
                $rv = trim($rv);
                if ($rv !== '' && !in_array($rv, $otherAttributes[$t] ?? [], true)) {
                    $otherAttributes[$t][] = $rv;
                }
            }
        }
        $selectedOtherAttributes = [];
        foreach ($existingVariantRows as $variant) {
            foreach ($variant['custom_attributes'] as $type => $value) {
                if (!isset($otherAttributes[$type])) {
                    $otherAttributes[$type] = [];
                }
                if (!in_array($value, $otherAttributes[$type], true)) {
                    $otherAttributes[$type][] = $value;
                }
                $selectedOtherAttributes[$type][$value] = true;
            }
        }

        $this->render('concern/catalog_mapping_form', [
            'pageTitle' => 'Map Finished Good to Catalog: ' . $item['item_name'],
            'currentModule' => 'catalog_mapping',
            'item' => $item,
            'resolvedColor' => $resolvedColor,
            'suggestedStyleCode' => $suggestedStyleCode,
            'categories' => $categories,
            'subcategories' => $subcategories,
            'subSubcategories' => $subSubcategories,
            'sizes' => $allSizes,
            'colorAttributes' => $colorAttributes,
            'resolvedColors' => $resolvedColors,
            'otherAttributes' => $otherAttributes,
            'selectedSizes' => $selectedSizes,
            'selectedOtherAttributes' => $selectedOtherAttributes,
            'existingVariantRows' => $existingVariantRows,
            'selectedCid' => $cid,
        ]);
    }

    /**
     * Save Finished Good Catalog Mapping & Auto-create Catalog / Size Variants
     */
    public function saveMapping(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();

        $itemId = (int) ($_POST['purchase_bill_item_id'] ?? 0);
        if (!$itemId) {
            $this->flash('error', 'Invalid Purchased Item ID.');
            $this->redirect('/production/catalog-mapping');
        }

        $userCid = Auth::concernId();
        $item = DB::fetch('SELECT * FROM purchase_bill_items WHERE id = ?', [$itemId]);
        if (!$item) {
            $this->flash('error', 'Finished good item not found.');
            $this->redirect('/production/catalog-mapping');
        }
        if ($userCid && (int) $item['concern_id'] !== (int) $userCid) {
            $this->flash('error', 'Finished good item not found or unauthorized.');
            $this->redirect('/production/catalog-mapping');
        }
        $cid = (int) ($item['concern_id'] ?? $userCid ?? 0);
        if ($cid <= 0 || !DB::fetch('SELECT id FROM concerns WHERE id = ?', [$cid])) {
            $this->flash('error', 'Finished good item has no valid concern for catalog mapping.');
            $this->redirect('/production/catalog-mapping');
        }

        $isMapped = (!empty($item['catalog_id']) && !empty($item['variant_id'])) || (bool) DB::fetchValue('SELECT id FROM catalog_mappings WHERE purchase_bill_item_id = ?', [$itemId]);
        if ($isMapped && !Auth::can('catalog_mapping', 'edit')) {
            $this->flash('error', 'You do not have permission to edit catalog mappings.');
            $this->redirect('/production/catalog-mapping');
        }
        if (!$isMapped && !Auth::can('catalog_mapping', 'add')) {
            $this->flash('error', 'You do not have permission to create catalog mappings.');
            $this->redirect('/production/catalog-mapping');
        }

        DB::beginTransaction();
        try {
            $catalogId = null;
            $primaryVariantId = null;
            $cleanSizes = [];
            $color = trim($_POST['color'] ?? ($item['color'] ?? ''));
            $mrp = (float) ($_POST['mrp'] ?? ($item['mrp'] ?? 0.0));
            $sellingPrice = (float) ($_POST['selling_price'] ?? ($item['selling_price'] ?? 0.0));

            // Create one catalog style for this purchase item.
            $styleCode = strtoupper(trim($_POST['style_code'] ?? ''));
            $styleName = trim($_POST['style_name'] ?? '');
            $categoryId = (int) ($_POST['category_id'] ?? 0);
            $subcategoryId = !empty($_POST['subcategory_id']) ? (int) $_POST['subcategory_id'] : null;
            $subSubcategoryId = !empty($_POST['sub_sub_category_id']) ? (int) $_POST['sub_sub_category_id'] : null;

            if (empty($styleCode)) {
                throw new Exception('Product Style Code is required.');
            }
            if (empty($styleName)) {
                throw new Exception('Product Style Name is required.');
            }
            if ($categoryId <= 0) {
                throw new Exception('Main Category is required.');
            }
            if (!$subSubcategoryId) {
                throw new Exception('Item Name is required.');
            }

            $mainCatCode = strtoupper(trim($_POST['main_category_code'] ?? ''));
            $subCatCode = strtoupper(trim($_POST['sub_category_code'] ?? ''));
            $subSubCatCode = strtoupper(trim($_POST['sub_sub_category_code'] ?? ''));
            $wholeCode = strtoupper(trim($_POST['whole_code'] ?? ''));
            if (empty($wholeCode)) {
                $wholeCode = $mainCatCode . $subCatCode . $subSubCatCode;
            }

            $hierarchyHsn = DB::fetchValue(
                "SELECT COALESCE(NULLIF(TRIM(ss.default_hsn), ''), NULLIF(TRIM(s.default_hsn), ''), NULLIF(TRIM(c.default_hsn), ''))
                 FROM categories c
                 LEFT JOIN subcategories s ON s.category_id = c.id AND s.id = ?
                 LEFT JOIN sub_subcategories ss ON ss.subcategory_id = s.id AND ss.id = ?
                 WHERE c.id = ?",
                [$subcategoryId, $subSubcategoryId, $categoryId]
            );
            $hsnCode = $hierarchyHsn ?? trim($_POST['hsn_code'] ?? ($item['hsn_code'] ?? ''));
            $gstRateInput = trim((string) ($_POST['gst_rate'] ?? ($item['gst_rate'] ?? '')));
            if (!preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsnCode)) {
                throw new Exception('Select a valid 4-, 6-, or 8-digit HSN code before saving this catalog mapping.');
            }
            if ($gstRateInput === '' || !is_numeric($gstRateInput) || (float) $gstRateInput < 0 || (float) $gstRateInput > 100) {
                throw new Exception('Enter the verified GST rate for the selected HSN code.');
            }
            $gstRate = (float) $gstRateInput;
            $mrp = (float) ($_POST['mrp'] ?? 0.0);
            $sellingPrice = (float) ($_POST['selling_price'] ?? 0.0);

            // Sizes
            $rawSizes = $_POST['sizes'] ?? [];
            if (is_array($rawSizes)) {
                foreach ($rawSizes as $s) {
                    $val = trim($s);
                    if ($val !== '' && !in_array($val, $cleanSizes)) {
                        $cleanSizes[] = $val;
                    }
                }
            }
            if (empty($cleanSizes)) {
                throw new Exception('Select at least one size attribute before saving the catalog mapping.');
            }

            // Construct hierarchy path
            $cat = DB::fetch('SELECT name FROM categories WHERE id = ?', [$categoryId]);
            $pathParts = [$cat['name'] ?? ''];
            if ($subcategoryId) {
                $sub = DB::fetch('SELECT name FROM subcategories WHERE id = ?', [$subcategoryId]);
                if ($sub)
                    $pathParts[] = $sub['name'];
            }
            if ($subSubcategoryId) {
                $subsub = DB::fetch('SELECT name FROM sub_subcategories WHERE id = ?', [$subSubcategoryId]);
                if ($subsub)
                    $pathParts[] = $subsub['name'];
            }
            $hierarchyPath = implode(' > ', array_filter($pathParts));

            // Validate variant inputs before inserting or updating catalog
            $variantSkus = $_POST['variant_product_codes'] ?? [];
            $variantNames = $_POST['variant_names'] ?? [];
            $variantSizes = $_POST['variant_sizes'] ?? [];
            $variantColors = $_POST['variant_colors'] ?? [];
            $variantQtys = $_POST['variant_qtys'] ?? [];
            $variantWeights = $_POST['variant_weights'] ?? [];
            $variantHsns = $_POST['variant_hsns'] ?? [];
            $variantMrps = $_POST['variant_mrps'] ?? [];
            $variantSellingPrices = $_POST['variant_selling_prices'] ?? [];
            $variantAttributeTypes = $_POST['variant_attribute_types'] ?? [];
            $variantAttributeValues = $_POST['variant_attribute_values'] ?? [];
            if (!is_array($variantSkus) || empty($variantSkus) || !is_array($variantSizes) || !is_array($variantColors)) {
                throw new Exception('Select at least one size attribute to generate catalog variants.');
            }
            if (!is_array($variantAttributeTypes) || !is_array($variantAttributeValues)) {
                throw new Exception('Submitted variant attributes are invalid.');
            }

            $variantCustomAttributes = [];
            foreach ($variantSkus as $variantKey => $_skuInput) {
                $types = $variantAttributeTypes[$variantKey] ?? [];
                $values = $variantAttributeValues[$variantKey] ?? [];
                if (!is_array($types) || !is_array($values) || count($types) !== count($values)) {
                    throw new Exception('Submitted variant attributes are incomplete.');
                }
                $variantCustomAttributes[$variantKey] = [];
                foreach ($types as $index => $type) {
                    $type = strtolower(trim((string) $type));
                    $value = trim((string) ($values[$index] ?? ''));
                    if ($type === '' || $value === '') {
                        throw new Exception('Every selected variant attribute must have a value.');
                    }
                    $variantCustomAttributes[$variantKey][$type] = $value;
                }
            }

            // Strict Validation 1: Qty Validation - sum of variant quantities must equal purchased total qty
            $purchasedTotalQty = (float) ($item['qty'] ?? 0);
            $sumAllocatedQty = 0;
            if (!empty($variantQtys) && is_array($variantQtys)) {
                foreach ($variantQtys as $vQtyVal) {
                    $sumAllocatedQty += (float) $vQtyVal;
                }
            }

            if ($purchasedTotalQty > 0 && abs($sumAllocatedQty - $purchasedTotalQty) > 0.001) {
                $diff = $sumAllocatedQty - $purchasedTotalQty;
                $diffText = $diff > 0 ? "+{$diff} pieces exceeded" : "{$diff} pieces short";
                throw new Exception("Quantity Validation Error: Sum of all variant quantities ({$sumAllocatedQty}) must exactly equal the total purchased quantity ({$purchasedTotalQty}). It cannot be less than or greater than {$purchasedTotalQty} ({$diffText}).");
            }

            // Strict Validation 2: Pricing Hierarchy Validation - Selling Price > 0 and MRP > Selling Price
            foreach ($variantMrps as $vKey => $vMrpVal) {
                $varMrp = $vMrpVal !== '' ? (float) $vMrpVal : $mrp;
                $varPrice = isset($variantSellingPrices[$vKey]) && $variantSellingPrices[$vKey] !== '' ? (float) $variantSellingPrices[$vKey] : $sellingPrice;

                if ($varPrice <= 0) {
                    throw new Exception('Pricing Validation Error: Selling Price must be greater than zero.');
                }

                if ($varMrp > 0 && $varMrp <= $varPrice) {
                    throw new Exception('Pricing Validation Error: MRP (₹' . number_format($varMrp, 2) . ') must be strictly greater than Selling Price (₹' . number_format($varPrice, 2) . ').');
                }
            }

            $postedColors = $_POST['colors'] ?? [];
            if (!is_array($postedColors)) {
                throw new Exception('Submitted color attributes are invalid.');
            }
            $attributeValues = [
                'color' => array_merge(
                    $postedColors,
                    array_values($variantColors)
                ),
                'size' => $cleanSizes,
            ];
            $postedCustomAttributes = $_POST['custom_attributes'] ?? [];
            if (!is_array($postedCustomAttributes)) {
                throw new Exception('Submitted product attributes are invalid.');
            }
            foreach ($postedCustomAttributes as $attributeType => $values) {
                if (!is_array($values)) {
                    throw new Exception('Submitted product attribute values are invalid.');
                }
                $attributeValues[(string) $attributeType] = array_merge(
                    $attributeValues[(string) $attributeType] ?? [],
                    $values
                );
            }
            foreach ($variantCustomAttributes as $customValues) {
                foreach ($customValues as $attributeType => $value) {
                    $attributeValues[$attributeType][] = $value;
                }
            }
            $this->syncMappingAttributes($cid, $attributeValues);

            // Insert or update catalogs
            $existStyle = DB::fetch('SELECT id FROM catalogs WHERE concern_id = ? AND style_code = ?', [$cid, $styleCode]);
            if ($existStyle) {
                $catalogId = (int) $existStyle['id'];
                DB::query(
                    "UPDATE catalogs SET
                        name = ?, category_id = ?, subcategory_id = ?, sub_sub_category_id = ?,
                        short_code = ?, main_category_code = ?, sub_category_code = ?, sub_sub_category_code = ?,
                        hierarchy_path = ?, hsn_code = ?, gst_rate = ?, sizes = ?, status = 'in_house', updated_at = NOW()
                     WHERE id = ?",
                    [
                        $styleName, $categoryId, $subcategoryId, $subSubcategoryId,
                        $wholeCode, $mainCatCode, $subCatCode, $subSubCatCode,
                        $hierarchyPath, $hsnCode, $gstRate, json_encode($cleanSizes),
                        $catalogId
                    ]
                );
            } else {
                DB::query(
                    "INSERT INTO catalogs (
                        concern_id, code, style_code, short_code, name,
                        category_id, subcategory_id, sub_sub_category_id,
                        main_category_code, sub_category_code, sub_sub_category_code,
                        hierarchy_path, hsn_code, gst_rate, sizes, status, source_module, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'in_house', 'catalog_mapping', NOW())",
                    [
                        $cid, $styleCode, $styleCode, $wholeCode, $styleName,
                        $categoryId, $subcategoryId, $subSubcategoryId,
                        $mainCatCode, $subCatCode, $subSubCatCode,
                        $hierarchyPath, $hsnCode, $gstRate, json_encode($cleanSizes)
                    ]
                );
                $catalogId = (int) DB::lastInsertId();
            }

            // Generate / synchronize selected multi-attribute variants.

            $firstMrp = null;
            $firstPrice = null;
            $createdVariantQtys = [];

            foreach ($variantSkus as $variantKey => $skuInput) {
                $size = trim((string) ($variantSizes[$variantKey] ?? ''));
                if ($size === '' || !in_array($size, $cleanSizes, true)) {
                    throw new Exception('A generated variant has an invalid or unselected size.');
                }
                $sku = trim((string) $skuInput);
                $varName = trim((string) ($variantNames[$variantKey] ?? '')) ?: "{$styleName} - {$size}";
                $varColor = trim((string) ($variantColors[$variantKey] ?? ''));
                if ($sku === '' || $varColor === '') {
                    throw new Exception('Enter a SKU and color for every generated variant.');
                }
                $varQty = isset($variantQtys[$variantKey]) && (float) $variantQtys[$variantKey] > 0 ? (float) $variantQtys[$variantKey] : 1;
                $varWeight = isset($variantWeights[$variantKey]) && $variantWeights[$variantKey] !== '' ? (float) $variantWeights[$variantKey] : 0.0;
                $varHsn = !empty($variantHsns[$variantKey]) ? trim($variantHsns[$variantKey]) : $hsnCode;
                $varMrp = isset($variantMrps[$variantKey]) && $variantMrps[$variantKey] !== '' ? (float) $variantMrps[$variantKey] : $mrp;
                $varPrice = isset($variantSellingPrices[$variantKey]) && $variantSellingPrices[$variantKey] !== '' ? (float) $variantSellingPrices[$variantKey] : $sellingPrice;

                if ($firstMrp === null && $varMrp > 0)
                    $firstMrp = $varMrp;
                if ($firstPrice === null && $varPrice > 0)
                    $firstPrice = $varPrice;

                $varAttrJson = json_encode(array_filter([
                    'color' => $varColor,
                    'hsn' => $varHsn,
                    'weight' => $varWeight,
                    'allocated_qty' => $varQty,
                    'custom_attributes' => $variantCustomAttributes[$variantKey] ?? [],
                ]));

                $existingVariants = DB::fetchAll(
                    'SELECT id, attributes FROM variants WHERE concern_id = ? AND catalog_id = ? AND size = ?',
                    [$cid, $catalogId, $size]
                );
                $existVar = null;
                foreach ($existingVariants as $candidate) {
                    $candidateAttributes = json_decode((string) ($candidate['attributes'] ?? ''), true);
                    $candidateCustomAttributes = $candidateAttributes['custom_attributes'] ?? [];
                    $currentCustomAttributes = $variantCustomAttributes[$variantKey] ?? [];
                    if (!is_array($candidateCustomAttributes)) {
                        $candidateCustomAttributes = [];
                    }
                    $normalizedCandidateAttributes = [];
                    foreach ($candidateCustomAttributes as $type => $value) {
                        $normalizedCandidateAttributes[strtolower(trim((string) $type))] = strtolower(trim((string) $value));
                    }
                    $normalizedCurrentAttributes = [];
                    foreach ($currentCustomAttributes as $type => $value) {
                        $normalizedCurrentAttributes[strtolower(trim((string) $type))] = strtolower(trim((string) $value));
                    }
                    ksort($normalizedCandidateAttributes);
                    ksort($normalizedCurrentAttributes);
                    if (
                        strcasecmp(trim((string) ($candidateAttributes['color'] ?? '')), $varColor) === 0 &&
                        $normalizedCandidateAttributes === $normalizedCurrentAttributes
                    ) {
                        $existVar = $candidate;
                        break;
                    }
                }
                if (!$existVar) {
                    DB::query(
                        "INSERT INTO variants (
                            concern_id, catalog_id, product_code, name,
                            category_id, subcategory_id, size, weight, weight_unit, attributes,
                            price, mrp, creation_date, status, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'kg', ?, ?, ?, CURDATE(), 'active', NOW())",
                        [
                            $cid, $catalogId, $sku, $varName,
                            $categoryId, $subcategoryId, $size, $varWeight, $varAttrJson,
                            $varPrice, $varMrp
                        ]
                    );
                    $newVarId = (int) DB::lastInsertId();
                    if (!$primaryVariantId)
                        $primaryVariantId = $newVarId;
                    $createdVariantQtys[$newVarId] = $varQty;
                } else {
                    DB::query(
                        "UPDATE variants SET product_code = ?, name = ?, weight = ?, weight_unit = 'kg', price = ?, mrp = ?, attributes = ?, status = 'active' WHERE id = ?",
                        [$sku, $varName, $varWeight, $varPrice, $varMrp, $varAttrJson, $existVar['id']]
                    );
                    if (!$primaryVariantId)
                        $primaryVariantId = (int) $existVar['id'];
                    $createdVariantQtys[(int) $existVar['id']] = $varQty;
                }
            }

            if ($mrp <= 0 && $firstMrp !== null)
                $mrp = $firstMrp;
            if ($sellingPrice <= 0 && $firstPrice !== null)
                $sellingPrice = $firstPrice;
            // Update purchase_bill_items
            DB::query(
                "UPDATE purchase_bill_items 
                 SET catalog_id = ?, variant_id = ?, mrp = ?, selling_price = ?, color = COALESCE(NULLIF(?, ''), color) 
                 WHERE id = ?",
                [$catalogId, $primaryVariantId, $mrp, $sellingPrice, $color, $itemId]
            );

            // Save or update catalog_mappings table
            $existMap = DB::fetch('SELECT id FROM catalog_mappings WHERE purchase_bill_item_id = ?', [$itemId]);
            if ($existMap) {
                DB::query(
                    "UPDATE catalog_mappings SET
                        catalog_id = ?, variant_id = ?, category_id = ?, subcategory_id = ?, sub_sub_category_id = ?,
                        selected_sizes = ?, selected_color = ?, status = 'mapped', updated_at = NOW()
                     WHERE id = ?",
                    [
                        $catalogId, $primaryVariantId,
                        $_POST['category_id'] ?? null, $_POST['subcategory_id'] ?? null, $_POST['sub_sub_category_id'] ?? null,
                        json_encode($cleanSizes), $color,
                        $existMap['id']
                    ]
                );
            } else {
                DB::query(
                    "INSERT INTO catalog_mappings (
                        concern_id, purchase_bill_item_id, catalog_id, variant_id,
                        category_id, subcategory_id, sub_sub_category_id,
                        selected_sizes, selected_color, status, created_by, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'mapped', ?, NOW())",
                    [
                        $cid, $itemId, $catalogId, $primaryVariantId,
                        $_POST['category_id'] ?? null, $_POST['subcategory_id'] ?? null, $_POST['sub_sub_category_id'] ?? null,
                        json_encode($cleanSizes), $color,
                        Auth::id()
                    ]
                );
            }

            // Audit Log
            AuditLog::log('CREATE', 'catalog_mappings', $itemId, null, [
                'purchase_bill_item_id' => $itemId,
                'catalog_id' => $catalogId,
                'variant_id' => $primaryVariantId,
                'sizes' => $cleanSizes,
            ]);

            DB::commit();
            $this->flash('success', "Finished good item '{$item['item_name']}' successfully mapped to catalog with " . count($cleanSizes) . ' size variants.');
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Mapping failed: ' . $e->getMessage());
            $this->redirect('/production/catalog-mapping/map?id=' . $itemId);
        }

        $this->redirect('/production/catalog-mapping');
    }

    private function syncMappingAttributes(int $concernId, array $valuesByType): void
    {
        $existingRows = DB::fetchAll(
            'SELECT attribute_type, attribute_value FROM product_attributes'
        );
        $knownValues = [];
        foreach ($existingRows as $row) {
            $type = strtolower(trim((string) ($row['attribute_type'] ?? '')));
            foreach (preg_split('/[,;|]+/', (string) ($row['attribute_value'] ?? '')) as $value) {
                $value = strtolower(trim($value));
                if ($type !== '' && $value !== '') {
                    $knownValues[$type][$value] = true;
                }
            }
        }

        $sortOrder = (int) DB::fetchValue(
            'SELECT COALESCE(MAX(sort_order), 0) FROM product_attributes WHERE concern_id = ?',
            [$concernId]
        );
        foreach ($valuesByType as $attributeType => $values) {
            $type = strtolower(trim((string) $attributeType));
            if ($type === '' || strlen($type) > 50 || !is_array($values)) {
                throw new Exception('A submitted product attribute type is invalid.');
            }

            foreach ($values as $value) {
                if (!is_scalar($value)) {
                    throw new Exception('A submitted product attribute value is invalid.');
                }
                $value = trim((string) $value);
                $normalizedValue = strtolower($value);
                if ($value === '' || isset($knownValues[$type][$normalizedValue])) {
                    continue;
                }

                DB::query(
                    'INSERT INTO product_attributes (concern_id, attribute_type, attribute_name, attribute_value, sort_order)
                     VALUES (?, ?, ?, ?, ?)',
                    [$concernId, $type, ucfirst($type), $value, ++$sortOrder]
                );
                $knownValues[$type][$normalizedValue] = true;
            }
        }
    }

    /**
     * Unmap Finished Good Item
     */
    public function unmapItem(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $cid = Auth::concernId();
        $itemId = (int) ($_POST['purchase_bill_item_id'] ?? 0);

        if (!$itemId) {
            $this->flash('error', 'Invalid item ID.');
            $this->redirect('/production/catalog-mapping');
        }

        $item = DB::fetch('SELECT * FROM purchase_bill_items WHERE id = ?' . ($cid ? ' AND concern_id = ?' : ''), $cid ? [$itemId, $cid] : [$itemId]);
        if (!$item) {
            $this->flash('error', 'Item not found or access denied.');
            $this->redirect('/production/catalog-mapping');
        }

        DB::beginTransaction();
        try {
            DB::query('DELETE FROM catalog_mappings WHERE purchase_bill_item_id = ?', [$itemId]);
            DB::query('UPDATE purchase_bill_items SET catalog_id = NULL, variant_id = NULL WHERE id = ?', [$itemId]);
            AuditLog::log('DELETE', 'catalog_mappings', $itemId, null, ['action' => 'unmap']);
            DB::commit();
            $this->flash('success', "Item '{$item['item_name']}' unmapped successfully.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Unmap failed: ' . $e->getMessage());
        }

        $this->redirect('/production/catalog-mapping');
    }

    /**
     * Quick-add Category / Subcategory / Sub-Subcategory from Catalog Mapping
     */
    public function quickCreateCategory(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $userCid = Auth::concernId();
        $itemId = (int) ($_POST['purchase_bill_item_id'] ?? 0);

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
            !empty($_POST['ajax']) ||
            (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        $tier = $_POST['tier'] ?? 'category';  // 'category', 'subcategory', 'subsubcategory'
        $name = trim($_POST['name'] ?? '');
        $code = strtoupper(trim($_POST['code'] ?? ''));

        if (empty($name)) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Name is required.']);
                exit;
            }
            $this->flash('error', 'Name is required.');
            $this->redirect('/production/catalog-mapping?tab=hierarchy');
        }

        try {
            $newId = 0;
            $hsn = null;
            $gst = null;
            $catId = null;
            $subcatId = null;
            $itemCid = null;

            if ($itemId > 0) {
                $mappingItem = DB::fetch('SELECT concern_id FROM purchase_bill_items WHERE id = ?', [$itemId]);
                if (!$mappingItem) {
                    throw new Exception('Finished good item not found.');
                }
                $itemCid = (int) $mappingItem['concern_id'];
                if ($userCid !== null && $itemCid !== $userCid) {
                    throw new Exception('Finished good item not found or unauthorized.');
                }
            }

            $cid = $userCid ?? $itemCid;
            if (!$cid) {
                $cid = (int) (DB::fetchValue("SELECT id FROM concerns ORDER BY id ASC LIMIT 1") ?: 0);
            }

            if ($tier === 'category') {
                if (!$cid || !DB::fetch('SELECT id FROM concerns WHERE id = ?', [$cid])) {
                    throw new Exception('Select a valid concern before creating a main category.');
                }
                $hsn = trim($_POST['default_hsn'] ?? '');
                $gstInput = trim((string) ($_POST['default_gst_rate'] ?? ''));
                $gst = $gstInput === '' ? null : (is_numeric($gstInput) ? (float) $gstInput : -1.0);
                if (($hsn !== '' && !preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsn)) || ($gst !== null && ($gst < 0 || $gst > 100))) {
                    throw new Exception('Enter a valid HSN code and GST rate, or leave these optional defaults blank.');
                }
                if (empty($code))
                    $code = strtoupper(substr($name, 0, 2));

                // Strict duplicate validation: global name check across concerns
                $dupCat = DB::fetch(
                    "SELECT id, name FROM categories WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) AND status != 'deleted'",
                    [$name]
                );
                if ($dupCat) {
                    throw new Exception("Duplicate Error: Main Category '{$name}' already exists. Duplicates are not allowed.");
                }

                DB::query(
                    "INSERT INTO categories (concern_id, name, code, default_hsn, default_gst_rate, status, created_at)
                     VALUES (?, ?, ?, ?, ?, 'active', NOW())",
                    [$cid, $name, $code, $hsn, $gst]
                );
                $newId = (int) DB::lastInsertId();
                $msg = "Main Category '{$name}' created successfully.";
            } elseif ($tier === 'subcategory') {
                $catId = (int) ($_POST['category_id'] ?? 0);
                if (!$catId)
                    throw new Exception('Parent Main Category is required.');
                $parentCategory = DB::fetch("SELECT concern_id FROM categories WHERE id = ? AND status = 'active'", [$catId]);
                if (!$parentCategory) {
                    throw new Exception('Selected parent category was not found or is inactive.');
                }
                $parentCid = (int) $parentCategory['concern_id'];
                if (!DB::fetch('SELECT id FROM concerns WHERE id = ?', [$parentCid])) {
                    throw new Exception('Selected parent category has an invalid concern.');
                }
                $cid = $parentCid;
                if (empty($code))
                    $code = strtoupper(substr($name, 0, 2));

                // Strict duplicate validation: name under parent category globally
                $dupSub = DB::fetch(
                    "SELECT id FROM subcategories WHERE category_id = ? AND LOWER(TRIM(name)) = LOWER(TRIM(?)) AND status != 'deleted'",
                    [$catId, $name]
                );
                if ($dupSub) {
                    throw new Exception("Duplicate Error: Subcategory '{$name}' already exists under the selected parent category. Duplicates are not allowed.");
                }

                $hsn = $this->optionalHierarchyHsn($_POST['default_hsn'] ?? '');
                DB::query(
                    "INSERT INTO subcategories (concern_id, category_id, name, code, default_hsn, status, created_at)
                     VALUES (?, ?, ?, ?, ?, 'active', NOW())",
                    [$cid, $catId, $name, $code, $hsn]
                );
                $newId = (int) DB::lastInsertId();
                $msg = "Subcategory '{$name}' created successfully.";
            } elseif ($tier === 'subsubcategory') {
                $subcatId = (int) ($_POST['subcategory_id'] ?? 0);
                if (!$subcatId)
                    throw new Exception('Parent Subcategory is required for Item Name.');
                $parentSubcategory = DB::fetch(
                    "SELECT s.concern_id, s.category_id FROM subcategories s WHERE s.id = ? AND s.status = 'active'",
                    [$subcatId]
                );
                if (!$parentSubcategory) {
                    throw new Exception('Selected parent subcategory was not found or is inactive.');
                }
                $catId = (int) ($_POST['category_id'] ?? 0);
                $parentCid = (int) $parentSubcategory['concern_id'];
                if (!$catId || $catId !== (int) $parentSubcategory['category_id']) {
                    throw new Exception('Selected subcategory does not belong to the selected main category.');
                }
                if (!DB::fetch('SELECT id FROM concerns WHERE id = ?', [$parentCid])) {
                    throw new Exception('Selected parent subcategory has an invalid concern.');
                }
                $cid = $parentCid;
                if (empty($code))
                    $code = strtoupper(substr($name, 0, 2));

                $dupSubSub = DB::fetch(
                    "SELECT id FROM sub_subcategories WHERE subcategory_id = ? AND LOWER(TRIM(name)) = LOWER(TRIM(?)) AND status != 'deleted'",
                    [$subcatId, $name]
                );
                if ($dupSubSub) {
                    throw new Exception("Duplicate Error: Item Name '{$name}' already exists under the selected parent subcategory. Duplicates are not allowed.");
                }

                $hsn = $this->optionalHierarchyHsn($_POST['default_hsn'] ?? '');
                DB::query(
                    "INSERT INTO sub_subcategories (concern_id, subcategory_id, name, code, default_hsn, status, created_at)
                     VALUES (?, ?, ?, ?, ?, 'active', NOW())",
                    [$cid, $subcatId, $name, $code, $hsn]
                );
                $newId = (int) DB::lastInsertId();
                $msg = "Item Name '{$name}' created successfully.";
            } else {
                throw new Exception('Invalid category tier.');
            }

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => $msg,
                    'item' => [
                        'id' => $newId,
                        'name' => $name,
                        'code' => $code,
                        'tier' => $tier,
                        'category_id' => $catId,
                        'subcategory_id' => $subcatId,
                        'default_hsn' => $hsn,
                        'default_gst_rate' => $gst
                    ]
                ]);
                exit;
            }

            $this->flash('success', $msg);
        } catch (Exception $e) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit;
            }
            $this->flash('error', $e->getMessage());
        }

        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';
        $this->redirect($returnUrl);
    }

    /**
     * Quick-add Custom Product Attribute (e.g. Size, Color)
     */
    public function quickCreateAttribute(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $cid = Auth::concernId();
        $itemId = (int) ($_POST['purchase_bill_item_id'] ?? 0);
        if ($cid === null && Auth::isSuperAdmin()) {
            $requestedCid = (int) ($_POST['concern_id'] ?? 0);
            if ($requestedCid > 0) {
                $cid = $requestedCid;
            }
        }
        if ($cid === null && $itemId > 0) {
            $mappingItem = DB::fetch('SELECT concern_id FROM purchase_bill_items WHERE id = ?', [$itemId]);
            if ($mappingItem) {
                $cid = (int) $mappingItem['concern_id'];
            }
        }
        if (!$cid) {
            $cid = (int) (DB::fetchValue("SELECT id FROM concerns ORDER BY id ASC LIMIT 1") ?: 0);
        }
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
            (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
            (isset($_POST['is_ajax']) && $_POST['is_ajax'] == '1');
        if (!$cid || !DB::fetch('SELECT id FROM concerns WHERE id = ?', [$cid])) {
            $msg = 'Choose a concern in the attribute form, or select a specific concern from the top bar.';
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $msg]);
                exit;
            }
            $this->flash('error', $msg);
            $this->redirect($_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy');
            return;
        }

        $type = trim($_POST['attribute_type'] ?? '');
        if ($type === '__create_new__' || !empty($_POST['new_attribute_type'])) {
            $type = strtolower(trim($_POST['new_attribute_type'] ?? ''));
        }
        if (empty($type)) {
            $msg = 'Choose an existing attribute type or enter a new one.';
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $msg]);
                exit;
            }
            $this->flash('error', $msg);
            $this->redirect($_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy');
            return;
        }

        $val = trim($_POST['attribute_value'] ?? '');
        $name = trim($_POST['attribute_name'] ?? ucfirst($type));
        $values = array_values(array_filter(
            array_map('trim', preg_split('/[,;|]+/', $val)),
            static fn(string $value): bool => $value !== ''
        ));

        if (empty($values)) {
            $msg = 'Enter at least one attribute value.';
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $msg]);
                exit;
            }
            $this->flash('error', $msg);
            $this->redirect($_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy');
            return;
        }

        try {
            $existingAttrs = DB::fetchAll(
                'SELECT attribute_value FROM product_attributes WHERE LOWER(TRIM(attribute_type)) = LOWER(TRIM(?))',
                [$type]
            );
            $existingValues = [];
            foreach ($existingAttrs as $existingAttr) {
                foreach (preg_split('/[,;|]+/', (string) ($existingAttr['attribute_value'] ?? '')) as $existingValue) {
                    $existingValues[strtolower(trim($existingValue))] = true;
                }
            }

            $submittedValues = [];
            foreach ($values as $value) {
                $normalizedValue = strtolower($value);
                if (isset($existingValues[$normalizedValue]) || isset($submittedValues[$normalizedValue])) {
                    throw new Exception("Duplicate Error: Attribute value '{$value}' already exists under '" . ucfirst($type) . "'. Duplicates are not allowed.");
                }
                $submittedValues[$normalizedValue] = true;
            }

            DB::beginTransaction();
            $newIds = [];
            try {
                foreach ($values as $value) {
                    DB::query(
                        'INSERT INTO product_attributes (concern_id, attribute_type, attribute_name, attribute_value, sort_order)
                         VALUES (?, ?, ?, ?, (SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_attributes pa WHERE pa.concern_id = ?))',
                        [$cid, $type, $name, $value, $cid]
                    );
                    $newIds[] = (int) DB::lastInsertId();
                }
                DB::commit();
            } catch (Exception $e) {
                DB::rollBack();
                throw $e;
            }

            $msg = count($values) === 1
                ? "Attribute '{$values[0]}' for '" . ucfirst($type) . "' added successfully."
                : count($values) . " attributes for '" . ucfirst($type) . "' added successfully.";
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'id' => $newIds[0],
                    'ids' => $newIds,
                    'attribute_type' => $type,
                    'attribute_value' => $val,
                    'attribute_values' => $values,
                    'message' => $msg
                ]);
                exit;
            }
            $this->flash('success', $msg);
        } catch (Exception $e) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit;
            }
            $this->flash('error', 'Failed to add attribute: ' . $e->getMessage());
        }

        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';
        $this->redirect($returnUrl);
    }

    /**
     * Delete Category / Subcategory / Sub-Subcategory / Attribute
     */
    public static function ensureComplementarySchema(): void
    {
        static $ensured = false;
        if ($ensured || \App\Core\SchemaGuard::isReady('catalog_complementary_schema')) {
            $ensured = true;
            return;
        }
        $allChecked = true;
        foreach (['categories', 'subcategories', 'sub_subcategories', 'variants', 'product_attributes'] as $table) {
            try {
                $cols = array_column(DB::fetchAll("DESCRIBE {$table}"), 'Field');
                if (!in_array('is_complementary', $cols, true)) {
                    DB::query("ALTER TABLE {$table} ADD COLUMN is_complementary TINYINT(1) NOT NULL DEFAULT 0");
                }
                if ($table === 'product_attributes' && !in_array('complementary_values', $cols, true)) {
                    DB::query("ALTER TABLE product_attributes ADD COLUMN complementary_values TEXT NULL");
                }
            } catch (Exception $e) {
                $allChecked = false;
            }
        }
        if ($allChecked) {
            $ensured = true;
            \App\Core\SchemaGuard::markReady('catalog_complementary_schema');
        }
    }

    private function variantMatchesAttribute(array $variant, string $attrType, ?string $attrValue = null): bool
    {
        $typeKey = strtolower(trim($attrType));
        $targetVal = $attrValue !== null ? strtolower(trim($attrValue)) : null;
        $attrs = json_decode((string) ($variant['attributes'] ?? ''), true);
        $attrs = is_array($attrs) ? $attrs : [];

        $actualValues = [];
        if ($typeKey === 'size') {
            $sz = trim((string) ($variant['size'] ?? ''));
            if ($sz !== '') {
                $actualValues[] = $sz;
            }
        } elseif ($typeKey === 'color') {
            $col = trim((string) ($attrs['color'] ?? ''));
            if ($col !== '') {
                $actualValues[] = $col;
            }
        }
        $custom = $attrs['custom_attributes'] ?? [];
        if (is_array($custom)) {
            foreach ($custom as $ck => $cv) {
                if (strtolower(trim((string) $ck)) === $typeKey && trim((string) $cv) !== '') {
                    $actualValues[] = trim((string) $cv);
                }
            }
        }
        if (isset($attrs[$typeKey]) && !is_array($attrs[$typeKey]) && trim((string) $attrs[$typeKey]) !== '') {
            $actualValues[] = trim((string) $attrs[$typeKey]);
        }

        if (empty($actualValues)) {
            return false;
        }
        if ($targetVal === null) {
            return true;
        }
        foreach ($actualValues as $av) {
            if (strtolower(trim($av)) === $targetVal) {
                return true;
            }
        }
        return false;
    }

    public function toggleHierarchyComplementary(): void
    {
        $this->ensureSchema();
        self::ensureComplementarySchema();
        $this->validateCsrf();

        $type = trim((string) ($_POST['type'] ?? ''));
        $id = (int) ($_POST['id'] ?? 0);
        $isComplementary = ((int) ($_POST['is_complementary'] ?? 0) === 1) ? 1 : 0;
        $returnUrl = $_POST['return_url'] ?? '/m/product_adding?tab=hierarchy';
        $attrType = trim((string) ($_POST['attribute_type'] ?? ''));
        $attrValue = trim((string) ($_POST['attribute_value'] ?? ''));
        $userCid = Auth::concernId();

        if ($type === 'attribute_type') {
            if ($attrType === '') {
                $this->flash('error', 'Attribute type is required.');
                $this->redirect($returnUrl);
                return;
            }
            $attrRows = DB::fetchAll(
                "SELECT id, attribute_value FROM product_attributes WHERE LOWER(TRIM(attribute_type)) = LOWER(TRIM(?))"
                . ($userCid ? " AND (concern_id = ? OR concern_id = 1 OR concern_id IS NULL)" : ''),
                $userCid ? [$attrType, $userCid] : [$attrType]
            );
            foreach ($attrRows as $ar) {
                $vals = array_values(array_filter(array_map('trim', preg_split('/[,;|]+/', (string) ($ar['attribute_value'] ?? '')))));
                $compVals = $isComplementary ? $vals : [];
                DB::query(
                    "UPDATE product_attributes SET is_complementary = ?, complementary_values = ? WHERE id = ?",
                    [$isComplementary, json_encode($compVals), (int) $ar['id']]
                );
            }
            $allVariants = DB::fetchAll(
                "SELECT id, size, attributes FROM variants" . ($userCid ? " WHERE concern_id = ?" : ''),
                $userCid ? [$userCid] : []
            );
            $matchingIds = [];
            foreach ($allVariants as $v) {
                if ($this->variantMatchesAttribute($v, $attrType, null)) {
                    $matchingIds[] = (int) $v['id'];
                }
            }
            if (!empty($matchingIds)) {
                $ph = implode(',', array_fill(0, count($matchingIds), '?'));
                DB::query("UPDATE variants SET is_complementary = ? WHERE id IN ({$ph})", array_merge([$isComplementary], $matchingIds));
            }
            $stateLabel = $isComplementary ? 'Complementary (Billed Price ₹0.00)' : 'Regular Pricing';
            $this->flash('success', "Attribute '{$attrType}' and " . count($matchingIds) . " matching product(s) set to {$stateLabel}.");
            $this->redirect($returnUrl);
            return;
        }

        if ($type === 'attribute_value') {
            if ($id <= 0 || $attrType === '' || $attrValue === '') {
                $this->flash('error', 'Invalid attribute value complementary request.');
                $this->redirect($returnUrl);
                return;
            }
            $attrRow = DB::fetch("SELECT * FROM product_attributes WHERE id = ?", [$id]);
            if (!$attrRow) {
                $this->flash('error', 'Attribute not found.');
                $this->redirect($returnUrl);
                return;
            }
            $allVals = array_values(array_filter(array_map('trim', preg_split('/[,;|]+/', (string) ($attrRow['attribute_value'] ?? '')))));
            $compVals = json_decode((string) ($attrRow['complementary_values'] ?? ''), true);
            $compVals = is_array($compVals) ? $compVals : [];
            if (!empty($attrRow['is_complementary']) && empty($compVals)) {
                $compVals = $allVals;
            }
            $compVals = array_values(array_filter($compVals, static fn($v) => strcasecmp(trim((string) $v), $attrValue) !== 0));
            if ($isComplementary) {
                $compVals[] = $attrValue;
            }
            $allMarked = !empty($allVals) && count(array_filter($allVals, static function ($v) use ($compVals) {
                foreach ($compVals as $cv) {
                    if (strcasecmp(trim((string) $cv), trim((string) $v)) === 0) {
                        return true;
                    }
                }
                return false;
            })) === count($allVals);

            DB::query(
                "UPDATE product_attributes SET is_complementary = ?, complementary_values = ? WHERE id = ?",
                [$allMarked ? 1 : 0, json_encode($compVals), $id]
            );

            $allVariants = DB::fetchAll(
                "SELECT id, size, attributes FROM variants" . ($userCid ? " WHERE concern_id = ?" : ''),
                $userCid ? [$userCid] : []
            );
            $matchingIds = [];
            foreach ($allVariants as $v) {
                if ($this->variantMatchesAttribute($v, $attrType, $attrValue)) {
                    $matchingIds[] = (int) $v['id'];
                }
            }
            if (!empty($matchingIds)) {
                $ph = implode(',', array_fill(0, count($matchingIds), '?'));
                DB::query("UPDATE variants SET is_complementary = ? WHERE id IN ({$ph})", array_merge([$isComplementary], $matchingIds));
            }
            $stateLabel = $isComplementary ? 'Complementary (Billed Price ₹0.00)' : 'Regular Pricing';
            $this->flash('success', "{$attrType} '{$attrValue}' and " . count($matchingIds) . " matching product(s) set to {$stateLabel}.");
            $this->redirect($returnUrl);
            return;
        }

        $tableMap = [
            'category' => ['table' => 'categories', 'var_col' => 'category_id', 'label' => 'Main Category'],
            'subcategory' => ['table' => 'subcategories', 'var_col' => 'subcategory_id', 'label' => 'Subcategory'],
            'subsubcategory' => ['table' => 'sub_subcategories', 'var_col' => 'sub_sub_category_id', 'label' => 'Item Name'],
        ];

        if ($id <= 0 || !isset($tableMap[$type])) {
            $this->flash('error', 'Invalid hierarchy complementary request.');
            $this->redirect($returnUrl);
            return;
        }

        $cfg = $tableMap[$type];
        $row = DB::fetch("SELECT id, name FROM {$cfg['table']} WHERE id = ?", [$id]);
        if (!$row) {
            $this->flash('error', "{$cfg['label']} not found.");
            $this->redirect($returnUrl);
            return;
        }

        DB::query("UPDATE {$cfg['table']} SET is_complementary = ? WHERE id = ?", [$isComplementary, $id]);
        DB::query("UPDATE variants SET is_complementary = ? WHERE {$cfg['var_col']} = ?", [$isComplementary, $id]);
        DB::query(
            "UPDATE variants v
             JOIN catalogs c ON c.id = v.catalog_id
             SET v.is_complementary = ?
             WHERE c.{$cfg['var_col']} = ?",
            [$isComplementary, $id]
        );

        $stateLabel = $isComplementary ? 'Complementary (Billed Price ₹0.00)' : 'Regular Pricing';
        $this->flash('success', "{$cfg['label']} '{$row['name']}' and its products set to {$stateLabel}.");
        $this->redirect($returnUrl);
    }

    private function optionalHierarchyHsn($value): ?string
    {
        if (!is_string($value) || !preg_match('/^(?:[0-9]{4}(?:[0-9]{2}){0,2})?$/D', trim($value))) {
            throw new Exception('Enter a 4, 6 or 8 digit HSN code, or leave it blank.');
        }
        return trim($value) === '' ? null : trim($value);
    }

    public function updateHierarchy(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $userCid = Auth::concernId();

        $tier = trim((string) ($_POST['tier'] ?? ''));
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $returnUrl = trim((string) ($_POST['return_url'] ?? '')) ?: '/production/catalog-mapping?tab=hierarchy';

        if ($id <= 0 || $name === '' || !in_array($tier, ['category', 'subcategory', 'subsubcategory'], true)) {
            $this->flash('error', 'Valid tier, ID, and name are required.');
            $this->redirect($returnUrl);
            return;
        }

        try {
            if ($tier === 'category') {
                $existing = DB::fetch('SELECT * FROM categories WHERE id = ?', [$id]);
                if (!$existing || ($userCid !== null && !Auth::isSuperAdmin() && (int) $existing['concern_id'] !== $userCid)) {
                    throw new Exception('Main Category not found or unauthorized.');
                }
                $rowCid = (int) $existing['concern_id'];
                $hsn = trim((string) ($_POST['default_hsn'] ?? ''));
                $gstInput = trim((string) ($_POST['default_gst_rate'] ?? ''));
                $gst = $gstInput === '' ? null : (is_numeric($gstInput) ? (float) $gstInput : -1.0);
                if (($hsn !== '' && !preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsn)) || ($gst !== null && ($gst < 0 || $gst > 100))) {
                    throw new Exception('Enter a valid HSN code and GST rate, or leave these optional defaults blank.');
                }
                if ($code === '') {
                    $code = strtoupper(substr($name, 0, 2));
                }
                $dup = DB::fetch(
                    'SELECT id, name, code FROM categories WHERE id != ? AND LOWER(name) = LOWER(?) LIMIT 1',
                    [$id, $name]
                );
                if ($dup) {
                    throw new Exception("Duplicate Category: '{$dup['name']}' [{$dup['code']}] already exists.");
                }
                DB::query(
                    'UPDATE categories SET name = ?, code = ?, default_hsn = ?, default_gst_rate = ? WHERE id = ?',
                    [$name, $code, $hsn ?: null, $gst, $id]
                );
                $this->flash('success', "Main Category '{$name}' updated successfully.");
            } elseif ($tier === 'subcategory') {
                $existing = DB::fetch('SELECT * FROM subcategories WHERE id = ?', [$id]);
                if (!$existing || ($userCid !== null && !Auth::isSuperAdmin() && (int) $existing['concern_id'] !== $userCid)) {
                    throw new Exception('Subcategory not found or unauthorized.');
                }
                $rowCid = (int) $existing['concern_id'];
                $catId = (int) ($_POST['category_id'] ?? $existing['category_id']);
                $parentCat = DB::fetch('SELECT id FROM categories WHERE id = ?', [$catId]);
                if (!$parentCat) {
                    throw new Exception('Selected parent Main Category is invalid.');
                }
                if ($code === '') {
                    $code = strtoupper(substr($name, 0, 3));
                }
                $dup = DB::fetch(
                    'SELECT id, name, code FROM subcategories WHERE category_id = ? AND id != ? AND LOWER(name) = LOWER(?) LIMIT 1',
                    [$catId, $id, $name]
                );
                if ($dup) {
                    throw new Exception("Duplicate Subcategory: '{$dup['name']}' [{$dup['code']}] already exists under this category.");
                }
                DB::query(
                    'UPDATE subcategories SET category_id = ?, name = ?, code = ?, default_hsn = ? WHERE id = ?',
                    [$catId, $name, $code, $this->optionalHierarchyHsn($_POST['default_hsn'] ?? $existing['default_hsn'] ?? ''), $id]
                );
                $this->flash('success', "Subcategory '{$name}' updated successfully.");
            } else {
                $existing = DB::fetch('SELECT * FROM sub_subcategories WHERE id = ?', [$id]);
                if (!$existing || ($userCid !== null && (int)$existing['concern_id'] !== $userCid)) {
                    throw new Exception('Item Name not found or unauthorized.');
                }
                $rowCid = (int)$existing['concern_id'];
                $subcatId = (int)($_POST['subcategory_id'] ?? $existing['subcategory_id']);
                $parentSub = DB::fetch('SELECT id FROM subcategories WHERE id = ?', [$subcatId]);
                if (!$parentSub) {
                    throw new Exception('Selected parent Subcategory is invalid.');
                }
                if ($code === '') {
                    $code = strtoupper(substr($name, 0, 2));
                }
                $dup = DB::fetch(
                    'SELECT id, name FROM sub_subcategories WHERE subcategory_id = ? AND id != ? AND LOWER(name) = LOWER(?) LIMIT 1',
                    [$subcatId, $id, $name]
                );
                if ($dup) {
                    throw new Exception("Duplicate Item Name: '{$dup['name']}' already exists under this subcategory.");
                }
                DB::query(
                    'UPDATE sub_subcategories SET subcategory_id = ?, name = ?, code = ?, default_hsn = ? WHERE id = ?',
                    [$subcatId, $name, $code, $this->optionalHierarchyHsn($_POST['default_hsn'] ?? $existing['default_hsn'] ?? ''), $id]
                );
                $this->flash('success', "Item Name '{$name}' updated successfully.");
            }
        } catch (\Throwable $e) {
            $this->flash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function deleteHierarchy(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $cid = Auth::concernId() ?: 1;

        $type = $_POST['type'] ?? '';  // 'category', 'subcategory', 'subsubcategory', 'attribute'
        $id = (int) ($_POST['id'] ?? 0);
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';

        if (!$id || empty($type)) {
            $this->flash('error', 'Invalid delete request.');
            $this->redirect($returnUrl);
            return;
        }

        try {
            if ($type === 'category') {
                $subCount = (int) DB::fetchValue('SELECT COUNT(*) FROM subcategories WHERE category_id = ?', [$id]);
                if ($subCount > 0) {
                    throw new Exception("Cannot delete Main Category: It is currently associated with {$subCount} subcategory(ies). Delete or reassign them first.");
                }
                $usedCatalogs = (int) DB::fetchValue('SELECT COUNT(*) FROM catalogs WHERE category_id = ?', [$id]);
                $usedVariants = (int) DB::fetchValue('SELECT COUNT(*) FROM variants WHERE category_id = ?', [$id]);
                $usedRolls = (int) DB::fetchValue('SELECT COUNT(*) FROM program_rolls WHERE category_id = ?', [$id]);
                if ($usedCatalogs > 0 || $usedVariants > 0 || $usedRolls > 0) {
                    throw new Exception('Cannot delete Main Category: It is currently linked to existing products, variants, or production rolls.');
                }
                DB::query('DELETE FROM categories WHERE id = ?', [$id]);
                $this->flash('success', 'Main Category was deleted successfully.');
            } elseif ($type === 'subcategory') {
                $itemCount = (int) DB::fetchValue('SELECT COUNT(*) FROM sub_subcategories WHERE subcategory_id = ?', [$id]);
                if ($itemCount > 0) {
                    throw new Exception("Cannot delete Subcategory: It is currently associated with {$itemCount} item name(s). Delete or reassign them first.");
                }
                $usedCatalogs = (int) DB::fetchValue('SELECT COUNT(*) FROM catalogs WHERE subcategory_id = ?', [$id]);
                $usedVariants = (int) DB::fetchValue('SELECT COUNT(*) FROM variants WHERE subcategory_id = ?', [$id]);
                $usedRolls = (int) DB::fetchValue('SELECT COUNT(*) FROM program_rolls WHERE subcategory_id = ?', [$id]);
                if ($usedCatalogs > 0 || $usedVariants > 0 || $usedRolls > 0) {
                    throw new Exception('Cannot delete Subcategory: It is currently linked to existing products, variants, or production rolls.');
                }
                DB::query('DELETE FROM subcategories WHERE id = ?', [$id]);
                $this->flash('success', 'Subcategory was deleted successfully.');
            } elseif ($type === 'subsubcategory') {
                $usedCatalogs = (int) DB::fetchValue('SELECT COUNT(*) FROM catalogs WHERE sub_sub_category_id = ?', [$id]);
                $usedVariants = (int) DB::fetchValue('SELECT COUNT(*) FROM variants WHERE sub_sub_category_id = ?', [$id]);
                $usedRolls = (int) DB::fetchValue('SELECT COUNT(*) FROM program_rolls WHERE sub_sub_category_id = ?', [$id]);
                if ($usedCatalogs > 0 || $usedVariants > 0 || $usedRolls > 0) {
                    throw new Exception('Cannot delete Item Name: It is currently linked to existing products, variants, or production rolls.');
                }
                DB::query('DELETE FROM sub_subcategories WHERE id = ?', [$id]);
                $this->flash('success', 'Item Name was deleted successfully.');
            } elseif ($type === 'attribute') {
                $subVal = trim($_POST['value'] ?? '');
                $attr = DB::fetch('SELECT * FROM product_attributes WHERE id = ?', [$id]);
                if (!$attr) {
                    throw new Exception('Attribute not found.');
                }
                $attrType = trim((string) ($attr['attribute_type'] ?? ''));
                $targetVal = $subVal !== '' ? $subVal : trim((string) ($attr['attribute_value'] ?? ''));

                if ($targetVal !== '') {
                    $attrTypeLower = strtolower($attrType);
                    $targetLower = strtolower($targetVal);
                    $isUsed = false;

                    try {
                        $vaUsed = (int) DB::fetchValue(
                            'SELECT COUNT(*) FROM variant_attributes WHERE LOWER(TRIM(attribute_type)) = ? AND LOWER(TRIM(attribute_value)) = ?',
                            [$attrTypeLower, $targetLower]
                        );
                        if ($vaUsed > 0) {
                            $isUsed = true;
                        }
                    } catch (\Throwable $e) {}

                    if (!$isUsed && $attrTypeLower === 'size') {
                        if ((int) DB::fetchValue('SELECT COUNT(*) FROM variants WHERE LOWER(TRIM(COALESCE(size, ""))) = ?', [$targetLower]) > 0) {
                            $isUsed = true;
                        }
                    }
                    if (!$isUsed && $attrTypeLower === 'color') {
                        $variantsWithColor = DB::fetchAll("SELECT attributes FROM variants WHERE attributes IS NOT NULL AND attributes != ''");
                        foreach ($variantsWithColor as $vw) {
                            $dec = json_decode((string) ($vw['attributes'] ?? ''), true);
                            if (is_array($dec) && strtolower(trim((string) ($dec['color'] ?? ''))) === $targetLower) {
                                $isUsed = true;
                                break;
                            }
                        }
                        if (!$isUsed && (int) DB::fetchValue('SELECT COUNT(*) FROM purchase_bill_items WHERE LOWER(TRIM(COALESCE(color, ""))) = ?', [$targetLower]) > 0) {
                            $isUsed = true;
                        }
                    }
                    if (!$isUsed && !in_array($attrTypeLower, ['size', 'color'], true)) {
                        $variantsWithAttr = DB::fetchAll("SELECT attributes FROM variants WHERE attributes IS NOT NULL AND attributes != ''");
                        foreach ($variantsWithAttr as $vw) {
                            $dec = json_decode((string) ($vw['attributes'] ?? ''), true);
                            if (!is_array($dec)) continue;
                            $custom = is_array($dec['custom_attributes'] ?? null) ? $dec['custom_attributes'] : [];
                            foreach (array_merge($dec, $custom) as $ak => $av) {
                                if (strtolower(trim((string) $ak)) === $attrTypeLower && is_scalar($av) && strtolower(trim((string) $av)) === $targetLower) {
                                    $isUsed = true;
                                    break 2;
                                }
                            }
                        }
                    }

                    if ($isUsed) {
                        throw new Exception("Cannot delete attribute '{$targetVal}': It is currently used by existing product variants or items.");
                    }
                }

                if ($subVal !== '' && (str_contains($attr['attribute_value'], ',') || str_contains($attr['attribute_value'], ';'))) {
                    $parts = preg_split('/[,;|]+/', (string) $attr['attribute_value']);
                    $remaining = array_values(array_filter($parts, fn($p) => strtolower(trim($p)) !== strtolower($subVal)));
                    if (empty($remaining)) {
                        DB::query('DELETE FROM product_attributes WHERE id = ?', [$id]);
                    } else {
                        DB::query('UPDATE product_attributes SET attribute_value = ? WHERE id = ?', [implode(',', $remaining), $id]);
                    }
                } else {
                    DB::query('DELETE FROM product_attributes WHERE id = ?', [$id]);
                }
                $this->flash('success', 'Attribute was deleted successfully.');
            } elseif ($type === 'hsn') {
                $hsn = DB::fetch('SELECT * FROM hsn_masters WHERE id = ?', [$id]);
                if (!$hsn) {
                    throw new Exception('HSN record not found.');
                }
                if (!Auth::isSuperAdmin()) {
                    $userCid = Auth::concernId();
                    if ($hsn['concern_id'] === null) {
                        throw new Exception('Only Super Admin can delete Global HSN codes.');
                    }
                    if ((int) $hsn['concern_id'] !== (int) $userCid) {
                        throw new Exception('Unauthorized to delete HSN code belonging to another concern.');
                    }
                }
                $code = $hsn['hsn_code'];
                $catalogCount = (int) DB::fetchValue('SELECT COUNT(*) FROM catalogs WHERE hsn_code = ?', [$code]);
                $categoryCount = (int) DB::fetchValue('SELECT (SELECT COUNT(*) FROM categories WHERE default_hsn = ?) + (SELECT COUNT(*) FROM subcategories WHERE default_hsn = ?) + (SELECT COUNT(*) FROM sub_subcategories WHERE default_hsn = ?)', [$code, $code, $code]);
                if ($catalogCount > 0 || $categoryCount > 0) {
                    DB::query('UPDATE hsn_masters SET is_active = 0 WHERE id = ?', [$id]);
                    $this->flash('success', "HSN Code '{$code}' is currently linked and was deactivated rather than deleted.");
                } else {
                    DB::query('DELETE FROM hsn_masters WHERE id = ?', [$id]);
                    $this->flash('success', "HSN Code '{$code}' was deleted successfully.");
                }
            } else {
                throw new Exception('Unknown hierarchy type.');
            }
        } catch (Exception $e) {
            $this->flash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    /**
     * AJAX endpoint returning JSON details of a finished good item
     */
    public function apiItemDetails(): void
    {
        header('Content-Type: application/json');
        $this->ensureSchema();
        $cid = Auth::concernId();
        $id = (int) ($_GET['id'] ?? 0);

        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID.']);
            exit;
        }

        $sql = 'SELECT pbi.*, pb.bill_no, pb.bill_date, s.name AS supplier_name,
                       c.name AS catalog_name, c.style_code, c.hierarchy_path, c.sizes
                FROM purchase_bill_items pbi
                JOIN purchase_bills pb ON pbi.purchase_bill_id = pb.id
                LEFT JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN catalogs c ON pbi.catalog_id = c.id
                WHERE pbi.id = ?' . ($cid ? ' AND pbi.concern_id = ?' : '');
        $item = DB::fetch($sql, $cid ? [$id, $cid] : [$id]);

        if (!$item) {
            echo json_encode(['success' => false, 'message' => 'Item not found.']);
            exit;
        }

        echo json_encode(['success' => true, 'item' => $item]);
        exit;
    }

    /**
     * Create HSN master code
     */
    public function createHsn(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';
        if (!Auth::can('catalog_mapping', 'add') && !Auth::can('product_adding', 'add') && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized to add HSN codes.');
            $this->redirect($returnUrl);
            return;
        }

        $codeType = 'HSN';

        $hsnCode = trim($_POST['hsn_code'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $rawGst = trim($_POST['gst_rate'] ?? '');
        $gstRate = $rawGst !== '' ? (float) $rawGst : null;
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';

        if (!preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsnCode)) {
            $this->flash('error', 'HSN code must contain only digits and be 4, 6, or 8 digits.');
            $this->redirect($returnUrl);
            return;
        }
        if ($rawGst === '') {
            $this->flash('error', 'GST percentage is required and must be between 0.00 and 100.00.');
            $this->redirect($returnUrl);
            return;
        }
        if ($rawGst !== '' && (!is_numeric($rawGst) || !is_finite((float) $rawGst) || (float) $rawGst < 0 || (float) $rawGst > 100)) {
            $this->flash('error', 'GST percentage must be between 0.00 and 100.00.');
            $this->redirect($returnUrl);
            return;
        }

        // Scope determination
        $concernId = null;
        if (Auth::isSuperAdmin()) {
            $scope = trim($_POST['scope'] ?? 'global');
            if ($scope === 'concern') {
                $concernId = !empty($_POST['concern_id']) ? (int) $_POST['concern_id'] : (Auth::concernId() ?: null);
            } else {
                $concernId = null;  // Global
            }
        } else {
            $concernId = Auth::concernId();
        }

        try {
            // Check duplicate
            $existing = DB::fetch(
                'SELECT id, is_active FROM hsn_masters WHERE hsn_code = ? AND code_type = ? ORDER BY is_active DESC, id ASC LIMIT 1',
                [$hsnCode, $codeType]
            );

            if ($existing) {
                if ((int) $existing['is_active'] === 1) {
                    throw new Exception("The {$codeType} code '{$hsnCode}' already exists in HSN Master.");
                } else {
                    // Reactivate and update
                    DB::query('UPDATE hsn_masters SET is_active = 1, description = ?, category = ?, gst_rate = ? WHERE id = ?', [
                        $description ?: null,
                        $category ?: null,
                        $gstRate,
                        $existing['id']
                    ]);
                    $this->flash('success', "{$codeType} code '{$hsnCode}' reactivated and updated successfully.");
                    $this->redirect($returnUrl);
                    return;
                }
            }

            DB::query('INSERT INTO hsn_masters (concern_id, code_type, hsn_code, description, category, gst_rate, rate_note, is_active)
                       VALUES (?, ?, ?, ?, ?, ?, NULL, 1)', [
                $concernId,
                $codeType,
                $hsnCode,
                $description ?: null,
                $category ?: null,
                $gstRate
            ]);

            $this->flash('success', "{$codeType} Code '{$hsnCode}' created successfully.");
        } catch (Exception $e) {
            $this->flash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    /**
     * Update HSN master code
     */
    public function updateHsn(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';
        if (!Auth::can('catalog_mapping', 'edit') && !Auth::can('product_adding', 'edit') && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized to edit HSN codes.');
            $this->redirect($returnUrl);
            return;
        }

        $id = (int) ($_POST['id'] ?? 0);
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';

        if (!$id) {
            $this->flash('error', 'Invalid HSN ID.');
            $this->redirect($returnUrl);
            return;
        }

        $hsn = DB::fetch('SELECT * FROM hsn_masters WHERE id = ?', [$id]);
        if (!$hsn) {
            $this->flash('error', 'HSN record not found.');
            $this->redirect($returnUrl);
            return;
        }

        // Access check for concern-scoped users
        if (!Auth::isSuperAdmin()) {
            $userCid = Auth::concernId();
            if ($hsn['concern_id'] === null) {
                $this->flash('error', 'Only Super Admin can edit Global HSN codes.');
                $this->redirect($returnUrl);
                return;
            }
            if ((int) $hsn['concern_id'] !== (int) $userCid) {
                $this->flash('error', 'Unauthorized to edit HSN codes belonging to another concern.');
                $this->redirect($returnUrl);
                return;
            }
        }

        $codeType = 'HSN';
        $hsnCode = trim($_POST['hsn_code'] ?? $hsn['hsn_code']);
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $rawGst = trim($_POST['gst_rate'] ?? '');
        $gstRate = $rawGst !== '' ? (float) $rawGst : null;
        $isActive = isset($_POST['is_active']) ? (int) $_POST['is_active'] : 1;

        if (!preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsnCode)) {
            $this->flash('error', 'HSN code must contain only digits and be 4, 6, or 8 digits.');
            $this->redirect($returnUrl);
            return;
        }
        if ($rawGst !== '' && (!is_numeric($rawGst) || !is_finite((float) $rawGst) || (float) $rawGst < 0 || (float) $rawGst > 100)) {
            $this->flash('error', 'GST percentage must be between 0.00 and 100.00.');
            $this->redirect($returnUrl);
            return;
        }

        // Scope check / update if super admin
        $concernId = $hsn['concern_id'];
        if (Auth::isSuperAdmin() && isset($_POST['scope'])) {
            $scope = trim($_POST['scope']);
            if ($scope === 'global') {
                $concernId = null;
            } elseif ($scope === 'concern') {
                $concernId = !empty($_POST['concern_id']) ? (int) $_POST['concern_id'] : (Auth::concernId() ?: null);
            }
        }

        try {
            // Check duplicate code if code, type or scope changed
            $dupSql = 'SELECT id FROM hsn_masters WHERE hsn_code = ? AND code_type = ? AND id != ? AND '
                . ($concernId === null ? 'concern_id IS NULL' : 'concern_id = ?');
            $dupParams = $concernId === null ? [$hsnCode, $codeType, $id] : [$hsnCode, $codeType, $id, $concernId];
            $existing = DB::fetch($dupSql, $dupParams);
            if ($existing) {
                throw new Exception("Another {$codeType} record with code '{$hsnCode}' already exists for this scope.");
            }

            DB::query('UPDATE hsn_masters 
                       SET concern_id = ?, code_type = ?, hsn_code = ?, description = ?, category = ?, gst_rate = ?, is_active = ?
                       WHERE id = ?', [
                $concernId,
                $codeType,
                $hsnCode,
                $description ?: null,
                $category ?: null,
                $gstRate,
                $isActive,
                $id
            ]);

            $this->flash('success', "{$codeType} Code '{$hsnCode}' updated successfully.");
        } catch (Exception $e) {
            $this->flash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    /**
     * Delete or deactivate an HSN master code.
     */
    public function deleteHsn(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';
        if (!Auth::can('catalog_mapping', 'delete') && !Auth::can('product_adding', 'delete') && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized to delete HSN codes.');
            $this->redirect($returnUrl);
            return;
        }

        $id = (int) ($_POST['id'] ?? 0);
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';

        if (!$id) {
            $this->flash('error', 'Invalid HSN ID.');
            $this->redirect($returnUrl);
            return;
        }

        $hsn = DB::fetch('SELECT * FROM hsn_masters WHERE id = ?', [$id]);
        if (!$hsn) {
            $this->flash('error', 'HSN record not found.');
            $this->redirect($returnUrl);
            return;
        }

        if (!Auth::isSuperAdmin()) {
            $userCid = Auth::concernId();
            if ($hsn['concern_id'] === null) {
                $this->flash('error', 'Only Super Admin can delete Global HSN codes.');
                $this->redirect($returnUrl);
                return;
            }
            if ((int) $hsn['concern_id'] !== (int) $userCid) {
                $this->flash('error', 'Unauthorized to delete HSN code belonging to another concern.');
                $this->redirect($returnUrl);
                return;
            }
        }

        try {
            $code = $hsn['hsn_code'];
            $catalogCount = (int) DB::fetchValue('SELECT COUNT(*) FROM catalogs WHERE hsn_code = ?', [$code]);
            $categoryCount = (int) DB::fetchValue('SELECT COUNT(*) FROM categories WHERE default_hsn = ?', [$code]);

            if ($catalogCount > 0 || $categoryCount > 0) {
                DB::query('UPDATE hsn_masters SET is_active = 0 WHERE id = ?', [$id]);
                $refs = [];
                if ($catalogCount > 0)
                    $refs[] = "{$catalogCount} catalog style(s)";
                if ($categoryCount > 0)
                    $refs[] = "{$categoryCount} category(ies)";
                $this->flash('success', "HSN Code '{$code}' is currently referenced by " . implode(' and ', $refs) . '. It has been deactivated rather than deleted.');
            } else {
                DB::query('DELETE FROM hsn_masters WHERE id = ?', [$id]);
                $this->flash('success', "HSN Code '{$code}' deleted successfully.");
            }
        } catch (Exception $e) {
            $this->flash('error', $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function deleteVariant(): void
    {
        $this->ensureSchema();
        $this->validateCsrf();
        $returnUrl = $_POST['return_url'] ?? '/production/catalog-mapping?tab=hierarchy';
        if (!Auth::can('catalog_mapping', 'delete') && !Auth::can('product_adding', 'delete') && !Auth::isSuperAdmin()) {
            $this->flash('error', 'Unauthorized to delete Variant IDs.');
            $this->redirect($returnUrl);
            return;
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            $this->flash('error', 'Invalid Variant ID.');
            $this->redirect($returnUrl);
            return;
        }

        $variant = DB::fetch('SELECT id, concern_id, product_code, name FROM variants WHERE id = ?', [$id]);
        if (!$variant) {
            $this->flash('error', 'Variant ID not found.');
            $this->redirect($returnUrl);
            return;
        }

        if (!Auth::isSuperAdmin()) {
            $userCid = (int) Auth::concernId();
            if ((int) ($variant['concern_id'] ?? 0) !== $userCid) {
                $this->flash('error', 'Unauthorized to delete a Variant ID belonging to another concern.');
                $this->redirect($returnUrl);
                return;
            }
        }

        $code = trim((string) ($variant['product_code'] ?? ''));
        $label = $code !== '' ? "#{$id} ({$code})" : "#{$id}";

        try {
            $stockQty = (float) DB::fetchValue('SELECT COALESCE(SUM(qty), 0) FROM stocks WHERE variant_id = ?', [$id]);
            if ($stockQty > 0) {
                $this->flash('error', "Variant ID {$label} cannot be deleted because it has live stock (" . number_format($stockQty, 0) . ' pcs).');
                $this->redirect($returnUrl);
                return;
            }

            $refChecks = [
                'purchase bills' => ['SELECT COUNT(*) FROM purchase_bill_items WHERE variant_id = ?', [$id]],
                'sales invoices' => ['SELECT COUNT(*) FROM sales_invoice_items WHERE variant_id = ?', [$id]],
                'production batches' => ['SELECT COUNT(*) FROM batches WHERE variant_id = ?', [$id]],
                'batch items' => ['SELECT COUNT(*) FROM batch_items WHERE variant_id = ?', [$id]],
                'inward records' => ['SELECT COUNT(*) FROM inward_items WHERE variant_id = ?', [$id]],
                'outward records' => ['SELECT COUNT(*) FROM outward_items WHERE variant_id = ?', [$id]],
                'damages' => ['SELECT COUNT(*) FROM damages WHERE variant_id = ? OR replacement_variant_id = ?', [$id, $id]],
                'purchase damages' => ['SELECT COUNT(*) FROM purchase_damages WHERE variant_id = ?', [$id]],
                'QC inspections' => ['SELECT COUNT(*) FROM qc_inspections WHERE variant_id = ?', [$id]],
                'returns & exchanges' => ['SELECT COUNT(*) FROM returns_exchanges WHERE returned_variant_id = ? OR exchange_variant_id = ?', [$id, $id]],
                'production returns' => ['SELECT COUNT(*) FROM production_return_items WHERE variant_id = ?', [$id]],
                'production return exchanges' => ['SELECT COUNT(*) FROM production_return_exchange_items WHERE variant_id = ?', [$id]],
                'stock requests' => ['SELECT COUNT(*) FROM production_stock_request_items WHERE variant_id = ?', [$id]],
                'customer requests' => ['SELECT COUNT(*) FROM customer_requests WHERE variant_id = ?', [$id]],
            ];
            $usedIn = [];
            foreach ($refChecks as $refLabel => [$sql, $params]) {
                if ((int) DB::fetchValue($sql, $params) > 0) {
                    $usedIn[] = $refLabel;
                }
            }
            if (!empty($usedIn)) {
                $this->flash('error', "Variant ID {$label} cannot be deleted because it is referenced in: " . implode(', ', $usedIn) . '.');
                $this->redirect($returnUrl);
                return;
            }

            DB::query('DELETE FROM variants WHERE id = ?', [$id]);
            $this->flash('success', "Variant ID {$label} deleted successfully.");
        } catch (Exception $e) {
            $this->flash('error', "Unable to delete Variant ID {$label}: " . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function updateLowStockAlertThreshold(): void
    {
        \App\Core\ModuleGuard::enforce('catalog_mapping', 'edit');
        \App\Core\Csrf::verify($_POST['csrf_token'] ?? '');

        $cid = (int) ($_POST['concern_id'] ?? Auth::concernId() ?? 0);
        $threshold = max(1, (int) ($_POST['low_stock_threshold'] ?? 5));
        $key = $cid > 0 ? ('low_stock_alert_threshold_concern_' . $cid) : 'low_stock_alert_threshold';

        $existing = DB::fetch("SELECT id FROM settings WHERE setting_key = ? LIMIT 1", [$key]);
        if ($existing) {
            DB::query("UPDATE settings SET setting_value = ? WHERE id = ?", [(string) $threshold, (int) $existing['id']]);
        } else {
            DB::query(
                "INSERT INTO settings (setting_group, setting_key, setting_value) VALUES ('inventory', ?, ?)",
                [$key, (string) $threshold]
            );
        }

        $this->flash('success', "Low stock alert threshold updated to {$threshold} units.");
        $this->redirect('/production/catalog-mapping' . ($cid > 0 ? '?stock_alert_concern_id=' . $cid : ''));
    }

    public function updateExpiryAlertDays(): void
    {
        \App\Core\ModuleGuard::enforce('catalog_mapping', 'edit');
        \App\Core\Csrf::verify($_POST['csrf_token'] ?? '');

        $cid = (int) ($_POST['concern_id'] ?? Auth::concernId() ?? 0);
        $days = max(0, (int) ($_POST['expiry_alert_days'] ?? 30));
        $key = $cid > 0 ? ('expiry_alert_days_concern_' . $cid) : 'expiry_alert_days';

        $existing = DB::fetch("SELECT id FROM settings WHERE setting_key = ? LIMIT 1", [$key]);
        if ($existing) {
            DB::query("UPDATE settings SET setting_value = ? WHERE id = ?", [(string) $days, (int) $existing['id']]);
        } else {
            DB::query(
                "INSERT INTO settings (setting_group, setting_key, setting_value) VALUES ('inventory', ?, ?)",
                [$key, (string) $days]
            );
        }

        $this->flash('success', "Stock expiry alert window updated to {$days} days.");
        $this->redirect('/production/catalog-mapping' . ($cid > 0 ? '?stock_alert_concern_id=' . $cid : ''));
    }

    /**
     * Export Catalog Management data (Variants + unmapped 3-Tier Hierarchy items)
     * in Excel, PDF, CSV, or JSON preview format.
     */
    public function exportCatalog(): void
    {
        \App\Core\ModuleGuard::enforce('catalog_mapping', 'export');
        $this->ensureSchema();

        $cid = Auth::concernId();
        $format = strtolower(trim((string)($_GET['format'] ?? 'excel')));
        $scope = strtolower(trim((string)($_GET['scope'] ?? 'all')));
        if (!in_array($scope, ['all', 'categories', 'subcategories', 'items', 'attributes', 'hsn', 'variants'], true)) {
            $scope = 'all';
        }
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;
        $search = strtolower(trim((string)($_GET['search'] ?? $_GET['q'] ?? '')));

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);
        $startDate = $dateScope['start_date'] ?? null;
        $endDate = $dateScope['end_date'] ?? null;

        // Build HSN -> GST Rate lookup from active HSN masters
        $hsnRows = DB::fetchAll(
            "SELECT hsn_code, gst_rate FROM hsn_masters WHERE is_active = 1 AND code_type = 'HSN' ORDER BY concern_id IS NULL DESC, id ASC"
        );
        $hsnGstMap = [];
        foreach ($hsnRows as $hr) {
            $codeKey = strtoupper(trim((string)($hr['hsn_code'] ?? '')));
            if ($codeKey !== '' && !isset($hsnGstMap[$codeKey]) && $hr['gst_rate'] !== null && $hr['gst_rate'] !== '') {
                $hsnGstMap[$codeKey] = (float)$hr['gst_rate'];
            }
        }

        if ($scope !== 'all' && $scope !== 'variants') {
            $this->exportCatalogIndividualScope($scope, $format, $dateScope, $search, $hsnGstMap);
            return;
        }

        // 1. Load Variant ID Details (includes 3-tier hierarchy, HSN/GST, attributes, price, stock)
        $variantDetails = \App\Services\VariantService::getVariantDetailsList($cid);

        $headers = [
            'Record Type',
            'Variant ID / QR',
            'Product Code',
            'Product Name',
            'Brand',
            'Main Category',
            'Subcategory',
            'Item Name (Tier-3)',
            'HSN Code',
            'GST Rate (%)',
            'Size & Attributes',
            'Selling Price (₹)',
            'Stock Qty',
            'Purchase / Created Date',
            'Expiry Date',
            'Status',
            'Concern',
        ];

        $rows = [];
        $mappedHierarchies = [];
        $totalStock = 0;
        $variantCount = 0;
        $hierarchyOnlyCount = 0;

        foreach ($variantDetails as $v) {
            $rowDate = !empty($v['creation_date'])
                ? substr((string)$v['creation_date'], 0, 10)
                : (!empty($v['created_at']) ? substr((string)$v['created_at'], 0, 10) : null);

            if ($startDate && $endDate) {
                if (!$rowDate || $rowDate < $startDate || $rowDate > $endDate) {
                    continue;
                }
            }

            $catName = trim((string)($v['category_name'] ?? ''));
            $subName = trim((string)($v['subcategory_name'] ?? ''));
            $itemName = trim((string)($v['sub_subcategory_name'] ?? ''));
            $hKey = strtolower($catName) . '|' . strtolower($subName) . '|' . strtolower($itemName);
            $mappedHierarchies[$hKey] = true;

            $attrParts = [];
            if (!empty($v['size'])) {
                $attrParts[] = 'Size: ' . $v['size'];
            }
            if (!empty($v['color'])) {
                $attrParts[] = 'Color: ' . $v['color'];
            }
            if (!empty($v['weight']) && (float)$v['weight'] > 0) {
                $attrParts[] = rtrim(rtrim((string)$v['weight'], '0'), '.') . ' ' . ($v['weight_unit'] ?: 'Pcs');
            }
            if (!empty($v['custom_attributes']) && is_array($v['custom_attributes'])) {
                foreach ($v['custom_attributes'] as $k => $val) {
                    $attrParts[] = ucfirst((string)$k) . ': ' . $val;
                }
            }
            $attrSummary = !empty($attrParts) ? implode(' | ', $attrParts) : '-';

            $hsnCode = trim((string)($v['hsn_code'] ?? ''));
            $gstRate = $v['catalog_gst_rate'] ?? null;
            if (($gstRate === null || $gstRate === '') && $hsnCode !== '' && isset($hsnGstMap[strtoupper($hsnCode)])) {
                $gstRate = $hsnGstMap[strtoupper($hsnCode)];
            }

            $sellPrice = (float)($v['mrp'] ?? 0) > 0 ? (float)$v['mrp'] : (float)($v['price'] ?? 0);
            $stockQty = (int)($v['stock_qty'] ?? 0);

            $row = [
                'Variant',
                $v['qr_code'] ?: ('#' . (int)$v['variant_id']),
                $v['product_code'] ?: '-',
                $v['name'] ?: '-',
                $v['brand_name'] ?: '-',
                $catName !== '' ? $catName : '-',
                $subName !== '' ? $subName : '-',
                $itemName !== '' ? $itemName : '-',
                $hsnCode !== '' ? $hsnCode : '-',
                ($gstRate !== null && $gstRate !== '') ? (rtrim(rtrim(number_format((float)$gstRate, 2, '.', ''), '0'), '.') . '%') : '-',
                $attrSummary,
                $sellPrice > 0 ? ('₹' . number_format($sellPrice, 2)) : '-',
                $stockQty,
                $rowDate ? date('d M Y', strtotime($rowDate)) : '-',
                !empty($v['expiry_date']) ? date('d M Y', strtotime((string)$v['expiry_date'])) : '-',
                strtoupper((string)($v['status'] ?? 'ACTIVE')),
                $v['concern_name'] ?? 'Global / All',
            ];

            if ($search !== '' && stripos(implode(' ', array_map('strval', $row)), $search) === false) {
                continue;
            }

            $rows[] = $row;
            $totalStock += $stockQty;
            $variantCount++;
        }

        // 2. Include 3-Tier Hierarchy items (and standalone Categories/Subcategories) without variants
        if ($scope === 'all' && (!$startDate || !$endDate)) {
            $subSubSql = "SELECT ss.name AS item_name, ss.status AS item_status, ss.created_at,
                                 s.name AS sub_name, s.default_hsn AS sub_hsn,
                                 c.name AS cat_name, c.default_hsn AS cat_hsn,
                                 con.name AS concern_name
                          FROM sub_subcategories ss
                          LEFT JOIN subcategories s ON ss.subcategory_id = s.id
                          LEFT JOIN categories c ON s.category_id = c.id
                          LEFT JOIN concerns con ON con.id = ss.concern_id
                          ORDER BY c.name ASC, s.name ASC, ss.name ASC";
            $subSubRows = DB::fetchAll($subSubSql);

            $seenHierarchy = [];
            foreach ($subSubRows as $ss) {
                $catName = trim((string)($ss['cat_name'] ?? ''));
                $subName = trim((string)($ss['sub_name'] ?? ''));
                $itemName = trim((string)($ss['item_name'] ?? ''));
                $hKey = strtolower($catName) . '|' . strtolower($subName) . '|' . strtolower($itemName);
                if (isset($mappedHierarchies[$hKey]) || isset($seenHierarchy[$hKey])) {
                    continue;
                }
                $seenHierarchy[$hKey] = true;

                $hsnCode = trim((string)($ss['sub_hsn'] ?? '')) ?: trim((string)($ss['cat_hsn'] ?? ''));
                $gstRate = ($hsnCode !== '' && isset($hsnGstMap[strtoupper($hsnCode)])) ? $hsnGstMap[strtoupper($hsnCode)] : null;
                $createdDate = !empty($ss['created_at']) ? date('d M Y', strtotime((string)$ss['created_at'])) : '-';

                $row = [
                    'Hierarchy Item',
                    '-',
                    '-',
                    $itemName !== '' ? $itemName : ($subName !== '' ? $subName : $catName),
                    '-',
                    $catName !== '' ? $catName : '-',
                    $subName !== '' ? $subName : '-',
                    $itemName !== '' ? $itemName : '-',
                    $hsnCode !== '' ? $hsnCode : '-',
                    ($gstRate !== null && $gstRate !== '') ? (rtrim(rtrim(number_format((float)$gstRate, 2, '.', ''), '0'), '.') . '%') : '-',
                    '-',
                    '-',
                    0,
                    $createdDate,
                    '-',
                    strtoupper((string)($ss['item_status'] ?? 'ACTIVE')),
                    $ss['concern_name'] ?? 'Global / All',
                ];

                if ($search !== '' && stripos(implode(' ', array_map('strval', $row)), $search) === false) {
                    continue;
                }

                $rows[] = $row;
                $hierarchyOnlyCount++;
            }
        }

        $reportTitle = $scope === 'variants'
            ? 'Catalog Variant IDs Export'
            : 'Catalog Management Master Export';
        $totals = $scope === 'variants'
            ? ['Total: ' . count($rows) . ' variants', '', '', '', '', '', '', '', '', '', '', '', $totalStock, '', '', '', '']
            : [
                'Total: ' . count($rows) . ' rows',
                'Variants: ' . $variantCount,
                'Hierarchy Only: ' . $hierarchyOnlyCount,
                '', '', '', '', '', '', '', '', '',
                $totalStock,
                '', '', '', ''
            ];

        $metadata = [
            'Report Title' => $reportTitle,
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Variants' => $variantCount,
            'Total Stock Qty' => number_format($totalStock),
        ];
        if ($scope === 'all') {
            $metadata['Unmapped Hierarchy Items'] = $hierarchyOnlyCount;
        }

        $filename = ($scope === 'variants' ? 'catalog_variants_' : 'catalog_management_') . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView($reportTitle, $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, $reportTitle, $metadata, $headers, $rows, $totals);
        }
    }

    /**
     * Export an individual catalog section (categories, subcategories, items, attributes, or hsn).
     */
    private function exportCatalogIndividualScope(string $scope, string $format, array $dateScope, string $search, array $hsnGstMap): void
    {
        $headers = [];
        $rows = [];
        $reportTitle = 'Catalog Export';
        $filePrefix = 'catalog_' . $scope . '_';
        $formatRate = static function (?string $hsn) use ($hsnGstMap): string {
            $key = strtoupper(trim((string)$hsn));
            if ($key !== '' && isset($hsnGstMap[$key])) {
                return rtrim(rtrim(number_format((float)$hsnGstMap[$key], 2, '.', ''), '0'), '.') . '%';
            }
            return '-';
        };

        if ($scope === 'categories') {
            $reportTitle = 'Catalog Main Categories Export';
            $headers = ['#', 'Main Category', 'Default HSN', 'GST Rate (%)', 'Free Item', 'Status', 'Concern', 'Created Date'];
            $list = DB::fetchAll(
                "SELECT c.name, c.default_hsn, c.is_complementary, c.status, c.created_at, con.name AS concern_name
                 FROM categories c LEFT JOIN concerns con ON con.id = c.concern_id
                 ORDER BY c.name ASC"
            );
            foreach ($list as $idx => $r) {
                $hsn = trim((string)($r['default_hsn'] ?? ''));
                $row = [
                    $idx + 1,
                    $r['name'] ?: '-',
                    $hsn !== '' ? $hsn : '-',
                    $formatRate($hsn),
                    !empty($r['is_complementary']) ? 'Yes' : 'No',
                    strtoupper((string)($r['status'] ?? 'ACTIVE')),
                    $r['concern_name'] ?? 'Global / All',
                    !empty($r['created_at']) ? date('d M Y', strtotime((string)$r['created_at'])) : '-',
                ];
                if ($search === '' || stripos(implode(' ', array_map('strval', $row)), $search) !== false) {
                    $rows[] = $row;
                }
            }
        } elseif ($scope === 'subcategories') {
            $reportTitle = 'Catalog Subcategories Export';
            $headers = ['#', 'Subcategory', 'Parent Category', 'Default HSN', 'GST Rate (%)', 'Free Item', 'Status', 'Concern', 'Created Date'];
            $list = DB::fetchAll(
                "SELECT s.name, s.default_hsn, s.is_complementary, s.status, s.created_at, c.name AS parent_cat, con.name AS concern_name
                 FROM subcategories s
                 LEFT JOIN categories c ON c.id = s.category_id
                 LEFT JOIN concerns con ON con.id = s.concern_id
                 ORDER BY c.name ASC, s.name ASC"
            );
            foreach ($list as $idx => $r) {
                $hsn = trim((string)($r['default_hsn'] ?? ''));
                $row = [
                    $idx + 1,
                    $r['name'] ?: '-',
                    $r['parent_cat'] ?: '-',
                    $hsn !== '' ? $hsn : '-',
                    $formatRate($hsn),
                    !empty($r['is_complementary']) ? 'Yes' : 'No',
                    strtoupper((string)($r['status'] ?? 'ACTIVE')),
                    $r['concern_name'] ?? 'Global / All',
                    !empty($r['created_at']) ? date('d M Y', strtotime((string)$r['created_at'])) : '-',
                ];
                if ($search === '' || stripos(implode(' ', array_map('strval', $row)), $search) !== false) {
                    $rows[] = $row;
                }
            }
        } elseif ($scope === 'items') {
            $reportTitle = 'Catalog Item Names (Tier-3) Export';
            $headers = ['#', 'Item Name', 'Subcategory', 'Main Category', 'Default HSN', 'GST Rate (%)', 'Free Item', 'Status', 'Concern', 'Created Date'];
            $list = DB::fetchAll(
                "SELECT ss.name, ss.default_hsn, ss.is_complementary, ss.status, ss.created_at,
                        s.name AS sub_name, c.name AS cat_name, con.name AS concern_name
                 FROM sub_subcategories ss
                 LEFT JOIN subcategories s ON s.id = ss.subcategory_id
                 LEFT JOIN categories c ON c.id = s.category_id
                 LEFT JOIN concerns con ON con.id = ss.concern_id
                 ORDER BY c.name ASC, s.name ASC, ss.name ASC"
            );
            foreach ($list as $idx => $r) {
                $hsn = trim((string)($r['default_hsn'] ?? ''));
                $row = [
                    $idx + 1,
                    $r['name'] ?: '-',
                    $r['sub_name'] ?: '-',
                    $r['cat_name'] ?: '-',
                    $hsn !== '' ? $hsn : '-',
                    $formatRate($hsn),
                    !empty($r['is_complementary']) ? 'Yes' : 'No',
                    strtoupper((string)($r['status'] ?? 'ACTIVE')),
                    $r['concern_name'] ?? 'Global / All',
                    !empty($r['created_at']) ? date('d M Y', strtotime((string)$r['created_at'])) : '-',
                ];
                if ($search === '' || stripos(implode(' ', array_map('strval', $row)), $search) !== false) {
                    $rows[] = $row;
                }
            }
        } elseif ($scope === 'attributes') {
            $reportTitle = 'Catalog Product Attributes Export';
            $headers = ['#', 'Attribute Type', 'Available Values', 'Free Item', 'Concern'];
            $list = DB::fetchAll(
                "SELECT pa.attribute_type, pa.attribute_value, pa.is_complementary, con.name AS concern_name
                 FROM product_attributes pa
                 LEFT JOIN concerns con ON con.id = pa.concern_id
                 ORDER BY pa.attribute_type ASC, pa.id ASC"
            );
            foreach ($list as $idx => $r) {
                $row = [
                    $idx + 1,
                    $r['attribute_type'] ?: '-',
                    $r['attribute_value'] ?: '-',
                    !empty($r['is_complementary']) ? 'Yes' : 'No',
                    $r['concern_name'] ?? 'Global / All',
                ];
                if ($search === '' || stripos(implode(' ', array_map('strval', $row)), $search) !== false) {
                    $rows[] = $row;
                }
            }
        } elseif ($scope === 'hsn') {
            $reportTitle = 'Catalog HSN Master Export';
            $headers = ['#', 'HSN Code', 'Description', 'Category / Classification', 'GST Rate (%)', 'Status', 'Scope'];
            $list = DB::fetchAll(
                "SELECT h.hsn_code, h.description, h.category, h.gst_rate, h.is_active, con.name AS concern_name
                 FROM hsn_masters h
                 LEFT JOIN concerns con ON con.id = h.concern_id
                 WHERE h.code_type = 'HSN' AND h.is_active = 1
                 ORDER BY h.hsn_code ASC"
            );
            foreach ($list as $idx => $r) {
                $gst = ($r['gst_rate'] !== null && $r['gst_rate'] !== '')
                    ? rtrim(rtrim(number_format((float)$r['gst_rate'], 2, '.', ''), '0'), '.') . '%'
                    : '-';
                $row = [
                    $idx + 1,
                    $r['hsn_code'] ?: '-',
                    $r['description'] ?: '-',
                    $r['category'] ?: '-',
                    $gst,
                    !empty($r['is_active']) ? 'ACTIVE' : 'INACTIVE',
                    $r['concern_name'] ?? 'Global / All',
                ];
                if ($search === '' || stripos(implode(' ', array_map('strval', $row)), $search) !== false) {
                    $rows[] = $row;
                }
            }
        }

        $totals = array_merge(['Total: ' . count($rows) . ' records'], array_fill(0, max(0, count($headers) - 1), ''));
        $metadata = [
            'Report Title' => $reportTitle,
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Records' => count($rows),
        ];
        $filename = $filePrefix . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView($reportTitle, $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, $reportTitle, $metadata, $headers, $rows, $totals);
        }
    }

    /**
     * Parse an uploaded .xlsx or .csv file, extract per-sheet catalog rows,
     * and cross-check against existing Category, Subcategory, Item Name, and HSN data.
     */
    public function importCatalogPreview(): void
    {
        \App\Core\ModuleGuard::enforce('catalog_mapping', 'add');
        \App\Core\Csrf::verify($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        $this->ensureSchema();

        try {
            if (empty($_FILES['catalog_file']) || ($_FILES['catalog_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new Exception('Please select a valid .xlsx or .csv file to upload.');
            }
            $tmpPath = $_FILES['catalog_file']['tmp_name'];
            $origName = $_FILES['catalog_file']['name'] ?? 'catalog.xlsx';
            $parsed = \App\Services\CatalogExcelImportService::parseAndCrossCheck($tmpPath, $origName, Auth::concernId());

            $this->renderJson([
                'success' => true,
                'file_name' => $parsed['file_name'],
                'sheets' => $parsed['sheets'],
            ]);
        } catch (\Throwable $e) {
            $this->renderJson([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Commit previewed catalog rows (inserts only missing Categories, Subcategories,
     * Item Names, and HSN Masters; skips any record that already exists).
     */
    public function importCatalogCommit(): void
    {
        \App\Core\ModuleGuard::enforce('catalog_mapping', 'add');
        \App\Core\Csrf::verify($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        $this->ensureSchema();

        try {
            $rawRows = $_POST['rows_json'] ?? '';
            if ($rawRows === '' && str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
                $body = json_decode((string)file_get_contents('php://input'), true);
                $rows = is_array($body['rows'] ?? null) ? $body['rows'] : [];
            } else {
                $rows = json_decode((string)$rawRows, true);
            }

            if (!is_array($rows) || empty($rows)) {
                throw new Exception('No extracted catalog rows to import.');
            }

            $counts = \App\Services\CatalogExcelImportService::commitRows($rows, Auth::concernId());
            $this->renderJson([
                'success' => true,
                'counts' => $counts,
                'message' => sprintf(
                    'Catalog updated! Added: %d Category, %d Subcategory, %d Item Name, %d HSN. Skipped existing: %d Category, %d Subcategory, %d Item Name, %d HSN.',
                    $counts['categories_added'],
                    $counts['subcategories_added'],
                    $counts['items_added'],
                    $counts['hsn_added'],
                    $counts['categories_skipped'],
                    $counts['subcategories_skipped'],
                    $counts['items_skipped'],
                    $counts['hsn_skipped']
                ),
            ]);
        } catch (\Throwable $e) {
            $this->renderJson([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
