<?php
$billingUrl = \App\Core\Controller::url('/m/billing');
$createBillUrl = \App\Core\Controller::url('/m/billing/create');
$query = [
    'status' => $status,
    'channel' => $channel,
    'report' => $reportMode ?? 'bills',
];
foreach ([
    'q' => $search,
    'from' => $dateFrom,
    'to' => $dateTo,
    'category_id' => $categoryId > 0 ? (string)$categoryId : '',
    'hsn' => $hsn ?? '',
    'payment' => $payment,
    'gst' => $gst,
    'customer_channel' => $customerChannel ?? '',
    'staff_id' => !empty($staffId) ? (string)$staffId : '',
    'card_period' => ($cardPeriod ?? 'all') !== 'all' ? (string)$cardPeriod : '',
    'card_from' => ($cardPeriod ?? 'all') === 'custom' ? (string)($cardDateFrom ?? '') : '',
    'card_to' => ($cardPeriod ?? 'all') === 'custom' ? (string)($cardDateTo ?? '') : '',
] as $key => $value) {
    if ($value !== '' && $value !== '0') {
        $query[$key] = $value;
    }
}
$pageUrl = static function (int $pageNumber) use ($billingUrl, $query): string {
    return $billingUrl . '?' . http_build_query($query + ['page' => $pageNumber]);
};
$totalRevenue = (float)($summary['all_revenue'] ?? 0);
$paidRevenue = (float)($summary['paid_revenue'] ?? 0);
$paymentMethodLabels = [
    'cash' => 'CASH',
    'upi' => 'UPI / QR',
    'card' => 'CARD / POS',
    'split' => 'CASH + UPI',
    'bank_transfer' => 'BANK TRANSFER',
    'credit' => 'CREDIT',
];
$formatPaymentMethod = static function ($method) use ($paymentMethodLabels): string {
    $key = strtolower(trim((string)$method));
    return $paymentMethodLabels[$key] ?? strtoupper(str_replace('_', ' ', $key));
};
$canViewBill = isset($canViewBill) ? (bool)$canViewBill : \App\Core\Auth::can('billing', 'view');
$canCreateBill = isset($canCreateBill) ? (bool)$canCreateBill : \App\Core\Auth::can('billing', 'add');
$canEditBill = isset($canEditBill) ? (bool)$canEditBill : \App\Core\Auth::can('billing', 'edit');
$canDeleteBill = isset($canDeleteBill) ? (bool)$canDeleteBill : \App\Core\Auth::can('billing', 'delete');
$reportMode = $reportMode ?? 'bills';
$totalRecords = (int)($totalRecords ?? ($reportMode === 'sales' ? ($totalSales ?? 0) : ($totalInvoices ?? 0)));
?>

<style>
.billing-table-format {
    border-collapse: collapse;
    font-size: 0.84rem;
}
.billing-table-format thead th {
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
.billing-table-format tbody td {
    padding: 0.55rem 0.75rem;
    border-color: #e2e8f0 !important;
    vertical-align: middle;
    white-space: nowrap;
}
.billing-table-format tbody tr:hover {
    background-color: #f8fafc;
}
</style>
<div class="container-fluid px-0 pos-billing-overview">
    <?php
    $exportUrl = \App\Core\Controller::url('/m/billing/export');
    $currentModule = 'billing';
    $prefix = 'pos_ov_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>
    <?php if (empty($hasOpenShift)): ?>
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 border-warning-subtle shadow-sm">
        <div>
            <i class="bi bi-lock-fill me-1 text-warning-emphasis"></i>
            <strong>Cashier Shift Closed:</strong> POS bill creation is disabled until a shift is opened in <strong>Cash &amp; Cash Flow</strong>.
        </div>
        <a href="<?= \App\Core\Controller::url('/m/cash_flow') ?>" class="btn btn-sm btn-warning fw-semibold">
            <i class="bi bi-cash-stack me-1"></i> Open Shift in Cash &amp; Flow
        </a>
    </div>
    <?php endif; ?>
    <?php
    $cardPeriod = $cardPeriod ?? 'all';
    $cardDateFrom = (string)($cardDateFrom ?? '');
    $cardDateTo = (string)($cardDateTo ?? '');
    $showPosCards = isset($_GET['card_period']);
    ?>
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-3 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" id="btnTogglePosSummaryCards" class="btn btn-outline-secondary px-3 py-2 fw-semibold" aria-expanded="<?= $showPosCards ? 'true' : 'false' ?>">
                <i class="bi bi-bar-chart-line me-1"></i> <span><?= $showPosCards ? 'Hide Summary Cards' : 'Show Summary Cards' ?></span>
            </button>
            <?php if (\App\Core\Auth::can('customers', 'view') || \App\Core\Auth::can('billing', 'view')): ?>
            <a href="<?= \App\Core\Controller::url('/m/customers') ?>" class="btn btn-outline-primary px-3 py-2 fw-semibold">
                <i class="bi bi-people me-1"></i> Customer Details
            </a>
            <?php endif; ?>
            <?php if ($canCreateBill): ?>
                <?php if (empty($selectedCid) && !empty($concernsList)): ?>
                    <button type="button" class="btn btn-primary px-4 py-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalSelectBillConcern">
                        <i class="bi bi-plus-lg me-1"></i> Create Bill
                    </button>
                <?php elseif (!empty($hasOpenShift)): ?>
                    <a href="<?= htmlspecialchars($createBillUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary px-4 py-2 fw-semibold">
                        <i class="bi bi-plus-lg me-1"></i> Create Bill
                    </a>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary px-4 py-2 fw-semibold" disabled title="Open a shift in Cash &amp; Cash Flow first">
                        <i class="bi bi-lock me-1"></i> Create Bill (Shift Closed)
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Cards Period Filter Bar + Summary Cards (hidden by default until toggled) -->
    <?php
    $baseCardParams = $_GET;
    unset($baseCardParams['card_period'], $baseCardParams['card_from'], $baseCardParams['card_to']);
    $buildCardFilterUrl = static function (string $period) use ($billingUrl, $baseCardParams): string {
        $q = array_merge($baseCardParams, ['card_period' => $period]);
        return $billingUrl . '?' . http_build_query($q);
    };
    $cardPeriodLabels = [
        'all' => 'All Time',
        'shift' => !empty($activeShiftForCards)
            ? ('Current Shift #' . ($activeShiftForCards['shift_no'] ?? $activeShiftForCards['id']))
            : 'No Open Shift',
        'today' => 'Today (' . date('d M Y') . ')',
        'week' => 'This Week',
        'month' => 'This Month (' . date('M Y') . ')',
        'custom' => ($cardDateFrom !== '' || $cardDateTo !== '')
            ? trim(($cardDateFrom ?: 'Start') . ' to ' . ($cardDateTo ?: 'Today'))
            : 'Custom Range',
    ];
    ?>
    <div id="posSummaryCardsSection" class="<?= $showPosCards ? '' : 'd-none' ?>">
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="small fw-semibold text-secondary me-1"><i class="bi bi-calendar3 me-1"></i> Cards Period:</span>
                <div class="btn-group btn-group-sm" role="group" aria-label="POS cards period">
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('all')) ?>" class="btn <?= $cardPeriod === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('shift')) ?>" class="btn <?= $cardPeriod === 'shift' ? 'btn-primary' : 'btn-outline-secondary' ?>">Current Shift</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('today')) ?>" class="btn <?= $cardPeriod === 'today' ? 'btn-primary' : 'btn-outline-secondary' ?>">Today</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('week')) ?>" class="btn <?= $cardPeriod === 'week' ? 'btn-primary' : 'btn-outline-secondary' ?>">Week</a>
                    <a href="<?= htmlspecialchars($buildCardFilterUrl('month')) ?>" class="btn <?= $cardPeriod === 'month' ? 'btn-primary' : 'btn-outline-secondary' ?>">Month</a>
                    <button type="button" id="btnPosCardPeriodCustom" class="btn <?= $cardPeriod === 'custom' ? 'btn-primary' : 'btn-outline-secondary' ?>">Custom</button>
                </div>
                <span class="badge bg-light text-dark border small fw-normal"><?= htmlspecialchars($cardPeriodLabels[$cardPeriod] ?? 'All Time') ?></span>
            </div>
            <form method="GET" action="<?= htmlspecialchars($billingUrl, ENT_QUOTES, 'UTF-8') ?>" id="posCardCustomPeriodForm" class="d-flex flex-wrap align-items-center gap-2 <?= $cardPeriod === 'custom' ? '' : 'd-none' ?>">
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
    <?php if (empty($selectedCid) && !empty($concernsList)): ?>
<div class="modal fade" id="modalSelectBillConcern" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <form method="GET" action="<?= htmlspecialchars($createBillUrl, ENT_QUOTES, 'UTF-8') ?>" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-building me-1"></i> Select Concern for POS Bill</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <label for="modalBillConcernSelect" class="form-label small fw-bold text-secondary">CONCERN / SHOP *</label>
                <select id="modalBillConcernSelect" name="bill_concern_id" class="form-select" required>
                    <option value="">-- Select Concern --</option>
                    <?php foreach ($concernsList as $conOpt): ?>
                        <option value="<?= (int)$conOpt['id'] ?>">
                            <?= htmlspecialchars($conOpt['name']) ?> (<?= htmlspecialchars($conOpt['code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text mt-2">Cashier shift and billing will be checked for the selected concern.</div>
            </div>
            <div class="modal-footer bg-light py-2 px-3">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Continue <i class="bi bi-arrow-right ms-1"></i></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const billConcernModal = document.getElementById('modalSelectBillConcern');
    if (billConcernModal && billConcernModal.parentElement !== document.body) {
        document.body.appendChild(billConcernModal);
    }
    const billConcernForm = billConcernModal?.querySelector('form');
    billConcernForm?.addEventListener('submit', function() {
        const sel = document.getElementById('modalBillConcernSelect');
        if (sel && sel.value) {
            sessionStorage.setItem('pos_selected_concern_id', sel.value);
        }
    });
    document.querySelectorAll('.alert-danger').forEach(function(alertEl) {
        if ((alertEl.textContent || '').includes('Cashier shift is closed') && !alertEl.querySelector('.btn-open-shift-redirect')) {
            alertEl.classList.add('d-flex', 'align-items-center', 'justify-content-between', 'flex-wrap', 'gap-2');
            const urlParams = new URLSearchParams(window.location.search);
            const selectedCid = urlParams.get('concern_id') || sessionStorage.getItem('pos_selected_concern_id') || '';
            const btn = document.createElement('a');
            btn.href = <?= json_encode(\App\Core\Controller::url('/m/cash_flow')) ?> + (selectedCid ? ('?concern_id=' + encodeURIComponent(selectedCid)) : '');
            btn.className = 'btn btn-sm btn-warning fw-semibold ms-auto me-3 btn-open-shift-redirect';
            btn.innerHTML = '<i class="bi bi-wallet2 me-1"></i> Open Shift in Cash &amp; Flow';
            alertEl.appendChild(btn);
        }
    });
});
    document.getElementById('btnTogglePosSummaryCards')?.addEventListener('click', function() {
        const section = document.getElementById('posSummaryCardsSection');
        if (!section) return;
        const isHidden = section.classList.toggle('d-none');
        this.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
        const label = this.querySelector('span');
        if (label) {
            label.textContent = isHidden ? 'Show Summary Cards' : 'Hide Summary Cards';
        }
    });
    document.getElementById('btnPosCardPeriodCustom')?.addEventListener('click', function() {
        const form = document.getElementById('posCardCustomPeriodForm');
        if (form) form.classList.toggle('d-none');
    });
    </script>

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 pos-overview-stat">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-bold text-uppercase text-muted">Billed Revenue</div>
                        <div class="fs-4 fw-bold mt-2">₹<?= number_format($totalRevenue, 2) ?></div>
                        <div class="small text-muted mt-1">₹<?= number_format($paidRevenue, 2) ?> collected</div>
                    </div>
                    <span class="pos-overview-icon text-success bg-success-subtle"><i class="bi bi-currency-rupee"></i></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 pos-overview-stat">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-bold text-uppercase text-muted">Unique Bills</div>
                        <div class="fs-4 fw-bold mt-2"><?= number_format((int)$summary['all_invoice_count']) ?></div>
                        <div class="small mt-1">
                            <span class="text-success"><?= number_format((int)$summary['paid_count']) ?> Paid</span>
                            <span class="text-muted mx-1">·</span>
                            <span class="text-warning"><?= number_format((int)$summary['pending_count']) ?> Unpaid</span>
                        </div>
                    </div>
                    <span class="pos-overview-icon text-primary bg-primary-subtle"><i class="bi bi-receipt"></i></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 pos-overview-stat">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-bold text-uppercase text-muted">Billed Customers</div>
                        <div class="fs-4 fw-bold mt-2"><?= number_format((int)$summary['customer_count']) ?></div>
                        <div class="small text-muted mt-1">Unique customers across all bills</div>
                    </div>
                    <span class="pos-overview-icon text-info bg-info-subtle"><i class="bi bi-people"></i></span>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100 pos-overview-stat">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small fw-bold text-uppercase text-muted">Collection Rate</div>
                        <div class="fs-4 fw-bold mt-2"><?= number_format((float)$collectionRate, 1) ?>%</div>
                        <div class="small text-muted mt-1">Paid revenue against billed revenue</div>
                    </div>
                    <span class="pos-overview-icon text-warning bg-warning-subtle"><i class="bi bi-check2-circle"></i></span>
                </div>
            </div>
        </div>
    </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="fw-bold text-dark"><i class="bi bi-clipboard-data text-primary me-2"></i>POS Report Section</div>
                <div class="small text-muted">Choose bill-wise actions or item-wise sale reporting.</div>
            </div>
            <div class="btn-group" role="group" aria-label="POS report type">
                <a href="<?= htmlspecialchars($billingUrl . '?' . http_build_query(array_merge($query, ['report' => 'bills', 'page' => 1])), ENT_QUOTES, 'UTF-8') ?>" class="btn <?= $reportMode === 'bills' ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <i class="bi bi-receipt-cutoff me-1"></i> Bill Report
                </a>
                <a href="<?= htmlspecialchars($billingUrl . '?' . http_build_query(array_merge($query, ['report' => 'sales', 'page' => 1])), ENT_QUOTES, 'UTF-8') ?>" class="btn <?= $reportMode === 'sales' ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <i class="bi bi-bag-check me-1"></i> Sale Report
                </a>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3 pos-billing-channel-tabs">
        <?php
        $tabs = [
            'all' => ['All', (float)$summary['all_revenue'], (int)$summary['all_invoice_count'], 'bi-list-ul'],
            'cash' => ['Cash', (float)$summary['cash_revenue'], (int)$summary['cash_count'], 'bi-cash'],
            'online' => ['Online', (float)$summary['online_revenue'], (int)$summary['online_count'], 'bi-globe'],
            'direct' => ['Direct Bills', (float)$summary['direct_revenue'], (int)$summary['direct_count'], 'bi-building'],
        ];
        foreach ($tabs as $tabChannel => [$tabLabel, $tabRevenue, $tabCount, $tabIcon]):
            $tabQuery = $query;
            $tabQuery['channel'] = $tabChannel;
            unset($tabQuery['page']);
            $tabUrl = $billingUrl . '?' . http_build_query($tabQuery);
        ?>
            <a href="<?= htmlspecialchars($tabUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn <?= $channel === $tabChannel ? 'btn-primary' : 'btn-light border' ?> px-3 d-inline-flex align-items-center gap-2">
                <i class="bi <?= htmlspecialchars($tabIcon, ENT_QUOTES, 'UTF-8') ?> me-1"></i>
                <span><?= htmlspecialchars($tabLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="small fw-semibold">₹<?= number_format($tabRevenue, 2) ?></span>
                <span class="small opacity-75"><?= number_format($tabCount) ?> invoices</span>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3 py-3">
            <h5 class="fw-bold mb-0">
                <i class="bi <?= $reportMode === 'sales' ? 'bi-bag-check' : 'bi-receipt-cutoff' ?> text-primary me-2"></i>
                <?= $reportMode === 'sales' ? 'Sale-wise Report' : ($channel === 'direct' ? 'Direct Bills' : 'POS Invoices &amp; Bills') ?>
            </h5>
            <span class="badge rounded-pill bg-primary-subtle text-primary">
                Showing <?= number_format($reportMode === 'sales' ? count($sales) : count($invoices)) ?>
                of <?= number_format($totalRecords) ?> <?= $reportMode === 'sales' ? 'sale items' : 'bills' ?>
            </span>
        </div>

        <div class="card-body border-bottom p-3">
            <form method="GET" action="<?= htmlspecialchars($billingUrl, ENT_QUOTES, 'UTF-8') ?>" class="pos-billing-filter">
                <input type="hidden" name="channel" value="<?= htmlspecialchars($channel, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="report" value="<?= htmlspecialchars($reportMode, ENT_QUOTES, 'UTF-8') ?>">
                <div class="row g-2">
                    <div class="col-12 col-xl-3">
                        <label for="pos_bill_search" class="visually-hidden">Search invoices</label>
                        <input type="search" id="pos_bill_search" name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" class="form-control" placeholder="Search product code, invoice, customer..." aria-label="Search POS bills">
                    </div>
                    <div class="col-6 col-xl-2">
                        <label for="pos_bill_date_from" class="visually-hidden">From date</label>
                        <input type="date" id="pos_bill_date_from" name="from" value="<?= htmlspecialchars($dateFrom, ENT_QUOTES, 'UTF-8') ?>" class="form-control" aria-label="From date">
                    </div>
                    <div class="col-6 col-xl-2">
                        <label for="pos_bill_date_to" class="visually-hidden">To date</label>
                        <input type="date" id="pos_bill_date_to" name="to" value="<?= htmlspecialchars($dateTo, ENT_QUOTES, 'UTF-8') ?>" class="form-control" aria-label="To date">
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="pos_bill_category" class="visually-hidden">Category</label>
                        <select id="pos_bill_category" name="category_id" class="form-select" aria-label="Category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int)$category['id'] ?>" <?= $categoryId === (int)$category['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="pos_bill_hsn" class="visually-hidden">HSN code</label>
                        <input type="search" id="pos_bill_hsn" name="hsn" value="<?= htmlspecialchars($hsn ?? '', ENT_QUOTES, 'UTF-8') ?>" class="form-control" maxlength="50" placeholder="HSN code" aria-label="Filter by HSN code">
                    </div>
                    <div class="col-12 col-md-6 col-xl-1 d-grid">
                        <button type="submit" class="btn btn-primary" aria-label="Apply filters" title="Apply filters"><i class="bi bi-funnel-fill"></i></button>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="pos_bill_payment" class="visually-hidden">Payment or online mode</label>
                        <select id="pos_bill_payment" name="payment" class="form-select" aria-label="Payment or online mode">
                            <option value="">All payment / online modes</option>
                            <option value="cash" <?= $payment === 'cash' ? 'selected' : '' ?>>Cash</option>
                            <option value="upi" <?= $payment === 'upi' ? 'selected' : '' ?>>UPI / QR</option>
                            <option value="card" <?= $payment === 'card' ? 'selected' : '' ?>>Card / POS</option>
                            <option value="split" <?= $payment === 'split' ? 'selected' : '' ?>>Cash + UPI</option>
                            <option value="online" <?= $payment === 'online' ? 'selected' : '' ?>>Online Channel</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="pos_bill_gst" class="visually-hidden">GST method</label>
                        <select id="pos_bill_gst" name="gst" class="form-select" aria-label="GST method">
                            <option value="">All GST methods</option>
                            <option value="both" <?= $gst === 'both' ? 'selected' : '' ?>>Both CGST &amp; SGST</option>
                            <option value="igst" <?= $gst === 'igst' ? 'selected' : '' ?>>IGST</option>
                            <option value="exempt" <?= $gst === 'exempt' ? 'selected' : '' ?>>Exempt</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="pos_bill_status" class="visually-hidden">Payment status</label>
                        <select id="pos_bill_status" name="status" class="form-select" aria-label="Payment status">
                            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All payment statuses</option>
                            <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Paid Bills</option>
                            <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending Bills</option>
                            <option value="voided" <?= $status === 'voided' ? 'selected' : '' ?>>Voided Bills</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="pos_bill_state" class="visually-hidden">State</label>
                        <?php $selState = (string)($_GET['state'] ?? ''); ?>
                        <select id="pos_bill_state" name="state" class="form-select" aria-label="State">
                            <option value="" <?= $selState === '' ? 'selected' : '' ?>>All States</option>
                            <option value="Tamil Nadu" <?= $selState === 'Tamil Nadu' ? 'selected' : '' ?>>Tamil Nadu</option>
                            <option value="Other State" <?= $selState === 'Other State' ? 'selected' : '' ?>>Other State</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="pos_bill_district" class="visually-hidden">District</label>
                        <?php
                        $selDistrict = trim((string)($_GET['district'] ?? ''));
                        $districtOptions = [];
                        try {
                            $tnRows = \App\Core\DB::fetchAll("SELECT name FROM tamilnadu_districts ORDER BY name ASC");
                            foreach ($tnRows as $tr) {
                                $dName = trim((string)($tr['name'] ?? ''));
                                if ($dName !== '') $districtOptions[strtolower($dName)] = $dName;
                            }
                        } catch (\Throwable $e) {}
                        if (empty($districtOptions)) {
                            foreach ([
                                'Ariyalur','Chengalpattu','Chennai','Coimbatore','Cuddalore','Dharmapuri','Dindigul','Erode',
                                'Kallakurichi','Kancheepuram','Kanniyakumari','Karur','Krishnagiri','Madurai','Mayiladuthurai',
                                'Nagapattinam','Namakkal','Nilgiris (The Nilgiris)','Perambalur','Pudukkottai','Ramanathapuram',
                                'Ranipet','Salem','Sivaganga','Tenkasi','Thanjavur','Theni','Thoothukudi','Tiruchirappalli',
                                'Tirunelveli','Tirupathur','Tiruppur','Tiruvallur','Tiruvannamalai','Tiruvarur','Vellore',
                                'Viluppuram','Virudhunagar'
                            ] as $dName) {
                                $districtOptions[strtolower($dName)] = $dName;
                            }
                        }
                        try {
                            $invDistRows = \App\Core\DB::fetchAll("SELECT DISTINCT TRIM(billing_district) AS d FROM sales_invoices WHERE billing_district IS NOT NULL AND TRIM(billing_district) != '' ORDER BY d ASC");
                            foreach ($invDistRows as $idr) {
                                $dName = trim((string)($idr['d'] ?? ''));
                                if ($dName !== '' && !isset($districtOptions[strtolower($dName)])) {
                                    $districtOptions[strtolower($dName)] = $dName;
                                }
                            }
                        } catch (\Throwable $e) {}
                        natcasesort($districtOptions);
                        ?>
                        <select id="pos_bill_district" name="district" class="form-select" aria-label="District" onchange="this.form.submit()">
                            <option value="" <?= $selDistrict === '' ? 'selected' : '' ?>>All Districts</option>
                            <?php foreach ($districtOptions as $dOpt): ?>
                                <option value="<?= htmlspecialchars($dOpt, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp($selDistrict, $dOpt) === 0 ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dOpt, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="pos_bill_staff" class="visually-hidden">Billed By Staff</label>
                        <select id="pos_bill_staff" name="staff_id" class="form-select" aria-label="Billed By Staff" onchange="this.form.submit()">
                            <option value="0" <?= (int)($staffId ?? 0) === 0 ? 'selected' : '' ?>>All Staff</option>
                            <?php foreach (($staffList ?? []) as $stOpt): ?>
                                <option value="<?= (int)$stOpt['id'] ?>" <?= (int)($staffId ?? 0) === (int)$stOpt['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$stOpt['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2">
                        <label for="pos_bill_customer_channel" class="visually-hidden">Customer Channel</label>
                        <select id="pos_bill_customer_channel" name="customer_channel" class="form-select" aria-label="Customer Channel" onchange="this.form.submit()">
                            <option value="" <?= ($customerChannel ?? '') === '' ? 'selected' : '' ?>>All Channels</option>
                            <?php foreach (($customerChannelList ?? []) as $chOpt): ?>
                                <option value="<?= htmlspecialchars((string)$chOpt, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string)($customerChannel ?? ''), (string)$chOpt) === 0 ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$chOpt, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-1 d-flex justify-content-end align-items-center">
                        <a href="<?= htmlspecialchars($billingUrl . '?report=' . urlencode($reportMode), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-link text-muted text-nowrap">Clear filters</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($reportMode === 'sales'): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 billing-table-format">
                <thead>
                    <tr>
                        <th class="ps-3">Bill No.</th>
                        <th>Date</th>
                        <th>Item / Product</th>
                        <th>Product Code</th>
                        <th>HSN</th>
                        <th>Customer Name</th>
                        <th>Billed By</th>
                        <th>Channel</th>
                        <th>Address</th>
                        <th>State</th>
                        <th>District</th>
                        <th>Batch / Size</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Selling Value</th>
                        <th class="text-end">GST</th>
                        <th class="text-end">Sale Total</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$sales): ?>
                        <tr>
                            <td colspan="17" class="text-center text-muted py-5">
                                <?= $hasFilters ? 'No sale items match the selected filters.' : 'No POS sales have been recorded.' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sales as $sale): ?>
                            <?php
                            $isVoided = !empty($sale['voided_at']);
                            $saleTotal = (float)$sale['total_price'] + (float)$sale['gst_amount'];
                            $rawProductCode = trim((string)($sale['product_code'] ?? ''));
                            $displayProductCode = preg_match('/^\d+$/', $rawProductCode)
                                ? (\App\Services\QrService::formatBrandVariantCode((int)$sale['variant_id'])
                                    ?: ('GRMV' . str_pad($rawProductCode, 3, '0', STR_PAD_LEFT)))
                                : ($rawProductCode ?: \App\Services\QrService::formatBrandVariantCode((int)$sale['variant_id']));
                            ?>
                            <tr>
                                <td class="ps-3 fw-semibold"><?= htmlspecialchars($sale['invoice_no'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-muted"><?= htmlspecialchars(date('d M Y', strtotime($sale['invoice_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <span class="fw-semibold"><?= htmlspecialchars($sale['item_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if ($sale['variant_name'] !== $sale['item_name']): ?>
                                        <small class="d-block text-muted"><?= htmlspecialchars($sale['variant_name'], ENT_QUOTES, 'UTF-8') ?></small>
                                    <?php endif; ?>
                                </td>
                                <td class="font-monospace fw-semibold"><?= htmlspecialchars($displayProductCode ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-monospace"><?= htmlspecialchars($sale['hsn_code'] ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($sale['customer_name'] ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string)($sale['billed_by_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><?= htmlspecialchars((string)($sale['customer_channel'] ?? 'Direct Customer'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td style="white-space: normal; min-width: 180px;"><?= htmlspecialchars($sale['customer_address'] ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)(($sale['billing_state'] ?? '') !== '' ? $sale['billing_state'] : '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)(($sale['billing_district'] ?? '') !== '' ? $sale['billing_district'] : '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?= htmlspecialchars($sale['batch_no'] ?: '-', ENT_QUOTES, 'UTF-8') ?>
                                    <?php if (!empty($sale['size'])): ?>
                                        <span class="badge bg-light text-dark border ms-1"><?= htmlspecialchars($sale['size'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center fw-semibold"><?= number_format((float)$sale['qty'], 2) ?></td>
                                <td class="text-end">₹<?= number_format((float)$sale['unit_price'], 2) ?></td>
                                <td class="text-end">₹<?= number_format((float)$sale['gst_amount'], 2) ?></td>
                                <td class="text-end fw-bold">₹<?= number_format($saleTotal, 2) ?></td>
                                <td class="text-end pe-3 text-nowrap">
                                    <?php if ($canViewBill): ?>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-info"
                                                data-pos-view-bill
                                                data-invoice-id="<?= (int)$sale['invoice_id'] ?>"
                                                data-invoice-no="<?= htmlspecialchars($sale['invoice_no'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalViewPosInvoice"
                                                title="View originating bill">
                                            <i class="bi bi-eye"></i><span class="d-none d-lg-inline ms-1">View Bill</span>
                                        </button>
                                        <?php if (!$isVoided): ?>
                                            <a href="<?= htmlspecialchars(\App\Core\Controller::url('/m/billing/create?print_id=' . (int)$sale['invoice_id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary" title="Print originating bill">
                                                <i class="bi bi-printer"></i><span class="d-none d-lg-inline ms-1">Print</span>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 billing-table-format">
                <thead>
                    <tr>
                        <th class="ps-3">Bill No.</th>
                        <th>Date</th>
                        <th>Bill To</th>
                        <th>Billed By</th>
                        <th>Channel</th>
                        <th>State</th>
                        <th>District</th>
                        <th class="text-center">Items</th>
                        <th class="text-end text-nowrap">Before Discount</th>
                        <th class="text-end text-nowrap">Discount</th>
                        <th class="text-end">Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$invoices): ?>
                        <tr>
                            <td colspan="14" class="text-center text-muted py-5">
                                <?= $hasFilters ? 'No bills match the selected filters.' : 'No POS bills have been created.' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <?php
                            $isVoided = !empty($invoice['voided_at']);
                            $paymentStatus = strtolower((string)($invoice['payment_status'] ?? 'unpaid'));
                            $statusClass = $isVoided ? 'danger' : ($paymentStatus === 'paid' ? 'success' : ($paymentStatus === 'partial' ? 'warning' : 'secondary'));
                            ?>
                            <tr>
                                <td class="ps-3 fw-semibold"><?= htmlspecialchars($invoice['invoice_no'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-muted"><?= htmlspecialchars(date('d M Y', strtotime($invoice['invoice_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php $isCompanyBill = trim((string)($invoice['billing_company_name'] ?? '')) !== ''; ?>
                                    <span class="fw-semibold"><?= htmlspecialchars($invoice['customer_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if ($isCompanyBill): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.68rem;"><i class="bi bi-building me-1"></i>Company</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle ms-1" style="font-size: 0.68rem;"><i class="bi bi-person me-1"></i>Customer</span>
                                    <?php endif; ?>
                                    <?php if (!empty($invoice['is_direct_bill'])): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis ms-1">Direct</span>
                                    <?php endif; ?>
                                    <span class="text-muted small ms-2"><?= htmlspecialchars($invoice['customer_phone'] ?: '-', ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string)($invoice['billed_by_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><?= htmlspecialchars((string)($invoice['customer_channel'] ?? 'Direct Customer'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><?= htmlspecialchars((string)(($invoice['billing_state'] ?? '') !== '' ? $invoice['billing_state'] : '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)(($invoice['billing_district'] ?? '') !== '' ? $invoice['billing_district'] : '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center"><?= number_format((int)$invoice['items_count']) ?></td>
                                <?php
                                $invDiscount = max(0.0, (float)($invoice['discount_amount'] ?? 0));
                                $invBeforeDiscount = (float)$invoice['net_amount'] + $invDiscount - (float)($invoice['round_off_amount'] ?? 0);
                                ?>
                                <td class="text-end text-nowrap">₹<?= number_format($invBeforeDiscount, 2) ?></td>
                                <td class="text-end text-nowrap <?= $invDiscount > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= $invDiscount > 0 ? '-₹' . number_format($invDiscount, 2) : '₹0.00' ?></td>
                                <td class="text-end fw-bold">₹<?= number_format((float)$invoice['net_amount'], 2) ?></td>
                                <td><span class="badge bg-primary-subtle text-primary text-uppercase"><?= htmlspecialchars($formatPaymentMethod($invoice['payment_method']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><span class="badge bg-<?= $statusClass ?>-subtle text-<?= $statusClass ?> text-uppercase"><?= $isVoided ? 'Voided' : htmlspecialchars($paymentStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td class="text-end pe-3 text-nowrap">
                                    <div class="d-inline-flex flex-nowrap align-items-center justify-content-end gap-1">
                                        <?php if (!$isVoided && $isCompanyBill && (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('outward', 'create'))): ?>
                                            <a href="<?= htmlspecialchars(\App\Core\Controller::url('/production/outward?pos_invoice_id=' . (int)$invoice['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-success" title="Send Company Bill to Outward">
                                                <i class="bi bi-truck"></i><span class="d-none d-lg-inline ms-1">Outward</span>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($canViewBill): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-info"
                                                    data-pos-view-bill
                                                    data-invoice-id="<?= (int)$invoice['id'] ?>"
                                                    data-invoice-no="<?= htmlspecialchars($invoice['invoice_no'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalViewPosInvoice"
                                                    title="View bill details">
                                                <i class="bi bi-eye"></i><span class="d-none d-lg-inline ms-1">View</span>
                                            </button>
                                            <a href="<?= htmlspecialchars(\App\Core\Controller::url('/m/billing/create?print_id=' . (int)$invoice['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary" title="Open and print bill">
                                                <i class="bi bi-printer"></i><span class="d-none d-lg-inline ms-1">Print</span>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!$isVoided && $canEditBill): ?>
                                            <?php if (empty($invoice['mutation_blocked'])): ?>
                                                <a href="<?= htmlspecialchars(\App\Core\Controller::url('/m/billing/create?edit_id=' . (int)$invoice['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-warning" title="Edit invoice">
                                                    <i class="bi bi-pencil-square"></i><span class="d-none d-lg-inline ms-1">Edit</span>
                                                </a>
                                            <?php else: ?>
                                                <span class="d-inline-block" title="<?= htmlspecialchars((string)($invoice['mutation_block_reason'] ?? 'Locked due to linked outward or return'), ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled style="pointer-events: none;">
                                                        <i class="bi bi-pencil-square"></i><span class="d-none d-lg-inline ms-1">Edit</span>
                                                    </button>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if (!$isVoided && $canDeleteBill): ?>
                                            <?php if (empty($invoice['mutation_blocked'])): ?>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-danger"
                                                        data-pos-void-bill
                                                        data-invoice-id="<?= (int)$invoice['id'] ?>"
                                                        data-invoice-no="<?= htmlspecialchars($invoice['invoice_no'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-customer-name="<?= htmlspecialchars($invoice['customer_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-net-amount="₹<?= number_format((float)$invoice['net_amount'], 2) ?>"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalVoidPosInvoice"
                                                        title="Void / Delete invoice">
                                                    <i class="bi bi-trash"></i><span class="d-none d-lg-inline ms-1">Void</span>
                                                </button>
                                            <?php else: ?>
                                                <span class="d-inline-block" title="<?= htmlspecialchars((string)($invoice['mutation_block_reason'] ?? 'Locked due to linked outward or return'), ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled style="pointer-events: none;">
                                                        <i class="bi bi-trash"></i><span class="d-none d-lg-inline ms-1">Void</span>
                                                    </button>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($totalPages > 1): ?>
            <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-muted">Page <?= number_format($page) ?> of <?= number_format($totalPages) ?> · <?= number_format($totalRecords) ?> <?= $reportMode === 'sales' ? 'sale items' : 'bills' ?></span>
                <div class="btn-group">
                    <a href="<?= htmlspecialchars($pageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-secondary <?= $page <= 1 ? 'disabled' : '' ?>" aria-label="Previous page">
                        <i class="bi bi-chevron-left"></i>
                    </a>
                    <a href="<?= htmlspecialchars($pageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-secondary <?= $page >= $totalPages ? 'disabled' : '' ?>" aria-label="Next page">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.pos-overview-stat {
    border-radius: 0.8rem;
    padding: 1.15rem;
}
.pos-overview-icon {
    width: 42px;
    height: 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    font-size: 1.1rem;
}
.pos-billing-channel-tabs {
    overflow-x: auto;
    flex-wrap: nowrap !important;
}
.pos-billing-channel-tabs .btn {
    white-space: nowrap;
}
.pos-billing-filter input,
.pos-billing-filter select {
    min-width: 0;
}
</style>

<?php if ($canViewBill): ?>
<div class="modal fade" id="modalViewPosInvoice" tabindex="-1" aria-labelledby="modalViewPosInvoiceLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="modalViewPosInvoiceLabel">
                        <i class="bi bi-receipt-cutoff text-primary me-2"></i>POS Invoice Details
                    </h5>
                    <small class="text-muted" id="viewPosInvoiceSubtitle">Loading invoice details...</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="viewPosInvoiceBody">
                <div class="text-center text-muted py-4">Loading invoice details...</div>
            </div>
            <div class="modal-footer bg-light border-top">
                <a href="#" class="btn btn-outline-primary d-none" id="viewPosInvoicePrintLink">
                    <i class="bi bi-printer me-1"></i> Print Invoice
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canDeleteBill): ?>
<div class="modal fade" id="modalVoidPosInvoice" tabindex="-1" aria-labelledby="modalVoidPosInvoiceLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= htmlspecialchars(\App\Core\Controller::url('/m/billing/void'), ENT_QUOTES, 'UTF-8') ?>" class="modal-content border-0 shadow-lg">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? \App\Core\Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="invoice_id" id="voidPosInvoiceId" value="">
            <div class="modal-header bg-danger text-white">
                <h6 class="modal-title fw-bold mb-0" id="modalVoidPosInvoiceLabel">
                    <i class="bi bi-exclamation-triangle me-2"></i>Void POS Invoice
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="small text-muted mb-3">
                    Voiding keeps the invoice in history and reverses its deducted stock, cash collection, and coupon usage.
                </p>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered mb-0 small">
                        <tbody>
                            <tr>
                                <th class="bg-light w-35">Bill No.</th>
                                <td class="fw-bold font-monospace" id="voidPosInvoiceNo">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">Bill To</th>
                                <td id="voidPosCustomerName">-</td>
                            </tr>
                            <tr>
                                <th class="bg-light">Net Total</th>
                                <td class="fw-bold text-danger" id="voidPosNetAmount">-</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mb-0">
                    <label for="voidPosReasonInput" class="form-label small fw-semibold">Void Reason <span class="text-danger">*</span></label>
                    <input type="text" name="void_reason" id="voidPosReasonInput" class="form-control form-control-sm" maxlength="255" required value="Voided from POS billing overview">
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm"><i class="bi bi-trash me-1"></i>Confirm Void</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (empty($selectedCid) && !empty($concernsList)): ?>
<div class="modal fade" id="modalSelectBillConcern" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <form method="GET" action="<?= htmlspecialchars($createBillUrl, ENT_QUOTES, 'UTF-8') ?>" class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0"><i class="bi bi-building me-1"></i> Select Concern for POS Bill</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <label for="modalBillConcernSelect" class="form-label small fw-bold text-secondary">CONCERN / SHOP *</label>
                <select id="modalBillConcernSelect" name="bill_concern_id" class="form-select" required>
                    <option value="">-- Select Concern --</option>
                    <?php foreach ($concernsList as $conOpt): ?>
                        <option value="<?= (int)$conOpt['id'] ?>">
                            <?= htmlspecialchars($conOpt['name']) ?> (<?= htmlspecialchars($conOpt['code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text mt-2">Cashier shift and billing will be checked for the selected concern.</div>
            </div>
            <div class="modal-footer bg-light py-2 px-3">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Continue <i class="bi bi-arrow-right ms-1"></i></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const billConcernModal = document.getElementById('modalSelectBillConcern');
    if (billConcernModal && billConcernModal.parentElement !== document.body) {
        document.body.appendChild(billConcernModal);
    }
    const billConcernForm = billConcernModal?.querySelector('form');
    billConcernForm?.addEventListener('submit', function() {
        const sel = document.getElementById('modalBillConcernSelect');
        if (sel && sel.value) {
            sessionStorage.setItem('pos_selected_concern_id', sel.value);
        }
    });
    document.querySelectorAll('.alert-danger').forEach(function(alertEl) {
        if ((alertEl.textContent || '').includes('Cashier shift is closed') && !alertEl.querySelector('.btn-open-shift-redirect')) {
            alertEl.classList.add('d-flex', 'align-items-center', 'justify-content-between', 'flex-wrap', 'gap-2');
            const urlParams = new URLSearchParams(window.location.search);
            const selectedCid = urlParams.get('concern_id') || sessionStorage.getItem('pos_selected_concern_id') || '';
            const btn = document.createElement('a');
            btn.href = <?= json_encode(\App\Core\Controller::url('/m/cash_flow')) ?> + (selectedCid ? ('?concern_id=' + encodeURIComponent(selectedCid)) : '');
            btn.className = 'btn btn-sm btn-warning fw-semibold ms-auto me-3 btn-open-shift-redirect';
            btn.innerHTML = '<i class="bi bi-wallet2 me-1"></i> Open Shift in Cash &amp; Flow';
            alertEl.appendChild(btn);
        }
    });
});
(function () {
    const viewBody = document.getElementById('viewPosInvoiceBody');
    const viewSubtitle = document.getElementById('viewPosInvoiceSubtitle');
    const viewPrintLink = document.getElementById('viewPosInvoicePrintLink');
    const detailsBaseUrl = <?= json_encode(\App\Core\Controller::url('/api/pos/invoice-details')) ?>;
    const printBaseUrl = <?= json_encode(\App\Core\Controller::url('/m/billing/create?print_id=')) ?>;

    function esc(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function money(value) {
        return '₹' + Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    document.querySelectorAll('[data-pos-view-bill]').forEach(btn => {
        btn.addEventListener('click', () => {
            const invoiceId = btn.dataset.invoiceId || '';
            const invoiceNo = btn.dataset.invoiceNo || '';
            if (viewSubtitle) viewSubtitle.textContent = invoiceNo ? ('Bill ' + invoiceNo) : 'Loading invoice details...';
            if (viewBody) viewBody.innerHTML = '<div class="text-center text-muted py-4">Loading invoice details...</div>';
            if (viewPrintLink) {
                viewPrintLink.classList.add('d-none');
                viewPrintLink.href = '#';
            }
            if (!invoiceId) return;

            fetch(detailsBaseUrl + '?id=' + encodeURIComponent(invoiceId))
                .then(res => res.json())
                .then(data => {
                    if (!data || !data.success || !data.invoice) {
                        if (viewBody) {
                            viewBody.innerHTML = '<div class="alert alert-danger mb-0">' + esc(data?.message || 'Unable to load invoice details.') + '</div>';
                        }
                        return;
                    }
                    const inv = data.invoice;
                    const items = Array.isArray(data.items) ? data.items : [];
                    const isVoided = Boolean(inv.voided_at);
                    const statusText = isVoided ? 'VOIDED' : String(inv.payment_status || 'unpaid').toUpperCase();
                    const statusBadge = isVoided ? 'bg-danger' : (String(inv.payment_status).toLowerCase() === 'paid' ? 'bg-success' : 'bg-warning text-dark');

                    if (viewSubtitle) {
                        viewSubtitle.textContent = (inv.invoice_no || '') + ' · ' + (inv.invoice_date || '') + (inv.concern_name ? ' · ' + inv.concern_name : '');
                    }
                    if (viewPrintLink) {
                        viewPrintLink.href = printBaseUrl + encodeURIComponent(inv.id);
                        viewPrintLink.classList.remove('d-none');
                    }

                    const itemRowsHtml = items.length ? items.map((it, idx) => `
                        <tr>
                            <td>${idx + 1}</td>
                            <td>
                                <div class="fw-semibold text-dark">${esc(it.item_name || it.variant_name || '-')}</div>
                                ${it.size ? `<small class="text-muted">Size: ${esc(it.size)}</small>` : ''}
                            </td>
                            <td class="font-monospace small">${esc(it.product_code || '-')}</td>
                            <td class="small">${esc(it.batch_no || '-')}</td>
                            <td class="text-center">${Number(it.qty || 0)}</td>
                            <td class="text-end">${money(it.mrp_price ?? it.unit_price)}</td>
                            <td class="text-end">${money(it.unit_price)}</td>
                            <td class="text-end">${money(it.line_gst_amount)}</td>
                            <td class="text-end fw-semibold">${money(Number(it.total_price || 0) + Number(it.line_gst_amount || 0))}</td>
                        </tr>
                    `).join('') : '<tr><td colspan="9" class="text-center text-muted py-3">No invoice items found.</td></tr>';

                    const couponDiscount = Math.max(0, Number(inv.coupon_discount_amount || 0));
                    const itemDiscount = Math.max(0, Number(inv.discount_amount || 0) - couponDiscount);

                    if (viewBody) {
                        const lockAlertHtml = (!isVoided && inv.mutation_blocked && inv.mutation_block_reason)
                            ? `<div class="alert alert-warning py-2 px-3 small mb-3"><i class="bi bi-lock-fill me-1"></i><strong>Edit &amp; Void Locked:</strong> ${esc(inv.mutation_block_reason)}</div>`
                            : '';
                        viewBody.innerHTML = `
                            ${lockAlertHtml}
                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-bordered mb-0 small">
                                    <tbody>
                                        <tr>
                                            <th class="bg-light" style="width:16%;">Bill No.</th>
                                            <td class="fw-bold font-monospace">${esc(inv.invoice_no)}</td>
                                            <th class="bg-light" style="width:16%;">Date</th>
                                            <td>${esc(inv.invoice_date)}</td>
                                            <th class="bg-light" style="width:16%;">Status</th>
                                            <td><span class="badge ${statusBadge}">${esc(statusText)}</span></td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Bill To</th>
                                            <td class="fw-semibold">${esc(inv.customer_name || '-')}</td>
                                            <th class="bg-light">Phone</th>
                                            <td>${esc(inv.customer_phone || '-')}</td>
                                            <th class="bg-light">Payment</th>
                                            <td class="text-uppercase">${esc(inv.payment_method || '-')}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Channel</th>
                                            <td>${esc(inv.customer_channel || 'Direct Customer')}</td>
                                            <th class="bg-light">GSTIN</th>
                                            <td>${esc(inv.customer_gstin || '-')}</td>
                                            <th class="bg-light">Created By</th>
                                            <td>${esc(inv.created_by_name || '-')}</td>
                                        </tr>
                                        ${isVoided ? `
                                        <tr>
                                            <th class="bg-danger-subtle text-danger">Voided At</th>
                                            <td class="text-danger">${esc(inv.voided_at)}</td>
                                            <th class="bg-danger-subtle text-danger">Voided By</th>
                                            <td class="text-danger">${esc(inv.voided_by_name || '-')}</td>
                                            <th class="bg-danger-subtle text-danger">Reason</th>
                                            <td class="text-danger">${esc(inv.void_reason || '-')}</td>
                                        </tr>` : ''}
                                    </tbody>
                                </table>
                            </div>
                            <div class="table-responsive mb-3">
                                <table class="table table-sm table-bordered table-hover align-middle mb-0 billing-table-format">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Product</th>
                                            <th>Code</th>
                                            <th>Batch</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-end">MRP</th>
                                            <th class="text-end">Rate</th>
                                            <th class="text-end">GST</th>
                                            <th class="text-end">Line Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>${itemRowsHtml}</tbody>
                                </table>
                            </div>
                            <div class="row justify-content-end">
                                <div class="col-md-6 col-lg-5">
                                    <table class="table table-sm table-bordered mb-0 small">
                                        <tbody>
                                            <tr><th class="bg-light">Taxable Subtotal</th><td class="text-end">${money(inv.total_amount)}</td></tr>
                                            <tr><th class="bg-light">Item Discount</th><td class="text-end">-${money(itemDiscount)}</td></tr>
                                            <tr><th class="bg-light">Coupon ${inv.applied_coupon_code ? '(' + esc(inv.applied_coupon_code) + ')' : ''}</th><td class="text-end">-${money(couponDiscount)}</td></tr>
                                            <tr><th class="bg-light">Tax / GST</th><td class="text-end">${money(inv.tax_amount)}</td></tr>
                                            <tr><th class="bg-light">Shipping</th><td class="text-end">${money(inv.shipping_amount)}</td></tr>
                                            <tr><th class="bg-light fw-bold">Net Amount</th><td class="text-end fw-bold text-primary">${money(inv.net_amount)}</td></tr>
                                            <?php /* Customer Given & Remaining Amount */ ?>
                                            <tr><th class="bg-light">Paid Amount</th><td class="text-end fw-semibold text-success">${money(inv.paid_amount)}</td></tr>
                                            ${(() => {
                                                const notesStr = String(inv.notes || '');
                                                const cgMatch = notesStr.match(/Cash Given:\s*([0-9]+(?:\.[0-9]+)?)/i);
                                                const customerGiven = cgMatch ? Number(cgMatch[1]) : Number(inv.paid_amount || 0);
                                                const paidAmt = Number(inv.paid_amount || 0);
                                                const netAmt = Number(inv.net_amount || 0);
                                                const remainingAmt = Math.max(0, netAmt - paidAmt);
                                                const changeReturned = Math.max(0, customerGiven - paidAmt);
                                                let extra = `<tr><th class="bg-light">Customer Given Amount</th><td class="text-end fw-semibold">${money(customerGiven)}</td></tr>`;
                                                if (changeReturned > 0.009) {
                                                    extra += `<tr><th class="bg-light">Change Returned</th><td class="text-end fw-semibold text-info">${money(changeReturned)}</td></tr>`;
                                                }
                                                extra += `<tr><th class="bg-light">Remaining Amount</th><td class="text-end fw-bold ${remainingAmt > 0.009 ? 'text-danger' : 'text-success'}">${money(remainingAmt)}</td></tr>`;
                                                return extra;
                                            })()}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        `;
                    }
                })
                .catch(err => {
                    if (viewBody) {
                        viewBody.innerHTML = '<div class="alert alert-danger mb-0">' + esc(err?.message || 'Unable to load invoice details.') + '</div>';
                    }
                });
        });
    });

    document.querySelectorAll('[data-pos-void-bill]').forEach(btn => {
        btn.addEventListener('click', () => {
            const idInput = document.getElementById('voidPosInvoiceId');
            const noEl = document.getElementById('voidPosInvoiceNo');
            const custEl = document.getElementById('voidPosCustomerName');
            const netEl = document.getElementById('voidPosNetAmount');
            const reasonEl = document.getElementById('voidPosReasonInput');
            if (idInput) idInput.value = btn.dataset.invoiceId || '';
            if (noEl) noEl.textContent = btn.dataset.invoiceNo || '-';
            if (custEl) custEl.textContent = btn.dataset.customerName || '-';
            if (netEl) netEl.textContent = btn.dataset.netAmount || '-';
            if (reasonEl) reasonEl.value = 'Voided from POS billing overview';
        });
    });
})();
</script>
