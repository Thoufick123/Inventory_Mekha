<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use InvalidArgumentException;

final class ShopReturnTax {
    public static function settingsFromInvoiceNotes(string $notes): array {
        $gstType = preg_match('/GST Type: (both|igst|exempt)/i', $notes, $gstTypeMatch)
            ? strtolower($gstTypeMatch[1])
            : 'both';
        $priceMode = preg_match('/GST Price Mode: (include|exclude)/i', $notes, $priceModeMatch)
            ? strtolower($priceModeMatch[1])
            : 'exclude';

        return ['gst_type' => $gstType, 'price_mode' => $priceMode];
    }

    public static function invoiceLineTaxAmount(array $invoiceLine, array $invoice): float {
        $taxableAmount = (float)($invoiceLine['total_price'] ?? 0);
        $recordedRate = $invoiceLine['gst_rate'] ?? null;
        $recordedTaxAmount = $invoiceLine['gst_amount'] ?? null;
        if ($recordedRate !== null && is_numeric($recordedRate)) {
            return is_numeric($recordedTaxAmount)
                ? round((float)$recordedTaxAmount, 2)
                : round($taxableAmount * ((float)$recordedRate / 100), 2);
        }

        $settings = self::settingsFromInvoiceNotes((string)($invoice['notes'] ?? ''));
        if ($settings['gst_type'] === 'exempt') {
            return 0.0;
        }

        $gstRate = $invoiceLine['catalog_gst_rate'] ?? null;
        if (($gstRate === null || !is_numeric($gstRate)) && !empty($invoiceLine['variant_id'])) {
            $concernId = (int)($invoice['concern_id'] ?? 0);
            $variant = DB::fetch(
                "SELECT v.attributes, catalog.hsn_code AS catalog_hsn,
                        COALESCE(catalog.gst_rate, category.default_gst_rate) AS gst_rate
                 FROM variants v
                 LEFT JOIN catalogs catalog ON catalog.id = v.catalog_id AND catalog.concern_id = v.concern_id
                 LEFT JOIN categories category ON category.id = COALESCE(v.category_id, catalog.category_id)
                 WHERE v.id = ? AND v.concern_id = ?
                 LIMIT 1",
                [(int)$invoiceLine['variant_id'], $concernId]
            );
            if ($variant) {
                $gstRate = self::resolveGstRate($variant, $concernId);
            }
        }
        if ($gstRate !== null && is_numeric($gstRate)) {
            return round($taxableAmount * ((float)$gstRate / 100), 2);
        }
        if (is_numeric($recordedTaxAmount)) {
            return round((float)$recordedTaxAmount, 2);
        }

        $invoiceTaxableAmount = (float)($invoice['total_amount'] ?? 0);
        $invoiceTaxAmount = (float)($invoice['tax_amount'] ?? 0);

        return $invoiceTaxableAmount > 0
            ? round($invoiceTaxAmount * ($taxableAmount / $invoiceTaxableAmount), 2)
            : 0.0;
    }

    public static function invoiceLinePaidUnitPrice(array $invoiceLine, array $invoice): float {
        $quantity = (float)($invoiceLine['sold_qty'] ?? $invoiceLine['qty'] ?? 0);
        if (!is_finite($quantity) || $quantity <= 0) {
            return 0.0;
        }

        return round(
            ((float)($invoiceLine['total_price'] ?? 0) + self::invoiceLineTaxAmount($invoiceLine, $invoice))
                / $quantity,
            2
        );
    }

    public static function resolveGstRate(array $variant, int $concernId): ?float {
        $rate = $variant['gst_rate'] ?? null;
        if ($rate !== null && is_numeric($rate) && (float)$rate > 0) {
            return (float)$rate;
        }

        $attributes = json_decode((string)($variant['attributes'] ?? ''), true);
        $attributes = is_array($attributes) ? $attributes : [];
        $hsnCode = trim((string)($attributes['hsn'] ?? ($attributes['hsn_code'] ?? ($variant['catalog_hsn'] ?? ''))));
        if ($hsnCode === '') {
            return null;
        }

        $masterRate = DB::fetchValue(
            "SELECT gst_rate FROM hsn_masters
             WHERE is_active = 1 AND code_type = 'HSN' AND hsn_code = ?
               AND (concern_id = ? OR concern_id IS NULL)
             ORDER BY concern_id DESC LIMIT 1",
            [$hsnCode, $concernId]
        );

        return $masterRate === null
            ? ($rate !== null && is_numeric($rate) ? (float)$rate : null)
            : (float)$masterRate;
    }

    public static function calculateLine(
        float $unitPrice,
        float $quantity,
        ?float $gstRate,
        string $gstType,
        string $priceMode
    ): array {
        if (!is_finite($unitPrice) || $unitPrice < 0 || !is_finite($quantity) || $quantity <= 0) {
            throw new InvalidArgumentException('Replacement unit price must be non-negative and quantity must be positive.');
        }
        if ($gstRate !== null && (!is_finite($gstRate) || $gstRate < 0 || $gstRate > 100)) {
            throw new InvalidArgumentException('Replacement GST rate must be between 0 and 100.');
        }
        if (!in_array($gstType, ['both', 'igst', 'exempt'], true)) {
            throw new InvalidArgumentException('Replacement GST type is invalid.');
        }
        if (!in_array($priceMode, ['include', 'exclude'], true)) {
            throw new InvalidArgumentException('Replacement GST price mode is invalid.');
        }

        $effectiveRate = $gstType === 'exempt' ? 0.0 : ($gstRate ?? 0.0);
        $grossAmount = round($unitPrice * $quantity, 2);
        if ($priceMode === 'include' && $effectiveRate > 0) {
            $baseUnitPrice = round($unitPrice / (1 + ($effectiveRate / 100)), 2);
            $taxableAmount = round($grossAmount / (1 + ($effectiveRate / 100)), 2);
            $taxAmount = round($grossAmount - $taxableAmount, 2);
            $totalAmount = $grossAmount;
        } else {
            $baseUnitPrice = round($unitPrice, 2);
            $taxableAmount = $grossAmount;
            $taxAmount = round($taxableAmount * ($effectiveRate / 100), 2);
            $totalAmount = round($taxableAmount + $taxAmount, 2);
        }

        return [
            'unit_price' => $baseUnitPrice,
            'taxable_amount' => $taxableAmount,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
        ];
    }
}
