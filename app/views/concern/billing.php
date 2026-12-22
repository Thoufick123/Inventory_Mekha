<?php
$posPaymentMethodLabels = [
    'cash' => 'CASH',
    'upi' => 'UPI / QR',
    'card' => 'CARD / POS',
    'split' => 'CASH + UPI',
    'bank_transfer' => 'BANK TRANSFER',
    'credit' => 'CREDIT',
];
$posPaymentMethodLabel = static function ($method) use ($posPaymentMethodLabels): string {
    $key = strtolower(trim((string) $method));
    return $posPaymentMethodLabels[$key] ?? strtoupper(str_replace('_', ' ', $key));
};
$canEditBilledPrice = $canEditBilledPrice ?? \App\Core\Auth::can('billing', 'edit_price');
$posCfg = $posSettings ?? \App\Services\SettingsService::getGroup('pos');
$genCfg = $generalSettings ?? \App\Services\SettingsService::getGroup('general');
$currencySym = (string) ($genCfg['currency_symbol'] ?? '₹');
$dateFmt = (string) ($genCfg['date_format'] ?? 'd/m/y');
$receiptFooter = trim((string) ($genCfg['receipt_footer'] ?? 'Thank you for shopping with us!'));
$defaultGstType = (string) ($posCfg['default_gst_type'] ?? 'both');
$defaultGstMode = (string) ($posCfg['default_gst_mode'] ?? 'include');
$netRoundMode = (string) ($posCfg['net_round_mode'] ?? 'ceil');
$thermalWidthMm = ($posCfg['thermal_width_mm'] ?? '80') === '58' ? '58' : '80';
$thermalBold = ($posCfg['thermal_bold'] ?? '1') === '1';
$thermalWeight = $thermalBold ? '700' : '400';
$receiptOptionKeys = [
    'receipt_show_customer',
    'receipt_show_invoice_meta',
    'receipt_show_payment',
    'receipt_show_mrp',
    'receipt_show_selling',
    'receipt_show_gst',
    'receipt_show_quantity',
    'receipt_show_discounts',
    'receipt_show_tax_breakdown',
    'receipt_show_shipping',
    'receipt_show_balance',
    'receipt_show_footer',
];
$receiptOptions = [];
foreach ($receiptOptionKeys as $receiptOptionKey) {
    $receiptOptions[$receiptOptionKey] = ($posCfg[$receiptOptionKey] ?? '1') === '1';
}
$formatNetAmount = static function (float $amount) use ($netRoundMode): string {
    if ($netRoundMode === 'round') {
        return number_format(round($amount), 0);
    }
    if ($netRoundMode === 'exact') {
        return number_format($amount, 2);
    }
    return number_format(ceil($amount), 0);
};
?>
<div class="container-fluid px-0">
    <!-- Export Intelligence Toolbar -->
    <?php
    $exportTitle = 'Export POS Sales Invoices (Excel & PDF)';
    $exportSubtitle = 'Download POS store transactions, register sales receipts, tax breakdowns & cashier collections';
    $exportUrl = \App\Core\Controller::url('/m/billing/export');
    $prefix = 'pos_bill_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <!-- Main Terminal Grid (Left: Customer & Coupons, Right: Scanner & Sale Details) -->
    <link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/billing.css') ?>">
    <form id="pos_billing_form" action="<?= \App\Core\Controller::url(!empty($editData) ? '/m/billing/update' : '/m/billing/complete') ?>" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="cart_items_json" id="cart_items_json" value="[]">
        <input type="hidden" name="payment_method" id="input_payment_method" value="<?= htmlspecialchars($editData['payment_method'] ?? 'cash', ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="invoice_id" id="editing_invoice_id" value="<?= (int) ($editData['id'] ?? 0) ?>">

        <?php if (!empty($editData)): ?>
        <div class="alert alert-warning border-warning-subtle mb-3">
            <strong>Editing <?= htmlspecialchars($editData['invoice_no'], ENT_QUOTES, 'UTF-8') ?>.</strong>
            Current catalog prices and GST rates will be used. Previously saved item discounts and coupons are not carried forward automatically; review the new total before saving.
        </div>
        <?php endif; ?>

        <div class="row g-2">
            <!-- ============================================== -->
            <!-- LEFT COLUMN: CUSTOMER DETAILS & COUPONS -->
            <!-- ============================================== -->
            <div class="col-lg-5">
                <!-- Customer & Billed By Card (Image 1) -->
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-2" style="border: 1px solid #e2e8f0 !important;">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-person-vcard text-primary fs-5"></i>
                            <div>
                                <h6 class="fw-bold text-dark mb-0">Customer & Billed By</h6>
                                <span class="text-muted" style="font-size: 0.76rem;">Mandatory fields marked with *</span>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-pill px-2 py-1 fw-bold" style="background: #fee2e2; color: #ef4444; font-size: 0.74rem;">
                                * Name, Phone
                            </span>
                            <span id="customer_history_badge" class="badge rounded-pill px-2 py-1 fw-bold bg-success-subtle text-success border border-success-subtle d-none" style="font-size: 0.74rem;">
                                <i class="bi bi-check-circle me-1"></i><span id="customer_history_badge_text">Saved</span>
                            </span>
                        </div>
                    </div>

                    <div class="row g-2 mb-2 align-items-end">
                        <?php if (!\App\Core\Auth::concernId() && !empty($selectedCid)): ?>
                            <input type="hidden" name="bill_concern_id" value="<?= (int)$selectedCid ?>">
                        <?php endif; ?>
                        <?php if (empty($selectedCid) && !empty($concernsList)): ?>
                        <div class="col-12">
                            <label for="pos_bill_concern" class="form-label text-secondary small fw-bold mb-1">BILL CONCERN *</label>
                            <select name="bill_concern_id" id="pos_bill_concern" class="form-select" required style="border-radius: 8px; font-size: 0.88rem;">
                                <option value="">-- Select Concern for this Bill --</option>
                                <?php foreach ($concernsList as $conOpt): ?>
                                    <option value="<?= (int)$conOpt['id'] ?>" <?= (!empty($editData) && (int)($editData['concern_id'] ?? 0) === (int)$conOpt['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($conOpt['name']) ?> (<?= htmlspecialchars($conOpt['code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <label class="form-label text-secondary small fw-bold mb-1">BILLING FOR</label>
                            <div class="d-flex gap-2" id="billing_party_buttons" role="group" aria-label="Billing party type">
                                <button type="button" class="btn btn-sm <?= !empty($editData) && $editData['billing_party_type'] === 'company' ? 'btn-outline-primary' : 'btn-primary active' ?> flex-fill" data-billing-party="customer">
                                    <i class="bi bi-person me-1"></i> Customer
                                </button>
                                <button type="button" class="btn btn-sm <?= !empty($editData) && $editData['billing_party_type'] === 'company' ? 'btn-primary active' : 'btn-outline-primary' ?> flex-fill" data-billing-party="company">
                                    <i class="bi bi-buildings me-1"></i> Company / Bulk
                                </button>
                            </div>
                            <select name="billing_party_type" id="billing_party_type" class="d-none" required aria-hidden="true">
                                <option value="customer" <?= empty($editData) || $editData['billing_party_type'] === 'customer' ? 'selected' : '' ?>>Customer</option>
                                <option value="company" <?= !empty($editData) && $editData['billing_party_type'] === 'company' ? 'selected' : '' ?>>Company / Bulk</option>
                            </select>
                        </div>
                        <div class="col-12" id="customer_channel_wrap">
                            <label for="pos_customer_channel" class="form-label text-secondary small fw-bold mb-1">CUSTOMER CHANNEL / SOURCE *</label>
                            <div class="input-group flex-nowrap">
                                <span class="input-group-text bg-light text-primary"><i class="bi bi-diagram-3"></i></span>
                                <select name="customer_channel" id="pos_customer_channel" class="d-none">
                                    <?php
                                    $channelsList = !empty($customerChannels) ? $customerChannels : [
                                        ['id' => 0, 'channel_key' => 'direct', 'channel_name' => 'Direct Customer', 'is_order_channel' => 0, 'is_default' => 1],
                                        ['id' => 0, 'channel_key' => 'website', 'channel_name' => 'Website Customer', 'is_order_channel' => 1, 'is_default' => 0],
                                        ['id' => 0, 'channel_key' => 'whatsapp', 'channel_name' => 'WhatsApp Customer', 'is_order_channel' => 1, 'is_default' => 0],
                                    ];
                                    $initialChannelName = $channelsList[0]['channel_name'] ?? 'Direct Customer';
                                    $hasDirectDefault = false;
                                    foreach ($channelsList as $chCheck) {
                                        if ($chCheck['channel_key'] === 'direct') {
                                            $hasDirectDefault = true;
                                            $initialChannelName = $chCheck['channel_name'];
                                            break;
                                        }
                                    }
                                    foreach ($channelsList as $idxCh => $ch):
                                        $isInitSel = $hasDirectDefault ? ($ch['channel_key'] === 'direct') : ($idxCh === 0);
                                        ?>
                                        <option value="<?= htmlspecialchars($ch['channel_key']) ?>"
                                                data-channel-id="<?= (int) ($ch['id'] ?? 0) ?>"
                                                data-order-channel="<?= !empty($ch['is_order_channel']) ? '1' : '0' ?>"
                                                <?= !empty($editData)
                                                    ? ($ch['channel_key'] === $editData['customer_channel'] ? 'selected' : '')
                                                    : ($isInitSel ? 'selected' : '') ?>>
                                            <?= htmlspecialchars($ch['channel_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="dropdown flex-grow-1" style="min-width: 0;">
                                    <button type="button"
                                            class="form-select text-start fw-semibold rounded-0 text-truncate w-100"
                                            id="customerChannelDropdownBtn"
                                            data-bs-toggle="dropdown"
                                            data-bs-auto-close="outside"
                                            aria-expanded="false"
                                            style="height: 100%; box-shadow: none;">
                                        <?= htmlspecialchars($initialChannelName) ?>
                                    </button>
                                    <div class="dropdown-menu w-100 shadow-lg p-2 border" id="customerChannelDropdownMenu" style="max-height: 290px; overflow-y: auto; z-index: 1065; border-radius: 10px;"></div>
                                </div>
                                <?php if (\App\Core\Auth::can('billing', 'add') || \App\Core\Auth::can('billing', 'edit') || \App\Core\Auth::can('billing', 'delete')): ?>
                                <button type="button" class="btn btn-outline-primary fw-semibold text-nowrap" id="btn_add_customer_channel" data-bs-toggle="modal" data-bs-target="#modalAddCustomerChannel" title="Manage Customer Channels (Add, View, Edit, Delete)">
                                    <i class="bi bi-plus-lg"></i> New
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="row g-2 mb-3 d-none" id="company_details_wrap">
                        <div class="col-12 col-sm-6">
                            <label for="company_name" class="form-label text-secondary small fw-bold mb-1">COMPANY NAME *</label>
                            <input type="text" name="company_name" id="company_name" class="form-control" maxlength="150" required disabled>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="company_address" class="form-label text-secondary small fw-bold mb-1">ADDRESS</label>
                            <input type="text" name="company_address" id="company_address" class="form-control" maxlength="255" disabled>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="company_phone" class="form-label text-secondary small fw-bold mb-1">PHONE *</label>
                            <input type="tel" name="company_phone" id="company_phone" class="form-control" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" autocomplete="tel" required disabled>
                            <div class="invalid-feedback" id="company_phone_error">Enter a valid 10-digit phone number.</div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="company_email" class="form-label text-secondary small fw-bold mb-1">EMAIL</label>
                            <input type="email" name="company_email" id="company_email" class="form-control" maxlength="100" disabled>
                            <div class="invalid-feedback" id="company_email_error">Enter a valid email address.</div>
                        </div>
                        <div class="col-12">
                            <label for="company_gstin" class="form-label text-secondary small fw-bold mb-1">GSTIN</label>
                            <input type="text" name="company_gstin" id="company_gstin" class="form-control text-uppercase" minlength="15" maxlength="15" pattern="[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]" disabled>
                        </div>
                    </div>

                    <!-- Customer details and invoice GST controls -->
                    <div id="customer_contact_fields">
                    <div class="row g-2 mb-1">
                        <div class="col-12 col-sm-6 position-relative">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-phone text-muted me-1"></i> MOBILE NUMBER *
                            </label>
                            <input type="tel" name="customer_mobile" id="cust_mobile" class="form-control" placeholder="10-digit mobile number *" maxlength="10" required autocomplete="off" style="border-radius: 8px; font-size: 0.88rem;">
                            <!-- Customer Previous Orders & Autocomplete Dropdown -->
                            <div id="cust_lookup_dropdown" class="position-absolute bg-white border rounded-3 shadow-lg p-1 d-none" style="top: 100%; left: 0; right: 0; z-index: 1060; max-height: 220px; overflow-y: auto; margin-top: 4px;"></div>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-person text-muted me-1"></i> CUSTOMER NAME *
                            </label>
                            <input type="text" name="customer_name" id="cust_name" class="form-control" placeholder="Customer full name *" required style="border-radius: 8px; font-size: 0.88rem;">
                        </div>
                    </div>
                    </div>

                    <div class="row g-2 mb-1">
                        <div class="col-12 col-sm-6" id="customer_address_field_wrap">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-geo-alt text-muted me-1"></i> CUSTOMER ADDRESS
                            </label>
                            <input type="text" name="customer_address" id="cust_address" class="form-control" placeholder="Billing address / city (optional)" style="border-radius: 8px; font-size: 0.88rem;">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="billed_by_staff" class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-person-badge text-muted me-1"></i> BILLED BY STAFF
                            </label>
                            <input type="text" id="billed_by_staff" class="form-control bg-light text-muted" value="<?= htmlspecialchars($staffName) ?>" readonly style="border-radius: 8px; font-size: 0.88rem;">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-geo-alt text-muted me-1"></i> STATE
                            </label>
                            <select id="posStateTypeSelect" class="form-select" style="border-radius: 8px; font-size: 0.88rem;">
                                <option value="Tamil Nadu">Tamil Nadu</option>
                                <option value="Other State">Other State</option>
                            </select>
                            <input type="hidden" name="billing_state" id="posBillingStateHidden" value="Tamil Nadu">
                            <input type="hidden" name="billing_district" id="posBillingDistrictHidden" value="">
                        </div>
                        <div class="col-12 col-sm-6" id="posTnDistrictWrap">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-map text-muted me-1"></i> DISTRICT
                            </label>
                            <div class="input-group input-group-sm">
                                <select id="posTnDistrictSelect" class="form-select" style="border-radius: 8px 0 0 8px; font-size: 0.88rem;">
                                    <option value="">-- Select District --</option>
                                    <?php
                                    $tnDistricts = [];
                                    try {
                                        $tnDistricts = \App\Core\DB::fetchAll("SELECT name FROM tamilnadu_districts ORDER BY name ASC");
                                    } catch (\Throwable $e) {
                                    }
                                    if (empty($tnDistricts)) {
                                        $tnDistricts = array_map(fn($n) => ['name' => $n], [
                                            'Ariyalur','Chengalpattu','Chennai','Coimbatore','Cuddalore','Dharmapuri','Dindigul','Erode',
                                            'Kallakurichi','Kancheepuram','Kanniyakumari','Karur','Krishnagiri','Madurai','Mayiladuthurai',
                                            'Nagapattinam','Namakkal','Nilgiris (The Nilgiris)','Perambalur','Pudukkottai','Ramanathapuram',
                                            'Ranipet','Salem','Sivaganga','Tenkasi','Thanjavur','Theni','Thoothukudi','Tiruchirappalli',
                                            'Tirunelveli','Tirupathur','Tiruppur','Tiruvallur','Tiruvannamalai','Tiruvarur','Vellore',
                                            'Viluppuram','Virudhunagar'
                                        ]);
                                    }
                                    foreach ($tnDistricts as $td):
                                    ?>
                                        <option value="<?= htmlspecialchars($td['name']) ?>"><?= htmlspecialchars($td['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" id="btnAddTnDistrict" class="btn btn-outline-primary" title="Add District" style="border-radius: 0 8px 8px 0;">+ Add</button>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6 d-none" id="posOtherStateWrap">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-geo text-muted me-1"></i> OTHER STATE NAME
                            </label>
                            <input type="text" id="posOtherStateInput" class="form-control" placeholder="Enter state name" style="border-radius: 8px; font-size: 0.88rem;">
                        </div>
                        <div class="col-12 col-sm-6 d-none" id="posOtherDistrictWrap">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-map text-muted me-1"></i> OTHER DISTRICT NAME
                            </label>
                            <input type="text" id="posOtherDistrictInput" class="form-control" placeholder="Enter district name" style="border-radius: 8px; font-size: 0.88rem;">
                        </div>
                        <script>
                            document.addEventListener('DOMContentLoaded', function() {
                                const stateSel = document.getElementById('posStateTypeSelect');
                                const tnWrap = document.getElementById('posTnDistrictWrap');
                                const tnSel = document.getElementById('posTnDistrictSelect');
                                const addBtn = document.getElementById('btnAddTnDistrict');
                                const otherStateWrap = document.getElementById('posOtherStateWrap');
                                const otherDistWrap = document.getElementById('posOtherDistrictWrap');
                                const otherStateInp = document.getElementById('posOtherStateInput');
                                const otherDistInp = document.getElementById('posOtherDistrictInput');
                                const hiddenState = document.getElementById('posBillingStateHidden');
                                const hiddenDist = document.getElementById('posBillingDistrictHidden');

                                function syncStateDistrict() {
                                    if (!stateSel) return;
                                    const isTn = stateSel.value === 'Tamil Nadu';
                                    tnWrap.classList.toggle('d-none', !isTn);
                                    otherStateWrap.classList.toggle('d-none', isTn);
                                    otherDistWrap.classList.toggle('d-none', isTn);
                                    if (isTn) {
                                        hiddenState.value = 'Tamil Nadu';
                                        hiddenDist.value = tnSel ? tnSel.value : '';
                                    } else {
                                        hiddenState.value = otherStateInp ? otherStateInp.value.trim() : '';
                                        hiddenDist.value = otherDistInp ? otherDistInp.value.trim() : '';
                                    }
                                }

                                stateSel?.addEventListener('change', syncStateDistrict);
                                tnSel?.addEventListener('change', syncStateDistrict);
                                otherStateInp?.addEventListener('input', syncStateDistrict);
                                otherDistInp?.addEventListener('input', syncStateDistrict);
                                addBtn?.addEventListener('click', function() {
                                    const name = (prompt('Enter new Tamil Nadu district name:') || '').trim();
                                    if (!name) return;
                                    const exists = Array.from(tnSel.options).find(o => o.value.toLowerCase() === name.toLowerCase());
                                    if (exists) {
                                        tnSel.value = exists.value;
                                    } else {
                                        const opt = new Option(name, name, true, true);
                                        tnSel.add(opt);
                                    }
                                    syncStateDistrict();
                                });
                                syncStateDistrict();
                            });
                        </script>
                        <div class="col-12 col-sm-6">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-receipt text-muted me-1"></i> GST TYPE
                            </label>
                            <select name="gst_type" id="gst_type" class="form-select" style="border-radius: 8px; font-size: 0.88rem;">
                                <option value="both" <?= (!empty($editData) ? $editData['gst_type'] === 'both' : $defaultGstType === 'both') ? 'selected' : '' ?>>Both CGST & SGST</option>
                                <option value="igst" <?= (!empty($editData) ? $editData['gst_type'] === 'igst' : $defaultGstType === 'igst') ? 'selected' : '' ?>>IGST (Inter-state)</option>
                                <option value="exempt" <?= (!empty($editData) ? $editData['gst_type'] === 'exempt' : $defaultGstType === 'exempt') ? 'selected' : '' ?>>None / Exempt (0%)</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label text-secondary small fw-bold mb-1" style="font-size: 0.78rem;">
                                <i class="bi bi-percent text-muted me-1"></i> GST MODE
                            </label>
                            <select name="gst_price_mode" id="gst_price_mode" class="form-select" autocomplete="off" data-default-mode="<?= htmlspecialchars($defaultGstMode, ENT_QUOTES, 'UTF-8') ?>" style="border-radius: 8px; font-size: 0.88rem;">
                                <option value="exclude" <?= (!empty($editData) ? $editData['gst_price_mode'] === 'exclude' : $defaultGstMode === 'exclude') ? 'selected' : '' ?>>Exclude GST (Add GST)</option>
                                <option value="include" <?= (!empty($editData) ? $editData['gst_price_mode'] === 'include' : $defaultGstMode === 'include') ? 'selected' : '' ?>>Include GST (Extract GST)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Coupons & Offers Panel -->
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-3" style="border: 1px solid #e2e8f0 !important;" id="pos_coupons_panel">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <span class="fw-bold text-dark small"><i class="bi bi-ticket-perforated text-primary me-1"></i> COUPONS &amp; OFFERS</span>
                        <a href="<?= \App\Core\Controller::url('/m/coupons') ?>" target="_blank" class="small text-decoration-none fw-semibold">Manage Coupons <i class="bi bi-box-arrow-up-right"></i></a>
                    </div>
                    <input type="hidden" name="applied_coupon_id" id="applied_coupon_id" value="">
                    <input type="hidden" name="applied_coupon_mode" id="applied_coupon_mode" value="DIRECT">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-sm-5">
                            <label for="pos_coupon_select" class="form-label small text-muted mb-1 fw-semibold">Select Coupon</label>
                            <select id="pos_coupon_select" class="form-select form-select-sm">
                                <option value="">-- No Coupon Applied --</option>
                                <?php
                                foreach (($activeCoupons ?? []) as $cp):
                                    $offerText = $cp['discount_type'] === 'PERCENT'
                                        ? number_format((float) $cp['discount_value'], 0) . '% OFF'
                                        : '₹' . number_format((float) $cp['discount_value'], 2) . ' OFF';
                                    ?>
                                    <option value="<?= (int) $cp['id'] ?>"
                                            data-code="<?= htmlspecialchars($cp['code']) ?>"
                                            data-type="<?= htmlspecialchars($cp['discount_type']) ?>"
                                            data-value="<?= (float) $cp['discount_value'] ?>"
                                            data-min="<?= (float) $cp['min_redemption_amount'] ?>">
                                        <?= htmlspecialchars($cp['code']) ?> — <?= htmlspecialchars($cp['title']) ?> (<?= $offerText ?>)<?= !empty($cp['previously_applied']) ? ' — Currently applied' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-7">
                            <label class="form-label small text-muted mb-1 fw-semibold">Coupon Mode</label>
                            <div class="btn-group btn-group-sm w-100" role="group">
                                <input type="radio" class="btn-check" name="coupon_mode_radio" id="coupon_mode_direct" value="DIRECT" checked>
                                <label class="btn btn-outline-primary text-nowrap" for="coupon_mode_direct">Direct Bill</label>
                                <input type="radio" class="btn-check" name="coupon_mode_radio" id="coupon_mode_product" value="PRODUCT_BUY">
                                <label class="btn btn-outline-primary text-nowrap" for="coupon_mode_product">Buy Product</label>
                            </div>
                        </div>
                    </div>
                    <div id="pos_coupon_feedback" class="small mt-2 d-none"></div>
                </div>

                <!-- Payment Method Section -->
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-3" style="border: 1px solid #e2e8f0 !important;">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="fw-bold text-dark small"><i class="bi bi-credit-card text-primary me-1"></i> PAYMENT METHOD</span>
                        <span class="text-muted small" style="font-size: 0.75rem;">SELECT CUSTOMER PAYMENT MODE</span>
                    </div>

                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-12">
                            <label for="pos_invoice_date" class="form-label text-secondary small fw-bold mb-1">BILL DATE *</label>
                            <input type="date" name="invoice_date" id="pos_invoice_date" class="form-control" value="<?= htmlspecialchars($editData['invoice_date'] ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-12 d-none" id="direct_bill_wrap">
                            <div class="form-check border rounded-3 bg-light px-3 py-2">
                                <input type="checkbox" name="is_direct_bill" id="is_direct_bill" value="1" class="form-check-input" <?= !empty($editData['is_direct_bill']) ? 'checked' : '' ?>>
                                <label for="is_direct_bill" class="form-check-label fw-semibold small">Separate as Direct Bill</label>
                                <small class="d-block text-muted ms-4">Direct bills appear in their own tab and are excluded from standard POS totals.</small>
                            </div>
                        </div>
                    </div>

                    <div class="row row-cols-4 g-2 mb-2">
                        <div class="col">
                            <button type="button" class="pay-method-btn <?= empty($editData) || $editData['payment_method'] === 'cash' ? 'active' : '' ?> d-flex align-items-center justify-content-center gap-1 py-1 px-2 rounded-3 border w-100" data-method="cash" aria-pressed="<?= empty($editData) || $editData['payment_method'] === 'cash' ? 'true' : 'false' ?>">
                                <i class="bi bi-cash-stack"></i>
                                <span class="fw-bold small">Cash</span>
                            </button>
                        </div>
                        <div class="col">
                            <button type="button" class="pay-method-btn <?= !empty($editData) && $editData['payment_method'] === 'upi' ? 'active' : '' ?> d-flex align-items-center justify-content-center gap-1 py-1 px-2 rounded-3 border w-100" data-method="upi" aria-pressed="<?= !empty($editData) && $editData['payment_method'] === 'upi' ? 'true' : 'false' ?>">
                                <i class="bi bi-qr-code"></i>
                                <span class="fw-bold small">UPI / QR</span>
                            </button>
                        </div>
                        <div class="col">
                            <button type="button" class="pay-method-btn <?= !empty($editData) && $editData['payment_method'] === 'card' ? 'active' : '' ?> d-flex align-items-center justify-content-center gap-1 py-1 px-2 rounded-3 border w-100" data-method="card" aria-pressed="<?= !empty($editData) && $editData['payment_method'] === 'card' ? 'true' : 'false' ?>">
                                <i class="bi bi-credit-card"></i>
                                <span class="fw-bold small">Card / POS</span>
                            </button>
                        </div>
                        <div class="col">
                            <button type="button" class="pay-method-btn <?= !empty($editData) && $editData['payment_method'] === 'split' ? 'active' : '' ?> d-flex align-items-center justify-content-center gap-1 py-1 px-2 rounded-3 border w-100" data-method="split" aria-pressed="<?= !empty($editData) && $editData['payment_method'] === 'split' ? 'true' : 'false' ?>">
                                <i class="bi bi-pie-chart"></i>
                                <span class="fw-bold small">Cash + UPI</span>
                            </button>
                        </div>
                    </div>

                    <div id="split_payment_section" class="split-payment-panel rounded-3 p-3 mb-3" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold small text-dark"><i class="bi bi-wallet2 me-1"></i> Cash + UPI Split Breakdown</span>
                            <button type="button" id="split_auto_balance" class="btn btn-sm btn-outline-success rounded-pill px-2">
                                <i class="bi bi-magic me-1"></i>Auto-Balance
                            </button>
                        </div>
                        <div class="row g-2">
                            <div class="col-12 col-md-6">
                                <label for="split_cash_amount" class="form-label small text-muted mb-1"><i class="bi bi-cash me-1"></i>Cash Amount (₹)</label>
                                <input type="number" id="split_cash_amount" name="split_cash_amount" class="form-control text-end fw-bold font-monospace" min="0" step="0.01" value="<?= number_format((float) ($editData['split_cash_amount'] ?? 0), 2, '.', '') ?>">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="split_upi_amount" class="form-label small text-muted mb-1"><i class="bi bi-qr-code me-1"></i>UPI Amount (₹)</label>
                                <input type="number" id="split_upi_amount" name="split_upi_amount" class="form-control text-end fw-bold font-monospace" min="0" step="0.01" value="<?= number_format((float) ($editData['split_upi_amount'] ?? 0), 2, '.', '') ?>">
                            </div>
                            <div class="col-12">
                                <label for="split_upi_reference" class="form-label small text-muted mb-1">UPI Ref / Transaction ID / App</label>
                                <input type="text" id="split_upi_reference" class="form-control" placeholder="e.g. GPay / PhonePe / Ref #402918237">
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 small">
                            <span class="text-muted">Split Total: <strong id="split_total_amount" class="text-dark font-monospace">₹0.00</strong></span>
                            <span id="split_balance_status" class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">Balanced (₹0.00)</span>
                        </div>
                    </div>

                    <!-- Cash sales can be manually classified as Online. -->
                    <div id="online_classification_wrap" class="form-check form-switch pt-1">
                        <input class="form-check-input" type="checkbox" id="toggle_online" name="is_online" value="1" <?= !empty($editData['is_online']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold text-dark small" for="toggle_online" style="font-size: 0.82rem;">
                            Show this cash sale in the Online section
                        </label>
                        <div class="text-muted" style="font-size: 0.74rem;">
                            Cash sales go to Cash by default. UPI, Card, and Cash + UPI sales go to Online.
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: SCANNER, CART & SALE DETAILS -->
            <div class="col-lg-7">
                <!-- Scan Product QR Code Card -->
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-2" id="pos_scanner_card" style="border: 1px solid #e2e8f0 !important;">
                    <!-- Header with Title & Scanner Options Buttons -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-upc-scan text-primary fs-5"></i>
                            <h6 class="fw-bold text-dark mb-0">Scan Product QR Code</h6>
                        </div>
                        <div class="d-flex align-items-center gap-1.5">
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-2.5 py-1 d-flex align-items-center gap-1 shadow-sm text-secondary" id="btnOpenScannerOptions" style="font-size: 0.76rem;" title="Configure scanner options & audio">
                                <i class="bi bi-sliders2"></i> Scanner Options
                            </button>
                        </div>
                    </div>

                    <!-- Large Input Box with Blue Add Button -->
                    <div class="d-flex align-items-stretch mb-2" style="border: 1.5px solid var(--primary); border-radius: 12px; overflow: hidden; background: #ffffff;">
                        <div style="background: var(--primary); color: #ffffff; width: 48px; display: flex; align-items: center; justify-content: center; font-size: 1.35rem; flex-shrink: 0;" id="qr_icon_box" title="Barcode / QR input">
                            <i class="bi bi-qr-code" id="active_input_icon"></i>
                        </div>
                        <?php $canMutateTerminal = \App\Core\Auth::can('billing', !empty($editData) ? 'edit' : 'create'); ?>
                        <input type="text" id="pos_qr_input" class="form-control border-0 shadow-none px-3 text-dark" placeholder="<?= $canMutateTerminal ? 'Point QR scanner or type Product Code / name' : 'View only access - billing terminal disabled' ?>" style="font-size: 0.95rem; border-radius: 0;" autocomplete="off" <?= $canMutateTerminal ? 'autofocus' : 'disabled' ?>>
                        <button type="button" id="btn_add_qr" class="btn text-white px-3 fw-bold d-flex align-items-center gap-1" style="background: var(--primary); border-radius: 0; border: none; font-size: 0.92rem; white-space: nowrap;" <?= !$canMutateTerminal ? 'disabled' : '' ?>>
                            <i class="bi bi-arrow-right-circle"></i> Add
                        </button>
                        <button type="button" id="btnOpenPosStocksModal" class="btn btn-light text-primary border-start px-3 fw-bold d-flex align-items-center gap-1" style="border-radius: 0; font-size: 0.92rem; white-space: nowrap;" data-bs-toggle="modal" data-bs-target="#modalPosAvailableStocks" <?= !$canMutateTerminal ? 'disabled' : '' ?>>
                            <i class="bi bi-box-seam"></i> Stocks
                        </button>
                    </div>
                    <div id="pos_inline_error" class="alert alert-danger d-none py-2 px-3 mb-2 small" role="alert" aria-live="polite"></div>

                    <!-- Scanner Status & Interactive Options Toolbar -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-1 px-2 rounded-3" style="background: #f8fafc; border: 1px solid #e2e8f0; font-size: 0.75rem;">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-pill bg-white text-dark border px-2 py-1 d-flex align-items-center gap-1 shadow-sm" id="badge_scanner_mode" style="cursor: pointer;" title="Active scan input mode - Click to change">
                                <i class="bi bi-upc text-primary" id="icon_active_mode"></i> <span id="label_active_mode">Barcode Gun</span>
                            </span>
                            <button type="button" class="btn btn-sm p-0 text-decoration-none d-flex align-items-center gap-1" id="btn_quick_toggle_beep" title="Click to mute/unmute scan beep">
                                <i class="bi bi-volume-up-fill text-success" id="icon_quick_beep"></i> <span class="text-secondary fw-semibold" id="label_quick_beep">Beep ON</span>
                            </button>
                        </div>
                        <div class="d-flex align-items-center gap-1.5">
                            <button type="button" class="btn btn-sm p-0 text-decoration-none d-flex align-items-center gap-1" id="btn_quick_toggle_qty" title="Click to toggle quantity mode">
                                <i class="bi bi-123 text-primary"></i> <span class="badge bg-light text-dark border" id="badge_quick_qty">+1 / Scan</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Billing Cart Table (Image 1 & 2) -->
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white mb-3" style="border: 1px solid #e2e8f0 !important;">
                    <table class="table table-hover table-sm align-middle mb-0" id="cart_table">
                        <thead>
                            <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569; font-size: 0.75rem; text-transform: uppercase;">
                                <th>#</th>
                                <th>ITEM DETAILS</th>
                                <th>QTY</th>
                                <th>BASE PRICE</th>
                                <th>GST %</th>
                                <th>DISCOUNT</th>
                                <th class="text-end">BILLED PRICE</th>
                                <th class="text-center"></th>
                            </tr>
                        </thead>
                        <tbody id="cart_table_body">
                            <!-- Populated dynamically or Empty State -->
                        </tbody>
                    </table>

                    <!-- Cart Empty State (Exact Image 1 Replica) -->
                    <div id="cart_empty_state" class="py-3 text-center">
                        <div style="width: 44px; height: 44px; background: var(--primary-light); color: var(--primary); border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.3rem; margin-bottom: 0.4rem;">
                            <i class="bi bi-bag-plus"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Billing Cart is Empty</h6>
                        <p class="text-muted small mb-0">Scan a garment QR code or enter its SKU above to start billing.</p>
                    </div>

                    <!-- Cart Footer Summary Row (Image 2 Top) -->
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-1">
                        <span class="badge rounded-pill px-3 py-2 fw-semibold" id="badge_items_count" style="background: #e0f2fe; color: #0284c7; font-size: 0.8rem;">
                            <i class="bi bi-boxes me-1"></i> <span id="display_items_count">0</span> Items Scanned
                        </span>
                        <div class="text-end">
                            <span class="text-secondary small fw-bold me-2" style="font-size: 0.78rem;">TAXABLE BASE SUBTOTAL</span>
                            <span class="fw-bold text-dark font-monospace fs-6" id="display_taxable_subtotal">₹0.00</span>
                        </div>
                    </div>
                </div>

                <!-- Summary Cards + Net Payable in Single Row -->
                <div class="row g-2 mb-2 align-items-stretch">
                    <!-- GST Amount Card -->
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm rounded-3 p-2 bg-white h-100 mb-0" style="border: 1px solid #e2e8f0 !important;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold text-dark" style="font-size: 0.78rem;"><i class="bi bi-receipt text-primary me-1"></i>GST</span>
                                <span class="badge rounded-pill px-2 py-0.5 fw-bold" id="badge_gst_incl" style="background: #dcfce7; color: #15803d; font-size: 0.7rem;">Added ₹0.00</span>
                            </div>
                            <div class="d-flex justify-content-between text-muted font-monospace" style="font-size: 0.72rem;">
                                <span>CGST: <strong id="display_cgst" class="text-dark">₹0.00</strong></span>
                                <span>SGST: <strong id="display_sgst" class="text-dark">₹0.00</strong></span>
                            </div>
                        </div>
                    </div>

                    <!-- Total Discount Given Card -->
                    <div class="col-md-4">
                        <div class="card border-0 shadow-sm rounded-3 p-2 bg-white h-100 mb-0" style="border: 1px solid #e2e8f0 !important;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold text-dark" style="font-size: 0.78rem;"><i class="bi bi-tag text-danger me-1"></i>Discount</span>
                                <span class="badge rounded-pill px-2 py-0.5 fw-bold" id="badge_discount" style="background: #fee2e2; color: #dc2626; font-size: 0.7rem;">-₹0.00</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center gap-2 mt-1">
                                <div class="text-muted" style="font-size: 0.72rem; white-space: nowrap;">
                                    Savings: <strong id="display_savings" class="text-dark font-monospace">₹0.00</strong>
                                </div>
                                <div class="input-group input-group-sm" style="max-width: 120px;">
                                    <span class="input-group-text bg-light px-1.5" style="font-size: 0.68rem;">₹</span>
                                    <input type="number" min="0" step="0.01" id="pos_overall_discount" name="overall_discount"
                                           class="form-control form-control-sm text-end font-monospace"
                                           placeholder="Overall Disc." title="Overall Bill Discount (₹)"
                                           value="<?= htmlspecialchars(number_format((float) ($editData['overall_discount'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                           style="font-size: 0.72rem; padding: 0.15rem 0.35rem;">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Net Payable Amount Card -->
                    <div class="col-md-4">
                        <div class="p-2 px-3 d-flex justify-content-between align-items-center shadow-sm h-100" style="background: #0f172a; border-radius: 10px; color: #ffffff;">
                            <div>
                                <div class="text-uppercase fw-bold text-light" style="letter-spacing: 0.04em; font-size: 0.68rem;">
                                    NET PAYABLE
                                </div>
                                <div class="text-secondary" style="font-size: 0.65rem;">
                                    Incl. GST &amp; disc.
                                </div>
                                <div id="display_round_off" class="text-light small" style="font-size: 0.65rem; white-space: nowrap; display: none;"></div>
                            </div>
                            <div class="fw-bold font-monospace" id="display_net_payable" style="font-size: 1.35rem; color: #38bdf8;">
                                ₹0.00
                            </div>
                        </div>
                    </div>
                </div>

                <div id="order_channel_payment_fields" style="display: none;">
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-4">
                        <div class="payment-detail-card h-100">
                            <label for="pos_shipping_amount" class="form-label small fw-bold text-uppercase text-muted"><i class="bi bi-truck me-1"></i>Shipping (₹)</label>
                            <input type="number" id="pos_shipping_amount" name="shipping_amount" class="form-control text-end fw-bold font-monospace" min="0" max="9999999999.99" step="0.01" value="<?= number_format((float) ($editData['shipping_amount'] ?? 0), 2, '.', '') ?>">
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="payment-detail-card h-100">
                            <label for="pos_payment_status" class="form-label small fw-bold text-uppercase text-muted"><i class="bi bi-check-circle me-1"></i>Payment Status</label>
                            <select id="pos_payment_status" name="payment_status" class="form-select fw-semibold">
                                <option value="paid" <?= empty($editData) || $editData['payment_status'] === 'paid' ? 'selected' : '' ?>>Paid</option>
                                <option value="partial" <?= !empty($editData) && $editData['payment_status'] === 'partial' ? 'selected' : '' ?>>Partially Paid / COD</option>
                                <option value="unpaid" <?= !empty($editData) && $editData['payment_status'] === 'unpaid' ? 'selected' : '' ?>>Unpaid / COD</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="payment-detail-card h-100">
                            <label for="pos_payment_screenshot" class="form-label small fw-bold text-uppercase text-muted"><i class="bi bi-image me-1"></i>Payment Screenshot</label>
                            <input type="file" id="pos_payment_screenshot" class="form-control" accept="image/*">
                        </div>
                    </div>
                </div>

                <div id="advance_payment_section" class="row g-2 mb-3" style="display: none;">
                    <div class="col-12 col-md-6">
                        <div class="payment-detail-card h-100">
                            <label for="advance_paid_amount" class="form-label small fw-bold text-uppercase text-muted"><i class="bi bi-cash-coin me-1"></i>Advance Paid (₹)</label>
                            <input type="number" id="advance_paid_amount" name="advance_paid" class="form-control text-end fw-bold font-monospace" min="0" max="9999999999.99" step="0.01" value="<?= number_format((float) ($editData['paid_amount'] ?? 0), 2, '.', '') ?>">
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="payment-detail-card h-100">
                            <label for="pending_cod_amount" class="form-label small fw-bold text-uppercase text-muted"><i class="bi bi-hourglass-split me-1"></i>Pending / COD (₹)</label>
                            <input type="number" id="pending_cod_amount" class="form-control text-end fw-bold font-monospace" value="0.00" readonly>
                        </div>
                    </div>
                </div>
                </div>

                <!-- Cash Received & Change -->
                <div id="cash_received_section" class="card border-0 shadow-sm rounded-4 p-3 mb-3" style="background: #f0fdf4; border: 1.5px solid #bbf7d0 !important;">
                    <div class="row text-center g-2 align-items-end">
                        <div class="col-4">
                            <label for="cash_customer_gave" class="text-muted small d-block" style="font-size: 0.74rem;">Customer Gave <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">₹</span>
                                <input type="number" min="0" max="9999999999.99" step="0.01" name="cash_customer_gave" id="cash_customer_gave" class="form-control text-end fw-bold font-monospace" placeholder="0.00" aria-label="Customer gave" aria-required="true" required>
                            </div>
                        </div>
                        <div class="col-4">
                            <span class="text-muted small d-block" style="font-size: 0.74rem;">Amount Due</span>
                            <span class="fw-bold font-monospace fs-6 text-danger" id="display_amount_due">₹0.00</span>
                        </div>
                        <div class="col-4">
                            <span class="text-muted small d-block" style="font-size: 0.74rem;">Change to Return</span>
                            <span class="fw-bold font-monospace fs-6 text-success" id="display_change_return">₹0.00</span>
                        </div>
                    </div>
                </div>

                <!-- Complete Sale Action Button & Version (Image 2 Bottom) -->
                <?php if (\App\Core\Auth::can('billing', !empty($editData) ? 'edit' : 'create')): ?>
                <button type="submit" id="btn_complete_sale" class="btn btn-secondary w-100 py-3 rounded-4 fw-bold fs-6 shadow-sm d-flex align-items-center justify-content-center gap-2 mb-1" style="border: none; transition: all 0.2s; background: #94a3b8; color: #ffffff;">
                    <i class="bi <?= !empty($editData) ? 'bi-save' : 'bi-printer' ?> fs-5"></i> <?= !empty($editData) ? 'Save Invoice Changes & Print' : 'Complete Sale & Print Invoice' ?>
                </button>
                <div id="checkout_helper_hint" class="text-center small py-1 mb-2" style="font-size: 0.76rem;">
                    <span class="text-muted"><i class="bi bi-info-circle me-1"></i> Scan or select products above to begin billing.</span>
                </div>
                <?php else: ?>
                <div class="alert alert-warning py-2 px-3 small rounded-3 text-center mb-2">
                    <i class="bi bi-lock-fill me-1"></i> View Only Access - Billing is disabled for this account.
                </div>
                <?php endif; ?>

                <div class="text-end text-muted small" style="font-size: 0.74rem;">
                    v1.0
                </div>
            </div>
        </div>
    </form>
</div>

<!-- ======================================================== -->
<!-- MODAL: INVOICE HISTORY                                    -->
<!-- ======================================================== -->
<div class="modal fade" id="modalInvoiceHistory" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-clock-history me-2 text-primary"></i> Generated POS Sales Invoices</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 table-custom">
                        <thead>
                            <tr>
                                <th>Invoice No</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Items</th>
                                <th>Net Amount (₹)</th>
                                <th>Payment Mode</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($invoices)): ?>
                                <tr><td colspan="7" class="text-center py-4 text-muted">No sales invoices generated yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($invoices as $inv): ?>
                                    <tr>
                                        <td>
                                            <span class="badge <?= !empty($inv['voided_at']) ? 'bg-danger' : 'bg-dark' ?> font-monospace"><?= htmlspecialchars($inv['invoice_no']) ?></span>
                                            <?php if (!empty($inv['voided_at'])): ?><small class="d-block text-danger fw-semibold">VOIDED</small><?php endif; ?>
                                        </td>
                                        <td class="fw-semibold text-dark"><?= htmlspecialchars($inv['customer_name']) ?></td>
                                        <td class="small text-muted font-monospace"><?= date('d/m/y', strtotime($inv['invoice_date'])) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= (int) $inv['items_count'] ?> items</span></td>
                                        <td class="fw-bold text-success font-monospace">₹<?= number_format($inv['net_amount'], 2) ?></td>
                                        <td><span class="badge bg-primary bg-opacity-10 text-primary text-uppercase"><?= htmlspecialchars($posPaymentMethodLabel($inv['payment_method']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="text-end">
                                            <a href="<?= \App\Core\Controller::url('/m/billing/create?print_id=' . $inv['id']) ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-printer"></i> Print
                                            </a>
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

<!-- ======================================================== -->
<!-- MODAL: INSTANT THERMAL / TAX RECEIPT PRINT VIEW           -->
<!-- ======================================================== -->
<?php if ($printInvoice): ?>
<div class="modal fade show d-block" id="modalPrintReceipt" tabindex="-1" style="background: rgba(0,0,0,0.65);" aria-modal="true" role="dialog">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 500px; width: calc(100% - 1rem); margin: 0.5rem auto;">
        <div class="modal-content border-0 shadow-lg p-3 bg-white" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-1">
                <span class="badge <?= !empty($printInvoice['voided_at']) ? 'bg-danger' : 'bg-success' ?> text-uppercase fw-bold">
                    <i class="bi <?= !empty($printInvoice['voided_at']) ? 'bi-x-circle' : 'bi-check-circle' ?> me-1"></i>
                    <?= !empty($printInvoice['voided_at']) ? 'Invoice Voided' : 'Sale Completed' ?>
                </span>
                <a href="<?= \App\Core\Controller::url('/m/billing') ?>" class="btn-close" aria-label="Close"></a>
            </div>

            <!-- Printable Receipt Area -->
            <div class="p-3 border rounded-3 bg-light font-monospace small" id="thermal_receipt_print_area" style="overflow-x: auto; color: #000; font-weight: <?= $thermalWeight ?>;">
                <div class="text-center pb-2 border-bottom">
                    <?php if (!empty($printInvoice['concern_logo'])): ?>
                        <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($printInvoice['concern_logo'])) ?>" alt="<?= htmlspecialchars($printInvoice['concern_name']) ?>" style="max-height: 72px; max-width: 220px; object-fit: contain; display: block; margin: 0 auto 1px;">
                    <?php endif; ?>
                    <h5 class="fw-bold mb-0 text-dark" style="margin-top: 0; line-height: 1.1;"><?= htmlspecialchars($printInvoice['concern_name']) ?></h5>
                    <div style="font-size: 0.72rem;"><?= htmlspecialchars($printInvoice['concern_address'] ?: 'Retail Store Outlet') ?></div>
                    <div style="font-size: 0.72rem;">GSTIN: <?= htmlspecialchars($printInvoice['concern_gstin'] ?: '33AAACG1234F1Z8') ?></div>
                    <div style="font-size: 0.72rem;">TAX INVOICE / RETAIL RECEIPT</div>
                    <?php if (!empty($printInvoice['voided_at'])): ?>
                        <div class="text-danger fw-bold border border-danger rounded mt-1 px-2 py-1">VOIDED <?= htmlspecialchars(date('d/m/y H:i', strtotime($printInvoice['voided_at'])), ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                </div>

                <?php
                $paymentStatusLabels = [
                    'paid' => 'PAID',
                    'partial' => 'PARTIALLY PAID / COD',
                    'unpaid' => 'UNPAID / COD',
                ];
                $paymentStatusLabel = $paymentStatusLabels[$printInvoice['payment_status']] ?? 'UNPAID / COD';
                $printCouponDiscountAmount = max(0, (float) ($printInvoice['coupon_discount_amount'] ?? 0));
                $printItemDiscountAmount = max(0, (float) $printInvoice['discount_amount'] - $printCouponDiscountAmount);
                $printGstType = 'both';
                if (preg_match('/GST Type:\s*(both|igst|exempt)/i', (string) ($printInvoice['notes'] ?? ''), $gstTypeMatch)) {
                    $printGstType = strtolower($gstTypeMatch[1]);
                }
                $hasRatedPrintItems = array_reduce(
                    $printItems,
                    static fn(bool $hasRate, array $item): bool => $hasRate || (float) ($item['gst_rate'] ?? 0) > 0,
                    false
                );
                $printGstAmount = $hasRatedPrintItems
                    ? array_reduce(
                        $printItems,
                        static fn(float $sum, array $item): float => $sum + (float) ($item['line_gst_amount'] ?? 0),
                        0.0
                    )
                    : max(0, (float) $printInvoice['tax_amount']);
                $printCgstAmount = $printGstType === 'both' ? round($printGstAmount / 2, 2) : 0;
                $printSgstAmount = $printGstType === 'both' ? round($printGstAmount - $printCgstAmount, 2) : 0;
                $printRoundOffAmount = (float) ($printInvoice['round_off_amount'] ?? 0);
                if (abs((float) ($printInvoice['discount_amount'] ?? 0) - $printCouponDiscountAmount) < 0.005) {
                    $unroundedItemsTotal = array_reduce(
                        $printItems,
                        static fn(float $sum, array $item): float => $sum
                            + (float) ($item['total_price'] ?? 0)
                            + (float) ($item['line_gst_amount'] ?? 0),
                        0.0
                    );
                    $unroundedTotal = $unroundedItemsTotal
                        - $printCouponDiscountAmount
                        + (float) ($printInvoice['shipping_amount'] ?? 0);
                    $printRoundOffAmount = round((float) $printInvoice['net_amount'] - $unroundedTotal, 2);
                }
                $formatPosGstRate = static function (array $item): string {
                    $rate = max(0, (float) ($item['gst_rate'] ?? 0));
                    $taxableAmount = (float) ($item['total_price'] ?? 0);
                    $taxAmount = (float) ($item['line_gst_amount'] ?? 0);
                    if ($taxableAmount <= 0 || $taxAmount <= 0) {
                        $rate = 0;
                    } elseif ($rate <= 0) {
                        $rate = round(($taxAmount / $taxableAmount) * 100, 2);
                    }

                    return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . '%';
                };
                ?>
                <?php if ($receiptOptions['receipt_show_customer'] || $receiptOptions['receipt_show_invoice_meta'] || $receiptOptions['receipt_show_payment']): ?>
                <div class="py-2 border-bottom" style="font-size: 0.76rem;">
                    <?php if ($receiptOptions['receipt_show_customer'] || $receiptOptions['receipt_show_invoice_meta']): ?>
                    <div class="d-flex justify-content-between thermal-receipt-customer-invoice" style="gap: 8px; align-items: flex-start;">
                        <?php if ($receiptOptions['receipt_show_customer']): ?>
                        <div style="flex: <?= $receiptOptions['receipt_show_invoice_meta'] ? '1' : '2' ?>; min-width: 0; overflow-wrap: anywhere;">
                            <strong>Customer:</strong>
                            <div><?= htmlspecialchars($printInvoice['customer_name']) ?></div>
                            <div><?= htmlspecialchars($printInvoice['customer_phone'] ?: '-') ?></div>
                        </div>
                        <?php endif; ?>
                        <?php if ($receiptOptions['receipt_show_invoice_meta']): ?>
                        <div class="text-end" style="flex: <?= $receiptOptions['receipt_show_customer'] ? '1' : '2' ?>; min-width: 0; overflow-wrap: anywhere;">
                            <div><strong>Inv No:</strong></div>
                            <div><?= htmlspecialchars($printInvoice['invoice_no']) ?></div>
                            <div><strong>Date:</strong> <?= htmlspecialchars(date($dateFmt, strtotime($printInvoice['invoice_date'])), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($receiptOptions['receipt_show_payment']): ?>
                        <div><strong>Payment:</strong> <?= htmlspecialchars($posPaymentMethodLabel($printInvoice['payment_method']), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($paymentStatusLabel, ENT_QUOTES, 'UTF-8') ?>)</div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="py-2 border-bottom">
                    <table class="w-100 thermal-receipt-items" style="font-size: 0.72rem; table-layout: fixed;">
                        <colgroup>
                            <col style="width: 19%;">
                            <?php if ($receiptOptions['receipt_show_quantity']): ?><col style="width: 7%;"><?php endif; ?>
                            <?php if ($receiptOptions['receipt_show_mrp']): ?><col style="width: 16%;"><?php endif; ?>
                            <?php if ($receiptOptions['receipt_show_selling']): ?><col style="width: 24%;"><?php endif; ?>
                            <?php if ($receiptOptions['receipt_show_gst']): ?><col style="width: 10%;"><?php endif; ?>
                            <col style="width: 24%;">
                        </colgroup>
                        <thead>
                            <tr class="text-dark fw-bold border-bottom">
                                <th>Item</th>
                                <?php if ($receiptOptions['receipt_show_quantity']): ?><th class="text-center">Qty</th><?php endif; ?>
                                <?php if ($receiptOptions['receipt_show_mrp']): ?><th class="text-end">MRP</th><?php endif; ?>
                                <?php if ($receiptOptions['receipt_show_selling']): ?><th class="text-end">Selling</th><?php endif; ?>
                                <?php if ($receiptOptions['receipt_show_gst']): ?><th class="text-end">GST<br>%</th><?php endif; ?>
                                <th class="text-end">Bill<br>Amt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($printItems as $it): ?>
                                <tr>
                                    <td style="overflow-wrap: anywhere;">
                                        <strong class="d-block"><?= htmlspecialchars($it['item_name']) ?></strong>
                                        <?php
                                        $isCompFree = (float) ($it['total_price'] ?? 0) <= 0.0001 && (!empty($it['is_complementary']) || ((float) ($it['unit_price'] ?? 0) <= 0.0001 && empty($it['is_coupon_applied'])));
                                        $isCompBilled = !empty($it['is_complementary']) && (float) ($it['total_price'] ?? 0) > 0.0001;
                                        ?>
                                        <?php if ($isCompFree): ?>
                                            <small class="d-block text-success fw-bold">Complementary (Free)</small>
                                        <?php elseif ($isCompBilled): ?>
                                            <small class="d-block text-primary fw-bold">Complementary (Billed)</small>
                                        <?php endif; ?>
                                        <?php if (!empty($it['scanned_code_display'])): ?>
                                            <small class="d-block font-monospace"><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                                        <?php endif; ?>
                                        <?php if (!empty($it['is_coupon_applied'])): ?>
                                            <small class="d-block text-primary fw-bold">Coupon Applied<?= !empty($printInvoice['applied_coupon_code']) ? ' (' . htmlspecialchars($printInvoice['applied_coupon_code']) . ')' : '' ?></small>
                                        <?php endif; ?>
                                        <?php if (!empty($it['batch_no'])): ?><small class="d-block">Batch <?= htmlspecialchars($it['batch_no']) ?></small><?php endif; ?>
                                    </td>
                                    <?php if ($receiptOptions['receipt_show_quantity']): ?><td class="text-center"><?= (int) $it['qty'] ?></td><?php endif; ?>
                                    <?php if ($receiptOptions['receipt_show_mrp']): ?><td class="text-end">₹<?= number_format((float) $it['mrp_price'], 2) ?></td><?php endif; ?>
                                    <?php
                                    $isGstIncludedMode = stripos((string) ($printInvoice['notes'] ?? ''), 'GST Price Mode: include') !== false;
                                    $lineQty = max(1, (int) ($it['qty'] ?? 1));
                                    $lineEffectiveTotal = $isGstIncludedMode
                                        ? ((float) ($it['total_price'] ?? 0) + (float) ($it['line_gst_amount'] ?? 0))
                                        : (float) ($it['total_price'] ?? 0);
                                    $itemDiscountPerUnit = max(0.0, round(((float) $it['selling_price'] * $lineQty - $lineEffectiveTotal) / $lineQty, 2));
                                    ?>
                                    <?php if ($receiptOptions['receipt_show_selling']): ?><td class="text-end thermal-receipt-selling-price">₹<?= number_format((float) $it['selling_price'], 2) ?><?php if ($receiptOptions['receipt_show_discounts'] && $itemDiscountPerUnit > 0.05): ?><span>(-<?= fmod($itemDiscountPerUnit, 1.0) == 0.0 ? number_format($itemDiscountPerUnit, 0) : number_format($itemDiscountPerUnit, 2) ?>)</span><?php endif; ?></td><?php endif; ?>
                                    <?php if ($receiptOptions['receipt_show_gst']): ?><td class="text-end"><?= htmlspecialchars($formatPosGstRate($it), ENT_QUOTES, 'UTF-8') ?></td><?php endif; ?>
                                    <td class="text-end thermal-receipt-billed-amount" style="white-space: nowrap;">₹<?= number_format((float) $it['total_price'] + (float) $it['line_gst_amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php $totalReceiptQty = array_reduce($printItems, static fn($c, $it) => $c + (int) ($it['qty'] ?? 0), 0); ?>
                <div class="py-2 border-bottom" style="font-size: 0.78rem; font-weight: 700;">
                    <?php if ($receiptOptions['receipt_show_quantity'] || $receiptOptions['receipt_show_discounts']): ?>
                    <div class="d-flex justify-content-between">
                        <?php if ($receiptOptions['receipt_show_quantity']): ?><span>Total Qty: <?= (int) $totalReceiptQty ?></span><?php endif; ?>
                        <?php if ($receiptOptions['receipt_show_discounts'] && $printItemDiscountAmount > 0): ?>
                            <span class="text-danger">Discount: ₹<?= number_format($printItemDiscountAmount, 2) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between">
                        <span>Taxable Subtotal:</span>
                        <span>₹<?= number_format($printInvoice['total_amount'], 2) ?></span>
                    </div>
                    <?php if ($receiptOptions['receipt_show_tax_breakdown'] && $printGstType === 'both'): ?>
                        <div class="d-flex justify-content-between">
                            <span>CGST:</span>
                            <span>₹<?= number_format($printCgstAmount, 2) ?></span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>SGST:</span>
                            <span>₹<?= number_format($printSgstAmount, 2) ?></span>
                        </div>
                    <?php elseif ($receiptOptions['receipt_show_tax_breakdown'] && $printGstType === 'igst'): ?>
                        <div class="d-flex justify-content-between">
                            <span>IGST:</span>
                            <span>₹<?= number_format($printGstAmount, 2) ?></span>
                        </div>
                    <?php elseif ($receiptOptions['receipt_show_tax_breakdown']): ?>
                        <div class="d-flex justify-content-between">
                            <span>GST Exempt (0%):</span>
                            <span>₹<?= number_format($printGstAmount, 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($receiptOptions['receipt_show_discounts'] && $printCouponDiscountAmount > 0): ?>
                        <div class="d-flex justify-content-between text-primary fw-semibold">
                            <span>Coupon (<?= htmlspecialchars($printInvoice['applied_coupon_code'] ?? '') ?>):</span>
                            <span>-₹<?= number_format($printCouponDiscountAmount, 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($receiptOptions['receipt_show_shipping'] && (float) ($printInvoice['shipping_amount'] ?? 0) > 0): ?>
                        <div class="d-flex justify-content-between">
                            <span>Shipping:</span>
                            <span>₹<?= number_format((float) $printInvoice['shipping_amount'], 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if (abs($printRoundOffAmount) >= 0.005): ?>
                        <div class="d-flex justify-content-between thermal-receipt-round-off-row">
                            <span>Round Off:</span>
                            <span class="thermal-receipt-round-off-amount" style="white-space: nowrap; flex-shrink: 0;"><?= $printRoundOffAmount > 0 ? '+' : '-' ?>₹<?= number_format(abs($printRoundOffAmount), 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <hr class="my-1">
                    <div class="d-flex justify-content-between fw-bold text-dark pos-net-amount" style="font-size: 1.08rem; font-weight: <?= $thermalBold ? '900' : '700' ?>;">
                        <span>NET AMOUNT:</span>
                        <span><?= htmlspecialchars($currencySym, ENT_QUOTES, 'UTF-8') ?><?= $formatNetAmount((float) $printInvoice['net_amount']) ?></span>
                    </div>
                    <?php if ($receiptOptions['receipt_show_balance'] && $paymentStatusLabel !== 'PAID'): ?>
                        <div class="d-flex justify-content-between">
                            <span>Advance Paid:</span>
                            <span>₹<?= number_format((float) ($printInvoice['paid_amount'] ?? 0), 2) ?></span>
                        </div>
                        <div class="d-flex justify-content-between fw-bold">
                            <span>Pending / COD:</span>
                            <span>₹<?= number_format(max(0, (float) $printInvoice['net_amount'] - (float) ($printInvoice['paid_amount'] ?? 0)), 2) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($receiptOptions['receipt_show_footer']): ?>
                <div class="text-center pt-2 text-dark" style="font-size: 0.7rem;">
                    <?= htmlspecialchars($receiptFooter !== '' ? $receiptFooter : 'Thank you for shopping with us!', ENT_QUOTES, 'UTF-8') ?><br>
                </div>
                <?php endif; ?>
            </div>

            <div class="d-none" id="a4_invoice_print_area">
                <header class="a4-invoice-header">
                    <div>
                        <div class="a4-invoice-brand">
                        <?php if (!empty($printInvoice['concern_logo'])): ?>
                            <img src="<?= htmlspecialchars(\App\Services\CloudinaryService::url($printInvoice['concern_logo'])) ?>" alt="<?= htmlspecialchars($printInvoice['concern_name']) ?>">
                        <?php endif; ?>
                            <div class="a4-invoice-company-details">
                                <h1><?= htmlspecialchars($printInvoice['concern_name']) ?></h1>
                                <div><?= nl2br(htmlspecialchars($printInvoice['concern_address'] ?: '')) ?></div>
                                <div>Phone: <?= htmlspecialchars($printInvoice['concern_phone'] ?: '-') ?></div>
                                <div>GSTIN: <?= htmlspecialchars($printInvoice['concern_gstin'] ?: '-') ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="a4-invoice-title">
                        <h2>TAX INVOICE</h2>
                        <?php if (!empty($printInvoice['voided_at'])): ?>
                            <strong style="color:#b91c1c;border:1px solid #b91c1c;padding:4px 8px;display:inline-block;margin-top:8px;">VOIDED <?= htmlspecialchars(date('d/m/y H:i', strtotime($printInvoice['voided_at'])), ENT_QUOTES, 'UTF-8') ?></strong>
                        <?php endif; ?>
                        <div>Original for recipient</div>
                    </div>
                </header>

                <section class="a4-invoice-parties">
                    <section class="a4-invoice-customer">
                        <h3>Bill To</h3>
                        <strong><?= htmlspecialchars($printInvoice['customer_name']) ?></strong>
                        <div>Phone: <?= htmlspecialchars($printInvoice['customer_phone'] ?: '-') ?></div>
                        <div>Email: <?= htmlspecialchars($printInvoice['customer_email'] ?: '-') ?></div>
                        <div>Address: <?= nl2br(htmlspecialchars($printInvoice['customer_address'] ?: '-')) ?></div>
                        <div>GSTIN: <?= htmlspecialchars($printInvoice['customer_gstin'] ?: '-') ?></div>
                        <div>Billing For: <?= stripos((string) ($printInvoice['notes'] ?? ''), 'Billing For: company') !== false ? 'Company' : 'Customer' ?></div>
                    </section>
                    <section class="a4-invoice-meta">
                        <h3>Invoice Details</h3>
                        <div><strong>Invoice No.</strong><span><?= htmlspecialchars($printInvoice['invoice_no']) ?></span></div>
                        <div><strong>Invoice Date</strong><span><?= htmlspecialchars(date($dateFmt, strtotime($printInvoice['invoice_date'])), ENT_QUOTES, 'UTF-8') ?></span></div>
                        <div><strong>Payment Method</strong><span><?= htmlspecialchars($posPaymentMethodLabel($printInvoice['payment_method']), ENT_QUOTES, 'UTF-8') ?></span></div>
                        <div><strong>Payment Status</strong><span><?= htmlspecialchars($paymentStatusLabel, ENT_QUOTES, 'UTF-8') ?></span></div>
                        <div><strong>GST Pricing</strong><span><?= stripos((string) ($printInvoice['notes'] ?? ''), 'GST Price Mode: include') !== false ? 'GST Included' : 'GST Excluded' ?></span></div>
                        <?php if (!empty($printInvoice['is_direct_bill'])): ?>
                            <div><strong>Bill Type</strong><span>Direct Bill</span></div>
                        <?php endif; ?>
                    </section>
                </section>

                <table class="a4-invoice-items">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Item Description</th>
                            <th>HSN</th>
                            <th>Size</th>
                            <th class="number">Qty</th>
                            <th class="number">MRP</th>
                            <th class="number">Selling Price</th>
                            <th class="number">GST %</th>
                            <th class="number">Taxable Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($printItems as $index => $it): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>
                                <td>
                                    <?= htmlspecialchars($it['item_name']) ?>
                                    <?php
                                    $isCompFreeA4 = (float) ($it['total_price'] ?? 0) <= 0.0001 && (!empty($it['is_complementary']) || ((float) ($it['unit_price'] ?? 0) <= 0.0001 && empty($it['is_coupon_applied'])));
                                    $isCompBilledA4 = !empty($it['is_complementary']) && (float) ($it['total_price'] ?? 0) > 0.0001;
                                    ?>
                                    <?php if ($isCompFreeA4): ?>
                                        <small style="color:#16a34a;font-weight:700;">Complementary (Free)</small>
                                    <?php elseif ($isCompBilledA4): ?>
                                        <small style="color:var(--primary);font-weight:700;">Complementary (Billed)</small>
                                    <?php endif; ?>
                                    <?php if (!empty($it['scanned_code_display'])): ?>
                                        <small><?= htmlspecialchars($it['scanned_code_display']) ?></small>
                                    <?php endif; ?>
                                    <?php if (!empty($it['is_coupon_applied'])): ?>
                                        <small style="color:var(--primary);font-weight:700;">Coupon Applied<?= !empty($printInvoice['applied_coupon_code']) ? ' (' . htmlspecialchars($printInvoice['applied_coupon_code']) . ')' : '' ?></small>
                                    <?php endif; ?>
                                    <?php if (!empty($it['batch_no'])): ?>
                                        <small>Batch <?= htmlspecialchars($it['batch_no']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars((string) ($it['hsn_code'] ?? '') !== '' ? $it['hsn_code'] : '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($it['size'] ?: '-') ?></td>
                                <td class="number"><?= number_format((float) $it['qty'], 0) ?></td>
                                <td class="number">₹<?= number_format((float) ($it['mrp_price'] ?? 0), 2) ?></td>
                                <td class="number">₹<?= number_format((float) $it['unit_price'], 2) ?></td>
                                <td class="number"><?= htmlspecialchars($formatPosGstRate($it), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="number">₹<?= number_format((float) $it['total_price'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="a4-invoice-summary">
                    <div class="a4-invoice-discount">
                        <?php if ($printItemDiscountAmount > 0): ?>
                            Item Discount (included in taxable subtotal): ₹<?= number_format($printItemDiscountAmount, 2) ?>
                        <?php endif; ?>
                    </div>
                    <table>
                        <tr><th>Taxable Subtotal</th><td>₹<?= number_format((float) $printInvoice['total_amount'], 2) ?></td></tr>
                        <?php if ($printGstType === 'both'): ?>
                            <tr><th>CGST</th><td>₹<?= number_format($printCgstAmount, 2) ?></td></tr>
                            <tr><th>SGST</th><td>₹<?= number_format($printSgstAmount, 2) ?></td></tr>
                        <?php elseif ($printGstType === 'igst'): ?>
                            <tr><th>IGST</th><td>₹<?= number_format($printGstAmount, 2) ?></td></tr>
                        <?php else: ?>
                            <tr><th>GST Exempt</th><td>₹<?= number_format($printGstAmount, 2) ?></td></tr>
                        <?php endif; ?>
                        <tr><th>Total GST</th><td>₹<?= number_format($printGstAmount, 2) ?></td></tr>
                        <?php if ($printCouponDiscountAmount > 0): ?>
                            <tr><th>Coupon Discount</th><td>-₹<?= number_format($printCouponDiscountAmount, 2) ?></td></tr>
                        <?php endif; ?>
                        <?php if ((float) ($printInvoice['shipping_amount'] ?? 0) > 0): ?>
                            <tr><th>Shipping</th><td>₹<?= number_format((float) $printInvoice['shipping_amount'], 2) ?></td></tr>
                        <?php endif; ?>
                        <?php if (abs($printRoundOffAmount) >= 0.005): ?>
                            <tr><th>Round Off</th><td style="white-space: nowrap;"><?= $printRoundOffAmount > 0 ? '+' : '-' ?>₹<?= number_format(abs($printRoundOffAmount), 2) ?></td></tr>
                        <?php endif; ?>
                        <tr class="a4-invoice-total"><th>Invoice Total</th><td>₹<?= number_format((float) $printInvoice['net_amount'], 2) ?></td></tr>
                        <tr><th>Amount Paid</th><td>₹<?= number_format((float) ($printInvoice['paid_amount'] ?? 0), 2) ?></td></tr>
                        <tr><th>Balance Due</th><td>₹<?= number_format(max(0, (float) $printInvoice['net_amount'] - (float) ($printInvoice['paid_amount'] ?? 0)), 2) ?></td></tr>
                    </table>
                </div>

                <footer class="a4-invoice-footer">
                    <div><?= htmlspecialchars($receiptFooter !== '' ? $receiptFooter : 'Thank you for your business.', ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="a4-invoice-signature">Authorized Signatory</div>
                </footer>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2 pt-3">
                <a href="<?= \App\Core\Controller::url('/m/billing') ?>" class="btn btn-outline-secondary px-3" style="border-radius: 9999px;">
                    Close
                </a>
                <button type="button" class="btn btn-outline-primary fw-bold shadow-sm" onclick="printReceiptArea('a4')" style="border-radius: 9999px;">
                    <i class="bi bi-file-earmark-pdf me-1"></i> A4 Format
                </button>
                <button type="button" class="btn btn-primary fw-bold shadow-sm" onclick="printReceiptArea('pos')" style="border-radius: 9999px; background: var(--primary);">
                    <i class="bi bi-printer me-1"></i> POS Format
                </button>
                <?php if (stripos((string) ($printInvoice['notes'] ?? ''), 'Billing For: company') !== false || !empty($printInvoice['billing_company_name'])): ?>
                    <a href="<?= \App\Core\Controller::url('/production/outward?pos_invoice_id=' . (int) $printInvoice['id']) ?>" class="btn btn-success fw-bold shadow-sm" style="border-radius: 9999px;">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Move to Outward
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ======================================================== -->
<!-- MODAL: COMPLEMENTARY ITEM PRICING CHOICE (FREE / BILLED) -->
<!-- ======================================================== -->
<div class="modal fade" id="complementaryChoiceModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <div class="d-flex align-items-center gap-2.5">
                    <div style="width: 42px; height: 42px; background: #fef3c7; color: #d97706; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                        <i class="bi bi-gift"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Complementary Product</h5>
                        <small class="text-muted">Choose how to add this item to the bill</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="border rounded-3 p-3 bg-light mb-3">
                    <div class="fw-bold text-dark" id="compChoiceProductName">-</div>
                    <div class="small text-muted font-monospace" id="compChoiceProductMeta">-</div>
                    <div class="small fw-semibold text-primary mt-1">Actual Price: <span id="compChoiceActualPrice">₹0.00</span></div>
                </div>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-warning text-dark fw-semibold py-2" id="btnComplementaryFree">
                        <i class="bi bi-gift-fill me-1"></i> Free (₹0.00)
                    </button>
                    <button type="button" class="btn btn-primary fw-semibold py-2" id="btnComplementaryBilled">
                        <i class="bi bi-receipt me-1"></i> Billed (<span id="compChoiceBilledBtnPrice">₹0.00</span>)
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: AVAILABLE STOCKS SELECTION & FILTERS              -->
<!-- ======================================================== -->
<div class="modal fade" id="modalPosAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2.5 px-4" style="background: var(--primary);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i> Select Available Stock
                    <span class="badge bg-white text-primary ms-2" id="posAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="posFilterCategory" list="posFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." autocomplete="off">
                        <datalist id="posFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="posFilterSubcategory" list="posFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." autocomplete="off">
                        <datalist id="posFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="posFilterSubSubcategory" list="posFilterSubSubcategoryList" class="form-control form-control-sm" placeholder="Item Name..." autocomplete="off">
                        <datalist id="posFilterSubSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="posFilterProduct" list="posFilterProductList" class="form-control form-control-sm" placeholder="Product name..." autocomplete="off">
                        <datalist id="posFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="posFilterAttribute" list="posFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." autocomplete="off">
                        <datalist id="posFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="posFilterPrice" list="posFilterPriceList" class="form-control form-control-sm" placeholder="Price..." autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" id="btnClearPosStockFilters" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="posFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="posAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="posStockSelectAll" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="posAvailableStockTbody">
                                <?php
                                foreach ($variants as $pv):
                                    $pvQty = (int) ($pv['available_qty'] ?? 0);
                                    if ($pvQty <= 0)
                                        continue;
                                    $pvPriceNum = (float) ($pv['price'] ?? 0);
                                    $pvPriceStr = rtrim(rtrim(number_format($pvPriceNum, 2, '.', ''), '0'), '.');
                                    $rawPvCode = trim((string) ($pv['product_code'] ?? ''));
                                    $fullPvCode = preg_match('/^\d+$/', $rawPvCode)
                                        ? (\App\Services\QrService::formatBrandVariantCode((int) $pv['id']) ?: ('GRMV' . str_pad($rawPvCode, 3, '0', STR_PAD_LEFT)))
                                        : ($rawPvCode ?: \App\Services\QrService::formatBrandVariantCode((int) $pv['id']));
                                    $pvCatParts = array_filter([
                                        trim((string) ($pv['category_name'] ?? '')),
                                        trim((string) ($pv['subcategory_name'] ?? '')),
                                        trim((string) ($pv['sub_subcategory_name'] ?? '')),
                                    ]);
                                    ?>
                                    <tr class="pos-stock-row"
                                        data-variant-id="<?= (int) $pv['id'] ?>"
                                        data-concern-id="<?= (int) ($pv['concern_id'] ?? 0) ?>"
                                        data-sku="<?= htmlspecialchars((string) ($pv['product_code'] ?? '')) ?>"
                                        data-full-code="<?= htmlspecialchars((string) $fullPvCode) ?>"
                                        data-name="<?= htmlspecialchars((string) ($pv['name'] ?? '')) ?>"
                                        data-size="<?= htmlspecialchars((string) ($pv['size'] ?? 'Free')) ?>"
                                        data-category="<?= htmlspecialchars((string) ($pv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string) ($pv['subcategory_name'] ?? '')) ?>"
                                        data-subsubcategory="<?= htmlspecialchars((string) ($pv['sub_subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string) ($pv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($pvPriceStr) ?>"
                                        data-mrp="<?= htmlspecialchars((string) ($pv['mrp'] ?? 0)) ?>"
                                        data-gst="<?= htmlspecialchars((string) ($pv['gst_pct'] ?? 0)) ?>"
                                        data-stock="<?= $pvQty ?>"
                                        style="cursor: pointer;">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input pos-stock-row-check m-0" value="<?= (int) $pv['id'] ?>" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars((string) ($pv['name'] ?? '')) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars((string) $fullPvCode) ?></div>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars(!empty($pvCatParts) ? implode(' / ', $pvCatParts) : '—') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars((string) (($pv['attributes_text'] ?? '') !== '' ? $pv['attributes_text'] : ($pv['size'] ?? 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap fw-semibold"><?= $pvPriceNum > 0 ? ('₹' . htmlspecialchars($pvPriceStr)) : '—' ?></td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $pvQty ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="posAvailableEmptyRow" style="display: none;">
                                    <td colspan="6" class="text-center py-3 text-muted small">
                                        No available stock items match the selected filters.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2">
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" data-bs-dismiss="modal">Done</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- MODAL: SCANNER OPTIONS & SETTINGS                         -->
<!-- ======================================================== -->
<div class="modal fade" id="modalScannerOptions" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 490px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px;">
            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <div class="d-flex align-items-center gap-2.5">
                    <div style="width: 42px; height: 42px; background: var(--primary-light); color: var(--primary); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.35rem;">
                        <i class="bi bi-sliders2"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">POS Scanner Options</h5>
                        <small class="text-muted">Configure scanning hardware, audio feedback & behaviors</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <!-- 1. Preferred Scanner Mode -->
                <div class="mb-4">
                    <label class="form-label small fw-bold text-secondary text-uppercase mb-2" style="letter-spacing: 0.05em; font-size: 0.72rem;">Default Input Device</label>
                    <div class="row g-2">
                        <div class="col-4">
                            <div class="card h-100 p-2.5 text-center border scanner-opt-card active" id="card_opt_gun">
                                <i class="bi bi-upc-scan fs-3 text-primary mb-1"></i>
                                <span class="fw-bold small text-dark d-block" style="font-size: 0.8rem;">Barcode Gun</span>
                                <small class="text-muted" style="font-size: 0.68rem;">USB / Wireless</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="card h-100 p-2.5 text-center border scanner-opt-card" id="card_opt_manual">
                                <i class="bi bi-keyboard fs-3 text-secondary mb-1"></i>
                                <span class="fw-bold small text-dark d-block" style="font-size: 0.8rem;">Manual</span>
                                <small class="text-muted" style="font-size: 0.68rem;">Type Product Code</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Audio & Beep Feedback -->
                <div class="mb-3 p-3 rounded-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <span class="fw-bold text-dark d-block small">Scan Audio Feedback (Beep)</span>
                            <small class="text-muted" style="font-size: 0.72rem;">Play cashier confirmation tone when product barcode is detected</small>
                        </div>
                        <div class="form-check form-switch fs-5 m-0">
                            <input class="form-check-input" type="checkbox" id="opt_sound_enabled" checked>
                        </div>
                    </div>
                    <div class="pt-2 border-top d-flex justify-content-between align-items-center">
                        <small class="text-muted" style="font-size: 0.74rem;">Test Speaker Output:</small>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-0.5" id="btnTestSound" style="font-size: 0.75rem;">
                            <i class="bi bi-volume-up-fill me-1 text-success"></i> Test Beep
                        </button>
                    </div>
                </div>

                <!-- 3. Quantity Increment Behavior -->
                <div class="mb-3 p-3 rounded-3 bg-light border">
                    <label class="form-label small fw-bold text-dark mb-1">Quantity Increment Rule</label>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="opt_qty_rule" id="qty_rule_auto" value="auto" checked>
                        <label class="form-check-label small" for="qty_rule_auto">
                            <strong>Continuous Scanning (+1 Piece automatically)</strong>
                            <div class="text-muted" style="font-size: 0.72rem;">Best for high-volume retail. Each barcode scan increases quantity by 1.</div>
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="opt_qty_rule" id="qty_rule_prompt" value="prompt">
                        <label class="form-check-label small" for="qty_rule_prompt">
                            <strong>Prompt for Quantity on Scan</strong>
                            <div class="text-muted" style="font-size: 0.72rem;">Prompts for pieces after scanning each unique garment.</div>
                        </label>
                    </div>
                </div>

                <!-- 4. Continuous Auto-Focus -->
                <div class="p-3 rounded-3 bg-light border">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="fw-bold text-dark d-block small">Continuous Auto-Focus</span>
                            <small class="text-muted" style="font-size: 0.72rem;">Keep cursor locked on barcode box for hands-free scanner guns</small>
                        </div>
                        <div class="form-check form-switch fs-5 m-0">
                            <input class="form-check-input" type="checkbox" id="opt_auto_focus" checked>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 pb-4 px-4">
                <button type="button" class="btn btn-light rounded-pill px-3" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary rounded-pill px-4 fw-bold" id="btnSaveScannerOptions" style="background: var(--primary);">Save Options</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================== -->
<!-- INTERACTIVE POS JAVASCRIPT LOGIC                         -->
<!-- ======================================================== -->

<script>
window.POS_BILLING_CONFIG = <?= json_encode([
    'posEditData' => $editData,
    'posNetRoundMode' => $netRoundMode,
    'customerLookupUrl' => \App\Core\Controller::url('/api/pos/customer-lookup?phone='),
    'variantLookupUrl' => \App\Core\Controller::url('/api/pos/variant-lookup?q='),
    'canEditBilledPrice' => (bool)$canEditBilledPrice,
    'customerChannelsData' => array_values($channelsList),
    'channelCsrf' => (string)($csrfToken ?? \App\Core\Csrf::token()),
    'canEditChannel' => (bool)\App\Core\Auth::can('billing', 'edit'),
    'canDeleteChannel' => (bool)\App\Core\Auth::can('billing', 'delete'),
    'channelDeleteUrl' => \App\Core\Controller::url('/m/billing/channels/delete'),
    'channelUpdateUrl' => \App\Core\Controller::url('/m/billing/channels/update'),
    'channelAddUrl' => \App\Core\Controller::url('/m/billing/channels/add'),
    'thermalWidthMm' => $thermalWidthMm,
    'thermalWeight' => $thermalWeight,
    'thermalBold' => (bool)$thermalBold,
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Core\Controller::assetUrl('/assets/js/billing.js') ?>"></script>

<!-- Modal: Manage Customer Channels / Fields (View, Create, Edit, Delete) -->
<div class="modal fade" id="modalAddCustomerChannel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header py-3 border-bottom">
                <h6 class="modal-title fw-bold text-dark"><i class="bi bi-diagram-3 text-primary me-1"></i> Manage Customer Channels / Sources</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div id="new_channel_error" class="alert alert-danger py-2 px-3 small d-none"></div>
                <div class="p-3 rounded-3 border bg-light mb-3">
                    <div class="small fw-bold text-dark mb-2" id="channel_form_mode_title">Add New Customer Channel / Field</div>
                    <input type="hidden" id="edit_channel_id" value="">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-7">
                            <label for="new_channel_name" class="form-label small fw-semibold text-secondary mb-1">Customer Type / Channel Name <span class="text-danger">*</span></label>
                            <input type="text" id="new_channel_name" class="form-control form-control-sm" maxlength="80" placeholder="e.g. Instagram Order, Phone Order, Walk-in VIP">
                        </div>
                        <div class="col-md-5 d-flex gap-2 justify-content-end">
                            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btn_cancel_edit_channel">Cancel Edit</button>
                            <button type="button" class="btn btn-primary btn-sm fw-semibold" id="btn_save_customer_channel">
                                <i class="bi bi-check-lg me-1"></i> Save Field
                            </button>
                        </div>
                    </div>
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="new_channel_is_order">
                        <label class="form-check-label small fw-semibold text-dark" for="new_channel_is_order">
                            Enable Shipping, Payment Status, Advance Paid &amp; Pending fields
                        </label>
                        <div class="form-text small text-muted">Turn on for remote orders (like Website / WhatsApp). Leave off for direct walk-in bills.</div>
                    </div>
                </div>

                <div class="small fw-bold text-uppercase text-muted mb-2">Saved Customer Channels</div>
                <div class="table-responsive border rounded-3" style="max-height: 260px; overflow-y: auto;">
                    <table class="table table-hover align-middle mb-0 table-sm">
                        <thead class="table-light small">
                            <tr>
                                <th>Channel Name</th>
                                <th class="text-center">Field Mode</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="customer_channels_tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer py-2 border-top">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
