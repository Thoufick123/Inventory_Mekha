<?php

declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
$catalogStart = strpos($controller, 'public function catalogProgram(): void');
$catalogEnd = strpos($controller, 'public function getSubcategoriesAjax(): void', $catalogStart);
$catalogMethod = substr($controller, $catalogStart, $catalogEnd - $catalogStart);

$checks = [
    'Production program catalog options remain scoped to the selected concern' =>
        str_contains($catalogMethod, "source_module = 'production_catalog'")
        && str_contains($catalogMethod, 'concern_id = ? OR concern_id = 1 OR concern_id IS NULL'),
    'Production Programs retain read-only catalog associations for each concern' =>
        str_contains($catalogMethod, 'WHERE (pp.catalog_id IS NULL OR c.id IS NOT NULL)')
        && str_contains($catalogMethod, 'AND pp.concern_id = ?')
        && str_contains($catalogMethod, 'c.concern_id = pp.concern_id'),
    'The standalone garment-style list and filters are no longer loaded' =>
        !str_contains($catalogMethod, '$styles')
        && !str_contains($catalogMethod, '$categories')
        && !str_contains($catalogMethod, '$subcategories')
        && !str_contains($catalogMethod, '$catFilter')
        && !str_contains($catalogMethod, '$subcatFilter'),
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
