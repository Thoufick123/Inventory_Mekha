<?php
// tests/ProductAddingOptionalDatesTest.php
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(__DIR__ . '/../.env');

use App\Core\DB;
use App\Core\Auth;
use App\Services\VariantService;
use App\Services\PurchaseBillSourceService;

Auth::startSession();

class ProductAddingOptionalDatesTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $condition, string $message): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$message}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$message}\n";
        }
    }

    private function renderViewToString(string $path, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        include $path;
        return (string)ob_get_clean();
    }

    public function run(): void
    {
        echo "=== Running ProductAddingOptionalDatesTest ===\n\n";

        PurchaseBillSourceService::ensureSchema();
        VariantService::ensureSchema();

        $concern = DB::fetch("SELECT id, name FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        if (!$concern) {
            DB::query("INSERT INTO concerns (name, code, status, created_at) VALUES ('Test Concern', 'TST', 'active', NOW())");
            $concern = ['id' => (int)DB::lastInsertId(), 'name' => 'Test Concern'];
        }
        $cid = (int)$concern['id'];
        $concernName = (string)$concern['name'];

        $createdCatId = null;
        $createdVariantIds = [];
        $createdBillIds = [];

        try {
            $cat = DB::fetch("SELECT id, name FROM categories WHERE concern_id = ? AND status = 'active' ORDER BY id ASC LIMIT 1", [$cid]);
            if (!$cat) {
                DB::query("INSERT INTO categories (concern_id, name, code, status, created_at) VALUES (?, 'Test Shirts', 'TS', 'active', NOW())", [$cid]);
                $createdCatId = (int)DB::lastInsertId();
                $cat = ['id' => $createdCatId, 'name' => 'Test Shirts'];
            }
            $catId = (int)$cat['id'];

            // 1. UI checks: optional date inputs in all 3 tabs
            $formSource = (string)file_get_contents(__DIR__ . '/../app/views/concern/purchase_billing_create.php');
            $this->assert(
                str_contains($formSource, 'rolls[${rollCounter}][purchase_date]')
                && str_contains($formSource, 'rolls[${rollCounter}][expiry_date]')
                && !str_contains($formSource, 'roll-input-purchase-date" title="Optional Purchase Date" required'),
                'Individual Fabric Rolls has optional purchase_date and expiry_date inputs.'
            );
            $this->assert(
                str_contains($formSource, 'garment_other[${otherCounter}][purchase_date]')
                && str_contains($formSource, 'garment_other[${otherCounter}][expiry_date]')
                && str_contains($formSource, 'other-input-purchase-date'),
                'Other Garment Supplies has optional purchase_date and expiry_date inputs.'
            );
            $this->assert(
                str_contains($formSource, '[purchase_date]" class="form-control form-control-sm fg-variant-purchase-date"')
                && str_contains($formSource, '[expiry_date]" class="form-control form-control-sm fg-variant-expiry-date"'),
                'Finished Goods matrix has optional purchase_date and expiry_date inputs.'
            );
            $this->assert(
                str_contains($formSource, '.roll-input-purchase-date')
                && str_contains($formSource, '.other-input-purchase-date')
                && str_contains($formSource, '.fg-variant-purchase-date'),
                'Edit-mode hydration wires saved optional dates across all three tabs.'
            );

            // 2. VariantService::findOrCreate with empty optional dates -> stores NULL dates (no bill_date / time() fallback)
            $suffix = (string)rand(10000, 99999);
            $resEmpty = VariantService::findOrCreate($cid, [
                'name' => 'PA-EmptyDate-Shirt-' . $suffix,
                'category_id' => $catId,
                'size' => 'L',
                'color' => 'White',
                'price' => 750.00,
                'mrp' => 999.00,
                'creation_date' => null,
                'expiry_date' => null,
                'allow_empty_creation_date' => true,
            ]);
            $vidEmpty = (int)$resEmpty['variant_id'];
            $createdVariantIds[] = $vidEmpty;
            $rowEmpty = DB::fetch("SELECT id, creation_date, creation_month, creation_year FROM variants WHERE id = ?", [$vidEmpty]);
            $this->assert(
                $rowEmpty
                && $rowEmpty['creation_date'] === null
                && $rowEmpty['creation_month'] === null
                && $rowEmpty['creation_year'] === null,
                'Finished Goods variant with empty optional dates stores no purchase date.'
            );

            $resNoColor = VariantService::findOrCreate($cid, [
                'name' => 'PA-NoColor-Shirt-' . $suffix,
                'category_id' => $catId,
                'size' => 'No Color',
                'price' => 752.00,
                'mrp' => 999.00,
                'allow_empty_creation_date' => true,
            ]);
            $vidNoColor = (int)$resNoColor['variant_id'];
            $createdVariantIds[] = $vidNoColor;
            $noColorRow = DB::fetch("SELECT attributes FROM variants WHERE id = ?", [$vidNoColor]);
            $noColorAttributes = json_decode((string)($noColorRow['attributes'] ?? ''), true);
            $this->assert(
                is_array($noColorAttributes) && trim((string)($noColorAttributes['color'] ?? '')) === '',
                'Finished Goods variants without a color do not save the Standard color fallback.'
            );

            // 3. Purchase date remains part of the Variant ID; expiry is stored only on purchase lines.
            $resDated = VariantService::findOrCreate($cid, [
                'name' => 'PA-Dated-Shirt-' . $suffix,
                'category_id' => $catId,
                'size' => 'L',
                'color' => 'White',
                'price' => 750.00,
                'mrp' => 999.00,
                'creation_date' => '2026-12-04',
                'expiry_date' => '2028-06-30',
                'allow_empty_creation_date' => true,
            ]);
            $vidDated = (int)$resDated['variant_id'];
            $createdVariantIds[] = $vidDated;
            $rowDated = DB::fetch("SELECT id, creation_date, creation_month, creation_year FROM variants WHERE id = ?", [$vidDated]);
            $this->assert(
                $vidDated !== $vidEmpty
                && $rowDated
                && $rowDated['creation_date'] === '2026-12-04'
                && (int)$rowDated['creation_month'] === 12
                && (int)$rowDated['creation_year'] === 2026
                && !array_key_exists('expiry_date', $resDated),
                'Finished Goods variant retains its purchase date without a Variant ID expiry field.'
            );

            $resDifferentExpiry = VariantService::findOrCreate($cid, [
                'name' => 'PA-Dated-Shirt-Expiry-Changed-' . $suffix,
                'category_id' => $catId,
                'size' => 'L',
                'color' => 'White',
                'price' => 750.00,
                'mrp' => 999.00,
                'creation_date' => '2026-12-04',
                'expiry_date' => '2029-01-31',
                'allow_empty_creation_date' => true,
            ]);
            $this->assert(
                (int)$resDifferentExpiry['variant_id'] === $vidDated,
                'Changing a purchase line expiry date does not create a separate Variant ID.'
            );

            // 4. Catalog Management Variant ID Details view renders purchase dates but never expiry dates.
            $variantList = VariantService::getVariantDetailsList($cid);
            $testVariants = array_values(array_filter($variantList, static fn($r) => in_array((int)$r['variant_id'], [$vidEmpty, $vidDated], true)));
            $catalogHtml = $this->renderViewToString(__DIR__ . '/../app/views/concern/partials/hierarchy_attributes_hsn.php', [
                'categories' => [],
                'subcategories' => [],
                'subSubcategories' => [],
                'attributes' => [],
                'hsnCodes' => [],
                'variantDetails' => $testVariants,
                'selectedCid' => $cid,
            ]);
            $variantTableStart = strpos($catalogHtml, '<table class="table table-sm table-hover align-middle mb-0">');
            $variantTableEnd = $variantTableStart !== false ? strpos($catalogHtml, '</table>', $variantTableStart) : false;
            $variantTableHtml = ($variantTableStart !== false && $variantTableEnd !== false)
                ? substr($catalogHtml, $variantTableStart, ($variantTableEnd - $variantTableStart) + 8)
                : '';
            $this->assert(
                str_contains($variantTableHtml, 'Pur: 04 Dec 2026 (L26)')
                && !str_contains($variantTableHtml, 'Expiry Date')
                && !str_contains($variantTableHtml, '30 Jun 2028'),
                'Catalog Variant ID Details shows Variant ID purchase dates without exposing expiry dates.'
            );
            $emptyRowPos = strpos($catalogHtml, 'PA-EmptyDate-Shirt-' . $suffix);
            $emptyTrStart = $emptyRowPos !== false ? strrpos(substr($catalogHtml, 0, $emptyRowPos), '<tr') : false;
            $emptyTrEnd = $emptyRowPos !== false ? strpos($catalogHtml, '</tr>', $emptyRowPos) : false;
            $emptyRowChunk = ($emptyTrStart !== false && $emptyTrEnd !== false)
                ? substr($catalogHtml, $emptyTrStart, ($emptyTrEnd - $emptyTrStart) + 5)
                : '';
            $this->assert(
                $emptyRowChunk !== '' && !str_contains($emptyRowChunk, 'Pur:') && str_contains($emptyRowChunk, '<small class="text-muted">—</small>'),
                'Catalog Variant ID Details omits Purchase Date badge from QR column and shows — (no created_at fallback) when empty.'
            );

            // 5. DB check on purchase_bill_items for rolls, garment_other, and finished_goods
            DB::query(
                "INSERT INTO purchase_bills (concern_id, bill_no, bill_date, source_module, product_adding_completed, total_amount, tax_amount, net_amount, payment_status, created_at)
                 VALUES (?, ?, '2026-12-04', 'product_adding', 1, 1000, 0, 1000, 'unpaid', NOW())",
                [$cid, 'PA-OPT-TEST-' . $suffix]
            );
            $billId = (int)DB::lastInsertId();
            $createdBillIds[] = $billId;

            DB::query(
                "INSERT INTO purchase_bill_items (concern_id, purchase_bill_id, variant_id, section_type, item_name, item_code, unit, qty, inward_status, unit_price, total_price, tax_amount, purchase_date, expiry_date)
                 VALUES (?, ?, NULL, 'rolls', 'Cotton Roll Dated', 'ROLL-D', 'RQ', 2, 'pending', 500, 1000, 0, '2026-11-15', '2028-01-31')",
                [$cid, $billId]
            );
            DB::query(
                "INSERT INTO purchase_bill_items (concern_id, purchase_bill_id, variant_id, section_type, item_name, item_code, unit, qty, inward_status, unit_price, total_price, tax_amount, purchase_date, expiry_date)
                 VALUES (?, ?, NULL, 'garment_other', 'Thread Pack Empty', 'THR-E', 'Pieces', 5, 'pending', 40, 200, 0, NULL, NULL)",
                [$cid, $billId]
            );
            $pbiCount = (int)DB::fetchValue("SELECT COUNT(*) FROM purchase_bill_items WHERE purchase_bill_id = ? AND variant_id IS NULL", [$billId]);
            $rollExpiry = DB::fetchValue("SELECT expiry_date FROM purchase_bill_items WHERE purchase_bill_id = ? AND section_type = 'rolls' LIMIT 1", [$billId]);
            $this->assert(
                $pbiCount === 2 && $rollExpiry === '2028-01-31',
                'Purchase expiry stays on purchase_bill_items without creating variants rows.'
            );

            // 5b. Exercise LabelController::generateProductAddingLabels() controller path end-to-end
            $rollItemId = (int)DB::fetchValue("SELECT id FROM purchase_bill_items WHERE purchase_bill_id = ? AND section_type = 'rolls' LIMIT 1", [$billId]);
            $otherItemId = (int)DB::fetchValue("SELECT id FROM purchase_bill_items WHERE purchase_bill_id = ? AND section_type = 'garment_other' LIMIT 1", [$billId]);
            $_SESSION['user_id'] = 1;
            $_SESSION['role'] = 'super_admin';
            $_SESSION['concern_id'] = $cid;
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = [
                'csrf_token' => Auth::csrfToken(),
                'bill_id' => $billId,
                'inline_preview' => '1',
                'item_ids' => [$rollItemId, $otherItemId],
                'label_counts' => [$rollItemId => 1, $otherItemId => 1],
            ];
            $controller = new \App\Controllers\LabelController();
            ob_start();
            $controller->generateProductAddingLabels();
            $controllerHtml = (string)ob_get_clean();
            DB::query("DELETE FROM label_jobs WHERE concern_id = ? AND ref_id IN (?, ?)", [$cid, $rollItemId, $otherItemId]);
            $this->assert(
                str_contains(strtoupper($controllerHtml), 'COTTON ROLL DATED')
                && str_contains($controllerHtml, 'K26')
                && !str_contains($controllerHtml, 'EXP: 31-01-2028')
                && !str_contains($controllerHtml, '<div class="pa-label-attrs">STANDARD</div>')
                && !str_contains($controllerHtml, 'L26'),
                'LabelController::generateProductAddingLabels() renders without 500 error, omits expiry date on roll labels, and reflects purchase month/year when filled.'
            );

            // 6. Product Adding QR Label sheet rendering: omit dates when empty (even if bill_date exists), render when filled
            $datedLabelHtml = $this->renderViewToString(__DIR__ . '/../app/views/concern/label_print_sheet.php', [
                'concernName' => $concernName,
                'labelType' => 'product_adding',
                'viewOnly' => true,
                'isProduction' => false,
                'qty' => 2,
                'batchNo' => 'PA-OPT-TEST-' . $suffix,
                'multiLabels' => [
                    [
                        'concern_name' => $concernName,
                        'header_title' => 'PA-Dated-Shirt-' . $suffix,
                        'label_1_val' => 'PA-Dated-Shirt-' . $suffix,
                        'label_2_val' => 'WHITE',
                        'variant_size' => 'L',
                        'variant_id' => $vidDated,
                        'stock_tab' => 'finished_goods',
                        'price' => 750.0,
                        'price_mrp' => 999.0,
                        'purchase_date' => '2026-12-04',
                        'expiry_date' => '2028-06-30',
                        'tag_code' => 'GRMV' . $vidDated,
                        'qr_payload' => 'GRMV' . $vidDated,
                    ],
                    [
                        'concern_name' => $concernName,
                        'header_title' => '',
                        'label_1_val' => 'Cotton Roll Dated',
                        'label_2_val' => 'BLUE',
                        'design' => 'PLAIN',
                        'stock_tab' => 'rolls',
                        'price' => 500.0,
                        'price_mrp' => 500.0,
                        'purchase_date' => '2026-11-15',
                        'expiry_date' => '2028-01-31',
                        'tag_code' => 'COT-B-PL',
                        'qr_payload' => 'COT-B-PL',
                    ],
                ],
                'labelData' => [],
                'printerCfg' => [],
                'generatedItemCounts' => [],
            ]);
            $this->assert(
                str_contains($datedLabelHtml, 'L / WHITE L26')
                && str_contains($datedLabelHtml, 'BLUE / PLAIN K26')
                && !str_contains($datedLabelHtml, 'EXP:'),
                'Product Adding QR labels show only Purchase month-year code and omit Expiry date across both Finished Goods and Roll labels.'
            );

            $emptyLabelHtml = $this->renderViewToString(__DIR__ . '/../app/views/concern/label_print_sheet.php', [
                'concernName' => $concernName,
                'labelType' => 'product_adding',
                'viewOnly' => true,
                'isProduction' => false,
                'qty' => 2,
                'batchNo' => 'PA-OPT-TEST-' . $suffix,
                'multiLabels' => [
                    [
                        'concern_name' => $concernName,
                        'bill_date' => '2026-12-04',
                        'created_at' => '2026-12-04 10:00:00',
                        'header_title' => 'PA-EmptyDate-Shirt-' . $suffix,
                        'label_1_val' => 'PA-EmptyDate-Shirt-' . $suffix,
                        'label_2_val' => 'WHITE',
                        'variant_size' => 'L',
                        'variant_id' => $vidEmpty,
                        'stock_tab' => 'finished_goods',
                        'price' => 750.0,
                        'price_mrp' => 999.0,
                        'purchase_date' => null,
                        'expiry_date' => null,
                        'tag_code' => 'GRMV' . $vidEmpty,
                        'qr_payload' => 'GRMV' . $vidEmpty,
                    ],
                    [
                        'concern_name' => $concernName,
                        'bill_date' => '2026-12-04',
                        'created_at' => '2026-12-04 10:00:00',
                        'header_title' => 'Thread Pack Empty',
                        'label_1_val' => 'Thread Pack Empty',
                        'label_2_val' => 'STANDARD',
                        'design' => 'STANDARD',
                        'stock_tab' => 'garment_other',
                        'price' => 40.0,
                        'price_mrp' => 40.0,
                        'purchase_date' => null,
                        'expiry_date' => null,
                        'tag_code' => 'THR-S-ST',
                        'qr_payload' => 'THR-S-ST',
                    ],
                    [
                        'concern_name' => $concernName,
                        'header_title' => 'PA-Colorless-Shirt-' . $suffix,
                        'label_1_val' => 'PA-Colorless-Shirt-' . $suffix,
                        'label_2_val' => 'STANDARD',
                        'variant_size' => 'Free Size',
                        'variant_id' => $vidEmpty,
                        'stock_tab' => 'finished_goods',
                        'price' => 750.0,
                        'price_mrp' => 999.0,
                        'purchase_date' => null,
                        'tag_code' => 'GRMV' . $vidEmpty,
                        'qr_payload' => 'GRMV' . $vidEmpty,
                    ],
                ],
                'labelData' => [],
                'printerCfg' => [],
                'generatedItemCounts' => [],
            ]);
            $this->assert(
                str_contains($emptyLabelHtml, '<div class="pa-label-attrs">L / WHITE</div>')
                && str_contains($emptyLabelHtml, '<div class="pa-label-attrs">FREE SIZE</div>')
                && !str_contains($emptyLabelHtml, '<div class="pa-label-attrs">STANDARD</div>')
                && !str_contains($emptyLabelHtml, 'L26')
                && !str_contains($emptyLabelHtml, 'EXP:'),
                'Product Adding QR labels omit purchase date / month-year code and expiry date completely when both optional fields are empty.'
            );

            // 7. Stocks view & StockController query pass data-purchase-code ONLY when purchase/creation date exists
            $stockCtrlSrc = (string)file_get_contents(__DIR__ . '/../app/controllers/StockController.php');
            $stocksViewSrc = (string)file_get_contents(__DIR__ . '/../app/views/concern/stocks.php');
            $this->assert(
                str_contains($stockCtrlSrc, 'v.creation_date, v.creation_month, v.creation_year')
                && str_contains($stockCtrlSrc, 'pbi_selected.purchase_date AS purchase_item_purchase_date')
                && str_contains($stocksViewSrc, 'data-purchase-code=')
                && str_contains($stocksViewSrc, 'purchaseCode ? `${baseAttrs} ${purchaseCode}` : baseAttrs'),
                'Stocks QR & Label Preview fetches Purchase Date month/year when present and omits it when empty.'
            );

            // 8. Category / Subcategory / Sub-Subcategory only created in Catalog Management & only selectable in Product Adding
            $purchaseCtrlSrc = (string)file_get_contents(__DIR__ . '/../app/controllers/PurchaseController.php');
            $paCtrlSrc = (string)file_get_contents(__DIR__ . '/../app/controllers/ProductAddingController.php');
            $this->assert(
                str_contains($formSource, 'name="${prefix}[category_name]" class="form-control form-control-sm fg-variant-category"')
                && str_contains($formSource, 'list="fgCategoryDatalist"')
                && str_contains($formSource, 'list="fgSubcategoryDatalist"')
                && str_contains($formSource, 'list="fgSubSubcategoryDatalist"')
                && str_contains($formSource, 'id="fgCatalogHierarchyRequiredModal"')
                && str_contains($formSource, 'Move to Catalog Management')
                && !str_contains($purchaseCtrlSrc, 'INSERT INTO categories (')
                && !str_contains($purchaseCtrlSrc, 'INSERT INTO subcategories (')
                && !str_contains($purchaseCtrlSrc, 'INSERT INTO sub_subcategories (')
                && str_contains($paCtrlSrc, 'Categories, Subcategories, and Sub-Subcategories can only be created in Catalog Management.'),
                'Finished Goods Product Adding uses typable datalist fields suggesting only Catalog Management data and pops up a Move to Catalog Management warning for unknown entries.'
            );

            // 9. Stitching date input (auto-filled today) + dynamic month/year on Production labels
            $stitchCreateSrc = (string)file_get_contents(__DIR__ . '/../app/views/concern/stitching_create.php');
            $stitchEditSrc = (string)file_get_contents(__DIR__ . '/../app/views/concern/stitching_edit.php');
            $prodCtrlSrc = (string)file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
            $prodLabelHtml = $this->renderViewToString(__DIR__ . '/../app/views/concern/label_print_sheet.php', [
                'concernName' => $concernName,
                'labelType' => 'production',
                'viewOnly' => true,
                'isProduction' => true,
                'qty' => 1,
                'batchNo' => 'STCH-TEST-01',
                'multiLabels' => [
                    [
                        'concern_name' => $concernName,
                        'header_title' => 'Stitch Frock',
                        'label_1_val' => 'PRG-1',
                        'label_2_val' => 'PINK',
                        'variant_size' => 'M',
                        'variant_id' => $vidDated,
                        'stock_tab' => 'production',
                        'base_price' => 999.0,
                        'discount_price' => 750.0,
                        'price' => 750.0,
                        'price_mrp' => 999.0,
                        'stitching_date' => '2026-10-15',
                        'tag_code' => 'GRMV' . $vidDated,
                        'qr_payload' => 'GRMV' . $vidDated,
                    ],
                ],
                'labelData' => [],
                'printerCfg' => [],
                'generatedItemCounts' => [],
            ]);
            $this->assert(
                str_contains($stitchCreateSrc, 'name="stitching_date"')
                && str_contains($stitchCreateSrc, "value=\"<?= date('Y-m-d') ?>\"")
                && str_contains($stitchEditSrc, 'name="stitching_date"')
                && str_contains($prodCtrlSrc, 'stitching_date')
                && str_contains($prodLabelHtml, 'M / J26')
                && str_contains($prodLabelHtml, 'PINK'),
                'Stitching form defaults stitching_date to today and reflects its month/year code and color dynamically on Production labels.'
            );
        } finally {
            foreach ($createdBillIds as $bid) {
                DB::query("DELETE FROM purchase_bills WHERE id = ?", [$bid]);
            }
            foreach ($createdVariantIds as $vid) {
                DB::query("DELETE FROM variants WHERE id = ?", [$vid]);
            }
            if ($createdCatId !== null) {
                DB::query("DELETE FROM categories WHERE id = ?", [$createdCatId]);
            }
        }

        echo "\nSummary: {$this->passed} passed, {$this->failed} failed.\n";
        if ($this->failed > 0) {
            exit(1);
        }
    }
}

(new ProductAddingOptionalDatesTest())->run();
