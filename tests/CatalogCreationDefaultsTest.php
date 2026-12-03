<?php

declare(strict_types=1);

$programRegisterView = file_get_contents(__DIR__ . '/../app/views/concern/catalog_program.php');
$programView = file_get_contents(__DIR__ . '/../app/views/concern/program_create.php');
$programEditView = file_get_contents(__DIR__ . '/../app/views/concern/program_edit.php');
$moduleRegistry = file_get_contents(__DIR__ . '/../app/core/ModuleRegistry.php');
$seed = file_get_contents(__DIR__ . '/../database/seed.sql');

$checks = [
    'Production module is labeled Programs' =>
        str_contains($moduleRegistry, "['code' => 'catalog_program', 'name' => 'Programs'")
        && str_contains($seed, "('catalog_program', 'Programs'"),
    'Production catalog register keeps only the production program section' =>
        !str_contains($programRegisterView, 'Garment Styles')
        && !str_contains($programRegisterView, 'Add Product Style')
        && !str_contains($programRegisterView, 'showStyleDetails')
        && str_contains($programRegisterView, 'Scheduled Production Orders'),
    'Program creation removes the product style selector but keeps automatic catalog mapping' =>
        !str_contains($programView, 'Product Style / Catalog Style')
        && str_contains($programView, '<input type="hidden" name="rolls[${index}][catalog_id]" class="select-roll-catalog">')
        && str_contains($programView, 'CATALOGS.find(c => String(c.id) === String(catalogSelect.value))'),
    'Program editing hides the product style selector but preserves catalog mapping' =>
        !str_contains($programEditView, 'Product Style / Catalog Style')
        && str_contains($programEditView, '<input type="hidden" name="rolls[${index}][catalog_id]" id="catalogSelect_${index}" class="select-catalog" value="${selectedCatalogId}">')
        && str_contains($programEditView, 'catalogSelect.value = matched.id;')
        && str_contains($programEditView, 'syncForCard(cardEl, catalogSelect ? catalogSelect.value : \'\', null, hasHierarchy)'),
    'Program roll selection leaves catalog hierarchy empty until manually selected' =>
        str_contains($programView, 'Catalog hierarchy is selected explicitly for each program.')
        && str_contains($programView, 'catalogSelect.value = \'\';')
        && str_contains($programView, 'catSelect.value = \'\';')
        && str_contains($programView, 'subcatSelect.innerHTML = \'<option value="">-- Select Category First --</option>\';')
        && str_contains($programView, 'subsubcatSelect.innerHTML = \'<option value="">-- Select Sub Category First --</option>\';'),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
