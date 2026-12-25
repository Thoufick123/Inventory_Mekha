<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?> - GRM Inventory</title>
    
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/reports.css') ?>">

    <?php
    $themeSettings = [
        'primary' => '#2563eb',
        'primary_hover' => '#1d4ed8',
        'sidebar_bg' => '#0f172a',
        'sidebar_hover' => '#1e293b',
        'sidebar_active' => '#2563eb',
        'page_bg' => '#f8fafc',
    ];
    try {
        if (class_exists(\App\Services\SettingsService::class)) {
            $themeSettings = array_merge($themeSettings, \App\Services\SettingsService::getGroup('theme'));
        }
    } catch (\Throwable $e) {
    }
    $primaryRgbParts = sscanf($themeSettings['primary'], '#%02x%02x%02x');
    $primaryRgb = (is_array($primaryRgbParts) && count($primaryRgbParts) === 3)
        ? implode(', ', $primaryRgbParts)
        : '37, 99, 235';
    ?>
    <style>
        :root {
            --primary: <?= htmlspecialchars($themeSettings['primary'], ENT_QUOTES, 'UTF-8') ?>;
            --primary-hover: <?= htmlspecialchars($themeSettings['primary_hover'], ENT_QUOTES, 'UTF-8') ?>;
            --primary-rgb: <?= $primaryRgb ?>;
            --primary-light: rgba(<?= $primaryRgb ?>, 0.1);
            --bs-primary: <?= htmlspecialchars($themeSettings['primary'], ENT_QUOTES, 'UTF-8') ?>;
            --bs-primary-rgb: <?= $primaryRgb ?>;
            --bs-primary-text-emphasis: <?= htmlspecialchars($themeSettings['primary_hover'], ENT_QUOTES, 'UTF-8') ?>;
            --bs-primary-bg-subtle: rgba(<?= $primaryRgb ?>, 0.1);
            --bs-primary-border-subtle: rgba(<?= $primaryRgb ?>, 0.35);
            --bs-link-color: var(--primary);
            --bs-link-color-rgb: <?= $primaryRgb ?>;
            --bs-link-hover-color: var(--primary-hover);
            --bs-focus-ring-color: rgba(<?= $primaryRgb ?>, 0.25);
            --sidebar-bg: <?= htmlspecialchars($themeSettings['sidebar_bg'], ENT_QUOTES, 'UTF-8') ?>;
            --sidebar-hover: <?= htmlspecialchars($themeSettings['sidebar_hover'], ENT_QUOTES, 'UTF-8') ?>;
            --sidebar-active: <?= htmlspecialchars($themeSettings['sidebar_active'], ENT_QUOTES, 'UTF-8') ?>;
            --page-bg: <?= htmlspecialchars($themeSettings['page_bg'], ENT_QUOTES, 'UTF-8') ?>;
            --sidebar-width: 260px;
        }
        body {
            background-color: var(--page-bg);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
        }
        .btn-primary {
            background-color: var(--primary) !important;
            border-color: var(--primary) !important;
        }
        .btn-primary:hover, .btn-primary:focus, .btn-primary:active {
            background-color: var(--primary-hover) !important;
            border-color: var(--primary-hover) !important;
        }
        .btn-outline-primary {
            color: var(--primary) !important;
            border-color: var(--primary) !important;
        }
        .btn-outline-primary:hover, .btn-outline-primary:focus, .btn-outline-primary:active,
        .btn-outline-primary.active {
            color: #fff !important;
            background-color: var(--primary) !important;
            border-color: var(--primary) !important;
        }
        .bg-primary {
            background-color: rgba(var(--bs-primary-rgb), var(--bs-bg-opacity, 1)) !important;
        }
        .text-primary {
            color: rgba(var(--bs-primary-rgb), var(--bs-text-opacity, 1)) !important;
        }
        .border-primary {
            border-color: rgba(var(--bs-primary-rgb), var(--bs-border-opacity, 1)) !important;
        }
        .form-control:focus, .form-select:focus, .form-check-input:focus {
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 0.25rem var(--bs-focus-ring-color) !important;
        }
        .form-check-input:checked, .form-check-input[type="checkbox"]:indeterminate {
            background-color: var(--primary) !important;
            border-color: var(--primary) !important;
        }
        .nav-tabs .nav-link.active, .nav-tabs .nav-item.show .nav-link,
        .nav-pills .nav-link.active, .pagination .page-item.active .page-link,
        .list-group-item.active, .dropdown-item.active, .dropdown-item:active,
        .progress-bar {
            color: #fff;
            background-color: var(--primary);
            border-color: var(--primary);
        }
        .nav-tabs .nav-link.active, .nav-tabs .nav-item.show .nav-link {
            color: var(--primary);
            background-color: #fff;
            border-color: var(--bs-border-color) var(--bs-border-color) #fff;
        }
        .accordion-button:not(.collapsed) {
            color: var(--primary);
            background-color: var(--primary-light);
            box-shadow: inset 0 calc(-1 * var(--bs-accordion-border-width)) 0 var(--bs-accordion-border-color);
        }
        #sidebar {
            width: var(--sidebar-width);
            background: var(--sidebar-bg);
            min-height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            z-index: 1000;
            overflow-y: auto;
            transition: all 0.3s;
        }
        #sidebar .brand-header {
            padding: 1.25rem 1.5rem;
            background: #020617;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }
        #sidebar .nav-group-title {
            padding: 0.75rem 1.5rem 0.25rem;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            font-weight: 700;
        }
        #sidebar .nav-link {
            color: #94a3b8;
            padding: 0.55rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.88rem;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
        }
        #sidebar .nav-link:hover {
            color: #ffffff;
            background: var(--sidebar-hover);
        }
        #sidebar .nav-link.active {
            color: #ffffff;
            background: var(--sidebar-active);
            font-weight: 600;
        }
        #sidebar .nav-link i {
            font-size: 1.1rem;
        }
        #sidebar .nav-sublink {
            color: #94a3b8;
            padding: 0.45rem 1.5rem 0.45rem 3.1rem;
            display: flex;
            align-items: center;
            font-size: 0.84rem;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
        }
        #sidebar .nav-sublink:hover {
            color: #ffffff;
            background: var(--sidebar-hover);
        }
        #sidebar .nav-sublink.active {
            color: #ffffff;
            background: var(--sidebar-active);
            font-weight: 600;
        }
        #sidebar .nav-group-toggle {
            cursor: pointer;
            user-select: none;
            width: 100%;
            border: none;
            background: transparent;
            text-align: left;
        }
        #sidebar .nav-group-toggle .arrow-icon {
            transition: transform 0.2s ease;
            font-size: 0.8rem;
            margin-left: auto;
        }
        #sidebar .nav-group-toggle[aria-expanded="true"] .arrow-icon,
        #sidebar .nav-group-toggle:not(.collapsed) .arrow-icon {
            transform: rotate(180deg);
        }
        #main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: margin-left 0.25s ease;
        }
        body.sidebar-collapsed #sidebar {
            transform: translateX(-100%);
        }
        body.sidebar-collapsed #main-content {
            margin-left: 0;
        }
        .grm-resizable-th {
            position: relative;
        }
        .grm-col-resizer {
            position: absolute;
            top: 0;
            right: 0;
            width: 6px;
            height: 100%;
            cursor: col-resize;
            user-select: none;
            z-index: 3;
        }
        .grm-col-resizer::after {
            content: '';
            position: absolute;
            top: 22%;
            bottom: 22%;
            right: 1px;
            width: 2px;
            border-radius: 2px;
            background: rgba(100, 116, 139, 0.28);
            transition: background 0.15s ease;
        }
        .grm-col-resizer:hover::after,
        .grm-col-resizer.is-resizing::after {
            background: var(--primary, #2563eb);
        }
        .top-navbar {
            height: 60px;
            min-height: 60px;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 1.25rem;
            position: sticky;
            top: 0;
            z-index: 1030;
            gap: 1rem;
            overflow: visible !important;
        }
        .navbar-left {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
            flex: 0 1 auto;
            overflow: visible !important;
        }
        .navbar-page-title {
            font-size: 1.12rem;
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 250px;
            margin: 0;
            line-height: 1.2;
            letter-spacing: -0.01em;
            flex-shrink: 1;
        }
        @media (min-width: 1366px) {
            .navbar-page-title {
                max-width: 380px;
            }
        }
        @media (min-width: 1600px) {
            .navbar-page-title {
                max-width: 520px;
            }
        }
        .navbar-right {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            flex-shrink: 0;
            margin-left: auto;
        }
        .content-body {
            padding: 1.75rem;
            flex: 1;
        }
        .concern-pill, .super-pill {
            padding: 0.28rem 0.65rem;
            border-radius: 9999px;
            font-size: 0.76rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            white-space: nowrap;
            flex-shrink: 0;
            line-height: 1.2;
        }
        .concern-pill {
            background: var(--primary-light);
            color: var(--primary);
            border: 1px solid rgba(var(--primary-rgb), 0.25);
        }
        .super-pill {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        .concern-switcher-btn {
            font-size: 0.82rem;
            padding: 0.28rem 0.75rem;
            border-radius: 8px;
            white-space: nowrap;
            max-width: 180px;
            height: 32px;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            border: 1px solid rgba(0,0,0,0.15);
        }
        .concern-switcher-btn:hover {
            box-shadow: 0 2px 4px rgba(0,0,0,0.08);
        }
        .navbar-export-group {
            flex-shrink: 0;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }
        .card-stat {
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            background: #ffffff;
            padding: 1.25rem;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .card-stat:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.05);
        }
        .stat-icon-box {
            width: 48px;
            height: 48px;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }
        .table-custom th {
            background: #f8fafc;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
            color: #475569;
            border-bottom: 2px solid #e2e8f0;
        }
    </style>
</head>
<body>

    <!-- SIDEBAR -->
    <nav id="sidebar">
        <?php $brandConcern = \App\Core\Auth::concern(); ?>
        <div class="brand-header d-flex align-items-center justify-content-between">
            <a href="<?= \App\Core\Controller::url('/') ?>" class="text-white text-decoration-none d-flex align-items-center gap-2">
                <?php if (!empty($brandConcern['logo'])): ?>
                    <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($brandConcern['logo'])) ?>" alt="<?= htmlspecialchars($brandConcern['name'] ?? 'Concern Logo') ?>" style="width: 34px; height: 34px; object-fit: contain; border-radius: 6px; background: #ffffff; padding: 2px;">
                <?php else: ?>
                    <i class="bi bi-box-seam-fill text-primary fs-4"></i>
                <?php endif; ?>
                <?php
                $generalBrand = ['app_name' => 'GRM Inventory', 'app_subtitle' => 'MULTI-CONCERN ERP'];
                try {
                    if (class_exists(\App\Services\SettingsService::class)) {
                        $generalBrand = array_merge($generalBrand, \App\Services\SettingsService::getGroup('general'));
                    }
                } catch (\Throwable $e) {
                }
                ?>
                <div>
                    <div class="fw-bold tracking-tight lh-1 text-white"><?= htmlspecialchars(!empty($brandConcern['name']) ? $brandConcern['name'] : ($generalBrand['app_name'] ?: 'GRM Inventory')) ?></div>
                    <small class="text-secondary" style="font-size: 0.68rem; letter-spacing: 0.05em;"><?= htmlspecialchars($generalBrand['app_subtitle'] ?: 'MULTI-CONCERN ERP') ?></small>
                </div>
            </a>
        </div>

        <div class="py-2">
            <?php
            $activeRoute = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            ?>
            <?php if (!$isSuperAdmin): ?>
                <div class="nav-group-title">Dashboard</div>
                <a href="<?= \App\Core\Controller::url('/dashboard') ?>" class="nav-link <?= (in_array($activeRoute, ['/dashboard', '/']) || (isset($currentModule) && $currentModule === 'concern_dashboard')) ? 'active' : '' ?>">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            <?php endif; ?>
            <?php
            $grouped = [];
            $combinedSidebarGroups = ['Stock', 'Shop', 'Sales', 'Finance'];
            foreach ($sidebarModules as $m) {
                if ($m['code'] === 'variants' || $m['code'] === 'suppliers' || $m['code'] === 'customers' || $m['code'] === 'purchase_damage' || $m['code'] === 'label_generation' || $m['code'] === 'concern_dashboard' || $m['code'] === 'admin_concerns' || $m['code'] === 'backup' || $m['code'] === 'dispatch' || $m['group_name'] === 'Masters')
                    continue;
                $groupName = $m['code'] === 'catalog_mapping' ? 'Purchase' : $m['group_name'];
                if ($m['code'] === 'catalog_mapping') {
                    $m['name'] = 'Catalog Management';
                    $m['icon'] = 'bi-diagram-3-fill';
                }
                if ($isSuperAdmin && $m['code'] === 'admin_assets') {
                    $groupName = 'Super Admin';
                }
                if (in_array($groupName, $combinedSidebarGroups, true)) {
                    $groupName = 'Modules';
                }
                $grouped[$groupName][] = $m;
            }

            foreach ($grouped as $groupName => $mods):
                if ($groupName === 'Staff' || $groupName === 'Masters')
                    continue;
                // Merge cash, cash flow, and expense into one Cash & Cash Flow navigation entry.
                $financeExpenseModule = null;
                $hasFinanceCashFlow = false;
                if ($groupName === 'Finance' || $groupName === 'Modules') {
                    $hasCashOrFlow = false;
                    $mergedMods = [];
                    foreach ($mods as $m) {
                        if ($m['code'] === 'expense') {
                            $financeExpenseModule = $m;
                            continue;
                        }
                        if ($m['code'] === 'cash') {
                            $hasCashOrFlow = true;
                            continue;  // skip separate cash entry
                        }
                        if ($m['code'] === 'cash_flow') {
                            $hasCashOrFlow = true;
                            $hasFinanceCashFlow = true;
                            $m['name'] = 'Cash & Cash Flow';
                            $m['icon'] = 'bi-cash-coin';
                            $mergedMods[] = $m;
                            continue;
                        }
                        $mergedMods[] = $m;
                    }
                    if ($financeExpenseModule !== null && !$hasFinanceCashFlow) {
                        $mergedMods[] = $financeExpenseModule;
                    }
                    if ($hasCashOrFlow && empty(array_filter($mergedMods, fn($item) => $item['code'] === 'cash_flow'))) {
                        $mergedMods[] = [
                            'code' => 'cash_flow',
                            'name' => 'Cash & Cash Flow',
                            'icon' => 'bi-cash-coin',
                            'group_name' => 'Finance'
                        ];
                    }
                    $mods = $mergedMods;
                }
                ?>
                <div class="nav-group-title"><?= htmlspecialchars($groupName === 'Super Admin' && \App\Core\Auth::isRestrictedAdmin() ? 'Admin' : $groupName) ?></div>
                <?php
                foreach ($mods as $m):
                    $href = \App\Core\Controller::url('/m/' . $m['code']);
                    if ($m['code'] === 'admin_dashboard')
                        $href = \App\Core\Controller::url('/admin/dashboard');
                    if ($m['code'] === 'admin_concerns')
                        $href = \App\Core\Controller::url('/admin/concerns');
                    if ($m['code'] === 'admin_assets')
                        $href = \App\Core\Controller::url('/admin/assets');
                    if ($m['code'] === 'export_center') {
                        $href = \App\Core\Controller::url($isSuperAdmin ? '/admin/export-center' : '/m/export-center');
                    }
                    if ($m['code'] === 'printer_config') {
                        $href = \App\Core\Controller::url($isSuperAdmin ? '/admin/printer-config' : '/m/printer-config');
                    }
                    if ($m['code'] === 'concern_dashboard')
                        $href = \App\Core\Controller::url('/dashboard');
                    if ($m['code'] === 'catalog_program')
                        $href = \App\Core\Controller::url('/production/catalog');
                    if ($m['code'] === 'catalog_mapping')
                        $href = \App\Core\Controller::url('/production/catalog-mapping');
                    if ($m['code'] === 'cutting_wastage')
                        $href = \App\Core\Controller::url('/production/cutting');
                    if ($m['code'] === 'stitching_wastage')
                        $href = \App\Core\Controller::url('/production/stitching');
                    if ($m['code'] === 'qc_stocks')
                        $href = \App\Core\Controller::url('/production/qc');
                    if ($m['code'] === 'return_exchange')
                        $href = \App\Core\Controller::url('/m/return_exchange');
                    if ($m['code'] === 'request')
                        $href = \App\Core\Controller::url('/production/stock-requests');
                    if ($m['code'] === 'outward')
                        $href = \App\Core\Controller::url('/production/outward');

                    if ($m['code'] === 'cash_flow') {
                        $isActive = (isset($currentModule) && in_array($currentModule, ['cash_flow', 'cash'])) ||
                            (isset($currentModule) && $currentModule === 'expense') ||
                            str_contains($activeRoute, 'cash') ||
                            str_contains($activeRoute, '/m/expense');
                    } elseif ($m['code'] === 'stitching_wastage') {
                        $isActive = (isset($currentModule) && in_array($currentModule, ['stitching_wastage', 'stitching'])) ||
                            (str_contains($activeRoute, 'stitching'));
                    } elseif ($m['code'] === 'export_center') {
                        $exportRoute = $isSuperAdmin ? '/admin/export-center' : '/m/export-center';
                        $isActive = (isset($currentModule) && $currentModule === 'export_center') ||
                            str_contains($activeRoute, $exportRoute);
                    } elseif ($m['code'] === 'printer_config') {
                        $printerRoute = $isSuperAdmin ? '/admin/printer-config' : '/m/printer-config';
                        $isActive = (isset($currentModule) && $currentModule === 'printer_config') ||
                            str_contains($activeRoute, $printerRoute) ||
                            str_contains($activeRoute, '/m/printer_config');
                    } elseif ($m['code'] === 'qc_stocks') {
                        $isActive = (isset($currentModule) && in_array($currentModule, ['qc_stocks', 'qc'])) ||
                            (str_contains($activeRoute, 'qc'));
                    } else {
                        $isActive = (isset($currentModule) && $currentModule === $m['code']) ||
                            (bool) preg_match('#(?:^|/m/)' . preg_quote($m['code'], '#') . '(?:/|$)#', $activeRoute);
                    }
                    ?>
                    <?php if ($m['code'] === 'export_center'): ?>
                        <a href="<?= $href ?>" class="nav-link <?= $isActive ? 'active' : '' ?>">
                            <i class="bi <?= htmlspecialchars($m['icon'] ?? 'bi-cloud-download') ?>"></i>
                            <span><?= htmlspecialchars($m['name']) ?></span>
                        </a>
                    <?php elseif ($m['code'] === 'concern_dashboard'): ?>
                        <a href="<?= \App\Core\Controller::url('/dashboard') ?>" class="nav-link <?= $isActive ? 'active' : '' ?>">
                            <i class="bi bi-speedometer2"></i>
                            <span>Dashboard</span>
                        </a>
                    <?php elseif ($m['code'] === 'cash_flow' && $hasFinanceCashFlow): ?>
                        <a href="<?= \App\Core\Controller::url('/m/cash_flow') ?>" class="nav-link <?= $isActive ? 'active' : '' ?>">
                            <i class="bi <?= htmlspecialchars($m['icon']) ?>"></i>
                            <span><?= htmlspecialchars($m['name']) ?></span>
                        </a>
                    <?php else: ?>
                        <a href="<?= $href ?>" class="nav-link <?= $isActive ? 'active' : '' ?>">
                            <i class="bi <?= htmlspecialchars($m['icon']) ?>"></i>
                            <span><?= htmlspecialchars($m['name']) ?></span>
                        </a>
                        <?php if ($isSuperAdmin && $selectedConcernId === null && $m['code'] === 'admin_dashboard'): ?>
                        <?php $settingsTab = $_GET['tab'] ?? 'general'; ?>
                        <a href="<?= \App\Core\Controller::url('/system/settings?tab=general') ?>" class="nav-link <?= str_contains($activeRoute, '/system/settings') && $settingsTab !== 'backup' ? 'active' : '' ?>">
                            <i class="bi bi-sliders"></i>
                            <span>Settings</span>
                        </a>
                        <?php if (\App\Core\Auth::can('backup', 'view')): ?>
                        <a href="<?= \App\Core\Controller::url('/system/settings?tab=backup') ?>" class="nav-link <?= str_contains($activeRoute, '/system/settings') && $settingsTab === 'backup' ? 'active' : '' ?>">
                            <i class="bi bi-gear"></i>
                            <span>Backup</span>
                        </a>
                        <?php endif; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <?php
            $hasEnabledStaffModule = in_array('staff', array_column($sidebarModules, 'code'), true);
            $showStaffModule = $isSuperAdmin
                ? ($selectedConcernId === null || $hasEnabledStaffModule)
                : \App\Core\Auth::can('staff', 'view');
            ?>
            <?php
            if ($showStaffModule):
                $isConcernsActive = (str_contains($activeRoute, 'admin/concerns') || (isset($currentModule) && $currentModule === 'admin_concerns'));
                $isStaffActive = (isset($currentModule) && $currentModule === 'staff') || str_contains($activeRoute, '/m/staff') || $isConcernsActive;
                $isAddStaffActive = (isset($currentModule) && $currentModule === 'staff' && isset($currentSubModule) && $currentSubModule === 'create') || str_contains($activeRoute, '/m/staff/create');
                $isTotalStaffActive = (isset($currentModule) && $currentModule === 'staff' && (empty($currentSubModule) || $currentSubModule === 'all')) && !str_contains($activeRoute, '/m/staff/create') && !str_contains($activeRoute, '/m/staff/roles') && !$isConcernsActive;
                $isRolesActive = (isset($currentModule) && $currentModule === 'staff' && isset($currentSubModule) && $currentSubModule === 'roles') || str_contains($activeRoute, '/m/staff/roles');
                ?>
            <div class="nav-group-title">Staff</div>
            <button class="nav-link nav-group-toggle <?= $isStaffActive ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#submenuStaff" aria-expanded="<?= $isStaffActive ? 'true' : 'false' ?>" aria-controls="submenuStaff">
                <i class="bi bi-people"></i>
                <span>Staff</span>
                <i class="bi bi-chevron-down arrow-icon"></i>
            </button>
            <div class="collapse <?= $isStaffActive ? 'show' : '' ?>" id="submenuStaff">
                <?php if ($isSuperAdmin && $selectedConcernId === null && \App\Core\Auth::can('admin_concerns', 'view|add|edit|delete')): ?>
                <a href="<?= \App\Core\Controller::url('/admin/concerns') ?>" class="nav-sublink <?= $isConcernsActive ? 'active' : '' ?>">
                    <span>Concern Management</span>
                </a>
                <?php endif; ?>
                <?php if (($isSuperAdmin && !\App\Core\Auth::isRestrictedAdmin()) || \App\Core\Auth::can('staff', 'view|add|edit|delete')): ?>
                <a href="<?= \App\Core\Controller::url('/m/staff/roles') ?>" class="nav-sublink <?= $isRolesActive ? 'active' : '' ?>">
                    <span>Role Creation</span>
                </a>
                <?php endif; ?>
                <?php if (($isSuperAdmin && !\App\Core\Auth::isRestrictedAdmin()) || \App\Core\Auth::can('staff', 'add')): ?>
                <a href="<?= \App\Core\Controller::url('/m/staff/create') ?>" class="nav-sublink <?= $isAddStaffActive ? 'active' : '' ?>">
                    <span>Add New Staff</span>
                </a>
                <?php endif; ?>
                <a href="<?= \App\Core\Controller::url('/m/staff') ?>" class="nav-sublink <?= $isTotalStaffActive ? 'active' : '' ?>">
                    <span>Total Staff</span>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </nav>

    <!-- MAIN WRAPPER -->
    <div id="main-content">
        <!-- TOP NAVBAR -->
        <header class="top-navbar">
            <div class="navbar-left">
                <button type="button" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center flex-shrink-0" id="btnSidebarToggle" title="Toggle Sidebar" aria-label="Toggle Sidebar" aria-expanded="true" style="width: 32px; height: 32px; padding: 0;">
                    <i class="bi bi-layout-sidebar-inset"></i>
                </button>
                <span class="navbar-page-title" title="<?= htmlspecialchars($pageTitle ?? 'Inventory') ?>"><?= htmlspecialchars($pageTitle ?? 'Inventory') ?></span>
                
                <?php if ($isSuperAdmin): ?>
                    <span class="super-pill">
                        <i class="bi bi-shield-check"></i> <?= \App\Core\Auth::isRestrictedAdmin() ? 'Admin' : 'Super Admin' ?>
                    </span>

                    <!-- CONCERN SWITCHER FOR SUPER ADMIN -->
                    <?php
                    $switcherConcerns = \App\Core\Auth::allConcerns();
                    $isConsolidated = ($currentConcern === null || (isset($_SESSION['super_admin_concern_id']) && (int) $_SESSION['super_admin_concern_id'] === 0));
                    $displayConcernName = $isConsolidated || empty($currentConcern) ? 'ALL CONCERNS' : $currentConcern['name'];
                    ?>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-primary dropdown-toggle d-flex align-items-center gap-1.5 fw-semibold shadow-sm concern-switcher-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="<?= htmlspecialchars($displayConcernName) ?>">
                            <i class="bi bi-building"></i>
                            <span class="text-truncate" style="max-width: 155px;"><?= htmlspecialchars($displayConcernName) ?></span>
                        </button>
                        <ul class="dropdown-menu shadow" style="max-height: 420px; overflow-y: auto;">
                            <li>
                                <a class="dropdown-item d-flex align-items-center justify-content-between <?= $isConsolidated ? 'active fw-bold' : '' ?>" href="<?= \App\Core\Controller::url('/admin/switch-concern?id=0') ?>">
                                    <span><i class="bi bi-globe me-2 <?= $isConsolidated ? 'text-white' : 'text-primary' ?>"></i> ALL CONCERNS</span>
                                    <?php if ($isConsolidated): ?><i class="bi bi-check-lg"></i><?php endif; ?>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li class="dropdown-header text-uppercase small fw-bold d-flex justify-content-between align-items-center" style="font-size: 0.72rem; color: #64748b;">
                                <span>Concerns</span>
                                <span class="badge bg-secondary bg-opacity-10 text-secondary"><?= count($switcherConcerns) ?></span>
                            </li>
                            <?php
                            foreach ($switcherConcerns as $con):
                                $isSel = !$isConsolidated && $currentConcern && ((int) $currentConcern['id'] === (int) $con['id']);
                                ?>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center justify-content-between <?= $isSel ? 'active fw-bold' : '' ?>" href="<?= \App\Core\Controller::url('/admin/switch-concern?id=' . $con['id']) ?>">
                                        <span class="d-flex align-items-center gap-2">
                                            <i class="bi bi-building <?= $isSel ? 'text-white' : 'text-secondary' ?>"></i>
                                            <span class="fw-semibold"><?= htmlspecialchars($con['name']) ?></span>
                                            <small class="<?= $isSel ? 'text-white-50' : 'text-muted' ?> font-monospace">(<?= htmlspecialchars($con['code']) ?>)</small>
                                        </span>
                                        <?php if ($isSel): ?><i class="bi bi-check-lg ms-2"></i><?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <?php
                    $userConcerns = \App\Core\Auth::check() ? \App\Core\Auth::getUserConcerns(\App\Core\Auth::id()) : [];
                    ?>
                    <?php if (count($userConcerns) > 1): ?>
                        <!-- CONCERN SWITCHER FOR MULTI-CONCERN STAFF / USERS -->
                        <div class="d-flex align-items-center gap-1.5">
                            <div class="dropdown">
                                <button class="btn btn-sm <?= $currentConcern && \App\Core\Auth::isShopConcern($currentConcern['id']) ? 'btn-success' : 'btn-primary' ?> dropdown-toggle d-flex align-items-center gap-1.5 fw-semibold shadow-sm concern-switcher-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Switch Location / Shop">
                                    <i class="bi <?= $currentConcern && \App\Core\Auth::isShopConcern($currentConcern['id']) ? 'bi-shop' : 'bi-building' ?>"></i>
                                    <span class="text-truncate" style="max-width: 155px;"><?= $currentConcern ? htmlspecialchars($currentConcern['name']) : 'Select Concern' ?></span>
                                </button>
                                <ul class="dropdown-menu shadow">
                                    <li class="dropdown-header text-uppercase small fw-bold">Switch Location / Shop</li>
                                    <?php
                                    foreach ($userConcerns as $con):
                                        $isSel = ($currentConcern && $currentConcern['id'] == $con['id']);
                                        $conIsShop = \App\Core\Auth::isShopConcern((int) $con['id']);
                                        ?>
                                        <li>
                                            <a class="dropdown-item d-flex align-items-center justify-content-between <?= $isSel ? 'active fw-bold' : '' ?>" href="<?= \App\Core\Controller::url('/switch-concern?id=' . $con['id']) ?>">
                                                <span>
                                                    <i class="bi <?= $conIsShop ? 'bi-shop' : 'bi-building' ?> me-2 <?= $isSel ? 'text-white' : ($conIsShop ? 'text-success' : 'text-primary') ?>"></i> 
                                                    <?= htmlspecialchars($con['name']) ?> 
                                                    <small class="<?= $isSel ? 'text-white-50' : 'text-muted' ?>">(<?= htmlspecialchars($con['code']) ?>)</small>
                                                </span>
                                                <?php if ($isSel): ?><i class="bi bi-check-lg ms-2"></i><?php endif; ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <a class="dropdown-item small text-primary fw-semibold d-flex align-items-center gap-2" href="#" data-bs-toggle="modal" data-bs-target="#modalStaffLocationPopup">
                                            <i class="bi bi-grid-fill"></i> Switch Location Popup
                                        </a>
                                    </li>
                                </ul>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1 d-flex align-items-center gap-1.5" data-bs-toggle="modal" data-bs-target="#modalStaffLocationPopup" title="Open Switch Location Dialog">
                                <i class="bi bi-arrow-left-right text-primary"></i>
                                <span class="d-none d-md-inline small fw-semibold">Switch</span>
                            </button>
                        </div>
                    <?php elseif ($currentConcern): ?>
                        <span class="concern-pill" title="Concern GSTIN: <?= htmlspecialchars($currentConcern['code']) ?>">
                            <i class="bi bi-building"></i> <span class="text-truncate" style="max-width: 160px;"><?= htmlspecialchars($currentConcern['name']) ?></span>
                        </span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="navbar-right">
                <div id="topNavExportHost" class="d-none align-items-center gap-2"></div>
                <button type="button" class="btn btn-sm btn-light border d-flex align-items-center gap-1.5 shadow-sm px-2.5" data-bs-toggle="modal" data-bs-target="#modalUniversalQrFinder" style="height: 32px; font-size: 0.82rem; border-radius: 999px;" title="Universal QR Status Finder">
                    <i class="bi bi-qr-code-scan" style="color: var(--primary);"></i>
                    <span class="fw-semibold text-dark">QR Finder</span>
                </button>
                <div class="dropdown">
                    <button class="btn btn-sm btn-light border dropdown-toggle d-flex align-items-center gap-1.5 shadow-sm px-2.5" type="button" data-bs-toggle="dropdown" style="height: 32px; font-size: 0.82rem; border-radius: 8px;">
                        <i class="bi bi-person-circle fs-6 text-secondary"></i>
                        <span class="fw-medium text-truncate" style="max-width: 140px;"><?= htmlspecialchars($currentUser['name'] ?? 'User') ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="dropdown-header text-muted small"><?= htmlspecialchars($currentUser['email'] ?? '') ?></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger d-flex align-items-center gap-2" href="<?= \App\Core\Controller::url('/logout') ?>">
                                <i class="bi bi-box-arrow-right"></i> Sign Out
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- FLASH NOTIFICATIONS -->
        <div class="px-4 pt-3">
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center shadow-sm" role="alert">
                    <i class="bi bi-check-circle-fill fs-5 me-2"></i>
                    <div><?= nl2br(htmlspecialchars($flashSuccess)) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php if (in_array(($currentModule ?? ''), ['product_adding', 'purchase_billing'], true)): ?>
                    <script>
                        try {
                            localStorage.removeItem(<?= json_encode('pb_create_draft_' . ($currentModule ?? '')) ?>);
                        } catch (e) {}
                    </script>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!empty($flashWarning)): ?>
                <div class="alert alert-warning alert-dismissible fade show d-flex align-items-center shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
                    <div><?= nl2br(htmlspecialchars($flashWarning)) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
                    <div><?= nl2br(htmlspecialchars($flashError)) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
        </div>

        <?php if (($currentModule ?? '') === 'staff'): ?>
            <div id="staffInlineFeedback" class="px-4" aria-live="polite"></div>
            <script>
                window.showStaffInlineNotification = function(message, type) {
                    var region = document.getElementById('staffInlineFeedback');
                    if (!region) return;

                    var notification = document.createElement('div');
                    notification.className = 'alert alert-' + (type || 'danger') + ' alert-dismissible fade show d-flex align-items-center shadow-sm';
                    notification.setAttribute('role', 'alert');

                    var text = document.createElement('div');
                    text.textContent = message;
                    notification.appendChild(text);

                    var close = document.createElement('button');
                    close.type = 'button';
                    close.className = 'btn-close';
                    close.setAttribute('data-bs-dismiss', 'alert');
                    close.setAttribute('aria-label', 'Close');
                    notification.appendChild(close);

                    region.textContent = '';
                    region.appendChild(notification);
                    notification.scrollIntoView({ behavior: 'smooth', block: 'center' });
                };
            </script>
        <?php endif; ?>

        <!-- CONTENT BODY -->
        <main class="content-body">
            <?php require $contentView; ?>
        </main>
    </div>

    <!-- Bootstrap Bundle JS -->
    <script src="<?= \App\Core\Controller::assetUrl('/assets/js/bootstrap.bundle.min.js') ?>"></script>
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistrations().then(function (registrations) {
                if (registrations.length > 0) {
                    Promise.all(registrations.map(function (reg) { return reg.unregister(); }))
                        .then(function () {
                            if (navigator.serviceWorker.controller && !sessionStorage.getItem('sw_unreg_reloaded')) {
                                sessionStorage.setItem('sw_unreg_reloaded', '1');
                                window.location.reload();
                            }
                        });
                }
            }).catch(function () {});
        }
    </script>
    <script>window.hsnSearchEndpoint = <?= json_encode(\App\Core\Controller::url('/api/hsn/search'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
    <script src="<?= \App\Core\Controller::assetUrl('/assets/js/hsn-selector.js') ?>"></script>
    <script src="<?= \App\Core\Controller::assetUrl('/assets/js/qrcode.min.js') ?>" defer></script>

    <?php if (($currentModule ?? '') !== 'staff' && !empty($flashWarning) && !empty($flashWarningCancelUrl)): ?>
        <!-- FLASH ALERT POPUP MODAL -->
        <div class="modal fade" id="modalFlashAlertPopup" tabindex="-1" aria-hidden="true" style="z-index: 1090;">
            <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
                <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
                    <div class="modal-body p-0">
                        <div class="mb-3">
                            <?php if (!empty($flashError)): ?>
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger" style="width: 64px; height: 64px;">
                                    <i class="bi bi-exclamation-octagon-fill fs-1"></i>
                                </span>
                            <?php elseif (!empty($flashWarning)): ?>
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis" style="width: 64px; height: 64px;">
                                    <i class="bi bi-exclamation-triangle-fill fs-1"></i>
                                </span>
                            <?php else: ?>
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success-subtle text-success" style="width: 64px; height: 64px;">
                                    <i class="bi bi-check-circle-fill fs-1"></i>
                                </span>
                            <?php endif; ?>
                        </div>
                        <h5 class="fw-bold text-dark mb-2">
                            <?= !empty($flashError) ? 'Notice' : (!empty($flashWarning) ? 'Warning' : 'Success') ?>
                        </h5>
                        <p class="text-secondary small mb-4">
                            <?= nl2br(htmlspecialchars($flashError ?: ($flashWarning ?: $flashSuccess))) ?>
                        </p>
                        <?php if (!empty($flashWarning) && !empty($flashWarningCancelUrl)): ?>
                            <div class="d-flex gap-2">
                                <a href="<?= htmlspecialchars($flashWarningCancelUrl) ?>" class="btn btn-outline-secondary w-50 rounded-pill py-2 fw-semibold">
                                    Cancel
                                </a>
                                <button type="button" class="btn btn-warning text-dark w-50 rounded-pill py-2 fw-semibold shadow-sm" data-bs-dismiss="modal">
                                    OK
                                </button>
                            </div>
                        <?php else: ?>
                            <button type="button" class="btn <?= !empty($flashError) ? 'btn-danger' : (!empty($flashWarning) ? 'btn-warning text-dark' : 'btn-primary') ?> w-100 rounded-pill py-2 fw-semibold shadow-sm" data-bs-dismiss="modal">
                                OK
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var el = document.getElementById('modalFlashAlertPopup');
                if (el && typeof bootstrap !== 'undefined') {
                    new bootstrap.Modal(el).show();
                }
            });
        </script>
    <?php endif; ?>

    <?php
    $modalConcerns = \App\Core\Auth::check() ? \App\Core\Auth::getUserConcerns(\App\Core\Auth::id()) : [];
    if (count($modalConcerns) > 1):
        ?>
    <!-- LOCATION / CONCERN SWITCHER POPUP MODAL -->
    <div class="modal fade" id="modalStaffLocationPopup" tabindex="-1" aria-labelledby="modalStaffLocationPopupLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content shadow-lg border-0" style="border-radius: 1.25rem; overflow: hidden;">
                <div class="modal-header bg-dark text-white p-3 px-4 border-0">
                    <div class="d-flex align-items-center gap-2.5">
                        <div class="rounded-circle bg-primary bg-opacity-25 p-2 text-primary d-flex align-items-center justify-content-center">
                            <i class="bi bi-buildings-fill fs-5"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold text-white mb-0" id="modalStaffLocationPopupLabel">Select Authorized Concern</h5>
                            <small class="text-secondary">Switch workspace to view dashboard and permitted modules</small>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4 bg-light">
                    <p class="text-secondary small mb-3">
                        You have authorized access to <strong><?= count($modalConcerns) ?></strong> business concerns. Click on any concern to load its dashboard:
                    </p>
                    <div class="row g-3">
                        <?php
                        foreach ($modalConcerns as $con):
                            $isCur = ($currentConcern && $currentConcern['id'] == $con['id']);
                            $conIsShop = \App\Core\Auth::isShopConcern((int) $con['id']);
                            ?>
                            <div class="col-md-6 col-12">
                                <a href="<?= \App\Core\Controller::url('/switch-concern?id=' . $con['id']) ?>" class="text-decoration-none d-block h-100">
                                    <div class="card h-100 border-2 <?= $isCur ? 'border-primary shadow-sm bg-white' : 'border-light-subtle bg-white' ?> rounded-4 p-3.5 transition-all hover-shadow">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <span class="badge font-monospace <?= $conIsShop ? 'bg-success' : 'bg-primary' ?>">
                                                <?= htmlspecialchars($con['code']) ?>
                                            </span>
                                            <?php if ($isCur): ?>
                                                <span class="badge bg-primary text-white"><i class="bi bi-check-circle-fill me-1"></i> Current Active</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border">Switch <i class="bi bi-arrow-right ms-1"></i></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="d-flex align-items-center gap-3 my-2">
                                            <div class="rounded-3 p-2.5 <?= $conIsShop ? 'bg-success bg-opacity-10 text-success' : 'bg-primary bg-opacity-10 text-primary' ?>">
                                                <i class="bi <?= $conIsShop ? 'bi-shop fs-3' : 'bi-building-gear fs-3' ?>"></i>
                                            </div>
                                            <div>
                                                <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($con['name']) ?></h6>
                                                <small class="text-muted d-block" style="font-size: 0.76rem;">
                                                    <i class="bi bi-speedometer2 text-primary me-1"></i> Open Concern Dashboard
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="modal-footer bg-white py-2.5 px-4 justify-content-between border-top">
                    <small class="text-muted">Logged in as <?= htmlspecialchars(\App\Core\Auth::user()['name'] ?? '') ?></small>
                    <button type="button" class="btn btn-secondary rounded-pill px-4 btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <div class="modal fade" id="modalUniversalQrFinder" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px; overflow: hidden;">
                <div class="modal-header border-0 py-3 px-4" style="background: var(--sidebar-bg); color: #fff;">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-flex align-items-center justify-content-center rounded-3" style="width: 40px; height: 40px; background: var(--primary); color: #fff;">
                            <i class="bi bi-qr-code-scan fs-5"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold mb-0" style="font-size: 1.05rem;">Universal QR Status Finder</h5>
                            <div style="font-size: 0.78rem; opacity: 0.8;">Instant full lifecycle &amp; current location tracker across all inventory modules</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4" style="background: var(--page-bg);">
                    <div class="bg-white border rounded-3 p-3 shadow-sm mb-3">
                        <label for="qrFinderInput" class="form-label fw-bold text-uppercase mb-2" style="font-size: 0.72rem; letter-spacing: 0.04em; color: var(--primary);">
                            <i class="bi bi-upc-scan me-1"></i> Scan or Enter Any QR Code / Barcode / Number
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" id="qrFinderInput" class="form-control border-start-0" placeholder="e.g. AST-PRD-0001, GRMV001, COT-R-00, BATCH..." autocomplete="off">
                            <button type="button" id="qrFinderTraceBtn" class="btn btn-primary fw-semibold px-3">
                                <i class="bi bi-geo-alt-fill me-1"></i> Trace Status
                            </button>
                            <button type="button" id="qrFinderRefreshBtn" class="btn btn-outline-secondary" title="Refresh / Reset to empty">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>
                            <button type="button" id="qrFinderClearBtn" class="btn btn-outline-secondary" title="Clear">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <div class="text-muted mt-2 mb-2" style="font-size: 0.76rem;">
                            <i class="bi bi-info-circle me-1"></i> Supports: Equipment &amp; Assets (AST-...), Fabric Roll labels, QC garment tags, Warehouse QRs, Batches, Invoices &amp; Damages.
                        </div>
                        <button type="button" id="qrFinderCamBtn" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                            <i class="bi bi-camera me-1"></i> Scan with Camera
                        </button>
                        <div id="qrFinderCameraWrap" class="d-none mt-3 border rounded-3 p-2 bg-dark">
                            <div id="qrFinderReader" style="width: 100%; max-width: 360px; margin: 0 auto;"></div>
                        </div>
                    </div>
                    <div id="qrFinderResultBody">
                        <div class="text-center py-5 bg-white border rounded-3">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width:52px;height:52px;background:var(--primary-light);color:var(--primary);">
                                <i class="bi bi-compass fs-3"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1">Ready to Find Item Status</h6>
                            <p class="text-muted small mx-auto mb-0" style="max-width:420px;">
                                Scan any sticker with a barcode reader or type the identifier above to reveal which concern owns it, product details, and its historical journey.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-white border-top py-2.5 px-4 justify-content-between">
                    <small class="text-success fw-medium"><i class="bi bi-shield-check me-1"></i> Live database synchronization enabled</small>
                    <div class="d-flex align-items-center gap-2">
                        <a id="qrFinderOpenLink" href="#" class="btn btn-sm btn-outline-primary rounded-pill px-3 d-none">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Open Module
                        </a>
                        <button type="button" class="btn btn-secondary rounded-pill px-4 btn-sm" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        window.qrFinderEndpoint = <?= json_encode(\App\Core\Controller::url('/api/qr-finder/trace'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        window.qrFinderBaseUrl = <?= json_encode(\App\Core\Controller::url(''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        window.qrFinderScannerScript = <?= json_encode(\App\Core\Controller::assetUrl('/assets/js/html5-qrcode.min.js'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        window.qrFinderGenerateLabelUrl = <?= json_encode(\App\Core\Controller::url('/m/label_generation/generate'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        window.qrFinderCsrfToken = <?= json_encode(\App\Core\Auth::csrfToken(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        window.qrFinderCanPrintLabel = <?= json_encode(
            \App\Core\Auth::isSuperAdmin()
            || \App\Core\Auth::can('label_generation', 'add')
            || \App\Core\Auth::can('stitching_wastage', 'view')
            || \App\Core\Auth::can('product_adding', 'view')
            || \App\Core\Auth::can('stocks', 'view')
        ) ?>;
    </script>
    <script src="<?= \App\Core\Controller::assetUrl('/assets/js/qr-finder.js') ?>" defer></script>
    <script src="<?= \App\Core\Controller::assetUrl('/assets/js/money-formatter.js') ?>" defer></script>
    <script>
        (function () {
            const STORAGE_KEY = 'grm_sidebar_collapsed';
            const toggleBtn = document.getElementById('btnSidebarToggle');
            function applySidebarState(collapsed) {
                document.body.classList.toggle('sidebar-collapsed', collapsed);
                if (toggleBtn) {
                    toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    toggleBtn.title = collapsed ? 'Open Sidebar' : 'Close Sidebar';
                    const icon = toggleBtn.querySelector('i');
                    if (icon) {
                        icon.className = collapsed ? 'bi bi-layout-sidebar' : 'bi bi-layout-sidebar-inset';
                    }
                }
            }
            try {
                if (localStorage.getItem(STORAGE_KEY) === '1') {
                    applySidebarState(true);
                }
            } catch (e) {}
            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    const nextCollapsed = !document.body.classList.contains('sidebar-collapsed');
                    applySidebarState(nextCollapsed);
                    try {
                        localStorage.setItem(STORAGE_KEY, nextCollapsed ? '1' : '0');
                    } catch (e) {}
                });
            }

            function measureCellTextWidth(cell) {
                const canvas = measureCellTextWidth._canvas || (measureCellTextWidth._canvas = document.createElement('canvas'));
                const ctx = canvas.getContext('2d');
                let maxPx = 48;
                const elements = cell.querySelectorAll('input, select, textarea');
                if (elements.length > 0) {
                    elements.forEach(el => {
                        let text = '';
                        if (el.tagName === 'SELECT') {
                            const opt = el.options[el.selectedIndex];
                            text = opt ? opt.text : (el.value || '');
                        } else {
                            text = el.value || el.placeholder || '';
                        }
                        if (!text) return;
                        const style = window.getComputedStyle(el);
                        ctx.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
                        const w = ctx.measureText(text).width + 38;
                        if (w > maxPx) maxPx = w;
                    });
                } else {
                    const text = (cell.textContent || '').trim();
                    if (text) {
                        const style = window.getComputedStyle(cell);
                        ctx.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
                        maxPx = Math.max(maxPx, ctx.measureText(text).width + 24);
                    }
                }
                return Math.min(340, Math.max(64, Math.ceil(maxPx)));
            }

            function attachColumnResizers(table) {
                if (!table || table.dataset.grmResizableInit === '1') return;
                const headerRow = table.querySelector('thead tr');
                if (!headerRow) return;
                const ths = Array.from(headerRow.children).filter(el => el.tagName === 'TH');
                if (ths.length < 2) return;
                table.dataset.grmResizableInit = '1';

                const scrollContainer = table.closest('.fg-variant-matrix-scroll, .table-responsive');

                function lockColumnWidths() {
                    if (table.dataset.grmWidthsLocked === '1') return;
                    const currentWidths = ths.map(th => Math.max(44, Math.round(th.getBoundingClientRect().width)));
                    ths.forEach((th, idx) => {
                        th.dataset.grmOrigWidth = String(currentWidths[idx]);
                        th.style.width = currentWidths[idx] + 'px';
                        th.style.minWidth = currentWidths[idx] + 'px';
                    });
                    table.style.tableLayout = 'fixed';
                    table.style.width = currentWidths.reduce((a, b) => a + b, 0) + 'px';
                    table.style.minWidth = '100%';
                    if (scrollContainer) {
                        scrollContainer.style.overflowX = 'auto';
                    }
                    table.dataset.grmWidthsLocked = '1';
                }

                function setColumnWidth(colIndex, newWidth) {
                    lockColumnWidths();
                    const clamped = Math.max(44, Math.round(newWidth));
                    const th = ths[colIndex];
                    if (!th) return;
                    th.style.width = clamped + 'px';
                    th.style.minWidth = clamped + 'px';
                    const total = ths.reduce((sum, h) => sum + parseFloat(h.style.width || h.getBoundingClientRect().width), 0);
                    table.style.width = Math.round(total) + 'px';
                }

                ths.forEach((th, colIndex) => {
                    th.classList.add('grm-resizable-th');
                    const handle = document.createElement('span');
                    handle.className = 'grm-col-resizer';
                    handle.title = 'Drag to resize column, or double-click to expand/reset';
                    th.appendChild(handle);

                    handle.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        lockColumnWidths();
                        const startX = e.clientX;
                        const startWidth = parseFloat(th.style.width) || th.getBoundingClientRect().width;
                        handle.classList.add('is-resizing');

                        function onMouseMove(moveEvent) {
                            const delta = moveEvent.clientX - startX;
                            setColumnWidth(colIndex, startWidth + delta);
                        }
                        function onMouseUp() {
                            handle.classList.remove('is-resizing');
                            document.removeEventListener('mousemove', onMouseMove);
                            document.removeEventListener('mouseup', onMouseUp);
                        }
                        document.addEventListener('mousemove', onMouseMove);
                        document.addEventListener('mouseup', onMouseUp);
                    });

                    function toggleExpandColumn(e) {
                        if (e.target.closest('input, select, button, a')) return;
                        lockColumnWidths();
                        const isExpanded = th.dataset.grmExpanded === '1';
                        if (isExpanded) {
                            const orig = parseFloat(th.dataset.grmOrigWidth || '80');
                            setColumnWidth(colIndex, orig);
                            th.dataset.grmExpanded = '0';
                        } else {
                            let targetWidth = measureCellTextWidth(th);
                            table.querySelectorAll('tbody tr').forEach(tr => {
                                const td = tr.children[colIndex];
                                if (td) {
                                    targetWidth = Math.max(targetWidth, measureCellTextWidth(td));
                                }
                            });
                            setColumnWidth(colIndex, targetWidth);
                            th.dataset.grmExpanded = '1';
                        }
                    }

                    handle.addEventListener('dblclick', function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        toggleExpandColumn(e);
                    });
                    th.addEventListener('dblclick', toggleExpandColumn);
                });
            }

            function scanResizableTables() {
                document.querySelectorAll('.fg-variant-matrix, .table-responsive > table.table').forEach(attachColumnResizers);
            }

            document.addEventListener('DOMContentLoaded', function () {
                scanResizableTables();
                const observer = new MutationObserver(function () {
                    scanResizableTables();
                });
                observer.observe(document.body, { childList: true, subtree: true });
            });
        })();
    </script>
</body>
</html>
