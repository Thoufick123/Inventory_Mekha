<?php
// tests/StockEditAllDetailsAndViewInvoiceTest.php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(__DIR__ . '/../.env');

use App\Core\DB;
use App\Core\Auth;
use App\Core\Csrf;
use App\Controllers\StockController;

class StockEditAllDetailsAndViewInvoiceTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $condition, string $description, string $details = ''): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$description}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$description}\n";
            if ($details !== '') {
                echo "         Details: {$details}\n";
            }
        }
    }

    public function run(): void
    {
        echo "\n======================================================\n";
        echo "  TEST: STOCKS EDIT ALL DETAILS & VIEW INVOICE TEST   \n";
        echo "======================================================\n\n";

        // Login as Super Admin or Concern 4 Admin
        $user = DB::fetch("SELECT * FROM users WHERE concern_id IS NULL LIMIT 1");
        if (!$user) {
            $user = DB::fetch("SELECT * FROM users WHERE status = 'active' LIMIT 1");
        }
        Auth::startSession();
        $_SESSION['user'] = $user;
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['concern_id'] = 4;
        $_SESSION['role_id'] = (int)$user['role_id'];

        $this->testStockDisplayNameResolution();
        $this->testDetailsJsonEndpoint();
        $this->testUpdateAllDetailsAndStockLedger();
        $this->testBulkComplementaryAndUndo();
        $this->testStocksViewHtmlAndModals();

        echo "\n======================================================\n";
        echo "  SUMMARY: {$this->passed} Passed, {$this->failed} Failed\n";
        echo "======================================================\n\n";

        if ($this->failed > 0) {
            exit(1);
        }
    }

    private function testStockDisplayNameResolution(): void
    {
        echo "Testing stock display-name priority:\n";

        $resolver = new ReflectionMethod(StockController::class, 'resolveStockDisplayName');
        $resolver->setAccessible(true);
        $this->assert(
            $resolver->invoke(null, [
                'variant_name' => 'Pavi',
                'sub_subcategory_name' => 'Blouse',
                'subcategory_name' => 'Women',
            ]) === 'Pavi',
            'A named variant displays its own name before catalog hierarchy labels'
        );
        $this->assert(
            $resolver->invoke(null, [
                'variant_name' => '',
                'sub_subcategory_name' => 'Blouse',
                'subcategory_name' => 'Women',
            ]) === 'Blouse',
            'An unnamed variant falls back to its sub-subcategory'
        );
        $this->assert(
            $resolver->invoke(null, [
                'variant_name' => '',
                'sub_subcategory_name' => '',
                'subcategory_name' => 'Women',
            ]) === 'Women',
            'An unnamed variant without a sub-subcategory falls back to its subcategory'
        );
        $this->assert(
            $resolver->invoke(null, [
                'variant_name' => 'Roll 18',
                'sub_subcategory_name' => 'Blouse',
                'subcategory_name' => 'Women',
            ], true) === 'Blouse',
            'Production stock prefers its catalog sub-subcategory over a roll-like variant name'
        );
        $this->assert(
            $resolver->invoke(null, [
                'variant_name' => 'Roll 18',
                'sub_subcategory_name' => '',
                'subcategory_name' => 'Women',
            ], true) === 'Women',
            'Production stock falls back to its catalog subcategory when no sub-subcategory exists'
        );
    }

    private function testDetailsJsonEndpoint(): void
    {
        echo "Testing Details JSON Endpoint (/m/stocks/details):\n";

        // Find a stock item linked to purchase
        $stock = DB::fetch(
            "SELECT s.*, v.catalog_id
             FROM stocks s
             JOIN variants v ON s.variant_id = v.id
             WHERE s.qty > 0 AND s.concern_id = ?
             LIMIT 1",
            [$_SESSION['concern_id']]
        );

        $this->assert(!empty($stock), 'Found an active stock item for concern testing');
        if (!$stock) return;

        $_GET['variant_id'] = (string)$stock['variant_id'];
        $_GET['concern_id'] = (string)$stock['concern_id'];
        $_GET['location'] = (string)$stock['location'];

        ob_start();
        $controller = new StockController();
        try {
            $controller->details();
        } catch (\Throwable $e) {
            // output buffer will capture it
        }
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assert(is_array($data) && ($data['success'] ?? false) === true, 'Endpoint returns valid JSON with success: true');
        $this->assert(isset($data['variant']['name']), 'Response contains variant details with name: ' . ($data['variant']['name'] ?? ''));
        $this->assert(isset($data['variant']['product_code']), 'Response contains product_code: ' . ($data['variant']['product_code'] ?? ''));
        $this->assert(isset($data['stock']['qty']), 'Response contains stock quantity: ' . ($data['stock']['qty'] ?? ''));

        $this->assert(isset($data['source_history']['purchase_invoices']), 'Response includes matching purchase invoice history');
        $this->assert(isset($data['source_history']['production_records']), 'Response includes production source history');
    }

    private function testUpdateAllDetailsAndStockLedger(): void
    {
        echo "\nTesting Allowed Stock Detail Updates (/m/stocks/update-details):\n";

        $concernId = (int)$_SESSION['concern_id'];

        // Create or find a test variant and stock line to safely modify
        $testVariant = DB::fetch("SELECT * FROM variants WHERE concern_id = ? AND product_code LIKE 'TEST-SKU-%' LIMIT 1", [$concernId]);
        if (!$testVariant) {
            $cat = DB::fetch("SELECT id FROM categories WHERE concern_id = ? LIMIT 1", [$concernId]);
            $sub = DB::fetch("SELECT id FROM subcategories WHERE concern_id = ? LIMIT 1", [$concernId]);
            DB::query(
                "INSERT INTO variants (concern_id, name, product_code, size, weight, weight_unit, price, mrp, category_id, subcategory_id, attributes, creation_date, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $concernId,
                    'Original Test Product',
                    'TEST-SKU-' . time(),
                    'M',
                    0.250,
                    'kg',
                    200.00,
                    250.00,
                    $cat['id'] ?? null,
                    $sub['id'] ?? null,
                    json_encode(['color' => 'Blue', 'hsn' => '6109']),
                    date('Y-m-d'),
                    'active',
                    date('Y-m-d H:i:s'),
                ]
            );
            $varId = (int)DB::lastInsertId();

            DB::query(
                "INSERT INTO stocks (concern_id, variant_id, location, qty, updated_at) VALUES (?, ?, ?, ?, ?)",
                [$concernId, $varId, 'Main Store', 10.00, date('Y-m-d H:i:s')]
            );
            DB::query(
                "INSERT INTO stock_ledger (concern_id, variant_id, location, qty_in, qty_out, ref_module, ref_id, note, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$concernId, $varId, 'Main Store', 10.00, 0, 'Purchase Inward', 1, 'Initial test inward', $_SESSION['user_id'], date('Y-m-d H:i:s')]
            );
            $testVariant = DB::fetch("SELECT * FROM variants WHERE id = ?", [$varId]);
        }

        $variantId = (int)$testVariant['id'];
        DB::query("UPDATE variants SET cost_price = 100.00, price = 200.00, mrp = 250.00 WHERE id = ?", [$variantId]);
        $testVariant = DB::fetch("SELECT * FROM variants WHERE id = ?", [$variantId]);
        $location = 'Main Store';
        $currentStock = DB::fetch("SELECT qty FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ?", [$concernId, $variantId, $location]);
        $currentQty = (float)($currentStock['qty'] ?? 10);
        $newQty = (int)($currentQty + 3);

        $originalName = (string)$testVariant['name'];
        $originalSku = (string)$testVariant['product_code'];
        $originalSize = (string)($testVariant['size'] ?? '');
        $originalCategoryId = $testVariant['category_id'] ?? null;
        $originalSubcategoryId = $testVariant['subcategory_id'] ?? null;
        $originalAttributes = json_decode((string)($testVariant['attributes'] ?? ''), true);
        $originalAttributes = is_array($originalAttributes) ? $originalAttributes : [];
        $originalColor = (string)($originalAttributes['color'] ?? '');
        $updatedHsn = '6205';
        $updatedWeight = 0.350;
        $updatedPrice = 220.00;
        $updatedMrp = 300.00;

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $token = Auth::csrfToken();
        $_POST = [
            'csrf_token' => $token,
            'concern_id' => (string)$concernId,
            'variant_id' => (string)$variantId,
            'location' => $location,
            'variant_name' => 'Tampered Product Name',
            'product_code' => 'TAMPERED-SKU',
            'size' => 'TAMPERED-SIZE',
            'color' => 'Tampered Color',
            'hsn_code' => $updatedHsn,
            'weight' => (string)$updatedWeight,
            'weight_unit' => 'g',
            'cost_price' => '0.01',
            'price' => (string)$updatedPrice,
            'mrp' => (string)$updatedMrp,
            'qty' => (string)$newQty,
            'edit_reason' => 'Correcting stock details during verification',
            'category_id' => '999999',
            'subcategory_id' => '999999',
        ];

        ob_start();
        $controller = new StockController();
        try {
            $controller->updateDetails();
        } catch (\Throwable $e) {
            echo "Exception caught: " . $e->getMessage() . "\n";
        }
        $res = ob_get_clean();
        if (!empty($_SESSION['flash_error'])) {
            echo "Flash Error: " . $_SESSION['flash_error'] . "\n";
        }
        if (!empty($_SESSION['flash_success'])) {
            echo "Flash Success: " . $_SESSION['flash_success'] . "\n";
        }

        // Verify variant in DB
        $reloadedVariant = DB::fetch("SELECT * FROM variants WHERE id = ?", [$variantId]);
        $this->assert($reloadedVariant['name'] === $originalName, 'Product name is unchanged');
        $this->assert($reloadedVariant['product_code'] === $originalSku, 'Product code is unchanged');
        $this->assert((string)($reloadedVariant['size'] ?? '') === $originalSize, 'Size is unchanged');
        $this->assert((int)($reloadedVariant['category_id'] ?? 0) === (int)($originalCategoryId ?? 0), 'Category is unchanged');
        $this->assert((int)($reloadedVariant['subcategory_id'] ?? 0) === (int)($originalSubcategoryId ?? 0), 'Subcategory is unchanged');
        $this->assert((float)$reloadedVariant['cost_price'] === 100.00, 'Cost price is unchanged');
        $this->assert((float)$reloadedVariant['price'] === $updatedPrice, 'Price updated to: ' . $reloadedVariant['price']);
        $this->assert((float)$reloadedVariant['mrp'] === $updatedMrp, 'MRP updated to: ' . $reloadedVariant['mrp']);
        $this->assert((float)$reloadedVariant['weight'] === $updatedWeight, 'Unit weight updated');
        $this->assert($reloadedVariant['weight_unit'] === 'g', 'Unit weight unit updated');

        $attributes = json_decode((string)$reloadedVariant['attributes'], true);
        $this->assert(($attributes['color'] ?? '') === $originalColor, 'Color is unchanged');
        $this->assert(($attributes['hsn'] ?? '') === $updatedHsn, 'Variant attribute HSN updated to: ' . ($attributes['hsn'] ?? ''));

        // Verify stock quantity in DB
        $reloadedStock = DB::fetch("SELECT qty FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ?", [$concernId, $variantId, $location]);
        $this->assert((int)$reloadedStock['qty'] === $newQty, 'Live stock quantity updated to: ' . $reloadedStock['qty']);

        // Verify stock ledger movement
        $latestLedger = DB::fetch(
            "SELECT * FROM stock_ledger WHERE concern_id = ? AND variant_id = ? AND location = ? ORDER BY id DESC LIMIT 1",
            [$concernId, $variantId, $location]
        );
        $this->assert(!empty($latestLedger), 'Stock ledger entry created for quantity update');
        $this->assert((float)$latestLedger['qty_in'] === 3.0, 'Ledger recorded correct inward delta of 3.0');
        $this->assert(
            strpos((string)($latestLedger['note'] ?? ''), 'Correcting stock details during verification') !== false,
            'Stock ledger records the required edit reason'
        );

        $validPost = $_POST;
        $_POST = array_merge($validPost, [
            'edit_reason' => 'Reason-only stock detail correction',
        ]);
        ob_start();
        $reasonOnlyController = new StockController();
        $reasonOnlyController->updateDetails();
        ob_end_clean();
        $reasonOnlyLedger = DB::fetch(
            "SELECT * FROM stock_ledger WHERE concern_id = ? AND variant_id = ? AND location = ? ORDER BY id DESC LIMIT 1",
            [$concernId, $variantId, $location]
        );
        $this->assert(
            (float)$reasonOnlyLedger['qty_in'] === 0.0
            && (float)$reasonOnlyLedger['qty_out'] === 0.0
            && strpos((string)($reasonOnlyLedger['note'] ?? ''), 'Reason-only stock detail correction') !== false,
            'A no-quantity edit is still recorded in the stock ledger with its reason'
        );

        echo "\nTesting stock edit price-order validation:\n";
        $validPost = $_POST;
        $invalidPrices = [
            ['price' => 100.00, 'mrp' => 300.00],
            ['price' => 250.00, 'mrp' => 250.00],
            ['price' => 251.00, 'mrp' => 250.00],
        ];
        foreach ($invalidPrices as $invalidPrice) {
            $_POST = array_merge($validPost, array_map('strval', $invalidPrice));
            ob_start();
            $invalidController = new StockController();
            $invalidController->updateDetails();
            ob_end_clean();
            $this->assert(
                strpos((string)($_SESSION['flash_error'] ?? ''), 'Cost Price < Selling Price < MRP') !== false,
                'Edit rejects price combinations outside the strict cost < selling < MRP order'
            );
        }
        $unchangedVariant = DB::fetch("SELECT cost_price, price, mrp FROM variants WHERE id = ?", [$variantId]);
        $this->assert(
            (float)$unchangedVariant['cost_price'] === 100.00
            && (float)$unchangedVariant['price'] === $updatedPrice
            && (float)$unchangedVariant['mrp'] === $updatedMrp,
            'Invalid price order leaves stored prices unchanged'
        );

        // Cleanup test data
        DB::query("DELETE FROM stock_ledger WHERE variant_id = ?", [$variantId]);
        DB::query("DELETE FROM stocks WHERE variant_id = ?", [$variantId]);
        DB::query("DELETE FROM variants WHERE id = ?", [$variantId]);
    }

    private function testStocksViewHtmlAndModals(): void
    {
        echo "\nTesting Stocks View HTML and Modal Markups:\n";

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [];

        ob_start();
        $controller = new StockController();
        $controller->index();
        $html = ob_get_clean();

        $this->assert(strpos($html, 'data-stock-view') !== false, 'HTML contains [data-stock-view] buttons');
        $this->assert(
            strpos($html, 'aria-label="View product details"') !== false
            && strpos($html, 'bi-eye" aria-hidden="true"') !== false
            && strpos($html, 'View Details</button>') === false,
            'View stock action is an accessible icon-only button'
        );
        $this->assert(
            strpos($html, 'data-stock-edit') !== false
            && strpos($html, 'aria-label="Edit details for ') !== false
            && strpos($html, 'bi-pencil-square" aria-hidden="true"') !== false
            && strpos($html, 'Edit</button>') === false,
            'Edit stock action is an accessible icon-only button'
        );
        $this->assert(
            strpos($html, 'data-stock-delete-form') !== false
            && strpos($html, 'aria-label="Remove stock for ') !== false
            && strpos($html, 'bi-trash" aria-hidden="true"') !== false
            && strpos($html, 'Remove</button>') === false,
            'Remove stock action is an accessible icon-only button'
        );
        $this->assert(strpos($html, 'stock-qr-trigger') !== false && strpos($html, '> QR') !== false, 'QR action remains labeled because it is not a CRUD operation');
        $this->assert(strpos($html, 'id="stockDetailsModal"') !== false, 'HTML contains #stockDetailsModal for viewing product and stock details');
        $this->assert(strpos($html, 'id="stockEditModal"') !== false, 'HTML contains #stockEditModal for editing all details');
        $this->assert(strpos($html, 'id="detailSourceHistory"') !== false, 'Details modal includes linked invoice and production history');
        $this->assert(strpos($html, 'id="stockEditSourceHistory"') !== false, 'Edit modal includes read-only linked invoice and production history');
        $this->assert(strpos($html, 'id="stockEditPurchaseInvoice"') !== false, 'Edit modal includes a purchase invoice selector');
        $this->assert(strpos($html, 'name="purchase_item_id"') !== false, 'Edit form submits the selected invoice line id');
        $this->assert(strpos($html, 'id="stockEditReason" name="edit_reason"') !== false, 'Edit modal requires an edit reason');
        $this->assert(strpos($html, 'Purchase Invoices') !== false && strpos($html, 'Production Records') !== false, 'History renderer covers invoice and production records');
        $this->assert(strpos($html, 'id="detailSupplierInvoiceNo"') === false, 'Details modal omits Supplier Invoice Number');
        $this->assert(strpos($html, 'id="detailAttachmentContainer"') === false, 'Details modal omits invoice attachments');
        $this->assert(strpos($html, 'id="stockEditName" readonly') !== false, 'Product Name is read-only in the edit modal');
        $this->assert(strpos($html, 'id="stockEditSku"') === false, 'Product Code is removed from the edit modal');
        $this->assert(strpos($html, 'id="stockEditCategory" readonly') !== false, 'Category is read-only in the edit modal');
        $this->assert(strpos($html, 'id="stockEditSubcategory" readonly') !== false, 'Subcategory is read-only in the edit modal');
        $this->assert(strpos($html, 'id="stockEditSubSubcategory" readonly') !== false, 'Sub-subcategory is read-only in the edit modal');
        $this->assert(strpos($html, 'id="stockEditSize" readonly') !== false, 'Size is read-only in the edit modal');
        $this->assert(strpos($html, 'id="stockEditColor" readonly') !== false, 'Color is read-only in the edit modal');
        $this->assert(strpos($html, 'id="stockEditHsn"') !== false, 'Edit modal includes HSN Code input');
        $this->assert(
            preg_match('/<input[^>]*id="stockEditHsn"[^>]*data-hsn-autocomplete[^>]*>/', $html) === 1,
            'HSN input uses the shared suggestion selector'
        );
        $this->assert(strpos($html, 'data-hsn-gst-target="#stockEditGstRate"') !== false && strpos($html, 'id="stockEditGstRate"') !== false, 'Selecting an HSN fills the read-only GST rate');
        $this->assert(strpos($html, "document.getElementById('stockEditGstRate').value = d.gstRate || '';") !== false, 'Existing GST rate is populated in the edit modal');
        $this->assert(strpos($html, 'id="stockEditPrice"') !== false, 'Edit modal includes Selling Price input');
        $this->assert(strpos($html, 'id="stockEditMrp" name="mrp"') !== false, 'MRP remains editable in the edit modal');
        $this->assert(strpos($html, 'if (data.variant) applyStockEditVariant(data.variant);') !== false, 'Edit modal hydrates effective price and MRP from live stock details');
        $this->assert(strpos($html, 'id="stockEditWeight" name="weight"') !== false, 'Unit Weight remains editable');
        $this->assert(strpos($html, 'id="stockEditQuantity"') !== false, 'Edit modal includes Live Stock Quantity input');
        $this->assert(strpos($html, 'Selling Price must be less than MRP.') !== false, 'Edit modal explains the selling-price limit');
        $this->assert(
            strpos($html, "document.getElementById('stockEditName').value = d.stockName || '';") !== false
            && strpos($html, "document.getElementById('stockEditCategory').value = d.categoryName || '';") !== false
            && strpos($html, "document.getElementById('stockEditSubSubcategory').value = d.subSubcategory || '';") !== false
            && strpos($html, 'stockEditLocationBadge') === false,
            'Edit modal fields populate without a missing-element JavaScript error'
        );
        $this->assert(strpos($html, '/m/stocks/update-details') !== false, 'Form action points to /m/stocks/update-details');
        $this->assert(strpos($html, 'data-bs-target="#bulkUndoComplementaryModal"') !== false, 'Bulk action bar contains Undo Complementary button');
        $this->assert(strpos($html, 'id="bulkUndoComplementaryModal"') !== false, 'HTML contains #bulkUndoComplementaryModal');
        $this->assert(strpos($html, '/m/stocks/bulk-unassign-complementary') !== false, 'Undo complementary form points to /m/stocks/bulk-unassign-complementary');
    }

    private function testBulkComplementaryAndUndo(): void
    {
        echo "\nTesting Bulk Complementary and Undo (/m/stocks/bulk-assign-complementary & /m/stocks/bulk-unassign-complementary):\n";

        $concernId = 4;
        $testSku = 'TEST-COMP-' . time();
        DB::query(
            "INSERT INTO variants (concern_id, product_code, name, cost_price, price, mrp, is_complementary, creation_date, status)
             VALUES (?, ?, ?, 100.00, 150.00, 200.00, 0, CURDATE(), 'active')",
            [$concernId, $testSku, 'Test Bulk Complementary Variant']
        );
        $variantId = (int)DB::pdo()->lastInsertId();
        $this->assert($variantId > 0, "Created test variant for complementary testing (ID: {$variantId})");

        // 1. Assign complementary
        $_POST = [
            'csrf_token' => Csrf::token(),
            'concern_id' => (string)$concernId,
            'variant_ids' => [(string)$variantId],
        ];

        ob_start();
        $controller = new StockController();
        $controller->bulkAssignComplementary();
        ob_end_clean();

        $assigned = DB::fetch("SELECT is_complementary FROM variants WHERE id = ?", [$variantId]);
        $this->assert((int)$assigned['is_complementary'] === 1, 'bulkAssignComplementary sets is_complementary = 1');

        // 2. Undo complementary (move back to normal)
        $_POST = [
            'csrf_token' => Csrf::token(),
            'concern_id' => (string)$concernId,
            'variant_ids' => [(string)$variantId],
        ];

        ob_start();
        $controller = new StockController();
        $controller->bulkUnassignComplementary();
        ob_end_clean();

        $unassigned = DB::fetch("SELECT is_complementary FROM variants WHERE id = ?", [$variantId]);
        $this->assert((int)$unassigned['is_complementary'] === 0, 'bulkUnassignComplementary restores is_complementary = 0 (moved into normal)');

        // Cleanup
        DB::query("DELETE FROM variants WHERE id = ?", [$variantId]);
    }
}

$test = new StockEditAllDetailsAndViewInvoiceTest();
$test->run();
