<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

class StockExpiryAlertService
{
    private const SETTINGS_GROUP = 'inventory_alerts';
    private const SETTINGS_KEY = 'expiry_alert_days';
    private const CONCERN_KEY_PREFIX = 'expiry_alert_days_';
    private const DEFAULT_ALERT_DAYS = 30;
    private const MAX_ALERT_DAYS = 3650;

    public static function alertDays(?int $concernId = null): int
    {
        $settings = SettingsService::getGroup(self::SETTINGS_GROUP);
        if ($concernId !== null && $concernId > 0) {
            $concernDays = filter_var($settings[self::CONCERN_KEY_PREFIX . $concernId] ?? null, FILTER_VALIDATE_INT);
            if ($concernDays !== false && $concernDays >= 0 && $concernDays <= self::MAX_ALERT_DAYS) {
                return $concernDays;
            }
        }

        $days = filter_var($settings[self::SETTINGS_KEY] ?? null, FILTER_VALIDATE_INT);
        if ($days === false || $days < 0 || $days > self::MAX_ALERT_DAYS) {
            return self::DEFAULT_ALERT_DAYS;
        }

        return $days;
    }

    public static function saveAlertDays(int $days, ?int $concernId = null): void
    {
        if ($days < 0 || $days > self::MAX_ALERT_DAYS) {
            throw new \InvalidArgumentException('Expiry alert days must be between 0 and 3650.');
        }

        $key = ($concernId !== null && $concernId > 0)
            ? self::CONCERN_KEY_PREFIX . $concernId
            : self::SETTINGS_KEY;

        SettingsService::setMany(self::SETTINGS_GROUP, [
            $key => (string)$days,
        ]);
    }

    public static function getExpiringProducts(?int $concernId, int $days): array
    {
        if ($days < 0 || $days > self::MAX_ALERT_DAYS) {
            throw new \InvalidArgumentException('Expiry alert days must be between 0 and 3650.');
        }

        $stockWhere = "qty > 0
                       AND location NOT LIKE '%:DAMAGED%'
                       AND location NOT LIKE '%:QUARANTINE%'
                       AND location NOT LIKE '%:RESERVED%'
                       AND location NOT LIKE '%IN_TRANSIT%'";
        $params = [];
        if ($concernId !== null && $concernId > 0) {
            $stockWhere .= " AND concern_id = ?";
            $params[] = $concernId;
        }
        $params[] = $days;

        $sql = "SELECT stock.concern_id, stock.variant_id, stock.current_qty,
                       v.name AS variant_name, v.product_code, v.size,
                       v.attributes AS variant_attributes,
                       COALESCE(c.name, 'General') AS category_name,
                       COALESCE(sub.name, ssc.name, '-') AS subcategory_name,
                       ssc.name AS sub_subcategory_name,
                       con.name AS concern_name,
                       expiry.expiry_date,
                       DATEDIFF(expiry.expiry_date, CURDATE()) AS days_to_expiry
                FROM (
                    SELECT concern_id, variant_id, SUM(qty) AS current_qty
                    FROM stocks
                    WHERE {$stockWhere}
                    GROUP BY concern_id, variant_id
                ) stock
                JOIN variants v
                  ON v.id = stock.variant_id
                 AND v.concern_id = stock.concern_id
                LEFT JOIN catalogs cat ON v.catalog_id = cat.id
                LEFT JOIN categories c ON COALESCE(v.category_id, cat.category_id) = c.id
                LEFT JOIN subcategories sub ON COALESCE(v.subcategory_id, cat.subcategory_id) = sub.id
                LEFT JOIN sub_subcategories ssc ON COALESCE(v.sub_sub_category_id, cat.sub_sub_category_id) = ssc.id
                LEFT JOIN concerns con ON con.id = stock.concern_id
                JOIN (
                    SELECT exp_variant.concern_id, exp_variant.id AS variant_id,
                           COALESCE(MIN(pbi_expiry.expiry_date), exp_variant.expiry_date) AS expiry_date
                    FROM variants exp_variant
                    LEFT JOIN purchase_bill_items pbi_expiry
                      ON pbi_expiry.concern_id = exp_variant.concern_id
                     AND pbi_expiry.section_type = 'finished_goods'
                     AND COALESCE(pbi_expiry.inward_status, 'pending') = 'completed'
                     AND pbi_expiry.expiry_date IS NOT NULL
                     AND (
                         pbi_expiry.variant_id = exp_variant.id
                         OR (
                             exp_variant.catalog_id IS NOT NULL
                             AND pbi_expiry.catalog_id = exp_variant.catalog_id
                             AND LOWER(TRIM(COALESCE(pbi_expiry.specification, ''))) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(COALESCE(exp_variant.size, ''))) COLLATE utf8mb4_unicode_ci
                         )
                         OR pbi_expiry.item_code COLLATE utf8mb4_unicode_ci = exp_variant.product_code COLLATE utf8mb4_unicode_ci
                     )
                    GROUP BY exp_variant.concern_id, exp_variant.id, exp_variant.expiry_date
                ) expiry
                  ON expiry.concern_id = stock.concern_id
                 AND expiry.variant_id = stock.variant_id
                WHERE expiry.expiry_date IS NOT NULL
                  AND expiry.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                ORDER BY expiry.expiry_date ASC, v.name ASC";

        return DB::fetchAll($sql, $params);
    }
}
