<?php
$isEdit = !empty($request);
$formMode = $formMode ?? 'send';
$isReceiveEdit = $formMode === 'receive';
$formAction = $isReceiveEdit
    ? '/production/stock-requests/update-received'
    : ($isEdit ? '/production/stock-requests/update' : '/production/stock-requests/store');
$returnTab = $isReceiveEdit ? 'receive' : 'send';
$formTitle = $isReceiveEdit ? 'Edit Incoming Stock Requisition' : ($isEdit ? 'Edit Stock Requisition' : 'New Stock Requisition');
$formSubtitle = $isReceiveEdit
    ? 'Edit request notes, priority, expected date, and requested items before dispatch.'
    : ($isEdit ? 'Update this pending requisition before any stock is dispatched.' : 'Initiate internal stock requisition across central warehouse, retail shops, or production units.');
$requestItemsJson = json_encode(
    array_values($requestItems ?? []),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?: '[]';
$selectedDestinationId = (int)($request['destination_concern_id'] ?? ($concerns[0]['id'] ?? 0));
$requestDate = substr((string)($request['expected_date'] ?? date('Y-m-d', strtotime('+3 days'))), 0, 10);
$locationTypeLabels = ['WAREHOUSE' => 'Warehouse', 'PRODUCTION_UNIT' => 'Production Unit', 'SHOP' => 'Retail Shop'];
?>
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark"><i class="bi bi-file-earmark-plus text-primary me-2"></i><?= htmlspecialchars($formTitle) ?></h4>
            <p class="text-secondary small mb-0"><?= htmlspecialchars($formSubtitle) ?></p>
        </div>
        <a href="<?= \App\Core\Controller::url('/production/stock-requests?tab=' . $returnTab) ?>" class="btn btn-outline-secondary shadow-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Requisitions
        </a>
    </div>

    <form method="POST" action="<?= \App\Core\Controller::url($formAction) ?>" id="stockRequestForm" class="needs-validation">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
        <input type="hidden" name="items" id="itemsJson" value="[]">
        <?php if ($isEdit): ?>
            <input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
        <?php endif; ?>

        <div class="row g-4">
            <!-- Left Config Card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white py-3 border-bottom">
                        <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-geo-alt me-2 text-primary"></i>Requisition Logistics</h6>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <?php if ($isReceiveEdit): ?>
                                <label class="form-label small fw-bold text-muted text-uppercase">Source Concern</label>
                                <div class="form-control form-control-sm bg-light mb-2"><?= htmlspecialchars($request['source_concern_name'] ?? 'Source concern') ?></div>
                                <label class="form-label small fw-bold text-muted text-uppercase">Destination Concern</label>
                                <div class="form-control form-control-sm bg-light"><?= htmlspecialchars($request['destination_concern_name'] ?? 'Destination concern') ?></div>
                            <?php else: ?>
                                <label class="form-label small fw-bold text-muted text-uppercase">Destination Concern</label>
                                <select name="destination_concern_id" class="form-select form-select-sm" required>
                                    <option value="">-- Select Destination Concern --</option>
                                    <?php foreach ($concerns as $concern): ?>
                                        <option value="<?= (int)$concern['id'] ?>" <?= (int)$concern['id'] === $selectedDestinationId ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($concern['name']) ?> (<?= htmlspecialchars($concern['code']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>

                        <?php if ($isReceiveEdit): ?>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted text-uppercase">Source Location (From)</label>
                                <div class="form-control form-control-sm bg-light">
                                    <?= htmlspecialchars($locationTypeLabels[strtoupper((string)$request['from_location_type'])] ?? (string)$request['from_location_type']) ?>
                                    #<?= (int)$request['from_location_id'] ?>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted text-uppercase">Destination Location (To)</label>
                                <div class="form-control form-control-sm bg-light">
                                    <?= htmlspecialchars($locationTypeLabels[strtoupper((string)$request['to_location_type'])] ?? (string)$request['to_location_type']) ?>
                                    #<?= (int)$request['to_location_id'] ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted text-uppercase">Source Location (From)</label>
                                <div class="row g-2">
                                    <div class="col-7">
                                        <select name="from_location_type" id="fromLocationType" class="form-select form-select-sm" required>
                                            <?php foreach ($locationTypeLabels as $type => $label): ?>
                                                <option value="<?= $type ?>" <?= strtoupper((string)($request['from_location_type'] ?? 'WAREHOUSE')) === $type ? 'selected' : '' ?>><?= $label ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-5">
                                        <input type="number" name="from_location_id" id="fromLocationId" class="form-control form-control-sm" value="<?= (int)($request['from_location_id'] ?? 1) ?>" min="1" required>
                                    </div>
                                </div>
                                <small class="text-muted d-block mt-1">Stock will be debited from this location.</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold text-muted text-uppercase">Destination Location (To)</label>
                                <div class="row g-2">
                                    <div class="col-7">
                                        <select name="to_location_type" id="toLocationType" class="form-select form-select-sm" required>
                                            <?php foreach (['SHOP' => 'Retail Shop', 'WAREHOUSE' => 'Warehouse', 'PRODUCTION_UNIT' => 'Production Unit'] as $type => $label): ?>
                                                <option value="<?= $type ?>" <?= strtoupper((string)($request['to_location_type'] ?? 'SHOP')) === $type ? 'selected' : '' ?>><?= $label ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-5">
                                        <input type="number" name="to_location_id" id="toLocationId" class="form-control form-control-sm" value="<?= (int)($request['to_location_id'] ?? 1) ?>" min="1" required>
                                    </div>
                                </div>
                                <small class="text-muted d-block mt-1">Stock will be credited here upon receipt.</small>
                            </div>
                        <?php endif; ?>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted text-uppercase">Priority</label>
                                <select name="priority" class="form-select form-select-sm">
                                    <?php foreach (['NORMAL' => 'Normal', 'HIGH' => 'High Priority', 'URGENT' => 'Urgent (Express)'] as $priority => $label): ?>
                                        <option value="<?= $priority ?>" <?= strtoupper((string)($request['priority'] ?? 'NORMAL')) === $priority ? 'selected' : '' ?>><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold text-muted text-uppercase">Expected Date</label>
                                <input type="date" name="expected_date" class="form-control form-control-sm" value="<?= htmlspecialchars($requestDate) ?>" required>
                            </div>
                        </div>

                        <div class="mb-0">
                            <label class="form-label small fw-bold text-muted text-uppercase">Requisition Notes</label>
                            <textarea name="notes" rows="3" class="form-control form-control-sm" placeholder="Store replenishment, festive demand, custom order..."><?= htmlspecialchars((string)($request['notes'] ?? '')) ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-3 bg-light p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="small fw-bold text-muted text-uppercase">Total Requested Units:</span>
                        <span class="fs-4 fw-bold text-primary" id="totalRequestedUnits">0.00</span>
                    </div>
                </div>
            </div>

            <!-- Right Line Items Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm rounded-3 mb-4">
                    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-boxes me-2 text-primary"></i>Requisition Line Items</h6>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addRequestRow()">
                            <i class="bi bi-plus-lg me-1"></i> Add Garment Variant
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="tableRequestItems">
                            <thead class="table-light small text-uppercase">
                                <tr>
                                    <th style="width: 60%;">Variant Style *</th>
                                    <th style="width: 25%;">Requested Quantity *</th>
                                    <th style="width: 15%;" class="text-end">Remove</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyRequestItems">
                                <!-- Populated dynamically -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="<?= \App\Core\Controller::url('/production/stock-requests?tab=' . $returnTab) ?>" class="btn btn-light border px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary px-5 fw-bold shadow-sm" id="btnSubmitRequisition">
                        <i class="bi bi-send me-1"></i> <?= $isEdit ? 'Save Changes' : 'Submit Requisition' ?>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Variant Options Template for JS -->
<template id="variantOptionsTemplate">
    <option value="">-- Choose Garment Variant --</option>
    <?php foreach ($variants as $v): ?>
        <option value="<?= $v['id'] ?>" data-sku="<?= htmlspecialchars($v['product_code']) ?>">
            <?= htmlspecialchars($v['name']) ?> (<?= htmlspecialchars($v['product_code']) ?> - <?= htmlspecialchars($v['size'] ?? 'Standard') ?>)
        </option>
    <?php endforeach; ?>
</template>

<script>
const variantOptionsHtml = document.getElementById('variantOptionsTemplate').innerHTML;
const initialRequestItems = <?= $requestItemsJson ?>;

function addRequestRow(variantId = '', qty = 10) {
    const tbody = document.getElementById('tbodyRequestItems');
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td>
            <select class="form-select form-select-sm req-variant-select" required onchange="recalculateTotals()">
                ${variantOptionsHtml}
            </select>
        </td>
        <td>
            <input type="number" step="1" min="1" class="form-control form-control-sm req-qty" value="${qty}" required oninput="recalculateTotals()">
        </td>
        <td class="text-end">
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove(); recalculateTotals();">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;
    tbody.appendChild(tr);

    if (variantId) {
        tr.querySelector('.req-variant-select').value = variantId;
    }
    recalculateTotals();
}

function recalculateTotals() {
    let totQty = 0;
    const items = [];
    document.querySelectorAll('#tbodyRequestItems tr').forEach(tr => {
        const vId = tr.querySelector('.req-variant-select').value;
        const q = parseFloat(tr.querySelector('.req-qty').value) || 0;
        if (vId && q > 0) {
            items.push({ variant_id: vId, requested_qty: q });
            totQty += q;
        }
    });

    document.getElementById('itemsJson').value = JSON.stringify(items);
    document.getElementById('totalRequestedUnits').textContent = totQty.toFixed(2);
}

document.addEventListener('DOMContentLoaded', () => {
    if (initialRequestItems.length) {
        initialRequestItems.forEach(item => addRequestRow(item.variant_id, item.requested_qty));
    } else {
        addRequestRow();
    }
});
</script>
