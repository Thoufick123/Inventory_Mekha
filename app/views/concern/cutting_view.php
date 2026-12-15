<?php
/**
 * View: Production Cutting Batch Details
 * Location: inventory_mekha/app/views/concern/cutting_view.php
 */
?>
<div class="container-fluid px-3 py-2">
    <style>
        .cut-view-table {
            font-size: 0.78rem;
            font-variant-numeric: tabular-nums;
        }
        .cut-view-table > :not(caption) > * > * {
            padding: 0.25rem 0.45rem;
            vertical-align: middle;
            line-height: 1.25;
        }
        .cut-view-table thead th {
            font-size: 0.68rem;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: #64748b;
            white-space: nowrap;
            padding-top: 0.34rem;
            padding-bottom: 0.34rem;
        }
        .cut-view-table .badge {
            font-size: 0.67rem;
            padding: 0.22em 0.45em;
        }
        .cut-metric-label {
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #64748b;
            font-weight: 600;
            display: block;
            margin-bottom: 1px;
        }
        .cut-output-table th,
        .cut-output-table td:not([colspan]) {
            white-space: nowrap;
        }
    </style>

    <!-- BREADCRUMBS -->
    <nav aria-label="breadcrumb" class="mb-2">
        <ol class="breadcrumb mb-0 small">
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/dashboard') ?>" class="text-decoration-none text-muted">Home</a></li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/catalog') ?>" class="text-decoration-none text-muted">Production</a></li>
            <li class="breadcrumb-item"><a href="<?= \App\Core\Controller::url('/production/cutting') ?>" class="text-decoration-none text-muted">Cutting</a></li>
            <li class="breadcrumb-item active text-dark fw-semibold" aria-current="page"><?= htmlspecialchars($batch['batch_no'] ?: $batch['log_no']) ?></li>
        </ol>
    </nav>

    <!-- HEADER BAR -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                <span class="badge bg-primary font-monospace px-2 py-1">
                    <?= htmlspecialchars($batch['batch_no'] ?: $batch['log_no']) ?>
                </span>
                <h5 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($batch['cutting_name']) ?></h5>
                <span class="text-secondary small">
                    &bull; Program: <strong><?= htmlspecialchars($batch['program_no'] ?? '-') ?></strong> <?= !empty($batch['program_name']) ? '(' . htmlspecialchars($batch['program_name']) . ')' : '' ?>
                </span>
                <?php if (!empty($batchCatalogs)): ?>
                    <?php foreach ($batchCatalogs as $bc): ?>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                            <i class="bi bi-tag-fill me-1"></i><?= !empty($bc['style_code']) ? '[' . htmlspecialchars($bc['style_code']) . '] ' : '' ?><?= htmlspecialchars($bc['name']) ?>
                        </span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="<?= \App\Core\Controller::url('/production/cutting') ?>" class="btn btn-sm btn-light border shadow-sm fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Back to Batches
            </a>
            <?php 
                $availScrap = max(0.00, (float)$batch['wastage_qty'] - (float)$batch['sold_wastage_qty']);
                if ($availScrap > 0.01 && \App\Core\Auth::can('cutting_wastage', 'add')): 
            ?>
                <a href="<?= \App\Core\Controller::url('/production/cutting?tab=wastage') ?>" class="btn btn-sm btn-outline-danger shadow-sm fw-semibold">
                    <i class="bi bi-recycle me-1"></i> Sell Scrap (<?= number_format($availScrap, 2) ?> kg avail)
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- COMPACT ANALYTICS SUMMARY TABLE -->
    <div class="card border-0 shadow-sm rounded-3 mb-3">
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0 text-center cut-view-table">
                <tbody>
                    <tr>
                        <td>
                            <span class="cut-metric-label">Fabric Rate</span>
                            <span class="fw-bold text-dark">₹<?= number_format($batch['fabric_rate_per_kg'], 2) ?> / kg</span>
                        </td>
                        <td>
                            <span class="cut-metric-label">Wastage Cost</span>
                            <span class="fw-bold text-danger font-monospace">₹<?= number_format($batch['wastage_cost'], 2) ?></span>
                        </td>
                        <td>
                            <span class="cut-metric-label">Wastage %</span>
                            <span class="fw-bold text-warning"><?= number_format($batch['wastage_percent'], 1) ?>%</span>
                        </td>
                        <td>
                            <span class="cut-metric-label">Used Fabric Weight</span>
                            <span class="fw-bold text-primary"><?= number_format($batch['used_weight'], 2) ?> kg</span>
                        </td>
                        <td>
                            <span class="cut-metric-label">Total Cut Output</span>
                            <span class="fw-bold text-success"><?= number_format($batch['cut_pieces']) ?> pcs</span>
                        </td>
                        <td>
                            <span class="cut-metric-label">Fabric Cost / Pc</span>
                            <span class="fw-bold text-info font-monospace">₹<?= number_format($batch['fabric_cost_per_piece'], 2) ?></span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <!-- LEFT: BATCH DETAILS & WASTAGE BREAKDOWN -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 mb-3">
                <div class="card-header bg-white border-bottom py-2 px-3">
                    <h6 class="mb-0 fw-bold text-dark small text-uppercase" style="letter-spacing: 0.03em;"><i class="bi bi-info-circle text-primary me-1"></i> Batch Overview</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0 cut-view-table">
                        <tr>
                            <td class="text-muted fw-semibold" style="width: 42%;">Cutting Name</td>
                            <td class="fw-bold text-dark"><?= htmlspecialchars($batch['cutting_name']) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Batch Number</td>
                            <td class="fw-bold font-monospace text-primary"><?= htmlspecialchars($batch['batch_no'] ?: $batch['log_no']) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Cutting Master</td>
                            <td class="fw-semibold text-dark"><?= htmlspecialchars($batch['master_name'] ?: 'Not Assigned') ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Catalog</td>
                            <td>
                                <?php if (!empty($batchCatalogs)): ?>
                                    <div class="d-flex flex-column gap-1">
                                        <?php foreach ($batchCatalogs as $bc): ?>
                                            <div>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                                                    <?= !empty($bc['style_code']) ? '[' . htmlspecialchars($bc['style_code']) . '] ' : '' ?><?= htmlspecialchars($bc['name']) ?>
                                                </span>
                                                <?php if (!empty($bc['hierarchy'])): ?>
                                                    <span class="text-muted ms-1" style="font-size: 0.71rem;"><?= htmlspecialchars($bc['hierarchy']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Total Roll Weight</td>
                            <td class="fw-bold text-dark"><?= number_format($batch['total_roll_weight'], 2) ?> kg</td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Total Roll Value</td>
                            <td class="fw-bold font-monospace text-success">₹<?= number_format($batch['total_roll_price'], 2) ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Wastage Scrap</td>
                            <td class="fw-bold text-danger"><?= number_format($batch['wastage_qty'], 2) ?> kg</td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Scrap Sold</td>
                            <td class="fw-bold text-secondary"><?= number_format($batch['sold_wastage_qty'], 2) ?> kg</td>
                        </tr>
                        <tr>
                            <td class="text-muted fw-semibold">Scrap Available</td>
                            <td class="fw-bold text-success"><?= number_format($availScrap, 2) ?> kg</td>
                        </tr>
                        <?php if (!empty($batch['notes'])): ?>
                            <tr>
                                <td class="text-muted fw-semibold">Notes</td>
                                <td class="text-secondary"><?= nl2br(htmlspecialchars($batch['notes'])) ?></td>
                            </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- Scrap Sales against this batch -->
            <?php if (!empty($sales)): ?>
                <div class="card border-0 shadow-sm rounded-3">
                    <div class="card-header bg-white border-bottom py-2 px-3">
                        <h6 class="mb-0 fw-bold text-dark small text-uppercase" style="letter-spacing: 0.03em;"><i class="bi bi-recycle text-danger me-1"></i> Recorded Scrap Sales</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered table-hover align-middle mb-0 cut-view-table cut-output-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Sale No</th>
                                    <th>Buyer</th>
                                    <th class="text-end">Weight</th>
                                    <th class="text-end">Total Price</th>
                                </tr>
                            </thead>
                            <tbody class="font-monospace">
                                <?php foreach ($sales as $s): ?>
                                    <tr>
                                        <td><span class="badge bg-dark"><?= htmlspecialchars($s['sale_no']) ?></span></td>
                                        <td class="font-sans-serif"><?= htmlspecialchars($s['buyer_name']) ?></td>
                                        <td class="text-end text-danger"><?= number_format($s['wastage_weight'], 2) ?> kg</td>
                                        <td class="text-end text-success fw-bold">₹<?= number_format($s['total_price'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- RIGHT: DYNAMIC VARIANT CUT BREAKDOWN -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark small text-uppercase d-flex align-items-center gap-2" style="letter-spacing: 0.03em;">
                        <i class="bi bi-grid-3x3-gap-fill text-primary"></i> Cut Output by Variant / Size
                    </h6>
                    <span class="badge bg-success px-2 py-1 fw-bold"><?= number_format($batch['cut_pieces']) ?> Cut pcs</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-hover align-middle mb-0 cut-view-table cut-output-table">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 34px;">#</th>
                                <th>Roll Tag / Material</th>
                                <th>Catalog</th>
                                <th>Variant / Size</th>
                                <th>Product Code</th>
                                <th class="text-end">Cut Output (pcs)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr><td colspan="6" class="text-center py-3 text-muted">No variant breakdowns recorded.</td></tr>
                            <?php else: ?>
                                <?php foreach ($items as $idx => $it): ?>
                                    <tr>
                                        <td class="text-center text-muted"><?= $idx + 1 ?></td>
                                        <td>
                                            <span class="badge bg-light text-dark border font-monospace">
                                                <?= htmlspecialchars($it['roll_piece_tag'] ?: 'Roll') ?>
                                            </span>
                                            <span class="text-muted ms-1"><?= htmlspecialchars($it['fabric_name'] ?? '') ?></span>
                                        </td>
                                        <td>
                                            <?php
                                                $cutHier = implode(' › ', array_filter([trim((string)($it['category_name'] ?? '')), trim((string)($it['subcategory_name'] ?? '')), trim((string)($it['sub_subcategory_name'] ?? ''))]));
                                                $cutCatLabel = !empty($it['catalog_name']) ? $it['catalog_name'] : $cutHier;
                                            ?>
                                            <?php if ($cutCatLabel !== ''): ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                                                    <?= !empty($it['catalog_style_code']) ? '[' . htmlspecialchars($it['catalog_style_code']) . '] ' : '' ?><?= htmlspecialchars($cutCatLabel) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong class="text-dark"><?= htmlspecialchars($it['size'] ?: '-') ?></strong>
                                            <?php if (!empty($it['variant_name'])): ?>
                                                <span class="text-muted ms-1">· <?= htmlspecialchars($it['variant_name']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="font-monospace text-muted">
                                            <?= htmlspecialchars($it['product_code'] ?: '-') ?>
                                        </td>
                                        <td class="text-end">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle fw-bold">
                                                <?= number_format($it['cut_pieces']) ?> pcs
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="5" class="text-end">Total Batch Output:</td>
                                <td class="text-end text-success font-monospace">
                                    <?= number_format($batch['cut_pieces']) ?> pcs
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>
