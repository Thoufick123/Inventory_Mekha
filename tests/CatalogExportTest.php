<?php

$catalogView = file_get_contents(__DIR__ . '/../app/views/concern/catalog_mapping.php');
$variantsView = file_get_contents(__DIR__ . '/../app/views/concern/variants.php');
$catalogController = file_get_contents(__DIR__ . '/../app/controllers/CatalogMappingController.php');
$variantController = file_get_contents(__DIR__ . '/../app/controllers/VariantController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');

$checks = [
    'Catalog Management offers Excel, PDF, and CSV export' =>
        strpos($catalogView, 'Export Catalog') !== false
        && strpos($catalogView, 'include __DIR__ . \'/../partials/export_card.php\'') !== false
        && strpos($catalogView, 'openExportPreview(\'excel\'') !== false
        && strpos($catalogView, '/production/catalog-mapping/export?format=excel') !== false
        && strpos($catalogView, '/production/catalog-mapping/export?format=pdf') !== false
        && strpos($catalogView, '/production/catalog-mapping/export?format=csv') !== false
        && strpos($routes, "'/production/catalog-mapping/export'") !== false,
    'Catalog Management export includes hierarchy, attributes, and HSN data' =>
        strpos($catalogController, 'public function exportCatalog(): void') !== false
        && strpos($catalogController, 'FROM categories c') !== false
        && strpos($catalogController, 'FROM subcategories s') !== false
        && strpos($catalogController, 'FROM sub_subcategories ss') !== false
        && strpos($catalogController, 'FROM product_attributes pa') !== false
        && strpos($catalogController, 'FROM hsn_masters hm') !== false,
    'Product Variants Catalog has visible export options' =>
        strpos($variantsView, 'Export Catalog') !== false
        && strpos($variantsView, 'triggerCardExport(\'var_exp\', \'excel\'') !== false
        && strpos($variantsView, 'triggerCardExport(\'var_exp\', \'pdf\'') !== false
        && strpos($variantsView, 'triggerCardExport(\'var_exp\', \'csv\'') !== false
        && strpos($variantController, "'Variant ID'") !== false
        && strpos($variantController, '(int)$v[\'id\']') !== false,
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
