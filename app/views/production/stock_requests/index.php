<?php
// app/views/production/stock_requests/index.php - Send & Receive Stock Requisitions
$activeTab = $activeTab ?? 'receive';
$receivedCount = count($receivedRequests ?? []);
$sentCount = count($sentRequests ?? []);
$concernStocksJson = json_encode($concernStocksMap ?? []);
$sourceStocksJson  = json_encode($sourceStocksMap ?? []);
$sourceCid         = (int)($sourceCid ?? 0);
$editRequest       = $editRequest ?? null;
$editRequestItems  = $editRequestItems ?? [];
$isEditingIndent   = is_array($editRequest);
$modalDestinationId = $isEditingIndent ? (int)($editRequest['destination_concern_id'] ?? 0) : 5;
$editRequestItemsJson = json_encode(
    $editRequestItems,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
$canViewRequest   = $canViewRequest ?? \App\Core\Auth::can('request', 'view');
$canCreateRequest = $canCreateRequest ?? \App\Core\Auth::can('request', 'add');
$canEditRequest   = $canEditRequest ?? \App\Core\Auth::can('request', 'edit');
$canDeleteRequest = $canDeleteRequest ?? \App\Core\Auth::can('request', 'delete');
?>
<div class="container-fluid px-0">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-dark">
                <i class="bi bi-arrow-left-right text-primary me-2"></i>Stock Requisitions & Transfer
            </h4>
            <p class="text-secondary small mb-0">
                Inter-concern and warehouse-to-store requisitions. Track outgoing indents and receive incoming dispatches.
            </p>
        </div>
        <?php if ($canCreateRequest): ?>
            <button type="button" class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalIndentStock">
                <i class="bi bi-plus-lg me-1"></i> New Indent
            </button>
        <?php endif; ?>
    </div>

    <!-- Navigation Pills: Send and Receive Methods -->
    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-body p-2">
            <ul class="nav nav-pills nav-fill gap-2" id="stockRequestPills" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?= $activeTab === 'receive' ? 'active' : '' ?> fw-semibold py-2" 
                       id="pills-receive-tab" 
                       href="<?= \App\Core\Controller::url('/production/stock-requests?tab=receive' . (!empty($search) ? '&search=' . urlencode($search) : '')) ?>">
                        <i class="bi bi-inbox-fill me-2"></i> Receive Section
                        <span class="badge rounded-pill <?= $activeTab === 'receive' ? 'bg-white text-primary' : 'bg-light text-dark border' ?> ms-2"><?= $receivedCount ?></span>
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?= $activeTab === 'send' ? 'active' : '' ?> fw-semibold py-2" 
                       id="pills-send-tab" 
                       href="<?= \App\Core\Controller::url('/production/stock-requests?tab=send' . (!empty($search) ? '&search=' . urlencode($search) : '')) ?>">
                        <i class="bi bi-send-fill me-2"></i> Send Section
                        <span class="badge rounded-pill <?= $activeTab === 'send' ? 'bg-white text-primary' : 'bg-light text-dark border' ?> ms-2"><?= $sentCount ?></span>
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Export Toolbar Card -->
    <?php
    $exportTitle = 'Export Stock Requisitions & Transfers (Excel, PDF, CSV)';
    $exportSubtitle = 'Download inter-concern indent requisitions, dispatch challans, received stock & transit audits';
    $exportUrl = \App\Core\Controller::url('/production/stock-requests/export');
    $currentModule = 'request';
    $prefix = 'req_exp';
    include dirname(dirname(__DIR__)) . '/partials/export_card.php';
    ?>

    <!-- Filters & Search Toolbar -->
    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-body p-3">
            <form method="GET" action="<?= \App\Core\Controller::url('/production/stock-requests') ?>" class="row g-2 align-items-center">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
                <div class="col-12 col-md-4">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" class="form-control border-start-0" placeholder="Search Request #, Notes, Challan..." value="<?= htmlspecialchars($search ?? '') ?>">
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">-- All Statuses --</option>
                        <option value="PENDING" <?= ($status ?? '') === 'PENDING' ? 'selected' : '' ?>>Pending Approval</option>
                        <option value="REPLIED" <?= ($status ?? '') === 'REPLIED' ? 'selected' : '' ?>>Replied</option>
                        <option value="APPROVED" <?= ($status ?? '') === 'APPROVED' ? 'selected' : '' ?>>Approved</option>
                        <option value="DISPATCHED" <?= ($status ?? '') === 'DISPATCHED' ? 'selected' : '' ?>>Dispatched (In-Transit)</option>
                        <option value="IN_TRANSIT" <?= ($status ?? '') === 'IN_TRANSIT' ? 'selected' : '' ?>>In-Transit</option>
                        <option value="RECEIVED" <?= ($status ?? '') === 'RECEIVED' ? 'selected' : '' ?>>Received & Fulfilled</option>
                        <option value="SHORTAGE" <?= ($status ?? '') === 'SHORTAGE' ? 'selected' : '' ?>>Received with Shortage</option>
                        <option value="REJECTED" <?= ($status ?? '') === 'REJECTED' ? 'selected' : '' ?>>Rejected</option>
                        <option value="CANCELLED" <?= ($status ?? '') === 'CANCELLED' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($fromDate ?? '') ?>">
                </div>
                <div class="col-6 col-md-3 d-flex gap-1">
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($toDate ?? '') ?>">
                    <button type="submit" class="btn btn-sm btn-primary px-3" title="Filter"><i class="bi bi-funnel"></i></button>
                    <?php if (!empty($search) || !empty($status) || !empty($fromDate) || !empty($toDate)): ?>
                        <a href="<?= \App\Core\Controller::url('/production/stock-requests?tab=' . $activeTab) ?>" class="btn btn-sm btn-light border" title="Clear Filters"><i class="bi bi-x-lg"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <?php if ($activeTab === 'receive'): ?>
        <!-- ========================================== -->
        <!-- RECEIVE SECTION (IMAGE 1)                  -->
        <!-- ========================================== -->
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <i class="bi bi-inbox text-primary fs-5 me-2"></i>
                    <h6 class="mb-0 fw-bold text-dark">Stock Requisitions List</h6>
                </div>
                <span class="badge bg-light text-secondary border px-2 py-1"><?= count($receivedRequests) ?> records</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-custom">
                    <thead class="table-light">
                        <tr class="text-uppercase small text-secondary">
                            <th style="min-width: 130px;">REQUEST #</th>
                            <th style="min-width: 180px;">SOURCE &rarr; DESTINATION</th>
                            <th style="min-width: 240px;">ITEMS &amp; QTY</th>
                            <th style="min-width: 220px;">NOTES &amp; REPLIES</th>
                            <th style="min-width: 130px;">REQUESTED BY</th>
                            <th style="min-width: 100px;" class="text-center">STATUS</th>
                            <th style="min-width: 160px;" class="text-end">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($receivedRequests)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <div class="my-4">
                                        <i class="bi bi-shop text-muted" style="font-size: 3.5rem; opacity: 0.4;"></i>
                                        <h5 class="fw-bold text-secondary mt-3 mb-1">No Shop Requests Found</h5>
                                        <p class="text-muted small mb-0">No store stock requisitions match the selected criteria.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($receivedRequests as $req): 
                                $reqItems = $req['items'] ?? [];
                                $reqReplies = array_slice($req['replies'] ?? [], 0, 1);
                                $requestStatus = strtoupper((string)($req['status'] ?? 'PENDING'));
                                $hasReplied = !empty($reqReplies) || $requestStatus === 'REPLIED';
                                $displayStatus = ($hasReplied && $requestStatus === 'PENDING') ? 'REPLIED' : $requestStatus;
                                $badgeClass = match ($displayStatus) {
                                    'RECEIVED', 'REPLIED' => 'bg-success',
                                    'DISPATCHED', 'IN_TRANSIT' => 'bg-info text-dark',
                                    'SHORTAGE'   => 'bg-warning text-dark',
                                    'APPROVED'   => 'bg-primary',
                                    'REJECTED'   => 'bg-secondary',
                                    'CANCELLED'  => 'bg-danger',
                                    default      => 'bg-dark'
                                };
                            ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold font-monospace text-primary"><?= htmlspecialchars($req['request_no']) ?></div>
                                        <small class="d-block text-muted"><?= htmlspecialchars($req['priority'] ?? 'NORMAL') ?></small>
                                    </td>
                                    <td>
                                        <div class="small">
                                            <span class="text-muted">Source:</span>
                                            <span class="fw-semibold text-dark"><?= htmlspecialchars($req['source_concern_name'] ?? 'Central Warehouse') ?></span>
                                        </div>
                                        <div class="small mt-1">
                                            <span class="text-muted">Destination:</span>
                                            <span class="fw-semibold text-dark"><?= htmlspecialchars($req['destination_concern_name'] ?? 'Destination') ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (empty($reqItems)): ?>
                                            <span class="text-muted small">—</span>
                                        <?php else: ?>
                                            <div class="d-flex flex-column gap-1">
                                                <?php foreach ($reqItems as $it): ?>
                                                    <div class="small border-bottom pb-1">
                                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($it['variant_name']) ?></span>
                                                        <?php if (!empty($it['size'])): ?>
                                                            <span class="text-muted">(<?= htmlspecialchars($it['size']) ?>)</span>
                                                        <?php endif; ?>
                                                        <div class="d-flex gap-2 mt-0.5">
                                                            <span class="badge bg-light text-dark border">Avail: <?= number_format((float)($it['live_source_available'] ?? 0), 2) ?></span>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="small text-dark">
                                            <span class="text-muted fw-semibold">Note:</span>
                                            <?= trim((string)($req['notes'] ?? '')) !== '' ? nl2br(htmlspecialchars($req['notes'])) : '<span class="text-muted">—</span>' ?>
                                        </div>
                                        <?php if (!empty($reqReplies)): ?>
                                            <div class="mt-1 pt-1 border-top d-flex flex-column gap-1">
                                                <?php foreach ($reqReplies as $rep): ?>
                                                    <div class="small bg-light rounded px-2 py-1 border">
                                                        <span class="badge bg-primary me-1" style="font-size: 0.65rem;">REPLY</span>
                                                        <span class="text-dark"><?= nl2br(htmlspecialchars($rep['notes'])) ?></span>
                                                        <div class="text-muted" style="font-size: 0.7rem;">
                                                            <?= htmlspecialchars($rep['actor_name'] ?? 'Staff') ?> &bull; <?= date('d M Y, h:i A', strtotime($rep['created_at'])) ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($req['creator_name'] ?? 'Master Super Admin') ?></div>
                                        <small class="text-muted"><?= date('d M Y', strtotime($req['created_at'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeClass ?> px-2 py-1"><?= htmlspecialchars($displayStatus) ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php
                                            $recvStatus = strtoupper((string)($req['status'] ?? 'PENDING'));
                                            $isSourceOwner = empty($selectedCid) || (int)($req['source_concern_id'] ?: ($req['concern_id'] ?? 0)) === (int)$selectedCid;
                                            $canEditRecvRow = $canEditRequest
                                                && $isSourceOwner
                                                && !in_array($recvStatus, ['DISPATCHED', 'IN_TRANSIT', 'RECEIVED', 'SHORTAGE'], true)
                                                && (float)($req['dispatched_qty'] ?? 0) <= 0
                                                && (float)($req['in_transit_qty'] ?? 0) <= 0;
                                            $canCancelRecvRow = $canDeleteRequest
                                                && $isSourceOwner
                                                && !in_array($recvStatus, ['RECEIVED', 'SHORTAGE', 'CANCELLED', 'REJECTED'], true);
                                            $canDeleteClosedRecvRow = $canDeleteRequest
                                                && $isSourceOwner
                                                && in_array($recvStatus, ['CANCELLED', 'REJECTED'], true)
                                                && (float)($req['in_transit_qty'] ?? 0) <= 0;
                                        ?>
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <?php if ($canViewRequest): ?>
                                                <a href="<?= \App\Core\Controller::url('/production/stock-requests/view/' . (int)$req['id'] . '?section=receive') ?>"
                                                   class="btn btn-sm btn-outline-secondary fw-semibold" title="View requisition">
                                                    <i class="bi bi-eye me-1"></i> View
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($canEditRecvRow): ?>
                                                <a href="<?= \App\Core\Controller::url('/production/stock-requests/edit/' . (int)$req['id']) ?>"
                                                   class="btn btn-sm btn-outline-primary fw-semibold" title="Edit requisition">
                                                    <i class="bi bi-pencil me-1"></i> Edit
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($hasReplied): ?>
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1">
                                                    <i class="bi bi-check2-circle me-1"></i> Replied
                                                </span>
                                            <?php elseif ($canEditRequest && !in_array($req['status'], ['CANCELLED', 'REJECTED'], true)): ?>
                                                <button type="button" class="btn btn-sm btn-outline-primary fw-semibold"
                                                        onclick="openReplyModal(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['request_no'], ENT_QUOTES) ?>')"
                                                        title="Reply / Add Staff Notes">
                                                    <i class="bi bi-reply me-1"></i> Reply
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($canCancelRecvRow): ?>
                                                <form method="POST" action="<?= \App\Core\Controller::url('/production/stock-requests/cancel') ?>"
                                                      onsubmit="return confirm('Delete this requisition? It will be marked cancelled, and any in-transit stock will be returned to the source.');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
                                                    <input type="hidden" name="cancel_reason" value="Deleted from Receive Section">
                                                    <input type="hidden" name="redirect_tab" value="receive">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold" title="Cancel requisition">
                                                        <i class="bi bi-trash me-1"></i> Cancel
                                                    </button>
                                                </form>
                                            <?php elseif ($canDeleteClosedRecvRow): ?>
                                                <form method="POST" action="<?= \App\Core\Controller::url('/production/stock-requests/delete') ?>"
                                                      onsubmit="return confirm('Permanently delete this cancelled or rejected requisition? This cannot be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
                                                    <input type="hidden" name="redirect_tab" value="receive">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold" title="Permanently delete requisition">
                                                        <i class="bi bi-trash me-1"></i> Delete
                                                    </button>
                                                </form>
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

    <?php else: ?>
        <!-- ========================================== -->
        <!-- SEND SECTION                               -->
        <!-- ========================================== -->
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <i class="bi bi-send text-primary fs-5 me-2"></i>
                    <h6 class="mb-0 fw-bold text-dark">Sent Stock Requisitions List</h6>
                </div>
                <div class="d-flex gap-2 align-items-center">
                    <span class="badge bg-light text-secondary border px-2 py-1"><?= count($sentRequests) ?> records</span>
                    <?php if ($canCreateRequest): ?>
                    <button type="button" class="btn btn-sm btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#modalIndentStock">
                        <i class="bi bi-plus-lg me-1"></i> New Indent
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-custom">
                    <thead class="table-light">
                        <tr class="text-uppercase small text-secondary">
                            <th style="min-width: 130px;">REQUEST #</th>
                            <th style="min-width: 170px;">DESTINATION CONCERN</th>
                            <th style="min-width: 240px;">ITEMS &amp; QTY</th>
                            <th style="min-width: 220px;">NOTES &amp; REPLIES</th>
                            <th style="min-width: 130px;">REQUESTED BY</th>
                            <th style="min-width: 100px;" class="text-center">STATUS</th>
                            <th style="min-width: 190px;" class="text-end">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sentRequests)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-5">
                                    <div class="my-4">
                                        <i class="bi bi-send text-muted" style="font-size: 3.5rem; opacity: 0.4;"></i>
                                        <h5 class="fw-bold text-secondary mt-3 mb-1">No Sent Requisitions Found</h5>
                                        <p class="text-muted small mb-3">No stock requisitions have been sent from this concern yet.</p>
                                        <?php if (\App\Core\Auth::can('request', 'add')): ?>
                                        <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalIndentStock">
                                            <i class="bi bi-plus-lg me-1"></i> Indent Stock Now
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($sentRequests as $req):
                                $reqItems = $req['items'] ?? [];
                                $reqReplies = array_slice($req['replies'] ?? [], 0, 1);
                                $requestStatus = strtoupper((string)($req['status'] ?? 'PENDING'));
                                $canEditRow = $canEditRequest
                                    && !in_array($requestStatus, ['DISPATCHED', 'IN_TRANSIT', 'RECEIVED', 'SHORTAGE'], true)
                                    && (float)($req['dispatched_qty'] ?? 0) <= 0
                                    && (float)($req['in_transit_qty'] ?? 0) <= 0;
                                $isEditLocked = $canEditRequest && !$canEditRow;
                                $canCancelRow = $canDeleteRequest
                                    && !in_array($requestStatus, ['RECEIVED', 'SHORTAGE', 'CANCELLED', 'REJECTED'], true);
                                $canDeleteClosedRow = $canDeleteRequest
                                    && in_array($requestStatus, ['CANCELLED', 'REJECTED'], true)
                                    && (float)($req['in_transit_qty'] ?? 0) <= 0;
                                $requestBadgeClass = match ($requestStatus) {
                                    'RECEIVED' => 'bg-success',
                                    'DISPATCHED', 'IN_TRANSIT' => 'bg-info text-dark',
                                    'SHORTAGE' => 'bg-warning text-dark',
                                    'APPROVED', 'REPLIED' => 'bg-primary',
                                    'CANCELLED', 'REJECTED' => 'bg-secondary',
                                    default => 'bg-dark'
                                };
                            ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold font-monospace text-primary"><?= htmlspecialchars($req['request_no']) ?></div>
                                        <small class="d-block text-muted"><?= htmlspecialchars($req['priority'] ?? 'NORMAL') ?></small>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($req['destination_concern_name'] ?? 'Main Retail Store') ?></div>
                                    </td>
                                    <td>
                                        <?php if (empty($reqItems)): ?>
                                            <span class="text-muted small">—</span>
                                        <?php else: ?>
                                            <div class="d-flex flex-column gap-1">
                                                <?php foreach ($reqItems as $it): ?>
                                                    <div class="small border-bottom pb-1">
                                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($it['variant_name']) ?></span>
                                                        <?php if (!empty($it['size'])): ?>
                                                            <span class="text-muted">(<?= htmlspecialchars($it['size']) ?>)</span>
                                                        <?php endif; ?>
                                                        <div class="d-flex gap-2 mt-0.5">
                                                            <span class="badge bg-light text-dark border">Avail: <?= number_format((float)($it['live_source_available'] ?? 0), 2) ?></span>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="small text-dark">
                                            <span class="text-muted fw-semibold">Note:</span>
                                            <?= trim((string)($req['notes'] ?? '')) !== '' ? nl2br(htmlspecialchars($req['notes'])) : '<span class="text-muted">—</span>' ?>
                                        </div>
                                        <?php if (!empty($reqReplies)): ?>
                                            <div class="mt-1 pt-1 border-top d-flex flex-column gap-1">
                                                <?php foreach ($reqReplies as $rep): ?>
                                                    <div class="small bg-light rounded px-2 py-1 border">
                                                        <span class="badge bg-primary me-1" style="font-size: 0.65rem;">REPLY</span>
                                                        <span class="text-dark"><?= nl2br(htmlspecialchars($rep['notes'])) ?></span>
                                                        <div class="text-muted" style="font-size: 0.7rem;">
                                                            <?= htmlspecialchars($rep['actor_name'] ?? 'Staff') ?> &bull; <?= date('d M Y, h:i A', strtotime($rep['created_at'])) ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= htmlspecialchars($req['creator_name'] ?? 'Master Super Admin') ?></div>
                                        <small class="text-muted"><?= date('d M Y', strtotime($req['created_at'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $requestBadgeClass ?> px-2 py-1"><?= htmlspecialchars($requestStatus) ?></span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <?php if ($canViewRequest): ?>
                                                <a href="<?= \App\Core\Controller::url('/production/stock-requests/view/' . (int)$req['id'] . '?section=send') ?>"
                                                   class="btn btn-sm btn-outline-secondary fw-semibold" title="View requisition">
                                                    <i class="bi bi-eye me-1"></i> View
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($canEditRow): ?>
                                                <a href="<?= \App\Core\Controller::url('/production/stock-requests/edit/' . (int)$req['id']) ?>"
                                                   class="btn btn-sm btn-outline-primary fw-semibold" title="Edit requisition">
                                                    <i class="bi bi-pencil me-1"></i> Edit
                                                </a>
                                            <?php elseif ($isEditLocked): ?>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Locked: stock already dispatched or received">
                                                    <i class="bi bi-pencil me-1"></i> Edit
                                                </button>
                                            <?php endif; ?>
                                            <?php if ($canCancelRow): ?>
                                                <form method="POST" action="<?= \App\Core\Controller::url('/production/stock-requests/cancel') ?>"
                                                      onsubmit="return confirm('Delete this requisition? It will be marked cancelled, and any in-transit stock will be returned to the source.');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
                                                    <input type="hidden" name="cancel_reason" value="Deleted from Send Section">
                                                    <input type="hidden" name="redirect_tab" value="send">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold" title="Cancel / delete requisition">
                                                        <i class="bi bi-trash me-1"></i> Cancel
                                                    </button>
                                                </form>
                                            <?php elseif ($canDeleteClosedRow): ?>
                                                <form method="POST" action="<?= \App\Core\Controller::url('/production/stock-requests/delete') ?>"
                                                      onsubmit="return confirm('Permanently delete this cancelled or rejected requisition? This cannot be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                                                    <input type="hidden" name="id" value="<?= (int)$req['id'] ?>">
                                                    <input type="hidden" name="redirect_tab" value="send">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold" title="Permanently delete requisition">
                                                        <i class="bi bi-trash me-1"></i> Delete
                                                    </button>
                                                </form>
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
</div>

<?php if (\App\Core\Auth::can('request', 'add') || ($isEditingIndent && \App\Core\Auth::can('request', 'edit'))): ?>
<!-- ======================================================= -->
<!-- INDENT STOCK MODAL (IMAGE 2)                            -->
<!-- ======================================================= -->
<div class="modal fade" id="modalIndentStock" tabindex="-1" aria-labelledby="modalIndentStockLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST" action="<?= \App\Core\Controller::url($isEditingIndent ? '/production/stock-requests/update' : '/production/stock-requests/store') ?>" id="formIndentStock">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                <?php if ($isEditingIndent): ?>
                    <input type="hidden" name="request_id" value="<?= (int)$editRequest['id'] ?>">
                <?php endif; ?>

                <div class="modal-header border-0 pb-0 pt-4 px-4 d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="modal-title fw-bold text-dark d-flex align-items-center" id="modalIndentStockLabel">
                            <i class="bi bi-box-arrow-in-down-right text-primary me-2 fs-4"></i>
                            <span><?= $isEditingIndent ? 'Edit Requisition for ' : 'Indent Stock from ' ?><span id="indentTargetConcernName" class="text-primary"><?= $isEditingIndent ? htmlspecialchars($editRequest['destination_concern_name'] ?? 'Selected Concern') : 'Central Warehouse' ?></span></span>
                        </h5>
                        <p class="text-secondary small mb-0 mt-1"><?= $isEditingIndent ? 'Update the destination, requested quantities, and notes for this pending requisition.' : 'Select items and enter the quantity you wish to request from the central warehouse.' ?></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body px-4 pt-3 pb-2">
                    <!-- 1. Destination Concern Selection Option -->
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-uppercase text-secondary">
                            Destination Concern <span class="text-danger">*</span>
                        </label>
                        <select name="destination_concern_id" id="modalDestConcern" class="form-select form-select-md fw-semibold" required onchange="handleDestinationConcernChange(this)">
                            <?php foreach ($concerns as $con): ?>
                                <option value="<?= $con['id'] ?>" <?= (int)$con['id'] === $modalDestinationId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Stock availability below will dynamically show stock present in this concern.</small>
                    </div>

                    <!-- 2. Scan / Search Item & Stocks Popup -->
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-uppercase text-secondary">Scan or Select Item to Indent</label>
                        <div class="d-flex align-items-stretch" style="border: 1.5px solid var(--primary); border-radius: 12px; overflow: hidden; background: #ffffff;">
                            <div style="background: var(--primary); color: #ffffff; width: 46px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0;">
                                <i class="bi bi-qr-code-scan"></i>
                            </div>
                            <input type="text" id="indentScanInput" list="indentCatalogDatalist" class="form-control border-0 shadow-none px-3 text-dark" placeholder="Point QR scanner or type Product Code / name" autocomplete="off">
                            <datalist id="indentCatalogDatalist">
                                <?php foreach ($variants as $v): ?>
                                    <option value="<?= htmlspecialchars((string)($v['full_code'] ?: $v['product_code'])) ?>"><?= htmlspecialchars($v['name']) ?> (<?= htmlspecialchars($v['size'] ?? '-') ?> · <?= (int)$v['current_stock'] ?> pcs)</option>
                                <?php endforeach; ?>
                            </datalist>
                            <button type="button" id="btnAddIndentScan" class="btn text-white px-3 fw-bold d-flex align-items-center gap-1" style="background: var(--primary); border-radius: 0; border: none; white-space: nowrap;" onclick="processIndentScan()">
                                <i class="bi bi-arrow-right-circle"></i> Add
                            </button>
                            <button type="button" id="btnOpenIndentStocksModal" class="btn btn-light text-primary border-start px-3 fw-bold d-flex align-items-center gap-1" style="border-radius: 0; white-space: nowrap;" onclick="openIndentStocksModal()">
                                <i class="bi bi-box-seam"></i> Stocks
                            </button>
                        </div>
                        <div id="indentScanFeedback" class="small mt-1 text-muted"></div>
                    </div>

                    <!-- 3. Selected Items Table with Concern Stock -->
                    <div class="table-responsive border rounded-3 mb-3 bg-white">
                        <table class="table align-middle mb-0" id="indentItemsTable">
                            <thead class="table-light">
                                <tr class="text-uppercase small text-secondary">
                                    <th style="width: 60%;">ITEM</th>
                                    <th style="width: 30%;" class="text-center">AVAILABLE STOCK (Source)</th>
                                    <th style="width: 10%;" class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody id="indentItemsTableBody">
                                <!-- Selected items are added here -->
                            </tbody>
                        </table>
                        <div id="noIndentItemsNotice" class="text-center py-4 text-muted small">
                            <i class="bi bi-box-seam me-1"></i> No items selected yet. Choose a variant from above to add.
                        </div>
                    </div>

                    <!-- 4. Notes / Purpose -->
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-uppercase text-secondary">Notes / Purpose</label>
                        <input type="text" name="notes" class="form-control" placeholder="e.g. Weekend retail replenishment" value="<?= $isEditingIndent ? htmlspecialchars((string)($editRequest['notes'] ?? '')) : '' ?>">
                    </div>
                </div>

                <div class="modal-footer border-0 px-4 pb-4 pt-2 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-secondary px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold shadow-sm" id="btnSubmitIndent">
                        <i class="bi <?= $isEditingIndent ? 'bi-check2' : 'bi-send' ?> me-1"></i> <?= $isEditingIndent ? 'Save Changes' : 'Submit Request' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Popup Modal: Available Stocks Selection with Filters for Indent -->
<div class="modal fade" id="modalIndentAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2.5 px-4" style="background: var(--primary);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i> Select Available Stock
                    <span class="badge bg-white text-primary ms-2" id="indentAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterCategory" list="indentFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterSubcategory" list="indentFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterSubSubcategory" list="indentFilterSubSubcategoryList" class="form-control form-control-sm" placeholder="Item Name..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterSubSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterProduct" list="indentFilterProductList" class="form-control form-control-sm" placeholder="Product name..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterAttribute" list="indentFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="indentFilterPrice" list="indentFilterPriceList" class="form-control form-control-sm" placeholder="Price..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearIndentStockFilters()" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="indentFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="indentAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="indentStockSelectAll" onchange="toggleAllVisibleIndentStocks(this.checked)" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="indentAvailableStockTbody">
                                <?php foreach ($variants as $iv):
                                    $ivPriceNum = (float)($iv['price'] ?? 0);
                                    $ivPriceStr = rtrim(rtrim(number_format($ivPriceNum, 2, '.', ''), '0'), '.');
                                    $ivCatParts = array_filter([
                                        trim((string)($iv['category_name'] ?? '')),
                                        trim((string)($iv['subcategory_name'] ?? '')),
                                        trim((string)($iv['sub_subcategory_name'] ?? '')),
                                    ]);
                                ?>
                                    <tr class="indent-stock-row"
                                        data-variant-id="<?= (int)$iv['id'] ?>"
                                        data-sku="<?= htmlspecialchars((string)($iv['product_code'] ?? '')) ?>"
                                        data-full-code="<?= htmlspecialchars((string)($iv['full_code'] ?? '')) ?>"
                                        data-name="<?= htmlspecialchars((string)($iv['name'] ?? '')) ?>"
                                        data-size="<?= htmlspecialchars((string)($iv['size'] ?? 'Free')) ?>"
                                        data-category="<?= htmlspecialchars((string)($iv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string)($iv['subcategory_name'] ?? '')) ?>"
                                        data-subsubcategory="<?= htmlspecialchars((string)($iv['sub_subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string)($iv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($ivPriceStr) ?>"
                                        data-stock="<?= (int)($iv['current_stock'] ?? 0) ?>"
                                        style="cursor: pointer;"
                                        onclick="if(event.target.tagName !== 'INPUT') { const cb = this.querySelector('.indent-stock-row-check'); if(cb) { cb.checked = !cb.checked; onIndentStockCheckboxChange(cb); } }">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input indent-stock-row-check m-0" value="<?= (int)$iv['id'] ?>" onchange="onIndentStockCheckboxChange(this)" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars((string)($iv['name'] ?? '')) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars((string)($iv['full_code'] ?? '')) ?></div>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars(!empty($ivCatParts) ? implode(' / ', $ivCatParts) : '—') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)(($iv['attributes_text'] ?? '') !== '' ? $iv['attributes_text'] : ($iv['size'] ?? 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap fw-semibold"><?= $ivPriceNum > 0 ? ('₹' . htmlspecialchars($ivPriceStr)) : '—' ?></td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= (int)($iv['current_stock'] ?? 0) ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="indentAvailableEmptyRow" style="display: none;">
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
<?php endif; ?>

<!-- ======================================================= -->
<!-- STAFF REPLY / NOTES MODAL                               -->
<!-- ======================================================= -->
<?php if ($canEditRequest): ?>
<div class="modal fade" id="modalReplyRequest" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST" action="<?= \App\Core\Controller::url('/production/stock-requests/reply') ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                <input type="hidden" name="request_id" id="replyRequestId" value="">
                <input type="hidden" name="redirect_tab" value="receive">

                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center">
                        <i class="bi bi-reply text-primary me-2 fs-4"></i>
                        Staff Reply / Notes &mdash; <span class="font-monospace text-primary ms-1" id="replyReqNoText">-</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <label class="form-label fw-bold small text-uppercase text-secondary">Reply / Notes <span class="text-danger">*</span></label>
                    <textarea name="reply_notes" id="replyNotesInput" rows="3" class="form-control" placeholder="Enter staff reply or notes..." required></textarea>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-2 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4 fw-semibold">
                        <i class="bi bi-send me-1"></i> Save Reply
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Popup Modal: Available Stocks Selection with Filters for Indent -->
<div class="modal fade" id="modalIndentAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2.5 px-4" style="background: var(--primary);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i> Select Available Stock
                    <span class="badge bg-white text-primary ms-2" id="indentAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterCategory" list="indentFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterSubcategory" list="indentFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterSubSubcategory" list="indentFilterSubSubcategoryList" class="form-control form-control-sm" placeholder="Item Name..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterSubSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterProduct" list="indentFilterProductList" class="form-control form-control-sm" placeholder="Product name..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterAttribute" list="indentFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="indentFilterPrice" list="indentFilterPriceList" class="form-control form-control-sm" placeholder="Price..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearIndentStockFilters()" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="indentFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="indentAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="indentStockSelectAll" onchange="toggleAllVisibleIndentStocks(this.checked)" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="indentAvailableStockTbody">
                                <?php foreach ($variants as $iv):
                                    $ivPriceNum = (float)($iv['price'] ?? 0);
                                    $ivPriceStr = rtrim(rtrim(number_format($ivPriceNum, 2, '.', ''), '0'), '.');
                                    $ivCatParts = array_filter([
                                        trim((string)($iv['category_name'] ?? '')),
                                        trim((string)($iv['subcategory_name'] ?? '')),
                                        trim((string)($iv['sub_subcategory_name'] ?? '')),
                                    ]);
                                ?>
                                    <tr class="indent-stock-row"
                                        data-variant-id="<?= (int)$iv['id'] ?>"
                                        data-sku="<?= htmlspecialchars((string)($iv['product_code'] ?? '')) ?>"
                                        data-full-code="<?= htmlspecialchars((string)($iv['full_code'] ?? '')) ?>"
                                        data-name="<?= htmlspecialchars((string)($iv['name'] ?? '')) ?>"
                                        data-size="<?= htmlspecialchars((string)($iv['size'] ?? 'Free')) ?>"
                                        data-category="<?= htmlspecialchars((string)($iv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string)($iv['subcategory_name'] ?? '')) ?>"
                                        data-subsubcategory="<?= htmlspecialchars((string)($iv['sub_subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string)($iv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($ivPriceStr) ?>"
                                        data-stock="<?= (int)($iv['current_stock'] ?? 0) ?>"
                                        style="cursor: pointer;"
                                        onclick="if(event.target.tagName !== 'INPUT') { const cb = this.querySelector('.indent-stock-row-check'); if(cb) { cb.checked = !cb.checked; onIndentStockCheckboxChange(cb); } }">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input indent-stock-row-check m-0" value="<?= (int)$iv['id'] ?>" onchange="onIndentStockCheckboxChange(this)" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars((string)($iv['name'] ?? '')) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars((string)($iv['full_code'] ?? '')) ?></div>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars(!empty($ivCatParts) ? implode(' / ', $ivCatParts) : '—') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)(($iv['attributes_text'] ?? '') !== '' ? $iv['attributes_text'] : ($iv['size'] ?? 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap fw-semibold"><?= $ivPriceNum > 0 ? ('₹' . htmlspecialchars($ivPriceStr)) : '—' ?></td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= (int)($iv['current_stock'] ?? 0) ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="indentAvailableEmptyRow" style="display: none;">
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
<?php endif; ?>

<!-- ======================================================= -->
<!-- QUICK RECEIVE MODAL                                     -->
<!-- ======================================================= -->
<?php if (\App\Core\Auth::can('request', 'edit')): ?>
<div class="modal fade" id="modalQuickReceive" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <form method="POST" action="<?= \App\Core\Controller::url('/production/stock-requests/receive') ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
                <input type="hidden" name="request_id" id="receiveRequestId" value="">

                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="modal-title fw-bold text-dark d-flex align-items-center">
                        <i class="bi bi-box-arrow-in-down text-success me-2 fs-4"></i>
                        Confirm Stock Receipt
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <p class="text-secondary small mb-3">
                        Confirming receipt moves goods from <strong>IN_TRANSIT</strong> directly into this retail store's <strong>AVAILABLE</strong> stock.
                    </p>
                    <div class="bg-light p-3 rounded-3 mb-3 border">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted small">Request No:</span>
                            <span class="fw-bold font-monospace" id="receiveReqNoText">-</span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted small">In-Transit Qty:</span>
                            <span class="fw-bold text-primary" id="receiveTransitQtyText">0.00</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-uppercase text-secondary">Verified Received Qty</label>
                        <input type="number" name="received_qty_total" id="receiveVerifiedQtyInput" class="form-control form-control-lg fw-bold text-success" step="0.01" min="0" required>
                        <small class="text-muted">Any difference from in-transit qty will be recorded as shortage.</small>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-1">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success px-4 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Confirm & Accept Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Popup Modal: Available Stocks Selection with Filters for Indent -->
<div class="modal fade" id="modalIndentAvailableStocks" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header text-white py-2.5 px-4" style="background: var(--primary);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-box-seam me-2"></i> Select Available Stock
                    <span class="badge bg-white text-primary ms-2" id="indentAvailableMatchCount">0 items</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterCategory" list="indentFilterCategoryList" class="form-control form-control-sm" placeholder="Category..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterCategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterSubcategory" list="indentFilterSubcategoryList" class="form-control form-control-sm" placeholder="Subcategory..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterSubSubcategory" list="indentFilterSubSubcategoryList" class="form-control form-control-sm" placeholder="Item Name..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterSubSubcategoryList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterProduct" list="indentFilterProductList" class="form-control form-control-sm" placeholder="Product name..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterProductList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <input type="text" id="indentFilterAttribute" list="indentFilterAttributeList" class="form-control form-control-sm" placeholder="Attribute..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                        <datalist id="indentFilterAttributeList"></datalist>
                    </div>
                    <div class="col-6 col-md-2">
                        <div class="input-group input-group-sm">
                            <input type="text" id="indentFilterPrice" list="indentFilterPriceList" class="form-control form-control-sm" placeholder="Price..." oninput="filterIndentAvailableStocks()" onchange="filterIndentAvailableStocks()" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearIndentStockFilters()" title="Clear stock filters">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <datalist id="indentFilterPriceList"></datalist>
                    </div>
                </div>
                <div class="card border rounded-3 overflow-hidden bg-white">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" id="indentAvailableStockTable" style="font-size: 0.82rem;">
                            <thead class="bg-light text-muted text-uppercase sticky-top" style="font-size: 0.7rem;">
                                <tr>
                                    <th class="ps-3" style="width: 36px;">
                                        <input type="checkbox" class="form-check-input m-0" id="indentStockSelectAll" onchange="toggleAllVisibleIndentStocks(this.checked)" title="Select all visible items" style="cursor: pointer;">
                                    </th>
                                    <th>Product / Code</th>
                                    <th>Category</th>
                                    <th>Attribute / Size</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end pe-3">Available</th>
                                </tr>
                            </thead>
                            <tbody id="indentAvailableStockTbody">
                                <?php foreach ($variants as $iv):
                                    $ivPriceNum = (float)($iv['price'] ?? 0);
                                    $ivPriceStr = rtrim(rtrim(number_format($ivPriceNum, 2, '.', ''), '0'), '.');
                                    $ivCatParts = array_filter([
                                        trim((string)($iv['category_name'] ?? '')),
                                        trim((string)($iv['subcategory_name'] ?? '')),
                                        trim((string)($iv['sub_subcategory_name'] ?? '')),
                                    ]);
                                ?>
                                    <tr class="indent-stock-row"
                                        data-variant-id="<?= (int)$iv['id'] ?>"
                                        data-sku="<?= htmlspecialchars((string)($iv['product_code'] ?? '')) ?>"
                                        data-full-code="<?= htmlspecialchars((string)($iv['full_code'] ?? '')) ?>"
                                        data-name="<?= htmlspecialchars((string)($iv['name'] ?? '')) ?>"
                                        data-size="<?= htmlspecialchars((string)($iv['size'] ?? 'Free')) ?>"
                                        data-category="<?= htmlspecialchars((string)($iv['category_name'] ?? '')) ?>"
                                        data-subcategory="<?= htmlspecialchars((string)($iv['subcategory_name'] ?? '')) ?>"
                                        data-subsubcategory="<?= htmlspecialchars((string)($iv['sub_subcategory_name'] ?? '')) ?>"
                                        data-attributes="<?= htmlspecialchars((string)($iv['attributes_text'] ?? '')) ?>"
                                        data-price="<?= htmlspecialchars($ivPriceStr) ?>"
                                        data-stock="<?= (int)($iv['current_stock'] ?? 0) ?>"
                                        style="cursor: pointer;"
                                        onclick="if(event.target.tagName !== 'INPUT') { const cb = this.querySelector('.indent-stock-row-check'); if(cb) { cb.checked = !cb.checked; onIndentStockCheckboxChange(cb); } }">
                                        <td class="ps-3">
                                            <input type="checkbox" class="form-check-input indent-stock-row-check m-0" value="<?= (int)$iv['id'] ?>" onchange="onIndentStockCheckboxChange(this)" style="cursor: pointer;">
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark"><?= htmlspecialchars((string)($iv['name'] ?? '')) ?></div>
                                            <div class="text-muted font-monospace" style="font-size: 0.72rem;"><?= htmlspecialchars((string)($iv['full_code'] ?? '')) ?></div>
                                        </td>
                                        <td class="text-secondary"><?= htmlspecialchars(!empty($ivCatParts) ? implode(' / ', $ivCatParts) : '—') ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border"><?= htmlspecialchars((string)(($iv['attributes_text'] ?? '') !== '' ? $iv['attributes_text'] : ($iv['size'] ?? 'Free'))) ?></span>
                                        </td>
                                        <td class="text-end text-nowrap fw-semibold"><?= $ivPriceNum > 0 ? ('₹' . htmlspecialchars($ivPriceStr)) : '—' ?></td>
                                        <td class="text-end pe-3 text-nowrap">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle"><?= (int)($iv['current_stock'] ?? 0) ?> pcs</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr id="indentAvailableEmptyRow" style="display: none;">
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
<?php endif; ?>

<script>
// Precomputed concern stocks map: { concernId: { variantId: qty } }
const concernStocksMap = <?= $concernStocksJson ?>;
// Source (current) concern stock map: { variantId: qty }
const sourceStocksMap  = <?= $sourceStocksJson ?>;
const initialIndentItems = <?= $editRequestItemsJson ?: '[]' ?>;

// Get available stock for a given variant from the SOURCE concern
function getSourceStock(variantId) {
    variantId = parseInt(variantId, 10);
    if (sourceStocksMap && sourceStocksMap[variantId] !== undefined) {
        return parseFloat(sourceStocksMap[variantId]) || 0;
    }
    const regItem = Array.isArray(indentVariantsRegistry)
        ? indentVariantsRegistry.find(v => parseInt(v.id, 10) === variantId)
        : null;
    if (regItem && regItem.current_stock !== undefined) {
        return parseFloat(regItem.current_stock) || 0;
    }
    return 0;
}

// Get available stock for a given concern & variant (kept for other uses)
function getConcernStock(concernId, variantId) {
    concernId = parseInt(concernId);
    variantId = parseInt(variantId);
    if (concernStocksMap[concernId] && concernStocksMap[concernId][variantId] !== undefined) {
        return parseFloat(concernStocksMap[concernId][variantId]);
    }
    return 0.00;
}

// Handle Destination Concern Change
function handleDestinationConcernChange(select) {
    const concernId = select.value;
    const selectedOption = select.options[select.selectedIndex];
    const concernName = selectedOption ? selectedOption.text.split('(')[0].trim() : 'Central Warehouse';
    
    // Update modal title
    const titleSpan = document.getElementById('indentTargetConcernName');
    if (titleSpan) {
        titleSpan.textContent = concernName;
    }
}

const indentVariantsRegistry = <?= json_encode(array_values($variants ?? []), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function openIndentStocksModal() {
    filterIndentAvailableStocks();
    const stocksEl = document.getElementById('modalIndentAvailableStocks');
    if (stocksEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(stocksEl).show();
    }
}

document.getElementById('modalIndentAvailableStocks')?.addEventListener('hidden.bs.modal', function() {
    const indentEl = document.getElementById('modalNewIndent');
    if (indentEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(indentEl).show();
    }
});

function processIndentScan() {
    const input = document.getElementById('indentScanInput');
    const feedback = document.getElementById('indentScanFeedback');
    if (!input) return;
    const raw = (input.value || '').trim();
    if (!raw) return;
    const q = raw.toLowerCase();
    const match = indentVariantsRegistry.find(v =>
        String(v.id) === q ||
        String(v.product_code || '').toLowerCase() === q ||
        String(v.full_code || '').toLowerCase() === q
    ) || indentVariantsRegistry.find(v =>
        String(v.name || '').toLowerCase().includes(q)
    );
    if (!match) {
        if (feedback) feedback.innerHTML = `<span class="text-danger"><i class="bi bi-x-circle me-1"></i> No available stock item matched '${escapeHtml(raw)}'.</span>`;
        return;
    }
    addIndentItemRow(match.id, match.name, match.full_code || match.product_code, match.size || '');
    syncIndentAvailableStockCheckboxes();
    if (feedback) feedback.innerHTML = `<span class="text-success"><i class="bi bi-check-circle me-1"></i> Added: ${escapeHtml(match.name)} (${escapeHtml(match.full_code || match.product_code)}).</span>`;
    input.value = '';
    input.focus();
}

document.getElementById('indentScanInput')?.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        processIndentScan();
    }
});

function populateIndentFilterDatalist(listId, values) {
    const dl = document.getElementById(listId);
    if (!dl) return;
    dl.innerHTML = '';
    Array.from(new Set(values.filter(v => String(v || '').trim() !== '')))
        .sort((a, b) => String(a).localeCompare(String(b), undefined, { numeric: true }))
        .forEach(val => {
            const opt = document.createElement('option');
            opt.value = val;
            dl.appendChild(opt);
        });
}

function clearIndentStockFilters() {
    ['indentFilterCategory', 'indentFilterSubcategory', 'indentFilterSubSubcategory', 'indentFilterProduct', 'indentFilterAttribute', 'indentFilterPrice'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    filterIndentAvailableStocks();
}

function syncIndentAvailableStockCheckboxes() {
    const tbody = document.getElementById('indentItemsTableBody');
    const rows = Array.from(document.querySelectorAll('#indentAvailableStockTbody tr.indent-stock-row'));
    let visibleCount = 0;
    let checkedVisibleCount = 0;
    rows.forEach(row => {
        const vid = String(row.dataset.variantId || '');
        const cb = row.querySelector('.indent-stock-row-check');
        if (!cb) return;
        cb.checked = Boolean(tbody && tbody.querySelector(`tr[data-variant-id="${vid}"]`));
        if (row.style.display !== 'none') {
            visibleCount++;
            if (cb.checked) checkedVisibleCount++;
        }
    });
    const selectAll = document.getElementById('indentStockSelectAll');
    if (selectAll) {
        selectAll.checked = visibleCount > 0 && checkedVisibleCount === visibleCount;
        selectAll.indeterminate = checkedVisibleCount > 0 && checkedVisibleCount < visibleCount;
    }
}

function filterIndentAvailableStocks() {
    const rows = Array.from(document.querySelectorAll('#indentAvailableStockTbody tr.indent-stock-row'));
    const qCat = (document.getElementById('indentFilterCategory')?.value || '').trim().toLowerCase();
    const qSub = (document.getElementById('indentFilterSubcategory')?.value || '').trim().toLowerCase();
    const qSsub = (document.getElementById('indentFilterSubSubcategory')?.value || '').trim().toLowerCase();
    const qProd = (document.getElementById('indentFilterProduct')?.value || '').trim().toLowerCase();
    const qAttr = (document.getElementById('indentFilterAttribute')?.value || '').trim().toLowerCase();
    const qPrice = (document.getElementById('indentFilterPrice')?.value || '').trim().toLowerCase();

    const cats = [], subs = [], ssubs = [], prods = [], attrs = [], prices = [];
    let visibleCount = 0;

    rows.forEach(row => {
        const oCat = row.dataset.category || '';
        const oSub = row.dataset.subcategory || '';
        const oSsub = row.dataset.subsubcategory || '';
        const oName = row.dataset.name || '';
        const oSku = row.dataset.sku || '';
        const oFullCode = row.dataset.fullCode || '';
        const oAttr = row.dataset.attributes || '';
        const oSize = row.dataset.size || '';
        const oPrice = row.dataset.price || '';

        if (oCat) cats.push(oCat);
        if (oSub && (!qCat || oCat.toLowerCase().includes(qCat))) subs.push(oSub);
        if (oSsub && (!qCat || oCat.toLowerCase().includes(qCat)) && (!qSub || oSub.toLowerCase().includes(qSub))) ssubs.push(oSsub);
        if (oName) prods.push(oName);
        if (oAttr) {
            oAttr.split(',').forEach(part => { const t = part.trim(); if (t) attrs.push(t); });
        } else if (oSize) {
            attrs.push(oSize);
        }
        if (oPrice) prices.push(oPrice);

        const isVisible = (!qCat || oCat.toLowerCase().includes(qCat))
            && (!qSub || oSub.toLowerCase().includes(qSub))
            && (!qSsub || oSsub.toLowerCase().includes(qSsub))
            && (!qProd || oName.toLowerCase().includes(qProd) || oSku.toLowerCase().includes(qProd) || oFullCode.toLowerCase().includes(qProd))
            && (!qAttr || oAttr.toLowerCase().includes(qAttr) || oSize.toLowerCase().includes(qAttr))
            && (!qPrice || oPrice.toLowerCase().includes(qPrice));
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount++;
    });

    populateIndentFilterDatalist('indentFilterCategoryList', cats);
    populateIndentFilterDatalist('indentFilterSubcategoryList', subs);
    populateIndentFilterDatalist('indentFilterSubSubcategoryList', ssubs);
    populateIndentFilterDatalist('indentFilterProductList', prods);
    populateIndentFilterDatalist('indentFilterAttributeList', attrs);
    populateIndentFilterDatalist('indentFilterPriceList', prices);

    const badge = document.getElementById('indentAvailableMatchCount');
    if (badge) badge.textContent = `${visibleCount} ${visibleCount === 1 ? 'item' : 'items'}`;
    const emptyRow = document.getElementById('indentAvailableEmptyRow');
    if (emptyRow) emptyRow.style.display = visibleCount === 0 ? '' : 'none';
    syncIndentAvailableStockCheckboxes();
}

function onIndentStockCheckboxChange(cb) {
    const row = cb.closest('tr.indent-stock-row');
    if (!row) return;
    const vid = row.dataset.variantId || '';
    if (cb.checked) {
        addIndentItemRow(vid, row.dataset.name || '', row.dataset.fullCode || row.dataset.sku || '', row.dataset.size || '');
    } else {
        const tbody = document.getElementById('indentItemsTableBody');
        const target = tbody?.querySelector(`tr[data-variant-id="${vid}"]`);
        if (target) target.remove();
        const notice = document.getElementById('noIndentItemsNotice');
        if (notice && tbody) {
            notice.style.display = tbody.children.length === 0 ? 'block' : 'none';
        }
    }
    syncIndentAvailableStockCheckboxes();
}

function toggleAllVisibleIndentStocks(checked) {
    document.querySelectorAll('#indentAvailableStockTbody tr.indent-stock-row').forEach(row => {
        if (row.style.display === 'none') return;
        const cb = row.querySelector('.indent-stock-row-check');
        if (!cb) return;
        cb.checked = checked;
        onIndentStockCheckboxChange(cb);
    });
}

// Handle Variant Selection from Dropdown
function handleVariantPicked(select) {
    const variantId = select.value;
    if (!variantId) return;

    const opt = select.options[select.selectedIndex];
    const name = opt.getAttribute('data-name');
    const sku = opt.getAttribute('data-sku');
    const size = opt.getAttribute('data-size') || '';

    addIndentItemRow(variantId, name, sku, size);
    select.value = '';
}

// Add row to Indent Items Table
function addIndentItemRow(variantId, name, sku, size, defaultQty = 10) {
    const tbody = document.getElementById('indentItemsTableBody');
    const notice = document.getElementById('noIndentItemsNotice');

    // Check if variant already exists in table
    const existingRow = tbody.querySelector(`tr[data-variant-id="${variantId}"]`);
    if (existingRow) {
        return;
    }

    const stock = getSourceStock(variantId);
    const stockBadgeClass = stock > 0 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle';

    const row = document.createElement('tr');
    row.setAttribute('data-variant-id', variantId);
    const quantity = Number(defaultQty);
    const safeQuantity = Number.isFinite(quantity) && quantity > 0 ? quantity : 10;
    row.innerHTML = `
        <td>
            <div class="fw-bold text-dark text-uppercase">${escapeHtml(name)}</div>
            ${size ? `<small class="text-muted">${escapeHtml(size)}</small>` : ''}
            <input type="hidden" name="items[${variantId}][variant_id]" value="${variantId}">
            <input type="hidden" name="items[${variantId}][requested_qty]" value="${safeQuantity}">
        </td>
        <td class="text-center">
            <span class="badge ${stockBadgeClass} px-2 py-1 source-stock-badge" data-variant-id="${variantId}">
                ${stock.toFixed(2)} pcs
            </span>
        </td>
        <td class="text-end">
            <button type="button" class="btn btn-sm btn-link text-danger p-0 border-0" onclick="removeIndentRow(this)" title="Delete Row">
                <i class="bi bi-trash fs-5"></i>
            </button>
        </td>
    `;
    tbody.appendChild(row);
    if (notice) notice.style.display = 'none';
}

// Remove item row
function removeIndentRow(btn) {
    const row = btn.closest('tr');
    if (row) {
        row.remove();
    }
    const tbody = document.getElementById('indentItemsTableBody');
    const notice = document.getElementById('noIndentItemsNotice');
    if (tbody && tbody.children.length === 0 && notice) {
        notice.style.display = 'block';
    }
    syncIndentAvailableStockCheckboxes();
}

// Staff Reply modal handler
function openReplyModal(id, reqNo) {
    document.getElementById('replyRequestId').value = id;
    document.getElementById('replyReqNoText').textContent = reqNo;
    document.getElementById('replyNotesInput').value = '';
    new bootstrap.Modal(document.getElementById('modalReplyRequest')).show();
}

// Quick Receive handler
function openQuickReceive(id, reqNo, transitQty) {
    document.getElementById('receiveRequestId').value = id;
    document.getElementById('receiveReqNoText').textContent = reqNo;
    document.getElementById('receiveTransitQtyText').textContent = parseFloat(transitQty).toFixed(2);
    document.getElementById('receiveVerifiedQtyInput').value = parseFloat(transitQty);
    new bootstrap.Modal(document.getElementById('modalQuickReceive')).show();
}

// Utility: HTML escape
function escapeHtml(str) {
    return (str || '').replace(/[&<>"']/g, function(m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const destSelect = document.getElementById('modalDestConcern');
    if (destSelect) {
        handleDestinationConcernChange(destSelect);
    }

    initialIndentItems.forEach(function(item) {
        addIndentItemRow(
            String(item.variant_id),
            item.variant_name,
            item.product_code,
            item.size || '',
            item.requested_qty
        );
    });

    <?php if ($isEditingIndent): ?>
    const indentModal = document.getElementById('modalIndentStock');
    if (indentModal) {
        new bootstrap.Modal(indentModal).show();
    }
    <?php endif; ?>
});
</script>
