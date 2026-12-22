<?php

namespace App\Services;

use App\Core\DB;

/**
 * Keeps normalized `variant_attribute_values` rows in sync with `variants.attributes` JSON.
 */
class VariantAttributeService {
    /**
     * Parses raw JSON or array attributes and upserts normalized rows into `variant_attribute_values`.
     *
     * @param int $variantId
     * @param string|array|null $rawAttributes
     */
    public static function syncFromAttributes(int $variantId, $rawAttributes, bool $isNewVariant = false): void {
        if ($variantId <= 0) {
            return;
        }
        $attrs = is_array($rawAttributes)
            ? $rawAttributes
            : json_decode((string)$rawAttributes, true);

        if (!$isNewVariant) {
            DB::query("DELETE FROM `variant_attribute_values` WHERE `variant_id` = ?", [$variantId]);
        }
        if (!is_array($attrs) || empty($attrs)) {
            return;
        }

        $rows = [];
        foreach ($attrs as $key => $value) {
            if ($key === 'custom_attributes' && is_array($value)) {
                foreach ($value as $customKey => $customVal) {
                    if (is_array($customVal)) {
                        $cName = trim((string)($customVal['name'] ?? $customVal['key'] ?? $customKey));
                        $cVal = trim((string)($customVal['value'] ?? ''));
                    } else {
                        $cName = trim((string)$customKey);
                        $cVal = trim((string)$customVal);
                    }
                    if ($cName !== '' && $cVal !== '') {
                        $rows[$cName] = ['value' => $cVal, 'is_custom' => 1];
                    }
                }
                continue;
            }
            if (is_scalar($value)) {
                $k = trim((string)$key);
                $v = trim((string)$value);
                if ($k !== '' && $v !== '') {
                    $rows[$k] = ['value' => $v, 'is_custom' => 0];
                }
            }
        }

        if (empty($rows)) {
            return;
        }

        $placeholders = [];
        $params = [];
        foreach ($rows as $attrKey => $info) {
            $placeholders[] = '(?, ?, ?, ?)';
            $params[] = $variantId;
            $params[] = substr($attrKey, 0, 100);
            $params[] = substr($info['value'], 0, 255);
            $params[] = $info['is_custom'];
        }
        DB::query(
            "INSERT INTO `variant_attribute_values` (`variant_id`, `attribute_key`, `attribute_value`, `is_custom`)
             VALUES " . implode(', ', $placeholders) . "
             ON DUPLICATE KEY UPDATE `attribute_value` = VALUES(`attribute_value`), `is_custom` = VALUES(`is_custom`)",
            $params
        );
    }
}
