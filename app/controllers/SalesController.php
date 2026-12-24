<?php
// app/controllers/SalesController.php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\DB;
use App\Core\Auth;
use App\Core\ModuleGuard;
use App\Services\StockService;
use App\Services\NumberSeries;
use App\Services\AuditLog;
use App\Services\CashService;
use App\Services\QrService;
use App\Services\PosBillingCalculator;
use App\Services\HsnLookupService;
use App\Services\ReturnExchangeSchema;
use App\Services\SalesInvoiceSchema;
use App\Services\ShopReturnTax;
use Exception;

class SalesController extends Controller {
    public function __construct() {
        parent::__construct();
        SalesInvoiceSchema::ensure();
    }

    // 1. CUSTOMERS & CRM DIRECTORY
    public function customers(): void {
        ModuleGuard::enforce('customers', 'view');
        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = Auth::superAdminSelectedConcernId();
        }

        $invWhere = "si.voided_at IS NULL";
        $invParams = [];
        if ($cid) {
            $invWhere .= " AND si.concern_id = ?";
            $invParams[] = $cid;
        }

        $sql = "SELECT c.id, c.concern_id, c.code, c.name, c.phone, c.email, c.gstin, c.address, c.city, c.status, c.created_at,
                       con.name AS concern_name, con.code AS concern_code,
                       COALESCE(inv_stats.orders_count, 0) AS orders_count,
                       COALESCE(inv_stats.total_spend, 0.00) AS total_spend,
                       COALESCE(item_stats.total_pcs, 0) AS total_pcs,
                       inv_stats.last_order_date,
                       inv_stats.last_invoice_no
                FROM customers c
                LEFT JOIN concerns con ON c.concern_id = con.id
                LEFT JOIN (
                    SELECT 
                        si.customer_id,
                        COUNT(*) AS orders_count,
                        SUM(si.net_amount) AS total_spend,
                        MAX(si.invoice_date) AS last_order_date,
                        SUBSTRING_INDEX(GROUP_CONCAT(si.invoice_no ORDER BY si.id DESC SEPARATOR '|||'), '|||', 1) AS last_invoice_no
                    FROM sales_invoices si
                    WHERE {$invWhere}
                    GROUP BY si.customer_id
                ) inv_stats ON inv_stats.customer_id = c.id
                LEFT JOIN (
                    SELECT
                        si.customer_id,
                        COALESCE(SUM(sii.qty), 0) AS total_pcs
                    FROM sales_invoices si
                    JOIN sales_invoice_items sii ON sii.sales_invoice_id = si.id
                    WHERE {$invWhere}
                    GROUP BY si.customer_id
                ) item_stats ON item_stats.customer_id = c.id";
        $params = array_merge($invParams, $invParams);
        if ($cid) {
            $sql .= " WHERE c.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY c.id DESC";
        $customers = DB::fetchAll($sql, $params);

        // Aggregate CRM KPIs
        $totalCustomers = count($customers);
        $activeCustomers = 0;
        $inactiveCustomers = 0;
        $totalCustomerRevenue = 0.00;
        $payingCustomers = 0;
        $repeatBuyers = 0;
        $cities = [];

        foreach ($customers as $c) {
            if (($c['status'] ?? 'active') === 'active') {
                $activeCustomers++;
            } else {
                $inactiveCustomers++;
            }

            $spend = (float)($c['total_spend'] ?? 0);
            $orders = (int)($c['orders_count'] ?? 0);
            $totalCustomerRevenue += $spend;

            if ($orders > 0) {
                $payingCustomers++;
            }
            if ($orders >= 2) {
                $repeatBuyers++;
            }

            $city = trim($c['city'] ?? '');
            if (!empty($city) && !in_array($city, $cities)) {
                $cities[] = $city;
            }
        }
        sort($cities);

        $avgCustomerLtv = $payingCustomers > 0 ? ($totalCustomerRevenue / $payingCustomers) : 0.00;
        $repeatCustomerRate = $payingCustomers > 0 ? round(($repeatBuyers / $payingCustomers) * 100, 0) : 0;

        $itemWiseSql = "SELECT sii.id AS line_id,
                               COALESCE(NULLIF(si.billing_company_name, ''), c.name, 'Customer') AS buyer_name,
                               COALESCE(NULLIF(si.billing_company_phone, ''), NULLIF(c.phone, ''), '-') AS buyer_phone,
                               si.invoice_no,
                               si.invoice_date,
                               v.id AS variant_id,
                               v.product_code,
                               COALESCE(NULLIF(v.name, ''), cat.name, 'Product') AS product_name,
                               v.size,
                               sii.qty,
                               sii.unit_price,
                               (sii.total_price + COALESCE(sii.gst_amount, 0)) AS selling_price
                        FROM sales_invoice_items sii
                        JOIN sales_invoices si ON si.id = sii.sales_invoice_id
                        JOIN customers c ON c.id = si.customer_id
                        JOIN variants v ON v.id = sii.variant_id
                        LEFT JOIN catalogs cat ON cat.id = v.catalog_id
                        WHERE {$invWhere}
                        ORDER BY si.invoice_date DESC, si.id DESC, sii.id DESC";
        $itemWiseSales = DB::fetchAll($itemWiseSql, $invParams);
        foreach ($itemWiseSales as &$iwRow) {
            $iwRow['display_code'] = \App\Services\QrService::formatBrandVariantCode((int)($iwRow['variant_id'] ?? 0))
                ?: (string)($iwRow['product_code'] ?? '-');
        }
        unset($iwRow);

        $this->render('concern/customers', [
            'pageTitle'            => 'Customer Directory & CRM',
            'currentModule'        => 'customers',
            'customers'            => $customers,
            'selectedCid'          => $cid,
            'totalCustomers'       => $totalCustomers,
            'activeCustomers'      => $activeCustomers,
            'inactiveCustomers'    => $inactiveCustomers,
            'totalCustomerRevenue' => $totalCustomerRevenue,
            'avgCustomerLtv'       => $avgCustomerLtv,
            'repeatCustomerRate'   => $repeatCustomerRate,
            'repeatBuyers'         => $repeatBuyers,
            'cities'               => $cities,
            'itemWiseSales'        => $itemWiseSales,
        ]);
    }

    public function storeCustomer(): void {
        ModuleGuard::enforce('customers', 'add');
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = Auth::superAdminSelectedConcernId();
        }
        if (!$cid) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: 1;
        }

        $name    = trim($_POST['name'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $gstin   = trim($_POST['gstin'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $city    = trim($_POST['city'] ?? '');

        $redirectUrl = (!empty($_SERVER['HTTP_REFERER']) && str_contains($_SERVER['HTTP_REFERER'], '/shop/customers'))
            ? '/shop/customers'
            : '/m/customers';

        if (empty($name)) {
            $this->flash('error', 'Customer name is required.');
            $this->redirect($redirectUrl);
        }

        $code = 'CUST-' . str_pad((string)(DB::fetchValue("SELECT COUNT(*) FROM customers WHERE concern_id = ?", [$cid]) + 1), 3, '0', STR_PAD_LEFT);

        DB::query(
            "INSERT INTO customers (concern_id, code, name, phone, email, gstin, address, city, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
            [$cid, $code, $name, $phone, $email, $gstin, $address, $city]
        );

        $this->flash('success', "Customer '{$name}' created with code {$code}.");
        $this->redirect($redirectUrl);
    }

    public function updateCustomer(): void {
        ModuleGuard::enforce('customers', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        $redirectUrl = (!empty($_SERVER['HTTP_REFERER']) && str_contains($_SERVER['HTTP_REFERER'], '/shop/customers'))
            ? '/shop/customers'
            : '/m/customers';

        if (!$id) {
            $this->flash('error', 'Customer not found.');
            $this->redirect($redirectUrl);
        }

        $name    = trim($_POST['name'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $status  = $_POST['status'] ?? 'active';

        if (empty($name)) {
            $this->flash('error', 'Customer name is required.');
            $this->redirect($redirectUrl);
        }

        $sql = "UPDATE customers SET name = ?, phone = ?, email = ?, address = ?, status = ? WHERE id = ?";
        $params = [$name, $phone, $email, $address, $status, $id];
        if ($cid) {
            $sql .= " AND concern_id = ?";
            $params[] = $cid;
        }

        DB::query($sql, $params);
        $this->flash('success', "Customer '{$name}' updated successfully.");
        $this->redirect($redirectUrl);
    }

    public function deleteCustomer(): void {
        ModuleGuard::enforce('customers', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();

        $customer = DB::fetch("SELECT * FROM customers WHERE id = ?", [$id]);
        $redirectUrl = (!empty($_SERVER['HTTP_REFERER']) && str_contains($_SERVER['HTTP_REFERER'], '/shop/customers'))
            ? '/shop/customers'
            : '/m/customers';

        if (!$customer) {
            $this->flash('error', 'Customer not found.');
            $this->redirect($redirectUrl);
        }

        // Check if there are sales invoices or requests linked to this customer
        $invCount = (int)DB::fetchValue("SELECT COUNT(*) FROM sales_invoices WHERE customer_id = ?", [$id]);
        $reqCount = (int)DB::fetchValue("SELECT COUNT(*) FROM customer_requests WHERE customer_id = ?", [$id]);

        if ($invCount > 0 || $reqCount > 0) {
            DB::query("UPDATE customers SET status = 'inactive' WHERE id = ?", [$id]);
            $this->flash('warning', "Customer '{$customer['name']}' has {$invCount} sales invoices and {$reqCount} requests, so status was changed to Inactive instead of deleting.");
        } else {
            DB::query("DELETE FROM customers WHERE id = ?", [$id]);
            $this->flash('success', "Customer '{$customer['name']}' deleted successfully.");
        }

        $this->redirect($redirectUrl);
    }

    public function customerProfile(): void {
        $id = (int)($_GET['id'] ?? 0);
        $cid = Auth::concernId();

        $sql = "SELECT c.*, con.name AS concern_name 
                FROM customers c 
                LEFT JOIN concerns con ON c.concern_id = con.id 
                WHERE c.id = ?";
        $params = [$id];
        if ($cid) {
            $sql .= " AND c.concern_id = ?";
            $params[] = $cid;
        }
        $customer = DB::fetch($sql, $params);
        if (!$customer) {
            $this->renderJson(['success' => false, 'message' => 'Customer not found.'], 404);
            return;
        }

        $invoices = DB::fetchAll(
            "SELECT si.id, si.invoice_no, si.invoice_date, si.net_amount, si.payment_method, si.payment_status,
                    si.is_direct_bill,
                    (SELECT COUNT(*) FROM sales_invoice_items sii WHERE sii.sales_invoice_id = si.id) AS items_count,
                    (SELECT COALESCE(SUM(sii.qty), 0) FROM sales_invoice_items sii WHERE sii.sales_invoice_id = si.id) AS pcs_count
             FROM sales_invoices si
             WHERE si.customer_id = ? AND si.voided_at IS NULL
             ORDER BY si.id DESC",
            [$id]
        );

        $totalSpend = array_sum(array_column($invoices, 'net_amount'));
        $ordersCount = count($invoices);
        $totalPcs = array_sum(array_column($invoices, 'pcs_count'));

        $this->renderJson([
            'success'     => true,
            'customer'    => $customer,
            'orders_count'=> $ordersCount,
            'total_spend' => $totalSpend,
            'total_pcs'   => $totalPcs,
            'invoices'    => $invoices,
        ]);
    }

    public function exportCustomers(): void {
        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = Auth::superAdminSelectedConcernId();
        }

        $format     = strtolower(trim($_GET['format'] ?? 'csv'));
        $period     = trim($_GET['period'] ?? 'all');
        $singleDate = trim($_GET['single_date'] ?? '');
        $fromDate   = trim($_GET['from_date'] ?? '');
        $toDate     = trim($_GET['to_date'] ?? '');
        $filterCity = trim($_GET['city'] ?? '');
        $scope      = trim($_GET['scope'] ?? 'all');
        $tab        = strtolower(trim($_GET['tab'] ?? 'customer'));
        $search     = trim($_GET['search'] ?? ($_GET['q'] ?? ''));

        $range = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        // Concern display details
        $concernName = 'All Concerns (Consolidated)';
        if ($cid) {
            $con = DB::fetch("SELECT name FROM concerns WHERE id = ?", [$cid]);
            if ($con) $concernName = $con['name'];
        }

        if ($tab === 'product' || $tab === 'item_wise') {
            $pwWhere = ['si.voided_at IS NULL'];
            $pwParams = [];
            if ($cid) {
                $pwWhere[] = 'si.concern_id = ?';
                $pwParams[] = $cid;
            }
            if (!empty($range['start_date']) && !empty($range['end_date'])) {
                $pwWhere[] = 'si.invoice_date >= ? AND si.invoice_date <= ?';
                $pwParams[] = $range['start_date'];
                $pwParams[] = $range['end_date'];
            }
            if (!empty($filterCity)) {
                $pwWhere[] = 'c.city = ?';
                $pwParams[] = $filterCity;
            }
            if ($search !== '') {
                $pwTerm = '%' . $search . '%';
                $pwWhere[] = "(COALESCE(NULLIF(si.billing_company_name, ''), c.name, '') LIKE ?
                    OR COALESCE(NULLIF(si.billing_company_phone, ''), c.phone, '') LIKE ?
                    OR COALESCE(si.invoice_no, '') LIKE ?
                    OR COALESCE(NULLIF(v.name, ''), cat.name, 'Product') LIKE ?
                    OR COALESCE(v.product_code, '') LIKE ?
                    OR CONCAT('GRMV', CASE WHEN v.id < 1000 THEN LPAD(v.id, 3, '0') ELSE v.id END) LIKE ?
                    OR COALESCE(v.size, '') LIKE ?)";
                array_push($pwParams, $pwTerm, $pwTerm, $pwTerm, $pwTerm, $pwTerm, $pwTerm, $pwTerm);
            }
            $pwSql = "SELECT COALESCE(NULLIF(si.billing_company_name, ''), c.name, 'Customer') AS buyer_name,
                             COALESCE(NULLIF(si.billing_company_phone, ''), NULLIF(c.phone, ''), '-') AS buyer_phone,
                             si.invoice_no,
                             si.invoice_date,
                             v.id AS variant_id,
                             v.product_code,
                             COALESCE(NULLIF(v.name, ''), cat.name, 'Product') AS product_name,
                             v.size,
                             sii.qty,
                             (sii.total_price + COALESCE(sii.gst_amount, 0)) AS selling_price
                      FROM sales_invoice_items sii
                      JOIN sales_invoices si ON si.id = sii.sales_invoice_id
                      JOIN customers c ON c.id = si.customer_id
                      JOIN variants v ON v.id = sii.variant_id
                      LEFT JOIN catalogs cat ON cat.id = v.catalog_id
                      WHERE " . implode(' AND ', $pwWhere) . "
                      ORDER BY si.invoice_date DESC, si.id DESC, sii.id DESC";
            $pwRows = DB::fetchAll($pwSql, $pwParams);

            $headers = [
                '#', 'Buyer Name', 'Ph No', 'Bill No', 'Date', 'Product Detail', 'Size', 'Qty', 'Selling Price (₹)'
            ];
            $exportData = [];
            $totQty = 0.0;
            $totSelling = 0.0;
            $sl = 1;
            foreach ($pwRows as $r) {
                $qty = (float)($r['qty'] ?? 0);
                $selling = (float)($r['selling_price'] ?? 0);
                $totQty += $qty;
                $totSelling += $selling;
                $code = \App\Services\QrService::formatBrandVariantCode((int)($r['variant_id'] ?? 0))
                    ?: (string)($r['product_code'] ?? '-');
                $prodDetail = (string)($r['product_name'] ?? 'Product') . ($code !== '' && $code !== '-' ? ' (' . $code . ')' : '');
                $exportData[] = [
                    $sl++,
                    (string)($r['buyer_name'] ?? 'Customer'),
                    (string)($r['buyer_phone'] ?? '-'),
                    (string)($r['invoice_no'] ?? '-'),
                    !empty($r['invoice_date']) ? date('d M Y', strtotime($r['invoice_date'])) : '-',
                    $prodDetail,
                    (string)($r['size'] ?: '-'),
                    ((float)(int)$qty === $qty ? number_format($qty, 0) : number_format($qty, 2)) . ' pcs',
                    '₹' . number_format($selling, 2),
                ];
            }
            $totalsRow = [
                'TOTALS', count($exportData) . ' Items', '', '', '', '', '',
                ((float)(int)$totQty === $totQty ? number_format($totQty, 0) : number_format($totQty, 2)) . ' pcs',
                '₹' . number_format($totSelling, 2),
            ];
            $metadata = [
                'Concern / Outlet' => $concernName,
                'Period Scope'     => $range['label'],
                'City Filter'      => !empty($filterCity) ? $filterCity : 'All Cities',
                'Records Found'    => count($exportData) . ' item sale(s)',
            ];
            $cleanPeriodName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $range['period']);
            $filename = 'Customer_Item_Wise_Sale_' . $cleanPeriodName . '_' . date('Ymd_His');
            $reportTitle = 'Customer Item-wise Sale Report';

            if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
                \App\Services\ExportService::downloadExcel($filename, $reportTitle, $metadata, $headers, $exportData, $totalsRow);
            } elseif ($format === 'pdf') {
                \App\Services\ExportService::renderPdfView($reportTitle, $metadata, $headers, $exportData, $totalsRow);
            } else {
                \App\Services\ExportService::downloadCsv($filename, $headers, $exportData, $totalsRow);
            }
            return;
        }

        // Build SQL with date filter
        $subWhere = "si.voided_at IS NULL";
        $subParams = [];
        if (!empty($range['start_date']) && !empty($range['end_date'])) {
            $subWhere .= " AND si.invoice_date >= ? AND si.invoice_date <= ?";
            $subParams[] = $range['start_date'];
            $subParams[] = $range['end_date'];
        }

        $sql = "SELECT c.id, c.code, c.name, c.phone, c.email, c.gstin, c.city, c.address, c.status,
                       COALESCE(inv_stats.orders_count, 0) AS orders_count,
                       COALESCE(inv_stats.total_spend, 0.00) AS total_spend,
                       COALESCE(item_stats.total_pcs, 0) AS total_pcs,
                       inv_stats.last_order_date,
                       inv_stats.last_invoice_no
                FROM customers c
                LEFT JOIN (
                    SELECT 
                        si.customer_id,
                        COUNT(*) AS orders_count,
                        SUM(si.net_amount) AS total_spend,
                        MAX(si.invoice_date) AS last_order_date,
                        SUBSTRING_INDEX(GROUP_CONCAT(si.invoice_no ORDER BY si.id DESC SEPARATOR '|||'), '|||', 1) AS last_invoice_no
                    FROM sales_invoices si
                    WHERE {$subWhere}
                    GROUP BY si.customer_id
                ) inv_stats ON inv_stats.customer_id = c.id
                LEFT JOIN (
                    SELECT
                        si.customer_id,
                        COALESCE(SUM(sii.qty), 0) AS total_pcs
                    FROM sales_invoices si
                    JOIN sales_invoice_items sii ON sii.sales_invoice_id = si.id
                    WHERE {$subWhere}
                    GROUP BY si.customer_id
                ) item_stats ON item_stats.customer_id = c.id
                WHERE 1=1";
        $params = array_merge($subParams, $subParams);

        if ($cid) {
            $sql .= " AND c.concern_id = ?";
            $params[] = $cid;
        }
        if (!empty($filterCity)) {
            $sql .= " AND c.city = ?";
            $params[] = $filterCity;
        }
        if ($scope === 'orders_only') {
            $sql .= " AND inv_stats.orders_count > 0";
        }
        $sql .= " ORDER BY c.id DESC";

        $rows = DB::fetchAll($sql, $params);

        $headers = [
            '#', 'Customer ID', 'Customer Name', 'Phone', 'City', 'GSTIN',
            'Orders in Period', 'Pieces Bought', 'Total Spend (₹)', 'Avg / Order (₹)', 'Last Order Date', 'Last Invoice #'
        ];

        $exportData = [];
        $totalOrders = 0;
        $totalPcs = 0;
        $grandSpend = 0.00;
        $sl = 1;

        foreach ($rows as $r) {
            $orders = (int)$r['orders_count'];
            $spend = (float)$r['total_spend'];
            $pcs = (int)$r['total_pcs'];
            $avg = $orders > 0 ? round($spend / $orders, 2) : 0.00;

            $totalOrders += $orders;
            $totalPcs += $pcs;
            $grandSpend += $spend;

            $exportData[] = [
                $sl++,
                '#' . (int)$r['id'],
                $r['name'],
                $r['phone'] ?: '-',
                $r['city'] ?: ($r['address'] ?: '-'),
                $r['gstin'] ?: 'Unregistered',
                $orders,
                $pcs . ' pcs',
                '₹' . number_format($spend, 2),
                '₹' . number_format($avg, 2),
                $r['last_order_date'] ? date('d M Y', strtotime($r['last_order_date'])) : '-',
                $r['last_invoice_no'] ?: '-'
            ];
        }

        $overallAvg = $totalOrders > 0 ? round($grandSpend / $totalOrders, 2) : 0.00;
        $totalsRow = [
            'TOTALS', '', count($exportData) . ' Customers', '', '', '',
            $totalOrders, $totalPcs . ' pcs', '₹' . number_format($grandSpend, 2), '₹' . number_format($overallAvg, 2), '', ''
        ];

        $metadata = [
            'Concern / Outlet' => $concernName,
            'Period Scope'    => $range['label'],
            'City Filter'     => !empty($filterCity) ? $filterCity : 'All Cities',
            'Customers Found' => count($exportData) . ' records',
        ];

        $cleanPeriodName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $range['period']);
        $filename = 'Customer_Directory_' . $cleanPeriodName . '_' . date('Ymd_His');

        if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            \App\Services\ExportService::downloadExcel($filename, 'Customer Directory & CRM Performance Report', $metadata, $headers, $exportData, $totalsRow);
        } elseif ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Customer Directory & CRM Performance Report', $metadata, $headers, $exportData, $totalsRow);
        } else {
            \App\Services\ExportService::downloadCsv($filename, $headers, $exportData, $totalsRow);
        }
    }

    // 2. REQUEST
    public function request(): void {
        $this->redirect('/production/stock-requests');
    }

    public function storeRequest(): void {
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        if (!$cid) {
            $this->flash('error', 'Please choose a concern.');
            $this->redirect('/m/request');
        }

        $customerId   = (int)($_POST['customer_id'] ?? 0);
        $variantId    = (int)($_POST['variant_id'] ?? 0);
        $requestedQty = (float)($_POST['requested_qty'] ?? 0);
        $expectedDate = $_POST['expected_date'] ?: date('Y-m-d', strtotime('+7 days'));
        $notes        = trim($_POST['notes'] ?? '');

        if (!$customerId || !$variantId || $requestedQty <= 0) {
            $this->flash('error', 'Customer, Variant and Requested Quantity are required.');
            $this->redirect('/m/request');
        }

        $reqNo = NumberSeries::getNext($cid, 'REQ');

        DB::query(
            "INSERT INTO customer_requests (concern_id, request_no, customer_id, variant_id, requested_qty, expected_date, status, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, NOW())",
            [$cid, $reqNo, $customerId, $variantId, $requestedQty, $expectedDate, $notes]
        );

        $this->flash('success', "Order Request '{$reqNo}' registered successfully.");
        $this->redirect('/m/request');
    }

    public function updateRequest(): void {
        ModuleGuard::enforce('request', 'edit');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $req = DB::fetch("SELECT * FROM customer_requests WHERE id = ?", [$id]);
        if (!$req) {
            $this->flash('error', 'Order request not found.');
            $this->redirect('/m/request');
        }

        $requestedQty = (float)($_POST['requested_qty'] ?? $req['requested_qty']);
        $expectedDate = $_POST['expected_date'] ?: $req['expected_date'];
        $status       = trim($_POST['status'] ?? $req['status']);
        $notes        = trim($_POST['notes'] ?? $req['notes']);

        try {
            DB::query(
                "UPDATE customer_requests SET requested_qty = ?, expected_date = ?, status = ?, notes = ? WHERE id = ?",
                [$requestedQty, $expectedDate, $status, $notes, $id]
            );
            $this->flash('success', "Order Request '{$req['request_no']}' updated successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to update request: ' . $e->getMessage());
        }

        $this->redirect('/m/request');
    }

    public function deleteRequest(): void {
        ModuleGuard::enforce('request', 'delete');
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $req = DB::fetch("SELECT * FROM customer_requests WHERE id = ?", [$id]);
        if (!$req) {
            $this->flash('error', 'Order request not found.');
            $this->redirect('/m/request');
        }

        try {
            DB::query("DELETE FROM customer_requests WHERE id = ?", [$id]);
            $this->flash('success', "Order Request '{$req['request_no']}' deleted successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to delete request: ' . $e->getMessage());
        }

        $this->redirect('/m/request');
    }

    // 3. BATCH
    public function batch(): void {
        self::ensureBaseTables();
        $cid = Auth::concernId();

        $sql = "SELECT b.id, b.concern_id, b.production_unit_id, b.batch_no, b.variant_id, b.program_id,
                       b.qc_batch_id, b.batch_qty, b.total_boxes, b.warehouse_id, b.warehouse_name,
                       b.packed_by_name, b.rework_included, b.taxable_value, b.gst_amount, b.total_amount,
                       b.bill_no, b.outward_id, b.fabric_details, b.mfg_date, b.exp_date, b.status,
                       b.approved_by, b.approved_at, b.created_at,
                       v.name AS variant_name, v.product_code, v.size, v.weight_unit,
                       con.name AS concern_name, con.code AS concern_code,
                       pu.name AS production_unit_name, pu.code AS production_unit_code,
                       u.name AS approver_name
                FROM batches b
                JOIN variants v ON b.variant_id = v.id
                LEFT JOIN concerns con ON b.concern_id = con.id
                LEFT JOIN production_units pu ON b.production_unit_id = pu.id
                LEFT JOIN users u ON b.approved_by = u.id";
        $params = [];
        if ($cid) {
            $sql .= " WHERE b.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY b.id DESC";
        $batches = DB::fetchAll($sql, $params);

        if ($cid) {
            $variants = DB::fetchAll("SELECT id, product_code, name, size FROM variants WHERE concern_id = ? AND status = 'active'", [$cid]);
            $productionUnits = DB::fetchAll("SELECT id, name, code FROM production_units WHERE concern_id = ? AND is_active = 1", [$cid]);
            $qcInspections = DB::fetchAll("SELECT id, qc_no, variant_id, passed_qty FROM qc_inspections WHERE concern_id = ? AND passed_qty > 0 ORDER BY id DESC LIMIT 50", [$cid]);
        } else {
            $variants = DB::fetchAll("SELECT id, product_code, name, size FROM variants WHERE status = 'active'");
            $productionUnits = DB::fetchAll("SELECT id, name, code FROM production_units WHERE is_active = 1");
            $qcInspections = DB::fetchAll("SELECT id, qc_no, variant_id, passed_qty FROM qc_inspections WHERE passed_qty > 0 ORDER BY id DESC LIMIT 50");
        }

        $this->render('concern/batch', [
            'pageTitle'       => 'Packaging & Production Batches (PB-XXXXX)',
            'currentModule'   => 'batch',
            'batches'         => $batches,
            'variants'        => $variants,
            'productionUnits' => $productionUnits,
            'qcInspections'   => $qcInspections,
            'selectedCid'     => $cid,
        ]);
    }

    public function storeBatch(): void {
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        if (!$cid) {
            $this->flash('error', 'Please choose a concern.');
            $this->redirect('/m/batch');
        }

        $variantId = (int)($_POST['variant_id'] ?? 0);
        $qty       = (float)($_POST['batch_qty'] ?? 0);
        $mfgDate   = $_POST['mfg_date'] ?: date('Y-m-d');
        $expDate   = !empty($_POST['exp_date']) ? $_POST['exp_date'] : null;
        $productionUnitId = !empty($_POST['production_unit_id']) ? (int)$_POST['production_unit_id'] : null;
        $qcBatchId = !empty($_POST['qc_batch_id']) ? (int)$_POST['qc_batch_id'] : null;
        $totalBoxes = !empty($_POST['total_boxes']) ? (int)$_POST['total_boxes'] : 0;

        if (!$variantId || $qty <= 0) {
            $this->flash('error', 'Variant and Batch Quantity are required.');
            $this->redirect('/m/batch');
        }

        $batchNo = \App\Models\Batch::generateBatchNo($cid);

        DB::query(
            "INSERT INTO batches (concern_id, production_unit_id, qc_batch_id, batch_no, variant_id, batch_qty, total_boxes, mfg_date, exp_date, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'DRAFT', NOW())",
            [$cid, $productionUnitId, $qcBatchId, $batchNo, $variantId, $qty, $totalBoxes, $mfgDate, $expDate]
        );

        $this->flash('success', "Packaging Batch '{$batchNo}' created in DRAFT status ({$totalBoxes} boxes). Supervisor approval required to credit available stock.");
        $this->redirect('/m/batch');
    }

    /**
     * Supervisor Verification Gate: Approve batch and register stock
     */
    public function approveBatch(): void {
        $this->validateCsrf();
        $batchId = (int)($_POST['id'] ?? 0);
        try {
            \App\Models\Batch::approveBatch($batchId, Auth::id());
            $this->flash('success', "Batch #{$batchId} APPROVED! Finished goods credited to Available Stock ledger.");
        } catch (\Throwable $e) {
            $this->flash('error', "Batch approval failed: " . $e->getMessage());
        }
        $this->redirect('/m/batch');
    }

    public function updateBatch(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $batch = DB::fetch("SELECT * FROM batches WHERE id = ?", [$id]);
        if (!$batch) {
            $this->flash('error', 'Batch not found.');
            $this->redirect('/m/batch');
        }

        $qty     = (float)($_POST['batch_qty'] ?? $batch['batch_qty']);
        $mfgDate = $_POST['mfg_date'] ?: $batch['mfg_date'];
        $expDate = !empty($_POST['exp_date']) ? $_POST['exp_date'] : $batch['exp_date'];
        $status  = trim($_POST['status'] ?? $batch['status']);

        try {
            DB::query(
                "UPDATE batches SET batch_qty = ?, mfg_date = ?, exp_date = ?, status = ? WHERE id = ?",
                [$qty, $mfgDate, $expDate, $status, $id]
            );
            $this->flash('success', "Batch lot '{$batch['batch_no']}' updated successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to update batch: ' . $e->getMessage());
        }

        $this->redirect('/m/batch');
    }

    public function deleteBatch(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $batch = DB::fetch("SELECT * FROM batches WHERE id = ?", [$id]);
        if (!$batch) {
            $this->flash('error', 'Batch not found.');
            $this->redirect('/m/batch');
        }

        try {
            DB::query("DELETE FROM batches WHERE id = ?", [$id]);
            $this->flash('success', "Batch lot '{$batch['batch_no']}' deleted successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to delete batch: ' . $e->getMessage());
        }

        $this->redirect('/m/batch');
    }

    public function billingOverview(): void {
        ModuleGuard::enforce('billing', 'view');
        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = Auth::superAdminSelectedConcernId();
        }

        $openShift = $this->getOpenCashierShift($cid ? (int)$cid : null);
        $cardPeriod = strtolower(trim((string)($_GET['card_period'] ?? 'all')));
        if (!in_array($cardPeriod, ['all', 'shift', 'today', 'week', 'month', 'custom'], true)) {
            $cardPeriod = 'all';
        }
        $todayStr = date('Y-m-d');
        $cardFromRaw = trim((string)($_GET['card_from'] ?? ''));
        $cardToRaw = trim((string)($_GET['card_to'] ?? ''));
        $cardDateFrom = '';
        $cardDateTo = '';
        if ($cardPeriod === 'today') {
            $cardDateFrom = $todayStr;
            $cardDateTo = $todayStr;
        } elseif ($cardPeriod === 'week') {
            $cardDateFrom = date('Y-m-d', strtotime('monday this week'));
            $cardDateTo = $todayStr;
        } elseif ($cardPeriod === 'month') {
            $cardDateFrom = date('Y-m-01');
            $cardDateTo = date('Y-m-t');
        } elseif ($cardPeriod === 'custom') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cardFromRaw)) {
                $cardDateFrom = $cardFromRaw;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cardToRaw)) {
                $cardDateTo = $cardToRaw;
            }
            if ($cardDateFrom !== '' && $cardDateTo !== '' && $cardDateFrom > $cardDateTo) {
                [$cardDateFrom, $cardDateTo] = [$cardDateTo, $cardDateFrom];
            }
        }

        $scopeSql = ' WHERE voided_at IS NULL';
        $scopeParams = [];
        if ($cid) {
            $scopeSql .= ' AND concern_id = ?';
            $scopeParams[] = $cid;
        }
        if ($cardPeriod === 'shift') {
            $shiftOpenedAt = $openShift
                ? DB::fetchValue("SELECT opened_at FROM cashier_shifts WHERE id = ?", [(int)$openShift['id']])
                : null;
            if ($openShift && $shiftOpenedAt) {
                $scopeSql .= ' AND concern_id = ? AND created_at >= ?';
                $scopeParams[] = (int)$openShift['concern_id'];
                $scopeParams[] = $shiftOpenedAt;
            } else {
                $scopeSql .= ' AND 1 = 0';
            }
        } else {
            if ($cardDateFrom !== '') {
                $scopeSql .= ' AND invoice_date >= ?';
                $scopeParams[] = $cardDateFrom;
            }
            if ($cardDateTo !== '') {
                $scopeSql .= ' AND invoice_date <= ?';
                $scopeParams[] = $cardDateTo;
            }
        }
        $summary = DB::fetch(
            "SELECT COUNT(DISTINCT id) AS all_invoice_count,
                    COUNT(DISTINCT customer_id) AS customer_count,
                    COALESCE(SUM(net_amount), 0) AS all_revenue,
                    COALESCE(SUM(paid_amount), 0) AS paid_revenue,
                    COUNT(DISTINCT CASE WHEN payment_status = 'paid' THEN id END) AS paid_count,
                    COUNT(DISTINCT CASE WHEN payment_status <> 'paid' THEN id END) AS pending_count,
                    COALESCE(SUM(CASE WHEN is_direct_bill = 0 AND payment_method = 'cash'
                        AND (notes IS NULL OR notes NOT LIKE '%[Online Channel]%')
                        THEN paid_amount ELSE 0 END), 0) AS cash_revenue,
                    COALESCE(SUM(CASE WHEN is_direct_bill = 0 AND payment_method = 'cash'
                        AND (notes IS NULL OR notes NOT LIKE '%[Online Channel]%')
                        THEN 1 ELSE 0 END), 0) AS cash_count,
                    COALESCE(SUM(CASE WHEN is_direct_bill = 0 AND (payment_method <> 'cash'
                        OR notes LIKE '%[Online Channel]%'
                        ) THEN net_amount ELSE 0 END), 0) AS online_revenue,
                    COALESCE(SUM(CASE WHEN is_direct_bill = 0 AND (payment_method <> 'cash'
                        OR notes LIKE '%[Online Channel]%'
                        ) THEN 1 ELSE 0 END), 0) AS online_count,
                    COALESCE(SUM(CASE WHEN is_direct_bill = 1 THEN net_amount ELSE 0 END), 0) AS direct_revenue,
                    COUNT(DISTINCT CASE WHEN is_direct_bill = 1 THEN id END) AS direct_count
             FROM sales_invoices{$scopeSql}",
            $scopeParams
        ) ?: [
            'all_invoice_count' => 0,
            'customer_count' => 0,
            'all_revenue' => 0,
            'paid_revenue' => 0,
            'paid_count' => 0,
            'pending_count' => 0,
            'cash_revenue' => 0,
            'cash_count' => 0,
            'online_revenue' => 0,
            'online_count' => 0,
            'direct_revenue' => 0,
            'direct_count' => 0,
        ];

        $filterCtx = $this->buildBillingFilterContext($cid);
        $status = $filterCtx['status'];
        $channel = $filterCtx['channel'];
        $search = $filterCtx['search'];
        $dateFrom = $filterCtx['dateFrom'];
        $dateTo = $filterCtx['dateTo'];
        $categoryId = $filterCtx['categoryId'];
        $payment = $filterCtx['payment'];
        $gst = $filterCtx['gst'];
        $hsn = $filterCtx['hsn'];
        $reportMode = $filterCtx['reportMode'];
        $filterState = $filterCtx['filterState'];
        $filterDistrict = $filterCtx['filterDistrict'];
        $staffId = $filterCtx['staffId'];
        $customerChannel = $filterCtx['customerChannel'];
        $whereSql = $filterCtx['whereSql'];
        $params = $filterCtx['params'];

        $totalInvoices = (int)DB::fetchValue(
            "SELECT COUNT(*)
             FROM sales_invoices si
             JOIN customers c ON c.id = si.customer_id{$whereSql}",
            $params
        );
        $totalSales = (int)DB::fetchValue(
            "SELECT COUNT(*)
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             JOIN customers c ON c.id = si.customer_id{$whereSql}",
            $params
        );
        $pageSize = 25;
        $totalRecords = $reportMode === 'sales' ? $totalSales : $totalInvoices;
        $totalPages = max(1, (int)ceil($totalRecords / $pageSize));
        $pageInput = $_GET['page'] ?? 1;
        $requestedPage = is_scalar($pageInput) ? (int)$pageInput : 1;
        $page = min(max(1, $requestedPage), $totalPages);
        $offset = ($page - 1) * $pageSize;
        $invoices = [];
        $sales = [];
        if ($reportMode === 'sales') {
            $sales = DB::fetchAll(
                "SELECT sii.id AS sale_id, sii.qty, sii.unit_price, sii.mrp_price, sii.total_price,
                        sii.gst_rate, COALESCE(sii.gst_amount, 0) AS gst_amount,
                        si.id AS invoice_id, si.invoice_no, si.invoice_date, si.payment_method,
                        si.payment_status, si.voided_at, si.billing_company_name,
                        si.billing_state, si.billing_district,
                        COALESCE(NULLIF(TRIM(si.customer_channel), ''), 'Direct Customer') AS customer_channel,
                        COALESCE(si.billing_company_name, c.name) AS customer_name,
                        COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                        COALESCE(NULLIF(si.billing_company_address, ''), c.address) AS customer_address,
                        COALESCE(u.name, 'System Administrator') AS billed_by_name,
                        v.id AS variant_id, v.product_code, v.size, v.name AS variant_name,
                        COALESCE(NULLIF(v.name, ''), cat.name) AS item_name,
                        COALESCE(
                            NULLIF(CASE WHEN JSON_VALID(v.attributes)
                                THEN JSON_UNQUOTE(JSON_EXTRACT(v.attributes, '$.hsn')) END, ''),
                            NULLIF(CASE WHEN JSON_VALID(v.attributes)
                                THEN JSON_UNQUOTE(JSON_EXTRACT(v.attributes, '$.hsn_code')) END, ''),
                            NULLIF(cat.hsn_code, ''),
                            NULLIF(hsn_category.default_hsn, ''),
                            ''
                        ) AS hsn_code,
                        b.batch_no
                 FROM sales_invoice_items sii
                 JOIN sales_invoices si ON si.id = sii.sales_invoice_id
                 JOIN customers c ON c.id = si.customer_id
                 LEFT JOIN users u ON u.id = si.created_by
                 JOIN variants v ON v.id = sii.variant_id
                 LEFT JOIN catalogs cat ON cat.id = v.catalog_id
                 LEFT JOIN categories hsn_category
                   ON hsn_category.id = COALESCE(v.category_id, cat.category_id)
                  AND hsn_category.concern_id = v.concern_id
                 LEFT JOIN batches b ON b.id = sii.production_batch_id{$whereSql}
                 ORDER BY sii.id DESC
                 LIMIT {$pageSize} OFFSET {$offset}",
                $params
            );
        } else {
            $invoices = DB::fetchAll(
                "SELECT si.id, si.concern_id, si.invoice_no, si.invoice_date, si.total_amount, si.tax_amount,
                        si.discount_amount, si.coupon_discount_amount, si.round_off_amount, si.net_amount, si.payment_method,
                        si.payment_status, si.is_direct_bill, si.voided_at, si.billing_company_name,
                        si.billing_state, si.billing_district,
                        COALESCE(NULLIF(TRIM(si.customer_channel), ''), 'Direct Customer') AS customer_channel,
                        COALESCE(si.billing_company_name, c.name) AS customer_name,
                        COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                        COALESCE(u.name, 'System Administrator') AS billed_by_name
                 FROM sales_invoices si
                 JOIN customers c ON c.id = si.customer_id
                 LEFT JOIN users u ON u.id = si.created_by{$whereSql}
                 ORDER BY si.id DESC
                 LIMIT {$pageSize} OFFSET {$offset}",
                $params
            );
        }

        if (!empty($invoices)) {
            $pageIds = array_map(static fn(array $inv): int => (int)$inv['id'], $invoices);
            $phIds = implode(',', array_fill(0, count($pageIds), '?'));

            $itemCounts = [];
            foreach (DB::fetchAll(
                "SELECT sales_invoice_id, COUNT(*) AS cnt
                 FROM sales_invoice_items
                 WHERE sales_invoice_id IN ({$phIds})
                 GROUP BY sales_invoice_id",
                $pageIds
            ) as $row) {
                $itemCounts[(int)$row['sales_invoice_id']] = (int)$row['cnt'];
            }

            $outwardLocked = [];
            foreach (DB::fetchAll(
                "SELECT DISTINCT sales_invoice_id
                 FROM outwards
                 WHERE sales_invoice_id IN ({$phIds})",
                $pageIds
            ) as $row) {
                $outwardLocked[(int)$row['sales_invoice_id']] = true;
            }

            $returnLocked = [];
            foreach (DB::fetchAll(
                "SELECT DISTINCT sales_invoice_id
                 FROM production_returns
                 WHERE sales_invoice_id IN ({$phIds}) AND status <> 'CANCELLED'",
                $pageIds
            ) as $row) {
                $returnLocked[(int)$row['sales_invoice_id']] = true;
            }
            foreach (DB::fetchAll(
                "SELECT DISTINCT re.sales_invoice_id
                 FROM returns_exchanges re
                 LEFT JOIN production_returns linked_pr
                   ON linked_pr.return_no = re.return_no
                  AND linked_pr.concern_id = re.concern_id
                 WHERE re.sales_invoice_id IN ({$phIds})
                   AND (linked_pr.id IS NULL OR linked_pr.status <> 'CANCELLED')",
                $pageIds
            ) as $row) {
                $returnLocked[(int)$row['sales_invoice_id']] = true;
            }

            foreach ($invoices as &$inv) {
                $iid = (int)$inv['id'];
                $inv['items_count'] = $itemCounts[$iid] ?? 0;
                if (!empty($outwardLocked[$iid])) {
                    $inv['mutation_blocked'] = 1;
                    $inv['mutation_block_reason'] = 'Locked: linked to an outward record';
                } elseif (!empty($returnLocked[$iid])) {
                    $inv['mutation_blocked'] = 1;
                    $inv['mutation_block_reason'] = 'Locked: linked to return / exchange activity';
                } else {
                    $inv['mutation_blocked'] = 0;
                    $inv['mutation_block_reason'] = '';
                }
            }
            unset($inv);
        }
        $categorySql = "SELECT DISTINCT cat.id, cat.name
                        FROM categories cat
                        JOIN variants v ON v.category_id = cat.id AND v.concern_id = cat.concern_id
                        WHERE cat.status = 'active'";
        $categoryParams = [];
        if ($cid) {
            $categorySql .= ' AND cat.concern_id = ?';
            $categoryParams[] = $cid;
        }
        $categorySql .= ' ORDER BY cat.name ASC';
        $categories = DB::fetchAll($categorySql, $categoryParams);

        $staffSql = "SELECT id, name FROM users WHERE status = 'active'";
        $staffParams = [];
        if ($cid) {
            $staffSql .= ' AND (concern_id = ? OR concern_id IS NULL)';
            $staffParams[] = $cid;
        }
        $staffSql .= ' ORDER BY name ASC';
        $staffList = DB::fetchAll($staffSql, $staffParams);

        $channelMap = [];
        foreach ($this->ensurePosCustomerChannels($cid ?: 0) as $chRow) {
            $chName = trim((string)($chRow['channel_name'] ?? ''));
            if ($chName !== '') {
                $channelMap[strtolower($chName)] = $chName;
            }
        }
        try {
            $chSql = "SELECT DISTINCT COALESCE(NULLIF(TRIM(customer_channel), ''), 'Direct Customer') AS ch FROM sales_invoices";
            $chParams = [];
            if ($cid) {
                $chSql .= ' WHERE concern_id = ?';
                $chParams[] = $cid;
            }
            $chSql .= ' ORDER BY ch ASC';
            foreach (DB::fetchAll($chSql, $chParams) as $chRow) {
                $chName = trim((string)($chRow['ch'] ?? ''));
                if ($chName !== '' && !isset($channelMap[strtolower($chName)])) {
                    $channelMap[strtolower($chName)] = $chName;
                }
            }
        } catch (\Throwable $e) {}
        $customerChannelList = array_values($channelMap);
        natcasesort($customerChannelList);

        $collectionRate = (float)$summary['all_revenue'] > 0
            ? ((float)$summary['paid_revenue'] / (float)$summary['all_revenue']) * 100
            : 0;
        $this->render('concern/billing_overview', [
            'pageTitle' => 'POS Billing',
            'currentModule' => 'billing',
            'selectedCid' => $cid,
            'concernsList' => !$cid ? DB::fetchAll("SELECT id, name, code FROM concerns WHERE status = 'active' ORDER BY name ASC") : [],
            'summary' => $summary,
            'collectionRate' => $collectionRate,
            'invoices' => $invoices,
            'sales' => $sales,
            'reportMode' => $reportMode,
            'status' => $status,
            'channel' => $channel,
            'search' => $search,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'categoryId' => $categoryId,
            'payment' => $payment,
            'gst' => $gst,
            'hsn' => $hsn,
            'categories' => $categories,
            'staffList' => $staffList,
            'staffId' => $staffId,
            'customerChannel' => $customerChannel,
            'customerChannelList' => $customerChannelList,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalInvoices' => $totalInvoices,
            'totalSales' => $totalSales,
            'totalRecords' => $totalRecords,
            'hasFilters' => $channel !== 'all' || $status !== 'all' || $search !== '' || $hsn !== '' || $dateFrom !== '' || $dateTo !== '' || $categoryId > 0 || $payment !== '' || $gst !== '' || $staffId > 0,
            'canViewBill' => Auth::isSuperAdmin() || Auth::can('billing', 'view'),
            'canCreateBill' => Auth::isSuperAdmin() || Auth::can('billing', 'add'),
            'canEditBill' => Auth::isSuperAdmin() || Auth::can('billing', 'edit'),
            'canDeleteBill' => Auth::isSuperAdmin() || Auth::can('billing', 'delete'),
            'hasOpenShift' => ((\App\Services\SettingsService::getGroup('pos')['require_open_shift'] ?? '1') !== '1')
                || $openShift !== null,
            'cardPeriod' => $cardPeriod,
            'cardDateFrom' => $cardDateFrom,
            'cardDateTo' => $cardDateTo,
            'activeShiftForCards' => $openShift,
        ]);
    }

    private function getOpenCashierShift(?int $concernId): ?array {
        try {
            if ($concernId && $concernId > 0) {
                $row = DB::fetch(
                    "SELECT id, shift_no, concern_id FROM cashier_shifts WHERE concern_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1",
                    [$concernId]
                );
                return $row ?: null;
            }
            if (Auth::isSuperAdmin()) {
                $row = DB::fetch("SELECT id, shift_no, concern_id FROM cashier_shifts WHERE status = 'open' ORDER BY id DESC LIMIT 1");
                return $row ?: null;
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }

    public function invoiceDetails(): void {
        ModuleGuard::enforce('billing', 'view');
        \App\Services\SalesInvoiceSchema::ensure();

        $invoiceId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$invoiceId || $invoiceId < 1) {
            $this->renderJson(['success' => false, 'message' => 'Invalid invoice ID.'], 400);
            return;
        }

        $sessionConcernId = !Auth::isSuperAdmin() ? Auth::concernId() : null;
        $whereSql = 'WHERE si.id = ?';
        $params = [$invoiceId];
        if ($sessionConcernId) {
            $whereSql .= ' AND si.concern_id = ?';
            $params[] = $sessionConcernId;
        }

        $invoice = DB::fetch(
            "SELECT si.*,
                    COALESCE(si.billing_company_name, c.name) AS customer_name,
                    COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                    COALESCE(si.billing_company_email, c.email) AS customer_email,
                    COALESCE(si.billing_company_gstin, c.gstin) AS customer_gstin,
                    COALESCE(si.billing_company_address, c.address) AS customer_address,
                    con.name AS concern_name,
                    con.code AS concern_code,
                    u.name AS created_by_name,
                    vu.name AS voided_by_name,
                    (
                        EXISTS(SELECT 1 FROM outwards o WHERE o.sales_invoice_id = si.id)
                        OR EXISTS(SELECT 1 FROM production_returns pr WHERE pr.sales_invoice_id = si.id AND pr.status <> 'CANCELLED')
                        OR EXISTS(
                            SELECT 1
                            FROM returns_exchanges re
                            LEFT JOIN production_returns linked_pr
                              ON linked_pr.return_no = re.return_no
                             AND linked_pr.concern_id = re.concern_id
                            WHERE re.sales_invoice_id = si.id
                              AND (linked_pr.id IS NULL OR linked_pr.status <> 'CANCELLED')
                        )
                    ) AS mutation_blocked
             FROM sales_invoices si
             JOIN customers c ON c.id = si.customer_id
             LEFT JOIN concerns con ON con.id = si.concern_id
             LEFT JOIN users u ON u.id = si.created_by
             LEFT JOIN users vu ON vu.id = si.voided_by
             {$whereSql}
             LIMIT 1",
            $params
        );

        if (!$invoice) {
            $this->renderJson(['success' => false, 'message' => 'POS invoice not found.'], 404);
            return;
        }

        $invoice['mutation_block_reason'] = !empty($invoice['mutation_blocked'])
            ? ($this->invoiceMutationBlockReason((int)$invoice['concern_id'], (int)$invoice['id']) ?? 'Locked due to linked outward or return activity.')
            : '';

        $items = DB::fetchAll(
            "SELECT sii.*, v.product_code, v.size,
                    COALESCE(NULLIF(v.name, ''), cat.name) AS item_name,
                    v.name AS variant_name,
                    b.batch_no,
                    COALESCE(sii.gst_amount,
                        CASE WHEN si.total_amount > 0
                            THEN ROUND(si.tax_amount * sii.total_price / si.total_amount, 2)
                            ELSE 0
                        END
                    ) AS line_gst_amount
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             JOIN variants v ON v.id = sii.variant_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN batches b ON b.id = sii.production_batch_id
             WHERE sii.sales_invoice_id = ?
             ORDER BY sii.id ASC",
            [$invoiceId]
        );

        foreach ($items as &$item) {
            $scanned = json_decode((string)($item['scanned_codes'] ?? ''), true);
            $item['scanned_code_list'] = is_array($scanned) ? array_values(array_filter(array_map('strval', $scanned))) : [];
        }
        unset($item);

        $this->renderJson([
            'success' => true,
            'invoice' => $invoice,
            'items' => $items,
        ]);
    }

    // POS billing terminal (Shop module).
    public function billing(): void {
        $editInvoiceId = is_scalar($_GET['edit_id'] ?? null) ? (int)$_GET['edit_id'] : 0;
        $printId = !empty($_GET['print_id']) ? (int)$_GET['print_id'] : 0;
        if ($editInvoiceId > 0) {
            ModuleGuard::enforce('billing', 'edit');
        } elseif ($printId > 0) {
            ModuleGuard::enforce('billing', 'view');
        } else {
            ModuleGuard::enforce('billing', 'add');
        }
        \App\Services\StockService::consolidateLegacyLocations();
        $cid = Auth::concernId();
        if ($cid && !DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$cid])) {
            $cid = null;
        }
        if (!$cid && $editInvoiceId > 0 && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue(
                "SELECT concern_id FROM sales_invoices WHERE id = ? AND voided_at IS NULL",
                [$editInvoiceId]
            ) ?: null;
        }
        $cartItemsRawForCid = json_decode((string)($_POST['cart_items_json'] ?? '[]'), true);
        if (!$cid && Auth::isSuperAdmin() && is_array($cartItemsRawForCid) && !empty($cartItemsRawForCid[0]['id'])) {
            $firstVariantCid = (int)DB::fetchValue("SELECT concern_id FROM variants WHERE id = ?", [(int)$cartItemsRawForCid[0]['id']]);
            if ($firstVariantCid > 0) {
                $cid = $firstVariantCid;
            }
        }
        if (!$cid && Auth::isSuperAdmin()) {
            $billConcernId = (int)($_GET['bill_concern_id'] ?? 0);
            if ($billConcernId > 0 && DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$billConcernId])) {
                $cid = $billConcernId;
            }
        }
        $posSettings = \App\Services\SettingsService::getGroup('pos');
        $generalSettings = \App\Services\SettingsService::getGroup('general');
        $requireOpenShift = ($posSettings['require_open_shift'] ?? '1') === '1';
        if ($cid && $requireOpenShift && $printId <= 0 && $editInvoiceId <= 0 && !$this->getOpenCashierShift((int)$cid)) {
            $this->flash('error', 'Cashier shift is closed. Please open a shift in Cash & Cash Flow before creating POS bills.');
            $this->redirect('/m/billing');
            return;
        }

        // Concern display details
        $concernName = 'GRM Retail Flagship Store';
        if ($cid) {
            $con = DB::fetch("SELECT name, code FROM concerns WHERE id = ?", [$cid]);
            if ($con) $concernName = $con['name'];
        } elseif (Auth::isSuperAdmin()) {
            $con = DB::fetch("SELECT name, code FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1");
            if ($con) $concernName = $con['name'];
        }
        $staffName = Auth::user()['name'] ?? 'System Administrator';

        // Load Sales Invoices for History / Print
        $sql = "SELECT si.*, COALESCE(si.billing_company_name, c.name) AS customer_name,
                       COALESCE(si.billing_company_phone, c.phone) AS customer_phone, con.name AS concern_name, con.code AS concern_code,
                       (SELECT COUNT(*) FROM sales_invoice_items sii WHERE sii.sales_invoice_id = si.id) AS items_count
                FROM sales_invoices si
                JOIN customers c ON si.customer_id = c.id
                LEFT JOIN concerns con ON si.concern_id = con.id";
        $params = [];
        if ($cid) {
            $sql .= " WHERE si.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY si.id DESC LIMIT 50";
        $invoices = DB::fetchAll($sql, $params);

        if ($cid) {
            $variants  = DB::fetchAll(
                "SELECT v.id, v.concern_id, v.product_code, v.name, v.price, v.mrp, v.size, v.attributes, v.is_complementary,
                        COALESCE(cat.gst_rate, c_cat.default_gst_rate) AS gst_pct,
                        COALESCE(cat.hsn_code, c_cat.default_hsn, '') AS hsn_code,
                        COALESCE(c_cat.name, '') AS category_name,
                        COALESCE(sub.name, '') AS subcategory_name,
                        COALESCE(ssc.name, '') AS sub_subcategory_name,
                        COALESCE(s.qty, 0) as available_qty
                 FROM variants v
                 LEFT JOIN catalogs cat ON cat.id = NULLIF(v.catalog_id, 0)
                 LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
                 LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
                 LEFT JOIN categories c_cat ON c_cat.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
                 LEFT JOIN stocks s ON v.id = s.variant_id AND s.concern_id = ? AND s.location = 'Main Store'
                 WHERE (v.concern_id = ? OR COALESCE(s.qty, 0) > 0) AND v.status = 'active'
                 ORDER BY v.name ASC",
                [$cid, $cid]
            );
        } else {
            $variants  = DB::fetchAll(
                "SELECT v.id, v.concern_id, v.product_code, v.name, v.price, v.mrp, v.size, v.attributes, v.is_complementary,
                        COALESCE(cat.gst_rate, c_cat.default_gst_rate) AS gst_pct,
                        COALESCE(cat.hsn_code, c_cat.default_hsn, '') AS hsn_code,
                        COALESCE(c_cat.name, '') AS category_name,
                        COALESCE(sub.name, '') AS subcategory_name,
                        COALESCE(ssc.name, '') AS sub_subcategory_name,
                        COALESCE(s.qty, 0) as available_qty
                 FROM variants v
                 LEFT JOIN catalogs cat ON cat.id = NULLIF(v.catalog_id, 0)
                 LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(NULLIF(v.sub_sub_category_id, 0), NULLIF(cat.sub_sub_category_id, 0))
                 LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(cat.subcategory_id, 0), NULLIF(ssc.subcategory_id, 0))
                 LEFT JOIN categories c_cat ON c_cat.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(cat.category_id, 0), NULLIF(sub.category_id, 0))
                 LEFT JOIN (SELECT variant_id, SUM(qty) as qty FROM stocks WHERE location = 'Main Store' GROUP BY variant_id) s ON v.id = s.variant_id
                 WHERE v.status = 'active'
                 ORDER BY v.name ASC"
            );
        }
        foreach ($variants as &$vRow) {
            $decodedAttrs = json_decode((string)($vRow['attributes'] ?? ''), true);
            $decodedAttrs = is_array($decodedAttrs) ? $decodedAttrs : [];
            $hsnCode = trim((string)($decodedAttrs['hsn'] ?? ($decodedAttrs['hsn_code'] ?? ($vRow['hsn_code'] ?? ''))));
            $masterRate = $hsnCode !== ''
                ? HsnLookupService::getGstRate($hsnCode, (int)$vRow['concern_id'])
                : null;
            $vRow['gst_pct'] = $masterRate ?? (
                $vRow['gst_pct'] !== null ? (float)$vRow['gst_pct'] : null
            );
            $vRow['hsn_code'] = $hsnCode;
            $attrParts = [];
            if (!empty($vRow['size'])) {
                $attrParts[] = trim((string)$vRow['size']);
            }
            if ($decodedAttrs) {
                foreach ($decodedAttrs as $attrKey => $attrVal) {
                    if (in_array(strtolower((string)$attrKey), ['hsn', 'hsn_code', 'weight', 'gst', 'gst_rate'], true)) {
                        continue;
                    }
                    if ($attrKey === 'custom_attributes' && is_array($attrVal)) {
                        foreach ($attrVal as $cVal) {
                            if (is_scalar($cVal) && trim((string)$cVal) !== '') {
                                $attrParts[] = trim((string)$cVal);
                            }
                        }
                        continue;
                    }
                    if (is_scalar($attrVal) && trim((string)$attrVal) !== '') {
                        $attrParts[] = trim((string)$attrVal);
                    }
                }
            }
            $vRow['attributes_text'] = implode(', ', array_values(array_unique($attrParts)));
        }
        unset($vRow);

        // Print preview if requested
        $printData = $printId > 0 ? $this->loadPosInvoicePrintData($printId, Auth::isSuperAdmin() ? null : Auth::concernId()) : ['invoice' => null, 'items' => []];
        $printInvoice = $printData['invoice'];
        $printItems = $printData['items'];

        $customerChannels = $this->ensurePosCustomerChannels((int)($cid ?: 1));
        \App\Services\CouponService::ensureSchema();
        $activeCoupons = $cid ? \App\Services\CouponService::getActiveCouponsForPos((int)$cid) : [];
        $editInvoice = null;
        $editData = null;
        if ($editInvoiceId > 0) {
            $editInvoice = DB::fetch(
                "SELECT si.*, c.name AS customer_name, c.phone AS customer_phone,
                        c.address AS customer_address, c.email AS customer_email, c.gstin AS customer_gstin
                 FROM sales_invoices si
                 JOIN customers c ON c.id = si.customer_id
                 WHERE si.id = ? AND si.concern_id = ? AND si.voided_at IS NULL",
                [$editInvoiceId, (int)$cid]
            );
            if (!$editInvoice) {
                $this->flash('error', 'Invoice not found or it has already been voided.');
                $this->redirect('/m/billing');
                return;
            }
            $mutationBlockReason = $this->invoiceMutationBlockReason((int)$cid, $editInvoiceId);
            if ($mutationBlockReason !== null) {
                $this->flash('error', $mutationBlockReason);
                $this->redirect('/m/billing');
                return;
            }
            if (!empty($editInvoice['applied_coupon_id'])) {
                $appliedCoupon = DB::fetch(
                    "SELECT id, concern_id, code, title, discount_type, discount_value, min_redemption_amount,
                            max_uses, used_count, expires_at, status
                     FROM pos_coupons
                     WHERE id = ? AND concern_id = ?
                     LIMIT 1",
                    [(int)$editInvoice['applied_coupon_id'], (int)$cid]
                );
                if ($appliedCoupon) {
                    $couponListed = false;
                    foreach ($activeCoupons as &$activeCoupon) {
                        if ((int)$activeCoupon['id'] === (int)$appliedCoupon['id']) {
                            $activeCoupon['previously_applied'] = true;
                            $couponListed = true;
                            break;
                        }
                    }
                    unset($activeCoupon);
                    if (!$couponListed) {
                        $appliedCoupon['previously_applied'] = true;
                        $activeCoupons[] = $appliedCoupon;
                    }
                }
            }

            $editItems = DB::fetchAll(
                "SELECT sii.variant_id AS id, sii.qty, sii.production_batch_id, sii.scanned_codes, sii.is_coupon_applied,
                        v.concern_id, v.name, v.product_code, v.size, v.price, v.mrp, v.attributes,
                        (CASE WHEN COALESCE(v.is_complementary, 0) = 1
                              OR COALESCE(cat.is_complementary, 0) = 1
                              OR COALESCE(sub.is_complementary, 0) = 1
                              OR COALESCE(ssc.is_complementary, 0) = 1
                         THEN 1 ELSE 0 END) AS is_complementary,
                        COALESCE(catalog.gst_rate, cat.default_gst_rate) AS gst_pct,
                        COALESCE(catalog.hsn_code, '') AS catalog_hsn,
                        CASE WHEN UPPER(COALESCE(b.status, '')) = 'APPROVED' THEN b.batch_no ELSE NULL END AS batch_no,
                        b.batch_qty,
                        COALESCE((
                            SELECT SUM(st.qty) FROM stocks st
                            WHERE st.concern_id = si.concern_id AND st.variant_id = sii.variant_id
                              AND st.location NOT LIKE '%:DAMAGED%'
                              AND st.location NOT LIKE '%:QUARANTINE%'
                              AND st.location NOT LIKE '%:RESERVED%'
                              AND st.location NOT LIKE '%IN_TRANSIT%'
                        ), 0) + (
                            SELECT COALESCE(SUM(old_item.qty), 0)
                            FROM sales_invoice_items old_item
                            WHERE old_item.sales_invoice_id = si.id AND old_item.variant_id = sii.variant_id
                        ) AS available_qty,
                        CASE WHEN UPPER(COALESCE(b.status, '')) = 'APPROVED' THEN b.id ELSE NULL END AS active_batch_id,
                        CASE WHEN UPPER(COALESCE(b.status, '')) = 'APPROVED'
                             THEN GREATEST(0, b.batch_qty - COALESCE((
                                 SELECT SUM(other_item.qty)
                                 FROM sales_invoice_items other_item
                                 WHERE other_item.production_batch_id = b.id
                                   AND other_item.sales_invoice_id <> si.id
                             ), 0))
                             ELSE 0 END AS batch_remaining_qty
                 FROM sales_invoices si
                 JOIN sales_invoice_items sii ON sii.sales_invoice_id = si.id
                 JOIN variants v ON v.id = sii.variant_id
                 LEFT JOIN catalogs catalog ON catalog.id = v.catalog_id AND catalog.concern_id = v.concern_id
                 LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, catalog.category_id)
                 LEFT JOIN subcategories sub ON sub.id = COALESCE(v.subcategory_id, catalog.subcategory_id)
                 LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(v.sub_sub_category_id, catalog.sub_sub_category_id)
                 LEFT JOIN batches b ON b.id = sii.production_batch_id
                 WHERE si.id = ? AND si.concern_id = ?
                 ORDER BY sii.id ASC",
                [$editInvoiceId, (int)$cid]
            );
            foreach ($editItems as &$editItem) {
                $attributes = json_decode((string)($editItem['attributes'] ?? '{}'), true) ?: [];
                $editItem['hsn_code'] = trim((string)($attributes['hsn'] ?? ($attributes['hsn_code'] ?? '')))
                    ?: trim((string)($editItem['catalog_hsn'] ?? ''));
                $masterRate = $editItem['hsn_code'] !== ''
                    ? HsnLookupService::getGstRate((string)$editItem['hsn_code'], (int)$cid)
                    : null;
                $editItem['gst_pct'] = $masterRate ?? $editItem['gst_pct'];
                $editItem['batch_id'] = $editItem['active_batch_id'] ? (int)$editItem['active_batch_id'] : null;
                $editItem['available_qty'] = (float)$editItem['available_qty'];
                $editItem['batch_remaining_qty'] = (float)$editItem['batch_remaining_qty'];
                $editItem['price'] = (float)$editItem['price'];
                $editItem['qty'] = (int)$editItem['qty'];
                $editItem['gst_pct'] = $editItem['gst_pct'] === null ? null : (float)$editItem['gst_pct'];
                $editItem['is_complementary'] = (int)$editItem['is_complementary'] === 1;
                $editItem['use_coupon'] = !empty($editItem['is_coupon_applied']);
                $editItem['discount'] = 0;
                $formattedVariantCode = \App\Services\QrService::formatBrandVariantCode((int)($editItem['id'] ?? 0))
                    ?: (string)($editItem['product_code'] ?? '');
                $rawCodes = json_decode((string)$editItem['scanned_codes'], true) ?: [];
                $normalizedCodes = [];
                foreach ((array)$rawCodes as $sc) {
                    $scStr = trim((string)$sc);
                    if ($scStr === '') {
                        continue;
                    }
                    if (preg_match('/^\d+$/', $scStr)) {
                        $scStr = \App\Services\QrService::formatBrandVariantCode((int)$scStr)
                            ?: ($formattedVariantCode !== '' ? $formattedVariantCode : $scStr);
                    }
                    $normalizedCodes[] = $scStr;
                }
                if (empty($normalizedCodes) && $formattedVariantCode !== '') {
                    $normalizedCodes[] = $formattedVariantCode;
                }
                $editItem['scanned_codes'] = array_values(array_unique($normalizedCodes));
                unset($editItem['production_batch_id'], $editItem['catalog_hsn'], $editItem['batch_qty'], $editItem['active_batch_id']);
            }
            unset($editItem);

            $editSplitCashAmount = 0.00;
            $editSplitUpiAmount = 0.00;
            if ((string)$editInvoice['payment_method'] === 'split') {
                $splitBalances = DB::fetchAll(
                    "SELECT ca.account_type,
                            SUM(CASE WHEN ct.type = 'credit' THEN ct.amount ELSE -ct.amount END) AS net_amount
                     FROM cash_transactions ct
                     JOIN cash_accounts ca ON ca.id = ct.account_id
                     WHERE ct.concern_id = ? AND ct.ref_id = ?
                       AND ct.ref_module IN ('Billing', 'Billing Adjustment')
                     GROUP BY ca.account_type",
                    [(int)$cid, $editInvoiceId]
                );
                foreach ($splitBalances as $splitBalance) {
                    if (in_array($splitBalance['account_type'], ['cash', 'petty_cash'], true)) {
                        $editSplitCashAmount += (float)$splitBalance['net_amount'];
                    } elseif ($splitBalance['account_type'] === 'bank') {
                        $editSplitUpiAmount += (float)$splitBalance['net_amount'];
                    }
                }
            }

            $notes = (string)($editInvoice['notes'] ?? '');
            $gstType = preg_match('/GST Type: (both|igst|exempt)/i', $notes, $gstTypeMatch) ? strtolower($gstTypeMatch[1]) : 'both';
            $gstPriceMode = preg_match('/GST Price Mode: (include|exclude)/i', $notes, $priceModeMatch) ? strtolower($priceModeMatch[1]) : 'exclude';
            $partyType = trim((string)($editInvoice['billing_company_name'] ?? '')) !== ''
                || stripos($notes, 'Billing For: company') !== false
                ? 'company'
                : 'customer';
            $channelKey = 'direct';
            foreach ($customerChannels as $channelRow) {
                if (strcasecmp((string)$channelRow['channel_name'], (string)$editInvoice['customer_channel']) === 0) {
                    $channelKey = (string)$channelRow['channel_key'];
                    break;
                }
            }
            $editData = [
                'id' => $editInvoiceId,
                'invoice_no' => (string)$editInvoice['invoice_no'],
                'billing_party_type' => $partyType,
                'customer_channel' => $channelKey,
                'invoice_date' => (string)$editInvoice['invoice_date'],
                'customer_mobile' => (string)($editInvoice['customer_phone'] ?? ''),
                'customer_name' => (string)($editInvoice['customer_name'] ?? ''),
                'customer_address' => (string)($editInvoice['customer_address'] ?? ''),
                'company_name' => (string)($editInvoice['billing_company_name'] ?? ''),
                'company_address' => (string)($editInvoice['billing_company_address'] ?? ''),
                'company_phone' => (string)($editInvoice['billing_company_phone'] ?? ''),
                'company_email' => (string)($editInvoice['billing_company_email'] ?? ''),
                'company_gstin' => (string)($editInvoice['billing_company_gstin'] ?? ''),
                'is_direct_bill' => (int)$editInvoice['is_direct_bill'] === 1,
                'applied_coupon_id' => (int)($editInvoice['applied_coupon_id'] ?? 0),
                'coupon_mode' => strtoupper((string)($editInvoice['coupon_mode'] ?? 'DIRECT')),
                'payment_method' => (string)$editInvoice['payment_method'],
                'payment_status' => (string)$editInvoice['payment_status'],
                'paid_amount' => (float)$editInvoice['paid_amount'],
                'split_cash_amount' => round($editSplitCashAmount, 2),
                'split_upi_amount' => round($editSplitUpiAmount, 2),
                'shipping_amount' => (float)$editInvoice['shipping_amount'],
                'overall_discount' => round(max(0.0, (float)($editInvoice['discount_amount'] ?? 0) - (float)($editInvoice['coupon_discount_amount'] ?? 0) - array_reduce($editItems, static fn(float $sum, array $it): float => $sum + max(0.0, (float)($it['discount'] ?? 0)), 0.0)), 2),
                'gst_type' => $gstType,
                'gst_price_mode' => $gstPriceMode,
                'is_online' => stripos($notes, '[Online Channel]') !== false,
                'items' => $editItems,
            ];
        }
        $concernsList = !$cid ? DB::fetchAll("SELECT id, name, code FROM concerns WHERE status = 'active' ORDER BY name ASC") : [];
        $this->render('concern/billing', [
            'pageTitle'        => 'POS Billing Terminal',
            'currentModule'    => 'billing',
            'concernName'      => $concernName,
            'staffName'        => $staffName,
            'invoices'         => $invoices,
            'variants'         => $variants,
            'selectedCid'      => $cid,
            'concernsList'     => $concernsList,
            'printInvoice'     => $printInvoice,
            'printItems'       => $printItems,
            'customerChannels' => $customerChannels,
            'activeCoupons'    => $activeCoupons,
            'editInvoice'       => $editInvoice,
            'editData'          => $editData,
            'canEditBilledPrice'=> Auth::can('billing', 'edit_price'),
            'posSettings'       => $posSettings,
            'generalSettings'   => $generalSettings,
        ]);
    }

    private function ensurePosCustomerChannels(int $concernId): array {
        static $schemaChecked = false;
        if (!$schemaChecked && !\App\Core\SchemaGuard::isReady('pos_customer_channels_schema') && !DB::pdo()->inTransaction()) {
            $schemaChecked = true;
            try {
                DB::query("
                    CREATE TABLE IF NOT EXISTS `pos_customer_channels` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `concern_id` INT NOT NULL,
                        `channel_key` VARCHAR(64) NOT NULL,
                        `channel_name` VARCHAR(100) NOT NULL,
                        `is_order_channel` TINYINT(1) NOT NULL DEFAULT 0,
                        `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                        `created_by` INT NULL,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE KEY `uk_pcc_concern_key` (`concern_id`, `channel_key`),
                        INDEX `idx_pcc_concern` (`concern_id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
            } catch (\Throwable $e) {}
            try {
                $cols = array_column(DB::fetchAll("SHOW COLUMNS FROM `sales_invoices`"), 'Field');
                if (!in_array('customer_channel', $cols, true)) {
                    DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `customer_channel` VARCHAR(100) NULL DEFAULT 'Direct Customer' AFTER `payment_status`");
                }
            } catch (\Throwable $e) {}
            \App\Core\SchemaGuard::markReady('pos_customer_channels_schema');
        }

        try {
            $existingCount = (int)DB::fetchValue("SELECT COUNT(*) FROM pos_customer_channels WHERE concern_id = ?", [$concernId]);
            if ($existingCount === 0) {
                $defaults = [
                    ['direct', 'Direct Customer', 0, 1],
                    ['website', 'Website Customer', 1, 0],
                    ['whatsapp', 'WhatsApp Customer', 1, 0],
                ];
                foreach ($defaults as [$key, $name, $isOrder, $isDef]) {
                    DB::query(
                        "INSERT INTO pos_customer_channels (concern_id, channel_key, channel_name, is_order_channel, is_default)
                         VALUES (?, ?, ?, ?, ?)",
                        [$concernId, $key, $name, $isOrder, $isDef]
                    );
                }
            }
        } catch (\Throwable $e) {}

        try {
            $rows = DB::fetchAll(
                "SELECT id, channel_key, channel_name, is_order_channel, is_default
                 FROM pos_customer_channels
                 WHERE concern_id = ?
                 ORDER BY is_default DESC, id ASC",
                [$concernId]
            );
            if (!empty($rows)) {
                return $rows;
            }
        } catch (\Throwable $e) {}

        return [
            ['id' => 0, 'channel_key' => 'direct', 'channel_name' => 'Direct Customer', 'is_order_channel' => 0, 'is_default' => 1],
            ['id' => 0, 'channel_key' => 'website', 'channel_name' => 'Website Customer', 'is_order_channel' => 1, 'is_default' => 0],
            ['id' => 0, 'channel_key' => 'whatsapp', 'channel_name' => 'WhatsApp Customer', 'is_order_channel' => 1, 'is_default' => 0],
        ];
    }

    public function storeCustomerChannel(): void {
        ModuleGuard::enforce('billing', 'add');
        $this->validateCsrf();

        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: 0;
        }
        if (!$cid) {
            $this->renderJson(['success' => false, 'message' => 'Active concern not found.'], 400);
            return;
        }

        $channelName = trim((string)($_POST['channel_name'] ?? ''));
        $isOrderChannel = !empty($_POST['is_order_channel']) ? 1 : 0;

        if ($channelName === '' || strlen($channelName) > 80) {
            $this->renderJson(['success' => false, 'message' => 'Enter a valid customer channel / field name (max 80 chars).'], 400);
            return;
        }

        $this->ensurePosCustomerChannels($cid);
        $channelKey = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $channelName), '_'));
        if ($channelKey === '') {
            $channelKey = 'custom_' . time();
        }
        $channelKey = substr($channelKey, 0, 60);

        $existing = DB::fetch(
            "SELECT id, channel_key, channel_name, is_order_channel
             FROM pos_customer_channels
             WHERE concern_id = ? AND (channel_key = ? OR LOWER(channel_name) = LOWER(?))
             LIMIT 1",
            [$cid, $channelKey, $channelName]
        );
        if ($existing) {
            $this->renderJson(['success' => true, 'channel' => $existing, 'existing' => true]);
            return;
        }

        DB::query(
            "INSERT INTO pos_customer_channels (concern_id, channel_key, channel_name, is_order_channel, is_default, created_by)
             VALUES (?, ?, ?, ?, 0, ?)",
            [$cid, $channelKey, $channelName, $isOrderChannel, Auth::id()]
        );
        $newId = (int)DB::lastInsertId();

        $this->renderJson([
            'success' => true,
            'channel' => [
                'id' => $newId,
                'channel_key' => $channelKey,
                'channel_name' => $channelName,
                'is_order_channel' => $isOrderChannel,
            ],
            'channels' => $this->ensurePosCustomerChannels($cid),
        ]);
    }

    public function listCustomerChannels(): void {
        ModuleGuard::enforce('billing', 'view');
        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: 0;
        }
        $channels = $cid ? $this->ensurePosCustomerChannels($cid) : [];
        $this->renderJson(['success' => true, 'channels' => $channels]);
    }

    public function updateCustomerChannel(): void {
        ModuleGuard::enforce('billing', 'edit');
        $this->validateCsrf();

        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: 0;
        }
        if (!$cid) {
            $this->renderJson(['success' => false, 'message' => 'Active concern not found.'], 400);
            return;
        }

        $channelId = (int)($_POST['channel_id'] ?? 0);
        $channelName = trim((string)($_POST['channel_name'] ?? ''));
        $isOrderChannel = !empty($_POST['is_order_channel']) ? 1 : 0;

        if (!$channelId || $channelName === '' || strlen($channelName) > 80) {
            $this->renderJson(['success' => false, 'message' => 'Valid channel ID and name (max 80 chars) are required.'], 400);
            return;
        }

        $existing = DB::fetch(
            "SELECT * FROM pos_customer_channels WHERE id = ? AND concern_id = ?",
            [$channelId, $cid]
        );
        if (!$existing) {
            $this->renderJson(['success' => false, 'message' => 'Customer channel not found.'], 404);
            return;
        }

        $dup = DB::fetchValue(
            "SELECT id FROM pos_customer_channels WHERE concern_id = ? AND LOWER(channel_name) = LOWER(?) AND id != ? LIMIT 1",
            [$cid, $channelName, $channelId]
        );
        if ($dup) {
            $this->renderJson(['success' => false, 'message' => 'Another channel with that name already exists.'], 400);
            return;
        }

        DB::query(
            "UPDATE pos_customer_channels SET channel_name = ?, is_order_channel = ? WHERE id = ? AND concern_id = ?",
            [$channelName, $isOrderChannel, $channelId, $cid]
        );

        AuditLog::log('UPDATE', 'pos_customer_channels', $channelId, $existing, [
            'channel_name' => $channelName,
            'is_order_channel' => $isOrderChannel,
        ]);

        $updated = DB::fetch("SELECT id, channel_key, channel_name, is_order_channel, is_default FROM pos_customer_channels WHERE id = ?", [$channelId]);
        $this->renderJson([
            'success' => true,
            'channel' => $updated,
            'channels' => $this->ensurePosCustomerChannels($cid),
        ]);
    }

    public function deleteCustomerChannel(): void {
        ModuleGuard::enforce('billing', 'delete');
        $this->validateCsrf();

        $cid = Auth::concernId();
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: 0;
        }
        if (!$cid) {
            $this->renderJson(['success' => false, 'message' => 'Active concern not found.'], 400);
            return;
        }

        $channelId = (int)($_POST['channel_id'] ?? 0);
        if (!$channelId) {
            $this->renderJson(['success' => false, 'message' => 'Invalid channel ID.'], 400);
            return;
        }

        $existing = DB::fetch(
            "SELECT * FROM pos_customer_channels WHERE id = ? AND concern_id = ?",
            [$channelId, $cid]
        );
        if (!$existing) {
            $this->renderJson(['success' => false, 'message' => 'Customer channel not found.'], 404);
            return;
        }

        $totalCount = (int)DB::fetchValue("SELECT COUNT(*) FROM pos_customer_channels WHERE concern_id = ?", [$cid]);
        if ($totalCount <= 1) {
            $this->renderJson(['success' => false, 'message' => 'At least one customer channel must remain.'], 400);
            return;
        }

        DB::query("DELETE FROM pos_customer_channels WHERE id = ? AND concern_id = ?", [$channelId, $cid]);
        AuditLog::log('DELETE', 'pos_customer_channels', $channelId, $existing, null);

        $this->renderJson([
            'success' => true,
            'deleted_key' => $existing['channel_key'],
            'channels' => $this->ensurePosCustomerChannels($cid),
        ]);
    }

    public function variantLookup(): void {
        $query = trim($_GET['q'] ?? '');
        if (empty($query)) {
            $this->renderJson(['success' => false, 'message' => 'Empty search query.'], 400);
            return;
        }
        if (preg_match('/^(?:\d+|V\d+)$/iD', $query)) {
            $this->renderJson(['success' => false, 'message' => 'Scan the full product code or QR label; short variant IDs are not accepted.'], 404);
            return;
        }

        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        $isAllConcernsAdmin = !$cid && Auth::isSuperAdmin();

        $variantId = null;
        $finishedGoodsCode = !ctype_digit($query) ? QrService::parseFinishedGoodsCode($query) : null;
        if ($finishedGoodsCode && preg_match('/^GRMV\d+$/iD', $query)) {
            $canonicalCode = QrService::formatBrandVariantCode((int)$finishedGoodsCode['variant_id']);
            if (!hash_equals($canonicalCode, strtoupper($query))) {
                $finishedGoodsCode = null;
            }
        }
        if ($finishedGoodsCode) {
            $lookupCid = $cid;
            if (!$lookupCid && $isAllConcernsAdmin && !empty($finishedGoodsCode['variant_id'])) {
                $lookupCid = (int)DB::fetchValue("SELECT concern_id FROM variants WHERE id = ?", [(int)$finishedGoodsCode['variant_id']]);
            }
            $lookedUpVariant = $lookupCid ? QrService::lookupVariant($query, (int)$lookupCid) : null;
            if (!$lookedUpVariant) {
                $this->renderJson(['success' => false, 'message' => "Item '{$query}' not found."], 404);
                return;
            }
            $variantId = (int)$lookedUpVariant['id'];
            if (!$cid && $isAllConcernsAdmin) {
                $cid = (int)$lookedUpVariant['concern_id'];
            }
        }

        // Only accept full structured legacy QR format like C1-S1-V5 (not partial V019)
        if (!$variantId && preg_match('/^C\d+-S\d+-V(\d+)$/i', $query, $matches)) {
            $variantId = (int)$matches[1];
        }

        \App\Controllers\CatalogMappingController::ensureComplementarySchema();
        $sql = "SELECT v.id, v.concern_id, v.catalog_id, v.product_code, v.name, v.price, v.mrp, v.size, v.attributes,
                       (CASE WHEN COALESCE(v.is_complementary, 0) = 1
                             OR COALESCE(cat.is_complementary, 0) = 1
                             OR COALESCE(sub.is_complementary, 0) = 1
                             OR COALESCE(ssc.is_complementary, 0) = 1
                        THEN 1 ELSE 0 END) AS is_complementary,
                       COALESCE(c.hsn_code, cat.default_hsn, '') AS catalog_hsn,
                       COALESCE(c.gst_rate, cat.default_gst_rate) AS catalog_gst_rate,
                       COALESCE(s.qty, 0) AS available_qty
                FROM variants v
                LEFT JOIN (
                    SELECT variant_id, concern_id, SUM(qty) AS qty
                    FROM stocks
                    WHERE (location = 'Main Store' OR location = 'Main Store (WH-01)')
                    GROUP BY variant_id, concern_id
                ) s ON v.id = s.variant_id AND s.concern_id = " . ($cid ? "?" : "v.concern_id") . "
                LEFT JOIN catalogs c ON c.id = v.catalog_id AND c.concern_id = v.concern_id
                LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, c.category_id)
                LEFT JOIN subcategories sub ON sub.id = COALESCE(v.subcategory_id, c.subcategory_id)
                LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(v.sub_sub_category_id, c.sub_sub_category_id)
                WHERE v.status = 'active'";
        $params = [];
        if ($cid) {
            $params[] = $cid;
            $sql .= " AND (v.concern_id = ? OR COALESCE(s.qty, 0) > 0)";
            $params[] = $cid;
        }

        if ($variantId) {
            $sql .= " AND v.id = ?";
            $params[] = $variantId;
        } else {
            $sql .= " AND (LOWER(v.product_code) = LOWER(?) OR LOWER(v.name) = LOWER(?))";
            $params[] = $query;
            $params[] = $query;
        }
        $sql .= " LIMIT 1";

        $variant = DB::fetch($sql, $params);
        if (!$variant) {
            $this->renderJson(['success' => false, 'message' => "Item '{$query}' not found."], 404);
            return;
        }

        $attrs = json_decode($variant['attributes'] ?? '{}', true) ?: [];
        $hsnCode = trim((string)($attrs['hsn'] ?? ($attrs['hsn_code'] ?? ($variant['catalog_hsn'] ?? ''))));
        $masterRate = $hsnCode !== ''
            ? HsnLookupService::getGstRate($hsnCode, (int)$variant['concern_id'])
            : null;
        $gstRate = $masterRate ?? (
            $variant['catalog_gst_rate'] !== null
                ? (float)$variant['catalog_gst_rate']
                : null
        );
        if ($gstRate === null) {
            $purchaseRate = DB::fetchValue(
                "SELECT pbi.gst_rate
                 FROM purchase_bill_items pbi
                 JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id AND pb.concern_id = pbi.concern_id
                 WHERE pbi.concern_id = ? AND pbi.inward_status = 'completed' AND pbi.gst_rate > 0
                   AND (pbi.variant_id = ? OR (pbi.catalog_id IS NOT NULL AND pbi.catalog_id = ?))
                 ORDER BY pb.bill_date DESC, pbi.id DESC
                 LIMIT 1",
                [(int)$variant['concern_id'], (int)$variant['id'], (int)($variant['catalog_id'] ?? 0)]
            );
            $gstRate = $purchaseRate === null ? null : (float)$purchaseRate;
        }

        $this->renderJson([
            'success' => true,
            'variant' => [
                'id'            => (int)$variant['id'],
                'concern_id'    => (int)$variant['concern_id'],
                'product_code'      => $variant['product_code'],
                'name'          => $variant['name'],
                'size'          => $variant['size'] ?: '-',
                'price'         => (float)$variant['price'],
                'mrp'           => $this->resolvePosVariantMrp($variant),
                'is_complementary' => (int)$variant['is_complementary'] === 1,
                'available_qty' => (float)$variant['available_qty'],
                'hsn_code'      => $hsnCode,
                'gst_pct'       => $gstRate,
            ]
        ]);
    }

    private function resolvePosVariantMrp(array $variant): float {
        $mrp = (float)($variant['mrp'] ?? 0);
        if ($mrp > 0) {
            return $mrp;
        }

        $purchaseMrp = DB::fetchValue(
            "SELECT pbi.mrp
             FROM purchase_bill_items pbi
             JOIN purchase_bills pb ON pb.id = pbi.purchase_bill_id AND pb.concern_id = pbi.concern_id
             WHERE pbi.concern_id = ?
               AND pbi.section_type = 'finished_goods'
               AND COALESCE(pbi.inward_status, 'pending') = 'completed'
               AND pbi.mrp > 0
               AND (
                   pbi.variant_id = ?
                   OR (pbi.item_code = ? AND ? <> '')
                   OR (
                       pbi.catalog_id = ?
                       AND ? > 0
                       AND LOWER(TRIM(COALESCE(pbi.specification, ''))) = LOWER(TRIM(?))
                   )
               )
             ORDER BY CASE
                          WHEN pbi.variant_id = ? THEN 0
                          WHEN pbi.item_code = ? AND ? <> '' THEN 1
                          ELSE 2
                      END,
                      pb.bill_date DESC, pbi.id DESC
             LIMIT 1",
            [
                (int)($variant['concern_id'] ?? 0),
                (int)($variant['id'] ?? 0),
                (string)($variant['product_code'] ?? ''),
                (string)($variant['product_code'] ?? ''),
                (int)($variant['catalog_id'] ?? 0),
                (int)($variant['catalog_id'] ?? 0),
                (string)($variant['size'] ?? ''),
                (int)($variant['id'] ?? 0),
                (string)($variant['product_code'] ?? ''),
                (string)($variant['product_code'] ?? ''),
            ]
        );
        if ($purchaseMrp !== null && (float)$purchaseMrp > 0) {
            return (float)$purchaseMrp;
        }

        return max(0, (float)($variant['price'] ?? 0));
    }

    public function customerLookup(): void {
        $phone = trim($_GET['phone'] ?? $_GET['q'] ?? '');
        $cleanPhone = preg_replace('/[^\d]/', '', $phone);
        if (empty($cleanPhone) && empty($phone)) {
            $this->renderJson(['found' => false, 'customers' => []]);
            return;
        }

        $searchQuery = !empty($cleanPhone) ? $cleanPhone : $phone;
        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();

        $sql = "SELECT c.id, c.concern_id, c.code, c.name, c.phone, c.email, c.gstin, c.address, c.city
                FROM customers c
                WHERE (c.phone = ? OR c.phone LIKE ? OR c.name LIKE ?)";
        $params = [$searchQuery, $searchQuery . '%', '%' . $phone . '%'];
        if ($cid) {
            $sql .= " ORDER BY (c.concern_id = ?) DESC, (c.phone = ?) DESC, c.id DESC LIMIT 50";
            $params[] = $cid;
            $params[] = $searchQuery;
        } else {
            $sql .= " ORDER BY (c.phone = ?) DESC, c.id DESC LIMIT 50";
            $params[] = $searchQuery;
        }

        $candidates = DB::fetchAll($sql, $params);
        $list = [];
        if (!empty($candidates)) {
            $candIds = [];
            $candPhones = [];
            foreach ($candidates as $cand) {
                $candIds[(int)$cand['id']] = (int)$cand['id'];
                $ph = trim((string)($cand['phone'] ?? ''));
                if ($ph !== '') {
                    $candPhones[$ph] = $ph;
                }
            }

            $aggWhere = [];
            $aggParams = [];
            if (!empty($candIds)) {
                $phIds = implode(',', array_fill(0, count($candIds), '?'));
                $aggWhere[] = "si.customer_id IN ({$phIds})";
                array_push($aggParams, ...array_values($candIds));
            }
            if (!empty($candPhones)) {
                $phPhones = implode(',', array_fill(0, count($candPhones), '?'));
                $aggWhere[] = "c2.phone IN ({$phPhones})";
                array_push($aggParams, ...array_values($candPhones));
            }

            $byId = [];
            $byPhone = [];
            if (!empty($aggWhere)) {
                $aggRows = DB::fetchAll(
                    "SELECT si.customer_id, c2.phone,
                            COUNT(*) AS order_count,
                            COALESCE(SUM(si.net_amount), 0) AS total_spent,
                            MAX(si.invoice_date) AS last_order_date
                     FROM sales_invoices si
                     JOIN customers c2 ON c2.id = si.customer_id
                     WHERE si.voided_at IS NULL
                       AND (" . implode(' OR ', $aggWhere) . ")
                     GROUP BY si.customer_id, c2.phone",
                    $aggParams
                );
                foreach ($aggRows as $ar) {
                    $cnt = (int)$ar['order_count'];
                    $amt = (float)$ar['total_spent'];
                    $dt = $ar['last_order_date'] ?: null;
                    $custKey = (int)$ar['customer_id'];
                    $byId[$custKey] = [
                        'order_count' => ($byId[$custKey]['order_count'] ?? 0) + $cnt,
                        'total_spent' => ($byId[$custKey]['total_spent'] ?? 0.0) + $amt,
                        'last_order_date' => (!empty($byId[$custKey]['last_order_date']) && $dt !== null)
                            ? max($byId[$custKey]['last_order_date'], $dt)
                            : ($dt ?? ($byId[$custKey]['last_order_date'] ?? null)),
                    ];
                    $phKey = trim((string)($ar['phone'] ?? ''));
                    if ($phKey !== '') {
                        $byPhone[$phKey] = [
                            'order_count' => ($byPhone[$phKey]['order_count'] ?? 0) + $cnt,
                            'total_spent' => ($byPhone[$phKey]['total_spent'] ?? 0.0) + $amt,
                            'last_order_date' => (!empty($byPhone[$phKey]['last_order_date']) && $dt !== null)
                                ? max($byPhone[$phKey]['last_order_date'], $dt)
                                : ($dt ?? ($byPhone[$phKey]['last_order_date'] ?? null)),
                        ];
                    }
                }
            }

            foreach ($candidates as &$cand) {
                $phKey = trim((string)($cand['phone'] ?? ''));
                $stats = ($phKey !== '' && isset($byPhone[$phKey]))
                    ? $byPhone[$phKey]
                    : ($byId[(int)$cand['id']] ?? ['order_count' => 0, 'total_spent' => 0.0, 'last_order_date' => null]);
                $cand['order_count'] = $stats['order_count'];
                $cand['total_spent'] = $stats['total_spent'];
                $cand['last_order_date'] = $stats['last_order_date'];
            }
            unset($cand);

            usort($candidates, static function (array $a, array $b) use ($cid, $searchQuery): int {
                if ($cid) {
                    $aCid = ((int)$a['concern_id'] === (int)$cid) ? 1 : 0;
                    $bCid = ((int)$b['concern_id'] === (int)$cid) ? 1 : 0;
                    if ($aCid !== $bCid) return $bCid <=> $aCid;
                }
                $aExact = ((string)$a['phone'] === $searchQuery) ? 1 : 0;
                $bExact = ((string)$b['phone'] === $searchQuery) ? 1 : 0;
                if ($aExact !== $bExact) return $bExact <=> $aExact;
                if ($a['order_count'] !== $b['order_count']) return $b['order_count'] <=> $a['order_count'];
                return (int)$b['id'] <=> (int)$a['id'];
            });
            $list = array_slice($candidates, 0, 5);
        }
        if (!empty($list)) {
            $formattedList = array_map(function($c) {
                return [
                    'id' => (int)$c['id'],
                    'concern_id' => (int)$c['concern_id'],
                    'name' => $c['name'],
                    'phone' => $c['phone'],
                    'address' => $c['address'] ?: ($c['city'] ?: ''),
                    'city' => $c['city'] ?: '',
                    'gstin' => $c['gstin'] ?: '',
                    'order_count' => (int)$c['order_count'],
                    'total_spent' => (float)$c['total_spent'],
                    'last_order_date' => $c['last_order_date'] ?: null,
                ];
            }, $list);

            $best = $formattedList[0];

            $this->renderJson([
                'found' => true,
                'customer' => $best,
                'customers' => $formattedList,
            ]);
        } else {
            $this->renderJson(['found' => false, 'customers' => []]);
        }
    }

    public function productionBatchLookup(): void {
        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        if (!$cid) {
            $this->renderJson(['success' => false, 'message' => 'Select a concern before loading production batches.'], 400);
            return;
        }

        $batches = DB::fetchAll(
            "SELECT b.id, b.batch_no, b.batch_qty, b.variant_id, v.attributes,
                    (CASE WHEN COALESCE(v.is_complementary, 0) = 1
                          OR COALESCE(cat.is_complementary, 0) = 1
                          OR COALESCE(sub.is_complementary, 0) = 1
                          OR COALESCE(ssc.is_complementary, 0) = 1
                     THEN 1 ELSE 0 END) AS is_complementary,
                    v.name AS product_name, v.product_code, v.size, v.price, v.mrp,
                    COALESCE(c.gst_rate, cat.default_gst_rate) AS gst_pct,
                    COALESCE(c.hsn_code, '') AS hsn_code,
                    COALESCE(s.qty, 0) AS available_qty,
                    GREATEST(0, b.batch_qty - COALESCE((
                        SELECT SUM(sii.qty)
                        FROM sales_invoice_items sii
                        JOIN sales_invoices sold_si ON sold_si.id = sii.sales_invoice_id
                        WHERE sii.production_batch_id = b.id AND sold_si.voided_at IS NULL
                    ), 0)) AS batch_remaining_qty
             FROM batches b
             JOIN variants v ON v.id = b.variant_id AND v.concern_id = b.concern_id
             LEFT JOIN catalogs c ON c.id = v.catalog_id AND c.concern_id = v.concern_id
             LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, c.category_id)
             LEFT JOIN subcategories sub ON sub.id = COALESCE(v.subcategory_id, c.subcategory_id)
             LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(v.sub_sub_category_id, c.sub_sub_category_id)
             LEFT JOIN stocks s ON s.concern_id = b.concern_id
                               AND s.variant_id = b.variant_id
                               AND s.location = 'Main Store'
             WHERE b.concern_id = ? AND UPPER(b.status) = 'APPROVED'
               AND b.batch_qty > 0 AND COALESCE(s.qty, 0) > 0
             ORDER BY b.created_at DESC, b.id DESC",
            [$cid]
        );

        foreach ($batches as &$batch) {
            $attributes = json_decode($batch['attributes'] ?? '{}', true) ?: [];
            $batch['id'] = (int)$batch['id'];
            $batch['variant_id'] = (int)$batch['variant_id'];
            $batch['batch_qty'] = (float)$batch['batch_qty'];
            $batch['available_qty'] = (float)$batch['available_qty'];
            $batch['batch_remaining_qty'] = (float)$batch['batch_remaining_qty'];
            $batch['is_complementary'] = (int)$batch['is_complementary'] === 1;
            $batch['price'] = (float)$batch['price'];
            $batch['mrp'] = (float)$batch['mrp'];
            $batch['gst_pct'] = $batch['gst_pct'] === null ? null : (float)$batch['gst_pct'];
            $batch['hsn_code'] = !empty($attributes['hsn']) ? $attributes['hsn'] : $batch['hsn_code'];
            if ($batch['gst_pct'] === null && $batch['hsn_code'] !== '') {
                $masterRate = \App\Services\HsnLookupService::getGstRate((string)$batch['hsn_code'], (int)$cid);
                $batch['gst_pct'] = $masterRate;
            }
            unset($batch['attributes']);
        }
        unset($batch);

        $this->renderJson(['success' => true, 'batches' => $batches]);
    }

    private function ensurePosRoundOffColumn(): void {
        $schemaKey = 'pos_invoice_money_precision_v1';
        if (\App\Core\SchemaGuard::isReady($schemaKey)) {
            return;
        }

        $invoiceColumnRows = DB::fetchAll("SHOW COLUMNS FROM `sales_invoices`");
        $invoiceColumns = [];
        foreach ($invoiceColumnRows as $column) {
            $invoiceColumns[$column['Field']] = strtolower((string) $column['Type']);
        }
        if (!isset($invoiceColumns['round_off_amount'])) {
            DB::query("ALTER TABLE `sales_invoices` ADD COLUMN `round_off_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `net_amount`");
            $invoiceColumns['round_off_amount'] = 'decimal(12,2)';
        }

        $invoiceMoneyDefinitions = [
            'total_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'tax_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'discount_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'coupon_discount_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'net_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'round_off_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'shipping_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
            'paid_amount' => 'DECIMAL(12,2) NOT NULL DEFAULT 0.00',
        ];
        $invoiceAlterations = [];
        foreach ($invoiceMoneyDefinitions as $column => $definition) {
            if (isset($invoiceColumns[$column]) && !preg_match('/^decimal\\(\\d+,2\\)$/', $invoiceColumns[$column])) {
                $invoiceAlterations[] = "MODIFY COLUMN `{$column}` {$definition}";
            }
        }
        if ($invoiceAlterations) {
            DB::query("ALTER TABLE `sales_invoices` " . implode(', ', $invoiceAlterations));
        }

        $itemColumnRows = DB::fetchAll("SHOW COLUMNS FROM `sales_invoice_items`");
        $itemColumns = [];
        foreach ($itemColumnRows as $column) {
            $itemColumns[$column['Field']] = strtolower((string) $column['Type']);
        }
        $itemMoneyDefinitions = [
            'unit_price' => 'DECIMAL(12,2) NOT NULL',
            'total_price' => 'DECIMAL(12,2) NOT NULL',
            'gst_amount' => 'DECIMAL(12,2) NULL',
        ];
        $itemAlterations = [];
        foreach ($itemMoneyDefinitions as $column => $definition) {
            if (isset($itemColumns[$column]) && !preg_match('/^decimal\\(\\d+,2\\)$/', $itemColumns[$column])) {
                $itemAlterations[] = "MODIFY COLUMN `{$column}` {$definition}";
            }
        }
        if ($itemAlterations) {
            DB::query("ALTER TABLE `sales_invoice_items` " . implode(', ', $itemAlterations));
        }
        \App\Core\SchemaGuard::markReady($schemaKey);
    }

    public function completePosSale(): void {
        $editingInvoiceId = is_scalar($_POST['invoice_id'] ?? null) ? (int)$_POST['invoice_id'] : 0;
        ModuleGuard::enforce('billing', $editingInvoiceId > 0 ? 'edit' : 'add');
        $canEditBilledPrice = Auth::can('billing', 'edit_price');
        $terminalPath = $editingInvoiceId > 0
            ? '/m/billing/create?edit_id=' . $editingInvoiceId
            : '/m/billing/create';
        $this->validateCsrf();
        $this->ensurePosRoundOffColumn();
        \App\Services\StockService::consolidateLegacyLocations();
        $cid = Auth::concernId();
        if ($cid && !DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$cid])) {
            $cid = null;
        }
        if (!$cid && Auth::isSuperAdmin()) {
            $billConcernId = (int)($_POST['bill_concern_id'] ?? 0);
            if ($billConcernId > 0 && DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$billConcernId])) {
                $cid = $billConcernId;
            }
        }
        $cartItemsRawForCid = json_decode((string)($_POST['cart_items_json'] ?? '[]'), true);
        if (!$cid && Auth::isSuperAdmin() && is_array($cartItemsRawForCid) && !empty($cartItemsRawForCid[0]['id'])) {
            $firstVariantCid = (int)DB::fetchValue("SELECT concern_id FROM variants WHERE id = ?", [(int)$cartItemsRawForCid[0]['id']]);
            if ($firstVariantCid > 0) {
                $cid = $firstVariantCid;
            }
        }
        if (!$cid && Auth::isSuperAdmin()) {
            $cid = (int)DB::fetchValue("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1") ?: null;
        }
        if (!$cid && Auth::isSuperAdmin()) {
            $billConcernId = (int)($_GET['bill_concern_id'] ?? 0);
            if ($billConcernId > 0 && DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$billConcernId])) {
                $cid = $billConcernId;
            }
        }
        $posSettings = \App\Services\SettingsService::getGroup('pos');
        $requireOpenShift = ($posSettings['require_open_shift'] ?? '1') === '1';
        if (!$cid || !DB::fetchValue("SELECT id FROM concerns WHERE id = ? AND status = 'active'", [$cid])) {
            $this->flash('error', 'No active concern is available for POS billing. Select an active concern before completing a sale.');
            $this->redirect($terminalPath);
            return;
        }
        if ($requireOpenShift && $editingInvoiceId === 0 && !$this->getOpenCashierShift((int)$cid)) {
            $this->flash('error', 'Cashier shift is closed. Please open a shift in Cash & Cash Flow before creating POS bills.');
            $this->redirect('/m/billing');
            return;
        }

        $custMobile  = trim($_POST['customer_mobile'] ?? '');
        $custName    = trim($_POST['customer_name'] ?? '');
        $custAddress = trim($_POST['customer_address'] ?? '');
        $billingPartyType = $_POST['billing_party_type'] ?? 'customer';
        $customerChannelKey = $billingPartyType === 'company'
            ? 'direct'
            : trim((string)($_POST['customer_channel'] ?? 'direct'));
        $channelsList = $this->ensurePosCustomerChannels((int)$cid);
        $customerChannelName = 'Direct Customer';
        $isOrderChannel = false;
        foreach ($channelsList as $chRow) {
            if (strcasecmp((string)$chRow['channel_key'], $customerChannelKey) === 0 || strcasecmp((string)$chRow['channel_name'], $customerChannelKey) === 0) {
                $customerChannelName = (string)$chRow['channel_name'];
                $isOrderChannel = !empty($chRow['is_order_channel']);
                break;
            }
        }
        $companyName = $_POST['company_name'] ?? '';
        $companyAddress = $_POST['company_address'] ?? '';
        $companyPhone = $_POST['company_phone'] ?? '';
        $companyEmail = $_POST['company_email'] ?? '';
        $companyGstin = $_POST['company_gstin'] ?? '';
        $invoiceDateRaw = $_POST['invoice_date'] ?? date('Y-m-d');
        $directBillRaw = $_POST['is_direct_bill'] ?? '0';
        $gstType     = $_POST['gst_type'] ?? ($posSettings['default_gst_type'] ?? 'both'); // 'both', 'igst', 'exempt'
        $gstPriceMode = $_POST['gst_price_mode'] ?? 'include';
        $payMethod   = $_POST['payment_method'] ?? 'cash';
        $paymentStatus = ($isOrderChannel || $editingInvoiceId > 0) ? ($_POST['payment_status'] ?? 'paid') : 'paid';
        $isOnline    = $payMethod !== 'cash' || !empty($_POST['is_online']) || $isOrderChannel;
        $shippingRaw = ($isOrderChannel || $editingInvoiceId > 0) ? ($_POST['shipping_amount'] ?? '0') : '0';

        if (!is_string($payMethod) || !in_array($payMethod, ['cash', 'bank_transfer', 'upi', 'credit', 'card', 'split'], true)) {
            $this->flash('error', 'Choose a valid payment method.');
            $this->redirect($terminalPath);
            return;
        }
        if (!is_string($paymentStatus) || !in_array($paymentStatus, ['paid', 'partial', 'unpaid'], true)) {
            $this->flash('error', 'Choose a valid payment status.');
            $this->redirect($terminalPath);
            return;
        }
        if (!is_scalar($shippingRaw)) {
            $this->flash('error', 'Enter a valid shipping amount.');
            $this->redirect($terminalPath);
            return;
        }
        $shippingRaw = trim((string)$shippingRaw);
        if ($shippingRaw === '') {
            $shippingRaw = '0';
        }
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $shippingRaw) || (float)$shippingRaw > 9999999999.99) {
            $this->flash('error', 'Shipping must be a non-negative amount with up to two decimal places.');
            $this->redirect($terminalPath);
            return;
        }
        $shippingAmount = (float)$shippingRaw;
        $advancePaid = 0.00;
        if ($paymentStatus === 'partial') {
            $advanceRaw = $_POST['advance_paid'] ?? '0';
            if (!is_scalar($advanceRaw)) {
                $this->flash('error', 'Enter a valid advance payment.');
                $this->redirect($terminalPath);
                return;
            }
            $advanceRaw = trim((string)$advanceRaw);
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $advanceRaw) || (float)$advanceRaw > 9999999999.99) {
                $this->flash('error', 'Advance paid must be a non-negative amount with up to two decimal places.');
                $this->redirect($terminalPath);
                return;
            }
            $advancePaid = (float)$advanceRaw;
        }
        if (!in_array($gstType, ['both', 'igst', 'exempt'], true)) {
            $this->flash('error', 'Choose a valid GST type.');
            $this->redirect($terminalPath);
            return;
        }
        if (!in_array($gstPriceMode, ['include', 'exclude'], true)) {
            $this->flash('error', 'Choose whether the item prices include or exclude GST.');
            $this->redirect($terminalPath);
            return;
        }
        if (!in_array($billingPartyType, ['customer', 'company'], true)) {
            $this->flash('error', 'Choose whether this bill is for a customer or company.');
            $this->redirect($terminalPath);
            return;
        }
        if ($billingPartyType === 'customer') {
            if ($custMobile !== '' && !preg_match('/^[6-9][0-9]{9}$/D', $custMobile)) {
                $this->flash('error', 'Enter a valid 10-digit customer mobile number.');
                $this->redirect($terminalPath);
                return;
            }
            if ($custName === '' || strlen($custName) > 150) {
                $this->flash('error', 'Enter the customer name.');
                $this->redirect($terminalPath);
                return;
            }
            if ($custAddress !== '' && strlen($custAddress) > 255) {
                $this->flash('error', 'Customer address must be 255 characters or less.');
                $this->redirect($terminalPath);
                return;
            }
        }
        if (!is_string($invoiceDateRaw)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $invoiceDateRaw)
            || !checkdate((int)substr($invoiceDateRaw, 5, 2), (int)substr($invoiceDateRaw, 8, 2), (int)substr($invoiceDateRaw, 0, 4))) {
            $this->flash('error', 'Enter a valid bill date.');
            $this->redirect($terminalPath);
            return;
        }
        if (!is_scalar($directBillRaw) || !in_array((string)$directBillRaw, ['0', '1'], true)) {
            $this->flash('error', 'Choose a valid bill classification.');
            $this->redirect($terminalPath);
            return;
        }
        if (!is_string($billingPartyType) || !in_array($billingPartyType, ['customer', 'company'], true)) {
            $this->flash('error', 'Choose a valid billing party type.');
            $this->redirect($terminalPath);
            return;
        }

        $isDirectBill = (string)$directBillRaw === '1';
        if ($isDirectBill && $billingPartyType !== 'company') {
            $this->flash('error', 'Only company bills can be separated as direct bills.');
            $this->redirect($terminalPath);
            return;
        }
        if ($billingPartyType === 'company') {
            $companyFields = [
                'Company name' => $companyName,
                'Company address' => $companyAddress,
                'Company phone' => $companyPhone,
                'Company email' => $companyEmail,
                'Company GSTIN' => $companyGstin,
            ];
            foreach ($companyFields as $label => $value) {
                if (!is_string($value)) {
                    $this->flash('error', $label . ' must be valid text.');
                    $this->redirect($terminalPath);
                    return;
                }
            }
            $companyName = trim($companyName);
            $companyAddress = trim($companyAddress);
            $companyPhone = trim($companyPhone);
            $companyEmail = trim($companyEmail);
            $companyGstin = strtoupper(trim($companyGstin));
            if ($companyName === '' || strlen($companyName) > 150
                || strlen($companyAddress) > 255 || strlen($companyPhone) > 30
                || strlen($companyEmail) > 100 || strlen($companyGstin) > 15) {
                $this->flash('error', 'Check the company name, address, phone, email, and GSTIN lengths.');
                $this->redirect($terminalPath);
                return;
            }
            if ($companyPhone === '') {
                $this->flash('error', 'Enter the company phone number.');
                $this->redirect($terminalPath);
                return;
            }
            $companyPhoneDigits = preg_replace('/[^0-9]/', '', $companyPhone);
            if ($companyPhoneDigits === null || !preg_match('/^[6-9][0-9]{9}$/', $companyPhoneDigits)) {
                $this->flash('error', 'Enter a valid 10-digit company phone number.');
                $this->redirect($terminalPath);
                return;
            }
            if ($companyEmail !== '' && !filter_var($companyEmail, FILTER_VALIDATE_EMAIL)) {
                $this->flash('error', 'Enter a valid company email address.');
                $this->redirect($terminalPath);
                return;
            }
            if ($companyGstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $companyGstin)) {
                $this->flash('error', 'Enter a valid 15-character GSTIN.');
                $this->redirect($terminalPath);
                return;
            }
        }

        $cartItemsJson = $_POST['cart_items_json'] ?? '[]';
        $items = json_decode($cartItemsJson, true);

        if (empty($items) || !is_array($items)) {
            $this->flash('error', 'Cannot complete sale: Billing cart is empty.');
            $this->redirect($terminalPath);
            return;
        }

        \App\Services\CouponService::ensureSchema();
        $maxAttempts = 3;
        for ($txAttempt = 1; $txAttempt <= $maxAttempts; $txAttempt++) {
        DB::beginTransaction();
        try {
            $existingInvoice = null;
            if ($editingInvoiceId > 0) {
                $existingInvoice = DB::fetch(
                    "SELECT id, invoice_no, applied_coupon_id, invoice_date
                     FROM sales_invoices
                     WHERE id = ? AND concern_id = ? AND voided_at IS NULL
                     LIMIT 1 FOR UPDATE",
                    [$editingInvoiceId, $cid]
                );
                if (!$existingInvoice) {
                    throw new \RuntimeException('Invoice not found or it has already been voided.');
                }
                $mutationBlockReason = $this->invoiceMutationBlockReason($cid, $editingInvoiceId);
                if ($mutationBlockReason !== null) {
                    throw new \RuntimeException($mutationBlockReason);
                }
                $this->restorePosInvoiceStock($cid, $editingInvoiceId, (string)$existingInvoice['invoice_no']);
                if (!empty($existingInvoice['applied_coupon_id'])) {
                    $this->releasePosCoupon((int)$existingInvoice['applied_coupon_id'], $editingInvoiceId);
                }
                DB::query("DELETE FROM sales_invoice_items WHERE sales_invoice_id = ?", [$editingInvoiceId]);
            }

            // 1. Resolve or create the invoice customer.
            $customerId = null;
            if ($billingPartyType === 'company') {
                $company = null;
                if ($companyGstin !== '') {
                    $company = DB::fetch(
                        "SELECT id FROM customers
                         WHERE concern_id = ? AND status = 'active' AND gstin = ?
                         ORDER BY id ASC LIMIT 1",
                        [$cid, $companyGstin]
                    );
                } elseif ($companyPhone !== '' || $companyEmail !== '') {
                    $company = DB::fetch(
                        "SELECT id FROM customers
                         WHERE concern_id = ? AND status = 'active' AND name = ?
                           AND COALESCE(phone, '') = ? AND COALESCE(email, '') = ?
                           AND COALESCE(gstin, '') = ''
                         ORDER BY id ASC LIMIT 1",
                        [$cid, $companyName, $companyPhone, $companyEmail]
                    );
                }
                if (!$company) {
                    $companyCode = 'CUST-' . random_int(10000, 99999);
                    DB::query(
                        "INSERT INTO customers (concern_id, code, name, phone, email, gstin, address, city, status, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, '', 'active', NOW())",
                        [$cid, $companyCode, $companyName, $companyPhone, $companyEmail, $companyGstin, $companyAddress]
                    );
                    $customerId = (int)DB::lastInsertId();
                } else {
                    $customerId = (int)$company['id'];
                }
            } else {
                if (!empty($custMobile)) {
                    $existingCust = DB::fetch(
                        "SELECT id FROM customers WHERE concern_id = ? AND phone = ? LIMIT 1",
                        [$cid, $custMobile]
                    );
                    if ($existingCust) {
                        $customerId = (int)$existingCust['id'];
                        if ($editingInvoiceId > 0) {
                            DB::query(
                                "UPDATE customers SET name = ?, address = ? WHERE id = ? AND concern_id = ?",
                                [$custName, $custAddress, $customerId, $cid]
                            );
                        }
                    }
                }
                if (!$customerId) {
                    $custCode = 'CUST-' . rand(10000, 99999);
                    DB::query(
                        "INSERT INTO customers (concern_id, code, name, phone, address, city, status, created_at)
                         VALUES (?, ?, ?, ?, ?, 'Retail Store', 'active', NOW())",
                        [$cid, $custCode, $custName, $custMobile, $custAddress]
                    );
                    $customerId = (int)DB::lastInsertId();
                }
            }

            // 2. Calculate Totals
            $taxableSubtotal = 0.00;
            $taxTotal = 0.00;
            $billedItemsSubtotal = 0.00;
            $discountTotal = 0.00;
            $extraProductsTotal = 0.00;
            $couponProductCount = 0;
            $calculatedItems = [];
            $requestedQtyByVariant = [];
            $requestedQtyByBatch = [];

            // Batch-load and row-lock all cart variants in a single query
            $cartVariantIds = array_values(array_unique(array_filter(array_map(
                static fn($it): int => (int)($it['id'] ?? 0),
                $items
            ), static fn(int $id): bool => $id > 0)));
            $variantsById = [];
            if (!empty($cartVariantIds)) {
                $vPlaceholders = implode(',', array_fill(0, count($cartVariantIds), '?'));
                $lockedVariants = DB::fetchAll(
                    "SELECT v.id, v.concern_id, v.catalog_id, v.product_code, v.size, v.price, v.mrp,
                            (CASE WHEN COALESCE(v.is_complementary, 0) = 1
                                  OR COALESCE(cat.is_complementary, 0) = 1
                                  OR COALESCE(sub.is_complementary, 0) = 1
                                  OR COALESCE(ssc.is_complementary, 0) = 1
                             THEN 1 ELSE 0 END) AS is_complementary
                     FROM variants v
                     LEFT JOIN catalogs c ON c.id = v.catalog_id AND c.concern_id = v.concern_id
                     LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, c.category_id)
                     LEFT JOIN subcategories sub ON sub.id = COALESCE(v.subcategory_id, c.subcategory_id)
                     LEFT JOIN sub_subcategories ssc ON ssc.id = COALESCE(v.sub_sub_category_id, c.sub_sub_category_id)
                     WHERE v.id IN ({$vPlaceholders}) AND v.status = 'active'
                     ORDER BY v.id ASC
                     FOR UPDATE",
                    $cartVariantIds
                );
                foreach ($lockedVariants as $lv) {
                    $variantsById[(int)$lv['id']] = $lv;
                }
            }

            foreach ($items as $item) {
                $variantId = (int)($item['id'] ?? 0);
                $qtyInput = $item['qty'] ?? 1;
                $priceInput = $item['price'] ?? null;
                $discountInput = $item['discount'] ?? 0;
                if ($variantId <= 0 || !is_numeric($qtyInput) || !is_numeric($priceInput) || !is_numeric($discountInput)) {
                    throw new \RuntimeException('A cart item has invalid product, quantity, price, or discount data.');
                }
                $rawScannedCodes = $item['scanned_codes'] ?? [];
                if (!is_array($rawScannedCodes) || count($rawScannedCodes) > 50) {
                    throw new \RuntimeException('A cart item has invalid scanned-code details.');
                }
                $scannedCodes = [];
                foreach ($rawScannedCodes as $rawScannedCode) {
                    if (!is_string($rawScannedCode)) {
                        throw new \RuntimeException('A scanned product code must be text.');
                    }
                    if (trim($rawScannedCode) === '' || strlen($rawScannedCode) > 255) {
                        throw new \RuntimeException('A scanned product code must contain between 1 and 255 characters.');
                    }
                    $scannedCodes[] = $rawScannedCode;
                }
                $scannedCodes = array_values(array_unique($scannedCodes));
                $scannedCodesJson = $scannedCodes
                    ? json_encode($scannedCodes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
                    : null;
                if ($scannedCodes && $scannedCodesJson === false) {
                    throw new \RuntimeException('Could not encode the scanned product codes.');
                }

                $qty = (float)$qtyInput;
                $itemDiscount = (float)$discountInput;
                $variant = $variantsById[$variantId] ?? null;
                if (!$variant) {
                    if (Auth::isSuperAdmin() && Auth::superAdminSelectedConcernId() === null) {
                        $otherConcernVariant = DB::fetch(
                            "SELECT concern_id FROM variants WHERE id = ? AND status = 'active' LIMIT 1",
                            [$variantId]
                        );
                        if ($otherConcernVariant && (int)$otherConcernVariant['concern_id'] !== $cid) {
                            throw new \RuntimeException('Products from different concerns cannot be combined in one POS invoice. Complete a separate bill for each concern.');
                        }
                    }
                    throw new \RuntimeException('A selected product is no longer available in this concern.');
                }
                $isComplementaryVariant = (int)$variant['is_complementary'] === 1;
                $complementaryMode = strtolower(trim((string)($item['complementary_mode'] ?? '')));
                $isComplementary = $isComplementaryVariant
                    && $complementaryMode !== 'billed'
                    && (!array_key_exists('is_complementary', $item) || !empty($item['is_complementary']));
                $mrpPrice = $this->resolvePosVariantMrp($variant);
                if (!$canEditBilledPrice && !$isComplementary) {
                    if (
                        isset($item['custom_unit_price'])
                        && is_numeric($item['custom_unit_price'])
                        && abs((float)$item['custom_unit_price'] - (float)$variant['price']) > 0.009
                    ) {
                        throw new \RuntimeException('You do not have permission to edit billed prices in POS Billing.');
                    }
                    if ($itemDiscount > 0.009) {
                        throw new \RuntimeException('You do not have permission to edit item prices or discounts in POS Billing.');
                    }
                    $unitPrice = (float)$variant['price'];
                    $itemDiscount = 0.0;
                } else {
                    $unitPrice = (!$isComplementary && isset($item['custom_unit_price']) && is_numeric($item['custom_unit_price']) && (float)$item['custom_unit_price'] >= 0)
                        ? (float)$item['custom_unit_price']
                        : (float)$variant['price'];
                }
                $productionBatchId = (int)($item['batch_id'] ?? 0);
                if ($productionBatchId > 0) {
                    $batch = DB::fetch(
                        "SELECT id, batch_qty FROM batches
                         WHERE id = ? AND concern_id = ? AND variant_id = ? AND UPPER(status) = 'APPROVED'
                         LIMIT 1 FOR UPDATE",
                        [$productionBatchId, $cid, $variantId]
                    );
                    if (!$batch) {
                        throw new \RuntimeException('A selected production batch is invalid or no longer available.');
                    }
                    $requestedQtyByBatch[$productionBatchId] = ($requestedQtyByBatch[$productionBatchId] ?? 0) + $qty;
                }
                $gstRateInput = $item['gst_pct'] ?? null;
                if ($gstType !== 'exempt' && (!is_numeric($gstRateInput) || (float)$gstRateInput < 0 || (float)$gstRateInput > 100)) {
                    throw new \RuntimeException('A valid GST rate is required for every taxable item.');
                }
                $gstPct = $gstType === 'exempt' ? 0.00 : (float)$gstRateInput;

                $line = PosBillingCalculator::calculateLine(
                    $unitPrice,
                    $qty,
                    $itemDiscount,
                    $gstPct,
                    $gstPriceMode,
                    $isComplementary
                );

                $taxableSubtotal += $line['taxable_amount'];
                $taxTotal += $line['gst_amount'];
                $billedItemsSubtotal += $line['billed_amount'];
                $discountTotal += $line['discount_amount'];
                if (!empty($item['use_coupon'])) {
                    $couponProductCount++;
                    $extraProductsTotal += $line['billed_amount'];
                }
                $calculatedItems[] = [
                    'variant_id' => $variantId,
                    'production_batch_id' => $productionBatchId ?: null,
                    'qty' => $qty,
                    'unit_price' => $line['base_unit_price'],
                    'mrp_price' => $mrpPrice,
                    'total_price' => $line['taxable_amount'],
                    'gst_rate' => $gstPct,
                    'gst_amount' => $line['gst_amount'],
                    'is_coupon_applied' => !empty($item['use_coupon']) ? 1 : 0,
                    'scanned_codes' => $scannedCodesJson,
                ];
                $requestedQtyByVariant[$variantId] = ($requestedQtyByVariant[$variantId] ?? 0) + $qty;
            }

            ksort($requestedQtyByVariant);
            foreach ($requestedQtyByVariant as $variantId => $requestedQty) {
                $availableRows = DB::fetchAll(
                    "SELECT qty
                     FROM stocks
                     WHERE concern_id = ? AND variant_id = ?
                       AND qty > 0
                       AND location NOT LIKE '%:DAMAGED%'
                       AND location NOT LIKE '%:QUARANTINE%'
                       AND location NOT LIKE '%:RESERVED%'
                       AND location NOT LIKE '%IN_TRANSIT%'
                     FOR UPDATE",
                    [$cid, (int)$variantId]
                );
                $availableQty = array_sum(array_map(
                    static fn(array $stockRow): float => (float)$stockRow['qty'],
                    $availableRows
                ));
                if ($requestedQty > $availableQty) {
                    $variantName = DB::fetchValue(
                        "SELECT name FROM variants WHERE id = ? AND concern_id = ?",
                        [(int)$variantId, $cid]
                    ) ?: "Variant #{$variantId}";
                    throw new \RuntimeException(
                        "Insufficient Main Store stock for '{$variantName}'. Available: {$availableQty}, requested: {$requestedQty}."
                    );
                }
            }
            foreach ($requestedQtyByBatch as $batchId => $requestedQty) {
                $batchQty = (float)DB::fetchValue("SELECT batch_qty FROM batches WHERE id = ?", [(int)$batchId]);
                $soldQty = (float)(DB::fetchValue(
                    "SELECT COALESCE(SUM(sii.qty), 0)
                     FROM sales_invoice_items sii
                     JOIN sales_invoices sold_si ON sold_si.id = sii.sales_invoice_id
                     WHERE sii.production_batch_id = ? AND sold_si.voided_at IS NULL",
                    [(int)$batchId]
                ) ?: 0);
                $batchAvailableQty = max(0, $batchQty - $soldQty);
                if ($requestedQty > $batchAvailableQty) {
                    throw new \RuntimeException(
                        "Selected batch has only {$batchAvailableQty} unsold units; requested {$requestedQty}."
                    );
                }
            }

            $grossItemsTotal = round($billedItemsSubtotal, 2);
            $appliedCouponId = (int)($_POST['applied_coupon_id'] ?? 0);
            $appliedCouponCode = null;
            $couponDiscount = 0.00;
            $couponMode = null;

            if ($appliedCouponId > 0) {
                if ($billingPartyType === 'company') {
                    throw new \RuntimeException('Coupons can only be applied to customer bills.');
                }
                $couponRow = DB::fetch(
                    "SELECT * FROM pos_coupons WHERE id = ? AND concern_id = ? LIMIT 1 FOR UPDATE",
                    [$appliedCouponId, $cid]
                );
                if (!$couponRow) {
                    throw new \RuntimeException('Selected coupon was not found for this concern.');
                }
                $requestedMode = strtoupper(trim((string)($_POST['applied_coupon_mode'] ?? 'DIRECT')));
                $couponCalc = \App\Services\CouponService::validateAndCalculate(
                    $couponRow,
                    $requestedMode,
                    $grossItemsTotal,
                    round($extraProductsTotal, 2),
                    $couponProductCount
                );
                $couponDiscount = $couponCalc['discount_amount'];
                $couponMode = $couponCalc['mode'];
                $appliedCouponCode = (string)$couponRow['code'];
                $discountTotal = round($discountTotal + $couponDiscount, 2);
            }

            $rawOverallDiscount = max(0.0, (float)($_POST['overall_discount'] ?? 0));
            $overallDiscount = round(min(max(0.0, $grossItemsTotal - $couponDiscount), $rawOverallDiscount), 2);
            $discountTotal = round($discountTotal + $overallDiscount, 2);

            $paymentTotals = PosBillingCalculator::calculateCheckoutPayment(
                round(max(0.0, $grossItemsTotal - $couponDiscount - $overallDiscount), 2),
                $shippingAmount,
                $paymentStatus,
                $advancePaid,
                (string)($posSettings['net_round_mode'] ?? 'ceil')
            );
            $netPayable = $paymentTotals['net_amount'];
            $roundOffAmount = $paymentTotals['round_off_amount'];
            $paidAmount = $paymentTotals['paid_amount'];
            $balanceDue = $paymentTotals['balance_due'];
            $splitCashAmount = 0.00;
            $splitUpiAmount = 0.00;
            if ($payMethod === 'split') {
                $splitCashInput = $_POST['split_cash_amount'] ?? null;
                $splitUpiInput = $_POST['split_upi_amount'] ?? null;
                if (!is_scalar($splitCashInput) || !is_scalar($splitUpiInput)) {
                    throw new \RuntimeException('Enter the cash and UPI amounts for the split payment.');
                }
                $splitCashInput = trim((string)$splitCashInput);
                $splitUpiInput = trim((string)$splitUpiInput);
                if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $splitCashInput) !== 1
                    || preg_match('/^\d+(?:\.\d{1,2})?$/D', $splitUpiInput) !== 1) {
                    throw new \RuntimeException('Split payment amounts must be non-negative amounts with no more than two decimal places.');
                }
                $splitCashAmount = (float)$splitCashInput;
                $splitUpiAmount = (float)$splitUpiInput;
                $splitTotal = round($splitCashAmount + $splitUpiAmount, 2);
                $exactPaid = round($paidAmount, 2);
                $roundedPaid = round($paidAmount, 0);
                if (abs($splitTotal - $exactPaid) >= 0.01 && abs($splitTotal - $roundedPaid) >= 0.01) {
                    throw new \RuntimeException('Cash and UPI split amounts must add up to the amount paid.');
                }
            }

            // 3. Keep the existing invoice number when editing; separate series for Cash vs Online bills.
            $invoiceDocType = $isOnline ? 'ONLINE_INVOICE' : 'INVOICE';
            $invoiceNo = $existingInvoice
                ? (string)$existingInvoice['invoice_no']
                : NumberSeries::getNext($cid, $invoiceDocType);
            $invDate = $invoiceDateRaw;
            $cashGivenRaw = isset($_POST['cash_customer_gave']) && is_numeric($_POST['cash_customer_gave'])
                ? max(0.0, round((float)$_POST['cash_customer_gave'], 2))
                : 0.0;
            $cashGivenNote = ($payMethod === 'cash' && $cashGivenRaw > 0)
                ? " Cash Given: " . number_format($cashGivenRaw, 2, '.', '') . "."
                : "";
            $notes = "POS Terminal Sale. Billing For: {$billingPartyType}. Channel: {$customerChannelName}. GST Type: {$gstType}. GST Price Mode: {$gstPriceMode}. Payment Status: {$paymentStatus}.{$cashGivenNote}" . ($isOnline ? " [Online Channel]" : "");

            $invoiceValues = [
                $customerId, $invDate, $taxableSubtotal, $taxTotal, $discountTotal,
                $appliedCouponId > 0 ? $appliedCouponId : null,
                $appliedCouponCode,
                $couponDiscount,
                $couponMode,
                $netPayable,
                $roundOffAmount,
                $shippingAmount, $paidAmount, $payMethod, $paymentStatus, $customerChannelName, $isDirectBill ? 1 : 0,
                $billingPartyType === 'company' ? $companyName : null,
                $billingPartyType === 'company' ? $companyAddress : null,
                $billingPartyType === 'company' ? $companyPhone : null,
                $billingPartyType === 'company' ? $companyEmail : null,
                $billingPartyType === 'company' ? $companyGstin : null,
                $notes,
            ];
            if ($existingInvoice) {
                DB::query(
                    "UPDATE sales_invoices
                     SET customer_id = ?, invoice_date = ?, total_amount = ?, tax_amount = ?, discount_amount = ?,
                         applied_coupon_id = ?, applied_coupon_code = ?, coupon_discount_amount = ?, coupon_mode = ?,
                         net_amount = ?, round_off_amount = ?, shipping_amount = ?, paid_amount = ?, payment_method = ?, payment_status = ?,
                         customer_channel = ?, is_direct_bill = ?, billing_company_name = ?, billing_company_address = ?,
                         billing_company_phone = ?, billing_company_email = ?, billing_company_gstin = ?, notes = ?
                     WHERE id = ? AND concern_id = ? AND voided_at IS NULL",
                    array_merge($invoiceValues, [$editingInvoiceId, $cid])
                );
                $invoiceId = $editingInvoiceId;
            } else {
                DB::query(
                    "INSERT INTO sales_invoices (concern_id, invoice_no, customer_id, invoice_date, total_amount, tax_amount, discount_amount, applied_coupon_id, applied_coupon_code, coupon_discount_amount, coupon_mode, net_amount, round_off_amount, shipping_amount, paid_amount, payment_method, payment_status, customer_channel, is_direct_bill, billing_company_name, billing_company_address, billing_company_phone, billing_company_email, billing_company_gstin, notes, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    array_merge([$cid, $invoiceNo], $invoiceValues, [Auth::id()])
                );
                $invoiceId = (int)DB::lastInsertId();
            }

            $billingState = trim((string)($_POST['billing_state'] ?? ''));
            $billingDistrict = trim((string)($_POST['billing_district'] ?? ''));
            if ($billingState !== '' || $billingDistrict !== '') {
                try {
                    DB::query("UPDATE sales_invoices SET billing_state = ?, billing_district = ? WHERE id = ?", [$billingState ?: null, $billingDistrict ?: null, $invoiceId]);
                    if (strcasecmp($billingState, 'Tamil Nadu') === 0 && $billingDistrict !== '' && DB::fetchValue("SHOW TABLES LIKE 'tamilnadu_districts'")) {
                        DB::query("INSERT IGNORE INTO tamilnadu_districts (name) VALUES (?)", [$billingDistrict]);
                    }
                } catch (\Throwable $e) {
                }
            }

            if ($appliedCouponId > 0) {
                \App\Services\CouponService::redeemCoupon($appliedCouponId, $invoiceId);
            }

            // 4. Record invoice lines before deducting the grouped variant quantities.
            foreach ($calculatedItems as $item) {
                $isCouponItem = ($appliedCouponId > 0 && $couponMode === 'PRODUCT_BUY' && !empty($item['is_coupon_applied'])) ? 1 : 0;
                DB::query(
                    "INSERT INTO sales_invoice_items (concern_id, sales_invoice_id, variant_id, production_batch_id, qty, unit_price, mrp_price, total_price, gst_rate, gst_amount, is_coupon_applied, scanned_codes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$cid, $invoiceId, $item['variant_id'], $item['production_batch_id'], $item['qty'], $item['unit_price'], $item['mrp_price'], $item['total_price'], $item['gst_rate'], $item['gst_amount'], $isCouponItem, $item['scanned_codes']]
                );
            }

            // Lock all candidate stock rows in deterministic (concern_id, variant_id, location) order first,
            // then deduct across eligible locations in priority order.
            ksort($requestedQtyByVariant, SORT_NUMERIC);
            if (!empty($requestedQtyByVariant)) {
                $vLockIds = array_map('intval', array_keys($requestedQtyByVariant));
                $vLockPh = implode(',', array_fill(0, count($vLockIds), '?'));
                DB::fetchAll(
                    "SELECT concern_id, variant_id, location
                     FROM stocks
                     WHERE concern_id = ? AND variant_id IN ({$vLockPh}) AND qty > 0
                       AND location NOT LIKE '%:DAMAGED%'
                       AND location NOT LIKE '%:QUARANTINE%'
                       AND location NOT LIKE '%:RESERVED%'
                       AND location NOT LIKE '%IN_TRANSIT%'
                     ORDER BY concern_id ASC, variant_id ASC, location ASC
                     FOR UPDATE",
                    array_merge([$cid], $vLockIds)
                );
            }
            foreach ($requestedQtyByVariant as $variantId => $requestedQty) {
                $remainingQty = (float)$requestedQty;
                $stockRows = DB::fetchAll(
                    "SELECT location, qty
                     FROM stocks
                     WHERE concern_id = ? AND variant_id = ? AND qty > 0
                       AND location NOT LIKE '%:DAMAGED%'
                       AND location NOT LIKE '%:QUARANTINE%'
                       AND location NOT LIKE '%:RESERVED%'
                       AND location NOT LIKE '%IN_TRANSIT%'
                     ORDER BY CASE
                         WHEN location = 'Main Store' THEN 0
                         WHEN location = 'Main Store (WH-01)' THEN 1
                         ELSE 2
                     END, qty DESC, location ASC
                     FOR UPDATE",
                    [$cid, (int)$variantId]
                );
                foreach ($stockRows as $stockRow) {
                    if ($remainingQty <= 0.00001) {
                        break;
                    }
                    $deductQty = min($remainingQty, (float)$stockRow['qty']);
                    if ($deductQty <= 0) {
                        continue;
                    }
                    StockService::move(
                        $cid,
                        (int)$variantId,
                        (string)$stockRow['location'],
                        0.00,
                        $deductQty,
                        'Billing',
                        $invoiceId,
                        "POS Sale #{$invoiceNo}",
                        Auth::id()
                    );
                    $remainingQty -= $deductQty;
                }
                if ($remainingQty > 0.00001) {
                    throw new \RuntimeException(
                        "Insufficient sellable stock for variant #{$variantId}. Remaining quantity to deduct: {$remainingQty}."
                    );
                }
            }

            // 5. Reconcile this invoice's cash-ledger balance after the edit.
            $this->reconcilePosInvoiceCash(
                $cid,
                $invoiceId,
                $invDate,
                $invoiceNo,
                $payMethod,
                $paidAmount,
                true,
                $splitCashAmount,
                $splitUpiAmount,
                $isOnline
            );

            // 6. Audit Trail
            AuditLog::log($existingInvoice ? 'POS_INVOICE_EDIT' : 'POS_SALE', 'sales_invoices', $invoiceId, null, [
                'invoice_no'  => $invoiceNo,
                'net_payable' => $netPayable,
                'shipping_amount' => $shippingAmount,
                'paid_amount' => $paidAmount,
                'balance_due' => $balanceDue,
                'payment_status' => $paymentStatus,
                'is_direct_bill' => $isDirectBill,
                'items_count' => count($items),
                'cashier'     => Auth::user()['name'] ?? 'Staff',
            ]);

            DB::commit();

            $this->flash(
                'success',
                $existingInvoice
                    ? "Invoice #{$invoiceNo} updated to ₹" . number_format($netPayable, 2) . "."
                    : "Sale Completed! Invoice #{$invoiceNo} generated for ₹" . number_format($netPayable, 2) . "."
            );
            $this->redirect("/m/billing/create?print_id={$invoiceId}");
            return;
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($txAttempt < $maxAttempts && DB::isDeadlockException($e)) {
                $delayMs = (40 * (1 << ($txAttempt - 1))) + random_int(5, 25);
                usleep($delayMs * 1000);
                continue;
            }
            $this->flash('error', "POS Transaction failed: " . $e->getMessage());
            $this->redirect($terminalPath);
            return;
        }
        }
    }

    public function storeInvoice(): void {
        $this->completePosSale();
    }

    private function invoiceMutationBlockReason(int $concernId, int $invoiceId): ?string {
        if (DB::fetchValue("SELECT id FROM outwards WHERE sales_invoice_id = ? AND concern_id = ? LIMIT 1", [$invoiceId, $concernId])) {
            return 'This invoice is linked to an outward record and cannot be edited or voided.';
        }
        if (DB::fetchValue("SELECT id FROM production_returns WHERE sales_invoice_id = ? AND concern_id = ? AND status <> 'CANCELLED' LIMIT 1", [$invoiceId, $concernId])
            || DB::fetchValue(
                "SELECT re.id
                 FROM returns_exchanges re
                 LEFT JOIN production_returns linked_pr
                   ON linked_pr.return_no = re.return_no
                  AND linked_pr.concern_id = re.concern_id
                 WHERE re.sales_invoice_id = ? AND re.concern_id = ?
                   AND (linked_pr.id IS NULL OR linked_pr.status <> 'CANCELLED')
                 LIMIT 1",
                [$invoiceId, $concernId]
            )) {
            return 'This invoice has return or exchange activity and cannot be edited or voided.';
        }
        return null;
    }

    private function restorePosInvoiceStock(int $concernId, int $invoiceId, string $invoiceNo): void {
        $ledgerRows = DB::fetchAll(
            "SELECT variant_id, location, qty_in, qty_out
             FROM stock_ledger
             WHERE concern_id = ? AND ref_id = ? AND ref_module IN ('Billing', 'Billing Edit Reversal')
             ORDER BY id ASC
             FOR UPDATE",
            [$concernId, $invoiceId]
        );
        $netByLocation = [];
        foreach ($ledgerRows as $row) {
            $key = (int)$row['variant_id'] . "\0" . (string)$row['location'];
            if (!isset($netByLocation[$key])) {
                $netByLocation[$key] = [
                    'variant_id' => (int)$row['variant_id'],
                    'location' => (string)$row['location'],
                    'net_out' => 0.0,
                ];
            }
            $netByLocation[$key]['net_out'] += (float)$row['qty_out'] - (float)$row['qty_in'];
        }

        uasort($netByLocation, static function (array $a, array $b): int {
            if ($a['variant_id'] !== $b['variant_id']) {
                return $a['variant_id'] <=> $b['variant_id'];
            }
            return strcmp($a['location'], $b['location']);
        });

        foreach ($netByLocation as $movement) {
            if ($movement['net_out'] < -0.00001) {
                throw new \RuntimeException('Invoice stock ledger has an unexpected positive adjustment; stock cannot be safely reconciled.');
            }
            if ($movement['net_out'] <= 0.00001) {
                continue;
            }
            StockService::move(
                $concernId,
                $movement['variant_id'],
                $movement['location'],
                $movement['net_out'],
                0.0,
                'Billing Edit Reversal',
                $invoiceId,
                "Restore stock for POS Invoice #{$invoiceNo}",
                Auth::id()
            );
        }
    }

    private function releasePosCoupon(int $couponId, int $invoiceId): void {
        $coupon = DB::fetch(
            "SELECT id, max_uses, used_count, expires_at, status, redeemed_bill_id
             FROM pos_coupons WHERE id = ? LIMIT 1 FOR UPDATE",
            [$couponId]
        );
        if (!$coupon || (int)$coupon['redeemed_bill_id'] !== $invoiceId) {
            return;
        }

        $usedCount = max(0, (int)$coupon['used_count'] - 1);
        $status = strtoupper((string)$coupon['status']);
        if (in_array($status, ['INACTIVE', 'CANCELLED'], true)) {
            $nextStatus = $status;
        } elseif (!empty($coupon['expires_at']) && (string)$coupon['expires_at'] < date('Y-m-d')) {
            $nextStatus = 'EXPIRED';
        } elseif ((int)$coupon['max_uses'] > 0 && $usedCount >= (int)$coupon['max_uses']) {
            $nextStatus = 'REDEEMED';
        } else {
            $nextStatus = 'ACTIVE';
        }

        DB::query(
            "UPDATE pos_coupons
             SET used_count = ?, status = ?, redeemed_bill_id = NULL, redeemed_at = NULL, updated_at = NOW()
             WHERE id = ?",
            [$usedCount, $nextStatus, $couponId]
        );
    }

    private function resolvePosPaymentAccount(int $concernId, string $accountType): int {
        if ($accountType === 'bank') {
            $account = DB::fetch(
                "SELECT id FROM cash_accounts
                 WHERE concern_id = ? AND account_type = 'bank' AND status = 'active'
                 ORDER BY id ASC LIMIT 1 FOR UPDATE",
                [$concernId]
            );
            if (!$account) {
                DB::query(
                    "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                     VALUES (?, 'Digital Payment Clearing', 'bank', 'DIGITAL-SETTLEMENT', 0.00, 'active', NOW())",
                    [$concernId]
                );
                return (int)DB::lastInsertId();
            }
            return (int)$account['id'];
        }

        $account = DB::fetch(
            "SELECT id FROM cash_accounts
             WHERE concern_id = ? AND account_type IN ('cash', 'petty_cash') AND status = 'active'
             ORDER BY CASE account_type WHEN 'cash' THEN 0 ELSE 1 END, id ASC
             LIMIT 1 FOR UPDATE",
            [$concernId]
        );
        if (!$account) {
            DB::query(
                "INSERT INTO cash_accounts (concern_id, name, account_type, account_number, balance, status, created_at)
                 VALUES (?, 'Cashier Till Drawer', 'cash', 'TILL-MAIN', 0.00, 'active', NOW())",
                [$concernId]
            );
            return (int)DB::lastInsertId();
        }
        return (int)$account['id'];
    }

    private function reconcilePosInvoiceCash(
        int $concernId,
        int $invoiceId,
        string $invoiceDate,
        string $invoiceNo,
        string $paymentMethod,
        float $paidAmount,
        bool $postNewPayment,
        float $splitCashAmount = 0.00,
        float $splitUpiAmount = 0.00,
        bool $isOnline = false
    ): void {
        $transactions = DB::fetchAll(
            "SELECT account_id, type, amount
             FROM cash_transactions
             WHERE concern_id = ? AND ref_id = ? AND ref_module IN ('Billing', 'Billing Adjustment')
             ORDER BY id ASC
             FOR UPDATE",
            [$concernId, $invoiceId]
        );
        $netByAccount = [];
        foreach ($transactions as $transaction) {
            $accountId = (int)$transaction['account_id'];
            $amount = (float)$transaction['amount'];
            $signedAmount = strtolower((string)$transaction['type']) === 'credit' ? $amount : -$amount;
            $netByAccount[$accountId] = ($netByAccount[$accountId] ?? 0.0) + $signedAmount;
        }

        foreach ($netByAccount as $accountId => $netAmount) {
            if (abs($netAmount) < 0.005) {
                continue;
            }
            CashService::postTransaction(
                $concernId,
                (int)$accountId,
                $invoiceDate,
                $netAmount > 0 ? 'debit' : 'credit',
                abs($netAmount),
                'Billing Adjustment',
                $invoiceId,
                "Reconcile POS Invoice #{$invoiceNo}",
                Auth::id()
            );
        }

        if (!$postNewPayment || $paidAmount <= 0 || !in_array($paymentMethod, ['cash', 'bank_transfer', 'upi', 'card', 'split'], true)) {
            return;
        }

        $payments = [];
        if ($paymentMethod === 'split') {
            if ($splitCashAmount > 0) {
                $payments[] = [$this->resolvePosPaymentAccount($concernId, 'cash'), $splitCashAmount, 'split cash'];
            }
            if ($splitUpiAmount > 0) {
                $payments[] = [$this->resolvePosPaymentAccount($concernId, 'bank'), $splitUpiAmount, 'split upi'];
            }
        } else {
            $accountType = in_array($paymentMethod, ['upi', 'card', 'bank_transfer'], true) ? 'bank' : 'cash';
            $payments[] = [$this->resolvePosPaymentAccount($concernId, $accountType), $paidAmount, $paymentMethod];
        }

        foreach ($payments as [$accountId, $amount, $methodLabel]) {
            $description = "POS Sale Invoice #{$invoiceNo} [{$methodLabel}]";
            if ($isOnline) {
                $description .= ' [Online Channel]';
            }
            CashService::postTransaction(
                $concernId,
                $accountId,
                $invoiceDate,
                'credit',
                $amount,
                'Billing',
                $invoiceId,
                $description,
                Auth::id()
            );
        }
    }

    public function voidPosInvoice(): void {
        ModuleGuard::enforce('billing', 'delete');
        $this->validateCsrf();
        $invoiceId = is_scalar($_POST['invoice_id'] ?? null) ? (int)$_POST['invoice_id'] : 0;
        $reasonInput = $_POST['void_reason'] ?? 'Voided from POS billing overview';
        $reason = is_string($reasonInput) ? trim($reasonInput) : '';
        if ($invoiceId <= 0 || $reason === '' || strlen($reason) > 255) {
            $this->flash('error', 'Choose a valid invoice and enter a void reason of no more than 255 characters.');
            $this->redirect('/m/billing');
            return;
        }

        $concernId = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        if (!$concernId && Auth::isSuperAdmin()) {
            $concernId = (int)DB::fetchValue("SELECT concern_id FROM sales_invoices WHERE id = ?", [$invoiceId]) ?: null;
        }
        if (!$concernId) {
            $this->flash('error', 'Select a concern before voiding an invoice.');
            $this->redirect('/m/billing');
            return;
        }

        DB::beginTransaction();
        try {
            $invoice = DB::fetch(
                "SELECT id, invoice_no, invoice_date, applied_coupon_id, payment_method, paid_amount, net_amount
                 FROM sales_invoices
                 WHERE id = ? AND concern_id = ? AND voided_at IS NULL
                 LIMIT 1 FOR UPDATE",
                [$invoiceId, $concernId]
            );
            if (!$invoice) {
                throw new \RuntimeException('Invoice not found or it has already been voided.');
            }
            $mutationBlockReason = $this->invoiceMutationBlockReason((int)$concernId, $invoiceId);
            if ($mutationBlockReason !== null) {
                throw new \RuntimeException($mutationBlockReason);
            }

            $this->restorePosInvoiceStock((int)$concernId, $invoiceId, (string)$invoice['invoice_no']);
            if (!empty($invoice['applied_coupon_id'])) {
                $this->releasePosCoupon((int)$invoice['applied_coupon_id'], $invoiceId);
            }
            $this->reconcilePosInvoiceCash(
                (int)$concernId,
                $invoiceId,
                (string)$invoice['invoice_date'],
                (string)$invoice['invoice_no'],
                (string)$invoice['payment_method'],
                (float)$invoice['paid_amount'],
                false
            );
            DB::query(
                "UPDATE sales_invoices
                 SET voided_at = NOW(), voided_by = ?, void_reason = ?
                 WHERE id = ? AND concern_id = ? AND voided_at IS NULL",
                [Auth::id(), $reason, $invoiceId, $concernId]
            );
            AuditLog::log('POS_INVOICE_VOID', 'sales_invoices', $invoiceId, null, [
                'invoice_no' => (string)$invoice['invoice_no'],
                'net_amount' => (float)$invoice['net_amount'],
                'void_reason' => $reason,
            ]);
            DB::commit();
            $this->flash('success', "Invoice #{$invoice['invoice_no']} was voided. Its record has been retained.");
            $this->redirect('/m/billing?status=voided');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', 'Could not void invoice: ' . $e->getMessage());
            $this->redirect('/m/billing');
        }
    }

    // 5. OUTWARD
    public function outward(): void {
        self::ensureBaseTables();
        $cid = Auth::concernId();

        $sql = "SELECT o.*, c.name AS customer_name, si.invoice_no, con.name AS concern_name, con.code AS concern_code,
                       dest_con.name AS dest_concern_name, dest_con.code AS dest_concern_code,
                       (SELECT COUNT(*) FROM outward_items oi WHERE oi.outward_id = o.id) AS items_count,
                       (SELECT COALESCE(SUM(qty), 0) FROM outward_items oi WHERE oi.outward_id = o.id) AS total_qty
                FROM outwards o
                LEFT JOIN customers c ON o.customer_id = c.id
                LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
                LEFT JOIN sales_invoices si ON o.sales_invoice_id = si.id
                LEFT JOIN concerns con ON o.concern_id = con.id";
        $params = [];
        if ($cid) {
            $sql .= " WHERE o.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY o.id DESC";
        $outwards = DB::fetchAll($sql, $params);

        $allConcerns = DB::fetchAll("SELECT id, name, code FROM concerns WHERE status = 'active' ORDER BY name ASC");

        if ($cid) {
            $customers = DB::fetchAll("SELECT id, name FROM customers WHERE concern_id = ? AND status = 'active'", [$cid]);
            $invoices  = DB::fetchAll("SELECT id, invoice_no FROM sales_invoices WHERE concern_id = ? AND voided_at IS NULL", [$cid]);
            $variants  = DB::fetchAll(
                "SELECT v.id, v.product_code, v.name, v.size, COALESCE(s.qty, 0) AS stock_qty
                 FROM variants v
                 LEFT JOIN stocks s ON v.id = s.variant_id AND s.concern_id = ?
                 WHERE v.concern_id = ? AND v.status = 'active'",
                [$cid, $cid]
            );
        } else {
            $customers = DB::fetchAll("SELECT id, name FROM customers WHERE status = 'active'");
            $invoices  = DB::fetchAll("SELECT id, invoice_no FROM sales_invoices WHERE voided_at IS NULL");
            $variants  = DB::fetchAll(
                "SELECT v.id, v.product_code, v.name, v.size, COALESCE(s.qty, 0) AS stock_qty
                 FROM variants v
                 LEFT JOIN (SELECT variant_id, SUM(qty) as qty FROM stocks GROUP BY variant_id) s ON v.id = s.variant_id
                 WHERE v.status = 'active'"
            );
        }

        $batchSql = "SELECT b.*, v.name AS variant_name, v.product_code, v.size 
                     FROM batches b 
                     JOIN variants v ON b.variant_id = v.id 
                     WHERE b.status = 'APPROVED'";
        $batchParams = [];
        if ($cid) {
            $batchSql .= " AND b.concern_id = ?";
            $batchParams[] = $cid;
        }
        $batchSql .= " ORDER BY b.id DESC";
        $approvedBatches = DB::fetchAll($batchSql, $batchParams);

        $this->render('concern/outward', [
            'pageTitle'       => 'Outward Manifest & Dispatch Gate Pass',
            'currentModule'   => 'outward',
            'outwards'        => $outwards,
            'customers'       => $customers,
            'invoices'        => $invoices,
            'variants'        => $variants,
            'approvedBatches' => $approvedBatches,
            'allConcerns'     => $allConcerns,
            'selectedCid'     => $cid,
        ]);
    }

    public function storeOutward(): void {
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        if (!$cid) {
            $this->flash('error', 'Please choose a source concern.');
            $this->redirect('/m/outward');
        }

        $transferType   = trim($_POST['transfer_type'] ?? 'customer');
        $destConcernId  = !empty($_POST['destination_concern_id']) ? (int)$_POST['destination_concern_id'] : null;
        $customerId     = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;

        if ($transferType === 'concern') {
            if (!$destConcernId) {
                $this->flash('error', 'Please select a destination concern / unit for inter-concern transfer.');
                $this->redirect('/m/outward');
            }
            if ($destConcernId === $cid) {
                $this->flash('error', 'Destination concern cannot be the same as the source concern.');
                $this->redirect('/m/outward');
            }
        } else {
            $transferType = 'customer';
            if (!$customerId && empty($_POST['selected_batches'])) {
                $this->flash('error', 'Customer, Variant and valid Quantity are required.');
                $this->redirect('/m/outward');
            }
        }

        $invoiceId        = !empty($_POST['sales_invoice_id']) ? (int)$_POST['sales_invoice_id'] : null;
        $outwDate         = $_POST['outward_date'] ?: date('Y-m-d');
        $location         = trim($_POST['location'] ?? 'Main Store');
        $variantId        = (int)($_POST['variant_id'] ?? 0);
        $qty              = (float)($_POST['qty'] ?? 0);
        $vehicleNumber    = trim($_POST['vehicle_number'] ?? '');
        $driverName       = trim($_POST['driver_name'] ?? '');
        $driverContact    = trim($_POST['driver_contact'] ?? '');
        $transporterName  = trim($_POST['transporter_name'] ?? '');
        $lrNumber         = trim($_POST['lr_number'] ?? '');
        $selectedBatches  = $_POST['selected_batches'] ?? [];

        if (empty($selectedBatches) && (!$variantId || $qty <= 0)) {
            $this->flash('error', 'Please either select at least one Approved Batch or specify a variant & quantity.');
            $this->redirect('/m/outward');
        }

        DB::beginTransaction();
        try {
            $outwardNo = NumberSeries::getNext($cid, 'OUTWARD');
            $gatePassNo = \App\Models\Outward::generateGatePassNo($cid);
            $status = 'DRAFT';

            DB::query(
                "INSERT INTO outwards (concern_id, outward_no, gate_pass_no, sales_invoice_id, customer_id, transfer_type, destination_concern_id, outward_date, location, vehicle_number, driver_name, driver_contact, transporter_name, lr_number, status, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$cid, $outwardNo, $gatePassNo, $invoiceId, $customerId, $transferType, $destConcernId, $outwDate, $location, $vehicleNumber, $driverName, $driverContact, $transporterName, $lrNumber, $status, Auth::id()]
            );
            $outwardId = (int)DB::lastInsertId();

            // Link selected production batches
            if (!empty($selectedBatches) && is_array($selectedBatches)) {
                $batchIds = array_values(array_unique(array_filter(array_map('intval', $selectedBatches), static fn($id) => $id > 0)));
                $batchesById = [];
                if (!empty($batchIds)) {
                    $ph = implode(',', array_fill(0, count($batchIds), '?'));
                    $batchRows = DB::fetchAll(
                        "SELECT id, total_boxes, batch_qty, variant_id FROM batches WHERE id IN ({$ph})",
                        $batchIds
                    );
                    foreach ($batchRows as $br) {
                        $batchesById[(int)$br['id']] = $br;
                    }
                }
                foreach ($selectedBatches as $bId) {
                    $bId = (int)$bId;
                    $bInfo = $batchesById[$bId] ?? null;
                    if ($bInfo) {
                        DB::query(
                            "INSERT INTO production_outward_batches (concern_id, outward_id, batch_id, cartons_count, pieces_count) VALUES (?, ?, ?, ?, ?)",
                            [$cid, $outwardId, $bId, (int)$bInfo['total_boxes'], (float)$bInfo['batch_qty']]
                        );
                        DB::query(
                            "INSERT INTO outward_items (concern_id, outward_id, variant_id, qty) VALUES (?, ?, ?, ?)",
                            [$cid, $outwardId, (int)$bInfo['variant_id'], (float)$bInfo['batch_qty']]
                        );
                    }
                }
            } elseif ($variantId && $qty > 0) {
                DB::query(
                    "INSERT INTO outward_items (concern_id, outward_id, variant_id, qty) VALUES (?, ?, ?, ?)",
                    [$cid, $outwardId, $variantId, $qty]
                );
            }

            DB::commit();

            $this->flash('success', "Outward Manifest '{$outwardNo}' (Gate Pass '{$gatePassNo}') created in DRAFT status! Click 'Dispatch' to shift into transit.");
            $this->redirect('/m/outward');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->flash('error', "Outward creation failed: " . $e->getMessage());
            $this->redirect('/m/outward');
        }
    }

    /**
     * Dispatch Outward Action
     */
    public function dispatchOutward(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        try {
            \App\Models\Outward::dispatch($id, Auth::id());
            $this->flash('success', "Outward #{$id} DISPATCHED! Stock transferred to carrier in IN_TRANSIT status.");
        } catch (\Throwable $e) {
            $this->flash('error', "Dispatch failed: " . $e->getMessage());
        }
        $this->redirect('/m/outward');
    }

    /**
     * Receive / Reconcile Outward Action
     */
    public function receiveOutward(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $damagedQty = (float)($_POST['damaged_qty'] ?? 0);
        try {
            \App\Models\Outward::receive($id, Auth::id(), $damagedQty);
            $this->flash('success', "Outward #{$id} RECEIVED & Reconciled! Stock capitalized into Available warehouse inventory.");
        } catch (\Throwable $e) {
            $this->flash('error', "Receiving failed: " . $e->getMessage());
        }
        $this->redirect('/m/outward');
    }

    public function updateOutward(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $out = DB::fetch("SELECT * FROM outwards WHERE id = ?", [$id]);
        if (!$out) {
            $this->flash('error', 'Outward record not found.');
            $this->redirect('/m/outward');
        }

        $location = trim($_POST['location'] ?? $out['location']);
        $outwDate = $_POST['outward_date'] ?: $out['outward_date'];
        $status   = trim($_POST['status'] ?? $out['status']);

        try {
            DB::query(
                "UPDATE outwards SET location = ?, outward_date = ?, status = ? WHERE id = ?",
                [$location, $outwDate, $status, $id]
            );
            $this->flash('success', "Outward '{$out['outward_no']}' updated successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to update outward: ' . $e->getMessage());
        }

        $this->redirect('/m/outward');
    }

    public function deleteOutward(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $out = DB::fetch("SELECT * FROM outwards WHERE id = ?", [$id]);
        if (!$out) {
            $this->flash('error', 'Outward record not found.');
            $this->redirect('/m/outward');
        }

        if ($out['status'] === 'received') {
            $this->flash('error', "Cannot delete outward consignment '{$out['outward_no']}' because it has already been received and inwarded by the destination unit.");
            $this->redirect('/m/outward');
        }

        $items = DB::fetchAll("SELECT * FROM outward_items WHERE outward_id = ?", [$id]);

        DB::beginTransaction();
        try {
            // Restore deducted stock
            foreach ($items as $item) {
                StockService::move(
                    $out['concern_id'],
                    $item['variant_id'],
                    $out['location'],
                    (float)$item['qty'],
                    0.00,
                    'Outward',
                    $id,
                    "Reversal of deleted Outward [{$out['outward_no']}]",
                    Auth::id()
                );
            }

            // Delete associated dispatches if any
            DB::query("DELETE FROM dispatches WHERE outward_id = ?", [$id]);
            DB::query("DELETE FROM outward_items WHERE outward_id = ?", [$id]);
            DB::query("DELETE FROM outwards WHERE id = ?", [$id]);

            DB::commit();
            $this->flash('success', "Outward consignment '{$out['outward_no']}' deleted and stock reversed.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete outward: ' . $e->getMessage());
        }

        $this->redirect('/m/outward');
    }

    // 6. DISPATCH
    public function dispatch(): void {
        $cid = Auth::concernId();

        $sql = "SELECT d.*, o.outward_no, c.name AS customer_name, con.name AS concern_name, con.code AS concern_code
                FROM dispatches d
                JOIN outwards o ON d.outward_id = o.id
                JOIN customers c ON o.customer_id = c.id
                LEFT JOIN concerns con ON d.concern_id = con.id";
        $params = [];
        if ($cid) {
            $sql .= " WHERE d.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY d.id DESC";
        $dispatches = DB::fetchAll($sql, $params);

        if ($cid) {
            $outwards = DB::fetchAll("SELECT id, outward_no FROM outwards WHERE concern_id = ? AND status = 'prepared'", [$cid]);
        } else {
            $outwards = DB::fetchAll("SELECT id, outward_no FROM outwards WHERE status = 'prepared'");
        }

        $this->render('concern/dispatch', [
            'pageTitle'     => 'Dispatch & Logistics Tracking',
            'currentModule' => 'dispatch',
            'dispatches'    => $dispatches,
            'outwards'      => $outwards,
            'selectedCid'   => $cid,
        ]);
    }

    public function storeDispatch(): void {
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        $outwardId    = (int)($_POST['outward_id'] ?? 0);
        $transporter  = trim($_POST['transporter_name'] ?? '');
        $vehicleNo    = trim($_POST['vehicle_no'] ?? '');
        $trackingNo   = trim($_POST['tracking_no'] ?? '');
        $dispatchDate = $_POST['dispatch_date'] ?: date('Y-m-d');
        $notes        = trim($_POST['notes'] ?? '');

        if (!$outwardId) {
            $this->flash('error', 'Please select an outward gate pass.');
            $this->redirect('/m/dispatch');
        }

        // If cid not set, read from outward
        if (!$cid) {
            $cid = (int)DB::fetchValue("SELECT concern_id FROM outwards WHERE id = ?", [$outwardId]);
        }

        DB::beginTransaction();
        try {
            $dispNo = 'DSP-' . date('Ymd') . '-' . rand(100, 999);

            DB::query(
                "INSERT INTO dispatches (concern_id, dispatch_no, outward_id, transporter_name, vehicle_no, tracking_no, dispatch_date, status, notes, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'in_transit', ?, ?, NOW())",
                [$cid, $dispNo, $outwardId, $transporter, $vehicleNo, $trackingNo, $dispatchDate, $notes, Auth::id()]
            );

            // Update outward status to dispatched
            DB::query("UPDATE outwards SET status = 'dispatched' WHERE id = ? AND concern_id = ?", [$outwardId, $cid]);

            DB::commit();

            $this->flash('success', "Dispatch record '{$dispNo}' logged. Shipment is in transit.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to record dispatch: ' . $e->getMessage());
        }

        $this->redirect('/m/dispatch');
    }

    // 7. RETURN & EXCHANGE
    private function activeShopReturnForEdit(int $returnId, ?int $concernId): ?array {
        if ($returnId <= 0) {
            return null;
        }

        return DB::fetch(
            "SELECT id, concern_id, return_no, sales_invoice_id, status
             FROM production_returns
             WHERE id = ? AND (concern_id = ? OR ? IS NULL)
               AND sales_invoice_id IS NOT NULL AND status = 'COMPLETED'
             LIMIT 1",
            [$returnId, $concernId, $concernId]
        );
    }

    public function lookupShopReturnInvoices(): void {
        $searchTerm = trim((string)($_GET['query'] ?? $_GET['phone'] ?? ''));
        if ($searchTerm === '') {
            $this->renderJson(['success' => false, 'message' => 'Scan a POS bill/invoice number or enter a customer phone number.'], 400);
            return;
        }

        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        $editReturnId = (int)($_GET['edit_return_id'] ?? 0);
        $editReturn = $editReturnId > 0 ? $this->activeShopReturnForEdit($editReturnId, $cid) : null;
        if ($editReturnId > 0 && !$editReturn) {
            $this->renderJson(['success' => false, 'message' => 'The return being edited is no longer available.'], 404);
            return;
        }
        $sql = "SELECT si.id AS invoice_id, si.concern_id, si.invoice_no, si.invoice_date, si.created_at, si.net_amount,
                       c.id AS customer_id, c.name AS customer_name, c.phone AS customer_phone,
                       con.name AS concern_name,
                       CASE WHEN EXISTS (
                           SELECT 1
                           FROM returns_exchanges re
                           LEFT JOIN production_returns linked_pr
                             ON linked_pr.return_no = re.return_no AND linked_pr.concern_id = re.concern_id
                           WHERE re.sales_invoice_id = si.id
                             AND (linked_pr.id IS NULL OR linked_pr.status <> 'CANCELLED')
                       ) OR EXISTS (
                           SELECT 1 FROM production_returns pr
                           WHERE pr.sales_invoice_id = si.id AND pr.status <> 'CANCELLED'
                       ) THEN 1 ELSE 0 END AS already_used
                FROM customers c
                JOIN sales_invoices si ON si.customer_id = c.id
                LEFT JOIN concerns con ON con.id = si.concern_id
                WHERE si.voided_at IS NULL AND (c.phone = ? OR si.invoice_no = ?)";
        $params = [$searchTerm, $searchTerm];
        if ($cid) {
            $sql .= ' AND si.concern_id = ?';
            $params[] = $cid;
        }
        $sql .= ' ORDER BY si.invoice_date DESC, si.id DESC';

        $invoices = DB::fetchAll($sql, $params);
        if ($editReturn) {
            foreach ($invoices as &$invoice) {
                if ((int)$invoice['invoice_id'] === (int)$editReturn['sales_invoice_id']) {
                    $invoice['already_used'] = 0;
                }
            }
            unset($invoice);
        }

        $this->renderJson(['success' => true, 'invoices' => $invoices]);
    }

    public function lookupShopReturnInvoice(): void {
        ReturnExchangeSchema::ensure();
        $invoiceId = (int)($_GET['invoice_id'] ?? 0);
        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        if ($invoiceId <= 0) {
            $this->renderJson(['success' => false, 'message' => 'Select a valid invoice.'], 400);
            return;
        }
        $editReturnId = (int)($_GET['edit_return_id'] ?? 0);
        $editReturn = $editReturnId > 0 ? $this->activeShopReturnForEdit($editReturnId, $cid) : null;
        if ($editReturnId > 0 && !$editReturn) {
            $this->renderJson(['success' => false, 'message' => 'The return being edited is no longer available.'], 404);
            return;
        }

        $sql = "SELECT si.id, si.concern_id, si.customer_id, si.invoice_no, si.invoice_date,
                       si.total_amount, si.tax_amount, si.discount_amount, si.coupon_discount_amount,
                       si.shipping_amount, si.net_amount, si.paid_amount, si.payment_method, si.notes,
                       COALESCE(si.billing_company_name, c.name) AS customer_name,
                       COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                       COALESCE(NULLIF(si.billing_company_address, ''), c.address) AS customer_address
                FROM sales_invoices si
                JOIN customers c ON c.id = si.customer_id
                WHERE si.id = ? AND si.voided_at IS NULL";
        $params = [$invoiceId];
        if ($cid) {
            $sql .= ' AND si.concern_id = ?';
            $params[] = $cid;
        }
        $invoice = DB::fetch($sql, $params);
        if (!$invoice) {
            $this->renderJson(['success' => false, 'message' => 'Invoice not found for this concern.'], 404);
            return;
        }
        $invoiceTaxSettings = ShopReturnTax::settingsFromInvoiceNotes((string)($invoice['notes'] ?? ''));
        $invoice['gst_type'] = $invoiceTaxSettings['gst_type'];
        $invoice['gst_price_mode'] = $invoiceTaxSettings['price_mode'];

        $used = null;
        if ($editReturn) {
            $used = DB::fetchValue(
                "SELECT id FROM production_returns
                 WHERE sales_invoice_id = ? AND concern_id = ? AND id <> ? AND status <> 'CANCELLED'
                 LIMIT 1",
                [$invoiceId, $invoice['concern_id'], $editReturnId]
            );
            if (!$used) {
                $used = DB::fetchValue(
                    "SELECT re.id
                     FROM returns_exchanges re
                     LEFT JOIN production_returns linked_pr
                       ON linked_pr.return_no = re.return_no AND linked_pr.concern_id = re.concern_id
                     WHERE re.sales_invoice_id = ? AND re.concern_id = ? AND re.return_no <> ?
                       AND (linked_pr.id IS NULL OR linked_pr.status <> 'CANCELLED')
                     LIMIT 1",
                    [$invoiceId, $invoice['concern_id'], $editReturn['return_no']]
                );
            }
        } else {
            $used = DB::fetchValue(
                "SELECT re.id
                 FROM returns_exchanges re
                 LEFT JOIN production_returns linked_pr
                   ON linked_pr.return_no = re.return_no AND linked_pr.concern_id = re.concern_id
                 WHERE re.sales_invoice_id = ?
                   AND (linked_pr.id IS NULL OR linked_pr.status <> 'CANCELLED')
                 UNION ALL
                 SELECT id FROM production_returns
                 WHERE sales_invoice_id = ? AND status <> 'CANCELLED'
                 LIMIT 1",
                [$invoiceId, $invoiceId]
            );
        }
        if ($used) {
            $this->renderJson(['success' => false, 'already_used' => true, 'message' => 'This invoice has already been used for a return or exchange.'], 409);
            return;
        }

        $items = DB::fetchAll(
            "SELECT sii.id AS invoice_item_id, sii.variant_id, sii.qty AS sold_qty, sii.unit_price,
                    sii.mrp_price, sii.scanned_codes, sii.total_price, sii.gst_rate, sii.gst_amount,
                    COALESCE(cat.gst_rate, c.default_gst_rate) AS catalog_gst_rate,
                    cat.hsn_code AS catalog_hsn, c.default_hsn AS category_hsn, v.attributes,
                    v.product_code, v.name AS product_name, v.size, v.mrp AS current_mrp,
                    COALESCE(NULLIF(cat.main_category_code, ''), c.code) AS qr_category_code,
                    COALESCE(NULLIF(cat.sub_category_code, ''), sc.code) AS qr_subcategory_code,
                    COALESCE(NULLIF(cat.sub_sub_category_code, ''), ssc.code) AS qr_sub_subcategory_code,
                    c.name AS qr_category_name, sc.name AS qr_subcategory_name, ssc.name AS qr_sub_subcategory_name
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             JOIN variants v ON v.id = sii.variant_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories c ON c.id = v.category_id
             LEFT JOIN subcategories sc ON sc.id = v.subcategory_id
             LEFT JOIN sub_subcategories ssc ON ssc.id = cat.sub_sub_category_id
             WHERE sii.sales_invoice_id = ?
             ORDER BY sii.id ASC",
            [$invoiceId]
        );
        foreach ($items as &$item) {
            $item['paid_unit_price'] = ShopReturnTax::invoiceLinePaidUnitPrice($item, $invoice);
            $attributes = json_decode((string)($item['attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            $item['hsn_code'] = trim((string)($attributes['hsn'] ?? ($attributes['hsn_code'] ?? '')))
                ?: trim((string)($item['catalog_hsn'] ?? ''))
                ?: trim((string)($item['category_hsn'] ?? ''));
            $item['mrp_price'] = (float)($item['mrp_price'] ?? 0) > 0
                ? (float)$item['mrp_price']
                : (float)($item['current_mrp'] ?? 0);
            $item['tag_code'] = QrService::formatFinishedGoodsCode(
                (int)$item['variant_id'],
                $item['qr_category_code'] ?? null,
                $item['qr_subcategory_code'] ?? null,
                $item['qr_sub_subcategory_code'] ?? null,
                $item['qr_category_name'] ?? null,
                $item['qr_subcategory_name'] ?? null,
                $item['qr_sub_subcategory_name'] ?? null
            );
            $invoiceScannedCodes = json_decode((string)($item['scanned_codes'] ?? ''), true);
            $item['invoice_scanned_codes'] = [];
            if (is_array($invoiceScannedCodes)) {
                foreach ($invoiceScannedCodes as $scannedCode) {
                    if (is_string($scannedCode) && trim($scannedCode) !== '') {
                        $item['invoice_scanned_codes'][] = $scannedCode;
                    }
                }
            }
            $item['return_qty'] = 0;
            $item['return_condition'] = 'Good (Restock)';
            $item['return_scanned_codes'] = [];
        }
        if ($editReturn && (int)$editReturn['sales_invoice_id'] === $invoiceId) {
            $returnedRows = DB::fetchAll(
                "SELECT sales_invoice_item_id, variant_id, qty, condition_state, restock_action, scanned_codes
                 FROM production_return_exchange_items
                 WHERE return_id = ? AND direction = 'IN'
                 ORDER BY id ASC",
                [$editReturnId]
            );
            $invoiceLineCounts = [];
            foreach ($items as $item) {
                $invoiceLineCounts[(int)$item['variant_id']] = ($invoiceLineCounts[(int)$item['variant_id']] ?? 0) + 1;
            }
            $unlinkedByVariant = [];
            foreach ($returnedRows as $returnedRow) {
                $invoiceItemId = (int)($returnedRow['sales_invoice_item_id'] ?? 0);
                if ($invoiceItemId > 0) {
                    foreach ($items as &$item) {
                        if ((int)$item['invoice_item_id'] === $invoiceItemId) {
                            $item['return_qty'] = (float)$returnedRow['qty'];
                            $item['return_condition'] = ($returnedRow['restock_action'] ?? '') === 'SCRAP'
                                ? 'Damaged (Do Not Restock)'
                                : 'Good (Restock)';
                            $item['return_scanned_codes'] = $this->decodeShopReturnScans($returnedRow['scanned_codes'] ?? null);
                            break;
                        }
                    }
                    unset($item);
                    continue;
                }
                $unlinkedByVariant[(int)$returnedRow['variant_id']][] = $returnedRow;
            }
            foreach ($unlinkedByVariant as $variantId => $legacyRows) {
                if (($invoiceLineCounts[$variantId] ?? 0) !== 1 || count($legacyRows) !== 1) {
                    $this->renderJson([
                        'success' => false,
                        'message' => 'This older return has duplicate invoice variants and cannot be safely matched for full editing. Cancel it and create a corrected return instead.'
                    ], 409);
                    return;
                }
                foreach ($items as &$item) {
                    if ((int)$item['variant_id'] === (int)$variantId) {
                        $item['return_qty'] = (float)$legacyRows[0]['qty'];
                        $item['return_condition'] = ($legacyRows[0]['restock_action'] ?? '') === 'SCRAP'
                            ? 'Damaged (Do Not Restock)'
                            : 'Good (Restock)';
                        $item['return_scanned_codes'] = $this->decodeShopReturnScans($legacyRows[0]['scanned_codes'] ?? null);
                        break;
                    }
                }
                unset($item);
            }
        }
        unset($item);

        $this->renderJson(['success' => true, 'invoice' => $invoice, 'items' => $items]);
    }

    public function lookupShopReturnForEdit(int $id): void {
        ReturnExchangeSchema::ensure();
        $returnId = $id;
        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        $return = DB::fetch(
            "SELECT pr.*, si.invoice_no, si.invoice_date, si.net_amount,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM production_returns pr
             JOIN sales_invoices si ON si.id = pr.sales_invoice_id
             LEFT JOIN customers c ON c.id = pr.customer_id
             WHERE pr.id = ? AND (pr.concern_id = ? OR ? IS NULL)
               AND pr.status = 'COMPLETED' AND si.voided_at IS NULL
             LIMIT 1",
            [$returnId, $cid, $cid]
        );
        if (!$return) {
            $this->renderJson(['success' => false, 'message' => 'Invoice-linked return not found or already cancelled.'], 404);
            return;
        }

        $invoiceId = (int)$return['sales_invoice_id'];
        $invoice = DB::fetch(
            "SELECT si.id, si.concern_id, si.customer_id, si.invoice_no, si.invoice_date,
                    si.total_amount, si.tax_amount, si.discount_amount, si.coupon_discount_amount,
                    si.shipping_amount, si.net_amount, si.paid_amount, si.payment_method, si.notes,
                    COALESCE(si.billing_company_name, c.name) AS customer_name,
                    COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                    COALESCE(NULLIF(si.billing_company_address, ''), c.address) AS customer_address
             FROM sales_invoices si
             JOIN customers c ON c.id = si.customer_id
             WHERE si.id = ? AND si.concern_id = ? AND si.voided_at IS NULL",
            [$invoiceId, $return['concern_id']]
        );
        if (!$invoice) {
            $this->renderJson(['success' => false, 'message' => 'The linked sales invoice is no longer available.'], 404);
            return;
        }
        $invoiceTaxSettings = ShopReturnTax::settingsFromInvoiceNotes((string)($invoice['notes'] ?? ''));
        $invoice['gst_type'] = $invoiceTaxSettings['gst_type'];
        $invoice['gst_price_mode'] = $invoiceTaxSettings['price_mode'];

        $items = DB::fetchAll(
            "SELECT sii.id AS invoice_item_id, sii.variant_id, sii.qty AS sold_qty, sii.unit_price,
                    sii.mrp_price, sii.scanned_codes, sii.total_price, sii.gst_rate, sii.gst_amount,
                    COALESCE(cat.gst_rate, c.default_gst_rate) AS catalog_gst_rate,
                    cat.hsn_code AS catalog_hsn, c.default_hsn AS category_hsn, v.attributes,
                    v.product_code, v.name AS product_name, v.size, v.mrp AS current_mrp,
                    COALESCE(NULLIF(cat.main_category_code, ''), c.code) AS qr_category_code,
                    COALESCE(NULLIF(cat.sub_category_code, ''), sc.code) AS qr_subcategory_code,
                    COALESCE(NULLIF(cat.sub_sub_category_code, ''), ssc.code) AS qr_sub_subcategory_code,
                    c.name AS qr_category_name, sc.name AS qr_subcategory_name, ssc.name AS qr_sub_subcategory_name
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             JOIN variants v ON v.id = sii.variant_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories c ON c.id = v.category_id
             LEFT JOIN subcategories sc ON sc.id = v.subcategory_id
             LEFT JOIN sub_subcategories ssc ON ssc.id = cat.sub_sub_category_id
             WHERE sii.sales_invoice_id = ?
             ORDER BY sii.id ASC",
            [$invoiceId]
        );
        foreach ($items as &$item) {
            $item['paid_unit_price'] = ShopReturnTax::invoiceLinePaidUnitPrice($item, $invoice);
            $attributes = json_decode((string)($item['attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            $item['hsn_code'] = trim((string)($attributes['hsn'] ?? ($attributes['hsn_code'] ?? '')))
                ?: trim((string)($item['catalog_hsn'] ?? ''))
                ?: trim((string)($item['category_hsn'] ?? ''));
            $item['mrp_price'] = (float)($item['mrp_price'] ?? 0) > 0
                ? (float)$item['mrp_price']
                : (float)($item['current_mrp'] ?? 0);
            $item['tag_code'] = QrService::formatFinishedGoodsCode(
                (int)$item['variant_id'],
                $item['qr_category_code'] ?? null,
                $item['qr_subcategory_code'] ?? null,
                $item['qr_sub_subcategory_code'] ?? null,
                $item['qr_category_name'] ?? null,
                $item['qr_subcategory_name'] ?? null,
                $item['qr_sub_subcategory_name'] ?? null
            );
            $invoiceScannedCodes = json_decode((string)($item['scanned_codes'] ?? ''), true);
            $item['invoice_scanned_codes'] = is_array($invoiceScannedCodes)
                ? array_values(array_filter($invoiceScannedCodes, static fn($code) => is_string($code) && trim($code) !== ''))
                : [];
            $item['return_qty'] = 0;
            $item['return_condition'] = 'Good (Restock)';
            $item['return_scanned_codes'] = [];
        }
        unset($item);

        $returnItems = DB::fetchAll(
            "SELECT sales_invoice_item_id, variant_id, qty, restock_action, scanned_codes
             FROM production_return_exchange_items
             WHERE return_id = ? AND direction = 'IN'
             ORDER BY id ASC",
            [$returnId]
        );
        $invoiceIndexesById = [];
        $invoiceLineCounts = [];
        foreach ($items as $index => $item) {
            $invoiceIndexesById[(int)$item['invoice_item_id']] = $index;
            $invoiceLineCounts[(int)$item['variant_id']] = ($invoiceLineCounts[(int)$item['variant_id']] ?? 0) + 1;
        }
        $unlinkedByVariant = [];
        foreach ($returnItems as $returnItem) {
            $invoiceItemId = (int)($returnItem['sales_invoice_item_id'] ?? 0);
            if ($invoiceItemId > 0 && isset($invoiceIndexesById[$invoiceItemId])) {
                $index = $invoiceIndexesById[$invoiceItemId];
                $items[$index]['return_qty'] = (float)$returnItem['qty'];
                $items[$index]['return_condition'] = ($returnItem['restock_action'] ?? '') === 'SCRAP'
                    ? 'Damaged (Do Not Restock)'
                    : 'Good (Restock)';
                $items[$index]['return_scanned_codes'] = $this->decodeShopReturnScans($returnItem['scanned_codes'] ?? null);
                continue;
            }
            $unlinkedByVariant[(int)$returnItem['variant_id']][] = $returnItem;
        }
        foreach ($unlinkedByVariant as $variantId => $legacyRows) {
            if (($invoiceLineCounts[$variantId] ?? 0) !== 1 || count($legacyRows) !== 1) {
                $this->renderJson([
                    'success' => false,
                    'message' => 'This older return has duplicate invoice variants and cannot be safely matched for full editing. Cancel it and create a corrected return instead.'
                ], 409);
                return;
            }
            foreach ($items as $index => $item) {
                if ((int)$item['variant_id'] === (int)$variantId) {
                    $items[$index]['return_qty'] = (float)$legacyRows[0]['qty'];
                    $items[$index]['return_condition'] = ($legacyRows[0]['restock_action'] ?? '') === 'SCRAP'
                        ? 'Damaged (Do Not Restock)'
                        : 'Good (Restock)';
                    $items[$index]['return_scanned_codes'] = $this->decodeShopReturnScans($legacyRows[0]['scanned_codes'] ?? null);
                    break;
                }
            }
        }

        $outItems = DB::fetchAll(
            "SELECT prei.variant_id AS id, prei.qty, prei.unit_price AS price,
                    prei.tax_amount, prei.total_amount, prei.scanned_codes,
                    v.name, v.product_code, v.size, v.mrp, v.attributes,
                    cat.hsn_code AS catalog_hsn, cat_category.default_hsn AS category_hsn
             FROM production_return_exchange_items prei
             JOIN variants v ON v.id = prei.variant_id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id AND cat.concern_id = v.concern_id
             LEFT JOIN categories cat_category
               ON cat_category.id = COALESCE(v.category_id, cat.category_id)
              AND cat_category.concern_id = v.concern_id
             WHERE prei.return_id = ? AND prei.direction = 'OUT'
             ORDER BY prei.id ASC",
            [$returnId]
        );
        $groupedOutItems = [];
        foreach ($outItems as $outItem) {
            $variantId = (int)$outItem['id'];
            $codes = $this->decodeShopReturnScans($outItem['scanned_codes'] ?? null);
            if (!isset($groupedOutItems[$variantId])) {
                $outItem['scanned_codes'] = $codes;
                $groupedOutItems[$variantId] = $outItem;
            } else {
                $groupedOutItems[$variantId]['qty'] = (float)$groupedOutItems[$variantId]['qty'] + (float)$outItem['qty'];
                $groupedOutItems[$variantId]['tax_amount'] = (float)$groupedOutItems[$variantId]['tax_amount'] + (float)$outItem['tax_amount'];
                $groupedOutItems[$variantId]['total_amount'] = (float)$groupedOutItems[$variantId]['total_amount'] + (float)$outItem['total_amount'];
                $groupedOutItems[$variantId]['scanned_codes'] = array_merge($groupedOutItems[$variantId]['scanned_codes'], $codes);
            }
        }
        $outItems = array_values($groupedOutItems);
        $stockRows = DB::fetchAll(
            "SELECT variant_id, SUM(GREATEST(qty, 0)) AS qty
             FROM stocks
             WHERE concern_id = ? AND location IN ('Main Store', 'Main Store (WH-01)')
             GROUP BY variant_id",
            [$return['concern_id']]
        );
        $availableByVariant = [];
        foreach ($stockRows as $stockRow) {
            $availableByVariant[(int)$stockRow['variant_id']] = (float)$stockRow['qty'];
        }
        foreach ($outItems as &$item) {
            $qty = (float)$item['qty'];
            $taxAmount = (float)$item['tax_amount'];
            $totalAmount = (float)$item['total_amount'];
            $attributes = json_decode((string)($item['attributes'] ?? ''), true);
            $attributes = is_array($attributes) ? $attributes : [];
            $item['hsn_code'] = trim((string)($attributes['hsn'] ?? ($attributes['hsn_code'] ?? '')))
                ?: trim((string)($item['catalog_hsn'] ?? ''))
                ?: trim((string)($item['category_hsn'] ?? ''));
            $taxableAmount = max(0.0, $totalAmount - $taxAmount);
            $item['gst_rate'] = $taxableAmount > 0
                ? round($taxAmount / $taxableAmount * 100, 4)
                : 0.0;
            if ($invoiceTaxSettings['price_mode'] === 'include' && $qty > 0 && $totalAmount > 0) {
                $item['price'] = round($totalAmount / $qty, 2);
            }
            $item['available_qty'] = ($availableByVariant[(int)$item['id']] ?? 0)
                + $qty;
        }
        unset($item);
        foreach ($outItems as &$item) {
            unset($item['attributes'], $item['catalog_hsn'], $item['category_hsn']);
        }
        unset($item);

        $this->renderJson([
            'success' => true,
            'return' => $return,
            'invoice' => $invoice,
            'items' => $items,
            'out_items' => $outItems,
        ]);
    }

    private function decodeShopReturnScans($rawScannedCodes): array {
        $scannedCodes = json_decode((string)$rawScannedCodes, true);
        if (!is_array($scannedCodes)) {
            return [];
        }

        return array_values(array_filter(
            $scannedCodes,
            static fn($code) => is_string($code) && trim($code) !== ''
        ));
    }

    public function lookupShopReturnReplacement(): void {
        $invoiceId = (int)($_GET['invoice_id'] ?? 0);
        $sku = trim((string)($_GET['sku'] ?? ''));
        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        if ($invoiceId <= 0 || $sku === '') {
            $this->renderJson(['success' => false, 'message' => 'Scan or enter a replacement Product Code.'], 400);
            return;
        }

        $invoiceSql = 'SELECT concern_id FROM sales_invoices WHERE id = ? AND voided_at IS NULL';
        $invoiceParams = [$invoiceId];
        if ($cid) {
            $invoiceSql .= ' AND concern_id = ?';
            $invoiceParams[] = $cid;
        }
        $invoiceConcernId = (int)DB::fetchValue($invoiceSql, $invoiceParams);
        if (!$invoiceConcernId) {
            $this->renderJson(['success' => false, 'message' => 'Invoice not found for this concern.'], 404);
            return;
        }

        $variantId = (int)DB::fetchValue(
            "SELECT id FROM variants
             WHERE concern_id = ? AND status = 'active' AND product_code = ?
             LIMIT 1",
            [$invoiceConcernId, $sku]
        );
        if (!$variantId) {
            $scannedVariant = QrService::lookupVariant($sku, $invoiceConcernId);
            $variantId = (int)($scannedVariant['id'] ?? 0);
        }
        if (!$variantId) {
            $this->renderJson(['success' => false, 'message' => 'Replacement Product Code or product tag was not found for this shop.'], 404);
            return;
        }

        $variant = DB::fetch(
            "SELECT v.id, v.concern_id, v.product_code, v.name, v.size, v.price, v.mrp, v.attributes,
                    c.hsn_code AS catalog_hsn, cat.default_hsn AS category_hsn,
                    COALESCE(c.gst_rate, cat.default_gst_rate) AS gst_rate,
                    COALESCE(s.qty, 0) AS available_qty
             FROM variants v
             LEFT JOIN catalogs c ON c.id = v.catalog_id AND c.concern_id = v.concern_id
             LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, c.category_id)
             LEFT JOIN (
                 SELECT concern_id, variant_id, SUM(GREATEST(qty, 0)) AS qty
                 FROM stocks
                 WHERE location IN ('Main Store', 'Main Store (WH-01)')
                 GROUP BY concern_id, variant_id
             ) s ON s.concern_id = ? AND s.variant_id = v.id
             WHERE v.status = 'active' AND v.id = ?
               AND COALESCE(s.qty, 0) > 0
             LIMIT 1",
            [$invoiceConcernId, $variantId]
        );
        if (!$variant) {
            $this->renderJson(['success' => false, 'message' => 'Replacement product has no good available shop stock.'], 404);
            return;
        }

        $returnId = (int)($_GET['return_id'] ?? 0);
        if ($returnId > 0) {
            $editableReturn = $this->activeShopReturnForEdit($returnId, $cid);
            if (!$editableReturn || (int)$editableReturn['concern_id'] !== $invoiceConcernId) {
                $this->renderJson(['success' => false, 'message' => 'The return being edited is no longer available.'], 404);
                return;
            }
            $existingQty = (float)DB::fetchValue(
                "SELECT COALESCE(SUM(qty), 0)
                 FROM production_return_exchange_items
                 WHERE return_id = ? AND direction = 'OUT' AND variant_id = ?",
                [$returnId, $variantId]
            );
            $variant['available_qty'] = (float)$variant['available_qty'] + $existingQty;
        }

        $attributes = json_decode((string)($variant['attributes'] ?? ''), true);
        $attributes = is_array($attributes) ? $attributes : [];
        $variant['hsn_code'] = trim((string)($attributes['hsn'] ?? ($attributes['hsn_code'] ?? '')))
            ?: trim((string)($variant['catalog_hsn'] ?? ''))
            ?: trim((string)($variant['category_hsn'] ?? ''));
        $variant['gst_rate'] = ShopReturnTax::resolveGstRate($variant, $invoiceConcernId);
        unset($variant['attributes'], $variant['catalog_hsn'], $variant['category_hsn']);
        $this->renderJson(['success' => true, 'variant' => $variant]);
    }

    private function loadPosInvoicePrintData(int $printId, ?int $concernId = null): array {
        if ($printId <= 0) {
            return ['invoice' => null, 'items' => []];
        }
        \App\Services\CouponService::ensureSchema();
        $printWhere = 'WHERE si.id = ?';
        $printParams = [$printId];
        if ($concernId) {
            $printWhere .= ' AND si.concern_id = ?';
            $printParams[] = $concernId;
        }
        $printInvoice = DB::fetch(
            "SELECT si.*,
                    COALESCE(si.billing_company_name, c.name) AS customer_name,
                    COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                    COALESCE(si.billing_company_email, c.email) AS customer_email,
                    COALESCE(si.billing_company_gstin, c.gstin) AS customer_gstin,
                    COALESCE(si.billing_company_address, c.address) AS customer_address,
                    con.name AS concern_name, con.gstin AS concern_gstin, con.address AS concern_address, con.phone AS concern_phone, con.logo AS concern_logo
             FROM sales_invoices si
             JOIN customers c ON si.customer_id = c.id
             LEFT JOIN concerns con ON si.concern_id = con.id
             {$printWhere}",
            $printParams
        );
        if (!$printInvoice) {
            return ['invoice' => null, 'items' => []];
        }

        $printItems = DB::fetchAll(
            "SELECT sii.*, v.product_code,
                    COALESCE(sii.gst_amount,
                        CASE WHEN si.total_amount > 0
                            THEN ROUND(si.tax_amount * sii.total_price / si.total_amount, 2)
                            ELSE 0
                        END
                    ) AS line_gst_amount,
                    COALESCE(NULLIF(v.price, 0), sii.unit_price) AS selling_price,
                    v.mrp AS current_variant_mrp, v.price AS current_variant_price,
                    v.id AS current_variant_id, v.concern_id AS current_variant_concern_id,
                    v.catalog_id AS current_variant_catalog_id, v.product_code AS current_variant_product_code,
                    v.size AS current_variant_size,
                    sii.mrp_price AS saved_mrp_price,
                    COALESCE(NULLIF(v.name, ''), cat.name) AS item_name,
                    v.name AS variant_name, v.size, v.is_complementary, b.batch_no,
                    v.attributes AS variant_attributes, cat.hsn_code AS catalog_hsn,
                    category.default_hsn AS category_hsn
             FROM sales_invoice_items sii
             JOIN sales_invoices si ON si.id = sii.sales_invoice_id
             JOIN variants v ON sii.variant_id = v.id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories category ON category.id = COALESCE(v.category_id, cat.category_id)
             LEFT JOIN batches b ON b.id = sii.production_batch_id
             WHERE sii.sales_invoice_id = ?",
            [$printId]
        );
        foreach ($printItems as &$printItem) {
            $storedLineGst = (float) ($printItem['line_gst_amount'] ?? 0);
            $gstRate = max(0, (float) ($printItem['gst_rate'] ?? 0));
            $calculatedLineGst = round((float) ($printItem['total_price'] ?? 0) * $gstRate / 100, 2);
            if ($gstRate > 0
                && abs($storedLineGst - round($storedLineGst)) < 0.005
                && abs($calculatedLineGst - $storedLineGst) >= 0.005) {
                $printItem['line_gst_amount'] = $calculatedLineGst;
            }
            $variantAttributes = json_decode((string)($printItem['variant_attributes'] ?? ''), true);
            $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
            $hsnCode = trim((string)($printItem['hsn_code'] ?? ''));
            if ($hsnCode === '') {
                $hsnCode = trim((string)($variantAttributes['hsn'] ?? ($variantAttributes['hsn_code'] ?? '')));
            }
            if ($hsnCode === '') {
                $hsnCode = trim((string)($printItem['catalog_hsn'] ?? ''));
            }
            if ($hsnCode === '') {
                $hsnCode = trim((string)($printItem['category_hsn'] ?? ''));
            }
            $printItem['hsn_code'] = $hsnCode;
            $savedMrp = (float)($printItem['saved_mrp_price'] ?? 0);
            $printItem['mrp_price'] = $savedMrp > 0
                ? $savedMrp
                : $this->resolvePosVariantMrp([
                    'id' => $printItem['current_variant_id'],
                    'concern_id' => $printItem['current_variant_concern_id'],
                    'catalog_id' => $printItem['current_variant_catalog_id'],
                    'product_code' => $printItem['current_variant_product_code'],
                    'size' => $printItem['current_variant_size'],
                    'mrp' => $printItem['current_variant_mrp'],
                    'price' => $printItem['current_variant_price'],
                ]);
            $scannedCodes = json_decode((string)($printItem['scanned_codes'] ?? ''), true);
            $canonicalVariantCode = QrService::formatBrandVariantCode((int)($printItem['current_variant_id'] ?? 0));
            $scannedCodeLabels = [];
            if (is_array($scannedCodes)) {
                foreach ($scannedCodes as $scannedCode) {
                    if (is_string($scannedCode) && trim($scannedCode) !== '') {
                        $trimmedCode = trim($scannedCode);
                        if (ctype_digit($trimmedCode) && $canonicalVariantCode !== '') {
                            $scannedCodeLabels[] = $canonicalVariantCode;
                        } else {
                            $scannedCodeLabels[] = $trimmedCode;
                        }
                    }
                }
            }
            $scannedCodeLabels = array_values(array_unique($scannedCodeLabels));
            if (empty($scannedCodeLabels) && $canonicalVariantCode !== '') {
                $scannedCodeLabels[] = $canonicalVariantCode;
            }
            $printItem['scanned_code_display'] = implode(', ', $scannedCodeLabels);
        }
        unset($printItem);

        return ['invoice' => $printInvoice, 'items' => $printItems];
    }

    private function loadReturnPrintData(int $productionReturnId, ?int $concernId = null): ?array {
        if ($productionReturnId <= 0) {
            return null;
        }
        $where = 'WHERE pr.id = ?';
        $params = [$productionReturnId];
        if ($concernId) {
            $where .= ' AND pr.concern_id = ?';
            $params[] = $concernId;
        }
        $returnRecord = DB::fetch(
            "SELECT pr.*,
                    c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                    c.gstin AS customer_gstin, c.address AS customer_address,
                    con.name AS concern_name, con.gstin AS concern_gstin, con.address AS concern_address,
                    con.phone AS concern_phone, con.logo AS concern_logo,
                    u.name AS processed_by_name
             FROM production_returns pr
             LEFT JOIN customers c ON pr.customer_id = c.id
             LEFT JOIN concerns con ON pr.concern_id = con.id
             LEFT JOIN users u ON pr.created_by = u.id
             {$where}",
            $params
        );
        if (!$returnRecord) {
            return null;
        }

        $invoiceData = !empty($returnRecord['sales_invoice_id'])
            ? $this->loadPosInvoicePrintData((int)$returnRecord['sales_invoice_id'], $concernId)
            : ['invoice' => null, 'items' => []];
        $invoiceItemsById = [];
        foreach ($invoiceData['items'] as $invoiceItem) {
            $invoiceItemsById[(int)($invoiceItem['id'] ?? 0)] = $invoiceItem;
        }
        $invoiceTaxSettings = ShopReturnTax::settingsFromInvoiceNotes((string)($invoiceData['invoice']['notes'] ?? ''));

        $rawItems = DB::fetchAll(
            "SELECT prei.*,
                    COALESCE(NULLIF(v.name, ''), cat.name) AS item_name,
                    v.name AS variant_name, v.size, v.product_code, v.attributes AS variant_attributes,
                    v.mrp AS variant_mrp, v.price AS variant_selling_price,
                    cat.hsn_code AS catalog_hsn, category.default_hsn AS category_hsn,
                    COALESCE(cat.gst_rate, category.default_gst_rate) AS catalog_gst_rate
             FROM production_return_exchange_items prei
             JOIN variants v ON prei.variant_id = v.id
             LEFT JOIN catalogs cat ON cat.id = v.catalog_id
             LEFT JOIN categories category ON category.id = COALESCE(v.category_id, cat.category_id)
             WHERE prei.return_id = ?
             ORDER BY prei.direction ASC, prei.id ASC",
            [$productionReturnId]
        );

        $inItems = [];
        $outItems = [];
        foreach ($rawItems as $item) {
            $variantAttributes = json_decode((string)($item['variant_attributes'] ?? ''), true);
            $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
            $hsnCode = trim((string)($variantAttributes['hsn'] ?? ''));
            if ($hsnCode === '') {
                $hsnCode = trim((string)($item['catalog_hsn'] ?? ''));
            }
            if ($hsnCode === '') {
                $hsnCode = trim((string)($item['category_hsn'] ?? ''));
            }
            $item['hsn_code'] = $hsnCode;

            $invoiceItem = $invoiceItemsById[(int)($item['sales_invoice_item_id'] ?? 0)] ?? null;
            if ($invoiceItem) {
                $sourceTax = (float)($invoiceItem['line_gst_amount'] ?? 0);
                $sourceBase = (float)($invoiceItem['total_price'] ?? 0);
                $sourceQty = max(0.00001, (float)($invoiceItem['qty'] ?? 0));
                $returnedQty = (float)($item['qty'] ?? 0);
                $item['mrp_price'] = (float)($invoiceItem['mrp_price'] ?? 0) > 0
                    ? (float)$invoiceItem['mrp_price']
                    : (float)($item['variant_mrp'] ?? 0);
                $item['selling_price'] = (float)($invoiceItem['selling_price'] ?? $item['unit_price']);
                $item['gst_rate'] = is_numeric($invoiceItem['gst_rate'] ?? null)
                    ? (float)$invoiceItem['gst_rate']
                    : ($sourceBase > 0 && $sourceTax > 0 ? round(($sourceTax / $sourceBase) * 100, 2) : 0.0);
                $item['tax_amount'] = round($sourceTax * $returnedQty / $sourceQty, 2);
                $item['total_price'] = round($sourceBase * $returnedQty / $sourceQty, 2);
            } else {
                $item['mrp_price'] = (float)($item['variant_mrp'] ?? 0);
                $item['selling_price'] = (float)($item['variant_selling_price'] ?? $item['unit_price']);
                $gstRate = $invoiceTaxSettings['gst_type'] === 'exempt'
                    ? 0.0
                    : ShopReturnTax::resolveGstRate([
                        'gst_rate' => $item['catalog_gst_rate'] ?? null,
                        'attributes' => $item['variant_attributes'] ?? '',
                        'catalog_hsn' => $item['catalog_hsn'] ?? '',
                    ], (int)$returnRecord['concern_id']);
                $taxableAmount = max(0.0, (float)($item['total_amount'] ?? 0) - (float)($item['tax_amount'] ?? 0));
                $item['gst_rate'] = $gstRate
                    ?? ($taxableAmount > 0 && (float)($item['tax_amount'] ?? 0) > 0
                        ? round(((float)$item['tax_amount'] / $taxableAmount) * 100, 2)
                        : 0.0);
            }

            $scannedLabels = [];
            $decodedCodes = json_decode((string)($item['scanned_codes'] ?? ''), true);
            if (is_array($decodedCodes)) {
                foreach ($decodedCodes as $code) {
                    if (is_string($code) && trim($code) !== '') {
                        $scannedLabels[] = trim($code);
                    }
                }
            } elseif (!empty($item['tag_code'])) {
                $scannedLabels[] = trim((string)$item['tag_code']);
            }
            $item['scanned_code_display'] = implode(', ', $scannedLabels);

            if (strtoupper((string)($item['direction'] ?? '')) === 'OUT') {
                $outItems[] = $item;
            } else {
                $inItems[] = $item;
            }
        }

        $returnRecord['in_items'] = $inItems;
        $returnRecord['out_items'] = $outItems;

        return [
            'return' => $returnRecord,
            'invoice' => $invoiceData['invoice'],
            'items' => $invoiceData['items'],
        ];
    }

    public function returnExchange(): void {
        ReturnExchangeSchema::ensure();
        $cid = Auth::concernId();

        $sql = "SELECT re.*, c.name AS customer_name, v1.id AS returned_vid, v1.name AS returned_variant_name, v1.product_code AS returned_product_code,
                       v2.id AS exchange_vid, v2.name AS exchange_variant_name, v2.product_code AS exchange_product_code,
                       con.name AS concern_name, con.code AS concern_code, si.invoice_no,
                       pr.id AS production_return_id, pr.status AS production_status,
                       COALESCE(pr.refund_amount, 0) AS resolved_refund_amount,
                       COALESCE(pr.extra_charge, 0) AS resolved_extra_charge
                FROM returns_exchanges re
                JOIN customers c ON re.customer_id = c.id
                JOIN variants v1 ON re.returned_variant_id = v1.id
                LEFT JOIN variants v2 ON re.exchange_variant_id = v2.id
                LEFT JOIN sales_invoices si ON si.id = re.sales_invoice_id
                LEFT JOIN production_returns pr ON pr.return_no = re.return_no AND pr.concern_id = re.concern_id
                LEFT JOIN concerns con ON re.concern_id = con.id";
        $params = [];
        if ($cid) {
            $sql .= " WHERE re.concern_id = ?";
            $params[] = $cid;
        }
        $sql .= " ORDER BY re.id DESC";
        $returns = DB::fetchAll($sql, $params);
        $productionReturnIds = array_values(array_unique(array_filter(array_map(
            static fn($return) => (int)($return['production_return_id'] ?? 0),
            $returns
        ))));
        $scannedCodesByReturnId = [];
        $inItemsByReturnId = [];
        $outItemsByReturnId = [];
        if ($productionReturnIds) {
            $placeholders = implode(',', array_fill(0, count($productionReturnIds), '?'));
            $returnItemScans = DB::fetchAll(
                "SELECT prei.return_id, prei.variant_id, prei.direction, prei.qty, prei.tag_code, prei.scanned_codes,
                        v.name AS variant_name, v.product_code, v.size
                 FROM production_return_exchange_items prei
                 LEFT JOIN variants v ON prei.variant_id = v.id
                 WHERE prei.return_id IN ({$placeholders})
                 ORDER BY prei.return_id ASC, prei.id ASC",
                $productionReturnIds
            );
            foreach ($returnItemScans as $returnItemScan) {
                $returnId = (int)$returnItemScan['return_id'];
                $dir = strtoupper(trim((string)($returnItemScan['direction'] ?? 'IN')));
                $codes = json_decode((string)($returnItemScan['scanned_codes'] ?? ''), true);
                $validCodes = [];
                if (is_array($codes)) {
                    foreach ($codes as $code) {
                        if (is_string($code) && trim($code) !== '') {
                            $trimmed = trim($code);
                            $validCodes[] = $trimmed;
                            $scannedCodesByReturnId[$returnId][] = $trimmed;
                        }
                    }
                } elseif (!empty($returnItemScan['tag_code'])) {
                    $trimmedTag = trim((string)$returnItemScan['tag_code']);
                    $validCodes[] = $trimmedTag;
                    $scannedCodesByReturnId[$returnId][] = $trimmedTag;
                }
                $rawItemCode = trim((string)($returnItemScan['product_code'] ?? ''));
                $itemVid = (int)($returnItemScan['variant_id'] ?? 0);
                $formattedItemCode = !empty($validCodes)
                    ? implode(', ', array_unique($validCodes))
                    : (preg_match('/^\d+$/', $rawItemCode)
                        ? (QrService::formatBrandVariantCode($itemVid) ?: $rawItemCode)
                        : ($rawItemCode ?: QrService::formatBrandVariantCode($itemVid)));
                $itemEntry = [
                    'name'         => (string)($returnItemScan['variant_name'] ?? 'Item'),
                    'product_code' => $formattedItemCode ?: '-',
                    'size'         => (string)($returnItemScan['size'] ?? ''),
                    'qty'          => (float)($returnItemScan['qty'] ?? 0),
                ];
                if ($dir === 'OUT') {
                    $outItemsByReturnId[$returnId][] = $itemEntry;
                } else {
                    $inItemsByReturnId[$returnId][] = $itemEntry;
                }
            }
        }
        foreach ($returns as &$return) {
            $prId = (int)($return['production_return_id'] ?? 0);
            $rawRetCode = trim((string)($return['returned_product_code'] ?? ''));
            $retVid = (int)($return['returned_vid'] ?? $return['returned_variant_id'] ?? 0);
            if ($retVid > 0 && ($rawRetCode === '' || preg_match('/^\d+$/', $rawRetCode))) {
                $return['returned_product_code'] = QrService::formatBrandVariantCode($retVid) ?: $rawRetCode;
            }
            $rawExCode = trim((string)($return['exchange_product_code'] ?? ''));
            $exVid = (int)($return['exchange_vid'] ?? $return['exchange_variant_id'] ?? 0);
            if ($exVid > 0 && ($rawExCode === '' || preg_match('/^\d+$/', $rawExCode))) {
                $return['exchange_product_code'] = QrService::formatBrandVariantCode($exVid) ?: $rawExCode;
            }
            $return['scanned_code_display'] = implode(
                ', ',
                $scannedCodesByReturnId[$prId] ?? []
            );
            $return['returned_items'] = $inItemsByReturnId[$prId] ?? [];
            $return['exchange_items'] = $outItemsByReturnId[$prId] ?? [];
            if (!empty($return['returned_items'])) {
                $return['returned_qty'] = array_sum(array_column($return['returned_items'], 'qty'));
            }
            if (!empty($return['exchange_items'])) {
                $return['exchange_qty'] = array_sum(array_column($return['exchange_items'], 'qty'));
            }
        }
        unset($return);

        $printRmaId = (int)($_GET['print_rma'] ?? 0);
        $printData = $printRmaId > 0 ? $this->loadReturnPrintData($printRmaId, Auth::isSuperAdmin() ? null : $cid) : null;

        $repStockParams = [];
        $repStockWhere = "WHERE v.status = 'active' AND COALESCE(s.qty, 0) > 0";
        if ($cid) {
            $repStockWhere .= " AND v.concern_id = ?";
            $repStockParams[] = $cid;
        }
        $availableReplacementStocks = DB::fetchAll(
            "SELECT v.id, v.concern_id, v.product_code, v.name, v.size, v.price, v.mrp, v.attributes,
                    COALESCE(c_cat.name, '') AS category_name,
                    COALESCE(sub.name, '') AS subcategory_name,
                    c.hsn_code AS catalog_hsn, c_cat.default_hsn AS category_hsn,
                    COALESCE(c.gst_rate, c_cat.default_gst_rate) AS gst_rate,
                    COALESCE(s.qty, 0) AS available_qty
             FROM variants v
             LEFT JOIN catalogs c ON c.id = NULLIF(v.catalog_id, 0) AND c.concern_id = v.concern_id
             LEFT JOIN subcategories sub ON sub.id = COALESCE(NULLIF(v.subcategory_id, 0), NULLIF(c.subcategory_id, 0))
             LEFT JOIN categories c_cat ON c_cat.id = COALESCE(NULLIF(v.category_id, 0), NULLIF(c.category_id, 0), NULLIF(sub.category_id, 0))
             LEFT JOIN (
                 SELECT concern_id, variant_id, SUM(GREATEST(qty, 0)) AS qty
                 FROM stocks
                 WHERE location IN ('Main Store', 'Main Store (WH-01)')
                 GROUP BY concern_id, variant_id
             ) s ON s.concern_id = v.concern_id AND s.variant_id = v.id
             {$repStockWhere}
             ORDER BY v.name ASC",
            $repStockParams
        );
        foreach ($availableReplacementStocks as &$repRow) {
            $attrParts = [];
            if (!empty($repRow['size'])) {
                $attrParts[] = trim((string)$repRow['size']);
            }
            $attrs = json_decode((string)($repRow['attributes'] ?? ''), true);
            $attrs = is_array($attrs) ? $attrs : [];
            if (!empty($attrs['color'])) {
                $attrParts[] = trim((string)$attrs['color']);
            }
            if (!empty($attrs['custom_attributes']) && is_array($attrs['custom_attributes'])) {
                foreach ($attrs['custom_attributes'] as $k => $val) {
                    if (in_array(strtolower((string)$k), ['hsn', 'hsn_code', 'weight', 'gst', 'gst_rate'], true)) {
                        continue;
                    }
                    if ($val !== '' && $val !== null) {
                        $attrParts[] = trim((string)$val);
                    }
                }
            }
            $repRow['attributes_text'] = implode(', ', array_unique(array_filter($attrParts)));
            $repRow['hsn_code'] = trim((string)($attrs['hsn'] ?? ($attrs['hsn_code'] ?? '')))
                ?: trim((string)($repRow['catalog_hsn'] ?? ''))
                ?: trim((string)($repRow['category_hsn'] ?? ''));
            $repRow['gst_rate'] = ShopReturnTax::resolveGstRate($repRow, (int)$repRow['concern_id']);
            unset($repRow['attributes'], $repRow['catalog_hsn'], $repRow['category_hsn']);
        }
        unset($repRow);

        $this->render('concern/return_exchange', [
            'pageTitle'     => 'Shop Returns & Exchanges',
            'currentModule' => 'return_exchange',
            'returns'       => $returns,
            'selectedCid'   => $cid,
            'editRmaId'     => \App\Core\Auth::can('return_exchange', 'edit') ? (int)($_GET['edit_rma'] ?? 0) : 0,
            'printReturn'   => $printData['return'] ?? null,
            'printInvoice'  => $printData['invoice'] ?? null,
            'printItems'    => $printData['items'] ?? [],
            'availableReplacementStocks' => $availableReplacementStocks,
        ]);
    }

    public function storeReturn(): void {
        $this->validateCsrf();
        $cid = Auth::concernId() ?: (int)($_POST['concern_id'] ?? 0);

        if (!$cid) {
            $this->flash('error', 'Please choose a concern.');
            $this->redirect('/m/return_exchange');
        }

        $type        = $_POST['type'] ?? 'return';
        $customerId  = (int)($_POST['customer_id'] ?? 0);
        $returnDate  = $_POST['return_date'] ?: date('Y-m-d');
        $retVarId    = (int)($_POST['returned_variant_id'] ?? 0);
        $retQty      = (float)($_POST['returned_qty'] ?? 0);
        $excVarId    = !empty($_POST['exchange_variant_id']) ? (int)$_POST['exchange_variant_id'] : null;
        $excQty      = !empty($_POST['exchange_qty']) ? (float)$_POST['exchange_qty'] : null;
        $reason      = trim($_POST['reason'] ?? '');

        if (!$customerId || !$retVarId || $retQty <= 0) {
            $this->flash('error', 'Customer, Returned Variant, and Quantity are required.');
            $this->redirect('/m/return_exchange');
        }

        DB::beginTransaction();
        try {
            $returnNo = \App\Services\DocumentNumberService::generate('RETURN', $cid, 'RET');

            DB::query(
                "INSERT INTO returns_exchanges (concern_id, return_no, type, customer_id, return_date, returned_variant_id, returned_qty, exchange_variant_id, exchange_qty, reason, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [$cid, $returnNo, $type, $customerId, $returnDate, $retVarId, $retQty, $excVarId, $excQty, $reason, Auth::id()]
            );
            $retId = (int)DB::lastInsertId();

            // Return re-enters stocks
            StockService::move(
                $cid,
                $retVarId,
                'Main Store',
                $retQty,
                0.00,
                'Return & Exchange',
                $retId,
                "Customer return: {$reason}",
                Auth::id()
            );

            // If exchange, deduct exchange variant stock
            if ($type === 'exchange' && $excVarId && $excQty > 0) {
                StockService::move(
                    $cid,
                    $excVarId,
                    'Main Store',
                    0.00,
                    $excQty,
                    'Return & Exchange',
                    $retId,
                    "Exchange delivery for return {$returnNo}",
                    Auth::id()
                );
            }

            DB::commit();

            $this->flash('success', "Return/Exchange record '{$returnNo}' processed and inventory balances synchronized.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to process return: ' . $e->getMessage());
        }

        $this->redirect('/m/return_exchange');
    }

    public function updateDispatch(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();

        $sql = "SELECT * FROM dispatches WHERE id = ?";
        $params = [$id];
        if ($cid) {
            $sql .= " AND concern_id = ?";
            $params[] = $cid;
        }
        $dispatch = DB::fetch($sql, $params);
        if (!$dispatch) {
            $this->flash('error', 'Dispatch record not found.');
            $this->redirect('/m/dispatch');
        }

        $transporter  = trim($_POST['transporter_name'] ?? '');
        $vehicleNo    = trim($_POST['vehicle_no'] ?? '');
        $trackingNo   = trim($_POST['tracking_no'] ?? '');
        $dispatchDate = $_POST['dispatch_date'] ?: $dispatch['dispatch_date'];
        $status       = trim($_POST['status'] ?? $dispatch['status']);
        $notes        = trim($_POST['notes'] ?? '');

        try {
            DB::query(
                "UPDATE dispatches SET transporter_name = ?, vehicle_no = ?, tracking_no = ?, dispatch_date = ?, status = ?, notes = ? WHERE id = ?",
                [$transporter, $vehicleNo, $trackingNo, $dispatchDate, $status, $notes, $id]
            );

            // If status is 'delivered', we can also update outward status
            if ($status === 'delivered') {
                DB::query("UPDATE outwards SET status = 'delivered' WHERE id = ?", [$dispatch['outward_id']]);
            }

            $this->flash('success', "Dispatch record '{$dispatch['dispatch_no']}' updated successfully.");
        } catch (Exception $e) {
            $this->flash('error', 'Failed to update dispatch: ' . $e->getMessage());
        }

        $this->redirect('/m/dispatch');
    }

    public function deleteDispatch(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();

        $sql = "SELECT * FROM dispatches WHERE id = ?";
        $params = [$id];
        if ($cid) {
            $sql .= " AND concern_id = ?";
            $params[] = $cid;
        }
        $dispatch = DB::fetch($sql, $params);
        if (!$dispatch) {
            $this->flash('error', 'Dispatch record not found.');
            $this->redirect('/m/dispatch');
        }

        DB::beginTransaction();
        try {
            DB::query("DELETE FROM dispatches WHERE id = ?", [$id]);

            // Revert outward status to 'prepared'
            DB::query("UPDATE outwards SET status = 'prepared' WHERE id = ?", [$dispatch['outward_id']]);

            DB::commit();
            $this->flash('success', "Dispatch record '{$dispatch['dispatch_no']}' deleted and Outward Gate Pass reverted to Prepared.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete dispatch: ' . $e->getMessage());
        }

        $this->redirect('/m/dispatch');
    }

    public function updateReturn(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId() ?: Auth::superAdminSelectedConcernId();
        $hasActiveTx = DB::pdo()->inTransaction();
        if (!$hasActiveTx) {
            DB::beginTransaction();
        }
        try {
            $sql = "SELECT * FROM returns_exchanges WHERE id = ?";
            $params = [$id];
            if ($cid) {
                $sql .= " AND concern_id = ?";
                $params[] = $cid;
            }
            $sql .= " LIMIT 1 FOR UPDATE";
            $return = DB::fetch($sql, $params);
            if (!$return) {
                throw new \RuntimeException('Return/Exchange record not found.');
            }

            $productionReturn = DB::fetch(
                "SELECT id, status FROM production_returns WHERE return_no = ? AND concern_id = ? LIMIT 1 FOR UPDATE",
                [$return['return_no'], $return['concern_id']]
            );
            if ($productionReturn && $productionReturn['status'] === 'CANCELLED') {
                throw new \RuntimeException('A cancelled return cannot be edited.');
            }

            $returnDate = trim((string)($_POST['return_date'] ?? $return['return_date']));
            $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $returnDate);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $returnDate) {
                throw new \RuntimeException('Enter a valid return date.');
            }
            $reason = trim((string)($_POST['reason'] ?? ''));

            DB::query(
                "UPDATE returns_exchanges SET return_date = ?, reason = ? WHERE id = ?",
                [$returnDate, $reason, $id]
            );
            \App\Services\AuditService::log('RETURN_UPDATE', 'returns_exchanges', $id, [
                'return_date' => $return['return_date'],
                'reason' => $return['reason'],
            ], [
                'return_date' => $returnDate,
                'reason' => $reason,
            ]);
            if ($productionReturn) {
                DB::query(
                    "UPDATE production_returns SET return_date = ?, reason = ? WHERE id = ?",
                    [$returnDate, $reason, $productionReturn['id']]
                );
                \App\Services\AuditService::log('RETURN_UPDATE', 'production_returns', (int)$productionReturn['id'], [
                    'return_date' => $return['return_date'],
                    'reason' => $return['reason'],
                ], [
                    'return_date' => $returnDate,
                    'reason' => $reason,
                ]);
            }
            if (!$hasActiveTx) {
                DB::commit();
            }
            $this->flash('success', "Return/Exchange '{$return['return_no']}' updated successfully.");
        } catch (\Throwable $e) {
            if (!$hasActiveTx) {
                DB::rollBack();
            }
            $this->flash('error', 'Failed to update return: ' . $e->getMessage());
        }

        $this->redirect('/m/return_exchange');
    }

    public function deleteReturn(): void {
        $this->validateCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $cid = Auth::concernId();

        $sql = "SELECT * FROM returns_exchanges WHERE id = ?";
        $params = [$id];
        if ($cid) {
            $sql .= " AND concern_id = ?";
            $params[] = $cid;
        }
        $return = DB::fetch($sql, $params);
        if (!$return) {
            $this->flash('error', 'Return/Exchange record not found.');
            $this->redirect('/m/return_exchange');
            return;
        }
        if (DB::fetchValue(
            "SELECT id FROM production_returns WHERE return_no = ? AND concern_id = ? LIMIT 1",
            [$return['return_no'], $return['concern_id']]
        )) {
            $this->flash('error', 'Use the RMA cancellation action to reverse this invoice-linked return safely.');
            $this->redirect('/m/return_exchange');
            return;
        }

        DB::beginTransaction();
        try {
            $cId = (int)$return['concern_id'];
            $retVarId = (int)$return['returned_variant_id'];
            $retQty = (float)$return['returned_qty'];

            // Reverse returned stock: originally was qtyIn, now qtyOut
            if ($retQty > 0) {
                StockService::move(
                    $cId,
                    $retVarId,
                    'Main Store',
                    0.00,
                    $retQty,
                    'Return & Exchange',
                    $id,
                    "Reversal of deleted return #{$return['return_no']}",
                    Auth::id()
                );
            }

            // Reverse exchange stock: originally was qtyOut, now qtyIn
            if ($return['type'] === 'exchange' && !empty($return['exchange_variant_id']) && (float)$return['exchange_qty'] > 0) {
                StockService::move(
                    $cId,
                    (int)$return['exchange_variant_id'],
                    'Main Store',
                    (float)$return['exchange_qty'],
                    0.00,
                    'Return & Exchange',
                    $id,
                    "Reversal of deleted exchange #{$return['return_no']}",
                    Auth::id()
                );
            }

            DB::query("DELETE FROM returns_exchanges WHERE id = ?", [$id]);

            DB::commit();
            $this->flash('success', "Return/Exchange '{$return['return_no']}' deleted and inventory movements reversed.");
        } catch (Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete return record: ' . $e->getMessage());
        }

        $this->redirect('/m/return_exchange');
    }

    public function exportRequests(): void {
        ModuleGuard::enforce('request', 'export');
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT cr.*, c.name AS customer_name, v.name AS variant_name, v.product_code, v.price,
                       con.name AS concern_name, con.code AS concern_code
                FROM customer_requests cr
                JOIN customers c ON cr.customer_id = c.id
                JOIN variants v ON cr.variant_id = v.id
                LEFT JOIN concerns con ON cr.concern_id = con.id";
        $params = [];
        $where = [];
        if ($cid) {
            $where[] = "cr.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(cr.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY cr.id DESC";
        $requests = DB::fetchAll($sql, $params);

        $headers = [
            'Request No', 'Date', 'Customer Name', 'Product Code', 'Variant / Style', 
            'Requested Qty', 'Est. Price (₹)', 'Est. Total (₹)', 'Priority', 'Status', 'Notes', 'Concern'
        ];

        $rows = [];
        $totQty = 0; $totAmt = 0;
        foreach ($requests as $r) {
            $qty = (float)($r['qty'] ?? $r['quantity'] ?? 0);
            $prc = (float)($r['price'] ?? 0);
            $amt = $qty * $prc;
            $totQty += $qty; $totAmt += $amt;

            $rows[] = [
                $r['request_no'],
                date('d M Y, h:i A', strtotime($r['created_at'])),
                $r['customer_name'],
                $r['product_code'],
                $r['variant_name'],
                $qty,
                '₹' . number_format($prc, 2),
                '₹' . number_format($amt, 2),
                strtoupper($r['priority'] ?? 'MEDIUM'),
                strtoupper($r['status'] ?? 'PENDING'),
                $r['notes'] ?: '-',
                $r['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = ['Total Requests: ' . count($requests), '', '', '', '', $totQty, '', '₹' . number_format($totAmt, 2), '', '', '', ''];
        $metadata = [
            'Report Title' => 'Customer Product Booking & Inquiries Register',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Requests' => count($requests),
            'Total Requested Units' => number_format($totQty, 2),
            'Estimated Pipeline' => '₹' . number_format($totAmt, 2)
        ];

        $filename = 'customer_requests_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Customer Requests & Booking Inquiries Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Customer Requests & Booking Inquiries Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function exportBatches(): void {
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT b.id, b.concern_id, b.production_unit_id, b.batch_no, b.variant_id, b.program_id,
                       b.qc_batch_id, b.batch_qty, b.total_boxes, b.warehouse_id, b.warehouse_name,
                       b.packed_by_name, b.rework_included, b.taxable_value, b.gst_amount, b.total_amount,
                       b.bill_no, b.outward_id, b.fabric_details, b.mfg_date, b.exp_date, b.status,
                       b.approved_by, b.approved_at, b.created_at,
                       v.name AS variant_name, v.product_code, v.size, v.weight_unit,
                       con.name AS concern_name, con.code AS concern_code
                FROM batches b
                JOIN variants v ON b.variant_id = v.id
                LEFT JOIN concerns con ON b.concern_id = con.id";
        $params = [];
        $where = [];
        if ($cid) {
            $where[] = "b.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(b.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY b.id DESC";
        $batches = DB::fetchAll($sql, $params);

        $headers = [
            'Batch No', 'Creation Date', 'Product Code', 'Variant Name', 'Size', 
            'Batch Qty', 'Mfg Date', 'Expiry Date', 'Status', 'Concern'
        ];

        $rows = [];
        $totQty = 0;
        foreach ($batches as $b) {
            $qty = (float)$b['batch_qty'];
            $totQty += $qty;

            $rows[] = [
                $b['batch_no'],
                date('d M Y', strtotime($b['created_at'])),
                $b['product_code'],
                $b['variant_name'],
                $b['size'] ?? '-',
                $qty,
                $b['mfg_date'] ? date('d M Y', strtotime($b['mfg_date'])) : '-',
                $b['exp_date'] ? date('d M Y', strtotime($b['exp_date'])) : 'N/A',
                strtoupper($b['status'] ?? 'ACTIVE'),
                $b['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = ['Total Batches: ' . count($batches), '', '', '', '', $totQty, '', '', '', ''];
        $metadata = [
            'Report Title' => 'Production Batch Lots & Stock Traceability',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Lots' => count($batches),
            'Total Lot Units' => number_format($totQty, 2)
        ];

        $filename = 'batch_lots_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Batch Lots & Allocation Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Batch Lots & Allocation Report', $metadata, $headers, $rows, $totals);
        }
    }

    private function buildBillingFilterContext(?int $cid, array $dateScope = []): array {
        $this->ensurePosCustomerChannels($cid ?: 0);
        $statusInput = $_GET['status'] ?? ($_GET['payment_status'] ?? 'all');
        $status = is_string($statusInput) ? trim($statusInput) : 'all';
        if (!in_array($status, ['all', 'paid', 'pending', 'voided'], true)) {
            $status = 'all';
        }
        $channelInput = $_GET['channel'] ?? 'all';
        $channel = is_string($channelInput) ? trim($channelInput) : 'all';
        if (!in_array($channel, ['all', 'cash', 'online', 'direct'], true)) {
            $channel = 'all';
        }
        $searchInput = $_GET['q'] ?? ($_GET['search'] ?? '');
        $search = is_string($searchInput) ? trim($searchInput) : '';
        $search = function_exists('mb_substr') ? mb_substr($search, 0, 100) : substr($search, 0, 100);
        $parsedSearchCode = stripos($search, 'GRM') === 0
            ? QrService::parseFinishedGoodsCode($search)
            : QrService::parsePayload($search);
        $searchVariantId = (int)($parsedSearchCode['variant_id'] ?? 0);
        $dateInput = static function ($value): string {
            if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return '';
            }
            [$year, $month, $day] = array_map('intval', explode('-', $value));
            return checkdate($month, $day, $year) ? $value : '';
        };
        $dateFrom = $dateInput($_GET['from'] ?? '');
        $dateTo = $dateInput($_GET['to'] ?? '');
        $categoryInput = $_GET['category_id'] ?? '';
        $categoryId = is_scalar($categoryInput) && ctype_digit((string)$categoryInput) && (int)$categoryInput > 0
            ? (int)$categoryInput
            : 0;
        $paymentInput = $_GET['payment'] ?? ($_GET['payment_method'] ?? '');
        $payment = is_string($paymentInput) ? trim($paymentInput) : '';
        if (!in_array($payment, ['', 'cash', 'upi', 'card', 'split', 'online'], true)) {
            $payment = '';
        }
        $gstInput = $_GET['gst'] ?? '';
        $gst = is_string($gstInput) ? trim($gstInput) : '';
        if (!in_array($gst, ['', 'both', 'igst', 'exempt'], true)) {
            $gst = '';
        }
        $hsnInput = $_GET['hsn'] ?? '';
        $hsn = is_string($hsnInput) ? trim($hsnInput) : '';
        $hsn = function_exists('mb_substr') ? mb_substr($hsn, 0, 50) : substr($hsn, 0, 50);
        $reportInput = $_GET['report'] ?? 'bills';
        $reportMode = is_string($reportInput) && $reportInput === 'sales' ? 'sales' : 'bills';

        $where = [];
        $params = [];
        $where[] = $status === 'voided' ? 'si.voided_at IS NOT NULL' : 'si.voided_at IS NULL';
        if ($cid) {
            $where[] = 'si.concern_id = ?';
            $params[] = $cid;
        }
        if ($channel === 'direct') {
            $where[] = 'si.is_direct_bill = 1';
        } elseif (in_array($channel, ['cash', 'online'], true)) {
            $where[] = 'si.is_direct_bill = 0';
        }
        if ($channel === 'cash') {
            $where[] = "si.payment_method = 'cash'
                        AND (si.notes IS NULL OR si.notes NOT LIKE '%[Online Channel]%')";
        } elseif ($channel === 'online') {
            $where[] = "(si.payment_method <> 'cash' OR si.notes LIKE '%[Online Channel]%')";
        }
        if ($status === 'paid') {
            $where[] = "si.payment_status = 'paid'";
        } elseif ($status === 'pending') {
            $where[] = "si.payment_status <> 'paid'";
        }
        $effectiveFrom = $dateFrom !== '' ? $dateFrom : (string)($dateScope['start_date'] ?? '');
        $effectiveTo = $dateTo !== '' ? $dateTo : (string)($dateScope['end_date'] ?? '');
        if ($effectiveFrom !== '') {
            $where[] = 'DATE(si.invoice_date) >= ?';
            $params[] = $effectiveFrom;
        }
        if ($effectiveTo !== '') {
            $where[] = 'DATE(si.invoice_date) <= ?';
            $params[] = $effectiveTo;
        }
        if ($categoryId > 0) {
            $where[] = 'EXISTS (
                SELECT 1
                FROM sales_invoice_items category_sii
                JOIN variants category_v ON category_v.id = category_sii.variant_id
                WHERE category_sii.sales_invoice_id = si.id
                  AND category_v.concern_id = si.concern_id
                  AND category_v.category_id = ?
            )';
            $params[] = $categoryId;
        }
        if ($payment !== '') {
            if ($payment === 'online') {
                $where[] = "(si.payment_method <> 'cash' OR si.notes LIKE '%[Online Channel]%')";
            } else {
                $where[] = 'si.payment_method = ?';
                $params[] = $payment;
            }
        }
        if ($gst !== '') {
            $where[] = 'si.notes LIKE ?';
            $params[] = '%GST Type: ' . $gst . '%';
        }
        $customerId = (int)($_GET['customer_id'] ?? 0);
        if ($customerId > 0) {
            $where[] = 'si.customer_id = ?';
            $params[] = $customerId;
        }
        $staffId = (int)($_GET['staff_id'] ?? 0);
        if ($staffId > 0) {
            $where[] = 'si.created_by = ?';
            $params[] = $staffId;
        }
        if ($hsn !== '') {
            $where[] = "EXISTS (
                SELECT 1
                FROM sales_invoice_items hsn_sii
                JOIN variants hsn_v ON hsn_v.id = hsn_sii.variant_id
                LEFT JOIN catalogs hsn_catalog
                  ON hsn_catalog.id = hsn_v.catalog_id
                 AND hsn_catalog.concern_id = hsn_v.concern_id
                LEFT JOIN categories hsn_category
                  ON hsn_category.id = COALESCE(hsn_v.category_id, hsn_catalog.category_id)
                 AND hsn_category.concern_id = hsn_v.concern_id
                WHERE hsn_sii.sales_invoice_id = si.id
                  AND hsn_sii.concern_id = si.concern_id
                  AND COALESCE(
                      NULLIF(CASE WHEN JSON_VALID(hsn_v.attributes)
                          THEN JSON_UNQUOTE(JSON_EXTRACT(hsn_v.attributes, '$.hsn')) END, ''),
                      NULLIF(CASE WHEN JSON_VALID(hsn_v.attributes)
                          THEN JSON_UNQUOTE(JSON_EXTRACT(hsn_v.attributes, '$.hsn_code')) END, ''),
                      NULLIF(hsn_catalog.hsn_code, ''),
                      NULLIF(hsn_category.default_hsn, ''),
                      ''
                  ) LIKE ?
            )";
            $params[] = '%' . $hsn . '%';
        }
        if ($search !== '') {
            $variantIdSearchSql = $searchVariantId > 0 ? ' OR search_v.id = ?' : '';
            $where[] = "(si.invoice_no LIKE ? OR COALESCE(si.billing_company_name, c.name) LIKE ?
                         OR COALESCE(si.billing_company_phone, c.phone, '') LIKE ? OR CAST(si.net_amount AS CHAR) LIKE ?
                         OR EXISTS (
                             SELECT 1
                             FROM sales_invoice_items search_sii
                             JOIN variants search_v ON search_v.id = search_sii.variant_id
                             WHERE search_sii.sales_invoice_id = si.id
                               AND (search_v.product_code LIKE ?
                                    OR CONCAT('GRMV', CASE
                                        WHEN search_v.id < 1000 THEN LPAD(search_v.id, 3, '0')
                                        ELSE search_v.id
                                    END) LIKE ?
                                    OR COALESCE(search_sii.scanned_codes, '') LIKE ?
                                    {$variantIdSearchSql}
                                    OR search_v.name LIKE ?)
                         ))";
            $term = '%' . $search . '%';
            array_push($params, $term, $term, $term, $term, $term, $term, $term);
            if ($searchVariantId > 0) {
                $params[] = $searchVariantId;
            }
            $params[] = $term;
        }
        $filterState = trim((string)($_GET['state'] ?? ''));
        $filterDistrict = trim((string)($_GET['district'] ?? ''));
        if ($filterState === 'Tamil Nadu') {
            $where[] = "LOWER(COALESCE(si.billing_state, '')) = 'tamil nadu'";
        } elseif ($filterState === 'Other State') {
            $where[] = "COALESCE(si.billing_state, '') != '' AND LOWER(si.billing_state) != 'tamil nadu'";
        } elseif ($filterState !== '') {
            $where[] = "LOWER(COALESCE(si.billing_state, '')) LIKE ?";
            $params[] = '%' . strtolower($filterState) . '%';
        }
        if ($filterDistrict !== '') {
            $where[] = "LOWER(COALESCE(si.billing_district, '')) LIKE ?";
            $params[] = '%' . strtolower($filterDistrict) . '%';
        }
        $customerChannel = trim((string)($_GET['customer_channel'] ?? ''));
        $customerChannel = function_exists('mb_substr') ? mb_substr($customerChannel, 0, 100) : substr($customerChannel, 0, 100);
        if ($customerChannel !== '') {
            $where[] = "LOWER(COALESCE(NULLIF(TRIM(si.customer_channel), ''), 'Direct Customer')) = ?";
            $params[] = strtolower($customerChannel);
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

        return [
            'status' => $status,
            'channel' => $channel,
            'search' => $search,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'categoryId' => $categoryId,
            'payment' => $payment,
            'gst' => $gst,
            'hsn' => $hsn,
            'reportMode' => $reportMode,
            'filterState' => $filterState,
            'filterDistrict' => $filterDistrict,
            'staffId' => $staffId,
            'customerChannel' => $customerChannel,
            'whereSql' => $whereSql,
            'params' => $params,
        ];
    }

    public function exportBilling(): void {
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);
        $filterCtx = $this->buildBillingFilterContext($cid, $dateScope);
        $whereSql = $filterCtx['whereSql'];
        $params = $filterCtx['params'];

        if ($filterCtx['reportMode'] === 'sales') {
            $sql = "SELECT sii.qty, sii.unit_price, sii.total_price, sii.gst_rate, COALESCE(sii.gst_amount, 0) AS gst_amount,
                           si.invoice_no, si.invoice_date, si.created_at, si.payment_method, si.payment_status,
                           COALESCE(si.billing_company_name, c.name) AS customer_name,
                           COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                           COALESCE(u.name, 'System Administrator') AS billed_by_name,
                           COALESCE(NULLIF(TRIM(si.customer_channel), ''), 'Direct Customer') AS customer_channel,
                           con.name AS concern_name,
                           v.id AS variant_id, v.product_code, v.size,
                           COALESCE(NULLIF(v.name, ''), cat.name) AS item_name
                    FROM sales_invoice_items sii
                    JOIN sales_invoices si ON si.id = sii.sales_invoice_id
                    JOIN customers c ON si.customer_id = c.id
                    LEFT JOIN users u ON u.id = si.created_by
                    JOIN variants v ON v.id = sii.variant_id
                    LEFT JOIN catalogs cat ON cat.id = v.catalog_id
                    LEFT JOIN concerns con ON si.concern_id = con.id{$whereSql}
                    ORDER BY sii.id DESC";
            $items = DB::fetchAll($sql, $params);
            $headers = [
                'Invoice No', 'Date & Time', 'Customer Name', 'Billed By', 'Channel', 'Product Code', 'Product Name', 'Size',
                'Qty', 'Rate (₹)', 'GST %', 'GST (₹)', 'Line Total (₹)', 'Pay Mode', 'Status', 'Concern'
            ];
            $rows = [];
            $totQty = 0; $totGst = 0.0; $totLine = 0.0;
            foreach ($items as $it) {
                $qty = (int)round((float)($it['qty'] ?? 0));
                $gstAmt = (float)($it['gst_amount'] ?? 0);
                $lineTot = (float)($it['total_price'] ?? 0) + $gstAmt;
                $totQty += $qty;
                $totGst += $gstAmt;
                $totLine += $lineTot;
                $rows[] = [
                    $it['invoice_no'],
                    date('d M Y, h:i A', strtotime($it['created_at'] ?? $it['invoice_date'])),
                    $it['customer_name'],
                    $it['billed_by_name'] ?: '-',
                    $it['customer_channel'] ?: 'Direct Customer',
                    \App\Services\QrService::formatBrandVariantCode((int)($it['variant_id'] ?? 0)) ?: $it['product_code'],
                    $it['item_name'],
                    $it['size'] ?: '-',
                    $qty,
                    '₹' . number_format((float)($it['unit_price'] ?? 0), 2),
                    number_format((float)($it['gst_rate'] ?? 0), 2) . '%',
                    '₹' . number_format($gstAmt, 2),
                    '₹' . number_format($lineTot, 2),
                    strtoupper($it['payment_method'] ?? 'CASH'),
                    strtoupper($it['payment_status'] ?? 'PAID'),
                    $it['concern_name'] ?? 'Consolidated',
                ];
            }
            $totals = ['Total: ' . count($items) . ' Items', '', '', '', '', '', '', '', $totQty, '', '', '₹' . number_format($totGst, 2), '₹' . number_format($totLine, 2), '', '', ''];
            $metadata = [
                'Report Title' => 'POS Sale-wise Items Report',
                'Scope / Period' => $dateScope['label'],
                'Generated At' => date('d M Y, h:i A'),
                'Total Items' => count($items),
                'Total Qty' => $totQty,
                'Total Revenue' => '₹' . number_format($totLine, 2),
            ];
            $filename = 'sales_items_' . date('Ymd_His');
            if ($format === 'pdf') {
                \App\Services\ExportService::renderPdfView('POS Sale-wise Items Report', $metadata, $headers, $rows, $totals);
            } elseif ($format === 'csv') {
                \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
            } else {
                \App\Services\ExportService::downloadExcel($filename, 'POS Sale-wise Items Report', $metadata, $headers, $rows, $totals);
            }
            return;
        }

        $sql = "SELECT si.*, COALESCE(si.billing_company_name, c.name) AS customer_name,
                       COALESCE(si.billing_company_phone, c.phone) AS customer_phone,
                       COALESCE(u.name, 'System Administrator') AS billed_by_name,
                       COALESCE(NULLIF(TRIM(si.customer_channel), ''), 'Direct Customer') AS customer_channel,
                       con.name AS concern_name, con.code AS concern_code,
                       (SELECT COUNT(*) FROM sales_invoice_items sii WHERE sii.sales_invoice_id = si.id) AS items_count
                FROM sales_invoices si
                JOIN customers c ON si.customer_id = c.id
                LEFT JOIN users u ON u.id = si.created_by
                LEFT JOIN concerns con ON si.concern_id = con.id{$whereSql}
                ORDER BY si.id DESC";
        $invoices = DB::fetchAll($sql, $params);

        $headers = [
            'Invoice No', 'Date & Time', 'Customer Name', 'Phone', 'Billed By', 'Channel', 'Pay Mode', 
            'Items', 'Subtotal (₹)', 'Discount (₹)', 'Tax (₹)', 'Grand Total (₹)', 'Paid (₹)', 'Status', 'Concern'
        ];

        $rows = [];
        $totSub = 0; $totDisc = 0; $totTax = 0; $totGrand = 0; $totPaid = 0;
        foreach ($invoices as $i) {
            $sub = (float)($i['total_amount'] ?? $i['subtotal'] ?? 0);
            $dsc = (float)($i['discount_amount'] ?? 0);
            $tax = (float)($i['tax_amount'] ?? 0);
            $grd = (float)($i['net_amount'] ?? $i['grand_total'] ?? 0);
            $pd  = (float)($i['paid_amount'] ?? 0);

            $totSub += $sub; $totDisc += $dsc; $totTax += $tax; $totGrand += $grd; $totPaid += $pd;

            $rows[] = [
                $i['invoice_no'],
                date('d M Y, h:i A', strtotime($i['created_at'] ?? $i['invoice_date'])),
                $i['customer_name'],
                $i['customer_phone'] ?: '-',
                $i['billed_by_name'] ?: '-',
                $i['customer_channel'] ?: 'Direct Customer',
                strtoupper($i['payment_method'] ?? $i['payment_mode'] ?? 'CASH'),
                (int)($i['items_count'] ?? 1),
                '₹' . number_format($sub, 2),
                '₹' . number_format($dsc, 2),
                '₹' . number_format($tax, 2),
                '₹' . number_format($grd, 2),
                '₹' . number_format($pd, 2),
                strtoupper($i['payment_status'] ?? $i['status'] ?? 'PAID'),
                $i['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = [
            'Total: ' . count($invoices) . ' Invoices', '', '', '', '', '', '', '',
            '₹' . number_format($totSub, 2),
            '₹' . number_format($totDisc, 2),
            '₹' . number_format($totTax, 2),
            '₹' . number_format($totGrand, 2),
            '₹' . number_format($totPaid, 2),
            '', ''
        ];

        $metadata = [
            'Report Title' => 'Sales POS Invoices & Billing Register',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Invoices' => count($invoices),
            'Total Revenue' => '₹' . number_format($totGrand, 2),
            'Total Collected' => '₹' . number_format($totPaid, 2)
        ];

        $filename = 'sales_invoices_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('POS Sales Invoices & Billing Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'POS Sales Invoices & Billing Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function exportOutward(): void {
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT o.*, c.name AS customer_name, si.invoice_no, con.name AS concern_name, con.code AS concern_code,
                       dest_con.name AS dest_concern_name, dest_con.code AS dest_concern_code,
                       (
                           (SELECT COUNT(*) FROM outward_items oi WHERE oi.outward_id = o.id)
                           + (SELECT COUNT(*) FROM outward_asset_items oai WHERE oai.outward_id = o.id)
                       ) AS items_count,
                       (
                           (SELECT COALESCE(SUM(qty), 0) FROM outward_items oi WHERE oi.outward_id = o.id)
                           + (SELECT COUNT(*) FROM outward_asset_items oai WHERE oai.outward_id = o.id)
                       ) AS total_qty
                FROM outwards o
                LEFT JOIN customers c ON o.customer_id = c.id
                LEFT JOIN concerns dest_con ON o.destination_concern_id = dest_con.id
                LEFT JOIN sales_invoices si ON o.sales_invoice_id = si.id
                LEFT JOIN concerns con ON o.concern_id = con.id";
        $params = [];
        $where = [];
        if ($cid) {
            $where[] = "o.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(COALESCE(o.outward_date, o.dispatched_at, o.created_at)) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY o.id DESC";
        $outwards = DB::fetchAll($sql, $params);

        $headers = [
            'Outward No', 'Date', 'Outward Type', 'Customer / Destination', 'Total Items', 
            'Total Qty', 'Transport Mode', 'Vehicle No', 'LR / Gate Pass', 'Status', 'Concern'
        ];

        $rows = [];
        $totItems = 0; $totQty = 0;
        foreach ($outwards as $o) {
            $itms = (int)($o['items_count'] ?? 0);
            $qty  = (float)($o['total_qty'] ?? 0);
            $totItems += $itms; $totQty += $qty;
            $dispQty = ($qty == (int)$qty) ? (int)$qty : round($qty, 2);
            $outwardDateRaw = $o['outward_date'] ?: ($o['dispatched_at'] ?: ($o['created_at'] ?? ''));
            $outwardType = !empty($o['damage_transfer']) ? 'Damage Outward' : 'Regular Outward';
            $destination = $o['customer_name']
                ?: ($o['dest_concern_name'] ? "Unit Transfer: {$o['dest_concern_name']} ({$o['dest_concern_code']})"
                : (!empty($o['destination_warehouse']) ? $o['destination_warehouse'] : 'Inter-Unit Transfer'));

            $rows[] = [
                $o['outward_no'],
                !empty($outwardDateRaw) ? date('d M Y', strtotime((string)$outwardDateRaw)) : '-',
                $outwardType,
                $destination,
                $itms,
                $dispQty,
                ($o['transporter_name'] ?? '') ?: 'Road Transport',
                ($o['vehicle_number'] ?? '') ?: '-',
                ($o['lr_number'] ?? $o['gate_pass_no'] ?? '') ?: '-',
                strtoupper($o['status'] ?? 'PREPARED'),
                $o['concern_name'] ?? 'Consolidated'
            ];
        }

        $dispTotQty = ($totQty == (int)$totQty) ? (int)$totQty : round($totQty, 2);
        $totals = ['Total Outwards: ' . count($outwards), '', '', '', $totItems, $dispTotQty, '', '', '', '', ''];
        $metadata = [
            'Report Title' => 'Outward Consignments & Material Deliveries',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Outwards' => count($outwards),
            'Total Units Dispatched' => (string)$dispTotQty
        ];

        $filename = 'outwards_report_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Outward Deliveries Register Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Outward Deliveries Register Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function exportDispatch(): void {
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT d.*, o.outward_no, c.name AS customer_name, con.name AS concern_name, con.code AS concern_code
                FROM dispatches d
                JOIN outwards o ON d.outward_id = o.id
                JOIN customers c ON o.customer_id = c.id
                LEFT JOIN concerns con ON d.concern_id = con.id";
        $params = [];
        $where = [];
        if ($cid) {
            $where[] = "d.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(d.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY d.id DESC";
        $dispatches = DB::fetchAll($sql, $params);

        $headers = [
            'Dispatch No', 'Date & Time', 'Outward Ref', 'Customer / Consignee', 
            'Carrier / Courier', 'Tracking No', 'Delivery Status', 'Notes', 'Concern'
        ];

        $rows = [];
        foreach ($dispatches as $d) {
            $rows[] = [
                $d['dispatch_no'],
                date('d M Y, h:i A', strtotime($d['created_at'])),
                $d['outward_no'],
                $d['customer_name'],
                $d['transporter_name'] ?: 'Local Delivery',
                $d['tracking_number'] ?: '-',
                strtoupper($d['delivery_status'] ?? 'DISPATCHED'),
                $d['remarks'] ?: '-',
                $d['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = ['Total Dispatches: ' . count($dispatches), '', '', '', '', '', '', '', ''];
        $metadata = [
            'Report Title' => 'Dispatch Tracking & Courier Logistics Register',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Dispatches' => count($dispatches)
        ];

        $filename = 'dispatches_report_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Dispatch & Logistics Audit Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Dispatch & Logistics Audit Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function exportReturnExchange(): void {
        $cid = Auth::concernId();
        $format = strtolower($_GET['format'] ?? 'excel');
        $period = $_GET['period'] ?? 'all';
        $singleDate = $_GET['single_date'] ?? null;
        $fromDate = $_GET['from_date'] ?? null;
        $toDate = $_GET['to_date'] ?? null;

        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT re.*, c.name AS customer_name, v1.id AS returned_vid, v1.name AS returned_variant_name, v1.product_code AS returned_product_code,
                       v2.id AS exchange_vid, v2.name AS exchange_variant_name, v2.product_code AS exchange_product_code,
                       con.name AS concern_name, con.code AS concern_code,
                       COALESCE(pr.refund_amount, 0) AS resolved_refund_amount,
                       COALESCE(pr.extra_charge, 0) AS resolved_extra_charge
                FROM returns_exchanges re
                JOIN customers c ON re.customer_id = c.id
                JOIN variants v1 ON re.returned_variant_id = v1.id
                LEFT JOIN variants v2 ON re.exchange_variant_id = v2.id
                LEFT JOIN production_returns pr ON pr.return_no = re.return_no AND pr.concern_id = re.concern_id
                LEFT JOIN concerns con ON re.concern_id = con.id";
        $params = [];
        $where = [];
        if ($cid) {
            $where[] = "re.concern_id = ?";
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = "DATE(re.created_at) BETWEEN ? AND ?";
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        \App\Services\ExportService::applySearchFilter($where, $params, ['re.return_no', 'c.name', 'v1.name', 'v1.product_code', 'v2.name', 'v2.product_code', 're.reason']);
        \App\Services\ExportService::applyExactFilter($where, $params, 'type', 're.type');
        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY re.id DESC";
        $returns = DB::fetchAll($sql, $params);

        $headers = [
            'Return No', 'Date', 'Customer Name', 'Type', 'Returned Product Code', 'Returned Item', 
            'Return Qty', 'Exchange Product Code', 'Exchange Item', 'Exchange Qty', 'Refund (₹)', 'Extra Paid (₹)', 'Difference Amount (₹)', 'Reason', 'Concern'
        ];

        $rows = [];
        $totRetQty = 0; $totRefund = 0; $totExtra = 0;
        foreach ($returns as $r) {
            $rqty = (float)$r['returned_qty'];
            $eqty = (float)($r['exchange_qty'] ?? 0);
            $ref = (float)($r['resolved_refund_amount'] ?? $r['refund_amount'] ?? 0);
            $extra = (float)($r['resolved_extra_charge'] ?? 0);
            $diff = $extra - $ref;
            $totRetQty += $rqty; $totRefund += $ref; $totExtra += $extra;

            $retCode = trim((string)($r['returned_product_code'] ?? ''));
            $retVid = (int)($r['returned_vid'] ?? $r['returned_variant_id'] ?? 0);
            if ($retVid > 0 && ($retCode === '' || preg_match('/^\d+$/', $retCode))) {
                $retCode = QrService::formatBrandVariantCode($retVid) ?: $retCode;
            }
            $exCode = trim((string)($r['exchange_product_code'] ?? ''));
            $exVid = (int)($r['exchange_vid'] ?? $r['exchange_variant_id'] ?? 0);
            if ($exVid > 0 && ($exCode === '' || preg_match('/^\d+$/', $exCode))) {
                $exCode = QrService::formatBrandVariantCode($exVid) ?: $exCode;
            }

            $dispRqty = ($rqty == (int)$rqty) ? (int)$rqty : round($rqty, 2);
            $dispEqty = ($eqty == (int)$eqty) ? (int)$eqty : round($eqty, 2);
            $diffLabel = $diff > 0
                ? ('+₹' . number_format($diff, 2) . ' (Extra Paid)')
                : ($diff < 0 ? ('-₹' . number_format(abs($diff), 2) . ' (Refund)') : '₹0.00');

            $rows[] = [
                $r['return_no'],
                date('d M Y', strtotime($r['created_at'])),
                $r['customer_name'],
                strtoupper($r['type']),
                $retCode ?: '-',
                $r['returned_variant_name'],
                $dispRqty,
                $exCode ?: '-',
                $r['exchange_variant_name'] ?: '-',
                $dispEqty,
                '₹' . number_format($ref, 2),
                '₹' . number_format($extra, 2),
                $diffLabel,
                $r['reason'] ?: '-',
                $r['concern_name'] ?? 'Consolidated'
            ];
        }

        $dispTotRetQty = ($totRetQty == (int)$totRetQty) ? (int)$totRetQty : round($totRetQty, 2);
        $totDiff = $totExtra - $totRefund;
        $totDiffLabel = $totDiff > 0
            ? ('+₹' . number_format($totDiff, 2))
            : ($totDiff < 0 ? ('-₹' . number_format(abs($totDiff), 2)) : '₹0.00');
        $totals = ['Total Records: ' . count($returns), '', '', '', '', '', $dispTotRetQty, '', '', '', '₹' . number_format($totRefund, 2), '₹' . number_format($totExtra, 2), $totDiffLabel, '', ''];
        $metadata = [
            'Report Title' => 'Customer Returns & Replacement Exchange Register',
            'Scope / Period' => $dateScope['label'],
            'Generated At' => date('d M Y, h:i A'),
            'Total Transactions' => count($returns),
            'Total Returned Units' => (string)$dispTotRetQty,
            'Total Refunds' => '₹' . number_format($totRefund, 2),
            'Total Extra Paid' => '₹' . number_format($totExtra, 2),
            'Net Difference' => $totDiffLabel
        ];

        $filename = 'returns_exchanges_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Returns & Exchanges Register Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Returns & Exchanges Register Report', $metadata, $headers, $rows, $totals);
        }
    }
}
