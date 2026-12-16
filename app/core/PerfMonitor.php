<?php
// app/core/PerfMonitor.php - Lightweight configurable request & SQL performance logger

declare(strict_types=1);

namespace App\Core;

class PerfMonitor {
    private static bool $initialized = false;
    private static bool $enabled = true;
    private static float $slowRequestMs = 500.0;
    private static float $slowQueryMs = 100.0;
    private static bool $logAll = false;
    private static float $requestStart = 0.0;
    private static string $method = 'CLI';
    private static string $route = '/';
    private static int $queryCount = 0;
    private static float $totalSqlMs = 0.0;
    private static float $slowestSqlMs = 0.0;
    private static string $slowestSqlPreview = '';

    public static function startRequest(string $method = 'GET', string $uri = '/'): void {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;
        self::$requestStart = microtime(true);
        self::$method = strtoupper($method);
        $path = (string)strtok($uri, '?');
        self::$route = $path !== '' ? $path : '/';

        $enabledEnv = Env::get('PERF_LOG_ENABLED', '1');
        self::$enabled = filter_var($enabledEnv, FILTER_VALIDATE_BOOLEAN);
        self::$logAll = filter_var(Env::get('PERF_LOG_ALL', '0'), FILTER_VALIDATE_BOOLEAN);
        self::$slowRequestMs = max(10.0, (float)Env::get('PERF_SLOW_REQUEST_MS', '500'));
        self::$slowQueryMs = max(5.0, (float)Env::get('PERF_SLOW_QUERY_MS', '100'));

        if (self::$enabled && php_sapi_name() !== 'cli') {
            register_shutdown_function([self::class, 'finishRequest']);
        }
    }

    public static function recordQuery(string $sql, float $durationMs): void {
        self::$queryCount++;
        self::$totalSqlMs += $durationMs;
        if ($durationMs > self::$slowestSqlMs) {
            self::$slowestSqlMs = $durationMs;
            $compact = preg_replace('/\s+/', ' ', trim($sql));
            self::$slowestSqlPreview = substr((string)$compact, 0, 160);
        }
    }

    public static function stats(): array {
        $elapsedMs = self::$requestStart > 0 ? (microtime(true) - self::$requestStart) * 1000.0 : 0.0;
        return [
            'method' => self::$method,
            'route' => self::$route,
            'total_ms' => round($elapsedMs, 2),
            'sql_count' => self::$queryCount,
            'sql_ms' => round(self::$totalSqlMs, 2),
            'slowest_sql_ms' => round(self::$slowestSqlMs, 2),
            'peak_mem_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
        ];
    }

    public static function finishRequest(): void {
        if (!self::$enabled || self::$requestStart <= 0) {
            return;
        }
        try {
            $stats = self::stats();
            $isSlowReq = $stats['total_ms'] >= self::$slowRequestMs;
            $isSlowSql = $stats['slowest_sql_ms'] >= self::$slowQueryMs;
            if (!self::$logAll && !$isSlowReq && !$isSlowSql) {
                return;
            }

            $status = http_response_code() ?: 200;
            $logDir = dirname(__DIR__, 2) . '/storage/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0775, true);
            }
            $logFile = $logDir . '/perf.log';
            if (is_file($logFile) && @filesize($logFile) > 5 * 1024 * 1024) {
                @rename($logFile, $logDir . '/perf.' . date('Ymd_His') . '.log');
            }
            $line = sprintf(
                "[%s] %s %s status=%d total_ms=%.2f sql_count=%d sql_ms=%.2f slowest_sql_ms=%.2f peak_mem_mb=%.2f%s\n",
                date('Y-m-d H:i:s'),
                $stats['method'],
                $stats['route'],
                $status,
                $stats['total_ms'],
                $stats['sql_count'],
                $stats['sql_ms'],
                $stats['slowest_sql_ms'],
                $stats['peak_mem_mb'],
                $isSlowSql && self::$slowestSqlPreview !== '' ? ' slowest_sql="' . self::$slowestSqlPreview . '"' : ''
            );
            @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // Never break application requests on logging errors
        }
    }
}
