<?php
// Group operational modules to match concern provisioning hierarchy & sidebar order
$groupOrder = ['Super Admin', 'Purchase', 'Production', 'Stock', 'Shop', 'Sales', 'Finance', 'Administration', 'Staff'];
$groupedModules = [];
foreach ($modules as $m) {
    if (in_array($m['code'], ['cash', 'expense'], true)) continue;
    if ($m['code'] === 'concern_dashboard' || $m['group_name'] === 'Dashboard') continue;
    if ($m['code'] === 'variants' || $m['group_name'] === 'Masters') continue;
    if (in_array($m['code'], ['label_generation', 'batch', 'dispatch', 'suppliers', 'purchase_damage', 'staff_create', 'staff_roles', 'admin_reports'], true)) continue;
    if ($m['code'] === 'catalog_mapping') {
        $m['name'] = 'Catalog Management';
    }
    $grp = $m['group_name'] ?: 'General';
    $groupedModules[$grp][] = $m;
}
foreach (array_keys($groupedModules) as $grpKey) {
    if (!in_array($grpKey, $groupOrder, true)) {
        $groupOrder[] = $grpKey;
    }
}
foreach ($groupedModules as &$grpMods) {
    usort($grpMods, static fn($a, $b) => ((int)($a['sort_order'] ?? 0)) <=> ((int)($b['sort_order'] ?? 0)));
}
unset($grpMods);
?>
<div class="container-fluid px-0">
    <div class="d-flex justify-content-end mb-4">
        <a href="<?= \App\Core\Controller::url('/m/staff' . ($selectedCid ? '?concern_id=' . $selectedCid : '')) ?>" class="btn btn-outline-secondary rounded-3 d-inline-flex align-items-center gap-2 shadow-sm fw-semibold">
            <i class="bi bi-arrow-left"></i> Back to Staff Directory
        </a>
    </div>

    <!-- Main Registration Form Card -->
    <div class="row justify-content-center">
        <div class="col-12 col-lg-11 col-xl-10">
            <div class="card border-0 shadow-sm rounded-4 bg-white" style="border: 1px solid #e2e8f0 !important;">
                <div class="card-header bg-white py-3 px-4 border-bottom">
                    <h6 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-person-fill-gear text-primary fs-5"></i> 1. Personal Details &amp; Login Credentials
                    </h6>
                </div>

                <form action="<?= \App\Core\Controller::url('/m/staff/store') ?>" method="POST" class="card-body p-4" autocomplete="off" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">

                    <!-- ROW 1: Employee ID, Full Name & Assign System Role -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary mb-1">
                                Employee ID <span class="text-muted fw-normal">(Login ID)</span>
                            </label>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="bi bi-person-badge"></i>
                                </span>
                                <input type="text" name="employee_id" id="staff_create_employee_id" maxlength="50" class="form-control border-start-0 font-monospace <?= !empty($fieldErrors['employee_id']) ? 'is-invalid' : '' ?>" aria-describedby="staff_create_employee_id_error" placeholder="e.g. EMP-001 (auto if blank)" value="<?= htmlspecialchars($oldInput['employee_id'] ?? ($oldInput['staff_code'] ?? '')) ?>" autocomplete="off">
                            </div>
                            <div id="staff_create_employee_id_error" class="invalid-feedback <?= !empty($fieldErrors['employee_id']) ? 'd-block' : '' ?>"><?= htmlspecialchars($fieldErrors['employee_id'] ?? '') ?></div>
                            <div class="form-text text-muted small mt-1" style="font-size: 0.72rem;">
                                Staff can sign in using Employee ID, Email, or Mobile.
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary mb-1">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="bi bi-person"></i>
                                </span>
                                <input type="text" name="name" id="staff_create_name" class="form-control border-start-0 <?= !empty($fieldErrors['name']) ? 'is-invalid' : '' ?>" aria-describedby="staff_create_name_error" placeholder="Enter full name" value="<?= htmlspecialchars($oldInput['name'] ?? '') ?>" required autocomplete="off">
                            </div>
                            <div id="staff_create_name_error" class="invalid-feedback <?= !empty($fieldErrors['name']) ? 'd-block' : '' ?>"><?= htmlspecialchars($fieldErrors['name'] ?? '') ?></div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary mb-1">
                                Assign System Role <span class="text-muted fw-normal">(Optional)</span>
                            </label>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="bi bi-shield-check text-primary"></i>
                                </span>
                                <select name="role_id" id="staff_create_role_id" class="form-select border-start-0" onchange="onRoleDropdownChange(this)">
                                    <option value="">No Role — Custom (<?= count($roles) ?> available)</option>
                                    <?php foreach (array_values($roles) as $roleIdx => $r): ?>
                                        <?php 
                                            $scopeText = !empty($r['concern_code']) ? ($r['concern_code'] . ' - ' . $r['concern_name']) : 'Global (All Concerns)';
                                            $isSelected = ((int)($oldInput['role_id'] ?? 0) === (int)$r['id']) || (!empty($oldInput['role_name']) && strtolower(trim($oldInput['role_name'])) === strtolower(trim($r['name'])));
                                            $roleDisplayNo = (int)($r['display_no'] ?? ($roleIdx + 1));
                                        ?>
                                        <option value="<?= (int)$r['id'] ?>" 
                                                data-name="<?= htmlspecialchars($r['name']) ?>" 
                                                data-concern-id="<?= (int)($r['concern_id'] ?? 0) ?>"
                                                <?= $isSelected ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($r['name']) ?> &bull; [<?= htmlspecialchars($scopeText) ?>] &bull; Role #<?= $roleDisplayNo ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <input type="hidden" name="role_name" id="staff_role_name_hidden" value="<?php
                                $curRoleVal = '';
                                if (!empty($oldInput['role_name'])) {
                                    $curRoleVal = $oldInput['role_name'];
                                } elseif (!empty($oldInput['role_id'])) {
                                    foreach ($roles as $r) {
                                        if ((int)$r['id'] === (int)$oldInput['role_id']) {
                                            $curRoleVal = $r['name'];
                                            break;
                                        }
                                    }
                                }
                                echo htmlspecialchars($curRoleVal);
                            ?>">
                        </div>
                    </div>

                    <!-- ROW 2: Email Address & Password -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary mb-1">
                                Email Address <span class="text-muted fw-normal">(Optional)</span>
                            </label>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="bi bi-envelope"></i>
                                </span>
                                <input type="email" name="email" id="staff_create_email" class="form-control border-start-0 <?= !empty($fieldErrors['email']) ? 'is-invalid' : '' ?>" aria-describedby="staff_create_email_error" placeholder="staff@company.com (optional)" value="<?= htmlspecialchars($oldInput['email'] ?? '') ?>" autocomplete="off">
                            </div>
                            <div id="staff_create_email_error" class="invalid-feedback <?= !empty($fieldErrors['email']) ? 'd-block' : '' ?>"><?= htmlspecialchars($fieldErrors['email'] ?? '') ?></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary mb-1">
                                Password <span class="text-danger">*</span>
                            </label>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="bi bi-key"></i>
                                </span>
                                <input type="password" name="password" id="staff_create_password" class="form-control border-start-0 border-end-0 <?= !empty($fieldErrors['password']) ? 'is-invalid' : '' ?>" aria-describedby="staff_create_password_error" placeholder="Minimum 6 characters" value="<?= htmlspecialchars($oldInput['password'] ?? '') ?>" required autocomplete="new-password">
                                <button class="btn btn-outline-secondary border-start-0" type="button" onclick="toggleCreatePassword(this)" aria-label="Toggle password visibility">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <div id="staff_create_password_error" class="invalid-feedback <?= !empty($fieldErrors['password']) ? 'd-block' : '' ?>"><?= htmlspecialchars($fieldErrors['password'] ?? '') ?></div>
                        </div>
                    </div>

                    <!-- ROW 3: Phone Number & Employment Status -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label small fw-bold text-secondary mb-0">
                                    <i class="bi bi-telephone text-primary me-1"></i> Phone Number
                                </label>
                                <span id="phone_digit_counter" class="badge bg-light text-muted border font-monospace" style="font-size: 0.72rem;">0 / 10 digits</span>
                            </div>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted fw-semibold">+91</span>
                                <input type="tel" name="phone" id="staff_create_phone" maxlength="10" class="form-control border-start-0 border-end-0 font-monospace <?= !empty($fieldErrors['phone']) ? 'is-invalid' : '' ?>" aria-describedby="staff_create_phone_error" placeholder="10-digit mobile" value="<?= htmlspecialchars($oldInput['phone'] ?? '') ?>" oninput="updatePhoneCounter(this)" autocomplete="off">
                                <span class="input-group-text bg-light border-start-0 text-muted">#</span>
                            </div>
                            <div id="staff_create_phone_error" class="invalid-feedback <?= !empty($fieldErrors['phone']) ? 'd-block' : '' ?>"><?= htmlspecialchars($fieldErrors['phone'] ?? '') ?></div>
                            <div class="form-text text-muted small mt-1" style="font-size: 0.73rem;">
                                Only 10-digit numeric mobile numbers (starting with 6-9). Letters and duplicate numbers are rejected.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary mb-1 d-block">
                                Employment Status
                            </label>
                            <div class="input-group staff-input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted">
                                    <i class="bi bi-toggle-on text-success"></i>
                                </span>
                                <select name="status" class="form-select border-start-0">
                                    <option value="active" <?= ($oldInput['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active (Can login &amp; operate)</option>
                                    <option value="inactive" <?= ($oldInput['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive (Disabled)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- ROW 4: Select Department / Operational Concern -->
                    <div class="mb-4 p-3 rounded-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                        <input type="hidden" name="concern_id" id="staff_concern_id" value="">
                        <input type="hidden" name="designation" id="staff_create_designation" value="">
                        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                            <label class="small fw-bold text-dark text-uppercase mb-0 d-flex align-items-center gap-2" style="font-size: 0.78rem; letter-spacing: 0.04em;">
                                <i class="bi bi-buildings-fill text-primary"></i> 2. Select Department / Operational Concern <span class="text-danger">*</span>
                            </label>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="text-muted small d-inline-flex align-items-center gap-1" style="font-size: 0.74rem;">
                                    <i class="bi bi-info-circle text-primary"></i> Auto-scoped based on assigned role
                                </span>
                                <div class="input-group input-group-sm concern-search-group" style="width: 220px;">
                                    <span class="input-group-text bg-white border-end-0 text-secondary">
                                        <i class="bi bi-search"></i>
                                    </span>
                                    <input type="text" id="search_concerns_input" class="form-control form-control-sm border-start-0 border-end-0" placeholder="Search concern..." oninput="filterConcernCards(this.value)" autocomplete="off">
                                    <button type="button" class="btn btn-sm btn-outline-secondary border-start-0 bg-white" onclick="clearConcernSearch()" title="Clear search">
                                        <i class="bi bi-x-lg" style="font-size: 0.7rem;"></i>
                                    </button>
                                </div>
                                <div class="btn-group btn-group-sm concern-bulk-btns">
                                    <button type="button" class="btn btn-outline-secondary px-2" style="font-size: 0.74rem;" onclick="selectAllCreateConcerns(true)">Select All</button>
                                    <button type="button" class="btn btn-outline-secondary px-2" style="font-size: 0.74rem;" onclick="selectAllCreateConcerns(false)">Deselect All</button>
                                </div>
                            </div>
                        </div>
                        <p class="text-secondary small mb-3" style="font-size: 0.75rem;">
                            Choose which business units or retail outlets this staff member can access and operate:
                        </p>
                        <div class="row g-2 mb-1" id="create_concern_checkboxes_grid">
                            <?php if (!empty($canAssignAdmin)): ?>
                                <?php $isAdminOld = !empty($oldInput['is_admin_access']); ?>
                                <div class="col-md-6" data-name="Admin Super Admin Full Access" data-code="ADMIN">
                                    <div class="p-3 border rounded-3 bg-white d-flex align-items-center gap-3 concern-check-card <?= $isAdminOld ? 'border-danger bg-danger bg-opacity-10' : '' ?>" id="box_cid_admin" style="transition: all 0.18s ease; cursor: pointer;" onclick="if(event.target.tagName !== 'INPUT') { const cb = document.getElementById('create_cid_admin'); if(cb) { cb.checked = !cb.checked; cb.dispatchEvent(new Event('change')); } }">
                                        <input class="form-check-input m-0 flex-shrink-0" type="checkbox" name="is_admin_access" value="1" id="create_cid_admin" <?= $isAdminOld ? 'checked' : '' ?> style="width: 18px; height: 18px; cursor: pointer;">
                                        <label class="form-check-label flex-grow-1 mb-0 small d-flex justify-content-between align-items-center gap-2 text-truncate" for="create_cid_admin" style="cursor: pointer;">
                                            <span class="fw-bold text-dark text-truncate" style="font-size: 0.86rem;"><i class="bi bi-shield-lock-fill text-danger me-2"></i>Admin</span>
                                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 font-monospace flex-shrink-0" style="font-size: 0.72rem;">SUPER ADMIN</span>
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($allConcerns as $c): ?>
                                <?php 
                                    $isChecked = !empty($oldInput['concern_ids']) 
                                        && in_array((int)$c['id'], array_map('intval', (array)$oldInput['concern_ids']), true);
                                ?>
                                <div class="col-md-6" data-name="<?= htmlspecialchars($c['name']) ?>" data-code="<?= htmlspecialchars($c['code']) ?>">
                                    <div class="p-3 border rounded-3 bg-white d-flex align-items-center gap-3 concern-check-card" id="box_cid_<?= $c['id'] ?>" style="transition: all 0.18s ease; cursor: pointer;" onclick="if(event.target.tagName !== 'INPUT') { const cb = document.getElementById('create_cid_<?= $c['id'] ?>'); if(cb) { cb.checked = !cb.checked; cb.dispatchEvent(new Event('change')); } }">
                                        <input class="form-check-input create-concern-check m-0 flex-shrink-0" type="checkbox" name="concern_ids[]" value="<?= (int)$c['id'] ?>" id="create_cid_<?= $c['id'] ?>" <?= $isChecked ? 'checked' : '' ?> style="width: 18px; height: 18px; cursor: pointer;">
                                        <label class="form-check-label flex-grow-1 mb-0 small d-flex justify-content-between align-items-center gap-2 text-truncate" for="create_cid_<?= $c['id'] ?>" style="cursor: pointer;">
                                            <span class="fw-bold text-dark text-truncate" style="font-size: 0.86rem;"><i class="bi bi-building text-primary me-2"></i><?= htmlspecialchars($c['name']) ?></span>
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 font-monospace flex-shrink-0" style="font-size: 0.72rem;"><?= htmlspecialchars($c['code']) ?></span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div id="staff_concern_error" class="text-danger small mt-2 <?= !empty($fieldErrors['concern_ids']) ? '' : 'd-none' ?>" role="alert"><?= htmlspecialchars($fieldErrors['concern_ids'] ?? '') ?></div>
                        <div id="no_concerns_match_msg" class="text-muted small text-center py-2" style="display: none;">
                            <i class="bi bi-search me-1"></i> No matching concerns found.
                        </div>
                    </div>

                    <hr class="my-4 opacity-50">

<style>
/* Module CRUD Permissions Matrix - Neatly Aligned & Separated Checkboxes */
.perm-matrix-table th {
    font-size: 0.72rem;
    letter-spacing: 0.04em;
    padding: 10px 8px;
    vertical-align: middle;
}
.perm-matrix-table td {
    padding: 7px 8px;
    vertical-align: middle;
}
.perm-matrix-col-view {
    background: rgba(59, 130, 246, 0.025);
    border-left: 1px solid #f1f5f9;
    border-right: 1px solid #f1f5f9;
}
.perm-matrix-col-add {
    background: rgba(16, 185, 129, 0.025);
    border-right: 1px solid #f1f5f9;
}
.perm-matrix-col-edit {
    background: rgba(245, 158, 11, 0.025);
    border-right: 1px solid #f1f5f9;
}
.perm-matrix-col-delete {
    background: rgba(239, 68, 68, 0.025);
    border-right: 1px solid #f1f5f9;
}

/* Clean Standalone Checkboxes */
.matrix-perm-check {
    width: 20px !important;
    height: 20px !important;
    cursor: pointer !important;
    border: 1.5px solid #94a3b8 !important;
    border-radius: 5px !important;
    margin: 0 !important;
}
.matrix-perm-view:checked {
    background-color: var(--primary) !important;
    border-color: var(--primary) !important;
}
.matrix-perm-add:checked {
    background-color: #059669 !important;
    border-color: #059669 !important;
}
.matrix-perm-edit:checked {
    background-color: #d97706 !important;
    border-color: #d97706 !important;
}
.matrix-perm-delete:checked {
    background-color: #dc2626 !important;
    border-color: #dc2626 !important;
}

/* Row Hover */
.matrix-mod-row:hover {
    background-color: #f8fafc !important;
}

/* Concern Selection Card Hover & Active */
.concern-search-group .input-group-text,
.concern-search-group .form-control,
.concern-search-group .btn,
.concern-bulk-btns .btn {
    border: 1px solid #cbd5e1 !important;
    height: 32px;
    font-size: 0.78rem;
}
.concern-search-group .form-control {
    border-left: 0 !important;
    border-right: 0 !important;
    padding-top: 0.25rem;
    padding-bottom: 0.25rem;
    box-shadow: none !important;
}
.concern-search-group .input-group-text {
    border-right: 0 !important;
}
.concern-search-group .btn {
    border-left: 0 !important;
}
.concern-search-group:focus-within .input-group-text,
.concern-search-group:focus-within .form-control,
.concern-search-group:focus-within .btn {
    border-color: var(--primary) !important;
}
.concern-check-card {
    padding: 11px 14px !important;
    gap: 10px !important;
    min-height: 48px;
}
.concern-check-card:hover {
    border-color: rgba(var(--primary-rgb), 0.45) !important;
    background-color: #f8fafc !important;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.04);
}
.concern-check-card:has(input:checked) {
    border-color: var(--primary) !important;
    background-color: var(--primary-light) !important;
}
.staff-input-group .input-group-text {
    border-width: 2px;
    border-color: var(--border);
}
.staff-input-group:focus-within .input-group-text,
.staff-input-group:focus-within .form-control,
.staff-input-group:focus-within .form-select,
.staff-input-group:focus-within .btn-outline-secondary {
    border-color: var(--primary);
}
.staff-input-group .form-control:focus,
.staff-input-group .form-select:focus {
    box-shadow: none;
}
</style>

                    <!-- 3. MODULE ACCESS & CRUD PERMISSIONS MATRIX -->
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                            <div>
                                <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                    <i class="bi bi-shield-check text-primary fs-5"></i> 3. Module Access &amp; CRUD Permissions (View, Create, Edit, Delete)
                                </h6>
                                <small class="text-secondary">Configure specific View, Create, Edit, and Delete operational rights across selected concern modules.</small>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <div id="role_perm_sync_banner" class="d-none">
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2 font-monospace fw-semibold" style="font-size: 0.75rem;">
                                        <i class="bi bi-shield-fill-check me-1"></i> Auto-loaded from: <span id="sync_role_name_badge"></span>
                                    </span>
                                </div>
                                <div class="btn-group btn-group-sm d-none" id="matrix_quick_actions">
                                    <button type="button" class="btn btn-outline-primary py-1 px-2" style="font-size: 0.74rem;" onclick="setAllMatrixPerms(true)">
                                        <i class="bi bi-check-all me-1"></i> Grant All
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary py-1 px-2" style="font-size: 0.74rem;" onclick="setAllMatrixReadOnly()">
                                        <i class="bi bi-eye me-1"></i> Read-Only
                                    </button>
                                    <button type="button" class="btn btn-outline-danger py-1 px-2" style="font-size: 0.74rem;" onclick="setAllMatrixPerms(false)">
                                        <i class="bi bi-x-lg me-1"></i> Clear All
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- DYNAMIC CONCERN TABS (Shown separately for each selected concern) -->
                        <div class="mb-3" id="concern_matrix_tabs_wrapper">
                            <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                                <span class="small fw-bold text-secondary text-uppercase d-flex align-items-center gap-1" style="font-size: 0.72rem;">
                                    <i class="bi bi-buildings text-primary"></i> Selected Concerns (<span id="concern_selected_count_badge">0</span>) - Click a concern to configure its modules:
                                </span>
                                <span class="badge bg-white text-secondary border px-2 py-1" id="active_tab_module_count_badge" style="font-size: 0.74rem;">
                                    No concern selected
                                </span>
                            </div>
                            <ul class="nav nav-pills gap-2 p-2 bg-light rounded-3 border" id="concern_matrix_pills" role="tablist">
                                <!-- Dynamically populated concern tabs -->
                            </ul>
                        </div>

                        <!-- Container for dynamic serialized permissions inputs -->
                        <div id="dynamic_perms_inputs"></div>

                        <!-- Matrix Table with Separated Checkboxes -->
                        <div class="table-responsive rounded-3 border d-none" id="permissions_matrix_table_wrap">
                            <table class="table table-bordered table-sm align-middle mb-0 perm-matrix-table" id="createStaffMatrixTable" style="font-size: 0.82rem;">
                                <thead class="bg-light text-secondary text-uppercase" style="font-size: 0.72rem;">
                                    <tr>
                                        <th style="width: 40%; vertical-align: middle;" class="ps-3">
                                            <span class="fw-bold">Module / Feature</span>
                                        </th>
                                        <th style="width: 15%;" class="text-center text-primary bg-primary bg-opacity-10 border-start border-end py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="fw-bold">
                                                    <i class="bi bi-eye-fill me-1"></i> View
                                                </div>
                                                <input type="checkbox" id="header_check_view" class="form-check-input m-0 header-col-check" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleHeaderColumn('view', this.checked)" title="Select all View">
                                            </div>
                                        </th>
                                        <th style="width: 15%;" class="text-center text-success bg-success bg-opacity-10 border-end py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="fw-bold">
                                                    <i class="bi bi-plus-circle-fill me-1"></i> Create (Add)
                                                </div>
                                                <input type="checkbox" id="header_check_add" class="form-check-input m-0 header-col-check" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleHeaderColumn('add', this.checked)" title="Select all Create">
                                            </div>
                                        </th>
                                        <th style="width: 15%;" class="text-center text-warning bg-warning bg-opacity-10 text-dark border-end py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="fw-bold">
                                                    <i class="bi bi-pencil-fill me-1"></i> Edit
                                                </div>
                                                <input type="checkbox" id="header_check_edit" class="form-check-input m-0 header-col-check" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleHeaderColumn('edit', this.checked)" title="Select all Edit">
                                            </div>
                                        </th>
                                        <th style="width: 15%;" class="text-center text-danger bg-danger bg-opacity-10 border-end py-2">
                                            <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                                <div class="fw-bold">
                                                    <i class="bi bi-trash-fill me-1"></i> Delete
                                                </div>
                                                <input type="checkbox" id="header_check_delete" class="form-check-input m-0 header-col-check" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleHeaderColumn('delete', this.checked)" title="Select all Delete">
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($groupOrder as $grpName): ?>
                                        <?php if (empty($groupedModules[$grpName])) continue; ?>
                                        <tr class="table-secondary matrix-group-header" data-group="<?= htmlspecialchars($grpName) ?>">
                                            <td colspan="5" class="fw-bold text-dark py-1.5 px-3 text-uppercase" style="font-size: 0.74rem; letter-spacing: 0.05em; background: #e2e8f0;">
                                                <i class="bi bi-folder2-open me-1.5 text-primary"></i> <?= htmlspecialchars($grpName) ?>
                                            </td>
                                        </tr>
                                        <?php foreach ($groupedModules[$grpName] as $m): $mid = (int)$m['id']; ?>
                                            <tr id="matrix_row_<?= $mid ?>" class="matrix-mod-row" data-mid="<?= $mid ?>" data-group="<?= htmlspecialchars($grpName) ?>">
                                                <td class="ps-3 py-2">
                                                    <div class="d-flex align-items-center gap-2">
                                                        <i class="bi <?= htmlspecialchars($m['icon'] ?: 'bi-app') ?> text-primary fs-6"></i>
                                                        <span class="fw-semibold text-dark" style="font-size: 0.84rem;"><?= htmlspecialchars($m['name']) ?></span>
                                                    </div>
                                                    <?php if (($m['code'] ?? '') === 'billing'): ?>
                                                        <div class="mt-1.5 pt-1 border-top border-light-subtle">
                                                            <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                                                <input class="form-check-input matrix-perm-check matrix-perm-edit-price matrix-row-<?= $mid ?>"
                                                                       type="checkbox" role="switch" value="1" id="m_edit_price_<?= $mid ?>"
                                                                       onchange="onPermCheckboxChange(<?= $mid ?>, 'edit_price', this.checked)"
                                                                       style="cursor: pointer;">
                                                                <label class="form-check-label small fw-semibold text-primary" for="m_edit_price_<?= $mid ?>" style="font-size: 0.74rem; cursor: pointer;">
                                                                    Billed Price Edit in POS Billing
                                                                </label>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <!-- View -->
                                                <td class="text-center perm-matrix-col-view">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input matrix-perm-check matrix-perm-view matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="m_view_<?= $mid ?>"
                                                               onchange="onPermCheckboxChange(<?= $mid ?>, 'view', this.checked)">
                                                    </div>
                                                </td>
                                                <!-- Create -->
                                                <td class="text-center perm-matrix-col-add">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input matrix-perm-check matrix-perm-add matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="m_add_<?= $mid ?>"
                                                               onchange="onPermCheckboxChange(<?= $mid ?>, 'add', this.checked)">
                                                    </div>
                                                </td>
                                                <!-- Edit -->
                                                <td class="text-center perm-matrix-col-edit">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input matrix-perm-check matrix-perm-edit matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="m_edit_<?= $mid ?>"
                                                               onchange="onPermCheckboxChange(<?= $mid ?>, 'edit', this.checked)">
                                                    </div>
                                                </td>
                                                <!-- Delete -->
                                                <td class="text-center perm-matrix-col-delete">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input matrix-perm-check matrix-perm-delete matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="m_delete_<?= $mid ?>"
                                                               onchange="onPermCheckboxChange(<?= $mid ?>, 'delete', this.checked)">
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Buttons -->
                    <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                        <a href="<?= \App\Core\Controller::url('/m/staff' . ($selectedCid ? '?concern_id=' . $selectedCid : '')) ?>" class="btn btn-light rounded-pill px-4 text-secondary">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" style="background: var(--primary); border-color: var(--primary);">
                            <i class="bi bi-check-circle-fill me-1"></i> Register Staff Member
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
window.allConcerns = <?= json_encode($allConcerns ?? []) ?>;
window.allRolePerms = <?= json_encode($allRolePerms ?? []) ?>;
window.concernModules = <?= json_encode($concernModules ?? []) ?>;
window.allModules = <?= json_encode(array_map(fn($m) => ['id' => (int)$m['id'], 'code' => $m['code']], $modules)) ?>;
window.allModuleIds = <?= json_encode(array_map(fn($m) => (int)$m['id'], $modules)) ?>;
window.activeConcernId = null;
window.concernPerms = <?= json_encode(!empty($oldInput['perms']) ? $oldInput['perms'] : new stdClass()) ?>;

const ADMIN_OPTIONAL_MODULE_CODES = ['backup', 'printer_config'];

function getAdminOptionalModuleIds() {
    return (window.allModules || [])
        .filter(m => ADMIN_OPTIONAL_MODULE_CODES.includes(m.code))
        .map(m => parseInt(m.id));
}

function isAdminAccessSelected() {
    const adminCb = document.getElementById('create_cid_admin');
    return Boolean(adminCb && adminCb.checked);
}

function grantFullAdminPermissions() {
    const cids = getSelectedConcernIds();
    const allMids = (window.allModuleIds || []).map(Number);
    const optionalIds = getAdminOptionalModuleIds();
    cids.forEach(cid => {
        if (!window.concernPerms[cid]) {
            window.concernPerms[cid] = {};
        }
        allMids.forEach(mid => {
            if (optionalIds.includes(mid)) {
                if (!window.concernPerms[cid][mid]) {
                    window.concernPerms[cid][mid] = {
                        view: 0,
                        add: 0,
                        edit: 0,
                        delete: 0,
                        edit_price: 0,
                    };
                }
            } else {
                window.concernPerms[cid][mid] = {
                    view: 1,
                    add: 1,
                    edit: 1,
                    delete: 1,
                    edit_price: 0,
                };
            }
        });
    });
}

function onAdminAccessToggle() {
    const adminCb = document.getElementById('create_cid_admin');
    const adminBox = document.getElementById('box_cid_admin');
    const isAdmin = Boolean(adminCb && adminCb.checked);

    if (adminBox) {
        adminBox.classList.toggle('border-danger', isAdmin);
        adminBox.classList.toggle('bg-danger', isAdmin);
        adminBox.classList.toggle('bg-opacity-10', isAdmin);
    }

    if (isAdmin) {
        document.querySelectorAll('.create-concern-check').forEach(cb => {
            cb.checked = true;
        });
        clearConcernSelectionError();
        const roleId = getSelectedStaffRoleId();
        if (roleId > 0) {
            getSelectedConcernIds().forEach(cid => populateConcernPermsFromRole(cid, roleId));
        } else {
            grantFullAdminPermissions();
        }
    } else {
        document.querySelectorAll('.create-concern-check').forEach(cb => {
            cb.checked = false;
        });
        window.concernPerms = {};
        window.activeConcernId = null;
        document.querySelectorAll('.matrix-perm-check').forEach(cb => {
            cb.checked = false;
            cb.disabled = false;
            cb.removeAttribute('title');
        });
    }

    renderConcernTabs();
    updateHeaderCheckboxesState();
}

function getSelectedConcernIds() {
    const cids = [];
    document.querySelectorAll('.create-concern-check:checked').forEach(cb => {
        const val = parseInt(cb.value);
        if (val && !cids.includes(val)) {
            cids.push(val);
        }
    });
    const hiddenCid = document.getElementById('staff_concern_id');
    if (hiddenCid && cids.length > 0) {
        hiddenCid.value = cids[0];
    }
    return cids;
}

function renderConcernTabs() {
    const cids = getSelectedConcernIds();
    const countBadge = document.getElementById('concern_selected_count_badge');
    if (countBadge) {
        countBadge.textContent = cids.length;
    }

    if (!window.activeConcernId || !cids.includes(window.activeConcernId)) {
        window.activeConcernId = cids.length > 0 ? cids[0] : null;
    }

    const pillsUl = document.getElementById('concern_matrix_pills');
    const matrixWrap = document.getElementById('permissions_matrix_table_wrap');
    const quickActions = document.getElementById('matrix_quick_actions');
    if (!pillsUl) return;
    pillsUl.innerHTML = '';

    if (cids.length === 0) {
        pillsUl.innerHTML = '<li class="nav-item p-2 text-muted small"><i class="bi bi-info-circle me-1 text-primary"></i> Please check at least one concern in Section 2 above to configure module permissions.</li>';
        const badge = document.getElementById('active_tab_module_count_badge');
        if (badge) badge.textContent = 'No concern selected';
        if (matrixWrap) matrixWrap.classList.add('d-none');
        if (quickActions) quickActions.classList.add('d-none');

        // Hide module rows and group headers when no concern is selected
        document.querySelectorAll('.matrix-mod-row').forEach(row => row.style.display = 'none');
        document.querySelectorAll('.matrix-group-header').forEach(header => header.style.display = 'none');
        return;
    }

    if (matrixWrap) matrixWrap.classList.remove('d-none');
    if (quickActions) quickActions.classList.remove('d-none');

    if (isAdminAccessSelected()) {
        const modCount = (window.allModuleIds || []).length;
        const li = document.createElement('li');
        li.className = 'nav-item';
        li.innerHTML = `
            <button type="button" class="btn btn-sm btn-danger text-white shadow-sm rounded-pill px-3 py-1 d-flex align-items-center gap-2 fw-semibold" style="font-size: 0.78rem;">
                <i class="bi bi-shield-lock-fill"></i>
                <span>Admin Access (All Concerns)</span>
                <span class="badge bg-white text-danger font-monospace ms-1" style="font-size: 0.68rem;">ALL &bull; ${modCount} Modules</span>
            </button>
        `;
        pillsUl.appendChild(li);
    } else {
        cids.forEach(cid => {
            const c = (window.allConcerns || []).find(item => parseInt(item.id) === cid);
            const name = c ? c.name : 'Concern #' + cid;
            const code = c ? c.code : 'CON';
            const modCount = (window.concernModules[cid] || []).length;
            const isActive = (cid === window.activeConcernId);

            const li = document.createElement('li');
            li.className = 'nav-item';
            li.innerHTML = `
                <button type="button" class="btn btn-sm ${isActive ? 'btn-primary text-white shadow-sm' : 'btn-outline-secondary bg-white text-dark'} rounded-pill px-3 py-1 d-flex align-items-center gap-2 fw-semibold" style="font-size: 0.78rem;" onclick="switchConcernTab(${cid})">
                    <i class="bi bi-building"></i>
                    <span>${escapeHtml(name)}</span>
                    <span class="badge ${isActive ? 'bg-white text-primary' : 'bg-light text-secondary border'} font-monospace ms-1" style="font-size: 0.68rem;">${escapeHtml(code)} &bull; ${modCount} Modules</span>
                </button>
            `;
            pillsUl.appendChild(li);
        });
    }

    applyConcernView(window.activeConcernId);
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function isPermissionEnabled(permissions, action) {
    if (!permissions) return false;
    const value = permissions[action] !== undefined ? permissions[action] : permissions['can_' + action];
    return Number(value || 0) === 1;
}

function saveActiveTabPerms() {
    if (!window.activeConcernId) return;
    if (!window.concernPerms[window.activeConcernId]) {
        window.concernPerms[window.activeConcernId] = {};
    }
    const allowed = getEffectiveAllowedModulesForConcern(window.activeConcernId);
    allowed.forEach(mid => {
        const epCb = document.getElementById('m_edit_price_' + mid);
        window.concernPerms[window.activeConcernId][mid] = {
            view: document.getElementById('m_view_' + mid)?.checked ? 1 : 0,
            add: document.getElementById('m_add_' + mid)?.checked ? 1 : 0,
            edit: document.getElementById('m_edit_' + mid)?.checked ? 1 : 0,
            delete: document.getElementById('m_delete_' + mid)?.checked ? 1 : 0,
            edit_price: epCb && epCb.checked ? 1 : 0,
        };
    });
}

function switchConcernTab(newCid) {
    saveActiveTabPerms();
    window.activeConcernId = newCid;
    renderConcernTabs();
}

function getSelectedStaffRoleId() {
    const roleSelect = document.getElementById('staff_create_role_id');
    return roleSelect ? (parseInt(roleSelect.value) || 0) : 0;
}

function getEffectiveAllowedModulesForConcern(cid) {
    if (isAdminAccessSelected()) {
        return (window.allModuleIds || []).map(Number);
    }
    return (window.concernModules && window.concernModules[cid])
        ? window.concernModules[cid].map(Number)
        : [];
}

function applyConcernView(cid) {
    if (!cid) return;
    const c = (window.allConcerns || []).find(item => parseInt(item.id) === cid);
    const name = c ? c.name : 'Concern #' + cid;
    const allowed = getEffectiveAllowedModulesForConcern(cid);
    const badge = document.getElementById('active_tab_module_count_badge');
    if (badge) {
        if (isAdminAccessSelected()) {
            badge.innerHTML = `<i class="bi bi-shield-lock-fill text-danger me-1"></i> Super Admin mode: Showing all <strong>${allowed.length}</strong> modules (including Super Admin) for <strong>${escapeHtml(name)}</strong>`;
        } else {
            badge.innerHTML = `<i class="bi bi-shield-check text-success me-1"></i> Showing <strong>${allowed.length}</strong> modules provisioned for <strong>${escapeHtml(name)}</strong>`;
        }
    }

    const groupCount = {};
    document.querySelectorAll('.matrix-mod-row').forEach(row => {
        const mid = parseInt(row.getAttribute('data-mid'));
        const grp = row.getAttribute('data-group');
        if (allowed.includes(mid)) {
            row.style.display = '';
            groupCount[grp] = (groupCount[grp] || 0) + 1;
        } else {
            row.style.display = 'none';
        }
    });

    document.querySelectorAll('.matrix-group-header').forEach(header => {
        const grp = header.getAttribute('data-group');
        header.style.display = (groupCount[grp] && groupCount[grp] > 0) ? '' : 'none';
    });

    // Populate the selected concern's explicit permissions. The role supplies defaults only.
    const perms = window.concernPerms[cid] || {};
    allowed.forEach(mid => {
        const p = perms[mid] || {};
        const map = { view: 'm_view_', add: 'm_add_', edit: 'm_edit_', delete: 'm_delete_', edit_price: 'm_edit_price_' };
        Object.keys(map).forEach(act => {
            const cb = document.getElementById(map[act] + mid);
            if (!cb) return;
            cb.disabled = false;
            cb.checked = isPermissionEnabled(p, act);
            cb.removeAttribute('title');
        });
    });

    updateHeaderCheckboxesState();
}

function onPermCheckboxChange(mid, act, checked) {
    if (!window.activeConcernId) return;
    if (!window.concernPerms[window.activeConcernId]) {
        window.concernPerms[window.activeConcernId] = {};
    }
    if (!window.concernPerms[window.activeConcernId][mid]) {
        window.concernPerms[window.activeConcernId][mid] = {};
    }

    const vCb = document.getElementById('m_view_' + mid);
    const aCb = document.getElementById('m_add_' + mid);
    const eCb = document.getElementById('m_edit_' + mid);
    const dCb = document.getElementById('m_delete_' + mid);
    const epCb = document.getElementById('m_edit_price_' + mid);

    if (act === 'view' && !checked) {
        if (aCb) aCb.checked = false;
        if (eCb) eCb.checked = false;
        if (dCb) dCb.checked = false;
        if (epCb) epCb.checked = false;
        window.concernPerms[window.activeConcernId][mid]['add'] = 0;
        window.concernPerms[window.activeConcernId][mid]['edit'] = 0;
        window.concernPerms[window.activeConcernId][mid]['delete'] = 0;
        window.concernPerms[window.activeConcernId][mid]['edit_price'] = 0;
    } else if (act !== 'view' && checked) {
        if (vCb) vCb.checked = true;
        window.concernPerms[window.activeConcernId][mid]['view'] = 1;
    }

    window.concernPerms[window.activeConcernId][mid][act] = checked ? 1 : 0;
    updateHeaderCheckboxesState();
}

function populateConcernPermsFromRole(cid, roleId) {
    if (!cid || !roleId || !window.allRolePerms) return;
    const roleIdInt = parseInt(roleId);
    const rPerms = window.allRolePerms[roleIdInt] || {};
    const allowed = (window.concernModules && window.concernModules[cid])
        ? window.concernModules[cid].map(Number)
        : [];

    window.concernPerms[cid] = {};
    allowed.forEach(mid => {
        const rp = rPerms[mid];
        window.concernPerms[cid][mid] = rp ? {
            view: isPermissionEnabled(rp, 'view') ? 1 : 0,
            add: isPermissionEnabled(rp, 'add') ? 1 : 0,
            edit: isPermissionEnabled(rp, 'edit') ? 1 : 0,
            delete: isPermissionEnabled(rp, 'delete') ? 1 : 0,
            edit_price: isPermissionEnabled(rp, 'edit_price') ? 1 : 0
        } : { view: 0, add: 0, edit: 0, delete: 0, edit_price: 0 };
    });
}

function onConcernSelectionChanged() {
    saveActiveTabPerms();
    if (getSelectedConcernIds().length > 0) {
        clearConcernSelectionError();
    }
    const roleSelect = document.getElementById('staff_create_role_id');
    const roleId = roleSelect ? parseInt(roleSelect.value || 0) : 0;
    if (roleId) {
        getSelectedConcernIds().forEach(cid => {
            if (!window.concernPerms[cid] || Object.keys(window.concernPerms[cid]).length === 0) {
                populateConcernPermsFromRole(cid, roleId);
            }
        });
    }
    renderConcernTabs();
}

function showConcernSelectionError(message) {
    const error = document.getElementById('staff_concern_error');
    if (!error) return;
    error.textContent = message;
    error.classList.remove('d-none');
}

function clearConcernSelectionError() {
    const error = document.getElementById('staff_concern_error');
    if (!error) return;
    error.textContent = '';
    error.classList.add('d-none');
}

document.addEventListener('DOMContentLoaded', function() {
    // Attach listeners to concern checkboxes
    const adminCb = document.getElementById('create_cid_admin');
    if (adminCb) {
        adminCb.addEventListener('change', onAdminAccessToggle);
    }
    document.querySelectorAll('.create-concern-check').forEach(cb => {
        cb.addEventListener('change', onConcernSelectionChanged);
    });

    const roleSelect = document.getElementById('staff_create_role_id');
    if (adminCb && adminCb.checked) {
        onAdminAccessToggle();
    } else if (roleSelect && roleSelect.value) {
        onRoleDropdownChange(roleSelect);
    } else {
        renderConcernTabs();
        updateHeaderCheckboxesState();
    }
});

function toggleHeaderColumn(action, checked) {
    if (!window.activeConcernId) {
        showConcernSelectionError('Please select a business concern before configuring permissions.');
        return;
    }
    const allowed = getEffectiveAllowedModulesForConcern(window.activeConcernId);
    document.querySelectorAll('.matrix-perm-' + action).forEach(cb => {
        const row = cb.closest('tr');
        if (row && row.style.display !== 'none' && !cb.disabled) {
            cb.checked = checked;
            const mid = parseInt(row.getAttribute('data-mid'));
            if (mid && allowed.includes(mid)) {
                if (!window.concernPerms[window.activeConcernId]) window.concernPerms[window.activeConcernId] = {};
                if (!window.concernPerms[window.activeConcernId][mid]) window.concernPerms[window.activeConcernId][mid] = {};
                window.concernPerms[window.activeConcernId][mid][action] = checked ? 1 : 0;

                if (action === 'view' && !checked) {
                    const aCb = document.getElementById('m_add_' + mid);
                    const eCb = document.getElementById('m_edit_' + mid);
                    const dCb = document.getElementById('m_delete_' + mid);
                    const epCb = document.getElementById('m_edit_price_' + mid);
                    if (aCb) aCb.checked = false;
                    if (eCb) eCb.checked = false;
                    if (dCb) dCb.checked = false;
                    if (epCb) epCb.checked = false;
                    window.concernPerms[window.activeConcernId][mid]['add'] = 0;
                    window.concernPerms[window.activeConcernId][mid]['edit'] = 0;
                    window.concernPerms[window.activeConcernId][mid]['delete'] = 0;
                    window.concernPerms[window.activeConcernId][mid]['edit_price'] = 0;
                } else if (action !== 'view' && checked) {
                    const vCb = document.getElementById('m_view_' + mid);
                    if (vCb && !vCb.disabled) {
                        vCb.checked = true;
                        window.concernPerms[window.activeConcernId][mid]['view'] = 1;
                    }
                }
            }
        }
    });
    updateHeaderCheckboxesState();
}

function toggleMasterSelectAll(checked) {
    setAllMatrixPerms(checked);
}

function updateHeaderCheckboxesState() {
    const actions = ['view', 'add', 'edit', 'delete'];
    let allCheckedCount = 0;
    let totalAllCount = 0;

    actions.forEach(act => {
        const visibleCbs = Array.from(document.querySelectorAll('.matrix-perm-' + act)).filter(cb => {
            const row = cb.closest('tr');
            return row && row.style.display !== 'none';
        });
        const headerCb = document.getElementById('header_check_' + act);
        if (!visibleCbs.length || !headerCb) return;

        let checkedCount = 0;
        visibleCbs.forEach(cb => {
            if (cb.checked) checkedCount++;
        });

        totalAllCount += visibleCbs.length;
        allCheckedCount += checkedCount;

        if (checkedCount === visibleCbs.length && visibleCbs.length > 0) {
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

    const masterCb = document.getElementById('header_master_check_all');
    if (masterCb && totalAllCount > 0) {
        masterCb.checked = (allCheckedCount === totalAllCount && totalAllCount > 0);
        masterCb.indeterminate = (allCheckedCount > 0 && allCheckedCount < totalAllCount);
    }
}

function onRoleChangedInCreate(roleId) {
    if (!roleId || !window.allRolePerms) return;
    const rolePerms = window.allRolePerms[roleId] || {};
    const textNotice = document.getElementById('perm_sync_role_text');
    if (textNotice) {
        textNotice.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i> Permissions auto-populated from selected role.';
    }

    if (window.activeConcernId) {
        if (!window.concernPerms[window.activeConcernId]) {
            window.concernPerms[window.activeConcernId] = {};
        }
        Object.keys(rolePerms).forEach(mid => {
            const rp = rolePerms[mid];
            window.concernPerms[window.activeConcernId][mid] = {
                view: isPermissionEnabled(rp, 'view') ? 1 : 0,
                add: isPermissionEnabled(rp, 'add') ? 1 : 0,
                edit: isPermissionEnabled(rp, 'edit') ? 1 : 0,
                delete: isPermissionEnabled(rp, 'delete') ? 1 : 0,
                edit_price: isPermissionEnabled(rp, 'edit_price') ? 1 : 0,
            };
        });
        applyConcernView(window.activeConcernId);
    }
}

function setAllMatrixPerms(checked) {
    if (!window.activeConcernId) {
        showConcernSelectionError('Please select a business concern before configuring permissions.');
        return;
    }
    const allowed = getEffectiveAllowedModulesForConcern(window.activeConcernId);
    document.querySelectorAll('.matrix-perm-check').forEach(cb => {
        const row = cb.closest('tr');
        if (row && row.style.display !== 'none' && !cb.disabled) {
            if (cb.classList.contains('matrix-perm-edit-price') && checked) {
                return; // Billed Price Edit is opt-in and only enabled explicitly
            }
            cb.checked = checked;
            const mid = parseInt(row.getAttribute('data-mid'));
            if (mid && allowed.includes(mid)) {
                if (!window.concernPerms[window.activeConcernId]) window.concernPerms[window.activeConcernId] = {};
                if (!window.concernPerms[window.activeConcernId][mid]) window.concernPerms[window.activeConcernId][mid] = {};
                ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(act => {
                    const cls = act === 'edit_price' ? 'matrix-perm-edit-price' : ('matrix-perm-' + act);
                    if (cb.classList.contains(cls)) {
                        window.concernPerms[window.activeConcernId][mid][act] = checked ? 1 : 0;
                    }
                });
            }
        }
    });
    updateHeaderCheckboxesState();
}

function setAllMatrixReadOnly() {
    if (!window.activeConcernId) {
        showConcernSelectionError('Please select a business concern before configuring permissions.');
        return;
    }
    const allowed = getEffectiveAllowedModulesForConcern(window.activeConcernId);
    document.querySelectorAll('.matrix-perm-check').forEach(cb => {
        const row = cb.closest('tr');
        if (row && row.style.display !== 'none' && !cb.disabled) {
            const isView = cb.classList.contains('matrix-perm-view');
            cb.checked = isView;
            const mid = parseInt(row.getAttribute('data-mid'));
            if (mid && allowed.includes(mid)) {
                if (!window.concernPerms[window.activeConcernId]) window.concernPerms[window.activeConcernId] = {};
                if (!window.concernPerms[window.activeConcernId][mid]) window.concernPerms[window.activeConcernId][mid] = {};
                ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(act => {
                    const cls = act === 'edit_price' ? 'matrix-perm-edit-price' : ('matrix-perm-' + act);
                    if (cb.classList.contains(cls)) {
                        window.concernPerms[window.activeConcernId][mid][act] = (act === 'view') ? 1 : 0;
                    }
                });
            }
        }
    });
    updateHeaderCheckboxesState();
}

function setColumnMatrixPerm(action, checked) {
    toggleHeaderColumn(action, checked);
}

function selectAllCreateConcerns(check) {
    if (!check) {
        const adminCb = document.getElementById('create_cid_admin');
        if (adminCb && adminCb.checked) {
            adminCb.checked = false;
            const adminBox = document.getElementById('box_cid_admin');
            if (adminBox) {
                adminBox.classList.remove('border-danger', 'bg-danger', 'bg-opacity-10');
            }
        }
    }
    document.querySelectorAll('.create-concern-check').forEach(cb => {
        const col = cb.closest('.col-md-6');
        if (col && col.style.display !== 'none') {
            cb.checked = check;
        }
    });
    onConcernSelectionChanged();
}

function filterConcernCards(query) {
    const term = (query || '').trim().toLowerCase();
    let visibleCount = 0;
    document.querySelectorAll('#create_concern_checkboxes_grid .col-md-6').forEach(col => {
        const name = (col.getAttribute('data-name') || '').toLowerCase();
        const code = (col.getAttribute('data-code') || '').toLowerCase();
        if (!term || name.includes(term) || code.includes(term)) {
            col.style.display = '';
            visibleCount++;
        } else {
            col.style.display = 'none';
        }
    });

    const noMatchesEl = document.getElementById('no_concerns_match_msg');
    if (noMatchesEl) {
        noMatchesEl.style.display = (visibleCount === 0) ? 'block' : 'none';
    }
}

function clearConcernSearch() {
    const input = document.getElementById('search_concerns_input');
    if (input) {
        input.value = '';
        filterConcernCards('');
        input.focus();
    }
}

function toggleCreatePassword(btn) {
    const input = document.getElementById('staff_create_password');
    if (!input) return;
    const icon = btn.querySelector('i');
    if (input.type === 'password') {
        input.type = 'text';
        if (icon) {
            icon.className = 'bi bi-eye-slash';
        }
    } else {
        input.type = 'password';
        if (icon) {
            icon.className = 'bi bi-eye';
        }
    }
}

function updatePhoneCounter(input) {
    if (!input) return;
    input.value = input.value.replace(/[^0-9]/g, '');
    const len = input.value.length;
    const badge = document.getElementById('phone_digit_counter');
    if (badge) {
        badge.textContent = len + ' / 10 digits';
        if (len === 10) {
            badge.className = 'badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 font-monospace';
        } else {
            badge.className = 'badge bg-light text-muted border font-monospace';
        }
    }
}

function onRoleDropdownChange(selectEl) {
    if (!selectEl) return;
    const selectedOption = selectEl.options[selectEl.selectedIndex];
    const roleIdVal = selectEl.value;
    const roleId = parseInt(roleIdVal || 0);

    const hiddenName = document.getElementById('staff_role_name_hidden');
    const desigInput = document.getElementById('staff_create_designation');
    const syncBanner = document.getElementById('role_perm_sync_banner');
    const syncNameBadge = document.getElementById('sync_role_name_badge');

    if (!roleId || !selectedOption) {
        if (hiddenName) hiddenName.value = '';
        if (syncBanner) syncBanner.classList.add('d-none');
        getSelectedConcernIds().forEach(cid => {
            window.concernPerms[cid] = {};
        });
        if (window.activeConcernId) {
            applyConcernView(window.activeConcernId);
        }
        return;
    }

    const roleName = selectedOption.getAttribute('data-name') || '';
    const roleConcernId = parseInt(selectedOption.getAttribute('data-concern-id') || 0);

    if (hiddenName) hiddenName.value = roleName;
    if (desigInput && !desigInput.value) desigInput.value = roleName;

    if (syncBanner && syncNameBadge) {
        syncNameBadge.textContent = roleName;
        syncBanner.classList.remove('d-none');
    }

    // 1. If this role is assigned to a specific concern, ensure that concern checkbox is checked
    if (roleConcernId > 0) {
        const targetCb = document.getElementById('create_cid_' + roleConcernId);
        if (targetCb && !targetCb.checked) {
            targetCb.checked = true;
        }
        window.activeConcernId = roleConcernId;
    }

    // 2. If no concern is checked at all, check the first available concern
    let selectedCids = getSelectedConcernIds();
    if (selectedCids.length === 0) {
        const firstCb = document.querySelector('.create-concern-check');
        if (firstCb) {
            firstCb.checked = true;
            selectedCids = getSelectedConcernIds();
            window.activeConcernId = selectedCids[0];
        }
    }

    // 3. Populate permissions for all selected concerns from this role
    selectedCids.forEach(cid => {
        populateConcernPermsFromRole(cid, roleId);
    });

    // 4. Update tabs and refresh active concern view
    renderConcernTabs();
}

function applyRolePermissions(roleId) {
    if (!roleId || !window.allRolePerms) return;
    const selectedCids = getSelectedConcernIds();
    selectedCids.forEach(cid => {
        populateConcernPermsFromRole(cid, roleId);
    });

    if (window.activeConcernId) {
        applyConcernView(window.activeConcernId);
    }
}

// Prepare structured per-concern permissions on form submit
function preparePermsOnSubmit() {
    saveActiveTabPerms();
    const container = document.getElementById('dynamic_perms_inputs');
    if (!container) return;
    container.innerHTML = '';

    const selectedCids = getSelectedConcernIds();
    const adminMode = isAdminAccessSelected();
    const adminPerms = adminMode ? (window.concernPerms[window.activeConcernId] || {}) : null;
    selectedCids.forEach(cid => {
        const allowed = getEffectiveAllowedModulesForConcern(cid);
        const perms = adminMode ? adminPerms : (window.concernPerms[cid] || {});
        allowed.forEach(mid => {
            const p = perms[mid] || {};
            ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(act => {
                if (isPermissionEnabled(p, act)) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = `perms[${cid}][${mid}][${act}]`;
                    input.value = '1';
                    container.appendChild(input);
                }
            });
        });
    });

    // Remove name attribute from visible table checkboxes so they don't overwrite perms array
    document.querySelectorAll('.matrix-perm-check').forEach(cb => {
        cb.removeAttribute('name');
    });
}

// Prevent browser password manager from automatically filling saved admin credentials
document.addEventListener('DOMContentLoaded', () => {
    const clearAutofill = () => {
        const hasOld = <?= !empty($oldInput['email']) || !empty($oldInput['name']) ? 'true' : 'false' ?>;
        if (hasOld) return; // Retain user's entered form data when returning from validation error
        const emailEl = document.getElementById('staff_create_email');
        const passEl = document.getElementById('staff_create_password');
        if (emailEl) emailEl.value = '';
        if (passEl) passEl.value = '';
    };
    clearAutofill();
    setTimeout(clearAutofill, 50);
    setTimeout(clearAutofill, 200);
    const phoneInputEl = document.getElementById('staff_create_phone');
    if (phoneInputEl && phoneInputEl.value) {
        updatePhoneCounter(phoneInputEl);
    }

    const staffForm = document.querySelector('form[action*="/m/staff/store"]');
    if (staffForm) {
        const fieldMap = [
            { inputId: 'staff_create_employee_id', errorId: 'staff_create_employee_id_error' },
            { inputId: 'staff_create_name', errorId: 'staff_create_name_error' },
            { inputId: 'staff_create_email', errorId: 'staff_create_email_error' },
            { inputId: 'staff_create_password', errorId: 'staff_create_password_error' },
            { inputId: 'staff_create_phone', errorId: 'staff_create_phone_error' },
        ];
        const fieldValidators = {
            staff_create_employee_id: input => {
                const employeeId = input.value.trim();
                if (!employeeId) return '';
                return !/^[A-Za-z0-9._\-\/]{2,50}$/.test(employeeId)
                    ? 'Employee ID must be 2–50 characters (letters, numbers, -, _, ., / without spaces).'
                    : '';
            },
            staff_create_name: input => input.value.trim().length < 2
                ? 'Full name must be at least 2 characters.'
                : '',
            staff_create_email: input => {
                const email = input.value.trim();
                return email && !input.checkValidity() ? 'Enter a valid email address.' : '';
            },
            staff_create_password: input => {
                const password = input.value.trim();
                return !password
                    ? 'Password is required.'
                    : (password.length < 6 ? 'Password must be at least 6 characters long.' : '');
            },
            staff_create_phone: input => {
                const phone = input.value.trim();
                return phone && phone.length !== 10
                    ? 'Phone / mobile number must be 10 digits.'
                    : '';
            },
        };
        let submitAttempted = false;
        const setFieldError = (inputId, errorId, message) => {
            const input = document.getElementById(inputId);
            const error = document.getElementById(errorId);
            if (!input || !error) return;
            input.classList.toggle('is-invalid', Boolean(message));
            error.textContent = message;
            error.classList.toggle('d-block', Boolean(message));
        };

        const validateField = (inputId, errorId) => {
            const input = document.getElementById(inputId);
            if (!input) return '';
            const message = fieldValidators[inputId](input);
            setFieldError(inputId, errorId, message);
            return message;
        };

        fieldMap.forEach(({ inputId, errorId }) => {
            const input = document.getElementById(inputId);
            if (!input) return;
            input.addEventListener('blur', () => {
                input.dataset.validationTouched = '1';
                validateField(inputId, errorId);
            });
            input.addEventListener('input', () => {
                if (input.dataset.validationTouched === '1' || submitAttempted) {
                    validateField(inputId, errorId);
                }
            });
        });

        staffForm.addEventListener('submit', (e) => {
            submitAttempted = true;
            let firstInvalidInput = null;
            const selectedCids = getSelectedConcernIds();

            fieldMap.forEach(({ inputId, errorId }) => {
                const message = validateField(inputId, errorId);
                const input = document.getElementById(inputId);
                if (message && !firstInvalidInput) firstInvalidInput = input;
            });

            if (selectedCids.length === 0 && !isAdminAccessSelected()) {
                showConcernSelectionError('Please select at least one business concern for this staff member.');
            } else {
                clearConcernSelectionError();
            }

            if (firstInvalidInput || (selectedCids.length === 0 && !isAdminAccessSelected())) {
                e.preventDefault();
                if (firstInvalidInput) {
                    firstInvalidInput.focus();
                    firstInvalidInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    document.getElementById('staff_concern_error').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }

            preparePermsOnSubmit();
            staffForm.querySelectorAll('[readonly]').forEach(el => el.removeAttribute('readonly'));
        });
    }
});
</script>
