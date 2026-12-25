<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

class SettingsService
{
    private static bool $tableEnsured = false;
    private static ?array $cache = null;

    public static function ensureTable(): void
    {
        if (self::$tableEnsured || \App\Core\SchemaGuard::isReady('settings')) {
            self::$tableEnsured = true;
            return;
        }
        try {
            DB::query(
                "CREATE TABLE IF NOT EXISTS `settings` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `setting_group` varchar(50) NOT NULL,
                    `setting_key` varchar(100) NOT NULL,
                    `setting_value` longtext DEFAULT NULL,
                    `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uk_settings_group_key` (`setting_group`,`setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            self::$tableEnsured = true;
            \App\Core\SchemaGuard::markReady('settings');
        } catch (\Throwable $e) {
            // Silently ignore when DB is unavailable during static checks
        }
    }

    public static function defaults(): array
    {
        return [
            'general' => [
                'app_name'             => 'GRM Inventory',
                'app_subtitle'         => 'MULTI-CONCERN ERP',
                'currency_symbol'      => '₹',
                'date_format'          => 'd/m/y',
                'receipt_footer'       => 'Thank you for shopping with us!',
                'exchange_window_days' => '7',
            ],
            'pos' => [
                'require_open_shift' => '1',
                'net_round_mode'     => 'ceil',
                'default_gst_type'   => 'both',
                'default_gst_mode'   => 'include',
                'thermal_width_mm'   => '80',
                'thermal_bold'       => '1',
                'business_year_start_month' => '4',
                'bill_format_counter'       => '{CONCERN}-{FY}-{NO}',
                'bill_format_online'        => '{CONCERN}-ONL-{FY}-{NO}',
                'bill_no_padding'           => '2',
                'receipt_show_customer'      => '1',
                'receipt_show_invoice_meta'  => '1',
                'receipt_show_payment'        => '1',
                'receipt_show_mrp'            => '1',
                'receipt_show_selling'        => '1',
                'receipt_show_gst'            => '1',
                'receipt_show_quantity'       => '1',
                'receipt_show_discounts'      => '1',
                'receipt_show_tax_breakdown'  => '1',
                'receipt_show_shipping'       => '1',
                'receipt_show_balance'        => '1',
                'receipt_show_footer'         => '1',
            ],
            'theme' => [
                'preset'         => 'default',
                'primary'        => '#2563eb',
                'primary_hover'  => '#1d4ed8',
                'sidebar_bg'     => '#0f172a',
                'sidebar_hover'  => '#1e293b',
                'sidebar_active' => '#2563eb',
                'page_bg'        => '#f8fafc',
            ],
        ];
    }

    public static function presets(): array
    {
        return [
            'default' => [
                'label'          => 'Classic Blue',
                'primary'        => '#2563eb',
                'primary_hover'  => '#1d4ed8',
                'sidebar_bg'     => '#0f172a',
                'sidebar_hover'  => '#1e293b',
                'sidebar_active' => '#2563eb',
                'page_bg'        => '#f8fafc',
            ],
            'royal_maroon' => [
                'label'          => 'Royal Maroon',
                'primary'        => '#881337',
                'primary_hover'  => '#6b0f2b',
                'sidebar_bg'     => '#1f1016',
                'sidebar_hover'  => '#351b25',
                'sidebar_active' => '#9f1239',
                'page_bg'        => '#fdf8f9',
            ],
            'emerald_forest' => [
                'label'          => 'Emerald Forest',
                'primary'        => '#059669',
                'primary_hover'  => '#047857',
                'sidebar_bg'     => '#062019',
                'sidebar_hover'  => '#0d3328',
                'sidebar_active' => '#059669',
                'page_bg'        => '#f4fbf8',
            ],
            'indigo_slate' => [
                'label'          => 'Deep Indigo',
                'primary'        => '#4f46e5',
                'primary_hover'  => '#4338ca',
                'sidebar_bg'     => '#13112c',
                'sidebar_hover'  => '#221f4a',
                'sidebar_active' => '#4f46e5',
                'page_bg'        => '#f7f7fc',
            ],
            'amber_charcoal' => [
                'label'          => 'Amber Charcoal',
                'primary'        => '#d97706',
                'primary_hover'  => '#b45309',
                'sidebar_bg'     => '#18181b',
                'sidebar_hover'  => '#27272a',
                'sidebar_active' => '#d97706',
                'page_bg'        => '#fafaf9',
            ],
        ];
    }

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $data = self::defaults();
        self::ensureTable();
        try {
            $rows = DB::fetchAll("SELECT setting_group, setting_key, setting_value FROM settings");
            foreach ($rows as $row) {
                $g = (string)$row['setting_group'];
                $k = (string)$row['setting_key'];
                if (!isset($data[$g])) {
                    $data[$g] = [];
                }
                $data[$g][$k] = (string)($row['setting_value'] ?? '');
            }
        } catch (\Throwable $e) {
            // Return defaults if table not readable
        }
        self::$cache = $data;
        return $data;
    }

    public static function getGroup(string $group): array
    {
        $all = self::all();
        return $all[$group] ?? [];
    }

    public static function get(string $group, string $key, ?string $default = null): ?string
    {
        $grp = self::getGroup($group);
        return array_key_exists($key, $grp) ? $grp[$key] : $default;
    }

    public static function setMany(string $group, array $values): void
    {
        if (empty($values)) {
            return;
        }
        self::ensureTable();
        foreach ($values as $key => $val) {
            DB::query(
                "INSERT INTO settings (setting_group, setting_key, setting_value)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                [$group, (string)$key, $val === null ? null : (string)$val]
            );
        }
        self::$cache = null;
    }

    public static function set(string $group, string $key, ?string $value): void
    {
        self::setMany($group, [$key => $value]);
    }

    public static function saveGroup(string $group, array $input): void
    {
        $defaults = self::defaults();
        if (!isset($defaults[$group])) {
            throw new \InvalidArgumentException('Invalid settings group.');
        }
        self::ensureTable();

        $values = [];
        if ($group === 'general') {
            $appName = trim((string)($input['app_name'] ?? ''));
            $values['app_name'] = $appName !== '' ? substr($appName, 0, 80) : $defaults['general']['app_name'];
            $values['app_subtitle'] = substr(trim((string)($input['app_subtitle'] ?? $defaults['general']['app_subtitle'])), 0, 80);
            $values['currency_symbol'] = substr(trim((string)($input['currency_symbol'] ?? '₹')) ?: '₹', 0, 10);
            $dateFormat = trim((string)($input['date_format'] ?? 'd/m/y'));
            $values['date_format'] = in_array($dateFormat, ['d/m/y', 'd-m-Y', 'Y-m-d', 'd M Y'], true) ? $dateFormat : 'd/m/y';
            $values['receipt_footer'] = substr(trim((string)($input['receipt_footer'] ?? '')), 0, 250);
            $values['exchange_window_days'] = (string)max(0, min(365, (int)($input['exchange_window_days'] ?? 7)));
        } elseif ($group === 'pos') {
            $values['require_open_shift'] = !empty($input['require_open_shift']) ? '1' : '0';
            $roundMode = trim((string)($input['net_round_mode'] ?? 'ceil'));
            $values['net_round_mode'] = in_array($roundMode, ['ceil', 'round', 'exact'], true) ? $roundMode : 'ceil';
            $gstType = trim((string)($input['default_gst_type'] ?? 'both'));
            $values['default_gst_type'] = in_array($gstType, ['both', 'igst', 'exempt'], true) ? $gstType : 'both';
            $gstMode = trim((string)($input['default_gst_mode'] ?? 'include'));
            $values['default_gst_mode'] = in_array($gstMode, ['exclude', 'include'], true) ? $gstMode : 'include';
            $width = (string)($input['thermal_width_mm'] ?? '80');
            $values['thermal_width_mm'] = in_array($width, ['80', '58'], true) ? $width : '80';
            $values['thermal_bold'] = !empty($input['thermal_bold']) ? '1' : '0';
            $fyMonth = max(1, min(12, (int)($input['business_year_start_month'] ?? 4)));
            $values['business_year_start_month'] = (string)$fyMonth;
            $pad = max(1, min(6, (int)($input['bill_no_padding'] ?? 2)));
            $values['bill_no_padding'] = (string)$pad;
            $fmtCounter = trim((string)($input['bill_format_counter'] ?? '{CONCERN}-{FY}-{NO}'));
            $fmtCounter = $fmtCounter !== '' ? substr($fmtCounter, 0, 50) : '{CONCERN}-{FY}-{NO}';
            if (!str_contains($fmtCounter, '{NO}')) {
                $fmtCounter = rtrim($fmtCounter, '-') . '-{NO}';
            }
            $values['bill_format_counter'] = $fmtCounter;
            $fmtOnline = trim((string)($input['bill_format_online'] ?? '{CONCERN}-ONL-{FY}-{NO}'));
            $fmtOnline = $fmtOnline !== '' ? substr($fmtOnline, 0, 50) : '{CONCERN}-ONL-{FY}-{NO}';
            if (!str_contains($fmtOnline, '{NO}')) {
                $fmtOnline = rtrim($fmtOnline, '-') . '-{NO}';
            }
            $values['bill_format_online'] = $fmtOnline;
            foreach ([
                'receipt_show_customer',
                'receipt_show_invoice_meta',
                'receipt_show_payment',
                'receipt_show_mrp',
                'receipt_show_selling',
                'receipt_show_gst',
                'receipt_show_quantity',
                'receipt_show_discounts',
                'receipt_show_tax_breakdown',
                'receipt_show_shipping',
                'receipt_show_balance',
                'receipt_show_footer',
            ] as $receiptOption) {
                $values[$receiptOption] = !empty($input[$receiptOption]) ? '1' : '0';
            }
        } elseif ($group === 'theme') {
            $presets = self::presets();
            $preset = trim((string)($input['preset'] ?? 'custom'));
            $values['preset'] = (isset($presets[$preset]) || $preset === 'custom') ? $preset : 'custom';
            foreach (['primary', 'primary_hover', 'sidebar_bg', 'sidebar_hover', 'sidebar_active', 'page_bg'] as $colorKey) {
                $rawColor = trim((string)($input[$colorKey] ?? $defaults['theme'][$colorKey]));
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $rawColor)) {
                    throw new \InvalidArgumentException("Invalid hex color for {$colorKey}.");
                }
                $values[$colorKey] = strtolower($rawColor);
            }
        }

        self::setMany($group, $values);
    }
}
