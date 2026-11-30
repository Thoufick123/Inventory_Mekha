<?php

$brandController = file_get_contents(__DIR__ . '/../app/controllers/ProductAddingController.php');
$stitchingBrandView = file_get_contents(__DIR__ . '/../app/views/concern/partials/stitching_label_print_js.php');

$checks = [
    'Brand creation rejects existing names in the applicable concern scope' =>
        str_contains($brandController, "SELECT id FROM brands WHERE LOWER(TRIM(name)) = LOWER(?)")
        && str_contains($brandController, 'A brand with this name already exists. Select it from the saved brands list.')
        && str_contains($brandController, "INSERT INTO brands (concern_id, name, status) VALUES (?, ?, 'active')"),
    'Brand updates reject names already used by another brand' =>
        str_contains($brandController, 'AND id != ?')
        && str_contains($brandController, "Another brand with that name already exists."),
    'Stitching label brand list hides repeated legacy names' =>
        str_contains($stitchingBrandView, 'const seenNames = new Set();')
        && str_contains($stitchingBrandView, 'seenNames.has(normalizedName)'),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
