<?php

declare(strict_types=1);

$controller = file_get_contents(__DIR__ . '/../app/controllers/ProductionController.php');
$exportStart = strpos($controller, 'public function exportCutting(): void');
$exportEnd = strpos($controller, 'public function exportStitching(): void', $exportStart);
$exportMethod = substr($controller, $exportStart, $exportEnd - $exportStart);

$checks = [
    'Cutting export reads input and wastage from the current cutting log columns' =>
        str_contains($exportMethod, '$l[\'total_roll_weight\']')
        && str_contains($exportMethod, '$l[\'wastage_qty\']')
        && str_contains($exportMethod, '$l[\'consumed_qty\']'),
    'Cutting export preserves cut-item totals and legacy column fallbacks' =>
        str_contains($exportMethod, '$l[\'items_cut_pieces\']')
        && str_contains($exportMethod, '$l[\'input_fabric_qty\']')
        && str_contains($exportMethod, '$l[\'wastage_fabric_qty\']'),
    'Cutting export totals include quantities instead of formatting as currency' =>
        str_contains($exportMethod, 'number_format($totInput, 2) . \' Mtr/Kg\'')
        && str_contains($exportMethod, 'number_format($totCut) . \' pcs\'')
        && str_contains($exportMethod, 'number_format($totWaste, 2) . \' kg\'')
        && str_contains($exportMethod, '\'Total Fabric Input\' => number_format($totInput, 2) . \' Mtr/Kg\''),
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
