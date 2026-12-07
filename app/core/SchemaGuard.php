<?php
// app/core/SchemaGuard.php - Persistent per-schema-version DDL guard to avoid per-request DDL

declare(strict_types=1);

namespace App\Core;

class SchemaGuard {
    private static ?array $state = null;
    private static ?string $fingerprint = null;

    private static function cacheFile(): string {
        return dirname(__DIR__, 2) . '/storage/cache/schema_ready.php';
    }

    private static function currentFingerprint(): string {
        if (self::$fingerprint !== null) {
            return self::$fingerprint;
        }
        $root = dirname(__DIR__, 2);
        $schemaPath = $root . '/database/schema.sql';
        $migratePath = $root . '/database/migrate_all_tables.php';
        $parts = [
            (string)Env::get('DB_HOST', '127.0.0.1'),
            (string)Env::get('DB_DATABASE', 'invento_db'),
            is_file($schemaPath) ? ((string)filemtime($schemaPath) . ':' . (string)filesize($schemaPath)) : '0',
            is_file($migratePath) ? ((string)filemtime($migratePath) . ':' . (string)filesize($migratePath)) : '0',
        ];
        self::$fingerprint = md5(implode('|', $parts));
        return self::$fingerprint;
    }

    private static function load(): array {
        $fp = self::currentFingerprint();
        if (self::$state !== null && (self::$state['_fp'] ?? '') === $fp) {
            return self::$state;
        }

        $file = self::cacheFile();
        if (is_file($file)) {
            $loaded = @include $file;
            if (is_array($loaded) && ($loaded['_fp'] ?? '') === $fp && is_array($loaded['keys'] ?? null)) {
                self::$state = $loaded;
                return self::$state;
            }
        }

        self::$state = ['_fp' => $fp, 'keys' => []];
        return self::$state;
    }

    private static function persist(): void {
        if (self::$state === null) {
            return;
        }
        $file = self::cacheFile();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }
        $export = "<?php\nreturn " . var_export(self::$state, true) . ";\n";
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $export, LOCK_EX) !== false) {
            @rename($tmp, $file);
        }
    }

    public static function isReady(string $key): bool {
        $state = self::load();
        return !empty($state['keys'][$key]);
    }

    public static function markReady(string $key): void {
        $state = self::load();
        if (!empty($state['keys'][$key])) {
            return;
        }
        $state['keys'][$key] = true;
        self::$state = $state;
        self::persist();
    }

    public static function reset(?string $key = null): void {
        if ($key === null) {
            self::$state = null;
            $file = self::cacheFile();
            if (is_file($file)) {
                @unlink($file);
            }
            return;
        }
        $state = self::load();
        unset($state['keys'][$key]);
        self::$state = $state;
        self::persist();
    }
}
