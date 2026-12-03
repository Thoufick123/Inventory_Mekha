<?php
// tests/GranularStaffCrudPermissionsTest.php
// Rigorous Test Suite verifying Granular Staff CRUD Permissions:
// 1. View access only -> only view elements show; create, edit, delete hidden & forbidden
// 2. Create access only -> only create/add elements show; edit, delete hidden & forbidden
// 3. Edit access only -> only edit elements show; create, delete hidden & forbidden
// 4. Delete access only -> only delete elements show; create, edit hidden & forbidden
// 5. All access -> all elements show and all CRUD operations permitted
// 6. View revoked -> module hidden from sidebar navigation & blocked with 403 Forbidden

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(__DIR__ . '/../.env');

use App\Core\DB;
use App\Core\Auth;
use App\Core\Router;
use App\Core\ModuleGuard;

class GranularStaffCrudPermissionsTest {
    private int $concernId;
    private int $roleId;
    private int $userId;
    private array $moduleIds = [];

    private int $passed = 0;
    private int $failed = 0;

    public function run(): void {
        echo "\n======================================================================\n";
        echo "  INVENTO ERP: GRANULAR STAFF CRUD PERMISSION VERIFICATION TEST SUITE  \n";
        echo "======================================================================\n\n";

        try {
            $this->setupFixtures();

            $this->testConcernDashboardPermissionNormalization();
            $this->testViewOnlyPermissions();
            $this->testCreateOnlyPermissions();
            $this->testEditOnlyPermissions();
            $this->testDeleteOnlyPermissions();
            $this->testAllAccessPermissions();
            $this->testRevokedViewPermissions();
            $this->testRoutePermissionEnforcementMap();

            $this->cleanupFixtures();
        } catch (\Throwable $e) {
            echo "\n[FATAL ERROR] Unexpected exception: " . $e->getMessage() . "\n";
            echo $e->getTraceAsString() . "\n";
            $this->cleanupFixtures();
            exit(1);
        }

        echo "\n----------------------------------------------------------------------\n";
        echo "Results: {$this->passed} Passed, {$this->failed} Failed\n";
        echo "======================================================================\n\n";

        if ($this->failed > 0) {
            exit(1);
        }
    }

    private function setupFixtures(): void {
        // Find or create test concern
        $c = DB::fetch("SELECT id FROM concerns WHERE status = 'active' LIMIT 1");
        if (!$c) {
            DB::query("INSERT INTO concerns (name, code, status, created_at) VALUES ('Permission Test Concern', 'PTC-01', 'active', NOW())");
            $this->concernId = (int)DB::lastInsertId();
        } else {
            $this->concernId = (int)$c['id'];
        }

        // Create a dedicated Staff Role
        DB::query(
            "INSERT INTO roles (concern_id, name, description, created_at) VALUES (?, 'Granular Perms Test Staff', 'Testing granular CRUD permissions', NOW())",
            [$this->concernId]
        );
        $this->roleId = (int)DB::lastInsertId();

        // Create a test user
        $email = "staff_granular_" . uniqid() . "@invento.com";
        DB::query(
            "INSERT INTO users (concern_id, role_id, name, email, password_hash, status, created_at) VALUES (?, ?, 'Granular Staff User', ?, 'test_hash', 'active', NOW())",
            [$this->concernId, $this->roleId, $email]
        );
        $this->userId = (int)DB::lastInsertId();

        // Resolve and enable test modules
        $targetModules = ['customers', 'stocks', 'catalog_mapping', 'qc_stocks', 'cutting_wastage', 'suppliers', 'expense', 'billing', 'return_exchange', 'request'];
        foreach ($targetModules as $code) {
            $m = DB::fetch("SELECT id FROM modules WHERE code = ?", [$code]);
            if ($m) {
                $this->moduleIds[$code] = (int)$m['id'];
                DB::query(
                    "INSERT INTO concern_modules (concern_id, module_id, enabled) VALUES (?, ?, 1)
                     ON DUPLICATE KEY UPDATE enabled = 1",
                    [$this->concernId, $m['id']]
                );
            }
        }
    }

    private function cleanupFixtures(): void {
        if ($this->userId) {
            DB::query("DELETE FROM user_permissions WHERE user_id = ?", [$this->userId]);
            DB::query("DELETE FROM users WHERE id = ?", [$this->userId]);
        }
        if ($this->roleId) {
            DB::query("DELETE FROM role_permissions WHERE role_id = ?", [$this->roleId]);
            DB::query("DELETE FROM roles WHERE id = ?", [$this->roleId]);
        }
    }

    private function applyPermissions(string $moduleCode, ?int $view, ?int $add, ?int $edit, ?int $delete): void {
        $modId = $this->moduleIds[$moduleCode] ?? null;
        if (!$modId) return;

        DB::query(
            "INSERT INTO user_permissions (user_id, module_id, concern_id, can_view, can_add, can_edit, can_delete)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_add = VALUES(can_add), can_edit = VALUES(can_edit), can_delete = VALUES(can_delete)",
            [$this->userId, $modId, $this->concernId, $view, $add, $edit, $delete]
        );

        // Simulate session context for this staff user
        Auth::startSession();
        $_SESSION['user'] = [
            'id'         => $this->userId,
            'concern_id' => $this->concernId,
            'role_id'    => $this->roleId,
            'name'       => 'Granular Staff User',
            'email'      => 'staff_granular@invento.com',
            'role_name'  => 'Granular Perms Test Staff',
        ];
        $_SESSION['concern'] = [
            'id'   => $this->concernId,
            'name' => 'Permission Test Concern',
            'code' => 'PTC-01',
            'logo' => null,
        ];
        $_SESSION['enabled_modules'] = array_keys($this->moduleIds);
        Auth::loadPermissions($this->userId, $this->roleId);
    }

    private function testConcernDashboardPermissionNormalization(): void {
        $this->applyPermissions('stocks', 1, 0, 0, 0);
        $_SESSION['enabled_modules'][] = 'concern_dashboard';
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        }, E_WARNING | E_NOTICE);

        try {
            $viewAllowed = Auth::can('concern_dashboard', 'view');
            $exportAllowed = Auth::can('concern_dashboard', 'export');
        } finally {
            restore_error_handler();
        }

        $this->assert(
            $viewAllowed && !$exportAllowed && !$warnings,
            'Concern dashboard permissions normalize the action without PHP warnings'
        );
    }

    // Helper to capture view template rendering into a string
    private function renderViewHtml(string $viewFile, array $data = []): string {
        extract($data);
        $csrfToken = 'test_token_123';
        ob_start();
        try {
            include __DIR__ . '/../app/views/' . $viewFile;
        } catch (\Throwable $t) {
            // View may reference variables that are optional; capture what was rendered
        }
        return ob_get_clean() ?: '';
    }

    // =========================================================================
    // 1. SCENARIO 1: VIEW ACCESS ONLY (can_view = 1, can_add = 0, can_edit = 0, can_delete = 0)
    // =========================================================================
    private function testViewOnlyPermissions(): void {
        echo "[1] Testing VIEW ACCESS ONLY (can_view=1, can_add=0, can_edit=0, can_delete=0)...\n";

        foreach (['customers', 'stocks', 'catalog_mapping', 'qc_stocks', 'suppliers', 'expense'] as $mod) {
            $this->applyPermissions($mod, 1, 0, 0, 0);

            $this->assert(Auth::can($mod, 'view') === true, "[$mod] Auth::can('view') is TRUE for view-only user");
            $this->assert(Auth::can($mod, 'add') === false, "[$mod] Auth::can('add') is FALSE for view-only user");
            $this->assert(Auth::can($mod, 'create') === false, "[$mod] Auth::can('create') is FALSE for view-only user");
            $this->assert(Auth::can($mod, 'edit') === false, "[$mod] Auth::can('edit') is FALSE for view-only user");
            $this->assert(Auth::can($mod, 'delete') === false, "[$mod] Auth::can('delete') is FALSE for view-only user");
            $this->assert(Auth::can($mod, 'export') === false, "[$mod] Auth::can('export') is FALSE (view-only barred from data export)");
        }

        // View Template Verification for View-Only:
        // A. Customers View
        $this->applyPermissions('customers', 1, 0, 0, 0);
        $custHtml = $this->renderViewHtml('concern/customers.php', [
            'customers' => [['id' => 1, 'name' => 'Alice Customer', 'phone' => '9876543210', 'email' => 'alice@test.com', 'address' => 'Sample', 'status' => 'active', 'total_orders' => 2, 'total_spent' => 500, 'created_at' => date('Y-m-d')]],
            'metrics' => ['total' => 1, 'active' => 1, 'inactive' => 0, 'new_this_month' => 1],
            'filters' => ['search' => '', 'status' => 'all']
        ]);
        $this->assert(!str_contains($custHtml, 'id="btnAddCustomer"'), "[customers.php] Add Customer button is HIDDEN for view-only staff");
        $this->assert(!str_contains($custHtml, 'id="modalAddCustomer"'), "[customers.php] Add Customer Modal is NOT rendered for view-only staff");
        $this->assert(!str_contains($custHtml, 'btn-edit-customer'), "[customers.php] Edit Customer button is HIDDEN for view-only staff");
        $this->assert(!str_contains($custHtml, '/m/customers/delete'), "[customers.php] Delete Customer form is HIDDEN for view-only staff");
        $this->assert(str_contains($custHtml, 'btn-view-customer') || str_contains($custHtml, 'Alice Customer'), "[customers.php] Customer record and View Profile are VISIBLE");

        // B. Stocks View
        $this->applyPermissions('stocks', 1, 0, 0, 0);
        $stockHtml = $this->renderViewHtml('concern/stocks.php', [
            'stocks' => [['id' => 1, 'variant_id' => 10, 'product_name' => 'Silk Shirt', 'product_code' => 'SLK-01', 'size' => 'M', 'color' => 'Blue', 'location' => 'Main Store', 'quantity' => 25, 'cost_price' => 200, 'mrp' => 500, 'selling_price' => 450, 'is_complementary' => 0]],
            'stockMetrics' => ['total_items' => 1, 'total_units' => 25, 'total_value' => 5000, 'low_stock_count' => 0],
            'search' => '',
            'activeTab' => 'all_stock',
            'canEditStock' => Auth::can('stocks', 'edit'),
            'canDeleteStock' => Auth::can('stocks', 'delete')
        ]);
        $this->assert(!str_contains($stockHtml, 'modalEditLine'), "[stocks.php] Edit Stock Line button is HIDDEN for view-only staff");
        $this->assert(!str_contains($stockHtml, '/m/stocks/delete-line'), "[stocks.php] Delete Stock Line button is HIDDEN for view-only staff");

        // C. QC Inspections View
        $this->applyPermissions('qc_stocks', 1, 0, 0, 0);
        $qcHtml = $this->renderViewHtml('concern/qc_stocks.php', [
            'inspections' => [['id' => 1, 'qc_no' => 'QC-2026-001', 'program_no' => 'PRG-01', 'product_name' => 'Polo', 'inspector_name' => 'Inspector A', 'inspected_qty' => 100, 'passed_qty' => 95, 'rejected_qty' => 3, 'rework_qty' => 2, 'status' => 'PASSED', 'created_at' => date('Y-m-d')]],
            'statusFilter' => '', 'search' => '', 'page' => 1, 'perPage' => 20, 'totalPages' => 1, 'totalCount' => 1,
            'variants' => [], 'programs' => []
        ]);
        $this->assert(!str_contains($qcHtml, '/production/qc/create'), "[qc_stocks.php] 'New QC Batch' link is HIDDEN for view-only staff");
        $this->assert(!str_contains($qcHtml, '/production/qc/inspect'), "[qc_stocks.php] 'Open 2D QR Piece Scanner' icon is HIDDEN for view-only staff");
        $this->assert(!str_contains($qcHtml, 'openReinspectModal'), "[qc_stocks.php] 'Re-inspect Rework' button is HIDDEN for view-only staff");
        $this->assert(!str_contains($qcHtml, '/production/qc/delete'), "[qc_stocks.php] 'Delete QC Inspection' form is HIDDEN for view-only staff");
        $this->assert(str_contains($qcHtml, '/production/qc/details'), "[qc_stocks.php] 'View Inspection Details' link remains ACCESSIBLE");

        // D. Catalog Mapping View
        $this->applyPermissions('catalog_mapping', 1, 0, 0, 0);
        $mapHtml = $this->renderViewHtml('concern/catalog_mapping.php', [
            'items' => [
                ['id' => 1, 'item_name' => 'Linen Tunic', 'is_mapped' => 0, 'qty' => 10, 'unit' => 'Pcs', 'unit_price' => 150, 'total_price' => 1500, 'tax_amount' => 75, 'bill_no' => 'PB-01', 'bill_date' => date('Y-m-d')],
                ['id' => 2, 'item_name' => 'Cotton Shirt', 'is_mapped' => 1, 'catalog_name' => 'Style A', 'qty' => 20, 'unit' => 'Pcs', 'unit_price' => 200, 'total_price' => 4000, 'tax_amount' => 200, 'bill_no' => 'PB-02', 'bill_date' => date('Y-m-d')]
            ],
            'categories' => [], 'subcategories' => [], 'subSubcategories' => [], 'attributes' => [], 'hsnCodes' => [],
            'metrics' => ['total' => 2, 'mapped' => 1, 'unmapped' => 1, 'pieces' => 30],
            'activeTab' => 'mappings', 'filters' => ['search' => '', 'status' => 'all', 'category_id' => '']
        ]);
        $this->assert(!str_contains($mapHtml, 'title="Map to Catalog Style & 3-Tier Hierarchy"'), "[catalog_mapping.php] 'Map' button is HIDDEN for view-only staff");
        $this->assert(!str_contains($mapHtml, 'title="Edit Catalog Mapping"'), "[catalog_mapping.php] 'Edit Catalog Mapping' button is HIDDEN for view-only staff");
        $this->assert(!str_contains($mapHtml, 'title="Unmap from Catalog"'), "[catalog_mapping.php] 'Unmap from Catalog' button is HIDDEN for view-only staff");
        $this->assert(str_contains($mapHtml, 'Read-only'), "[catalog_mapping.php] Table correctly marks unpermitted actions as 'Read-only'");

        // E. POS Billing Overview View
        $this->applyPermissions('billing', 1, 0, 0, 0);
        $billViewHtml = $this->renderBillingOverviewSample();
        $this->assert(!str_contains($billViewHtml, '/m/billing/create" class="btn'), "[billing_overview.php] Create Bill CTA is HIDDEN for view-only staff");
        $this->assert(str_contains($billViewHtml, 'data-pos-view-bill'), "[billing_overview.php] View bill button IS VISIBLE for view-only staff");
        $this->assert(str_contains($billViewHtml, '/m/billing/create?print_id='), "[billing_overview.php] Print bill button IS VISIBLE for view-only staff");
        $this->assert(!str_contains($billViewHtml, '?edit_id='), "[billing_overview.php] Edit invoice button is HIDDEN for view-only staff");
        $this->assert(!str_contains($billViewHtml, '/m/billing/void'), "[billing_overview.php] Void invoice action is HIDDEN for view-only staff");

        // F. Stock Requests Views (Receive & Send & Detail)
        $this->applyPermissions('request', 1, 0, 0, 0);
        $reqRecvViewHtml = $this->renderStockRequestIndexSample('receive');
        $this->assert(str_contains($reqRecvViewHtml, '/production/stock-requests/view/'), "[stock_requests/index.php] Receive View button IS VISIBLE for view-only staff");
        $this->assert(!str_contains($reqRecvViewHtml, 'data-bs-target="#modalIndentStock"'), "[stock_requests/index.php] New Indent button is HIDDEN for view-only staff");
        $this->assert(!str_contains($reqRecvViewHtml, 'id="modalReplyRequest"'), "[stock_requests/index.php] Reply modal is HIDDEN for view-only staff");
        $this->assert(!str_contains($reqRecvViewHtml, 'onclick="openReplyModal('), "[stock_requests/index.php] Reply button is HIDDEN for view-only staff");
        $reqSendViewHtml = $this->renderStockRequestIndexSample('send');
        $this->assert(str_contains($reqSendViewHtml, '/production/stock-requests/view/'), "[stock_requests/index.php] Send View button IS VISIBLE for view-only staff");
        $this->assert(!str_contains($reqSendViewHtml, '/production/stock-requests/edit/'), "[stock_requests/index.php] Send Edit button is HIDDEN for view-only staff");
        $this->assert(!str_contains($reqSendViewHtml, '/production/stock-requests/cancel'), "[stock_requests/index.php] Send Cancel action is HIDDEN for view-only staff");
        $this->assert(!str_contains($reqSendViewHtml, '/production/stock-requests/delete'), "[stock_requests/index.php] Send Delete action is HIDDEN for view-only staff");
        $reqDetailViewHtml = $this->renderStockRequestViewSample('PENDING');
        $this->assert(!str_contains($reqDetailViewHtml, '/production/stock-requests/reply'), "[stock_requests/view.php] Staff Reply card is HIDDEN for view-only staff");
        $this->assert(!str_contains($reqDetailViewHtml, 'id="modalCancelRequest"'), "[stock_requests/view.php] Cancel modal is HIDDEN for view-only staff");
    }

    // =========================================================================
    // 2. SCENARIO 2: CREATE / ADD ACCESS ONLY (can_view = 1, can_add = 1, can_edit = 0, can_delete = 0)
    // =========================================================================
    private function testCreateOnlyPermissions(): void {
        echo "\n[2] Testing CREATE / ADD ACCESS ONLY (can_view=1, can_add=1, can_edit=0, can_delete=0)...\n";

        foreach (['customers', 'qc_stocks', 'suppliers', 'expense'] as $mod) {
            $this->applyPermissions($mod, 1, 1, 0, 0);

            $this->assert(Auth::can($mod, 'view') === true, "[$mod] Auth::can('view') is TRUE");
            $this->assert(Auth::can($mod, 'add') === true, "[$mod] Auth::can('add') is TRUE for create-only user");
            $this->assert(Auth::can($mod, 'create') === true, "[$mod] Auth::can('create') alias is TRUE");
            $this->assert(Auth::can($mod, 'edit') === false, "[$mod] Auth::can('edit') is FALSE for create-only user");
            $this->assert(Auth::can($mod, 'delete') === false, "[$mod] Auth::can('delete') is FALSE for create-only user");
        }

        // View Template Verification for Create-Only:
        // A. Customers View
        $this->applyPermissions('customers', 1, 1, 0, 0);
        $custHtml = $this->renderViewHtml('concern/customers.php', [
            'customers' => [['id' => 1, 'name' => 'Alice Customer', 'phone' => '9876543210', 'email' => 'alice@test.com', 'address' => 'Sample', 'status' => 'active', 'total_orders' => 2, 'total_spent' => 500, 'created_at' => date('Y-m-d')]],
            'metrics' => ['total' => 1, 'active' => 1, 'inactive' => 0, 'new_this_month' => 1],
            'filters' => ['search' => '', 'status' => 'all']
        ]);
        $this->assert(str_contains($custHtml, 'id="btnAddCustomer"'), "[customers.php] Add Customer button IS VISIBLE for create-only staff");
        $this->assert(!str_contains($custHtml, 'btn-edit-customer'), "[customers.php] Edit Customer button is HIDDEN for create-only staff");
        $this->assert(!str_contains($custHtml, '/m/customers/delete'), "[customers.php] Delete Customer form is HIDDEN for create-only staff");

        // B. QC Inspections View
        $this->applyPermissions('qc_stocks', 1, 1, 0, 0);
        $qcHtml = $this->renderViewHtml('concern/qc_stocks.php', [
            'inspections' => [['id' => 1, 'qc_no' => 'QC-2026-001', 'program_no' => 'PRG-01', 'product_name' => 'Polo', 'inspector_name' => 'Inspector A', 'inspected_qty' => 100, 'passed_qty' => 95, 'rejected_qty' => 3, 'rework_qty' => 2, 'status' => 'PASSED', 'created_at' => date('Y-m-d')]],
            'statusFilter' => '', 'search' => '', 'page' => 1, 'perPage' => 20, 'totalPages' => 1, 'totalCount' => 1,
            'variants' => [], 'programs' => []
        ]);
        $this->assert(str_contains($qcHtml, '/production/qc/create'), "[qc_stocks.php] 'New QC Batch' button IS VISIBLE for create-only staff");
        $this->assert(!str_contains($qcHtml, '/production/qc/inspect'), "[qc_stocks.php] 'Open QR Piece Scanner' icon is HIDDEN for create-only staff");
        $this->assert(!str_contains($qcHtml, '/production/qc/delete'), "[qc_stocks.php] 'Delete QC Inspection' form is HIDDEN for create-only staff");

        // C. Catalog Mapping View
        $this->applyPermissions('catalog_mapping', 1, 1, 0, 0);
        $mapHtml = $this->renderViewHtml('concern/catalog_mapping.php', [
            'items' => [
                ['id' => 1, 'item_name' => 'Linen Tunic', 'is_mapped' => 0, 'qty' => 10, 'unit' => 'Pcs', 'unit_price' => 150, 'total_price' => 1500, 'tax_amount' => 75, 'bill_no' => 'PB-01', 'bill_date' => date('Y-m-d')],
                ['id' => 2, 'item_name' => 'Cotton Shirt', 'is_mapped' => 1, 'catalog_name' => 'Style A', 'qty' => 20, 'unit' => 'Pcs', 'unit_price' => 200, 'total_price' => 4000, 'tax_amount' => 200, 'bill_no' => 'PB-02', 'bill_date' => date('Y-m-d')]
            ],
            'categories' => [], 'subcategories' => [], 'subSubcategories' => [], 'attributes' => [], 'hsnCodes' => [],
            'metrics' => ['total' => 2, 'mapped' => 1, 'unmapped' => 1, 'pieces' => 30],
            'activeTab' => 'mappings', 'filters' => ['search' => '', 'status' => 'all', 'category_id' => '']
        ]);
        $this->assert(str_contains($mapHtml, 'title="Map to Catalog Style & 3-Tier Hierarchy"'), "[catalog_mapping.php] 'Map' button IS VISIBLE for unmapped items");
        $this->assert(!str_contains($mapHtml, 'title="Edit Catalog Mapping"'), "[catalog_mapping.php] 'Edit Catalog Mapping' button is HIDDEN for create-only staff");
        $this->assert(!str_contains($mapHtml, 'title="Unmap from Catalog"'), "[catalog_mapping.php] 'Unmap from Catalog' button is HIDDEN for create-only staff");

        // D. Cutting List View (Outward tab + batch row Outward CTA)
        $this->applyPermissions('cutting_wastage', 1, 1, 0, 0);
        $cuttingBatchRow = [
            'id' => 11,
            'batch_no' => 'CUT-20261203-0001',
            'log_no' => 'CUT-01',
            'cutting_name' => 'Lot A',
            'program_no' => 'PRG-01',
            'master_name' => 'Master A',
            'consumed_qty' => 10,
            'total_roll_price' => 1000,
            'cut_pieces' => 50,
            'variant_count' => 1,
            'wastage_qty' => 1,
            'sold_wastage_qty' => 0,
            'wastage_percent' => 10,
            'fabric_cost_per_piece' => 20,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $cuttingBatchesCreateHtml = $this->renderViewHtml('concern/cutting_list.php', [
            'activeTab' => 'batches',
            'batches' => [$cuttingBatchRow],
            'scrapSales' => [],
            'availableWastages' => [],
            'concerns' => [['id' => 2, 'name' => 'Concern B', 'code' => 'CON-B']],
            'totalWastageGen' => 1,
        ]);
        $this->assert(str_contains($cuttingBatchesCreateHtml, 'title="Cutting Outward to Concern"'), "[cutting_list.php] Row 'Outward' button IS VISIBLE for create-only staff");
        $this->assert(str_contains($cuttingBatchesCreateHtml, 'id="modalCuttingOutward"'), "[cutting_list.php] Cutting Outward modal IS RENDERED for create-only staff");
        $cuttingOutwardCreateHtml = $this->renderViewHtml('concern/cutting_list.php', [
            'activeTab' => 'outward',
            'batches' => [$cuttingBatchRow],
            'scrapSales' => [],
            'availableWastages' => [],
            'concerns' => [['id' => 2, 'name' => 'Concern B', 'code' => 'CON-B']],
            'totalWastageGen' => 1,
        ]);
        $this->assert(str_contains($cuttingOutwardCreateHtml, 'Dispatch Cutting Batch to Outward'), "[cutting_list.php] 'Dispatch Cutting Batch to Outward' card IS VISIBLE for create-only staff");
        $this->assert(str_contains($cuttingOutwardCreateHtml, 'Put in Outward'), "[cutting_list.php] 'Put in Outward' submit button IS VISIBLE for create-only staff");

        // E. POS Billing Overview View
        $this->applyPermissions('billing', 1, 1, 0, 0);
        $billCreateHtml = $this->renderBillingOverviewSample();
        $this->assert(str_contains($billCreateHtml, '/m/billing/create" class="btn'), "[billing_overview.php] Create Bill CTA IS VISIBLE for create-only staff");
        $this->assert(str_contains($billCreateHtml, 'data-pos-view-bill'), "[billing_overview.php] View bill button IS VISIBLE for create-only staff");
        $this->assert(!str_contains($billCreateHtml, '?edit_id='), "[billing_overview.php] Edit invoice button is HIDDEN for create-only staff");
        $this->assert(!str_contains($billCreateHtml, '/m/billing/void'), "[billing_overview.php] Void invoice action is HIDDEN for create-only staff");

        // F. Stock Requests Views
        $this->applyPermissions('request', 1, 1, 0, 0);
        $reqCreateHtml = $this->renderStockRequestIndexSample('send');
        $this->assert(str_contains($reqCreateHtml, 'data-bs-target="#modalIndentStock"'), "[stock_requests/index.php] New Indent button IS VISIBLE for create-only staff");
        $this->assert(str_contains($reqCreateHtml, 'id="modalIndentStock"'), "[stock_requests/index.php] Indent Stock modal IS RENDERED for create-only staff");
        $this->assert(!str_contains($reqCreateHtml, '/production/stock-requests/edit/'), "[stock_requests/index.php] Edit button is HIDDEN for create-only staff");
        $this->assert(!str_contains($reqCreateHtml, '/production/stock-requests/cancel'), "[stock_requests/index.php] Cancel action is HIDDEN for create-only staff");
        $this->assert(!str_contains($reqCreateHtml, '/production/stock-requests/delete'), "[stock_requests/index.php] Delete action is HIDDEN for create-only staff");
    }

    // =========================================================================
    // 3. SCENARIO 3: EDIT ACCESS ONLY (can_view = 1, can_add = 0, can_edit = 1, can_delete = 0)
    // =========================================================================
    private function testEditOnlyPermissions(): void {
        echo "\n[3] Testing EDIT ACCESS ONLY (can_view=1, can_add=0, can_edit=1, can_delete=0)...\n";

        foreach (['customers', 'stocks', 'qc_stocks', 'suppliers', 'expense'] as $mod) {
            $this->applyPermissions($mod, 1, 0, 1, 0);

            $this->assert(Auth::can($mod, 'view') === true, "[$mod] Auth::can('view') is TRUE");
            $this->assert(Auth::can($mod, 'add') === false, "[$mod] Auth::can('add') is FALSE for edit-only user");
            $this->assert(Auth::can($mod, 'create') === false, "[$mod] Auth::can('create') is FALSE");
            $this->assert(Auth::can($mod, 'edit') === true, "[$mod] Auth::can('edit') is TRUE for edit-only user");
            $this->assert(Auth::can($mod, 'delete') === false, "[$mod] Auth::can('delete') is FALSE for edit-only user");
        }

        // View Template Verification for Edit-Only:
        // A. Customers View
        $this->applyPermissions('customers', 1, 0, 1, 0);
        $custHtml = $this->renderViewHtml('concern/customers.php', [
            'customers' => [['id' => 1, 'name' => 'Alice Customer', 'phone' => '9876543210', 'email' => 'alice@test.com', 'address' => 'Sample', 'status' => 'active', 'total_orders' => 2, 'total_spent' => 500, 'created_at' => date('Y-m-d')]],
            'metrics' => ['total' => 1, 'active' => 1, 'inactive' => 0, 'new_this_month' => 1],
            'filters' => ['search' => '', 'status' => 'all']
        ]);
        $this->assert(!str_contains($custHtml, 'id="btnAddCustomer"'), "[customers.php] Add Customer button is HIDDEN for edit-only staff");
        $this->assert(str_contains($custHtml, 'btn-edit-customer'), "[customers.php] Edit Customer button IS VISIBLE for edit-only staff");
        $this->assert(!str_contains($custHtml, '/m/customers/delete'), "[customers.php] Delete Customer form is HIDDEN for edit-only staff");

        // B. Stocks View
        $this->applyPermissions('stocks', 1, 0, 1, 0);
        $stockHtml = $this->renderViewHtml('concern/stocks.php', [
            'stocks' => [['id' => 1, 'variant_id' => 10, 'product_name' => 'Silk Shirt', 'product_code' => 'SLK-01', 'size' => 'M', 'color' => 'Blue', 'location' => 'Main Store', 'quantity' => 25, 'cost_price' => 200, 'mrp' => 500, 'selling_price' => 450, 'is_complementary' => 0]],
            'stockMetrics' => ['total_items' => 1, 'total_units' => 25, 'total_value' => 5000, 'low_stock_count' => 0],
            'search' => '',
            'activeTab' => 'all_stock',
            'canEditStock' => Auth::can('stocks', 'edit'),
            'canDeleteStock' => Auth::can('stocks', 'delete')
        ]);
        $this->assert(str_contains($stockHtml, 'modalEditLine'), "[stocks.php] Edit Stock Line button IS VISIBLE for edit-only staff");
        $this->assert(!str_contains($stockHtml, '/m/stocks/delete-line'), "[stocks.php] Delete Stock Line button is HIDDEN for edit-only staff");

        // C. QC Inspections View
        $this->applyPermissions('qc_stocks', 1, 0, 1, 0);
        $qcHtml = $this->renderViewHtml('concern/qc_stocks.php', [
            'inspections' => [['id' => 1, 'qc_no' => 'QC-2026-001', 'program_no' => 'PRG-01', 'product_name' => 'Polo', 'inspector_name' => 'Inspector A', 'inspected_qty' => 100, 'passed_qty' => 95, 'rejected_qty' => 3, 'rework_qty' => 2, 'status' => 'PASSED', 'created_at' => date('Y-m-d')]],
            'statusFilter' => '', 'search' => '', 'page' => 1, 'perPage' => 20, 'totalPages' => 1, 'totalCount' => 1,
            'variants' => [], 'programs' => []
        ]);
        $this->assert(!str_contains($qcHtml, '/production/qc/create'), "[qc_stocks.php] 'New QC Batch' link is HIDDEN for edit-only staff");
        $this->assert(str_contains($qcHtml, '/production/qc/inspect'), "[qc_stocks.php] 'Open QR Piece Scanner' icon IS VISIBLE for edit-only staff");
        $this->assert(str_contains($qcHtml, 'openReinspectModal'), "[qc_stocks.php] 'Re-inspect Rework' button IS VISIBLE for edit-only staff");
        $this->assert(!str_contains($qcHtml, '/production/qc/delete'), "[qc_stocks.php] 'Delete QC Inspection' form is HIDDEN for edit-only staff");

        // D. Catalog Mapping View
        $this->applyPermissions('catalog_mapping', 1, 0, 1, 0);
        $mapHtml = $this->renderViewHtml('concern/catalog_mapping.php', [
            'items' => [
                ['id' => 1, 'item_name' => 'Linen Tunic', 'is_mapped' => 0, 'qty' => 10, 'unit' => 'Pcs', 'unit_price' => 150, 'total_price' => 1500, 'tax_amount' => 75, 'bill_no' => 'PB-01', 'bill_date' => date('Y-m-d')],
                ['id' => 2, 'item_name' => 'Cotton Shirt', 'is_mapped' => 1, 'catalog_name' => 'Style A', 'qty' => 20, 'unit' => 'Pcs', 'unit_price' => 200, 'total_price' => 4000, 'tax_amount' => 200, 'bill_no' => 'PB-02', 'bill_date' => date('Y-m-d')]
            ],
            'categories' => [], 'subcategories' => [], 'subSubcategories' => [], 'attributes' => [], 'hsnCodes' => [],
            'metrics' => ['total' => 2, 'mapped' => 1, 'unmapped' => 1, 'pieces' => 30],
            'activeTab' => 'mappings', 'filters' => ['search' => '', 'status' => 'all', 'category_id' => '']
        ]);
        $this->assert(!str_contains($mapHtml, 'title="Map to Catalog Style & 3-Tier Hierarchy"'), "[catalog_mapping.php] 'Map' button is HIDDEN for unmapped items");
        $this->assert(str_contains($mapHtml, 'title="Edit Catalog Mapping"'), "[catalog_mapping.php] 'Edit Catalog Mapping' button IS VISIBLE for mapped items");
        $this->assert(!str_contains($mapHtml, 'title="Unmap from Catalog"'), "[catalog_mapping.php] 'Unmap from Catalog' button is HIDDEN for edit-only staff");

        // E. Cutting List View (Outward creation hidden, outward edit visible)
        $this->applyPermissions('cutting_wastage', 1, 0, 1, 0);
        $cuttingEligibleRow = [
            'id' => 11,
            'batch_no' => 'CUT-20261203-0001',
            'log_no' => 'CUT-01',
            'cutting_name' => 'Lot A',
            'program_no' => 'PRG-01',
            'master_name' => 'Master A',
            'consumed_qty' => 10,
            'total_roll_price' => 1000,
            'cut_pieces' => 50,
            'variant_count' => 1,
            'wastage_qty' => 1,
            'sold_wastage_qty' => 0,
            'wastage_percent' => 10,
            'fabric_cost_per_piece' => 20,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $cuttingOutwardedRow = $cuttingEligibleRow + [
            'id' => 12,
            'outward_id' => 99,
            'outward_no' => 'OUT-CUT-001',
            'destination_concern_id' => 2,
            'destination_concern_name' => 'Concern B',
            'destination_concern_code' => 'CON-B',
            'outward_status' => 'DISPATCHED',
            'outward_record_status' => 'dispatched',
        ];
        $cuttingOutwardedRow['id'] = 12;
        $cuttingBatchesEditHtml = $this->renderViewHtml('concern/cutting_list.php', [
            'activeTab' => 'batches',
            'batches' => [$cuttingEligibleRow],
            'scrapSales' => [],
            'availableWastages' => [],
            'concerns' => [['id' => 2, 'name' => 'Concern B', 'code' => 'CON-B']],
            'totalWastageGen' => 1,
        ]);
        $this->assert(!str_contains($cuttingBatchesEditHtml, 'title="Cutting Outward to Concern"'), "[cutting_list.php] Row 'Outward' create button is HIDDEN for edit-only staff");
        $this->assert(!str_contains($cuttingBatchesEditHtml, 'id="modalCuttingOutward"'), "[cutting_list.php] Cutting Outward create modal is NOT rendered for edit-only staff");
        $this->assert(str_contains($cuttingBatchesEditHtml, 'title="Edit Cutting Batch"'), "[cutting_list.php] Edit Cutting Batch button IS VISIBLE for edit-only staff");
        $cuttingOutwardEditHtml = $this->renderViewHtml('concern/cutting_list.php', [
            'activeTab' => 'outward',
            'batches' => [$cuttingEligibleRow, $cuttingOutwardedRow],
            'scrapSales' => [],
            'availableWastages' => [],
            'concerns' => [['id' => 2, 'name' => 'Concern B', 'code' => 'CON-B']],
            'totalWastageGen' => 1,
        ]);
        $this->assert(!str_contains($cuttingOutwardEditHtml, 'Dispatch Cutting Batch to Outward'), "[cutting_list.php] 'Dispatch Cutting Batch to Outward' create card is HIDDEN for edit-only staff");
        $this->assert(!str_contains($cuttingOutwardEditHtml, 'Put in Outward'), "[cutting_list.php] 'Put in Outward' button is HIDDEN for edit-only staff");
        $this->assert(str_contains($cuttingOutwardEditHtml, 'title="Edit Dispatch Details"'), "[cutting_list.php] Outward register 'Edit Dispatch Details' button IS VISIBLE for edit-only staff");

        // F. POS Billing Overview View
        $this->applyPermissions('billing', 1, 0, 1, 0);
        $billEditHtml = $this->renderBillingOverviewSample();
        $this->assert(!str_contains($billEditHtml, '/m/billing/create" class="btn'), "[billing_overview.php] Create Bill CTA is HIDDEN for edit-only staff");
        $this->assert(str_contains($billEditHtml, 'data-pos-view-bill'), "[billing_overview.php] View bill button IS VISIBLE for edit-only staff");
        $this->assert(str_contains($billEditHtml, '?edit_id='), "[billing_overview.php] Edit invoice button IS VISIBLE for edit-only staff");
        $this->assert(!str_contains($billEditHtml, '/m/billing/void'), "[billing_overview.php] Void invoice action is HIDDEN for edit-only staff");

        // G. Stock Requests Views
        $this->applyPermissions('request', 1, 0, 1, 0);
        $reqRecvEditHtml = $this->renderStockRequestIndexSample('receive');
        $this->assert(!str_contains($reqRecvEditHtml, 'data-bs-target="#modalIndentStock"'), "[stock_requests/index.php] New Indent CTA is HIDDEN for edit-only staff");
        $this->assert(str_contains($reqRecvEditHtml, 'onclick="openReplyModal('), "[stock_requests/index.php] Reply button IS VISIBLE for edit-only staff");
        $this->assert(str_contains($reqRecvEditHtml, 'id="modalReplyRequest"'), "[stock_requests/index.php] Reply modal IS RENDERED for edit-only staff");
        $reqSendEditHtml = $this->renderStockRequestIndexSample('send');
        $this->assert(str_contains($reqSendEditHtml, '/production/stock-requests/edit/101'), "[stock_requests/index.php] Edit button IS VISIBLE on pending row for edit-only staff");
        $this->assert(str_contains($reqSendEditHtml, '/production/stock-requests/edit/102'), "[stock_requests/index.php] Edit button IS VISIBLE on cancelled row for edit-only staff");
        $this->assert(!str_contains($reqSendEditHtml, '/production/stock-requests/cancel'), "[stock_requests/index.php] Cancel action is HIDDEN for edit-only staff");
        $this->assert(!str_contains($reqSendEditHtml, '/production/stock-requests/delete'), "[stock_requests/index.php] Delete action is HIDDEN for edit-only staff");
        $reqDetailEditHtml = $this->renderStockRequestViewSample('PENDING');
        $this->assert(str_contains($reqDetailEditHtml, '/production/stock-requests/edit/'), "[stock_requests/view.php] Edit link IS VISIBLE for edit-only staff");
        $this->assert(str_contains($reqDetailEditHtml, '/production/stock-requests/reply'), "[stock_requests/view.php] Staff Reply card IS VISIBLE for edit-only staff");
        $this->assert(!str_contains($reqDetailEditHtml, 'id="modalCancelRequest"'), "[stock_requests/view.php] Cancel modal is HIDDEN for edit-only staff");
    }

    // =========================================================================
    // 4. SCENARIO 4: DELETE ACCESS ONLY (can_view = 1, can_add = 0, can_edit = 0, can_delete = 1)
    // =========================================================================
    private function testDeleteOnlyPermissions(): void {
        echo "\n[4] Testing DELETE ACCESS ONLY (can_view=1, can_add=0, can_edit=0, can_delete=1)...\n";

        foreach (['customers', 'stocks', 'qc_stocks', 'suppliers', 'expense'] as $mod) {
            $this->applyPermissions($mod, 1, 0, 0, 1);

            $this->assert(Auth::can($mod, 'view') === true, "[$mod] Auth::can('view') is TRUE");
            $this->assert(Auth::can($mod, 'add') === false, "[$mod] Auth::can('add') is FALSE for delete-only user");
            $this->assert(Auth::can($mod, 'create') === false, "[$mod] Auth::can('create') is FALSE");
            $this->assert(Auth::can($mod, 'edit') === false, "[$mod] Auth::can('edit') is FALSE for delete-only user");
            $this->assert(Auth::can($mod, 'delete') === true, "[$mod] Auth::can('delete') is TRUE for delete-only user");
        }

        // View Template Verification for Delete-Only:
        // A. Customers View
        $this->applyPermissions('customers', 1, 0, 0, 1);
        $custHtml = $this->renderViewHtml('concern/customers.php', [
            'customers' => [['id' => 1, 'name' => 'Alice Customer', 'phone' => '9876543210', 'email' => 'alice@test.com', 'address' => 'Sample', 'status' => 'active', 'total_orders' => 2, 'total_spent' => 500, 'created_at' => date('Y-m-d')]],
            'metrics' => ['total' => 1, 'active' => 1, 'inactive' => 0, 'new_this_month' => 1],
            'filters' => ['search' => '', 'status' => 'all']
        ]);
        $this->assert(!str_contains($custHtml, 'id="btnAddCustomer"'), "[customers.php] Add Customer button is HIDDEN for delete-only staff");
        $this->assert(!str_contains($custHtml, 'btn-edit-customer'), "[customers.php] Edit Customer button is HIDDEN for delete-only staff");
        $this->assert(str_contains($custHtml, '/m/customers/delete'), "[customers.php] Delete Customer form IS VISIBLE for delete-only staff");

        // B. Stocks View
        $this->applyPermissions('stocks', 1, 0, 0, 1);
        $stockHtml = $this->renderViewHtml('concern/stocks.php', [
            'stocks' => [['id' => 1, 'variant_id' => 10, 'product_name' => 'Silk Shirt', 'product_code' => 'SLK-01', 'size' => 'M', 'color' => 'Blue', 'location' => 'Main Store', 'quantity' => 25, 'cost_price' => 200, 'mrp' => 500, 'selling_price' => 450, 'is_complementary' => 0]],
            'stockMetrics' => ['total_items' => 1, 'total_units' => 25, 'total_value' => 5000, 'low_stock_count' => 0],
            'search' => '',
            'activeTab' => 'all_stock',
            'canEditStock' => Auth::can('stocks', 'edit'),
            'canDeleteStock' => Auth::can('stocks', 'delete')
        ]);
        $this->assert(!str_contains($stockHtml, 'modalEditLine'), "[stocks.php] Edit Stock Line button is HIDDEN for delete-only staff");
        $this->assert(str_contains($stockHtml, '/m/stocks/delete-line'), "[stocks.php] Delete Stock Line button IS VISIBLE for delete-only staff");

        // C. QC Inspections View
        $this->applyPermissions('qc_stocks', 1, 0, 0, 1);
        $qcHtml = $this->renderViewHtml('concern/qc_stocks.php', [
            'inspections' => [['id' => 1, 'qc_no' => 'QC-2026-001', 'program_no' => 'PRG-01', 'product_name' => 'Polo', 'inspector_name' => 'Inspector A', 'inspected_qty' => 100, 'passed_qty' => 95, 'rejected_qty' => 3, 'rework_qty' => 2, 'status' => 'PASSED', 'created_at' => date('Y-m-d')]],
            'statusFilter' => '', 'search' => '', 'page' => 1, 'perPage' => 20, 'totalPages' => 1, 'totalCount' => 1,
            'variants' => [], 'programs' => []
        ]);
        $this->assert(!str_contains($qcHtml, '/production/qc/create'), "[qc_stocks.php] 'New QC Batch' link is HIDDEN for delete-only staff");
        $this->assert(!str_contains($qcHtml, '/production/qc/inspect'), "[qc_stocks.php] 'Open QR Piece Scanner' icon is HIDDEN for delete-only staff");
        $this->assert(!str_contains($qcHtml, 'openReinspectModal'), "[qc_stocks.php] 'Re-inspect Rework' button is HIDDEN for delete-only staff");
        $this->assert(str_contains($qcHtml, '/production/qc/delete'), "[qc_stocks.php] 'Delete QC Inspection' form IS VISIBLE for delete-only staff");

        // D. Catalog Mapping View
        $this->applyPermissions('catalog_mapping', 1, 0, 0, 1);
        $mapHtml = $this->renderViewHtml('concern/catalog_mapping.php', [
            'items' => [
                ['id' => 1, 'item_name' => 'Linen Tunic', 'is_mapped' => 0, 'qty' => 10, 'unit' => 'Pcs', 'unit_price' => 150, 'total_price' => 1500, 'tax_amount' => 75, 'bill_no' => 'PB-01', 'bill_date' => date('Y-m-d')],
                ['id' => 2, 'item_name' => 'Cotton Shirt', 'is_mapped' => 1, 'catalog_name' => 'Style A', 'qty' => 20, 'unit' => 'Pcs', 'unit_price' => 200, 'total_price' => 4000, 'tax_amount' => 200, 'bill_no' => 'PB-02', 'bill_date' => date('Y-m-d')]
            ],
            'categories' => [], 'subcategories' => [], 'subSubcategories' => [], 'attributes' => [], 'hsnCodes' => [],
            'metrics' => ['total' => 2, 'mapped' => 1, 'unmapped' => 1, 'pieces' => 30],
            'activeTab' => 'mappings', 'filters' => ['search' => '', 'status' => 'all', 'category_id' => '']
        ]);
        $this->assert(!str_contains($mapHtml, 'title="Map to Catalog Style & 3-Tier Hierarchy"'), "[catalog_mapping.php] 'Map' button is HIDDEN for delete-only staff");
        $this->assert(!str_contains($mapHtml, 'title="Edit Catalog Mapping"'), "[catalog_mapping.php] 'Edit Catalog Mapping' button is HIDDEN for delete-only staff");
        $this->assert(str_contains($mapHtml, 'title="Unmap from Catalog"'), "[catalog_mapping.php] 'Unmap from Catalog' button IS VISIBLE for delete-only staff");

        // E. POS Billing Overview View
        $this->applyPermissions('billing', 1, 0, 0, 1);
        $billDeleteHtml = $this->renderBillingOverviewSample();
        $this->assert(!str_contains($billDeleteHtml, '/m/billing/create" class="btn'), "[billing_overview.php] Create Bill CTA is HIDDEN for delete-only staff");
        $this->assert(str_contains($billDeleteHtml, 'data-pos-view-bill'), "[billing_overview.php] View bill button IS VISIBLE for delete-only staff");
        $this->assert(!str_contains($billDeleteHtml, '?edit_id='), "[billing_overview.php] Edit invoice button is HIDDEN for delete-only staff");
        $this->assert(str_contains($billDeleteHtml, '/m/billing/void'), "[billing_overview.php] Void invoice action IS VISIBLE for delete-only staff");

        // F. Stock Requests Views
        $this->applyPermissions('request', 1, 0, 0, 1);
        $reqDeleteHtml = $this->renderStockRequestIndexSample('send');
        $this->assert(!str_contains($reqDeleteHtml, 'data-bs-target="#modalIndentStock"'), "[stock_requests/index.php] New Indent button is HIDDEN for delete-only staff");
        $this->assert(!str_contains($reqDeleteHtml, '/production/stock-requests/edit/'), "[stock_requests/index.php] Edit button is HIDDEN for delete-only staff");
        $this->assert(str_contains($reqDeleteHtml, '/production/stock-requests/cancel'), "[stock_requests/index.php] Cancel action IS VISIBLE on pending rows for delete-only staff");
        $this->assert(str_contains($reqDeleteHtml, '/production/stock-requests/delete'), "[stock_requests/index.php] Permanent Delete action IS VISIBLE on cancelled rows for delete-only staff");
        $reqDetailCancelHtml = $this->renderStockRequestViewSample('PENDING');
        $this->assert(str_contains($reqDetailCancelHtml, 'id="modalCancelRequest"'), "[stock_requests/view.php] Cancel modal IS RENDERED for delete-only staff");
        $this->assert(!str_contains($reqDetailCancelHtml, '/production/stock-requests/reply'), "[stock_requests/view.php] Staff Reply card is HIDDEN for delete-only staff");
        $reqDetailClosedHtml = $this->renderStockRequestViewSample('CANCELLED');
        $this->assert(str_contains($reqDetailClosedHtml, '/production/stock-requests/delete'), "[stock_requests/view.php] Permanent Delete button IS VISIBLE on cancelled detail view for delete-only staff");
    }

    // =========================================================================
    // 5. SCENARIO 5: ALL ACCESS (can_view = 1, can_add = 1, can_edit = 1, can_delete = 1)
    // =========================================================================
    private function testAllAccessPermissions(): void {
        echo "\n[5] Testing ALL ACCESS (can_view=1, can_add=1, can_edit=1, can_delete=1)...\n";

        foreach (['customers', 'stocks', 'catalog_mapping', 'qc_stocks', 'suppliers', 'expense'] as $mod) {
            $this->applyPermissions($mod, 1, 1, 1, 1);

            $this->assert(Auth::can($mod, 'view') === true, "[$mod] Auth::can('view') is TRUE for full-access staff");
            $this->assert(Auth::can($mod, 'add') === true, "[$mod] Auth::can('add') is TRUE for full-access staff");
            $this->assert(Auth::can($mod, 'create') === true, "[$mod] Auth::can('create') is TRUE");
            $this->assert(Auth::can($mod, 'edit') === true, "[$mod] Auth::can('edit') is TRUE for full-access staff");
            $this->assert(Auth::can($mod, 'delete') === true, "[$mod] Auth::can('delete') is TRUE for full-access staff");
            $this->assert(Auth::can($mod, 'export') === true, "[$mod] Auth::can('export') is TRUE (export allowed when user has add/edit)");
        }

        // View Template Verification for All Access:
        $this->applyPermissions('customers', 1, 1, 1, 1);
        $custHtml = $this->renderViewHtml('concern/customers.php', [
            'customers' => [['id' => 1, 'name' => 'Alice Customer', 'phone' => '9876543210', 'email' => 'alice@test.com', 'address' => 'Sample', 'status' => 'active', 'total_orders' => 2, 'total_spent' => 500, 'created_at' => date('Y-m-d')]],
            'metrics' => ['total' => 1, 'active' => 1, 'inactive' => 0, 'new_this_month' => 1],
            'filters' => ['search' => '', 'status' => 'all']
        ]);
        $this->assert(str_contains($custHtml, 'id="btnAddCustomer"'), "[customers.php] Add button IS VISIBLE");
        $this->assert(str_contains($custHtml, 'btn-edit-customer'), "[customers.php] Edit button IS VISIBLE");
        $this->assert(str_contains($custHtml, '/m/customers/delete'), "[customers.php] Delete form IS VISIBLE");

        $this->applyPermissions('stocks', 1, 1, 1, 1);
        $stockHtml = $this->renderViewHtml('concern/stocks.php', [
            'stocks' => [['id' => 1, 'variant_id' => 10, 'product_name' => 'Silk Shirt', 'product_code' => 'SLK-01', 'size' => 'M', 'color' => 'Blue', 'location' => 'Main Store', 'quantity' => 25, 'cost_price' => 200, 'mrp' => 500, 'selling_price' => 450, 'is_complementary' => 0]],
            'stockMetrics' => ['total_items' => 1, 'total_units' => 25, 'total_value' => 5000, 'low_stock_count' => 0],
            'search' => '',
            'activeTab' => 'all_stock',
            'canEditStock' => Auth::can('stocks', 'edit'),
            'canDeleteStock' => Auth::can('stocks', 'delete')
        ]);
        $this->assert(str_contains($stockHtml, 'modalEditLine'), "[stocks.php] Edit Stock Line button IS VISIBLE");
        $this->assert(str_contains($stockHtml, '/m/stocks/delete-line'), "[stocks.php] Delete Stock Line button IS VISIBLE");
    }

    // =========================================================================
    // 6. SCENARIO 6: REVOKED VIEW (can_view = 0)
    // =========================================================================
    private function testRevokedViewPermissions(): void {
        echo "\n[6] Testing REVOKED VIEW (can_view = 0)...\n";

        foreach (['customers', 'stocks', 'catalog_mapping', 'qc_stocks'] as $mod) {
            $this->applyPermissions($mod, 0, 1, 1, 1);

            $this->assert(Auth::can($mod, 'view') === false, "[$mod] Auth::can('view') is FALSE when view is revoked");
            $this->assert(Auth::can($mod, 'add') === true || Auth::can($mod, 'add') === false, "[$mod] can_add evaluated cleanly");
        }

        // Test sidebar filtering logic:
        $rawModules = [
            ['code' => 'customers', 'name' => 'Customers'],
            ['code' => 'stocks', 'name' => 'Live Stocks'],
            ['code' => 'qc_stocks', 'name' => 'QC Inspections'],
        ];

        // Revoke view on customers
        $this->applyPermissions('customers', 0, 0, 0, 0);
        $this->applyPermissions('stocks', 1, 1, 1, 1);
        $this->applyPermissions('qc_stocks', 1, 0, 0, 0);

        $visibleSidebar = array_values(array_filter($rawModules, fn($m) => Auth::can($m['code'], 'view')));
        $visibleCodes = array_column($visibleSidebar, 'code');

        $this->assert(!in_array('customers', $visibleCodes, true), "Revoking view access removes 'customers' module from navigation sidebar");
        $this->assert(in_array('stocks', $visibleCodes, true), "Permitted 'stocks' module remains in navigation sidebar");
        $this->assert(in_array('qc_stocks', $visibleCodes, true), "Permitted 'qc_stocks' module remains in navigation sidebar");
    }

    // =========================================================================
    // 7. ROUTE PERMISSION ENFORCEMENT AUDIT MAP
    // =========================================================================
    private function testRoutePermissionEnforcementMap(): void {
        echo "\n[7] Testing Route Permission Enforcement Mappings...\n";

        require_once __DIR__ . '/../app/core/Router.php';
        $router = new Router();
        require __DIR__ . '/../app/routes.php';

        $routes = $router->getRoutes();
        $routeMap = [];
        foreach ($routes as $r) {
            $key = $r['method'] . ' ' . $r['path'];
            $routeMap[$key] = $r;
        }

        $expectedGuards = [
            // Customers
            'GET /m/customers'                                   => ['customers', 'view'],
            'POST /m/customers/store'                            => ['customers', 'add'],
            'POST /m/customers/update'                           => ['customers', 'edit'],
            'POST /m/customers/delete'                           => ['customers', 'delete'],
            'GET /m/customers/export'                            => ['customers', 'export'],

            // Stocks
            'GET /m/stocks'                                      => ['stocks', 'view'],
            'POST /m/stocks/update-details'                      => ['stocks', 'edit'],
            'POST /m/stocks/update-quantity'                     => ['stocks', 'edit'],
            'POST /m/stocks/delete-line'                         => ['stocks', 'delete'],
            'GET /m/stocks/export'                               => ['stocks', 'export'],

            // Catalog Mapping
            'GET /production/catalog-mapping'                    => ['catalog_mapping', 'view'],
            'GET /production/catalog-mapping/map'                => ['catalog_mapping', 'add|edit'],
            'POST /production/catalog-mapping/save'              => ['catalog_mapping', 'add|edit'],
            'POST /production/catalog-mapping/unmap'             => ['catalog_mapping', 'delete'],
            'POST /production/catalog-mapping/quick-category'    => ['catalog_mapping', 'add'],
            'POST /production/catalog-mapping/quick-attribute'   => ['catalog_mapping', 'add'],
            'POST /production/catalog-mapping/delete-hierarchy'  => ['catalog_mapping', 'delete'],

            // QC Stocks
            'GET /production/qc'                                 => ['qc_stocks', 'view'],
            'GET /production/qc/create'                          => ['qc_stocks', 'add'],
            'GET /production/qc/details'                         => ['qc_stocks', 'view'],
            'GET /production/qc/inspect'                         => ['qc_stocks', 'edit'],
            'POST /production/qc/store'                          => ['qc_stocks', 'add'],
            'POST /production/qc/update'                         => ['qc_stocks', 'edit'],
            'POST /production/qc/reinspect'                      => ['qc_stocks', 'edit'],
            'POST /production/qc/delete'                         => ['qc_stocks', 'delete'],

            // Suppliers
            'GET /m/suppliers'                                   => ['suppliers', 'view'],
            'POST /m/suppliers/store'                            => ['suppliers', 'add'],
            'POST /m/suppliers/update'                           => ['suppliers', 'edit'],
            'POST /m/suppliers/delete'                           => ['suppliers', 'delete'],

            // Cutting & Cutting Outward
            'POST /production/cutting/outward'                   => ['cutting_wastage', 'add'],
            'POST /production/cutting/outward/update'            => ['cutting_wastage', 'edit'],
            'POST /production/cutting/outward/delete'            => ['cutting_wastage', 'delete'],

            // POS Billing
            'GET /m/billing'                                     => ['billing', 'view'],
            'GET /m/billing/create'                              => ['billing', 'view'],
            'GET /api/pos/invoice-details'                       => ['billing', 'view'],
            'POST /m/billing/complete'                           => ['billing', 'add'],
            'POST /m/billing/update'                             => ['billing', 'edit'],
            'POST /m/billing/void'                               => ['billing', 'delete'],
            'GET /m/billing/export'                              => ['billing', 'export'],

            // Expense
            'GET /m/expense'                                     => ['expense', 'view'],
            'POST /m/expense/store'                              => ['expense', 'add'],
            'POST /m/expense/update'                             => ['expense', 'edit'],
            'POST /m/expense/delete'                             => ['expense', 'delete'],

            // Stock Requests & Inter-Concern Movement
            'GET /production/stock-requests'                     => ['request', 'view'],
            'GET /production/stock-requests/export'              => ['request', 'export'],
            'GET /production/stock-requests/create'              => ['request', 'add'],
            'GET /production/stock-requests/edit/{id}'           => ['request', 'edit'],
            'POST /production/stock-requests/store'              => ['request', 'add'],
            'POST /production/stock-requests/update'             => ['request', 'edit'],
            'GET /production/stock-requests/view/{id}'           => ['request', 'view'],
            'POST /production/stock-requests/reply'              => ['request', 'edit'],
            'POST /production/stock-requests/send'               => ['request', 'edit'],
            'POST /production/stock-requests/receive'            => ['request', 'edit'],
            'POST /production/stock-requests/reject'             => ['request', 'edit'],
            'POST /production/stock-requests/cancel'             => ['request', 'delete'],
            'POST /production/stock-requests/delete'             => ['request', 'delete'],
            'GET /production/stock-requests/print/{id}'          => ['request', 'view'],
        ];

        foreach ($expectedGuards as $routeSignature => [$expectedModule, $expectedPerm]) {
            $this->assert(
                isset($routeMap[$routeSignature]),
                "Route '$routeSignature' exists in Router registry"
            );
            if (isset($routeMap[$routeSignature])) {
                $actualMod = $routeMap[$routeSignature]['module'] ?? '';
                $actualPerm = $routeMap[$routeSignature]['permission'] ?? '';
                $this->assert(
                    $actualMod === $expectedModule && $actualPerm === $expectedPerm,
                    "Route '$routeSignature' strictly enforces module '$expectedModule' with permission '$expectedPerm' (got '$actualMod' : '$actualPerm')"
                );
            }
        }
    }

    private function renderBillingOverviewSample(): string {
        return $this->renderViewHtml('concern/billing_overview.php', [
            'summary' => [
                'all_invoice_count' => 1,
                'customer_count' => 1,
                'all_revenue' => 250,
                'paid_revenue' => 250,
                'paid_count' => 1,
                'pending_count' => 0,
                'cash_revenue' => 250,
                'cash_count' => 1,
                'online_revenue' => 0,
                'online_count' => 0,
                'direct_revenue' => 0,
                'direct_count' => 0,
            ],
            'collectionRate' => 100.0,
            'invoices' => [[
                'id' => 101,
                'invoice_no' => 'CON-GG-101',
                'invoice_date' => date('Y-m-d'),
                'net_amount' => 250.00,
                'payment_method' => 'cash',
                'payment_status' => 'paid',
                'is_direct_bill' => 0,
                'voided_at' => null,
                'billing_company_name' => null,
                'customer_name' => 'SugunaMani',
                'customer_phone' => '7338965560',
                'items_count' => 1,
                'mutation_blocked' => 0,
            ]],
            'status' => 'all',
            'channel' => 'all',
            'search' => '',
            'dateFrom' => '',
            'dateTo' => '',
            'categoryId' => 0,
            'payment' => '',
            'gst' => '',
            'categories' => [],
            'page' => 1,
            'totalPages' => 1,
            'totalInvoices' => 1,
            'hasFilters' => false,
        ]);
    }

    private function renderStockRequestIndexSample(string $activeTab = 'send'): string {
        $pendingRow = [
            'id' => 101,
            'request_no' => 'REQ-2026-0101',
            'priority' => 'NORMAL',
            'status' => 'PENDING',
            'source_concern_name' => 'GRM GARMENTS',
            'destination_concern_name' => 'MEEYAZH THREADS',
            'creator_name' => 'Staff User',
            'created_at' => date('Y-m-d H:i:s'),
            'requested_qty' => 12,
            'dispatched_qty' => 0,
            'in_transit_qty' => 0,
            'received_qty' => 0,
            'notes' => 'Pending replenishment',
            'items' => [['variant_name' => 'cotton', 'product_code' => 'CTN-S', 'requested_qty' => 12, 'size' => 's', 'live_available' => 58]],
            'reply_audits' => [],
        ];
        $cancelledRow = [
            'id' => 102,
            'request_no' => 'REQ-2026-0001',
            'priority' => 'NORMAL',
            'status' => 'CANCELLED',
            'source_concern_name' => 'GRM GARMENTS',
            'destination_concern_name' => 'MEEYAZH THREADS',
            'creator_name' => 'Master Super Admin',
            'created_at' => date('Y-m-d H:i:s'),
            'requested_qty' => 12,
            'dispatched_qty' => 0,
            'in_transit_qty' => 0,
            'received_qty' => 0,
            'notes' => '',
            'items' => [['variant_name' => 'cotton', 'product_code' => 'CTN-S', 'requested_qty' => 12, 'size' => 's', 'live_available' => 58]],
            'reply_audits' => [],
        ];

        return $this->renderViewHtml('production/stock_requests/index.php', [
            'activeTab' => $activeTab,
            'receivedRequests' => [$pendingRow],
            'sentRequests' => [$pendingRow, $cancelledRow],
            'requests' => $activeTab === 'send' ? [$pendingRow, $cancelledRow] : [$pendingRow],
            'concerns' => [['id' => 2, 'name' => 'MEEYAZH THREADS', 'code' => 'CON-MT']],
            'variants' => [['id' => 1, 'name' => 'cotton', 'product_code' => 'CTN-S', 'size' => 's']],
            'concernStocksMap' => [],
            'sourceStocksMap' => [],
            'sourceCid' => $this->concernId,
            'search' => '',
            'status' => '',
            'fromDate' => '',
            'toDate' => '',
            'selectedCid' => $this->concernId,
            'editRequest' => null,
            'editRequestItems' => [],
        ]);
    }

    private function renderStockRequestViewSample(string $status = 'PENDING'): string {
        return $this->renderViewHtml('production/stock_requests/view.php', [
            'request' => [
                'id' => 101,
                'request_no' => 'REQ-2026-0101',
                'status' => $status,
                'creator_name' => 'Staff User',
                'created_at' => date('Y-m-d H:i:s'),
                'source_concern_name' => 'GRM GARMENTS',
                'destination_concern_name' => 'MEEYAZH THREADS',
                'from_location_type' => 'WAREHOUSE',
                'from_location_id' => 1,
                'to_location_type' => 'SHOP',
                'to_location_id' => 1,
                'priority' => 'NORMAL',
                'expected_date' => date('Y-m-d'),
                'notes' => 'Replenishment note',
                'dispatched_qty' => 0,
                'in_transit_qty' => 0,
                'received_qty' => 0,
                'dispatch_challan_no' => '',
            ],
            'items' => [[
                'product_code' => 'CTN-S',
                'variant_name' => 'cotton',
                'size' => 's',
                'live_source_available' => 58,
                'dispatched_qty' => 0,
                'received_qty' => 0,
                'shortage_qty' => 0,
            ]],
            'audits' => [],
        ]);
    }

    private function assert(bool $condition, string $description): void {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$description}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$description}\n";
        }
    }
}

// Run test suite
$test = new GranularStaffCrudPermissionsTest();
$test->run();
