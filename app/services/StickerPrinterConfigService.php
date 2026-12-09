<?php
// app/services/StickerPrinterConfigService.php - Global Printer-Agnostic Sticker Alignment Configuration

namespace App\Services;

use App\Core\DB;

class StickerPrinterConfigService {
    public const SETTING_GROUP = 'sticker_printer';
    public const VERSIONS_GROUP = 'sticker_printer_versions';
    public const VALID_VERSIONS = ['v1', 'v2'];

    /**
     * Global defaults: 40mm x 40mm sticker, 2 stickers per horizontal row.
     */
    public static function defaults(): array {
        return [
            'paper_mode'           => 'roll',   // 'roll' (row-by-row) or 'a4'
            'page_size_mode'       => 'driver', // 'driver' (prevents 90° auto-rotation), 'custom_mm', or 'a4'
            'content_rotation'     => 0,        // 0, 90, 180, 270 degrees
            'sticker_width_mm'     => 40.0,
            'sticker_height_mm'    => 40.0,
            'columns_per_row'      => 2,
            'horizontal_gap_mm'    => 2.0,
            'vertical_gap_mm'      => 2.0,
            'page_margin_top_mm'   => 1.0,
            'page_margin_right_mm' => 1.0,
            'page_margin_bottom_mm'=> 1.0,
            'page_margin_left_mm'  => 1.0,
            'offset_x_mm'          => 0.0,
            'offset_y_mm'          => 0.0,
            'qr_size_px'           => 44,
            'qr_width_px'          => 44,
            'qr_height_px'         => 44,
            'font_scale'           => 100,
            'content_width_mm'     => 0.0,
            'content_height_mm'    => 0.0,
            'content_padding_mm'   => 0.8,
            'qr_text_gap_px'       => 4.0,
            'heading_font_px'      => 8.0,
            'body_font_px'         => 8.0,
            'code_font_px'         => 7.5,
            'header_body_gap_px'   => 1.0,
            'line_height'          => 1.15,
            'vertical_align'       => 'top',
            'wrap_long_text'       => 1,
            'show_header'          => 1,
            'show_qr_frame'        => 1,
            'show_code_under_qr'   => 1,
            'show_brand'           => 1,
            'show_product_name'    => 1,
            'show_attributes'      => 1,
            'show_mrp'             => 1,
            'show_discount_price'  => 1,
            'row_break_per_row'    => 1,
            'feed_after_print'     => 0,
            'show_border'          => 0,
            'printer_name_hint'    => 'Default OS Printer (Any Thermal / Laser)',
            'header_offset_x_mm'   => 0.0,
            'header_offset_y_mm'   => 0.0,
            'qr_offset_x_mm'       => 0.0,
            'qr_offset_y_mm'       => 0.0,
            'code_offset_x_mm'     => 0.0,
            'code_offset_y_mm'     => 0.0,
            'brand_offset_x_mm'    => 0.0,
            'brand_offset_y_mm'    => 0.0,
            'product_offset_x_mm'  => 0.0,
            'product_offset_y_mm'  => 0.0,
            'attrs_offset_x_mm'    => 0.0,
            'attrs_offset_y_mm'    => 0.0,
            'mrp_offset_x_mm'      => 0.0,
            'mrp_offset_y_mm'      => 0.0,
            'discount_offset_x_mm' => 0.0,
            'discount_offset_y_mm' => 0.0,
        ];
    }

    /**
     * Load global sticker printer configuration from the active version JSON first,
     * falling back to legacy `sticker_printer` flat settings if needed.
     */
    public static function getConfig(): array {
        $defaults = self::defaults();
        try {
            $activeVersion = self::getActiveVersion();
            $versionJson = DB::fetchValue(
                "SELECT setting_value FROM settings WHERE setting_group = ? AND setting_key = ?",
                [self::VERSIONS_GROUP, $activeVersion . '_json']
            );
            if (is_string($versionJson) && $versionJson !== '') {
                $decoded = json_decode($versionJson, true);
                if (is_array($decoded)) {
                    return self::normalize($decoded);
                }
            }

            $rows = DB::fetchAll(
                "SELECT setting_key, setting_value FROM settings WHERE setting_group = ?",
                [self::SETTING_GROUP]
            );
            foreach ($rows as $row) {
                $k = (string)$row['setting_key'];
                if (!array_key_exists($k, $defaults)) {
                    continue;
                }
                $val = $row['setting_value'];
                if (is_float($defaults[$k])) {
                    $defaults[$k] = (float)$val;
                } elseif (is_int($defaults[$k])) {
                    $defaults[$k] = (int)$val;
                } else {
                    $defaults[$k] = (string)$val;
                }
            }
        } catch (\Throwable $e) {
            // Fall back cleanly to defaults if DB/settings unavailable
        }
        return self::normalize($defaults);
    }

    /**
     * Clamp and normalize configuration values safely.
     */
    public static function normalize(array $input): array {
        $d = self::defaults();
        $paperMode = strtolower(trim((string)($input['paper_mode'] ?? $d['paper_mode'])));
        if (!in_array($paperMode, ['roll', 'a4'], true)) {
            $paperMode = 'roll';
        }
        $pageSizeMode = strtolower(trim((string)($input['page_size_mode'] ?? $d['page_size_mode'])));
        if (!in_array($pageSizeMode, ['driver', 'custom_mm', 'a4'], true)) {
            $pageSizeMode = 'driver';
        }
        $rotation = (int)($input['content_rotation'] ?? $d['content_rotation']);
        if (!in_array($rotation, [0, 90, 180, 270], true)) {
            $rotation = 0;
        }

        $clampFloat = static function ($val, float $min, float $max, float $fallback): float {
            if (!is_numeric($val)) {
                return $fallback;
            }
            return round(max($min, min($max, (float)$val)), 2);
        };
        $clampInt = static function ($val, int $min, int $max, int $fallback): int {
            if (!is_numeric($val)) {
                return $fallback;
            }
            return max($min, min($max, (int)$val));
        };

        $qrW = $clampInt($input['qr_width_px'] ?? ($input['qr_size_px'] ?? $d['qr_width_px']), 20, 160, $d['qr_width_px']);
        $qrH = $clampInt($input['qr_height_px'] ?? ($input['qr_size_px'] ?? $d['qr_height_px']), 20, 160, $d['qr_height_px']);
        $vAlign = strtolower(trim((string)($input['vertical_align'] ?? $d['vertical_align'])));
        if (!in_array($vAlign, ['top', 'center', 'bottom'], true)) {
            $vAlign = 'top';
        }

        $stickerWidth = $clampFloat($input['sticker_width_mm'] ?? $d['sticker_width_mm'], 15.0, 150.0, $d['sticker_width_mm']);
        $stickerHeight = $clampFloat($input['sticker_height_mm'] ?? $d['sticker_height_mm'], 15.0, 150.0, $d['sticker_height_mm']);
        $contentPadding = $clampFloat($input['content_padding_mm'] ?? $d['content_padding_mm'], 0.0, 10.0, $d['content_padding_mm']);
        $contentWidth = $clampFloat($input['content_width_mm'] ?? $d['content_width_mm'], 0.0, 150.0, $d['content_width_mm']);
        $contentHeight = $clampFloat($input['content_height_mm'] ?? $d['content_height_mm'], 0.0, 150.0, $d['content_height_mm']);
        if ($contentWidth > 0) {
            $contentWidth = round(min($contentWidth, max(0.0, $stickerWidth - (2 * $contentPadding))), 2);
        }
        if ($contentHeight > 0) {
            $contentHeight = round(min($contentHeight, max(0.0, $stickerHeight - (2 * $contentPadding))), 2);
        }

        return [
            'paper_mode'           => $paperMode,
            'page_size_mode'       => $pageSizeMode,
            'content_rotation'     => $rotation,
            'sticker_width_mm'     => $stickerWidth,
            'sticker_height_mm'    => $stickerHeight,
            'columns_per_row'      => $clampInt($input['columns_per_row'] ?? $d['columns_per_row'], 1, 8, $d['columns_per_row']),
            'horizontal_gap_mm'    => $clampFloat($input['horizontal_gap_mm'] ?? $d['horizontal_gap_mm'], 0.0, 20.0, $d['horizontal_gap_mm']),
            'vertical_gap_mm'      => $clampFloat($input['vertical_gap_mm'] ?? $d['vertical_gap_mm'], 0.0, 20.0, $d['vertical_gap_mm']),
            'page_margin_top_mm'   => $clampFloat($input['page_margin_top_mm'] ?? $d['page_margin_top_mm'], 0.0, 25.0, $d['page_margin_top_mm']),
            'page_margin_right_mm' => $clampFloat($input['page_margin_right_mm'] ?? $d['page_margin_right_mm'], 0.0, 25.0, $d['page_margin_right_mm']),
            'page_margin_bottom_mm'=> $clampFloat($input['page_margin_bottom_mm'] ?? $d['page_margin_bottom_mm'], 0.0, 25.0, $d['page_margin_bottom_mm']),
            'page_margin_left_mm'  => $clampFloat($input['page_margin_left_mm'] ?? $d['page_margin_left_mm'], 0.0, 25.0, $d['page_margin_left_mm']),
            'offset_x_mm'          => $clampFloat($input['offset_x_mm'] ?? $d['offset_x_mm'], -15.0, 15.0, $d['offset_x_mm']),
            'offset_y_mm'          => $clampFloat($input['offset_y_mm'] ?? $d['offset_y_mm'], -15.0, 15.0, $d['offset_y_mm']),
            'qr_size_px'           => $qrW,
            'qr_width_px'          => $qrW,
            'qr_height_px'         => $qrH,
            'font_scale'           => $clampInt($input['font_scale'] ?? $d['font_scale'], 50, 200, $d['font_scale']),
            'content_width_mm'     => $contentWidth,
            'content_height_mm'    => $contentHeight,
            'content_padding_mm'   => $contentPadding,
            'qr_text_gap_px'       => $clampFloat($input['qr_text_gap_px'] ?? $d['qr_text_gap_px'], 0.0, 24.0, $d['qr_text_gap_px']),
            'heading_font_px'      => $clampFloat($input['heading_font_px'] ?? $d['heading_font_px'], 5.0, 24.0, $d['heading_font_px']),
            'body_font_px'         => $clampFloat($input['body_font_px'] ?? $d['body_font_px'], 5.0, 24.0, $d['body_font_px']),
            'code_font_px'         => $clampFloat($input['code_font_px'] ?? $d['code_font_px'], 5.0, 20.0, $d['code_font_px']),
            'header_body_gap_px'   => $clampFloat($input['header_body_gap_px'] ?? $d['header_body_gap_px'], 0.0, 20.0, $d['header_body_gap_px']),
            'line_height'          => $clampFloat($input['line_height'] ?? $d['line_height'], 0.9, 2.0, $d['line_height']),
            'vertical_align'       => $vAlign,
            'wrap_long_text'       => !empty($input['wrap_long_text']) ? 1 : 0,
            'show_header'          => !empty($input['show_header']) ? 1 : 0,
            'show_qr_frame'        => !empty($input['show_qr_frame']) ? 1 : 0,
            'show_code_under_qr'   => !empty($input['show_code_under_qr']) ? 1 : 0,
            'show_brand'           => !empty($input['show_brand']) ? 1 : 0,
            'show_product_name'    => !empty($input['show_product_name']) ? 1 : 0,
            'show_attributes'      => !empty($input['show_attributes']) ? 1 : 0,
            'show_mrp'             => !empty($input['show_mrp']) ? 1 : 0,
            'show_discount_price'  => !empty($input['show_discount_price']) ? 1 : 0,
            'row_break_per_row'    => !empty($input['row_break_per_row']) ? 1 : 0,
            'feed_after_print'     => !empty($input['feed_after_print']) ? 1 : 0,
            'show_border'          => !empty($input['show_border']) ? 1 : 0,
            'printer_name_hint'    => substr(trim((string)($input['printer_name_hint'] ?? $d['printer_name_hint'])), 0, 120),
            'header_offset_x_mm'   => $clampFloat($input['header_offset_x_mm'] ?? $d['header_offset_x_mm'], -15.0, 15.0, $d['header_offset_x_mm']),
            'header_offset_y_mm'   => $clampFloat($input['header_offset_y_mm'] ?? $d['header_offset_y_mm'], -15.0, 15.0, $d['header_offset_y_mm']),
            'qr_offset_x_mm'       => $clampFloat($input['qr_offset_x_mm'] ?? $d['qr_offset_x_mm'], -15.0, 15.0, $d['qr_offset_x_mm']),
            'qr_offset_y_mm'       => $clampFloat($input['qr_offset_y_mm'] ?? $d['qr_offset_y_mm'], -15.0, 15.0, $d['qr_offset_y_mm']),
            'code_offset_x_mm'     => $clampFloat($input['code_offset_x_mm'] ?? $d['code_offset_x_mm'], -15.0, 15.0, $d['code_offset_x_mm']),
            'code_offset_y_mm'     => $clampFloat($input['code_offset_y_mm'] ?? $d['code_offset_y_mm'], -15.0, 15.0, $d['code_offset_y_mm']),
            'brand_offset_x_mm'    => $clampFloat($input['brand_offset_x_mm'] ?? $d['brand_offset_x_mm'], -15.0, 15.0, $d['brand_offset_x_mm']),
            'brand_offset_y_mm'    => $clampFloat($input['brand_offset_y_mm'] ?? $d['brand_offset_y_mm'], -15.0, 15.0, $d['brand_offset_y_mm']),
            'product_offset_x_mm'  => $clampFloat($input['product_offset_x_mm'] ?? $d['product_offset_x_mm'], -15.0, 15.0, $d['product_offset_x_mm']),
            'product_offset_y_mm'  => $clampFloat($input['product_offset_y_mm'] ?? $d['product_offset_y_mm'], -15.0, 15.0, $d['product_offset_y_mm']),
            'attrs_offset_x_mm'    => $clampFloat($input['attrs_offset_x_mm'] ?? $d['attrs_offset_x_mm'], -15.0, 15.0, $d['attrs_offset_x_mm']),
            'attrs_offset_y_mm'    => $clampFloat($input['attrs_offset_y_mm'] ?? $d['attrs_offset_y_mm'], -15.0, 15.0, $d['attrs_offset_y_mm']),
            'mrp_offset_x_mm'      => $clampFloat($input['mrp_offset_x_mm'] ?? $d['mrp_offset_x_mm'], -15.0, 15.0, $d['mrp_offset_x_mm']),
            'mrp_offset_y_mm'      => $clampFloat($input['mrp_offset_y_mm'] ?? $d['mrp_offset_y_mm'], -15.0, 15.0, $d['mrp_offset_y_mm']),
            'discount_offset_x_mm' => $clampFloat($input['discount_offset_x_mm'] ?? $d['discount_offset_x_mm'], -15.0, 15.0, $d['discount_offset_x_mm']),
            'discount_offset_y_mm' => $clampFloat($input['discount_offset_y_mm'] ?? $d['discount_offset_y_mm'], -15.0, 15.0, $d['discount_offset_y_mm']),
        ];
    }

    /**
     * Save global sticker printer configuration to `settings` table (active version).
     */
    public static function saveConfig(array $input): array {
        return self::saveVersion(self::getActiveVersion(), $input);
    }

    /**
     * Reset active sticker printer configuration to 40x40mm (2-Up) defaults.
     */
    public static function resetConfig(): array {
        return self::resetVersion(self::getActiveVersion());
    }

    public static function normalizeVersionKey(?string $version): string {
        $v = strtolower(trim((string)$version));
        return preg_match('/^v[1-9]\d*$/', $v) === 1 ? $v : 'v1';
    }

    public static function getActiveVersion(): string {
        try {
            $val = DB::fetchValue(
                "SELECT setting_value FROM settings WHERE setting_group = ? AND setting_key = 'active_version'",
                [self::VERSIONS_GROUP]
            );
            return self::normalizeVersionKey(is_string($val) ? $val : 'v1');
        } catch (\Throwable $e) {
            return 'v1';
        }
    }

    public static function getVersionsMeta(): array {
        $defaultLabels = [
            'v1' => 'Version 1 (Roll Sticker)',
            'v2' => 'Version 2 (Finished Goods Sticker)',
        ];
        $activeVersion = 'v1';
        $stored = [];
        try {
            $rows = DB::fetchAll(
                "SELECT setting_key, setting_value FROM settings WHERE setting_group = ?",
                [self::VERSIONS_GROUP]
            );
            foreach ($rows as $row) {
                $stored[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
            }
            if (!empty($stored['active_version'])) {
                $activeVersion = self::normalizeVersionKey($stored['active_version']);
            }
        } catch (\Throwable $e) {
        }

        $discoveredKeys = [];
        foreach ($stored as $sKey => $_) {
            if (preg_match('/^(v[1-9]\d*)_(?:json|label)$/', (string)$sKey, $m)) {
                if (!in_array($m[1], $discoveredKeys, true)) {
                    $discoveredKeys[] = $m[1];
                }
            }
        }
        $versionKeys = !empty($discoveredKeys) ? $discoveredKeys : ['v1', 'v2'];
        usort($versionKeys, static fn(string $a, string $b): int => ((int)substr($a, 1)) <=> ((int)substr($b, 1)));
        if (!in_array($activeVersion, $versionKeys, true)) {
            $activeVersion = $versionKeys[0];
        }

        // Seed v1 from current flat sticker_printer config if v1_json doesn't exist yet
        $legacyFlatConfig = self::getConfig();
        $versions = [];
        foreach ($versionKeys as $vKey) {
            $labelKey = $vKey . '_label';
            $jsonKey = $vKey . '_json';
            $label = trim((string)($stored[$labelKey] ?? ''));
            if ($label === '') {
                $label = $defaultLabels[$vKey] ?? ('Version ' . substr($vKey, 1));
            }
            $decoded = !empty($stored[$jsonKey]) ? json_decode($stored[$jsonKey], true) : null;
            if (is_array($decoded)) {
                $cfg = self::normalize($decoded);
            } elseif ($vKey === 'v1') {
                $cfg = $legacyFlatConfig;
            } else {
                $cfg = self::defaults();
            }
            $versions[$vKey] = [
                'key'    => $vKey,
                'label'  => $label,
                'config' => $cfg,
                'saved'  => is_array($decoded),
            ];
        }

        return [
            'active_version' => $activeVersion,
            'versions'       => $versions,
        ];
    }

    public static function getVersionConfig(string $version): array {
        $vKey = self::normalizeVersionKey($version);
        $meta = self::getVersionsMeta();
        return $meta['versions'][$vKey]['config'] ?? self::defaults();
    }

    public static function saveVersion(string $version, array $input, ?string $label = null): array {
        $vKey = self::normalizeVersionKey($version);
        $cfg = self::normalize($input);
        $upsert = static function (string $group, string $key, string $val): void {
            DB::query(
                "INSERT INTO settings (setting_group, setting_key, setting_value)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                [$group, $key, $val]
            );
        };

        $upsert(self::VERSIONS_GROUP, $vKey . '_json', (string)json_encode($cfg));
        if ($label !== null && trim($label) !== '') {
            $upsert(self::VERSIONS_GROUP, $vKey . '_label', substr(trim($label), 0, 80));
        }

        if ($vKey === self::getActiveVersion()) {
            foreach ($cfg as $key => $val) {
                $upsert(self::SETTING_GROUP, $key, (string)$val);
            }
        }
        return $cfg;
    }

    public static function activateVersion(string $version): array {
        $vKey = self::normalizeVersionKey($version);
        $meta = self::getVersionsMeta();
        $cfg = $meta['versions'][$vKey]['config'] ?? self::defaults();
        $upsert = static function (string $group, string $key, string $val): void {
            DB::query(
                "INSERT INTO settings (setting_group, setting_key, setting_value)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                [$group, $key, $val]
            );
        };

        $upsert(self::VERSIONS_GROUP, 'active_version', $vKey);
        if (empty($meta['versions'][$vKey]['saved'])) {
            $upsert(self::VERSIONS_GROUP, $vKey . '_json', (string)json_encode($cfg));
        }
        foreach ($cfg as $key => $val) {
            $upsert(self::SETTING_GROUP, $key, (string)$val);
        }

        return [
            'version' => $vKey,
            'label'   => $meta['versions'][$vKey]['label'] ?? strtoupper($vKey),
            'config'  => $cfg,
        ];
    }

    public static function resetVersion(string $version): array {
        return self::saveVersion($version, self::defaults());
    }

    public static function addVersion(?string $label = null): array {
        $meta = self::getVersionsMeta();
        foreach ($meta['versions'] as $existingKey => $existingData) {
            if (empty($existingData['saved'])) {
                self::saveVersion($existingKey, $existingData['config'], $existingData['label']);
            }
        }
        $maxNum = 2;
        foreach (array_keys($meta['versions']) as $existingKey) {
            $num = (int)substr($existingKey, 1);
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
        $newKey = 'v' . ($maxNum + 1);
        $cleanLabel = trim((string)$label);
        if ($cleanLabel === '') {
            $cleanLabel = 'Version ' . ($maxNum + 1);
        }
        $cfg = self::saveVersion($newKey, self::defaults(), $cleanLabel);
        return [
            'version' => $newKey,
            'label'   => $cleanLabel,
            'config'  => $cfg,
        ];
    }

    public static function deleteVersion(string $version): void {
        $vKey = self::normalizeVersionKey($version);
        $meta = self::getVersionsMeta();
        $keys = array_keys($meta['versions']);
        if (count($keys) <= 1) {
            throw new \InvalidArgumentException('At least one sticker configuration version must remain.');
        }
        // Ensure remaining versions are persisted before deleting so defaults aren't re-seeded
        foreach ($meta['versions'] as $existingKey => $existingData) {
            if ($existingKey !== $vKey && empty($existingData['saved'])) {
                self::saveVersion($existingKey, $existingData['config'], $existingData['label']);
            }
        }
        if ($meta['active_version'] === $vKey) {
            $fallbackKey = null;
            foreach ($keys as $k) {
                if ($k !== $vKey) {
                    $fallbackKey = $k;
                    break;
                }
            }
            if ($fallbackKey !== null) {
                self::activateVersion($fallbackKey);
            }
        }
        DB::query(
            "DELETE FROM settings WHERE setting_group = ? AND setting_key IN (?, ?)",
            [self::VERSIONS_GROUP, $vKey . '_json', $vKey . '_label']
        );
    }

    /**
     * Compute exact physical @page width & height in mm for roll/sheet printing.
     */
    public static function getComputedPageDimensions(array $cfg): array {
        $cols = max(1, (int)$cfg['columns_per_row']);
        $rowContentWidth = ($cols * (float)$cfg['sticker_width_mm']) + (($cols - 1) * (float)$cfg['horizontal_gap_mm']);
        $rollWidth = round($rowContentWidth + (float)$cfg['page_margin_left_mm'] + (float)$cfg['page_margin_right_mm'], 2);
        $rollHeight = round((float)$cfg['sticker_height_mm'] + (float)$cfg['page_margin_top_mm'] + (float)$cfg['page_margin_bottom_mm'], 2);

        $pageSizeMode = $cfg['page_size_mode'] ?? 'driver';
        $cssPageSize = '';
        if ($cfg['paper_mode'] === 'a4' || $pageSizeMode === 'a4') {
            $cssPageSize = 'A4 portrait';
        } elseif ($pageSizeMode === 'custom_mm') {
            $cssPageSize = $rollWidth . 'mm ' . $rollHeight . 'mm';
        }

        return [
            'row_content_width_mm' => round($rowContentWidth, 2),
            'roll_page_width_mm'   => $rollWidth,
            'roll_page_height_mm'  => $rollHeight,
            'css_page_size'        => $cssPageSize,
        ];
    }
}
