<?php

namespace App\Services;

use App\Core\DB;

class SettingsService
{
    private static bool $schemaEnsured = false;

    public static function ensureSchema(): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        DB::query("CREATE TABLE IF NOT EXISTS `settings` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `setting_group` VARCHAR(50) NOT NULL,
            `setting_key` VARCHAR(100) NOT NULL,
            `setting_value` LONGTEXT NULL,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_settings_group_key` (`setting_group`, `setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        self::$schemaEnsured = true;
    }

    public static function getGroup(string $group): array
    {
        self::ensureSchema();
        $rows = DB::fetchAll(
            "SELECT setting_key, setting_value FROM settings WHERE setting_group = ?",
            [$group]
        );

        $settings = [];
        foreach ($rows as $row) {
            $settings[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
        }
        return $settings;
    }

    public static function setMany(string $group, array $settings): void
    {
        self::ensureSchema();
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                "INSERT INTO settings (setting_group, setting_key, setting_value)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
            );
            foreach ($settings as $key => $value) {
                if (!preg_match('/^[a-z][a-z0-9_]{0,99}$/', (string)$key)) {
                    throw new \InvalidArgumentException('Invalid settings key.');
                }
                $statement->execute([$group, $key, (string)$value]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
