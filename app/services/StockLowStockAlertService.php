<?php

declare(strict_types=1);

namespace App\Services;

class StockLowStockAlertService
{
    private const SETTINGS_GROUP = 'inventory_alerts';
    private const SETTINGS_KEY_PREFIX = 'low_stock_threshold_';

    public const DEFAULT_THRESHOLD = 5;
    public const MIN_THRESHOLD = 1;
    public const MAX_THRESHOLD = 1000000;

    public static function getThreshold(int $concernId): int
    {
        $thresholds = self::getThresholds([$concernId]);
        return $thresholds[$concernId] ?? self::DEFAULT_THRESHOLD;
    }

    public static function getThresholds(array $concernIds): array
    {
        $ids = [];
        foreach ($concernIds as $concernId) {
            if (is_scalar($concernId) && preg_match('/^\d+$/D', (string)$concernId) === 1 && (int)$concernId > 0) {
                $ids[(int)$concernId] = (int)$concernId;
            }
        }

        if (empty($ids)) {
            return [];
        }

        $settings = SettingsService::getGroup(self::SETTINGS_GROUP);
        $thresholds = [];
        foreach ($ids as $concernId) {
            $key = self::SETTINGS_KEY_PREFIX . $concernId;
            try {
                $thresholds[$concernId] = self::normalizeThreshold($settings[$key] ?? null);
            } catch (\InvalidArgumentException) {
                $thresholds[$concernId] = self::DEFAULT_THRESHOLD;
            }
        }

        return $thresholds;
    }

    public static function normalizeThreshold($rawThreshold): int
    {
        if (!is_scalar($rawThreshold) || preg_match('/^\d+$/D', (string)$rawThreshold) !== 1) {
            throw new \InvalidArgumentException('Low-stock threshold must be a whole number between 1 and 1,000,000.');
        }

        $threshold = (int)$rawThreshold;
        if ($threshold < self::MIN_THRESHOLD || $threshold > self::MAX_THRESHOLD) {
            throw new \InvalidArgumentException('Low-stock threshold must be a whole number between 1 and 1,000,000.');
        }

        return $threshold;
    }

    public static function saveThreshold(int $concernId, $rawThreshold): void
    {
        if ($concernId <= 0) {
            throw new \InvalidArgumentException('Choose a concern before setting its low-stock threshold.');
        }

        $threshold = self::normalizeThreshold($rawThreshold);
        SettingsService::setMany(self::SETTINGS_GROUP, [
            self::SETTINGS_KEY_PREFIX . $concernId => (string)$threshold,
        ]);
    }
}
