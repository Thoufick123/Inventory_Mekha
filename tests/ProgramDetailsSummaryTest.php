<?php

declare(strict_types=1);

$view = file_get_contents(__DIR__ . '/../app/views/concern/catalog_program.php');
$detailsStart = strpos($view, 'function showProgramDetails(id)');
$detailsScript = substr($view, $detailsStart);

$checks = [
    'Allocated fabric weight sums assigned roll weights, not planned quantity' =>
        str_contains($detailsScript, 'rolls.reduce((total, roll) =>')
        && str_contains($detailsScript, 'parseFloat(roll.roll_weight || 0)')
        && str_contains($detailsScript, '${totalAllocatedWeight.toFixed(2)} kg')
        && !str_contains($detailsScript, '${parseFloat(p.planned_qty || 0)} qty'),
    'Assigned roll summary totals allocated quantity by unit' =>
        str_contains($detailsScript, 'const allocatedRollQuantities = rolls.reduce((totals, roll) =>')
        && str_contains($detailsScript, 'parseFloat(roll.allocated_qty || 0)')
        && str_contains($detailsScript, 'const unit = String(roll.unit || \'pcs\').trim() || \'pcs\'')
        && str_contains($detailsScript, '${assignedRollSummary}'),
];

$failed = false;
foreach ($checks as $title => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $title . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
