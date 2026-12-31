<?php
// app/controllers/PurchaseController.php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\ModuleGuard;
use App\Services\AuditLog;
use App\Services\CloudinaryService;
use App\Services\ExportService;
use App\Services\NumberSeries;
use App\Services\PurchaseBillSourceService;
use App\Services\PurchaseDamageService;
use App\Services\PurchaseStockItemOverrideService;
use App\Services\RollRegistryService;
use App\Services\StockService;
use Exception;

class PurchaseController extends Controller
{
    private static bool $hsnMasterSchemaEnsured = false;

    private function ensureHsnMasterSchema(): void
    {
        if (self::$hsnMasterSchemaEnsured || \App\Core\SchemaGuard::isReady('hsn_master_schema')) {
            self::$hsnMasterSchemaEnsured = true;
            return;
        }

        $columns = array_column(DB::fetchAll('DESCRIBE `hsn_masters`'), 'Field');
        $requiredColumns = ['code_type', 'category', 'rate_note', 'is_active'];
        if (array_diff($requiredColumns, $columns)) {
            require_once dirname(__DIR__, 2) . '/database/hsn_gst_master.php';
            \ensureHsnGstMaster();
        }

        self::$hsnMasterSchemaEnsured = true;
        \App\Core\SchemaGuard::markReady('hsn_master_schema');
    }

    private function getBillAttachmentPaths(array $bill): array
    {
        $paths = json_decode((string) ($bill['attachment_paths'] ?? ''), true);
        if (!is_array($paths)) {
            $paths = [];
        }

        $paths = array_values(array_filter($paths, static function ($path): bool {
            return is_string($path) && trim($path) !== '';
        }));

        if (empty($paths) && !empty($bill['attachment_path'])) {
            $paths[] = (string) $bill['attachment_path'];
        }

        return array_values(array_unique($paths));
    }

    private function uploadBillAttachments(array $existingPaths = []): array
    {
        $files = $_FILES['attachments'] ?? null;
        if (!is_array($files) || !isset($files['name'])) {
            $legacyFile = $_FILES['attachment'] ?? null;
            if (!is_array($legacyFile) || empty($legacyFile['name'])) {
                return $existingPaths;
            }

            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
                $files[$key] = [$legacyFile[$key] ?? null];
            }
        } elseif (!is_array($files['name'])) {
            foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
                $files[$key] = [$files[$key] ?? null];
            }
        }

        $allowedImageMimes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/avif',
            'image/heif',
            'image/heic',
        ];
        $extensionsToMimeTypes = [
            'jpg' => $allowedImageMimes,
            'jpeg' => $allowedImageMimes,
            'png' => $allowedImageMimes,
            'webp' => $allowedImageMimes,
            'avif' => array_merge($allowedImageMimes, ['application/octet-stream']),
            'pdf' => ['application/pdf', 'application/x-pdf'],
        ];
        $filesToUpload = [];

        foreach ($files['name'] as $index => $originalName) {
            $error = (int) ($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK) {
                throw new \RuntimeException('An attachment could not be uploaded. Please check the file size and try again.');
            }

            $tmpPath = (string) ($files['tmp_name'][$index] ?? '');
            $size = (int) ($files['size'][$index] ?? 0);
            if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
                throw new \RuntimeException('An attachment could not be read. Please choose the file again.');
            }
            if ($size <= 0 || $size > 5 * 1024 * 1024) {
                throw new \RuntimeException('Each attachment must be no larger than 5 MB.');
            }

            $extension = strtolower(pathinfo((string) $originalName, PATHINFO_EXTENSION));
            $mimeType = mime_content_type($tmpPath);
            if (
                !isset($extensionsToMimeTypes[$extension]) ||
                !in_array($mimeType, $extensionsToMimeTypes[$extension], true)
            ) {
                throw new \RuntimeException("Attachment '{$originalName}' must be a JPG, PNG, WEBP, AVIF, or PDF file.");
            }

            $filesToUpload[] = [
                'tmp_name' => $tmpPath,
                'name' => (string) $originalName,
            ];
        }

        if (empty($filesToUpload)) {
            return $existingPaths;
        }

        $storedPaths = CloudinaryService::saveUploadedFilesBatch($filesToUpload, 'bills', ['jpg', 'jpeg', 'png', 'webp', 'avif', 'pdf']);
        foreach ($filesToUpload as $index => $file) {
            $storedPath = $storedPaths[$index] ?? null;
            if (empty($storedPath)) {
                throw new \RuntimeException('An attachment could not be stored. The purchase bill was not saved.');
            }
            $existingPaths[] = $storedPath;
        }

        return array_values(array_unique($existingPaths));
    }

    public function storeSupplierAjax(): void
    {
        $this->validateCsrf();

        $cid = Auth::concernId() ?: (int) ($_POST['concern_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $company = trim((string) ($_POST['company_name'] ?? ''));
        $phone = preg_replace('/\D/', '', trim((string) ($_POST['phone'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));
        $gstin = strtoupper(trim((string) ($_POST['gstin'] ?? '')));
        $address = trim((string) ($_POST['address'] ?? ''));
        $district = trim((string) ($_POST['district'] ?? ''));
        $state = trim((string) ($_POST['state'] ?? ''));

        if (!$cid) {
            $cid = (int) (DB::fetchValue('SELECT id FROM concerns ORDER BY id ASC LIMIT 1') ?: 0);
        }

        $errors = [];
        if (!$cid || !DB::fetchValue('SELECT id FROM concerns WHERE id = ?', [$cid])) {
            $errors[] = 'Select a valid concern.';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors[] = 'Contact person name must be between 2 and 150 characters.';
        }
        if (mb_strlen($company) < 2 || mb_strlen($company) > 150) {
            $errors[] = 'Company or mill name must be between 2 and 150 characters.';
        }
        if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
            $errors[] = 'Enter a valid 10-digit Indian mobile number.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
            $errors[] = 'Enter a valid 15-character GSTIN.';
        }
        if (mb_strlen($address) < 3) {
            $errors[] = 'Address must contain at least 3 characters.';
        }
        if (mb_strlen($district) < 2 || mb_strlen($state) < 2) {
            $errors[] = 'Enter a valid district and state.';
        }
        if (!$errors && DB::fetchValue('SELECT id FROM suppliers WHERE phone = ? LIMIT 1', [$phone])) {
            $errors[] = 'A supplier with this phone number is already registered.';
        }
        if (!$errors && $gstin !== '' && DB::fetchValue('SELECT id FROM suppliers WHERE gstin = ? LIMIT 1', [$gstin])) {
            $errors[] = 'A supplier with this GSTIN is already registered.';
        }
        if ($errors) {
            $this->renderJson(['success' => false, 'message' => implode(' ', $errors)], 422);
            return;
        }

        $code = 'SUP-' . str_pad((string) ((int) DB::fetchValue('SELECT COUNT(*) FROM suppliers') + 1), 3, '0', STR_PAD_LEFT);
        DB::query(
            "INSERT INTO suppliers (concern_id, code, name, company_name, phone, email, gstin, address, city, district, state, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [$cid, $code, $name, $company, $phone, $email !== '' ? $email : null, $gstin !== '' ? $gstin : null, $address, $district, $district, $state]
        );

        $this->renderJson([
            'success' => true,
            'supplier' => [
                'id' => (int) DB::lastInsertId(),
                'concern_id' => $cid,
                'code' => $code,
                'name' => $name,
                'company_name' => $company,
                'phone' => $phone,
                'email' => $email,
                'gstin' => $gstin,
                'address' => $address,
                'district' => $district,
                'state' => $state,
            ],
        ]);
    }

    public function updateSupplierAjax(): void
    {
        $this->validateCsrf();
        if (!Auth::isSuperAdmin() && !Auth::can('purchase_billing', 'edit') && !Auth::can('product_adding', 'edit')) {
            $this->renderJson(['success' => false, 'message' => 'You do not have permission to edit suppliers.'], 403);
            return;
        }

        $id = (int) ($_POST['supplier_id'] ?? 0);
        $existing = DB::fetch('SELECT * FROM suppliers WHERE id = ?', [$id]);

        if (!$existing) {
            $this->renderJson(['success' => false, 'message' => 'Supplier not found or access denied.'], 404);
            return;
        }

        $targetCid = (int) $existing['concern_id'];
        $name = trim((string) ($_POST['name'] ?? ''));
        $company = trim((string) ($_POST['company_name'] ?? ''));
        $phone = preg_replace('/\D/', '', trim((string) ($_POST['phone'] ?? '')));
        $email = trim((string) ($_POST['email'] ?? ''));
        $gstin = strtoupper(trim((string) ($_POST['gstin'] ?? '')));
        $address = trim((string) ($_POST['address'] ?? ''));
        $district = trim((string) ($_POST['district'] ?? ''));
        $state = trim((string) ($_POST['state'] ?? ''));

        if (!$cid) {
            $cid = (int) (DB::fetchValue('SELECT id FROM concerns ORDER BY id ASC LIMIT 1') ?: 0);
        }

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors[] = 'Contact person name must be between 2 and 150 characters.';
        }
        if (mb_strlen($company) < 2 || mb_strlen($company) > 150) {
            $errors[] = 'Company or mill name must be between 2 and 150 characters.';
        }
        if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
            $errors[] = 'Enter a valid 10-digit Indian mobile number.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Za-z]{1}Z[0-9A-Za-z]{1}$/', $gstin)) {
            $errors[] = 'Enter a valid 15-character GSTIN.';
        }
        if (mb_strlen($address) < 3) {
            $errors[] = 'Address must contain at least 3 characters.';
        }
        if (mb_strlen($district) < 2 || mb_strlen($state) < 2) {
            $errors[] = 'Enter a valid district and state.';
        }
        if (!$errors && DB::fetchValue('SELECT id FROM suppliers WHERE phone = ? AND id != ? LIMIT 1', [$phone, $id])) {
            $errors[] = 'A supplier with this phone number is already registered.';
        }
        if (!$errors && $gstin !== '' && DB::fetchValue('SELECT id FROM suppliers WHERE gstin = ? AND id != ? LIMIT 1', [$gstin, $id])) {
            $errors[] = 'A supplier with this GSTIN is already registered.';
        }
        if ($errors) {
            $this->renderJson(['success' => false, 'message' => implode(' ', $errors)], 422);
            return;
        }

        DB::query(
            'UPDATE suppliers SET name = ?, company_name = ?, phone = ?, email = ?, gstin = ?, address = ?, city = ?, district = ?, state = ? WHERE id = ?',
            [$name, $company, $phone, $email !== '' ? $email : null, $gstin !== '' ? $gstin : null, $address, $district, $district, $state, $id]
        );

        $this->renderJson([
            'success' => true,
            'supplier' => [
                'id' => $id,
                'concern_id' => $targetCid,
                'code' => $existing['code'],
                'name' => $name,
                'company_name' => $company,
                'phone' => $phone,
                'email' => $email,
                'gstin' => $gstin,
                'address' => $address,
                'district' => $district,
                'state' => $state,
            ],
        ]);
    }

    public function deleteSupplierAjax(): void
    {
        $this->validateCsrf();
        if (!Auth::isSuperAdmin() && !Auth::can('purchase_billing', 'delete') && !Auth::can('product_adding', 'delete')) {
            $this->renderJson(['success' => false, 'message' => 'You do not have permission to delete suppliers.'], 403);
            return;
        }

        $id = (int) ($_POST['supplier_id'] ?? 0);
        $supplier = DB::fetch('SELECT * FROM suppliers WHERE id = ?', [$id]);

        if (!$supplier) {
            $this->renderJson(['success' => false, 'message' => 'Supplier not found or access denied.'], 404);
            return;
        }

        $hasBills = (int) DB::fetchValue('SELECT COUNT(*) FROM purchase_bills WHERE supplier_id = ?', [$id]);
        if ($hasBills > 0) {
            DB::query("UPDATE suppliers SET status = 'inactive' WHERE id = ?", [$id]);
            $this->renderJson([
                'success' => true,
                'deactivated' => true,
                'message' => "Supplier '{$supplier['name']}' has {$hasBills} purchase bills and was marked inactive.",
            ]);
            return;
        }

        DB::query('DELETE FROM suppliers WHERE id = ?', [$id]);
        $this->renderJson([
            'success' => true,
            'deactivated' => false,
            'message' => "Supplier '{$supplier['name']}' deleted successfully.",
        ]);
    }

    public function exportBills(): void
    {
        ModuleGuard::enforce('purchase_billing', 'view');

        $cid = Auth::exportConcernId();
        $format = strtolower(trim((string) ($_GET['format'] ?? 'excel')));
        $period = is_scalar($_GET['period'] ?? null) ? (string) $_GET['period'] : 'all';
        $singleDate = is_scalar($_GET['single_date'] ?? null) ? (string) $_GET['single_date'] : null;
        $fromDate = is_scalar($_GET['from_date'] ?? null) ? (string) $_GET['from_date'] : null;
        $toDate = is_scalar($_GET['to_date'] ?? null) ? (string) $_GET['to_date'] : null;
        $dateScope = ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT pb.*, s.name AS supplier_name, s.company_name AS supplier_company, s.phone AS supplier_phone, con.name AS concern_name, con.code AS concern_code,
                       (SELECT COUNT(*) FROM purchase_bill_items pbi WHERE pbi.purchase_bill_id = pb.id) AS items_count,
                       (SELECT COALESCE(SUM(pbi.qty), 0) FROM purchase_bill_items pbi WHERE pbi.purchase_bill_id = pb.id) AS total_qty,
                       CASE
                           WHEN pb.inward_status = 'completed' THEN 'completed'
                           WHEN EXISTS (
                               SELECT 1 FROM purchase_bill_items pbi_inw
                               WHERE pbi_inw.purchase_bill_id = pb.id AND pbi_inw.inward_status = 'completed'
                           ) THEN 'completed'
                           WHEN TRIM(COALESCE(pb.supplier_invoice_no, '')) != '' AND EXISTS (
                               SELECT 1 FROM purchase_bills pa_pb
                               JOIN purchase_bill_items pa_pbi ON pa_pbi.purchase_bill_id = pa_pb.id
                               WHERE pa_pb.concern_id = pb.concern_id
                                 AND COALESCE(pa_pb.supplier_id, 0) = COALESCE(pb.supplier_id, 0)
                                 AND LOWER(TRIM(COALESCE(pa_pb.supplier_invoice_no, ''))) = LOWER(TRIM(pb.supplier_invoice_no))
                                 AND pa_pb.source_module = 'product_adding'
                                 AND (pa_pb.inward_status = 'completed' OR pa_pbi.inward_status = 'completed')
                           ) THEN 'completed'
                           ELSE COALESCE(NULLIF(pb.inward_status, ''), 'pending')
                       END AS resolved_inward_status
                FROM purchase_bills pb
                JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN concerns con ON pb.concern_id = con.id";
        $where = ["COALESCE(NULLIF(pb.source_module, ''), 'purchase_billing') = 'purchase_billing'"];
        $params = [];
        if ($cid) {
            $where[] = 'pb.concern_id = ?';
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = 'DATE(pb.bill_date) BETWEEN ? AND ?';
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        ExportService::applySearchFilter($where, $params, ['pb.bill_no', 'pb.supplier_invoice_no', 's.name']);
        ExportService::applyExactFilter($where, $params, 'supplier_id', 'pb.supplier_id', true);
        ExportService::applyExactFilter($where, $params, 'payment_status', 'pb.payment_status');
        ExportService::applyExactFilter($where, $params, 'inward_status', 'pb.inward_status');
        $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY pb.id DESC';
        $bills = DB::fetchAll($sql, $params);
        $bills = PurchaseBillSourceService::attachInvoiceSyncStatus($bills, $cid ?: null);

        $headers = [
            'Bill No.', 'Invoice No.', 'Date', 'Supplier', 'Items Count', 'Total Qty',
            'Taxable (INR)', 'Tax (INR)', 'Net Amount (INR)', 'Paid (INR)', 'Balance Due (INR)',
            'Payment Method', 'Payment Status', 'Inward Status', 'Sync Status', 'Concern'
        ];

        $rows = [];
        $sumItems = 0;
        $sumQty = 0;
        $sumTaxable = 0;
        $sumTax = 0;
        $sumNet = 0;
        $sumPaid = 0;
        $sumDue = 0;
        foreach ($bills as $b) {
            $itemsCnt = (int) ($b['items_count'] ?? 0);
            $totQty = (int) round((float) ($b['total_qty'] ?? 0));
            $taxable = (float) ($b['total_amount'] ?? 0);
            $taxAmt = (float) ($b['tax_amount'] ?? 0);
            $net = (float) ($b['net_amount'] ?? 0);
            $paid = (float) ($b['paid_amount'] ?? 0);
            $due = max(0.0, $net - $paid);

            $sumItems += $itemsCnt;
            $sumQty += $totQty;
            $sumTaxable += $taxable;
            $sumTax += $taxAmt;
            $sumNet += $net;
            $sumPaid += $paid;
            $sumDue += $due;

            $rows[] = [
                $b['bill_no'],
                $b['supplier_invoice_no'] ?: '-',
                $b['bill_date'] ? date('d M Y', strtotime($b['bill_date'])) : '-',
                $b['supplier_name'],
                $itemsCnt,
                $totQty,
                number_format($taxable, 2),
                number_format($taxAmt, 2),
                number_format($net, 2),
                number_format($paid, 2),
                number_format($due, 2),
                ucfirst(str_replace('_', ' ', (string) ($b['payment_method'] ?? 'credit'))),
                strtoupper($b['payment_status'] ?? 'PENDING'),
                strtoupper($b['resolved_inward_status'] ?? $b['inward_status'] ?? 'PENDING'),
                $b['sync_label'] ?? '-',
                $b['concern_name'] ?? 'Consolidated'
            ];
        }

        $totals = ['Total Bills: ' . count($bills), '', '', '', $sumItems, $sumQty, number_format($sumTaxable, 2), number_format($sumTax, 2), number_format($sumNet, 2), number_format($sumPaid, 2), number_format($sumDue, 2), '', '', '', '', ''];

        $metadata = [
            'Report Title' => 'Purchase Invoices Register Report',
            'Generated At' => date('d M Y, h:i A'),
            'Total Bills' => count($bills),
            'Date Filter' => $dateScope['label'] ?? 'All Time',
            'Concern' => $cid ? ($bills[0]['concern_name'] ?? 'Concern #' . $cid) : 'All Concerns'
        ];

        $filename = 'purchase_invoices_' . date('Ymd_His');

        if ($format === 'pdf') {
            ExportService::renderPdfView('Purchase Invoices Register Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            ExportService::downloadExcel($filename, 'Purchase Invoices Register Report', $metadata, $headers, $rows, $totals);
        }
    }

    // 2. PURCHASE BILLING
    public function billing(): void
    {
        PurchaseBillSourceService::ensureSchema();
        $cid = Auth::concernId();

        $sql = "SELECT pb.*, s.name AS supplier_name, s.company_name AS supplier_company, s.phone AS supplier_phone, con.name AS concern_name, con.code AS concern_code,
                       (SELECT COUNT(*) FROM purchase_bill_items pbi WHERE pbi.purchase_bill_id = pb.id) AS items_count,
                       COALESCE((SELECT SUM(pbi.qty) FROM purchase_bill_items pbi WHERE pbi.purchase_bill_id = pb.id), 0) AS total_qty,
                       (SELECT GROUP_CONCAT(DISTINCT pbi.section_type ORDER BY pbi.section_type SEPARATOR ',') 
                        FROM purchase_bill_items pbi 
                        WHERE pbi.purchase_bill_id = pb.id) AS bill_types
                FROM purchase_bills pb
                LEFT JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN concerns con ON pb.concern_id = con.id";
        $where = [
            "(COALESCE(NULLIF(pb.source_module, ''), 'purchase_billing') = 'purchase_billing'
              OR (pb.source_module = 'product_adding'
                  AND NOT EXISTS (
                      SELECT 1 FROM purchase_bills pb2
                      WHERE pb2.concern_id = pb.concern_id
                        AND COALESCE(pb2.supplier_id, 0) = COALESCE(pb.supplier_id, 0)
                        AND LOWER(TRIM(COALESCE(pb2.supplier_invoice_no, ''))) = LOWER(TRIM(COALESCE(pb.supplier_invoice_no, '')))
                        AND COALESCE(NULLIF(pb2.source_module, ''), 'purchase_billing') = 'purchase_billing'
                  )))"
        ];
        $params = [];
        if ($cid) {
            $where[] = 'pb.concern_id = ?';
            $params[] = $cid;
        }
        $sql .= ' WHERE ' . implode(' AND ', $where) . ' ORDER BY pb.id DESC';
        $bills = PurchaseBillSourceService::attachInvoiceSyncStatus(DB::fetchAll($sql, $params), $cid);
        foreach ($bills as &$billRow) {
            $billRow['is_cross_module_pending'] = (($billRow['source_module'] ?? 'purchase_billing') === 'product_adding');
        }
        unset($billRow);

        if ($cid) {
            $suppliers = DB::fetchAll("SELECT id, name, company_name FROM suppliers WHERE status = 'active' ORDER BY name ASC");
            $variants = DB::fetchAll("SELECT id, product_code, name, price, size FROM variants WHERE concern_id = ? AND status = 'active'", [$cid]);
        } else {
            $suppliers = DB::fetchAll("SELECT id, name, company_name FROM suppliers WHERE status = 'active'");
            $variants = DB::fetchAll("SELECT id, product_code, name, price, size FROM variants WHERE status = 'active'");
        }

        $this->render('concern/purchase_billing', [
            'pageTitle' => 'Purchase Billing (Invoices)',
            'currentModule' => 'purchase_billing',
            'bills' => $bills,
            'suppliers' => $suppliers,
            'variants' => $variants,
            'selectedCid' => $cid,
        ]);
    }

    public function createBill(): void
    {
        $this->ensureHsnMasterSchema();
        $cid = Auth::concernId();

        $suppliers = DB::fetchAll("SELECT id, concern_id, code, name, company_name, phone, email, gstin, address, district, state FROM suppliers WHERE status = 'active' ORDER BY name ASC");
        $variants = [];
        $hsnList = DB::fetchAll("SELECT code_type, hsn_code, description, category, gst_rate, rate_note FROM hsn_masters WHERE is_active = 1 AND code_type = 'HSN' ORDER BY hsn_code ASC");

        $allConcerns = [];
        if (Auth::isSuperAdmin()) {
            $allConcerns = DB::fetchAll('SELECT id, name, code FROM concerns ORDER BY id ASC');
        }

        $targetCid = $cid ?: 1;
        $savedRollSpecs = RollRegistryService::getSavedSpecs($targetCid);
        $savedColors = RollRegistryService::getSavedColors($targetCid);
        $savedDesigns = RollRegistryService::getSavedDesigns($targetCid);

        $draftPrefill = null;
        $validationDraft = null;
        if (!empty($_SESSION['_qty_mismatch_pending']) && empty($_SESSION['_qty_mismatch_pending']['isProductAdding'])) {
            $draftPrefill = $_SESSION['_qty_mismatch_pending'];
            unset($_SESSION['_qty_mismatch_pending']);
            $_SESSION['_qty_mismatch_confirm_payload'] = [
                'post' => $draftPrefill['post'] ?? [],
                'attachmentPaths' => $draftPrefill['attachmentPaths'] ?? [],
            ];
        }
        if (!$draftPrefill && isset($_SESSION['_purchase_validation_pending'])) {
            $pending = $_SESSION['_purchase_validation_pending'];
            unset($_SESSION['_purchase_validation_pending']);
            if (is_array($pending) && ($pending['module'] ?? '') === 'purchase_billing') {
                $validationDraft = $pending;
            }
        }

        $headerPrefillBill = null;
        $headerPrefillItems = [];
        $isHeaderPrefill = false;
        if (!$draftPrefill && !$validationDraft && !empty($_GET['prefill_bill_id'])) {
            $prefillId = (int)$_GET['prefill_bill_id'];
            $hbSql = "SELECT * FROM purchase_bills WHERE id = ?";
            $hbParams = [$prefillId];
            if ($cid) {
                $hbSql .= " AND concern_id = ?";
                $hbParams[] = $cid;
            }
            $headerPrefillBill = DB::fetch($hbSql, $hbParams) ?: null;
            if ($headerPrefillBill) {
                $isHeaderPrefill = true;
                $firstTaxRow = DB::fetch("SELECT tax_mode, gst_type FROM purchase_bill_items WHERE purchase_bill_id = ? ORDER BY id ASC LIMIT 1", [$prefillId]);
                if ($firstTaxRow) {
                    $headerPrefillItems[] = $firstTaxRow;
                }
            }
        }

        $this->render('concern/purchase_billing_create', [
            'pageTitle' => 'Record Production Purchase',
            'currentModule' => 'purchase_billing',
            'suppliers' => $suppliers,
            'variants' => $variants,
            'selectedCid' => $cid,
            'allConcerns' => $allConcerns,
            'hsnList' => $hsnList,
            'savedRollSpecs' => $savedRollSpecs,
            'savedColors' => $savedColors,
            'savedDesigns' => $savedDesigns,
            'quickSupplierSaveUrl' => \App\Core\Controller::url('/m/purchase_billing/suppliers/store'),
            'quickSupplierUpdateUrl' => \App\Core\Controller::url('/m/purchase_billing/suppliers/update'),
            'quickSupplierDeleteUrl' => \App\Core\Controller::url('/m/purchase_billing/suppliers/delete'),
            'allowQuickSupplier' => Auth::can('purchase_billing', 'add'),
            'invoiceCheckUrl' => \App\Core\Controller::url('/m/purchase_billing/check_invoice'),
            'rollPhotoLookupUrl' => \App\Core\Controller::url('/m/purchase_billing/roll_photo_lookup'),
            'bill' => $draftPrefill['bill'] ?? $validationDraft['bill'] ?? $headerPrefillBill,
            'existingItems' => $draftPrefill['items'] ?? $headerPrefillItems,
            'isDraftPrefill' => !empty($draftPrefill) || !empty($validationDraft),
            'isHeaderPrefill' => $isHeaderPrefill,
            'qtyMismatchModal' => !empty($draftPrefill) ? [
                'warning' => (string) ($draftPrefill['warning'] ?? ''),
                'confirmUrl' => \App\Core\Controller::url('/m/purchase_billing/confirm_mismatch'),
            ] : null,
        ]);
    }

    public function editBillFromProductAdding(): void
    {
        $_GET['product_adding_edit'] = '1';
        $this->editBill();
    }

    public function editBill(): void
    {
        $this->ensureHsnMasterSchema();
        $isProductAddingEdit = ($_GET['product_adding_edit'] ?? '') === '1';
        if ($isProductAddingEdit) {
            PurchaseBillSourceService::ensureSchema();
        }
        $cid = Auth::concernId();
        $id = (int) ($_GET['id'] ?? 0);

        $sql = 'SELECT pb.*, s.name AS supplier_name, s.company_name AS supplier_company,
                       pdq.damage_no AS exchange_damage_no
                FROM purchase_bills pb
                LEFT JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN purchase_damage_quarantine pdq ON pdq.id = pb.exchange_damage_id
                WHERE pb.id = ?';
        $params = [$id];
        if ($cid) {
            $sql .= ' AND pb.concern_id = ?';
            $params[] = $cid;
        }

        $bill = DB::fetch($sql, $params);
        if (
            !$bill ||
            ($isProductAddingEdit && !in_array($bill['source_module'] ?? '', ['purchase_billing', 'product_adding'], true))
        ) {
            $this->flash('error', 'Purchase Bill not found or access denied.');
            $this->redirect($isProductAddingEdit ? '/m/product_adding' : '/m/purchase_billing');
            return;
        }

        $items = DB::fetchAll(
            'SELECT pbi.*,
                    COALESCE(pbi.catalog_id, v.catalog_id) AS resolved_catalog_id,
                    v.name AS variant_name,
                    v.product_code AS variant_product_code,
                    v.size AS variant_size,
                    v.attributes AS variant_attributes,
                    COALESCE(v.category_id, c.category_id) AS resolved_category_id,
                    COALESCE(v.subcategory_id, c.subcategory_id) AS resolved_subcategory_id,
                    COALESCE(v.sub_sub_category_id, c.sub_sub_category_id) AS resolved_sub_sub_category_id,
                    v.cost_price AS variant_cost_price,
                    v.price AS variant_selling_price,
                    v.mrp AS variant_mrp,
                    v.weight AS variant_weight,
                    c.style_code AS catalog_style_code,
                    c.hierarchy_path AS catalog_hierarchy_path,
                    c.hsn_code AS catalog_hsn,
                    c.name AS catalog_name,
                    cat.name AS catalog_category_name,
                    sub.name AS catalog_subcategory_name,
                    ssub.name AS catalog_sub_subcategory_name
             FROM purchase_bill_items pbi
             LEFT JOIN variants v ON pbi.variant_id = v.id
             LEFT JOIN catalogs c ON COALESCE(pbi.catalog_id, v.catalog_id) = c.id
             LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, c.category_id)
             LEFT JOIN subcategories sub ON sub.id = COALESCE(v.subcategory_id, c.subcategory_id)
             LEFT JOIN sub_subcategories ssub ON ssub.id = COALESCE(v.sub_sub_category_id, c.sub_sub_category_id)
             WHERE pbi.purchase_bill_id = ?
             ORDER BY pbi.id ASC',
            [$id]
        );

        $suppliers = DB::fetchAll("SELECT id, concern_id, code, name, company_name, phone, email, gstin, address, district, state FROM suppliers WHERE status = 'active' ORDER BY name ASC");
        $variants = [];
        $hsnList = DB::fetchAll("SELECT code_type, hsn_code, description, category, gst_rate, rate_note FROM hsn_masters WHERE is_active = 1 AND code_type = 'HSN' ORDER BY hsn_code ASC");

        $allConcerns = [];
        if (Auth::isSuperAdmin()) {
            $allConcerns = DB::fetchAll('SELECT id, name, code FROM concerns ORDER BY id ASC');
        }

        $targetCid = $cid ?: (int) $bill['concern_id'];
        $savedRollSpecs = RollRegistryService::getSavedSpecs($targetCid);
        $savedColors = RollRegistryService::getSavedColors($targetCid);
        $savedDesigns = RollRegistryService::getSavedDesigns($targetCid);

        $categories = [];
        $subcategories = [];
        $subSubcategories = [];
        $productAttributes = [];
        if ($isProductAddingEdit) {
            $categories = DB::fetchAll("SELECT cat.id, cat.concern_id, cat.name, cat.default_hsn, cat.default_gst_rate, con.name AS concern_name, con.code AS concern_code FROM categories cat LEFT JOIN concerns con ON con.id = cat.concern_id WHERE cat.status = 'active' ORDER BY cat.name ASC");
            $subcategories = DB::fetchAll("SELECT sub.*, con.name AS concern_name, con.code AS concern_code FROM subcategories sub LEFT JOIN concerns con ON con.id = sub.concern_id WHERE sub.status = 'active' ORDER BY sub.name ASC");
            $subSubcategories = DB::fetchAll("SELECT ssub.*, con.name AS concern_name, con.code AS concern_code FROM sub_subcategories ssub LEFT JOIN concerns con ON con.id = ssub.concern_id WHERE ssub.status = 'active' ORDER BY ssub.name ASC");
            $productAttributes = DB::fetchAll(
                'SELECT concern_id, category_id, subcategory_id, sub_sub_category_id, attribute_type, attribute_value FROM product_attributes ORDER BY attribute_type, sort_order'
            );
        }

        $this->render('concern/purchase_billing_create', [
            'pageTitle' => ($isProductAddingEdit ? 'Edit Product Adding Bill: #' : 'Edit Purchase Bill: #') . $bill['bill_no'],
            'pageHeading' => ($isProductAddingEdit ? 'Edit Product Adding Bill: #' : 'Edit Purchase Bill: #') . $bill['bill_no'],
            'pageDescription' => $isProductAddingEdit
                ? 'Update the bill using the Product Adding fields before adding it to stock.'
                : 'Update fabric rolls, garment supplies/accessories and finished goods for this bill.',
            'currentModule' => $isProductAddingEdit ? 'product_adding' : 'purchase_billing',
            'suppliers' => $suppliers,
            'variants' => $variants,
            'selectedCid' => $cid,
            'allConcerns' => $allConcerns,
            'categories' => $categories,
            'subcategories' => $subcategories,
            'subSubcategories' => $subSubcategories,
            'productAttributes' => $productAttributes,
            'variantAttributesByHierarchy' => $isProductAddingEdit ? \App\Services\VariantService::getVariantAttributesByHierarchy() : ['bySubSubcategory' => [], 'byCategory' => []],
            'hsnList' => $hsnList,
            'bill' => $bill,
            'existingItems' => $items,
            'savedRollSpecs' => $savedRollSpecs,
            'savedColors' => $savedColors,
            'savedDesigns' => $savedDesigns,
            'formAction' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/update_purchase_bill' : '/m/purchase_billing/update'),
            'hsnSaveUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/save_hsn' : '/m/purchase_billing/save_hsn'),
            'rollSpecSaveUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/save_roll_spec' : '/m/purchase_billing/save_roll_spec'),
            'rollPhotoLookupUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/roll_photo_lookup' : '/m/purchase_billing/roll_photo_lookup'),
            'quickCategorySaveUrl' => $isProductAddingEdit ? \App\Core\Controller::url('/m/product_adding/categories/store') : '',
            'quickAttributeSaveUrl' => $isProductAddingEdit ? \App\Core\Controller::url('/m/product_adding/attributes/store') : '',
            'backUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding' : '/m/purchase_billing'),
            'backLabel' => $isProductAddingEdit ? 'Back to Product Adding' : 'Back to Purchases',
            'submitLabel' => $isProductAddingEdit ? 'Update Existing Invoice' : 'Update Purchase Bill',
            'productAddingEdit' => $isProductAddingEdit,
            'quickSupplierSaveUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/suppliers/store' : '/m/purchase_billing/suppliers/store'),
            'quickSupplierUpdateUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/suppliers/update' : '/m/purchase_billing/suppliers/update'),
            'quickSupplierDeleteUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/suppliers/delete' : '/m/purchase_billing/suppliers/delete'),
            'allowQuickSupplier' => Auth::can($isProductAddingEdit ? 'product_adding' : 'purchase_billing', 'add'),
            'invoiceCheckUrl' => \App\Core\Controller::url($isProductAddingEdit ? '/m/product_adding/check_invoice' : '/m/purchase_billing/check_invoice'),
        ]);
    }

    public function saveHsnAjax(): void
    {
        $this->ensureHsnMasterSchema();
        header('Content-Type: application/json; charset=utf-8');
        $cid = Auth::concernId() ?: ((int) ($_POST['concern_id'] ?? 0) ?: null);
        $code = strtoupper(trim($_POST['hsn_code'] ?? ''));
        $codeType = 'HSN';
        $desc = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $rateNote = trim($_POST['rate_note'] ?? '');
        $rateInput = trim((string) ($_POST['gst_rate'] ?? ''));
        $rate = $rateInput === '' ? null : (is_numeric($rateInput) ? (float) $rateInput : -1.0);

        if (!preg_match('/^\d{4}(?:\d{2}){0,2}$/', $code) || strlen($desc) > 255 || strlen($category) > 100 || strlen($rateNote) > 500 || ($rate === null || !is_finite($rate) || $rate < 0 || $rate > 100)) {
            $this->renderJson(['success' => false, 'message' => 'Use a valid 4-, 6-, or 8-digit HSN code and GST percentage from 0 to 100.']);
            return;
        }

        try {
            $existing = DB::fetch(
                'SELECT id, concern_id, code_type, hsn_code, description, category, gst_rate, rate_note
                 FROM hsn_masters
                 WHERE is_active = 1 AND code_type = ? AND hsn_code = ?
                 ORDER BY concern_id IS NULL DESC, concern_id ASC LIMIT 1',
                [$codeType, $code]
            );

            if ($existing) {
                $this->renderJson([
                    'success' => false,
                    'duplicate' => true,
                    'message' => "HSN code '{$code}' already exists in HSN Master.",
                ]);
                return;
            }

            DB::query(
                'INSERT INTO hsn_masters (concern_id, code_type, hsn_code, description, category, gst_rate, rate_note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                [$cid, $codeType, $code, $desc, $category, $rate, $rateNote]
            );
            $saved = [
                'code_type' => $codeType,
                'hsn_code' => $code,
                'description' => $desc,
                'category' => $category,
                'gst_rate' => $rate,
                'rate_note' => $rateNote,
            ];

            $this->renderJson([
                'success' => true,
                'code_type' => $saved['code_type'],
                'hsn_code' => $saved['hsn_code'],
                'description' => $saved['description'],
                'category' => $saved['category'],
                'gst_rate' => $saved['gst_rate'],
                'rate_note' => $saved['rate_note'],
                'label' => $saved['hsn_code'] . ($saved['description'] ? ' - ' . $saved['description'] : '')
            ]);
        } catch (\Exception $e) {
            $this->renderJson(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function lookupRollPhotoAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $cid = Auth::concernId() ?: (int)($_GET['concern_id'] ?? 0);
        $color = trim((string)($_GET['color'] ?? ''));
        $pattern = trim((string)($_GET['pattern'] ?? ''));
        $qty = round((float)($_GET['qty'] ?? 0), 2);
        $weight = round((float)($_GET['weight'] ?? 0), 2);

        if ($color === '' || $pattern === '' || $qty <= 0 || $weight <= 0) {
            echo json_encode(['success' => true, 'found' => false]);
            exit;
        }

        $sql = "SELECT pbi.photo_path
                FROM purchase_bill_items pbi
                WHERE pbi.section_type = 'rolls'
                  AND pbi.photo_path IS NOT NULL
                  AND TRIM(pbi.photo_path) != ''
                  AND UPPER(TRIM(COALESCE(pbi.color, ''))) = UPPER(TRIM(?))
                  AND UPPER(TRIM(COALESCE(pbi.pattern, ''))) = UPPER(TRIM(?))
                  AND ABS(COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0) - ?) < 0.01
                  AND ABS(COALESCE(pbi.net_weight, pbi.gross_weight, 0) - ?) < 0.01";
        $params = [$color, $pattern, $qty, $weight];
        if ($cid > 0) {
            $sql .= ' AND pbi.concern_id = ?';
            $params[] = $cid;
        }
        $sql .= ' ORDER BY pbi.id DESC LIMIT 1';

        $photoPath = DB::fetchValue($sql, $params);
        if (!$photoPath) {
            echo json_encode(['success' => true, 'found' => false]);
            exit;
        }

        $photoPathStr = trim((string)$photoPath);
        $photoUrl = (str_starts_with($photoPathStr, 'http://') || str_starts_with($photoPathStr, 'https://'))
            ? $photoPathStr
            : \App\Core\Controller::url('/' . ltrim($photoPathStr, '/'));
        $parts = explode('/', $photoPathStr);
        $photoName = end($parts) ?: 'Previous Roll Photo';

        echo json_encode([
            'success' => true,
            'found' => true,
            'photo_path' => $photoPathStr,
            'photo_url' => $photoUrl,
            'photo_name' => $photoName,
        ]);
        exit;
    }

    private function resolveRollPhotoWithPreviousFallback(int $cid, string $color, string $pattern, int $qty, float $weight, ?string $currentPhoto, array &$billPhotos): ?string
    {
        $specKey = strtoupper(trim($color)) . '|' . strtoupper(trim($pattern)) . '|' . $qty . '|' . number_format($weight, 2, '.', '');
        if (!empty($currentPhoto)) {
            $billPhotos[$specKey] = $currentPhoto;
            return $currentPhoto;
        }
        if (!empty($billPhotos[$specKey])) {
            return $billPhotos[$specKey];
        }
        if ($color === '' || $pattern === '' || $qty <= 0 || $weight <= 0) {
            return null;
        }
        $prev = DB::fetchValue(
            "SELECT pbi.photo_path
             FROM purchase_bill_items pbi
             WHERE pbi.concern_id = ?
               AND pbi.section_type = 'rolls'
               AND pbi.photo_path IS NOT NULL AND TRIM(pbi.photo_path) != ''
               AND UPPER(TRIM(COALESCE(pbi.color, ''))) = UPPER(TRIM(?))
               AND UPPER(TRIM(COALESCE(pbi.pattern, ''))) = UPPER(TRIM(?))
               AND ABS(COALESCE(NULLIF(pbi.rq_qty, 0), pbi.qty, 0) - ?) < 0.01
               AND ABS(COALESCE(pbi.net_weight, pbi.gross_weight, 0) - ?) < 0.01
             ORDER BY pbi.id DESC LIMIT 1",
            [$cid, $color, $pattern, $qty, $weight]
        );
        if ($prev) {
            $billPhotos[$specKey] = trim((string)$prev);
            return $billPhotos[$specKey];
        }
        return null;
    }

    public function saveRollSpecAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $cid = Auth::concernId() ?: (int) ($_POST['concern_id'] ?? 1);

        $color = strtoupper(trim($_POST['color'] ?? ''));
        $designName = strtoupper(trim($_POST['design_name'] ?? ''));
        $unitPrice = isset($_POST['unit_price']) && $_POST['unit_price'] !== '' ? (float) $_POST['unit_price'] : 0.0;
        $hsnCode = trim($_POST['hsn_code'] ?? '');
        $initialQty = isset($_POST['qty']) && $_POST['qty'] !== '' ? (float) $_POST['qty'] : 0.0;
        $netWeight = isset($_POST['net_weight']) && $_POST['net_weight'] !== '' ? (float) $_POST['net_weight'] : 0.0;
        $supplierName = trim($_POST['supplier_name'] ?? '');

        if (empty($color) || empty($designName)) {
            echo json_encode(['success' => false, 'message' => 'Color / Shade and Design Name / Pattern are required.']);
            exit;
        }

        try {
            $res = RollRegistryService::createOrUpdateSpec(
                $cid,
                $color,
                $designName,
                $unitPrice,
                $hsnCode,
                $initialQty,
                $netWeight,
                $supplierName
            );
            echo json_encode($res);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function viewBill(): void
    {
        $cid = Auth::concernId();
        $id = (int) ($_GET['id'] ?? 0);

        $sql = 'SELECT pb.*, s.name AS supplier_name, s.company_name AS supplier_company, s.phone AS supplier_phone,
                       s.gstin AS supplier_gstin, s.district AS supplier_district, s.state AS supplier_state,
                       con.name AS concern_name, con.code AS concern_code, con.address AS concern_address,
                       con.gstin AS concern_gstin, con.phone AS concern_phone, con.email AS concern_email, con.logo AS concern_logo
                FROM purchase_bills pb
                JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN concerns con ON pb.concern_id = con.id
                WHERE pb.id = ?';
        $params = [$id];
        if ($cid) {
            $sql .= ' AND pb.concern_id = ?';
            $params[] = $cid;
        }

        $bill = DB::fetch($sql, $params);
        if (!$bill) {
            $this->flash('error', 'Purchase Bill not found.');
            $this->redirect('/m/purchase_billing');
            return;
        }

        $activeConcern = Auth::concern();
        if (empty($bill['concern_name']) && !empty($activeConcern['name'])) {
            $bill['concern_name'] = $activeConcern['name'];
            $bill['concern_code'] = $activeConcern['code'] ?? '';
            $bill['concern_address'] = $activeConcern['address'] ?? '';
            $bill['concern_gstin'] = $activeConcern['gstin'] ?? '';
            $bill['concern_phone'] = $activeConcern['phone'] ?? '';
            $bill['concern_email'] = $activeConcern['email'] ?? '';
            $bill['concern_logo'] = $bill['concern_logo'] ?: ($activeConcern['logo'] ?? '');
        }

        $itemSql = 'SELECT pbi.*,
                    v.product_code AS variant_product_code,
                    v.size AS variant_size,
                    v.attributes AS variant_attributes,
                    v.cost_price AS variant_cost_price,
                    v.price AS variant_selling_price,
                    v.mrp AS variant_mrp,
                    v.weight AS variant_weight,
                    c.style_code AS catalog_style_code,
                    c.hierarchy_path AS catalog_hierarchy_path,
                    c.hsn_code AS catalog_hsn,
                    c.name AS catalog_name,
                    cat_hsn.default_hsn AS category_default_hsn
             FROM purchase_bill_items pbi
             LEFT JOIN variants v ON pbi.variant_id = v.id
             LEFT JOIN catalogs c ON COALESCE(pbi.catalog_id, v.catalog_id) = c.id
             LEFT JOIN categories cat_hsn ON cat_hsn.id = COALESCE(v.category_id, c.category_id)
             WHERE pbi.purchase_bill_id = ?';
        $itemParams = [$id];
        if (!empty($bill['concern_id'])) {
            $itemSql .= ' AND (pbi.concern_id = ? OR pbi.concern_id IS NULL OR pbi.concern_id = 0)';
            $itemParams[] = (int) $bill['concern_id'];
        }
        $itemSql .= ' ORDER BY pbi.id ASC';

        $items = DB::fetchAll($itemSql, $itemParams);
        $items = \App\Services\PurchaseStockItemOverrideService::applyToItems($items, false);

        $isProductAddingBill = str_contains($_SERVER['REQUEST_URI'] ?? '', '/m/product_adding/view')
            || ($bill['source_module'] ?? 'purchase_billing') === 'product_adding';
        $this->render('concern/purchase_billing_view', [
            'pageTitle' => ($isProductAddingBill ? 'Product Adding Bill #' : 'Purchase Bill #') . $bill['bill_no'],
            'currentModule' => $isProductAddingBill ? 'product_adding' : 'purchase_billing',
            'bill' => $bill,
            'items' => $items,
        ]);
    }

    public function downloadItems(): void
    {
        $cid = Auth::concernId();
        $id = (int) ($_GET['id'] ?? 0);

        $sql = 'SELECT pb.*, s.name AS supplier_name, s.company_name AS supplier_company, s.phone AS supplier_phone,
                       s.gstin AS supplier_gstin, s.district AS supplier_district, s.state AS supplier_state,
                       con.name AS concern_name, con.code AS concern_code, con.address AS concern_address,
                       con.gstin AS concern_gstin, con.phone AS concern_phone, con.email AS concern_email, con.logo AS concern_logo
                FROM purchase_bills pb
                JOIN suppliers s ON pb.supplier_id = s.id
                LEFT JOIN concerns con ON pb.concern_id = con.id
                WHERE pb.id = ?';
        $params = [$id];
        if ($cid) {
            $sql .= ' AND pb.concern_id = ?';
            $params[] = $cid;
        }

        $bill = DB::fetch($sql, $params);
        if (!$bill) {
            $this->flash('error', 'Purchase Bill not found.');
            $this->redirect('/m/purchase_billing');
            return;
        }

        $activeConcern = Auth::concern();
        $concernName = !empty($bill['concern_name']) ? $bill['concern_name'] : ($activeConcern['name'] ?? 'GRM INVENTORY');
        $concernCode = !empty($bill['concern_code']) ? $bill['concern_code'] : ($activeConcern['code'] ?? '');
        $concernAddress = !empty($bill['concern_address']) ? $bill['concern_address'] : ($activeConcern['address'] ?? '');
        $concernGstin = !empty($bill['concern_gstin']) ? $bill['concern_gstin'] : ($activeConcern['gstin'] ?? '');
        $concernPhone = !empty($bill['concern_phone']) ? $bill['concern_phone'] : ($activeConcern['phone'] ?? '');
        $concernEmail = !empty($bill['concern_email']) ? $bill['concern_email'] : ($activeConcern['email'] ?? '');

        $itemSql = 'SELECT pbi.*,
                    v.product_code AS variant_product_code,
                    v.size AS variant_size,
                    v.attributes AS variant_attributes,
                    v.cost_price AS variant_cost_price,
                    v.price AS variant_selling_price,
                    v.mrp AS variant_mrp,
                    v.weight AS variant_weight,
                    c.style_code AS catalog_style_code,
                    c.hierarchy_path AS catalog_hierarchy_path,
                    c.hsn_code AS catalog_hsn,
                    c.name AS catalog_name,
                    cat_hsn.default_hsn AS category_default_hsn
             FROM purchase_bill_items pbi
             LEFT JOIN variants v ON pbi.variant_id = v.id
             LEFT JOIN catalogs c ON COALESCE(pbi.catalog_id, v.catalog_id) = c.id
             LEFT JOIN categories cat_hsn ON cat_hsn.id = COALESCE(v.category_id, c.category_id)
             WHERE pbi.purchase_bill_id = ?';
        $itemParams = [$id];
        if (!empty($bill['concern_id'])) {
            $itemSql .= ' AND (pbi.concern_id = ? OR pbi.concern_id IS NULL OR pbi.concern_id = 0)';
            $itemParams[] = (int) $bill['concern_id'];
        }
        $itemSql .= ' ORDER BY pbi.id ASC';

        $items = DB::fetchAll($itemSql, $itemParams);
        $items = \App\Services\PurchaseStockItemOverrideService::applyToItems($items, false);

        $cleanBillNo = preg_replace('/[^A-Za-z0-9_\-]/', '_', $bill['bill_no']);
        $cleanConcern = preg_replace('/[^A-Za-z0-9_\-]/', '_', $concernName);
        $filename = "Purchase_Items_{$cleanConcern}_{$cleanBillNo}_" . date('Ymd_His') . '.csv';

        // Send headers for CSV download
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // Add UTF-8 BOM so Excel opens it with proper encoding
        fwrite($out, "\u{FEFF}");

        // Bill Header Information with current concern and bill details
        fputcsv($out, [strtoupper($concernName) . ' - PURCHASE BILL ITEMS']);
        fputcsv($out, ['Concern / Unit', $concernName, 'Concern Code', $concernCode ?: '-']);
        if (!empty($concernAddress) || !empty($concernGstin) || !empty($concernPhone)) {
            fputcsv($out, ['Concern Address', $concernAddress ?: '-', 'Concern GSTIN', $concernGstin ?: '-']);
            fputcsv($out, ['Concern Phone', $concernPhone ?: '-', 'Concern Email', $concernEmail ?: '-']);
        }
        fputcsv($out, ['Bill No', $bill['bill_no'], 'Purchase Date', date('d-m-Y', strtotime($bill['bill_date']))]);
        fputcsv($out, ['Supplier Name', $bill['supplier_name'], 'Company', $bill['supplier_company'] ?: '-']);
        fputcsv($out, ['Supplier Invoice No', $bill['supplier_invoice_no'] ?: '-', 'Supplier GSTIN', $bill['supplier_gstin'] ?: '-']);
        fputcsv($out, ['Payment Status', ucfirst($bill['payment_status']), 'Payment Method', ucfirst(str_replace('_', ' ', $bill['payment_method'] ?? 'credit'))]);
        fputcsv($out, ['Inward Status', ucfirst($bill['inward_status']), 'Total Net Value (INR)', '₹' . \App\Core\MoneyFormatter::format($bill['net_amount'])]);
        fputcsv($out, []);  // Blank separator line

        $isProductAddingBill = (($bill['source_module'] ?? '') === 'product_adding');

        // Items Column Headers
        $itemCsvHeaders = $isProductAddingBill
            ? [
                'S.No',
                'Section / Category',
                'Product / Item Code',
                'Item / Product Name',
                'Color',
                'Size',
                'Weight',
                'HSN Code',
                'Quantity',
                'Unit',
                'Purchase Cost (INR)',
                'Selling Price (INR)',
                'MRP (INR)',
                'Tax Mode',
                'GST Type',
                'GST Rate (%)',
                'Taxable Base (INR)',
                'Tax Amount (INR)',
                'Total Value (INR)'
            ]
            : [
                '#',
                'Product Type',
                'Name',
                'HSN',
                'Qty',
                'Unit',
                'Unit Price (INR)',
                'Line Price (INR)',
                'Tax Mode',
                'GST Type',
                'GST Rate (%)',
                'Tax (INR)',
                'Total Value (INR)'
            ];
        fputcsv($out, $itemCsvHeaders);

        $secCounters = ['rolls' => 0, 'garment_other' => 0, 'finished_goods' => 0];
        $totalBase = 0.0;
        $totalTax = 0.0;
        $totalNet = 0.0;
        $totalQty = 0;

        foreach ($items as $idx => $item) {
            $secType = (string) ($item['section_type'] ?? '');
            $secCounters[$secType] = ($secCounters[$secType] ?? 0) + 1;
            $sectionLabel = match ($secType) {
                'rolls' => 'Fabric Rolls',
                'garment_other' => 'Other Garment Supplies',
                'finished_goods' => 'Finished Goods',
                default => ucfirst(str_replace('_', ' ', $secType ?: 'General'))
            };

            $variantAttrs = !empty($item['variant_attributes']) ? json_decode((string) $item['variant_attributes'], true) : [];
            if (!is_array($variantAttrs)) {
                $variantAttrs = [];
            }

            $dispHsn = trim((string) ($item['hsn_code'] ?? ''));
            if ($dispHsn === '') {
                $dispHsn = trim((string) ($item['catalog_hsn'] ?? ($variantAttrs['hsn'] ?? '')));
            }

            $qty = (int) round((float) ($item['qty'] ?? 1));
            $baseVal = (float) ($item['total_price'] ?? 0);
            $taxVal = (float) ($item['tax_amount'] ?? 0);
            $totalVal = $baseVal + $taxVal;
            $gstRate = (float) ($item['gst_rate'] ?? 0);

            $totalQty += $qty;
            $totalBase += $baseVal;
            $totalTax += $taxVal;
            $totalNet += $totalVal;

            if ($isProductAddingBill) {
                $rawCode = trim((string) ($item['item_code'] ?? ''));
                if ($secType === 'rolls') {
                    $dispCode = ($rawCode !== '' && !preg_match('/^roll/i', $rawCode))
                        ? ('Roll #' . $rawCode)
                        : ($rawCode ?: 'Roll #' . $secCounters['rolls']);
                } elseif ($secType === 'garment_other') {
                    $dispCode = $rawCode !== '' ? $rawCode : ('Other Supply #' . $secCounters['garment_other']);
                } elseif ($secType === 'finished_goods') {
                    $rawProductCode = trim((string) ($item['variant_product_code'] ?? ''));
                    if ($rawProductCode === '') {
                        $rawProductCode = $rawCode;
                    }
                    $variantId = (int) ($item['variant_id'] ?? 0);
                    if ($rawProductCode !== '' && preg_match('/^\d+$/', $rawProductCode)) {
                        $dispCode = \App\Services\QrService::formatBrandVariantCode($variantId)
                            ?: ('GRMV' . str_pad($rawProductCode, 3, '0', STR_PAD_LEFT));
                    } elseif ($rawProductCode !== '') {
                        $dispCode = $rawProductCode;
                    } else {
                        $dispCode = $variantId > 0
                            ? (\App\Services\QrService::formatBrandVariantCode($variantId) ?: '-')
                            : '-';
                    }
                } else {
                    $dispCode = $rawCode ?: '-';
                }

                $dispColor = trim((string) ($item['color'] ?? ($variantAttrs['color'] ?? '')));
                $dispSize = trim((string) ($item['variant_size'] ?? ($item['specification'] ?? '')));
                $dispWeight = 0.0;
                foreach ([$item['net_weight'] ?? null, $item['variant_weight'] ?? null, $variantAttrs['weight'] ?? null] as $wCand) {
                    if ((float) $wCand > 0) {
                        $dispWeight = (float) $wCand;
                        break;
                    }
                }

                $dispCost = 0.0;
                foreach ([$item['purchase_cost'] ?? null, $item['variant_cost_price'] ?? null] as $cCand) {
                    if ((float) $cCand > 0) {
                        $dispCost = (float) $cCand;
                        break;
                    }
                }
                $dispSelling = 0.0;
                foreach ([$item['selling_price'] ?? null, $item['variant_selling_price'] ?? null, $item['unit_price'] ?? null] as $sCand) {
                    if ((float) $sCand > 0) {
                        $dispSelling = (float) $sCand;
                        break;
                    }
                }
                $dispMrp = 0.0;
                foreach ([$item['mrp'] ?? null, $item['variant_mrp'] ?? null] as $mCand) {
                    if ((float) $mCand > 0) {
                        $dispMrp = (float) $mCand;
                        break;
                    }
                }

                $csvRow = [
                    $idx + 1,
                    $sectionLabel,
                    $dispCode,
                    $item['item_name'] ?: '-',
                    $dispColor !== '' ? $dispColor : '-',
                    $dispSize !== '' ? $dispSize : '-',
                    $dispWeight > 0 ? number_format($dispWeight, 2, '.', '') : '-',
                    $dispHsn !== '' ? $dispHsn : '-',
                    $qty,
                    $item['unit'] ?: 'Pcs',
                    $dispCost > 0 ? number_format($dispCost, 2, '.', '') : '-',
                    $dispSelling > 0 ? number_format($dispSelling, 2, '.', '') : '-',
                    $dispMrp > 0 ? number_format($dispMrp, 2, '.', '') : '-',
                    $item['tax_mode'] ?: 'Exclude GST',
                    $item['gst_type'] ?: 'Exempted',
                    number_format($gstRate, 2, '.', '') . '%',
                    number_format($baseVal, 2, '.', ''),
                    number_format($taxVal, 2, '.', ''),
                    number_format($totalVal, 2, '.', '')
                ];
            } else {
                $unitRate = (float) ($item['unit_price'] ?? 0);
                if ($unitRate <= 0 && $qty > 0 && $baseVal > 0) {
                    $unitRate = $baseVal / $qty;
                }
                $csvRow = [
                    $idx + 1,
                    $sectionLabel,
                    $item['item_name'] ?: '-',
                    $dispHsn !== '' ? $dispHsn : '-',
                    $qty,
                    $item['unit'] ?: 'Pcs',
                    number_format($unitRate, 3, '.', ''),
                    number_format($baseVal, 2, '.', ''),
                    $item['tax_mode'] ?: 'Exclude GST',
                    $item['gst_type'] ?: 'Exempted',
                    number_format($gstRate, 2, '.', '') . '%',
                    number_format($taxVal, 2, '.', ''),
                    number_format($totalVal, 2, '.', '')
                ];
            }

            $formattedCsvRow = \App\Core\MoneyFormatter::formatExportRow($csvRow, $itemCsvHeaders);
            if (!$isProductAddingBill && isset($unitRate)) {
                $formattedCsvRow[6] = '₹' . number_format($unitRate, 3, '.', ',');
            }
            fputcsv($out, $formattedCsvRow);
        }

        // Summary row
        fputcsv($out, []);
        $summaryRow = $isProductAddingBill
            ? [
                'TOTAL', '', '', '', '', '', '', '',
                $totalQty,
                '', '', '', '', '', '', '',
                number_format($totalBase, 2, '.', ''),
                number_format($totalTax, 2, '.', ''),
                number_format($totalNet, 2, '.', '')
            ]
            : [
                'TOTAL', '', '', '',
                $totalQty,
                '', '',
                number_format($totalBase, 2, '.', ''),
                '', '', '',
                number_format($totalTax, 2, '.', ''),
                number_format($totalNet, 2, '.', '')
            ];
        fputcsv($out, \App\Core\MoneyFormatter::formatExportRow($summaryRow, $itemCsvHeaders));

        fclose($out);
        exit;
    }

    private function calculateLineTax(
        float $qty,
        float $price,
        string $taxMode,
        string $gstType,
        string $taxType,
        float $sgstVal,
        float $cgstVal,
        float $igstVal,
        float $fallbackRate = 0.0
    ): array {
        $grossVal = round($qty * $price, 2);
        if ($gstType === 'Exempted') {
            return [
                'itemBase' => $grossVal,
                'itemTax' => 0.0,
                'gstRate' => 0.0,
                'total' => $grossVal
            ];
        }

        $isAmount = ($taxType === 'Amount' || $taxType === 'Amount (₹)');
        $rate = 0.0;
        $tax = 0.0;

        if ($gstType === 'Both (CGST and SGST)') {
            if ($isAmount) {
                $tax = round($sgstVal + $cgstVal, 2);
            } else {
                $rate = round($sgstVal + $cgstVal, 2);
            }
        } else if ($gstType === 'CGST') {
            if ($isAmount) {
                $tax = round($cgstVal, 2);
            } else {
                $rate = round($cgstVal, 2);
            }
        } else if ($gstType === 'SGST') {
            if ($isAmount) {
                $tax = round($sgstVal, 2);
            } else {
                $rate = round($sgstVal, 2);
            }
        } else {  // IGST
            if ($isAmount) {
                $tax = round($igstVal, 2);
            } else {
                $rate = round($igstVal, 2);
            }
        }

        if (!$isAmount && $rate === 0.0 && $fallbackRate > 0) {
            $rate = $fallbackRate;
        }

        if ($taxMode === 'Include GST') {
            $total = $grossVal;
            if ($isAmount) {
                $tax = min($tax, $grossVal);
                $base = round($grossVal - $tax, 2);
                $rate = ($base > 0) ? round(($tax / $base) * 100, 2) : 0.0;
            } else {
                $base = $rate > 0 ? round($grossVal / (1 + ($rate / 100)), 2) : $grossVal;
                $tax = round($grossVal - $base, 2);
            }
        } else {
            $base = $grossVal;
            if ($isAmount) {
                $rate = ($base > 0) ? round(($tax / $base) * 100, 2) : 0.0;
            } else {
                $tax = round($base * ($rate / 100), 2);
            }
            $total = round($base + $tax, 2);
        }

        return [
            'itemBase' => $base,
            'itemTax' => $tax,
            'gstRate' => $rate,
            'total' => $total
        ];
    }

    private function supplierInvoiceNumberExists(int $concernId, int $supplierId, string $invoiceNo, ?int $excludeBillId = null, ?string $sourceModule = null): bool
    {
        $sql = 'SELECT id FROM purchase_bills
                WHERE concern_id = ? AND supplier_id = ?
                  AND LOWER(TRIM(supplier_invoice_no)) = LOWER(TRIM(?))';
        $params = [$concernId, $supplierId, $invoiceNo];
        if ($sourceModule !== null) {
            $sql .= " AND COALESCE(NULLIF(source_module, ''), 'purchase_billing') = ?";
            $params[] = $sourceModule;
        }
        if ($excludeBillId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeBillId;
        }
        return (bool) DB::fetchValue($sql . ' LIMIT 1', $params);
    }

    public function checkSupplierInvoiceNumberAjax(): void
    {
        $this->validateCsrf();
        PurchaseBillSourceService::ensureSchema();

        $supplierId = (int) ($_POST['supplier_id'] ?? 0);
        $invoiceNo = trim((string) ($_POST['supplier_invoice_no'] ?? ''));
        $concernId = Auth::concernId() ?: (int) ($_POST['concern_id'] ?? 0);
        if (!$concernId && $supplierId > 0) {
            $concernId = (int) DB::fetchValue('SELECT concern_id FROM suppliers WHERE id = ?', [$supplierId]);
        }
        if ($invoiceNo === '') {
            $this->renderJson(['success' => true, 'duplicate' => false]);
            return;
        }

        $billId = (int) ($_POST['bill_id'] ?? 0);
        $isProductAddingRequest = ($_POST['product_adding_redirect'] ?? '') === '1';
        $currentModule = $isProductAddingRequest ? 'product_adding' : 'purchase_billing';
        if ($billId > 0) {
            $billSource = DB::fetchValue(
                "SELECT COALESCE(NULLIF(source_module, ''), 'purchase_billing') FROM purchase_bills WHERE id = ?",
                [$billId]
            );
            if ($billSource) {
                $currentModule = (string) $billSource;
            }
        }
        $otherModule = $currentModule === 'product_adding' ? 'purchase_billing' : 'product_adding';

        // 1. Strict duplicate check within the same module (or concern if selected)
        $sameModuleSql = "SELECT pb.id, pb.bill_no
                          FROM purchase_bills pb
                          WHERE LOWER(TRIM(pb.supplier_invoice_no)) = LOWER(TRIM(?))
                            AND COALESCE(NULLIF(pb.source_module, ''), 'purchase_billing') = ?";
        $sameModuleParams = [$invoiceNo, $currentModule];
        if ($concernId > 0) {
            $sameModuleSql .= ' AND pb.concern_id = ?';
            $sameModuleParams[] = $concernId;
        }
        if ($supplierId > 0) {
            $sameModuleSql .= ' AND pb.supplier_id = ?';
            $sameModuleParams[] = $supplierId;
        }
        if ($billId > 0) {
            $sameModuleSql .= ' AND pb.id != ?';
            $sameModuleParams[] = $billId;
        }
        $sameModuleBill = DB::fetch($sameModuleSql . ' ORDER BY pb.id DESC LIMIT 1', $sameModuleParams);
        if ($sameModuleBill) {
            $this->renderJson([
                'success' => true,
                'duplicate' => true,
                'message' => "Duplicate Invoice Number: Invoice '" . mb_strtoupper($invoiceNo, 'UTF-8') . "' already exists.",
            ]);
            return;
        }
        if (!$concernId) {
            $this->renderJson(['success' => true, 'duplicate' => false]);
            return;
        }

        // 2. Check if the invoice exists in the other module to share & auto-fill header/supplier details
        $otherWhereSupplier = $supplierId > 0 ? ' AND pb.supplier_id = ?' : '';
        $otherParams = $supplierId > 0
            ? [$concernId, $supplierId, $invoiceNo, $otherModule]
            : [$concernId, $invoiceNo, $otherModule];
        $otherBill = DB::fetch(
            "SELECT pb.id, pb.supplier_id, pb.bill_no,
                    pb.bill_date, pb.payment_status, pb.payment_method,
                    MAX(pbi.tax_mode) AS tax_mode, MAX(pbi.gst_type) AS gst_type,
                    pb.notes, pb.attachment_path, pb.attachment_paths,
                    COALESCE(SUM(pbi.qty), 0) AS invoice_qty
             FROM purchase_bills pb
             LEFT JOIN purchase_bill_items pbi ON pbi.purchase_bill_id = pb.id
             WHERE pb.concern_id = ?{$otherWhereSupplier}
               AND LOWER(TRIM(pb.supplier_invoice_no)) = LOWER(TRIM(?))
               AND COALESCE(NULLIF(pb.source_module, ''), 'purchase_billing') = ?
             GROUP BY pb.id, pb.supplier_id, pb.bill_no, pb.bill_date, pb.payment_status, pb.payment_method, pb.notes, pb.attachment_path, pb.attachment_paths
             ORDER BY pb.id DESC LIMIT 1",
            $otherParams
        );

        if ($otherBill) {
            $invoiceQty = (float) ($otherBill['invoice_qty'] ?? 0);
            $rawAttPaths = [];
            if (!empty($otherBill['attachment_paths'])) {
                $decodedAtt = json_decode((string)$otherBill['attachment_paths'], true);
                if (is_array($decodedAtt)) {
                    $rawAttPaths = $decodedAtt;
                }
            }
            if (empty($rawAttPaths) && !empty($otherBill['attachment_path'])) {
                $rawAttPaths = [(string)$otherBill['attachment_path']];
            }
            $resolvedAtts = [];
            foreach ($rawAttPaths as $ap) {
                $apStr = trim((string)$ap);
                if ($apStr === '') continue;
                $resolvedAtts[] = [
                    'url' => \App\Services\CloudinaryService::url($apStr),
                    'is_pdf' => str_ends_with(strtolower($apStr), '.pdf'),
                ];
            }
            $matchedPayload = [
                'id' => (int) $otherBill['id'],
                'supplier_id' => (int) $otherBill['supplier_id'],
                'bill_no' => (string) $otherBill['bill_no'],
                'bill_date' => (string) ($otherBill['bill_date'] ?? ''),
                'payment_status' => (string) ($otherBill['payment_status'] ?? ''),
                'payment_method' => (string) ($otherBill['payment_method'] ?? ''),
                'tax_mode' => (string) ($otherBill['tax_mode'] ?? ''),
                'gst_type' => (string) ($otherBill['gst_type'] ?? ''),
                'notes' => (string) ($otherBill['notes'] ?? ''),
                'has_attachment' => !empty($resolvedAtts),
                'attachments' => $resolvedAtts,
                'source_module' => $otherModule,
                'invoice_qty' => $invoiceQty,
                'product_adding_qty' => 0.0,
                'remaining_qty' => $invoiceQty,
            ];
            $this->renderJson([
                'success' => true,
                'duplicate' => false,
                'matched_purchase_bill' => $matchedPayload,
            ]);
            return;
        }

        $this->renderJson([
            'success' => true,
            'duplicate' => false,
            'message' => '',
        ]);
    }

    /**
     * Build a normalized catalog/variant draft payload for newly added Product Adding finished goods.
     */
    private function buildProductAddingCatalogDraft(
        int $concernId,
        array $f,
        string $productName,
        float $mrp,
        float $sellingPrice
    ): array {
        $categoryId = (int) ($f['category_id'] ?? 0);
        $subcategoryId = (int) ($f['subcategory_id'] ?? 0) ?: null;
        $subSubcategoryId = (int) ($f['sub_sub_category_id'] ?? 0) ?: null;
        $categoryTypedName = trim((string) ($f['category_name'] ?? ($f['category'] ?? '')));
        $subcategoryTypedName = trim((string) ($f['subcategory_name'] ?? ''));
        $subSubcategoryTypedName = trim((string) ($f['sub_subcategory_name'] ?? ''));
        $size = trim((string) ($f['size'] ?? ($f['variant'] ?? '')));
        $color = trim((string) ($f['color'] ?? ''));
        $hsnCode = strtoupper(trim((string) ($f['hsn'] ?? '')));
        $catalogGstRate = 0.0;
        if ($hsnCode !== '') {
            $hsnRate = \App\Services\HsnLookupService::getGstRate($hsnCode, $concernId);
            if ($hsnRate !== null) {
                $catalogGstRate = $hsnRate;
            } else {
                $submittedRate = (float) ($f['catalog_gst_rate'] ?? ($f['gst_rate'] ?? 0));
                $catalogGstRate = ($submittedRate >= 0 && $submittedRate <= 100) ? $submittedRate : 0.0;
            }
        }
        $styleCode = strtoupper(trim((string) ($f['style_code'] ?? '')));
        $styleName = trim((string) ($f['catalog_style_name'] ?? $productName));
        $variantName = trim((string) ($f['variant_name'] ?? $productName));
        if ($variantName === '') {
            $variantName = $styleName;
        }

        $reservedFields = [
            'product', 'item_name', 'sku', 'item_code', 'product_code', 'variant_id', 'catalog_id',
            'bill_item_id', 'quantity', 'qty', 'supplier_cost', 'unit_price', 'hsn', 'size', 'variant',
            'color', 'style_code', 'category_id', 'subcategory_id', 'sub_sub_category_id',
            'category_name', 'subcategory_name', 'sub_subcategory_name', 'catalog_gst_rate',
            'tax_mode', 'gst', 'gst_type', 'tax_input_type', 'gst_rate', 'sgst', 'cgst', 'igst',
            'mrp', 'selling_price', 'purchase_cost', 'weight', 'catalog_style_name', 'variant_name',
            'purchase_date', 'expiry_date', 'variants', 'brand_name', 'brand_id',
            'regenerate_variant', 'category', 'product_type',
        ];
        $customAttributes = [];
        foreach ($f as $key => $value) {
            if (in_array((string) $key, $reservedFields, true) || !is_scalar($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value !== '') {
                $customAttributes[(string) $key] = $value;
            }
        }

        return [
            'style_code' => $styleCode,
            'style_name' => $styleName,
            'variant_name' => $variantName,
            'product_code' => trim((string) ($f['sku'] ?? ($f['item_code'] ?? ''))),
            'weight' => (float) ($f['weight'] ?? 0),
            'category_id' => $categoryId,
            'subcategory_id' => $subcategoryId,
            'sub_sub_category_id' => $subSubcategoryId,
            'category_name' => $categoryTypedName,
            'subcategory_name' => $subcategoryTypedName,
            'sub_subcategory_name' => $subSubcategoryTypedName,
            'brand_id' => !empty($f['brand_id']) ? (int) $f['brand_id'] : null,
            'brand_name' => trim((string) ($f['brand_name'] ?? '')),
            'size' => $size,
            'color' => $color,
            'hsn_code' => $hsnCode,
            'gst_rate' => $catalogGstRate,
            'mrp' => $mrp,
            'selling_price' => $sellingPrice,
            'creation_date' => \App\Services\VariantService::normalizeOptionalDate(isset($f['purchase_date']) ? (string) $f['purchase_date'] : null),
            'expiry_date' => \App\Services\VariantService::normalizeOptionalDate(isset($f['expiry_date']) ? (string) $f['expiry_date'] : null),
            'allow_empty_creation_date' => true,
            'custom_attributes' => $customAttributes,
        ];
    }

    public function storeBill(): void
    {
        $this->validateCsrf();
        PurchaseBillSourceService::ensureSchema();
        $isProductAddingInvoice = ($_POST['product_adding_redirect'] ?? '') === '1';
        $successRedirect = $isProductAddingInvoice
            ? '/m/product_adding'
            : '/m/purchase_billing';
        $createRedirect = $isProductAddingInvoice
            ? '/m/product_adding/create'
            : '/m/purchase_billing/create';
        $cid = Auth::concernId() ?: (int) ($_POST['concern_id'] ?? 0);
        $supplierId = (int) ($_POST['supplier_id'] ?? 0);

        if (!$cid && $supplierId) {
            $cid = (int) DB::fetchValue('SELECT concern_id FROM suppliers WHERE id = ?', [$supplierId]);
        }

        if (!$cid) {
            $this->flash('error', 'Please choose a target concern or valid supplier.');
            $this->redirect($createRedirect);
            return;
        }

        if (!$isProductAddingInvoice && $supplierId === null) {
            $this->flash('error', 'Please select a registered supplier.');
            $this->redirect($createRedirect);
            return;
        }

        $billDate = !empty($_POST['bill_date']) ? $_POST['bill_date'] : date('Y-m-d');
        $supplierInvoiceNo = mb_strtoupper(trim((string) ($_POST['supplier_invoice_no'] ?? '')), 'UTF-8');
        if (empty($supplierInvoiceNo)) {
            $this->flash('error', 'Invoice / Bill Number is required.');
            $this->redirect($createRedirect);
            return;
        }
        if (!$isProductAddingInvoice && $this->supplierInvoiceNumberExists($cid, $supplierId, $supplierInvoiceNo, null, 'purchase_billing')) {
            $this->flash('error', 'This supplier invoice number has already been recorded for the selected supplier.');
            $this->redirect($createRedirect);
            return;
        }

        $matchedPurchaseBillQty = null;
        $matchedProductAddingQty = null;
        $alreadyAddedProductAddingQty = 0.0;
        if ($isProductAddingInvoice) {
            $matchedPb = DB::fetch(
                "SELECT pb.id, COALESCE(SUM(pbi.qty), 0) AS invoice_qty
                 FROM purchase_bills pb
                 LEFT JOIN purchase_bill_items pbi ON pbi.purchase_bill_id = pb.id
                 WHERE pb.concern_id = ? AND pb.supplier_id = ?
                   AND LOWER(TRIM(pb.supplier_invoice_no)) = LOWER(TRIM(?))
                   AND COALESCE(pb.source_module, 'purchase_billing') = 'purchase_billing'
                 GROUP BY pb.id
                 ORDER BY pb.id DESC LIMIT 1",
                [$cid, $supplierId, $supplierInvoiceNo]
            );
            if ($matchedPb) {
                $matchedPurchaseBillQty = (float) ($matchedPb['invoice_qty'] ?? 0);
                $alreadyAddedProductAddingQty = (float) (DB::fetchValue(
                    "SELECT COALESCE(SUM(pbi.qty), 0)
                     FROM purchase_bills pb
                     JOIN purchase_bill_items pbi ON pbi.purchase_bill_id = pb.id
                     WHERE pb.concern_id = ? AND pb.supplier_id = ?
                       AND LOWER(TRIM(pb.supplier_invoice_no)) = LOWER(TRIM(?))
                       AND pb.source_module = 'product_adding'",
                    [$cid, $supplierId, $supplierInvoiceNo]
                ) ?: 0);
            } elseif ($this->supplierInvoiceNumberExists($cid, $supplierId, $supplierInvoiceNo, null, 'product_adding')) {
                $this->flash('error', 'This supplier invoice number has already been recorded for the selected supplier.');
                $this->redirect($createRedirect);
                return;
            }
        } else {
            $matchedPa = DB::fetch(
                "SELECT COALESCE(SUM(pbi.qty), 0) AS pa_qty, COUNT(DISTINCT pb.id) AS pa_count
                 FROM purchase_bills pb
                 JOIN purchase_bill_items pbi ON pbi.purchase_bill_id = pb.id
                 WHERE pb.concern_id = ? AND pb.supplier_id = ?
                   AND LOWER(TRIM(pb.supplier_invoice_no)) = LOWER(TRIM(?))
                   AND pb.source_module = 'product_adding'",
                [$cid, $supplierId, $supplierInvoiceNo]
            );
            if ($matchedPa && (int) ($matchedPa['pa_count'] ?? 0) > 0) {
                $matchedProductAddingQty = (float) ($matchedPa['pa_qty'] ?? 0);
            }
        }
        $fabricDescription = trim($_POST['fabric_description'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $taxRate = isset($_POST['tax_rate']) ? (float) $_POST['tax_rate'] : 5.0;

        // Payment & Inward Settings
        $paymentStatus = trim($_POST['payment_status'] ?? 'unpaid');
        $paymentMethod = trim($_POST['payment_method'] ?? 'credit');
        $paymentReference = trim($_POST['payment_reference'] ?? '');
        $paidAmount = (float) ($_POST['paid_amount'] ?? 0.0);
        // Stock inwarding must happen through the Label Generation Add to Stock action.
        $inwardStatus = 'pending';

        if (!in_array($paymentStatus, ['unpaid', 'partial', 'paid'], true)) {
            $paymentStatus = 'unpaid';
        }

        // Process Sections (Unified Purchase Billing items or 3-section Product Adding items)
        $simpleItemsRaw = $_POST['purchase_items'] ?? [];
        $rollsRaw = $_POST['rolls'] ?? [];
        $garmentOtherRaw = $_POST['garment_other'] ?? [];
        $finishedRaw = $_POST['finished_goods'] ?? [];
        if (empty($finishedRaw) && !empty($_POST['finished_goods_json']) && is_string($_POST['finished_goods_json'])) {
            $decodedFinished = json_decode($_POST['finished_goods_json'], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedFinished)) {
                $this->flash('error', 'Submitted product rows payload was invalid. Please try saving again.');
                $this->redirect($createRedirect);
                return;
            }
            $finishedRaw = $decodedFinished;
            $_POST['finished_goods'] = $decodedFinished;
        }

        $itemsToInsert = [];
        $totalAmount = 0.0;
        $totalTax = 0.0;

        if (!empty($simpleItemsRaw) && is_array($simpleItemsRaw)) {
            $itemsToInsert = $this->parseSimplePurchaseItems($simpleItemsRaw, $totalAmount, $totalTax);
        }

        // 1. Fabric Rolls (Reference Image 1)
        if (is_array($rollsRaw)) {
            foreach ($rollsRaw as $idx => $r) {
                $netWt = (float) ($r['weight'] ?? ($r['net_weight'] ?? 0));
                $price = (float) ($r['price'] ?? ($r['rate'] ?? 0));
                $rq = max(1, (int) ($r['rq'] ?? 1));

                if ($rq > 0 && ($price > 0 || ($isExchangeBill && $price >= 0))) {
                    $taxMode = trim($r['tax_mode'] ?? 'Include GST');
                    $gstType = trim($r['gst'] ?? ($r['gst_type'] ?? 'Exempted'));
                    $taxType = trim($r['tax_input_type'] ?? 'Percentage');
                    $sgstVal = (float) ($r['sgst'] ?? 0);
                    $cgstVal = (float) ($r['cgst'] ?? 0);
                    $igstVal = (float) ($r['igst'] ?? 0);
                    $fallback = (float) ($r['gst_rate'] ?? 0);

                    $calc = $this->calculateLineTax($rq, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                    $itemBase = $calc['itemBase'];
                    $itemTax = $calc['itemTax'];
                    $gstRate = $calc['gstRate'];

                    $totalAmount += $itemBase;
                    $totalTax += $itemTax;

                    // Handle roll sample photo upload if present (Cloudinary first, local fallback)
                    $rollPhotoPath = !empty($r['existing_photo']) ? trim($r['existing_photo']) : null;
                    $rollFile = CloudinaryService::normalizeNestedFile($_FILES['rolls'] ?? [], $idx, 'photo');
                    if ($rollFile) {
                        $savedPhoto = CloudinaryService::saveUploadedFile($rollFile, 'rolls', ['jpg', 'jpeg', 'png', 'webp', 'avif']);
                        if ($savedPhoto) {
                            $rollPhotoPath = $savedPhoto;
                        }
                    }

                    $rawRollCode = trim($r['roll_code'] ?? '');
                    $rollPattern = trim($r['pattern'] ?? ($r['design_name'] ?? ''));
                    $rollColor = trim($r['color'] ?? ($r['shade'] ?? ''));
                    $sameBillRollPhotos = $sameBillRollPhotos ?? [];
                    $rollPhotoPath = $this->resolveRollPhotoWithPreviousFallback($cid, $rollColor, $rollPattern, $rq, $netWt, $rollPhotoPath, $sameBillRollPhotos);
                    $rollShade = trim($r['shade'] ?? '');
                    $rollSpec = (!empty($rollShade) && strcasecmp($rollShade, $rollColor) !== 0) ? $rollShade : null;
                    $rollName = !empty($rawRollCode) ? $rawRollCode : (!empty($rollPattern) ? ($rollPattern . ' Fabric') : ('ROLL #' . $idx));

                    $rollPurchaseDate = \App\Services\VariantService::normalizeOptionalDate(isset($r['purchase_date']) ? (string) $r['purchase_date'] : null);
                    $rollExpiryDate = \App\Services\VariantService::normalizeOptionalDate(isset($r['expiry_date']) ? (string) $r['expiry_date'] : null);

                    $itemsToInsert[] = [
                        'section_type' => 'rolls',
                        'variant_id' => !empty($r['variant_id']) ? (int) $r['variant_id'] : null,
                        'item_name' => $rollName,
                        'item_code' => trim($r['roll_code'] ?? ('ROLL #' . $idx)),
                        'hsn_code' => trim($r['hsn'] ?? ($r['hsn_code'] ?? '')),
                        'specification' => $rollSpec,
                        'color' => $rollColor,
                        'pattern' => $rollPattern,
                        'designs_count' => 1,
                        'rq_qty' => $rq,
                        'unit' => 'RQ',
                        'gross_weight' => $netWt,
                        'net_weight' => $netWt,
                        'qty' => $rq,
                        'unit_price' => $price,
                        'gst_rate' => $gstRate,
                        'gst_type' => $gstType,
                        'tax_mode' => $taxMode,
                        'total_price' => $itemBase,
                        'tax_amount' => $itemTax,
                        'photo_path' => $rollPhotoPath,
                        'category_name' => 'Fabric Rolls',
                        'product_type' => 'Roll',
                        'mrp' => null,
                        'selling_price' => null,
                        'purchase_date' => $rollPurchaseDate,
                        'expiry_date' => $rollExpiryDate,
                    ];
                }
            }
        }

        // 2. Other Garment Supplies (Exact same GST and HSN fields)
        if (is_array($garmentOtherRaw)) {
            foreach ($garmentOtherRaw as $idx => $g) {
                $qty = (float) ($g['quantity'] ?? ($g['qty'] ?? 0));
                $price = (float) ($g['unit_price'] ?? ($g['rate'] ?? 0));

                if ($qty > 0 && ($price > 0 || ($isExchangeBill && $price >= 0))) {
                    $taxMode = trim($g['tax_mode'] ?? 'Include GST');
                    $gstType = trim($g['gst'] ?? ($g['gst_type'] ?? 'Exempted'));
                    $taxType = trim($g['tax_input_type'] ?? 'Percentage');
                    $sgstVal = (float) ($g['sgst'] ?? 0);
                    $cgstVal = (float) ($g['cgst'] ?? 0);
                    $igstVal = (float) ($g['igst'] ?? 0);
                    $fallback = (float) ($g['gst_rate'] ?? 0);

                    $calc = $this->calculateLineTax($qty, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                    $itemBase = $calc['itemBase'];
                    $itemTax = $calc['itemTax'];
                    $gstRate = $calc['gstRate'];

                    $totalAmount += $itemBase;
                    $totalTax += $itemTax;

                    $otherPurchaseDate = \App\Services\VariantService::normalizeOptionalDate(isset($g['purchase_date']) ? (string) $g['purchase_date'] : null);
                    $otherExpiryDate = \App\Services\VariantService::normalizeOptionalDate(isset($g['expiry_date']) ? (string) $g['expiry_date'] : null);

                    $itemsToInsert[] = [
                        'section_type' => 'garment_other',
                        'variant_id' => !empty($g['variant_id']) ? (int) $g['variant_id'] : null,
                        'item_name' => trim($g['item_name'] ?? 'Garment Supply'),
                        'item_code' => trim($g['product_no'] ?? ($g['item_code'] ?? '')),
                        'hsn_code' => trim($g['hsn'] ?? ''),
                        'specification' => trim($g['item_name'] ?? ''),
                        'color' => null,
                        'pattern' => null,
                        'designs_count' => 1,
                        'rq_qty' => 1,
                        'unit' => trim($g['unit'] ?? 'Pieces'),
                        'gross_weight' => null,
                        'net_weight' => null,
                        'qty' => $qty,
                        'unit_price' => $price,
                        'gst_rate' => $gstRate,
                        'gst_type' => $gstType,
                        'tax_mode' => $taxMode,
                        'total_price' => $itemBase,
                        'tax_amount' => $itemTax,
                        'photo_path' => null,
                        'category_name' => 'Garment Other Supplies',
                        'product_type' => 'Supply / Trim',
                        'mrp' => null,
                        'selling_price' => null,
                        'purchase_date' => $otherPurchaseDate,
                        'expiry_date' => $otherExpiryDate,
                    ];
                }
            }
        }

        // 3. Finished Goods (Exact same GST and HSN fields)
        if ($isProductAddingInvoice && is_array($finishedRaw)) {
            $expandedFinishedGoods = [];
            foreach ($finishedRaw as $finishedItem) {
                $variantRows = $finishedItem['variants'] ?? [];
                if (!is_array($variantRows) || empty($variantRows)) {
                    $this->flash('error', 'Add at least one variant row to every finished-goods style.');
                    $this->redirect($createRedirect);
                    return;
                }
                foreach ($variantRows as $variantRow) {
                    if (!is_array($variantRow)) {
                        continue;
                    }
                    $quantity = (float) ($variantRow['quantity'] ?? 0);
                    $purchaseCost = isset($variantRow['purchase_cost']) && $variantRow['purchase_cost'] !== ''
                        ? (float) $variantRow['purchase_cost']
                        : 0.0;
                    $sellingPrice = (float) ($variantRow['selling_price'] ?? 0);
                    $mrp = (float) ($variantRow['mrp'] ?? 0);
                    if (!is_finite($quantity) ||
                            !is_finite($purchaseCost) ||
                            !is_finite($sellingPrice) ||
                            !is_finite($mrp) ||
                            $quantity <= 0 ||
                            $purchaseCost < 0 ||
                            $sellingPrice <= 0 ||
                            ($mrp > 0 && $mrp < $sellingPrice) ||
                            ($purchaseCost > 0 && ($purchaseCost > $sellingPrice || ($mrp > 0 && $purchaseCost > $mrp)))) {
                        $this->flash('error', 'Every finished-goods variant must have Quantity > 0 and satisfy Purchase Cost <= Selling Price <= MRP.');
                        $this->redirect($createRedirect);
                        return;
                    }
                    $expandedItem = array_merge($finishedItem, $variantRow);
                    $expandedItem['catalog_style_name'] = trim((string) ($finishedItem['product'] ?? ''));
                    $expandedItem['product'] = trim((string) ($variantRow['variant_name'] ?? ''));
                    $expandedItem['variant_name'] = $expandedItem['product'];
                    $expandedFinishedGoods[] = $expandedItem;
                }
            }
            $finishedRaw = $expandedFinishedGoods;
        }

        if (is_array($finishedRaw)) {
            foreach ($finishedRaw as $idx => $f) {
                $qty = (float) ($f['quantity'] ?? ($f['qty'] ?? 0));
                $price = (float) ($f['selling_price'] ?? ($f['supplier_cost'] ?? ($f['unit_price'] ?? 0)));
                $editPurchaseCost = isset($f['purchase_cost']) && $f['purchase_cost'] !== '' ? (float) $f['purchase_cost'] : 0.0;
                $editSellingPrice = (float) ($f['selling_price'] ?? 0);
                $editMrp = (float) ($f['mrp'] ?? 0);
                if ($qty > 0 && $editSellingPrice > 0 && (
                    ($editMrp > 0 && $editMrp < $editSellingPrice) ||
                    ($editPurchaseCost < 0 || ($editPurchaseCost > 0 && ($editPurchaseCost > $editSellingPrice || ($editMrp > 0 && $editPurchaseCost > $editMrp))))
                )) {
                    $this->flash('error', 'Every finished-goods variant must satisfy Purchase Cost <= Selling Price <= MRP.');
                    $this->redirect($editBillUrl);
                    return;
                }

                if ($qty > 0 && ($price > 0 || ($isExchangeBill && $price >= 0))) {
                    $catalogId = null;
                    $variantId = null;
                    $categoryName = trim($f['category'] ?? 'Apparel Finished Goods');
                    $productName = trim($f['product'] ?? ($f['item_name'] ?? 'Finished Garment'));
                    $itemCode = trim($f['sku'] ?? ($f['item_code'] ?? ''));
                    $hsnCode = trim($f['hsn'] ?? '');
                    $size = trim($f['size'] ?? ($f['variant'] ?? ''));
                    $color = '';
                    $mrp = (float) ($f['mrp'] ?? 0);
                    $sellingPrice = (float) ($f['selling_price'] ?? 0);
                    $purchaseCost = isset($f['purchase_cost']) && $f['purchase_cost'] !== ''
                        ? max(0.0, (float) $f['purchase_cost'])
                        : 0.0;
                    $catalogGstRate = (float) ($f['catalog_gst_rate'] ?? 0);

                    $catalogDraft = null;
                    if ($isProductAddingInvoice) {
                        $categoryId = (int) ($f['category_id'] ?? 0);
                        $subcategoryId = (int) ($f['subcategory_id'] ?? 0) ?: null;
                        $subSubcategoryId = (int) ($f['sub_sub_category_id'] ?? 0) ?: null;
                        $categoryTypedName = trim((string) ($f['category_name'] ?? ($f['category'] ?? '')));
                        $subcategoryTypedName = trim((string) ($f['subcategory_name'] ?? ''));
                        $subSubcategoryTypedName = trim((string) ($f['sub_subcategory_name'] ?? ''));
                        $size = trim((string) ($f['size'] ?? ''));
                        $color = trim((string) ($f['color'] ?? ''));
                        $hsnCode = strtoupper(trim((string) ($f['hsn'] ?? '')));
                        $catalogGstRate = 0.0;
                        if ($hsnCode !== '') {
                            $hsnRate = \App\Services\HsnLookupService::getGstRate($hsnCode, (int)$cid);
                            if ($hsnRate !== null) {
                                $catalogGstRate = $hsnRate;
                            } else {
                                $submittedRate = (float) ($f['catalog_gst_rate'] ?? 0);
                                $catalogGstRate = ($submittedRate >= 0 && $submittedRate <= 100) ? $submittedRate : 0.0;
                            }
                        }
                        $styleCode = strtoupper(trim((string) ($f['style_code'] ?? '')));
                        $styleName = trim((string) ($f['catalog_style_name'] ?? $productName));
                        $variantName = $subSubcategoryTypedName !== ''
                            ? $subSubcategoryTypedName
                            : trim((string) ($f['variant_name'] ?? $productName));
                        if ($variantName === '') {
                            $variantName = $styleName;
                        }
                        $productName = $variantName;
                        $customAttributes = [];
                        $reservedFields = [
                            'product',
                            'item_name',
                            'sku',
                            'item_code',
                            'product_code',
                            'variant_id',
                            'catalog_id',
                            'quantity',
                            'qty',
                            'supplier_cost',
                            'unit_price',
                            'hsn',
                            'size',
                            'variant',
                            'color',
                            'style_code',
                            'category_id',
                            'subcategory_id',
                            'sub_sub_category_id',
                            'category_name',
                            'subcategory_name',
                            'sub_subcategory_name',
                            'catalog_gst_rate',
                            'tax_mode',
                            'gst',
                            'gst_type',
                            'tax_input_type',
                            'gst_rate',
                            'sgst',
                            'cgst',
                            'igst',
                            'mrp',
                            'selling_price',
                            'purchase_cost',
                            'weight',
                            'catalog_style_name',
                            'variant_name',
                            'purchase_date',
                            'expiry_date',
                            'brand_name',
                        ];
                        foreach ($f as $key => $value) {
                            if (in_array((string) $key, $reservedFields, true) || !is_scalar($value)) {
                                continue;
                            }
                            $value = trim((string) $value);
                            if ($value !== '') {
                                $customAttributes[(string) $key] = $value;
                            }
                        }
                        $fgPurchaseDate = \App\Services\VariantService::normalizeOptionalDate(isset($f['purchase_date']) ? (string) $f['purchase_date'] : null);
                        $fgExpiryDate = \App\Services\VariantService::normalizeOptionalDate(isset($f['expiry_date']) ? (string) $f['expiry_date'] : null);
                        $catalogDraft = [
                            'style_code' => $styleCode,
                            'style_name' => $styleName,
                            'variant_name' => $variantName,
                            'product_code' => $itemCode,
                            'weight' => (float) ($f['weight'] ?? 0),
                            'category_id' => $categoryId,
                            'subcategory_id' => $subcategoryId,
                            'sub_sub_category_id' => $subSubcategoryId,
                            'category_name' => $categoryTypedName,
                            'subcategory_name' => $subcategoryTypedName,
                            'sub_subcategory_name' => $subSubcategoryTypedName,
                            'brand_id' => !empty($f['brand_id']) ? (int) $f['brand_id'] : null,
                            'brand_name' => trim((string) ($f['brand_name'] ?? '')),
                            'size' => $size,
                            'color' => $color,
                            'hsn_code' => $hsnCode,
                            'gst_rate' => $catalogGstRate,
                            'mrp' => $mrp,
                            'selling_price' => $sellingPrice,
                            'creation_date' => $fgPurchaseDate,
                            'expiry_date' => $fgExpiryDate,
                            'allow_empty_creation_date' => true,
                            'custom_attributes' => $customAttributes,
                        ];
                        $categoryName = '';
                    }

                    $taxMode = trim($f['tax_mode'] ?? 'Include GST');
                    $gstType = trim($f['gst'] ?? ($f['gst_type'] ?? 'Exempted'));
                    $taxType = trim($f['tax_input_type'] ?? 'Percentage');
                    $sgstVal = (float) ($f['sgst'] ?? 0);
                    $cgstVal = (float) ($f['cgst'] ?? 0);
                    $igstVal = (float) ($f['igst'] ?? 0);
                    if ($isProductAddingInvoice && $catalogGstRate > 0) {
                        $gstType = 'Both (CGST and SGST)';
                        $taxType = 'Percentage';
                    }
                    if (!in_array($taxType, ['Amount', 'Amount (₹)'], true) &&
                            $catalogGstRate >= 0 &&
                            $catalogGstRate <= 100) {
                        if ($gstType === 'Both (CGST and SGST)') {
                            $sgstVal = $catalogGstRate / 2;
                            $cgstVal = $catalogGstRate / 2;
                        } elseif ($gstType === 'CGST') {
                            $cgstVal = $catalogGstRate / 2;
                        } elseif ($gstType === 'SGST') {
                            $sgstVal = $catalogGstRate / 2;
                        } elseif ($gstType === 'IGST') {
                            $igstVal = $catalogGstRate;
                        }
                    }
                    $fallback = $catalogGstRate > 0 ? $catalogGstRate : (float) ($f['gst_rate'] ?? 0);

                    $calc = $this->calculateLineTax($qty, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                    $itemBase = $calc['itemBase'];
                    $itemTax = $calc['itemTax'];
                    $gstRate = $calc['gstRate'];

                    $totalAmount += $itemBase;
                    $totalTax += $itemTax;

                    $itemsToInsert[] = [
                        'bill_item_id' => !empty($f['bill_item_id']) ? (int) $f['bill_item_id'] : null,
                        'section_type' => 'finished_goods',
                        'variant_id' => $variantId,
                        'catalog_id' => $catalogId,
                        'catalog_draft' => $catalogDraft,
                        'item_name' => $productName,
                        'item_code' => $itemCode,
                        'hsn_code' => $hsnCode,
                        'specification' => $size,
                        'color' => $color ?: null,
                        'pattern' => null,
                        'designs_count' => 1,
                        'rq_qty' => 1,
                        'unit' => 'Pieces',
                        'gross_weight' => null,
                        'net_weight' => (float) ($f['weight'] ?? 0),
                        'qty' => $qty,
                        'unit_price' => $price,
                        'gst_rate' => $gstRate,
                        'gst_type' => $gstType,
                        'tax_mode' => $taxMode,
                        'total_price' => $itemBase,
                        'tax_amount' => $itemTax,
                        'photo_path' => null,
                        'category_name' => $categoryName,
                        'brand_name' => ($b = trim((string) ($f['brand_name'] ?? ''))) !== '' ? mb_substr($b, 0, 100) : null,
                        'product_type' => trim($f['product_type'] ?? 'Individual Piece'),
                        'mrp' => $mrp,
                        'selling_price' => $sellingPrice,
                        'purchase_cost' => $purchaseCost,
                        'purchase_date' => $fgPurchaseDate ?? \App\Services\VariantService::normalizeOptionalDate(isset($f['purchase_date']) ? (string) $f['purchase_date'] : null),
                        'expiry_date' => $fgExpiryDate ?? \App\Services\VariantService::normalizeOptionalDate(isset($f['expiry_date']) ? (string) $f['expiry_date'] : null),
                    ];
                }
            }
        }

        // Backward compatibility fallback for single-item modal submissions
        if (empty($itemsToInsert) && !empty($_POST['variant_id']) && (float) ($_POST['qty'] ?? 0) > 0) {
            $varId = (int) $_POST['variant_id'];
            $qty = (float) $_POST['qty'];
            $price = (float) $_POST['unit_price'];
            $varName = DB::fetchValue('SELECT name FROM variants WHERE id = ?', [$varId]) ?: 'Product Item';
            $itemTotal = round($qty * $price, 2);
            $totalAmount += $itemTotal;
            $itemsToInsert[] = [
                'section_type' => 'rolls',
                'variant_id' => $varId,
                'item_name' => $varName,
                'item_code' => 'SKU-' . $varId,
                'hsn_code' => null,
                'specification' => '',
                'color' => null,
                'pattern' => null,
                'designs_count' => 1,
                'rq_qty' => 1,
                'unit' => 'pcs',
                'gross_weight' => null,
                'net_weight' => null,
                'qty' => $qty,
                'unit_price' => $price,
                'gst_rate' => 0.0,
                'gst_type' => 'Exempted',
                'tax_mode' => 'Exclude GST',
                'total_price' => $itemTotal,
                'tax_amount' => 0.0,
                'photo_path' => null,
                'category_name' => 'General',
                'product_type' => 'Item',
                'mrp' => null,
                'selling_price' => null,
            ];
        }

        $qtyMismatchWarning = null;
        if ($isProductAddingInvoice && $matchedPurchaseBillQty !== null) {
            $newTotalQty = array_reduce($itemsToInsert, fn($carry, $it) => $carry + (float) ($it['qty'] ?? 0), 0.0);
            $totalProductAddingQty = $alreadyAddedProductAddingQty + $newTotalQty;
            if (abs($totalProductAddingQty - $matchedPurchaseBillQty) > 0.0001) {
                $qtyMismatchWarning = "Quantity mismatch alert: Product Adding qty ({$totalProductAddingQty}) does not match Purchase Billing invoice qty ({$matchedPurchaseBillQty}) for invoice '{$supplierInvoiceNo}'. Saved with Qty Mismatch status.";
            }
        } elseif (!$isProductAddingInvoice && $matchedProductAddingQty !== null) {
            $newPurchaseBillingQty = array_reduce($itemsToInsert, fn($carry, $it) => $carry + (float) ($it['qty'] ?? 0), 0.0);
            if (abs($newPurchaseBillingQty - $matchedProductAddingQty) > 0.0001) {
                $qtyMismatchWarning = "Quantity mismatch alert: Purchase Billing invoice qty ({$newPurchaseBillingQty}) does not match Product Adding qty ({$matchedProductAddingQty}) for invoice '{$supplierInvoiceNo}'. Saved with Qty Mismatch status.";
            }
        }

        try {
            $attachmentPaths = $this->uploadBillAttachments();
        } catch (\RuntimeException $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect($createRedirect);
            return;
        }
        if (empty($attachmentPaths) && !empty($_POST['existing_attachment_paths']) && is_array($_POST['existing_attachment_paths'])) {
            foreach ($_POST['existing_attachment_paths'] as $existingAttPath) {
                $existingAttPath = trim((string) $existingAttPath);
                if ($existingAttPath !== '' && !str_contains($existingAttPath, '..')) {
                    $attachmentPaths[] = $existingAttPath;
                }
            }
            $attachmentPaths = array_values(array_unique($attachmentPaths));
        }
        if (empty($attachmentPaths) && $supplierInvoiceNo !== '') {
            $currentSourceModule = $isProductAddingInvoice ? 'product_adding' : 'purchase_billing';
            $matchedBillAtt = DB::fetch(
                "SELECT attachment_path, attachment_paths
                 FROM purchase_bills
                 WHERE concern_id = ? AND LOWER(TRIM(supplier_invoice_no)) = LOWER(TRIM(?))
                   AND COALESCE(NULLIF(source_module, ''), 'purchase_billing') != ?
                 ORDER BY id DESC LIMIT 1",
                [$cid, $supplierInvoiceNo, $currentSourceModule]
            );
            if ($matchedBillAtt) {
                $attachmentPaths = $this->getBillAttachmentPaths($matchedBillAtt);
            }
        }
        if ($supplierInvoiceNo !== '') {
            $currentSourceModule = $isProductAddingInvoice ? 'product_adding' : 'purchase_billing';
            $duplicateInvoice = DB::fetch(
                "SELECT id, bill_no FROM purchase_bills
                 WHERE concern_id = ?
                   AND LOWER(TRIM(COALESCE(supplier_invoice_no, ''))) = LOWER(TRIM(?))
                   AND COALESCE(NULLIF(source_module, ''), 'purchase_billing') = ?
                 LIMIT 1",
                [$cid, $supplierInvoiceNo, $currentSourceModule]
            );
            if ($duplicateInvoice) {
                $this->flash('error', "Duplicate Invoice Number: Invoice '{$supplierInvoiceNo}' already exists.");
                $this->redirect($createRedirect);
                return;
            }
        }
        if (empty($itemsToInsert)) {
            $rawTaxRow = [];
            foreach ([$simpleItemsRaw, $rollsRaw, $garmentOtherRaw, $finishedRaw] as $rawRows) {
                if (!is_array($rawRows)) {
                    continue;
                }
                foreach ($rawRows as $rawRow) {
                    if (is_array($rawRow)) {
                        $rawTaxRow = $rawRow;
                        break 2;
                    }
                }
            }
            $attachmentPath = $attachmentPaths[0] ?? null;
            $_SESSION['_purchase_validation_pending'] = [
                'module' => $isProductAddingInvoice ? 'product_adding' : 'purchase_billing',
                'bill' => [
                    'concern_id' => $cid,
                    'supplier_id' => $supplierId,
                    'supplier_invoice_no' => $supplierInvoiceNo,
                    'bill_date' => $billDate,
                    'notes' => $notes,
                    'payment_status' => $paymentStatus,
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $paymentReference,
                    'paid_amount' => $paidAmount,
                    'fabric_description' => $fabricDescription,
                    'attachment_path' => $attachmentPath,
                    'attachment_paths' => empty($attachmentPaths)
                        ? null
                        : json_encode($attachmentPaths, JSON_UNESCAPED_SLASHES),
                    'tax_mode' => $_POST['global_tax_mode'] ?? $rawTaxRow['tax_mode'] ?? 'Include GST',
                    'gst_type' => $_POST['global_gst_type'] ?? $rawTaxRow['gst'] ?? $rawTaxRow['gst_type'] ?? 'Exempted',
                    'tax_input_type' => $_POST['global_tax_input_type'] ?? $rawTaxRow['tax_input_type'] ?? 'Percentage',
                ],
            ];
            $this->flash('error', 'Please enter at least one item with quantity and price.');
            $this->redirect($createRedirect);
            return;
        }
        if (empty($attachmentPaths)) {
            $this->flash('error', 'Tax Invoice / Bill Attachment is required. Please upload at least one invoice file.');
            $this->redirect($createRedirect);
            return;
        }
        $attachmentPath = $attachmentPaths[0] ?? null;
        $attachmentPathsJson = empty($attachmentPaths)
            ? null
            : json_encode($attachmentPaths, JSON_UNESCAPED_SLASHES);

        $netAmount = round($totalAmount + $totalTax, 2);
        if ($paymentStatus === 'paid' && $paidAmount <= 0) {
            $paidAmount = $netAmount;
        }

        $confirmQtyMismatch = ($_POST['confirm_qty_mismatch'] ?? '') === '1';
        if ($qtyMismatchWarning !== null && !$confirmQtyMismatch) {
            $draftBill = [
                'concern_id' => $cid,
                'supplier_id' => $supplierId,
                'supplier_invoice_no' => $supplierInvoiceNo,
                'bill_date' => $billDate,
                'notes' => $notes,
                'payment_status' => $paymentStatus,
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference,
                'paid_amount' => $paidAmount,
                'attachment_path' => $attachmentPath,
                'attachment_paths' => $attachmentPathsJson,
            ];
            $draftItems = [];
            foreach ($itemsToInsert as $idx => $it) {
                $row = $it;
                $row['id'] = 'draft_' . ($idx + 1);
                if (!empty($it['catalog_draft']) && is_array($it['catalog_draft'])) {
                    $cd = $it['catalog_draft'];
                    $row['catalog_style_name'] = $cd['style_name'] ?? ($it['item_name'] ?? '');
                    $row['catalog_style_code'] = $cd['style_code'] ?? '';
                    $row['resolved_category_id'] = $cd['category_id'] ?? 0;
                    $row['resolved_subcategory_id'] = $cd['subcategory_id'] ?? 0;
                    $row['resolved_sub_sub_category_id'] = $cd['sub_sub_category_id'] ?? 0;
                    $row['variant_name'] = $cd['variant_name'] ?? ($it['item_name'] ?? '');
                    $row['variant_size'] = $cd['size'] ?? ($it['size'] ?? '');
                    $row['variant_cost_price'] = $it['purchase_cost'] ?? 0;
                    $row['variant_selling_price'] = $cd['selling_price'] ?? ($it['selling_price'] ?? 0);
                    $row['variant_mrp'] = $cd['mrp'] ?? ($it['mrp'] ?? 0);
                    $row['variant_weight'] = $cd['weight'] ?? 0;
                    $row['variant_attributes'] = json_encode($cd['custom_attributes'] ?? new \stdClass());
                    $row['purchase_date'] = $cd['creation_date'] ?? ($it['purchase_date'] ?? null);
                    $row['expiry_date'] = $cd['expiry_date'] ?? ($it['expiry_date'] ?? null);
                }
                $draftItems[] = $row;
            }
            $_SESSION['_qty_mismatch_pending'] = [
                'post' => $_POST,
                'attachmentPaths' => $attachmentPaths,
                'bill' => $draftBill,
                'items' => $draftItems,
                'warning' => $qtyMismatchWarning,
                'isProductAdding' => $isProductAddingInvoice,
            ];
            $this->redirect($createRedirect);
            return;
        }

        PurchaseBillSourceService::ensureSchema();
        \App\Services\VariantService::beginBatchCache();
        $refCache = $this->buildProductAddingReferenceCache($cid);
        DB::beginTransaction();
        try {
            $billNo = NumberSeries::getNext($cid, 'PO');
            $catalogCache = [];
            foreach ($itemsToInsert as &$item) {
                if (!empty($item['catalog_draft']) && is_array($item['catalog_draft'])) {
                    $mappedProduct = $this->createProductAddingCatalogVariant(
                        $cid,
                        $item['catalog_draft'],
                        max(0.0, (float) ($item['purchase_cost'] ?? 0)),
                        $catalogCache,
                        $refCache
                    );
                    $item['catalog_id'] = $mappedProduct['catalog_id'];
                    $item['variant_id'] = $mappedProduct['variant_id'];
                    $item['item_code'] = $mappedProduct['product_code'];
                    $item['category_name'] = $mappedProduct['category_name'];
                    unset($item['catalog_draft']);
                }
            }
            unset($item);

            DB::query(
                'INSERT INTO purchase_bills (
                    concern_id, bill_no, supplier_invoice_no, source_module, supplier_id, bill_date,
                    total_amount, tax_amount, net_amount, payment_status, payment_method, payment_reference, paid_amount,
                    inward_status, notes, attachment_path, attachment_paths, fabric_description, created_by, created_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [
                    $cid, $billNo, $supplierInvoiceNo, $isProductAddingInvoice ? 'product_adding' : 'purchase_billing', $supplierId, $billDate,
                    $totalAmount, $totalTax, $netAmount, $paymentStatus, $paymentMethod, $paymentReference, $paidAmount,
                    $inwardStatus, $notes, $attachmentPath, $attachmentPathsJson, $fabricDescription, Auth::id()
                ]
            );
            $billId = (int) DB::lastInsertId();

            $insertItemStmt = DB::pdo()->prepare(
                'INSERT INTO purchase_bill_items (
                    concern_id, purchase_bill_id, catalog_id, variant_id, section_type, item_name, item_code,
                    hsn_code, specification, color, pattern, designs_count, rq_qty, unit,
                    gross_weight, net_weight, qty, inward_status, unit_price, gst_rate, gst_type, tax_mode, total_price, tax_amount,
                    photo_path, category_name, brand_name, product_type, mrp, selling_price, purchase_date, expiry_date
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insertHsnStmt = DB::pdo()->prepare(
                "INSERT INTO hsn_masters (concern_id, code_type, hsn_code, description, gst_rate, created_at) VALUES (?, 'HSN', ?, ?, ?, NOW())"
            );

            foreach ($itemsToInsert as $item) {
                $insertItemStmt->execute([
                    $cid,
                    $billId,
                    !empty($item['catalog_id']) ? (int) $item['catalog_id'] : null,
                    $item['variant_id'],
                    $item['section_type'],
                    $item['item_name'],
                    $item['item_code'],
                    $item['hsn_code'],
                    $item['specification'],
                    $item['color'],
                    $item['pattern'],
                    $item['designs_count'],
                    $item['rq_qty'],
                    $item['unit'],
                    $item['gross_weight'],
                    $item['net_weight'],
                    $item['qty'],
                    $inwardStatus,
                    $item['unit_price'],
                    $item['gst_rate'],
                    $item['gst_type'],
                    $item['tax_mode'],
                    $item['total_price'],
                    $item['tax_amount'],
                    $item['photo_path'],
                    $item['category_name'],
                    $item['brand_name'] ?? null,
                    $item['product_type'],
                    $item['mrp'],
                    $item['selling_price'],
                    $item['purchase_date'] ?? null,
                    $item['expiry_date'] ?? null,
                ]);
                $purchaseItemId = (int) DB::lastInsertId();

                // If bill was directly marked completed upon creation, inward finished goods to stock ledger
                if ($inwardStatus === 'completed' && !empty($item['variant_id']) && $item['section_type'] === 'finished_goods') {
                    try {
                        StockService::move(
                            $cid,
                            (int) $item['variant_id'],
                            'Main Store',
                            (float) $item['qty'],
                            0.0,
                            'Purchase Inward',
                            $billId,
                            "Purchase Inward from Bill #{$billNo}"
                        );
                    } catch (\Exception $stockEx) {
                        // Stock movement logged or skipped if zero
                    }
                }

                // Ensure newly recorded HSN code is preserved in HSN master for future use
                if (!empty($item['hsn_code']) && $item['hsn_code'] !== '-') {
                    $hsnKey = strtoupper(trim((string) $item['hsn_code']));
                    if (!isset($refCache['hsn_all_codes'][$hsnKey])) {
                        $insertHsnStmt->execute([
                            $cid,
                            $item['hsn_code'],
                            $item['item_name'] ?? 'Recorded HSN',
                            isset($item['gst_rate']) && $item['gst_rate'] !== '' ? $item['gst_rate'] : null
                        ]);
                        $refCache['hsn_all_codes'][$hsnKey] = true;
                    }
                }
            }

            if (!empty($lockedBill['exchange_damage_id']) && !empty($insertedReplacementItems)) {
                $firstRep = $insertedReplacementItems[0];
                $totalRepQty = array_sum(array_column($insertedReplacementItems, 'qty'));
                $totalRepWeight = array_sum(array_column($insertedReplacementItems, 'weight'));
                DB::query(
                    "UPDATE purchase_damage_exchanges
                     SET replacement_bill_id = ?,
                         replacement_purchase_bill_item_id = ?,
                         replacement_item_name = ?,
                         replacement_item_code = ?,
                         replacement_qty = ?,
                         replacement_weight = ?,
                         replacement_unit_price = ?
                     WHERE damage_id = ? AND concern_id = ?",
                    [
                        $billId,
                        $firstRep['id'],
                        $firstRep['item_name'],
                        $firstRep['item_code'] !== '' ? $firstRep['item_code'] : null,
                        $totalRepQty,
                        $totalRepWeight,
                        $firstRep['unit_price'],
                        (int) $lockedBill['exchange_damage_id'],
                        $cid,
                    ]
                );
            }

            DB::commit();
            \App\Services\VariantService::endBatchCache();

            // Incrementally synchronize fabric roll specifications for this bill's roll items
            RollRegistryService::syncForBill($cid, $billId);

            $hasRolls = false;
            $hasOther = false;
            $hasFg = false;
            foreach ($itemsToInsert as $it) {
                if ($it['section_type'] === 'rolls') {
                    $hasRolls = true;
                } elseif ($it['section_type'] === 'garment_other') {
                    $hasOther = true;
                } elseif ($it['section_type'] === 'finished_goods') {
                    $hasFg = true;
                }
            }

            if ($hasRolls) {
                $targetTab = 'purchase_raw';
                $targetSubtab = 'rolls';
            } elseif ($hasOther) {
                $targetTab = 'purchase_raw';
                $targetSubtab = 'garment_other';
            } elseif ($hasFg) {
                $targetTab = 'purchase_fg';
                $targetSubtab = '';
            } else {
                $targetTab = 'purchase_raw';
                $targetSubtab = 'rolls';
            }

            $this->flash('success', "Production Purchase '{$billNo}' recorded successfully!");
            if ($qtyMismatchWarning !== null) {
                $this->flash('warning', $qtyMismatchWarning);
            }
            $this->redirect($isProductAddingInvoice ? $successRedirect . '?bill_id=' . $billId : $successRedirect);
        } catch (Exception $e) {
            DB::rollBack();
            \App\Services\VariantService::endBatchCache();
            $this->flash('error', 'Error recording production purchase: ' . $e->getMessage());
            $this->redirect($createRedirect);
        }
    }

    public function confirmMismatchBill(): void
    {
        $this->validateCsrf();
        $payload = $_SESSION['_qty_mismatch_confirm_payload'] ?? null;
        unset($_SESSION['_qty_mismatch_confirm_payload']);
        if (empty($payload) || empty($payload['post']) || !is_array($payload['post'])) {
            $this->flash('error', 'Pending submission expired. Please review the form and save again.');
            $isPa = str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), 'product_adding');
            $this->redirect($isPa ? '/m/product_adding/create' : '/m/purchase_billing/create');
            return;
        }
        $_POST = $payload['post'];
        $_POST['confirm_qty_mismatch'] = '1';
        $_POST['existing_attachment_paths'] = $payload['attachmentPaths'] ?? [];
        $_POST['csrf_token'] = Auth::csrfToken();
        $this->storeBill();
    }

    private function buildProductAddingReferenceCache(int $concernId): array
    {
        $catRows = DB::fetchAll(
            'SELECT id, concern_id, name FROM categories ORDER BY (concern_id = ?) DESC, id ASC',
            [$concernId]
        );
        $categoriesById = [];
        $categoriesByName = [];
        foreach ($catRows as $r) {
            $categoriesById[(int) $r['id']] = $r;
            $n = mb_strtolower(trim((string) ($r['name'] ?? '')), 'UTF-8');
            if ($n !== '' && !isset($categoriesByName[$n])) {
                $categoriesByName[$n] = $r;
            }
        }

        $subRows = DB::fetchAll(
            'SELECT s.id, s.concern_id, s.category_id, s.name, c.name AS category_name
             FROM subcategories s
             JOIN categories c ON c.id = s.category_id
             ORDER BY (s.concern_id = ?) DESC, s.id ASC',
            [$concernId]
        );
        $subcategoriesById = [];
        foreach ($subRows as $r) {
            $subcategoriesById[(int) $r['id']] = $r;
        }

        $subSubRows = DB::fetchAll(
            'SELECT ss.id, ss.concern_id, ss.subcategory_id, ss.name, s.name AS subcategory_name
             FROM sub_subcategories ss
             JOIN subcategories s ON s.id = ss.subcategory_id
             ORDER BY (ss.concern_id = ?) DESC, ss.id ASC',
            [$concernId]
        );
        $subSubcategoriesById = [];
        foreach ($subSubRows as $r) {
            $subSubcategoriesById[(int) $r['id']] = $r;
        }

        $hsnRates = \App\Services\HsnLookupService::getGstRateMap($concernId);
        $hsnAllRows = DB::fetchAll(
            'SELECT hsn_code FROM hsn_masters WHERE concern_id = ? OR concern_id IS NULL',
            [$concernId]
        );
        $hsnAllCodes = [];
        foreach ($hsnAllRows as $hr) {
            $hc = strtoupper(trim((string) ($hr['hsn_code'] ?? '')));
            if ($hc !== '') {
                $hsnAllCodes[$hc] = true;
            }
        }

        $attrRows = DB::fetchAll(
            'SELECT attribute_type, attribute_value FROM product_attributes
             WHERE concern_id = ? OR concern_id = 1 OR concern_id IS NULL',
            [$concernId]
        );
        $allowedAttrTypes = ['size' => true, 'color' => true];
        $knownAttrValues = [];
        foreach ($attrRows as $ar) {
            $t = strtolower(trim((string) ($ar['attribute_type'] ?? '')));
            if ($t === '') {
                continue;
            }
            $allowedAttrTypes[$t] = true;
            $parts = preg_split('/[,;|]+/', (string) ($ar['attribute_value'] ?? ''));
            foreach ($parts as $part) {
                $pv = strtolower(trim($part));
                if ($pv !== '') {
                    $knownAttrValues[$t][$pv] = true;
                }
            }
        }
        $attrNextSortOrder = (int) DB::fetchValue(
            'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_attributes WHERE concern_id = ?',
            [$concernId]
        );

        $catStyleRows = DB::fetchAll(
            "SELECT style_code FROM catalogs WHERE concern_id = ? AND source_module = 'product_adding'",
            [$concernId]
        );
        $existingCatalogStyles = [];
        foreach ($catStyleRows as $csr) {
            $sc = strtolower(trim((string) ($csr['style_code'] ?? '')));
            if ($sc !== '') {
                $existingCatalogStyles[$sc] = true;
            }
        }

        return [
            'categories_by_id' => $categoriesById,
            'categories_by_name' => $categoriesByName,
            'subcategories_by_id' => $subcategoriesById,
            'subcategories_all' => $subRows,
            'sub_subcategories_by_id' => $subSubcategoriesById,
            'sub_subcategories_all' => $subSubRows,
            'hsn_rates' => $hsnRates,
            'hsn_all_codes' => $hsnAllCodes,
            'allowed_attribute_types' => $allowedAttrTypes,
            'known_attr_values' => $knownAttrValues,
            'attr_next_sort_order' => $attrNextSortOrder,
            'existing_catalog_styles' => $existingCatalogStyles,
        ];
    }

    private function createProductAddingCatalogVariant(int $concernId, array $draft, float $supplierCost, array &$catalogCache, ?array &$refCache = null): array
    {
        $styleCode = strtoupper(trim((string) ($draft['style_code'] ?? '')));
        $styleName = trim((string) ($draft['style_name'] ?? ''));
        $variantName = trim((string) ($draft['variant_name'] ?? ''));
        $requestedCode = strtoupper(trim((string) ($draft['product_code'] ?? '')));
        $categoryId = (int) ($draft['category_id'] ?? 0);
        $subcategoryId = (int) ($draft['subcategory_id'] ?? 0) ?: null;
        $subSubcategoryId = (int) ($draft['sub_sub_category_id'] ?? 0) ?: null;
        $categoryNameInput = trim((string) ($draft['category_name'] ?? ''));
        $subcategoryNameInput = trim((string) ($draft['subcategory_name'] ?? ''));
        $subSubcategoryNameInput = trim((string) ($draft['sub_subcategory_name'] ?? ''));
        if ($variantName === '' && $subSubcategoryNameInput !== '') {
            $variantName = $subSubcategoryNameInput;
        }
        if ($styleName === '' && $subSubcategoryNameInput !== '') {
            $styleName = $subSubcategoryNameInput;
        }
        $size = trim((string) ($draft['size'] ?? ''));
        $color = trim((string) ($draft['color'] ?? ''));
        $weight = (float) ($draft['weight'] ?? 0);
        $hsnCode = strtoupper(trim((string) ($draft['hsn_code'] ?? '')));
        $sellingPrice = (float) ($draft['selling_price'] ?? 0);
        $mrp = (float) ($draft['mrp'] ?? 0);

        if ($styleName === '' && $variantName !== '') {
            $styleName = $variantName;
        }
        if (mb_strlen($styleName) < 2 || mb_strlen($styleName) > 150) {
            throw new Exception('Enter a product name between 2 and 150 characters.');
        }
        if ($styleCode === '') {
            $prefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', $styleName) ?: 'PRD');
            $styleCode = substr($prefix, 0, 8) . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        }
        if (strlen($styleCode) > 50) {
            $styleCode = substr($styleCode, 0, 50);
        }
        if ($sellingPrice <= 0 || ($mrp > 0 && $mrp < $sellingPrice)) {
            throw new Exception('New catalog pricing must have Selling Price > 0 and MRP >= Selling Price.');
        }
        if ($size === '') {
            $size = 'Free Size';
        }
        if ($color === '') {
            $color = 'Standard';
        }
        if (mb_strlen($size) > 50 || mb_strlen($color) > 100 || $weight < 0 || $weight > 999999) {
            throw new Exception('Choose a valid size and color for the new catalog variant.');
        }
        if ($variantName === '') {
            $variantName = $styleName;
        }
        if (mb_strlen($variantName) < 2 || mb_strlen($variantName) > 150) {
            throw new Exception('Variant name must be between 2 and 150 characters.');
        }
        if ($requestedCode !== '' && strlen($requestedCode) > 50) {
            throw new Exception('Product Code must be 50 characters or fewer.');
        }
        if ($hsnCode !== '' && !preg_match('/^\d{4}(?:\d{2}){0,2}$/', $hsnCode)) {
            throw new Exception('Enter a valid 4-, 6-, or 8-digit HSN code.');
        }

        if ($refCache !== null) {
            $category = $categoryId > 0 ? ($refCache['categories_by_id'][$categoryId] ?? null) : null;
            if (!$category && $categoryNameInput !== '') {
                $catNameKey = mb_strtolower(trim($categoryNameInput), 'UTF-8');
                $category = $refCache['categories_by_name'][$catNameKey] ?? null;
                if ($category) {
                    $categoryId = (int) $category['id'];
                }
            }
        } else {
            $category = $categoryId > 0 ? DB::fetch(
                "SELECT id, name FROM categories WHERE id = ?",
                [$categoryId]
            ) : null;
            if (!$category && $categoryNameInput !== '') {
                $category = DB::fetch(
                    "SELECT id, name FROM categories
                     WHERE LOWER(TRIM(name)) = LOWER(TRIM(?))
                     ORDER BY concern_id = ? DESC, id ASC LIMIT 1",
                    [$categoryNameInput, $concernId]
                );
                if ($category) {
                    $categoryId = (int) $category['id'];
                }
            }
        }
        if (!$category) {
            throw new Exception('Select a valid Category created in Catalog Management.');
        }

        $subcategory = null;
        if ($refCache !== null) {
            $catNameLower = mb_strtolower(trim((string) $category['name']), 'UTF-8');
            if ($subcategoryId) {
                $candSub = $refCache['subcategories_by_id'][$subcategoryId] ?? null;
                if ($candSub && ((int) $candSub['category_id'] === $categoryId || mb_strtolower(trim((string) $candSub['category_name']), 'UTF-8') === $catNameLower)) {
                    $subcategory = $candSub;
                }
                if (!$subcategory) {
                    throw new Exception('The selected subcategory does not belong to the chosen main category.');
                }
            } elseif ($subcategoryNameInput !== '') {
                $subNameLower = mb_strtolower(trim($subcategoryNameInput), 'UTF-8');
                foreach ($refCache['subcategories_all'] as $candSub) {
                    if (((int) $candSub['category_id'] === $categoryId || mb_strtolower(trim((string) $candSub['category_name']), 'UTF-8') === $catNameLower)
                        && mb_strtolower(trim((string) $candSub['name']), 'UTF-8') === $subNameLower) {
                        $subcategory = $candSub;
                        break;
                    }
                }
                if ($subcategory) {
                    $subcategoryId = (int) $subcategory['id'];
                } else {
                    throw new Exception('Select a valid Subcategory created in Catalog Management.');
                }
            }
        } else {
            if ($subcategoryId) {
                $subcategory = DB::fetch(
                    "SELECT s.id, s.name FROM subcategories s
                     JOIN categories c ON c.id = s.category_id
                     WHERE s.id = ? AND (s.category_id = ? OR LOWER(TRIM(c.name)) = LOWER(TRIM(?)))",
                    [$subcategoryId, $categoryId, $category['name']]
                );
                if (!$subcategory) {
                    throw new Exception('The selected subcategory does not belong to the chosen main category.');
                }
            } elseif ($subcategoryNameInput !== '') {
                $subcategory = DB::fetch(
                    "SELECT s.id, s.name FROM subcategories s
                     JOIN categories c ON c.id = s.category_id
                     WHERE (s.category_id = ? OR LOWER(TRIM(c.name)) = LOWER(TRIM(?)))
                       AND LOWER(TRIM(s.name)) = LOWER(TRIM(?))
                     ORDER BY s.concern_id = ? DESC, s.id ASC LIMIT 1",
                    [$categoryId, $category['name'], $subcategoryNameInput, $concernId]
                );
                if ($subcategory) {
                    $subcategoryId = (int) $subcategory['id'];
                } else {
                    throw new Exception('Select a valid Subcategory created in Catalog Management.');
                }
            }
        }

        $subSubcategory = null;
        if ($refCache !== null) {
            if ($subSubcategoryId) {
                if (!$subcategoryId) {
                    throw new Exception('Choose a subcategory before selecting an Item Name.');
                }
                $subNameLower = mb_strtolower(trim((string) $subcategory['name']), 'UTF-8');
                $candSs = $refCache['sub_subcategories_by_id'][$subSubcategoryId] ?? null;
                if ($candSs && ((int) $candSs['subcategory_id'] === $subcategoryId || mb_strtolower(trim((string) $candSs['subcategory_name']), 'UTF-8') === $subNameLower)) {
                    $subSubcategory = $candSs;
                }
                if (!$subSubcategory) {
                    throw new Exception('The selected Item Name does not belong to the chosen subcategory.');
                }
            } elseif ($subSubcategoryNameInput !== '') {
                if (!$subcategoryId) {
                    throw new Exception('Select a subcategory before selecting an Item Name.');
                }
                $subNameLower = mb_strtolower(trim((string) $subcategory['name']), 'UTF-8');
                $ssNameLower = mb_strtolower(trim($subSubcategoryNameInput), 'UTF-8');
                foreach ($refCache['sub_subcategories_all'] as $candSs) {
                    if (((int) $candSs['subcategory_id'] === $subcategoryId || mb_strtolower(trim((string) $candSs['subcategory_name']), 'UTF-8') === $subNameLower)
                        && mb_strtolower(trim((string) $candSs['name']), 'UTF-8') === $ssNameLower) {
                        $subSubcategory = $candSs;
                        break;
                    }
                }
                if ($subSubcategory) {
                    $subSubcategoryId = (int) $subSubcategory['id'];
                } else {
                    throw new Exception('Select a valid Item Name created in Catalog Management.');
                }
            }
        } else {
            if ($subSubcategoryId) {
                if (!$subcategoryId) {
                    throw new Exception('Choose a subcategory before selecting an Item Name.');
                }
                $subSubcategory = DB::fetch(
                    'SELECT ss.id, ss.name FROM sub_subcategories ss
                     JOIN subcategories s ON s.id = ss.subcategory_id
                     WHERE ss.id = ? AND (ss.subcategory_id = ? OR LOWER(TRIM(s.name)) = LOWER(TRIM(?)))',
                    [$subSubcategoryId, $subcategoryId, $subcategory['name']]
                );
                if (!$subSubcategory) {
                    throw new Exception('The selected Item Name does not belong to the chosen subcategory.');
                }
            } elseif ($subSubcategoryNameInput !== '') {
                if (!$subcategoryId) {
                    throw new Exception('Select a subcategory before selecting an Item Name.');
                }
                $subSubcategory = DB::fetch(
                    "SELECT ss.id, ss.name FROM sub_subcategories ss
                     JOIN subcategories s ON s.id = ss.subcategory_id
                     WHERE (ss.subcategory_id = ? OR LOWER(TRIM(s.name)) = LOWER(TRIM(?)))
                       AND LOWER(TRIM(ss.name)) = LOWER(TRIM(?))
                     ORDER BY ss.concern_id = ? DESC, ss.id ASC LIMIT 1",
                    [$subcategoryId, $subcategory['name'], $subSubcategoryNameInput, $concernId]
                );
                if ($subSubcategory) {
                    $subSubcategoryId = (int) $subSubcategory['id'];
                } else {
                    throw new Exception('Select a valid Item Name created in Catalog Management.');
                }
            }
        }
        if (!$subSubcategoryId) {
            throw new Exception('Item Name is required. Select a valid Item Name created in Catalog Management.');
        }

        $gstRate = 0.0;
        if ($hsnCode !== '') {
            if ($refCache !== null && array_key_exists($hsnCode, $refCache['hsn_rates'])) {
                $gstRate = (float) $refCache['hsn_rates'][$hsnCode];
            } elseif ($refCache !== null) {
                $fallbackRate = (float) ($draft['gst_rate'] ?? 0);
                $gstRate = ($fallbackRate >= 0 && $fallbackRate <= 100) ? $fallbackRate : 0.0;
            } else {
                $hsn = DB::fetch(
                    "SELECT gst_rate FROM hsn_masters
                     WHERE hsn_code = ? AND code_type = 'HSN' AND is_active = 1
                       AND (concern_id = ? OR concern_id IS NULL)
                     ORDER BY concern_id IS NULL ASC LIMIT 1",
                    [$hsnCode, $concernId]
                );
                if ($hsn && $hsn['gst_rate'] !== null && $hsn['gst_rate'] !== '') {
                    $gstRate = (float) $hsn['gst_rate'];
                } else {
                    $fallbackRate = (float) ($draft['gst_rate'] ?? 0);
                    $gstRate = ($fallbackRate >= 0 && $fallbackRate <= 100) ? $fallbackRate : 0.0;
                }
            }
        }

        $customAttributes = $draft['custom_attributes'] ?? [];
        if (!is_array($customAttributes)) {
            throw new Exception('Submitted product attributes are invalid.');
        }
        if ($refCache !== null) {
            $allowedAttributeTypes = $refCache['allowed_attribute_types'];
        } else {
            $allowedAttributeTypes = ['size' => true, 'color' => true];
            $attributeTypes = DB::fetchAll(
                'SELECT DISTINCT attribute_type FROM product_attributes
                 WHERE concern_id = ? OR concern_id = 1 OR concern_id IS NULL',
                [$concernId]
            );
            foreach ($attributeTypes as $attributeType) {
                $type = strtolower(trim((string) ($attributeType['attribute_type'] ?? '')));
                if ($type !== '') {
                    $allowedAttributeTypes[$type] = true;
                }
            }
        }
        $normalizedAttributes = [];
        foreach ($customAttributes as $type => $value) {
            $type = strtolower(trim((string) $type));
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '') {
                continue;
            }
            if ($type === '' ||
                    !isset($allowedAttributeTypes[$type]) ||
                    strlen($type) > 50 ||
                    mb_strlen($value) > 100 ||
                    in_array($type, ['hsn', 'weight', 'allocated_qty', 'custom_attributes'], true)) {
                throw new Exception('A submitted product attribute is invalid.');
            }
            $normalizedAttributes[$type] = $value;
        }

        $styleKey = strtolower($styleCode);
        if (isset($catalogCache[$styleKey])) {
            $cached = $catalogCache[$styleKey];
            if (
                $cached['style_name'] !== $styleName ||
                $cached['category_id'] !== $categoryId ||
                $cached['subcategory_id'] !== $subcategoryId ||
                $cached['sub_sub_category_id'] !== $subSubcategoryId
            ) {
                throw new Exception('A style code can only be reused for variants with the same name and category hierarchy.');
            }
        } else {
            if ($refCache !== null) {
                if (isset($refCache['existing_catalog_styles'][$styleKey])) {
                    $styleCode = substr($styleCode, 0, 44) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
                }
                $refCache['existing_catalog_styles'][strtolower($styleCode)] = true;
            } else {
                if (DB::fetchValue(
                    "SELECT id FROM catalogs WHERE concern_id = ? AND style_code = ? AND source_module = 'product_adding' LIMIT 1",
                    [$concernId, $styleCode]
                )) {
                    $styleCode = substr($styleCode, 0, 44) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
                }
            }

            $categoryCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $category['name']) ?: 'CAT');
            $subcategoryCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($subcategory['name'] ?? '')) ?: 'SUB');
            $subSubcategoryCode = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($subSubcategory['name'] ?? '')) ?: 'IN');
            $shortCode = substr($categoryCode, 0, 2) . substr($subcategoryCode, 0, 2) . substr($subSubcategoryCode, 0, 2);
            $hierarchyPath = implode(' > ', array_filter([
                $category['name'] ?? '',
                $subcategory['name'] ?? '',
                $subSubcategory['name'] ?? '',
            ]));

            DB::query(
                "INSERT INTO catalogs (
                    concern_id, code, style_code, short_code, category_id, subcategory_id, sub_sub_category_id,
                    main_category_code, sub_category_code, sub_sub_category_code, hierarchy_path,
                    hsn_code, gst_rate, sizes, status, source_module, name, created_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', 'product_adding', ?, NOW())",
                [
                    $concernId,
                    $styleCode,
                    $styleCode,
                    $shortCode,
                    $categoryId,
                    $subcategoryId,
                    $subSubcategoryId,
                    substr($categoryCode, 0, 10),
                    substr($subcategoryCode, 0, 10),
                    substr($subSubcategoryCode, 0, 10),
                    $hierarchyPath,
                    $hsnCode,
                    $gstRate,
                    json_encode([$size]),
                    $styleName,
                ]
            );
            $catalogCache[$styleKey] = [
                'catalog_id' => (int) DB::lastInsertId(),
                'style_name' => $styleName,
                'category_id' => $categoryId,
                'subcategory_id' => $subcategoryId,
                'sub_sub_category_id' => $subSubcategoryId,
                'hsn_code' => $hsnCode,
                'gst_rate' => $gstRate,
                'category_name' => (string) $category['name'],
                'sizes' => [$size],
            ];
        }

        $catalog = &$catalogCache[$styleKey];
        if (!in_array($size, $catalog['sizes'], true)) {
            $catalog['sizes'][] = $size;
            DB::query('UPDATE catalogs SET sizes = ? WHERE id = ?', [json_encode($catalog['sizes']), $catalog['catalog_id']]);
        }

        $resolvedVariant = \App\Services\VariantService::findOrCreate($concernId, [
            'catalog_id' => $catalog['catalog_id'],
            'name' => $variantName,
            'category_id' => $categoryId,
            'subcategory_id' => $subcategoryId,
            'sub_sub_category_id' => $subSubcategoryId,
            'brand_id' => $draft['brand_id'] ?? null,
            'brand_name' => $draft['brand_name'] ?? '',
            'size' => $size,
            'color' => $color,
            'hsn_code' => $hsnCode,
            'weight' => $weight,
            'weight_unit' => 'kg',
            'cost_price' => $supplierCost,
            'price' => $sellingPrice,
            'mrp' => $mrp,
            'creation_date' => $draft['creation_date'] ?? null,
            'expiry_date' => $draft['expiry_date'] ?? null,
            'allow_empty_creation_date' => array_key_exists('allow_empty_creation_date', $draft) ? !empty($draft['allow_empty_creation_date']) : true,
            'custom_attributes' => $normalizedAttributes,
        ]);
        $variantId = (int) $resolvedVariant['variant_id'];
        $productCode = (string) $resolvedVariant['product_code'];
        $resolvedCatalogId = (int) ($resolvedVariant['catalog_id'] ?: $catalog['catalog_id']);

        $attributeValues = array_merge(['size' => $size, 'color' => $color], $normalizedAttributes);
        foreach ($attributeValues as $type => $value) {
            if ($refCache !== null) {
                $typeKey = strtolower(trim((string) $type));
                $valKey = strtolower(trim((string) $value));
                if (!isset($refCache['known_attr_values'][$typeKey][$valKey])) {
                    $sortOrder = $refCache['attr_next_sort_order']++;
                    DB::query(
                        'INSERT INTO product_attributes (concern_id, attribute_type, attribute_name, attribute_value, sort_order)
                         VALUES (?, ?, ?, ?, ?)',
                        [$concernId, $type, ucfirst($type), $value, $sortOrder]
                    );
                    $refCache['known_attr_values'][$typeKey][$valKey] = true;
                    $refCache['allowed_attribute_types'][$typeKey] = true;
                }
            } else {
                $knownRows = DB::fetchAll(
                    'SELECT attribute_value FROM product_attributes
                     WHERE (concern_id = ? OR concern_id = 1 OR concern_id IS NULL)
                       AND LOWER(TRIM(attribute_type)) = LOWER(TRIM(?))',
                    [$concernId, $type]
                );
                $exists = false;
                foreach ($knownRows as $knownRow) {
                    $knownValues = preg_split('/[,;|]+/', (string) ($knownRow['attribute_value'] ?? ''));
                    foreach ($knownValues as $knownValue) {
                        if (strcasecmp(trim($knownValue), $value) === 0) {
                            $exists = true;
                            break 2;
                        }
                    }
                }
                if (!$exists) {
                    $sortOrder = (int) DB::fetchValue(
                        'SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_attributes WHERE concern_id = ?',
                        [$concernId]
                    );
                    DB::query(
                        'INSERT INTO product_attributes (concern_id, attribute_type, attribute_name, attribute_value, sort_order)
                         VALUES (?, ?, ?, ?, ?)',
                        [$concernId, $type, ucfirst($type), $value, $sortOrder]
                    );
                }
            }
        }

        return [
            'catalog_id' => $resolvedCatalogId,
            'variant_id' => $variantId,
            'product_code' => $productCode,
            'category_name' => $catalog['category_name'],
        ];
    }

    private function parseSimplePurchaseItems(array $rawItems, float &$totalAmount, float &$totalTax): array
    {
        $items = [];
        $typeLabels = [
            'rolls' => 'Fabric',
            'garment_other' => 'Other Garments Supply',
            'finished_goods' => 'Finished Goods',
        ];

        foreach ($rawItems as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sectionType = trim((string) ($row['product_type'] ?? 'rolls'));
            if (!isset($typeLabels[$sectionType])) {
                $sectionType = 'rolls';
            }
            $name = trim((string) ($row['name'] ?? ($row['item_name'] ?? '')));
            $qty = (float) ($row['qty'] ?? ($row['quantity'] ?? 0));
            $price = (float) ($row['price'] ?? ($row['unit_price'] ?? 0));

            if ($name === '' || $qty <= 0 || $price <= 0) {
                continue;
            }

            $hsnCode = trim((string) ($row['hsn'] ?? ($row['hsn_code'] ?? '')));
            $taxMode = trim((string) ($row['tax_mode'] ?? 'Include GST'));
            $gstType = trim((string) ($row['gst'] ?? ($row['gst_type'] ?? 'Exempted')));
            $taxType = trim((string) ($row['tax_input_type'] ?? 'Percentage'));
            $sgstVal = (float) ($row['sgst'] ?? 0);
            $cgstVal = (float) ($row['cgst'] ?? 0);
            $igstVal = (float) ($row['igst'] ?? 0);
            $fallback = (float) ($row['gst_rate'] ?? 0);

            $calc = $this->calculateLineTax(1, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
            $totalAmount += $calc['itemBase'];
            $totalTax += $calc['itemTax'];

            $items[] = [
                'section_type' => $sectionType,
                'variant_id' => null,
                'catalog_id' => null,
                'item_name' => $name,
                'item_code' => '',
                'hsn_code' => $hsnCode ?: null,
                'specification' => '',
                'color' => null,
                'pattern' => null,
                'designs_count' => 1,
                'rq_qty' => $sectionType === 'rolls' ? max(1, (int) round($qty)) : 1,
                'unit' => $sectionType === 'rolls' ? 'Rolls' : 'Pieces',
                'gross_weight' => null,
                'net_weight' => null,
                'qty' => $qty,
                'unit_price' => round($price / $qty, 2),
                'gst_rate' => $calc['gstRate'],
                'gst_type' => $gstType,
                'tax_mode' => $taxMode,
                'total_price' => $calc['itemBase'],
                'tax_amount' => $calc['itemTax'],
                'photo_path' => null,
                'category_name' => $typeLabels[$sectionType],
                'product_type' => $typeLabels[$sectionType],
                'mrp' => null,
                'selling_price' => null,
            ];
        }

        return $items;
    }

    public function updateBill(): void
    {
        $this->validateCsrf();
        $isProductAddingEdit = ($_POST['product_adding_redirect'] ?? '') === '1';
        if ($isProductAddingEdit) {
            PurchaseBillSourceService::ensureSchema();
        }
        $billId = (int) ($_POST['bill_id'] ?? 0);
        $cid = Auth::concernId() ?: (int) ($_POST['concern_id'] ?? 0);
        $billListUrl = $isProductAddingEdit ? '/m/product_adding' : '/m/purchase_billing';
        $editBillUrl = $isProductAddingEdit
            ? '/m/product_adding/edit_purchase_bill?id=' . $billId
            : '/m/purchase_billing/edit?id=' . $billId;

        if (!$billId) {
            $this->flash('error', 'Invalid purchase bill ID.');
            $this->redirect($billListUrl);
            return;
        }

        $bill = null;
        if ($cid) {
            $bill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ? AND concern_id = ?', [$billId, $cid]);
        } else {
            $bill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ?', [$billId]);
            if ($bill) {
                $cid = (int) $bill['concern_id'];
            }
        }

        if (!$bill) {
            $this->flash('error', 'Purchase Bill not found or access denied.');
            $this->redirect($billListUrl);
            return;
        }
        if (
            $isProductAddingEdit &&
            !in_array($bill['source_module'] ?? '', ['purchase_billing', 'product_adding'], true)
        ) {
            $this->flash('error', 'Only Product Adding or Purchase Billing invoices can be edited from Product Adding.');
            $this->redirect($billListUrl);
            return;
        }

        $isExchangeBill = !empty($bill['exchange_damage_id']);
        $supplierId = (int) ($_POST['supplier_id'] ?? ($bill['supplier_id'] ?? 0));
        if ($supplierId <= 0 && !$isExchangeBill && !$isProductAddingEdit) {
            $this->flash('error', 'Please select a registered supplier.');
            $this->redirect($editBillUrl);
            return;
        }
        $supplierId = $supplierId > 0 ? $supplierId : null;

        $billDate = !empty($_POST['bill_date']) ? $_POST['bill_date'] : $bill['bill_date'];
        $isDirectStockBill = str_starts_with((string) ($bill['bill_no'] ?? ''), 'STK-')
            || stripos((string) ($bill['notes'] ?? ''), 'Direct Purchase Stock Entry') !== false;
        $supplierInvoiceNo = mb_strtoupper(trim((string) ($_POST['supplier_invoice_no'] ?? '')), 'UTF-8');
        if ($supplierInvoiceNo === '' && $isDirectStockBill && !empty($bill['bill_no'])) {
            $supplierInvoiceNo = mb_strtoupper(trim((string) $bill['bill_no']), 'UTF-8');
        }
        if (empty($supplierInvoiceNo)) {
            $this->flash('error', 'Invoice / Bill Number is required.');
            $this->redirect($editBillUrl);
            return;
        }
        $billSourceModule = trim((string) ($bill['source_module'] ?? '')) ?: 'purchase_billing';
        if ($this->supplierInvoiceNumberExists($cid, $supplierId, $supplierInvoiceNo, $billId, $billSourceModule)) {
            $this->flash('error', 'This supplier invoice number has already been recorded for the selected supplier.');
            $this->redirect($editBillUrl);
            return;
        }
        $fabricDescription = trim($_POST['fabric_description'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $paymentStatus = trim($_POST['payment_status'] ?? ($bill['payment_status'] ?? 'unpaid'));
        $paymentMethod = trim($_POST['payment_method'] ?? ($bill['payment_method'] ?? 'credit'));
        $paymentReference = trim($_POST['payment_reference'] ?? ($bill['payment_reference'] ?? ''));
        $paidAmount = isset($_POST['paid_amount']) ? (float) $_POST['paid_amount'] : (float) ($bill['paid_amount'] ?? 0.0);
        $inwardStatus = (($bill['inward_status'] ?? 'pending') === 'completed') ? 'completed' : 'pending';

        if (!in_array($paymentStatus, ['unpaid', 'partial', 'paid'], true)) {
            $paymentStatus = 'unpaid';
        }
        // Process sections
        $simpleItemsRaw = $_POST['purchase_items'] ?? [];
        $rollsRaw = $_POST['rolls'] ?? [];
        $garmentOtherRaw = $_POST['garment_other'] ?? [];
        $finishedRaw = $_POST['finished_goods'] ?? [];
        if (empty($finishedRaw) && !empty($_POST['finished_goods_json']) && is_string($_POST['finished_goods_json'])) {
            $decodedFinished = json_decode($_POST['finished_goods_json'], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedFinished)) {
                $this->flash('error', 'Submitted product rows payload was invalid. Please try saving again.');
                $this->redirect($editBillUrl);
                return;
            }
            $finishedRaw = $decodedFinished;
            $_POST['finished_goods'] = $decodedFinished;
        }

        $itemsToInsert = [];
        $totalAmount = 0.0;
        $totalTax = 0.0;

        if (!empty($simpleItemsRaw) && is_array($simpleItemsRaw)) {
            $itemsToInsert = $this->parseSimplePurchaseItems($simpleItemsRaw, $totalAmount, $totalTax);
        }

        // 1. Rolls
        if (is_array($rollsRaw)) {
            foreach ($rollsRaw as $idx => $r) {
                $netWt = (float) ($r['weight'] ?? ($r['net_weight'] ?? 0));
                $price = (float) ($r['price'] ?? ($r['rate'] ?? 0));
                $rq = max(1, (int) ($r['rq'] ?? 1));

                if ($rq > 0 && ($price > 0 || ($isExchangeBill && $price >= 0))) {
                    $taxMode = trim($r['tax_mode'] ?? 'Include GST');
                    $gstType = trim($r['gst'] ?? ($r['gst_type'] ?? 'Exempted'));
                    $taxType = trim($r['tax_input_type'] ?? 'Percentage');
                    $sgstVal = (float) ($r['sgst'] ?? 0);
                    $cgstVal = (float) ($r['cgst'] ?? 0);
                    $igstVal = (float) ($r['igst'] ?? 0);
                    $fallback = (float) ($r['gst_rate'] ?? 0);

                    $calc = $this->calculateLineTax($rq, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                    $itemBase = $calc['itemBase'];
                    $itemTax = $calc['itemTax'];
                    $gstRate = $calc['gstRate'];

                    $totalAmount += $itemBase;
                    $totalTax += $itemTax;

                    // Handle roll photo upload (Cloudinary first, local disk fallback)
                    $rollPhotoPath = !empty($r['existing_photo']) ? trim($r['existing_photo']) : null;
                    $rollFile = CloudinaryService::normalizeNestedFile($_FILES['rolls'] ?? [], $idx, 'photo');
                    if ($rollFile) {
                        $savedPhoto = CloudinaryService::saveUploadedFile($rollFile, 'rolls', ['jpg', 'jpeg', 'png', 'webp', 'avif']);
                        if ($savedPhoto) {
                            $rollPhotoPath = $savedPhoto;
                        }
                    }

                    $rawRollCode = trim($r['roll_code'] ?? '');
                    $rollPattern = trim($r['pattern'] ?? ($r['design_name'] ?? ''));
                    $rollColor = trim($r['color'] ?? ($r['shade'] ?? ''));
                    $sameBillRollPhotos = $sameBillRollPhotos ?? [];
                    $rollPhotoPath = $this->resolveRollPhotoWithPreviousFallback($cid, $rollColor, $rollPattern, $rq, $netWt, $rollPhotoPath, $sameBillRollPhotos);
                    $rollShade = trim($r['shade'] ?? '');
                    $rollSpec = (!empty($rollShade) && strcasecmp($rollShade, $rollColor) !== 0) ? $rollShade : null;
                    $rollName = !empty($rawRollCode) ? $rawRollCode : (!empty($rollPattern) ? ($rollPattern . ' Fabric') : ('ROLL #' . $idx));

                    $rollPurchaseDate = \App\Services\VariantService::normalizeOptionalDate(isset($r['purchase_date']) ? (string) $r['purchase_date'] : null);
                    $rollExpiryDate = \App\Services\VariantService::normalizeOptionalDate(isset($r['expiry_date']) ? (string) $r['expiry_date'] : null);

                    $itemsToInsert[] = [
                        'section_type' => 'rolls',
                        'variant_id' => !empty($r['variant_id']) ? (int) $r['variant_id'] : null,
                        'item_name' => $rollName,
                        'item_code' => trim($r['roll_code'] ?? ('ROLL #' . $idx)),
                        'hsn_code' => trim($r['hsn'] ?? ($r['hsn_code'] ?? '')),
                        'specification' => $rollSpec,
                        'color' => $rollColor,
                        'pattern' => $rollPattern,
                        'designs_count' => 1,
                        'rq_qty' => $rq,
                        'unit' => 'RQ',
                        'gross_weight' => $netWt,
                        'net_weight' => $netWt,
                        'qty' => $rq,
                        'unit_price' => $price,
                        'gst_rate' => $gstRate,
                        'gst_type' => $gstType,
                        'tax_mode' => $taxMode,
                        'total_price' => $itemBase,
                        'tax_amount' => $itemTax,
                        'photo_path' => $rollPhotoPath,
                        'category_name' => 'Fabric Rolls',
                        'product_type' => 'Roll',
                        'mrp' => null,
                        'selling_price' => null,
                        'purchase_date' => $rollPurchaseDate,
                        'expiry_date' => $rollExpiryDate,
                    ];
                }
            }
        }

        // 2. Garment Other (Exact same GST and HSN fields)
        if (is_array($garmentOtherRaw)) {
            foreach ($garmentOtherRaw as $idx => $g) {
                $qty = (float) ($g['quantity'] ?? ($g['qty'] ?? 0));
                $price = (float) ($g['unit_price'] ?? ($g['rate'] ?? 0));

                if ($qty > 0 && ($price > 0 || ($isExchangeBill && $price >= 0))) {
                    $taxMode = trim($g['tax_mode'] ?? 'Include GST');
                    $gstType = trim($g['gst'] ?? ($g['gst_type'] ?? 'Exempted'));
                    $taxType = trim($g['tax_input_type'] ?? 'Percentage');
                    $sgstVal = (float) ($g['sgst'] ?? 0);
                    $cgstVal = (float) ($g['cgst'] ?? 0);
                    $igstVal = (float) ($g['igst'] ?? 0);
                    $fallback = (float) ($g['gst_rate'] ?? 0);

                    $calc = $this->calculateLineTax($qty, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                    $itemBase = $calc['itemBase'];
                    $itemTax = $calc['itemTax'];
                    $gstRate = $calc['gstRate'];

                    $totalAmount += $itemBase;
                    $totalTax += $itemTax;

                    $otherPurchaseDate = \App\Services\VariantService::normalizeOptionalDate(isset($g['purchase_date']) ? (string) $g['purchase_date'] : null);
                    $otherExpiryDate = \App\Services\VariantService::normalizeOptionalDate(isset($g['expiry_date']) ? (string) $g['expiry_date'] : null);

                    $itemsToInsert[] = [
                        'section_type' => 'garment_other',
                        'variant_id' => !empty($g['variant_id']) ? (int) $g['variant_id'] : null,
                        'item_name' => trim($g['item_name'] ?? 'Garment Supply'),
                        'item_code' => trim($g['product_no'] ?? ($g['item_code'] ?? '')),
                        'hsn_code' => trim($g['hsn'] ?? ''),
                        'specification' => trim($g['item_name'] ?? ''),
                        'color' => null,
                        'pattern' => null,
                        'designs_count' => 1,
                        'rq_qty' => 1,
                        'unit' => trim($g['unit'] ?? 'Pieces'),
                        'gross_weight' => null,
                        'net_weight' => null,
                        'qty' => $qty,
                        'unit_price' => $price,
                        'gst_rate' => $gstRate,
                        'gst_type' => $gstType,
                        'tax_mode' => $taxMode,
                        'total_price' => $itemBase,
                        'tax_amount' => $itemTax,
                        'photo_path' => null,
                        'category_name' => 'Garment Other Supplies',
                        'product_type' => 'Supply / Trim',
                        'mrp' => null,
                        'selling_price' => null,
                        'purchase_date' => $otherPurchaseDate,
                        'expiry_date' => $otherExpiryDate,
                    ];
                }
            }
        }

        $deleteOldVariantsOnEdit = $isProductAddingEdit && (($_POST['delete_old_variants_on_edit'] ?? '0') === '1');
        $regenerateBillItemIdsRaw = trim((string) ($_POST['regenerate_variant_item_ids'] ?? ''));
        $regenerateBillItemIds = array_flip(array_filter(array_map('intval', preg_split('/[,\s]+/', $regenerateBillItemIdsRaw) ?: [])));
        $oldVariantIdsToMaybeDelete = [];

        if ($isProductAddingEdit && is_array($finishedRaw)) {
            $existingFinishedItems = DB::fetchAll(
                'SELECT pbi.*, COALESCE(pbi.catalog_id, v.catalog_id) AS resolved_catalog_id,
                        v.size AS variant_size, v.price AS variant_selling_price,
                        v.mrp AS variant_mrp, v.weight AS variant_weight,
                        v.creation_date AS variant_creation_date, v.expiry_date AS variant_expiry_date,
                        v.attributes AS variant_attributes,
                        cat.name AS resolved_category_name,
                        sub.name AS resolved_subcategory_name,
                        ssub.name AS resolved_sub_subcategory_name,
                        COALESCE(NULLIF(pbi.brand_name, \'\'), br.name) AS resolved_brand_name
                 FROM purchase_bill_items pbi
                 LEFT JOIN variants v ON v.id = pbi.variant_id
                 LEFT JOIN catalogs c ON COALESCE(pbi.catalog_id, v.catalog_id) = c.id
                 LEFT JOIN categories cat ON cat.id = COALESCE(v.category_id, c.category_id)
                 LEFT JOIN subcategories sub ON sub.id = COALESCE(v.subcategory_id, c.subcategory_id)
                 LEFT JOIN sub_subcategories ssub ON ssub.id = COALESCE(v.sub_sub_category_id, c.sub_sub_category_id)
                 LEFT JOIN brands br ON br.id = v.brand_id
                 WHERE pbi.purchase_bill_id = ? AND pbi.concern_id = ?
                   AND pbi.section_type = \'finished_goods\'',
                [$billId, $cid]
            );
            $existingFinishedItemsById = [];
            foreach ($existingFinishedItems as $existingFinishedItem) {
                $existingFinishedItemsById[(int) $existingFinishedItem['id']] = $existingFinishedItem;
            }

            $expandedFinishedItems = [];
            $submittedFinishedItemIds = [];
            foreach ($finishedRaw as $finishedItem) {
                $variantRows = is_array($finishedItem) ? ($finishedItem['variants'] ?? []) : [];
                if (!is_array($variantRows) || empty($variantRows)) {
                    $this->flash('error', 'Each finished-goods style must contain at least one saved variant row.');
                    $this->redirect($editBillUrl);
                    return;
                }

                foreach ($variantRows as $variantRow) {
                    if (!is_array($variantRow)) {
                        continue;
                    }
                    $purchaseItemId = (int) ($variantRow['bill_item_id'] ?? 0);
                    if ($purchaseItemId > 0) {
                        if (
                            !isset($existingFinishedItemsById[$purchaseItemId]) ||
                            isset($submittedFinishedItemIds[$purchaseItemId])
                        ) {
                            $this->flash('error', 'A finished-goods row no longer matches an item on this bill. Reload the edit page and try again.');
                            $this->redirect($editBillUrl);
                            return;
                        }
                        $submittedFinishedItemIds[$purchaseItemId] = true;
                        $existingFinishedItem = $existingFinishedItemsById[$purchaseItemId];
                    } else {
                        $existingFinishedItem = null;
                    }

                    if ($existingFinishedItem && ($existingFinishedItem['inward_status'] ?? '') === 'completed') {
                        // Preserve already-stocked item completely untouched
                        $expandedItem = [
                            'bill_item_id' => $purchaseItemId,
                            'product' => (string) ($existingFinishedItem['item_name'] ?? ''),
                            'item_name' => (string) ($existingFinishedItem['item_name'] ?? ''),
                            'sku' => (string) ($existingFinishedItem['item_code'] ?? ''),
                            'hsn' => (string) ($existingFinishedItem['hsn_code'] ?? ''),
                            'size' => (string) ($existingFinishedItem['specification'] ?? ''),
                            'color' => (string) ($existingFinishedItem['color'] ?? ''),
                            'weight' => (float) ($existingFinishedItem['net_weight'] ?? 0),
                            'quantity' => (float) ($existingFinishedItem['qty'] ?? 0),
                            'selling_price' => (float) ($existingFinishedItem['selling_price'] ?? $existingFinishedItem['unit_price'] ?? 0),
                            'mrp' => (float) ($existingFinishedItem['mrp'] ?? 0),
                            'tax_mode' => (string) ($existingFinishedItem['tax_mode'] ?? 'Include GST'),
                            'gst_type' => (string) ($existingFinishedItem['gst_type'] ?? 'Exempted'),
                            'gst_rate' => $existingFinishedItem['gst_rate'],
                            'category' => (string) ($existingFinishedItem['category_name'] ?? 'Apparel Finished Goods'),
                            'brand_name' => $existingFinishedItem['brand_name'] ?? null,
                            'product_type' => (string) ($existingFinishedItem['product_type'] ?? 'Individual Piece'),
                            'variant_id' => !empty($existingFinishedItem['variant_id']) ? (int) $existingFinishedItem['variant_id'] : null,
                            'catalog_id' => !empty($existingFinishedItem['resolved_catalog_id']) ? (int) $existingFinishedItem['resolved_catalog_id'] : (!empty($existingFinishedItem['catalog_id']) ? (int) $existingFinishedItem['catalog_id'] : null),
                            'purchase_date' => $existingFinishedItem['purchase_date'] ?? null,
                            'expiry_date' => $existingFinishedItem['expiry_date'] ?? null,
                        ];
                        $expandedFinishedItems[] = $expandedItem;
                        continue;
                    }
                    $subSubTyped = trim((string) ($variantRow['sub_subcategory_name'] ?? ''));
                    $variantName = $subSubTyped !== '' ? $subSubTyped : trim((string) ($variantRow['variant_name'] ?? ''));
                    $expandedItem = array_merge($finishedItem, $variantRow);
                    $expandedItem['bill_item_id'] = $purchaseItemId > 0 ? $purchaseItemId : null;
                    $expandedItem['product'] = $variantName !== '' ? $variantName : trim((string) ($finishedItem['catalog_style_name'] ?? 'Finished Garment'));
                    $expandedItem['item_name'] = $expandedItem['product'];
                    $expandedItem['sku'] = $existingFinishedItem ? (string) ($existingFinishedItem['item_code'] ?? '') : trim((string) ($variantRow['sku'] ?? ''));
                    $expandedItem['quantity'] = $variantRow['quantity'] ?? 0;
                    if ($existingFinishedItem) {
                        if (trim((string) ($expandedItem['size'] ?? '')) === '') {
                            $expandedItem['size'] = (string) ($existingFinishedItem['specification'] ?? '');
                        }
                        if (trim((string) ($expandedItem['color'] ?? '')) === '') {
                            $expandedItem['color'] = (string) ($existingFinishedItem['color'] ?? '');
                        }
                        $shouldRegenerateVariant = isset($regenerateBillItemIds[$purchaseItemId])
                            || $this->hasProductAddingVariantChanged($existingFinishedItem, $expandedItem);
                        $oldVid = !empty($existingFinishedItem['variant_id'])
                            ? (int) $existingFinishedItem['variant_id']
                            : 0;
                        if ($shouldRegenerateVariant && $oldVid > 0) {
                            $oldVariantIdsToMaybeDelete[$oldVid] = true;
                            $expandedItem['variant_id'] = null;
                            $expandedItem['catalog_id'] = null;
                            $expandedItem['sku'] = '';
                            $expandedItem['regenerate_variant'] = true;
                        } else {
                            $expandedItem['variant_id'] = $oldVid > 0 ? $oldVid : null;
                            $expandedItem['catalog_id'] = !empty($existingFinishedItem['catalog_id'])
                                ? (int) $existingFinishedItem['catalog_id']
                                : null;
                        }
                    } else {
                        $expandedItem['variant_id'] = null;
                        $expandedItem['catalog_id'] = null;
                    }
                    $expandedFinishedItems[] = $expandedItem;
                }
            }
            $finishedRaw = $expandedFinishedItems;
        }

        // 3. Finished Goods (Exact same GST and HSN fields)
        if (is_array($finishedRaw)) {
            foreach ($finishedRaw as $idx => $f) {
                $qty = (float) ($f['quantity'] ?? ($f['qty'] ?? 0));
                $price = (float) ($f['selling_price'] ?? ($f['supplier_cost'] ?? ($f['unit_price'] ?? 0)));
                $editPurchaseCost = isset($f['purchase_cost']) && $f['purchase_cost'] !== '' ? (float) $f['purchase_cost'] : 0.0;
                $editSellingPrice = (float) ($f['selling_price'] ?? 0);
                $editMrp = (float) ($f['mrp'] ?? 0);
                if ($qty > 0 && $editSellingPrice > 0 && (
                    ($editMrp > 0 && $editMrp < $editSellingPrice) ||
                    ($editPurchaseCost < 0 || ($editPurchaseCost > 0 && ($editPurchaseCost > $editSellingPrice || ($editMrp > 0 && $editPurchaseCost > $editMrp))))
                )) {
                    $this->flash('error', 'Every finished-goods variant must satisfy Purchase Cost <= Selling Price <= MRP.');
                    $this->redirect($editBillUrl);
                    return;
                }

                if ($qty > 0 && ($price > 0 || ($isExchangeBill && $price >= 0))) {
                    $taxMode = trim($f['tax_mode'] ?? 'Include GST');
                    $gstType = trim($f['gst'] ?? ($f['gst_type'] ?? 'Exempted'));
                    $taxType = trim($f['tax_input_type'] ?? 'Percentage');
                    $sgstVal = (float) ($f['sgst'] ?? 0);
                    $cgstVal = (float) ($f['cgst'] ?? 0);
                    $igstVal = (float) ($f['igst'] ?? 0);
                    $fallback = $isProductAddingEdit
                        ? (float) ($f['catalog_gst_rate'] ?? ($f['gst_rate'] ?? 0))
                        : (float) ($f['gst_rate'] ?? 0);
                    if ($isProductAddingEdit && $fallback > 0 && $fallback <= 100) {
                        $gstType = 'Both (CGST and SGST)';
                        $taxType = 'Percentage';
                        $sgstVal = $fallback / 2;
                        $cgstVal = $fallback / 2;
                    }

                    $calc = $this->calculateLineTax($qty, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                    $itemBase = $calc['itemBase'];
                    $itemTax = $calc['itemTax'];
                    $gstRate = $calc['gstRate'];

                    $totalAmount += $itemBase;
                    $totalTax += $itemTax;

                    $finishedItemName = trim($f['product'] ?? ($f['item_name'] ?? 'Finished Garment'));
                    $finishedMrp = (float) ($f['mrp'] ?? 0);
                    $finishedSellingPrice = (float) ($f['selling_price'] ?? 0);
                    $finishedPurchaseCost = isset($f['purchase_cost']) && $f['purchase_cost'] !== '' ? max(0.0, (float) $f['purchase_cost']) : 0.0;
                    $finishedCatalogDraft = null;
                    if ($isProductAddingEdit && ((empty($f['bill_item_id']) && empty($f['variant_id'])) || !empty($f['regenerate_variant']))) {
                        $finishedCatalogDraft = $this->buildProductAddingCatalogDraft($cid, $f, $finishedItemName, $finishedMrp, $finishedSellingPrice);
                        if ($finishedCatalogDraft['gst_rate'] > 0 && $fallback <= 0) {
                            $fallback = $finishedCatalogDraft['gst_rate'];
                            $gstType = 'Both (CGST and SGST)';
                            $taxType = 'Percentage';
                            $sgstVal = $fallback / 2;
                            $cgstVal = $fallback / 2;
                            $calc = $this->calculateLineTax($qty, $price, $taxMode, $gstType, $taxType, $sgstVal, $cgstVal, $igstVal, $fallback);
                            $totalAmount -= $itemBase;
                            $totalTax -= $itemTax;
                            $itemBase = $calc['itemBase'];
                            $itemTax = $calc['itemTax'];
                            $gstRate = $calc['gstRate'];
                            $totalAmount += $itemBase;
                            $totalTax += $itemTax;
                        }
                    }

                    $itemsToInsert[] = [
                        'bill_item_id' => !empty($f['bill_item_id']) ? (int) $f['bill_item_id'] : null,
                        'section_type' => 'finished_goods',
                        'variant_id' => !empty($f['variant_id']) ? (int) $f['variant_id'] : null,
                        'catalog_id' => !empty($f['catalog_id']) ? (int) $f['catalog_id'] : null,
                        'catalog_draft' => $finishedCatalogDraft,
                        'item_name' => $finishedItemName,
                        'item_code' => trim($f['sku'] ?? ($f['item_code'] ?? '')),
                        'hsn_code' => trim($f['hsn'] ?? ''),
                        'specification' => trim($f['variant'] ?? ($f['size'] ?? '')),
                        'color' => trim((string) ($f['color'] ?? '')) ?: null,
                        'pattern' => null,
                        'designs_count' => 1,
                        'rq_qty' => 1,
                        'unit' => 'Pieces',
                        'gross_weight' => null,
                        'net_weight' => (float) ($f['weight'] ?? 0),
                        'qty' => $qty,
                        'unit_price' => $price,
                        'gst_rate' => $gstRate,
                        'gst_type' => $gstType,
                        'tax_mode' => $taxMode,
                        'total_price' => $itemBase,
                        'tax_amount' => $itemTax,
                        'photo_path' => null,
                        'category_name' => trim($f['category'] ?? 'Apparel Finished Goods'),
                        'brand_name' => ($b = trim((string) ($f['brand_name'] ?? ''))) !== '' ? mb_substr($b, 0, 100) : null,
                        'product_type' => trim($f['product_type'] ?? 'Individual Piece'),
                        'mrp' => $finishedMrp,
                        'selling_price' => $finishedSellingPrice,
                        'purchase_cost' => $finishedPurchaseCost,
                        'purchase_date' => \App\Services\VariantService::normalizeOptionalDate(isset($f['purchase_date']) ? (string) $f['purchase_date'] : null),
                        'expiry_date' => \App\Services\VariantService::normalizeOptionalDate(isset($f['expiry_date']) ? (string) $f['expiry_date'] : null),
                    ];
                }
            }
        }

        if ($supplierInvoiceNo !== '') {
            $currentSourceModule = !empty($bill['source_module']) ? $bill['source_module'] : 'purchase_billing';
            $duplicateInvoice = DB::fetch(
                "SELECT id, bill_no FROM purchase_bills
                 WHERE concern_id = ?
                   AND LOWER(TRIM(COALESCE(supplier_invoice_no, ''))) = LOWER(TRIM(?))
                   AND COALESCE(NULLIF(source_module, ''), 'purchase_billing') = ?
                   AND id != ?
                 LIMIT 1",
                [$cid, $supplierInvoiceNo, $currentSourceModule, $billId]
            );
            if ($duplicateInvoice) {
                $this->flash('error', "Duplicate Invoice Number: Invoice '{$supplierInvoiceNo}' already exists.");
                $this->redirect($editBillUrl);
                return;
            }
        }
        if (empty($itemsToInsert)) {
            $this->flash('error', 'Please enter at least one item with valid quantity and price.');
            $this->redirect($editBillUrl);
            return;
        }

        try {
            $attachmentPaths = $this->uploadBillAttachments($this->getBillAttachmentPaths($bill));
        } catch (\RuntimeException $e) {
            $this->flash('error', $e->getMessage());
            $this->redirect($editBillUrl);
            return;
        }
        if (empty($attachmentPaths)) {
            $otherModule = $isProductAddingInvoice ? 'purchase_billing' : 'product_adding';
            $matchedAttachmentBill = DB::fetch(
                "SELECT attachment_path, attachment_paths
                 FROM purchase_bills
                 WHERE concern_id = ? AND supplier_id = ?
                   AND LOWER(TRIM(supplier_invoice_no)) = LOWER(TRIM(?))
                   AND COALESCE(NULLIF(source_module, ''), 'purchase_billing') = ?
                 ORDER BY id DESC LIMIT 1",
                [$cid, $supplierId, $supplierInvoiceNo, $otherModule]
            );
            if ($matchedAttachmentBill) {
                $attachmentPaths = $this->getBillAttachmentPaths($matchedAttachmentBill);
            }
        }
        if (empty($attachmentPaths) && !$isDirectStockBill && !$isExchangeBill) {
            $this->flash('error', 'Tax Invoice / Bill Attachment is required. Please upload at least one invoice file.');
            $this->redirect($editBillUrl);
            return;
        }
        $attachmentPath = $attachmentPaths[0] ?? null;
        $attachmentPathsJson = empty($attachmentPaths)
            ? null
            : json_encode($attachmentPaths, JSON_UNESCAPED_SLASHES);

        if ($isExchangeBill) {
            $totalAmount = 0.0;
            $totalTax = 0.0;
            $netAmount = 0.0;
            $paidAmount = 0.0;
            $paymentStatus = 'paid';
        } else {
            $netAmount = round($totalAmount + $totalTax, 2);
            if ($paymentStatus === 'paid' && $paidAmount <= 0) {
                $paidAmount = $netAmount;
            }
        }

        PurchaseBillSourceService::ensureSchema();
        \App\Services\VariantService::beginBatchCache();
        $refCache = $this->buildProductAddingReferenceCache($cid);
        DB::beginTransaction();
        try {
            $lockedBillSql = 'SELECT id, concern_id, source_module, inward_status, exchange_damage_id FROM purchase_bills WHERE id = ? AND concern_id = ? FOR UPDATE';
            $lockedBill = DB::fetch($lockedBillSql, [$billId, $cid]);
            if (
                !$lockedBill ||
                ($isProductAddingEdit && !in_array($lockedBill['source_module'] ?? '', ['purchase_billing', 'product_adding'], true))
            ) {
                throw new \RuntimeException('Purchase Bill not found or access denied.');
            }
            PurchaseBillSourceService::ensureSchema();
            DB::query(
                "UPDATE purchase_bills
                 SET supplier_id = ?, bill_date = ?, supplier_invoice_no = ?, notes = ?,
                     payment_status = ?, payment_method = ?, payment_reference = ?, paid_amount = ?,
                     inward_status = ?, attachment_path = ?, attachment_paths = ?, fabric_description = ?,
                     total_amount = ?, tax_amount = ?, net_amount = ?,
                     purchase_billing_completed = CASE WHEN ? = 1 THEN 1 ELSE COALESCE(purchase_billing_completed, CASE WHEN source_module = 'purchase_billing' THEN 1 ELSE 0 END) END,
                     product_adding_completed = CASE WHEN ? = 1 THEN 1 ELSE COALESCE(product_adding_completed, CASE WHEN source_module = 'product_adding' THEN 1 ELSE 0 END) END
                 WHERE id = ?",
                [
                    $supplierId, $billDate, $supplierInvoiceNo, $notes,
                    $paymentStatus, $paymentMethod, $paymentReference, $paidAmount,
                    $inwardStatus, $attachmentPath, $attachmentPathsJson, $fabricDescription,
                    $totalAmount, $totalTax, $netAmount,
                    !$isProductAddingEdit ? 1 : 0,
                    $isProductAddingEdit ? 1 : 0,
                    $billId
                ]
            );

            $prevItems = DB::fetchAll(
                'SELECT id, section_type, variant_id, item_code, item_name, inward_status
                 FROM purchase_bill_items
                 WHERE purchase_bill_id = ?',
                [$billId]
            );
            $completedItemIds = [];
            $completedItemKeys = [];
            foreach ($prevItems as $prevItem) {
                if (($prevItem['inward_status'] ?? '') === 'completed') {
                    $completedItemIds[(int) $prevItem['id']] = true;
                    $prevKey = ($prevItem['section_type'] ?? '') . '|' . (int) ($prevItem['variant_id'] ?? 0) . '|' . trim((string) ($prevItem['item_code'] ?? '')) . '|' . trim((string) ($prevItem['item_name'] ?? ''));
                    $completedItemKeys[$prevKey] = true;
                }
            }

            // Re-insert items
            DB::query('DELETE FROM purchase_bill_items WHERE purchase_bill_id = ?', [$billId]);
            $deletedOldVariantIds = [];
            $keptOldVariantNotices = [];
            $regeneratedVariantIds = [];
            if ($isProductAddingEdit && $deleteOldVariantsOnEdit && !empty($oldVariantIdsToMaybeDelete)) {
                foreach (array_keys($oldVariantIdsToMaybeDelete) as $oldVid) {
                    $delResult = \App\Services\VariantService::deleteIfUnused((int) $oldVid);
                    if (!empty($delResult['deleted'])) {
                        $deletedOldVariantIds[] = '#' . (int) $oldVid;
                    } else {
                        $keptOldVariantNotices[] = '#' . (int) $oldVid . ' (' . ($delResult['reason'] ?: 'in use') . ')';
                    }
                }
            }
            $insertedReplacementItems = [];
            $editCatalogCache = [];
            $updateInsertItemStmt = DB::pdo()->prepare(
                'INSERT INTO purchase_bill_items (
                    concern_id, purchase_bill_id, catalog_id, variant_id, section_type, item_name, item_code,
                    hsn_code, specification, color, pattern, designs_count, rq_qty, unit,
                    gross_weight, net_weight, qty, inward_status, unit_price, gst_rate, gst_type, tax_mode, total_price, tax_amount,
                    photo_path, category_name, brand_name, product_type, mrp, selling_price, purchase_date, expiry_date
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $updateInsertHsnStmt = DB::pdo()->prepare(
                "INSERT INTO hsn_masters (concern_id, code_type, hsn_code, description, gst_rate, created_at) VALUES (?, 'HSN', ?, ?, ?, NOW())"
            );
            $updateVarCostStmt = DB::pdo()->prepare('UPDATE variants SET cost_price = ? WHERE id = ? AND concern_id = ?');
            $updateVarMetaStmt = DB::pdo()->prepare('UPDATE variants SET name = ?, expiry_date = ? WHERE id = ? AND concern_id = ?');

            foreach ($itemsToInsert as $item) {
                if (!empty($item['catalog_draft']) && is_array($item['catalog_draft'])) {
                    $mappedProduct = $this->createProductAddingCatalogVariant(
                        $cid,
                        $item['catalog_draft'],
                        max(0.0, (float) ($item['purchase_cost'] ?? 0)),
                        $editCatalogCache,
                        $refCache
                    );
                    $item['catalog_id'] = $mappedProduct['catalog_id'];
                    $item['variant_id'] = $mappedProduct['variant_id'];
                    $item['item_code'] = $mappedProduct['product_code'];
                    $item['category_name'] = $mappedProduct['category_name'];
                    $regeneratedVariantIds[] = '#' . (int) $mappedProduct['variant_id'];
                    unset($item['catalog_draft']);
                }

                $variantIdForCost = !empty($item['variant_id']) ? (int) $item['variant_id'] : 0;
                if ($variantIdForCost > 0 && isset($item['purchase_cost']) && (float) $item['purchase_cost'] >= 0) {
                    $updateVarCostStmt->execute([(float) $item['purchase_cost'], $variantIdForCost, $cid]);
                }
                $itemBillItemId = (int) ($item['bill_item_id'] ?? 0);
                $itemKey = ($item['section_type'] ?? '') . '|' . (int) ($item['variant_id'] ?? 0) . '|' . trim((string) ($item['item_code'] ?? '')) . '|' . trim((string) ($item['item_name'] ?? ''));
                $itemInwardStatus = ($itemBillItemId > 0 && isset($completedItemIds[$itemBillItemId])) || isset($completedItemKeys[$itemKey])
                    ? 'completed'
                    : ($isProductAddingEdit && ($item['section_type'] ?? '') === 'finished_goods' && $itemBillItemId <= 0 ? 'pending' : $inwardStatus);

                if ($isProductAddingEdit && ($item['section_type'] ?? '') === 'finished_goods' && $variantIdForCost > 0 && $itemInwardStatus !== 'completed') {
                    $itemPurchaseDate = $item['purchase_date'] ?? null;
                    $itemExpiryDate = $item['expiry_date'] ?? null;
                    $itemCreationMonth = $itemPurchaseDate ? (int) date('n', strtotime($itemPurchaseDate)) : null;
                    $itemCreationYear = $itemPurchaseDate ? (int) date('Y', strtotime($itemPurchaseDate)) : null;
                    if (!empty($lockedBill['exchange_damage_id'])) {
                        $origVar = DB::fetch('SELECT * FROM variants WHERE id = ? AND concern_id = ?', [$variantIdForCost, $cid]);
                        $origAttrs = ($origVar && !empty($origVar['attributes'])) ? (json_decode((string) $origVar['attributes'], true) ?: []) : [];
                        $resolvedVar = \App\Services\VariantService::findOrCreate($cid, [
                            'catalog_id' => !empty($item['catalog_id']) ? (int) $item['catalog_id'] : (!empty($origVar['catalog_id']) ? (int) $origVar['catalog_id'] : null),
                            'name' => (string) ($item['item_name'] ?? ($origVar['name'] ?? 'Finished Garment')),
                            'category_id' => !empty($origVar['category_id']) ? (int) $origVar['category_id'] : null,
                            'subcategory_id' => !empty($origVar['subcategory_id']) ? (int) $origVar['subcategory_id'] : null,
                            'sub_sub_category_id' => !empty($origVar['sub_sub_category_id']) ? (int) $origVar['sub_sub_category_id'] : null,
                            'size' => (string) ($item['specification'] ?? ($origVar['size'] ?? '')),
                            'color' => (string) ($item['color'] ?? ($origAttrs['color'] ?? '')),
                            'hsn_code' => (string) ($item['hsn_code'] ?? ($origAttrs['hsn'] ?? '')),
                            'weight' => (float) ($item['net_weight'] ?? 0),
                            'cost_price' => isset($item['purchase_cost']) ? (float) $item['purchase_cost'] : (float) ($origVar['cost_price'] ?? 0),
                            'price' => (float) ($item['selling_price'] ?? ($origVar['price'] ?? 0)),
                            'mrp' => (float) ($item['mrp'] ?? ($origVar['mrp'] ?? 0)),
                            'creation_date' => $itemPurchaseDate,
                            'expiry_date' => $itemExpiryDate,
                            'allow_empty_creation_date' => true,
                        ]);
                        $item['variant_id'] = (int) $resolvedVar['variant_id'];
                        $item['item_code'] = (string) $resolvedVar['product_code'];
                    } else {
                        $updateVarMetaStmt->execute([(string) ($item['item_name'] ?? 'Finished Garment'), $itemExpiryDate, $variantIdForCost, $cid]);
                    }
                }

                $updateInsertItemStmt->execute([
                    $cid,
                    $billId,
                    $item['catalog_id'] ?? null,
                    $item['variant_id'],
                    $item['section_type'],
                    $item['item_name'],
                    $item['item_code'],
                    $item['hsn_code'],
                    $item['specification'],
                    $item['color'],
                    $item['pattern'],
                    $item['designs_count'],
                    $item['rq_qty'],
                    $item['unit'],
                    $item['gross_weight'],
                    $item['net_weight'],
                    $item['qty'],
                    $itemInwardStatus,
                    $item['unit_price'],
                    $item['gst_rate'],
                    $item['gst_type'],
                    $item['tax_mode'],
                    $item['total_price'],
                    $item['tax_amount'],
                    $item['photo_path'],
                    $item['category_name'],
                    $item['brand_name'] ?? null,
                    $item['product_type'],
                    $item['mrp'],
                    $item['selling_price'],
                    $item['purchase_date'] ?? null,
                    $item['expiry_date'] ?? null,
                ]);
                $newBillItemId = (int) DB::lastInsertId();
                if ($itemBillItemId > 0 && $newBillItemId > 0 && $newBillItemId !== $itemBillItemId) {
                    if (empty($item['regenerate_variant'])) {
                        DB::query(
                            "UPDATE label_jobs SET ref_id = ? WHERE ref_id = ? AND concern_id = ? AND (source_module = 'product_adding' OR label_type IN ('purchase_fg', 'purchase_raw'))",
                            [$newBillItemId, $itemBillItemId, $cid]
                        );
                    }
                    DB::query(
                        "UPDATE purchase_stock_item_overrides SET purchase_bill_item_id = ? WHERE purchase_bill_item_id = ? AND concern_id = ?",
                        [$newBillItemId, $itemBillItemId, $cid]
                    );
                    DB::query(
                        "UPDATE stock_ledger SET ref_id = ? WHERE ref_id = ? AND concern_id = ? AND ref_module IN ('Purchase Inward Item', 'Product Adding Stock Correction')",
                        [$newBillItemId, $itemBillItemId, $cid]
                    );
                }
                $insertedReplacementItems[] = [
                    'id' => $newBillItemId,
                    'item_name' => (string) ($item['item_name'] ?? ''),
                    'item_code' => (string) ($item['item_code'] ?? ''),
                    'qty' => (float) ($item['qty'] ?? 0),
                    'weight' => (float) ($item['net_weight'] ?? 0),
                    'unit_price' => (float) ($item['unit_price'] ?? 0),
                ];

                if (!empty($item['hsn_code']) && $item['hsn_code'] !== '-') {
                    $hsnKey = strtoupper(trim((string) $item['hsn_code']));
                    if (!isset($refCache['hsn_all_codes'][$hsnKey])) {
                        $updateInsertHsnStmt->execute([
                            $cid,
                            $item['hsn_code'],
                            $item['item_name'] ?? 'Recorded HSN',
                            isset($item['gst_rate']) && $item['gst_rate'] !== '' ? $item['gst_rate'] : null
                        ]);
                        $refCache['hsn_all_codes'][$hsnKey] = true;
                    }
                }
            }

            if (!empty($lockedBill['exchange_damage_id']) && !empty($insertedReplacementItems)) {
                $firstRep = $insertedReplacementItems[0];
                $totalRepQty = array_sum(array_column($insertedReplacementItems, 'qty'));
                $totalRepWeight = array_sum(array_column($insertedReplacementItems, 'weight'));
                DB::query(
                    "UPDATE purchase_damage_exchanges
                     SET replacement_bill_id = ?,
                         replacement_purchase_bill_item_id = ?,
                         replacement_item_name = ?,
                         replacement_item_code = ?,
                         replacement_qty = ?,
                         replacement_weight = ?,
                         replacement_unit_price = ?
                     WHERE damage_id = ? AND concern_id = ?",
                    [
                        $billId,
                        $firstRep['id'],
                        $firstRep['item_name'],
                        $firstRep['item_code'] !== '' ? $firstRep['item_code'] : null,
                        $totalRepQty,
                        $totalRepWeight,
                        $firstRep['unit_price'],
                        (int) $lockedBill['exchange_damage_id'],
                        $cid,
                    ]
                );
            }

            DB::commit();
            \App\Services\VariantService::endBatchCache();

            // Re-sync concern roll specs cleanly in case items were removed or renamed during edit
            RollRegistryService::syncSpecs($cid);

            $variantSummaryParts = [];
            if (!empty($deletedOldVariantIds)) {
                $variantSummaryParts[] = 'Deleted old Variant ID(s): ' . implode(', ', $deletedOldVariantIds);
            }
            if (!empty($keptOldVariantNotices)) {
                $variantSummaryParts[] = 'Kept old Variant ID(s) in catalog: ' . implode(', ', $keptOldVariantNotices);
            }
            if (!empty($regeneratedVariantIds)) {
                $variantSummaryParts[] = 'Generated Variant ID(s): ' . implode(', ', array_unique($regeneratedVariantIds));
            }
            $variantSummaryText = !empty($variantSummaryParts) ? ' — ' . implode('. ', $variantSummaryParts) . '.' : '';

            $this->flash('success', "Purchase Bill '#{$bill['bill_no']}' updated successfully for ₹" . number_format($netAmount, 2) . ' (' . count($itemsToInsert) . ' items)!' . $variantSummaryText);
            $this->redirect($isProductAddingEdit ? '/m/product_adding?bill_id=' . $billId : '/m/purchase_billing');
        } catch (\Exception $e) {
            DB::rollBack();
            \App\Services\VariantService::endBatchCache();
            $this->flash('error', 'Error updating purchase bill: ' . $e->getMessage());
            $this->redirect($editBillUrl);
        }
    }

    private function hasProductAddingVariantChanged(array $existingItem, array $submittedItem): bool
    {
        $norm = static fn($v): string => strtolower(trim((string) ($v ?? '')));
        $origCategory = $norm($existingItem['resolved_category_name'] ?? ($existingItem['category_name'] ?? ''));
        $newCategory = $norm($submittedItem['category_name'] ?? ($submittedItem['category'] ?? ''));
        if ($origCategory !== $newCategory) {
            return true;
        }

        $origSubcat = $norm($existingItem['resolved_subcategory_name'] ?? '');
        $newSubcat = $norm($submittedItem['subcategory_name'] ?? '');
        if ($origSubcat !== $newSubcat) {
            return true;
        }

        $origSubSubcat = $norm($existingItem['resolved_sub_subcategory_name'] ?? ($existingItem['item_name'] ?? ''));
        $newSubSubcat = $norm($submittedItem['sub_subcategory_name'] ?? ($submittedItem['product'] ?? ($submittedItem['item_name'] ?? '')));
        if ($origSubSubcat !== $newSubSubcat) {
            return true;
        }

        $origSize = $norm($existingItem['variant_size'] ?? ($existingItem['specification'] ?? '')) ?: 'free size';
        $newSize = $norm($submittedItem['size'] ?? ($submittedItem['variant'] ?? '')) ?: 'free size';
        if ($origSize !== $newSize) {
            return true;
        }

        $origAttrs = json_decode((string) ($existingItem['variant_attributes'] ?? ''), true);
        $origAttrs = is_array($origAttrs) ? $origAttrs : [];
        $origColor = $norm($existingItem['color'] ?? ($origAttrs['color'] ?? '')) ?: 'standard';
        $newColor = $norm($submittedItem['color'] ?? '') ?: 'standard';
        if ($origColor !== $newColor) {
            return true;
        }

        $origMrp = round((float) ($existingItem['mrp'] ?? ($existingItem['variant_mrp'] ?? 0)), 2);
        $newMrp = round((float) ($submittedItem['mrp'] ?? 0), 2);
        if (abs($origMrp - $newMrp) > 0.009) {
            return true;
        }

        $origPrice = round((float) ($existingItem['variant_selling_price'] ?? ($existingItem['selling_price'] ?? ($existingItem['unit_price'] ?? 0))), 2);
        $newPrice = round((float) ($submittedItem['selling_price'] ?? ($submittedItem['unit_price'] ?? 0)), 2);
        if (abs($origPrice - $newPrice) > 0.009) {
            return true;
        }

        $origWeight = round((float) ($existingItem['net_weight'] ?? ($existingItem['variant_weight'] ?? 0)), 3);
        $newWeight = round((float) ($submittedItem['weight'] ?? ($submittedItem['net_weight'] ?? 0)), 3);
        if (abs($origWeight - $newWeight) > 0.0009) {
            return true;
        }

        $origExpiryDate = \App\Services\VariantService::normalizeOptionalDate($existingItem['expiry_date'] ?? ($existingItem['variant_expiry_date'] ?? null));
        $newExpiryDate = \App\Services\VariantService::normalizeOptionalDate($submittedItem['expiry_date'] ?? null);
        if ($origExpiryDate !== $newExpiryDate) {
            return true;
        }

        $origCustom = [];
        $rawCustom = $origAttrs['custom_attributes'] ?? [];
        if (is_array($rawCustom)) {
            foreach ($rawCustom as $k => $v) {
                $kNorm = $norm($k);
                $vNorm = $norm(is_scalar($v) ? $v : '');
                if ($kNorm !== '' && $vNorm !== '') {
                    $origCustom[$kNorm] = $vNorm;
                }
            }
        }
        foreach ($origAttrs as $k => $v) {
            $kNorm = $norm($k);
            if ($kNorm !== '' && !in_array($kNorm, ['size', 'color', 'hsn', 'weight', 'custom_attributes'], true) && is_scalar($v)) {
                $vNorm = $norm($v);
                if ($vNorm !== '') {
                    $origCustom[$kNorm] = $vNorm;
                }
            }
        }
        ksort($origCustom);

        $reserved = [
            'bill_item_id', 'tax_mode', 'gst_type', 'gst_rate', 'variant_name',
            'category_name', 'subcategory_name', 'sub_subcategory_name', 'brand_name',
            'size', 'color', 'weight', 'quantity', 'qty', 'hsn', 'catalog_gst_rate',
            'purchase_cost', 'mrp', 'selling_price', 'purchase_date', 'expiry_date',
            'product', 'item_name', 'sku', 'item_code', 'variant_id', 'catalog_id',
            'variant', 'category', 'product_type', 'catalog_style_name', 'regenerate_variant',
            'style_code', 'category_id', 'subcategory_id', 'sub_sub_category_id', 'brand_id',
            'supplier_cost', 'unit_price', 'gst', 'tax_input_type', 'sgst', 'cgst', 'igst',
            'variants', 'product_code',
        ];
        $newCustom = [];
        foreach ($submittedItem as $k => $v) {
            $kNorm = $norm($k);
            if ($kNorm === '' || in_array($kNorm, $reserved, true) || !is_scalar($v)) {
                continue;
            }
            $vNorm = $norm($v);
            if ($vNorm !== '') {
                $newCustom[$kNorm] = $vNorm;
            }
        }
        ksort($newCustom);

        return $origCustom !== $newCustom;
    }

    public function updateBillStatus(): void
    {
        $this->validateCsrf();
        $id = (int) ($_POST['bill_id'] ?? 0);
        $cid = Auth::concernId();

        $bill = null;
        if ($cid) {
            $bill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ? AND concern_id = ?', [$id, $cid]);
        } else {
            $bill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ?', [$id]);
        }

        if (!$bill) {
            $this->flash('error', 'Purchase Bill not found or access denied.');
            $this->redirect('/m/purchase_billing');
            return;
        }

        $paymentStatus = trim($_POST['payment_status'] ?? 'unpaid');
        $inwardStatus = $bill['inward_status'] ?? 'pending';
        $notes = trim($_POST['notes'] ?? '');

        if (!in_array($paymentStatus, ['unpaid', 'partial', 'paid'], true)) {
            $paymentStatus = 'unpaid';
        }
        DB::query(
            'UPDATE purchase_bills SET payment_status = ?, inward_status = ?, notes = ? WHERE id = ?',
            [$paymentStatus, $inwardStatus, $notes, $id]
        );

        $this->flash('success', "Purchase Bill #{$bill['bill_no']} updated: Payment [{$paymentStatus}], Inward [{$inwardStatus}].");
        $this->redirect('/m/purchase_billing');
    }

    public function deleteBillFromProductAdding(): void
    {
        ModuleGuard::enforce('product_adding', 'delete');
        $this->validateCsrf();

        $billId = (int) ($_POST['bill_id'] ?? 0);
        $concernId = Auth::concernId();
        if ($billId <= 0) {
            $this->flash('error', 'Invalid purchase bill ID.');
            $this->redirect('/m/product_adding');
            return;
        }

        try {
            PurchaseBillSourceService::ensureSchema();
            PurchaseStockItemOverrideService::initTable();
            PurchaseDamageService::initTable();
            DB::beginTransaction();

            $billSql = 'SELECT * FROM purchase_bills WHERE id = ?';
            $billParams = [$billId];
            if ($concernId) {
                $billSql .= ' AND concern_id = ?';
                $billParams[] = $concernId;
            }
            $billSql .= ' FOR UPDATE';
            $bill = DB::fetch($billSql, $billParams);
            if (!$bill) {
                throw new \RuntimeException('Purchase Bill not found or access denied.');
            }

            $sourceModule = (string) ($bill['source_module'] ?? 'purchase_billing');
            if (!in_array($sourceModule, ['product_adding', 'purchase_billing'], true)) {
                throw new \RuntimeException('This bill cannot be deleted from Product Adding.');
            }

            $billConcernId = (int) $bill['concern_id'];
            $items = DB::fetchAll(
                'SELECT * FROM purchase_bill_items WHERE purchase_bill_id = ? AND concern_id = ? ORDER BY id ASC FOR UPDATE',
                [$billId, $billConcernId]
            );
            if ($sourceModule === 'purchase_billing') {
                if (!$items) {
                    throw new \RuntimeException('This Purchase Billing invoice has no line items and cannot be deleted from Product Adding.');
                }
                $stockedCount = (int) DB::fetchValue(
                    "SELECT COUNT(*)
                     FROM purchase_bill_items
                     WHERE purchase_bill_id = ?
                       AND COALESCE(NULLIF(inward_status, ''), ?) = 'completed'",
                    [$billId, $bill['inward_status'] ?? 'pending']
                );
                if ($stockedCount > 0 || ($bill['inward_status'] ?? 'pending') === 'completed') {
                    throw new \RuntimeException('This Purchase Billing invoice is no longer eligible for deletion from Product Adding.');
                }
            }

            $itemIds = array_map(static fn(array $item): int => (int) $item['id'], $items);
            $this->assertProductAddingBillHasNoDependents($itemIds);
            $this->reverseUnusedPurchaseBillStock($billConcernId, $billId, $items);

            AuditLog::logOrThrow(
                'DELETE',
                'purchase_bills',
                $billId,
                [
                    'bill_no' => $bill['bill_no'],
                    'source_module' => $sourceModule,
                    'supplier_id' => (int) $bill['supplier_id'],
                    'item_count' => count($items),
                    'net_amount' => (float) $bill['net_amount'],
                ],
                null
            );

            DB::query('DELETE FROM purchase_bill_items WHERE purchase_bill_id = ?', [$billId]);
            DB::query('DELETE FROM purchase_bills WHERE id = ? AND concern_id = ?', [$billId, $billConcernId]);
            if (!empty($bill['exchange_damage_id'])) {
                $exDamageId = (int) $bill['exchange_damage_id'];
                DB::query(
                    'DELETE FROM purchase_damage_exchanges WHERE damage_id = ? AND concern_id = ?',
                    [$exDamageId, $billConcernId]
                );
                DB::query(
                    "UPDATE purchase_damage_quarantine SET status = 'Quarantined' WHERE id = ? AND concern_id = ? AND status = 'Exchanged'",
                    [$exDamageId, $billConcernId]
                );
            }
            DB::commit();
            \App\Services\VariantService::endBatchCache();

            try {
                RollRegistryService::syncSpecs($billConcernId);
            } catch (\Throwable $syncError) {
                error_log('Purchase bill deleted but roll registry synchronization failed: ' . $syncError->getMessage());
                $this->flash('error', "Purchase Bill #{$bill['bill_no']} was deleted, but the fabric roll summary could not be refreshed: " . $syncError->getMessage());
                $this->redirect('/m/product_adding');
                return;
            }

            $this->flash('success', "Purchase Bill #{$bill['bill_no']} deleted. Any unused finished-goods stock was reversed.");
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            $this->flash('error', 'Could not delete purchase bill: ' . $e->getMessage());
        }

        $this->redirect('/m/product_adding');
    }

    private function assertProductAddingBillHasNoDependents(array $itemIds): void
    {
        if (!$itemIds) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        if (DB::fetch(
            "SELECT id FROM program_rolls
             WHERE purchase_bill_item_id IN ({$placeholders})
             LIMIT 1 FOR UPDATE",
            $itemIds
        )) {
            throw new \RuntimeException('This bill has rolls linked to production. Remove or cancel those production allocations before deleting it.');
        }

        if (DB::fetch(
            "SELECT id FROM purchase_damage_quarantine
             WHERE purchase_bill_item_id IN ({$placeholders})
             LIMIT 1 FOR UPDATE",
            $itemIds
        )) {
            throw new \RuntimeException('This bill has linked damage records. Resolve those records before deleting it.');
        }
    }

    private function reverseUnusedPurchaseBillStock(int $concernId, int $billId, array $items): void
    {
        $itemIds = array_map(static fn(array $item): int => (int) $item['id'], $items);
        $sourceItemRefs = '';
        $sourceParams = [];
        if ($itemIds) {
            $itemPlaceholders = implode(',', array_fill(0, count($itemIds), '?'));
            $sourceItemRefs = " OR (ref_module IN ('Purchase Inward Item', 'Product Adding Stock Correction') AND ref_id IN ({$itemPlaceholders}))";
            $sourceParams = $itemIds;
        }

        $sourceRows = DB::fetchAll(
            "SELECT id, variant_id, location, qty_in, qty_out
             FROM stock_ledger
             WHERE concern_id = ?
               AND ( (ref_module = 'Purchase Inward' AND ref_id = ?) {$sourceItemRefs} )
             ORDER BY id ASC
             FOR UPDATE",
            array_merge([$concernId, $billId], $sourceParams)
        );

        $movements = [];
        foreach ($sourceRows as $row) {
            $variantId = (int) $row['variant_id'];
            $location = (string) $row['location'];
            $key = $variantId . "\0" . $location;
            if (!isset($movements[$key])) {
                $movements[$key] = [
                    'variant_id' => $variantId,
                    'location' => $location,
                    'qty' => 0.0,
                    'first_ledger_id' => (int) $row['id'],
                ];
            }
            $movements[$key]['qty'] += (float) $row['qty_in'] - (float) $row['qty_out'];
            $movements[$key]['first_ledger_id'] = min($movements[$key]['first_ledger_id'], (int) $row['id']);
        }

        ksort($movements);
        foreach ($movements as $movement) {
            $qty = round((float) $movement['qty'], 2);
            if ($qty < -0.0001) {
                throw new \RuntimeException('The bill stock ledger has an invalid negative balance; deletion was stopped without changing stock.');
            }
            if ($qty <= 0.0001) {
                continue;
            }

            $variantId = (int) $movement['variant_id'];
            $location = (string) $movement['location'];
            $stock = DB::fetch(
                'SELECT qty FROM stocks WHERE concern_id = ? AND variant_id = ? AND location = ? FOR UPDATE',
                [$concernId, $variantId, $location]
            );

            $outflowSql = "SELECT id FROM stock_ledger
                           WHERE concern_id = ? AND variant_id = ? AND location = ?
                             AND id > ? AND qty_out > 0
                             AND NOT (
                                 (ref_module = 'Purchase Inward' AND ref_id = ?)
                                 {$sourceItemRefs}
                             )
                             AND ref_module <> 'Purchase Stock Adjustment'
                           ORDER BY id ASC LIMIT 1 FOR UPDATE";
            $outflowParams = [$concernId, $variantId, $location, (int) $movement['first_ledger_id'], $billId];
            if ($itemIds) {
                $outflowParams = array_merge($outflowParams, $itemIds);
            }
            if (DB::fetch($outflowSql, $outflowParams)) {
                throw new \RuntimeException('Finished-goods stock from this bill has been used. The entire bill must remain unchanged.');
            }

            $availableQty = $stock ? max(0.0, (float) $stock['qty']) : 0.0;
            $hasStockAdjustmentOut = (bool) DB::fetch(
                "SELECT id FROM stock_ledger
                 WHERE concern_id = ? AND variant_id = ? AND location = ?
                   AND id > ? AND qty_out > 0
                   AND ref_module = 'Purchase Stock Adjustment'
                 LIMIT 1 FOR UPDATE",
                [$concernId, $variantId, $location, (int) $movement['first_ledger_id']]
            );
            if ($availableQty + 0.0001 < $qty && !$hasStockAdjustmentOut) {
                throw new \RuntimeException('Some bill stock is no longer available at its original location, so it cannot be safely reversed.');
            }

            $reverseQty = min($qty, $availableQty);
            if ($reverseQty > 0.0001) {
                StockService::move(
                    $concernId,
                    $variantId,
                    $location,
                    0.0,
                    $reverseQty,
                    'Purchase Bill Reversal',
                    $billId,
                    "Unused stock reversed while deleting Purchase Bill #{$billId}",
                    Auth::id()
                );
            }
        }
    }

    public function deleteBill(): void
    {
        $this->validateCsrf();
        $id = (int) ($_POST['bill_id'] ?? 0);
        $cid = Auth::concernId();

        $bill = null;
        if ($cid) {
            $bill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ? AND concern_id = ?', [$id, $cid]);
        } else {
            $bill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ?', [$id]);
        }

        if (!$bill) {
            $this->flash('error', 'Purchase Bill not found or access denied.');
            $this->redirect('/m/purchase_billing');
            return;
        }

        PurchaseBillSourceService::ensureSchema();
        DB::beginTransaction();
        try {
            DB::query('DELETE FROM purchase_bill_items WHERE purchase_bill_id = ?', [$id]);
            DB::query('DELETE FROM purchase_bills WHERE id = ?', [$id]);
            DB::commit();
            \App\Services\VariantService::endBatchCache();

            // Re-sync concern roll specs cleanly to prune specs solely backed by the deleted bill
            RollRegistryService::syncSpecs($cid);

            $this->flash('success', "Purchase Bill #{$bill['bill_no']} deleted successfully.");
        } catch (\Exception $e) {
            DB::rollBack();
            $this->flash('error', 'Failed to delete purchase bill: ' . $e->getMessage());
        }

        $this->redirect('/m/purchase_billing');
    }

    // 3. PURCHASE DAMAGE
    public static function fetchPurchaseDamageData(?int $cid): array
    {
        PurchaseDamageService::initTable();
        $sql = "SELECT history_source, record_id, damage_no, concern_id, concern_name, supplier_name,
               item_name, item_code, item_type, tag_code, qty, location, reason, notes,
               exchange_bill_id, exchange_bill_no, exchange_invoice_no, exchange_inward_status,
               exchange_item_name, exchange_item_code, exchange_qty, exchange_weight,
               source_color, source_pattern, source_purchase_date, source_expiry_date,
                       damaged_weight, estimated_loss, action_taken, created_at
                FROM (
                    SELECT 'legacy' AS history_source, pd.id AS record_id,
                           pd.damage_no COLLATE utf8mb4_unicode_ci AS damage_no,
                           pd.concern_id,
                           con.name COLLATE utf8mb4_unicode_ci AS concern_name,
                           s.name COLLATE utf8mb4_unicode_ci AS supplier_name,
                           v.name COLLATE utf8mb4_unicode_ci AS item_name,
                           v.product_code COLLATE utf8mb4_unicode_ci AS item_code,
                           'legacy' COLLATE utf8mb4_unicode_ci AS item_type,
                           CAST(NULL AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS tag_code,
                           pd.qty,
                           pd.location COLLATE utf8mb4_unicode_ci AS location,
                           pd.reason COLLATE utf8mb4_unicode_ci AS reason,
                           CAST(NULL AS CHAR(255)) COLLATE utf8mb4_unicode_ci AS notes,
                           NULL AS exchange_bill_id,
                           CAST(NULL AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS exchange_bill_no,
                           CAST(NULL AS CHAR(100)) COLLATE utf8mb4_unicode_ci AS exchange_invoice_no,
                           CAST(NULL AS CHAR(30)) COLLATE utf8mb4_unicode_ci AS exchange_inward_status,
                           CAST(NULL AS CHAR(255)) COLLATE utf8mb4_unicode_ci AS exchange_item_name,
                           CAST(NULL AS CHAR(100)) COLLATE utf8mb4_unicode_ci AS exchange_item_code,
                           0 AS exchange_qty, 0 AS exchange_weight,
                           CAST(NULL AS CHAR(100)) COLLATE utf8mb4_unicode_ci AS source_color,
                           CAST(NULL AS CHAR(150)) COLLATE utf8mb4_unicode_ci AS source_pattern,
                           NULL AS source_purchase_date,
                           NULL AS source_expiry_date,
                           0 AS damaged_weight, 0 AS estimated_loss,
                           pd.action_taken COLLATE utf8mb4_unicode_ci AS action_taken,
                           pd.created_at
                    FROM purchase_damages pd
                    JOIN suppliers s ON pd.supplier_id = s.id
                    JOIN variants v ON pd.variant_id = v.id
                    LEFT JOIN concerns con ON con.id = pd.concern_id
                    UNION ALL
                    SELECT 'quarantine' AS history_source, q.id AS record_id,
                           q.damage_no COLLATE utf8mb4_unicode_ci AS damage_no,
                           q.concern_id,
                           con.name COLLATE utf8mb4_unicode_ci AS concern_name,
                           q.supplier_name COLLATE utf8mb4_unicode_ci AS supplier_name,
                           q.item_name COLLATE utf8mb4_unicode_ci AS item_name,
                           q.item_code COLLATE utf8mb4_unicode_ci AS item_code,
                           q.item_type COLLATE utf8mb4_unicode_ci AS item_type,
                           q.tag_code COLLATE utf8mb4_unicode_ci AS tag_code,
                           q.qty,
                           q.location COLLATE utf8mb4_unicode_ci AS location,
                           q.reason COLLATE utf8mb4_unicode_ci AS reason,
                           q.notes COLLATE utf8mb4_unicode_ci AS notes,
                           COALESCE(ex.replacement_bill_id, rpbi.purchase_bill_id) AS exchange_bill_id,
                           rpb.bill_no COLLATE utf8mb4_unicode_ci AS exchange_bill_no,
                           rpb.supplier_invoice_no COLLATE utf8mb4_unicode_ci AS exchange_invoice_no,
                           COALESCE(NULLIF(rpbi.inward_status, ''), rpb.inward_status, 'pending') COLLATE utf8mb4_unicode_ci AS exchange_inward_status,
                           ex.replacement_item_name COLLATE utf8mb4_unicode_ci AS exchange_item_name,
                           ex.replacement_item_code COLLATE utf8mb4_unicode_ci AS exchange_item_code,
                           COALESCE(ex.replacement_qty, 0) AS exchange_qty,
                           COALESCE(ex.replacement_weight, 0) AS exchange_weight,
                           COALESCE(pbi_src.color, q.roll_source_color) COLLATE utf8mb4_unicode_ci AS source_color,
                           COALESCE(pbi_src.pattern, q.roll_source_design_name) COLLATE utf8mb4_unicode_ci AS source_pattern,
                           pbi_src.purchase_date AS source_purchase_date,
                           pbi_src.expiry_date AS source_expiry_date,
                           q.damaged_weight, q.estimated_loss,
                           q.status COLLATE utf8mb4_unicode_ci AS action_taken,
                           q.created_at
                    FROM purchase_damage_quarantine q
                    LEFT JOIN concerns con ON con.id = q.concern_id
                    LEFT JOIN purchase_bill_items pbi_src ON pbi_src.id = q.purchase_bill_item_id
                    LEFT JOIN purchase_damage_exchanges ex
                      ON ex.damage_id = q.id AND ex.concern_id = q.concern_id
                    LEFT JOIN purchase_bill_items rpbi ON rpbi.id = ex.replacement_purchase_bill_item_id
                    LEFT JOIN purchase_bills rpb ON rpb.id = COALESCE(ex.replacement_bill_id, rpbi.purchase_bill_id)
                    WHERE q.status != 'Deleted'
                ) damage_history
                WHERE damage_history.history_source = 'quarantine'
                  AND damage_history.action_taken IN ('Quarantined', 'Exchanged')";
        $params = [];
        if ($cid) {
            $sql .= ' AND damage_history.concern_id = ?';
            $params[] = $cid;
        }
        $sql .= ' ORDER BY damage_history.created_at DESC LIMIT 200';
        $damages = DB::fetchAll($sql, $params);
        $quarantineIds = [];
        foreach ($damages as $damage) {
            if (($damage['history_source'] ?? '') === 'quarantine') {
                $quarantineIds[] = (int) $damage['record_id'];
            }
        }
        if ($quarantineIds) {
            $placeholders = implode(',', array_fill(0, count($quarantineIds), '?'));
            $photoRows = DB::fetchAll(
                "SELECT damage_id, photo_url
                 FROM purchase_damage_quarantine_photos
                 WHERE damage_id IN ({$placeholders})
                 ORDER BY damage_id, unit_number",
                $quarantineIds
            );
            $photoUrlsByDamage = [];
            foreach ($photoRows as $photoRow) {
                $photoUrlsByDamage[(int) $photoRow['damage_id']][] = $photoRow['photo_url'];
            }
            foreach ($damages as &$damage) {
                $recordId = (int) ($damage['record_id'] ?? 0);
                $damage['photo_urls'] = $photoUrlsByDamage[$recordId] ?? [];
                if (!$damage['photo_urls'] && !empty($damage['photo_url'])) {
                    $damage['photo_urls'][] = $damage['photo_url'];
                }
            }
            unset($damage);
        } else {
            foreach ($damages as &$damage) {
                $damage['photo_urls'] = !empty($damage['photo_url']) ? [$damage['photo_url']] : [];
            }
            unset($damage);
        }
        $damageReasons = $cid ? PurchaseDamageService::getDamageReasons((int) $cid) : [];
        return [
            'damages' => $damages,
            'damageReasons' => $damageReasons,
        ];
    }

    public function damage(): void
    {
        $isSuperAdmin = Auth::isSuperAdmin();
        $cid = Auth::concernId();
        if ($isSuperAdmin && array_key_exists('concern_id', $_GET)) {
            $requestedConcernId = $_GET['concern_id'];
            $cid = is_scalar($requestedConcernId) && trim((string) $requestedConcernId) !== ''
                ? (int) $requestedConcernId
                : null;
        }
        $this->redirect('/m/purchase_stocks?tab=damage' . ($isSuperAdmin ? '&concern_id=' . (int) ($cid ?? 0) : ''));
    }

    public function exportDamage(): void
    {
        ModuleGuard::enforce('purchase_stocks', 'view');
        PurchaseDamageService::initTable();

        $cid = Auth::exportConcernId();
        $format = is_scalar($_GET['format'] ?? null)
            ? strtolower(trim((string) $_GET['format']))
            : 'excel';
        $period = is_scalar($_GET['period'] ?? null) ? (string) $_GET['period'] : 'all';
        $singleDate = is_scalar($_GET['single_date'] ?? null) ? (string) $_GET['single_date'] : null;
        $fromDate = is_scalar($_GET['from_date'] ?? null) ? (string) $_GET['from_date'] : null;
        $toDate = is_scalar($_GET['to_date'] ?? null) ? (string) $_GET['to_date'] : null;
        $dateScope = \App\Services\ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $sql = "SELECT history_source, record_id, damage_no, concern_id, concern_name, supplier_name,
                       item_name, item_code, item_type, tag_code, qty, location, reason, notes,
                       damaged_weight, estimated_loss, action_taken, created_at
                FROM (
                    SELECT 'legacy' AS history_source, pd.id AS record_id,
                           pd.damage_no COLLATE utf8mb4_unicode_ci AS damage_no,
                           pd.concern_id,
                           con.name COLLATE utf8mb4_unicode_ci AS concern_name,
                           s.name COLLATE utf8mb4_unicode_ci AS supplier_name,
                           v.name COLLATE utf8mb4_unicode_ci AS item_name,
                           v.product_code COLLATE utf8mb4_unicode_ci AS item_code,
                           'legacy' COLLATE utf8mb4_unicode_ci AS item_type,
                           CAST(NULL AS CHAR(50)) COLLATE utf8mb4_unicode_ci AS tag_code,
                           pd.qty,
                           pd.location COLLATE utf8mb4_unicode_ci AS location,
                           pd.reason COLLATE utf8mb4_unicode_ci AS reason,
                           CAST(NULL AS CHAR(255)) COLLATE utf8mb4_unicode_ci AS notes,
                           0 AS damaged_weight, 0 AS estimated_loss,
                           pd.action_taken COLLATE utf8mb4_unicode_ci AS action_taken,
                           pd.created_at
                    FROM purchase_damages pd
                    JOIN suppliers s ON pd.supplier_id = s.id
                    JOIN variants v ON pd.variant_id = v.id
                    LEFT JOIN concerns con ON con.id = pd.concern_id
                    UNION ALL
                    SELECT 'quarantine' AS history_source, q.id AS record_id,
                           q.damage_no COLLATE utf8mb4_unicode_ci AS damage_no,
                           q.concern_id,
                           con.name COLLATE utf8mb4_unicode_ci AS concern_name,
                           q.supplier_name COLLATE utf8mb4_unicode_ci AS supplier_name,
                           q.item_name COLLATE utf8mb4_unicode_ci AS item_name,
                           q.item_code COLLATE utf8mb4_unicode_ci AS item_code,
                           q.item_type COLLATE utf8mb4_unicode_ci AS item_type,
                           q.tag_code COLLATE utf8mb4_unicode_ci AS tag_code,
                           q.qty,
                           q.location COLLATE utf8mb4_unicode_ci AS location,
                           q.reason COLLATE utf8mb4_unicode_ci AS reason,
                           q.notes COLLATE utf8mb4_unicode_ci AS notes,
                           q.damaged_weight, q.estimated_loss,
                           q.status COLLATE utf8mb4_unicode_ci AS action_taken,
                           q.created_at
                    FROM purchase_damage_quarantine q
                    LEFT JOIN concerns con ON con.id = q.concern_id
                    WHERE q.status != 'Deleted'
                ) damage_history";
        $where = [];
        $params = [];
        if ($cid) {
            $where[] = 'damage_history.concern_id = ?';
            $params[] = $cid;
        }
        if ($dateScope['start_date'] && $dateScope['end_date']) {
            $where[] = 'DATE(damage_history.created_at) BETWEEN ? AND ?';
            $params[] = $dateScope['start_date'];
            $params[] = $dateScope['end_date'];
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY damage_history.created_at DESC';
        $damages = DB::fetchAll($sql, $params);

        $headers = [
            'Damage No.',
            'Date',
            'Concern',
            'Supplier',
            'Fabric / Product',
            'Item Code',
            'Item Type',
            'Quantity',
            'Damaged Weight',
            'Estimated Loss',
            'Reason',
            'Notes',
            'Status',
            'Record Source',
        ];
        $rows = [];
        $totalQty = 0.0;
        $totalWeight = 0.0;
        $totalLoss = 0.0;
        foreach ($damages as $damage) {
            $totalQty += (float) $damage['qty'];
            $totalWeight += (float) $damage['damaged_weight'];
            $totalLoss += (float) $damage['estimated_loss'];
            $rows[] = [
                $damage['damage_no'],
                date('d M Y, h:i A', strtotime($damage['created_at'])),
                $damage['concern_name'] ?: '—',
                $damage['supplier_name'] ?: '—',
                $damage['item_name'],
                $damage['tag_code'] ?: ($damage['item_code'] ?: '—'),
                $damage['item_type'],
                (float) $damage['qty'],
                (float) $damage['damaged_weight'],
                '₹' . number_format((float) $damage['estimated_loss'], 2),
                $damage['reason'] ?: 'Unspecified defect',
                $damage['notes'] ?: '',
                $damage['action_taken'] ?: 'Quarantined',
                $damage['history_source'],
            ];
        }

        $concernName = $cid
            ? (string) (DB::fetchValue('SELECT name FROM concerns WHERE id = ?', [$cid]) ?: 'Selected Concern')
            : 'All Concerns';
        $metadata = [
            'Concern / Outlet' => $concernName,
            'Period Scope' => $dateScope['label'],
            'Total Records' => (string) count($damages),
            'Total Quantity' => number_format($totalQty, 2),
            'Damaged Weight' => number_format($totalWeight, 2),
            'Estimated Loss' => '₹' . number_format($totalLoss, 2),
        ];
        $totals = [
            'Totals: ' . count($damages) . ' records',
            '',
            '',
            '',
            '',
            '',
            '',
            $totalQty,
            $totalWeight,
            '₹' . number_format($totalLoss, 2),
            '',
            '',
            '',
            '',
        ];
        $filename = 'purchase_damage_' . date('Ymd_His');

        if ($format === 'pdf') {
            \App\Services\ExportService::renderPdfView('Purchase Damage & Quarantine Report', $metadata, $headers, $rows, $totals);
        } elseif ($format === 'csv') {
            \App\Services\ExportService::downloadCsv($filename, $headers, $rows, $totals);
        } else {
            \App\Services\ExportService::downloadExcel($filename, 'Purchase Damage & Quarantine Report', $metadata, $headers, $rows, $totals);
        }
    }

    public function scanPurchaseDamageTag(): void
    {
        $this->validateCsrf();
        $cid = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        if (!$cid) {
            $this->renderJson(['success' => false, 'message' => 'Select a concern before scanning labels.'], 422);
            return;
        }

        try {
            $item = PurchaseDamageService::resolveTag($cid, (string) ($_POST['tag_code'] ?? ''));
            $this->renderJson(['success' => true, 'item' => $item]);
        } catch (\RuntimeException $e) {
            $this->renderJson(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function addDamageReason(): void
    {
        ModuleGuard::enforce('purchase_stocks', 'add');
        $this->validateCsrf();

        $cid = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        $reason = $_POST['reason'] ?? null;
        if (!$cid || !is_scalar($reason)) {
            $this->renderJson(['success' => false, 'message' => 'Enter a valid damage reason.'], 422);
            return;
        }

        try {
            $savedReason = PurchaseDamageService::addDamageReason($cid, (string) $reason, Auth::id());
            $this->renderJson([
                'success' => true,
                'reason' => $savedReason,
                'message' => 'Damage reason is available in the dropdown.',
            ]);
        } catch (\RuntimeException $e) {
            $this->renderJson(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function storeDamage(): void
    {
        $this->validateCsrf();
        $cid = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();

        if (!$cid) {
            $this->flash('error', 'Please choose a concern for this purchase damage.');
            $this->redirect('/m/purchase_stocks?tab=damage');
        }

        $rawScannedItems = $_POST['scanned_items'] ?? '';
        $scannedItems = is_string($rawScannedItems) ? json_decode($rawScannedItems, true) : null;
        if (!is_array($scannedItems)) {
            $scannedItems = [];
        }

        try {
            $result = PurchaseDamageService::saveScannedDamage(
                $cid,
                $scannedItems,
                trim((string) ($_POST['reason'] ?? '')),
                trim((string) ($_POST['notes'] ?? '')),
                Auth::id(),
                $_FILES['damage_images'] ?? []
            );

            $quarantinedQty = number_format((float) $result['count'], 2);
            $this->flash(
                'success',
                "Purchase Damage '{$result['damage_no']}' quarantined {$quarantinedQty} unit(s); stock was updated."
            );
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed to record damage: ' . $e->getMessage());
        }

        $this->redirect('/m/purchase_stocks?tab=damage' . (Auth::isSuperAdmin() && $cid ? '&concern_id=' . $cid : ''));
    }

    public function updateDamageRecord(): void
    {
        ModuleGuard::enforce('purchase_stocks', 'edit');
        $this->validateCsrf();

        $damageId = (int) ($_POST['damage_id'] ?? 0);
        $concernId = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        $returnUrl = '/m/purchase_stocks?tab=damage' . (Auth::isSuperAdmin() && $concernId ? '&concern_id=' . $concernId : '');

        $rawQty = $_POST['qty'] ?? null;
        $reason = $_POST['reason'] ?? null;
        $notes = $_POST['notes'] ?? '';
        if (
            !$damageId ||
            !$concernId ||
            !is_scalar($rawQty) ||
            !is_numeric($rawQty) ||
            !is_scalar($reason) ||
            !is_scalar($notes)
        ) {
            $this->flash('error', 'Enter valid quarantine record details.');
            $this->redirect($returnUrl);
            return;
        }
        $qty = (float) $rawQty;
        $reason = trim((string) $reason);
        $notes = trim((string) $notes);
        if (!is_finite($qty) || $qty <= 0 || $qty > 500 || $reason === '' || strlen($reason) > 255 || strlen($notes) > 2000) {
            $this->flash('error', 'Enter a valid quantity, reason, and notes within the allowed limits.');
            $this->redirect($returnUrl);
            return;
        }

        try {
            $result = PurchaseDamageService::updateQuarantineRecord(
                $concernId,
                $damageId,
                $qty,
                $reason,
                $notes,
                Auth::id()
            );
            AuditLog::log(
                'UPDATE',
                'purchase_damage_quarantine',
                $damageId,
                $result['before'],
                $result['after']
            );
            $this->flash('success', 'Quarantine record updated and stock balances reconciled.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed to update quarantine record: ' . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function recordDamageExchange(): void
    {
        ModuleGuard::enforce('purchase_stocks', 'edit');
        $this->validateCsrf();

        $damageId = (int) ($_POST['damage_id'] ?? 0);
        $concernId = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        $returnUrl = '/m/purchase_stocks?tab=damage'
            . (Auth::isSuperAdmin() && $concernId ? '&concern_id=' . $concernId : '');

        $rawProductId = $_POST['replacement_product_id'] ?? null;
        if ($rawProductId === null || $rawProductId === '') {
            if (!$damageId || !$concernId) {
                $this->flash('error', 'Select a valid quarantined damage record to exchange.');
                $this->redirect($returnUrl);
                return;
            }
            $overrides = [
                'item_name' => $_POST['replacement_item_name'] ?? null,
                'color' => $_POST['replacement_color'] ?? null,
                'pattern' => $_POST['replacement_pattern'] ?? null,
                'qty' => $_POST['replacement_qty'] ?? null,
                'weight' => $_POST['replacement_weight'] ?? null,
                'purchase_date' => $_POST['replacement_purchase_date'] ?? null,
                'expiry_date' => $_POST['replacement_expiry_date'] ?? null,
                'notes' => $_POST['notes'] ?? null,
            ];
            try {
                $result = PurchaseDamageService::createSupplierExchangeBatch(
                    $concernId,
                    $damageId,
                    Auth::id(),
                    $overrides
                );
                AuditLog::log('CREATE', 'purchase_damage_exchanges', $damageId, null, $result);
                $this->flash(
                    'success',
                    "Replacement batch '{$result['replacement_invoice_no']}' created under "
                        . ($result['supplier_name'] ?: 'Supplier')
                        . " for '{$result['damage_no']}' (₹0.00 extra invoice charge). Print replacement labels and click Add stock."
                );
                $this->redirect('/m/product_adding?bill_id=' . (int) $result['replacement_bill_id']);
                return;
            } catch (\Throwable $e) {
                $this->flash('error', 'Failed to create supplier exchange batch: ' . $e->getMessage());
                $this->redirect($returnUrl);
                return;
            }
        }

        $replacementProductId = filter_var(
            is_scalar($rawProductId) ? (string) $rawProductId : '',
            FILTER_VALIDATE_INT
        );
        $rawWeight = $_POST['replacement_weight'] ?? null;
        $replacementWeight = null;
        if ($rawWeight !== null && $rawWeight !== '') {
            if (!is_scalar($rawWeight) || !is_numeric($rawWeight)) {
                $this->flash('error', 'Enter a valid replacement roll weight.');
                $this->redirect($returnUrl);
                return;
            }
            $replacementWeight = (float) $rawWeight;
            if (!is_finite($replacementWeight) || $replacementWeight <= 0) {
                $this->flash('error', 'Replacement roll weight must be greater than zero.');
                $this->redirect($returnUrl);
                return;
            }
        }

        if (!$damageId || !$concernId || $replacementProductId === false || $replacementProductId <= 0) {
            $this->flash('error', 'Select a valid quarantined item and replacement product.');
            $this->redirect($returnUrl);
            return;
        }

        try {
            $result = PurchaseDamageService::recordQuarantineExchange(
                $concernId,
                $damageId,
                $replacementProductId,
                $replacementWeight,
                Auth::id()
            );
            AuditLog::log('CREATE', 'purchase_damage_exchanges', $damageId, null, $result);
            $this->flash(
                'success',
                "Supplier exchange recorded for '{$result['damage_no']}': "
                    . number_format((float) $result['qty'], 2)
                    . " replacement unit(s) of {$result['replacement_item_name']} added to stock."
            );
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed to record supplier exchange: ' . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function restoreDamageRecord(): void
    {
        ModuleGuard::enforce('purchase_stocks', 'delete');
        $this->validateCsrf();

        $damageId = (int) ($_POST['damage_id'] ?? 0);
        $concernId = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        $returnUrl = '/m/purchase_stocks?tab=damage' . (Auth::isSuperAdmin() && $concernId ? '&concern_id=' . $concernId : '');

        if (!$damageId || !$concernId) {
            $this->flash('error', 'Select a valid quarantine record.');
            $this->redirect($returnUrl);
            return;
        }

        try {
            $result = PurchaseDamageService::deleteQuarantineRecord($concernId, $damageId, Auth::id());
            AuditLog::log(
                'DELETE',
                'purchase_damage_quarantine',
                $damageId,
                $result['before'],
                null
            );
            $this->flash('success', 'Damaged stock restored back to good stock.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed to restore quarantine record: ' . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }

    public function deleteDamageRecord(): void
    {
        ModuleGuard::enforce('purchase_stocks', 'delete');
        $this->validateCsrf();

        $damageId = (int) ($_POST['damage_id'] ?? 0);
        $concernId = Auth::isSuperAdmin()
            ? (int) ($_POST['concern_id'] ?? 0)
            : Auth::concernId();
        $returnUrl = '/m/purchase_stocks?tab=damage' . (Auth::isSuperAdmin() && $concernId ? '&concern_id=' . $concernId : '');

        if (!$damageId || !$concernId) {
            $this->flash('error', 'Select a valid quarantine record.');
            $this->redirect($returnUrl);
            return;
        }

        try {
            $result = PurchaseDamageService::writeOffQuarantineRecord($concernId, $damageId, Auth::id());
            AuditLog::log(
                'WRITE_OFF',
                'purchase_damage_quarantine',
                $damageId,
                $result['before'],
                $result['after']
            );
            $this->flash('success', 'Quarantine record removed without restoring to good stock.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Failed to delete quarantine record: ' . $e->getMessage());
        }

        $this->redirect($returnUrl);
    }
}
