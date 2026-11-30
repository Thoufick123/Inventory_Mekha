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

    public static function resolveGstRate(array $variant, int $concernId): ?float {
        $rate = $variant['gst_rate'] ?? null;
        if ($rate !== null && is_numeric($rate)) {
            return (float)$rate;
        }

        $attributes = json_decode((string)($variant['attributes'] ?? ''), true);
        $attributes = is_array($attributes) ? $attributes : [];
        $hsnCode = trim((string)($attributes['hsn'] ?? ($variant['catalog_hsn'] ?? '')));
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

        return $masterRate === null ? null : (float)$masterRate;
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
