<?php
// app/routes.php

use App\Controllers\AdminController;
use App\Controllers\AuditLogController;
use App\Controllers\AuthController;
use App\Controllers\CatalogMappingController;
use App\Controllers\ConcernDashboardController;
use App\Controllers\CouponController;
use App\Controllers\DamageController;
use App\Controllers\FinanceController;
use App\Controllers\InwardController;
use App\Controllers\LabelController;
use App\Controllers\OutwardController;
use App\Controllers\PrinterConfigController;
use App\Controllers\ProductAddingController;
use App\Controllers\ProductionController;
use App\Controllers\ProductionReturnController;
use App\Controllers\ProductionStockRequestController;
use App\Controllers\PurchaseController;
use App\Controllers\PurchaseStockController;
use App\Controllers\SalesController;
use App\Controllers\StaffController;
use App\Controllers\StockController;
use App\Controllers\SystemController;
use App\Controllers\VariantController;
use App\Core\Auth;
use App\Core\Router;

/** @var Router $router */

// Home / Landing Page - directly shows login if guest, or redirects to dashboard if authenticated
$router->get('/', [AuthController::class, 'showLogin']);
$router->post('/', [AuthController::class, 'login']);

// Authentication
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/logout', [AuthController::class, 'logout']);
$router->get('/select-concern', [AuthController::class, 'selectConcern']);
$router->post('/select-concern', [AuthController::class, 'setConcern']);
$router->get('/switch-concern', [AuthController::class, 'switchConcernAction']);

// ==========================================
// SUPER ADMIN MODULES (guarded 'super_admin')
// ==========================================
$router->get('/admin/dashboard', [AdminController::class, 'dashboard'], 'super_admin');
$router->get('/admin/dashboard/export', [AdminController::class, 'exportReports'], 'super_admin');
$router->get('/admin/reports/export', [AdminController::class, 'exportReports'], 'super_admin');
$router->get('/admin/switch-concern', [AdminController::class, 'switchConcern'], 'super_admin');
$router->get('/admin/concerns', [AdminController::class, 'concerns'], 'super_admin');
$router->get('/admin/concerns/export', [AdminController::class, 'exportConcerns'], 'super_admin');
$router->get('/admin/concerns/download', [AdminController::class, 'downloadConcernDossier'], 'super_admin');
$router->get('/admin/concerns/template', [AdminController::class, 'downloadConcernTemplate'], 'super_admin');
$router->post('/admin/concerns/store', [AdminController::class, 'storeConcern'], 'super_admin');
$router->post('/admin/concerns/update', [AdminController::class, 'updateConcern'], 'super_admin');
$router->post('/admin/concerns/delete', [AdminController::class, 'deleteConcern'], 'super_admin');
$router->post('/admin/concerns/toggle-module', [AdminController::class, 'toggleModule'], 'super_admin');
$router->get('/admin/assets', [AdminController::class, 'assets'], 'admin_assets', 'view');
$router->get('/admin/assets/export', [AdminController::class, 'exportAssets'], 'admin_assets', 'view');
$router->post('/admin/assets/store', [AdminController::class, 'storeAsset'], 'admin_assets', 'add');
$router->post('/admin/assets/update', [AdminController::class, 'updateAsset'], 'admin_assets', 'edit');
$router->post('/admin/assets/label-edit', [AdminController::class, 'updateAssetLabels'], 'admin_assets', 'edit');
$router->post('/admin/assets/assign-staff', [AdminController::class, 'assignAssetStaff'], 'admin_assets', 'edit');
$router->post('/admin/assets/delete', [AdminController::class, 'deleteAsset'], 'admin_assets', 'delete');
$router->post('/admin/assets/category/update', [AdminController::class, 'updateAssetCategory'], 'admin_assets', 'edit');
$router->post('/admin/assets/category/delete', [AdminController::class, 'deleteAssetCategory'], 'admin_assets', 'delete');
$router->post('/admin/assets/outward', [OutwardController::class, 'storeAssetTransfer'], 'outward', 'add');
$router->get('/admin/export-center', [AdminController::class, 'exportCenter'], 'super_admin');
$router->get('/admin/export-center/counts', [AdminController::class, 'exportCenterCounts'], 'super_admin', 'view', true);
$router->post('/admin/export-center/preview', [AdminController::class, 'previewExportCenter'], 'super_admin');
$router->post('/admin/export-center/download', [AdminController::class, 'downloadExportCenter'], 'super_admin');

$router->get('/admin/printer-config', [PrinterConfigController::class, 'index'], 'super_admin');
$router->post('/admin/printer-config/save', [PrinterConfigController::class, 'save'], 'super_admin');
$router->post('/admin/printer-config/activate', [PrinterConfigController::class, 'activate'], 'super_admin');
$router->post('/admin/printer-config/add-version', [PrinterConfigController::class, 'addVersion'], 'super_admin');
$router->post('/admin/printer-config/delete-version', [PrinterConfigController::class, 'deleteVersion'], 'super_admin');
$router->post('/admin/printer-config/reset', [PrinterConfigController::class, 'reset'], 'super_admin');
$router->get('/admin/printer-config/test-print', [PrinterConfigController::class, 'testPrint'], 'super_admin');

// Unified system settings and super-admin backup management
$router->get('/system/settings', [SystemController::class, 'settings'], 'super_admin');
$router->post('/system/settings/save', [SystemController::class, 'saveSettings'], 'super_admin');
$router->post('/system/settings/reset-theme', [SystemController::class, 'resetTheme'], 'super_admin');
$router->post('/system/settings/cash-correction', [SystemController::class, 'saveCashCorrection'], 'super_admin');
$router->get('/system/backup', [SystemController::class, 'backupRedirect'], 'super_admin');
$router->get('/system/backup/export-report', [SystemController::class, 'exportReport'], 'super_admin');
$router->get('/system/backup/download', [SystemController::class, 'downloadArchive'], 'super_admin');
$router->post('/system/backup/settings', [SystemController::class, 'updateBackupSettings'], 'super_admin');
$router->post('/system/backup/run-auto-now', [SystemController::class, 'runAutoBackupNow'], 'super_admin');
$router->post('/system/backup/clear-error', [SystemController::class, 'clearBackupError'], 'super_admin');
$router->post('/system/backup/create-whole', [SystemController::class, 'createWholeBackup'], 'super_admin');
$router->post('/system/backup/restore', [SystemController::class, 'restoreArchive'], 'super_admin');
$router->post('/system/backup/import', [SystemController::class, 'importBackup'], 'super_admin');
$router->post('/system/backup/delete', [SystemController::class, 'deleteArchive'], 'super_admin');
$router->post('/system/backup/reset-concerns', [SystemController::class, 'resetConcernData'], 'super_admin');

// ==========================================
// CONCERN MODULES (Strictly Guarded by concern_modules)
// ==========================================

// Catalog-only product creation
$router->get('/m/product_adding', [ProductAddingController::class, 'index'], 'product_adding', 'view');
$router->get('/m/product_adding/export', [ProductAddingController::class, 'export'], 'product_adding', 'export');
$router->get('/product_adding/export', [ProductAddingController::class, 'export'], 'product_adding', 'export');
$router->get('/m/product_adding/create', [ProductAddingController::class, 'create'], 'product_adding', 'add');
$router->get('/m/product_adding/edit_purchase_bill', [PurchaseController::class, 'editBillFromProductAdding'], 'product_adding', 'edit');
$router->post('/m/product_adding/delete_purchase_bill', [PurchaseController::class, 'deleteBillFromProductAdding'], 'product_adding', 'delete');
$router->post('/m/product_adding/store', [PurchaseController::class, 'storeBill'], 'product_adding', 'add');
$router->post('/m/product_adding/confirm_mismatch', [PurchaseController::class, 'confirmMismatchBill'], 'product_adding', 'add');
$router->post('/m/product_adding/update_purchase_bill', [PurchaseController::class, 'updateBill'], 'product_adding', 'edit');
$router->post('/m/product_adding/check_invoice', [PurchaseController::class, 'checkSupplierInvoiceNumberAjax'], 'product_adding', 'view');
$router->post('/m/product_adding/generate_labels', [LabelController::class, 'generateProductAddingLabels'], 'product_adding', 'add');
$router->post('/m/product_adding/add_to_stock', [LabelController::class, 'addProductAddingToStock'], 'product_adding', 'add');
$router->post('/m/product_adding/correct_stock_quantity', [LabelController::class, 'correctProductAddingStockQuantity'], 'product_adding', 'add');
$router->post('/m/product_adding/update_label_stock', [LabelController::class, 'updateProductAddingLabelStock'], 'product_adding', 'edit');
$router->post('/m/product_adding/add_purchase_bill_to_stock', [LabelController::class, 'addPurchaseBillingToStock'], 'product_adding', 'add');
$router->post('/m/product_adding/save_hsn', [PurchaseController::class, 'saveHsnAjax'], 'product_adding', 'add');
$router->post('/m/product_adding/save_roll_spec', [PurchaseController::class, 'saveRollSpecAjax'], 'product_adding', 'add');
$router->get('/m/product_adding/roll_photo_lookup', [PurchaseController::class, 'lookupRollPhotoAjax'], 'product_adding', 'view', true);
$router->post('/m/product_adding/suppliers/store', [PurchaseController::class, 'storeSupplierAjax'], 'product_adding', 'add');
$router->post('/m/product_adding/suppliers/update', [PurchaseController::class, 'updateSupplierAjax'], 'product_adding', 'edit');
$router->post('/m/product_adding/suppliers/delete', [PurchaseController::class, 'deleteSupplierAjax'], 'product_adding', 'delete');
$router->post('/m/product_adding/categories/store', [ProductAddingController::class, 'storeHierarchyAjax'], 'product_adding', 'add');
$router->post('/m/product_adding/attributes/store', [ProductAddingController::class, 'storeAttributeAjax'], 'product_adding', 'add');
$router->get('/m/product_adding/brands', [ProductAddingController::class, 'brandsListAjax'], 'product_adding', 'view', true);
$router->post('/m/product_adding/brands/store', [ProductAddingController::class, 'storeBrandAjax'], 'product_adding', 'add');
$router->post('/m/product_adding/brands/update', [ProductAddingController::class, 'updateBrandAjax'], 'product_adding', 'edit');
$router->post('/m/product_adding/brands/delete', [ProductAddingController::class, 'deleteBrandAjax'], 'product_adding', 'delete');
$router->get('/production/catalog-mapping', [CatalogMappingController::class, 'index'], 'catalog_mapping', 'view');
$router->get('/production/catalog-mapping/export', [CatalogMappingController::class, 'exportCatalog'], 'catalog_mapping', 'export');
$router->post('/production/catalog-mapping/import-preview', [CatalogMappingController::class, 'importCatalogPreview'], 'catalog_mapping', 'add');
$router->post('/production/catalog-mapping/import-commit', [CatalogMappingController::class, 'importCatalogCommit'], 'catalog_mapping', 'add');
$router->post('/production/catalog-mapping/quick-category', [CatalogMappingController::class, 'quickCreateCategory'], 'catalog_mapping', 'add');
$router->post('/production/catalog-mapping/quick-attribute', [CatalogMappingController::class, 'quickCreateAttribute'], 'catalog_mapping', 'add');
$router->post('/production/catalog-mapping/update-expiry-alert-days', [CatalogMappingController::class, 'updateExpiryAlertDays'], 'catalog_mapping', 'edit');
$router->post('/production/catalog-mapping/update-low-stock-alert-threshold', [CatalogMappingController::class, 'updateLowStockAlertThreshold'], 'catalog_mapping', 'edit');
$router->post('/production/catalog-mapping/update-hierarchy', [CatalogMappingController::class, 'updateHierarchy'], 'catalog_mapping', 'edit');
$router->post('/production/catalog-mapping/delete-hierarchy', [CatalogMappingController::class, 'deleteHierarchy'], 'catalog_mapping', 'delete');
$router->post('/production/catalog-mapping/toggle-hierarchy-complementary', [CatalogMappingController::class, 'toggleHierarchyComplementary'], 'catalog_mapping', 'edit');
$router->post('/production/catalog-mapping/create-hsn', [CatalogMappingController::class, 'createHsn'], 'catalog_mapping', 'add');
$router->post('/production/catalog-mapping/update-hsn', [CatalogMappingController::class, 'updateHsn'], 'catalog_mapping', 'edit');
$router->post('/production/catalog-mapping/delete-hsn', [CatalogMappingController::class, 'deleteHsn'], 'catalog_mapping', 'delete');
$router->post('/production/catalog-mapping/delete-variant', [CatalogMappingController::class, 'deleteVariant'], 'catalog_mapping', 'delete');
$router->post('/m/product_adding/quick-category', [CatalogMappingController::class, 'quickCreateCategory'], 'product_adding', 'add');
$router->post('/m/product_adding/quick-attribute', [CatalogMappingController::class, 'quickCreateAttribute'], 'product_adding', 'add');
$router->post('/m/product_adding/update-hierarchy', [CatalogMappingController::class, 'updateHierarchy'], 'product_adding', 'edit');
$router->post('/m/product_adding/delete-hierarchy', [CatalogMappingController::class, 'deleteHierarchy'], 'product_adding', 'delete');
$router->post('/m/product_adding/toggle-hierarchy-complementary', [CatalogMappingController::class, 'toggleHierarchyComplementary'], 'product_adding', 'edit');
$router->post('/production/catalog-mapping/toggle-hierarchy-complementary', [CatalogMappingController::class, 'toggleHierarchyComplementary'], 'catalog_mapping', 'edit');
$router->post('/m/product_adding/create-hsn', [CatalogMappingController::class, 'createHsn'], 'product_adding', 'add');
$router->post('/m/product_adding/update-hsn', [CatalogMappingController::class, 'updateHsn'], 'product_adding', 'edit');
$router->post('/m/product_adding/delete-hsn', [CatalogMappingController::class, 'deleteHsn'], 'product_adding', 'delete');
$router->post('/m/product_adding/delete-variant', [CatalogMappingController::class, 'deleteVariant'], 'product_adding', 'delete');
$router->get('/api/product-adding/subcategories', [ProductAddingController::class, 'subcategories'], 'product_adding', 'view', true);
$router->get('/api/product-adding/sub-subcategories', [ProductAddingController::class, 'subSubcategories'], 'product_adding', 'view', true);

// Dashboard & Concern Reports
$router->get('/dashboard', [ConcernDashboardController::class, 'index']);
$router->get('/dashboard/export', [ConcernDashboardController::class, 'exportDashboard'], 'concern_dashboard', 'export');
$router->get('/m/concern_dashboard', [ConcernDashboardController::class, 'index']);
$router->get('/m/concern_dashboard/export', [ConcernDashboardController::class, 'exportDashboard'], 'concern_dashboard', 'export');
$router->get('/m/export-center', [ConcernDashboardController::class, 'exportCenter']);
$router->get('/m/export-center/counts', [ConcernDashboardController::class, 'exportCenterCounts'], null, 'view', true);
$router->post('/m/export-center/preview', [ConcernDashboardController::class, 'previewExportCenter']);
$router->post('/m/export-center/download', [ConcernDashboardController::class, 'downloadExportCenter']);

// Audit Logs (Concern-Isolated)
$router->get('/m/audit_logs', [AuditLogController::class, 'index'], 'audit_logs', 'view');
$router->get('/m/audit_logs/export', [AuditLogController::class, 'export'], 'audit_logs', 'view');

$router->get('/m/printer-config', [PrinterConfigController::class, 'concernIndex'], 'printer_config', 'view');
$router->get('/m/printer_config', [PrinterConfigController::class, 'concernIndex'], 'printer_config', 'view');
$router->post('/m/printer-config/save', [PrinterConfigController::class, 'concernSave'], 'printer_config', 'edit');
$router->post('/m/printer-config/activate', [PrinterConfigController::class, 'concernActivate'], 'printer_config', 'edit');
$router->post('/m/printer-config/add-version', [PrinterConfigController::class, 'concernAddVersion'], 'printer_config', 'add');
$router->post('/m/printer-config/delete-version', [PrinterConfigController::class, 'concernDeleteVersion'], 'printer_config', 'delete');
$router->post('/m/printer-config/reset', [PrinterConfigController::class, 'concernReset'], 'printer_config', 'edit');
$router->get('/m/printer-config/test-print', [PrinterConfigController::class, 'concernTestPrint'], 'printer_config', 'view');

// Variants Catalog
$router->get('/m/variants', [VariantController::class, 'index'], 'stocks', 'view');
$router->get('/m/variants/export', [VariantController::class, 'exportVariants'], 'stocks', 'export');
$router->post('/m/variants/store', [VariantController::class, 'store'], 'stocks', 'add');
$router->post('/m/variants/update', [VariantController::class, 'update'], 'stocks', 'edit');
$router->post('/m/variants/delete', [VariantController::class, 'delete'], 'stocks', 'delete');

// QR Label Printing (used by Stitching, Product Adding, Stocks) & Barcode Scanning
$router->post('/m/label_generation/generate', [LabelController::class, 'generate']);
$router->get('/scan', [LabelController::class, 'scanPage'], 'stocks', 'view');
$router->get('/api/qr/lookup', [LabelController::class, 'lookup'], 'stocks', 'view', true);
$router->post('/api/qr/lookup', [LabelController::class, 'lookup'], 'stocks', 'view');
$router->get('/api/qr-finder/trace', [LabelController::class, 'qrFinderTrace'], null, 'view', true);
$router->post('/api/qr-finder/trace', [LabelController::class, 'qrFinderTrace']);

// Stock & Ledger
$router->get('/m/stocks', [StockController::class, 'index'], 'stocks', 'view');
$router->get('/m/stocks/details', [StockController::class, 'details'], 'stocks', 'view');
$router->get('/m/stocks/view-label', [LabelController::class, 'previewPurchaseFinishedGoodLabel'], 'stocks', 'view');
$router->post('/m/stocks/update-details', [StockController::class, 'updateDetails'], 'stocks', 'edit');
$router->post('/m/stocks/update-quantity', [StockController::class, 'updateQuantity'], 'stocks', 'edit');
$router->post('/m/stocks/delete-line', [StockController::class, 'deleteStockLine'], 'stocks', 'delete');
$router->post('/m/stocks/bulk-delete', [StockController::class, 'bulkDeleteStockLines'], 'stocks', 'delete');
$router->post('/m/stocks/bulk-update-price', [StockController::class, 'bulkUpdatePrice'], 'stocks', 'edit');
$router->get('/m/stocks/export', [StockController::class, 'exportStocks'], 'stocks', 'view');
$router->get('/m/stocks/export-alerts', [StockController::class, 'exportAlerts'], 'stocks', 'view');
$router->get('/m/stock_ledger', [StockController::class, 'ledger'], 'stocks', 'view');
$router->get('/m/stock_ledger/export', [StockController::class, 'exportLedger'], 'stocks', 'view');

// Inward & Warehouse Inward Operations
$router->get('/m/inward', [InwardController::class, 'index'], 'inward', 'view');
$router->get('/warehouse/inward', [InwardController::class, 'index'], 'inward', 'view');
$router->get('/production/inward', [InwardController::class, 'index'], 'inward', 'view');
$router->get('/production/inwards', [InwardController::class, 'index'], 'inward', 'view');
$router->get('/m/inward/scan/{id}', [InwardController::class, 'scanView'], 'inward', 'view');
$router->get('/warehouse/inward/view/{id}', [InwardController::class, 'scanView'], 'inward', 'view');
$router->get('/production/inward/view/{id}', [InwardController::class, 'scanView'], 'inward', 'view');
$router->get('/production/inwards/view/{id}', [InwardController::class, 'scanView'], 'inward', 'view');
$router->post('/m/inward/credit', [InwardController::class, 'creditStock'], 'inward', 'add|edit');
$router->post('/warehouse/inward/credit', [InwardController::class, 'creditStock'], 'inward', 'add|edit');
$router->post('/m/inward/receive-assets', [InwardController::class, 'receiveAssetTransfer'], 'inward', 'add');
$router->get('/m/inward/pieces/{id}', [InwardController::class, 'piecesJson'], 'inward', 'view');
$router->post('/m/inward/upload-authorized-doc', [InwardController::class, 'uploadAuthorizedDoc'], 'inward', 'add|edit');
$router->post('/warehouse/inward/upload-authorized-doc', [InwardController::class, 'uploadAuthorizedDoc'], 'inward', 'add|edit');
$router->get('/m/inward/doc-history/{id}', [InwardController::class, 'docHistoryJson'], 'inward', 'view');
$router->get('/warehouse/inward/pieces/{id}', [InwardController::class, 'piecesJson'], 'inward', 'view');
$router->get('/m/inward/export', [InwardController::class, 'exportInward'], 'inward', 'export');
$router->get('/warehouse/inward/export', [InwardController::class, 'exportInward'], 'inward', 'export');
$router->get('/production/inward/export', [InwardController::class, 'exportInward'], 'inward', 'export');
$router->post('/m/inward/update', [InwardController::class, 'update'], 'inward', 'edit');
$router->post('/m/inward/delete', [InwardController::class, 'delete'], 'inward', 'delete');

// Purchase
$router->get('/m/purchase_billing', [PurchaseController::class, 'billing'], 'purchase_billing', 'view');
$router->get('/m/purchase_billing/export', [PurchaseController::class, 'exportBills'], 'purchase_billing', 'export');
$router->get('/m/purchase_billing/create', [PurchaseController::class, 'createBill'], 'purchase_billing', 'add');
$router->post('/m/purchase_billing/store', [PurchaseController::class, 'storeBill'], 'purchase_billing', 'add');
$router->post('/m/purchase_billing/confirm_mismatch', [PurchaseController::class, 'confirmMismatchBill'], 'purchase_billing', 'add');
$router->post('/m/purchase_billing/check_invoice', [PurchaseController::class, 'checkSupplierInvoiceNumberAjax'], 'purchase_billing', 'view');
$router->get('/m/purchase_billing/edit', [PurchaseController::class, 'editBill'], 'purchase_billing', 'edit');
$router->post('/m/purchase_billing/update', [PurchaseController::class, 'updateBill'], 'purchase_billing', 'edit');
$router->post('/m/purchase_billing/update_status', [PurchaseController::class, 'updateBillStatus'], 'purchase_billing', 'edit');
$router->post('/m/purchase_billing/delete', [PurchaseController::class, 'deleteBill'], 'purchase_billing', 'delete');
$router->post('/m/purchase_billing/save_hsn', [PurchaseController::class, 'saveHsnAjax'], 'purchase_billing', 'add');
$router->post('/m/purchase_billing/save_roll_spec', [PurchaseController::class, 'saveRollSpecAjax'], 'purchase_billing', 'add');
$router->get('/m/purchase_billing/roll_photo_lookup', [PurchaseController::class, 'lookupRollPhotoAjax'], 'purchase_billing', 'view', true);
$router->post('/m/purchase_billing/suppliers/store', [PurchaseController::class, 'storeSupplierAjax'], 'purchase_billing', 'add');
$router->post('/m/purchase_billing/suppliers/update', [PurchaseController::class, 'updateSupplierAjax'], 'purchase_billing', 'edit');
$router->post('/m/purchase_billing/suppliers/delete', [PurchaseController::class, 'deleteSupplierAjax'], 'purchase_billing', 'delete');
$router->get('/m/purchase_billing/view', [PurchaseController::class, 'viewBill'], 'purchase_billing', 'view');
$router->get('/m/product_adding/view', [PurchaseController::class, 'viewBill'], 'product_adding', 'view');
$router->get('/m/purchase_billing/download_items', [PurchaseController::class, 'downloadItems'], 'purchase_billing', 'export');

// Purchase Stocks (3 Sections: Rolls, Trims/Other Garments, Finished Goods)
$router->get('/m/purchase_stocks', [PurchaseStockController::class, 'index'], 'purchase_stocks', 'view');
$router->get('/m/purchase_stocks/view', [PurchaseStockController::class, 'viewItem'], 'purchase_stocks', 'view');
$router->get('/m/purchase_stocks/roll_edit_candidates', [PurchaseStockController::class, 'rollEditCandidates'], 'purchase_stocks', 'view');
$router->post('/m/purchase_stocks/create', [PurchaseStockController::class, 'createStock'], 'purchase_stocks', 'add');
$router->post('/m/purchase_stocks/update_consolidated_roll', [PurchaseStockController::class, 'updateConsolidatedRoll'], 'purchase_stocks', 'edit');
$router->post('/m/purchase_stocks/update_item', [PurchaseStockController::class, 'updateStockItem'], 'purchase_stocks', 'edit');
$router->post('/m/purchase_stocks/delete', [PurchaseStockController::class, 'deleteStock'], 'purchase_stocks', 'delete');
$router->get('/m/purchase_stocks/export', [PurchaseStockController::class, 'export'], 'purchase_stocks', 'export');

$router->get('/m/purchase_damage', [PurchaseController::class, 'damage'], 'purchase_stocks', 'view');
$router->get('/m/purchase_damage/export', [PurchaseController::class, 'exportDamage'], 'purchase_stocks', 'export');
$router->post('/m/purchase_damage/scan', [PurchaseController::class, 'scanPurchaseDamageTag'], 'purchase_stocks', 'add');
$router->post('/m/purchase_damage/reasons/add', [PurchaseController::class, 'addDamageReason'], 'purchase_stocks', 'add');
$router->post('/m/purchase_damage/store', [PurchaseController::class, 'storeDamage'], 'purchase_stocks', 'add');
$router->post('/m/purchase_damage/update', [PurchaseController::class, 'updateDamageRecord'], 'purchase_stocks', 'edit');
$router->post('/m/purchase_damage/exchange', [PurchaseController::class, 'recordDamageExchange'], 'purchase_stocks', 'edit');
$router->post('/m/purchase_damage/restore', [PurchaseController::class, 'restoreDamageRecord'], 'purchase_stocks', 'delete');
$router->post('/m/purchase_damage/delete', [PurchaseController::class, 'deleteDamageRecord'], 'purchase_stocks', 'delete');

// Concern Damage
$router->get('/m/concern_damage', [DamageController::class, 'index'], 'concern_damage', 'view');
$router->get('/m/concern_damage/new', [DamageController::class, 'entry'], 'concern_damage', 'add');
$router->get('/m/concern_damage/edit', [DamageController::class, 'edit'], 'concern_damage', 'edit');
$router->get('/m/concern_damage/outward', [DamageController::class, 'outward'], 'concern_damage', 'add');
$router->get('/m/concern_damage/export', [DamageController::class, 'exportConcernDamage'], 'concern_damage', 'export');
$router->post('/m/concern_damage/scan', [DamageController::class, 'scan'], 'concern_damage', 'add');
$router->post('/m/concern_damage/outward/scan', [DamageController::class, 'scanOutward'], 'concern_damage', 'add');
$router->post('/m/concern_damage/outward/store', [DamageController::class, 'storeOutward'], 'concern_damage', 'add');
$router->post('/m/concern_damage/store', [DamageController::class, 'store'], 'concern_damage', 'add');
$router->post('/m/concern_damage/update', [DamageController::class, 'update'], 'concern_damage', 'edit');
$router->post('/m/concern_damage/delete', [DamageController::class, 'delete'], 'concern_damage', 'delete');
$router->post('/m/concern_damage/destroy', [DamageController::class, 'destroy'], 'concern_damage', 'delete');
$router->post('/m/concern_damage/resolve', [DamageController::class, 'resolve'], 'concern_damage', 'edit');
$router->post('/m/concern_damage/inward-replacement', [DamageController::class, 'inwardReplacement'], 'concern_damage', 'edit');
$router->post('/m/concern_damage/cancel', [DamageController::class, 'cancel'], 'concern_damage', 'delete');

// Sales & Distribution / Shop
$router->get('/m/customers', [SalesController::class, 'customers'], 'customers', 'view');
$router->get('/shop/customers', [SalesController::class, 'customers'], 'customers', 'view');
$router->post('/m/customers/store', [SalesController::class, 'storeCustomer'], 'customers', 'add');
$router->post('/shop/customers/store', [SalesController::class, 'storeCustomer'], 'customers', 'add');
$router->post('/m/customers/update', [SalesController::class, 'updateCustomer'], 'customers', 'edit');
$router->post('/shop/customers/update', [SalesController::class, 'updateCustomer'], 'customers', 'edit');
$router->post('/m/customers/delete', [SalesController::class, 'deleteCustomer'], 'customers', 'delete');
$router->post('/shop/customers/delete', [SalesController::class, 'deleteCustomer'], 'customers', 'delete');
$router->get('/m/customers/export', [SalesController::class, 'exportCustomers'], 'customers', 'export');
$router->get('/api/customers/details', [SalesController::class, 'customerProfile'], 'customers', 'view', true);
// Stock Requests & Inter-Module Movement
$router->get('/production/stock-requests', [ProductionStockRequestController::class, 'index'], 'request', 'view');
$router->get('/production/stock-requests/export', [ProductionStockRequestController::class, 'export'], 'request', 'export');
$router->get('/production/stock-requests/create', [ProductionStockRequestController::class, 'create'], 'request', 'add');
$router->get('/production/stock-requests/edit/{id}', [ProductionStockRequestController::class, 'edit'], 'request', 'edit');
$router->post('/production/stock-requests/store', [ProductionStockRequestController::class, 'store'], 'request', 'add');
$router->post('/production/stock-requests/update', [ProductionStockRequestController::class, 'update'], 'request', 'edit');
$router->get('/production/stock-requests/view/{id}', [ProductionStockRequestController::class, 'view'], 'request', 'view');
$router->post('/production/stock-requests/reply', [ProductionStockRequestController::class, 'reply'], 'request', 'edit');
$router->post('/production/stock-requests/send', [ProductionStockRequestController::class, 'sendStocks'], 'request', 'edit');
$router->post('/production/stock-requests/receive', [ProductionStockRequestController::class, 'confirmReceived'], 'request', 'edit');
$router->post('/production/stock-requests/reject', [ProductionStockRequestController::class, 'reject'], 'request', 'edit');
$router->post('/production/stock-requests/cancel', [ProductionStockRequestController::class, 'cancel'], 'request', 'delete');
$router->post('/production/stock-requests/delete', [ProductionStockRequestController::class, 'delete'], 'request', 'delete');
$router->get('/production/stock-requests/print/{id}', [ProductionStockRequestController::class, 'printChallan'], 'request', 'view');
$router->get('/api/stock-requests/variant-stocks', [ProductionStockRequestController::class, 'variantStocks'], 'request', 'view');
$router->get('/m/request', [ProductionStockRequestController::class, 'index'], 'request', 'view');
$router->get('/m/request/export', [SalesController::class, 'exportRequests'], 'request', 'export');
$router->post('/m/request/store', [ProductionStockRequestController::class, 'store'], 'request', 'add');
$router->post('/m/request/update', [SalesController::class, 'updateRequest'], 'request', 'edit');
$router->post('/m/request/delete', [SalesController::class, 'deleteRequest'], 'request', 'delete');
// Read-only production batch documents remain available to Label Generation and Outward.
$router->get('/production/batches/label/{id}', [\App\Controllers\BatchController::class, 'label'], 'label_generation', 'view');
$router->get('/production/batches/challan/{id}', [\App\Controllers\BatchController::class, 'challan'], 'outward', 'view');
$router->get('/production/batches/pieces/{id}', [\App\Controllers\BatchController::class, 'pieces'], 'label_generation', 'view');
$router->get('/m/billing', [SalesController::class, 'billingOverview'], 'billing', 'view');
$router->get('/m/billing/create', [SalesController::class, 'billing'], 'billing', 'view');
$router->get('/m/billing/export', [SalesController::class, 'exportBilling'], 'billing', 'export');
$router->post('/m/billing/store', [SalesController::class, 'storeInvoice'], 'billing', 'add');
$router->get('/shop/pos', [SalesController::class, 'billingOverview'], 'billing', 'view');
$router->post('/shop/pos/complete', [SalesController::class, 'completePosSale'], 'billing', 'add');
$router->post('/m/billing/complete', [SalesController::class, 'completePosSale'], 'billing', 'add');
$router->post('/m/billing/update', [SalesController::class, 'completePosSale'], 'billing', 'edit');
$router->post('/m/billing/void', [SalesController::class, 'voidPosInvoice'], 'billing', 'delete');
$router->get('/m/billing/channels', [SalesController::class, 'listCustomerChannels'], 'billing', 'view');
$router->post('/m/billing/channels/add', [SalesController::class, 'storeCustomerChannel'], 'billing', 'add');
$router->post('/m/billing/channels/update', [SalesController::class, 'updateCustomerChannel'], 'billing', 'edit');
$router->post('/m/billing/channels/delete', [SalesController::class, 'deleteCustomerChannel'], 'billing', 'delete');
$router->get('/api/pos/variant-lookup', [SalesController::class, 'variantLookup'], 'billing', 'view', true);
$router->get('/api/pos/customer-lookup', [SalesController::class, 'customerLookup'], 'billing', 'view', true);
$router->get('/api/pos/production-batches', [SalesController::class, 'productionBatchLookup'], 'billing', 'view', true);
$router->get('/api/pos/invoice-details', [SalesController::class, 'invoiceDetails'], 'billing', 'view', true);
$router->get('/api/pos/coupons', [CouponController::class, 'apiActive'], 'billing', 'view', true);
$router->get('/m/billing/coupon-print', [CouponController::class, 'printCoupon'], 'billing', 'view');

// POS Coupons
$router->get('/m/coupons', [CouponController::class, 'index'], 'coupons', 'view');
$router->post('/m/coupons/store', [CouponController::class, 'store'], 'coupons', 'add');
$router->post('/m/coupons/update', [CouponController::class, 'update'], 'coupons', 'edit');
$router->post('/m/coupons/toggle-status', [CouponController::class, 'toggleStatus'], 'coupons', 'edit');
$router->post('/m/coupons/delete', [CouponController::class, 'delete'], 'coupons', 'delete');
$router->get('/m/coupons/print', [CouponController::class, 'printCoupon'], 'coupons', 'view');
$router->get('/m/coupons/export', [CouponController::class, 'export'], 'coupons', 'view');
// Production Outward & Dispatch (Image 1)
$router->get('/m/outward', [OutwardController::class, 'index'], 'outward', 'view');
$router->get('/production/outward', [OutwardController::class, 'index'], 'outward', 'view');
$router->post('/m/outward/store', [OutwardController::class, 'store'], 'outward', 'add');
$router->post('/production/outward/store', [OutwardController::class, 'store'], 'outward', 'add');
$router->post('/m/outward/update', [OutwardController::class, 'update'], 'outward', 'edit');
$router->post('/production/outward/update', [OutwardController::class, 'update'], 'outward', 'edit');
$router->post('/m/outward/delete', [OutwardController::class, 'delete'], 'outward', 'delete');
$router->post('/production/outward/delete', [OutwardController::class, 'delete'], 'outward', 'delete');
$router->post('/m/outward/dispatch', [OutwardController::class, 'dispatch'], 'outward', 'edit');
$router->post('/production/outward/dispatch', [OutwardController::class, 'dispatch'], 'outward', 'edit');
$router->get('/m/outward/traceability/{id}', [OutwardController::class, 'traceability'], 'outward', 'view');
$router->get('/production/outward/traceability/{id}', [OutwardController::class, 'traceability'], 'outward', 'view');
$router->post('/m/outward/upload-signed-doc', [OutwardController::class, 'uploadSignedDoc'], 'outward', 'add|edit');
$router->post('/production/outward/upload-signed-doc', [OutwardController::class, 'uploadSignedDoc'], 'outward', 'add|edit');
$router->get('/production/outward/doc-history/{id}', [OutwardController::class, 'docHistoryJson'], 'outward', 'view');
$router->get('/m/outward/export', [SalesController::class, 'exportOutward'], 'outward', 'export');
$router->get('/production/outward/export', [SalesController::class, 'exportOutward'], 'outward', 'export');
$router->get('/m/dispatch', [SalesController::class, 'dispatch'], 'dispatch', 'view');
$router->get('/m/dispatch/export', [SalesController::class, 'exportDispatch'], 'dispatch', 'export');
$router->post('/m/dispatch/store', [SalesController::class, 'storeDispatch'], 'dispatch', 'add');
$router->post('/m/dispatch/update', [SalesController::class, 'updateDispatch'], 'dispatch', 'edit');
$router->post('/m/dispatch/delete', [SalesController::class, 'deleteDispatch'], 'dispatch', 'delete');
// Return & Exchange (RMA)
$router->get('/production/returns', [ProductionReturnController::class, 'index'], 'return_exchange', 'view');
$router->get('/production/returns/export', [ProductionReturnController::class, 'export'], 'return_exchange', 'export');
$router->get('/production/returns/create', [SalesController::class, 'returnExchange'], 'return_exchange', 'add');
$router->post('/production/returns/store', [ProductionReturnController::class, 'store'], 'return_exchange', 'add');
$router->post('/production/returns/update', [ProductionReturnController::class, 'update'], 'return_exchange', 'edit');
$router->get('/production/returns/view/{id}', [ProductionReturnController::class, 'view'], 'return_exchange', 'view');
$router->get('/production/returns/print/{id}', [ProductionReturnController::class, 'print'], 'return_exchange', 'view');
$router->post('/production/returns/cancel', [ProductionReturnController::class, 'cancel'], 'return_exchange', 'delete');
$router->get('/api/returns/lookup-bill', [ProductionReturnController::class, 'ajaxLookupBill'], 'return_exchange', 'view');
$router->get('/m/return_exchange', [SalesController::class, 'returnExchange'], 'return_exchange', 'view');
$router->get('/api/shop-returns/customer-invoices', [SalesController::class, 'lookupShopReturnInvoices'], 'return_exchange', 'view');
$router->get('/api/shop-returns/invoice', [SalesController::class, 'lookupShopReturnInvoice'], 'return_exchange', 'view');
$router->get('/api/shop-returns/edit/{id}', [SalesController::class, 'lookupShopReturnForEdit'], 'return_exchange', 'edit');
$router->get('/api/shop-returns/replacement', [SalesController::class, 'lookupShopReturnReplacement'], 'return_exchange', 'view');
$router->get('/m/return_exchange/export', [SalesController::class, 'exportReturnExchange'], 'return_exchange', 'export');
$router->post('/m/return_exchange/store', [SalesController::class, 'storeReturn'], 'return_exchange', 'add');
$router->post('/m/return_exchange/update', [SalesController::class, 'updateReturn'], 'return_exchange', 'edit');
$router->post('/m/return_exchange/delete', [SalesController::class, 'deleteReturn'], 'return_exchange', 'delete');

// Production Line
$router->get('/m/catalog_program', [ProductionController::class, 'catalogProgram'], 'catalog_program', 'view');
$router->get('/m/catalog_program/export', [ProductionController::class, 'exportCatalogProgram'], 'catalog_program', 'export');
$router->post('/m/catalog_program/store', [ProductionController::class, 'storeProgram'], 'catalog_program', 'add');
$router->post('/m/catalog_program/update', [ProductionController::class, 'updateProgram'], 'catalog_program', 'edit');
$router->post('/m/catalog_program/delete', [ProductionController::class, 'deleteProgram'], 'catalog_program', 'delete');
$router->get('/production/catalog', [ProductionController::class, 'catalogProgram'], 'catalog_program', 'view');
$router->get('/m/catalog', [ProductionController::class, 'catalogProgram'], 'catalog_program', 'view');
$router->get('/production/programs', [ProductionController::class, 'programsList'], 'catalog_program', 'view');
$router->get('/m/programs', [ProductionController::class, 'programsList'], 'catalog_program', 'view');
$router->get('/production/programs/create', [ProductionController::class, 'createProgram'], 'catalog_program', 'add');
$router->get('/m/programs/create', [ProductionController::class, 'createProgram'], 'catalog_program', 'add');
$router->post('/production/programs/store', [ProductionController::class, 'storeProgramV2'], 'catalog_program', 'add');
$router->post('/m/programs/store', [ProductionController::class, 'storeProgramV2'], 'catalog_program', 'add');
$router->get('/production/programs/view', [ProductionController::class, 'viewProgram'], 'catalog_program', 'view');
$router->get('/m/programs/view', [ProductionController::class, 'viewProgram'], 'catalog_program', 'view');
$router->get('/production/programs/edit', [ProductionController::class, 'editProgram'], 'catalog_program', 'edit');
$router->get('/m/programs/edit', [ProductionController::class, 'editProgram'], 'catalog_program', 'edit');
$router->post('/production/programs/update', [ProductionController::class, 'updateProgram'], 'catalog_program', 'edit');
$router->post('/m/programs/update', [ProductionController::class, 'updateProgram'], 'catalog_program', 'edit');
$router->post('/production/programs/delete', [ProductionController::class, 'deleteProgram'], 'catalog_program', 'delete');
$router->post('/m/programs/delete', [ProductionController::class, 'deleteProgram'], 'catalog_program', 'delete');
$router->post('/production/programs/status', [ProductionController::class, 'updateProgramStatus'], 'catalog_program', 'edit');
$router->post('/m/programs/status', [ProductionController::class, 'updateProgramStatus'], 'catalog_program', 'edit');
$router->get('/api/programs/available-rolls', [ProductionController::class, 'apiAvailableRolls'], 'catalog_program', 'view');
$router->get('/api/programs/roll-lookup', [ProductionController::class, 'apiRollLookup'], 'catalog_program', 'view');
$router->get('/api/programs/details', [ProductionController::class, 'apiProgramDetails'], 'catalog_program', 'view');

// APIs for 3-Tier Hierarchy & HSN Lookups
$router->get('/api/categories/subcategories', [ProductionController::class, 'getSubcategoriesAjax'], null, 'view', true);
$router->get('/api/categories/subsubcategories', [ProductionController::class, 'getSubSubcategoriesAjax'], null, 'view', true);
$router->post('/api/programs/hierarchy/create', [ProductAddingController::class, 'storeHierarchyAjax'], 'catalog_program', 'add');
$router->post('/api/programs/hierarchy/create-edit', [ProductAddingController::class, 'storeHierarchyAjax'], 'catalog_program', 'edit');
$router->post('/api/attributes/quick-add', [ProductionController::class, 'quickAddAttributeAjax'], 'catalog_program', 'add');
$router->post('/api/attributes/delete', [ProductionController::class, 'deleteAttributeAjax'], 'catalog_program', 'delete');
$router->get('/api/hsn/search', [ProductionController::class, 'searchHsnAjax'], null, 'view', true);
// Cutting & Wastage Flow (Matching UI Images 1, 2, 3)
$router->get('/production/cutting', [ProductionController::class, 'cuttingIndex'], 'cutting_wastage', 'view');
$router->get('/m/cutting_wastage', [ProductionController::class, 'cuttingIndex'], 'cutting_wastage', 'view');
$router->get('/production/cutting/create', [ProductionController::class, 'createCutting'], 'cutting_wastage', 'add');
$router->post('/production/cutting/store', [ProductionController::class, 'storeCuttingBatch'], 'cutting_wastage', 'add');
$router->get('/production/cutting/view', [ProductionController::class, 'viewCuttingBatch'], 'cutting_wastage', 'view');
$router->get('/production/cutting/edit', [ProductionController::class, 'editCuttingBatch'], 'cutting_wastage', 'edit');
$router->post('/production/cutting/update', [ProductionController::class, 'updateCuttingBatch'], 'cutting_wastage', 'edit');
$router->get('/m/cutting_wastage/edit', [ProductionController::class, 'editCuttingBatch'], 'cutting_wastage', 'edit');
$router->post('/m/cutting_wastage/update', [ProductionController::class, 'updateCuttingBatch'], 'cutting_wastage', 'edit');
$router->post('/production/cutting/delete', [ProductionController::class, 'deleteCuttingBatch'], 'cutting_wastage', 'delete');
$router->post('/production/cutting/outward/update', [ProductionController::class, 'updateCuttingOutward'], 'cutting_wastage', 'edit');
$router->post('/production/cutting/outward/delete', [ProductionController::class, 'deleteCuttingOutward'], 'cutting_wastage', 'delete');
$router->get('/production/cutting/export', [ProductionController::class, 'exportCutting'], 'cutting_wastage', 'export');
$router->get('/m/cutting_wastage/export', [ProductionController::class, 'exportCutting'], 'cutting_wastage', 'export');

// Cutting API Endpoints
$router->get('/api/cutting/program-details', [ProductionController::class, 'apiCuttingProgramDetails'], 'cutting_wastage', 'view');
$router->post('/api/cutting/quick-master', [ProductionController::class, 'apiQuickAddCuttingMaster'], 'cutting_wastage', 'add');

// Wastage Selling (Image 3)
$router->get('/production/cutting/wastage', [ProductionController::class, 'cuttingWastageIndex'], 'cutting_wastage', 'view');
$router->get('/production/wastage-selling', [ProductionController::class, 'cuttingWastageIndex'], 'cutting_wastage', 'view');
$router->post('/production/cutting/wastage/sell', [ProductionController::class, 'storeWastageSale'], 'cutting_wastage', 'add');
$router->post('/production/wastage-selling/store', [ProductionController::class, 'storeWastageSale'], 'cutting_wastage', 'add');
$router->post('/production/cutting/wastage/update', [ProductionController::class, 'updateWastageSale'], 'cutting_wastage', 'edit');
$router->post('/production/wastage-selling/update', [ProductionController::class, 'updateWastageSale'], 'cutting_wastage', 'edit');
$router->post('/production/cutting/wastage/delete', [ProductionController::class, 'deleteWastageSale'], 'cutting_wastage', 'delete');
$router->post('/production/wastage-selling/delete', [ProductionController::class, 'deleteWastageSale'], 'cutting_wastage', 'delete');
$router->get('/api/cutting/wastage/details', [ProductionController::class, 'apiWastageSaleDetails'], 'cutting_wastage', 'view');

// Stitching & Wastage Flow (Matching UI Images 1, 2, 3)
$router->get('/production/stitching', [ProductionController::class, 'stitchingIndex'], 'stitching_wastage', 'view');
$router->get('/m/stitching_wastage', [ProductionController::class, 'stitchingIndex'], 'stitching_wastage', 'view');
$router->get('/production/stitching/create', [ProductionController::class, 'createStitching'], 'stitching_wastage', 'add');
$router->post('/production/stitching/store', [ProductionController::class, 'storeStitchingBatch'], 'stitching_wastage', 'add');
$router->post('/production/cutting/outward', [ProductionController::class, 'outwardCuttingBatch'], 'cutting_wastage', 'add');
$router->post('/m/inward/receive-cutting', [InwardController::class, 'receiveCuttingInward'], 'inward', 'add');
$router->get('/production/stitching/edit', [ProductionController::class, 'editStitchingBatch'], 'stitching_wastage', 'edit');
$router->post('/production/stitching/update', [ProductionController::class, 'updateStitchingBatch'], 'stitching_wastage', 'edit');
$router->get('/production/stitching/view', [ProductionController::class, 'viewStitchingBatch'], 'stitching_wastage', 'view');
$router->post('/production/stitching/delete', [ProductionController::class, 'deleteStitchingBatch'], 'stitching_wastage', 'delete');

// Stitching API Endpoints
$router->get('/api/stitching/cutting-details', [ProductionController::class, 'apiCuttingDetailsForStitching'], 'stitching_wastage', 'add');
$router->post('/api/stitching/quick-tailor', [ProductionController::class, 'apiQuickAddTailor'], 'stitching_wastage', 'add');
$router->get('/m/stitching/brands', [ProductAddingController::class, 'brandsListAjax'], 'stitching_wastage', 'view', true);
$router->post('/m/stitching/brands/store', [ProductAddingController::class, 'storeBrandAjax'], 'stitching_wastage', 'add');
$router->post('/m/stitching/brands/update', [ProductAddingController::class, 'updateBrandAjax'], 'stitching_wastage', 'edit');
$router->post('/m/stitching/brands/delete', [ProductAddingController::class, 'deleteBrandAjax'], 'stitching_wastage', 'delete');

// Stitching Wastage Selling (Image 2)
$router->get('/production/stitching/wastage', [ProductionController::class, 'stitchingWastageIndex'], 'stitching_wastage', 'view');
$router->post('/production/stitching/wastage/sell', [ProductionController::class, 'storeStitchingWastageSale'], 'stitching_wastage', 'add');
$router->post('/production/stitching/wastage/update', [ProductionController::class, 'updateStitchingWastageSale'], 'stitching_wastage', 'edit');
$router->post('/production/stitching/wastage/delete', [ProductionController::class, 'deleteStitchingWastageSale'], 'stitching_wastage', 'delete');
$router->get('/api/stitching/wastage/details', [ProductionController::class, 'apiStitchingWastageDetails'], 'stitching_wastage', 'view');

// Legacy routes fallback
$router->get('/m/stitching_wastage/create', [ProductionController::class, 'createStitching'], 'stitching_wastage', 'add');
$router->get('/m/stitching_wastage/edit', [ProductionController::class, 'editStitchingBatch'], 'stitching_wastage', 'edit');
$router->get('/m/stitching_wastage/view', [ProductionController::class, 'viewStitchingBatch'], 'stitching_wastage', 'view');
$router->get('/m/stitching_wastage/export', [ProductionController::class, 'exportStitching'], 'stitching_wastage', 'export');
$router->get('/production/stitching/export', [ProductionController::class, 'exportStitching'], 'stitching_wastage', 'export');
$router->post('/m/stitching_wastage/store', [ProductionController::class, 'storeStitchingBatch'], 'stitching_wastage', 'add');
$router->post('/m/stitching_wastage/update', [ProductionController::class, 'updateStitchingBatch'], 'stitching_wastage', 'edit');
$router->post('/m/stitching_wastage/delete', [ProductionController::class, 'deleteStitchingBatch'], 'stitching_wastage', 'delete');
// Production QC (Quality Control Inspections - Image 1)
$router->get('/production/qc', [ProductionController::class, 'qc'], 'qc_stocks', 'view');
$router->get('/production/qc/create', [ProductionController::class, 'createQc'], 'qc_stocks', 'add|edit');
$router->get('/production/qc/view', [ProductionController::class, 'viewQc'], 'qc_stocks', 'view');
$router->get('/production/qc/details', [ProductionController::class, 'viewQc'], 'qc_stocks', 'view');
$router->get('/production/qc/inspect', [ProductionController::class, 'inspectQc'], 'qc_stocks', 'edit|add');
$router->get('/production/qc/export', [ProductionController::class, 'exportQc'], 'qc_stocks', 'export');
$router->post('/production/qc/store', [ProductionController::class, 'storeQc'], 'qc_stocks', 'add');
$router->post('/production/qc/add-staff', [ProductionController::class, 'storeQcStaffAjax'], 'qc_stocks', 'add');
$router->post('/production/qc/update', [ProductionController::class, 'updateQc'], 'qc_stocks', 'edit');
$router->post('/production/qc/save-inspection', [ProductionController::class, 'saveQcInspection'], 'qc_stocks', 'edit|add');
$router->post('/production/qc/complete-inspection', [ProductionController::class, 'completeQcInspection'], 'qc_stocks', 'edit|add');
$router->post('/production/qc/update-piece', [ProductionController::class, 'updateQcPiece'], 'qc_stocks', 'edit|add');
$router->post('/production/qc/pass-all', [ProductionController::class, 'passAllQcPieces'], 'qc_stocks', 'edit|add');
$router->post('/production/qc/delete', [ProductionController::class, 'deleteQc'], 'qc_stocks', 'delete');
$router->post('/production/qc/reinspect', [ProductionController::class, 'reinspectQc'], 'qc_stocks', 'edit');
$router->get('/api/qc/stitching-details', [ProductionController::class, 'apiStitchingDetailsForQc'], 'qc_stocks', 'view');

$router->get('/m/qc_stocks', [ProductionController::class, 'qc'], 'qc_stocks', 'view');
$router->get('/m/qc_stocks/create', [ProductionController::class, 'createQc'], 'qc_stocks', 'add|edit');
$router->get('/m/qc_stocks/view', [ProductionController::class, 'viewQc'], 'qc_stocks', 'view');
$router->get('/m/qc_stocks/details', [ProductionController::class, 'viewQc'], 'qc_stocks', 'view');
$router->get('/m/qc_stocks/inspect', [ProductionController::class, 'inspectQc'], 'qc_stocks', 'edit|add');
$router->get('/m/qc_stocks/export', [ProductionController::class, 'exportQc'], 'qc_stocks', 'export');
$router->post('/m/qc_stocks/store', [ProductionController::class, 'storeQc'], 'qc_stocks', 'add');
$router->post('/m/qc_stocks/update', [ProductionController::class, 'updateQc'], 'qc_stocks', 'edit');
$router->post('/m/qc_stocks/save-inspection', [ProductionController::class, 'saveQcInspection'], 'qc_stocks', 'edit|add');
$router->post('/m/qc_stocks/complete-inspection', [ProductionController::class, 'completeQcInspection'], 'qc_stocks', 'edit|add');
$router->post('/m/qc_stocks/update-piece', [ProductionController::class, 'updateQcPiece'], 'qc_stocks', 'edit|add');
$router->post('/m/qc_stocks/pass-all', [ProductionController::class, 'passAllQcPieces'], 'qc_stocks', 'edit|add');
$router->post('/m/qc_stocks/reinspect', [ProductionController::class, 'reinspectQc'], 'qc_stocks', 'edit');

// Finance & Accounts
$router->get('/m/expense', [FinanceController::class, 'expense'], 'expense', 'view');
$router->get('/m/expense/export', [FinanceController::class, 'exportExpenses'], 'expense', 'export');
$router->post('/m/expense/store', [FinanceController::class, 'storeExpense']);
$router->post('/m/expense/update', [FinanceController::class, 'updateExpense']);
$router->post('/m/expense/delete', [FinanceController::class, 'deleteExpense']);
$router->post('/m/expense/category/store', [FinanceController::class, 'storeCategory'], 'expense', 'add');
$router->get('/m/cash', [FinanceController::class, 'cash'], 'cash', 'view');
$router->post('/m/cash/store', [FinanceController::class, 'storeAccount'], 'cash', 'add');
$router->get('/m/cash_flow', [FinanceController::class, 'cashFlow'], 'cash_flow', 'view');
$router->get('/m/cash_flow/export', [FinanceController::class, 'exportCashFlow'], 'cash_flow', 'export');
$router->get('/m/cash/export', [FinanceController::class, 'exportCashFlow'], 'cash', 'export');
$router->post('/m/cash_flow/store_account', [FinanceController::class, 'storeAccount'], 'cash_flow', 'add');
$router->post('/m/cash_flow/account/update', [FinanceController::class, 'updateAccount'], 'cash_flow', 'edit');
$router->post('/m/cash_flow/account/delete', [FinanceController::class, 'deleteAccount'], 'cash_flow', 'delete');
$router->post('/m/cash_flow/coin-denomination/store', [FinanceController::class, 'storeCoinDenomination'], 'cash_flow', 'add');
$router->post('/m/cash_flow/coin-denomination/update', [FinanceController::class, 'updateCoinDenomination'], 'cash_flow', 'edit');
$router->post('/m/cash_flow/coin-denomination/delete', [FinanceController::class, 'deleteCoinDenomination'], 'cash_flow', 'delete');
$router->post('/m/cash_flow/shift/open', [FinanceController::class, 'openShift'], 'cash_flow', 'add');
$router->post('/m/cash_flow/shift/close', [FinanceController::class, 'closeShift'], 'cash_flow', 'add');
$router->post('/m/cash_flow/shift/update', [FinanceController::class, 'updateShiftRecord'], 'cash_flow', 'edit');
$router->post('/m/cash_flow/shift/delete', [FinanceController::class, 'deleteShiftRecord'], 'cash_flow', 'delete');
$router->post('/m/cash_flow/shift/top-up', [FinanceController::class, 'cashTopUp'], 'cash_flow', 'add');
$router->post('/m/cash_flow/ledger/update', [FinanceController::class, 'updateLedgerTransaction'], 'cash_flow', 'edit');
$router->post('/m/cash_flow/ledger/delete', [FinanceController::class, 'deleteLedgerTransaction'], 'cash_flow', 'delete');
$router->post('/m/cash/shift/open', [FinanceController::class, 'openShift'], 'cash', 'add');
$router->post('/m/cash/shift/close', [FinanceController::class, 'closeShift'], 'cash', 'add');

// Staff Management
$router->get('/m/staff', [StaffController::class, 'index'], 'staff', 'view');
$router->get('/m/staff/create', [StaffController::class, 'create'], 'staff', 'add');
$router->get('/m/staff/roles', [StaffController::class, 'roles'], 'staff', 'view');
$router->get('/m/staff/roles/create', [StaffController::class, 'createRoleView'], 'staff', 'add');
$router->post('/m/staff/roles/store', [StaffController::class, 'storeRole'], 'staff', 'add');
$router->post('/m/staff/roles/update', [StaffController::class, 'updateRole'], 'staff', 'edit');
$router->post('/m/staff/roles/delete', [StaffController::class, 'deleteRole'], 'staff', 'delete');
$router->post('/m/staff/assign-role', [StaffController::class, 'assignRole'], 'staff', 'edit');
$router->post('/m/staff/save-role-permissions', [StaffController::class, 'saveRolePermissions'], 'staff', 'edit');
$router->post('/m/staff/save-user-permissions', [StaffController::class, 'saveUserPermissions'], 'staff', 'edit');
$router->post('/m/staff/toggle-status', [StaffController::class, 'toggleStatus'], 'staff', 'edit');
$router->post('/m/staff/create-role', [StaffController::class, 'createRole'], 'staff', 'add');
$router->get('/api/staff/role-permissions', [StaffController::class, 'apiGetRolePermissions'], 'staff', 'view', true);
$router->get('/api/staff/user-permissions', [StaffController::class, 'apiGetUserPermissions'], 'staff', 'view', true);
$router->get('/m/staff/export', [StaffController::class, 'export'], 'staff', 'export');
$router->get('/m/staff/export_roles', [StaffController::class, 'exportRoles'], 'staff', 'export');
$router->post('/m/staff/store', [StaffController::class, 'store'], 'staff', 'add');
$router->post('/m/staff/update', [StaffController::class, 'update'], 'staff', 'edit');
$router->post('/m/staff/delete', [StaffController::class, 'delete'], 'staff', 'delete');
