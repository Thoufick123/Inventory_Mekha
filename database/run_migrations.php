<?php
// database/run_migrations.php - Idempotent CLI migration runner for database/migrations/*_up.sql

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\DB;

$migrationsDir = __DIR__ . '/migrations';
if (!is_dir($migrationsDir)) {
    fwrite(STDOUT, "No migrations directory found.\n");
    exit(0);
}

$files = glob($migrationsDir . '/*_up.sql') ?: [];
sort($files, SORT_STRING);

$applied = 0;
foreach ($files as $file) {
    $name = basename($file);
    $sql = file_get_contents($file);
    if ($sql === false || trim($sql) === '') {
        continue;
    }

    // Split statements cleanly by semicolon at end of line
    $lines = preg_split('/\R/', $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $clean[] = $line;
    }
    $body = implode("\n", $clean);
    $statements = array_filter(array_map('trim', explode(";\n", $body)), static fn(string $s): bool => $s !== '');

    foreach ($statements as $stmt) {
        $stmt = rtrim($stmt, "; \t\r\n");
        if ($stmt === '') {
            continue;
        }
        DB::query($stmt);
    }
    $applied++;
    fwrite(STDOUT, "Applied: {$name}\n");
}

fwrite(STDOUT, "Total migration files processed: {$applied}\n");
