<?php

namespace App\Core;

final class MoneyFormatter {
    public static function format($amount): string {
        $rounded = (string)(int)round((float)$amount, 0, PHP_ROUND_HALF_UP);
        $negative = str_starts_with($rounded, '-');
        $digits = $negative ? substr($rounded, 1) : $rounded;

        if (strlen($digits) > 3) {
            $lastThree = substr($digits, -3);
            $leading = substr($digits, 0, -3);
            $leading = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $leading);
            $digits = $leading . ',' . $lastThree;
        }

        return ($negative ? '-' : '') . $digits;
    }

    public static function formatRenderedHtml(string $html): string {
        return preg_replace_callback(
            '/(₹\s*)([+-]?)([0-9][0-9,]*(?:\.[0-9]+)?)/u',
            static function (array $matches): string {
                $amount = (float)str_replace(',', '', $matches[3]);
                if ($matches[2] === '-') {
                    $amount *= -1;
                }
                return $matches[1] . self::format($amount);
            },
            $html
        ) ?? $html;
    }

    public static function isMoneyColumn(string $label): bool {
        $normalized = strtolower($label);
        if (preg_match('/qty|quantity|stock.?balance|net.?change|weight|(?:^|\W)wt(?:\W|$)|pieces?|items?|count|percent|percentage|margin|rate%|gst rate|tax rate/', $normalized)) {
            return false;
        }

        $isMoneyColumn = (bool)preg_match(
            '/amount|price|mrp|cost|balance|salary|wage|rate|subtotal|taxable|tax|gst|refund|charge|valuation|value|discount|spend|revenue|paid|payable|net|gross|profit|p\/l|inflow|outflow|cash|total/',
            $normalized
        );
        if (!$isMoneyColumn) {
            return false;
        }

        return !preg_match('/\bunits?\b/', $normalized)
            || (bool)preg_match('/price|amount|cost|rate|value|p\/l/', $normalized);
    }

    public static function isMoneyFieldName(string $fieldName): bool {
        $normalized = strtolower($fieldName);
        if (preg_match('/qty|quantity|stock.?balance|weight|percent|percentage|gst.?rate|tax.?rate|rate.?percent|shipping.?rate/', $normalized)) {
            return false;
        }

        return (bool)preg_match(
            '/price|mrp|cost|amount|balance|salary|wage|rate|subtotal|taxable|gst_amount|refund|charge|valuation|value|discount|total|paid|payable|revenue|spend/',
            $normalized
        );
    }

    public static function normalizePostData(array &$data): void {
        $percentageDiscount = false;
        foreach ($data as $key => $value) {
            if (preg_match('/discount.?type|discount.?mode/', strtolower((string)$key))
                && is_scalar($value)
                && str_contains(strtolower((string)$value), 'percent')) {
                $percentageDiscount = true;
                break;
            }
        }

        foreach ($data as $key => &$value) {
            if (is_array($value)) {
                self::normalizePostData($value);
            } elseif (!($percentageDiscount && preg_match('/discount.?value|discount.?rate/', strtolower((string)$key)))
                && self::isMoneyFieldName((string)$key)
                && is_scalar($value)
                && is_numeric($value)) {
                $value = (string)(int)round((float)$value, 0, PHP_ROUND_HALF_UP);
            }
        }
        unset($value);
    }

    public static function formatExportCell($value, string $label): string {
        if (is_string($value) && str_contains($value, '₹')) {
            return self::formatRenderedHtml($value);
        }
        if (self::isMoneyColumn($label) && is_numeric($value)) {
            return '₹' . self::format($value);
        }
        if (self::isMoneyColumn($label) && is_string($value)) {
            $normalized = str_replace(',', '', trim($value));
            if (preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $normalized)) {
                return '₹' . self::format((float)$normalized);
            }
        }

        return (string)$value;
    }

    public static function formatExportRow(array $row, array $headers): array {
        $values = array_values($row);
        $discountTypeIndex = null;
        foreach (array_values($headers) as $index => $header) {
            if (preg_match('/discount.?type|discount.?mode/i', (string)$header)) {
                $discountTypeIndex = $index;
                break;
            }
        }
        $percentageDiscount = $discountTypeIndex !== null
            && isset($values[$discountTypeIndex])
            && str_contains(strtolower((string)$values[$discountTypeIndex]), 'percent');

        $formatted = [];
        foreach ($values as $index => $value) {
            $header = (string)($headers[$index] ?? '');
            if ($percentageDiscount && preg_match('/discount.?value|discount.?rate/i', $header)) {
                $formatted[] = (string)$value;
            } else {
                $formatted[] = self::formatExportCell($value, $header);
            }
        }
        return $formatted;
    }
}
