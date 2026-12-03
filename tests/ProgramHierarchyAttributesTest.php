<?php

declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
$createView = file_get_contents(__DIR__ . '/../app/views/concern/program_create.php');
$editView = file_get_contents(__DIR__ . '/../app/views/concern/program_edit.php');
$attributesAsset = file_get_contents(__DIR__ . '/../app/views/concern/partials/program_catalog_attributes_assets.php');

$checks = [
    'Program loads size attributes scoped to hierarchy and concern' =>
        str_contains($controller, '$where = "attribute_type = \'size\'"')
        && str_contains($controller, 'SELECT category_id, subcategory_id, sub_sub_category_id, attribute_type, attribute_value')
        && str_contains($controller, 'AND (concern_id = ? OR concern_id = 1 OR concern_id IS NULL)')
        && str_contains($createView, '$hierarchyAttributes ?? []')
        && str_contains($editView, '$hierarchyAttributes ?? []'),
    'Program chips derive only from the selected hierarchy' =>
        str_contains($attributesAsset, 'hierarchyAttributes.forEach')
        && str_contains($attributesAsset, 'attributeCategoryId && attributeCategoryId !== String(categoryId)')
        && str_contains($attributesAsset, 'attribute.subcategory_id')
        && str_contains($attributesAsset, 'attribute.sub_sub_category_id')
        && !str_contains($attributesAsset, "['XS', 'S', 'M', 'L', 'XL', 'XXL']")
        && !str_contains($attributesAsset, 'parseCatalogSizes'),
    'Shared hierarchy master sizes remain available when scoped hierarchy values are absent' =>
        str_contains($attributesAsset, "const attributeCategoryId = String(attribute.category_id || '')")
        && str_contains($attributesAsset, 'if (attributeCategoryId && attributeCategoryId !== String(categoryId)) return'),
    'Program retains selected size submission and saves new sizes to the hierarchy master' =>
        str_contains($attributesAsset, 'name="rolls[${index}][sizes][]"')
        && str_contains($attributesAsset, '/api/attributes/quick-add')
        && str_contains($attributesAsset, "formData.append('action_mode', 'style_builder')")
        && str_contains($attributesAsset, 'hierarchyAttributes.push')
        && str_contains($attributesAsset, 'New sizes are saved there.'),
    'Edit restores saved sizes after hierarchy selectors finish loading' =>
        str_contains($editView, 'hierarchyLoad.then(() => window.ProgramCatalogAttributes.syncForCard(cardEl, savedSizes))')
        && str_contains($editView, 'return subcategoryLoad.then'),
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
