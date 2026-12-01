<?php

require_once __DIR__ . '/../app/core/MoneyFormatter.php';

use App\Core\MoneyFormatter;

$checks = [
    'Whole rupees use Indian digit grouping' =>
        MoneyFormatter::format(1234567) === '12,34,567'
        && MoneyFormatter::format(123456789) === '12,34,56,789',
    'Amounts round to nearest rupee' =>
        MoneyFormatter::format(500.49) === '500'
        && MoneyFormatter::format(500.50) === '501',
    'Negative amounts retain their sign' =>
        MoneyFormatter::format(-1234567.5) === '-12,34,568',
    'Rendered rupee amounts drop decimals and use Indian grouping' =>
        MoneyFormatter::formatRenderedHtml('<span>₹1,234.50</span> -₹500.00') === '<span>₹1,235</span> -₹500',
    'Money export columns use rupees without changing quantity columns' =>
        MoneyFormatter::formatExportCell('1234.50', 'Unit Price') === '₹1,235'
        && MoneyFormatter::formatExportCell('1234.50', 'Quantity') === '1234.50'
        && MoneyFormatter::formatExportCell('12.50', 'Gross Wt (kg)') === '12.50',
    'Form amounts are rounded while quantities and rates in percent are preserved' =>
        (static function (): bool {
            $data = ['unit_price' => '500.50', 'quantity' => '2.75', 'gst_rate' => '5.00'];
            MoneyFormatter::normalizePostData($data);
            return $data === ['unit_price' => '501', 'quantity' => '2.75', 'gst_rate' => '5.00'];
        })(),
    'Percentage coupon discounts retain decimal precision' =>
        (static function (): bool {
            $data = ['discount_type' => 'PERCENT', 'discount_value' => '12.50'];
            MoneyFormatter::normalizePostData($data);
            $export = MoneyFormatter::formatExportRow(['PERCENT', '12.50'], ['Discount Type', 'Discount Value']);
            return $data['discount_value'] === '12.50' && $export[1] === '12.50';
        })(),
];

$failures = [];
foreach ($checks as $label => $passed) {
    if ($passed) {
        echo "[PASS] {$label}\n";
    } else {
        $failures[] = $label;
        echo "[FAIL] {$label}\n";
    }
}

exit($failures ? 1 : 0);
