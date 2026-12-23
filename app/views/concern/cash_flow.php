<?php
$fixedNoteDenominations = ['500' => 500, '200' => 200, '100' => 100, '50' => 50, '20' => 20, '10' => 10, '5' => 5];
$fixedCoinDenominations = [100, 20, 10, 5, 2, 1];
$coinDenominations = $coinDenominations ?? [];
$managedCoinDenominations = $managedCoinDenominations ?? [];
$denominationConcernId = (int)($denominationConcernId ?? 0);
$canManageCoinDenominations = \App\Core\Auth::can('cash_flow', 'add')
    || \App\Core\Auth::can('cash_flow', 'edit')
    || \App\Core\Auth::can('cash_flow', 'delete');
$formatCashDenomination = static function ($value): string {
    return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
};
?>
<div class="container-fluid px-0">
<link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/cash-flow.css') ?>">
    <!-- Breadcrumb & Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Cash & Cash Flow Overview</h4>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($activeShift): ?>
                <?php if (\App\Core\Auth::can('cash_flow', 'edit') || \App\Core\Auth::can('cash_flow', 'add')): ?>
                <button class="btn btn-warning shadow-sm fw-semibold d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalCloseShift">
                    <i class="bi bi-lock-fill"></i> Close Shift
                </button>
                <?php endif; ?>
            <?php else: ?>
                <?php if (\App\Core\Auth::can('cash_flow', 'add')): ?>
                <button class="btn text-white shadow-sm fw-semibold d-flex align-items-center gap-2" style="background: var(--primary); border-radius: 8px;" data-bs-toggle="modal" data-bs-target="#modalOpenShift">
                    <i class="bi bi-door-open"></i> Open Shift Register
                </button>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($activeShift && !empty($canRecordExpenses)): ?>
            <button type="button" class="btn btn-warning shadow-sm fw-semibold d-flex align-items-center gap-2" onclick="openTopExpenseModal()">
                <i class="bi bi-plus-circle"></i> Record Expense
            </button>
            <?php endif; ?>
            <?php if ($activeShift && \App\Core\Auth::can('cash_flow', 'add')): ?>
            <button class="btn btn-success shadow-sm fw-semibold d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalCashTopUp">
                <i class="bi bi-plus-circle"></i> Cash Top-Up
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Export Intelligence Toolbar -->
    <?php
    $exportTitle = 'Export Cash Flow & Treasury Ledger (Excel & PDF)';
    $exportSubtitle = 'Download cashier shifts, drawer reconcilements, bank accounts & consolidated cash receipts';
    $exportUrl = \App\Core\Controller::url('/m/cash_flow/export');
    $prefix = 'cflow_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <!-- Active Shift Status Banner -->
    <?php if ($activeShift): ?>
        <div class="card border-0 shadow-sm rounded-3 mb-4" style="background: linear-gradient(135deg, #f0fdf4 0%, #e0f2fe 100%); border-left: 5px solid #16a34a !important;">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div style="width: 48px; height: 48px; background: #dcfce7; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #15803d; font-size: 1.5rem;">
                            <i class="bi bi-door-open-fill"></i>
                        </div>
                        <div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-success rounded-pill px-3 py-1 text-uppercase fw-bold" style="font-size: 0.72rem;">ACTIVE SHIFT OPEN</span>
                                <?php if (!empty($activeShift['concern_name'])): ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.72rem;">
                                        <i class="bi bi-building me-1"></i><?= htmlspecialchars($activeShift['concern_name']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted mt-1">
                                <strong>Cashier:</strong> <?= htmlspecialchars($activeShift['cashier_name']) ?> &bull; 
                                <strong>Opened:</strong> <?= date('d M Y, h:i A', strtotime($activeShift['opened_at'])) ?>
                                <?php if (!empty($activeShift['opening_notes'])): ?>
                                    &bull; <em>"<?= htmlspecialchars($activeShift['opening_notes']) ?>"</em>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-4">
                        <div class="text-end">
                            <span class="text-secondary small d-block">Starting Float</span>
                            <span class="fw-bold text-dark font-monospace fs-6">₹<?= number_format($activeShift['starting_float'], 2) ?></span>
                        </div>
                        <div class="text-end border-start ps-3">
                            <span class="text-secondary small d-block">Shift Cash In</span>
                            <span class="fw-bold text-success font-monospace fs-6">+₹<?= number_format($shiftInflows, 2) ?></span>
                        </div>
                        <div class="text-end border-start ps-3">
                            <span class="text-secondary small d-block">Shift Cash Out</span>
                            <span class="fw-bold text-danger font-monospace fs-6">-₹<?= number_format($shiftOutflows, 2) ?></span>
                        </div>
                        <div class="text-end border-start ps-3">
                            <span class="text-secondary small d-block">Expected Till Cash</span>
                            <span class="fw-bold text-primary font-monospace fs-5">₹<?= number_format($shiftExpectedFloat, 2) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Card Period Filter Bar -->
    <?php
    $cardPeriod = $cardPeriod ?? 'all';
    $cardDateFrom = (string)($cardDateFrom ?? '');
    $cardDateTo = (string)($cardDateTo ?? '');
    $baseCardParams = $_GET;
    unset($baseCardParams['card_period'], $baseCardParams['card_from'], $baseCardParams['card_to']);
    $buildCardFilterUrl = static function (string $period) use ($baseCardParams): string {
        $q = array_merge($baseCardParams, ['card_period' => $period]);
        return \App\Core\Controller::url('/m/cash_flow') . '?' . http_build_query($q);
    };
    $cardPeriodLabels = [
        'all' => 'All Time',
        'shift' => $activeShift
            ? ('Current Shift #' . ($activeShift['shift_no'] ?? $activeShift['id']))
            : 'No Open Shift',
        'today' => 'Today (' . date('d M Y') . ')',
        'week' => 'This Week',
        'month' => 'This Month (' . date('M Y') . ')',
        'custom' => ($cardDateFrom !== '' || $cardDateTo !== '')
            ? trim(($cardDateFrom ?: 'Start') . ' to ' . ($cardDateTo ?: 'Today'))
            : 'Custom Range',
    ];
    ?>
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small fw-semibold text-secondary me-1"><i class="bi bi-calendar3 me-1"></i> Cards Period:</span>
                <div class="btn-group btn-group-sm" role="group" aria-label="Cash flow cards period">
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('all')) ?>" class="btn <?= $cardPeriod === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('shift')) ?>" class="btn <?= $cardPeriod === 'shift' ? 'btn-primary' : 'btn-outline-secondary' ?>">Current Shift</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('today')) ?>" class="btn <?= $cardPeriod === 'today' ? 'btn-primary' : 'btn-outline-secondary' ?>">Today</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('week')) ?>" class="btn <?= $cardPeriod === 'week' ? 'btn-primary' : 'btn-outline-secondary' ?>">Week</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('month')) ?>" class="btn <?= $cardPeriod === 'month' ? 'btn-primary' : 'btn-outline-secondary' ?>">Month</a>
                    <button type="button" id="btnCardPeriodCustom" class="btn <?= $cardPeriod === 'custom' ? 'btn-primary' : 'btn-outline-secondary' ?>">Custom</button>
                </div>
                <span class="badge bg-light text-dark border small fw-normal"><?= htmlspecialchars($cardPeriodLabels[$cardPeriod] ?? 'All Time') ?></span>
            </div>
            <form method="GET" action="<?= \App\Core\Controller::url('/m/cash_flow') ?>" id="cardCustomPeriodForm" class="d-flex flex-wrap align-items-center gap-2 <?= $cardPeriod === 'custom' ? '' : 'd-none' ?>">
                <?php foreach ($baseCardParams as $gk => $gv): ?>
                    <?php if (is_scalar($gv)): ?>
                        <input type="hidden" name="<?= htmlspecialchars((string)$gk) ?>" value="<?= htmlspecialchars((string)$gv) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <input type="hidden" name="card_period" value="custom">
                <input type="date" name="card_from" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($cardDateFrom) ?>" aria-label="From date">
                <span class="small text-muted">to</span>
                <input type="date" name="card_to" class="form-control form-control-sm" style="width: auto;" value="<?= htmlspecialchars($cardDateTo) ?>" aria-label="To date">
                <button type="submit" class="btn btn-sm btn-primary px-3">Apply</button>
            </form>
        </div>
    </div>
    <div class="modal fade" id="modalEditShiftHistory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/update') ?>" method="POST" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="editShiftHistoryId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil text-primary me-2"></i>Edit Shift Amounts (<span id="editShiftHistoryNo">-</span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Starting Float (₹) *</label>
                        <input type="number" step="0.01" min="0" name="starting_float" id="editShiftStartingFloat" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Closing Float (₹)</label>
                        <input type="number" step="0.01" min="0" name="closing_float" id="editShiftClosingFloat" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Variance (₹) *</label>
                    <input type="number" step="0.01" name="variance" id="editShiftVariance" class="form-control" required>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold small">Variance Reason</label>
                    <textarea name="variance_reason" id="editShiftVarianceReason" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Shift Amounts</button>
            </div>
        </form>
    </div>
</div>

<script>
    document.getElementById('btnCardPeriodCustom')?.addEventListener('click', function() {
        const form = document.getElementById('cardCustomPeriodForm');
        if (form) form.classList.toggle('d-none');
    });
    </script>

    <!-- Summary KPI Cards -->
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-3 mb-4">
        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Till Drawer Status</span>
                    <?php if ($activeShift): ?>
                        <h4 class="fw-bold text-success mt-1 mb-0"><i class="bi bi-check-circle-fill me-1"></i> OPEN</h4>
                        <small class="text-muted"><?= htmlspecialchars($activeShift['cashier_name']) ?></small>
                    <?php else: ?>
                        <h4 class="fw-bold text-secondary mt-1 mb-0"><i class="bi bi-dash-circle me-1"></i> CLOSED</h4>
                        <small class="text-muted">Till locked</small>
                    <?php endif; ?>
                </div>
                <div class="stat-icon-box <?= $activeShift ? 'bg-success bg-opacity-10 text-success' : 'bg-secondary bg-opacity-10 text-secondary' ?>">
                    <i class="bi <?= $activeShift ? 'bi-door-open' : 'bi-door-closed' ?>"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Total Inflows</span>
                    <h4 class="fw-bold text-success mt-1 mb-0">+₹<?= number_format($totalInflow, 2) ?></h4>
                    <small class="text-muted">Cash, UPI, Card &amp; other receipts</small>
                </div>
                <div class="stat-icon-box bg-success bg-opacity-10 text-success">
                    <i class="bi bi-arrow-down-left"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Cash Inflows</span>
                    <h4 class="fw-bold text-success mt-1 mb-0">+₹<?= number_format($cashOnlyInflow ?? 0, 2) ?></h4>
                    <small class="text-muted">Cash receipts only</small>
                </div>
                <div class="stat-icon-box bg-success bg-opacity-10 text-success">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Online Inflows</span>
                    <h4 class="fw-bold text-info mt-1 mb-0">+₹<?= number_format($onlineOnlyInflow ?? 0, 2) ?></h4>
                    <small class="text-muted">UPI, Card &amp; Bank only</small>
                </div>
                <div class="stat-icon-box bg-info bg-opacity-10 text-info">
                    <i class="bi bi-credit-card-2-front"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Total Outflows</span>
                    <h4 class="fw-bold text-danger mt-1 mb-0">-₹<?= number_format($totalOutflow, 2) ?></h4>
                    <small class="text-muted">Expenses & Purchases</small>
                </div>
                <div class="stat-icon-box bg-danger bg-opacity-10 text-danger">
                    <i class="bi bi-arrow-up-right"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Net Liquid Position</span>
                    <h4 class="fw-bold <?= ($pettyCashAvailable ?? 0) >= 0 ? 'text-primary' : 'text-danger' ?> mt-1 mb-0">
                        ₹<?= number_format($pettyCashAvailable ?? 0, 2) ?>
                    </h4>
                    <small class="text-muted">Current petty cash available</small>
                </div>
                <div class="stat-icon-box bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-graph-up-arrow"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Bank / UPI Balance</span>
                    <h4 class="fw-bold <?= ($bankOnlineAvailable ?? 0) >= 0 ? 'text-info' : 'text-danger' ?> mt-1 mb-0">
                        ₹<?= number_format($bankOnlineAvailable ?? 0, 2) ?>
                    </h4>
                    <small class="text-muted">Current bank &amp; UPI available</small>
                </div>
                <div class="stat-icon-box bg-info bg-opacity-10 text-info">
                    <i class="bi bi-bank"></i>
                </div>
            </div>
        </div>

        <div class="col">
            <?php
            $svTotal = (float)($shiftVarianceTotal ?? 0);
            $svCount = (int)($shiftVarianceCount ?? 0);
            $svClass = $svTotal > 0.009 ? 'text-success' : ($svTotal < -0.009 ? 'text-danger' : 'text-secondary');
            $svIconBg = $svTotal > 0.009 ? 'bg-success bg-opacity-10 text-success' : ($svTotal < -0.009 ? 'bg-danger bg-opacity-10 text-danger' : 'bg-secondary bg-opacity-10 text-secondary');
            $svFormatted = abs($svTotal) < 0.01
                ? '₹0.00'
                : (($svTotal > 0 ? '+₹' : '-₹') . number_format(abs($svTotal), 2));
            ?>
            <div class="card-stat d-flex align-items-center justify-content-between">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Shift Variance</span>
                    <h4 class="fw-bold <?= $svClass ?> mt-1 mb-0"><?= $svFormatted ?></h4>
                    <small class="text-muted"><?= $svCount ?> <?= $svCount === 1 ? 'shift' : 'shifts' ?> with variance</small>
                </div>
                <div class="stat-icon-box <?= $svIconBg ?>">
                    <i class="bi bi-exclamation-diamond"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <ul class="nav nav-pills mb-4 bg-white p-2 rounded-3 shadow-sm border" id="financeTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="tab-flow-btn" data-bs-toggle="pill" data-bs-target="#tab-flow" type="button" role="tab">
                <i class="bi bi-journal-check me-2"></i> Cash Flow Statement & Ledger
            </button>
        </li>
        <li class="nav-item d-none" role="presentation">
            <button class="nav-link fw-semibold" id="tab-accounts-btn" data-bs-toggle="pill" data-bs-target="#tab-accounts" type="button" role="tab">
                <i class="bi bi-bank me-2"></i> Cash & Bank Accounts (<?= count($accounts) ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="tab-shift-btn" data-bs-toggle="pill" data-bs-target="#tab-shift" type="button" role="tab">
                <i class="bi bi-door-open me-2"></i> Cashier Shift Register & Logs
                <?php if ($activeShift): ?>
                    <span class="badge bg-success ms-1">Active</span>
                <?php endif; ?>
            </button>
        </li>
    </ul>

    <!-- Tab Contents -->
    <div class="tab-content" id="financeTabContent">
        <!-- 1. CASH FLOW STATEMENT & LEDGER TAB -->
        <div class="tab-pane fade show active" id="tab-flow" role="tabpanel">
            <div class="card border-0 shadow-sm rounded-3">
                <?php
                $availableStreams = [];
                foreach ($feed as $fRow) {
                    $streamLabel = ($fRow['ref_module'] ?? '') === 'Warehouse Expense' ? 'Expense' : (string)($fRow['ref_module'] ?? '-');
                    if ($streamLabel !== '' && $streamLabel !== '-') {
                        $availableStreams[$streamLabel] = $streamLabel;
                    }
                }
                ksort($availableStreams);
                ?>
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-journal-text me-2 text-primary"></i> Consolidated Cash Flow Ledger</h6>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <select id="ledgerStreamFilter" name="stream" class="form-select form-select-sm" style="width: auto; min-width: 150px;" aria-label="Filter by Flow Stream">
                            <option value="">All Streams</option>
                            <?php foreach ($availableStreams as $streamOpt): ?>
                                <option value="<?= htmlspecialchars(strtolower($streamOpt)) ?>"><?= htmlspecialchars($streamOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="ledgerDirectionFilter" name="direction" class="form-select form-select-sm" style="width: auto; min-width: 155px;" aria-label="Filter by Inflow or Outflow">
                            <option value="">All (Inflow &amp; Outflow)</option>
                            <option value="inflow">Inflow (+) Only</option>
                            <option value="outflow">Outflow (-) Only</option>
                        </select>
                        <button type="button" id="btnResetLedgerFilter" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
                        <span class="badge bg-light text-dark border" id="ledgerCountBadge"><?= count($feed) ?> Total Entries</span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0 table-custom cashflow-compact-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Flow Stream</th>
                                <th>Payment / Channel</th>
                                <th>Classification</th>
                                <th>Transaction Particulars</th>
                                <th class="text-end">Inflow (+)</th>
                                <th class="text-end">Outflow (-)</th>
                                <th class="text-end">Before Bal.</th>
                                <th class="text-end">After Bal.</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($feed)): ?>
                                <tr><td colspan="10" class="text-center py-4 text-muted">No cash flow movements recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($feed as $row): ?>
                                    <?php $flowStream = ($row['ref_module'] ?? '') === 'Warehouse Expense' ? 'Expense' : ($row['ref_module'] ?? '-'); ?>
                                    <?php
                                    $paymentMethod = strtolower(trim((string)($row['billing_payment_method'] ?? ($row['payment_mode'] ?? ''))));
                                    $paymentDescription = strtolower((string)($row['description'] ?? ''));
                                    $paymentMethodLabels = [
                                        'cash' => 'Cash',
                                        'petty_cash' => 'Petty Cash',
                                        'upi' => 'UPI / QR',
                                        'card' => 'Card / POS',
                                        'bank_transfer' => 'Bank Transfer',
                                        'bank' => 'Bank',
                                        'online' => 'Online',
                                        'cheque' => 'Cheque',
                                        'split' => 'Cash + UPI',
                                    ];
                                    $paymentLabel = $paymentMethodLabels[$paymentMethod]
                                        ?? ($paymentMethod !== '' ? ucwords(str_replace('_', ' ', $paymentMethod)) : trim((string)($row['account_name'] ?? '')));
                                    if ($paymentMethod === 'split' && strpos($paymentDescription, '[split cash]') !== false) {
                                        $paymentLabel = 'Cash';
                                    } elseif ($paymentMethod === 'split' && strpos($paymentDescription, '[split upi]') !== false) {
                                        $paymentLabel = 'UPI / QR';
                                    }
                                    ?>
                                    <tr class="ledger-entry-row" data-stream="<?= htmlspecialchars(strtolower($flowStream)) ?>" data-direction="<?= ($row['type'] ?? '') === 'credit' ? 'inflow' : 'outflow' ?>">
                                        <td class="small text-muted font-monospace"><?= date('d M Y', strtotime($row['txn_date'])) ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($flowStream) ?></span>
                                        </td>
                                        <td class="small">
                                            <?php if ($paymentLabel !== ''): ?>
                                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25"><?= htmlspecialchars($paymentLabel) ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($row['billing_online_channel'])): ?>
                                                <span class="badge bg-info bg-opacity-10 text-info-emphasis border border-info border-opacity-25">Online Channel</span>
                                            <?php endif; ?>
                                            <?php if ($paymentLabel === '' && empty($row['billing_online_channel'])): ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($row['type'] === 'credit'): ?>
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Operating Inflow</span>
                                            <?php elseif (in_array($row['ref_module'], ['Warehouse Expense', 'Expense'], true)): ?>
                                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Operating Outflow</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Disbursement</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted cf-desc-cell" title="<?= htmlspecialchars($row['description'] ?: '-') ?>"><?= htmlspecialchars($row['description'] ?: '-') ?></td>
                                        <td class="text-end font-monospace">
                                            <?php if ($row['type'] === 'credit'): ?>
                                                <span class="text-success fw-bold">+₹<?= number_format($row['amount'], 2) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end font-monospace">
                                            <?php if ($row['type'] === 'debit'): ?>
                                                <span class="text-danger fw-bold">-₹<?= number_format($row['amount'], 2) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end font-monospace text-muted">
                                            <span>₹<?= number_format((float)($row['balance_before'] ?? 0), 2) ?></span>
                                            <?php if (!empty($row['account_name'])): ?>
                                                <span class="text-muted ms-1" style="font-size: 0.69rem;">(<?= htmlspecialchars($row['account_name']) ?>)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end font-monospace fw-semibold text-dark">
                                            <span>₹<?= number_format((float)($row['balance_after'] ?? 0), 2) ?></span>
                                            <?php if (!empty($row['account_name'])): ?>
                                                <span class="text-muted fw-normal ms-1" style="font-size: 0.69rem;">(<?= htmlspecialchars($row['account_name']) ?>)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-inline-flex gap-1">
                                                <?php
                                                $isExpenseLedgerRow = in_array($row['ref_module'] ?? '', ['Warehouse Expense', 'Expense'], true) && !empty($row['expense_id']);
                                                $ledgerExpense = $isExpenseLedgerRow ? [
                                                    'id' => (int)$row['expense_id'],
                                                    'concern_id' => (int)($row['concern_id'] ?? 0),
                                                    'expense_no' => $row['expense_no'] ?? '',
                                                    'expense_date' => $row['expense_date'] ?? $row['txn_date'],
                                                    'category' => $row['category'] ?? '',
                                                    'item_particulars' => $row['item_particulars'] ?? '',
                                                    'paid_to' => $row['paid_to'] ?? '',
                                                    'amount' => $row['amount'],
                                                    'payment_mode' => $row['payment_mode'] ?? 'Cash',
                                                    'status' => $row['expense_status'] ?? 'Paid',
                                                    'account_id' => $row['expense_account_id'] ?? null,
                                                    'description' => $row['expense_description'] ?? $row['description'],
                                                ] : null;
                                                ?>
                                                <?php if ($isExpenseLedgerRow): ?>
                                                    <?php if (\App\Core\Auth::can('expense', 'view') || \App\Core\Auth::can('cash_flow', 'view')): ?>
                                                    <button type="button" class="btn btn-outline-info cf-action-btn" title="View"
                                                        onclick='showVoucherDetails(<?= json_encode($ledgerExpense, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('expense', 'edit') || \App\Core\Auth::can('cash_flow', 'edit')): ?>
                                                    <button type="button" class="btn btn-outline-primary cf-action-btn" title="Edit"
                                                        onclick='openEditExpenseModal(<?= json_encode($ledgerExpense, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('expense', 'delete') || \App\Core\Auth::can('cash_flow', 'delete')): ?>
                                                    <form action="<?= \App\Core\Controller::url('/m/expense/delete') ?>" method="POST" class="d-inline"
                                                        onsubmit="return confirm('Delete this expense record and reverse its ledger entry?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                                        <input type="hidden" name="id" value="<?= (int)$row['expense_id'] ?>">
                                                        <input type="hidden" name="return_to_cash_flow" value="1">
                                                        <button type="submit" class="btn btn-outline-danger cf-action-btn" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                    <?php endif; ?>
                                                <?php elseif (in_array($row['ref_module'] ?? '', ['Cash Top-Up', 'Shift Register'], true)): ?>
                                                    <button type="button" class="btn btn-outline-info cf-action-btn" title="View"
                                                        onclick='showLedgerTransaction(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <?php if (\App\Core\Auth::can('cash_flow', 'edit')): ?>
                                                    <button type="button" class="btn btn-outline-primary cf-action-btn" title="Edit"
                                                        onclick='openEditLedgerTransaction(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <?php endif; ?>
                                                    <?php if (\App\Core\Auth::can('cash_flow', 'delete')): ?>
                                                    <form action="<?= \App\Core\Controller::url('/m/cash_flow/ledger/delete') ?>" method="POST" class="d-inline"
                                                        onsubmit="return confirm('Delete this <?= htmlspecialchars($row['ref_module']) ?> record and reverse the account balance?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger cf-action-btn" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-outline-info cf-action-btn" title="View"
                                                        onclick='showLedgerTransaction(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <?php if (\App\Core\Auth::can('cash_flow', 'delete')): ?>
                                                    <form action="<?= \App\Core\Controller::url('/m/cash_flow/ledger/delete') ?>" method="POST" class="d-inline"
                                                        onsubmit="return confirm('Delete this <?= htmlspecialchars($row['ref_module'] ?? 'Cash Flow') ?> record and reverse the account balance?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger cf-action-btn" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="ledgerEmptyFilterRow" class="d-none"><td colspan="10" class="text-center py-4 text-muted">No matching cash flow entries for the selected filter.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="modal fade" id="modalEditShiftHistory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/update') ?>" method="POST" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="editShiftHistoryId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil text-primary me-2"></i>Edit Shift Amounts (<span id="editShiftHistoryNo">-</span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Starting Float (₹) *</label>
                        <input type="number" step="0.01" min="0" name="starting_float" id="editShiftStartingFloat" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Closing Float (₹)</label>
                        <input type="number" step="0.01" min="0" name="closing_float" id="editShiftClosingFloat" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Variance (₹) *</label>
                    <input type="number" step="0.01" name="variance" id="editShiftVariance" class="form-control" required>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold small">Variance Reason</label>
                    <textarea name="variance_reason" id="editShiftVarianceReason" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Shift Amounts</button>
            </div>
        </form>
    </div>
</div>

<script>
        (function() {
            const streamSelect = document.getElementById('ledgerStreamFilter');
            const dirSelect = document.getElementById('ledgerDirectionFilter');
            const resetBtn = document.getElementById('btnResetLedgerFilter');
            const countBadge = document.getElementById('ledgerCountBadge');
            const emptyRow = document.getElementById('ledgerEmptyFilterRow');
            const rows = Array.from(document.querySelectorAll('.ledger-entry-row'));
            const totalRows = rows.length;

            function applyLedgerFilter() {
                const streamVal = streamSelect ? streamSelect.value : '';
                const dirVal = dirSelect ? dirSelect.value : '';
                let visibleCount = 0;

                rows.forEach(tr => {
                    const matchStream = !streamVal || (tr.dataset.stream || '') === streamVal;
                    const matchDir = !dirVal || (tr.dataset.direction || '') === dirVal;
                    const visible = matchStream && matchDir;
                    tr.classList.toggle('d-none', !visible);
                    if (visible) visibleCount++;
                });

                if (emptyRow) emptyRow.classList.toggle('d-none', visibleCount > 0 || totalRows === 0);
                if (resetBtn) resetBtn.classList.toggle('d-none', !streamVal && !dirVal);
                if (countBadge) {
                    countBadge.textContent = (!streamVal && !dirVal)
                        ? (totalRows + ' Total Entries')
                        : (visibleCount + ' of ' + totalRows + ' Entries');
                }
            }

            if (streamSelect) streamSelect.addEventListener('change', applyLedgerFilter);
            if (dirSelect) dirSelect.addEventListener('change', applyLedgerFilter);
            if (resetBtn) {
                resetBtn.addEventListener('click', function() {
                    if (streamSelect) streamSelect.value = '';
                    if (dirSelect) dirSelect.value = '';
                    applyLedgerFilter();
                });
            }
        })();
        </script>

        <!-- 2. CASH & BANK ACCOUNTS TAB -->
        <div class="tab-pane fade d-none" id="tab-accounts" role="tabpanel">
            <div class="row g-3 mb-4">
                <?php foreach ($accounts as $acc): ?>
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm rounded-3 p-3 bg-white h-100">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="badge <?= $acc['account_type'] === 'bank' ? 'bg-primary' : 'bg-warning text-dark' ?> text-uppercase mb-1">
                                        <?= htmlspecialchars($acc['account_type']) ?>
                                    </span>
                                    <h5 class="fw-bold text-dark mb-0"><?= htmlspecialchars($acc['name']) ?></h5>
                                    <small class="text-muted font-monospace"><?= htmlspecialchars($acc['account_number'] ?: 'Internal Counter Drawer') ?></small>
                                </div>
                                <div class="stat-icon-box bg-light text-primary">
                                    <i class="bi <?= $acc['account_type'] === 'bank' ? 'bi-bank' : 'bi-cash-coin' ?>"></i>
                                </div>
                            </div>
                            <hr class="my-3">
                            <div class="d-flex justify-content-between align-items-baseline">
                                <span class="text-secondary small">Live Balance:</span>
                                <h4 class="fw-bold <?= $acc['balance'] >= 0 ? 'text-success' : 'text-danger' ?> mb-0">
                                    ₹<?= number_format($acc['balance'], 2) ?>
                                </h4>
                            </div>
                            <div class="d-flex justify-content-end gap-1 mt-3 pt-2 border-top">
                                <button type="button" class="btn btn-sm btn-outline-info px-2 py-1" onclick='openViewAccountModal(<?= json_encode($acc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="View Account Details">
                                    <i class="bi bi-eye me-1"></i> View
                                </button>
                                <?php if (\App\Core\Auth::can('cash_flow', 'edit')): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary px-2 py-1" onclick='openEditAccountModal(<?= json_encode($acc, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="Edit Account">
                                    <i class="bi bi-pencil me-1"></i> Edit
                                </button>
                                <?php endif; ?>
                                <?php if (\App\Core\Auth::can('cash_flow', 'delete')): ?>
                                <form action="<?= \App\Core\Controller::url('/m/cash_flow/account/delete') ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete account <?= htmlspecialchars(addslashes($acc['name'])) ?>?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $acc['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger px-2 py-1" title="Delete Account">
                                        <i class="bi bi-trash me-1"></i> Delete
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Recent Transactions Table -->
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-clock-history me-2 text-primary"></i> Account Transactions Log</h6>
                    <?php if (\App\Core\Auth::can('cash_flow', 'add')): ?>
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalAddAccount">
                        <i class="bi bi-plus-lg me-1"></i> Add Account
                    </button>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0 table-custom cashflow-compact-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Account</th>
                                <th>Type</th>
                                <th>Module Ref</th>
                                <th>Amount (₹)</th>
                                <th>Description</th>
                                <th>User</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($accountTransactions)): ?>
                                <tr><td colspan="7" class="text-center py-4 text-muted">No transactions recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($accountTransactions as $t): ?>
                                    <tr>
                                        <td class="small text-muted font-monospace"><?= date('d M Y', strtotime($t['txn_date'])) ?></td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($t['account_name']) ?></td>
                                        <td>
                                            <span class="badge <?= $t['type'] === 'credit' ? 'bg-success' : 'bg-danger' ?>">
                                                <?= strtoupper($t['type']) ?>
                                            </span>
                                        </td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($t['ref_module']) ?></span></td>
                                        <td>
                                            <span class="fw-bold <?= $t['type'] === 'credit' ? 'text-success' : 'text-danger' ?> fs-6">
                                                <?= $t['type'] === 'credit' ? '+' : '-' ?>₹<?= number_format($t['amount'], 2) ?>
                                            </span>
                                        </td>
                                        <td class="small text-muted"><?= htmlspecialchars($t['description'] ?: '-') ?></td>
                                        <td class="small text-muted"><?= htmlspecialchars($t['user_name'] ?? 'System') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 3. CASHIER SHIFTS & LOGS TAB -->
        <div class="tab-pane fade" id="tab-shift" role="tabpanel">
            <?php if ($activeShift): 
                $denoms = json_decode($activeShift['denominations_json'] ?? '{}', true) ?: [];
                $coinCounts = is_array($denoms['coin_denominations'] ?? null) ? $denoms['coin_denominations'] : [];
                $customCoinCounts = is_array($denoms['custom_coins'] ?? null) ? $denoms['custom_coins'] : [];
            ?>
                <!-- Active Shift Breakdown Card -->
                <div class="card border-0 shadow-sm rounded-3 mb-4 bg-white">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold text-dark">
                            <i class="bi bi-door-open-fill text-success me-2"></i> Active Shift Summary
                        </h6>
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2">LIVE OPEN SHIFT</span>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-4">
                            <div class="col-md-4 border-end">
                                <h6 class="text-uppercase text-secondary small fw-bold mb-3">Shift Metadata</h6>
                                <p class="mb-2 text-dark"><strong>Cashier:</strong> <?= htmlspecialchars($activeShift['cashier_name']) ?></p>
                                <p class="mb-2 text-dark"><strong>Opened At:</strong> <?= date('d M Y, h:i A', strtotime($activeShift['opened_at'])) ?></p>
                                <p class="mb-2 text-dark"><strong>Starting Float:</strong> <span class="font-monospace fw-bold text-primary">₹<?= number_format($activeShift['starting_float'], 2) ?></span></p>
                                <p class="mb-0 text-muted small"><strong>Notes:</strong> <?= htmlspecialchars($activeShift['opening_notes'] ?: 'None') ?></p>
                            </div>
                            <div class="col-md-8">
                                <h6 class="text-uppercase text-secondary small fw-bold mb-3">Starting Denominations Breakdown</h6>
                                <div class="row g-2">
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹500</small><strong><?= (int)($denoms['500'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['500'] ?? 0) * 500 ?>)</small></div></div>
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹200</small><strong><?= (int)($denoms['200'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['200'] ?? 0) * 200 ?>)</small></div></div>
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹100</small><strong><?= (int)($denoms['100'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['100'] ?? 0) * 100 ?>)</small></div></div>
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹50</small><strong><?= (int)($denoms['50'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['50'] ?? 0) * 50 ?>)</small></div></div>
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹20</small><strong><?= (int)($denoms['20'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['20'] ?? 0) * 20 ?>)</small></div></div>
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹10</small><strong><?= (int)($denoms['10'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['10'] ?? 0) * 10 ?>)</small></div></div>
                                    <div class="col-3"><div class="border rounded p-2 text-center bg-light"><small class="text-muted d-block">₹5</small><strong><?= (int)($denoms['5'] ?? 0) ?></strong> <small class="text-muted">(₹<?= (int)($denoms['5'] ?? 0) * 5 ?>)</small></div></div>
                                </div>
                                <h6 class="text-uppercase text-secondary small fw-bold mt-4 mb-3">Starting Coin Count</h6>
                                <div class="row g-2">
                                    <?php foreach ($fixedCoinDenominations as $coinValue): ?>
                                        <?php $coinCount = (int)($coinCounts[(string)$coinValue] ?? 0); ?>
                                        <div class="col-4 col-lg-2">
                                            <div class="border rounded p-2 text-center bg-light">
                                                <small class="text-muted d-block">₹<?= $coinValue ?> coin</small>
                                                <strong><?= $coinCount ?></strong>
                                                <small class="text-muted">(₹<?= number_format($coinCount * $coinValue, 2) ?>)</small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php foreach ($customCoinCounts as $customCoin): ?>
                                        <?php
                                            $customValue = (float)($customCoin['denomination'] ?? 0);
                                            $customCount = (int)($customCoin['count'] ?? 0);
                                        ?>
                                        <div class="col-4 col-lg-2">
                                            <div class="border rounded p-2 text-center bg-light">
                                                <small class="text-muted d-block">₹<?= htmlspecialchars($formatCashDenomination($customValue)) ?> coin</small>
                                                <strong><?= $customCount ?></strong>
                                                <small class="text-muted">(₹<?= number_format($customCount * $customValue, 2) ?>)</small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if ((float)($denoms['coins'] ?? 0) > 0): ?>
                                        <div class="col-4 col-lg-2">
                                            <div class="border rounded p-2 text-center bg-light">
                                                <small class="text-muted d-block">Legacy coin amount</small>
                                                <strong>₹<?= number_format((float)$denoms['coins'], 2) ?></strong>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Shift History Table -->
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-clock-history me-2 text-primary"></i> Shift Register Audit History</h6>
                    <span class="badge bg-light text-dark border"><?= count($shiftsHistory) ?> Shifts Logged</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0 table-custom cashflow-compact-table">
                        <thead>
                            <tr>
                                <th>Cashier</th>
                                <th>Opened At</th>
                                <th>Closed At</th>
                                <th class="text-end">Last Close Amount (₹)</th>
                                <th class="text-end">Starting Float (₹)</th>
                                <th class="text-end">Closing Float (₹)</th>
                                <th class="text-end">Close / Open Diff (₹)</th>
                                <th class="text-end">Variance (₹)</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($shiftsHistory)): ?>
                                <tr><td colspan="10" class="text-center py-4 text-muted">No cashier shift records logged yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($shiftsHistory as $sh): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sh['cashier_name']) ?></td>
                                        <td class="small text-muted font-monospace"><?= date('d M Y, h:i A', strtotime($sh['opened_at'])) ?></td>
                                        <td class="small text-muted font-monospace">
                                            <?= $sh['closed_at'] ? date('d M Y, h:i A', strtotime($sh['closed_at'])) : '<span class="badge bg-success">In Progress</span>' ?>
                                        </td>
                                        <td class="text-end font-monospace">
                                            <?= $sh['last_close_amount'] !== null ? '₹' . number_format($sh['last_close_amount'], 2) : '-' ?>
                                        </td>
                                        <td class="text-end font-monospace">₹<?= number_format($sh['starting_float'], 2) ?></td>
                                        <td class="text-end font-monospace">
                                            <?= $sh['closing_float'] !== null ? '₹' . number_format($sh['closing_float'], 2) : '-' ?>
                                        </td>
                                        <td class="text-end font-monospace">
                                            <?php if ($sh['last_close_amount'] !== null): ?>
                                                <?php $closeOpenDiff = round((float)$sh['starting_float'] - (float)$sh['last_close_amount'], 2); ?>
                                                <?php if (abs($closeOpenDiff) < 0.01): ?>
                                                    <span class="text-success fw-bold">₹0.00 (Match)</span>
                                                <?php elseif ($closeOpenDiff > 0): ?>
                                                    <span class="text-primary fw-bold">+₹<?= number_format($closeOpenDiff, 2) ?></span>
                                                <?php else: ?>
                                                    <span class="text-danger fw-bold">-₹<?= number_format(abs($closeOpenDiff), 2) ?></span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end font-monospace">
                                            <?php if ($sh['variance'] !== null): ?>
                                                <?php if ((float)$sh['variance'] == 0): ?>
                                                    <span class="text-success fw-bold">₹0.00 (Match)</span>
                                                <?php elseif ((float)$sh['variance'] > 0): ?>
                                                    <span class="text-primary fw-bold">+₹<?= number_format($sh['variance'], 2) ?></span>
                                                <?php else: ?>
                                                    <span class="text-danger fw-bold">-₹<?= number_format(abs($sh['variance']), 2) ?></span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($sh['status'] === 'open'): ?>
                                                <span class="badge bg-success">OPEN</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">CLOSED</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-outline-info cf-action-btn" title="View Shift Log"
                                                onclick="showShiftHistoryLog(<?= (int)$sh['id'] ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <?php if (\App\Core\Auth::can('cash_flow', 'edit')): ?>
                                            <button type="button" class="btn btn-outline-primary cf-action-btn" title="Edit Shift Amounts"
                                                onclick="openEditShiftHistory(<?= (int)$sh['id'] ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <?php endif; ?>
                                            <?php if (\App\Core\Auth::can('cash_flow', 'delete')): ?>
                                            <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/delete') ?>" method="POST" class="d-inline"
                                                onsubmit="return confirm('Delete shift <?= htmlspecialchars($sh['shift_no']) ?> and reverse any linked shift ledger adjustments?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                                <input type="hidden" name="id" value="<?= (int)$sh['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger cf-action-btn" title="Delete Shift">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalViewLedgerTransaction" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" id="ledgerViewModalDialog">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-eye text-info me-2"></i>Cash Flow Record Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0">
                    <dt class="col-4 col-sm-3">Date</dt><dd class="col-8 col-sm-9" id="ledgerViewDate"></dd>
                    <dt class="col-4 col-sm-3">Flow Stream</dt><dd class="col-8 col-sm-9" id="ledgerViewModule"></dd>
                    <dt class="col-4 col-sm-3">Account</dt><dd class="col-8 col-sm-9" id="ledgerViewAccount"></dd>
                    <dt class="col-4 col-sm-3">Type</dt><dd class="col-8 col-sm-9" id="ledgerViewType"></dd>
                    <dt class="col-4 col-sm-3">Amount</dt><dd class="col-8 col-sm-9 fw-bold" id="ledgerViewAmount"></dd>
                    <dt class="col-4 col-sm-3">Description</dt><dd class="col-8 col-sm-9" id="ledgerViewDescription"></dd>
                </dl>

                <div id="ledgerShiftLogSection" class="d-none mt-3 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-clock-history text-primary me-1"></i> Full Shift Log (<span id="ledgerShiftNo">-</span>)</h6>
                        <span class="badge" id="ledgerShiftStatusBadge">-</span>
                    </div>
                    <div class="row g-2 mb-3 small bg-light p-2 rounded-3 border mx-0">
                        <div class="col-6 col-md-4"><span class="text-muted">Cashier:</span> <strong id="ledgerShiftCashier">-</strong></div>
                        <div class="col-6 col-md-4"><span class="text-muted">Opened:</span> <strong id="ledgerShiftOpened">-</strong></div>
                        <div class="col-6 col-md-4"><span class="text-muted">Closed:</span> <strong id="ledgerShiftClosed">-</strong></div>
                        <div class="col-6 col-md-4"><span class="text-muted">Starting Float:</span> <strong id="ledgerShiftStartFloat">-</strong></div>
                        <div class="col-6 col-md-4"><span class="text-muted">Closing Float:</span> <strong id="ledgerShiftCloseFloat">-</strong></div>
                        <div class="col-6 col-md-4"><span class="text-muted">Variance:</span> <strong id="ledgerShiftVariance">-</strong></div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-md-6">
                            <div class="border rounded-3 p-2 bg-white h-100">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold small text-uppercase text-success"><i class="bi bi-cash-stack me-1"></i>Opening Denominations</span>
                                    <span class="small fw-bold text-dark" id="ledgerShiftOpenDenomsTotal">₹0.00</span>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-borderless align-middle mb-0 small">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Note / Coin</th>
                                                <th class="text-center">Count</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody id="ledgerShiftOpenDenomsBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="border rounded-3 p-2 bg-white h-100">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold small text-uppercase text-primary"><i class="bi bi-cash-coin me-1"></i>Closing Denominations</span>
                                    <span class="small fw-bold text-dark" id="ledgerShiftCloseDenomsTotal">₹0.00</span>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-borderless align-middle mb-0 small">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Note / Coin</th>
                                                <th class="text-center">Count</th>
                                                <th class="text-end">Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody id="ledgerShiftCloseDenomsBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <h6 class="fw-bold small text-uppercase text-secondary mb-2">Shift Transactions &amp; Bills</h6>
                    <div class="table-responsive" style="max-height: 260px; overflow-y: auto;">
                        <table class="table table-sm table-bordered align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Time</th>
                                    <th>Stream</th>
                                    <th>Account</th>
                                    <th>Particulars / Bill #</th>
                                    <th class="text-end text-success">Inflow (+)</th>
                                    <th class="text-end text-danger">Outflow (-)</th>
                                </tr>
                            </thead>
                            <tbody id="ledgerShiftTxBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <?php if (\App\Core\Auth::can('cash_flow', 'edit')): ?>
                <button type="button" class="btn btn-outline-primary d-none" id="ledgerViewEditBtn">
                    <i class="bi bi-pencil me-1"></i>Edit Date / Amount
                </button>
                <?php endif; ?>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditLedgerTransaction" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/ledger/update') ?>" method="POST" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="ledgerEditId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil text-primary me-2"></i>Edit Cash Flow Record</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Date</label>
                    <input type="date" class="form-control" name="txn_date" id="ledgerEditDate" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Amount</label>
                    <input type="number" class="form-control" name="amount" id="ledgerEditAmount" min="0.01" step="0.01" required>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold">Description</label>
                    <textarea class="form-control" name="description" id="ledgerEditDescription" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditShiftHistory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/update') ?>" method="POST" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="editShiftHistoryId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil text-primary me-2"></i>Edit Shift Amounts (<span id="editShiftHistoryNo">-</span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Starting Float (₹) *</label>
                        <input type="number" step="0.01" min="0" name="starting_float" id="editShiftStartingFloat" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Closing Float (₹)</label>
                        <input type="number" step="0.01" min="0" name="closing_float" id="editShiftClosingFloat" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Variance (₹) *</label>
                    <input type="number" step="0.01" name="variance" id="editShiftVariance" class="form-control" required>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold small">Variance Reason</label>
                    <textarea name="variance_reason" id="editShiftVarianceReason" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Shift Amounts</button>
            </div>
        </form>
    </div>
</div>

<script>
window.CASH_FLOW_SHIFT_DETAILS = <?= json_encode($shiftDetailsMap ?? (object)[], JSON_FORCE_OBJECT | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function formatInrAmount(val) {
    return '₹' + Number(val || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function escapeHtmlSafe(str) {
    return String(str ?? '').replace(/[&<>"']/g, function(c) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function showLedgerTransaction(row) {
    if (!row) return;
    const dlg = document.getElementById('ledgerViewModalDialog');
    if (dlg) dlg.classList.remove('modal-lg');

    document.getElementById('ledgerViewDate').textContent = row.txn_date ? new Date(row.txn_date + 'T00:00:00').toLocaleDateString() : '-';
    document.getElementById('ledgerViewModule').textContent = row.ref_module || '-';
    document.getElementById('ledgerViewAccount').textContent = row.account_name || '-';
    document.getElementById('ledgerViewType').textContent = (row.type || '').toUpperCase();
    document.getElementById('ledgerViewAmount').textContent = formatInrAmount(row.amount);
    document.getElementById('ledgerViewDescription').textContent = row.description || '-';

    const shiftSection = document.getElementById('ledgerShiftLogSection');
    if (shiftSection) shiftSection.classList.add('d-none');

    const editBtn = document.getElementById('ledgerViewEditBtn');
    if (editBtn) {
        editBtn.classList.add('d-none');
        editBtn.onclick = null;
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalViewLedgerTransaction')).show();
}

function showShiftHistoryLog(shiftId) {
    const shiftDetails = window.CASH_FLOW_SHIFT_DETAILS ? window.CASH_FLOW_SHIFT_DETAILS[String(shiftId)] : null;
    if (!shiftDetails) return;

    const dlg = document.getElementById('ledgerViewModalDialog');
    if (dlg) dlg.classList.add('modal-lg');

    document.getElementById('ledgerViewDate').textContent = shiftDetails.opened_at || '-';
    document.getElementById('ledgerViewModule').textContent = 'Shift Register (' + (shiftDetails.shift_no || ('#' + shiftDetails.id)) + ')';
    document.getElementById('ledgerViewAccount').textContent = 'Main Cash Drawer';
    document.getElementById('ledgerViewType').textContent = (shiftDetails.status || '').toUpperCase();
    document.getElementById('ledgerViewAmount').textContent = shiftDetails.closing_float !== null
        ? formatInrAmount(shiftDetails.closing_float)
        : formatInrAmount(shiftDetails.starting_float);
    document.getElementById('ledgerViewDescription').textContent = shiftDetails.closing_notes || shiftDetails.opening_notes || '-';

    const shiftSection = document.getElementById('ledgerShiftLogSection');
    if (shiftSection) {
        shiftSection.classList.remove('d-none');
        document.getElementById('ledgerShiftNo').textContent = shiftDetails.shift_no || ('#' + shiftDetails.id);
        const statusBadge = document.getElementById('ledgerShiftStatusBadge');
        const isOpen = (shiftDetails.status || '') === 'open';
        statusBadge.textContent = isOpen ? 'OPEN' : 'CLOSED';
        statusBadge.className = 'badge ' + (isOpen ? 'bg-success' : 'bg-secondary');

        document.getElementById('ledgerShiftCashier').textContent = shiftDetails.cashier_name || '-';
        document.getElementById('ledgerShiftOpened').textContent = shiftDetails.opened_at || '-';
        document.getElementById('ledgerShiftClosed').textContent = shiftDetails.closed_at || 'Still Open';
        document.getElementById('ledgerShiftStartFloat').textContent = formatInrAmount(shiftDetails.starting_float);
        document.getElementById('ledgerShiftCloseFloat').textContent = shiftDetails.closing_float !== null ? formatInrAmount(shiftDetails.closing_float) : '-';

        const v = Number(shiftDetails.variance || 0);
        const varText = Math.abs(v) < 0.01 ? '₹0.00 (Match)' : ((v > 0 ? '+₹' : '-₹') + Math.abs(v).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
        document.getElementById('ledgerShiftVariance').textContent = varText + (shiftDetails.variance_reason ? ' — ' + shiftDetails.variance_reason : '');

        function renderShiftDenoms(tbodyId, totalId, rawList, emptyText) {
            const dBody = document.getElementById(tbodyId);
            const dTotal = document.getElementById(totalId);
            if (!dBody || !dTotal) return;
            const list = Array.isArray(rawList) ? rawList : (rawList && typeof rawList === 'object' ? Object.values(rawList) : []);
            if (list.length === 0) {
                dBody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-2">' + escapeHtmlSafe(emptyText) + '</td></tr>';
                dTotal.textContent = '₹0.00';
                return;
            }
            let sum = 0;
            dBody.innerHTML = list.map(function(d) {
                const amt = Number(d.amount || 0);
                sum += amt;
                const kind = String(d.kind || 'NOTE').toUpperCase();
                const labelText = kind === 'COINS_LUMP'
                    ? 'Loose Coins'
                    : ('₹' + escapeHtmlSafe(d.label || d.value) + (kind === 'COIN' ? ' Coin' : ''));
                const qtyText = kind === 'COINS_LUMP' ? '-' : ('× ' + Number(d.qty || 0));
                return '<tr class="border-top">'
                    + '<td class="fw-semibold">' + labelText + '</td>'
                    + '<td class="text-center text-muted">' + qtyText + '</td>'
                    + '<td class="text-end fw-semibold">' + formatInrAmount(amt) + '</td>'
                    + '</tr>';
            }).join('');
            dTotal.textContent = formatInrAmount(sum);
        }

        renderShiftDenoms('ledgerShiftOpenDenomsBody', 'ledgerShiftOpenDenomsTotal', shiftDetails.opening_denominations, 'No opening denominations recorded.');
        renderShiftDenoms('ledgerShiftCloseDenomsBody', 'ledgerShiftCloseDenomsTotal', shiftDetails.closing_denominations, isOpen ? 'Shift is still open.' : 'No closing denominations recorded.');

        const tbody = document.getElementById('ledgerShiftTxBody');
        const rawTxns = shiftDetails.transactions;
        const txns = Array.isArray(rawTxns) ? rawTxns : (rawTxns && typeof rawTxns === 'object' ? Object.values(rawTxns) : []);
        if (txns.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-2">No transactions recorded during this shift.</td></tr>';
        } else {
            tbody.innerHTML = txns.map(function(tx) {
                const isCredit = (tx.type || '').toLowerCase() === 'credit';
                const particulars = tx.invoice_no
                    ? (escapeHtmlSafe(tx.invoice_no) + (tx.description ? ' — ' + escapeHtmlSafe(tx.description) : ''))
                    : escapeHtmlSafe(tx.description || '-');
                return '<tr>'
                    + '<td class="text-nowrap">' + escapeHtmlSafe(tx.created_at || tx.txn_date || '-') + '</td>'
                    + '<td><span class="badge bg-light text-dark border">' + escapeHtmlSafe(tx.ref_module || '-') + '</span></td>'
                    + '<td>' + escapeHtmlSafe(tx.account_name || '-') + '</td>'
                    + '<td>' + particulars + '</td>'
                    + '<td class="text-end text-success fw-semibold">' + (isCredit ? '+' + formatInrAmount(tx.amount) : '-') + '</td>'
                    + '<td class="text-end text-danger fw-semibold">' + (!isCredit ? '-' + formatInrAmount(tx.amount) : '-') + '</td>'
                    + '</tr>';
            }).join('');
        }
    }

    const editBtn = document.getElementById('ledgerViewEditBtn');
    if (editBtn) {
        editBtn.classList.remove('d-none');
        editBtn.onclick = function() {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalViewLedgerTransaction')).hide();
            openEditShiftHistory(shiftId);
        };
    }

    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalViewLedgerTransaction')).show();
}

function openEditShiftHistory(shiftId) {
    const shiftDetails = window.CASH_FLOW_SHIFT_DETAILS ? window.CASH_FLOW_SHIFT_DETAILS[String(shiftId)] : null;
    if (!shiftDetails) return;

    document.getElementById('editShiftHistoryId').value = shiftDetails.id || '';
    document.getElementById('editShiftHistoryNo').textContent = shiftDetails.shift_no || ('#' + shiftDetails.id);
    document.getElementById('editShiftStartingFloat').value = Number(shiftDetails.starting_float || 0).toFixed(2);
    const closeInput = document.getElementById('editShiftClosingFloat');
    if (shiftDetails.status === 'open' && shiftDetails.closing_float === null) {
        closeInput.value = '';
        closeInput.disabled = true;
    } else {
        closeInput.disabled = false;
        closeInput.value = Number(shiftDetails.closing_float || 0).toFixed(2);
    }
    document.getElementById('editShiftVariance').value = Number(shiftDetails.variance || 0).toFixed(2);
    document.getElementById('editShiftVarianceReason').value = shiftDetails.variance_reason || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditShiftHistory')).show();
}

function openEditLedgerTransaction(row) {
    if (!row) return;
    document.getElementById('ledgerEditId').value = row.id || '';
    document.getElementById('ledgerEditDate').value = row.txn_date || '';
    document.getElementById('ledgerEditAmount').value = row.amount || '';
    document.getElementById('ledgerEditDescription').value = row.description || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalEditLedgerTransaction')).show();
}
</script>

<?php if (!empty($canRecordExpenses) || !empty($canManageExpenseLedger)): ?>
<?php
$expenseModalData = $expenseViewData;
$expenseModalData['csrfToken'] = $csrfToken;
$expenseModalData['expenseEmbedded'] = true;
$expenseModalData['expenseRecordOnly'] = true;
(static function (array $viewData): void {
    extract($viewData, EXTR_SKIP);
    require __DIR__ . '/expense.php';
})($expenseModalData);
?>
<?php endif; ?>

<!-- ======================================================== -->
<!-- MODAL: OPEN CASHIER SHIFT REGISTER (IDENTICAL TO IMAGE 2)  -->
<!-- ======================================================== -->
<div class="modal fade" id="modalOpenShift" tabindex="-1" aria-labelledby="modalOpenShiftLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 680px;">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/open') ?>" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="is_float_modified" id="is_float_modified" value="0">

            <!-- Modal Header -->
            <div class="modal-header border-0 pb-0 pt-4 px-4 align-items-start">
                <div class="d-flex align-items-center gap-3">
                    <div style="width: 46px; height: 46px; background: #e0f2fe; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #0284c7; font-size: 1.45rem; flex-shrink: 0;">
                        <i class="bi bi-door-open"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="modalOpenShiftLabel" style="font-size: 1.18rem; letter-spacing: -0.01em;">Open Cashier Shift Register</h5>
                        <p class="text-muted mb-0" style="font-size: 0.84rem;">Count and verify starting cash float before opening till drawer.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" style="font-size: 0.85rem;"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body px-4 py-3">
                <?php if ($isSuperAdmin && empty($selectedCid) && empty($currentConcern)): ?>
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark mb-1" style="font-size: 0.84rem;">
                            <i class="bi bi-building text-primary me-1"></i> Business Concern <span class="text-danger">*</span>
                        </label>
                        <select name="concern_id" id="modal_concern_id" class="form-select" required style="border-radius: 10px; border-color: #cbd5e1; padding: 0.6rem 0.85rem; font-size: 0.92rem;">
                            <?php foreach ($allConcerns as $con): ?>
                                <option value="<?= $con['id'] ?>" <?= ((int)$con['id'] === $denominationConcernId ? 'selected' : '') ?>>
                                    <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" style="font-size: 0.77rem;">Operating register will open under this business concern.</small>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="concern_id" value="<?= (int)($selectedCid ?: ($currentConcern['id'] ?? 1)) ?>">
                <?php endif; ?>

                <!-- Info Alert Banner -->
                <div class="border rounded-4 p-3 mb-3 d-flex align-items-center gap-3" style="background: #ffffff; border-color: #e2e8f0 !important;">
                    <div style="width: 36px; height: 36px; border: 1.5px solid var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--primary); font-weight: bold; font-size: 1.15rem; flex-shrink: 0;">
                        <i class="bi bi-info-lg"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark" style="font-size: 0.88rem;">Initial Register Shift Setup</div>
                        <div class="text-muted" id="openShiftPrevInfo" style="font-size: 0.81rem;">
                            Current available petty cash: <strong>₹<?= number_format($defaultStartingFloat, 2) ?></strong>. Starting cash float is locked to this amount.
                        </div>
                    </div>
                </div>

                <!-- Cashier & Remarks Inputs (2 Columns) -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark mb-1" style="font-size: 0.84rem;">
                            <i class="bi bi-person-badge text-primary me-1"></i> Cashier Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" name="cashier_name" class="form-control bg-light" value="<?= htmlspecialchars($currentCashierName) ?>" readonly required style="border-radius: 10px; border-color: #cbd5e1; padding: 0.6rem 0.85rem; font-size: 0.92rem;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-dark mb-1" style="font-size: 0.84rem;">
                            <i class="bi bi-card-text text-primary me-1"></i> Opening Notes / Shift Remarks
                        </label>
                        <input type="text" name="opening_notes" class="form-control" placeholder="e.g. Morning Shift - Counter 1" style="border-radius: 10px; border-color: #cbd5e1; padding: 0.6rem 0.85rem; font-size: 0.92rem;">
                    </div>
                </div>

                <!-- Starting Float & Match Status Grouped Card -->
                <div class="border rounded-4 p-3 mb-3 bg-white" style="border-color: #e2e8f0 !important;">
                    <div class="row align-items-center g-3">
                        <!-- Left Column: Starting Cash Float -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark mb-0" style="font-size: 0.84rem;">
                                <i class="bi bi-cash-stack text-success me-1"></i> Total Starting Cash Float (₹) <span class="text-danger">*</span>
                            </label>
                            <div class="text-muted mb-2" style="font-size: 0.77rem;">Current available petty cash in drawer.</div>
                            
                            <div class="d-flex align-items-stretch" style="border: 1px solid #cbd5e1; border-radius: 10px; overflow: hidden; background: #f8fafc;">
                                <div style="padding: 0.55rem 0.95rem; font-weight: 700; font-size: 1.25rem; color: #1e293b; background: #f8fafc; border-right: 1px solid #e2e8f0; display: flex; align-items: center;">
                                    ₹
                                </div>
                                <input type="number" step="0.01" min="0" name="starting_float" id="starting_float" 
                                       class="form-control form-control-lg border-0 shadow-none px-2 fw-bold bg-light" 
                                       value="<?= number_format($defaultStartingFloat, 2, '.', '') ?>" 
                                       style="font-size: 1.45rem; color: #4338ca; border-radius: 0; cursor: not-allowed;" readonly required>
                                <span class="d-flex align-items-center gap-1 border-start px-3" style="background: #f8fafc; font-size: 0.82rem; font-weight: 600; color: #475569; white-space: nowrap;">
                                    <i class="bi bi-lock-fill"></i> <span>Locked</span>
                                </span>
                            </div>
                        </div>

                        <!-- Right Column: Match Status & Variance -->
                        <div class="col-md-6 ps-md-3">
                            <div class="fw-bold text-dark mb-0" style="font-size: 0.84rem;">Float Match Status & Variance</div>
                            <div class="text-muted mb-2" style="font-size: 0.77rem;">Denomination count vs starting float</div>
                            
                            <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border bg-white" id="matchStatusBox" style="border-color: #e2e8f0 !important; min-height: 48px;">
                                <div class="fw-bold text-success d-flex align-items-center gap-1" id="matchText" style="font-size: 0.88rem;">
                                    <i class="bi bi-check-circle-fill"></i> <span>₹0.00 (Exact Match)</span>
                                </div>
                                <span class="badge rounded-pill px-3 py-1 fw-bold" id="matchBadge" style="background: #dcfce7; color: #15803d; font-size: 0.75rem;">
                                    Matched
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Mismatch / Variance Reason Input Box (Appears automatically when variance != 0) -->
                <div id="mismatchReasonRow" class="d-none mb-3 p-3 rounded-4" style="background: #fff1f2; border: 1.5px dashed #f43f5e;">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label class="form-label fw-bold text-danger mb-0 d-flex align-items-center gap-2" style="font-size: 0.86rem;">
                            <i class="bi bi-exclamation-triangle-fill"></i> Float Mismatch Reason <span class="text-danger">*</span>
                        </label>
                        <span class="badge rounded-pill bg-danger text-white px-2 py-1" style="font-size: 0.7rem;">Required on Mismatch</span>
                    </div>
                    <div class="text-muted mb-2" style="font-size: 0.78rem;">
                        The starting cash float (₹<span id="label_starting_float" class="fw-bold">0.00</span>) does not match the physical denomination count (₹<span id="label_denom_total" class="fw-bold">0.00</span>). Please state the reason for this variance:
                    </div>
                    <textarea name="variance_reason" id="variance_reason" class="form-control" rows="2" 
                              placeholder="e.g. Additional ₹1,000 kept in till drawer for customer morning change / Previous day recount discrepancy..." 
                              style="border-radius: 10px; border-color: #fca5a5; font-size: 0.88rem;"></textarea>
                    <div id="variance_reason_error" class="text-danger small mt-1 d-none fw-semibold">
                        <i class="bi bi-x-circle me-1"></i> Please specify the reason for the cash float mismatch before starting the shift.
                    </div>
                </div>

                <!-- Starting Denominations Count (Optional) -->
                <div class="border rounded-4 p-3 bg-white" style="border-color: #e2e8f0 !important;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <label class="form-label fw-bold text-dark mb-0" style="font-size: 0.84rem;">
                            <i class="bi bi-calculator text-primary me-1"></i> Starting Denominations Count (Optional)
                        </label>
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($canManageCoinDenominations): ?>
                                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalManageCoinDenominations">
                                    <i class="bi bi-gear me-1"></i>Manage coin values
                                </button>
                            <?php endif; ?>
                            <span class="badge border font-monospace fw-bold px-3 py-2" id="denomTotalBadge" style="background: #f1f5f9; color: #475569; font-size: 0.78rem; border-radius: 8px;">
                                Denom Total: ₹0.00
                            </span>
                        </div>
                    </div>

                    <div class="small text-uppercase text-secondary fw-bold mb-2">Banknotes</div>
                    <div class="row g-2">
                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹500
                                </div>
                                <input type="number" min="0" step="1" name="denom_500" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="500" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹200
                                </div>
                                <input type="number" min="0" step="1" name="denom_200" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="200" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹100
                                </div>
                                <input type="number" min="0" step="1" name="denom_100" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="100" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹50
                                </div>
                                <input type="number" min="0" step="1" name="denom_50" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="50" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹20
                                </div>
                                <input type="number" min="0" step="1" name="denom_20" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="20" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹10
                                </div>
                                <input type="number" min="0" step="1" name="denom_10" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="10" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div style="padding: 0.45rem 0.65rem; background: #f8fafc; font-size: 0.82rem; font-weight: 700; color: #1e293b; border-right: 1px solid #cbd5e1; min-width: 58px; text-align: center;">
                                    ₹5
                                </div>
                                <input type="number" min="0" step="1" name="denom_5" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="5" style="padding: 0.45rem 0.5rem; font-size: 0.92rem;">
                            </div>
                        </div>

                    </div>
                    <div class="small text-uppercase text-secondary fw-bold mt-3 mb-2">Coins</div>
                    <div class="row g-2">
                        <?php foreach ($fixedCoinDenominations as $coinValue): ?>
                            <div class="col-6 col-md-3">
                                <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                    <div class="bg-light fw-bold text-center border-end px-2 py-2 small" style="min-width: 76px;">₹<?= $coinValue ?> coin</div>
                                    <input type="number" min="0" step="1" name="denom_coin_<?= $coinValue ?>" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="<?= $coinValue ?>" aria-label="Count of ₹<?= $coinValue ?> coins">
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($coinDenominations as $coinDenomination): ?>
                            <div class="col-6 col-md-3">
                                <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                    <div class="bg-light fw-bold text-center border-end px-2 py-2 small" style="min-width: 76px;">₹<?= htmlspecialchars($formatCashDenomination($coinDenomination['denomination_value'])) ?> coin</div>
                                    <input type="number" min="0" step="1" name="denom_custom_coin_count[<?= (int)$coinDenomination['id'] ?>]" class="form-control border-0 shadow-none text-center denom-input fw-semibold" value="0" data-value="<?= htmlspecialchars((string)$coinDenomination['denomination_value'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Count of custom ₹<?= htmlspecialchars($formatCashDenomination($coinDenomination['denomination_value'])) ?> coins">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Modal Footer (Right-aligned Cancel & Start Shift Register) -->
            <div class="modal-footer border-0 px-4 pb-4 pt-1 d-flex justify-content-end align-items-center gap-2">
                <button type="button" class="btn px-4 py-2" data-bs-dismiss="modal" style="background: #475569; color: #ffffff; border-radius: 9999px; font-weight: 600; font-size: 0.88rem; border: none;">
                    Cancel
                </button>
                <button type="submit" class="btn text-white px-4 py-2 d-inline-flex align-items-center gap-2" style="background: var(--primary); border-radius: 9999px; font-weight: 600; font-size: 0.88rem; border: none; box-shadow: 0 4px 6px -1px rgba(var(--primary-rgb), 0.3);">
                    <i class="bi bi-check2-circle"></i> Start Shift Register
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: CLOSE CASHIER SHIFT REGISTER                        -->
<!-- ======================================================== -->
<?php if ($activeShift): ?>
<?php if (\App\Core\Auth::can('cash_flow', 'add')): ?>
<div class="modal fade" id="modalCashTopUp" tabindex="-1" aria-labelledby="modalCashTopUpLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/top-up') ?>" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="concern_id" value="<?= (int)$activeShift['concern_id'] ?>">

            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-dark" id="modalCashTopUpLabel">
                    <i class="bi bi-plus-circle text-success me-1"></i> Cash Injection / Float Top-Up
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <div class="mb-3">
                    <label class="form-label small fw-bold">Top-Up Amount (₹) *</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light fw-bold">₹</span>
                        <input type="number" name="amount" class="form-control form-control-lg fw-bold" min="0.01" step="0.01" placeholder="0.00" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Source / Provided By *</label>
                    <input type="text" name="source" class="form-control" value="Store Owner" maxlength="150" required>
                </div>
                <div>
                    <label class="form-label small fw-bold">Reason / Description</label>
                    <input type="text" name="reason" class="form-control" maxlength="500" placeholder="e.g. Added change float for busy weekend">
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal" style="border-radius: 9999px;">Cancel</button>
                <button type="submit" class="btn btn-success px-4 fw-semibold" style="border-radius: 9999px;">
                    <i class="bi bi-check-circle me-1"></i> Add Cash to Drawer
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<div class="modal fade" id="modalCloseShift" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 680px;">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/close') ?>" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="concern_id" value="<?= (int)($activeShift ? $activeShift['concern_id'] : ($selectedCid ?: ($currentConcern['id'] ?? 1))) ?>">

            <div class="modal-header border-0 pb-0 pt-4 px-4 align-items-start">
                <div class="d-flex align-items-center gap-3">
                    <div style="width: 44px; height: 44px; background: #fee2e2; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #dc2626; font-size: 1.3rem;">
                        <i class="bi bi-lock-fill"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Close Cashier Shift Register</h5>
                        <p class="text-muted small mb-0">Count physical cash in drawer and reconcile with system float.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 py-3">
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary small">Starting Float:</span>
                        <span class="fw-bold text-dark font-monospace">₹<?= number_format($activeShift['starting_float'], 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary small">Shift Cash Inflows:</span>
                        <span class="fw-bold text-success font-monospace">+₹<?= number_format($shiftInflows, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary small">Shift Cash Outflows:</span>
                        <span class="fw-bold text-danger font-monospace">-₹<?= number_format($shiftOutflows, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-secondary small">Current Available Petty Cash:</span>
                        <span class="fw-bold text-dark font-monospace">₹<?= number_format($pettyCashAvailable, 2) ?></span>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark">Expected Closing Cash:</span>
                        <span class="fw-bold text-primary font-monospace fs-5">₹<?= number_format($pettyCashAvailable, 2) ?></span>
                    </div>
                </div>

                <div class="border rounded-4 p-3 mb-3 bg-white" style="border-color: #e2e8f0 !important;">
                    <div class="row align-items-center g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark mb-1 small">Physical Counted Cash in Drawer (₹) *</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold">₹</span>
                                <input type="number" step="0.01" min="0" name="closing_float" id="closing_float" class="form-control form-control-lg fw-bold text-dark bg-light" value="<?= number_format($pettyCashAvailable, 2, '.', '') ?>" data-expected-float="<?= number_format($pettyCashAvailable, 2, '.', '') ?>" style="cursor: not-allowed;" readonly required>
                                <span class="input-group-text bg-light text-secondary fw-semibold small"><i class="bi bi-lock-fill me-1"></i>Locked</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="fw-bold text-dark mb-1 small">Closing Float Match Status &amp; Variance</div>
                            <div class="text-muted mb-2" style="font-size: 0.77rem;">Physical cash count compared with expected till cash</div>
                            <div class="d-flex align-items-center justify-content-between p-2 rounded-3 border bg-white" id="closeMatchStatusBox" style="border-color: #e2e8f0 !important; min-height: 48px;">
                                <div class="fw-bold text-success d-flex align-items-center gap-1" id="closeMatchText" style="font-size: 0.88rem;">
                                    <i class="bi bi-check-circle-fill"></i> <span>₹0.00 (Exact Match)</span>
                                </div>
                                <span class="badge rounded-pill px-3 py-1 fw-bold" id="closeMatchBadge" style="background: #dcfce7; color: #15803d; font-size: 0.75rem;">Matched</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="closingMismatchReasonRow" class="d-none mb-3 p-3 rounded-4" style="background: #fff1f2; border: 1.5px dashed #f43f5e;">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <label class="form-label fw-bold text-danger mb-0 small">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i> Closing Float Mismatch Reason <span class="text-danger">*</span>
                        </label>
                        <span class="badge rounded-pill bg-danger text-white px-2 py-1" style="font-size: 0.7rem;">Required on Mismatch</span>
                    </div>
                    <div class="text-muted mb-2 small">
                        The counted denominations total (₹<span id="label_close_denom_total" class="fw-bold">0.00</span>) differs from the current available petty cash of ₹<span id="label_expected_closing_float" class="fw-bold"><?= number_format($pettyCashAvailable, 2) ?></span>. Please explain the variance.
                    </div>
                    <textarea name="closing_variance_reason" id="closing_variance_reason" class="form-control" rows="2" placeholder="Explain why the counted cash differs from the expected amount." style="border-radius: 10px; border-color: #fca5a5; font-size: 0.88rem;"></textarea>
                    <div id="closing_variance_reason_error" class="text-danger small mt-1 d-none fw-semibold">
                        <i class="bi bi-x-circle me-1"></i> Please explain the closing cash variance before closing the shift.
                    </div>
                </div>

                <div class="border rounded-4 p-3 mb-3 bg-white" style="border-color: #e2e8f0 !important;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <label class="form-label fw-bold text-dark mb-0 small">
                            <i class="bi bi-calculator text-primary me-1"></i> Closing Denominations Count (Optional)
                        </label>
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($canManageCoinDenominations): ?>
                                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalManageCoinDenominations">
                                    <i class="bi bi-gear me-1"></i>Manage coin values
                                </button>
                            <?php endif; ?>
                            <span class="badge border font-monospace fw-bold px-3 py-2" id="closeDenomTotalBadge" style="background: #f1f5f9; color: #475569; font-size: 0.78rem; border-radius: 8px;">
                                Denom Total: ₹0.00
                            </span>
                        </div>
                    </div>
                    <div class="small text-uppercase text-secondary fw-bold mb-2">Banknotes</div>
                    <div class="row g-2">
                        <?php foreach (['500', '200', '100', '50', '20', '10', '5'] as $denomination): ?>
                        <div class="col-6 col-md-3">
                            <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                <div class="bg-light fw-bold text-center border-end px-2 py-2 small" style="min-width: 58px;">₹<?= $denomination ?></div>
                                <input type="number" min="0" step="1" name="close_denom_<?= $denomination ?>" class="form-control border-0 shadow-none text-center close-denom-input" value="" placeholder="0" data-value="<?= $denomination ?>">
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="small text-uppercase text-secondary fw-bold mt-3 mb-2">Coins</div>
                    <div class="row g-2">
                        <?php foreach ($fixedCoinDenominations as $coinValue): ?>
                            <div class="col-6 col-md-3">
                                <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                    <div class="bg-light fw-bold text-center border-end px-2 py-2 small" style="min-width: 76px;">₹<?= $coinValue ?> coin</div>
                                    <input type="number" min="0" step="1" name="close_denom_coin_<?= $coinValue ?>" class="form-control border-0 shadow-none text-center close-denom-input" value="" placeholder="0" data-value="<?= $coinValue ?>" aria-label="Count of ₹<?= $coinValue ?> coins">
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($coinDenominations as $coinDenomination): ?>
                            <div class="col-6 col-md-3">
                                <div class="d-flex align-items-center border rounded-3 overflow-hidden" style="border-color: #cbd5e1 !important;">
                                    <div class="bg-light fw-bold text-center border-end px-2 py-2 small" style="min-width: 76px;">₹<?= htmlspecialchars($formatCashDenomination($coinDenomination['denomination_value'])) ?> coin</div>
                                    <input type="number" min="0" step="1" name="close_custom_coin_count[<?= (int)$coinDenomination['id'] ?>]" class="form-control border-0 shadow-none text-center close-denom-input" value="" placeholder="0" data-value="<?= htmlspecialchars((string)$coinDenomination['denomination_value'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Count of custom ₹<?= htmlspecialchars($formatCashDenomination($coinDenomination['denomination_value'])) ?> coins">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold text-dark small">Shift Handover / Closing Notes</label>
                    <textarea name="closing_notes" class="form-control" rows="2" placeholder="e.g. End of morning shift. Till balanced with counter 2 handover."></textarea>
                </div>
            </div>

            <div class="modal-footer border-0 px-4 pb-4 pt-1 d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal" style="border-radius: 9999px;">Cancel</button>
                <button type="submit" class="btn btn-danger px-4 fw-semibold" style="border-radius: 9999px;">
                    <i class="bi bi-lock me-1"></i> Confirm & Close Shift
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canManageCoinDenominations): ?>
<div class="modal fade" id="modalManageCoinDenominations" tabindex="-1" aria-labelledby="modalManageCoinDenominationsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold text-dark" id="modalManageCoinDenominationsLabel">
                        <i class="bi bi-coin text-primary me-2"></i>Manage Coin Denominations
                    </h5>
                    <p class="text-muted small mb-0">Saved values are available when counting coins in future shifts.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if (\App\Core\Auth::can('cash_flow', 'add')): ?>
                    <form action="<?= \App\Core\Controller::url('/m/cash_flow/coin-denomination/store') ?>" method="POST" class="border rounded-3 bg-light p-3 mb-3">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="concern_id" value="<?= $denominationConcernId ?>">
                        <label class="form-label fw-semibold small" for="newCoinDenomination">Add a custom coin value (₹)</label>
                        <div class="input-group">
                            <span class="input-group-text">₹</span>
                            <input type="number" id="newCoinDenomination" name="denomination_value" class="form-control" min="0.01" max="100000" step="0.01" placeholder="e.g. 50" required>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add</button>
                        </div>
                        <div class="form-text">Use a unique value between ₹0.01 and ₹100,000.00. Standard coin values are already listed.</div>
                    </form>
                <?php endif; ?>

                <div class="small text-uppercase text-secondary fw-bold mb-2">Saved custom coin values</div>
                <?php if (empty($managedCoinDenominations)): ?>
                    <div class="text-center text-muted border rounded-3 p-4 small">No custom coin values yet. Standard coin denominations remain available.</div>
                <?php else: ?>
                    <div class="d-grid gap-2">
                        <?php foreach ($managedCoinDenominations as $coinDenomination): ?>
                            <div class="d-flex align-items-center gap-2 border rounded-3 p-2">
                                <?php if (\App\Core\Auth::can('cash_flow', 'edit')): ?>
                                    <form action="<?= \App\Core\Controller::url('/m/cash_flow/coin-denomination/update') ?>" method="POST" class="d-flex align-items-center gap-2 flex-grow-1">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="concern_id" value="<?= $denominationConcernId ?>">
                                        <input type="hidden" name="id" value="<?= (int)$coinDenomination['id'] ?>">
                                        <span class="text-muted">₹</span>
                                        <input type="number" name="denomination_value" class="form-control form-control-sm" min="0.01" max="100000" step="0.01" value="<?= htmlspecialchars((string)$coinDenomination['denomination_value'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Coin value" required>
                                        <button type="submit" class="btn btn-outline-primary btn-sm" aria-label="Save coin denomination">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="fw-semibold flex-grow-1">₹<?= htmlspecialchars($formatCashDenomination($coinDenomination['denomination_value'])) ?></span>
                                <?php endif; ?>
                                <?php if (\App\Core\Auth::can('cash_flow', 'delete')): ?>
                                    <form action="<?= \App\Core\Controller::url('/m/cash_flow/coin-denomination/delete') ?>" method="POST" onsubmit="return confirm('Remove this custom coin denomination? Existing shift records will be preserved.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="concern_id" value="<?= $denominationConcernId ?>">
                                        <input type="hidden" name="id" value="<?= (int)$coinDenomination['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" aria-label="Delete coin denomination">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ======================================================== -->
<!-- MODAL: ADD CASH OR BANK ACCOUNT                           -->
<!-- ======================================================== -->
<div class="modal fade" id="modalAddAccount" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/store_account') ?>" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="concern_id" value="<?= (int)($activeShift ? $activeShift['concern_id'] : ($selectedCid ?: ($currentConcern['id'] ?? 1))) ?>">

            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-dark">Add Cash or Bank Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Account Name *</label>
                    <input type="text" name="name" class="form-control" required placeholder="e.g. Counter 1 Till Drawer or HDFC Current A/c">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Account Type *</label>
                        <select name="account_type" class="form-select" required>
                            <option value="cash">Cash Counter / Till</option>
                            <option value="petty_cash">Petty Cash</option>
                            <option value="bank">Bank Account</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Opening Balance (₹)</label>
                        <input type="number" step="0.01" name="opening_balance" class="form-control" value="0.00">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Account / Drawer Identifier (Optional)</label>
                    <input type="text" name="account_number" class="form-control" placeholder="e.g. TILL-01 or 50200012345678">
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal" style="border-radius: 9999px;">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 fw-semibold" style="border-radius: 9999px;">Create Account</button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: EDIT CASH OR BANK ACCOUNT                         -->
<!-- ======================================================== -->
<div class="modal fade" id="modalEditAccount" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/account/update') ?>" method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="edit_account_id" value="">

            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square me-1 text-primary"></i> Edit Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Account Name *</label>
                    <input type="text" name="name" id="edit_account_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Account Type *</label>
                    <select name="account_type" id="edit_account_type" class="form-select" required>
                        <option value="cash">Cash Counter / Till</option>
                        <option value="petty_cash">Petty Cash</option>
                        <option value="bank">Bank Account</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Account / Drawer Identifier</label>
                    <input type="text" name="account_number" id="edit_account_number" class="form-control">
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-1">
                <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal" style="border-radius: 9999px;">Cancel</button>
                <button type="submit" class="btn btn-primary px-4 fw-semibold" style="border-radius: 9999px;">Update Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal View Account -->
<div class="modal fade" id="modalViewAccount" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold"><i class="bi bi-eye text-info me-2"></i> Cash & Bank Account Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <span class="text-muted small">Account Name</span>
                    <span class="fw-bold fs-6 text-dark" id="view_account_name">-</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <span class="text-muted small">Account Type</span>
                    <span class="badge" id="view_account_type">-</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <span class="text-muted small">Account / Till ID</span>
                    <span class="font-monospace text-secondary" id="view_account_no">-</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <span class="text-muted small">Current Live Balance</span>
                    <span class="fw-bold fs-5" id="view_account_balance">-</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Associated Concern</span>
                    <span class="fw-semibold text-secondary" id="view_account_concern">-</span>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- INTERACTIVE JAVASCRIPT LOGIC                             -->
<!-- ======================================================== -->
<div class="modal fade" id="modalEditShiftHistory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= \App\Core\Controller::url('/m/cash_flow/shift/update') ?>" method="POST" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="editShiftHistoryId">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil text-primary me-2"></i>Edit Shift Amounts (<span id="editShiftHistoryNo">-</span>)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Starting Float (₹) *</label>
                        <input type="number" step="0.01" min="0" name="starting_float" id="editShiftStartingFloat" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold small">Closing Float (₹)</label>
                        <input type="number" step="0.01" min="0" name="closing_float" id="editShiftClosingFloat" class="form-control">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Variance (₹) *</label>
                    <input type="number" step="0.01" name="variance" id="editShiftVariance" class="form-control" required>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold small">Variance Reason</label>
                    <textarea name="variance_reason" id="editShiftVarianceReason" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Shift Amounts</button>
            </div>
        </form>
    </div>
</div>

<script>
window.CASH_FLOW_CONFIG = <?= json_encode([
    'concernLastClosedFloats' => $concernLastClosedFloats ?? (object)[],
], JSON_FORCE_OBJECT | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Core\Controller::assetUrl('/assets/js/cash-flow.js') ?>"></script>
