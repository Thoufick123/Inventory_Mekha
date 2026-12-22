<?php
// app/controllers/ExportController.php - Centralized Data Export Center Controller

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\ModuleGuard;
use App\Services\ExportCenterService;

class ExportController extends Controller {
    private function parseStockFilters(array $src): array {
        return [
            'category_id'          => (int)($src['stock_category_id'] ?? 0),
            'subcategory_id'       => (int)($src['stock_subcategory_id'] ?? 0),
            'sub_sub_category_id'  => (int)($src['stock_sub_sub_category_id'] ?? 0),
            'variant_id'           => (int)($src['stock_variant_id'] ?? 0),
            'include_unsold_stock' => !empty($src['include_unsold_stock']) ? 1 : 0,
            'pnl_only_costed'      => !empty($src['pnl_only_costed']) ? 1 : 0,
            'staff_id'             => (int)($src['staff_id'] ?? 0),
        ];
    }

    private function parseRequestedConcernIdsFromGet(): array {
        if (!empty($_GET['concern_ids']) && is_array($_GET['concern_ids'])) {
            return array_values(array_unique(array_map('intval', array_filter($_GET['concern_ids']))));
        }
        if (!empty($_GET['concern_id'])) {
            if (is_array($_GET['concern_id'])) {
                return array_values(array_unique(array_map('intval', array_filter($_GET['concern_id']))));
            }
            $parts = explode(',', (string)$_GET['concern_id']);
            return array_values(array_unique(array_map('intval', array_filter($parts))));
        }
        return [];
    }

    public function index(bool $isAdminScope = false): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('export_center', 'view');
        }

        $periodMode = trim((string)($_GET['period_mode'] ?? 'month'));
        $month = (int)($_GET['month'] ?? date('n'));
        $year = (int)($_GET['year'] ?? date('Y'));
        $fromDate = trim((string)($_GET['from_date'] ?? date('Y-m-01')));
        $toDate = trim((string)($_GET['to_date'] ?? date('Y-m-d')));
        $detailLevel = strtoupper(trim((string)($_GET['detail_level'] ?? 'SUMMARY')));
        if (!in_array($detailLevel, ExportCenterService::VALID_DETAIL_LEVELS, true)) {
            $detailLevel = 'SUMMARY';
        }

        $requestedCids = [];
        if ($isAdminScope) {
            $requestedCids = $this->parseRequestedConcernIdsFromGet();
        }
        if (Auth::isSuperAdmin() && empty($requestedCids)) {
            $activeConcernId = Auth::superAdminSelectedConcernId();
            if ($activeConcernId !== null) {
                $requestedCids = [$activeConcernId];
            }
        }
        $unitIds = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['unit_ids'] ?? [])))));

        $ctx = ExportCenterService::resolveContext($requestedCids, $unitIds);
        $dateRange = ExportCenterService::resolveDatePeriod($periodMode, $month, $year, $fromDate, $toDate, false);
        $categories = ExportCenterService::getModuleDefinitions($ctx['concern_ids'], !$isAdminScope);
        $stockFilters = $this->parseStockFilters($_GET);
        $counts = ExportCenterService::getModuleCounts(
            $dateRange['start_date'],
            $dateRange['end_date'],
            $ctx['concern_ids'],
            $ctx['unit_ids'],
            $detailLevel,
            $stockFilters
        );
        $stockFilterOptions = ExportCenterService::getStockFilterOptions($ctx['concern_ids']);
        $staffParams = [];
        $staffSql = "SELECT id, name, email, concern_id FROM users WHERE status = 'active'";
        if (!empty($ctx['concern_ids'])) {
            $phU = implode(',', array_fill(0, count($ctx['concern_ids']), '?'));
            $staffSql .= " AND (concern_id IN ($phU) OR concern_id IS NULL)";
            $staffParams = array_values($ctx['concern_ids']);
        }
        $staffSql .= " ORDER BY name ASC";
        $staffList = DB::fetchAll($staffSql, $staffParams);

        $this->render('export_center/index', [
            'pageTitle'          => 'Data Export Center',
            'currentModule'      => 'export_center',
            'ctx'                => $ctx,
            'dateRange'          => $dateRange,
            'categories'         => $categories,
            'counts'             => $counts,
            'selectedUnits'      => $ctx['unit_ids'],
            'detailLevel'        => $detailLevel,
            'stockFilterOptions' => $stockFilterOptions,
            'staffList'          => $staffList,
            'selectedStaffId'    => $stockFilters['staff_id'],
            'basePath'           => $isAdminScope ? '/admin/export-center' : '/m/export-center',
        ]);
    }

    public function ajaxConcernSummary(bool $isAdminScope = false): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('export_center', 'view');
        }

        $periodMode = trim((string)($_GET['period_mode'] ?? 'month'));
        $month = (int)($_GET['month'] ?? date('n'));
        $year = (int)($_GET['year'] ?? date('Y'));
        $fromDate = trim((string)($_GET['from_date'] ?? date('Y-m-01')));
        $toDate = trim((string)($_GET['to_date'] ?? date('Y-m-d')));
        $detailLevel = strtoupper(trim((string)($_GET['detail_level'] ?? 'SUMMARY')));
        $requestedCids = $isAdminScope ? $this->parseRequestedConcernIdsFromGet() : [];
        $unitIds = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['unit_ids'] ?? [])))));

        if (!in_array($detailLevel, ExportCenterService::VALID_DETAIL_LEVELS, true)) {
            $this->renderJson(['error' => 'Invalid detail level. Allowed: SUMMARY, DETAILED, VARIANT.'], 422);
            return;
        }

        try {
            $dateRange = ExportCenterService::resolveDatePeriod($periodMode, $month, $year, $fromDate, $toDate, true);
        } catch (\InvalidArgumentException $e) {
            $this->renderJson(['error' => $e->getMessage()], 422);
            return;
        }

        $ctx = ExportCenterService::resolveContext($requestedCids, $unitIds);
        if (!empty($ctx['unauthorized_concerns']) || !empty($ctx['unauthorized_units'])) {
            $this->renderJson(['error' => 'Unauthorized concern or warehouse selection.'], 403);
            return;
        }

        $stockFilters = $this->parseStockFilters($_GET);
        $counts = ExportCenterService::getModuleCounts(
            $dateRange['start_date'],
            $dateRange['end_date'],
            $ctx['concern_ids'],
            $ctx['unit_ids'],
            $detailLevel,
            $stockFilters
        );

        $this->renderJson([
            'counts'               => $counts,
            'date_range'           => $dateRange,
            'detail_level'         => $detailLevel,
            'enabled_codes'        => $ctx['enabled_codes'],
            'stock_filter_options' => ExportCenterService::getStockFilterOptions($ctx['concern_ids']),
        ]);
    }

    public function preview(bool $isAdminScope = false): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('export_center', 'view');
        }

        $input = $_POST;
        if (!$isAdminScope) {
            $input['concern_ids'] = [];
        }
        $input['format'] = 'print';

        $validation = ExportCenterService::validateExportRequest($input, true);
        if (!$validation['valid']) {
            $this->renderJson(['error' => implode(' ', $validation['errors']), 'errors' => $validation['errors']], 422);
            return;
        }

        $dateRange = $validation['date_range'];
        $ctx = $validation['ctx'];
        $detailLevel = $validation['detail_level'];
        $datasets = [];
        $totalRows = 0;

        $stockFilters = $this->parseStockFilters($input);
        foreach ($validation['modules'] as $key) {
            $ds = ExportCenterService::fetchModuleDataset(
                $key,
                $dateRange['start_date'],
                $dateRange['end_date'],
                $ctx['concern_ids'],
                $ctx['unit_ids'],
                $detailLevel,
                $stockFilters
            );
            if ($key !== 'profit_loss' && !empty($validation['variant_attrs'])) {
                $ds = ExportCenterService::applyColumnFilter($ds, $validation['variant_attrs']);
            }
            $rowCount = count($ds['rows']);
            $totalRows += $rowCount;
            $hasProfitLossFooter = $key === 'profit_loss'
                && $rowCount >= 3
                && str_starts_with((string)($ds['rows'][$rowCount - 1][0] ?? ''), 'FINAL NET');
            $ds['record_count'] = max(0, $rowCount - ($hasProfitLossFooter ? 3 : 0));
            // Limit preview payload per module to keep modal responsive
            if ($rowCount > 100) {
                $ds['rows'] = $hasProfitLossFooter
                    ? array_merge(array_slice($ds['rows'], 0, 97), array_slice($ds['rows'], -3))
                    : array_slice($ds['rows'], 0, 100);
                $ds['truncated'] = true;
                $ds['total_count'] = $rowCount;
            } else {
                $ds['truncated'] = false;
                $ds['total_count'] = $rowCount;
            }
            $datasets[] = $ds;
        }

        $meta = ExportCenterService::buildScopeMetadata(
            $dateRange['start_date'],
            $dateRange['end_date'],
            $ctx['concern_ids'],
            $ctx['unit_ids'],
            $detailLevel
        );
        $overview = ExportCenterService::buildLiveReportSummary(
            $validation['modules'],
            $dateRange['start_date'],
            $dateRange['end_date'],
            $ctx['concern_ids'],
            $ctx['unit_ids'],
            $stockFilters
        );

        $this->renderJson([
            'meta'       => $meta,
            'overview'   => $overview,
            'total_rows' => $totalRows,
            'oversized'  => $totalRows > ExportCenterService::PRINT_MAX_ROWS,
            'max_rows'   => ExportCenterService::PRINT_MAX_ROWS,
            'datasets'   => $datasets,
        ]);
    }

    public function download(bool $isAdminScope = false): void {
        if ($isAdminScope) {
            ModuleGuard::enforceSuperAdmin();
        } else {
            ModuleGuard::enforce('export_center', 'view');
        }

        $input = $_POST;
        if (!$isAdminScope) {
            $input['concern_ids'] = [];
        }

        $validation = ExportCenterService::validateExportRequest($input, true);
        if (!$validation['valid']) {
            $basePath = $isAdminScope ? '/admin/export-center' : '/m/export-center';
            $this->flash('danger', implode(' ', $validation['errors']));
            $this->redirect($basePath);
            return;
        }

        $stockFilters = $this->parseStockFilters($input);
        ExportCenterService::streamExport(
            $validation['modules'],
            $validation['date_range']['start_date'],
            $validation['date_range']['end_date'],
            $validation['ctx']['concern_ids'],
            $validation['ctx']['unit_ids'],
            $validation['format'],
            $validation['detail_level'],
            $validation['variant_attrs'],
            $stockFilters
        );
    }
}
