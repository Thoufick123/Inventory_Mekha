<?php

declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
$routes = file_get_contents(__DIR__ . '/../app/routes.php');
$programRegister = file_get_contents(__DIR__ . '/../app/views/concern/catalog_program.php');
$styleView = __DIR__ . '/../app/views/concern/catalog_create.php';

$removedStyleActions = [
    'createStyle',
    'editStyle',
    'storeStyle',
    'updateStyle',
    'deleteStyle',
    'quickAddCategoryAjax',
    'quickAddSubcategoryAjax',
    'quickAddSubSubcategoryAjax',
    'deleteCategoryAjax',
    'deleteSubcategoryAjax',
    'deleteSubSubcategoryAjax',
];
$styleActionsRemoved = true;
foreach ($removedStyleActions as $method) {
    $styleActionsRemoved = $styleActionsRemoved && !str_contains($controller, "function {$method}");
}

$checks = [
    'Dedicated garment-style create and edit view is removed' =>
        !file_exists($styleView),
    'Standalone garment-style CRUD controller methods are removed' =>
        $styleActionsRemoved,
    'Standalone garment-style CRUD routes are removed' =>
        !str_contains($routes, '/production/catalog/create')
        && !str_contains($routes, '/production/catalog/edit')
        && !str_contains($routes, '/production/catalog/store')
        && !str_contains($routes, '/production/catalog/update')
        && !str_contains($routes, '/production/catalog/delete'),
    'Production Programs remain available in the register' =>
        str_contains($programRegister, 'Scheduled Production Orders')
        && str_contains($routes, "'/production/programs/create'")
        && str_contains($routes, "'/production/programs/store'"),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
