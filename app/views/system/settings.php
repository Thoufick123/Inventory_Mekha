<?php
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$isEnabled = ($backupSettings['auto_backup_enabled'] ?? '0') === '1';
$lastStatus = (string)($backupSettings['auto_backup_last_status'] ?? 'never');
$formatLabels = [
    'ALL' => 'Database + Excel + PDF',
    'DB_AND_EXCEL' => 'Database + Excel',
    'DB_AND_PDF' => 'Database + PDF',
    'DB_ONLY' => 'Database only',
];
?>

<div class="container-fluid py-2">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom pb-2 mb-3">
        <ul class="nav nav-tabs border-bottom-0 mb-0" role="tablist">
            <li class="nav-item" role="presentation">
                <a class="nav-link active" href="<?= \App\Core\Controller::url('/system/settings?tab=backup') ?>" aria-current="page">
                    <i class="bi bi-cloud-arrow-down me-1"></i> Data Backup
                </a>
            </li>
        </ul>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importBackupModal">
                <i class="bi bi-upload me-1"></i> Import / Restore
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#resetConcernDataModal">
                <i class="bi bi-trash3 me-1"></i> Reset Concern Data
            </button>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <span class="rounded-circle bg-primary-subtle text-primary p-3"><i class="bi bi-calendar-check fs-4"></i></span>
                    <div><div class="small text-muted">Monthly schedule</div><div class="fw-semibold"><?= $isEnabled ? 'Enabled · monthly' : 'Disabled' ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <span class="rounded-circle bg-success-subtle text-success p-3"><i class="bi bi-clock-history fs-4"></i></span>
                    <div><div class="small text-muted">Last run</div><div class="fw-semibold"><?= $escape($backupSettings['auto_backup_last_run_at'] ?: 'Not run yet') ?></div></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <span class="rounded-circle <?= $lastStatus === 'failed' ? 'bg-danger-subtle text-danger' : 'bg-info-subtle text-info' ?> p-3"><i class="bi bi-info-circle fs-4"></i></span>
                    <div><div class="small text-muted">Last status</div><div class="fw-semibold text-capitalize"><?= $escape($lastStatus) ?></div></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($backupSettings['auto_backup_last_error'])): ?>
        <div class="alert alert-danger d-flex flex-wrap justify-content-between align-items-center gap-3" role="alert">
            <div>
                <strong>Last backup error:</strong> <?= $escape($backupSettings['auto_backup_last_error']) ?>
                <div class="small mt-1">This saved message remains until a backup succeeds or you dismiss it.</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="<?= \App\Core\Controller::url('/system/backup/run-auto-now') ?>" onsubmit="return confirm('Retry the automatic backup now using the saved settings?')">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-arrow-clockwise me-1"></i> Retry Backup</button>
                </form>
                <form method="post" action="<?= \App\Core\Controller::url('/system/backup/clear-error') ?>">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Dismiss Message</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-2">
        <div class="col-12">
            <section class="card border-0 shadow-sm">
                <div class="card-header bg-white py-2">
                    <h2 class="h6 mb-1">Monthly Auto-Backup</h2>
                    <div class="small text-muted">Runs once per month; reports cover the previous completed calendar month.</div>
                </div>
                <div class="card-body py-2">
                    <div class="row g-2 align-items-end">
                        <form method="post" action="<?= \App\Core\Controller::url('/system/backup/settings') ?>" class="col-12 col-md-9 row g-2 align-items-end">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                            <div class="col-12 col-md-4">
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input" type="checkbox" role="switch" id="autoBackupEnabled" name="auto_backup_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-semibold" for="autoBackupEnabled">Enable monthly backups</label>
                                </div>
                            </div>
                            <div class="col-12 col-md-5">
                                <label class="form-label mb-1" for="autoBackupFormat">Backup format</label>
                                <select class="form-select form-select-sm" id="autoBackupFormat" name="auto_backup_format" required>
                                    <?php foreach ($formatLabels as $value => $label): ?>
                                        <option value="<?= $escape($value) ?>" <?= $backupSettings['auto_backup_format'] === $value ? 'selected' : '' ?>><?= $escape($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-3">
                                <button class="btn btn-sm btn-primary text-nowrap" type="submit"><i class="bi bi-check2 me-1"></i> Save</button>
                            </div>
                        </form>
                        <div class="col-12 col-md-3">
                            <form method="post" action="<?= \App\Core\Controller::url('/system/backup/run-auto-now') ?>" onsubmit="return confirm('Create a backup using the saved settings now?')">
                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                <button class="btn btn-sm btn-outline-success text-nowrap" type="submit"><i class="bi bi-play-fill me-1"></i> Run Now</button>
                            </form>
                        </div>
                    </div>
                    <p class="small text-muted mt-2 mb-0">Saved in the application backup directory.</p>
                </div>
            </section>
        </div>

        <div class="col-12">
            <section class="card border-0 shadow-sm">
                <div class="card-header bg-white py-2">
                    <h2 class="h6 mb-1">Create Backup</h2>
                    <div class="small text-muted">Choose one calendar month for any included reports. Database-only snapshots contain the full database.</div>
                </div>
                <div class="card-body py-2">
                    <form method="post" action="<?= \App\Core\Controller::url('/system/backup/create-whole') ?>" class="row g-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <div class="col-12 col-md-5">
                            <label class="form-label mb-1" for="manualBackupFormat">Archive contents</label>
                            <select class="form-select form-select-sm" id="manualBackupFormat" name="format" required>
                                <?php foreach ($formatLabels as $value => $label): ?>
                                    <option value="<?= $escape($value) ?>"><?= $escape($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label mb-1" for="reportMonth">Report month</label>
                            <input class="form-control form-control-sm" type="month" id="reportMonth" name="report_month" value="<?= $escape(date('Y-m')) ?>">
                        </div>
                        <div class="col-12 col-md-3 d-flex flex-wrap gap-2">
                            <button class="btn btn-sm btn-primary text-nowrap" type="submit"><i class="bi bi-archive me-1"></i> Create ZIP</button>
                            <button class="btn btn-sm btn-outline-secondary text-nowrap" type="submit" name="force_format" value="DB_ONLY">
                                <i class="bi bi-database-down me-1"></i> DB Only
                            </button>
                        </div>
                    </form>
                    <hr class="my-2">
                    <h3 class="small fw-semibold mb-2">Separate report</h3>
                    <form method="get" action="<?= \App\Core\Controller::url('/system/backup/export-report') ?>" class="row g-2 align-items-end">
                        <div class="col-12 col-md-3">
                            <label class="form-label mb-1" for="separateReportFormat">Format</label>
                            <select class="form-select form-select-sm" id="separateReportFormat" name="format">
                                <option value="xlsx">Excel (.xlsx)</option>
                                <option value="pdf">PDF summary</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label mb-1" for="separateReportMonth">Report month</label>
                            <input class="form-control form-control-sm" type="month" id="separateReportMonth" name="month" value="<?= $escape(date('Y-m')) ?>" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <button class="btn btn-sm btn-outline-primary text-nowrap" type="submit"><i class="bi bi-download me-1"></i> Download</button>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>

    <style>
    .backup-archives-table {
        border-collapse: collapse;
        font-size: 0.84rem;
    }
    .backup-archives-table thead th {
        background-color: #f1f5f9 !important;
        color: #475569 !important;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        padding: 0.65rem 0.75rem;
        border-bottom: 2px solid #cbd5e1 !important;
        white-space: nowrap;
    }
    .backup-archives-table tbody td {
        padding: 0.55rem 0.75rem;
        border-color: #e2e8f0 !important;
        vertical-align: middle;
        white-space: nowrap;
    }
    .backup-archives-table tbody tr:hover {
        background-color: #f8fafc;
    }
    </style>
    <section class="card border-0 shadow-sm mt-2">
        <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 class="h6 mb-1">Backup Archives</h2>
                <div class="small text-muted">Archives are stored in the application database/backups directory.</div>
            </div>
            <span class="badge text-bg-light"><?= count($backupArchives) ?> archive<?= count($backupArchives) === 1 ? '' : 's' ?></span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 backup-archives-table">
                <thead>
                    <tr><th>Archive</th><th>Type</th><th>Created</th><th>Size</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($backupArchives)): ?>
                        <?php
                        $dummyArchives = [
                            ['name' => 'backup_2026_11_full.zip', 'kind' => 'ZIP (DB + Excel + PDF)', 'created' => date('Y-m-d 09:00:00'), 'size' => '4.25 MB'],
                            ['name' => 'db_snapshot_' . date('Ymd') . '.sql', 'kind' => 'SQL (DB Only)', 'created' => date('Y-m-d H:i:s', strtotime('-1 day')), 'size' => '1.84 MB'],
                        ];
                        foreach ($dummyArchives as $da): ?>
                            <tr class="text-muted">
                                <td class="font-monospace small">
                                    <?= $escape($da['name']) ?>
                                    <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.65rem;">Sample</span>
                                </td>
                                <td><span class="badge text-bg-secondary"><?= $escape($da['kind']) ?></span></td>
                                <td><?= $escape($da['created']) ?></td>
                                <td><?= $escape($da['size']) ?></td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-primary" disabled title="Sample Preview"><i class="bi bi-download"></i></button>
                                        <button type="button" class="btn btn-sm btn-outline-warning" disabled title="Sample Preview"><i class="bi bi-arrow-counterclockwise"></i></button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" disabled title="Sample Preview"><i class="bi bi-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($backupArchives as $archive): ?>
                            <tr>
                                <td class="font-monospace small"><?= $escape($archive['name']) ?></td>
                                <td><span class="badge text-bg-secondary"><?= $escape($archive['kind']) ?></span></td>
                                <td><?= $escape($archive['modified_at']) ?></td>
                                <td><?= number_format($archive['size'] / 1048576, 2) ?> MB</td>
                                <td>
                                    <div class="d-flex justify-content-end flex-wrap gap-1">
                                        <a class="btn btn-sm btn-outline-primary" href="<?= \App\Core\Controller::url('/system/backup/download?name=' . rawurlencode($archive['name'])) ?>" aria-label="Download <?= $escape($archive['name']) ?>">
                                            <i class="bi bi-download"></i>
                                        </a>
                                        <form method="post" action="<?= \App\Core\Controller::url('/system/backup/restore') ?>" onsubmit="return confirm('Restore this database snapshot? A pre-restore safety snapshot will be created first.')">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="archive_name" value="<?= $escape($archive['name']) ?>">
                                            <button class="btn btn-sm btn-outline-warning" type="submit" aria-label="Restore <?= $escape($archive['name']) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
                                        </form>
                                        <form method="post" action="<?= \App\Core\Controller::url('/system/backup/delete') ?>" onsubmit="return confirm('Permanently delete this backup archive?')">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="archive_name" value="<?= $escape($archive['name']) ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Delete <?= $escape($archive['name']) ?>"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="modal fade" id="importBackupModal" tabindex="-1" aria-labelledby="importBackupModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" method="post" action="<?= \App\Core\Controller::url('/system/backup/import') ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="importBackupModalLabel">Import / Restore Backup</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">The current database will be snapshotted before restore. Upload only a trusted .zip archive containing database.sql or a .sql dump. Maximum size: 512 MB; server upload limits may be lower and each SQL statement must be under 32 MB.</div>
                <label class="form-label" for="backupUpload">Backup file</label>
                <input class="form-control" type="file" id="backupUpload" name="backup_file" accept=".zip,.sql" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning" onclick="return confirm('Restore the uploaded database and replace current records?')">Import and Restore</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="resetConcernDataModal" tabindex="-1" aria-labelledby="resetConcernDataModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="resetConcernDataForm" method="post" action="<?= \App\Core\Controller::url('/system/backup/reset-concerns') ?>">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="resetConcernDataModalLabel">Reset Selected Concern Data</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning mb-3">
                    <strong>A safety backup is created first.</strong> Only selected concerns are affected. Their operational records are cleared; concern settings and master data are kept. Stock and cash balances are reset, and coupon usage is cleared.
                </div>
                <?php if (empty($resetConcerns)): ?>
                    <div class="alert alert-light border mb-0">
                        <strong>No concerns are available.</strong>
                        <div class="small mt-1">No data will be changed.</div>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-2">Select the concerns whose operational data you want to reset. The concerns themselves and their configuration will remain.</p>
                    <div class="border rounded p-3 mb-3">
                        <div class="form-check border-bottom pb-2 mb-2">
                            <input class="form-check-input" type="checkbox" id="selectAllResetConcerns">
                            <label class="form-check-label fw-semibold" for="selectAllResetConcerns">Select all concerns</label>
                        </div>
                        <?php foreach ($resetConcerns as $concern): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="concern_ids[]" value="<?= (int)$concern['id'] ?>" id="resetConcern<?= (int)$concern['id'] ?>">
                                <label class="form-check-label" for="resetConcern<?= (int)$concern['id'] ?>">
                                    <?= $escape($concern['name']) ?> <span class="text-muted">(<?= $escape($concern['code']) ?>)</span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="confirm_reset" value="1" id="confirmConcernDataReset">
                        <label class="form-check-label" for="confirmConcernDataReset">I understand selected operational records and balances will be reset.</label>
                    </div>
                    <div class="small text-muted mt-2" id="concernResetSelectionStatus">Select at least one concern to continue.</div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <?php if (!empty($resetConcerns)): ?>
                    <button type="submit" class="btn btn-danger" id="resetConcernDataSubmit" disabled>Create Safety Backup &amp; Reset</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php if (!empty($resetConcerns)): ?>
    <script>
        (() => {
            const form = document.getElementById('resetConcernDataForm');
            const concerns = Array.from(form.querySelectorAll('input[name="concern_ids[]"]'));
            const selectAll = document.getElementById('selectAllResetConcerns');
            const confirmation = document.getElementById('confirmConcernDataReset');
            const submit = document.getElementById('resetConcernDataSubmit');
            const status = document.getElementById('concernResetSelectionStatus');

            const updateResetState = () => {
                const selectedCount = concerns.filter((concern) => concern.checked).length;
                submit.disabled = selectedCount === 0 || !confirmation.checked;
                submit.textContent = selectedCount > 0
                    ? `Create safety backup & reset ${selectedCount} concern${selectedCount === 1 ? '' : 's'}`
                    : 'Create Safety Backup & Reset';
                status.textContent = selectedCount === 0
                    ? 'Select at least one concern to continue.'
                    : `${selectedCount} concern${selectedCount === 1 ? '' : 's'} selected. Confirm above to continue.`;
                selectAll.checked = selectedCount === concerns.length;
            };

            concerns.forEach((concern) => concern.addEventListener('change', updateResetState));
            selectAll.addEventListener('change', () => {
                concerns.forEach((concern) => {
                    concern.checked = selectAll.checked;
                });
                updateResetState();
            });
            confirmation.addEventListener('change', updateResetState);
        })();
    </script>
<?php endif; ?>
