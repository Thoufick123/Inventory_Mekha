<?php
// app/views/concern/staff_roles.php - Staff Role & Module CRUD Permissions Matrix
$totalStaff = count($staffMembers);
$activeUsers = count(array_filter($staffMembers, fn($s) => !empty($s['user_id'])));
$multiConcernUsers = 0;
foreach ($staffMembers as $s) {
    if (!empty($s['user_id']) && isset($userConcernsMap[$s['user_id']]) && count($userConcernsMap[$s['user_id']]) > 1) {
        $multiConcernUsers++;
    }
}
$totalRoles = count($allRoles);

// Group modules by category matching concern provisioning & sidebar order
$groupOrder = ['Purchase', 'Production', 'Stock', 'Shop', 'Sales', 'Finance', 'Administration', 'Staff'];
$groupedModules = [];
foreach ($modules as $m) {
    if (in_array($m['code'], ['cash', 'expense'], true)) continue;
    if (($m['group_name'] ?? '') === 'Super Admin') continue;
    if ($m['code'] === 'concern_dashboard' || ($m['group_name'] ?? '') === 'Dashboard') continue;
    if ($m['code'] === 'variants' || ($m['group_name'] ?? '') === 'Masters') continue;
    if (in_array($m['code'], ['label_generation', 'batch', 'dispatch', 'suppliers', 'purchase_damage', 'staff_create', 'staff_roles', 'admin_reports'], true)) continue;
    if ($m['code'] === 'catalog_mapping') {
        $m['name'] = 'Catalog Management';
    }
    $grp = $m['group_name'] ?: 'General';
    $groupedModules[$grp][] = $m;
}
$orderedGrouped = [];
foreach ($groupOrder as $grpKey) {
    if (!empty($groupedModules[$grpKey])) {
        $orderedGrouped[$grpKey] = $groupedModules[$grpKey];
        unset($groupedModules[$grpKey]);
    }
}
foreach ($groupedModules as $grpKey => $grpMods) {
    $orderedGrouped[$grpKey] = $grpMods;
}
foreach ($orderedGrouped as &$grpMods) {
    usort($grpMods, static fn($a, $b) => ((int)($a['sort_order'] ?? 0)) <=> ((int)($b['sort_order'] ?? 0)));
}
unset($grpMods);
$groupedModules = $orderedGrouped;

$activeTab = $activeTab ?? 'staff';
?>

<div class="container-fluid px-0">
    <!-- Quick Stats Cards -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <small class="text-muted text-uppercase fw-semibold" style="font-size: 0.72rem;">Total Staff</small>
                        <h3 class="fw-bold text-dark mb-0 mt-1"><?= $totalStaff ?></h3>
                    </div>
                    <div style="width: 44px; height: 44px; background: var(--primary-light); color: var(--primary); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                        <i class="bi bi-people"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <small class="text-muted text-uppercase fw-semibold" style="font-size: 0.72rem;">Logins Active</small>
                        <h3 class="fw-bold text-success mb-0 mt-1"><?= $activeUsers ?></h3>
                    </div>
                    <div style="width: 44px; height: 44px; background: #ecfdf5; color: #059669; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                        <i class="bi bi-person-check-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <small class="text-muted text-uppercase fw-semibold" style="font-size: 0.72rem;">Multi-Concern Authorized</small>
                        <h3 class="fw-bold text-primary mb-0 mt-1"><?= $multiConcernUsers ?></h3>
                    </div>
                    <div style="width: 44px; height: 44px; background: var(--primary-light); color: var(--primary); border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                        <i class="bi bi-buildings-fill"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white h-100">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <small class="text-muted text-uppercase fw-semibold" style="font-size: 0.72rem;">Configured Roles</small>
                        <div class="d-flex align-items-baseline gap-2 mt-1">
                            <h3 class="fw-bold text-dark mb-0"><?= $totalRoles ?></h3>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-0.5" style="font-size: 0.72rem;" title="Roles currently assigned to staff/users">
                                <i class="bi bi-shield-check me-0.5"></i> <?= $assignedRolesCount ?? 0 ?> Assigned
                            </span>
                        </div>
                        <small class="text-muted d-block mt-1" style="font-size: 0.7rem;">
                            <?= $unassignedRolesCount ?? 0 ?> unassigned &bull; <?= $staffWithRolesCount ?? 0 ?> staff assigned
                        </small>
                    </div>
                    <div style="width: 44px; height: 44px; background: #fffbeb; color: #d97706; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                        <i class="bi bi-shield-check"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Toolbar Card -->
    <?php
    $exportTitle = 'Export Staff Roles & Module CRUD Permissions (Excel, PDF, CSV)';
    $exportSubtitle = '';
    $exportUrl = \App\Core\Controller::url('/m/staff/export_roles');
    $currentModule = 'staff';
    $prefix = 'stf_role_exp';
    include dirname(__DIR__) . '/partials/export_card.php';
    ?>

    <div class="main-content-wrapper">
        <?php if ($activeTab !== 'matrix'): ?>
        <!-- ======================================================== -->
        <!-- CONFIGURED ROLES DIRECTORY                               -->
        <!-- ======================================================== -->
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-3 border-bottom">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-0.5">
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                                <i class="bi bi-shield-check me-1"></i> System Role Catalog
                            </span>
                            <h5 class="fw-bold text-dark mb-0">Configured System Roles</h5>
                        </div>
                        <p class="text-secondary small mb-0">
                            Listing of all <?= count($allRoles) ?> created roles, their access scope, and how many staff members are assigned to each role.
                        </p>
                    </div>
                    <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('staff', 'add')): ?>
                    <a href="<?= \App\Core\Controller::url('/m/staff/roles/create') ?>" class="btn btn-sm btn-primary fw-semibold shadow-sm">
                        <i class="bi bi-plus-lg me-1"></i> Create Role
                    </a>
                    <?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light text-uppercase text-secondary" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                            <tr>
                                <th class="ps-4 py-3" style="width: 24%;">Role Name</th>
                                <th class="py-3" style="width: 18%;">Scope / Concern</th>
                                <th class="py-3" style="width: 22%;">Assigned Staff (Count)</th>
                                <th class="py-3">Description</th>
                                <th class="text-end pe-4 py-3 text-nowrap" style="width: 140px; min-width: 140px; white-space: nowrap;">Action</th>
                            </tr>
                        </thead>
                        <tbody class="border-top-0">
                            <?php if (empty($allRoles)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-muted">
                                        <i class="bi bi-shield-x fs-2 d-block mb-2 text-secondary opacity-50"></i>
                                        No configured roles found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($allRoles as $idx => $r): 
                                    $displayNo = $idx + 1;
                                    $r['display_no'] = $displayNo;
                                    $sc = (int)($r['assigned_staff_count'] ?? 0);
                                    $uc = (int)($r['assigned_users_count'] ?? 0);
                                    $isPrimaryAdmin = (int)$r['id'] === 1;
                                ?>
                                    <tr>
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center gap-2.5">
                                                <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-xs" 
                                                     style="width: 36px; height: 36px; background: #fef3c7; color: #d97706; font-size: 0.95rem; flex-shrink: 0;">
                                                    <i class="bi bi-shield-fill-check"></i>
                                                </div>
                                                <div>
                                                    <div class="fw-bold text-dark d-flex align-items-center gap-1.5">
                                                        <?= htmlspecialchars($r['name']) ?>
                                                        <?php if ($isPrimaryAdmin): ?>
                                                            <span class="badge bg-dark" style="font-size: 0.65rem;">System Master</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <small class="text-muted font-monospace" style="font-size: 0.72rem;">Role #<?= $displayNo ?></small>
                                                    <span class="badge <?= ($r['status'] ?? 'active') === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?>" style="font-size: 0.65rem;">
                                                        <?= htmlspecialchars(ucfirst($r['status'] ?? 'active')) ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if (!empty($r['concern_id'])): ?>
                                                <span class="badge bg-primary font-monospace" style="font-size: 0.72rem;">
                                                    <?= htmlspecialchars($r['concern_code'] ?? 'CON') ?>
                                                </span>
                                                <small class="d-block text-secondary mt-0.5"><?= htmlspecialchars($r['concern_name'] ?? 'Concern #' . $r['concern_id']) ?></small>
                                            <?php else: ?>
                                                <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" style="font-size: 0.72rem;">
                                                    <i class="bi bi-globe me-0.5"></i> Global (All Concerns)
                                                </span>
                                                <small class="d-block text-muted mt-0.5">Available for all business units</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($sc > 0 || $uc > 0): ?>
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2.5 py-1.5 fw-bold d-inline-flex align-items-center gap-1" style="font-size: 0.76rem;">
                                                    <i class="bi bi-people-fill text-success"></i> <?= $sc ?> Staff Assigned <?= ($uc > $sc ? "({$uc} Users)" : '') ?>
                                                </span>
                                                <?php if (!empty($r['assigned_staff_names'])): ?>
                                                    <div class="small text-muted mt-1 font-monospace" style="font-size: 0.72rem;" title="Assigned staff members">
                                                        <i class="bi bi-person text-secondary me-0.5"></i> <?= htmlspecialchars($r['assigned_staff_names']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border px-2.5 py-1.5 d-inline-flex align-items-center gap-1" style="font-size: 0.74rem;">
                                                    <i class="bi bi-dash-circle text-secondary"></i> 0 Staff (Unassigned)
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="small text-secondary">
                                                <?= htmlspecialchars($r['description'] ?: 'Standard operational permissions.') ?>
                                            </span>
                                        </td>
                                        <td class="text-end pe-4 text-nowrap" style="width: 140px; min-width: 140px; white-space: nowrap;">
                                            <div class="d-inline-flex align-items-center gap-1.5 flex-nowrap justify-content-end" style="white-space: nowrap;">
                                                <!-- 1. View Role Details & Access (Read) -->
                                                <button type="button" class="btn btn-xs btn-outline-info" 
                                                        onclick='openViewRoleModal(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' 
                                                        title="View Role & Module Permissions">
                                                    <i class="bi bi-eye"></i>
                                                </button>

                                                <!-- 2. Edit Role & Permissions (Update) -->
                                                <?php if (!$isPrimaryAdmin && \App\Core\Auth::can('staff', 'edit')): ?>
                                                    <button type="button" class="btn btn-xs btn-outline-primary" 
                                                            onclick='openEditRoleModal(<?= json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' 
                                                            title="Edit Role & Permissions">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                <?php elseif ($isPrimaryAdmin): ?>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary opacity-50" disabled title="System Master role cannot be edited">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                <?php endif; ?>

                                                <!-- 3. Delete Role (Delete) -->
                                                <?php if (!$isPrimaryAdmin && \App\Core\Auth::can('staff', 'delete')): ?>
                                                    <form action="<?= \App\Core\Controller::url('/m/staff/roles/delete') ?>" method="POST" class="d-inline m-0 p-0" onsubmit="return confirm('Delete role <?= htmlspecialchars(addslashes($r['name'])) ?>?<?= ($sc > 0 || $uc > 0) ? " Note: " . ($sc ?: $uc) . " assigned staff will be reassigned." : "" ?>');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                                        <button type="submit" class="btn btn-xs btn-outline-danger" title="Delete Role">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php elseif ($isPrimaryAdmin): ?>
                                                    <button type="button" class="btn btn-xs btn-outline-secondary opacity-50" disabled title="System Master role cannot be deleted">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- ======================================================== -->
        <!-- VIEW 3: MODULE CRUD PERMISSIONS MATRIX -->
        <!-- ======================================================== -->
        <div class="mb-3">
            <a href="<?= \App\Core\Controller::url('/m/staff/roles') ?>" class="btn btn-outline-secondary btn-sm shadow-sm">
                <i class="bi bi-arrow-left me-1"></i> Back to Staff Directory & Roles
            </a>
        </div>
        <div class="card border-0 shadow-sm rounded-3 mb-4">
                <div class="card-body p-4">
                    <!-- Role Selector & Header -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pb-3 border-bottom mb-4">
                        <div>
                            <h5 class="fw-bold text-dark mb-1">
                                <i class="bi bi-shield-check text-primary me-1.5"></i> Module CRUD Permissions Matrix
                            </h5>
                            <p class="text-secondary small mb-0">
                                Check or uncheck View, Create, Edit, and Delete operations for each module to enforce granular security across all business units.
                            </p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <label class="small fw-semibold text-secondary text-nowrap">Select Role to Configure:</label>
                            <select class="form-select form-select-sm" style="min-width: 250px;" onchange="window.location.href = '<?= \App\Core\Controller::url('/m/staff/roles?tab=matrix&matrix_role_id=') ?>' + this.value">
                                <?php foreach ($allRoles as $r): 
                                    $sc = (int)($r['assigned_staff_count'] ?? 0);
                                ?>
                                    <option value="<?= $r['id'] ?>" <?= ($selectedRoleId == $r['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($r['name']) ?> (<?= $sc ?> staff) <?= $r['concern_id'] ? '(Concern Specific)' : '(Global)' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Bulk Actions Toolbar -->
                    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 p-2.5 bg-light rounded-3 mb-4 border">
                        <div class="d-flex align-items-center gap-2">
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-xs btn-primary" onclick="setAllPerms(true)">
                                    <i class="bi bi-check-square me-1"></i> Select All (Full Access)
                                </button>
                                <button type="button" class="btn btn-xs btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" title="Select All Options">
                                    <span class="visually-hidden">Toggle Dropdown</span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size: 0.8rem;">
                                    <li><button class="dropdown-item" type="button" onclick="setAllPerms(true)"><i class="bi bi-check-square-fill text-primary me-2"></i>Select All (Full Access)</button></li>
                                    <li><button class="dropdown-item" type="button" onclick="setColumnPerm('view', true)"><i class="bi bi-eye-fill text-primary me-2"></i>Select All View Only</button></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><button class="dropdown-item text-danger" type="button" onclick="setAllPerms(false)"><i class="bi bi-x-circle me-2"></i>Clear All Permissions</button></li>
                                </ul>
                            </div>
                            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="setAllPerms(false)">
                                <i class="bi bi-square me-1"></i> Clear All
                            </button>
                        </div>
                    </div>

                    <!-- Permissions Form -->
                    <form method="POST" action="<?= \App\Core\Controller::url('/m/staff/save-role-permissions') ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                        <input type="hidden" name="role_id" value="<?= $selectedRoleId ?>">

                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0" id="matrixTable">
                                <thead class="bg-light text-uppercase text-secondary" style="font-size: 0.75rem;">
                                    <tr>
                                        <th style="width: 40%; vertical-align: middle;">Module / Feature</th>
                                        <th style="width: 15%;" class="text-center bg-primary bg-opacity-10 text-primary py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <span class="fw-bold"><i class="bi bi-eye-fill me-1"></i> View</span>
                                                    <div class="dropdown d-inline-block">
                                                        <button type="button" class="btn btn-link p-0 text-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.65rem; border: none; text-decoration: none;" title="View Column Options"></button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size: 0.78rem;">
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('view', true)"><i class="bi bi-check2-all text-primary me-2"></i>Select All View</button></li>
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('view', false)"><i class="bi bi-x text-secondary me-2"></i>Deselect All View</button></li>
                                                        </ul>
                                                    </div>
                                                </div>
                                                <input type="checkbox" id="matrix_header_check_view" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="setColumnPerm('view', this.checked)" title="Select all View">
                                            </div>
                                        </th>
                                        <th style="width: 15%;" class="text-center bg-success bg-opacity-10 text-success py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <span class="fw-bold"><i class="bi bi-plus-circle-fill me-1"></i> Create (Add)</span>
                                                    <div class="dropdown d-inline-block">
                                                        <button type="button" class="btn btn-link p-0 text-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.65rem; border: none; text-decoration: none;" title="Create Column Options"></button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size: 0.78rem;">
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('add', true)"><i class="bi bi-check2-all text-success me-2"></i>Select All Create</button></li>
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('add', false)"><i class="bi bi-x text-secondary me-2"></i>Deselect All Create</button></li>
                                                        </ul>
                                                    </div>
                                                </div>
                                                <input type="checkbox" id="matrix_header_check_add" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="setColumnPerm('add', this.checked)" title="Select all Create">
                                            </div>
                                        </th>
                                        <th style="width: 15%;" class="text-center bg-warning bg-opacity-10 text-warning text-dark py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <span class="fw-bold"><i class="bi bi-pencil-fill me-1"></i> Edit (Update)</span>
                                                    <div class="dropdown d-inline-block">
                                                        <button type="button" class="btn btn-link p-0 text-warning text-dark dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.65rem; border: none; text-decoration: none;" title="Edit Column Options"></button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size: 0.78rem;">
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('edit', true)"><i class="bi bi-check2-all text-warning me-2"></i>Select All Edit</button></li>
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('edit', false)"><i class="bi bi-x text-secondary me-2"></i>Deselect All Edit</button></li>
                                                        </ul>
                                                    </div>
                                                </div>
                                                <input type="checkbox" id="matrix_header_check_edit" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="setColumnPerm('edit', this.checked)" title="Select all Edit">
                                            </div>
                                        </th>
                                        <th style="width: 15%;" class="text-center bg-danger bg-opacity-10 text-danger py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <span class="fw-bold"><i class="bi bi-trash-fill me-1"></i> Delete</span>
                                                    <div class="dropdown d-inline-block">
                                                        <button type="button" class="btn btn-link p-0 text-danger dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" style="font-size: 0.65rem; border: none; text-decoration: none;" title="Delete Column Options"></button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size: 0.78rem;">
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('delete', true)"><i class="bi bi-check2-all text-danger me-2"></i>Select All Delete</button></li>
                                                            <li><button class="dropdown-item" type="button" onclick="setColumnPerm('delete', false)"><i class="bi bi-x text-secondary me-2"></i>Deselect All Delete</button></li>
                                                        </ul>
                                                    </div>
                                                </div>
                                                <input type="checkbox" id="matrix_header_check_delete" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="setColumnPerm('delete', this.checked)" title="Select all Delete">
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $selectedRoleObj = null;
                                    foreach ($allRoles as $r) {
                                        if ((int)$r['id'] === (int)$selectedRoleId) {
                                            $selectedRoleObj = $r;
                                            break;
                                        }
                                    }
                                    $roleConcernId = !empty($selectedRoleObj['concern_id']) ? (int)$selectedRoleObj['concern_id'] : 0;
                                    $allowedRoleModuleIds = $roleConcernId > 0 ? ($concernModules[$roleConcernId] ?? []) : null;
                                    $renderedAnyGroup = false;
                                    ?>
                                    <?php foreach ($groupedModules as $grpName => $grpMods):
                                        $visibleMods = $allowedRoleModuleIds === null
                                            ? $grpMods
                                            : array_values(array_filter($grpMods, fn($m) => in_array((int)$m['id'], $allowedRoleModuleIds, true)));
                                        if (empty($visibleMods)) continue;
                                        $renderedAnyGroup = true;
                                    ?>
                                        <tr class="table-secondary">
                                            <td colspan="5" class="fw-bold text-dark py-2 px-3 text-uppercase" style="font-size: 0.78rem; letter-spacing: 0.05em;">
                                                <i class="bi bi-folder2-open me-1.5 text-primary"></i> <?= htmlspecialchars($grpName) ?> Group
                                            </td>
                                        </tr>
                                        <?php foreach ($visibleMods as $m): 
                                            $mid = (int)$m['id'];
                                            $p = $matrixPerms[$mid] ?? ['can_view' => 0, 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0];
                                        ?>
                                            <tr id="row_mod_<?= $mid ?>">
                                                <td class="ps-4">
                                                    <div class="d-flex align-items-center gap-2.5">
                                                        <i class="bi <?= htmlspecialchars($m['icon'] ?: 'bi-app') ?> text-primary fs-5"></i>
                                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($m['name']) ?></span>
                                                    </div>
                                                    <?php if (($m['code'] ?? '') === 'billing'): ?>
                                                        <div class="mt-1.5 pt-1 border-top border-light-subtle">
                                                            <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                                                <input class="form-check-input perm-edit-price perm-check-<?= $mid ?>" type="checkbox" role="switch"
                                                                       name="perms[<?= $mid ?>][edit_price]" value="1"
                                                                       id="matrix_edit_price_<?= $mid ?>"
                                                                       <?= (!empty($p['can_view']) && !empty($p['can_edit_price'])) ? 'checked' : '' ?>
                                                                       onchange="onRoleMatrixCheckboxChange(<?= $mid ?>, 'edit_price', this.checked)"
                                                                       style="cursor: pointer;">
                                                                <label class="form-check-label small fw-semibold text-primary" for="matrix_edit_price_<?= $mid ?>" style="font-size: 0.75rem; cursor: pointer;">
                                                                    Billed Price Edit in POS Billing
                                                                </label>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <!-- View Checkbox -->
                                                <td class="text-center">
                                                    <div class="form-check d-flex justify-content-center m-0">
                                                        <input class="form-check-input perm-view perm-check-<?= $mid ?>" type="checkbox" 
                                                               name="perms[<?= $mid ?>][view]" value="1" <?= !empty($p['can_view']) ? 'checked' : '' ?>
                                                               onchange="onRoleMatrixCheckboxChange(<?= $mid ?>, 'view', this.checked)"
                                                               style="width: 20px; height: 20px; cursor: pointer;">
                                                    </div>
                                                </td>
                                                <!-- Create Checkbox -->
                                                <td class="text-center">
                                                    <div class="form-check d-flex justify-content-center m-0">
                                                        <input class="form-check-input perm-add perm-check-<?= $mid ?>" type="checkbox" 
                                                               name="perms[<?= $mid ?>][add]" value="1" <?= (!empty($p['can_view']) && !empty($p['can_add'])) ? 'checked' : '' ?>
                                                               onchange="onRoleMatrixCheckboxChange(<?= $mid ?>, 'add', this.checked)"
                                                               style="width: 20px; height: 20px; cursor: pointer;">
                                                    </div>
                                                </td>
                                                <!-- Edit Checkbox -->
                                                <td class="text-center">
                                                    <div class="form-check d-flex justify-content-center m-0">
                                                        <input class="form-check-input perm-edit perm-check-<?= $mid ?>" type="checkbox" 
                                                               name="perms[<?= $mid ?>][edit]" value="1" <?= (!empty($p['can_view']) && !empty($p['can_edit'])) ? 'checked' : '' ?>
                                                               onchange="onRoleMatrixCheckboxChange(<?= $mid ?>, 'edit', this.checked)"
                                                               style="width: 20px; height: 20px; cursor: pointer;">
                                                    </div>
                                                </td>
                                                <!-- Delete Checkbox -->
                                                <td class="text-center">
                                                    <div class="form-check d-flex justify-content-center m-0">
                                                        <input class="form-check-input perm-delete perm-check-<?= $mid ?>" type="checkbox" 
                                                               name="perms[<?= $mid ?>][delete]" value="1" <?= (!empty($p['can_view']) && !empty($p['can_delete'])) ? 'checked' : '' ?>
                                                               onchange="onRoleMatrixCheckboxChange(<?= $mid ?>, 'delete', this.checked)"
                                                               style="width: 20px; height: 20px; cursor: pointer;">
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                    <?php if (!$renderedAnyGroup): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted small">
                                                No modules are enabled for the selected concern.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Sticky Submit Bar -->
                        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top bg-white">
                            <span class="text-secondary small">
                                <i class="bi bi-info-circle me-1"></i> Permissions update immediately in real-time upon saving.
                            </span>
                            <?php if (\App\Core\Auth::can('staff', 'edit')): ?>
                            <button type="submit" class="btn btn-primary px-4 py-2 shadow-sm">
                                <i class="bi bi-check2-circle me-1.5"></i> Save CRUD Permissions for Selected Role
                            </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>



<!-- ======================================================== -->
<!-- MODAL: INDIVIDUAL USER GRANULAR PERMISSIONS MATRIX -->
<!-- ======================================================== -->
<div class="modal fade" id="modalUserCustomPermissions" tabindex="-1" aria-labelledby="modalUserCustomPermissionsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom px-4 py-3 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <span style="width: 40px; height: 40px; background: #e0f2fe; color: #0284c7; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Custom Module Access & Overrides</h5>
                        <small class="text-secondary" id="ucp_header_subtitle">Configure granular overrides for this specific staff account.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= \App\Core\Controller::url('/m/staff/save-user-permissions') ?>" id="formUserCustomPerms">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                <input type="hidden" name="user_id" id="ucp_user_id" value="">
                <input type="hidden" name="staff_id" id="ucp_staff_id" value="">

                <div class="modal-body p-4">
                    <!-- Staff & Role Overview Banner -->
                    <div class="alert alert-light border rounded-3 p-3 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background: #f8fafc;">
                        <div>
                            <span class="fw-bold text-dark fs-6" id="ucp_staff_name">-</span>
                            <span class="badge bg-secondary font-monospace ms-2" id="ucp_staff_email">-</span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="text-muted small">Assigned Base Role:</span>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2.5 py-1" id="ucp_role_name">-</span>
                        </div>
                    </div>

                    <!-- Visual Legend & Explanation -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-2.5 bg-light rounded-3 mb-3 border small">
                        <div class="d-flex align-items-center gap-3 flex-wrap">
                            <span class="fw-bold text-secondary text-uppercase" style="font-size: 0.72rem;">Legend:</span>
                            <span class="badge bg-light text-dark border">
                                <i class="bi bi-circle me-1 text-secondary"></i> Inherit (Role Default)
                            </span>
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">
                                <i class="bi bi-check-circle-fill me-1"></i> Explicit Grant (Allow)
                            </span>
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">
                                <i class="bi bi-x-circle-fill me-1"></i> Explicit Deny (Block)
                            </span>
                        </div>
                        <div class="d-flex align-items-center gap-1.5">
                            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="setAllUserOverrides('inherit')">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset All to Inherit
                            </button>
                            <button type="button" class="btn btn-xs btn-outline-success" onclick="setAllUserOverrides('grant')">
                                <i class="bi bi-check-all me-1"></i> Grant All
                            </button>
                            <button type="button" class="btn btn-xs btn-outline-danger" onclick="setAllUserOverrides('deny')">
                                <i class="bi bi-dash-circle me-1"></i> Deny All
                            </button>
                        </div>
                    </div>

                    <!-- Loading Spinner -->
                    <div id="ucp_loading" class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <div class="text-muted small mt-2">Loading permissions matrix...</div>
                    </div>

                    <!-- Table Container -->
                    <div id="ucp_table_container" class="table-responsive" style="display: none; max-height: 55vh; overflow-y: auto;">
                        <table class="table table-bordered table-sm align-middle mb-0" id="ucp_table" style="font-size: 0.82rem;">
                            <thead class="bg-light text-uppercase text-secondary" style="font-size: 0.72rem; position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th style="width: 28%;">Module / Feature</th>
                                    <th style="width: 16%;" class="text-center text-primary">View</th>
                                    <th style="width: 16%;" class="text-center text-success">Create (Add)</th>
                                    <th style="width: 16%;" class="text-center text-warning text-dark">Edit</th>
                                    <th style="width: 16%;" class="text-center text-danger">Delete</th>
                                    <th style="width: 8%;" class="text-center">Row Preset</th>
                                </tr>
                            </thead>
                            <tbody id="ucp_tbody">
                                <!-- Populated dynamically by openCustomUserPermissionsModal() -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="modal-footer border-top px-4 py-3 bg-light d-flex justify-content-between">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check2-circle me-1"></i> Save Custom Permissions
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function syncMatrixHeaderCheckboxes() {
    ['view', 'add', 'edit', 'delete'].forEach(act => {
        const headerCb = document.getElementById('matrix_header_check_' + act);
        if (!headerCb) return;
        const cbs = document.querySelectorAll('#matrixTable tbody .perm-' + act);
        let total = cbs.length;
        let checked = 0;
        cbs.forEach(cb => { if (cb.checked) checked++; });
        if (total > 0 && checked === total) {
            headerCb.checked = true;
            headerCb.indeterminate = false;
        } else if (checked > 0) {
            headerCb.checked = false;
            headerCb.indeterminate = true;
        } else {
            headerCb.checked = false;
            headerCb.indeterminate = false;
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    syncMatrixHeaderCheckboxes();
});

function onRoleMatrixCheckboxChange(mid, act, checked) {
    const vCb = document.querySelector('#matrixTable .perm-view.perm-check-' + mid);
    const aCb = document.querySelector('#matrixTable .perm-add.perm-check-' + mid);
    const eCb = document.querySelector('#matrixTable .perm-edit.perm-check-' + mid);
    const dCb = document.querySelector('#matrixTable .perm-delete.perm-check-' + mid);
    const epCb = document.querySelector('#matrixTable .perm-edit-price.perm-check-' + mid);
    if (act === 'view' && !checked) {
        if (aCb) aCb.checked = false;
        if (eCb) eCb.checked = false;
        if (dCb) dCb.checked = false;
        if (epCb) epCb.checked = false;
    } else if (act !== 'view' && checked && vCb) {
        vCb.checked = true;
    }
    syncMatrixHeaderCheckboxes();
}

function setColumnPerm(action, checked) {
    document.querySelectorAll('#matrixTable tbody .perm-' + action).forEach(cb => {
        cb.checked = checked;
        const classes = Array.from(cb.classList);
        const midClass = classes.find(c => c.startsWith('perm-check-'));
        if (midClass) {
            const mid = midClass.replace('perm-check-', '');
            const vCb = document.querySelector('#matrixTable .perm-view.perm-check-' + mid);
            const aCb = document.querySelector('#matrixTable .perm-add.perm-check-' + mid);
            const eCb = document.querySelector('#matrixTable .perm-edit.perm-check-' + mid);
            const dCb = document.querySelector('#matrixTable .perm-delete.perm-check-' + mid);
            if (action === 'view' && !checked) {
                if (aCb) aCb.checked = false;
                if (eCb) eCb.checked = false;
                if (dCb) dCb.checked = false;
            } else if (action !== 'view' && checked && vCb) {
                vCb.checked = true;
            }
        }
    });
    syncMatrixHeaderCheckboxes();
}

function setAllPerms(checked) {
    ['view', 'add', 'edit', 'delete'].forEach(act => {
        document.querySelectorAll('#matrixTable tbody .perm-' + act).forEach(cb => cb.checked = checked);
    });
    syncMatrixHeaderCheckboxes();
}

function setRowPerm(mid, checked) {
    document.querySelectorAll('.perm-check-' + mid).forEach(cb => cb.checked = checked);
    syncMatrixHeaderCheckboxes();
}

function setRowReadOnly(mid) {
    document.querySelectorAll('.perm-check-' + mid).forEach(cb => {
        if (cb.classList.contains('perm-view')) {
            cb.checked = true;
        } else {
            cb.checked = false;
        }
    });
    syncMatrixHeaderCheckboxes();
}

function togglePasswordVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    }
}

// =========================================================
// INDIVIDUAL USER GRANULAR PERMISSIONS MATRIX LOGIC
// =========================================================
let currentUcpData = null;

function openCustomUserPermissionsModal(staffId, userId, staffName) {
    const modalEl = document.getElementById('modalUserCustomPermissions');
    if (!modalEl) return;

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    document.getElementById('ucp_loading').style.display = 'block';
    document.getElementById('ucp_table_container').style.display = 'none';
    document.getElementById('ucp_staff_id').value = staffId || '';
    document.getElementById('ucp_user_id').value = userId || '';
    document.getElementById('ucp_staff_name').innerText = staffName || 'Staff Member';
    document.getElementById('ucp_staff_email').innerText = 'Loading...';
    document.getElementById('ucp_role_name').innerText = '...';

    const param = staffId ? ('staff_id=' + staffId) : ('user_id=' + userId);
    fetch('<?= \App\Core\Controller::url('/api/staff/user-permissions?') ?>' + param)
        .then(res => res.json())
        .then(data => {
            document.getElementById('ucp_loading').style.display = 'none';
            if (!data.success) {
                window.showStaffInlineNotification(data.error || 'Failed to fetch user permissions.');
                modal.hide();
                return;
            }

            if (!data.has_user_account) {
                window.showStaffInlineNotification(data.message || 'Staff member does not have an active login account.');
                modal.hide();
                return;
            }

            currentUcpData = data;
            document.getElementById('ucp_user_id').value = data.user.id;
            document.getElementById('ucp_staff_email').innerText = data.user.email;
            document.getElementById('ucp_role_name').innerText = data.user.role_name || 'Assigned Role';

            renderUserCustomPermsTable(data);
            document.getElementById('ucp_table_container').style.display = 'block';
        })
        .catch(err => {
            document.getElementById('ucp_loading').style.display = 'none';
            window.showStaffInlineNotification('Network error loading permissions: ' + err.message);
        });
}

function renderUserCustomPermsTable(data) {
    const tbody = document.getElementById('ucp_tbody');
    tbody.innerHTML = '';

    const modules = data.modules || [];
    const rolePerms = data.role_permissions || {};
    const userOverrides = data.user_overrides || {};

    // Group modules by category
    const grouped = {};
    modules.forEach(m => {
        const grp = m.group_name || 'General';
        if (!grouped[grp]) grouped[grp] = [];
        grouped[grp].push(m);
    });

    const actions = ['view', 'add', 'edit', 'delete'];

    Object.keys(grouped).forEach(grpName => {
        // Group Header Row
        const grpTr = document.createElement('tr');
        grpTr.className = 'table-secondary';
        grpTr.innerHTML = `
            <td colspan="6" class="fw-bold text-dark py-2 px-3 text-uppercase" style="font-size: 0.74rem; letter-spacing: 0.05em;">
                <i class="bi bi-folder2-open me-1.5 text-primary"></i> ${escapeHtml(grpName)} Group
            </td>
        `;
        tbody.appendChild(grpTr);

        grouped[grpName].forEach(m => {
            const mid = m.id;
            const rp = rolePerms[mid] || { view: 0, add: 0, edit: 0, delete: 0 };
            const uo = userOverrides[mid] || { view: null, add: null, edit: null, delete: null };

            const tr = document.createElement('tr');
            tr.id = 'ucp_row_' + mid;

            let actionsHtml = '';
            actions.forEach(act => {
                const roleDefault = rp[act] ? 1 : 0;
                const userVal = uo[act]; // null, 1, or 0
                const currentSetting = userVal === 1 ? 'grant' : (userVal === 0 ? 'deny' : 'inherit');

                const roleBadge = roleDefault === 1 
                    ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 py-0 px-1" style="font-size: 0.65rem;">Role: Allow</span>'
                    : '<span class="badge bg-secondary bg-opacity-10 text-secondary border py-0 px-1" style="font-size: 0.65rem;">Role: Deny</span>';

                actionsHtml += `
                    <td class="text-center p-1.5" style="vertical-align: middle;">
                        <div class="d-flex flex-column align-items-center gap-1">
                            <select name="overrides[${mid}][${act}]" 
                                    class="form-select form-select-xs ucp-select ucp-mid-${mid} ucp-act-${act}" 
                                    onchange="updateUcpRowVisual(this)"
                                    style="width: 110px; font-size: 0.75rem; border-radius: 6px;">
                                <option value="inherit" ${currentSetting === 'inherit' ? 'selected' : ''}>⚪ Inherit</option>
                                <option value="grant" ${currentSetting === 'grant' ? 'selected' : ''} class="text-success fw-bold">🟢 Grant</option>
                                <option value="deny" ${currentSetting === 'deny' ? 'selected' : ''} class="text-danger fw-bold">🔴 Deny</option>
                            </select>
                            <div class="mt-0.5">${roleBadge}</div>
                        </div>
                    </td>
                `;
            });

            tr.innerHTML = `
                <td class="ps-3 py-2">
                    <div class="fw-semibold text-dark">${escapeHtml(m.name)}</div>
                    <small class="text-muted font-monospace" style="font-size: 0.7rem;">${escapeHtml(m.code)}</small>
                </td>
                ${actionsHtml}
                <td class="text-center p-1" style="vertical-align: middle;">
                    <div class="btn-group btn-group-xs">
                        <button type="button" class="btn btn-outline-secondary btn-xs" title="Reset Row to Inherit" onclick="setRowOverride(${mid}, 'inherit')">Inh</button>
                        <button type="button" class="btn btn-outline-success btn-xs" title="Grant All 4 Operations" onclick="setRowOverride(${mid}, 'grant')">All</button>
                        <button type="button" class="btn btn-outline-danger btn-xs" title="Deny All 4 Operations" onclick="setRowOverride(${mid}, 'deny')">Block</button>
                    </div>
                </td>
            `;
            tbody.appendChild(tr);
        });
    });

    // Apply visual styling to all selects
    document.querySelectorAll('.ucp-select').forEach(sel => updateUcpRowVisual(sel));
}

function updateUcpRowVisual(selectEl) {
    if (!selectEl) return;
    selectEl.classList.remove('border-success', 'bg-success', 'bg-opacity-10', 'border-danger', 'bg-danger', 'border-secondary');
    if (selectEl.value === 'grant') {
        selectEl.classList.add('border-success', 'bg-success', 'bg-opacity-10');
    } else if (selectEl.value === 'deny') {
        selectEl.classList.add('border-danger', 'bg-danger', 'bg-opacity-10');
    }
}

function setRowOverride(mid, val) {
    document.querySelectorAll('.ucp-mid-' + mid).forEach(sel => {
        sel.value = val;
        updateUcpRowVisual(sel);
    });
}

function setAllUserOverrides(val) {
    document.querySelectorAll('.ucp-select').forEach(sel => {
        sel.value = val;
        updateUcpRowVisual(sel);
    });
}

function escapeHtml(str) {
    if (!str) return '';
    return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

window.allRolePerms = <?= json_encode($allRolePerms ?? []) ?>;
window.allConcerns = <?= json_encode($allConcerns ?? []) ?>;
window.allModules = <?= json_encode($modules ?? []) ?>;
window.groupedModules = <?= json_encode($groupedModules ?? []) ?>;
window.groupOrder = <?= json_encode($groupOrder ?? []) ?>;
window.concernModules = <?= json_encode($concernModules ?? []) ?>;
window.currentViewingRole = null;

function getConcernAvailableModuleIds(concernId) {
    const modulesByConcern = window.concernModules || {};
    const scopedConcernId = parseInt(concernId) || 0;
    const moduleIds = scopedConcernId > 0
        ? (modulesByConcern[scopedConcernId] || [])
        : Object.keys(modulesByConcern).reduce((allIds, cid) => allIds.concat(modulesByConcern[cid] || []), []);
    return new Set(moduleIds.map(Number));
}

function openViewRoleModal(role) {
    if (!role) return;
    window.currentViewingRole = role;

    document.getElementById('view_role_title_name').textContent = role.name || 'Role Details';
    document.getElementById('view_role_name').textContent = role.name || '-';
    document.getElementById('view_role_id_badge').textContent = 'Role #' + (role.display_no || role.id);
    const roleStatus = (role.status || 'active').toLowerCase();
    const roleStatusBadge = document.getElementById('view_role_status');
    if (roleStatusBadge) {
        roleStatusBadge.textContent = roleStatus === 'inactive' ? 'Inactive' : 'Active';
        roleStatusBadge.className = `badge ${roleStatus === 'inactive' ? 'bg-secondary-subtle text-secondary' : 'bg-success-subtle text-success'}`;
    }
    
    // Concern badge
    const cBadge = document.getElementById('view_role_concern_badge');
    if (cBadge) {
        if (role.concern_id) {
            cBadge.innerHTML = `<span class="badge bg-primary font-monospace"><i class="bi bi-building me-1"></i>${escapeHtml(role.concern_code || 'CON')}</span> <span class="small text-muted ms-1">${escapeHtml(role.concern_name || '')}</span>`;
        } else {
            cBadge.innerHTML = `<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25"><i class="bi bi-globe me-1"></i>Global (All Concerns)</span>`;
        }
    }

    // Assigned staff
    const sBadge = document.getElementById('view_role_staff_count');
    const sNames = document.getElementById('view_role_staff_names');
    const sc = parseInt(role.assigned_staff_count || 0);
    const uc = parseInt(role.assigned_users_count || 0);
    if (sBadge) {
        if (sc > 0 || uc > 0) {
            sBadge.innerHTML = `<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25"><i class="bi bi-people-fill me-1"></i>${sc} Staff Assigned ${uc > sc ? '(' + uc + ' Users)' : ''}</span>`;
        } else {
            sBadge.innerHTML = `<span class="badge bg-light text-muted border"><i class="bi bi-dash-circle me-1"></i>0 Staff (Unassigned)</span>`;
        }
    }
    if (sNames) {
        sNames.textContent = role.assigned_staff_names ? 'Assigned: ' + role.assigned_staff_names : '';
    }

    // Description
    const dEl = document.getElementById('view_role_description');
    if (dEl) {
        dEl.textContent = role.description || 'Standard operational permissions.';
    }

    // Edit button in View Modal footer
    const editBtn = document.getElementById('view_modal_edit_btn');
    if (editBtn) {
        if (parseInt(role.id) === 1) {
            editBtn.style.display = 'none';
        } else {
            editBtn.style.display = '';
            editBtn.onclick = function() {
                const viewModalEl = document.getElementById('modalViewRole');
                if (viewModalEl) {
                    bootstrap.Modal.getInstance(viewModalEl)?.hide();
                }
                setTimeout(() => openEditRoleModal(role), 200);
            };
        }
    }

    // Permissions list
    const roleId = parseInt(role.id);
    const perms = window.allRolePerms[roleId] || {};
    const tbody = document.getElementById('view_role_permissions_tbody');
    if (tbody) {
        tbody.innerHTML = '';
        let visiblePermissionCount = 0;
        const availableModuleIds = getConcernAvailableModuleIds(role.concern_id);
        (window.groupOrder || []).forEach(grp => {
            const grpMods = window.groupedModules[grp] || [];
            const permittedModules = grpMods.filter(m => {
                if (!availableModuleIds.has(Number(m.id))) return false;
                const p = perms[parseInt(m.id)] || {};
                return ['view', 'add', 'edit', 'delete'].some(action => Number(p[action] || 0) === 1);
            });
            if (!permittedModules.length) return;

            const grpTr = document.createElement('tr');
            grpTr.className = 'table-light view-role-group-header';
            grpTr.setAttribute('data-group', grp.toLowerCase());
            grpTr.innerHTML = `
                <td colspan="2" class="fw-bold py-1.5 px-3 text-secondary text-uppercase small" style="font-size: 0.72rem; letter-spacing: 0.05em; background: #f8fafc;">
                    <i class="bi bi-folder2-open me-1 text-primary"></i> ${escapeHtml(grp)}
                </td>
            `;
            tbody.appendChild(grpTr);

            permittedModules.forEach(m => {
                const mid = parseInt(m.id);
                const p = perms[mid] || {};
                const hasView = Number(p.view || 0) === 1;
                const hasAdd = Number(p.add || 0) === 1;
                const hasEdit = Number(p.edit || 0) === 1;
                const hasDelete = Number(p.delete || 0) === 1;
                const hasEditPrice = Number(p.edit_price || 0) === 1;

                const tr = document.createElement('tr');
                tr.className = 'view-role-mod-row';
                tr.setAttribute('data-name', (m.name || '').toLowerCase());
                tr.setAttribute('data-code', (m.code || '').toLowerCase());
                tr.setAttribute('data-group', grp.toLowerCase());

                const editPriceBadgeHtml = (m.code === 'billing')
                    ? `<span class="badge ${hasEditPrice ? 'bg-info bg-opacity-10 text-info border border-info border-opacity-25' : 'bg-light text-muted border opacity-50'}" style="font-size: 0.72rem;">
                           <i class="bi ${hasEditPrice ? 'bi-check-lg' : 'bi-x'} me-0.5"></i> Billed Price Edit
                       </span>`
                    : '';

                const badgesHtml = `
                    <div class="d-flex align-items-center gap-1.5 flex-wrap justify-content-end">
                        ${editPriceBadgeHtml}
                        <span class="badge ${hasView ? 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25' : 'bg-light text-muted border opacity-50'}" style="font-size: 0.72rem;">
                            <i class="bi ${hasView ? 'bi-check-lg' : 'bi-x'} me-0.5"></i> View
                        </span>
                        <span class="badge ${hasAdd ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25' : 'bg-light text-muted border opacity-50'}" style="font-size: 0.72rem;">
                            <i class="bi ${hasAdd ? 'bi-check-lg' : 'bi-x'} me-0.5"></i> Create
                        </span>
                        <span class="badge ${hasEdit ? 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25' : 'bg-light text-muted border opacity-50'}" style="font-size: 0.72rem;">
                            <i class="bi ${hasEdit ? 'bi-check-lg' : 'bi-x'} me-0.5"></i> Edit
                        </span>
                        <span class="badge ${hasDelete ? 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25' : 'bg-light text-muted border opacity-50'}" style="font-size: 0.72rem;">
                            <i class="bi ${hasDelete ? 'bi-check-lg' : 'bi-x'} me-0.5"></i> Delete
                        </span>
                    </div>
                `;

                tr.innerHTML = `
                    <td class="ps-3 py-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi ${escapeHtml(m.icon || 'bi-app')} text-primary"></i>
                            <span class="fw-semibold text-dark" style="font-size: 0.84rem;">${escapeHtml(m.name)}</span>
                        </div>
                    </td>
                    <td class="text-end pe-3 py-2">
                        ${badgesHtml}
                    </td>
                `;
                tbody.appendChild(tr);
                visiblePermissionCount++;
            });
        });

        if (visiblePermissionCount === 0) {
            const emptyRow = document.createElement('tr');
            emptyRow.innerHTML = '<td colspan="2" class="text-center text-muted py-4">No module permissions configured for this role.</td>';
            tbody.appendChild(emptyRow);
        }
    }

    const modalEl = document.getElementById('modalViewRole');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function filterEditRoleMatrixByConcern(cid) {
    const concernId = parseInt(cid) || 0;
    const allowed = getConcernAvailableModuleIds(concernId);
    const searchInput = document.querySelector('#modalEditRole input[placeholder="Search modules..."]');
    const term = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const groupCount = {};

    document.querySelectorAll('.edit-matrix-mod-row').forEach(row => {
        const mid = parseInt(row.getAttribute('data-mid')) || 0;
        const grp = row.getAttribute('data-group') || '';
        const name = (row.getAttribute('data-name') || '').toLowerCase();
        const code = (row.getAttribute('data-code') || '').toLowerCase();
        const isAllowed = allowed.has(mid);
        row.setAttribute('data-concern-allowed', isAllowed ? '1' : '0');

        const matchesSearch = (!term || name.includes(term) || code.includes(term) || grp.includes(term));
        if (isAllowed && matchesSearch) {
            row.style.display = '';
            groupCount[grp] = (groupCount[grp] || 0) + 1;
        } else {
            row.style.display = 'none';
            if (!isAllowed) {
                row.querySelectorAll('.edit-matrix-perm-check').forEach(cb => cb.checked = false);
            }
        }
    });

    document.querySelectorAll('.edit-matrix-group-header').forEach(header => {
        const grp = header.getAttribute('data-group') || '';
        header.style.display = (groupCount[grp] && groupCount[grp] > 0) ? '' : 'none';
    });

    syncEditRoleHeaderCheckboxes();
}

function populateEditRolePermissions(perms) {
    document.querySelectorAll('.edit-matrix-mod-row').forEach(row => {
        const mid = parseInt(row.getAttribute('data-mid')) || 0;
        const modulePerms = perms[mid] || {};
        ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(action => {
            const checkbox = document.getElementById('edit_m_' + action + '_' + mid);
            if (checkbox) {
                const value = modulePerms[action] !== undefined ? modulePerms[action] : modulePerms['can_' + action];
                checkbox.checked = Number(value || 0) === 1;
            }
        });
    });
    syncEditRoleHeaderCheckboxes();
}

async function openEditRoleModal(role) {
    if (!role) return;
    const roleId = parseInt(role.id);
    if (roleId === 1) {
        window.showStaffInlineNotification('System Master role cannot be modified.');
        return;
    }

    document.getElementById('edit_role_id').value = role.id;
    document.getElementById('edit_role_title_name').textContent = role.name || '';
    document.getElementById('edit_role_name').value = role.name || '';
    document.getElementById('edit_role_status').value = (role.status || 'active').toLowerCase() === 'inactive' ? 'inactive' : 'active';
    
    const concernSelect = document.getElementById('edit_role_concern_id');
    if (concernSelect) {
        concernSelect.value = role.concern_id ? String(role.concern_id) : '';
    }

    window.editRoleLoadToken = (window.editRoleLoadToken || 0) + 1;
    const loadToken = window.editRoleLoadToken;
    const modalEl = document.getElementById('modalEditRole');
    const fetchUrl = '<?= \App\Core\Controller::url('/api/staff/role-permissions?role_id=') ?>' + encodeURIComponent(roleId);

    let perms = window.allRolePerms[roleId] || {};
    try {
        const response = await fetch(fetchUrl, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error('The server returned HTTP ' + response.status + '.');
        }
        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'The server could not load role permissions.');
        }
        perms = data.permissions || {};
        window.allRolePerms[roleId] = perms;
    } catch (error) {
        if (loadToken !== window.editRoleLoadToken) return;
        window.showStaffInlineNotification('Could not reload saved role permissions: ' + error.message);
    }

    if (loadToken !== window.editRoleLoadToken) return;
    populateEditRolePermissions(perms);
    filterEditRoleMatrixByConcern(role.concern_id ? role.concern_id : '');

    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

function syncEditRoleHeaderCheckboxes() {
    ['view', 'add', 'edit', 'delete'].forEach(act => {
        const cbs = Array.from(document.querySelectorAll('.edit-matrix-perm-' + act)).filter(cb => {
            const tr = cb.closest('tr');
            return tr && tr.style.display !== 'none';
        });
        const headerCb = document.getElementById('edit_header_check_' + act);
        if (!cbs.length || !headerCb) return;

        let checkedCount = 0;
        cbs.forEach(cb => { if (cb.checked) checkedCount++; });
        if (checkedCount === cbs.length && cbs.length > 0) {
            headerCb.checked = true;
            headerCb.indeterminate = false;
        } else if (checkedCount > 0) {
            headerCb.checked = false;
            headerCb.indeterminate = true;
        } else {
            headerCb.checked = false;
            headerCb.indeterminate = false;
        }
    });
}

function setEditRoleAll(checked) {
    document.querySelectorAll('.edit-matrix-perm-check').forEach(cb => {
        const tr = cb.closest('tr');
        if (tr && tr.style.display !== 'none') {
            cb.checked = checked;
        }
    });
    syncEditRoleHeaderCheckboxes();
}

function onEditRolePermCheckboxChange(mid, act, checked) {
    const vCb = document.getElementById('edit_m_view_' + mid);
    const aCb = document.getElementById('edit_m_add_' + mid);
    const eCb = document.getElementById('edit_m_edit_' + mid);
    const dCb = document.getElementById('edit_m_delete_' + mid);
    const epCb = document.getElementById('edit_m_edit_price_' + mid);
    if (act === 'view' && !checked) {
        if (aCb) aCb.checked = false;
        if (eCb) eCb.checked = false;
        if (dCb) dCb.checked = false;
        if (epCb) epCb.checked = false;
    } else if (act !== 'view' && checked && vCb) {
        vCb.checked = true;
    }
    syncEditRoleHeaderCheckboxes();
}

function setEditRoleColumn(action, checked) {
    document.querySelectorAll('.edit-matrix-perm-' + action).forEach(cb => {
        const tr = cb.closest('tr');
        if (tr && tr.style.display !== 'none') {
            cb.checked = checked;
            const mid = tr.id ? tr.id.replace('edit_role_row_', '') : null;
            if (mid) {
                const vCb = document.getElementById('edit_m_view_' + mid);
                const aCb = document.getElementById('edit_m_add_' + mid);
                const eCb = document.getElementById('edit_m_edit_' + mid);
                const dCb = document.getElementById('edit_m_delete_' + mid);
                if (action === 'view' && !checked) {
                    if (aCb) aCb.checked = false;
                    if (eCb) eCb.checked = false;
                    if (dCb) dCb.checked = false;
                } else if (action !== 'view' && checked && vCb) {
                    vCb.checked = true;
                }
            }
        }
    });
    syncEditRoleHeaderCheckboxes();
}

function filterEditRoleModules(val) {
    const term = (val || '').trim().toLowerCase();
    const groupCount = {};

    document.querySelectorAll('.edit-matrix-mod-row').forEach(row => {
        if (row.getAttribute('data-concern-allowed') === '0') {
            row.style.display = 'none';
            return;
        }
        const name = (row.getAttribute('data-name') || '').toLowerCase();
        const code = (row.getAttribute('data-code') || '').toLowerCase();
        const grp = row.getAttribute('data-group') || '';
        if (!term || name.includes(term) || code.includes(term) || grp.includes(term)) {
            row.style.display = '';
            groupCount[grp] = (groupCount[grp] || 0) + 1;
        } else {
            row.style.display = 'none';
        }
    });

    document.querySelectorAll('.edit-matrix-group-header').forEach(header => {
        const grp = header.getAttribute('data-group') || '';
        header.style.display = (groupCount[grp] && groupCount[grp] > 0) ? '' : 'none';
    });

    syncEditRoleHeaderCheckboxes();
}

function filterViewRoleModules(val) {
    const term = (val || '').trim().toLowerCase();
    const groupCount = {};

    document.querySelectorAll('.view-role-mod-row').forEach(row => {
        const name = (row.getAttribute('data-name') || '').toLowerCase();
        const code = (row.getAttribute('data-code') || '').toLowerCase();
        const grp = row.getAttribute('data-group') || '';
        if (!term || name.includes(term) || code.includes(term) || grp.includes(term)) {
            row.style.display = '';
            groupCount[grp] = (groupCount[grp] || 0) + 1;
        } else {
            row.style.display = 'none';
        }
    });

    document.querySelectorAll('.view-role-group-header').forEach(header => {
        const grp = header.getAttribute('data-group') || '';
        header.style.display = (groupCount[grp] && groupCount[grp] > 0) ? '' : 'none';
    });
}
</script>

<!-- ======================================================== -->
<!-- MODAL: VIEW ROLE DETAILS & PERMISSIONS (CRUD: READ)      -->
<!-- ======================================================== -->
<div class="modal fade" id="modalViewRole" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom px-4 py-3 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-xs" 
                         style="width: 36px; height: 36px; background: var(--primary-light); color: var(--primary); font-size: 1.1rem;">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-dark mb-0" id="view_role_title_name">Role Details</h6>
                        <small class="text-secondary">View configured access scope and operational permissions</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Summary Card -->
                <div class="card border-0 bg-light rounded-3 p-3 mb-3">
                    <div class="row g-2 align-items-center">
                        <div class="col-sm-6">
                            <span class="text-muted small d-block">Role Name & Identifier</span>
                            <div class="d-flex align-items-center gap-1.5 mt-0.5">
                                <span class="fw-bold text-dark fs-6" id="view_role_name">-</span>
                                <span class="badge bg-white text-secondary border font-monospace" id="view_role_id_badge">Role #</span>
                                <span class="badge bg-success-subtle text-success" id="view_role_status">Active</span>
                            </div>
                        </div>
                        <div class="col-sm-6 text-sm-end">
                            <span class="text-muted small d-block">Access Scope</span>
                            <div class="mt-0.5" id="view_role_concern_badge">-</div>
                        </div>
                        <div class="col-12"><hr class="my-1.5 opacity-25"></div>
                        <div class="col-sm-6">
                            <span class="text-muted small d-block">Staff Assignment</span>
                            <div class="mt-0.5" id="view_role_staff_count">-</div>
                            <div id="view_role_staff_names" class="text-muted font-monospace mt-1" style="font-size: 0.72rem;"></div>
                        </div>
                        <div class="col-sm-6 text-sm-end">
                            <span class="text-muted small d-block">Description</span>
                            <div class="mt-0.5" id="view_role_description">-</div>
                        </div>
                    </div>
                </div>

                <!-- Module CRUD Permissions Header & Filter -->
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                    <span class="small fw-bold text-dark text-uppercase d-flex align-items-center gap-1" style="font-size: 0.74rem;">
                        <i class="bi bi-shield-lock-fill text-primary"></i> Module CRUD Permissions Summary
                    </span>
                    <div class="input-group input-group-sm" style="max-width: 220px;">
                        <span class="input-group-text bg-white border-end-0 py-0.5 px-2 text-secondary" style="border-radius: 6px 0 0 6px;">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text" class="form-control form-control-sm border-start-0 py-0.5 px-2" placeholder="Search modules..." oninput="filterViewRoleModules(this.value)" autocomplete="off">
                    </div>
                </div>

                <!-- Module Permissions Table -->
                <div class="table-responsive rounded-3 border" style="max-height: 380px; overflow-y: auto;">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="bg-light text-secondary text-uppercase sticky-top" style="font-size: 0.7rem;">
                            <tr>
                                <th class="ps-3 py-2" style="width: 50%;">Module / Feature</th>
                                <th class="text-end pe-3 py-2" style="width: 50%;">Configured Operations</th>
                            </tr>
                        </thead>
                        <tbody id="view_role_permissions_tbody">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-2.5 bg-light d-flex justify-content-between">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-sm btn-primary fw-semibold" id="view_modal_edit_btn">
                    <i class="bi bi-pencil me-1"></i> Edit Role & Permissions
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: EDIT ROLE & PERMISSIONS (CRUD: UPDATE)            -->
<!-- ======================================================== -->
<div class="modal fade" id="modalEditRole" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <form action="<?= \App\Core\Controller::url('/m/staff/roles/update') ?>" method="POST" class="modal-content border-0 shadow-lg" id="formEditRole" style="border-radius: 16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
            <input type="hidden" name="id" id="edit_role_id" value="">

            <div class="modal-header border-bottom px-4 py-3 bg-primary text-white">
                <div class="d-flex align-items-center gap-2">
                    <div class="rounded-circle d-flex align-items-center justify-content-center fw-bold shadow-xs" 
                         style="width: 36px; height: 36px; background: rgba(255,255,255,0.2); color: #fff; font-size: 1.1rem;">
                        <i class="bi bi-pencil-square"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0">Edit Role: <span id="edit_role_title_name">-</span></h5>
                        <small class="text-white text-opacity-75">Modify role scope and module CRUD access</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                <!-- ROW 1: Role Information -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary mb-1">
                            Role Name <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0 text-muted" style="border-radius: 8px 0 0 8px;">
                                <i class="bi bi-tag"></i>
                            </span>
                            <input type="text" name="name" id="edit_role_name" class="form-control border-start-0" required style="border-radius: 0 8px 8px 0;">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-secondary mb-1">
                            Target Concern <span class="text-danger">*</span>
                        </label>
                        <select name="concern_id" id="edit_role_concern_id" class="form-select" onchange="filterEditRoleMatrixByConcern(this.value)" style="border-radius: 8px;">
                            <option value="">Global (All Concerns)</option>
                            <?php foreach ($allConcerns as $c): ?>
                                <option value="<?= (int)$c['id'] ?>">
                                    <?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold text-secondary mb-1">Status <span class="text-danger">*</span></label>
                        <select name="status" id="edit_role_status" class="form-select" required style="border-radius: 8px;">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <hr class="my-3 opacity-25">

                <!-- ROW 2: Permissions Matrix -->
                <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                    <span class="small fw-bold text-dark text-uppercase d-flex align-items-center gap-1.5" style="font-size: 0.76rem;">
                        <i class="bi bi-shield-lock-fill text-primary"></i> Module CRUD Permissions Matrix
                    </span>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div class="input-group input-group-sm" style="max-width: 220px;">
                            <span class="input-group-text bg-white border-end-0 py-0.5 px-2 text-secondary" style="border-radius: 6px 0 0 6px;">
                                <i class="bi bi-search"></i>
                            </span>
                            <input type="text" class="form-control form-control-sm border-start-0 py-0.5 px-2" placeholder="Search modules..." oninput="filterEditRoleModules(this.value)" autocomplete="off">
                        </div>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-xs btn-outline-primary" onclick="setEditRoleAll(true)">Select All</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="setEditRoleColumn('view', true)">View Only</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="setEditRoleAll(false)">Clear All</button>
                        </div>
                    </div>
                </div>

                <!-- Matrix Table -->
                <div class="table-responsive rounded-3 border" style="max-height: 420px; overflow-y: auto;">
                    <table class="table table-bordered table-sm align-middle mb-0" style="font-size: 0.82rem;">
                        <thead class="bg-light text-secondary text-uppercase sticky-top" style="font-size: 0.72rem; z-index: 2;">
                            <tr>
                                <th style="width: 40%; vertical-align: middle;" class="ps-3">
                                    <span class="fw-bold">Module / Feature</span>
                                </th>
                                <th style="width: 15%;" class="text-center text-primary bg-primary bg-opacity-10 py-2">
                                    <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                        <div class="fw-bold"><i class="bi bi-eye-fill me-1"></i> View</div>
                                        <input type="checkbox" id="edit_header_check_view" class="form-check-input m-0" style="width: 17px; height: 17px; cursor: pointer;" onchange="setEditRoleColumn('view', this.checked)">
                                    </div>
                                </th>
                                <th style="width: 15%;" class="text-center text-success bg-success bg-opacity-10 py-2">
                                    <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                        <div class="fw-bold"><i class="bi bi-plus-circle-fill me-1"></i> Create</div>
                                        <input type="checkbox" id="edit_header_check_add" class="form-check-input m-0" style="width: 17px; height: 17px; cursor: pointer;" onchange="setEditRoleColumn('add', this.checked)">
                                    </div>
                                </th>
                                <th style="width: 15%;" class="text-center text-warning bg-warning bg-opacity-10 text-dark py-2">
                                    <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                        <div class="fw-bold"><i class="bi bi-pencil-fill me-1"></i> Edit</div>
                                        <input type="checkbox" id="edit_header_check_edit" class="form-check-input m-0" style="width: 17px; height: 17px; cursor: pointer;" onchange="setEditRoleColumn('edit', this.checked)">
                                    </div>
                                </th>
                                <th style="width: 15%;" class="text-center text-danger bg-danger bg-opacity-10 py-2">
                                    <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                        <div class="fw-bold"><i class="bi bi-trash-fill me-1"></i> Delete</div>
                                        <input type="checkbox" id="edit_header_check_delete" class="form-check-input m-0" style="width: 17px; height: 17px; cursor: pointer;" onchange="setEditRoleColumn('delete', this.checked)">
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($groupOrder as $grpName): ?>
                                <?php if (empty($groupedModules[$grpName])) continue; ?>
                                <tr class="table-secondary edit-matrix-group-header" data-group="<?= htmlspecialchars(strtolower($grpName)) ?>">
                                    <td colspan="5" class="fw-bold text-dark py-1 px-3 text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.05em; background: #e2e8f0;">
                                        <i class="bi bi-folder2-open me-1 text-primary"></i> <?= htmlspecialchars($grpName) ?>
                                    </td>
                                </tr>
                                <?php foreach ($groupedModules[$grpName] as $m): $mid = (int)$m['id']; ?>
                                    <tr class="edit-matrix-mod-row" data-mid="<?= $mid ?>" data-name="<?= htmlspecialchars(strtolower($m['name'])) ?>" data-code="<?= htmlspecialchars(strtolower($m['code'])) ?>" data-group="<?= htmlspecialchars(strtolower($grpName)) ?>">
                                        <td class="ps-3 py-1.5">
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="bi <?= htmlspecialchars($m['icon'] ?: 'bi-app') ?> text-primary"></i>
                                                <span class="fw-semibold text-dark"><?= htmlspecialchars($m['name']) ?></span>
                                            </div>
                                            <?php if (($m['code'] ?? '') === 'billing'): ?>
                                                <div class="mt-1 pt-1 border-top border-light-subtle">
                                                    <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                                        <input type="checkbox" role="switch" name="perms[<?= $mid ?>][edit_price]" value="1" id="edit_m_edit_price_<?= $mid ?>" class="form-check-input edit-matrix-perm-check edit-matrix-perm-edit-price" onchange="onEditRolePermCheckboxChange(<?= $mid ?>, 'edit_price', this.checked)" style="cursor: pointer;">
                                                        <label class="form-check-label small fw-semibold text-primary" for="edit_m_edit_price_<?= $mid ?>" style="font-size: 0.72rem; cursor: pointer;">
                                                            Billed Price Edit in POS Billing
                                                        </label>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center py-1.5">
                                            <input type="checkbox" name="perms[<?= $mid ?>][view]" value="1" id="edit_m_view_<?= $mid ?>" class="form-check-input edit-matrix-perm-check edit-matrix-perm-view" onchange="onEditRolePermCheckboxChange(<?= $mid ?>, 'view', this.checked)">
                                        </td>
                                        <td class="text-center py-1.5">
                                            <input type="checkbox" name="perms[<?= $mid ?>][add]" value="1" id="edit_m_add_<?= $mid ?>" class="form-check-input edit-matrix-perm-check edit-matrix-perm-add" onchange="onEditRolePermCheckboxChange(<?= $mid ?>, 'add', this.checked)">
                                        </td>
                                        <td class="text-center py-1.5">
                                            <input type="checkbox" name="perms[<?= $mid ?>][edit]" value="1" id="edit_m_edit_<?= $mid ?>" class="form-check-input edit-matrix-perm-check edit-matrix-perm-edit" onchange="onEditRolePermCheckboxChange(<?= $mid ?>, 'edit', this.checked)">
                                        </td>
                                        <td class="text-center py-1.5">
                                            <input type="checkbox" name="perms[<?= $mid ?>][delete]" value="1" id="edit_m_delete_<?= $mid ?>" class="form-check-input edit-matrix-perm-check edit-matrix-perm-delete" onchange="onEditRolePermCheckboxChange(<?= $mid ?>, 'delete', this.checked)">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer border-top px-4 py-3 bg-light d-flex justify-content-between">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm" style="background: var(--primary); border-color: var(--primary);">
                    <i class="bi bi-check-circle-fill me-1"></i> Save Role Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('formEditRole')?.addEventListener('submit', function(event) {
    if (this.dataset.submitting === '1') {
        event.preventDefault();
        return;
    }
    this.dataset.submitting = '1';
    const submitButton = this.querySelector('button[type="submit"]');
    if (submitButton) {
        submitButton.disabled = true;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
    }
});
</script>

<?php
$staffReturnTo = 'roles';
$staffReturnConcernId = $concernFilter ?? '';
include __DIR__ . '/_staff_crud_modals.php';
?>
