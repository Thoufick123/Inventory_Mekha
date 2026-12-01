<?php

declare(strict_types=1);

$createView = file_get_contents(__DIR__ . '/../app/views/concern/program_create.php');
$editView = file_get_contents(__DIR__ . '/../app/views/concern/program_edit.php');
$quickCreatePartial = file_get_contents(__DIR__ . '/../app/views/concern/partials/program_hierarchy_quick_create.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');

$checks = [
    'Program create and edit show immediate actions for all three hierarchy levels' =>
        substr_count($createView, 'data-tier="category"') >= 1
        && substr_count($createView, 'data-tier="subcategory"') >= 1
        && substr_count($createView, 'data-tier="subsubcategory"') >= 1
        && substr_count($editView, 'data-tier="category"') >= 1
        && substr_count($editView, 'data-tier="subcategory"') >= 1
        && substr_count($editView, 'data-tier="subsubcategory"') >= 1,
    'Both forms use the shared quick-create modal and hierarchy validator' =>
        str_contains($createView, 'partials/program_hierarchy_quick_create.php')
        && str_contains($editView, 'partials/program_hierarchy_quick_create.php')
        && str_contains($quickCreatePartial, 'new FormData(form)')
        && str_contains($quickCreatePartial, 'name="csrf_token"')
        && str_contains($quickCreatePartial, 'name="category_id"')
        && str_contains($quickCreatePartial, 'name="subcategory_id"')
        && str_contains($quickCreatePartial, 'data-hsn-autocomplete')
        && str_contains($quickCreatePartial, 'data-hsn-gst-target="#programHierarchyDefaultGst"')
        && str_contains($quickCreatePartial, 'id="programHierarchyDefaultGst"')
        && str_contains($quickCreatePartial, 'window.programHierarchyCreated(result, activeCard, activeTier)'),
    'Create and edit routes reuse hierarchy validation under their own permissions' =>
        str_contains($routes, "'/api/programs/hierarchy/create', [ProductAddingController::class, 'storeHierarchyAjax'], 'catalog_program', 'add'")
        && str_contains($routes, "'/api/programs/hierarchy/create-edit', [ProductAddingController::class, 'storeHierarchyAjax'], 'catalog_program', 'edit'"),
    'Created hierarchy values are added to and selected in both roll forms' =>
        str_contains($createView, 'categoriesData.push(item)')
        && str_contains($editView, 'CATEGORIES.push(item)')
        && str_contains($createView, 'subcategorySelect.value = item.id')
        && str_contains($editView, 'subsubcategorySelect.value = item.id'),
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
