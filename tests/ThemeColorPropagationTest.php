<?php

declare(strict_types=1);

$layout = file_get_contents(__DIR__ . '/../app/views/layouts/main.php');
$style = file_get_contents(__DIR__ . '/../public/assets/css/style.css');
$reports = file_get_contents(__DIR__ . '/../public/assets/css/reports.css');
$stocks = file_get_contents(__DIR__ . '/../app/views/concern/stocks.php');
$cashFlow = file_get_contents(__DIR__ . '/../app/views/concern/cash_flow.php');
$purchaseBilling = file_get_contents(__DIR__ . '/../app/views/concern/purchase_billing_create.php');
$exportCenter = file_get_contents(__DIR__ . '/../app/views/export_center/index.php');
$exportCard = file_get_contents(__DIR__ . '/../app/views/partials/export_card.php');

$checks = [
    'Shared layout exposes selected theme colors to Bootstrap and custom components' =>
        str_contains($layout, '--primary-rgb:')
        && str_contains($layout, '--primary-light:')
        && str_contains($layout, '--bs-primary-rgb:')
        && str_contains($layout, '--bs-link-color: var(--primary)'),
    'Shared layout themes primary buttons, outlines, form states, and navigation' =>
        str_contains($layout, '.btn-primary')
        && str_contains($layout, '.btn-outline-primary')
        && str_contains($layout, '.form-check-input:checked')
        && str_contains($layout, '.nav-tabs .nav-link.active')
        && str_contains($layout, '.nav-pills .nav-link.active'),
    'Success confirmation action uses the configured primary button color' =>
        str_contains($layout, "!empty(\$flashWarning) ? 'btn-warning text-dark' : 'btn-primary'"),
    'Custom pagination uses the saved theme instead of a fixed blue palette' =>
        str_contains($style, 'linear-gradient(135deg, var(--primary) 0%, var(--primary-hover) 100%)')
        && str_contains($style, 'rgba(var(--primary-rgb), 0.35)'),
    'Report navigation highlights follow the saved theme' =>
        str_contains($reports, 'background-color: var(--primary-light)')
        && str_contains($reports, 'color: var(--primary)'),
    'Module-specific actions and accents follow the saved theme' =>
        str_contains($stocks, 'border-top:2px solid var(--primary)')
        && str_contains($cashFlow, 'background: var(--primary)')
        && str_contains($purchaseBilling, 'background: var(--primary)'),
    'Export Center active controls and accents follow the saved theme' =>
        str_contains($exportCenter, '.ec-seg-btn.active { background:var(--primary);')
        && str_contains($exportCenter, '.ec-btn-primary:hover { background:var(--primary-hover);')
        && str_contains($exportCenter, 'btn btn-outline-primary" id="btnSelectConcernModules"')
        && !str_contains($exportCenter, '#881337'),
    'Shared export actions and Excel preview headers follow the saved theme' =>
        str_contains($exportCard, 'class="btn btn-primary btn-sm px-2.5')
        && str_contains($exportCard, "format === 'csv' ? 'btn-secondary' : 'btn-primary'")
        && str_contains($exportCard, "getPropertyValue('--primary')")
        && !str_contains($exportCard, 'btn-success'),
];

$failed = false;
foreach ($checks as $description => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $description . PHP_EOL;
    $failed = $failed || !$passed;
}

exit($failed ? 1 : 0);
