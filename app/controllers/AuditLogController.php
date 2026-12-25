<?php
// app/controllers/AuditLogController.php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\ModuleGuard;
use App\Services\AuditLog;
use App\Services\ExportService;

class AuditLogController extends Controller
{
    public function index(): void
    {
        ModuleGuard::enforce('audit_logs', 'view');
        AuditLog::ensureSchema();

        $cid = Auth::concernId();
        $isSuperAdmin = Auth::isSuperAdmin();

        $search = trim((string)($_GET['search'] ?? ($_GET['q'] ?? '')));
        $actionFilter = trim((string)($_GET['action'] ?? ''));
        $userIdFilter = (int)($_GET['user_id'] ?? 0);
        $fromDate = trim((string)($_GET['from_date'] ?? ''));
        $toDate = trim((string)($_GET['to_date'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 50;
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];
        $this->applyConcernScope($where, $params, $cid, $isSuperAdmin);
        $this->applyFilters($where, $params, $search, $actionFilter, $userIdFilter, $fromDate, $toDate);

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $totalRows = (int)DB::fetchValue(
            "SELECT COUNT(*)
             FROM audit_log al
             LEFT JOIN users u ON al.user_id = u.id
             LEFT JOIN concerns con ON al.concern_id = con.id
             {$whereSql}",
            $params
        );
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
            $offset = ($page - 1) * $perPage;
        }

        $logs = DB::fetchAll(
            "SELECT al.id, al.concern_id, al.user_id, al.action, al.table_name, al.row_id,
                    al.old_json, al.new_json, al.module_code, al.route, al.user_agent,
                    al.ip_address, al.created_at,
                    u.name AS user_name, u.email AS user_email, r.name AS role_name,
                    con.name AS concern_name, con.code AS concern_code
             FROM (
                 SELECT al.id
                 FROM audit_log al
                 LEFT JOIN users u ON al.user_id = u.id
                 LEFT JOIN concerns con ON al.concern_id = con.id
                 {$whereSql}
                 ORDER BY al.id DESC
                 LIMIT {$perPage} OFFSET {$offset}
             ) page_al
             JOIN audit_log al ON al.id = page_al.id
             LEFT JOIN users u ON al.user_id = u.id
             LEFT JOIN roles r ON u.role_id = r.id
             LEFT JOIN concerns con ON al.concern_id = con.id
             ORDER BY al.id DESC",
            $params
        );

        // KPI stats scoped strictly to current concern
        $kpiWhere = [];
        $kpiParams = [];
        $this->applyConcernScope($kpiWhere, $kpiParams, $cid, $isSuperAdmin);
        $kpiWhereSql = !empty($kpiWhere) ? 'WHERE ' . implode(' AND ', $kpiWhere) : '';

        $stats = DB::fetch(
            "SELECT COUNT(*) AS total_logs,
                    SUM(CASE WHEN al.action IN ('LOGIN','LOGOUT','LOGIN_FAILED','CONCERN_SWITCH') THEN 1 ELSE 0 END) AS access_events,
                    SUM(CASE WHEN al.created_at >= CURDATE() AND al.created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY) THEN 1 ELSE 0 END) AS today_actions,
                    COUNT(DISTINCT al.user_id) AS active_users
             FROM audit_log al
             {$kpiWhereSql}",
            $kpiParams
        ) ?: ['total_logs' => 0, 'access_events' => 0, 'today_actions' => 0, 'active_users' => 0];

        $actions = DB::fetchAll(
            "SELECT DISTINCT al.action
             FROM audit_log al
             {$kpiWhereSql}
             ORDER BY al.action ASC",
            $kpiParams
        );

        $staffUsersSql = $cid
            ? "SELECT DISTINCT u.id, u.name, u.email
               FROM users u
               LEFT JOIN user_concerns uc ON uc.user_id = u.id
               WHERE u.concern_id = ? OR uc.concern_id = ?
               ORDER BY u.name ASC"
            : "SELECT id, name, email FROM users ORDER BY name ASC";
        $staffUsers = DB::fetchAll($staffUsersSql, $cid ? [$cid, $cid] : []);

        $this->render('concern/audit_logs', [
            'pageTitle'     => 'Audit Logs & Activity Trail',
            'currentModule' => 'audit_logs',
            'logs'          => $logs,
            'stats'         => $stats,
            'actions'       => array_column($actions, 'action'),
            'staffUsers'    => $staffUsers,
            'filters'       => [
                'search'    => $search,
                'action'    => $actionFilter,
                'user_id'   => $userIdFilter,
                'from_date' => $fromDate,
                'to_date'   => $toDate,
            ],
            'pagination'    => [
                'page'        => $page,
                'total_pages' => $totalPages,
                'total_rows'  => $totalRows,
                'per_page'    => $perPage,
            ],
        ]);
    }

    public function export(): void
    {
        ModuleGuard::enforce('audit_logs', 'view');
        AuditLog::ensureSchema();

        $cid = Auth::exportConcernId();
        $isSuperAdmin = Auth::isSuperAdmin();
        $format = strtolower(trim((string)($_GET['format'] ?? 'excel')));
        $period = is_scalar($_GET['period'] ?? null) ? (string)$_GET['period'] : 'all';
        $singleDate = is_scalar($_GET['single_date'] ?? null) ? (string)$_GET['single_date'] : null;
        $fromDate = is_scalar($_GET['from_date'] ?? null) ? (string)$_GET['from_date'] : null;
        $toDate = is_scalar($_GET['to_date'] ?? null) ? (string)$_GET['to_date'] : null;
        $dateScope = ExportService::resolveDateRange($period, $singleDate, $fromDate, $toDate);

        $search = trim((string)($_GET['search'] ?? ($_GET['q'] ?? '')));
        $actionFilter = trim((string)($_GET['action'] ?? ''));
        $userIdFilter = (int)($_GET['user_id'] ?? 0);

        $where = [];
        $params = [];
        $this->applyConcernScope($where, $params, $cid, $isSuperAdmin);
        $this->applyFilters(
            $where,
            $params,
            $search,
            $actionFilter,
            $userIdFilter,
            $dateScope['start_date'] ?: '',
            $dateScope['end_date'] ?: ''
        );

        $whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $logs = DB::fetchAll(
            "SELECT al.*,
                    u.name AS user_name, u.email AS user_email, r.name AS role_name,
                    con.name AS concern_name
             FROM audit_log al
             LEFT JOIN users u ON al.user_id = u.id
             LEFT JOIN roles r ON u.role_id = r.id
             LEFT JOIN concerns con ON al.concern_id = con.id
             {$whereSql}
             ORDER BY al.id DESC
             LIMIT 5000",
            $params
        );

        $headers = [
            'Log ID', 'Date & Time', 'Staff / User', 'Role', 'Action',
            'Module / Table', 'Concern'
        ];

        $rows = [];
        foreach ($logs as $log) {
            $concernLabel = trim((string)($log['concern_name'] ?? ''));
            if ($concernLabel === '' && ($log['table_name'] ?? '') === 'concerns') {
                $payload = json_decode((string)($log['new_json'] ?: $log['old_json']), true);
                if (is_array($payload) && !empty($payload['name'])) {
                    $concernLabel = (string)$payload['name'];
                }
            }
            $rows[] = [
                '#' . $log['id'],
                date('d M Y, h:i:s A', strtotime((string)$log['created_at'])),
                $log['user_name'] ?: 'Guest / System',
                $log['role_name'] ?: '-',
                strtoupper((string)$log['action']),
                $log['module_code'] ?: $log['table_name'],
                $concernLabel !== '' ? $concernLabel : 'All Concerns',
            ];
        }

        $metadata = [
            'Report Title'  => 'System Audit Logs & Access Trail',
            'Scope / Period'=> $dateScope['label'],
            'Concern Scope' => $cid ? 'Concern #' . $cid : 'All Concerns',
            'Total Records' => count($rows),
        ];

        $filename = 'audit_logs_' . date('Ymd_His');
        if ($format === 'pdf') {
            ExportService::renderPdfView('Audit Logs Report', $metadata, $headers, $rows);
        } elseif ($format === 'csv') {
            ExportService::downloadCsv($filename, $headers, $rows);
        } else {
            ExportService::downloadExcel($filename, 'Audit Logs Report', $metadata, $headers, $rows);
        }
    }

    private function applyConcernScope(array &$where, array &$params, ?int $cid, bool $isSuperAdmin): void
    {
        if ($cid !== null && $cid > 0) {
            $where[] = 'al.concern_id = ?';
            $params[] = $cid;
        } elseif (!$isSuperAdmin) {
            // Non-super-admin without active concern sees nothing
            $where[] = '1 = 0';
        }
    }

    private function applyFilters(
        array &$where,
        array &$params,
        string $search,
        string $actionFilter,
        int $userIdFilter,
        string $fromDate,
        string $toDate
    ): void {
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = '(u.name LIKE ? OR u.email LIKE ? OR al.action LIKE ? OR al.table_name LIKE ? OR al.module_code LIKE ? OR al.route LIKE ? OR al.ip_address LIKE ? OR CAST(al.row_id AS CHAR) LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
        }
        if ($actionFilter !== '') {
            $where[] = 'al.action = ?';
            $params[] = $actionFilter;
        }
        if ($userIdFilter > 0) {
            $where[] = 'al.user_id = ?';
            $params[] = $userIdFilter;
        }
        if ($fromDate !== '') {
            $where[] = 'DATE(al.created_at) >= ?';
            $params[] = $fromDate;
        }
        if ($toDate !== '') {
            $where[] = 'DATE(al.created_at) <= ?';
            $params[] = $toDate;
        }
    }
}
