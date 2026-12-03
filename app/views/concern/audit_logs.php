<div class="container-fluid px-0">
    <?php
    $exportTitle = 'Export Audit Logs & Access Trail';
    $exportSubtitle = 'Download concern-isolated staff activity and login/logout audit history';
    $exportUrl = \App\Core\Controller::url('/m/audit_logs/export');
    $prefix = 'audit_logs_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Audit Logs &amp; Activity Trail</h4>
            <p class="text-secondary small mb-0">Complete concern-isolated trace of staff actions, logins, logouts, and concern switches.</p>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Total Audit Logs</div>
                    <h3 class="fw-bold text-dark mt-1 mb-0"><?= number_format((int)($stats['total_logs'] ?? 0)) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Login / Access Events</div>
                    <h3 class="fw-bold text-primary mt-1 mb-0"><?= number_format((int)($stats['access_events'] ?? 0)) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Actions Today</div>
                    <h3 class="fw-bold text-success mt-1 mb-0"><?= number_format((int)($stats['today_actions'] ?? 0)) ?></h3>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Active Staff Tracked</div>
                    <h3 class="fw-bold text-info mt-1 mb-0"><?= number_format((int)($stats['active_users'] ?? 0)) ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius: 14px;">
        <div class="card-body">
            <form method="GET" action="<?= \App\Core\Controller::url('/m/audit_logs') ?>" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-secondary mb-1">Search</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="<?= htmlspecialchars($filters['search'] ?? '') ?>" placeholder="Staff, action, module, route, IP...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Action</label>
                    <select name="action" class="form-select form-select-sm">
                        <option value="">All Actions</option>
                        <?php foreach ($actions as $act): ?>
                            <option value="<?= htmlspecialchars($act) ?>" <?= ($filters['action'] ?? '') === $act ? 'selected' : '' ?>><?= htmlspecialchars($act) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">Staff / User</label>
                    <select name="user_id" class="form-select form-select-sm">
                        <option value="">All Staff</option>
                        <?php foreach ($staffUsers as $su): ?>
                            <option value="<?= (int)$su['id'] ?>" <?= (int)($filters['user_id'] ?? 0) === (int)$su['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($su['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">From Date</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($filters['from_date'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-secondary mb-1">To Date</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($filters['to_date'] ?? '') ?>">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Filter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Audit Logs Table -->
    <div class="card border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-journal-text text-primary me-2"></i>Audit Trail Records</h6>
            <span class="badge bg-light text-dark border"><?= number_format((int)($pagination['total_rows'] ?? 0)) ?> Records</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-uppercase text-secondary">
                    <tr>
                        <th>#</th>
                        <th>Date &amp; Time</th>
                        <th>Staff / User</th>
                        <th>Concern</th>
                        <th>Action</th>
                        <th>Module / Table</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">No audit log records found for the current concern and filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log):
                            $act = strtoupper((string)$log['action']);
                            $badgeClass = 'bg-secondary';
                            if (in_array($act, ['LOGIN', 'CONCERN_SWITCH'], true)) $badgeClass = 'bg-primary';
                            elseif ($act === 'LOGOUT') $badgeClass = 'bg-dark';
                            elseif (in_array($act, ['LOGIN_FAILED', 'DELETE', 'CANCEL', 'VOID'], true) || str_contains($act, 'DELETE') || str_contains($act, 'CANCEL')) $badgeClass = 'bg-danger';
                            elseif (str_contains($act, 'CREATE') || str_contains($act, 'APPROVE') || str_contains($act, 'PASS')) $badgeClass = 'bg-success';
                            elseif (str_contains($act, 'UPDATE') || str_contains($act, 'EDIT')) $badgeClass = 'bg-warning text-dark';
                        ?>
                            <tr>
                                <td class="font-monospace text-muted">#<?= (int)$log['id'] ?></td>
                                <td class="text-nowrap">
                                    <div class="fw-semibold text-dark"><?= date('d M Y', strtotime((string)$log['created_at'])) ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= date('h:i:s A', strtotime((string)$log['created_at'])) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($log['user_name'] ?: 'Guest / System') ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;">
                                        <?= htmlspecialchars($log['role_name'] ?: ($log['user_email'] ?: '-')) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($log['concern_name'] ?: 'Platform') ?></span>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($act) ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($log['module_code'] ?: $log['table_name']) ?></div>
                                    <?php if (!empty($log['module_code']) && $log['module_code'] !== $log['table_name']): ?>
                                        <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars($log['table_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-info" onclick='openAuditDetailModal(<?= json_encode($log, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="View Payload">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
            <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-2">
                <span class="small text-muted">Page <?= (int)$pagination['page'] ?> of <?= (int)$pagination['total_pages'] ?></span>
                <div class="btn-group btn-group-sm">
                    <?php
                    $baseQuery = $_GET;
                    $curPage = (int)$pagination['page'];
                    $totPages = (int)$pagination['total_pages'];
                    if ($curPage > 1):
                        $baseQuery['page'] = $curPage - 1;
                    ?>
                        <a href="<?= \App\Core\Controller::url('/m/audit_logs?' . http_build_query($baseQuery)) ?>" class="btn btn-outline-secondary">Previous</a>
                    <?php endif; ?>
                    <?php if ($curPage < $totPages):
                        $baseQuery['page'] = $curPage + 1;
                    ?>
                        <a href="<?= \App\Core\Controller::url('/m/audit_logs?' . http_build_query($baseQuery)) ?>" class="btn btn-outline-secondary">Next</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Audit Detail Modal -->
<div class="modal fade" id="modalAuditLogDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom bg-light py-3">
                <div>
                    <h6 class="modal-title fw-bold text-dark mb-0">Audit Log Details <span id="auditDetailId" class="badge bg-dark font-monospace ms-1"></span></h6>
                    <small class="text-muted" id="auditDetailMeta"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-2 mb-3 small">
                    <div class="col-md-6"><strong>Route:</strong> <span id="auditDetailRoute" class="font-monospace"></span></div>
                    <div class="col-md-6"><strong>IP Address:</strong> <span id="auditDetailIp" class="font-monospace"></span></div>
                    <div class="col-12"><strong>User Agent:</strong> <span id="auditDetailUa" class="text-muted"></span></div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="fw-bold small text-danger mb-1">Old Data</div>
                        <pre id="auditDetailOld" class="p-2 rounded bg-light border small mb-0" style="max-height: 280px; overflow: auto;"></pre>
                    </div>
                    <div class="col-md-6">
                        <div class="fw-bold small text-success mb-1">New Data / Payload</div>
                        <pre id="auditDetailNew" class="p-2 rounded bg-light border small mb-0" style="max-height: 280px; overflow: auto;"></pre>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function formatAuditJson(raw) {
    if (!raw) return '—';
    try {
        const parsed = typeof raw === 'string' ? JSON.parse(raw) : raw;
        return JSON.stringify(parsed, null, 2);
    } catch (e) {
        return String(raw);
    }
}

function openAuditDetailModal(log) {
    if (!log) return;
    document.getElementById('auditDetailId').textContent = '#' + (log.id || '');
    document.getElementById('auditDetailMeta').textContent = (log.user_name || 'System') + ' · ' + (log.action || '') + ' · ' + (log.created_at || '');
    document.getElementById('auditDetailRoute').textContent = log.route || '-';
    document.getElementById('auditDetailIp').textContent = log.ip_address || '-';
    document.getElementById('auditDetailUa').textContent = log.user_agent || '-';
    document.getElementById('auditDetailOld').textContent = formatAuditJson(log.old_json);
    document.getElementById('auditDetailNew').textContent = formatAuditJson(log.new_json);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAuditLogDetail')).show();
}
</script>
