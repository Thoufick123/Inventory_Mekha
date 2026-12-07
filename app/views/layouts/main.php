<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?> - GRM Inventory</title>
    
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="<?= \App\Core\Controller::url('/assets/css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::url('/assets/css/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::url('/assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::url('/assets/css/reports.css') ?>">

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
                if ($m['code'] === 'variants' || $m['code'] === 'suppliers' || $m['code'] === 'customers' || $m['code'] === 'purchase_damage' || $m['code'] === 'label_generation' || $m['code'] === 'concern_dashboard' || $m['code'] === 'admin_concerns' || $m['code'] === 'dispatch' || $m['group_name'] === 'Masters') continue;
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
                if ($groupName === 'Staff' || $groupName === 'Masters') continue;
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
                            continue; // skip separate cash entry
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
                <div class="nav-group-title"><?= htmlspecialchars($groupName) ?></div>
                <?php foreach ($mods as $m): 
                    $href = \App\Core\Controller::url('/m/' . $m['code']);
                    if ($m['code'] === 'admin_dashboard') $href = \App\Core\Controller::url('/admin/dashboard');
                    if ($m['code'] === 'admin_concerns') $href = \App\Core\Controller::url('/admin/concerns');
                    if ($m['code'] === 'admin_assets') $href = \App\Core\Controller::url('/admin/assets');
                    if ($m['code'] === 'export_center') {
                        $href = \App\Core\Controller::url($isSuperAdmin ? '/admin/export-center' : '/m/export-center');
                    }
                    if ($m['code'] === 'concern_dashboard') $href = \App\Core\Controller::url('/dashboard');
                    if ($m['code'] === 'catalog_program') $href = \App\Core\Controller::url('/production/catalog');
                    if ($m['code'] === 'catalog_mapping') $href = \App\Core\Controller::url('/production/catalog-mapping');
                    if ($m['code'] === 'cutting_wastage') $href = \App\Core\Controller::url('/production/cutting');
                    if ($m['code'] === 'stitching_wastage') $href = \App\Core\Controller::url('/production/stitching');
                    if ($m['code'] === 'qc_stocks') $href = \App\Core\Controller::url('/production/qc');
                    if ($m['code'] === 'return_exchange') $href = \App\Core\Controller::url('/m/return_exchange');
                    if ($m['code'] === 'request') $href = \App\Core\Controller::url('/production/stock-requests');
                    if ($m['code'] === 'outward') $href = \App\Core\Controller::url('/production/outward');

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
                        $isActive = (isset($currentModule) && $currentModule === 'export_center')
                            || str_contains($activeRoute, $exportRoute);
                    } elseif ($m['code'] === 'qc_stocks') {
                        $isActive = (isset($currentModule) && in_array($currentModule, ['qc_stocks', 'qc'])) || 
                                    (str_contains($activeRoute, 'qc'));
                    } else {
                        $isActive = (isset($currentModule) && $currentModule === $m['code']) || 
                                    (bool)preg_match('#(?:^|/m/)' . preg_quote($m['code'], '#') . '(?:/|$)#', $activeRoute);
                    }
                ?>
                    <?php if ($m['code'] === 'export_center'): ?>
                        <a href="<?= $href ?>" class="nav-link <?= $isActive ? 'active' : '' ?>">
                            <i class="bi <?= htmlspecialchars($m['icon'] ?? 'bi-cloud-download') ?>"></i>
                            <span><?= htmlspecialchars($m['name']) ?></span>
                        </a>
                        <a href="<?= \App\Core\Controller::url($isSuperAdmin ? '/admin/printer-config' : '/m/printer-config') ?>" class="nav-link <?= (isset($currentModule) && $currentModule === 'printer_config') ? 'active' : '' ?>">
                            <i class="bi bi-printer-fill"></i>
                            <span>Sticker Printer Config</span>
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
                        <a href="<?= \App\Core\Controller::url('/system/settings?tab=backup') ?>" class="nav-link <?= str_contains($activeRoute, '/system/settings') && $settingsTab === 'backup' ? 'active' : '' ?>">
                            <i class="bi bi-gear"></i>
                            <span>Backup</span>
                        </a>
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
            <?php if ($showStaffModule):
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
                <?php if ($isSuperAdmin && $selectedConcernId === null): ?>
                <a href="<?= \App\Core\Controller::url('/admin/concerns') ?>" class="nav-sublink <?= $isConcernsActive ? 'active' : '' ?>">
                    <span>Concern Management</span>
                </a>
                <?php endif; ?>
                <?php if ($isSuperAdmin || \App\Core\Auth::can('staff', 'view')): ?>
                <a href="<?= \App\Core\Controller::url('/m/staff/roles') ?>" class="nav-sublink <?= $isRolesActive ? 'active' : '' ?>">
                    <span>Role Creation</span>
                </a>
                <?php endif; ?>
                <?php if ($isSuperAdmin || \App\Core\Auth::can('staff', 'add')): ?>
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
                <span class="navbar-page-title" title="<?= htmlspecialchars($pageTitle ?? 'Inventory') ?>"><?= htmlspecialchars($pageTitle ?? 'Inventory') ?></span>
                
                <?php if ($isSuperAdmin): ?>
                    <span class="super-pill">
                        <i class="bi bi-shield-check"></i> Super Admin
                    </span>

                    <!-- CONCERN SWITCHER FOR SUPER ADMIN -->
                    <?php
                        $switcherConcerns = \App\Core\Auth::allConcerns();
                        $isConsolidated = ($currentConcern === null || (isset($_SESSION['super_admin_concern_id']) && (int)$_SESSION['super_admin_concern_id'] === 0));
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
                            <?php foreach ($switcherConcerns as $con): 
                                $isSel = !$isConsolidated && $currentConcern && ((int)$currentConcern['id'] === (int)$con['id']);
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
                                    <?php foreach ($userConcerns as $con): 
                                        $isSel = ($currentConcern && $currentConcern['id'] == $con['id']);
                                        $conIsShop = \App\Core\Auth::isShopConcern((int)$con['id']);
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
    <script src="<?= \App\Core\Controller::url('/assets/js/bootstrap.bundle.min.js') ?>"></script>
    <script>window.hsnSearchEndpoint = <?= json_encode(\App\Core\Controller::url('/api/hsn/search'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;</script>
    <script src="<?= \App\Core\Controller::url('/assets/js/hsn-selector.js?v=' . (@filemtime(dirname(__DIR__, 2) . '/public/assets/js/hsn-selector.js') ?: '20261127')) ?>"></script>
    <script src="<?= \App\Core\Controller::url('/assets/js/qrcode.min.js') ?>"></script>
    <script src="<?= \App\Core\Controller::url('/assets/js/html5-qrcode.min.js') ?>"></script>

    <?php if (($currentModule ?? '') !== 'staff' && (!empty($flashError) || !empty($flashWarning) || !empty($flashSuccess))): ?>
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
                        <button type="button" class="btn <?= !empty($flashError) ? 'btn-danger' : (!empty($flashWarning) ? 'btn-warning text-dark' : 'btn-primary') ?> w-100 rounded-pill py-2 fw-semibold shadow-sm" data-bs-dismiss="modal">
                            OK
                        </button>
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
                        <?php foreach ($modalConcerns as $con): 
                            $isCur = ($currentConcern && $currentConcern['id'] == $con['id']);
                            $conIsShop = \App\Core\Auth::isShopConcern((int)$con['id']);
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
    <script>
    (function () {
        const priceFieldPattern = /(price|mrp|cost|amount|balance|salary|wage|rate|subtotal|taxable|gst_amount|refund|charge|valuation|value|discount)/i;
        const nonMoneyPattern = /(qty|quantity|weight|percent|percentage|gst.?rate|tax.?rate|rate.?percent|shipping.?rate)/i;
        const normalizedPriceInputs = new WeakSet();

        function formatRupeeText(text) {
            return text.replace(/(₹\s*)([+-]?)([0-9][0-9,]*(?:\.[0-9]+)?)/g, function (_, prefix, sign, rawAmount) {
                const amount = Number(rawAmount.replace(/,/g, ''));
                if (!Number.isFinite(amount)) return prefix + sign + rawAmount;
                const rounded = roundRupee(sign === '-' ? -amount : amount);
                return prefix + (rounded < 0 ? '-' : sign === '+' ? '+' : '')
                    + new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(Math.abs(rounded));
            });
        }

        function roundRupee(amount) {
            return amount < 0 ? -Math.floor(Math.abs(amount) + 0.5) : Math.floor(amount + 0.5);
        }

        function formatTextNode(node) {
            if (node.nodeType === Node.TEXT_NODE && node.nodeValue && node.nodeValue.indexOf('₹') !== -1) {
                const formatted = formatRupeeText(node.nodeValue);
                if (formatted !== node.nodeValue) node.nodeValue = formatted;
            }
        }

        function isPercentageDiscount(input) {
            if (!/discount/i.test([input.name, input.id].join(' '))) return false;
            const scope = input.closest('.row') || input.form;
            const typeInput = scope && scope.querySelector('[name*="discount_type"], [name*="discount_mode"]');
            return !!(typeInput && /percent/i.test(typeInput.value));
        }

        function normalizePriceInput(input) {
            if (input.type !== 'number' && input.type !== 'text') return;
            if (normalizedPriceInputs.has(input)) return;
            const identifier = [input.name, input.id, input.getAttribute('aria-label'), input.placeholder].join(' ');
            if (!priceFieldPattern.test(identifier) || nonMoneyPattern.test(identifier)) return;
            normalizedPriceInputs.add(input);
            if (input.type === 'number') input.step = 'any';
            else input.inputMode = 'numeric';
            function roundValue() {
                if (isPercentageDiscount(input)) return;
                const numericValue = Number(input.value.replace(/,/g, '').replace(/^₹\s*/, ''));
                if (input.value !== '' && Number.isFinite(numericValue)) {
                    input.value = String(roundRupee(numericValue));
                }
            }
            input.addEventListener('blur', roundValue);
            input.addEventListener('change', roundValue);
        }

        function processElement(element) {
            if (element.nodeType === Node.TEXT_NODE) {
                formatTextNode(element);
                return;
            }
            if (element.nodeType !== Node.ELEMENT_NODE) return;
            if (element.matches('input[type="number"], input[type="text"]')) normalizePriceInput(element);
            element.querySelectorAll('input[type="number"], input[type="text"]').forEach(normalizePriceInput);
            const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
            let node;
            while ((node = walker.nextNode())) formatTextNode(node);
        }

        document.querySelectorAll('input[type="number"], input[type="text"]').forEach(normalizePriceInput);
        processElement(document.body);
        document.querySelectorAll('[name*="discount_type"], [name*="discount_mode"]').forEach(function (typeInput) {
            typeInput.addEventListener('change', function () {
                const scope = typeInput.closest('.row') || typeInput.form;
                const discountValue = scope && scope.querySelector('[name*="discount_value"], [name*="discount_rate"]');
                if (discountValue && discountValue.type === 'number') {
                    discountValue.step = /percent/i.test(typeInput.value) ? 'any' : '1';
                }
            });
        });
        document.addEventListener('submit', function (event) {
            event.target.querySelectorAll('input[type="number"], input[type="text"]').forEach(function (input) {
                if (input.type !== 'number' && input.type !== 'text') return;
                const identifier = [input.name, input.id, input.getAttribute('aria-label'), input.placeholder].join(' ');
                if (!priceFieldPattern.test(identifier) || nonMoneyPattern.test(identifier) || isPercentageDiscount(input)) return;
                const numericValue = Number(input.value.replace(/,/g, '').replace(/^₹\s*/, ''));
                if (input.value !== '' && Number.isFinite(numericValue)) {
                    input.value = String(roundRupee(numericValue));
                }
            });
        }, true);
        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                if (mutation.type === 'characterData') {
                    formatTextNode(mutation.target);
                } else {
                    mutation.addedNodes.forEach(processElement);
                }
            });
        }).observe(document.body, { childList: true, characterData: true, subtree: true });
    })();
    </script>
</body>
</html>
