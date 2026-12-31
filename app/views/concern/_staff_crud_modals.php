<?php
// app/views/concern/_staff_crud_modals.php - Shared Edit & View Staff Modals (with Module CRUD Permissions Matrix)
$staffReturnTo = $staffReturnTo ?? '';
$staffReturnConcernId = $staffReturnConcernId ?? '';
$defaultStaffCid = (int)($selectedCid ?? $concernFilter ?? 0);
$staffRoles = $staffRoles ?? $allRoles ?? [];
?>
<!-- ========================================== -->
<!-- EDIT STAFF MODAL -->
<!-- ========================================== -->
<div class="modal fade" id="modalEditStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <form action="<?= \App\Core\Controller::url('/m/staff/update') ?>" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <input type="hidden" name="csrf_token" id="edit_staff_csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Auth::csrfToken()) ?>">
            <input type="hidden" name="id" id="edit_staff_id" value="">
            <input type="hidden" name="has_perms_matrix" id="edit_has_perms_matrix" value="0">
            <input type="hidden" name="concern_id" id="edit_staff_concern_id" value="">
            <input type="hidden" name="designation" id="edit_staff_designation" value="">
            <div id="edit_dynamic_perms_inputs"></div>
            <?php if ($staffReturnTo !== ''): ?>
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($staffReturnTo) ?>">
                <input type="hidden" name="return_concern_id" value="<?= htmlspecialchars((string)$staffReturnConcernId) ?>">
            <?php endif; ?>

            <div class="modal-header border-bottom px-4 py-3 bg-primary text-white">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-pencil-square fs-5"></i>
                    <div>
                        <h5 class="modal-title fw-bold text-white mb-0">Edit Staff Member</h5>
                        <small class="text-white-50 font-monospace" id="edit_staff_code_display"></small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- 1. EMPLOYEE ID, FULL NAME & SYSTEM ROLE -->
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-person-badge me-1 text-primary"></i> Employee ID *
                        </label>
                        <input type="text" name="employee_id" id="edit_staff_employee_id" class="form-control font-monospace" maxlength="50" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-person me-1 text-primary"></i> Full Name *
                        </label>
                        <input type="text" name="name" id="edit_staff_name" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-shield-check me-1 text-primary"></i> Assign System Role <span class="text-muted">(Optional)</span>
                        </label>
                        <select name="role_id" id="edit_staff_role_id" class="form-select" onchange="onEditRoleChange(this.value)">
                            <option value="">-- No system role selected --</option>
                            <?php foreach (array_values($staffRoles ?? []) as $roleIdx => $r): ?>
                                <?php
                                    $scopeText = !empty($r['concern_code']) ? ($r['concern_code'] . ' - ' . $r['concern_name']) : 'Global (All Concerns)';
                                    $roleDisplayNo = (int)($r['display_no'] ?? ($roleIdx + 1));
                                ?>
                                <option value="<?= (int)$r['id'] ?>" data-concern-id="<?= (int)($r['concern_id'] ?? 0) ?>">
                                    <?= htmlspecialchars($r['name']) ?> &bull; [<?= htmlspecialchars($scopeText) ?>] &bull; Role #<?= $roleDisplayNo ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- 2. EMAIL & PASSWORD -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-envelope me-1 text-primary"></i> Email Address *
                        </label>
                        <input type="email" name="email" id="edit_staff_email" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-lock me-1 text-primary"></i> Password
                        </label>
                        <div class="input-group">
                            <input type="password" name="password" id="edit_staff_password" class="form-control border-end-0" placeholder="Leave blank to keep current">
                            <button class="btn btn-outline-secondary border-start-0" type="button" onclick="togglePasswordVisibility('edit_staff_password', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <small class="text-muted" style="font-size: 0.75rem;">Current password is saved and active. Enter only if changing it.</small>
                    </div>
                </div>

                <!-- 3. PHONE NUMBER & EMPLOYMENT STATUS -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-telephone me-1 text-primary"></i> Phone Number
                        </label>
                        <input type="tel" name="phone" id="edit_staff_phone" class="form-control font-monospace" maxlength="10">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-secondary text-uppercase mb-1">
                            <i class="bi bi-toggle-on me-1 text-primary"></i> Employment Status
                        </label>
                        <select name="status" id="edit_staff_status" class="form-select">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <!-- 4. AUTHORIZED CONCERNS -->
                <div class="mb-4 p-3 rounded-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                        <label class="small fw-bold text-dark text-uppercase mb-0">
                            <i class="bi bi-buildings-fill text-primary me-1"></i> Authorized Concerns *
                        </label>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" onclick="selectAllEditConcerns(true)">Select All</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="selectAllEditConcerns(false)">Deselect All</button>
                        </div>
                    </div>
                    <div class="row g-2">
                        <?php if (\App\Core\Auth::isSuperAdmin()): ?>
                            <div class="col-md-6">
                                <label class="border rounded-3 p-2 bg-white d-flex align-items-center gap-2 h-100" id="edit_box_cid_admin" style="cursor: pointer;">
                                    <input class="form-check-input m-0" type="checkbox" name="is_admin_access" value="1" id="edit_concern_admin" onchange="onEditAdminAccessToggle()">
                                    <span class="small fw-bold text-dark flex-grow-1"><i class="bi bi-shield-lock-fill text-danger me-1"></i> Admin</span>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 font-monospace">SUPER ADMIN</span>
                                </label>
                            </div>
                        <?php endif; ?>
                        <?php foreach ($allConcerns as $c): ?>
                            <div class="col-md-6">
                                <label class="border rounded-3 p-2 bg-white d-flex align-items-center gap-2 h-100">
                                    <input class="form-check-input edit-concern-check m-0" type="checkbox" name="concern_ids[]" value="<?= (int)$c['id'] ?>" id="edit_concern_<?= (int)$c['id'] ?>" onchange="onEditConcernSelectionChanged()">
                                    <span class="small fw-semibold text-dark flex-grow-1"><?= htmlspecialchars($c['name']) ?></span>
                                    <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($c['code']) ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-3">
                        <div class="small fw-bold text-secondary mb-2">Configure permissions by concern:</div>
                        <ul class="nav nav-pills gap-2" id="edit_concern_matrix_pills"></ul>
                    </div>
                </div>

                <!-- 5. MODULE ACCESS & GRANULAR PERMISSIONS MATRIX -->
                <div class="border-top pt-3 mt-4">
                    <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                        <div>
                            <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-shield-lock-fill text-primary"></i> Module Access & Granular Permissions
                            </h6>
                            <small class="text-secondary">Configure View, Create (Add), Edit, and Delete access for each module.</small>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-white text-secondary border px-2.5 py-1" id="edit_matrix_status_badge" style="font-size: 0.74rem;">
                                <i class="bi bi-shield-check me-1 text-primary"></i> Module access loaded
                            </span>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0.5 px-2" style="font-size: 0.74rem;" onclick="clearAllEditPermissions()" title="Uncheck all permissions">
                                <i class="bi bi-x-square me-1"></i> Clear All
                            </button>
                        </div>
                    </div>

                    <!-- Permissions Table -->
                    <div class="table-responsive rounded-3 border">
                        <table class="table table-bordered table-sm align-middle mb-0 perm-matrix-table" id="editStaffMatrixTable" style="font-size: 0.82rem;">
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
                                            <input type="checkbox" id="edit_header_check_view" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleEditHeaderColumn('view', this.checked)" title="Select all View">
                                        </div>
                                    </th>
                                    <th style="width: 15%;" class="text-center text-success bg-success bg-opacity-10 border-end py-2">
                                        <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                            <div class="fw-bold">
                                                <i class="bi bi-plus-circle-fill me-1"></i> Create (Add)
                                            </div>
                                            <input type="checkbox" id="edit_header_check_add" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleEditHeaderColumn('add', this.checked)" title="Select all Create">
                                        </div>
                                    </th>
                                    <th style="width: 15%;" class="text-center text-warning bg-warning bg-opacity-10 text-dark border-end py-2">
                                        <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                            <div class="fw-bold">
                                                <i class="bi bi-pencil-fill me-1"></i> Edit
                                            </div>
                                            <input type="checkbox" id="edit_header_check_edit" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleEditHeaderColumn('edit', this.checked)" title="Select all Edit">
                                        </div>
                                    </th>
                                    <th style="width: 15%;" class="text-center text-danger bg-danger bg-opacity-10 border-end py-2">
                                        <div class="d-flex flex-column align-items-center justify-content-center gap-1">
                                            <div class="fw-bold">
                                                <i class="bi bi-trash-fill me-1"></i> Delete
                                            </div>
                                            <input type="checkbox" id="edit_header_check_delete" class="form-check-input m-0" style="width: 18px; height: 18px; cursor: pointer;" onchange="toggleEditHeaderColumn('delete', this.checked)" title="Select all Delete">
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($groupedModules)): 
                                    $modalGroupOrder = $groupOrder ?? ['Super Admin', 'Purchase', 'Production', 'Stock', 'Sales', 'Shop', 'Finance', 'Staff'];
                                    foreach (array_keys($groupedModules) as $grpKey) {
                                        if (!in_array($grpKey, $modalGroupOrder, true)) {
                                            $modalGroupOrder[] = $grpKey;
                                        }
                                    }
                                    foreach ($modalGroupOrder as $grpName):
                                ?>
                                        <?php if (empty($groupedModules[$grpName])) continue; ?>
                                        <tr class="table-secondary matrix-group-header" data-group="<?= htmlspecialchars($grpName) ?>">
                                            <td colspan="5" class="fw-bold text-dark py-1.5 px-3 text-uppercase" style="font-size: 0.74rem; letter-spacing: 0.05em; background: #e2e8f0;">
                                                <i class="bi bi-folder2-open me-1.5 text-primary"></i> <?= htmlspecialchars($grpName) ?>
                                            </td>
                                        </tr>
                                        <?php foreach ($groupedModules[$grpName] as $m): $mid = (int)$m['id']; ?>
                                            <tr id="edit_matrix_row_<?= $mid ?>" class="matrix-mod-row" data-mid="<?= $mid ?>" data-group="<?= htmlspecialchars($grpName) ?>">
                                                <td class="ps-3 py-2">
                                                    <div class="d-flex align-items-center gap-2">
                                                        <i class="bi <?= htmlspecialchars($m['icon'] ?: 'bi-app') ?> text-primary fs-6"></i>
                                                        <span class="fw-semibold text-dark" style="font-size: 0.84rem;"><?= htmlspecialchars($m['name']) ?></span>
                                                    </div>
                                                    <?php if (($m['code'] ?? '') === 'billing'): ?>
                                                        <div class="mt-1.5 pt-1 border-top border-light-subtle">
                                                            <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                                                                <input class="form-check-input edit-matrix-perm-check edit-matrix-perm-edit-price edit-matrix-row-<?= $mid ?>"
                                                                       type="checkbox" role="switch" value="1" id="edit_m_edit_price_<?= $mid ?>"
                                                                       onchange="onEditPermCheckboxChange(<?= $mid ?>, 'edit_price', this.checked)"
                                                                       style="cursor: pointer;">
                                                                <label class="form-check-label small fw-semibold text-primary" for="edit_m_edit_price_<?= $mid ?>" style="font-size: 0.74rem; cursor: pointer;">
                                                                    Billed Price Edit in POS Billing
                                                                </label>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center perm-matrix-col-view">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input edit-matrix-perm-check edit-matrix-perm-view edit-matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="edit_m_view_<?= $mid ?>"
                                                               onchange="onEditPermCheckboxChange(<?= $mid ?>, 'view', this.checked)">
                                                    </div>
                                                </td>
                                                <td class="text-center perm-matrix-col-add">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input edit-matrix-perm-check edit-matrix-perm-add edit-matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="edit_m_add_<?= $mid ?>"
                                                               onchange="onEditPermCheckboxChange(<?= $mid ?>, 'add', this.checked)">
                                                    </div>
                                                </td>
                                                <td class="text-center perm-matrix-col-edit">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input edit-matrix-perm-check edit-matrix-perm-edit edit-matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="edit_m_edit_<?= $mid ?>"
                                                               onchange="onEditPermCheckboxChange(<?= $mid ?>, 'edit', this.checked)">
                                                    </div>
                                                </td>
                                                <td class="text-center perm-matrix-col-delete">
                                                    <div class="d-flex justify-content-center align-items-center m-0">
                                                        <input class="form-check-input edit-matrix-perm-check edit-matrix-perm-delete edit-matrix-row-<?= $mid ?>" 
                                                               type="checkbox" value="1" id="edit_m_delete_<?= $mid ?>"
                                                               onchange="onEditPermCheckboxChange(<?= $mid ?>, 'delete', this.checked)">
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-3 bg-light d-flex justify-content-between">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold">
                    <i class="bi bi-check-circle me-1"></i> Update Staff Member
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================== -->
<!-- VIEW STAFF MODAL -->
<!-- ========================================== -->
<div class="modal fade" id="modalViewStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom px-4 py-3 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <span style="width: 38px; height: 38px; background: #e0f2fe; color: #0284c7; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.25rem;">
                        <i class="bi bi-person-badge"></i>
                    </span>
                    <div>
                        <h6 class="modal-title fw-bold text-dark mb-0" id="view_staff_name">-</h6>
                        <small class="badge bg-dark font-monospace" id="view_staff_code">-</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-center p-3 rounded-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                    <div>
                        <span class="text-secondary small d-block">Account Status</span>
                        <span class="badge" id="view_staff_status_badge">Active</span>
                    </div>
                    <div class="text-end">
                        <span class="text-secondary small d-block">Login Security</span>
                        <span class="badge bg-secondary bg-opacity-10 text-secondary border" id="view_staff_login_status">No login account</span>
                    </div>
                </div>

                <ul class="list-group list-group-flush small">
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-building text-primary me-2"></i>Concern:</span>
                        <strong class="text-dark" id="view_staff_concern">-</strong>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-shield-check text-primary me-2"></i>Assigned Role:</span>
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 fw-semibold" id="view_staff_role">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-telephone text-primary me-2"></i>Mobile / Phone:</span>
                        <span class="font-monospace text-dark fw-semibold" id="view_staff_phone">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-envelope text-primary me-2"></i>Email:</span>
                        <span class="text-dark" id="view_staff_email">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-key text-primary me-2"></i>Password:</span>
                        <span class="text-secondary font-monospace">•••••••• (Encrypted in DB)</span>
                    </li>
                </ul>
                <div class="border-top mt-3 pt-3">
                    <h6 class="fw-bold small text-dark mb-2"><i class="bi bi-shield-check text-primary me-1"></i>Module Access & Permissions</h6>
                    <div id="view_staff_module_permissions" class="small text-muted">Loading module permissions...</div>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-2 bg-light d-flex justify-content-end">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
window.concernModules = window.concernModules || <?= json_encode($concernModules ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.allModules = window.allModules || <?= json_encode(array_map(fn($m) => ['id' => (int)$m['id'], 'code' => $m['code']], $modules ?? []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.staffConcerns = <?= json_encode($allConcerns ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.editRolePerms = <?= json_encode($allRolePerms ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
window.editConcernPerms = {};
window.activeEditConcernId = null;
window.editPrimaryConcernId = null;

if (typeof window.togglePasswordVisibility === 'undefined') {
    window.togglePasswordVisibility = function(inputId, btn) {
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
    };
}

function openViewStaffModal(stf) {
    if (!stf) return;
    const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.innerText = val; };
    setTxt('view_staff_name', stf.name || '');
    setTxt('view_staff_code', stf.staff_code || '');
    setTxt('view_staff_concern', (stf.concern_name || 'Concern') + (stf.concern_code ? ' (' + stf.concern_code + ')' : ''));
    setTxt('view_staff_role', stf.role_name || 'None (Staff Only)');
    setTxt('view_staff_phone', stf.phone || '-');
    setTxt('view_staff_email', stf.email || stf.user_email || 'None');
    const permissionsEl = document.getElementById('view_staff_module_permissions');
    const loginStatus = document.getElementById('view_staff_login_status');
    if (permissionsEl) permissionsEl.innerHTML = '<span class="text-muted">Loading module permissions...</span>';
    if (loginStatus) {
        loginStatus.className = 'badge bg-secondary bg-opacity-10 text-secondary border';
        loginStatus.innerText = 'Loading login account...';
    }

    const badge = document.getElementById('view_staff_status_badge');
    if (badge) {
        if (stf.status === 'active') {
            badge.className = 'badge bg-success';
            badge.innerText = 'Active';
        } else {
            badge.className = 'badge bg-secondary';
            badge.innerText = 'Inactive';
        }
    }

    const modalEl = document.getElementById('modalViewStaff');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    loadStaffPermissions(stf.id).then(data => {
        if (!data || !data.success) throw new Error('Permission data was not available');
        const concernIds = data.concern_ids || [parseInt(stf.concern_id) || 0];
        const concernMap = new Map((window.staffConcerns || []).map(c => [parseInt(c.id), c]));
        if (loginStatus) {
            const user = data.user;
            loginStatus.className = user
                ? 'badge bg-success bg-opacity-10 text-success border border-success border-opacity-25'
                : 'badge bg-secondary bg-opacity-10 text-secondary border';
            loginStatus.innerText = user ? 'Login account active' : 'No login account';
            if (user && user.role_name) setTxt('view_staff_role', user.role_name);
        }
        if (!data.has_user_account) {
            if (permissionsEl) permissionsEl.innerHTML = '<span class="text-muted">No system login account or module permissions are assigned.</span>';
            return;
        }
        const permissionTasks = concernIds.map(cid => loadStaffPermissions(stf.id, cid));
        return Promise.all(permissionTasks).then(rows => {
            if (rows.some(result => !result || !result.success)) {
                throw new Error('Permission data was not available for every concern');
            }
            if (!permissionsEl) return;
            const visibleModuleIds = new Set(
                Array.from(document.querySelectorAll('#modalEditStaff .matrix-mod-row'))
                    .map(row => parseInt(row.getAttribute('data-mid')))
            );
            const html = rows.map((result, index) => {
                const cid = parseInt(concernIds[index]);
                const concern = concernMap.get(cid);
                const allowed = new Set((window.concernModules[cid] || []).map(Number));
                const moduleMap = new Map((result.modules || []).map(m => [parseInt(m.id), m]));
                const items = Object.keys(result.effective || []).map(mid => {
                    if (!allowed.has(parseInt(mid)) || !visibleModuleIds.has(parseInt(mid))) return '';
                    const rights = result.effective[mid] || {};
                    const labels = ['view', 'add', 'edit', 'delete', 'edit_price']
                        .filter(action => rights[action] && rights[action].allowed)
                        .map(action => action === 'add' ? 'Create' : (action === 'edit_price' ? 'Billed Price Edit' : action.charAt(0).toUpperCase() + action.slice(1)));
                    if (!labels.length) return '';
                    const module = moduleMap.get(parseInt(mid));
                    return `<li class="d-flex justify-content-between gap-2 py-1 border-bottom"><span>${escapeStaffHtml(module ? module.name : 'Module')}</span><span class="text-muted text-end">${labels.join(', ')}</span></li>`;
                }).filter(Boolean).join('');
                return `<div class="mb-3"><div class="fw-semibold text-dark mb-1">${escapeStaffHtml(concern ? concern.name : 'Concern #' + cid)}</div><ul class="list-unstyled mb-0">${items || '<li class="text-muted py-1">No module permissions</li>'}</ul></div>`;
            }).join('');
            permissionsEl.innerHTML = html || '<span class="text-muted">No module permissions.</span>';
        });
    }).catch(err => {
        console.error('Failed to load staff profile permissions:', err);
        if (permissionsEl) permissionsEl.innerHTML = '<span class="text-danger">Unable to load module permissions.</span>';
    });
}

function escapeStaffHtml(value) {
    return String(value || '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
}

function loadStaffPermissions(staffId, concernId) {
    if (!staffId) return Promise.resolve({ success: false });
    let url = '<?= \App\Core\Controller::url('/api/staff/user-permissions') ?>?staff_id=' + encodeURIComponent(staffId);
    if (concernId) url += '&concern_id=' + encodeURIComponent(concernId);
    return fetch(url).then(res => res.json());
}

function markEditPermsDirty() {
    const flag = document.getElementById('edit_has_perms_matrix');
    if (flag) flag.value = '1';
}

function onEditPermCheckboxChange(mid, act, checked) {
    markEditPermsDirty();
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
    } else if (act !== 'view' && checked) {
        if (vCb) vCb.checked = true;
    }

    if (window.activeEditConcernId) {
        if (!window.editConcernPerms[window.activeEditConcernId]) window.editConcernPerms[window.activeEditConcernId] = {};
        if (!window.editConcernPerms[window.activeEditConcernId][mid]) window.editConcernPerms[window.activeEditConcernId][mid] = {};
        ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(action => {
            const checkbox = document.getElementById('edit_m_' + action + '_' + mid);
            window.editConcernPerms[window.activeEditConcernId][mid][action] = checkbox && checkbox.checked ? 1 : 0;
        });
    }
    updateEditHeaderCheckboxesState();
}

function toggleEditHeaderColumn(action, checked) {
    markEditPermsDirty();
    document.querySelectorAll('#modalEditStaff .edit-matrix-perm-' + action).forEach(cb => {
        const row = cb.closest('tr');
        if (!row || row.style.display === 'none' || cb.disabled) return;
        cb.checked = checked;
        const mid = row.getAttribute('data-mid');
        if (action === 'view' && !checked) {
            const aCb = document.getElementById('edit_m_add_' + mid);
            const eCb = document.getElementById('edit_m_edit_' + mid);
            const dCb = document.getElementById('edit_m_delete_' + mid);
            const epCb = document.getElementById('edit_m_edit_price_' + mid);
            if (aCb) aCb.checked = false;
            if (eCb) eCb.checked = false;
            if (dCb) dCb.checked = false;
            if (epCb) epCb.checked = false;
        } else if (action !== 'view' && checked) {
            const vCb = document.getElementById('edit_m_view_' + mid);
            if (vCb) vCb.checked = true;
        }
    });
    saveActiveEditConcernPerms();
    updateEditHeaderCheckboxesState();
}

function clearAllEditPermissions() {
    markEditPermsDirty();
    document.querySelectorAll('#modalEditStaff .edit-matrix-perm-check').forEach(cb => {
        cb.checked = false;
    });
    if (window.activeEditConcernId) {
        window.editConcernPerms[window.activeEditConcernId] = {};
    }
    updateEditHeaderCheckboxesState();
}

function updateEditHeaderCheckboxesState() {
    ['view', 'add', 'edit', 'delete'].forEach(act => {
        const cbs = Array.from(document.querySelectorAll('#modalEditStaff .edit-matrix-perm-' + act)).filter(cb => {
            const row = cb.closest('tr');
            return row && row.style.display !== 'none';
        });
        const headerCb = document.getElementById('edit_header_check_' + act);
        if (!cbs.length || !headerCb) return;
        const checkedCount = cbs.filter(c => c.checked).length;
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

function getEditSelectedConcernIds() {
    return Array.from(document.querySelectorAll('#modalEditStaff .edit-concern-check:checked'))
        .map(cb => parseInt(cb.value))
        .filter((id, index, list) => id > 0 && list.indexOf(id) === index);
}

const ADMIN_EDIT_OPTIONAL_CODES = ['backup', 'printer_config'];

function getEditAdminOptionalModuleIds() {
    return (window.allModules || [])
        .filter(m => ADMIN_EDIT_OPTIONAL_CODES.includes(m.code))
        .map(m => parseInt(m.id));
}

function isEditAdminSelected() {
    const adminCb = document.getElementById('edit_concern_admin');
    return Boolean(adminCb && adminCb.checked);
}

function grantEditFullAdminPermissions() {
    const selectedIds = getEditSelectedConcernIds();
    const allMids = (window.allModules || []).map(m => parseInt(m.id));
    const optionalIds = getEditAdminOptionalModuleIds();
    selectedIds.forEach(cid => {
        if (!window.editConcernPerms[cid]) window.editConcernPerms[cid] = {};
        allMids.forEach(mid => {
            if (optionalIds.includes(mid)) {
                if (!window.editConcernPerms[cid][mid]) {
                    window.editConcernPerms[cid][mid] = { view: 0, add: 0, edit: 0, delete: 0, edit_price: 0 };
                }
            } else {
                window.editConcernPerms[cid][mid] = { view: 1, add: 1, edit: 1, delete: 1, edit_price: 0 };
            }
        });
    });
}

function onEditAdminAccessToggle() {
    markEditPermsDirty();
    const adminCb = document.getElementById('edit_concern_admin');
    const adminBox = document.getElementById('edit_box_cid_admin');
    const isAdmin = Boolean(adminCb && adminCb.checked);
    if (adminBox) {
        adminBox.classList.toggle('border-danger', isAdmin);
        adminBox.classList.toggle('bg-danger', isAdmin);
        adminBox.classList.toggle('bg-opacity-10', isAdmin);
    }
    if (isAdmin) {
        document.querySelectorAll('#modalEditStaff .edit-concern-check').forEach(cb => { cb.checked = true; });
        const roleSelect = document.getElementById('edit_staff_role_id');
        const roleId = roleSelect ? (parseInt(roleSelect.value) || 0) : 0;
        if (roleId > 0) {
            const defaults = rolePermissionDefaults(roleId);
            getEditSelectedConcernIds().forEach(cid => { window.editConcernPerms[cid] = JSON.parse(JSON.stringify(defaults)); });
        } else {
            grantEditFullAdminPermissions();
        }
    } else {
        document.querySelectorAll('#modalEditStaff .edit-concern-check').forEach(cb => { cb.checked = false; });
        window.editConcernPerms = {};
        window.activeEditConcernId = null;
        document.querySelectorAll('#modalEditStaff .edit-matrix-perm-check').forEach(cb => {
            cb.checked = false;
            cb.disabled = false;
            cb.removeAttribute('title');
        });
    }
    onEditConcernSelectionChanged();
}

function selectAllEditConcerns(checked) {
    if (!checked) {
        const adminCb = document.getElementById('edit_concern_admin');
        if (adminCb) adminCb.checked = false;
        const adminBox = document.getElementById('edit_box_cid_admin');
        if (adminBox) adminBox.classList.remove('border-danger', 'bg-danger', 'bg-opacity-10');
    }
    document.querySelectorAll('#modalEditStaff .edit-concern-check').forEach(cb => { cb.checked = checked; });
    if (!checked) {
        const first = document.querySelector('#modalEditStaff .edit-concern-check');
        if (first) first.checked = true;
    }
    onEditConcernSelectionChanged();
}

function onEditConcernSelectionChanged() {
    const selectedIds = getEditSelectedConcernIds();
    if (!selectedIds.length) {
        window.activeEditConcernId = null;
        document.querySelectorAll('#modalEditStaff .matrix-mod-row, #modalEditStaff .matrix-group-header').forEach(row => { row.style.display = 'none'; });
        const pills = document.getElementById('edit_concern_matrix_pills');
        if (pills) pills.innerHTML = '<li class="text-muted small">Select at least one concern to configure module access.</li>';
        document.getElementById('edit_staff_concern_id').value = '';
        return;
    }
    if (!selectedIds.includes(window.activeEditConcernId)) {
        window.activeEditConcernId = selectedIds[0];
    }
    if (!selectedIds.includes(window.editPrimaryConcernId)) {
        window.editPrimaryConcernId = selectedIds[0];
    }
    document.getElementById('edit_staff_concern_id').value = String(window.editPrimaryConcernId);
    const selectedRoleId = parseInt(document.getElementById('edit_staff_role_id').value || 0);
    selectedIds.forEach(cid => {
        if (!window.editConcernPerms[cid]) {
            window.editConcernPerms[cid] = rolePermissionDefaults(selectedRoleId);
        }
    });
    renderEditConcernTabs();
}

function rolePermissionDefaults(roleId) {
    const result = {};
    const permissions = (window.editRolePerms || {})[roleId] || {};
    Object.keys(permissions).forEach(mid => {
        const p = permissions[mid] || {};
        result[mid] = { view: Number(p.view || 0), add: Number(p.add || 0), edit: Number(p.edit || 0), delete: Number(p.delete || 0), edit_price: Number(p.edit_price || 0) };
    });
    return result;
}

function renderEditConcernTabs() {
    const selectedIds = getEditSelectedConcernIds();
    const pills = document.getElementById('edit_concern_matrix_pills');
    if (!pills) return;
    pills.innerHTML = '';
    if (isEditAdminSelected()) {
        const li = document.createElement('li');
        li.className = 'nav-item';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm rounded-pill btn-danger text-white fw-semibold';
        button.textContent = 'Admin Access (All Concerns)';
        li.appendChild(button);
        pills.appendChild(li);
    } else {
        selectedIds.forEach(cid => {
            const concern = (window.staffConcerns || []).find(c => parseInt(c.id) === cid);
            const active = cid === window.activeEditConcernId;
            const li = document.createElement('li');
            li.className = 'nav-item';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm rounded-pill ' + (active ? 'btn-primary text-white' : 'btn-outline-secondary');
            button.textContent = concern ? `${concern.name} (${concern.code})` : `Concern #${cid}`;
            button.addEventListener('click', () => {
                saveActiveEditConcernPerms();
                window.activeEditConcernId = cid;
                renderEditConcernTabs();
            });
            li.appendChild(button);
            pills.appendChild(li);
        });
    }
    applyEditConcernView(window.activeEditConcernId);
}

function saveActiveEditConcernPerms() {
    const cid = window.activeEditConcernId;
    if (!cid) return;
    if (!window.editConcernPerms[cid]) window.editConcernPerms[cid] = {};
    document.querySelectorAll('#modalEditStaff .matrix-mod-row').forEach(row => {
        const mid = parseInt(row.getAttribute('data-mid'));
        const p = {};
        ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(action => {
            const checkbox = document.getElementById('edit_m_' + action + '_' + mid);
            p[action] = checkbox && checkbox.checked ? 1 : 0;
        });
        window.editConcernPerms[cid][mid] = p;
    });
}

function applyEditConcernView(cid) {
    if (!cid) return;
    const concern = (window.staffConcerns || []).find(c => parseInt(c.id) === cid);
    const adminMode = isEditAdminSelected();
    const allowedConcern = adminMode
        ? (window.allModules || []).map(m => parseInt(m.id))
        : (window.concernModules[cid] || []).map(Number);
    const allowed = allowedConcern;
    const optionalIds = adminMode ? getEditAdminOptionalModuleIds() : [];
    const permissions = window.editConcernPerms[cid] || {};
    const groupCounts = {};
    document.querySelectorAll('#modalEditStaff .matrix-mod-row').forEach(row => {
        const mid = parseInt(row.getAttribute('data-mid'));
        const group = row.getAttribute('data-group');
        const visible = allowed.includes(mid);
        row.style.display = visible ? '' : 'none';
        if (visible) groupCounts[group] = (groupCounts[group] || 0) + 1;
        ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(action => {
            const checkbox = document.getElementById('edit_m_' + action + '_' + mid);
            if (!checkbox) return;
            checkbox.disabled = false;
            checkbox.checked = !!(permissions[mid] && permissions[mid][action]);
            checkbox.removeAttribute('title');
        });
    });
    document.querySelectorAll('#modalEditStaff .matrix-group-header').forEach(header => {
        const group = header.getAttribute('data-group');
        header.style.display = groupCounts[group] ? '' : 'none';
    });
    const statusBadge = document.getElementById('edit_matrix_status_badge');
    if (statusBadge) {
        statusBadge.innerHTML = adminMode
            ? `<i class="bi bi-shield-lock-fill me-1 text-danger"></i> Admin mode: ${allowed.length} modules (${escapeStaffHtml(concern ? concern.name : 'selected concern')})`
            : `<i class="bi bi-shield-check me-1 text-primary"></i> ${allowed.length} modules for ${escapeStaffHtml(concern ? concern.name : 'selected concern')}`;
    }
    updateEditHeaderCheckboxesState();
}

function onEditRoleChange(roleId) {
    markEditPermsDirty();
    saveActiveEditConcernPerms();
    const role = document.getElementById('edit_staff_role_id');
    const selected = role && role.selectedOptions.length ? role.selectedOptions[0] : null;
    const concernId = selected ? parseInt(selected.getAttribute('data-concern-id') || 0) : 0;
    if (concernId > 0) {
        const checkbox = document.getElementById('edit_concern_' + concernId);
        if (checkbox && !checkbox.checked) checkbox.checked = true;
    }
    const defaults = rolePermissionDefaults(parseInt(roleId || 0));
    getEditSelectedConcernIds().forEach(cid => { window.editConcernPerms[cid] = JSON.parse(JSON.stringify(defaults)); });
    renderEditConcernTabs();
}

function prepareEditPermissions() {
    saveActiveEditConcernPerms();
    const selectedIds = getEditSelectedConcernIds();
    if (!selectedIds.length) {
        alert('Please select at least one concern for this staff member.');
        return false;
    }
    const primaryId = selectedIds.includes(window.editPrimaryConcernId) ? window.editPrimaryConcernId : selectedIds[0];
    document.getElementById('edit_staff_concern_id').value = String(primaryId);
    const container = document.getElementById('edit_dynamic_perms_inputs');
    container.innerHTML = '';
    const rows = Array.from(document.querySelectorAll('#modalEditStaff .matrix-mod-row'));
    const adminMode = isEditAdminSelected();
    const adminPerms = adminMode ? (window.editConcernPerms[window.activeEditConcernId] || {}) : null;
    selectedIds.forEach(cid => {
        const permissions = adminMode ? adminPerms : (window.editConcernPerms[cid] || {});
        rows.forEach(row => {
            const mid = parseInt(row.getAttribute('data-mid'));
            const modulePermissions = permissions[mid] || {};
            ['view', 'add', 'edit', 'delete', 'edit_price'].forEach(action => {
                if (!modulePermissions[action]) return;
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `perms[${cid}][${mid}][${action}]`;
                input.value = '1';
                container.appendChild(input);
            });
        });
    });
    document.getElementById('edit_has_perms_matrix').value = '1';
    return true;
}

function openEditStaffModal(stf) {
    if (!stf) return;
    const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val; };
    const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.innerText = val; };

    setVal('edit_staff_id', stf.id || '');
    setVal('edit_staff_role_id', stf.role_id || '');
    setVal('edit_has_perms_matrix', '0');
    setTxt('edit_staff_code_display', stf.user_employee_id || stf.staff_code || '');
    setVal('edit_staff_employee_id', stf.user_employee_id || stf.staff_code || '');
    setVal('edit_staff_name', stf.name || '');
    setVal('edit_staff_email', stf.email || stf.user_email || '');
    setVal('edit_staff_password', '');
    setVal('edit_staff_phone', stf.phone || '');
    setVal('edit_staff_designation', stf.designation || '');
    setVal('edit_staff_status', stf.status === 'inactive' ? 'inactive' : 'active');
    window.editPrimaryConcernId = parseInt(stf.concern_id) || 0;
    window.activeEditConcernId = null;
    window.editConcernPerms = {};
    const editAdminCb = document.getElementById('edit_concern_admin');
    if (editAdminCb) editAdminCb.checked = false;
    const editAdminBox = document.getElementById('edit_box_cid_admin');
    if (editAdminBox) editAdminBox.classList.remove('border-danger', 'bg-danger', 'bg-opacity-10');
    document.querySelectorAll('#modalEditStaff .edit-concern-check').forEach(cb => { cb.checked = false; });
    document.querySelectorAll('#modalEditStaff .edit-matrix-perm-check').forEach(cb => { cb.checked = false; cb.disabled = false; });
    document.querySelectorAll('#modalEditStaff .matrix-mod-row, #modalEditStaff .matrix-group-header').forEach(row => { row.style.display = 'none'; });
    const statusBadge = document.getElementById('edit_matrix_status_badge');
    if (statusBadge) statusBadge.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" style="width: 0.8rem; height: 0.8rem;"></span> Loading permissions...';

    const modalEl = document.getElementById('modalEditStaff');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    if (stf.id) {
        loadStaffPermissions(stf.id)
            .then(data => {
                if (!data || !data.success) throw new Error('Permission data was not available');
                if (data && data.csrf_token) {
                    setVal('edit_staff_csrf_token', data.csrf_token);
                }
                const roleId = parseInt(stf.role_id || (data.user && data.user.role_id) || 0);
                setVal('edit_staff_role_id', roleId || '');
                const isAdminAcc = Boolean(data.is_admin_access);
                const adminCbEl = document.getElementById('edit_concern_admin');
                const adminBoxEl = document.getElementById('edit_box_cid_admin');
                if (adminCbEl) adminCbEl.checked = isAdminAcc;
                if (adminBoxEl) {
                    adminBoxEl.classList.toggle('border-danger', isAdminAcc);
                    adminBoxEl.classList.toggle('bg-danger', isAdminAcc);
                    adminBoxEl.classList.toggle('bg-opacity-10', isAdminAcc);
                }
                const concernIds = Array.isArray(data.concern_ids) ? data.concern_ids.map(Number) : [];
                if (window.editPrimaryConcernId && !concernIds.includes(window.editPrimaryConcernId)) concernIds.unshift(window.editPrimaryConcernId);
                if (!concernIds.length && window.editPrimaryConcernId) concernIds.push(window.editPrimaryConcernId);
                concernIds.forEach(cid => {
                    const checkbox = document.getElementById('edit_concern_' + cid);
                    if (checkbox) checkbox.checked = true;
                });
                getEditSelectedConcernIds().forEach(cid => { window.editConcernPerms[cid] = rolePermissionDefaults(roleId); });
                window.activeEditConcernId = window.editPrimaryConcernId || getEditSelectedConcernIds()[0] || null;
                if (data && data.success && data.effective) {
                    const primaryId = window.activeEditConcernId;
                    if (primaryId) applyApiPermissionsToEditConcern(primaryId, data);
                }
                onEditConcernSelectionChanged();
                const selectedIds = getEditSelectedConcernIds();
                return Promise.all(selectedIds.map(cid => cid === window.activeEditConcernId
                    ? Promise.resolve(data)
                    : loadStaffPermissions(stf.id, cid).then(result => {
                        if (!result || !result.success) throw new Error('Permission data was not available for concern ' + cid);
                        if (result && result.success && result.effective) applyApiPermissionsToEditConcern(cid, result);
                        return result;
                    })));
            })
            .then(() => {
                if (statusBadge) statusBadge.innerHTML = '<i class="bi bi-shield-check me-1 text-success"></i> Permissions loaded for ' + escapeStaffHtml(stf.name || 'staff');
                renderEditConcernTabs();
            })
            .catch(err => {
                console.error('Failed to load staff permissions:', err);
                if (statusBadge) {
                    statusBadge.innerHTML = '<i class="bi bi-exclamation-triangle me-1 text-warning"></i> Error loading permissions';
                }
            });
    }
}

function applyApiPermissionsToEditConcern(concernId, data) {
    if (!data || !data.effective) return;
    const permissions = {};
    Object.keys(data.effective).forEach(mid => {
        const effective = data.effective[mid] || {};
        permissions[mid] = {
            view: effective.view && effective.view.allowed ? 1 : 0,
            add: effective.add && effective.add.allowed ? 1 : 0,
            edit: effective.edit && effective.edit.allowed ? 1 : 0,
            delete: effective.delete && effective.delete.allowed ? 1 : 0,
            edit_price: effective.edit_price && effective.edit_price.allowed ? 1 : 0,
        };
    });
    window.editConcernPerms[concernId] = permissions;
}

document.addEventListener('DOMContentLoaded', function() {
    const form = document.querySelector('#modalEditStaff form');
    if (form) {
        form.addEventListener('submit', event => {
            if (!prepareEditPermissions()) event.preventDefault();
        });
    }
});
</script>
