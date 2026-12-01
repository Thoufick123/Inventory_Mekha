<?php

require_once __DIR__ . '/../app/core/Autoloader.php';

$failed = false;

$routeSource = file_get_contents(__DIR__ . '/../app/routes.php');
$registrySource = file_get_contents(__DIR__ . '/../app/core/ModuleRegistry.php');
$controllerSource = file_get_contents(__DIR__ . '/../app/controllers/ProductAddingController.php');
$labelControllerSource = file_get_contents(__DIR__ . '/../app/controllers/LabelController.php');
$purchaseControllerSource = file_get_contents(__DIR__ . '/../app/controllers/PurchaseController.php');
$viewSource = file_get_contents(__DIR__ . '/../app/views/concern/purchase_billing_create.php');
$layoutSource = file_get_contents(__DIR__ . '/../app/views/layouts/main.php');
$listViewSource = file_get_contents(__DIR__ . '/../app/views/concern/product_adding_list.php');
$liveSql = file_get_contents(__DIR__ . '/../database/live_db_update.sql');
$otherEntryTable = '';
if (preg_match('/<table[^>]*id="otherEntryTable"[^>]*>(.*?)<\/table>/s', $viewSource, $otherEntryTableMatch)) {
    $otherEntryTable = $otherEntryTableMatch[1];
}

$checks = [
    'Product Adding route is registered' => str_contains($routeSource, "'/m/product_adding'"),
    'Product Adding opens a bill list with overall purchase metrics' => str_contains($controllerSource, 'private function renderBillList')
        && str_contains($controllerSource, "pb.source_module = 'product_adding'")
        && str_contains($listViewSource, 'Product Purchase Bills')
        && str_contains($listViewSource, 'Net Purchases')
        && str_contains($listViewSource, 'Pending Stock Bills')
        && str_contains($listViewSource, 'Labels &amp; Stock'),
    'Unstocked Purchase Billing invoices are available from Product Adding' =>
        str_contains($controllerSource, "pb.source_module = 'purchase_billing'")
        && str_contains($controllerSource, 'COALESCE(item_stats.stocked_count, 0) = 0')
        && str_contains($routeSource, '/m/product_adding/add_purchase_bill_to_stock')
        && str_contains($listViewSource, 'Add Invoice to Stock'),
    'Duplicate unstocked invoices can be loaded and edited in place' =>
        str_contains($routeSource, '/m/product_adding/edit_purchase_bill')
        && str_contains($routeSource, '/m/product_adding/update_purchase_bill')
        && str_contains($purchaseControllerSource, 'existing_invoice_edit_url')
        && str_contains($purchaseControllerSource, 'editBillFromProductAdding')
        && str_contains($viewSource, 'Load existing invoice to edit')
        && str_contains($viewSource, 'str_contains($formAction, \'/m/product_adding/store\') || !empty($productAddingEdit)'),
    'Saved Product Adding bills use the Product Adding edit form and remain locked after stock-in' =>
        str_contains($viewSource, '$savedBillEditUrl')
        && str_contains($viewSource, "'/m/product_adding/edit_purchase_bill?id='")
        && str_contains($viewSource, '$canEditSavedBill && (!$isProductAddingForm || !$savedBillHasStock)')
        && str_contains($purchaseControllerSource, "['purchase_billing', 'product_adding']")
        && str_contains($purchaseControllerSource, "'currentModule' => \$isProductAddingEdit ? 'product_adding' : 'purchase_billing'")
        && str_contains($purchaseControllerSource, "'productAddingEdit' => \$isProductAddingEdit")
        && str_contains($purchaseControllerSource, 'This invoice has already had stock added and can no longer be edited.'),
    'Product Adding edit restores saved finished-goods variants and their values' =>
        str_contains($purchaseControllerSource, 'COALESCE(pbi.catalog_id, v.catalog_id) AS resolved_catalog_id')
        && str_contains($purchaseControllerSource, 'v.attributes AS variant_attributes')
        && str_contains($viewSource, 'populateSavedProductAddingFinishedGoods')
        && str_contains($viewSource, "populateSavedProductAddingVariant")
        && str_contains($viewSource, "item.gst_rate ?? ''")
        && str_contains($viewSource, 'Number(item.mrp) > 0 ? item.mrp')
        && str_contains($viewSource, 'Number(item.selling_price) > 0')
        && str_contains($viewSource, 'card.dataset.styleName || firstVariantName'),
    'Product Adding bill edits preserve existing variant and catalog links' =>
        str_contains($viewSource, '${prefix}[purchase_item_id]')
        && str_contains($purchaseControllerSource, 'if ($isProductAddingEdit && is_array($finishedRaw))')
        && str_contains($purchaseControllerSource, 'pbi.section_type = \'finished_goods\'')
        && str_contains($purchaseControllerSource, 'Finished-goods rows must belong to this invoice.')
        && str_contains($purchaseControllerSource, '$finishedLine[\'catalog_id\']')
        && str_contains($purchaseControllerSource, 'variant_id, catalog_id, section_type, item_name')
        && str_contains($purchaseControllerSource, '$item[\'catalog_id\'] ?? null'),
    'Successful Product Adding edits return to the saved bill page' =>
        str_contains($purchaseControllerSource, '$this->redirect($isProductAddingEdit ? \'/m/product_adding?bill_id=\' . $billId : \'/m/purchase_billing\');')
        && str_contains($controllerSource, '$billId = (int) ($_GET[\'bill_id\'] ?? 0);')
        && str_contains($controllerSource, '$this->renderPurchaseForm($billId);'),
    'Product Adding bill list exposes a permission-scoped delete action' =>
        str_contains($routeSource, "'/m/product_adding/delete_purchase_bill'")
        && str_contains($purchaseControllerSource, 'function deleteBillFromProductAdding')
        && str_contains($purchaseControllerSource, "ModuleGuard::enforce('product_adding', 'delete')")
        && str_contains($listViewSource, '/m/product_adding/delete_purchase_bill')
        && str_contains($listViewSource, 'can(\'product_adding\', \'delete\')'),
    'Product Adding bill deletion reverses unused stock and blocks dependent use' =>
        str_contains($purchaseControllerSource, "'Purchase Bill Reversal'")
        && str_contains($purchaseControllerSource, 'qty_out > 0')
        && str_contains($purchaseControllerSource, 'program_rolls')
        && str_contains($purchaseControllerSource, 'purchase_damage_quarantine'),
    'Purchase Billing invoices cannot be inwarded twice' =>
        str_contains($labelControllerSource, 'assertPurchaseBillingBillIsUnstocked')
        && str_contains($labelControllerSource, 'FOR UPDATE')
        && str_contains($labelControllerSource, 'duplicate invoice processing is blocked'),
    'Create Product Purchase opens the existing Product Adding form' => str_contains($routeSource, "'/m/product_adding/create', [ProductAddingController::class, 'create']")
        && str_contains($listViewSource, 'Create Product Purchase')
        && str_contains($controllerSource, '$this->renderPurchaseForm();'),
    'Product Adding store route is registered' => str_contains($routeSource, "'/m/product_adding/store'"),
    'Product Adding supports secure quick category hierarchy creation' => str_contains($routeSource, "'/m/product_adding/categories/store'")
        && str_contains($controllerSource, 'function storeHierarchyAjax')
        && str_contains($controllerSource, '$this->validateCsrf()')
        && str_contains($viewSource, 'quickAddFinishedHierarchy'),
    'Product Adding supports secure quick attribute creation and values' => str_contains($routeSource, "'/m/product_adding/attributes/store'")
        && str_contains($controllerSource, 'function storeAttributeAjax')
        && str_contains($controllerSource, 'INSERT INTO product_attributes')
        && str_contains($controllerSource, '$this->validateCsrf()')
        && str_contains($controllerSource, 'reservedTypes')
        && str_contains($viewSource, 'quickAttributeSaveUrl')
        && str_contains($viewSource, 'promptAddProductAddingAttribute')
        && str_contains($viewSource, 'handleProductAddingAttributeChange')
        && str_contains($viewSource, 'saveProductAddingAttributeValue')
        && str_contains($viewSource, '+ Add New Value...'),
    'Product Adding has a scoped quick-supplier save route' => str_contains($routeSource, "'/m/product_adding/suppliers/store'")
        && str_contains($routeSource, 'storeSupplierAjax'),
    'Product Adding invoices use the Purchase Billing persistence path' => str_contains($routeSource, "'/m/product_adding/store', [PurchaseController::class, 'storeBill']")
        && str_contains($purchaseControllerSource, 'INSERT INTO purchase_bills')
        && str_contains($purchaseControllerSource, 'INSERT INTO purchase_bill_items')
        && str_contains($purchaseControllerSource, 'FROM purchase_bills pb'),
    'Quick supplier creation writes to the shared suppliers table' => str_contains($purchaseControllerSource, 'function storeSupplierAjax')
        && str_contains($purchaseControllerSource, 'INSERT INTO suppliers')
        && str_contains($purchaseControllerSource, 'SELECT id FROM suppliers WHERE concern_id = ? AND phone = ?'),
    'Product Adding module is in the registry' => str_contains($registrySource, "'product_adding'"),
    'Product Adding controller exists' => str_contains($controllerSource, 'class ProductAddingController'),
    'Product Adding uses the complete Purchase Billing replica' => str_contains($viewSource, 'Purchase & Supplier Details')
        && str_contains($viewSource, 'Individual Fabric Rolls')
        && str_contains($viewSource, 'Other Garment Supplies')
        && str_contains($viewSource, 'Finished Goods')
        && str_contains($controllerSource, "'allowQuickSupplier'")
        && str_contains($viewSource, 'Save &amp; Select Supplier')
        && str_contains($viewSource, 'supplierSelect.add(option)')
        && str_contains($viewSource, 'Finished Goods Variant Matrix')
        && str_contains($viewSource, 'fg-variant-category')
        && str_contains($viewSource, 'fg-variant-subcategory')
        && str_contains($viewSource, 'fg-variant-sub-subcategory')
        && str_contains($viewSource, 'fg-variant-gst-rate')
        && str_contains($viewSource, 'readonly aria-label="GST rate from HSN code"')
        && !str_contains($viewSource, 'VARIANT SKU CODE')
        && str_contains($viewSource, 'fg-variant-matrix-scroll')
        && str_contains($viewSource, 'finished_goods[${cardId}][variants][${rowIndex}]')
        && str_contains($viewSource, 'fg-variant-gst-rate')
        && str_contains($viewSource, 'fg-input-selling'),
    'Whole-rupee normalization does not invalidate fractional minimums on money inputs' =>
        str_contains($viewSource, 'step="0.01" min="0.01" name="rolls[${rollCounter}][price]"')
        && str_contains($layoutSource, "if (input.type === 'number') input.step = 'any';")
        && str_contains($layoutSource, "input.addEventListener('blur', roundValue);")
        && str_contains($layoutSource, "input.addEventListener('change', roundValue);")
        && str_contains($layoutSource, "document.addEventListener('submit', function (event)")
        && str_contains($layoutSource, 'input.value = String(roundRupee(numericValue));'),
    'Finished-goods weight is editable and quick-fillable per variant' =>
        str_contains($viewSource, '<th>WEIGHT (kg)</th>')
        && str_contains($viewSource, 'name="${prefix}[weight]" class="form-control form-control-sm text-center fg-variant-weight"')
        && str_contains($viewSource, 'data-quick-fill-field="weight"')
        && str_contains($viewSource, 'if (weightValue !== \'\') row.querySelector(\'.fg-variant-weight\').value = weightValue;'),
    'Finished-goods weight is persisted on the catalog variant' =>
        str_contains($purchaseControllerSource, "'weight' => (float) (\$f['weight'] ?? 0)")
        && str_contains($purchaseControllerSource, "'weight' => \$weight")
        && str_contains($purchaseControllerSource, "'weight_unit' => 'kg'"),
    'Other Garment Supplies table hides Code while preserving saved codes during edits' =>
        $otherEntryTable !== ''
        && !preg_match('/<th[^>]*>\s*Code\s*<\/th>/i', $otherEntryTable)
        && str_contains($viewSource, 'type="hidden" name="garment_other[${otherCounter}][product_no]"')
        && str_contains($viewSource, "card.querySelector('.other-input-code').value = g.item_code"),
    'Product Adding enforces supplier cost below selling price below MRP' => str_contains($viewSource, 'Supplier cost must be lower than selling price.')
        && str_contains($viewSource, 'MRP must be greater than selling price.')
        && str_contains($purchaseControllerSource, 'if ($supplierCost <= 0 || $sellingPrice <= $supplierCost || $mrp <= $sellingPrice)')
        && str_contains($purchaseControllerSource, 'Supplier Cost < Selling Price < MRP.'),
    'Product Adding always creates new styles without existing-catalog actions' => str_contains($viewSource, 'initializeProductAddingFinishedRow')
        && str_contains($viewSource, 'Style code is generated automatically.')
        && !str_contains($viewSource, 'finished_goods[${id}][style_code]')
        && str_contains($purchaseControllerSource, "random_bytes(4)")
        && !str_contains($viewSource, 'Catalog action')
        && !str_contains($viewSource, 'Existing Catalog Variant')
        && !str_contains($controllerSource, '$catalogVariants = DB::fetchAll'),
    'Product Adding creates and links new catalog variants to purchase items' => str_contains($purchaseControllerSource, 'createProductAddingCatalogVariant')
        && str_contains($purchaseControllerSource, '$finishedItem[\'variants\']')
        && str_contains($purchaseControllerSource, 'array_merge($finishedItem, $variantRow)')
        && str_contains($purchaseControllerSource, 'if ($isProductAddingInvoice && is_array($finishedRaw))')
        && str_contains($purchaseControllerSource, 'INSERT INTO catalogs')
        && str_contains($purchaseControllerSource, 'INSERT INTO variants')
        && str_contains($purchaseControllerSource, 'UPDATE purchase_bill_items SET catalog_id = ?'),
    'Product Adding store credits opening stock' => str_contains($controllerSource, "StockService::move"),
    'Live SQL registers Product Adding module' => str_contains($liveSql, "'product_adding'"),
];

foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . "\n";
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
