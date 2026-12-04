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

    <?php if (!empty($isSuperAdmin)): ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark"><i class="bi bi-calendar2-week text-warning me-2"></i>Stock Expiry Alerts</h6>
                    <small class="text-muted">This global value applies to every concern. Highlight stocked products expiring within this many days; expired products are included, and 0 means expired or expiring today.</small>
                </div>
                <form method="post" action="<?= \App\Core\Controller::url('/production/catalog-mapping/update-expiry-alert-days') ?>" class="d-flex align-items-end gap-2">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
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

    <?php
        $hierarchyPermissionModule = 'catalog_mapping';
        $hierarchyReturnUrl = '/production/catalog-mapping';
        $hierarchyRoutePrefix = '/production/catalog-mapping';
        require __DIR__ . '/partials/hierarchy_attributes_hsn.php';
    ?>
</div>
