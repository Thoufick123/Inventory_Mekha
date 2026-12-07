<?php

namespace App\Services;

use App\Core\DB;

/**
 * Per-request cached HSN GST rate lookup to eliminate N+1 HSN queries in loops.
 */
class HsnLookupService {
    /** @var array<int, array<string, float>> */
    private static array $rateMaps = [];

    /**
     * Returns an uppercase hsn_code => gst_rate map for the given concern (concern-specific overrides global).
     *
     * @param int|null $concernId
     * @return array<string, float>
     */
    public static function getGstRateMap(?int $concernId): array {
        $key = (int)($concernId ?? 0);
        if (isset(self::$rateMaps[$key])) {
            return self::$rateMaps[$key];
        }

        if ($key > 0) {
            $rows = DB::fetchAll(
                "SELECT hsn_code, gst_rate
                 FROM hsn_masters
                 WHERE is_active = 1 AND code_type = 'HSN'
                   AND (concern_id = ? OR concern_id IS NULL)
                 ORDER BY concern_id IS NULL DESC, id ASC",
                [$key]
            );
        } else {
            $rows = DB::fetchAll(
                "SELECT hsn_code, gst_rate
                 FROM hsn_masters
                 WHERE is_active = 1 AND code_type = 'HSN' AND concern_id IS NULL
                 ORDER BY id ASC"
            );
        }

        $map = [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string)($r['hsn_code'] ?? '')));
            if ($code !== '' && $r['gst_rate'] !== null && $r['gst_rate'] !== '' && is_numeric($r['gst_rate'])) {
                $rate = (float)$r['gst_rate'];
                if ($rate >= 0.0 && $rate <= 100.0) {
                    $map[$code] = $rate;
                }
            }
        }

        self::$rateMaps[$key] = $map;
        return $map;
    }

    public static function getGstRate(string $hsnCode, ?int $concernId): ?float {
        $code = strtoupper(trim($hsnCode));
        if ($code === '') {
            return null;
        }
        $map = self::getGstRateMap($concernId);
        return $map[$code] ?? null;
    }
}
