<div class="container-fluid px-0">
    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-xs d-flex align-items-center mb-3" role="alert">
            <i class="bi bi-check-circle-fill fs-5 me-2"></i>
            <div><?= htmlspecialchars($flashSuccess) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-xs d-flex align-items-center mb-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
            <div><?= htmlspecialchars($flashError) ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php
    $exportTitle = 'Export Catalog Management (Excel, PDF & CSV)';
    $exportSubtitle = 'Download categories, hierarchy, attributes and HSN master data';
    $exportUrl = \App\Core\Controller::url('/production/catalog-mapping/export');
    $prefix = 'catalog_mapping_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <?php if (\App\Core\Auth::isSuperAdmin() || \App\Core\Auth::can('catalog_mapping', 'export')): ?>
        <div class="d-flex justify-content-end mb-3">
            <div class="dropdown">
                <button class="btn btn-success btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download me-1"></i>Export Catalog
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('excel', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/production/catalog-mapping/export?format=excel')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-excel text-success me-2"></i>Excel</a></li>
                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('pdf', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/production/catalog-mapping/export?format=pdf')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-pdf text-danger me-2"></i>PDF</a></li>
                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="openExportPreview('csv', <?= htmlspecialchars(json_encode(\App\Core\Controller::url('/production/catalog-mapping/export?format=csv')), ENT_QUOTES, 'UTF-8') ?>)"><i class="bi bi-file-earmark-arrow-down text-secondary me-2"></i>CSV</a></li>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($canEditExpiryAlert)): ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-calendar2-week text-warning me-2"></i>Stock Expiry Alerts</h6>
                    <small class="text-muted">Highlight stocked products expiring within this many days; expired products are included, and 0 means expired or expiring today. <?= !empty($isSuperAdmin) ? 'Set per concern or leave on All Concerns for the global default.' : 'Saved separately for your concern.' ?></small>
                </div>
                <form method="post" action="<?= \App\Core\Controller::url('/production/catalog-mapping/update-expiry-alert-days') ?>" class="d-flex flex-wrap align-items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <?php if (!empty($isSuperAdmin)): ?>
                        <div>
                            <label for="expiryAlertConcernId" class="form-label small fw-semibold mb-1">Concern</label>
                            <select name="concern_id" id="expiryAlertConcernId" class="form-select form-select-sm" style="width: 210px;" onchange="const url = new URL(window.location.href); if (this.value && this.value !== '0') { url.searchParams.set('stock_alert_concern_id', this.value); } else { url.searchParams.delete('stock_alert_concern_id'); } window.location.assign(url.toString());">
                                <option value="0" <?= empty($stockAlertConcernId) ? 'selected' : '' ?>>All Concerns (Global Default)</option>
                                <?php foreach ($stockAlertConcerns as $concern): ?>
                                    <option value="<?= (int)$concern['id'] ?>" <?= ((int)$concern['id'] === (int)$stockAlertConcernId ? 'selected' : '') ?>>
                                        <?= htmlspecialchars($concern['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($concern['code'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="expiryAlertDays" class="form-label small fw-semibold mb-1">Warning window</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="expiryAlertDays" name="expiry_alert_days" class="form-control" min="0" max="3650" step="1" value="<?= (int)($expiryAlertDays ?? 30) ?>" required style="width: 100px;">
                            <span class="input-group-text">days</span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>Save</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($canEditLowStockAlert)): ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Low Stock Alerts</h6>
                    <small class="text-muted">Flag stock at or below this quantity. This threshold is saved separately for each concern.</small>
                </div>
                <form method="post" action="<?= \App\Core\Controller::url('/production/catalog-mapping/update-low-stock-alert-threshold') ?>" class="d-flex flex-wrap align-items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <?php if (!empty($isSuperAdmin)): ?>
                        <div>
                            <label for="stockAlertConcernId" class="form-label small fw-semibold mb-1">Concern</label>
                            <select name="concern_id" id="stockAlertConcernId" class="form-select form-select-sm" style="width: 210px;" onchange="const url = new URL(window.location.href); if (this.value && this.value !== '0') { url.searchParams.set('stock_alert_concern_id', this.value); } else { url.searchParams.delete('stock_alert_concern_id'); } window.location.assign(url.toString());">
                                <option value="0" <?= empty($stockAlertConcernId) ? 'selected' : '' ?>>All Concerns (Global Default)</option>
                                <?php foreach ($stockAlertConcerns as $concern): ?>
                                    <option value="<?= (int)$concern['id'] ?>" <?= ((int)$concern['id'] === (int)$stockAlertConcernId ? 'selected' : '') ?>>
                                        <?= htmlspecialchars($concern['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($concern['code'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="lowStockAlertThreshold" class="form-label small fw-semibold mb-1">Alert at or below</label>
                        <div class="input-group input-group-sm">
                            <input type="number" id="lowStockAlertThreshold" name="low_stock_threshold" class="form-control" min="1" max="1000000" step="1" value="<?= (int)$lowStockAlertThreshold ?>" required style="width: 110px;">
                            <span class="input-group-text">units</span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-danger" <?= !empty($isSuperAdmin) && empty($stockAlertConcerns) ? 'disabled' : '' ?>>
                        <i class="bi bi-check2 me-1"></i>Save
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php
        $hierarchyPermissionModule = 'catalog_mapping';
        $hierarchyReturnUrl = '/production/catalog-mapping';
        $hierarchyRoutePrefix = '/production/catalog-mapping';
        require __DIR__ . '/partials/hierarchy_attributes_hsn.php';
    ?>
</div>
