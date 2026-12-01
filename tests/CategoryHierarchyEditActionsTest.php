<?php

declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');
$programCreate = file_get_contents(__DIR__ . '/../app/views/concern/program_create.php');
$programEdit = file_get_contents(__DIR__ . '/../app/views/concern/program_edit.php');

$checks = [
    'Production Programs retain read-only hierarchy lookup endpoints' =>
        str_contains($controller, 'function getSubcategoriesAjax')
        && str_contains($controller, 'function getSubSubcategoriesAjax')
        && str_contains($routes, "'/api/categories/subcategories'")
        && str_contains($routes, "'/api/categories/subsubcategories'"),
    'Program creation and editing continue using hierarchy lookups' =>
        str_contains($programCreate, "'/api/categories/subcategories?category_id='")
        && str_contains($programCreate, "'/api/categories/subsubcategories?subcategory_id='")
        && str_contains($programEdit, "'/api/categories/subcategories?category_id='")
        && str_contains($programEdit, "'/api/categories/subsubcategories?subcategory_id='"),
    'Garment-style category mutation actions are removed' =>
        !str_contains($controller, 'quickAddCategoryAjax')
        && !str_contains($controller, 'quickAddSubcategoryAjax')
        && !str_contains($controller, 'quickAddSubSubcategoryAjax')
        && !str_contains($controller, 'updateCategoryAjax')
        && !str_contains($controller, 'updateSubcategoryAjax')
        && !str_contains($controller, 'updateSubSubcategoryAjax')
        && !str_contains($routes, '/api/categories/update')
        && !str_contains($routes, '/api/subcategories/update')
        && !str_contains($routes, '/api/subsubcategories/update'),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
