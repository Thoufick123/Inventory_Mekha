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

    <!-- Audit Logs: Profile-wise View (Default) & Flat Table Toggle -->
    <?php
    $resolveAuditMeta = static function (array $row): array {
        $rawAction = strtoupper(trim((string)($row['action'] ?? 'ACTION')));
        $rawModule = trim((string)(($row['module_code'] ?? '') ?: ($row['table_name'] ?? '')));
        $route = strtolower(trim((string)($row['route'] ?? '')));
        $oldArr = json_decode((string)($row['old_json'] ?? ''), true);
        $newArr = json_decode((string)($row['new_json'] ?? ''), true);
        if (!is_array($oldArr)) $oldArr = [];
        if (!is_array($newArr)) $newArr = [];

        // Resolve meaningful module for historical generic 'super_admin' rows
        $module = $rawModule !== '' ? $rawModule : 'system';
        if ($module === 'super_admin') {
            if (str_contains($route, 'export-center') || isset($newArr['period_mode'], $newArr['detail_level'])) {
                $module = 'export_center';
            } elseif (str_contains($route, 'printer-config')) {
                $module = 'printer_config';
            } elseif (str_contains($route, 'system/settings') || isset($newArr['setting_group'])) {
                $module = 'system_settings';
            } elseif (str_contains($route, 'concerns')) {
                $module = 'admin_concerns';
            } elseif (str_contains($route, 'assets')) {
                $module = 'admin_assets';
            }
        }

        // Resolve meaningful action for historical generic 'ACTION' rows
        $action = $rawAction;
        if ($action === 'ACTION') {
            if (str_contains($route, 'export-center/preview')) {
                $action = 'EXPORT_PREVIEW';
            } elseif (str_contains($route, 'export-center/download') || str_contains($route, 'export')) {
                $action = 'EXPORT_DOWNLOAD';
            } elseif (isset($newArr['format'], $newArr['period_mode'])) {
                $action = 'EXPORT_REPORT';
            } elseif (str_contains($route, 'settings/save') || isset($newArr['setting_group'])) {
                $action = 'SETTINGS_SAVE';
            } elseif ($route !== '') {
                $parts = array_values(array_filter(explode('/', trim($route, '/'))));
                $last = strtoupper(str_replace('-', '_', (string)end($parts)));
                if ($last !== '') $action = $last;
            }
        }

        // Build exact data summary pills/pairs
        $pairs = [];
        if (!empty($row['row_id'])) {
            $pairs[] = 'ID #' . (int)$row['row_id'];
        }
        if ($action === 'STOCK_MOVE') {
            $loc = (string)($newArr['location'] ?? $oldArr['location'] ?? '');
            $oldQ = $oldArr['old_qty'] ?? null;
            $newQ = $newArr['new_qty'] ?? null;
            $ref = trim((string)($newArr['ref_module'] ?? ''));
            $refId = $newArr['ref_id'] ?? null;
            if ($loc !== '') $pairs[] = $loc;
            if ($oldQ !== null && $newQ !== null) $pairs[] = "Qty: {$oldQ} -> {$newQ}";
            if ($ref !== '') $pairs[] = $ref . ($refId ? " #{$refId}" : '');
        } else {
            $allKeys = array_unique(array_merge(array_keys($oldArr), array_keys($newArr)));
            foreach ($allKeys as $k) {
                $lk = strtolower((string)$k);
                if (in_array($lk, ['csrf_token', 'password', 'password_hash'], true)) continue;
                $ov = $oldArr[$k] ?? null;
                $nv = $newArr[$k] ?? null;
                $fmt = static fn($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string)$v;
                if ($ov !== null && $nv !== null && $ov !== $nv) {
                    $pairs[] = "{$k}: " . $fmt($ov) . ' -> ' . $fmt($nv);
                } elseif ($nv !== null && $fmt($nv) !== '') {
                    $valStr = $fmt($nv);
                    if (mb_strlen($valStr) > 45) $valStr = mb_substr($valStr, 0, 42) . '...';
                    $pairs[] = "{$k}: {$valStr}";
                } elseif ($ov !== null && $fmt($ov) !== '') {
                    $valStr = $fmt($ov);
                    if (mb_strlen($valStr) > 45) $valStr = mb_substr($valStr, 0, 42) . '...';
                    $pairs[] = "old {$k}: {$valStr}";
                }
                if (count($pairs) >= 5) break;
            }
        }

        return [
            'action'  => $action,
            'module'  => $module,
            'summary' => !empty($pairs) ? implode(' | ', $pairs) : '-',
            'old_arr' => $oldArr,
            'new_arr' => $newArr,
        ];
    };

    $profileGroups = [];
    foreach ($logs as &$log) {
        $meta = $resolveAuditMeta($log);
        $log['_resolved_action'] = $meta['action'];
        $log['_resolved_module'] = $meta['module'];
        $log['_summary'] = $meta['summary'];

        $conLabel = trim((string)($log['concern_name'] ?? ''));
        if ($conLabel === '' && ($log['table_name'] ?? '') === 'concerns') {
            $payload = json_decode((string)($log['new_json'] ?: $log['old_json']), true);
            if (is_array($payload) && !empty($payload['name'])) {
                $conLabel = trim((string)$payload['name']);
            }
        }
        $conLabel = $conLabel !== '' ? $conLabel : 'All Concerns';
        $log['_concern_label'] = $conLabel;

        $uid = (int)($log['user_id'] ?? 0);
        $uName = trim((string)($log['user_name'] ?? '')) ?: 'Guest / System';
        $groupKey = $uid > 0 ? 'u_' . $uid : 'guest_' . md5($uName);
        if (!isset($profileGroups[$groupKey])) {
            $words = preg_split('/\s+/', $uName) ?: ['U'];
            $initials = strtoupper(substr($words[0], 0, 1) . (isset($words[1]) ? substr($words[1], 0, 1) : ''));
            $profileGroups[$groupKey] = [
                'key'         => $groupKey,
                'user_id'     => $uid,
                'name'        => $uName,
                'initials'    => $initials ?: 'U',
                'role'        => trim((string)($log['role_name'] ?? '')) ?: (trim((string)($log['user_email'] ?? '')) ?: 'System'),
                'email'       => trim((string)($log['user_email'] ?? '')),
                'last_active' => $log['created_at'] ?? '',
                'concerns'    => [],
                'action_counts' => [],
                'items'       => [],
            ];
        }
        $profileGroups[$groupKey]['concerns'][$conLabel] = true;
        $actKey = $log['_resolved_action'];
        $profileGroups[$groupKey]['action_counts'][$actKey] = ($profileGroups[$groupKey]['action_counts'][$actKey] ?? 0) + 1;
        $profileGroups[$groupKey]['items'][] = $log;
    }
    unset($log);
    ?>

    <div class="card border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-person-lines-fill text-primary me-2"></i>Audit Trail — Profile View</h6>
                <span class="badge bg-light text-dark border"><?= count($profileGroups) ?> Profiles</span>
                <span class="badge bg-light text-dark border"><?= number_format((int)($pagination['total_rows'] ?? 0)) ?> Records</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($profileGroups)): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnToggleAllProfiles" onclick="toggleAllAuditProfiles()">
                        <i class="bi bi-arrows-expand me-1"></i>Expand All
                    </button>
                <?php endif; ?>
                <div class="btn-group btn-group-sm" role="group" aria-label="View Mode">
                    <button type="button" class="btn btn-primary active" id="btnViewProfile" onclick="switchAuditView('profile')">
                        <i class="bi bi-person-badge me-1"></i>Profile
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="btnViewTable" onclick="switchAuditView('table')">
                        <i class="bi bi-table me-1"></i>Table
                    </button>
                </div>
            </div>
        </div>

        <!-- Profile-wise View -->
        <div id="auditProfileView" class="p-3">
            <?php if (empty($profileGroups)): ?>
                <div class="text-center py-5 text-muted">No audit log records found for the current concern and filters.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php $idx = 0; foreach ($profileGroups as $pg): $idx++; $collapseId = 'auditProfile_' . $idx; ?>
                        <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                            <div class="p-3 bg-light bg-opacity-75 d-flex flex-wrap justify-content-between align-items-center gap-2"
                                 role="button"
                                 data-bs-toggle="collapse"
                                 data-bs-target="#<?= $collapseId ?>"
                                 aria-expanded="<?= $idx === 1 ? 'true' : 'false' ?>"
                                 style="cursor: pointer;">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="rounded-circle bg-primary text-white fw-bold d-flex align-items-center justify-content-center flex-shrink-0"
                                         style="width: 42px; height: 42px; font-size: 0.9rem;">
                                        <?= htmlspecialchars($pg['initials']) ?>
                                    </div>
                                    <div>
                                        <div class="d-flex align-items-center flex-wrap gap-2">
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($pg['name']) ?></span>
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary border" style="font-size: 0.72rem;"><?= htmlspecialchars($pg['role']) ?></span>
                                            <?php foreach (array_keys($pg['concerns']) as $cName): ?>
                                                <span class="badge bg-white text-dark border" style="font-size: 0.72rem;"><?= htmlspecialchars($cName) ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="text-muted small mt-1">
                                            <i class="bi bi-clock me-1"></i>Last activity: <?= $pg['last_active'] ? date('d M Y, h:i:s A', strtotime((string)$pg['last_active'])) : '-' ?>
                                            <?php if ($pg['email'] !== ''): ?>
                                                <span class="ms-2">&middot; <?= htmlspecialchars($pg['email']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <?php foreach ($pg['action_counts'] as $aName => $aCnt): ?>
                                        <span class="badge bg-white text-dark border" style="font-size: 0.72rem;">
                                            <?= htmlspecialchars($aName) ?> <strong class="text-primary ms-1">&times;<?= (int)$aCnt ?></strong>
                                        </span>
                                    <?php endforeach; ?>
                                    <span class="badge bg-primary rounded-pill px-2 py-1"><?= count($pg['items']) ?> Logs</span>
                                    <i class="bi bi-chevron-down text-secondary ms-1"></i>
                                </div>
                            </div>

                            <div id="<?= $collapseId ?>" class="collapse audit-profile-collapse <?= $idx === 1 ? 'show' : '' ?>">
                                <div class="table-responsive border-top">
                                    <table class="table table-sm table-hover align-middle mb-0 small">
                                        <thead class="table-light text-uppercase text-secondary" style="font-size: 0.72rem;">
                                            <tr>
                                                <th class="ps-3">#</th>
                                                <th>Date &amp; Time</th>
                                                <th>Concern</th>
                                                <th>Exact Action</th>
                                                <th>Module / Record</th>
                                                <th>Exact Data</th>
                                                <th class="text-end pe-3">Details</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pg['items'] as $log):
                                                $act = strtoupper((string)($log['_resolved_action'] ?? $log['action']));
                                                $mod = (string)($log['_resolved_module'] ?? (($log['module_code'] ?? '') ?: ($log['table_name'] ?? '-')));
                                                $badgeClass = 'bg-secondary';
                                                if (in_array($act, ['LOGIN', 'CONCERN_SWITCH'], true)) $badgeClass = 'bg-primary';
                                                elseif ($act === 'LOGOUT') $badgeClass = 'bg-dark';
                                                elseif (in_array($act, ['LOGIN_FAILED', 'DELETE', 'CANCEL', 'VOID'], true) || str_contains($act, 'DELETE') || str_contains($act, 'CANCEL') || str_contains($act, 'VOID')) $badgeClass = 'bg-danger';
                                                elseif (str_contains($act, 'CREATE') || str_contains($act, 'APPROVE') || str_contains($act, 'PASS') || str_contains($act, 'SALE')) $badgeClass = 'bg-success';
                                                elseif (str_contains($act, 'UPDATE') || str_contains($act, 'EDIT') || str_contains($act, 'SAVE')) $badgeClass = 'bg-warning text-dark';
                                                elseif (str_contains($act, 'EXPORT') || str_contains($act, 'STOCK')) $badgeClass = 'bg-info text-dark';
                                            ?>
                                                <tr>
                                                    <td class="ps-3 font-monospace text-muted">#<?= (int)$log['id'] ?></td>
                                                    <td class="text-nowrap">
                                                        <span class="fw-semibold text-dark"><?= date('d M Y', strtotime((string)$log['created_at'])) ?></span>
                                                        <div class="text-muted" style="font-size: 0.72rem;"><?= date('h:i:s A', strtotime((string)$log['created_at'])) ?></div>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-light text-dark border"><?= htmlspecialchars($log['_concern_label'] ?? ($log['concern_name'] ?: 'All Concerns')) ?></span>
                                                    </td>
                                                    <td>
                                                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($act) ?></span>
                                                    </td>
                                                    <td>
                                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($mod) ?></span>
                                                        <?php if (!empty($log['row_id'])): ?>
                                                            <span class="text-muted font-monospace ms-1" style="font-size: 0.72rem;">#<?= (int)$log['row_id'] ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="max-width: 340px;">
                                                        <div class="text-dark text-wrap" style="font-size: 0.76rem; line-height: 1.35;"><?= htmlspecialchars($log['_summary'] ?? '-') ?></div>
                                                    </td>
                                                    <td class="text-end pe-3">
                                                        <button type="button" class="btn btn-sm btn-outline-info py-0 px-2" onclick='openAuditDetailModal(<?= json_encode($log, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="View Full Payload">
                                                            <i class="bi bi-eye"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Flat Table View (Toggleable) -->
        <div id="auditTableView" class="table-responsive d-none">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light text-uppercase text-secondary">
                    <tr>
                        <th>#</th>
                        <th>Date &amp; Time</th>
                        <th>Staff / User</th>
                        <th>Concern</th>
                        <th>Exact Action</th>
                        <th>Module / Record</th>
                        <th>Exact Data</th>
                        <th class="text-end">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">No audit log records found for the current concern and filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log):
                            $act = strtoupper((string)($log['_resolved_action'] ?? $log['action']));
                            $mod = (string)($log['_resolved_module'] ?? (($log['module_code'] ?? '') ?: ($log['table_name'] ?? '-')));
                            $badgeClass = 'bg-secondary';
                            if (in_array($act, ['LOGIN', 'CONCERN_SWITCH'], true)) $badgeClass = 'bg-primary';
                            elseif ($act === 'LOGOUT') $badgeClass = 'bg-dark';
                            elseif (in_array($act, ['LOGIN_FAILED', 'DELETE', 'CANCEL', 'VOID'], true) || str_contains($act, 'DELETE') || str_contains($act, 'CANCEL') || str_contains($act, 'VOID')) $badgeClass = 'bg-danger';
                            elseif (str_contains($act, 'CREATE') || str_contains($act, 'APPROVE') || str_contains($act, 'PASS') || str_contains($act, 'SALE')) $badgeClass = 'bg-success';
                            elseif (str_contains($act, 'UPDATE') || str_contains($act, 'EDIT') || str_contains($act, 'SAVE')) $badgeClass = 'bg-warning text-dark';
                            elseif (str_contains($act, 'EXPORT') || str_contains($act, 'STOCK')) $badgeClass = 'bg-info text-dark';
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
                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($log['_concern_label'] ?? ($log['concern_name'] ?: 'All Concerns')) ?></span>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($act) ?></span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($mod) ?></div>
                                    <?php if (!empty($log['row_id'])): ?>
                                        <div class="text-muted font-monospace" style="font-size: 0.72rem;">Record #<?= (int)$log['row_id'] ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="max-width: 340px;">
                                    <div class="text-dark text-wrap" style="font-size: 0.76rem; line-height: 1.35;"><?= htmlspecialchars($log['_summary'] ?? '-') ?></div>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-info" onclick='openAuditDetailModal(<?= json_encode($log, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="View Full Payload">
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
                <div class="row g-2 mb-3 small bg-light border rounded p-3">
                    <div class="col-md-4"><strong>Action:</strong> <span id="auditDetailAction" class="badge bg-primary"></span></div>
                    <div class="col-md-4"><strong>Module:</strong> <span id="auditDetailModule" class="font-monospace"></span></div>
                    <div class="col-md-4"><strong>Concern:</strong> <span id="auditDetailConcern"></span></div>
                    <div class="col-md-6"><strong>Route:</strong> <span id="auditDetailRoute" class="font-monospace"></span></div>
                    <div class="col-md-6"><strong>IP Address:</strong> <span id="auditDetailIp" class="font-monospace"></span></div>
                    <div class="col-12"><strong>User Agent:</strong> <span id="auditDetailUa" class="text-muted"></span></div>
                </div>
                <div class="mb-3">
                    <div class="fw-bold small text-dark mb-2">Field-by-Field Exact Data</div>
                    <div class="table-responsive border rounded">
                        <table class="table table-sm table-bordered mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 26%;">Field</th>
                                    <th style="width: 37%;" class="text-danger">Old Value</th>
                                    <th style="width: 37%;" class="text-success">New Value / Payload</th>
                                </tr>
                            </thead>
                            <tbody id="auditDetailDiffBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="fw-bold small text-danger mb-1">Raw Old JSON</div>
                        <pre id="auditDetailOld" class="p-2 rounded bg-light border small mb-0" style="max-height: 220px; overflow: auto;"></pre>
                    </div>
                    <div class="col-md-6">
                        <div class="fw-bold small text-success mb-1">Raw New JSON</div>
                        <pre id="auditDetailNew" class="p-2 rounded bg-light border small mb-0" style="max-height: 220px; overflow: auto;"></pre>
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

function switchAuditView(mode) {
    const profileView = document.getElementById('auditProfileView');
    const tableView = document.getElementById('auditTableView');
    const btnProfile = document.getElementById('btnViewProfile');
    const btnTable = document.getElementById('btnViewTable');
    const btnExpand = document.getElementById('btnToggleAllProfiles');
    if (!profileView || !tableView) return;

    const isProfile = mode !== 'table';
    profileView.classList.toggle('d-none', !isProfile);
    tableView.classList.toggle('d-none', isProfile);
    if (btnProfile) {
        btnProfile.className = isProfile ? 'btn btn-primary active' : 'btn btn-outline-secondary';
    }
    if (btnTable) {
        btnTable.className = isProfile ? 'btn btn-outline-secondary' : 'btn btn-primary active';
    }
    if (btnExpand) {
        btnExpand.classList.toggle('d-none', !isProfile);
    }
}

let allAuditProfilesExpanded = false;
function toggleAllAuditProfiles() {
    allAuditProfilesExpanded = !allAuditProfilesExpanded;
    const panels = document.querySelectorAll('.audit-profile-collapse');
    panels.forEach(function (el) {
        const inst = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
        if (allAuditProfilesExpanded) {
            inst.show();
        } else {
            inst.hide();
        }
    });
    const btn = document.getElementById('btnToggleAllProfiles');
    if (btn) {
        btn.innerHTML = allAuditProfilesExpanded
            ? '<i class="bi bi-arrows-collapse me-1"></i>Collapse All'
            : '<i class="bi bi-arrows-expand me-1"></i>Expand All';
    }
}

function escapeAuditHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function parseAuditObj(raw) {
    if (!raw) return {};
    try {
        const p = typeof raw === 'string' ? JSON.parse(raw) : raw;
        return (p && typeof p === 'object' && !Array.isArray(p)) ? p : { value: p };
    } catch (e) {
        return { value: String(raw) };
    }
}

function openAuditDetailModal(log) {
    if (!log) return;
    const resolvedAction = log._resolved_action || log.action || '';
    const resolvedModule = log._resolved_module || log.module_code || log.table_name || '-';
    document.getElementById('auditDetailId').textContent = '#' + (log.id || '');
    document.getElementById('auditDetailMeta').textContent = (log.user_name || 'System') + ' · ' + resolvedAction + ' · ' + (log.created_at || '');
    document.getElementById('auditDetailAction').textContent = resolvedAction;
    document.getElementById('auditDetailModule').textContent = resolvedModule + (log.row_id ? (' #' + log.row_id) : '');
    document.getElementById('auditDetailConcern').textContent = log._concern_label || log.concern_name || 'All Concerns';
    document.getElementById('auditDetailRoute').textContent = log.route || '-';
    document.getElementById('auditDetailIp').textContent = log.ip_address || '-';
    document.getElementById('auditDetailUa').textContent = log.user_agent || '-';
    document.getElementById('auditDetailOld').textContent = formatAuditJson(log.old_json);
    document.getElementById('auditDetailNew').textContent = formatAuditJson(log.new_json);

    const oldObj = parseAuditObj(log.old_json);
    const newObj = parseAuditObj(log.new_json);
    const keys = Array.from(new Set([...Object.keys(oldObj), ...Object.keys(newObj)]));
    const tbody = document.getElementById('auditDetailDiffBody');
    if (tbody) {
        if (!keys.length) {
            tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-2">No structured payload fields recorded.</td></tr>';
        } else {
            tbody.innerHTML = keys.map(k => {
                const ov = oldObj[k] !== undefined ? (typeof oldObj[k] === 'object' ? JSON.stringify(oldObj[k]) : String(oldObj[k])) : '—';
                const nv = newObj[k] !== undefined ? (typeof newObj[k] === 'object' ? JSON.stringify(newObj[k]) : String(newObj[k])) : '—';
                return `<tr>
                    <td class="fw-semibold font-monospace">${escapeAuditHtml(k)}</td>
                    <td class="text-danger text-break">${escapeAuditHtml(ov)}</td>
                    <td class="text-success text-break">${escapeAuditHtml(nv)}</td>
                </tr>`;
            }).join('');
        }
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAuditLogDetail')).show();
}
</script>
