<?php
// app/services/AuditLog.php

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

class AuditLog {
    private static bool $schemaEnsured = false;
    private static bool $loggedInCurrentRequest = false;

    public static function ensureSchema(): void {
        if (self::$schemaEnsured || \App\Core\SchemaGuard::isReady('audit_log_schema')) {
            self::$schemaEnsured = true;
            return;
        }
        try {
            $cols = array_column(DB::fetchAll("DESCRIBE audit_log"), 'Field');
            if (!in_array('module_code', $cols, true)) {
                DB::query("ALTER TABLE audit_log ADD COLUMN module_code VARCHAR(60) NULL AFTER new_json");
            }
            if (!in_array('route', $cols, true)) {
                DB::query("ALTER TABLE audit_log ADD COLUMN route VARCHAR(255) NULL AFTER module_code");
            }
            if (!in_array('user_agent', $cols, true)) {
                DB::query("ALTER TABLE audit_log ADD COLUMN user_agent VARCHAR(255) NULL AFTER route");
            }
            DB::query(
                "INSERT INTO modules (code, name, icon, sort_order, group_name, is_super_admin_only)
                 VALUES ('audit_logs', 'Audit Logs', 'bi-journal-text', 82, 'Administration', 0)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), icon = VALUES(icon), sort_order = VALUES(sort_order), group_name = VALUES(group_name)"
            );
            self::$schemaEnsured = true;
            \App\Core\SchemaGuard::markReady('audit_log_schema');
        } catch (\Throwable $e) {
            // Silently handled
        }
    }

    public static function hasLoggedInCurrentRequest(): bool {
        return self::$loggedInCurrentRequest;
    }

    private static function requestContext(): array {
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        if (($qPos = strpos($uri, '?')) !== false) {
            $uri = substr($uri, 0, $qPos);
        }
        $ua = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        return [
            'route'      => $uri !== '' ? substr($uri, 0, 255) : null,
            'user_agent' => $ua !== '' ? substr($ua, 0, 255) : null,
        ];
    }

    private static function inferModuleFromRoute(?string $route): ?string {
        if (!$route) {
            return null;
        }
        if (preg_match('#^/(?:m|production|admin|warehouse)/([a-z0-9_-]+)#i', $route, $m)) {
            return strtolower(str_replace('-', '_', $m[1]));
        }
        return null;
    }

    /**
     * Fallback tracer for state-changing POST requests that didn't explicitly call AuditLog.
     */
    public static function logRequestAction(?string $moduleCode, string $uri): void {
        if (self::$loggedInCurrentRequest || !Auth::check()) {
            return;
        }
        $lowerUri = strtolower($uri);
        $action = 'ACTION';
        if (str_contains($lowerUri, 'delete') || str_contains($lowerUri, 'remove')) {
            $action = 'DELETE';
        } elseif (str_contains($lowerUri, 'cancel') || str_contains($lowerUri, 'void')) {
            $action = 'CANCEL';
        } elseif (str_contains($lowerUri, 'update') || str_contains($lowerUri, 'edit')) {
            $action = 'UPDATE';
        } elseif (str_contains($lowerUri, 'store') || str_contains($lowerUri, 'create') || str_contains($lowerUri, 'add')) {
            $action = 'CREATE';
        } elseif (str_contains($lowerUri, 'approve') || str_contains($lowerUri, 'complete')) {
            $action = 'APPROVE';
        } elseif (str_contains($lowerUri, 'switch-concern')) {
            $action = 'CONCERN_SWITCH';
        }

        $sanitizedPost = [];
        foreach ($_POST as $k => $v) {
            $lk = strtolower((string)$k);
            if (in_array($lk, ['csrf_token', 'password', 'password_hash', 'confirm_password', 'token'], true)) {
                continue;
            }
            if (is_scalar($v)) {
                $str = trim((string)$v);
                if ($str !== '') {
                    $sanitizedPost[$k] = mb_strlen($str) > 200 ? mb_substr($str, 0, 200) . '...' : $str;
                }
            } elseif (is_array($v)) {
                $sanitizedPost[$k] = '[' . count($v) . ' items]';
            }
            if (count($sanitizedPost) >= 15) {
                break;
            }
        }

        $rowId = !empty($_POST['id']) && is_numeric($_POST['id']) ? (int)$_POST['id'] : null;
        $tableName = $moduleCode ?: (self::inferModuleFromRoute($uri) ?: 'system');
        self::record(
            Auth::concernId(),
            $tableName,
            $rowId,
            $action,
            null,
            !empty($sanitizedPost) ? $sanitizedPost : ['route' => $uri],
            null,
            Auth::id(),
            $moduleCode
        );
    }

    /**
     * Standard audit logger
     */
    public static function log(string $action, string $table, $rowId = null, $oldData = null, $newData = null): void {
        try {
            self::write($action, $table, $rowId, $oldData, $newData);
        } catch (\Throwable $e) {
            // Silently handle audit log errors to avoid blocking primary business operations
            error_log("AuditLog error: " . $e->getMessage());
        }
    }

    public static function logOrThrow(string $action, string $table, $rowId = null, $oldData = null, $newData = null): void {
        self::write($action, $table, $rowId, $oldData, $newData);
    }

    private static function write(string $action, string $table, $rowId, $oldData, $newData, ?string $moduleCode = null): void {
        self::ensureSchema();
        $cid = Auth::concernId();
        $uid = Auth::id();
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $ctx = self::requestContext();
        $mod = $moduleCode ?: self::inferModuleFromRoute($ctx['route']);

        $oldJson = $oldData !== null ? json_encode($oldData, JSON_UNESCAPED_UNICODE) : null;
        $newJson = $newData !== null ? json_encode($newData, JSON_UNESCAPED_UNICODE) : null;

        $sql = "INSERT INTO audit_log (concern_id, user_id, action, table_name, row_id, old_json, new_json, module_code, route, user_agent, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        DB::query($sql, [$cid, $uid, $action, $table, $rowId, $oldJson, $newJson, $mod, $ctx['route'], $ctx['user_agent'], $ip]);
        self::$loggedInCurrentRequest = true;
    }

    /**
     * Overloaded / explicit audit recorder helper
     */
    public static function record(
        ?int $concernId = null,
        string $table = '',
        $rowId = null,
        string $action = 'CREATE',
        $oldData = null,
        $newData = null,
        ?string $notes = null,
        ?int $userId = null,
        ?string $moduleCode = null
    ): void {
        try {
            self::ensureSchema();
            $cid = $concernId ?? Auth::concernId();
            $uid = $userId ?? Auth::id();
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $ctx = self::requestContext();
            $mod = $moduleCode ?: self::inferModuleFromRoute($ctx['route']);

            $oldJson = $oldData !== null ? json_encode($oldData, JSON_UNESCAPED_UNICODE) : null;
            $newJson = $newData !== null ? json_encode($newData, JSON_UNESCAPED_UNICODE) : null;

            $sql = "INSERT INTO audit_log (concern_id, user_id, action, table_name, row_id, old_json, new_json, module_code, route, user_agent, ip_address) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            DB::query($sql, [$cid, $uid, $action, $table, $rowId, $oldJson, $newJson, $mod, $ctx['route'], $ctx['user_agent'], $ip]);
            self::$loggedInCurrentRequest = true;
        } catch (\Throwable $e) {
            error_log("AuditLog record error: " . $e->getMessage());
        }
    }
}
