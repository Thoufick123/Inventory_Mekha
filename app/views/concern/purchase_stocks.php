<div class="container-fluid px-0">
    <?php
        $canEditPurchaseStock = !empty($canEditPurchaseStock);
        $canAddPurchaseStock = !empty($canAddPurchaseStock);
        $canDeletePurchaseStock = !empty($canDeletePurchaseStock);
    ?>
    <style>
        .compact-purchase-stock-table > :not(caption) > * > * {
            padding: 0.25rem 0.5rem;
            vertical-align: middle;
        }
        .compact-purchase-stock-table tbody .badge {
            font-size: 0.68rem;
        }
        .compact-purchase-stock-table .btn-sm {
            line-height: 1;
        }
        .purchase-stock-action-btn {
            width: 28px;
            height: 28px;
            padding: 0 !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px !important;
        }
        .purchase-stock-detail-card {
            padding: 0.75rem 0.95rem;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #ffffff;
            height: 100%;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .purchase-stock-detail-card.is-highlight {
            background: #f8fafc;
            border-color: #cbd5e1;
        }
        .purchase-stock-detail-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 0.25rem;
        }
        .purchase-stock-history-table thead th,
        .purchase-stock-history-table tbody td {
            padding: 0.55rem 0.85rem;
            vertical-align: middle;
        }
            #purchase-stock-ledger {
            font-size: .82rem;
            font-variant-numeric: tabular-nums;
        }
        #purchase-stock-ledger > :not(caption) > tr > * {
            padding: .25rem .4rem;
            line-height: 1.25;
        }
        #purchase-stock-ledger th,
        #purchase-stock-ledger .text-end {
            white-space: nowrap;
        }
        #purchase-stock-ledger tbody td:last-child:not([colspan]) {
            min-width: 13rem;
            overflow-wrap: anywhere;
        }
        :is(#viewRollConsolidated, #viewRollDetailed) :is(th, td:not([colspan]), .badge) {
            white-space: nowrap;
        }
        :is(#viewRollConsolidated, #viewRollDetailed) td:not([colspan]) > div:not(.d-flex):not(.d-inline-flex) {
            display: inline;
        }
        :is(#viewRollConsolidated, #viewRollDetailed) > .table-responsive > table > :is(tbody, thead) > tr > *,
        #purchase-trims-table > :is(tbody, thead) > tr > * {
            padding: .2rem .4rem !important;
            line-height: 1.2;
        }
    #damageAvailableStock .modal-header,
    #damageAvailableStock .modal-footer { padding: .35rem .65rem !important; }
    #damageAvailableStock .modal-body { padding: .4rem .65rem !important; }
    #damageAvailableStock .table-responsive:last-child { margin-bottom: 0 !important; }
    #damageAvailableStock .table th,
    #damageAvailableStock .table td {
        padding: 3px 7px !important;
        line-height: 1.25;
        vertical-align: middle;
    }
    #damageAvailableStock .modal-dialog { max-width: 60rem; }
    #damageAvailableStock .form-check-input[data-pick-stock] {
        width: 22px;
        height: 22px;
        margin: 0;
        vertical-align: middle;
        border: 2px solid #475569;
        cursor: pointer;
    }
    #damageAvailableStock [data-pick-stock]:checked {
        background-color: #185d99;
        border-color: #185d99;
    }
    #damageAvailableStock [data-pick-stock]:disabled { cursor: default; }
    #damageAvailableStock .stock-select-cell { text-align: center; }
    #damageAvailableStock th[scope="col"] { width: 1%; }
    #damageAvailableStock details:not([open]) {
        display: inline-block;
        margin: 0 0 0 .3rem !important;
    }
    #damageAvailableStock details dl {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: .15rem .5rem;
    }
    #damageAvailableStock details dd { margin: 0 !important; }
</style>
    <?php if ($activeTab !== 'damage'): ?>
        <?php
        $exportUrl = \App\Core\Controller::url('/m/purchase_stocks/export?tab=' . urlencode($activeTab));
        $currentModule = 'purchase_stocks';
        $prefix = 'pstock_exp';
        include __DIR__ . '/../partials/export_card.php';
        ?>
    <?php endif; ?>

    <!-- 3 High-Impact KPI Stat Cards -->
    <div class="row g-2 mb-2">
        <!-- Metric 1: Fabric Rolls Stock -->
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-2 bg-white border-start border-4 border-primary">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.70rem; letter-spacing: 0.05em;">Fabric Rolls Stock</div>
                        <h4 class="fw-bold mb-0 text-dark"><?= number_format($metrics['rolls_qty'], 0) ?> <span class="fs-6 fw-normal text-muted">Rolls</span></h4>
                        <div class="text-muted small mt-1" style="font-size: 0.75rem;">
                            <i class="bi bi-layers text-primary me-1"></i><strong><?= number_format($metrics['rolls_weight'], 2) ?> kg</strong> total fabric
                        </div>
                    </div>
                    <div class="rounded-3 p-2 bg-primary-subtle text-primary">
                        <i class="bi bi-stack fs-4"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Metric 2: Trims & Garment Other -->
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-2 bg-white border-start border-4 border-info">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.70rem; letter-spacing: 0.05em;">Trims & Garment Other</div>
                        <h4 class="fw-bold mb-0 text-dark"><?= number_format($metrics['other_qty'], 0) ?> <span class="fs-6 fw-normal text-muted">Units</span></h4>
                        <div class="text-muted small mt-1" style="font-size: 0.75rem;">
                            <i class="bi bi-box text-info me-1"></i><strong><?= $metrics['other_count'] ?></strong> distinct supply items
                        </div>
                    </div>
                    <div class="rounded-3 p-2 bg-info-subtle text-info">
                        <i class="bi bi-scissors fs-4"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Metric 3: Total Purchased Inventory Value -->
        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-2 bg-white border-start border-4 border-success">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="text-uppercase text-muted fw-bold mb-1" style="font-size: 0.70rem; letter-spacing: 0.05em;">Total Stock Valuation</div>
                        <h4 class="fw-bold mb-0 text-success">₹<?= number_format($metrics['grand_value'], 2) ?></h4>
                        <div class="text-muted small mt-1" style="font-size: 0.75rem;">
                            <i class="bi bi-check2-circle text-success me-1"></i>Across purchase stock categories
                        </div>
                    </div>
                    <div class="rounded-3 p-2 bg-success-subtle text-success">
                        <i class="bi bi-currency-rupee fs-4"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Inventory Card with 3 Sections / Tabs -->
    <div class="card border-0 shadow-sm rounded-3 mb-4 bg-white">
        <!-- Section Navigation Pills (3 Tabs) -->
        <div class="card-header bg-white border-bottom py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <ul class="nav nav-pills gap-2 mb-0" id="stockSectionTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link py-1 px-2 fw-semibold d-flex align-items-center gap-2 rounded-2 <?= $activeTab === 'rolls' ? 'active' : '' ?>"
                       href="<?= \App\Core\Controller::url('/m/purchase_stocks?tab=rolls') ?>">
                        <i class="bi bi-stack"></i>
                        <span>1. Fabric Rolls</span>
                        <span class="badge <?= $activeTab === 'rolls' ? 'bg-white text-primary' : 'bg-light text-secondary border' ?> rounded-pill ms-1">
                            <?= $rollViewMode === 'consolidated' ? count($consolidatedRolls) : count($rolls) ?>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-2 fw-semibold d-flex align-items-center gap-2 rounded-2 <?= $activeTab === 'garment_other' ? 'active' : '' ?>"
                       href="<?= \App\Core\Controller::url('/m/purchase_stocks?tab=garment_other') ?>">
                        <i class="bi bi-scissors"></i>
                        <span>2. Other Garments & Trims</span>
                        <span class="badge <?= $activeTab === 'garment_other' ? 'bg-white text-primary' : 'bg-light text-secondary border' ?> rounded-pill ms-1">
                            <?= count($garmentOther) ?>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-2 fw-semibold d-flex align-items-center gap-2 rounded-2 <?= $activeTab === 'damage' ? 'active' : '' ?>"
                       href="<?= \App\Core\Controller::url('/m/purchase_stocks?tab=damage') ?>">
                        <i class="bi bi-shield-x"></i>
                        <span>3. Purchase Damage</span>
                        <span class="badge <?= $activeTab === 'damage' ? 'bg-white text-primary' : 'bg-light text-secondary border' ?> rounded-pill ms-1">
                            <?= count($damages ?? []) ?>
                        </span>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-1 px-2 fw-semibold d-flex align-items-center gap-2 rounded-2 <?= $activeTab === 'ledger' ? 'active' : '' ?>"
                       href="<?= \App\Core\Controller::url('/m/purchase_stocks?tab=ledger') ?>">
                        <i class="bi bi-journal-text"></i>
                        <span>4. Purchase Stock Ledger</span>
                        <span class="badge <?= $activeTab === 'ledger' ? 'bg-white text-primary' : 'bg-light text-secondary border' ?> rounded-pill ms-1">
                            <?= count($purchaseLedger ?? []) ?>
                        </span>
                    </a>
                </li>
            </ul>
        </div>

        <?php if ($activeTab !== 'damage'): ?>
        <!-- Filter & Search Toolbar -->
        <div class="card-body py-1 px-2 border-bottom bg-light">
            <form method="GET" action="<?= \App\Core\Controller::url('/m/purchase_stocks') ?>" class="row g-2 align-items-center">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">

                <div class="col-12 col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" name="q" class="form-control border-start-0 ps-0" placeholder="Search by Code, Name, Pattern, Color, Bill #..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                </div>

                <div class="col-6 col-md-4">
                    <select name="supplier_id" class="form-select form-select-sm">
                        <option value="">-- All Suppliers --</option>
                        <?php foreach ($suppliers as $sup): ?>
                            <option value="<?= $sup['id'] ?>" <?= ($supplierFilter == $sup['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sup['name']) ?> <?= !empty($sup['company_name']) ? ('(' . htmlspecialchars($sup['company_name']) . ')') : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary px-3 rounded-2 fw-semibold shadow-sm">
                        <i class="bi bi-funnel me-1"></i> Filter
                    </button>
                    <?php if (!empty($search) || !empty($supplierFilter)): ?>
                        <a href="<?= \App\Core\Controller::url('/m/purchase_stocks?tab=' . $activeTab . '&concern_id=' . (int)($selectedCid ?? 0)) ?>" class="btn btn-sm btn-outline-secondary px-2 rounded-2">
                            Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- ============================================== -->
        <!-- TAB SECTION 1: FABRIC ROLLS                    -->
        <!-- ============================================== -->
        <?php if ($activeTab === 'rolls'): ?>
            <!-- View A: Consolidated Color & Design Stock (Duplicates removed, Qty added to previous count) -->
            <div id="viewRollConsolidated" class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 text-center small">
                        <thead class="table-light">
                            <tr class="fw-bold text-uppercase text-secondary" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                                <th class="ps-3" style="width: 36px;">#</th>
                                <th scope="col" class="text-start">Concern</th>
                                <th class="text-start">Fabric Name</th>
                                <th class="text-start">Design / Pattern</th>
                                <th>Color</th>
                                <th>Purchase Date</th>
                                <th>HSN</th>
                                <th class="table-primary text-primary fw-bold">Stock</th>
                                <th>Weight</th>
                                <th class="text-end">Unit Rate</th>
                                <th class="text-end">Valuation (₹)</th>
                                <th style="width: 90px;">Status</th>
                                <th class="pe-3" style="width: 132px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($consolidatedRolls)): ?>
                                <tr>
                                    <td colspan="13" class="text-center py-5 text-muted">
                                        <i class="bi bi-stack display-6 text-secondary d-block mb-2"></i>
                                        <strong>No fabric roll specifications registered yet.</strong>
                                        <div class="small mt-1">Record a purchase bill and click <strong>Add to Stock</strong> in Label Generation to automatically populate the Color & Design roll stock registry.</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $cIdx = 1; foreach ($consolidatedRolls as $cr): ?>
                                    <?php
                                    $labelFabric = $cr['last_item_name'] ?: 'Fabric Material';
                                    $labelColor = $cr['last_item_color'] ?: 'STANDARD';
                                    $labelDesign = trim($cr['last_item_pattern'] ?: ($cr['last_item_specification'] ?: 'PLAIN'));
                                    $labelPrice = (float)($cr['last_item_unit_price'] ?: ($cr['last_item_mrp'] ?: 0));
                                    $labelHeader = '';
                                    $labelRef = $cr['last_bill_no'] ?: ('PO-' . ($cr['last_item_bill_id'] ?? ''));
                                    $labelConcern = trim((string)($cr['last_item_brand_name'] ?? '')) ?: (\App\Core\Auth::concern()['name'] ?? 'GRM Inventory');
                                    $qrPayload = \App\Services\QrService::generateTagCode(
                                        $cr['last_item_name'] ?: 'Fabric',
                                        $cr['last_item_color'] ?? '',
                                        $labelDesign,
                                        (string)($cr['last_item_id'] ?? '')
                                    );
                                    ?>
                                    <tr>
                                        <td class="text-muted fw-semibold py-1 px-2"><?= $cIdx++ ?></td>
                                        <td class="text-start py-1 px-2"><?= htmlspecialchars($cr['concern_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="text-start py-1 px-2 fw-semibold text-dark">
                                            <?= htmlspecialchars($labelFabric, ENT_QUOTES, 'UTF-8') ?>
                                        </td>
                                        <td class="text-start py-1 px-2">
                                            <div class="fw-bold text-dark font-monospace">
                                                <i class="bi bi-palette text-primary me-1"></i><?= htmlspecialchars($cr['design_name']) ?>
                                            </div>
                                            <?php if ((float)($cr['spec_qty'] ?? 0) > 0 || (float)($cr['spec_weight'] ?? 0) > 0): ?>
                                                <div class="text-muted" style="font-size: 0.70rem;">
                                                    Spec: <?= (float)($cr['spec_qty'] ?? 0) ?> × <?= number_format((float)($cr['spec_weight'] ?? 0), 2) ?> kg
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-1 px-2">
                                            <span class="badge bg-light text-dark border px-1 py-1 text-uppercase fw-semibold">
                                                <i class="bi bi-circle-fill me-1" style="font-size: 0.55rem; color: var(--primary);"></i><?= htmlspecialchars($cr['color']) ?>
                                            </span>
                                        </td>
                                        <td class="py-1 px-2"><?= htmlspecialchars($cr['purchase_date'] ?: 'No date', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="font-monospace small py-1 px-2"><?= htmlspecialchars($cr['hsn_code'] ?: '-') ?></td>
                                        <td class="table-primary text-primary fw-bold py-1 px-2">
                                            <?= (float)$cr['qty'] ?> <span class="fw-normal text-muted"><?= htmlspecialchars($cr['unit'] ?: 'Rolls') ?></span>
                                        </td>
                                        <td class="fw-bold text-secondary py-1 px-2">
                                            <?= number_format((float)$cr['net_weight'], 2) ?> kg
                                        </td>
                                        <td class="text-end fw-semibold text-dark py-1 px-2">
                                            ₹<?= number_format((float)$cr['last_unit_price'], 2) ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark py-1 px-2">
                                            ₹<?= number_format((float)$cr['total_value'], 2) ?>
                                        </td>
                                        <td class="py-1 px-2">
                                            <span class="badge bg-<?= (float)$cr['qty'] > 0 ? 'success' : 'secondary' ?> text-white px-2 py-1">
                                                <?= (float)$cr['qty'] > 0 ? 'IN STOCK' : 'OUT OF STOCK' ?>
                                            </span>
                                        </td>
                                        <td class="py-1 px-2">
                                            <div class="d-flex justify-content-center gap-1">
                                            <button type="button" class="btn btn-outline-info btn-sm purchase-stock-action-btn"
                                                data-section-type="rolls"
                                                data-concern-id="<?= (int)$cr['concern_id'] ?>"
                                                data-color="<?= htmlspecialchars($cr['source_color'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-design="<?= htmlspecialchars($cr['source_design_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-purchase-date="<?= htmlspecialchars($cr['source_purchase_date'], ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="viewPurchaseStock(this)"
                                                title="View roll stock details &amp; batches">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-primary btn-sm purchase-stock-action-btn"
                                                data-qr="<?= htmlspecialchars($qrPayload, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-concern="<?= htmlspecialchars($labelConcern, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-ref="<?= htmlspecialchars($labelRef, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-title="<?= htmlspecialchars($labelHeader, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-fabric="<?= htmlspecialchars($labelFabric, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-color="<?= htmlspecialchars($labelColor, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-design="<?= htmlspecialchars($labelDesign, ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-price="<?= htmlspecialchars('₹' . number_format($labelPrice, 2), ENT_QUOTES, 'UTF-8') ?>"
                                                data-label-code="<?= htmlspecialchars($qrPayload, ENT_QUOTES, 'UTF-8') ?>"
                                                onclick="showRollQr(this)"
                                                title="Preview the exact fabric roll label">
                                                <i class="bi bi-qr-code"></i>
                                            </button>
                                            <?php if ($canEditRollStock): ?>
                                                <button type="button" class="btn btn-outline-secondary btn-sm purchase-stock-action-btn"
                                                    data-concern-id="<?= (int)$cr['concern_id'] ?>"
                                                    data-source-color="<?= htmlspecialchars($cr['source_color'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-design="<?= htmlspecialchars($cr['source_design_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-purchase-date="<?= htmlspecialchars($cr['source_purchase_date'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-spec-qty="<?= htmlspecialchars(number_format((float)($cr['source_spec_qty'] ?? $cr['spec_qty'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-spec-weight="<?= htmlspecialchars(number_format((float)($cr['source_spec_weight'] ?? $cr['spec_weight'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-color="<?= htmlspecialchars($cr['color'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-design="<?= htmlspecialchars($cr['design_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-hsn="<?= htmlspecialchars($cr['hsn_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-qty="<?= htmlspecialchars(number_format((float)$cr['qty'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-weight="<?= htmlspecialchars(number_format((float)$cr['net_weight'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-unit="<?= htmlspecialchars($cr['unit'] ?: 'Rolls', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-rate="<?= htmlspecialchars(number_format((float)$cr['last_unit_price'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-total="<?= htmlspecialchars(number_format((float)$cr['total_value'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    onclick="editConsolidatedRoll(this)"
                                                    title="Edit this fabric stock by purchase bill">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($canDeletePurchaseStock): ?>
                                                <button type="button" class="btn btn-outline-danger btn-sm purchase-stock-action-btn"
                                                    data-section-type="rolls"
                                                    data-concern-id="<?= (int)$cr['concern_id'] ?>"
                                                    data-source-color="<?= htmlspecialchars($cr['source_color'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-design="<?= htmlspecialchars($cr['source_design_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-purchase-date="<?= htmlspecialchars($cr['source_purchase_date'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-spec-qty="<?= htmlspecialchars(number_format((float)($cr['source_spec_qty'] ?? $cr['spec_qty'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-source-spec-weight="<?= htmlspecialchars(number_format((float)($cr['source_spec_weight'] ?? $cr['spec_weight'] ?? 0), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label="<?= htmlspecialchars($cr['design_name'] . ' (' . $cr['color'] . ')', ENT_QUOTES, 'UTF-8') ?>"
                                                    onclick="confirmDeletePurchaseStock(this)"
                                                    title="Delete fabric roll stock">
                                                    <i class="bi bi-trash3"></i>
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

            <style>
                #rollQrModal .label-sticker {
                    width: 100%;
                    max-width: 420px;
                    min-height: 140px;
                    background: #fff;
                    border: 1.5px solid #0f172a;
                    border-radius: 10px;
                    padding: 8px 12px;
                    display: flex;
                    flex-direction: column;
                    box-sizing: border-box;
                    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
                    color: #0f172a;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
                }
                #rollQrModal .label-header-bar {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 6px;
                    padding-bottom: 4px;
                }
                #rollQrModal .concern-check-icon {
                    width: 17px;
                    height: 17px;
                    margin-right: 6px;
                    border-radius: 4px;
                    background: var(--primary);
                    color: #fff;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    flex-shrink: 0;
                    font-size: 11px;
                }
                #rollQrModal .concern-name-text {
                    max-width: 170px;
                    overflow: hidden;
                    color: #0f172a;
                    font-size: 0.82rem;
                    font-weight: 800;
                    letter-spacing: 0.04em;
                    text-overflow: ellipsis;
                    text-transform: uppercase;
                    white-space: nowrap;
                }
                #rollQrModal .ref-pill-badge {
                    padding: 1px 7px;
                    border: 1px solid #bae6fd;
                    border-radius: 12px;
                    background: #e0f2fe;
                    color: #0284c7;
                    font-family: monospace;
                    font-size: 0.70rem;
                    font-weight: 600;
                    white-space: nowrap;
                }
                #rollQrModal .label-divider {
                    margin: 4px 0 6px;
                    border-top: 1px dashed #cbd5e1;
                }
                #rollQrModal .label-body-content {
                    display: flex;
                    flex: 1;
                    align-items: center;
                    gap: 10px;
                }
                #rollQrModal .label-qr-wrapper,
                #rollQrModal .label-qr-box {
                    width: 76px;
                    height: 76px;
                    flex-shrink: 0;
                }
                #rollQrModal .label-qr-wrapper {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: #fff;
                }
                #rollQrModal .label-details-stack {
                    flex: 1;
                    overflow: hidden;
                    font-size: 0.76rem;
                    line-height: 1.35;
                }
                #rollQrModal .label-item-title {
                    margin-bottom: 2px;
                    overflow: hidden;
                    color: #0f172a;
                    font-size: 0.86rem;
                    font-weight: 800;
                    text-overflow: ellipsis;
                    text-transform: uppercase;
                    white-space: nowrap;
                }
                #rollQrModal .label-detail-row {
                    overflow: hidden;
                    color: #334155;
                    font-size: 0.75rem;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                }
                #rollQrModal .detail-label {
                    margin-right: 3px;
                    color: #64748b;
                    font-weight: 500;
                }
                #rollQrModal .detail-val {
                    color: #0f172a;
                    font-weight: 600;
                }
            </style>
            <?php if ($canEditRollStock): ?>
                <div class="modal fade" id="editConsolidatedRollModal" tabindex="-1" aria-labelledby="editConsolidatedRollModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content">
                            <form action="<?= \App\Core\Controller::url('/m/purchase_stocks/update_consolidated_roll') ?>" method="POST">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                <input type="hidden" name="concern_id" id="edit_roll_concern_id">
                                <input type="hidden" name="item_id" id="edit_roll_item_id">
                                <input type="hidden" name="item_code" id="edit_roll_item_code">
                                <input type="hidden" name="specification" id="edit_roll_specification">
                                <input type="hidden" name="mrp" id="edit_roll_mrp" value="0">
                                <div class="modal-header py-2">
                                    <h5 class="modal-title fs-6 fw-bold" id="editConsolidatedRollModalLabel">Edit Fabric Stock by Purchase Bill</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="alert alert-info py-2 mb-3 small">
                                        Select the invoice line to edit. Only that bill's stock values change; the original purchase bill stays unchanged.
                                    </div>
                                    <div class="mb-3">
                                        <label for="edit_roll_invoice_line" class="form-label small fw-semibold">Purchase Bill / Invoice</label>
                                        <select class="form-select form-select-sm" id="edit_roll_invoice_line" required>
                                            <option value="">Loading matching purchase bills...</option>
                                        </select>
                                        <div class="small text-muted mt-1" id="edit_roll_bill_context" aria-live="polite"></div>
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="edit_roll_item_name" class="form-label small fw-semibold">Fabric Name</label>
                                            <input type="text" class="form-control form-control-sm" id="edit_roll_item_name" name="item_name" maxlength="255" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="edit_roll_design" class="form-label small fw-semibold">Design Name / Pattern</label>
                                            <input type="text" class="form-control form-control-sm" id="edit_roll_design" name="pattern" maxlength="255" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_color" class="form-label small fw-semibold">Color / Shade</label>
                                            <input type="text" class="form-control form-control-sm" id="edit_roll_color" name="color" maxlength="100" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_hsn" class="form-label small fw-semibold">HSN</label>
                                            <input type="text" class="form-control form-control-sm font-monospace" id="edit_roll_hsn" name="hsn_code" maxlength="50" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-gst-target="#edit_roll_gst_rate" autocomplete="off">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_gst_rate" class="form-label small fw-semibold">GST Rate (%)</label>
                                            <input type="number" class="form-control form-control-sm" id="edit_roll_gst_rate" name="gst_rate" min="0" max="100" step="0.01" readonly>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_qty" class="form-label small fw-semibold">This Bill's Stock Quantity</label>
                                            <input type="number" class="form-control form-control-sm" id="edit_roll_qty" name="qty" min="0" max="9999999999.99" step="0.01" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_unit" class="form-label small fw-semibold">Unit</label>
                                            <input type="text" class="form-control form-control-sm" id="edit_roll_unit" name="unit" maxlength="50" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_weight" class="form-label small fw-semibold">Total Fabric Weight (kg)</label>
                                            <input type="number" class="form-control form-control-sm" id="edit_roll_weight" name="net_weight" min="0" max="9999999999.99" step="0.01" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_rate" class="form-label small fw-semibold">Unit Rate (₹)</label>
                                            <input type="number" class="form-control form-control-sm" id="edit_roll_rate" name="unit_price" min="0" max="9999999999.99" step="0.01" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_roll_total" class="form-label small fw-semibold">Total Valuation (₹)</label>
                                            <input type="number" class="form-control form-control-sm" id="edit_roll_total" name="total_value" min="0" max="9999999999.99" step="0.01" required>
                                        </div>
                                        <div class="col-12">
                                            <label for="edit_roll_reason" class="form-label small fw-semibold">Reason for Edit *</label>
                                            <textarea class="form-control form-control-sm" id="edit_roll_reason" name="edit_reason" rows="2" maxlength="1000" required placeholder="Explain why this purchase stock line is being changed"></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer py-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>Save Changes</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- View B: Individual Roll Batches (Detailed Roll Breakdown) -->
            <div id="viewRollDetailed" class="card-body p-0" style="<?= $rollViewMode === 'consolidated' ? 'display: none;' : '' ?>">
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 text-center small compact-purchase-stock-table">
                        <thead class="table-light">
                            <tr class="fw-bold text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                                <th style="width: 40px;">#</th>
                                <th scope="col" class="text-start">Concern</th>
                                <th style="width: 60px;">Photo</th>
                                <th style="width: 110px;">Roll Code</th>
                                <th class="text-start">Fabric / Pattern</th>
                                <th>Color / Shade</th>
                                <th>HSN</th>
                                <th>Weight (kg)</th>
                                <th>Inward Qty</th>
                                <th>Available Stock</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Total (₹)</th>
                                <th class="text-start">Bill & Supplier</th>
                                <th style="width: 100px;">Status</th>
                                <th style="width: 90px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rolls)): ?>
                                <tr>
                                    <td colspan="15" class="text-center py-5 text-muted">
                                        <i class="bi bi-stack display-6 text-secondary d-block mb-2"></i>
                                        <strong>No fabric rolls found in purchase stock.</strong>
                                        <div class="small mt-1">Record a purchase bill with fabric rolls and click <strong>Add to Stock</strong> in Label Generation to track roll inventory.</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php 
                                $rIdx = 1;
                                foreach ($rolls as $r): 
                                    $isInStock = ($r['inward_status'] ?? '') === 'completed';
                                    $wt = (float)($r['net_weight'] ?? 0);
                                    $qty = (float)($r['qty'] ?? 1);
                                    $availQty = isset($r['available_qty']) ? (float)$r['available_qty'] : $qty;
                                    $availWt = isset($r['available_weight']) ? (float)$r['available_weight'] : $wt;
                                    $allocQty = (float)($r['allocated_qty'] ?? 0);
                                    $dmgQty = (float)($r['damaged_qty'] ?? 0);
                                    $uPrice = (float)($r['unit_price'] ?? 0);
                                    $tot = (float)($r['total_price'] ?? 0);

                                    $cleanTitle = htmlspecialchars($r['item_name'] ?: 'Fabric Roll');
                                    if (($r['item_name'] === $r['item_code'] || is_numeric($r['item_name'])) && !empty($r['pattern'])) {
                                        $cleanTitle = htmlspecialchars(ucwords($r['pattern'])) . ' Fabric';
                                    }
                                ?>
                                    <tr>
                                        <td class="text-muted fw-semibold"><?= $rIdx++ ?></td>
                                        <td class="text-start py-1 px-2"><?= htmlspecialchars($r['concern_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <?php if (!empty($r['photo_path'])): ?>
                                                <a href="<?= htmlspecialchars($r['photo_path']) ?>" target="_blank" title="View Full Roll Sample">
                                                    <img src="<?= htmlspecialchars($r['photo_path']) ?>" alt="Roll Photo" class="rounded border shadow-sm" style="width: 36px; height: 36px; object-fit: cover;">
                                                </a>
                                            <?php else: ?>
                                                <span class="d-inline-flex align-items-center justify-content-center rounded border bg-light text-muted" style="width: 36px; height: 36px;"><i class="bi bi-image"></i></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="font-monospace fw-bold text-dark badge bg-light text-dark border">
                                                <?= htmlspecialchars($r['item_code'] ?: ('#' . $r['id'])) ?>
                                            </span>
                                        </td>
                                        <td class="text-start">
                                            <div class="fw-bold text-dark"><?= $cleanTitle ?></div>
                                            <?php if (!empty($r['pattern'])): ?>
                                                <div class="text-muted small" style="font-size: 0.72rem;">Pattern: <?= htmlspecialchars($r['pattern']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($r['color'])): ?>
                                                <span class="badge bg-light text-dark border fw-normal text-capitalize">
                                                    <i class="bi bi-circle-fill me-1" style="font-size: 0.55rem; color: var(--primary);"></i><?= htmlspecialchars($r['color']) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="font-monospace small"><?= htmlspecialchars($r['hsn_code'] ?: '-') ?></td>
                                        <td class="fw-semibold text-secondary">
                                            <?= $wt > 0 ? number_format($wt, 2) . ' kg' : '-' ?>
                                        </td>
                                        <td class="fw-bold text-dark">
                                            <?= (float)$availQty ?> <span class="fw-normal text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($r['unit'] ?: 'Rolls') ?></span>
                                            <?php if ($allocQty > 0 || $dmgQty > 0): ?>
                                                <div class="text-muted fw-normal" style="font-size: 0.68rem;">(Inward: <?= (float)$qty ?>)</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($isInStock): ?>
                                                <?php if ($availQty <= 0): ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1">
                                                        <i class="bi bi-x-circle me-1"></i>0 Rolls (Utilized)
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                        <i class="bi bi-check-circle me-1"></i><?= (float)$availQty ?> <?= htmlspecialchars($r['unit'] ?: 'Rolls') ?> (<?= number_format($availWt, 2) ?> kg)
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($allocQty > 0): ?>
                                                    <div class="text-primary small" style="font-size: 0.68rem;"><i class="bi bi-arrow-right-short"></i><?= (float)$allocQty ?> in program</div>
                                                <?php endif; ?>
                                                <?php if ($dmgQty > 0): ?>
                                                    <div class="text-danger small" style="font-size: 0.68rem;"><i class="bi bi-exclamation-triangle me-1"></i><?= (float)$dmgQty ?> damaged</div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1">
                                                    <i class="bi bi-hourglass-split me-1"></i><?= (float)$qty ?> In Transit
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-semibold text-dark">
                                            ₹<?= number_format($uPrice, 2) ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark">
                                            ₹<?= number_format($tot, 2) ?>
                                        </td>
                                        <td class="text-start">
                                            <div>
                                                <a href="<?= \App\Core\Controller::url('/m/purchase_billing/view?id=' . $r['purchase_bill_id']) ?>" class="fw-semibold text-primary font-monospace text-decoration-none" title="View Purchase Bill">
                                                    <?= htmlspecialchars($r['bill_no']) ?>
                                                </a>
                                            </div>
                                            <div class="text-muted" style="font-size: 0.70rem;">
                                                <?= htmlspecialchars($r['supplier_name'] ?: 'Direct Supplier') ?> &bull; <?= date('d M Y', strtotime($r['bill_date'])) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($isInStock): ?>
                                                <span class="badge bg-success text-white px-2 py-1" style="font-size: 0.68rem;">IN STOCK</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 0.68rem;">PENDING</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex justify-content-center gap-1">
                                                <a href="<?= \App\Core\Controller::url('/m/purchase_billing/view?id=' . $r['purchase_bill_id']) ?>" class="btn btn-outline-secondary btn-sm purchase-stock-action-btn" title="View Bill">
                                                    <i class="bi bi-receipt"></i>
                                                </a>
                                                <a href="<?= \App\Core\Controller::url('/m/label_generation?tab=purchase_raw&roll=' . urlencode($r['item_code'])) ?>" class="btn btn-outline-primary btn-sm purchase-stock-action-btn" title="Print QR Label">
                                                    <i class="bi bi-qr-code"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- ============================================== -->
        <!-- TAB SECTION 2: OTHER GARMENTS & TRIMS          -->
        <!-- ============================================== -->
        <?php if ($activeTab === 'garment_other'): ?>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="purchase-trims-table" class="table table-hover align-middle mb-0 text-center small">
                        <thead class="table-light">
                            <tr class="fw-bold text-uppercase text-secondary" style="font-size: 0.72rem; letter-spacing: 0.03em;">
                                <th class="ps-3" style="width: 36px;">#</th>
                                <th scope="col" class="text-start">Concern</th>
                                <th style="width: 96px;">Code</th>
                                <th class="text-start">Supply Item</th>
                                <th>Unit</th>
                                <th>Inwarded</th>
                                <th>Available</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Valuation (₹)</th>
                                <th style="width: 90px;">Status</th>
                                <th class="pe-3" style="width: 132px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($garmentOther)): ?>
                                <tr>
                                    <td colspan="11" class="text-center py-5 text-muted">
                                        <i class="bi bi-scissors display-6 text-secondary d-block mb-2"></i>
                                        <strong>No garment supplies or trims found in purchase stock.</strong>
                                        <div class="small mt-1">Record buttons, threads, zippers, or trims in purchase billing and inward them via <strong>Add to Stock</strong> in Label Generation.</div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php 
                                $gIdx = 1;
                                foreach ($garmentOther as $g): 
                                    $isInStock = ($g['inward_status'] ?? '') === 'completed';
                                    $qty = (float)($g['qty'] ?? 1);
                                    $availableQty = (float)($g['available_qty'] ?? $qty);
                                    $uPrice = (float)($g['unit_price'] ?? 0);
                                    $tot = (float)($g['available_value'] ?? $g['total_price'] ?? 0);
                                    $labelDesign = trim($g['pattern'] ?: ($g['specification'] ?: 'STANDARD'));
                                    $labelItemName = $g['item_name'] ?: 'Garment Supply';
                                    $labelCode = \App\Services\QrService::generateTagCode(
                                        $g['item_name'] ?: 'Trims',
                                        $g['color'] ?? '',
                                        $labelDesign,
                                        (string)$g['id']
                                    );
                                    $labelPrice = '₹' . number_format($uPrice, 2);
                                    $labelConcern = trim((string)($g['brand_name'] ?? '')) ?: ($g['concern_name'] ?: 'GRM Inventory');
                                    $labelRef = $g['bill_no'] ?: ('PO-' . $g['purchase_bill_id']);
                                ?>
                                    <tr>
                                        <td class="ps-3 text-muted fw-semibold py-1 px-2"><?= $gIdx++ ?></td>
                                        <td class="text-start py-1 px-2"><?= htmlspecialchars($g['concern_name'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="py-1 px-2">
                                            <span class="font-monospace fw-bold text-dark badge bg-light text-dark border" style="font-size: 0.72rem;">
                                                <?= htmlspecialchars($g['item_code'] ?: ('SUP-' . $g['id'])) ?>
                                            </span>
                                        </td>
                                        <td class="text-start py-1 px-2">
                                            <div class="fw-bold text-dark font-monospace text-uppercase"><?= htmlspecialchars($g['item_name']) ?></div>
                                            <?php if (!empty($g['specification']) && $g['specification'] !== $g['item_name']): ?>
                                                <div class="text-muted small" style="font-size: 0.72rem;"><?= htmlspecialchars($g['specification']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-1 px-2">
                                            <span class="badge bg-light text-secondary border" style="font-size: 0.72rem;"><?= htmlspecialchars($g['unit'] ?: 'Pcs') ?></span>
                                        </td>
                                        <td class="fw-bold text-dark py-1 px-2">
                                            <?= (float)$qty ?> <span class="fw-normal text-muted"><?= htmlspecialchars($g['unit'] ?: 'Pcs') ?></span>
                                        </td>
                                        <td class="table-primary py-1 px-2">
                                            <?php if ($isInStock && $availableQty > 0): ?>
                                                <span class="fw-bold text-primary">
                                                    <?= number_format($availableQty, 2) ?> <span class="fw-normal text-muted"><?= htmlspecialchars($g['unit'] ?: 'Pcs') ?></span>
                                                </span>
                                            <?php elseif ($isInStock): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1" style="font-size: 0.7rem;">
                                                    <i class="bi bi-shield-x me-1"></i>Out of Stock
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-1" style="font-size: 0.7rem;">
                                                    <i class="bi bi-hourglass-split me-1"></i>Pending Inward
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-semibold text-dark py-1 px-2">
                                            ₹<?= number_format($uPrice, 2) ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark py-1 px-2">
                                            ₹<?= number_format($tot, 2) ?>
                                        </td>
                                        <td class="py-1 px-2">
                                            <?php if ($isInStock && $availableQty > 0): ?>
                                                <span class="badge bg-success text-white px-2 py-1" style="font-size: 0.68rem;">IN STOCK</span>
                                            <?php elseif ($isInStock): ?>
                                                <span class="badge bg-danger text-white px-2 py-1" style="font-size: 0.68rem;">QUARANTINED</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark px-2 py-1" style="font-size: 0.68rem;">PENDING</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex justify-content-center gap-1">
                                                <button type="button" class="btn btn-outline-info btn-sm purchase-stock-action-btn"
                                                    data-section-type="garment_other"
                                                    data-item-id="<?= (int)$g['id'] ?>"
                                                    data-concern-id="<?= (int)$g['concern_id'] ?>"
                                                    onclick="viewPurchaseStock(this)"
                                                    title="View stock item details">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <button type="button" class="btn btn-outline-primary btn-sm purchase-stock-action-btn"
                                                    data-qr="<?= htmlspecialchars($labelCode, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-concern="<?= htmlspecialchars($labelConcern, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-ref="<?= htmlspecialchars($labelRef, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-title="<?= htmlspecialchars($labelItemName, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-field1-label="Item"
                                                    data-label-fabric="<?= htmlspecialchars($labelItemName, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-color="<?= htmlspecialchars($g['color'] ?: 'STANDARD', ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-design="<?= htmlspecialchars($labelDesign, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-price="<?= htmlspecialchars($labelPrice, ENT_QUOTES, 'UTF-8') ?>"
                                                    data-label-code="<?= htmlspecialchars($labelCode, ENT_QUOTES, 'UTF-8') ?>"
                                                    onclick="showRollQr(this)"
                                                    title="Preview the exact supply label">
                                                    <i class="bi bi-qr-code"></i>
                                                </button>
                                                <?php if ($canEditPurchaseStock): ?>
                                                    <button type="button" class="btn btn-outline-secondary btn-sm purchase-stock-action-btn" title="Edit this stock item"
                                                        data-stock-type="garment_other"
                                                        data-item-id="<?= (int)$g['id'] ?>"
                                                        data-concern-id="<?= (int)$g['concern_id'] ?>"
                                                        data-item-name="<?= htmlspecialchars($g['item_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-item-code="<?= htmlspecialchars($g['item_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-specification="<?= htmlspecialchars($g['specification'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-color="<?= htmlspecialchars($g['color'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-unit="<?= htmlspecialchars($g['unit'] ?? 'Pieces', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-qty="<?= htmlspecialchars((string)$qty, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-unit-price="<?= htmlspecialchars((string)$uPrice, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-mrp="0"
                                                        data-total-value="<?= htmlspecialchars((string)$g['total_price'], ENT_QUOTES, 'UTF-8') ?>"
                                                        onclick="editPurchaseStockItem(this)">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php if ($canDeletePurchaseStock): ?>
                                                    <button type="button" class="btn btn-outline-danger btn-sm purchase-stock-action-btn" title="Delete this stock item"
                                                        data-section-type="garment_other"
                                                        data-item-id="<?= (int)$g['id'] ?>"
                                                        data-concern-id="<?= (int)$g['concern_id'] ?>"
                                                        data-label="<?= htmlspecialchars($g['item_name'] ?? 'Supply Item', ENT_QUOTES, 'UTF-8') ?>"
                                                        onclick="confirmDeletePurchaseStock(this)">
                                                        <i class="bi bi-trash3"></i>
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
        <?php endif; ?>

        <!-- ============================================== -->
        <!-- TAB SECTION 3: PURCHASE DAMAGE                 -->
        <!-- ============================================== -->
        <?php if ($activeTab === 'damage'): ?>
            <div class="card-body p-4">
                <?php
                $canPickStock = $selectedCid && !empty($canAddDamage);
                $rollLines = array_column($rolls, null, 'id');
                $stockGroups = [];
                $listedVariants = [];
                foreach (['Fabric Rolls' => $consolidatedRolls, 'Other Garments & Trims' => $garmentOther, 'Finished Goods' => $finishedGoods] as $type => $rows) {
                    foreach ($rows as $row) {
                        $owner = (int)$row['concern_id'];
                        if (!$owner || ($selectedCid ? $owner !== (int)$selectedCid : !$isSuperAdmin)) continue;
                        if ($type === 'Fabric Rolls') {
                            $qty = (float)$row['qty'];
                            $name = $row['last_item_name'] ?: 'Fabric Roll';
                            $details = implode(' · ', array_filter([$row['design_name'], $row['color']]));
                            $unit = $row['unit'] ?: 'Rolls';
                        } else {
                            if ($row['inward_status'] !== 'completed') continue;
                            $name = $row['item_name'];
                            $details = $row['item_code'] ?? '';
                            $unit = $row['unit'] ?: 'Pcs';
                            if ($type === 'Finished Goods') {
                                $variant = (int)$row['variant_id'];
                                if (!$variant || isset($listedVariants[$owner][$variant])) continue;
                                $listedVariants[$owner][$variant] = true;
                                $qty = (float)$row['live_variant_stock'];
                                $details = $row['variant_product_code'] ?: $details;
                            } else {
                                $qty = (float)$row['available_qty'];
                            }
                        }
                        $lineId = (int)($type === 'Fabric Rolls' ? ($row['last_item_id'] ?? 0) : $row['id']);
                        if ($qty <= 0) continue;
                        $isRoll = $type === 'Fabric Rolls';
                        $line = $isRoll ? ($rollLines[$lineId] ?? []) : $row;
                        $attrs = json_decode((string)($line['variant_attributes'] ?? ''), true);
                        $attrs = is_array($attrs) ? $attrs : [];
                        $colour = $row['color'] ?? '';
                        $colour = trim($colour) !== '' ? $colour : ($attrs['color'] ?? '');
                        $pattern = $isRoll ? $row['design_name'] : ($line['pattern'] ?: ($line['design_name'] ?? ''));
                        $size = $line['variant_size'] ?? $line['size'] ?? $attrs['size'] ?? '';
                        $fields = [
                            'Product code' => $line['variant_product_code'] ?? $line['item_code'] ?? $row['last_item_code'] ?? null,
                            'Specification' => $line['specification'] ?? $row['last_item_specification'] ?? null,
                            'Brand' => $line['brand_name'] ?? $row['last_item_brand_name'] ?? null,
                            'Category' => $line['category_name'] ?? null,
                            'Subcategory' => $line['subcategory_name'] ?? null,
                            'Fabric type' => $line['fabric_type'] ?? null,
                            'GSM' => $line['gsm'] ?? null,
                            'Diameter' => $line['dia'] ?? null,
                            'Net weight (kg)' => $row['net_weight'] ?? null,
                            'HSN' => $row['hsn_code'] ?? null,
                            'Unit price (₹)' => $row['last_unit_price'] ?? $line['unit_price'] ?? null,
                            'MRP (₹)' => $line['variant_mrp'] ?? $line['mrp'] ?? null,
                            'Supplier' => $line['supplier_name'] ?? null,
                            'Bill' => $line['bill_no'] ?? $row['last_bill_no'] ?? null,
                            'Purchase date' => $line['purchase_date'] ?? $line['bill_date'] ?? null,
                            'Expiry date' => $line['expiry_date'] ?? null,
                        ];
                        foreach ($attrs as $key => $value) {
                            if (!in_array(strtolower((string)$key), ['color', 'size'], true) && is_scalar($value)) {
                                $fields[ucfirst(str_replace('_', ' ', (string)$key))] ??= $value;
                            }
                        }
                        $fields = array_filter($fields, static fn($value) => is_scalar($value) && trim((string)$value) !== '');
                        $stockGroups[$owner]['name'] = $row['concern_name'] ?: ('Concern #' . $owner);
                        $stockGroups[$owner]['items'][] = compact('type', 'name', 'details', 'qty', 'unit', 'lineId', 'colour', 'pattern', 'size', 'fields');
                    }
                }
                uasort($stockGroups, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
                ?>
                <div class="d-flex justify-content-end mb-2">
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#damageAvailableStock"><i class="bi bi-box-seam me-1"></i>Stock</button>
                </div>
                <div class="modal fade" id="damageAvailableStock" tabindex="-1" aria-labelledby="damageAvailableStockTitle" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="damageAvailableStockTitle">Available purchase stock</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <?php if ($stockGroups): ?>
                                    <div class="d-flex flex-wrap gap-1 mb-2" id="stockFilters">
                                        <input type="search" class="form-control form-control-sm w-auto" aria-label="Search stock" placeholder="Search item or details">
                                        <?php foreach (['type' => 'Types', 'colour' => 'Colours', 'pattern' => 'Patterns', 'size' => 'Sizes'] as $key => $label): ?>
                                            <select class="form-select form-select-sm w-auto" data-field="<?= $key ?>" aria-label="<?= $label ?>"><option value="">All <?= strtolower($label) ?></option></select>
                                        <?php endforeach; ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary">Clear filters</button>
                                    </div>
                                    <p id="stockNoMatches" class="small text-muted" role="status" hidden>No stock matches these filters.</p>
                                <?php else: ?>
                                    <p class="text-muted mb-0">No available purchase stock for this selection.</p>
                                <?php endif; ?>
                                <?php foreach ($stockGroups as $group): ?>
                                    <section data-stock-group><h6><?=  htmlspecialchars($group['name']) ?></h6>
                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light"><tr><?php if ($canPickStock): ?><th scope="col">Select</th><?php endif; ?><th>Type</th><th>Item</th><th>Colour</th><th>Pattern / Design</th><th>Size</th><th class="text-end">Available</th></tr></thead>
                                            <tbody>
                                            <?php foreach ($group['items'] as $stock): ?>
                                                <tr>
                                                    <?php if ($canPickStock): ?>
                                                        <td class="stock-select-cell"><input class="form-check-input" type="checkbox" data-pick-stock value="@PBI:<?= $stock['lineId'] ?>" aria-label="Select <?= htmlspecialchars($stock['name'] . ' ' . $stock['details'], ENT_QUOTES) ?>" <?= $stock['lineId'] <= 0 || $stock['qty'] < 1 ? 'disabled' : '' ?>></td>
                                                    <?php endif; ?>
                                                    <td data-stock-field="type"><?= htmlspecialchars($stock['type']) ?></td>
                                                    <td>
                                                        <strong><?= htmlspecialchars($stock['name'] ?? '') ?></strong>
                                                        <?php if ($stock['fields']): ?>
                                                            <details class="small mt-1">
                                                                <summary>Product details</summary>
                                                                <dl class="mb-0 mt-1">
                                                                    <?php foreach ($stock['fields'] as $label => $value): ?>
                                                                        <dt><?= htmlspecialchars($label) ?></dt>
                                                                        <dd class="mb-1"><?= htmlspecialchars((string)$value) ?></dd>
                                                                    <?php endforeach; ?>
                                                                </dl>
                                                            </details>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td data-stock-field="colour"><?= htmlspecialchars((string)($stock['colour'] ?: '—')) ?></td>
<td data-stock-field="pattern"><?= htmlspecialchars((string)($stock['pattern'] ?: '—')) ?></td>
<td data-stock-field="size"><?= htmlspecialchars((string)($stock['size'] ?: '—')) ?></td>
                                                    <td class="text-end text-nowrap"><?= number_format($stock['qty'], 2) ?> <?= htmlspecialchars($stock['unit']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($canPickStock && $stockGroups): ?>
                                <div class="modal-footer">
                                    <span class="small text-danger me-auto" id="stockPickError" role="alert"></span>
                                    <button type="button" class="btn btn-primary" id="scanPickedStock" disabled>Scan selected</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <script>
                (() => {
                    const filters = document.getElementById('stockFilters');
                    if (!filters) return;
                    const popup = filters.closest('.modal');
                    const search = filters.querySelector('input');
                    const selects = Array.from(filters.querySelectorAll('select'));
                    const groups = Array.from(popup.querySelectorAll('[data-stock-group]'), group => ({
                        group,
                        entries: Array.from(group.querySelectorAll('tbody tr'), row => ({
                            row,
                            text: row.textContent.toLowerCase().replace(/\s+/g, ' '),
                            values: Object.fromEntries(Array.from(row.querySelectorAll('[data-stock-field]'),
                                cell => [cell.dataset.stockField, cell.textContent.trim()]))
                        }))
                    }));
                    for (const select of selects) {
                        const values = new Set(groups.flatMap(group => group.entries.map(entry => entry.values[select.dataset.field])));
                        for (const value of [...values].sort()) {
                            if (value && value !== '—') select.add(new Option(value, value));
                        }
                    }
                    function filterRows() {
                        const term = search.value.trim().toLowerCase();
                        let total = 0;
                        for (const {group, entries} of groups) {
                            let visible = 0;
                            for (const {row, text, values} of entries) {
                                row.hidden = !text.includes(term) || selects.some(select =>
                                    select.value && select.value !== values[select.dataset.field]);
                                if (!row.hidden) visible++;
                            }
                            group.hidden = visible === 0;
                            total += visible;
                        }
                        popup.querySelector('#stockNoMatches').hidden = total > 0;
                    }
                    search.addEventListener('input', filterRows);
                    filters.addEventListener('change', filterRows);
                    filters.querySelector('button').addEventListener('click', () => {
                        search.value = '';
                        selects.forEach(select => select.value = '');
                        filterRows();
                    });
                })();
                </script>
                <?php
                    $hideDamageHeader = true;
                    require __DIR__ . '/purchase_damage.php';
                ?>
            </div>
        <?php endif; ?>

        <!-- ============================================== -->
        <!-- TAB SECTION 4: PURCHASE STOCK LEDGER           -->
        <!-- ============================================== -->
        <?php if ($activeTab === 'ledger'): ?>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="purchase-stock-ledger" class="table table-sm table-bordered table-hover align-middle mb-0 compact-purchase-stock-table" aria-label="Purchase stock ledger">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Movement</th>
                                <th>Ref / Bill / Program</th>
                                <th>Item / Fabric</th>
                                <th>Color / Design</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Before Qty</th>
                                <th class="text-end">After Qty</th>
                                <th class="text-end">Weight (kg)</th>
                                <th>Concern</th>
                                <th>Source / Target</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($purchaseLedger)): ?>
                                <tr>
                                    <td colspan="12" class="text-center py-5 text-muted">No purchase stock movements found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($purchaseLedger as $pl): ?>
                                    <?php
                                    $mType = $pl['movement_type'] ?? 'INWARD';
                                    $isPlus = in_array($mType, ['INWARD', 'DAMAGE_REVERSED'], true);
                                    $isWriteOff = $mType === 'DAMAGE_WRITEOFF';
                                    $badgeClass = $mType === 'INWARD'
                                        ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25'
                                        : ($mType === 'DAMAGE_REVERSED'
                                            ? 'bg-info bg-opacity-10 text-info-emphasis border border-info border-opacity-25'
                                            : ($isWriteOff
                                                ? 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25'
                                                : ($mType === 'DAMAGE'
                                                    ? 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25'
                                                    : 'bg-warning bg-opacity-10 text-dark border border-warning border-opacity-25')));
                                    $badgeLabel = $mType === 'INWARD'
                                        ? 'Inward (+)'
                                        : ($mType === 'DAMAGE_REVERSED'
                                            ? 'Damage Restored (+)'
                                            : ($isWriteOff
                                                ? 'Damage Deleted'
                                                : ($mType === 'DAMAGE' ? 'Damage (-)' : 'Program')));
                                    ?>
                                    <tr>
                                        <td class="text-nowrap text-muted font-monospace"><?= !empty($pl['txn_date']) ? date('d M Y', strtotime($pl['txn_date'])) : '-' ?></td>
                                        <td><span class="badge <?= $badgeClass ?>"><?= $badgeLabel ?></span></td>
                                        <td class="font-monospace">
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($pl['ref_no'] ?: '-') ?></div>
                                            <?php if (!empty($pl['sub_ref'])): ?>
                                                <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($pl['sub_ref']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars($pl['item_name'] ?: '-') ?></div>
                                            <?php if (!empty($pl['item_code'])): ?>
                                                <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars($pl['item_code']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-muted">
                                            <?= htmlspecialchars(trim(($pl['color'] ?: '') . (!empty($pl['pattern']) ? ' • ' . $pl['pattern'] : '')) ?: '-') ?>
                                        </td>
                                        <td class="text-end font-monospace fw-bold <?= $isWriteOff ? 'text-secondary' : ($isPlus ? 'text-success' : 'text-danger') ?>">
                                            <?= $isWriteOff ? '' : ($isPlus ? '+' : '-') ?><?= number_format((float)($pl['qty'] ?? 0), 2) ?>
                                            <span class="text-muted fw-normal" style="font-size: 0.72rem;"><?= htmlspecialchars($pl['unit'] ?? 'pcs') ?></span>
                                        </td>
                                        <td class="text-end font-monospace text-muted"><?= number_format((float)($pl['qty_before'] ?? 0), 2) ?></td>
                                        <td class="text-end font-monospace fw-semibold text-dark"><?= number_format((float)($pl['qty_after'] ?? 0), 2) ?></td>
                                        <td class="text-end font-monospace"><?= (float)($pl['weight'] ?? 0) > 0 ? number_format((float)$pl['weight'], 2) : '-' ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($pl['concern_name'] ?: '-') ?></span></td>
                                        <td class="small"><?= htmlspecialchars($pl['party_name'] ?: '-') ?></td>
                                        <td class="small text-muted"><?= htmlspecialchars($pl['remarks'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($activeTab !== 'rolls' && $activeTab !== 'damage' && $activeTab !== 'ledger' && $canEditPurchaseStock): ?>
            <div class="modal fade" id="editPurchaseStockItemModal" tabindex="-1" aria-labelledby="editPurchaseStockItemModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <form action="<?= \App\Core\Controller::url('/m/purchase_stocks/update_item') ?>" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="concern_id" id="edit_stock_concern_id">
                            <input type="hidden" name="item_id" id="edit_stock_item_id">
                            <input type="hidden" name="section_type" id="edit_stock_section_type">
                            <div class="modal-header py-2">
                                <h5 class="modal-title fs-6 fw-bold" id="editPurchaseStockItemModalLabel">Edit Purchase Stock Item</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="edit_stock_item_name" class="form-label small fw-semibold">Item Name</label>
                                        <input type="text" class="form-control form-control-sm" id="edit_stock_item_name" name="item_name" maxlength="255" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_stock_item_code" class="form-label small fw-semibold">Item Code / SKU</label>
                                        <input type="text" class="form-control form-control-sm" id="edit_stock_item_code" name="item_code" maxlength="100">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_stock_specification" class="form-label small fw-semibold">Specification / Size</label>
                                        <input type="text" class="form-control form-control-sm" id="edit_stock_specification" name="specification" maxlength="255">
                                    </div>
                                    <div class="col-md-6">
                                        <label for="edit_stock_color" class="form-label small fw-semibold">Color</label>
                                        <input type="text" class="form-control form-control-sm" id="edit_stock_color" name="color" maxlength="100">
                                    </div>
                                    <div class="col-md-4" id="edit_stock_unit_group">
                                        <label for="edit_stock_unit" class="form-label small fw-semibold">Unit</label>
                                        <input type="text" class="form-control form-control-sm" id="edit_stock_unit" name="unit" maxlength="50" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_stock_qty" class="form-label small fw-semibold">Inward Quantity</label>
                                        <input type="number" class="form-control form-control-sm" id="edit_stock_qty" name="qty" min="0" max="9999999999.99" step="0.01" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_stock_unit_price" class="form-label small fw-semibold">Unit Price (₹)</label>
                                        <input type="number" class="form-control form-control-sm" id="edit_stock_unit_price" name="unit_price" min="0" max="9999999999.99" step="0.01" required>
                                    </div>
                                    <div class="col-md-4" id="edit_stock_mrp_group">
                                        <label for="edit_stock_mrp" class="form-label small fw-semibold">MRP (₹)</label>
                                        <input type="number" class="form-control form-control-sm" id="edit_stock_mrp" name="mrp" min="0" max="9999999999.99" step="0.01">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="edit_stock_total_value" class="form-label small fw-semibold">Stock Value (₹)</label>
                                        <input type="number" class="form-control form-control-sm" id="edit_stock_total_value" name="total_value" min="0" max="9999999999.99" step="0.01" required>
                                    </div>
                                    <div class="col-12">
                                        <label for="edit_stock_reason" class="form-label small fw-semibold">Reason for Edit *</label>
                                        <textarea class="form-control form-control-sm" id="edit_stock_reason" name="edit_reason" rows="2" maxlength="1000" required placeholder="Explain why this purchase stock row is being changed"></textarea>
                                    </div>
                                </div>
                                <div class="alert alert-info py-2 mt-3 mb-0 small">
                                    These edits apply to this purchase stock row only. Purchase bill history remains unchanged.
                                    For finished goods, an edit hides the QR until labels are generated again.
                                </div>
                            </div>
                            <div class="modal-footer py-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Footer Pagination / Summary Info -->
        <div class="card-footer bg-white border-top py-1 px-2 d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted">
            <div>
                Showing <strong><?= count($activeTab === 'rolls' ? ($rollViewMode === 'consolidated' ? $consolidatedRolls : $rolls) : ($activeTab === 'garment_other' ? $garmentOther : ($damages ?? []))) ?></strong> <?= $activeTab === 'rolls' ? ($rollViewMode === 'consolidated' ? 'consolidated specification(s)' : 'purchase bill line(s)') : 'items' ?> in <strong><?= match($activeTab) { 'rolls' => 'Fabric Rolls', 'garment_other' => 'Other Garments & Trims', 'damage' => 'Purchase Damage', default => 'Stocks' } ?></strong>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span><i class="bi bi-shield-check text-success me-1"></i> Multi-tenant data isolated</span>
                <span><i class="bi bi-arrow-repeat text-primary me-1"></i> Live inventory synced</span>
            </div>
        </div>
    </div>
</div>

<?php if ($activeTab !== 'rolls'): ?>
    <style>
        #rollQrModal .label-sticker { width: 100%; max-width: 420px; min-height: 140px; padding: 8px 12px; border: 1.5px solid #0f172a; border-radius: 10px; background: #fff; color: #0f172a; display: flex; flex-direction: column; box-sizing: border-box; font-family: Arial, sans-serif; }
        #rollQrModal .label-header-bar { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding-bottom: 4px; }
        #rollQrModal .concern-check-icon { width: 17px; height: 17px; margin-right: 6px; border-radius: 4px; background: var(--primary); color: #fff; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 11px; }
        #rollQrModal .concern-name-text { max-width: 170px; overflow: hidden; color: #0f172a; font-size: .82rem; font-weight: 800; letter-spacing: .04em; text-overflow: ellipsis; text-transform: uppercase; white-space: nowrap; }
        #rollQrModal .ref-pill-badge { padding: 1px 7px; border: 1px solid #bae6fd; border-radius: 12px; background: #e0f2fe; color: #0284c7; font: 600 .7rem monospace; white-space: nowrap; }
        #rollQrModal .label-divider { margin: 4px 0 6px; border-top: 1px dashed #cbd5e1; }
        #rollQrModal .label-body-content { display: flex; flex: 1; align-items: center; gap: 10px; }
        #rollQrModal .label-qr-wrapper, #rollQrModal .label-qr-box { width: 76px; height: 76px; flex-shrink: 0; }
        #rollQrModal .label-qr-wrapper { display: flex; align-items: center; justify-content: center; background: #fff; }
        #rollQrModal .label-details-stack { flex: 1; overflow: hidden; font-size: .76rem; line-height: 1.35; }
        #rollQrModal .label-item-title { margin-bottom: 2px; overflow: hidden; color: #0f172a; font-size: .86rem; font-weight: 800; text-overflow: ellipsis; text-transform: uppercase; white-space: nowrap; }
        #rollQrModal .label-detail-row { overflow: hidden; color: #334155; font-size: .75rem; text-overflow: ellipsis; white-space: nowrap; }
        #rollQrModal .detail-label { margin-right: 3px; color: #64748b; font-weight: 500; }
        #rollQrModal .detail-val { color: #0f172a; font-weight: 600; }
    </style>
<?php endif; ?>
<div class="modal fade" id="rollQrModal" tabindex="-1" aria-labelledby="rollQrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title fs-6 fw-bold" id="rollQrModalLabel">Purchase Stock Label Preview</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body d-flex justify-content-center">
                <div class="label-sticker">
                    <div class="label-header-bar">
                        <div class="d-flex align-items-center">
                            <span class="concern-check-icon"><i class="bi bi-check-lg"></i></span>
                            <span class="concern-name-text" id="rollQrConcern"></span>
                        </div>
                        <span class="ref-pill-badge d-none" id="rollQrRef"></span>
                    </div>
                    <div class="label-divider"></div>
                    <div class="label-body-content">
                        <div class="label-qr-wrapper"><div class="label-qr-box" id="rollQrCode"></div></div>
                        <div class="label-details-stack">
                            <div class="label-item-title" id="rollQrTitle"></div>
                            <div class="label-detail-row"><span class="detail-label" id="rollQrField1Label">Fabric:</span> <span class="detail-val" id="rollQrFabric"></span></div>
                            <div class="label-detail-row"><span class="detail-label">Color:</span> <span class="detail-val text-uppercase" id="rollQrColor"></span></div>
                            <div class="label-detail-row"><span class="detail-label">Design:</span> <span class="detail-val text-uppercase" id="rollQrDesign"></span></div>
                            <div class="label-detail-row"><span class="detail-label">Price:</span> <span class="detail-val fw-bold text-success" id="rollQrPrice"></span></div>
                            <div class="label-detail-row"><span class="detail-label" id="rollQrCodeLabel">Code:</span> <span class="detail-val font-monospace text-primary fw-bold" id="rollQrCodeText"></span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function showRollQr(button) {
    const qrContainer = document.getElementById('rollQrCode');
    const modalElement = document.getElementById('rollQrModal');
    if (!qrContainer || !modalElement || !button) return;
    if (typeof QRCode === 'undefined') {
        alert('QR display is unavailable. Refresh the page and try again.');
        return;
    }

    const payload = button.dataset.qr || '';
    document.getElementById('rollQrConcern').textContent = button.dataset.labelConcern || 'GRM Inventory';
    document.getElementById('rollQrRef').textContent = button.dataset.labelRef || '';
    const titleEl = document.getElementById('rollQrTitle');
    const labelTitle = (button.dataset.labelTitle || '').trim();
    if (titleEl) {
        titleEl.textContent = labelTitle;
        titleEl.style.display = labelTitle ? 'block' : 'none';
    }
    document.getElementById('rollQrField1Label').textContent = (button.dataset.labelField1Label || 'Fabric') + ':';
    document.getElementById('rollQrFabric').textContent = button.dataset.labelFabric || '';
    document.getElementById('rollQrColor').textContent = button.dataset.labelColor || '';
    document.getElementById('rollQrDesign').textContent = button.dataset.labelDesign || '';
    document.getElementById('rollQrPrice').textContent = button.dataset.labelPrice || '₹0.00';
    document.getElementById('rollQrCodeLabel').textContent = (button.dataset.labelCodeLabel || 'Code') + ':';
    document.getElementById('rollQrCodeText').textContent = button.dataset.labelCode || payload;
    qrContainer.replaceChildren();
    new QRCode(qrContainer, {
        text: payload,
        width: 80,
        height: 80,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
    bootstrap.Modal.getOrCreateInstance(modalElement).show();
}

function editConsolidatedRoll(button) {
    const modalElement = document.getElementById('editConsolidatedRollModal');
    const billSelect = document.getElementById('edit_roll_invoice_line');
    const billContext = document.getElementById('edit_roll_bill_context');
    if (!modalElement || !billSelect || !billContext || !button) return;

    document.getElementById('edit_roll_concern_id').value = button.dataset.concernId || '';
    document.getElementById('edit_roll_item_id').value = '';
    billSelect.innerHTML = '<option value="">Loading matching purchase bills...</option>';
    billContext.textContent = '';

    const params = new URLSearchParams({
        concern_id: button.dataset.concernId || '',
        color: button.dataset.sourceColor || '',
        design: button.dataset.sourceDesign || '',
        purchase_date: button.dataset.sourcePurchaseDate || '',
        spec_qty: button.dataset.sourceSpecQty || '',
        spec_weight: button.dataset.sourceSpecWeight || ''
    });
    const candidatesUrl = <?= json_encode(\App\Core\Controller::url('/m/purchase_stocks/roll_edit_candidates')) ?>;

    fetch(candidatesUrl + '?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => response.json())
    .then(data => {
        if (!data || !data.success) {
            billSelect.innerHTML = '<option value="">No matching purchase bills</option>';
            billContext.textContent = (data && data.message) || 'Failed to load purchase bill lines.';
            bootstrap.Modal.getOrCreateInstance(modalElement).show();
            return;
        }

        const batches = Array.isArray(data.batches) ? data.batches : [];
        window.purchaseStockRollEditBatches = new Map();
        billSelect.innerHTML = '<option value="">Select a purchase bill line</option>';
        batches.forEach(batch => {
            const itemId = String(batch.id || '');
            if (!itemId) return;
            window.purchaseStockRollEditBatches.set(itemId, batch);
            const option = document.createElement('option');
            option.value = itemId;
            option.textContent = [
                batch.bill_no || `Bill #${batch.purchase_bill_id || '-'}`,
                batch.supplier_invoice_no ? `Invoice ${batch.supplier_invoice_no}` : '',
                batch.supplier_name || 'Direct Entry',
                batch.item_code || `Line #${itemId}`
            ].filter(Boolean).join(' — ');
            billSelect.appendChild(option);
        });
        billSelect.onchange = function () {
            const batch = window.purchaseStockRollEditBatches.get(this.value);
            if (!batch) return;
            document.getElementById('edit_roll_item_id').value = batch.id || '';
            document.getElementById('edit_roll_item_code').value = batch.item_code || '';
            document.getElementById('edit_roll_specification').value = batch.specification || '';
            document.getElementById('edit_roll_item_name').value = batch.item_name || '';
            document.getElementById('edit_roll_design').value = batch.pattern || '';
            document.getElementById('edit_roll_color').value = batch.color || '';
            const hsnInput = document.getElementById('edit_roll_hsn');
            const hsnCode = batch.edit_hsn_code || batch.hsn_code || button.dataset.hsn || '';
            const gstRate = batch.edit_gst_rate ?? batch.gst_rate ?? '';
            hsnInput.value = hsnCode;
            hsnInput.dataset.hsnSelectedCode = hsnCode.trim().toUpperCase();
            hsnInput.dataset.hsnGstRate = gstRate === '' ? '' : String(gstRate);
            document.getElementById('edit_roll_gst_rate').value = gstRate === '' ? '' : parseFloat(gstRate).toFixed(2);
            document.getElementById('edit_roll_qty').value = parseFloat(batch.qty || 0).toFixed(2);
            document.getElementById('edit_roll_unit').value = batch.unit || 'Rolls';
            document.getElementById('edit_roll_weight').value = parseFloat(batch.net_weight || batch.gross_weight || 0).toFixed(2);
            document.getElementById('edit_roll_rate').value = parseFloat(batch.unit_price || 0).toFixed(2);
            document.getElementById('edit_roll_total').value = parseFloat(batch.total_price || 0).toFixed(2);
            document.getElementById('edit_roll_mrp').value = parseFloat(batch.mrp || 0).toFixed(2);
            document.getElementById('edit_roll_reason').value = '';
            billContext.textContent = `Bill ${batch.bill_no || '-'} · Supplier invoice ${batch.supplier_invoice_no || '-'} · ${batch.supplier_name || 'Direct Entry'} · ${batch.bill_date || ''}`;
        };
        if (batches.length === 0) {
            billSelect.innerHTML = '<option value="">No matching purchase bills</option>';
            billContext.textContent = 'No inwarded invoice lines match this fabric stock specification.';
        }

        bindRollAutoCalc();
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    })
    .catch(() => {
        billSelect.innerHTML = '<option value="">Unable to load purchase bills</option>';
        billContext.textContent = 'Network error while loading purchase bill lines.';
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    });

}

let rollCalcBound = false;
function bindRollAutoCalc() {
    if (rollCalcBound) return;
    rollCalcBound = true;

    const qtyInput = document.getElementById('edit_roll_qty');
    const rateInput = document.getElementById('edit_roll_rate');
    const totalInput = document.getElementById('edit_roll_total');

    if (!qtyInput || !rateInput || !totalInput) return;

    function recalcTotalFromRate() {
        const qty = parseFloat(qtyInput.value) || 0;
        const rate = parseFloat(rateInput.value) || 0;
        totalInput.value = (qty * rate).toFixed(2);
    }

    function recalcRateFromTotal() {
        const qty = parseFloat(qtyInput.value) || 0;
        const total = parseFloat(totalInput.value) || 0;
        if (qty > 0) {
            rateInput.value = (total / qty).toFixed(2);
        }
    }

    qtyInput.addEventListener('input', recalcTotalFromRate);
    rateInput.addEventListener('input', recalcTotalFromRate);
    totalInput.addEventListener('input', recalcRateFromTotal);
}

function editPurchaseStockItem(button) {
    const modalElement = document.getElementById('editPurchaseStockItemModal');
    if (!modalElement || !button) return;

    const type = button.dataset.stockType || '';
    document.getElementById('edit_stock_concern_id').value = button.dataset.concernId || '';
    document.getElementById('edit_stock_item_id').value = button.dataset.itemId || '';
    document.getElementById('edit_stock_section_type').value = type;
    document.getElementById('edit_stock_item_name').value = button.dataset.itemName || '';
    document.getElementById('edit_stock_item_code').value = button.dataset.itemCode || '';
    document.getElementById('edit_stock_specification').value = button.dataset.specification || '';
    document.getElementById('edit_stock_color').value = button.dataset.color || '';
    document.getElementById('edit_stock_unit').value = button.dataset.unit || 'Pieces';
    document.getElementById('edit_stock_qty').value = button.dataset.qty || '0';
    document.getElementById('edit_stock_unit_price').value = button.dataset.unitPrice || '0';
    document.getElementById('edit_stock_mrp').value = button.dataset.mrp || '0';
    document.getElementById('edit_stock_total_value').value = button.dataset.totalValue || '0';
    document.getElementById('edit_stock_reason').value = '';
    document.getElementById('edit_stock_mrp_group').classList.toggle('d-none', type !== 'finished_goods');
    document.getElementById('editPurchaseStockItemModalLabel').textContent =
        type === 'finished_goods' ? 'Edit Finished Goods Stock' : 'Edit Garment Supply / Trim';

    bindItemAutoCalc();

    bootstrap.Modal.getOrCreateInstance(modalElement).show();
}

let itemCalcBound = false;
function bindItemAutoCalc() {
    if (itemCalcBound) return;
    itemCalcBound = true;

    const qtyInput = document.getElementById('edit_stock_qty');
    const priceInput = document.getElementById('edit_stock_unit_price');
    const totalInput = document.getElementById('edit_stock_total_value');

    if (!qtyInput || !priceInput || !totalInput) return;

    function recalcTotalFromPrice() {
        const qty = parseFloat(qtyInput.value) || 0;
        const price = parseFloat(priceInput.value) || 0;
        totalInput.value = (qty * price).toFixed(2);
    }

    function recalcPriceFromTotal() {
        const qty = parseFloat(qtyInput.value) || 0;
        const total = parseFloat(totalInput.value) || 0;
        if (qty > 0) {
            priceInput.value = (total / qty).toFixed(2);
        }
    }

    qtyInput.addEventListener('input', recalcTotalFromPrice);
    priceInput.addEventListener('input', recalcTotalFromPrice);
    totalInput.addEventListener('input', recalcPriceFromTotal);
}

function switchRollView(mode) {
    const consView = document.getElementById('viewRollConsolidated');
    const detView = document.getElementById('viewRollDetailed');
    const btnCons = document.getElementById('btnRollConsolidated');
    const btnDet = document.getElementById('btnRollDetailed');

    if (!consView || !detView) return;

    if (mode === 'detailed') {
        consView.style.display = 'none';
        detView.style.display = 'block';
        if (btnCons) {
            btnCons.className = 'btn btn-outline-secondary bg-white fw-semibold';
        }
        if (btnDet) {
            btnDet.className = 'btn btn-primary fw-semibold';
        }
    } else {
        consView.style.display = 'block';
        detView.style.display = 'none';
        if (btnCons) {
            btnCons.className = 'btn btn-primary fw-semibold';
        }
        if (btnDet) {
            btnDet.className = 'btn btn-outline-secondary bg-white fw-semibold';
        }
    }
}

function viewPurchaseStock(button) {
    const modalEl = document.getElementById('viewPurchaseStockModal');
    const bodyEl = document.getElementById('viewPurchaseStockBody');
    if (!modalEl || !bodyEl || !button) return;

    const sectionType = button.dataset.sectionType || 'rolls';
    const concernId = button.dataset.concernId || '';
    const params = new URLSearchParams({ section_type: sectionType, concern_id: concernId });
    if (sectionType === 'rolls') {
        params.set('color', button.dataset.color || '');
        params.set('design', button.dataset.design || '');
        params.set('purchase_date', button.dataset.purchaseDate || '');
    } else {
        params.set('item_id', button.dataset.itemId || '');
    }

    bodyEl.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>Loading stock details...</div>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    fetch('<?= \App\Core\Controller::url('/m/purchase_stocks/view') ?>?' + params.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => {
        if (!data || !data.success) {
            bodyEl.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtmlHtml((data && data.message) || 'Failed to load stock details.')}</div>`;
            return;
        }
        const item = data.item || {};
        const formatInr = val => '₹' + (parseFloat(val || 0) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const detailCard = (colClass, label, valueHtml, highlight = false) => `
            <div class="${colClass}">
                <div class="purchase-stock-detail-card${highlight ? ' is-highlight' : ''}">
                    <div class="purchase-stock-detail-label">${label}</div>
                    <div>${valueHtml}</div>
                </div>
            </div>
        `;
        const renderEditHistory = (entries, fallbackReason = '') => {
            const history = Array.isArray(entries) ? entries : [];
            if (!history.length) {
                return fallbackReason
                    ? `<span class="text-dark">${escapeHtmlHtml(fallbackReason)}</span>`
                    : '<span class="text-muted">-</span>';
            }
            return history.map(entry => `
                <div class="mb-1">
                    <span class="text-dark">${escapeHtmlHtml(entry.reason || '-')}</span>
                    <div class="text-muted" style="font-size:0.72rem;">${escapeHtmlHtml(entry.created_at || '')} · ${escapeHtmlHtml(entry.user_name || 'System')}</div>
                </div>
            `).join('');
        };

        if (data.section_type === 'rolls') {
            const batches = Array.isArray(data.batches) ? data.batches : [];
            let batchRows = batches.length ? batches.map(b => `
                <tr>
                    <td class="font-monospace small">${escapeHtmlHtml(b.supplier_invoice_no || '-')}</td>
                    <td class="small">${escapeHtmlHtml(b.supplier_name || 'Direct Entry')}${b.bill_date ? `<div class="text-muted" style="font-size:0.72rem;">${escapeHtmlHtml(b.bill_date)}</div>` : ''}</td>
                    <td class="small text-end">${parseFloat(b.qty || 0).toFixed(2)} ${escapeHtmlHtml(b.unit || 'Rolls')}</td>
                    <td class="small text-end">${parseFloat(b.net_weight || 0).toFixed(2)} kg</td>
                    <td class="small text-end fw-semibold">${formatInr(b.unit_price || 0)}</td>
                    <td class="small">${renderEditHistory(b.edit_history, b.edit_reason)}</td>
                </tr>
            `).join('') : '<tr><td colspan="6" class="text-center text-muted small py-3">No individual batch records found.</td></tr>';

            bodyEl.innerHTML = `
                <div class="row g-3 mb-4">
                    ${detailCard('col-md-3', 'Item Name', `<span class="fw-bold text-dark fs-6">${escapeHtmlHtml(item.last_item_name || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'Design / Pattern', `<span class="fw-bold text-dark fs-6">${escapeHtmlHtml(item.design_name || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'Color / Shade', `<span class="fw-bold text-uppercase text-dark fs-6">${escapeHtmlHtml(item.color || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'HSN Code', `<span class="fw-bold font-monospace text-dark fs-6">${escapeHtmlHtml(item.hsn_code || '-')}</span>`, true)}
                    ${detailCard('col-md-3', 'Purchase Date', `<span class="fw-bold text-dark fs-6">${escapeHtmlHtml(item.purchase_date || 'No date')}</span>`, true)}
                    ${detailCard('col-md-3', 'Accumulated Stock', `<span class="fw-bold text-primary fs-6">${parseFloat(item.qty || 0).toFixed(2)} ${escapeHtmlHtml(item.unit || 'Rolls')}</span>`)}
                    ${detailCard('col-md-3', 'Total Fabric Weight', `<span class="fw-bold text-dark fs-6">${parseFloat(item.net_weight || 0).toFixed(2)} kg</span>`)}
                    ${detailCard('col-md-3', 'Unit Rate', `<span class="fw-bold text-dark fs-6">${formatInr(item.last_unit_price || 0)}</span>`)}
                    ${detailCard('col-md-3', 'Total Valuation', `<span class="fw-bold text-success fs-6">${formatInr(item.total_value || 0)}</span>`)}
                    ${detailCard('col-12', 'Edit History', renderEditHistory(item.edit_history, item.edit_reason))}
                </div>
                <div class="border rounded-3 overflow-hidden">
                    <div class="bg-light px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                        <span class="fw-bold small text-uppercase text-secondary" style="letter-spacing: 0.04em;">
                            <i class="bi bi-clock-history me-1 text-primary"></i> Inward Batch History
                        </span>
                        <span class="badge bg-white text-dark border">${batches.length} ${batches.length === 1 ? 'Batch' : 'Batches'}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle purchase-stock-history-table">
                            <thead class="table-light small text-uppercase text-muted" style="font-size: 0.72rem;">
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Supplier</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Weight</th>
                                    <th class="text-end">Rate</th>
                                    <th>Edit Reason</th>
                                </tr>
                            </thead>
                            <tbody>${batchRows}</tbody>
                        </table>
                    </div>
                </div>
            `;
        } else {
            bodyEl.innerHTML = `
                <div class="row g-3">
                    ${detailCard('col-md-6', 'Item Name', `<span class="fw-bold text-dark">${escapeHtmlHtml(item.item_name || '-')}</span>`, true)}
                    ${detailCard('col-md-6', 'Item Code / SKU', `<span class="fw-bold font-monospace text-dark">${escapeHtmlHtml(item.item_code || '-')}</span>`, true)}
                    ${detailCard('col-md-4', 'Color / Spec', `<span class="fw-semibold text-dark">${escapeHtmlHtml((item.color || '-') + ' / ' + (item.specification || '-'))}</span>`)}
                    ${detailCard('col-md-4', 'Quantity', `<span class="fw-bold text-primary">${parseFloat(item.qty || 0).toFixed(2)} ${escapeHtmlHtml(item.unit || 'Pieces')}</span>`)}
                    ${detailCard('col-md-4', 'Unit Price / MRP', `<span class="fw-bold text-dark">${formatInr(item.unit_price || 0)} / ${formatInr(item.mrp || 0)}</span>`)}
                    ${detailCard('col-md-4', 'Total Value', `<span class="fw-bold text-success">${formatInr(item.total_price || 0)}</span>`)}
                    ${detailCard('col-md-4', 'Invoice #', `<span class="fw-semibold font-monospace text-primary">${escapeHtmlHtml(item.supplier_invoice_no || '-')}</span>`)}
                    ${detailCard('col-md-4', 'Supplier', `<span class="fw-semibold text-dark">${escapeHtmlHtml(item.supplier_name || 'Direct Entry')}</span>`)}
                    ${detailCard('col-12', 'Edit History', renderEditHistory(item.edit_history, item.edit_reason))}
                </div>
            `;
        }
    })
    .catch(() => {
        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">Network error while loading stock details.</div>';
    });
}

function escapeHtmlHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
}

function openCreatePurchaseStockModal(defaultTab) {
    const modalEl = document.getElementById('createPurchaseStockModal');
    const formEl = modalEl ? modalEl.querySelector('form') : null;
    const secSel = document.getElementById('create_stock_section_type');
    if (!modalEl || !secSel) return;
    if (formEl) formEl.reset();
    if (defaultTab && ['rolls', 'garment_other', 'finished_goods'].includes(defaultTab)) {
        secSel.value = defaultTab;
    }
    toggleCreateStockFields();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function toggleCreateStockFields() {
    const sec = document.getElementById('create_stock_section_type')?.value || 'rolls';
    const rollFields = document.querySelectorAll('.create-roll-only');
    const mrpField = document.querySelectorAll('.create-fg-only');
    rollFields.forEach(el => el.classList.toggle('d-none', sec !== 'rolls'));
    mrpField.forEach(el => el.classList.toggle('d-none', sec !== 'finished_goods'));
}

const purchaseStockHsnList = <?= json_encode($hsnList ?? []) ?>;

function renderCreateStockHsnMenu(query = '') {
    const menu = document.getElementById('createStockHsnMenu');
    const hsnInput = document.getElementById('create_stock_hsn');
    const gstInput = document.getElementById('create_stock_gst');
    if (!menu || !hsnInput) return;

    const q = (query || '').trim().toLowerCase();
    const matches = (Array.isArray(purchaseStockHsnList) ? purchaseStockHsnList : []).filter(item => {
        if (!q) return true;
        const hay = [item.hsn_code, item.description, item.category, item.rate_note].join(' ').toLowerCase();
        return hay.includes(q);
    }).slice(0, 40);

    if (!matches.length) {
        menu.innerHTML = '<div class="px-3 py-2 small text-muted">No matching HSN codes</div>';
        menu.classList.add('show');
        return;
    }

    menu.innerHTML = matches.map(item => {
        const code = escapeHtmlHtml(item.hsn_code || '');
        const desc = escapeHtmlHtml(item.description || '');
        const note = escapeHtmlHtml(item.rate_note || '');
        const gst = item.gst_rate !== null && item.gst_rate !== '' ? parseFloat(item.gst_rate).toFixed(2) : '';
        return `
            <button type="button" class="dropdown-item py-2 px-3 border-bottom text-wrap create-stock-hsn-opt"
                    data-hsn="${code}" data-gst="${gst}" style="white-space: normal;">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <span class="fw-bold text-dark font-monospace">HSN ${code}</span>
                    ${gst !== '' ? `<span class="badge bg-success-subtle text-success border border-success-subtle">${gst}% GST</span>` : ''}
                </div>
                ${desc ? `<div class="small text-muted mt-0.5">${desc}</div>` : ''}
                ${note ? `<div class="small mt-0.5" style="color: #b45309;">${note}</div>` : ''}
            </button>
        `;
    }).join('');

    menu.querySelectorAll('.create-stock-hsn-opt').forEach(btn => {
        btn.addEventListener('mousedown', function (e) {
            e.preventDefault();
            hsnInput.value = this.dataset.hsn || '';
            if (gstInput) {
                gstInput.value = this.dataset.gst !== '' ? this.dataset.gst : '';
            }
            menu.classList.remove('show');
        });
    });

    menu.classList.add('show');
}

document.addEventListener('DOMContentLoaded', function () {
    const hsnInput = document.getElementById('create_stock_hsn');
    const menu = document.getElementById('createStockHsnMenu');
    const gstInput = document.getElementById('create_stock_gst');
    if (hsnInput && menu) {
        hsnInput.addEventListener('focus', () => renderCreateStockHsnMenu(hsnInput.value));
        hsnInput.addEventListener('input', () => {
            renderCreateStockHsnMenu(hsnInput.value);
            const exact = (Array.isArray(purchaseStockHsnList) ? purchaseStockHsnList : []).find(
                item => String(item.hsn_code || '').trim() === hsnInput.value.trim()
            );
            if (exact && gstInput && exact.gst_rate !== null && exact.gst_rate !== '') {
                gstInput.value = parseFloat(exact.gst_rate).toFixed(2);
            }
        });
        hsnInput.addEventListener('blur', () => {
            setTimeout(() => menu.classList.remove('show'), 150);
        });
    }
});

function recalcCreateStockTotal() {
    const qty = parseFloat(document.getElementById('create_stock_qty')?.value || 0) || 0;
    const price = parseFloat(document.getElementById('create_stock_price')?.value || 0) || 0;
    const totalEl = document.getElementById('create_stock_total');
    if (totalEl) totalEl.value = (qty || price) ? (qty * price).toFixed(2) : '';
}

function confirmDeletePurchaseStock(button) {
    const modalEl = document.getElementById('deletePurchaseStockModal');
    if (!modalEl || !button) return;
    document.getElementById('del_stock_section_type').value = button.dataset.sectionType || 'rolls';
    document.getElementById('del_stock_concern_id').value = button.dataset.concernId || '';
    document.getElementById('del_stock_item_id').value = button.dataset.itemId || '';
    document.getElementById('del_stock_source_color').value = button.dataset.sourceColor || '';
    document.getElementById('del_stock_source_design').value = button.dataset.sourceDesign || '';
    document.getElementById('del_stock_source_purchase_date').value = button.dataset.sourcePurchaseDate || '';
    document.getElementById('del_stock_source_spec_qty').value = button.dataset.sourceSpecQty || '';
    document.getElementById('del_stock_source_spec_weight').value = button.dataset.sourceSpecWeight || '';
    document.getElementById('del_stock_label').textContent = button.dataset.label || 'this stock item';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}
</script>

<!-- View Stock Details Modal -->
<div class="modal fade" id="viewPurchaseStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header py-3 px-4 bg-white border-bottom">
                <h5 class="modal-title fs-6 fw-bold mb-0 d-flex align-items-center gap-2">
                    <span class="badge bg-info-subtle text-info rounded-2 p-2"><i class="bi bi-eye"></i></span>
                    <span>Purchase Stock Details</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="viewPurchaseStockBody"></div>
            <div class="modal-footer py-2 px-4 bg-light border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Create Stock Modal -->
<?php if ($canAddPurchaseStock): ?>
<div class="modal fade" id="createPurchaseStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <form action="<?= \App\Core\Controller::url('/m/purchase_stocks/create') ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <div class="modal-header py-3 px-4 bg-white border-bottom">
                    <h5 class="modal-title fs-6 fw-bold mb-0 d-flex align-items-center gap-2">
                        <span class="badge bg-success-subtle text-success rounded-2 p-2"><i class="bi bi-plus-circle"></i></span>
                        <span>Add Purchase Stock</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <?php if (\App\Core\Auth::isSuperAdmin() && !empty($allConcerns)): ?>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Concern <span class="text-danger">*</span></label>
                            <select name="concern_id" class="form-select form-select-sm" required>
                                <option value="">-- Select Concern --</option>
                                <?php foreach ($allConcerns as $con): ?>
                                    <option value="<?= (int)$con['id'] ?>" <?= ($selectedCid == $con['id']) ? 'selected' : '' ?>><?= htmlspecialchars($con['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="<?= (\App\Core\Auth::isSuperAdmin() && !empty($allConcerns)) ? 'col-md-4' : 'col-md-6' ?>">
                            <label class="form-label small fw-semibold mb-1">Stock Category <span class="text-danger">*</span></label>
                            <select name="section_type" id="create_stock_section_type" class="form-select form-select-sm" onchange="toggleCreateStockFields()">
                                <option value="rolls">1. Fabric Rolls</option>
                                <option value="garment_other">2. Other Garments &amp; Trims</option>
                            </select>
                        </div>
                        <div class="<?= (\App\Core\Auth::isSuperAdmin() && !empty($allConcerns)) ? 'col-md-4' : 'col-md-6' ?>">
                            <label class="form-label small fw-semibold mb-1">Supplier (Optional)</label>
                            <select name="supplier_id" class="form-select form-select-sm">
                                <option value="">-- Direct / Opening Stock --</option>
                                <?php foreach ($suppliers as $sup): ?>
                                    <option value="<?= (int)$sup['id'] ?>"><?= htmlspecialchars($sup['company_name'] ?: $sup['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Item / Fabric Name <span class="text-danger">*</span></label>
                            <input type="text" name="item_name" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6 create-roll-only">
                            <label class="form-label small fw-semibold mb-1">Design / Pattern <span class="text-danger">*</span></label>
                            <input type="text" name="pattern" class="form-control form-control-sm text-uppercase">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Color / Shade</label>
                            <input type="text" name="color" class="form-control form-control-sm text-uppercase">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold mb-1">HSN Code</label>
                            <div class="position-relative">
                                <input type="text" name="hsn_code" id="create_stock_hsn" class="form-control form-control-sm font-monospace" autocomplete="off">
                                <div id="createStockHsnMenu" class="dropdown-menu shadow-sm w-100 p-0" style="max-height: 260px; overflow-y: auto; z-index: 1065; min-width: 340px;"></div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">GST (%)</label>
                            <input type="number" step="0.01" min="0" name="gst_rate" id="create_stock_gst" class="form-control form-control-sm">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" name="qty" id="create_stock_qty" class="form-control form-control-sm" required oninput="recalcCreateStockTotal()">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Unit <span class="text-danger">*</span></label>
                            <input type="text" name="unit" id="create_stock_unit" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3 create-roll-only">
                            <label class="form-label small fw-semibold mb-1">Total Weight (kg)</label>
                            <input type="number" step="0.01" min="0" name="net_weight" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-semibold mb-1">Unit Rate (₹)</label>
                            <input type="number" step="0.01" min="0" name="unit_price" id="create_stock_price" class="form-control form-control-sm" oninput="recalcCreateStockTotal()">
                        </div>
                        <div class="col-md-3 create-fg-only d-none">
                            <label class="form-label small fw-semibold mb-1">MRP (₹)</label>
                            <input type="number" step="0.01" min="0" name="mrp" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold mb-1">Total Value (₹)</label>
                            <input type="number" step="0.01" min="0" name="total_value" id="create_stock_total" class="form-control form-control-sm fw-bold bg-light text-success">
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-4 bg-light border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm px-3 fw-semibold"><i class="bi bi-check-lg me-1"></i> Save Stock</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Stock Modal -->
<?php if ($canDeletePurchaseStock): ?>
<div class="modal fade" id="deletePurchaseStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="<?= \App\Core\Controller::url('/m/purchase_stocks/delete') ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="section_type" id="del_stock_section_type">
                <input type="hidden" name="concern_id" id="del_stock_concern_id">
                <input type="hidden" name="item_id" id="del_stock_item_id">
                <input type="hidden" name="source_color" id="del_stock_source_color">
                <input type="hidden" name="source_design_name" id="del_stock_source_design">
                <input type="hidden" name="source_purchase_date" id="del_stock_source_purchase_date">
                <input type="hidden" name="source_spec_qty" id="del_stock_source_spec_qty">
                <input type="hidden" name="source_spec_weight" id="del_stock_source_spec_weight">
                <div class="modal-header py-2 bg-danger-subtle">
                    <h5 class="modal-title fs-6 fw-bold text-danger"><i class="bi bi-trash3 me-1"></i> Remove Stock Entry</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1">Are you sure you want to remove <strong id="del_stock_label"></strong> from Purchase Stocks?</p>
                    <small class="text-muted">Supplier purchase bill history will be preserved; direct stock entries will be deleted.</small>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-semibold">Delete Stock</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
