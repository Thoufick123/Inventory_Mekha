<?php
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$activeTab = $activeTab ?? 'general';
$generalCfg = $settingsData['general'] ?? \App\Services\SettingsService::defaults()['general'];
$receiptPreviewCurrency = $escape($generalCfg['currency_symbol'] ?? '₹');
$receiptPreviewFooter = trim((string)($generalCfg['receipt_footer'] ?? ''));
if ($receiptPreviewFooter === '') {
    $receiptPreviewFooter = 'Thank you for shopping with us!';
}
$posCfg = $settingsData['pos'] ?? \App\Services\SettingsService::defaults()['pos'];
$receiptOptionLabels = [
    'receipt_show_customer' => 'Customer name & phone',
    'receipt_show_invoice_meta' => 'Invoice number & date',
    'receipt_show_payment' => 'Payment method & status',
    'receipt_show_mrp' => 'MRP column',
    'receipt_show_selling' => 'Selling price column',
    'receipt_show_gst' => 'GST column',
    'receipt_show_quantity' => 'Quantity column & total',
    'receipt_show_discounts' => 'Discount details',
    'receipt_show_tax_breakdown' => 'GST/tax breakdown',
    'receipt_show_shipping' => 'Shipping charge',
    'receipt_show_balance' => 'Advance & pending balance',
    'receipt_show_footer' => 'Receipt footer note',
];
$themeCfg = $settingsData['theme'] ?? \App\Services\SettingsService::defaults()['theme'];
$themePresets = $themePresets ?? \App\Services\SettingsService::presets();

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
                <a class="nav-link <?= $activeTab === 'general' ? 'active fw-semibold' : '' ?>" href="<?= \App\Core\Controller::url('/system/settings?tab=general') ?>">
                    <i class="bi bi-sliders me-1"></i> General
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link <?= $activeTab === 'pos' ? 'active fw-semibold' : '' ?>" href="<?= \App\Core\Controller::url('/system/settings?tab=pos') ?>">
                    <i class="bi bi-receipt me-1"></i> POS &amp; Receipt
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link <?= $activeTab === 'theme' ? 'active fw-semibold' : '' ?>" href="<?= \App\Core\Controller::url('/system/settings?tab=theme') ?>">
                    <i class="bi bi-palette me-1"></i> Colour Themes
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link <?= $activeTab === 'cash_flow' ? 'active fw-semibold' : '' ?>" href="<?= \App\Core\Controller::url('/system/settings?tab=cash_flow') ?>">
                    <i class="bi bi-cash-coin me-1"></i> Cash &amp; Flow Corrections
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link <?= $activeTab === 'backup' ? 'active fw-semibold' : '' ?>" href="<?= \App\Core\Controller::url('/system/settings?tab=backup') ?>">
                    <i class="bi bi-cloud-arrow-down me-1"></i> Data Backup
                </a>
            </li>
        </ul>
        <?php if ($activeTab === 'backup'): ?>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importBackupModal">
                <i class="bi bi-upload me-1"></i> Import / Restore
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#resetConcernDataModal">
                <i class="bi bi-trash3 me-1"></i> Reset Concern Data
            </button>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($activeTab === 'general'): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold"><i class="bi bi-sliders text-primary me-1"></i> General &amp; Branding Settings</h6>
            <small class="text-muted">Application title, currency, date format, and receipt footer preferences.</small>
        </div>
        <form method="post" action="<?= \App\Core\Controller::url('/system/settings/save') ?>" class="card-body">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <input type="hidden" name="setting_group" value="general">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="cfgAppName">Application Name</label>
                    <input type="text" class="form-control" id="cfgAppName" name="app_name" value="<?= $escape($generalCfg['app_name']) ?>" maxlength="80" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="cfgAppSubtitle">Sidebar Subtitle</label>
                    <input type="text" class="form-control" id="cfgAppSubtitle" name="app_subtitle" value="<?= $escape($generalCfg['app_subtitle']) ?>" maxlength="80">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold" for="cfgCurrency">Currency</label>
                    <input type="text" class="form-control" id="cfgCurrency" name="currency_symbol" value="<?= $escape($generalCfg['currency_symbol']) ?>" maxlength="10">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold" for="cfgDateFormat">Date Format</label>
                    <select class="form-select" id="cfgDateFormat" name="date_format">
                        <?php foreach (['d/m/y' => 'DD/MM/YY', 'd-m-Y' => 'DD-MM-YYYY', 'd M Y' => 'DD Mon YYYY', 'Y-m-d' => 'YYYY-MM-DD'] as $fmt => $lbl): ?>
                            <option value="<?= $escape($fmt) ?>" <?= ($generalCfg['date_format'] ?? 'd/m/y') === $fmt ? 'selected' : '' ?>><?= $escape($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label small fw-semibold" for="cfgReceiptFooter">Receipt Footer Note</label>
                    <input type="text" class="form-control" id="cfgReceiptFooter" name="receipt_footer" value="<?= $escape($generalCfg['receipt_footer']) ?>" maxlength="250">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="cfgExchangeDays">Return / Exchange Window (Days)</label>
                    <input type="number" class="form-control" id="cfgExchangeDays" name="exchange_window_days" min="0" max="365" value="<?= $escape($generalCfg['exchange_window_days']) ?>">
                </div>
            </div>
            <div class="mt-4 d-flex justify-content-end">
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2-circle me-1"></i> Save General Settings</button>
            </div>
        </form>
    </div>

    <?php elseif ($activeTab === 'pos'): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold"><i class="bi bi-receipt text-primary me-1"></i> POS Billing &amp; Thermal Receipt Preferences</h6>
            <small class="text-muted">Shift enforcement, GST defaults, net amount rounding, thermal print preferences, and a live receipt preview.</small>
        </div>
        <form method="post" action="<?= \App\Core\Controller::url('/system/settings/save') ?>" class="card-body">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <input type="hidden" name="setting_group" value="pos">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="form-check form-switch p-3 border rounded bg-light">
                        <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="cfgRequireShift" name="require_open_shift" value="1" <?= ($posCfg['require_open_shift'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="cfgRequireShift">Require Open Cashier Shift for POS Billing</label>
                        <div class="small text-muted mt-1">Block creating new POS bills when Cash &amp; Cash Flow shift is closed.</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-check form-switch p-3 border rounded bg-light">
                        <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="cfgThermalBold" name="thermal_bold" value="1" <?= ($posCfg['thermal_bold'] ?? '1') === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="cfgThermalBold">Bold Thermal Receipt Fonts</label>
                        <div class="small text-muted mt-1">Print all POS receipt lines in high-contrast bold monospace.</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold" for="cfgNetRound">Net Amount Rounding</label>
                    <select class="form-select" id="cfgNetRound" name="net_round_mode">
                        <option value="ceil" <?= ($posCfg['net_round_mode'] ?? 'ceil') === 'ceil' ? 'selected' : '' ?>>Ceil Round-Up (ceil())</option>
                        <option value="round" <?= ($posCfg['net_round_mode'] ?? '') === 'round' ? 'selected' : '' ?>>Nearest Rupee (round())</option>
                        <option value="exact" <?= ($posCfg['net_round_mode'] ?? '') === 'exact' ? 'selected' : '' ?>>Exact (2 Decimals)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold" for="cfgGstType">Default GST Type</label>
                    <select class="form-select" id="cfgGstType" name="default_gst_type">
                        <option value="both" <?= ($posCfg['default_gst_type'] ?? 'both') === 'both' ? 'selected' : '' ?>>Both CGST &amp; SGST</option>
                        <option value="igst" <?= ($posCfg['default_gst_type'] ?? '') === 'igst' ? 'selected' : '' ?>>IGST Only</option>
                        <option value="exempt" <?= ($posCfg['default_gst_type'] ?? '') === 'exempt' ? 'selected' : '' ?>>Exempt / No GST</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold" for="cfgGstMode">Default GST Mode</label>
                    <select class="form-select" id="cfgGstMode" name="default_gst_mode">
                        <option value="exclude" <?= ($posCfg['default_gst_mode'] ?? 'exclude') === 'exclude' ? 'selected' : '' ?>>Exclude GST (Add GST)</option>
                        <option value="include" <?= ($posCfg['default_gst_mode'] ?? '') === 'include' ? 'selected' : '' ?>>Include GST</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold" for="cfgThermalWidth">Thermal Roll Width</label>
                    <select class="form-select" id="cfgThermalWidth" name="thermal_width_mm">
                        <option value="80" <?= ($posCfg['thermal_width_mm'] ?? '80') === '80' ? 'selected' : '' ?>>80mm (POS80)</option>
                        <option value="58" <?= ($posCfg['thermal_width_mm'] ?? '') === '58' ? 'selected' : '' ?>>58mm (POS58)</option>
                    </select>
                </div>
            </div>

            <?php
            $fyInfo = $businessYearInfo ?? \App\Services\NumberSeries::getBusinessYearInfo();
            $fyLabel = $fyInfo['fy_full'] ?? '';
            $fyShort = $fyInfo['fy_short'] ?? '';
            $fyRange = (!empty($fyInfo['start_date']) && !empty($fyInfo['end_date']))
                ? (date('d M Y', strtotime($fyInfo['start_date'])) . ' - ' . date('d M Y', strtotime($fyInfo['end_date'])))
                : '';
            $monthNames = [
                1 => 'January (Jan - Dec)',
                4 => 'April (Apr - Mar / Indian FY)',
                7 => 'July (Jul - Jun)',
                10 => 'October (Oct - Sep)',
            ];
            $curFyMonth = (int)($posCfg['business_year_start_month'] ?? 4);
            $curPadding = (int)($posCfg['bill_no_padding'] ?? 2);
            $curCounterFmt = (string)($posCfg['bill_format_counter'] ?? '{CONCERN}-{FY}-{NO}');
            $curOnlineFmt = (string)($posCfg['bill_format_online'] ?? '{CONCERN}-ONL-{FY}-{NO}');
            ?>
            <div class="border rounded p-3 mt-3 bg-light">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <div class="fw-bold text-dark"><i class="bi bi-calendar-range text-primary me-1"></i> Business Year Bill Numbering &amp; Dynamic Format</div>
                        <div class="small text-muted">Counts automatically reset to 1 when a new business year starts. Placeholders: <code>{CONCERN}</code>, <code>{FY}</code> (<?= $escape($fyShort) ?>), <code>{YYYY}</code> (<?= $escape($fyLabel) ?>), <code>{NO}</code>.</div>
                    </div>
                    <span class="badge text-bg-primary">Active Business Year: <?= $escape($fyLabel) ?> (<?= $escape($fyRange) ?>)</span>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cfgFyStartMonth">Business Year Starts</label>
                        <select class="form-select" id="cfgFyStartMonth" name="business_year_start_month">
                            <?php foreach ($monthNames as $mNum => $mLabel): ?>
                                <option value="<?= $mNum ?>" <?= $curFyMonth === $mNum ? 'selected' : '' ?>><?= $escape($mLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cfgBillPadding">Number Padding (Digits)</label>
                        <select class="form-select" id="cfgBillPadding" name="bill_no_padding">
                            <?php foreach ([2, 3, 4, 5] as $padOpt): ?>
                                <option value="<?= $padOpt ?>" <?= $curPadding === $padOpt ? 'selected' : '' ?>><?= $padOpt ?> digits (e.g. <?= str_pad('1', $padOpt, '0', STR_PAD_LEFT) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cfgCounterFmt">Counter Bill Format</label>
                        <input type="text" class="form-control font-monospace" id="cfgCounterFmt" name="bill_format_counter" value="<?= $escape($curCounterFmt) ?>" maxlength="50" placeholder="{CONCERN}-{FY}-{NO}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="cfgOnlineFmt">Online Bill Format</label>
                        <input type="text" class="form-control font-monospace" id="cfgOnlineFmt" name="bill_format_online" value="<?= $escape($curOnlineFmt) ?>" maxlength="50" placeholder="{CONCERN}-ONL-{FY}-{NO}">
                    </div>
                </div>
                <?php if (!empty($billSeriesRows)): ?>
                <div class="table-responsive mt-3 bg-white border rounded">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Concern</th>
                                <th style="width: 170px;">Counter Next Count</th>
                                <th>Counter Preview</th>
                                <th style="width: 170px;">Online Next Count</th>
                                <th>Online Preview</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($billSeriesRows as $sr): ?>
                                <?php
                                $sCid = (int)$sr['concern_id'];
                                $sCode = (string)$sr['code'];
                                $cNext = (int)$sr['counter_next'];
                                $oNext = (int)$sr['online_next'];
                                $cPreview = \App\Services\NumberSeries::formatInvoiceParts($sCode, 'INVOICE', $cNext)['formatted'];
                                $oPreview = \App\Services\NumberSeries::formatInvoiceParts($sCode, 'ONLINE_INVOICE', $oNext)['formatted'];
                                ?>
                                <tr class="bill-series-row" data-concern-code="<?= $escape($sCode) ?>">
                                    <td class="fw-semibold"><?= $escape($sr['name']) ?> <span class="text-muted small font-monospace">(<?= $escape($sCode) ?>)</span></td>
                                    <td>
                                        <input type="number" min="1" step="1" class="form-control form-control-sm bill-next-input" data-type="counter" name="next_bill_no[<?= $sCid ?>][INVOICE]" value="<?= $cNext ?>">
                                    </td>
                                    <td><code class="bill-preview-counter text-primary fw-semibold"><?= $escape($cPreview) ?></code></td>
                                    <td>
                                        <input type="number" min="1" step="1" class="form-control form-control-sm bill-next-input" data-type="online" name="next_bill_no[<?= $sCid ?>][ONLINE_INVOICE]" value="<?= $oNext ?>">
                                    </td>
                                    <td><code class="bill-preview-online text-success fw-semibold"><?= $escape($oPreview) ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
            <div class="row g-3 mt-2">
                <div class="col-lg-5">
                    <div class="border rounded p-3 h-100">
                        <div class="fw-semibold mb-2"><i class="bi bi-toggles text-primary me-1"></i> Receipt fields</div>
                        <div class="row g-2">
                            <?php foreach ($receiptOptionLabels as $key => $label): ?>
                                <div class="col-sm-6">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input receipt-option" type="checkbox" role="switch" id="cfg_<?= $escape($key) ?>" name="<?= $escape($key) ?>" value="1" <?= ($posCfg[$key] ?? '1') === '1' ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="cfg_<?= $escape($key) ?>"><?= $escape($label) ?></label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="small text-muted mt-2">Changes preview immediately and apply to POS thermal receipts after saving.</div>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="border rounded p-3 h-100 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="fw-semibold"><i class="bi bi-eye text-primary me-1"></i> Live thermal receipt preview</div>
                            <span class="badge text-bg-secondary" id="posReceiptPreviewWidth"><?= $escape($posCfg['thermal_width_mm'] ?? '80') ?>mm</span>
                        </div>
                        <div class="d-flex justify-content-center overflow-auto">
                            <div id="posReceiptPreview" class="bg-white border shadow-sm p-3 font-monospace small text-dark" style="width: 100%; max-width: <?= ($posCfg['thermal_width_mm'] ?? '80') === '58' ? '260px' : '360px' ?>; font-weight: <?= ($posCfg['thermal_bold'] ?? '1') === '1' ? '700' : '400' ?>;">
                                <div class="text-center border-bottom pb-2">
                                    <div class="fw-bold">GRM INVENTORY</div>
                                    <div>Retail Store Outlet</div><div>GSTIN: 33AAACG1234F1Z8</div><div>TAX INVOICE / RETAIL RECEIPT</div>
                                </div>
                                <div class="py-2 border-bottom receipt-preview-section" data-receipt-option="receipt_show_customer">
                                    <div>Customer: Sample Customer</div><div>Phone: 98765 43210</div>
                                </div>
                                <div class="py-2 border-bottom receipt-preview-section" data-receipt-option="receipt_show_invoice_meta">
                                    <div>Inv No: POS-000123</div><div>Date: 07/12/26</div>
                                </div>
                                <div class="py-2 border-bottom receipt-preview-section" data-receipt-option="receipt_show_payment">Payment: CASH (PAID)</div>
                                <div class="py-2 border-bottom">
                                    <table class="w-100" style="table-layout: fixed;">
                                        <thead><tr class="border-bottom"><th>Item</th><th class="text-center receipt-preview-section" data-receipt-option="receipt_show_quantity">Qty</th><th class="text-end receipt-preview-section" data-receipt-option="receipt_show_mrp">MRP</th><th class="text-end receipt-preview-section" data-receipt-option="receipt_show_selling">Selling</th><th class="text-end receipt-preview-section" data-receipt-option="receipt_show_gst">GST</th><th class="text-end">Bill Amt</th></tr></thead>
                                        <tbody><tr><td>Sample Item</td><td class="text-center receipt-preview-section" data-receipt-option="receipt_show_quantity">1</td><td class="text-end receipt-preview-section" data-receipt-option="receipt_show_mrp"><?= $receiptPreviewCurrency ?>500</td><td class="text-end receipt-preview-section" data-receipt-option="receipt_show_selling"><?= $receiptPreviewCurrency ?>450</td><td class="text-end receipt-preview-section" data-receipt-option="receipt_show_gst">5%</td><td class="text-end"><?= $receiptPreviewCurrency ?>472.50</td></tr></tbody>
                                    </table>
                                </div>
                                <div class="py-2 border-bottom">
                                    <div class="d-flex justify-content-between receipt-preview-section" data-receipt-option="receipt_show_quantity"><span>Total Qty:</span><span>1</span></div>
                                    <div class="d-flex justify-content-between receipt-preview-section" data-receipt-option="receipt_show_discounts"><span>Discount:</span><span><?= $receiptPreviewCurrency ?>50.00</span></div>
                                    <div class="d-flex justify-content-between"><span>Taxable Subtotal:</span><span><?= $receiptPreviewCurrency ?>450.00</span></div>
                                    <div class="d-flex justify-content-between receipt-preview-section" data-receipt-option="receipt_show_tax_breakdown"><span>CGST + SGST:</span><span><?= $receiptPreviewCurrency ?>22.50</span></div>
                                    <div class="d-flex justify-content-between receipt-preview-section" data-receipt-option="receipt_show_shipping"><span>Shipping:</span><span><?= $receiptPreviewCurrency ?>0.00</span></div>
                                    <hr class="my-1"><div class="d-flex justify-content-between fw-bold"><span>NET AMOUNT:</span><span><?= $receiptPreviewCurrency ?>473</span></div>
                                    <div class="d-flex justify-content-between receipt-preview-section" data-receipt-option="receipt_show_balance"><span>Advance / Pending:</span><span><?= $receiptPreviewCurrency ?>473 / <?= $receiptPreviewCurrency ?>0</span></div>
                                </div>
                                <div class="text-center pt-2 receipt-preview-section" data-receipt-option="receipt_show_footer"><?= $escape($receiptPreviewFooter) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-4 d-flex justify-content-end">
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2-circle me-1"></i> Save POS Settings</button>
            </div>
        </form>
    </div>
    <script>
    (() => {
        const preview = document.getElementById('posReceiptPreview');
        const widthSelect = document.getElementById('cfgThermalWidth');
        const boldToggle = document.getElementById('cfgThermalBold');
        const widthBadge = document.getElementById('posReceiptPreviewWidth');
        if (!preview || !widthSelect || !boldToggle || !widthBadge) return;

        const updateReceiptPreview = () => {
            document.querySelectorAll('.receipt-preview-section[data-receipt-option]').forEach((section) => {
                const option = document.getElementById('cfg_' + section.dataset.receiptOption);
                section.classList.toggle('d-none', Boolean(option && !option.checked));
            });
            const width = widthSelect.value === '58' ? '58' : '80';
            preview.style.maxWidth = width === '58' ? '260px' : '360px';
            preview.style.fontWeight = boldToggle.checked ? '700' : '400';
            widthBadge.textContent = width + 'mm';
        };
        document.querySelectorAll('.receipt-option').forEach((option) => option.addEventListener('change', updateReceiptPreview));
        widthSelect.addEventListener('change', updateReceiptPreview);
        boldToggle.addEventListener('change', updateReceiptPreview);
        updateReceiptPreview();

        const fySelect = document.getElementById('cfgFyStartMonth');
        const padSelect = document.getElementById('cfgBillPadding');
        const counterFmtEl = document.getElementById('cfgCounterFmt');
        const onlineFmtEl = document.getElementById('cfgOnlineFmt');
        const computeFyLabels = (startMonth) => {
            const now = new Date();
            const y = now.getFullYear();
            const m = now.getMonth() + 1;
            if (startMonth === 1) {
                return { short: String(y).slice(-2), full: String(y) };
            }
            const startY = m >= startMonth ? y : y - 1;
            const endY = startY + 1;
            return {
                short: String(startY).slice(-2) + '-' + String(endY).slice(-2),
                full: String(startY) + '-' + String(endY).slice(-2),
            };
        };
        const formatBillPreview = (tpl, concernCode, fy, num, pad) => {
            let t = (tpl || '').trim() || '{CONCERN}-{FY}-{NO}';
            if (!t.includes('{NO}')) t = t.replace(/-+$/, '') + '-{NO}';
            const fullCode = (concernCode || 'INV').trim().toUpperCase().replace(/-+$/, '') || 'INV';
            const shortCode = fullCode.replace(/^CON-/, '') || fullCode;
            const numStr = String(Math.max(1, parseInt(num || '1', 10) || 1)).padStart(pad, '0');
            return t
                .replace(/\{CONCERN_FULL\}/g, fullCode)
                .replace(/\{CONCERN\}/g, shortCode)
                .replace(/\{FY\}/g, fy.short)
                .replace(/\{YYYY\}/g, fy.full)
                .replace(/\{NO\}/g, numStr);
        };
        const updateBillSeriesPreview = () => {
            const startMonth = parseInt(fySelect?.value || '4', 10) || 4;
            const pad = parseInt(padSelect?.value || '2', 10) || 2;
            const fy = computeFyLabels(startMonth);
            document.querySelectorAll('.bill-series-row').forEach((row) => {
                const code = row.dataset.concernCode || 'INV';
                const cInput = row.querySelector('.bill-next-input[data-type="counter"]');
                const oInput = row.querySelector('.bill-next-input[data-type="online"]');
                const cPrev = row.querySelector('.bill-preview-counter');
                const oPrev = row.querySelector('.bill-preview-online');
                if (cPrev && cInput) cPrev.textContent = formatBillPreview(counterFmtEl?.value, code, fy, cInput.value, pad);
                if (oPrev && oInput) oPrev.textContent = formatBillPreview(onlineFmtEl?.value, code, fy, oInput.value, pad);
            });
        };
        [fySelect, padSelect, counterFmtEl, onlineFmtEl].forEach((el) => {
            if (el) el.addEventListener('input', updateBillSeriesPreview);
            if (el) el.addEventListener('change', updateBillSeriesPreview);
        });
        document.querySelectorAll('.bill-next-input').forEach((el) => {
            el.addEventListener('input', updateBillSeriesPreview);
            el.addEventListener('change', updateBillSeriesPreview);
        });
        updateBillSeriesPreview();
    })();
    </script>

    <?php elseif ($activeTab === 'theme'): ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-palette text-primary me-1"></i> Dynamic Colour Themes</h6>
                        <small class="text-muted">Choose a built-in preset or customize sidebar, accent, and background colours.</small>
                    </div>
                    <form method="post" action="<?= \App\Core\Controller::url('/system/settings/reset-theme') ?>" class="d-inline">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i> Reset Default</button>
                    </form>
                </div>
                <form method="post" action="<?= \App\Core\Controller::url('/system/settings/save') ?>" class="card-body" id="themeSettingsForm">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="setting_group" value="theme">
                    <input type="hidden" name="preset" id="themePresetInput" value="<?= $escape($themeCfg['preset'] ?? 'default') ?>">

                    <div class="mb-4">
                        <label class="form-label small fw-semibold text-muted text-uppercase">Quick Theme Presets</label>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($themePresets as $pKey => $pVals): ?>
                                <button type="button"
                                        class="btn btn-sm border d-flex align-items-center gap-2 theme-preset-btn <?= ($themeCfg['preset'] ?? '') === $pKey ? 'border-dark fw-bold shadow-sm' : 'bg-white' ?>"
                                        data-preset="<?= $escape($pKey) ?>"
                                        data-colors="<?= $escape(json_encode($pVals)) ?>">
                                    <span class="rounded-circle d-inline-block" style="width: 14px; height: 14px; background: <?= $escape($pVals['primary']) ?>;"></span>
                                    <span class="rounded-circle d-inline-block" style="width: 14px; height: 14px; background: <?= $escape($pVals['sidebar_bg']) ?>;"></span>
                                    <span><?= $escape($pVals['label']) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="row g-3">
                        <?php
                        $colorFields = [
                            'primary'        => 'Primary Accent',
                            'primary_hover'  => 'Primary Hover',
                            'sidebar_bg'     => 'Sidebar Background',
                            'sidebar_hover'  => 'Sidebar Hover',
                            'sidebar_active' => 'Sidebar Active Tab',
                            'page_bg'        => 'Page Background',
                        ];
                        foreach ($colorFields as $cKey => $cLabel):
                            $cVal = $themeCfg[$cKey] ?? '#2563eb';
                        ?>
                        <div class="col-sm-6 col-md-4">
                            <label class="form-label small fw-semibold" for="themeColor_<?= $cKey ?>"><?= $escape($cLabel) ?></label>
                            <div class="input-group input-group-sm">
                                <input type="color" class="form-control form-control-color theme-color-picker" id="themeColor_<?= $cKey ?>" name="<?= $cKey ?>" value="<?= $escape($cVal) ?>" data-target-var="<?= $cKey ?>">
                                <input type="text" class="form-control font-monospace theme-hex-display" value="<?= $escape(strtoupper($cVal)) ?>" maxlength="7" data-picker="themeColor_<?= $cKey ?>">
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2-circle me-1"></i> Apply &amp; Save Theme</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-eye text-primary me-1"></i> Live Theme Preview</h6>
                </div>
                <div class="card-body">
                    <div class="border rounded-3 overflow-hidden d-flex" style="height: 220px;">
                        <div id="themePreviewSidebar" class="p-2 d-flex flex-column gap-1" style="width: 110px; background: <?= $escape($themeCfg['sidebar_bg']) ?>;">
                            <div class="text-white fw-bold small mb-2 px-1">Menu</div>
                            <div id="themePreviewActiveItem" class="rounded px-2 py-1 small text-white fw-semibold" style="background: <?= $escape($themeCfg['sidebar_active']) ?>;">Settings</div>
                            <div class="rounded px-2 py-1 small" style="color: #94a3b8;">POS Billing</div>
                            <div class="rounded px-2 py-1 small" style="color: #94a3b8;">Stocks</div>
                        </div>
                        <div id="themePreviewCanvas" class="flex-grow-1 p-3" style="background: <?= $escape($themeCfg['page_bg']) ?>;">
                            <div class="bg-white rounded border p-2 mb-2">
                                <div class="small fw-bold text-dark">Sample Card</div>
                                <div class="text-muted" style="font-size: 0.72rem;">Live preview updates as you pick colours.</div>
                            </div>
                            <button type="button" id="themePreviewBtn" class="btn btn-sm text-white" style="background: <?= $escape($themeCfg['primary']) ?>;">Primary Button</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function() {
        const presetInput = document.getElementById('themePresetInput');
        const previewSidebar = document.getElementById('themePreviewSidebar');
        const previewActive = document.getElementById('themePreviewActiveItem');
        const previewCanvas = document.getElementById('themePreviewCanvas');
        const previewBtn = document.getElementById('themePreviewBtn');

        function updatePreview() {
            const p = document.getElementById('themeColor_primary')?.value || '#2563eb';
            const sb = document.getElementById('themeColor_sidebar_bg')?.value || '#0f172a';
            const sa = document.getElementById('themeColor_sidebar_active')?.value || '#2563eb';
            const pg = document.getElementById('themeColor_page_bg')?.value || '#f8fafc';
            if (previewSidebar) previewSidebar.style.background = sb;
            if (previewActive) previewActive.style.background = sa;
            if (previewCanvas) previewCanvas.style.background = pg;
            if (previewBtn) previewBtn.style.background = p;
        }

        document.querySelectorAll('.theme-preset-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const cols = JSON.parse(btn.dataset.colors || '{}');
                if (presetInput) presetInput.value = btn.dataset.preset || 'custom';
                ['primary', 'primary_hover', 'sidebar_bg', 'sidebar_hover', 'sidebar_active', 'page_bg'].forEach(k => {
                    const picker = document.getElementById('themeColor_' + k);
                    if (picker && cols[k]) {
                        picker.value = cols[k];
                        const hexEl = document.querySelector(`.theme-hex-display[data-picker="themeColor_${k}"]`);
                        if (hexEl) hexEl.value = cols[k].toUpperCase();
                    }
                });
                document.querySelectorAll('.theme-preset-btn').forEach(b => b.classList.remove('border-dark', 'fw-bold', 'shadow-sm'));
                btn.classList.add('border-dark', 'fw-bold', 'shadow-sm');
                updatePreview();
            });
        });

        document.querySelectorAll('.theme-color-picker').forEach(picker => {
            picker.addEventListener('input', () => {
                if (presetInput) presetInput.value = 'custom';
                const hexEl = document.querySelector(`.theme-hex-display[data-picker="${picker.id}"]`);
                if (hexEl) hexEl.value = picker.value.toUpperCase();
                updatePreview();
            });
        });

        document.querySelectorAll('.theme-hex-display').forEach(hexInput => {
            hexInput.addEventListener('input', () => {
                const v = hexInput.value.trim();
                if (/^#[0-9a-fA-F]{6}$/.test(v)) {
                    const picker = document.getElementById(hexInput.dataset.picker);
                    if (picker) picker.value = v.toLowerCase();
                    if (presetInput) presetInput.value = 'custom';
                    updatePreview();
                }
            });
        });
    })();
    </script>

    <?php elseif ($activeTab === 'cash_flow'): ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold"><i class="bi bi-cash-coin text-primary me-1"></i> Cash &amp; Flow Amount Corrections</h6>
            <small class="text-muted">Dynamically adjust cash/bank account balances and open cashier shift floats. Every adjustment posts an audited ledger entry in Cash &amp; Cash Flow.</small>
        </div>
        <form method="post" action="<?= \App\Core\Controller::url('/system/settings/cash-correction') ?>" class="card-body">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">

            <div class="mb-3">
                <label class="form-label small fw-semibold" for="cfgCashCorrectionReason">Correction Reason / Note</label>
                <input type="text" class="form-control" id="cfgCashCorrectionReason" name="correction_reason" maxlength="220" placeholder="e.g. Opening cash reconciliation / Bank settlement adjustment">
            </div>

            <div class="fw-semibold small text-uppercase text-secondary mb-2">1. Cash &amp; Bank Account Balances</div>
            <div class="table-responsive border rounded mb-4">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Concern</th>
                            <th>Account</th>
                            <th>Type</th>
                            <th class="text-end">Current Balance</th>
                            <th style="width: 190px;">Corrected Balance</th>
                            <th class="text-end">Adjustment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($cashAccounts)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">No active cash or bank accounts found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($cashAccounts as $acc): ?>
                                <?php $bal = (float)$acc['balance']; ?>
                                <tr class="cash-corr-row" data-current="<?= number_format($bal, 2, '.', '') ?>">
                                    <td class="fw-semibold"><?= $escape($acc['concern_name']) ?> <span class="text-muted small font-monospace">(<?= $escape($acc['concern_code']) ?>)</span></td>
                                    <td><?= $escape($acc['name']) ?></td>
                                    <td><span class="badge bg-light text-dark border text-uppercase"><?= $escape($acc['account_type']) ?></span></td>
                                    <td class="text-end font-monospace fw-semibold">₹<?= number_format($bal, 2) ?></td>
                                    <td>
                                        <input type="number" step="0.01" class="form-control form-control-sm font-monospace cash-corr-input" name="account_balance[<?= (int)$acc['id'] ?>]" value="<?= number_format($bal, 2, '.', '') ?>">
                                    </td>
                                    <td class="text-end"><span class="badge bg-light text-muted border cash-corr-diff">No change</span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($openShifts)): ?>
            <div class="fw-semibold small text-uppercase text-secondary mb-2">2. Cashier Shift Starting &amp; Closing Float (Open &amp; Closed Shifts)</div>
            <div class="table-responsive border rounded mb-4">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Concern</th>
                            <th>Shift No.</th>
                            <th>Status</th>
                            <th>Staff</th>
                            <th style="width: 170px;">Starting Float</th>
                            <th style="width: 170px;">Closing Float</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($openShifts as $sh): ?>
                            <?php
                            $fl = (float)$sh['starting_float'];
                            $isClosed = ($sh['status'] ?? '') === 'closed';
                            $cl = $sh['closing_float'] !== null ? (float)$sh['closing_float'] : null;
                            ?>
                            <tr>
                                <td class="fw-semibold"><?= $escape($sh['concern_name']) ?> <span class="text-muted small font-monospace">(<?= $escape($sh['concern_code']) ?>)</span></td>
                                <td class="font-monospace"><?= $escape($sh['shift_no']) ?></td>
                                <td>
                                    <span class="badge <?= $isClosed ? 'bg-secondary' : 'bg-success' ?> text-uppercase"><?= $escape($sh['status'] ?? 'open') ?></span>
                                </td>
                                <td><?= $escape($sh['staff_name'] ?: '-') ?></td>
                                <td>
                                    <input type="number" min="0" step="0.01" class="form-control form-control-sm font-monospace" name="shift_float[<?= (int)$sh['id'] ?>]" value="<?= number_format($fl, 2, '.', '') ?>">
                                </td>
                                <td>
                                    <?php if ($isClosed): ?>
                                        <input type="number" min="0" step="0.01" class="form-control form-control-sm font-monospace" name="shift_closing_float[<?= (int)$sh['id'] ?>]" value="<?= number_format((float)($cl ?? 0), 2, '.', '') ?>">
                                    <?php else: ?>
                                        <span class="text-muted small">Open (not closed)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2-circle me-1"></i> Apply Cash &amp; Flow Corrections</button>
            </div>
        </form>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h6 class="mb-0 fw-bold"><i class="bi bi-clock-history text-secondary me-1"></i> Recent Cash &amp; Flow Corrections</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Concern</th>
                        <th>Account</th>
                        <th>Type</th>
                        <th class="text-end">Amount</th>
                        <th>Description</th>
                        <th>By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentCashCorrections)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">No cash &amp; flow corrections recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentCashCorrections as $rc): ?>
                            <tr>
                                <td class="text-nowrap"><?= $escape(date('d M Y', strtotime((string)$rc['txn_date']))) ?></td>
                                <td class="fw-semibold"><?= $escape($rc['concern_name']) ?></td>
                                <td><?= $escape($rc['account_name']) ?></td>
                                <td>
                                    <span class="badge <?= $rc['type'] === 'credit' ? 'bg-success' : 'bg-danger' ?> text-uppercase"><?= $escape($rc['type']) ?></span>
                                </td>
                                <td class="text-end font-monospace fw-semibold">₹<?= number_format((float)$rc['amount'], 2) ?></td>
                                <td><?= $escape($rc['description'] ?: '-') ?></td>
                                <td><?= $escape($rc['created_by_name'] ?: 'System') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
    (() => {
        document.querySelectorAll('.cash-corr-row').forEach((row) => {
            const current = parseFloat(row.dataset.current || '0') || 0;
            const input = row.querySelector('.cash-corr-input');
            const badge = row.querySelector('.cash-corr-diff');
            if (!input || !badge) return;
            const updateDiff = () => {
                const target = parseFloat(input.value);
                if (Number.isNaN(target)) {
                    badge.className = 'badge bg-light text-muted border cash-corr-diff';
                    badge.textContent = 'Invalid';
                    return;
                }
                const diff = Math.round((target - current) * 100) / 100;
                if (Math.abs(diff) < 0.01) {
                    badge.className = 'badge bg-light text-muted border cash-corr-diff';
                    badge.textContent = 'No change';
                } else if (diff > 0) {
                    badge.className = 'badge bg-success-subtle text-success border border-success-subtle cash-corr-diff';
                    badge.textContent = '+₹' + diff.toFixed(2) + ' (Credit)';
                } else {
                    badge.className = 'badge bg-danger-subtle text-danger border border-danger-subtle cash-corr-diff';
                    badge.textContent = '-₹' + Math.abs(diff).toFixed(2) + ' (Debit)';
                }
            };
            input.addEventListener('input', updateDiff);
            input.addEventListener('change', updateDiff);
        });
    })();
    </script>

    <?php else: ?>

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
<?php endif; ?>
</div>
