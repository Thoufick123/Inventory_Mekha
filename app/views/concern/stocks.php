<?php $lowStockAlertThresholds = $lowStockAlertThresholds ?? []; ?>
<link rel="stylesheet" href="<?= \App\Core\Controller::assetUrl('/assets/css/stocks.css') ?>">
<style>
    .stock-quick-label {
        display: flex;
        justify-content: center;
        padding: 0.75rem;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 0.5rem;
    }
    .stock-quick-label .label-sticker {
        width: 240px;
        background: #ffffff;
        display: flex;
        flex-direction: column;
        box-sizing: border-box;
    }
    <?php include __DIR__ . '/partials/pa_label_styles.php'; ?>
    .stock-quick-label .pa-label-concern-header {
        text-align: left;
        letter-spacing: normal;
    }
    .stock-quick-label .pa-label-body {
        align-items: stretch;
        justify-content: flex-start;
        border-bottom: none;
        padding: 0;
    }
    .stock-quick-label .pa-label-qr-frame {
        border: 1px solid #000000;
    }
    .stock-quick-label .pa-label-info-col {
        align-self: stretch;
    }
</style>
<?php
$expiryAlertDays = $expiryAlertDays ?? 30;
$expiryAlertProducts = $expiryAlertProducts ?? [];
$expiryAlertByStockKey = $expiryAlertByStockKey ?? [];
$lowStockAlertProducts = $lowStockAlertProducts ?? [];
?>
<div class="container-fluid px-0">
    <!-- Export Intelligence Toolbar -->
    <?php
    $exportTitle = 'Export Live Inventory Stocks (Excel & PDF)';
    $exportSubtitle = 'Download warehouse stock quantities, valuations, Product Code balances & location storage breakdown';
    $exportUrl = \App\Core\Controller::url('/m/stocks/export');
    $prefix = 'stock_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <!-- Summary Statistics -->
    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-5 g-3 mb-4">
        <div class="col">
            <div class="card-stat h-100 d-flex justify-content-between align-items-center">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Total Physical Inventory Units</span>
                    <h3 class="fw-bold text-dark mt-1 mb-0"><?= number_format((float)$totalUnits, 0) ?></h3>
                </div>
                <div class="stat-icon-box bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-boxes"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card-stat h-100 d-flex justify-content-between align-items-center">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Total Stock Valuation</span>
                    <h3 class="fw-bold text-success mt-1 mb-0">₹<?= number_format($totalValuation, 2) ?></h3>
                </div>
                <div class="stat-icon-box bg-success bg-opacity-10 text-success">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card-stat h-100 d-flex justify-content-between align-items-center">
                <div>
                    <span class="text-secondary small fw-semibold text-uppercase">Unique In-Stock Variants</span>
                    <h3 class="fw-bold text-primary mt-1 mb-0"><?= number_format((int)$uniqueVariantCount) ?></h3>
                    <small class="text-muted">Across all stock locations</small>
                </div>
                <div class="stat-icon-box bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-tags"></i>
                </div>
            </div>
        </div>
        <?php
        $sourceCards = [
            ['own', 'Own Product Units', 'bi-scissors', 'info'],
            ['purchase', 'Purchase Product Units', 'bi-bag-check', 'warning'],
        ];
        foreach ($sourceCards as [$sourceKey, $sourceLabel, $sourceIcon, $sourceColor]):
            $sourceMetric = $stockSourceMetrics[$sourceKey];
        ?>
            <div class="col">
                <div class="card-stat h-100 d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-secondary small fw-semibold text-uppercase"><?= htmlspecialchars($sourceLabel) ?></span>
                        <h3 class="fw-bold text-dark mt-1 mb-0"><?= number_format((float)$sourceMetric['units'], 0) ?> units</h3>
                        <small class="text-muted">
                            <?= number_format((int)$sourceMetric['variant_count']) ?>
                            <?= (int)$sourceMetric['variant_count'] === 1 ? 'variant' : 'variants' ?>
                        </small>
                    </div>
                    <div class="stat-icon-box bg-<?= htmlspecialchars($sourceColor) ?> bg-opacity-10 text-<?= htmlspecialchars($sourceColor) ?>">
                        <i class="bi <?= htmlspecialchars($sourceIcon) ?>"></i>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php
    $effectiveCanDelete = isset($canDeleteStock) ? !empty($canDeleteStock) : !empty($canEditStock);
    $showConcernColumn = $isSuperAdmin && empty($selectedCid);
    $stockColumnCount = ($showConcernColumn ? 9 : 8) + 1;
    $stockFilterConcerns = [];
    $stockFilterCategories = [];
    foreach ($stocks as $stock) {
        $cName = trim((string)($stock['concern_name'] ?? ''));
        if ($cName !== '') {
            $stockFilterConcerns[$cName] = $cName;
        }
        $catName = trim((string)($stock['category_name'] ?? 'General'));
        if ($catName !== '') {
            $stockFilterCategories[$catName] = $catName;
        }
    }
    ksort($stockFilterConcerns);
    ksort($stockFilterCategories);
    $visibleStocksCount = count($stocks);
    ?>
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-2.5 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-box-seam me-2 text-primary"></i> Current Stock</h6>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-light text-dark border" id="stockLinesCountBadge"><?= $visibleStocksCount ?> Stock Lines</span>
                <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="offcanvas" data-bs-target="#stockExpiryAlertOffcanvas" aria-controls="stockExpiryAlertOffcanvas">
                    <i class="bi bi-calendar2-week me-1"></i> Expiry Alerts
                    <span class="badge bg-warning text-dark ms-1"><?= count($expiryAlertProducts ?? []) ?></span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="offcanvas" data-bs-target="#stockLowStockAlertOffcanvas" aria-controls="stockLowStockAlertOffcanvas">
                    <i class="bi bi-exclamation-triangle me-1"></i> Low Stock
                    <span class="badge bg-danger ms-1"><?= count($lowStockAlertProducts) ?></span>
                </button>
                <a href="<?= \App\Core\Controller::url('/m/stock_ledger') ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-clock-history me-1"></i> Stock Ledger
                </a>
            </div>
        </div>
        <div class="px-3 pt-3 pb-2 border-bottom">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="input-group input-group-sm" style="width: 240px;">
                        <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" id="stockSearchInput" name="search" class="form-control" placeholder="Search name, code, size, color...">
                    </div>
                    <?php if ($showConcernColumn && !empty($stockFilterConcerns)): ?>
                        <input type="search" id="stockConcernFilter" name="concern" class="form-control form-control-sm" list="stockConcernOptions" style="width: auto; min-width: 150px;" placeholder="All Concerns" aria-label="Filter by concern" autocomplete="off">
                        <datalist id="stockConcernOptions"></datalist>
                    <?php endif; ?>
                    <input type="search" id="stockCategoryFilter" name="category" class="form-control form-control-sm" list="stockCategoryOptions" style="width: auto; min-width: 150px;" placeholder="All Categories" aria-label="Filter by category" autocomplete="off">
                    <datalist id="stockCategoryOptions"></datalist>
                    <input type="search" id="stockSubcategoryFilter" name="subcategory" class="form-control form-control-sm" list="stockSubcategoryOptions" style="width: auto; min-width: 155px;" placeholder="All Subcategories" aria-label="Filter by subcategory" autocomplete="off">
                    <datalist id="stockSubcategoryOptions"></datalist>
                    <input type="search" id="stockSubSubcategoryFilter" name="sub_subcategory" class="form-control form-control-sm" list="stockSubSubcategoryOptions" style="width: auto; min-width: 175px;" placeholder="All Item Names" aria-label="Filter by Item Name" autocomplete="off">
                    <datalist id="stockSubSubcategoryOptions"></datalist>
                    <input type="search" id="stockAttributeFilter" name="attribute" class="form-control form-control-sm" list="stockAttributeOptions" style="width: auto; min-width: 155px;" placeholder="All Attributes" aria-label="Filter by attribute" autocomplete="off">
                    <datalist id="stockAttributeOptions"></datalist>
                    <input type="search" id="stockHsnFilter" name="hsn" class="form-control form-control-sm" list="stockHsnOptions" style="width: auto; min-width: 130px;" placeholder="All HSN" aria-label="Filter by HSN" autocomplete="off">
                    <datalist id="stockHsnOptions"></datalist>
                    <input type="search" id="stockStatusFilter" name="stock_status" class="form-control form-control-sm" list="stockStatusOptions" style="width: auto; min-width: 140px;" placeholder="All Stock" aria-label="Filter by stock status" autocomplete="off">
                    <datalist id="stockStatusOptions"></datalist>
                    <button type="button" id="stockFilterReset" class="btn btn-sm btn-outline-secondary d-none" title="Clear filters">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle mb-0 stocks-table-format">
                <thead>
                    <tr>
                        <th class="text-center" style="width:40px;">
                            <input type="checkbox" class="form-check-input" id="stockSelectAll" title="Select All">
                        </th>
                        <?php if ($showConcernColumn): ?>
                            <th>Concern</th>
                        <?php endif; ?>
                        <th>Variant Description</th>
                        <th>Category / Specs</th>
                        <th class="text-center">HSN</th>
                        <th class="text-center">Expiry</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Selling Price</th>
                        <th class="text-end">Net Value</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody id="stock-table-body">
                    <?php if ($visibleStocksCount === 0): ?>
                        <tr><td colspan="<?= $stockColumnCount ?>" class="text-center py-4 text-muted">No stock is available.</td></tr>
                    <?php else: ?>
                        <?php foreach ($stocks as $s):
                                    $stockAlertKey = (int)$s['concern_id'] . ':' . (int)$s['variant_id'];
                                    $expiryAlert = $expiryAlertByStockKey[$stockAlertKey] ?? null;
                                    $variantAttributes = json_decode((string)($s['variant_attributes'] ?? ''), true);
                                    $variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
                                    $displayAttributes = [];
                                    $color = trim((string)($s['resolved_color'] ?? ($variantAttributes['color'] ?? '')));
                                    if ($color === '' && preg_match('/\(([^)]+)\)/', (string)$s['variant_name'], $cm)) {
                                        $color = trim($cm[1]);
                                    }
                                    $hsn = trim((string)($s['resolved_hsn'] ?? ($variantAttributes['hsn'] ?? ($s['catalog_hsn'] ?? ''))));
                                    $labelVariantId = (int)$s['variant_id'];
                                    $fgCode = \App\Services\QrService::formatBrandVariantCode($labelVariantId)
                                        ?: \App\Services\QrService::generateFinishedGoodsCode($labelVariantId);
                                    $qrPayload = !empty($fgCode)
                                        ? $fgCode
                                        : (!empty($s['qr_payload'])
                                            ? (string)$s['qr_payload']
                                            : (!empty($s['whole_code'])
                                                ? (string)$s['whole_code']
                                                : (string)($s['product_code'] ?? '')));
                                    $stockLabelPrice = (float)($s['label_price_snapshot'] ?? 0);
                                    if ($stockLabelPrice <= 0) {
                                        $stockLabelPrice = (float)($s['resolved_price'] ?? $s['price']);
                                    }
                                    $hierarchyParts = array_map('trim', explode('>', (string)($s['hierarchy_path'] ?? '')));
                                    $subcategoryFilterLabel = trim((string)($s['filter_subcategory_name'] ?? ''));
                                    $subSubcategoryFilterLabel = trim((string)($s['sub_subcategory_name'] ?? ''));
                                    if (($subcategoryFilterLabel === '' || $subcategoryFilterLabel === '-') && !empty($hierarchyParts[1])) {
                                        $subcategoryFilterLabel = $hierarchyParts[1];
                                    }
                                    if (($subSubcategoryFilterLabel === '' || $subSubcategoryFilterLabel === '-') && !empty($hierarchyParts[2])) {
                                        $subSubcategoryFilterLabel = $hierarchyParts[2];
                                    }
                                    $subcatDisplay = $s['subcategory_name'] ?? '-';
                                    if (($subcatDisplay === '-' || $subcatDisplay === '') && !empty($s['hierarchy_path'])) {
                                        if (!empty($hierarchyParts[1])) {
                                            $subcatDisplay = $hierarchyParts[1];
                                            if (!empty($hierarchyParts[2])) {
                                                $subcatDisplay .= ' / ' . $hierarchyParts[2];
                                            }
                                        }
                                    } elseif (!empty($s['sub_subcategory_name']) && $s['sub_subcategory_name'] !== '-') {
                                        $subcatDisplay .= ' / ' . $s['sub_subcategory_name'];
                                    }
                                    if ($color !== '') {
                                        $displayAttributes[] = 'Color: ' . $color;
                                    }
                                    foreach ($variantAttributes as $attributeName => $attributeValue) {
                                        $attributeType = strtolower(trim((string)$attributeName));
                                        if (
                                            $attributeType === '' ||
                                            in_array($attributeType, ['color', 'size', 'hsn', 'weight', 'allocated_qty', 'custom_attributes'], true) ||
                                            !is_scalar($attributeValue) ||
                                            trim((string)$attributeValue) === ''
                                        ) {
                                            continue;
                                        }
                                        $displayAttributes[] = ucwords(str_replace(['_', '-'], ' ', $attributeType)) . ': ' . trim((string)$attributeValue);
                                    }
                                    $customAttributes = $variantAttributes['custom_attributes'] ?? [];
                                    if (is_array($customAttributes)) {
                                        foreach ($customAttributes as $attributeName => $attributeValue) {
                                            if (!is_scalar($attributeValue) || trim((string)$attributeValue) === '') {
                                                continue;
                                            }
                                            $displayAttributes[] = ucwords(str_replace(['_', '-'], ' ', (string)$attributeName)) . ': ' . trim((string)$attributeValue);
                                        }
                                    }
                                    $displayAttributes = array_values(array_unique($displayAttributes));
                                    $stockFilterAttributes = $displayAttributes;
                                    $stockSizeAttribute = trim((string)($s['size'] ?? ''));
                                    if ($stockSizeAttribute !== '') {
                                        $stockFilterAttributes[] = 'Size: ' . $stockSizeAttribute;
                                    }
                                    $stockFilterAttributes = array_values(array_unique($stockFilterAttributes));
                                    $isFinishedGoods = in_array($s['stock_source'] ?? '', ['own', 'purchase'], true);
                                    $stockUnit = $isFinishedGoods ? 'pcs' : ($s['weight_unit'] ?: 'pcs');
                                    $displayName = '';
                                    foreach ([
                                        $s['display_name'] ?? '',
                                        $s['product_name'] ?? '',
                                        $s['variant_name'] ?? '',
                                        $s['sub_subcategory_name'] ?? '',
                                        $s['subcategory_name'] ?? '',
                                    ] as $nameCandidate) {
                                        $nameCandidate = trim((string)$nameCandidate);
                                        if (!in_array(strtolower($nameCandidate), ['', '-', 'product', 'catalog item', 'catalog garment', 'unnamed product'], true)) {
                                            $displayName = $nameCandidate;
                                            break;
                                        }
                                    }
                                    if ($displayName === '') {
                                        $displayName = 'Product';
                                    }
                                ?>
                                    <?php
                                    $rowSearchText = strtolower(trim(implode(' ', array_filter([
                                        $displayName,
                                        $s['product_code'] ?? '',
                                        $fgCode ?? '',
                                        $s['size'] ?? '',
                                        $color,
                                        $s['category_name'] ?? '',
                                        $subcatDisplay,
                                        $s['concern_name'] ?? '',
                                        $s['style_code'] ?? '',
                                        $hsn,
                                    ]))));
                                    $rowConcernKey = strtolower(trim((string)($s['concern_name'] ?? '')));
                                    $rowCategoryKey = strtolower(trim((string)($s['category_name'] ?? 'General')));
                                    $rowLowStockThreshold = (int)($lowStockAlertThresholds[(int)$s['concern_id']] ?? \App\Services\StockLowStockAlertService::DEFAULT_THRESHOLD);
                                    ?>
                                    <tr data-stock-source="<?= htmlspecialchars($s['stock_source']) ?>"
                                        data-search="<?= htmlspecialchars($rowSearchText, ENT_QUOTES, 'UTF-8') ?>"
                                        data-concern="<?= htmlspecialchars($rowConcernKey, ENT_QUOTES, 'UTF-8') ?>"
                                        data-concern-label="<?= htmlspecialchars((string)($s['concern_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                        data-category="<?= htmlspecialchars($rowCategoryKey, ENT_QUOTES, 'UTF-8') ?>"
                                        data-category-label="<?= htmlspecialchars((string)($s['category_name'] ?? 'General'), ENT_QUOTES, 'UTF-8') ?>"
                                        data-subcategory="<?= htmlspecialchars(strtolower($subcategoryFilterLabel), ENT_QUOTES, 'UTF-8') ?>"
                                        data-subcategory-label="<?= htmlspecialchars($subcategoryFilterLabel, ENT_QUOTES, 'UTF-8') ?>"
                                        data-sub-subcategory="<?= htmlspecialchars(strtolower($subSubcategoryFilterLabel), ENT_QUOTES, 'UTF-8') ?>"
                                        data-sub-subcategory-label="<?= htmlspecialchars($subSubcategoryFilterLabel, ENT_QUOTES, 'UTF-8') ?>"
                                        data-attributes="<?= htmlspecialchars(implode('||', $stockFilterAttributes), ENT_QUOTES, 'UTF-8') ?>"
                                        data-hsn="<?= htmlspecialchars(strtolower($hsn), ENT_QUOTES, 'UTF-8') ?>"
                                        data-hsn-label="<?= htmlspecialchars($hsn, ENT_QUOTES, 'UTF-8') ?>"
                                        data-qty="<?= (float)$s['qty'] ?>"
                                        data-low-stock-threshold="<?= $rowLowStockThreshold ?>"
                                        data-complementary="<?= !empty($s['is_complementary']) ? '1' : '0' ?>">
                                        <td>
                                            <input type="checkbox" class="form-check-input stock-row-checkbox"
                                                   data-variant-id="<?= (int)$s['variant_id'] ?>"
                                                   data-concern-id="<?= (int)$s['concern_id'] ?>"
                                                   data-location="<?= htmlspecialchars((string)($s['location'] ?: 'Main Store'), ENT_QUOTES, 'UTF-8') ?>"
                                                   data-variant-name="<?= htmlspecialchars((string)$s['variant_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                   data-price="<?= number_format((float)($s['resolved_price'] ?? $s['price']), 2) ?>"
                                                   data-mrp="<?= number_format((float)($s['resolved_mrp'] ?? $s['mrp']), 2) ?>">
                                        </td>
                                        <?php if ($showConcernColumn): ?>
                                            <td>
                                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                                                    <?= htmlspecialchars($s['concern_name'] ?? 'Concern #' . $s['concern_id']) ?>
                                                </span>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <?php
                                            $locLabel = (string)($s['location'] ?: 'Main Store');
                                            $descMeta = 'Size: ' . ($s['size'] ?: 'Free');
                                            if ($displayAttributes) {
                                                $descMeta .= ' • ' . implode(' / ', $displayAttributes);
                                            }
                                            if ((float)$s['weight'] > 0) {
                                                $descMeta .= ' • Unit weight: ' . number_format((float)$s['weight'], 3) . ' ' . $s['weight_unit'];
                                            }
                                            $descMeta .= ' • Location: ' . $locLabel;
                                            ?>
                                            <div class="text-truncate" style="max-width: 310px;" title="<?= htmlspecialchars($displayName . ' | ' . $descMeta) ?>">
                                                <span class="fw-semibold text-dark"><?= htmlspecialchars($displayName) ?></span>
                                                <span class="text-muted small ms-1">(<?= htmlspecialchars($s['size'] ?: 'Free') ?><?= $color !== '' ? ' • ' . htmlspecialchars($color) : '' ?>)</span>
                                                <span class="text-muted small ms-1 stock-location d-none"><?= htmlspecialchars($locLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                                <?php if (!empty($s['is_complementary'])): ?>
                                                    <span class="badge bg-warning text-dark ms-1" style="font-size:0.68rem;">Complementary</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="text-truncate small" style="max-width: 190px;" title="<?= htmlspecialchars(($s['category_name'] ?? 'General') . ' / ' . $subcatDisplay) ?>">
                                                <span class="fw-semibold text-dark"><?= htmlspecialchars($s['category_name'] ?? 'General') ?></span>
                                                <span class="text-muted ms-1">/ <?= htmlspecialchars($subcatDisplay) ?></span>
                                            </div>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <?php if ($hsn !== ''): ?>
                                                <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($hsn) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php
                                                $rawExpiryDate = trim((string)($s['resolved_expiry_date'] ?? $s['purchase_item_expiry_date'] ?? $s['expiry_date'] ?? ''));
                                            ?>
                                            <?php if ($expiryAlert): ?>
                                                <?php
                                                    $expiryDaysRemaining = (int)$expiryAlert['days_to_expiry'];
                                                    $expiryDateLabel = date('d M Y', strtotime((string)$expiryAlert['expiry_date']));
                                                    if ($expiryDaysRemaining < 0) {
                                                        $expiryStatusLabel = 'Expired ' . abs($expiryDaysRemaining) . 'd ago';
                                                        $expiryStatusClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                                                    } elseif ($expiryDaysRemaining === 0) {
                                                        $expiryStatusLabel = 'Expires today';
                                                        $expiryStatusClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                                                    } else {
                                                        $expiryStatusLabel = 'In ' . $expiryDaysRemaining . 'd';
                                                        $expiryStatusClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                                                    }
                                                ?>
                                                <span class="badge <?= $expiryStatusClass ?>" title="Expiry date: <?= htmlspecialchars($expiryDateLabel) ?>">
                                                    <?= htmlspecialchars($expiryStatusLabel) ?>
                                                </span>
                                                <div class="small text-muted"><?= htmlspecialchars($expiryDateLabel) ?></div>
                                            <?php elseif ($rawExpiryDate !== '' && strtotime($rawExpiryDate) !== false): ?>
                                                <div class="small fw-semibold text-dark"><?= htmlspecialchars(date('d M Y', strtotime($rawExpiryDate))) ?></div>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?php $isLowStock = (float)$s['qty'] <= $rowLowStockThreshold; ?>
                                            <div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-center">
                                                <span class="badge <?= $isLowStock ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25' ?> px-2 py-1 font-monospace">
                                                    <?= number_format((float)$s['qty'], 0) ?> <?= htmlspecialchars($stockUnit) ?>
                                                </span>
                                                <?php if ($isLowStock): ?>
                                                    <span class="badge bg-danger text-white" style="font-size:0.68rem;">
                                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>Low Stock
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-end" title="<?= (float)($s['resolved_mrp'] ?? $s['mrp']) > 0 ? 'MRP ₹' . number_format((float)($s['resolved_mrp'] ?? $s['mrp']), 2) : '' ?>">
                                            <span class="fw-bold text-success font-monospace">₹<?= number_format((float)($s['resolved_price'] ?? $s['price']), 2) ?></span>
                                            <?php if ((float)($s['resolved_mrp'] ?? $s['mrp']) > 0): ?>
                                                <span class="text-muted small ms-1">(MRP ₹<?= number_format((float)($s['resolved_mrp'] ?? $s['mrp']), 0) ?>)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold text-dark font-monospace">₹<?= number_format($s['qty'] * (float)($s['resolved_price'] ?? $s['price']), 2) ?></td>
                                        <td class="text-end">
                                            <div class="d-inline-flex flex-nowrap justify-content-end gap-1">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-info stock-row-action-icon"
                                                        data-stock-view
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#stockDetailsModal"
                                                        data-concern-id="<?= (int)$s['concern_id'] ?>"
                                                        data-variant-id="<?= (int)$s['variant_id'] ?>"
                                                        data-location="<?= htmlspecialchars((string)$s['location'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-stock-name="<?= htmlspecialchars((string)($s['display_name'] ?? $s['variant_name']), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-product-code="<?= htmlspecialchars((string)$s['product_code'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-qr-payload="<?= htmlspecialchars($qrPayload, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-category="<?= htmlspecialchars((string)($s['category_name'] ?? 'General'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-subcategory="<?= htmlspecialchars((string)$subcatDisplay, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-sub-subcategory="<?= htmlspecialchars((string)($s['sub_subcategory_name'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-style-code="<?= htmlspecialchars((string)($s['style_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-whole-code="<?= htmlspecialchars((string)($s['whole_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-hierarchy="<?= htmlspecialchars((string)($s['hierarchy_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-size="<?= htmlspecialchars((string)($s['size'] ?: 'Free'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-color="<?= htmlspecialchars((string)$color, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-hsn="<?= htmlspecialchars((string)$hsn, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-gst-rate="<?= htmlspecialchars((string)($s['resolved_gst_rate'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-weight="<?= htmlspecialchars((string)((float)($s['resolved_weight'] ?? $s['weight']) > 0 ? number_format((float)($s['resolved_weight'] ?? $s['weight']), 3) . ' ' . ($s['resolved_weight_unit'] ?? $s['weight_unit']) : '-'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-quantity="<?= (int)round((float)$s['qty']) ?>"
                                                        data-unit="<?= htmlspecialchars($stockUnit, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-cost-price="<?= number_format((float)$s['cost_price'], 2) ?>"
                                                        data-price="<?= number_format((float)($s['resolved_price'] ?? $s['price']), 2) ?>"
                                                        data-mrp="<?= number_format((float)($s['resolved_mrp'] ?? $s['mrp']), 2) ?>"
                                                        data-source="<?= htmlspecialchars((string)($s['stock_source'] ?? 'other'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-concern-name="<?= htmlspecialchars((string)($s['concern_name'] ?? 'Concern #' . $s['concern_id']), ENT_QUOTES, 'UTF-8') ?>"
                                                        aria-label="View product details"
                                                        title="View Product Specs & Manufacturing/Purchase Audit Details">
                                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                                </button>
                                                <?php
                                                    $stockPurchaseCode = '';
                                                    $stockPurchaseRaw = trim((string)($s['purchase_item_purchase_date'] ?? ($s['creation_date'] ?? '')));
                                                    $stockPurchaseTs = $stockPurchaseRaw !== '' ? strtotime($stockPurchaseRaw) : false;
                                                    if ($stockPurchaseTs !== false) {
                                                        $stockPurchaseCode = chr(64 + (int)date('n', $stockPurchaseTs)) . date('y', $stockPurchaseTs);
                                                    } elseif (!empty($s['creation_month']) && !empty($s['creation_year'])) {
                                                        $stockMonthNum = max(1, min(12, (int)$s['creation_month']));
                                                        $stockPurchaseCode = chr(64 + $stockMonthNum) . substr((string)(int)$s['creation_year'], -2);
                                                    }
                                                ?>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-dark stock-qr-trigger"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#quickStockQrModal"
                                                        data-variant-id="<?= (int)$s['variant_id'] ?>"
                                                        data-concern-id="<?= (int)$s['concern_id'] ?>"
                                                        data-qr-payload="<?= htmlspecialchars($qrPayload, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-product-code="<?= htmlspecialchars((string)$s['product_code'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-variant-name="<?= htmlspecialchars((string)$s['variant_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                        data-product-name="<?= htmlspecialchars((string)($s['display_name'] ?? $s['product_name'] ?? $s['variant_name']), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-brand-name="<?= htmlspecialchars((string)($s['brand_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-design="<?= htmlspecialchars((string)($s['design_name'] ?? 'STANDARD'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-category-name="<?= htmlspecialchars((string)($s['category_name'] ?? 'Apparel'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-subcategory-name="<?= htmlspecialchars((string)$subcatDisplay, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-item-name="<?= htmlspecialchars((string)($s['sub_subcategory_name'] ?? ($s['catalog_name'] ?? $s['display_name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-attributes="<?= htmlspecialchars(implode(' · ', array_values(array_unique(array_merge(
                                                            $stockSizeAttribute !== '' ? ['Size: ' . $stockSizeAttribute] : [],
                                                            $displayAttributes
                                                        )))), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-size="<?= htmlspecialchars((string)($s['size'] ?: 'Free'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-color="<?= htmlspecialchars((string)$color, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-purchase-code="<?= htmlspecialchars($stockPurchaseCode, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-price="<?= number_format($stockLabelPrice, 2) ?>"
                                                        data-mrp="<?= number_format((float)($s['resolved_mrp'] ?? $s['mrp']), 2) ?>"
                                                        data-concern-name="<?= htmlspecialchars((string)($s['concern_name'] ?? 'GRM Inventory'), ENT_QUOTES, 'UTF-8') ?>"
                                                        title="Quick QR Code">
                                                    <i class="bi bi-qr-code"></i> QR
                                                </button>
                                                <?php if ($canEditStock): ?>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-secondary stock-row-action-icon"
                                                            data-stock-edit
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#stockEditModal"
                                                            data-concern-id="<?= (int)$s['concern_id'] ?>"
                                                            data-variant-id="<?= (int)$s['variant_id'] ?>"
                                                            data-location="<?= htmlspecialchars((string)$s['location'], ENT_QUOTES, 'UTF-8') ?>"
                                                            data-stock-name="<?= htmlspecialchars((string)($s['display_name'] ?? $s['variant_name']), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-category-name="<?= htmlspecialchars((string)($s['category_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-subcategory-name="<?= htmlspecialchars((string)($s['subcategory_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-sub-subcategory="<?= htmlspecialchars((string)($s['sub_subcategory_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-size="<?= htmlspecialchars((string)($s['size'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-color="<?= htmlspecialchars((string)$color, ENT_QUOTES, 'UTF-8') ?>"
                                                            data-hsn="<?= htmlspecialchars((string)($s['resolved_hsn'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-gst-rate="<?= htmlspecialchars((string)($s['resolved_gst_rate'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-weight="<?= (float)($s['weight'] ?? 0) ?>"
                                                            data-weight-unit="<?= htmlspecialchars((string)($s['weight_unit'] ?: 'kg'), ENT_QUOTES, 'UTF-8') ?>"
                                                            data-cost-price="<?= (float)($s['cost_price'] ?? 0) ?>"
                                                            data-price="<?= (float)($s['resolved_price'] ?? $s['price'] ?? 0) ?>"
                                                            data-mrp="<?= (float)($s['resolved_mrp'] ?? $s['mrp']) ?>"
                                                            data-quantity="<?= (int)round((float)$s['qty']) ?>"
                                                            aria-label="Edit details for <?= htmlspecialchars((string)$s['variant_name'], ENT_QUOTES, 'UTF-8') ?>"
                                                            title="Edit product details">
                                                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <?php
                                                $rowCanDelete = $showConcernColumn
                                                    ? \App\Core\Auth::canForConcern((int)$s['concern_id'], 'stocks', 'delete')
                                                    : !empty($effectiveCanDelete);
                                                if ($rowCanDelete):
                                                ?>
                                                    <form method="post"
                                                          action="<?= \App\Core\Controller::url('/m/stocks/delete-line') ?>"
                                                          data-stock-delete-form
                                                          data-confirm-message="<?= htmlspecialchars('Set ' . $s['variant_name'] . ' at ' . $s['location'] . ' to zero? The stock ledger history will be preserved.', ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                                        <input type="hidden" name="concern_id" value="<?= (int)$s['concern_id'] ?>">
                                                        <input type="hidden" name="variant_id" value="<?= (int)$s['variant_id'] ?>">
                                                        <input type="hidden" name="location" value="<?= htmlspecialchars((string)$s['location'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger stock-row-action-icon"
                                                                title="Set stock quantity to zero"
                                                                aria-label="Remove stock for <?= htmlspecialchars((string)$s['variant_name'], ENT_QUOTES, 'UTF-8') ?>">
                                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                        <?php endforeach; ?>
                        <tr id="stock-source-empty-row" class="d-none">
                            <td colspan="<?= $stockColumnCount ?>" class="text-center py-4 text-muted">No matching stock lines found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="offcanvas offcanvas-end" tabindex="-1" id="stockExpiryAlertOffcanvas" aria-labelledby="stockExpiryAlertOffcanvasLabel" style="--bs-offcanvas-width: min(900px, 100vw);">
    <div class="offcanvas-header border-bottom">
        <div>
            <h5 class="offcanvas-title fw-bold" id="stockExpiryAlertOffcanvasLabel">
                <i class="bi bi-calendar2-week text-warning me-2"></i>Stock Expiry Alerts
            </h5>
            <small class="text-muted">Expired and expiring within <?= (int)($expiryAlertDays ?? 30) ?> days</small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if (\App\Core\Auth::can('stocks', 'view')): ?>
                <div class="dropdown">
                    <button class="btn btn-outline-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-download me-1"></i>Export
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('excel', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/m/stocks/export-alerts?alert=expiry&format=excel')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-excel text-success me-2"></i>Excel</a></li>
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('pdf', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/m/stocks/export-alerts?alert=expiry&format=pdf')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>PDF</a></li>
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('csv', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/m/stocks/export-alerts?alert=expiry&format=csv')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-arrow-down text-secondary me-2"></i>CSV</a></li>
                    </ul>
                </div>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
    </div>
    <div class="offcanvas-body p-0">
        <div class="alert alert-info m-3 mb-0 small">
            Expiry dates are summarized per product variant. Stock quantities are not separated by expiry batch.
        </div>
        <?php if (empty($expiryAlertProducts)): ?>
            <div class="alert alert-success m-3 mb-0">
                <i class="bi bi-check-circle me-1"></i>No in-stock products are expired or expiring within this window.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 stock-alert-table" aria-label="Stock expiry alerts">
                    <thead class="table-light">
                        <tr>
                            <?php if ($showConcernColumn): ?><th>Concern</th><?php endif; ?>
                            <th>Variant ID</th>
                            <th>Product</th>
                            <th class="text-end">Stock</th>
                            <th class="text-end">Expiry</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expiryAlertProducts as $expiryProduct): ?>
                            <?php
                                $daysToExpiry = (int)$expiryProduct['days_to_expiry'];
                                if ($daysToExpiry < 0) {
                                    $expiryText = 'Expired ' . abs($daysToExpiry) . 'd ago';
                                    $expiryBadgeClass = 'bg-danger';
                                } elseif ($daysToExpiry === 0) {
                                    $expiryText = 'Expires today';
                                    $expiryBadgeClass = 'bg-danger';
                                } else {
                                    $expiryText = 'In ' . $daysToExpiry . 'd';
                                    $expiryBadgeClass = 'bg-warning text-dark';
                                }
                            ?>
                            <tr>
                                <?php if ($showConcernColumn): ?>
                                    <td><span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars((string)($expiryProduct['concern_name'] ?? 'Concern')) ?></span></td>
                                <?php endif; ?>
                                <td class="font-monospace">#<?= (int)$expiryProduct['variant_id'] ?></td>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string)$expiryProduct['variant_name']) ?></div>
                                    <small class="text-muted">
                                        <?= htmlspecialchars((string)($expiryProduct['product_code'] ?? '')) ?>
                                        <?= trim((string)($expiryProduct['size'] ?? '')) !== '' ? ' · Size ' . htmlspecialchars((string)$expiryProduct['size']) : '' ?>
                                    </small>
                                    <div class="small text-muted"><?= htmlspecialchars((string)($expiryProduct['category_name'] ?? 'General')) ?> / <?= htmlspecialchars((string)($expiryProduct['subcategory_name'] ?? '-')) ?></div>
                                </td>
                                <?php
                                    $expiryIsFinished = empty($expiryProduct['stock_source']) || in_array($expiryProduct['stock_source'] ?? '', ['own', 'purchase'], true);
                                    $expiryUnit = $expiryIsFinished ? 'pcs' : ($expiryProduct['weight_unit'] ?: 'pcs');
                                ?>
                                <td class="text-end"><?= number_format((float)$expiryProduct['current_qty'], 0) ?> <?= htmlspecialchars((string)$expiryUnit) ?></td>
                                <td class="text-end">
                                    <span class="badge <?= $expiryBadgeClass ?>"><?= htmlspecialchars($expiryText) ?></span>
                                    <div class="small text-muted"><?= htmlspecialchars(date('d M Y', strtotime((string)$expiryProduct['expiry_date']))) ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="offcanvas offcanvas-end" tabindex="-1" id="stockLowStockAlertOffcanvas" aria-labelledby="stockLowStockAlertOffcanvasLabel" style="--bs-offcanvas-width: min(900px, 100vw);">
    <div class="offcanvas-header border-bottom">
        <div>
            <h5 class="offcanvas-title fw-bold" id="stockLowStockAlertOffcanvasLabel">
                <i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Low Stock Alerts
            </h5>
            <small class="text-muted">Stock at or below each concern's configured threshold</small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if (\App\Core\Auth::can('stocks', 'view')): ?>
                <div class="dropdown">
                    <button class="btn btn-outline-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-download me-1"></i>Export
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('excel', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/m/stocks/export-alerts?alert=low_stock&format=excel')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-excel text-success me-2"></i>Excel</a></li>
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('pdf', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/m/stocks/export-alerts?alert=low_stock&format=pdf')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>PDF</a></li>
                        <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('csv', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/m/stocks/export-alerts?alert=low_stock&format=csv')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-arrow-down text-secondary me-2"></i>CSV</a></li>
                    </ul>
                </div>
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
    </div>
    <div class="offcanvas-body p-0">
        <div class="alert alert-info m-3 mb-0 small">
            Low-stock thresholds are configured per concern in Catalog Management. The list shows each stock location line that meets its concern's threshold.
        </div>
        <?php if (empty($lowStockAlertProducts)): ?>
            <div class="alert alert-success m-3 mb-0">
                <i class="bi bi-check-circle me-1"></i>No in-stock lines are at or below their configured low-stock threshold.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 stock-alert-table" aria-label="Low stock alerts">
                    <thead class="table-light">
                        <tr>
                            <?php if ($showConcernColumn): ?><th>Concern</th><?php endif; ?>
                            <th>Variant ID</th>
                            <th>Product</th>
                            <th>Location</th>
                            <th class="text-end">Stock</th>
                            <th class="text-end">Threshold</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lowStockAlertProducts as $lowStockProduct): ?>
                            <tr>
                                <?php if ($showConcernColumn): ?>
                                    <td><span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars((string)($lowStockProduct['concern_name'] ?? 'Concern')) ?></span></td>
                                <?php endif; ?>
                                <td class="font-monospace">#<?= (int)$lowStockProduct['variant_id'] ?></td>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars((string)($lowStockProduct['variant_name'] ?? 'Product')) ?></div>
                                    <small class="text-muted">
                                        <?= htmlspecialchars((string)($lowStockProduct['product_code'] ?? '')) ?>
                                        <?= trim((string)($lowStockProduct['size'] ?? '')) !== '' ? ' · Size ' . htmlspecialchars((string)$lowStockProduct['size']) : '' ?>
                                    </small>
                                </td>
                                <td><?= htmlspecialchars(trim((string)($lowStockProduct['location'] ?? '')) ?: 'Main Store') ?></td>
                                <td class="text-end">
                                    <?php
                                        $lowIsFinished = in_array($lowStockProduct['stock_source'] ?? '', ['own', 'purchase'], true);
                                        $lowStockUnit = $lowIsFinished ? 'pcs' : ($lowStockProduct['weight_unit'] ?: 'pcs');
                                    ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                        <?= number_format((float)$lowStockProduct['qty'], 0) ?> <?= htmlspecialchars((string)$lowStockUnit) ?>
                                    </span>
                                </td>
                                <td class="text-end">≤ <?= (int)$lowStockProduct['low_stock_threshold'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Bulk Action Bar -->
<div id="bulkActionBar" class="d-none" style="position:sticky; bottom:0; z-index:1030; background:#fff; border-top:2px solid var(--primary); padding:12px 20px; box-shadow:0 -4px 12px rgba(0,0,0,0.1);">
    <div class="d-flex align-items-center gap-3 flex-wrap">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary fs-6" id="bulkSelectedCount">0</span>
            <span class="text-dark fw-semibold">items selected</span>
        </div>
        <div class="d-flex gap-2 ms-auto flex-wrap">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="bulkClearSelection">
                <i class="bi bi-x-circle me-1"></i>Clear
            </button>
            <?php if ($canEditStock): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#bulkPriceModal">
                <i class="bi bi-currency-rupee me-1"></i>Change Price
            </button>
            <?php endif; ?>
            <?php if ($effectiveCanDelete): ?>
            <button type="button" class="btn btn-outline-danger btn-sm" id="bulkDeleteBtn" data-bs-toggle="modal" data-bs-target="#bulkDeleteModal">
                <i class="bi bi-trash3 me-1"></i>Delete Selected
            </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal: Bulk Price Update -->
<?php if ($canEditStock): ?>
<div class="modal fade" id="bulkPriceModal" tabindex="-1" aria-labelledby="bulkPriceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <form method="post" action="<?= \App\Core\Controller::url('/m/stocks/bulk-update-price') ?>">
                <div class="modal-header bg-light py-3 border-bottom">
                    <h5 class="modal-title fw-bold text-dark" id="bulkPriceModalLabel">
                        <i class="bi bi-currency-rupee me-2 text-primary"></i>Bulk Change Price
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="concern_id" id="bulkPriceConcernId" value="<?= (int)($selectedCid ?? 0) ?>">
                    <div id="bulkPriceVariantInputs"><!-- filled by JS --></div>
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-info-circle me-1"></i> Updating price for <strong id="bulkPriceCount">0</strong> selected product(s).
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="bulkNewPrice">New Selling Price (₹) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">₹</span>
                            <input type="number" class="form-control" id="bulkNewPrice" name="price" step="0.01" min="0" required placeholder="e.g. 350.00">
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold" for="bulkNewMrp">New MRP (₹) <span class="text-muted small">(optional — leave blank to keep current)</span></label>
                        <div class="input-group">
                            <span class="input-group-text">₹</span>
                            <input type="number" class="form-control" id="bulkNewMrp" name="mrp" step="0.01" min="0" placeholder="Leave blank to keep current MRP">
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle me-1"></i>Update Price</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal: Bulk Delete Stock Lines -->
<?php if ($effectiveCanDelete): ?>
<div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-labelledby="bulkDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <form method="post" action="<?= \App\Core\Controller::url('/m/stocks/bulk-delete') ?>" id="bulkDeleteForm">
                <div class="modal-header bg-light py-3 border-bottom">
                    <h5 class="modal-title fw-bold text-danger" id="bulkDeleteModalLabel">
                        <i class="bi bi-trash3 me-2"></i>Bulk Delete Stock Lines
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="items_json" id="bulkDeleteItemsJson" value="">
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        Set live stock balance to zero for <strong id="bulkDeleteCount">0</strong> selected stock line(s)? Their movement history will remain in the stock ledger.
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="bulkDeleteConfirmBtn">
                        <i class="bi bi-trash3 me-1"></i>Delete Selected
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal: View Product & Stock Details -->
<div class="modal fade" id="stockDetailsModal" tabindex="-1" aria-labelledby="stockDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-light py-3 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <div class="stat-icon-box bg-primary bg-opacity-10 text-primary p-2 rounded">
                        <i class="bi bi-card-checklist fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="stockDetailsModalLabel">Product & Stock Details</h5>
                        <small class="text-muted" id="detailModalSubtitle">Product specifications and current stock information</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Top Summary Banner -->
                <div class="p-3 mb-3 bg-light rounded-3 border d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge bg-dark font-monospace fs-6" id="detailSkuBadge">-</span>
                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25" id="detailSourceBadge">Stock Line</span>
                        </div>
                        <h5 class="fw-bold text-dark mb-0" id="detailVariantName">-</h5>
                        <div class="text-muted small mt-1">
                            Location: <strong id="detailLocationText" class="text-dark">-</strong> &bull; Concern: <strong id="detailConcernText" class="text-dark">-</strong>
                        </div>
                    </div>
                    <div class="text-end">
                        <span class="text-secondary small fw-semibold text-uppercase d-block">Current Stock Balance</span>
                        <h3 class="fw-bold text-primary mb-0" id="detailStockQty">-</h3>
                        <small class="text-muted">Total across locations: <span id="detailTotalStockQty" class="fw-semibold text-dark">-</span></small>
                    </div>
                </div>

                <!-- Product QR Code Card -->
                <div class="card border mb-3 shadow-none bg-light bg-opacity-25" id="productQrCard">
                    <div class="card-header bg-white py-2 fw-semibold text-dark d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-qr-code-scan me-2 text-primary fs-5"></i>
                            <span class="fw-bold">Product QR Code & Identification</span>
                        </div>
                        <span class="badge bg-primary bg-opacity-10 text-primary border" id="detailQrBadge">QR Active</span>
                    </div>
                    <div class="card-body p-3">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="p-2 bg-white rounded border shadow-sm d-flex align-items-center justify-content-center" style="min-width: 106px; min-height: 106px;">
                                <div id="detailProductQrBox"></div>
                            </div>
                            <div class="flex-grow-1">
                                <div class="row g-2 small">
                                    <div class="col-sm-6 col-lg-4">
                                        <span class="text-muted d-block">QR Tag / Payload:</span>
                                        <strong id="detailQrTagCode" class="text-primary font-monospace fs-6">-</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Product Specifications Card -->
                <div class="card border mb-3 shadow-none">
                    <div class="card-header bg-white py-2 fw-semibold text-dark d-flex align-items-center">
                        <i class="bi bi-info-circle me-2 text-primary"></i> Product Specifications
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-3 small">
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Category</span>
                                <strong id="detailCategory" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Subcategory</span>
                                <strong id="detailSubcategory" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Item Name</span>
                                <strong id="detailSubSubcategory" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Size</span>
                                <strong id="detailSize" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Color / Shade</span>
                                <strong id="detailColor" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">HSN Code</span>
                                <strong id="detailHsn" class="text-dark font-monospace">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">GST Rate</span>
                                <strong id="detailGstRate" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Unit Weight</span>
                                <strong id="detailWeight" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Purchase Cost</span>
                                <strong id="detailCostPrice" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Selling Price</span>
                                <strong id="detailSellingPrice" class="text-dark text-success">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Selling MRP</span>
                                <strong id="detailMrp" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Created (Month / Year)</span>
                                <strong id="detailCreationMonthYear" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Purchase Date</span>
                                <strong id="detailPurchaseDate" class="text-dark">-</strong>
                            </div>
                            <div class="col-sm-6 col-md-4">
                                <span class="text-muted d-block">Expiry Date</span>
                                <strong id="detailExpiryDate" class="text-dark">-</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border mb-3 shadow-none" id="detailSourceHistoryCard">
                    <div class="card-header bg-white py-2 fw-semibold text-dark d-flex align-items-center">
                        <i class="bi bi-clock-history me-2 text-primary"></i> Purchase Invoice &amp; Production History
                    </div>
                    <div class="card-body p-3" id="detailSourceHistory">
                        <div class="small text-muted">Loading source records...</div>
                    </div>
                </div>

            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Quick Product QR Code Preview & Print -->
<div class="modal fade" id="quickStockQrModal" tabindex="-1" aria-labelledby="quickStockQrModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 480px;">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-light py-2 px-3 border-bottom d-flex align-items-center justify-content-between">
                <h6 class="modal-title fw-bold text-dark mb-0 d-flex align-items-center gap-2" id="quickStockQrModalLabel">
                    <i class="bi bi-qr-code text-primary fs-5"></i> Product QR &amp; Label Preview
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="border rounded-3 bg-light p-3 mb-3 small">
                    <div class="fw-semibold text-dark mb-2" id="quickQrDetailItemName">-</div>
                    <div class="d-flex flex-wrap gap-x-3 gap-y-1 text-muted">
                        <span><strong>Category:</strong> <span id="quickQrDetailCategory">-</span></span>
                        <span><strong>Subcategory:</strong> <span id="quickQrDetailSubcategory">-</span></span>
                    </div>
                    <div class="text-muted mt-1"><strong>Attributes:</strong> <span id="quickQrDetailAttributes">-</span></div>
                </div>
                <div class="stock-quick-label">
                    <div class="label-sticker pa-label-sticker">
                        <div class="pa-label-concern-header" id="quickQrConcern">GRM</div>
                        <div class="pa-label-body">
                            <div class="pa-label-qr-col">
                                <div class="pa-label-qr-frame">
                                    <div class="label-qr-box qr-container" id="quickQrBox"></div>
                                </div>
                                <div class="pa-label-code-text" id="quickQrPayload">-</div>
                            </div>
                            <div class="pa-label-info-col">
                                <div class="pa-label-brand" id="quickQrBrand">GRM</div>
                                <div class="pa-label-product" id="quickQrProduct">Product</div>
                                <div class="pa-label-attrs" id="quickQrAttributes">FREE / STANDARD</div>
                                <div class="pa-label-price-row">
                                    <div class="pa-label-mrp" id="quickQrMrp"></div>
                                    <div class="pa-label-disc" id="quickQrPrice">MRP: ₹0</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <form action="<?= \App\Core\Controller::url('/m/label_generation/generate') ?>" method="POST" target="_blank" id="quickStockQrPrintForm" class="d-flex align-items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '') ?>">
                    <input type="hidden" name="label_type" value="variant">
                    <input type="hidden" name="label_layout" value="product_adding">
                    <input type="hidden" name="item_id" value="0">
                    <input type="hidden" name="variant_id" id="quickQrVariantId" value="">
                    <input type="hidden" name="concern_id" id="quickQrConcernId" value="">
                    <div>
                        <label for="quickQrPrintCount" class="form-label small fw-semibold mb-1">Print count</label>
                        <input type="number" class="form-control form-control-sm" name="qty" id="quickQrPrintCount" min="1" max="5000" value="1" required style="width: 90px;">
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="bi bi-printer-fill me-1"></i> Print Labels
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if ($canEditStock): ?>
<!-- Modal: Edit All Product & Stock Details -->
<div class="modal fade" id="stockEditModal" tabindex="-1" aria-labelledby="stockEditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <form method="post" action="<?= \App\Core\Controller::url('/m/stocks/update-details') ?>">
                <div class="modal-header bg-light py-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <div class="stat-icon-box bg-secondary bg-opacity-10 text-dark p-2 rounded">
                            <i class="bi bi-pencil-square fs-5"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold text-dark mb-0" id="stockEditModalLabel">Edit Product & Stock Details</h5>
                            <small class="text-muted">Only unit weight, stock quantity, HSN code, selling price, and MRP can be changed</small>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="concern_id" id="stockEditConcernId">
                    <input type="hidden" name="variant_id" id="stockEditVariantId">
                    <input type="hidden" name="location" id="stockEditLocation">
                    <input type="hidden" name="purchase_item_id" id="stockEditPurchaseItemId">
                    <input type="hidden" name="edit_source" id="stockEditSource" value="">

                    <div class="alert alert-info py-2 px-3 small mb-3 d-flex align-items-center">
                        <i class="bi bi-info-circle-fill me-2 fs-5"></i>
                        <div>
                            Select the purchase invoice line before editing when multiple invoices are linked. The shared variant details update everywhere; only the selected invoice line's stock values change.
                        </div>
                    </div>

                    <div class="row g-3 mb-3 d-none" id="stockEditInvoiceGroup">
                        <div class="col-12">
                            <label class="form-label fw-semibold small text-muted" for="stockEditPurchaseInvoice">Purchase Invoice / Stock Source *</label>
                            <select class="form-select" id="stockEditPurchaseInvoice" required>
                                <option value="">Loading linked sources...</option>
                            </select>
                            <small class="form-text text-muted">Select a purchase invoice line or production stock source to edit its quantity and pricing.</small>
                        </div>
                    </div>

                    <!-- 1. Product Identity -->
                    <h6 class="fw-bold text-dark mb-3 border-bottom pb-1"><i class="bi bi-tag me-1 text-primary"></i> 1. Product Identification</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-muted" for="stockEditName">Variant / Product Name</label>
                            <input type="text" class="form-control" id="stockEditName" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-muted" for="stockEditCategory">Category</label>
                            <input type="text" class="form-control" id="stockEditCategory" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-muted" for="stockEditSubcategory">Subcategory</label>
                            <input type="text" class="form-control" id="stockEditSubcategory" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-muted" for="stockEditSubSubcategory">Item Name</label>
                            <input type="text" class="form-control" id="stockEditSubSubcategory" readonly>
                        </div>
                    </div>

                    <!-- 2. Specifications & Attributes -->
                    <h6 class="fw-bold text-dark mb-3 border-bottom pb-1"><i class="bi bi-sliders me-1 text-primary"></i> 2. Specifications & Attributes</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditSize">Size</label>
                            <input type="text" class="form-control" id="stockEditSize" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditColor">Color / Shade</label>
                            <input type="text" class="form-control" id="stockEditColor" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditHsn">HSN Code</label>
                            <input type="text" class="form-control font-monospace" id="stockEditHsn" name="hsn_code" placeholder="Search HSN code" maxlength="8" minlength="4" inputmode="numeric" pattern="[0-9]{4}|[0-9]{6}|[0-9]{8}" title="Enter a valid 4-, 6-, or 8-digit HSN code" data-hsn-autocomplete data-hsn-type="HSN" data-hsn-gst-target="#stockEditGstRate" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditGstRate">GST Rate (%)</label>
                            <input type="number" class="form-control" id="stockEditGstRate" name="gst_rate" step="0.01" min="0" max="100" readonly>
                            <small class="form-text text-muted">Auto-filled from the selected HSN.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditWeight">Unit Weight</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="stockEditWeight" name="weight" step="0.001" min="0" max="9999999.999" required placeholder="0.000">
                                <select class="form-select" style="max-width: 100px;" id="stockEditWeightUnit" name="weight_unit">
                                    <option value="kg">kg</option>
                                    <option value="g">g</option>
                                    <option value="pcs">pcs</option>
                                    <option value="m">m</option>
                                    <option value="roll">roll</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditQuantity" id="stockEditQuantityLabel">Live Stock Quantity (pcs) *</label>
                            <input type="number" class="form-control fw-bold text-primary" id="stockEditQuantity" name="qty" min="0" max="9999999999" step="1" required>
                        </div>
                    </div>

                    <!-- 3. Pricing -->
                    <h6 class="fw-bold text-dark mb-3 border-bottom pb-1"><i class="bi bi-cash-stack me-1 text-primary"></i> 3. Pricing</h6>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditCostPrice">Purchase Cost (₹)</label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" class="form-control" id="stockEditCostPrice" name="cost_price" step="0.01" min="0" max="9999999999.99" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditPrice">Selling Price (₹) *</label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" class="form-control" id="stockEditPrice" name="price" step="0.01" min="0" max="9999999999.99" required placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold small text-muted" for="stockEditMrp">Selling MRP (₹)</label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number" class="form-control" id="stockEditMrp" name="mrp" step="0.01" min="0" max="9999999999.99" required placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-12">
                            <div id="stockEditPriceValidation" class="small text-danger" aria-live="polite"></div>
                            <small class="form-text text-muted">Prices must follow: Purchase Cost &lt; Selling Price &lt; MRP.</small>
                        </div>
                    </div>

                    <!-- 4. Purchase & Expiry Dates -->
                    <h6 class="fw-bold text-dark mt-4 mb-3 border-bottom pb-1"><i class="bi bi-calendar-event me-1 text-primary"></i> 4. Purchase &amp; Expiry Dates</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-muted" for="stockEditPurchaseDate">Purchase Date</label>
                            <input type="date" class="form-control bg-light" id="stockEditPurchaseDate" name="purchase_date" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small text-muted" for="stockEditExpiryDate">Expiry Date</label>
                            <input type="date" class="form-control" id="stockEditExpiryDate" name="expiry_date">
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="form-label fw-semibold small text-muted" for="stockEditReason">Reason for Edit *</label>
                        <textarea class="form-control" id="stockEditReason" name="edit_reason" rows="2" maxlength="1000" required placeholder="Explain why these stock details are being changed"></textarea>
                    </div>

                    <div class="card border mt-4 shadow-none">
                        <div class="card-header bg-white py-2 fw-semibold text-dark d-flex align-items-center">
                            <i class="bi bi-clock-history me-2 text-primary"></i> Linked Invoices &amp; Production Records
                            <span class="text-muted fw-normal small ms-2">(read-only)</span>
                        </div>
                        <div class="card-body p-3" id="stockEditSourceHistory">
                            <div class="small text-muted">Select a stock line to load its source records.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="stockEditSubmit"><i class="bi bi-check2-circle me-1"></i> Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Fallback / Backward Compatibility Modal for Quantity Only -->
<div class="modal fade d-none" id="stockQuantityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <input type="hidden" id="stockQuantityVariantName">
            <span id="stockQuantityLocation"></span>
            <input type="hidden" id="stockQuantityConcernId">
            <input type="hidden" id="stockQuantityVariantId">
            <input type="hidden" id="stockQuantityLocationInput">
            <input type="hidden" id="stockQuantityInput">
        </div>
    </div>
</div>
<?php endif; ?>

<script>
window.STOCKS_CONFIG = <?= json_encode([
    'detailsUrl' => \App\Core\Controller::url('/m/stocks/details'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= \App\Core\Controller::assetUrl('/assets/js/stocks.js') ?>"></script>
