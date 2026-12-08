<?php
$assetPrinterCfg = \App\Services\StickerPrinterConfigService::getConfig();
$assetPrinterDims = \App\Services\StickerPrinterConfigService::getComputedPageDimensions($assetPrinterCfg);
$assetCfgCols = max(1, (int)$assetPrinterCfg['columns_per_row']);
$assetCfgW = (float)$assetPrinterCfg['sticker_width_mm'];
$assetCfgH = (float)$assetPrinterCfg['sticker_height_mm'];
$assetCfgHGap = (float)$assetPrinterCfg['horizontal_gap_mm'];
$assetCfgVGap = (float)$assetPrinterCfg['vertical_gap_mm'];
$assetCfgPadMm = (float)($assetPrinterCfg['content_padding_mm'] ?? 0.8);
$assetCfgQrPx = (int)($assetPrinterCfg['qr_size_px'] ?? 56);
$assetCfgQrW = (int)($assetPrinterCfg['qr_width_px'] ?? $assetCfgQrPx);
$assetCfgQrH = (int)($assetPrinterCfg['qr_height_px'] ?? $assetCfgQrPx);
$assetCfgQrGap = (int)($assetPrinterCfg['qr_text_gap_px'] ?? 4);
$assetCfgFontScale = (int)($assetPrinterCfg['font_scale'] ?? 100);
$assetCfgHeadFontPx = round(((float)($assetPrinterCfg['heading_font_px'] ?? 8)) * $assetCfgFontScale / 100, 1);
$assetCfgBodyFontPx = round(((float)($assetPrinterCfg['body_font_px'] ?? 8)) * $assetCfgFontScale / 100, 1);
$assetCfgCodeFontPx = round(((float)($assetPrinterCfg['code_font_px'] ?? 7.5)) * $assetCfgFontScale / 100, 1);
$assetCfgLineH = (float)($assetPrinterCfg['line_height'] ?? 1.15);
$assetCfgOffX = (float)($assetPrinterCfg['offset_x_mm'] ?? 0);
$assetCfgOffY = (float)($assetPrinterCfg['offset_y_mm'] ?? 0);
$assetCfgRowBreak = !empty($assetPrinterCfg['row_break_per_row']) && (($assetPrinterCfg['paper_mode'] ?? 'roll') === 'roll');
$assetPageSizeCss = !empty($assetPrinterDims['css_page_size']) ? ('size: ' . $assetPrinterDims['css_page_size'] . ';') : '';
$assetPageMarginCss = sprintf(
    'margin: %smm %smm %smm %smm;',
    (float)$assetPrinterCfg['page_margin_top_mm'],
    (float)$assetPrinterCfg['page_margin_right_mm'],
    (float)$assetPrinterCfg['page_margin_bottom_mm'],
    (float)$assetPrinterCfg['page_margin_left_mm']
);
?>
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Enterprise Asset Management</h4>
        </div>
        <div class="d-flex gap-2">
            <?php if (\App\Core\Auth::can('outward', 'add')): ?>
            <button type="button" class="btn btn-outline-success shadow-sm" onclick="openAssetTransferModal()">
                <i class="bi bi-box-arrow-up-right me-1"></i> Outward Asset
            </button>
            <?php endif; ?>
            <?php if (\App\Core\Auth::can('admin_assets', 'add')): ?>
            <button class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#modalAddAsset">
                <i class="bi bi-plus-circle me-1"></i> Add Company Asset
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Export Intelligence Toolbar -->
    <?php
    $exportTitle = 'Export Asset Register (Excel & PDF)';
    $exportSubtitle = 'Download capital machinery, plant fixtures, equipment valuation & asset audits by date period';
    $exportUrl = \App\Core\Controller::url('/admin/assets/export');
    $prefix = 'assets_exp';
    include __DIR__ . '/../partials/export_card.php';
    ?>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-building-gear me-2 text-primary"></i> Fixed Assets Register</h6>
            <div class="d-flex align-items-center gap-2">
                <?php if (\App\Core\Auth::can('admin_assets', 'view')): ?>
                <button type="button" id="btnPrintSelectedAssetLabels" class="btn btn-sm btn-primary d-none" onclick="printSelectedAssetLabels()">
                    <i class="bi bi-printer me-1"></i> Print Selected Labels (<span id="selectedAssetLabelCount">0</span>)
                </button>
                <?php endif; ?>
                <span class="badge bg-light text-dark border"><?= count($assets) ?> Assets Listed</span>
            </div>
        </div>
        <style>
        .assets-table-format {
            border-collapse: collapse;
            font-size: 0.84rem;
        }
        .assets-table-format thead th {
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
        .assets-table-format tbody td {
            padding: 0.55rem 0.75rem;
            border-color: #e2e8f0 !important;
            vertical-align: middle;
            white-space: nowrap;
        }
        .assets-table-format tbody tr:hover {
            background-color: #f8fafc;
        }
        </style>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 assets-table-format">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 36px;">
                            <input type="checkbox" class="form-check-input" id="selectAllAssetsCheckbox" title="Select all assets">
                        </th>
                        <th>Asset Code</th>
                        <th>Asset Name</th>
                        <th>Description</th>
                        <th>Category</th>
                        <th>Assigned Concern</th>
                        <th class="text-end">Purchase Cost</th>
                        <th class="text-end">Current Valuation</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($assets)): ?>
                        <tr><td colspan="11" class="text-center py-4 text-muted">No company assets registered yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($assets as $a): ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input asset-row-checkbox" value="<?= (int)$a['id'] ?>" data-asset="<?= htmlspecialchars(json_encode($a, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>" aria-label="Select <?= htmlspecialchars($a['asset_code']) ?>">
                                </td>
                                <td><span class="badge bg-dark font-monospace"><?= htmlspecialchars($a['asset_code']) ?></span></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($a['name']) ?></td>
                                <td class="text-muted small" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis;" title="<?= htmlspecialchars($a['notes'] ?: '') ?>"><?= htmlspecialchars($a['notes'] ?: '-') ?></td>
                                <td><?= htmlspecialchars($a['category'] ?: 'General') ?></td>
                                <td>
                                    <?php if ($a['concern_name']): ?>
                                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">
                                            <?= htmlspecialchars($a['concern_name']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning bg-opacity-10 text-dark border">Concern assignment required</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">₹<?= number_format($a['purchase_cost'], 2) ?></td>
                                <td class="text-end fw-bold text-dark">₹<?= number_format($a['current_value'], 2) ?></td>
                                <td><?= htmlspecialchars($a['location'] ?: '-') ?></td>
                                <td>
                                    <span class="badge <?= $a['status'] === 'active' ? 'bg-success' : 'bg-warning' ?>">
                                        <?= ucfirst($a['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <?php if (!empty($a['transfer_pending'])): ?>
                                        <span class="badge bg-warning text-dark" title="Waiting for destination concern to receive this asset">Inward Pending</span>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'view')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-dark" onclick='printAssetLabel(<?= json_encode($a, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="Print Asset Label">
                                            <i class="bi bi-printer"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'view')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-info" onclick='openViewAssetModal(<?= json_encode($a, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="View Asset Details">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'edit')): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick='openEditAssetModal(<?= json_encode($a, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="Edit Asset">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'delete')): ?>
                                        <form action="<?= \App\Core\Controller::url('/admin/assets/delete') ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete asset <?= htmlspecialchars(addslashes($a['name'])) ?>? Assets with transfer history will be marked as disposed instead.');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= $a['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Asset">
                                                <i class="bi bi-trash"></i>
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
</div>

<!-- Modal: Transfer Asset -->
<div class="modal fade" id="modalAssetTransfer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/admin/assets/outward') ?>" method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-box-arrow-up-right me-2 text-success"></i>Outward Asset</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Dispatching Concern *</label>
                    <?php
                        $outwardLoginConcernId = (int)(\App\Core\Auth::concernId() ?? 0);
                        $outwardLoginConcernName = '';
                        if ($outwardLoginConcernId > 0) {
                            foreach ($assetTransferSourceConcerns as $con) {
                                if ((int)($con['id'] ?? 0) === $outwardLoginConcernId) {
                                    $outwardLoginConcernName = (string)($con['name'] ?? '');
                                    break;
                                }
                            }
                            if ($outwardLoginConcernName === '') {
                                $outwardLoginConcernName = (string)($assetTransferSourceConcerns[0]['name'] ?? ('Concern #' . $outwardLoginConcernId));
                            }
                        }
                    ?>
                    <?php if ($outwardLoginConcernId > 0): ?>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($outwardLoginConcernName) ?>" readonly>
                        <input type="hidden" name="source_concern_id" id="asset_transfer_source" value="<?= $outwardLoginConcernId ?>" data-fixed-concern-id="<?= $outwardLoginConcernId ?>">
                        <small class="text-muted">Automatically assigned from your login concern. Only its assets can be dispatched.</small>
                    <?php elseif (\App\Core\Auth::isSuperAdmin()): ?>
                        <select class="form-select" name="source_concern_id" id="asset_transfer_source" required>
                            <option value="">Select source concern</option>
                            <?php foreach ($assetTransferSourceConcerns as $con): ?>
                                <option value="<?= (int)$con['id'] ?>"><?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code'] ?? '') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Only assets assigned to the selected source concern can be dispatched.</small>
                    <?php else: ?>
                        <?php $loginSourceConcern = $assetTransferSourceConcerns[0] ?? []; ?>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($loginSourceConcern['name'] ?? 'No assigned concern') ?>" readonly>
                        <input type="hidden" name="source_concern_id" id="asset_transfer_source" value="<?= (int)(\App\Core\Auth::concernId() ?? 0) ?>" data-fixed-concern-id="<?= (int)(\App\Core\Auth::concernId() ?? 0) ?>">
                        <small class="text-muted">Automatically assigned from your login concern. Only its assets can be dispatched.</small>
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Asset *</label>
                    <select class="form-select" id="asset_transfer_id">
                        <option value="">Select asset to add...</option>
                        <?php foreach ($assets as $asset): ?>
                            <?php if ($asset['status'] === 'active' && empty($asset['transfer_pending']) && !empty($asset['concern_id'])): ?>
                                <option value="<?= (int)$asset['id'] ?>" data-concern-id="<?= (int)($asset['concern_id'] ?? 0) ?>" data-asset-name="<?= htmlspecialchars($asset['name'], ENT_QUOTES, 'UTF-8') ?>" data-asset-code="<?= htmlspecialchars($asset['asset_code'], ENT_QUOTES, 'UTF-8') ?>" disabled>
                                    <?= htmlspecialchars($asset['name']) ?> (<?= htmlspecialchars($asset['asset_code']) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold" for="asset_transfer_scan">Scan Asset QR / Barcode</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" id="asset_transfer_scan" placeholder="Scan or enter asset code" autocomplete="off">
                        <button type="button" class="btn btn-outline-primary" onclick="processAssetTransferScan()">
                            <i class="bi bi-upc-scan me-1"></i> Scan
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="asset_transfer_camera_button" onclick="toggleAssetTransferCamera()">
                            <i class="bi bi-camera-video me-1"></i> Camera
                        </button>
                    </div>
                    <div id="asset_transfer_scan_feedback" class="small mt-1 text-muted" role="status">Choose a dispatching concern before scanning.</div>
                    <div id="asset_transfer_reader" class="mt-2 d-none" style="max-width: 100%;"></div>
                </div>
                <div class="border rounded p-2 bg-light mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-semibold text-dark">Selected Assets to Dispatch</span>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="asset_transfer_count">0 selected</span>
                    </div>
                    <div id="asset_transfer_selected_list" class="d-flex flex-column gap-1 small text-muted">
                        <span>No assets added yet. Select or scan assets above.</span>
                    </div>
                    <div id="asset_transfer_hidden_inputs"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Destination Concern *</label>
                    <select class="form-select" name="destination_concern_id" id="asset_transfer_destination" required>
                        <option value="">Select destination concern</option>
                        <?php foreach ($assetTransferConcerns as $con): ?>
                            <option value="<?= (int)$con['id'] ?>"><?= htmlspecialchars($con['name']) ?> (<?= htmlspecialchars($con['code'] ?? '') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Vehicle Number</label>
                    <input type="text" name="vehicle_number" class="form-control" maxlength="100">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="asset_transfer_driver_name">Driver Name</label>
                        <input type="text" name="driver_name" id="asset_transfer_driver_name" class="form-control" maxlength="150" autocomplete="name" placeholder="Optional">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="asset_transfer_driver_contact">Driver Phone Number</label>
                        <input type="tel" name="driver_contact" id="asset_transfer_driver_contact" class="form-control" inputmode="numeric" maxlength="10" pattern="[6-9][0-9]{9}" placeholder="Optional (e.g. 9876543210)" autocomplete="tel-national">
                        <div class="invalid-feedback">Enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.</div>
                    </div>
                </div>
                <div>
                    <label class="form-label small fw-semibold">Notes</label>
                    <textarea name="notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="bi bi-truck me-1"></i>Dispatch Asset</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Add Asset -->
<div class="modal fade" id="modalAddAsset" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/admin/assets/store') ?>" method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-plus-lg me-1"></i> Register Company Asset</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Asset Code *</label>
                    <input type="text" name="asset_code" id="add_asset_code" class="form-control text-uppercase" value="AST-MCH-<?= str_pad((string)$nextAssetId, 3, '0', STR_PAD_LEFT) ?>" data-next-id="<?= (int)$nextAssetId ?>" readonly required>
                    <small class="text-muted">Generated automatically from the category.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Asset Name *</label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Brother Automatic Overlock Machine" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Category</label>
                        <div class="dropdown">
                            <button type="button" id="add_asset_category_select_button" class="form-select text-start" data-bs-toggle="dropdown" aria-expanded="false">Machinery</button>
                            <ul class="dropdown-menu w-100 shadow-sm" style="max-height: 240px; overflow-y: auto;">
                                <?php foreach ($assetCategories as $category): ?>
                                    <?php $categoryLabel = $category === 'Building' ? 'Building & Fixtures' : $category; ?>
                                    <li class="d-flex align-items-center">
                                        <button type="button" class="dropdown-item flex-grow-1" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" onclick="selectAssetCategory('add_asset_category_select', this.dataset.category)"><?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?></button>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'edit')): ?>
                                            <button type="button" class="btn btn-link btn-sm text-primary px-2" title="Edit <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" aria-label="Edit <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" onclick="openAssetCategoryManager('add_asset_category_select', 'edit', this.dataset.category)" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-pencil"></i></button>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'delete')): ?>
                                            <button type="button" class="btn btn-link btn-sm text-danger px-2" title="Delete <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" aria-label="Delete <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" onclick="openAssetCategoryManager('add_asset_category_select', 'delete', this.dataset.category)" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-trash"></i></button>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><button type="button" class="dropdown-item" onclick="selectAssetCategory('add_asset_category_select', '__add_new__')">+ Add New Category</button></li>
                            </ul>
                            <select id="add_asset_category_select" class="d-none" aria-hidden="true" tabindex="-1">
                                <?php foreach ($assetCategories as $category): ?>
                                    <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" <?= $category === 'Machinery' ? 'selected' : '' ?>><?= htmlspecialchars($category === 'Building' ? 'Building & Fixtures' : $category, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                                <option value="__add_new__">+ Add New Category</option>
                            </select>
                        </div>
                        <input type="hidden" name="category" id="add_asset_category" value="Machinery">
                        <div id="add_asset_new_category_wrap" class="mt-2 d-none">
                            <input type="text" id="add_asset_new_category" class="form-control" maxlength="100" placeholder="Enter new category">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <?php
                            $loginConcernId = (int)(\App\Core\Auth::concernId() ?? 0);
                            $loginConcernName = '';
                            if ($loginConcernId > 0) {
                                foreach ($concerns as $con) {
                                    if ((int)($con['id'] ?? 0) === $loginConcernId) {
                                        $loginConcernName = (string)($con['name'] ?? '');
                                        break;
                                    }
                                }
                                if ($loginConcernName === '') {
                                    $loginConcernName = (string)($concerns[0]['name'] ?? ('Concern #' . $loginConcernId));
                                }
                            }
                        ?>
                        <?php if ($loginConcernId > 0): ?>
                            <label class="form-label small fw-semibold">Assign Concern *</label>
                            <input type="hidden" name="concern_id" value="<?= $loginConcernId ?>">
                            <input type="text" class="form-control" value="<?= htmlspecialchars($loginConcernName) ?>" readonly>
                            <small class="text-muted">Automatically assigned from your login concern.</small>
                        <?php elseif (\App\Core\Auth::isSuperAdmin()): ?>
                            <label class="form-label small fw-semibold">Assign Concern *</label>
                            <select name="concern_id" class="form-select" required>
                                <option value="">Select concern</option>
                                <?php foreach ($concerns as $con): ?>
                                    <option value="<?= (int)$con['id'] ?>"><?= htmlspecialchars($con['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Every asset must be assigned to an active concern.</small>
                        <?php else: ?>
                            <label class="form-label small fw-semibold">Assign Concern *</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($concerns[0]['name'] ?? '') ?>" readonly>
                            <small class="text-muted">Automatically assigned from your login concern.</small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Purchase Cost (₹)</label>
                        <input type="number" step="0.01" name="purchase_cost" class="form-control" required placeholder="0.00">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Current Value (₹)</label>
                        <input type="number" step="0.01" name="current_value" class="form-control" required placeholder="0.00">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Location / Room</label>
                        <input type="text" name="location" class="form-control" placeholder="Floor 1, Bay B">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Maintenance Notes</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Warranty or AMC details"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Asset</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Asset -->
<div class="modal fade" id="modalEditAsset" tabindex="-1">
    <div class="modal-dialog">
        <form action="<?= \App\Core\Controller::url('/admin/assets/update') ?>" method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="id" id="edit_asset_id" value="">

            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-1 text-primary"></i> Edit Company Asset</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Asset Code *</label>
                    <input type="text" name="asset_code" id="edit_asset_code" class="form-control text-uppercase" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Asset Name *</label>
                    <input type="text" name="name" id="edit_asset_name" class="form-control" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Category</label>
                        <div class="dropdown">
                            <button type="button" id="edit_asset_category_select_button" class="form-select text-start" data-bs-toggle="dropdown" aria-expanded="false">Select category</button>
                            <ul class="dropdown-menu w-100 shadow-sm" style="max-height: 240px; overflow-y: auto;">
                                <?php foreach ($assetCategories as $category): ?>
                                    <?php $categoryLabel = $category === 'Building' ? 'Building & Fixtures' : $category; ?>
                                    <li class="d-flex align-items-center">
                                        <button type="button" class="dropdown-item flex-grow-1" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" onclick="selectAssetCategory('edit_asset_category_select', this.dataset.category)"><?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?></button>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'edit')): ?>
                                            <button type="button" class="btn btn-link btn-sm text-primary px-2" title="Edit <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" aria-label="Edit <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" onclick="openAssetCategoryManager('edit_asset_category_select', 'edit', this.dataset.category)" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-pencil"></i></button>
                                        <?php endif; ?>
                                        <?php if (\App\Core\Auth::can('admin_assets', 'delete')): ?>
                                            <button type="button" class="btn btn-link btn-sm text-danger px-2" title="Delete <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" aria-label="Delete <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?>" onclick="openAssetCategoryManager('edit_asset_category_select', 'delete', this.dataset.category)" data-category="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-trash"></i></button>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><button type="button" class="dropdown-item" onclick="selectAssetCategory('edit_asset_category_select', '__add_new__')">+ Add New Category</button></li>
                            </ul>
                            <select id="edit_asset_category_select" class="d-none" aria-hidden="true" tabindex="-1">
                                <?php foreach ($assetCategories as $category): ?>
                                    <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category === 'Building' ? 'Building & Fixtures' : $category, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                                <option value="__add_new__">+ Add New Category</option>
                            </select>
                        </div>
                        <input type="hidden" name="category" id="edit_asset_category">
                        <div id="edit_asset_new_category_wrap" class="mt-2 d-none">
                            <input type="text" id="edit_asset_new_category" class="form-control" maxlength="100" placeholder="Enter new category">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Assign Concern *</label>
                        <select name="concern_id" id="edit_asset_concern_id" class="form-select" required>
                            <option value="">Select concern</option>
                            <?php foreach ($concerns as $con): ?>
                                <option value="<?= $con['id'] ?>"><?= htmlspecialchars($con['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Purchase Cost (₹)</label>
                        <input type="number" step="0.01" name="purchase_cost" id="edit_asset_purchase_cost" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Current Value (₹)</label>
                        <input type="number" step="0.01" name="current_value" id="edit_asset_current_value" class="form-control" required>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Purchase Date</label>
                        <input type="date" name="purchase_date" id="edit_asset_purchase_date" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Location / Room</label>
                        <input type="text" name="location" id="edit_asset_location" class="form-control">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Status *</label>
                        <select name="status" id="edit_asset_status" class="form-select" required>
                            <option value="active">Active</option>
                            <option value="maintenance">Maintenance</option>
                            <option value="disposed">Disposed</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Maintenance Notes</label>
                        <input type="text" name="notes" id="edit_asset_notes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Asset</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Manage Asset Category -->
<div class="modal fade" id="modalManageAssetCategory" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="manageAssetCategoryTitle">Manage Asset Category</h5>
                <button type="button" class="btn-close" aria-label="Close" onclick="closeAssetCategoryManager()"></button>
            </div>
            <div class="modal-body">
                <?php if (\App\Core\Auth::can('admin_assets', 'edit')): ?>
                    <form id="assetCategoryRenameForm" action="<?= \App\Core\Controller::url('/admin/assets/category/update') ?>" method="POST">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="category" id="manage_asset_category_edit">
                        <div id="assetCategoryEditSection">
                            <label for="manage_asset_category_new" class="form-label small fw-semibold">New category name</label>
                            <input type="text" name="new_category" id="manage_asset_category_new" class="form-control" maxlength="100" required>
                        </div>
                    </form>
                <?php endif; ?>
                <?php if (\App\Core\Auth::can('admin_assets', 'delete')): ?>
                    <form id="assetCategoryDeleteForm" action="<?= \App\Core\Controller::url('/admin/assets/category/delete') ?>" method="POST" onsubmit="return confirm('Delete this category? It will be cleared from all matching assets, but the assets will remain.');">
                        <?= \App\Core\Csrf::field() ?>
                        <input type="hidden" name="category" id="manage_asset_category_delete">
                    </form>
                    <div id="assetCategoryDeleteSection" class="d-none">
                        <p class="mb-0">Deleting <strong id="manage_asset_category_label"></strong> clears its category from all matching assets. The asset records are kept.</p>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeAssetCategoryManager()">Cancel</button>
                <?php if (\App\Core\Auth::can('admin_assets', 'delete')): ?>
                    <button type="submit" form="assetCategoryDeleteForm" id="assetCategoryDeleteSubmit" class="btn btn-danger d-none"><i class="bi bi-trash me-1"></i>Delete Category</button>
                <?php endif; ?>
                <?php if (\App\Core\Auth::can('admin_assets', 'edit')): ?>
                    <button type="submit" form="assetCategoryRenameForm" id="assetCategoryRenameSubmit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Save Name</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal View Asset -->
<div class="modal fade" id="modalViewAsset" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-bottom px-4 py-3 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <span style="width: 36px; height: 36px; background: #e0f2fe; color: #0284c7; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem;">
                        <i class="bi bi-box-seam"></i>
                    </span>
                    <div>
                        <h6 class="modal-title fw-bold text-dark mb-0" id="view_asset_name">Asset Details</h6>
                        <small class="badge bg-dark font-monospace" id="view_asset_code"></small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-center p-3 rounded-3 mb-3" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                    <div>
                        <span class="text-secondary small d-block">Current Valuation</span>
                        <span class="fw-bold fs-5 text-dark font-monospace" id="view_asset_current_val">₹0.00</span>
                    </div>
                    <div class="text-end">
                        <span class="text-secondary small d-block">Purchase Cost</span>
                        <span class="fw-bold text-secondary font-monospace" id="view_asset_cost">₹0.00</span>
                    </div>
                </div>

                <ul class="list-group list-group-flush small">
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-tag text-primary me-2"></i>Category:</span>
                        <strong class="text-dark" id="view_asset_category">-</strong>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-building text-primary me-2"></i>Assigned Concern:</span>
                        <span class="badge bg-primary bg-opacity-10 text-primary border" id="view_asset_concern">Concern assignment required</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-geo-alt text-primary me-2"></i>Location / Room:</span>
                        <span class="text-dark fw-semibold" id="view_asset_location">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-calendar-event text-primary me-2"></i>Purchase Date:</span>
                        <span class="font-monospace text-dark" id="view_asset_date">-</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-shield-check text-primary me-2"></i>Status:</span>
                        <span class="badge" id="view_asset_status">Active</span>
                    </li>
                    <li class="list-group-item px-0">
                        <span class="text-muted d-block mb-1"><i class="bi bi-chat-left-text text-primary me-2"></i>Maintenance Notes:</span>
                        <div class="text-dark p-2 bg-light rounded" id="view_asset_notes">-</div>
                    </li>
                </ul>
            </div>
            <div class="modal-footer border-top px-4 py-2 bg-light">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="<?= \App\Core\Controller::assetUrl('/assets/js/html5-qrcode.min.js') ?>"></script>
<script>
let assetTransferScanner = null;
let assetTransferCameraRunning = false;
let assetTransferSelectedItems = [];

function renderAssetTransferSelectedList() {
    const listEl = document.getElementById('asset_transfer_selected_list');
    const countEl = document.getElementById('asset_transfer_count');
    const hiddenEl = document.getElementById('asset_transfer_hidden_inputs');
    if (countEl) {
        countEl.textContent = `${assetTransferSelectedItems.length} selected`;
    }
    if (!listEl || !hiddenEl) return;
    if (assetTransferSelectedItems.length === 0) {
        listEl.innerHTML = '<span class="text-muted">No assets added yet. Select or scan assets above.</span>';
        hiddenEl.innerHTML = '';
        return;
    }
    listEl.innerHTML = assetTransferSelectedItems.map(item => `
        <div class="d-flex justify-content-between align-items-center bg-white border rounded px-2 py-1">
            <div>
                <strong class="text-dark">${escapeAssetHtml(item.name)}</strong>
                <span class="text-muted font-monospace ms-1">${escapeAssetHtml(item.code)}</span>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" aria-label="Remove asset" onclick="removeAssetTransferItem('${escapeAssetHtml(item.id)}')">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    `).join('');
    hiddenEl.innerHTML = assetTransferSelectedItems.map(item =>
        `<input type="hidden" name="asset_ids[]" value="${escapeAssetHtml(item.id)}">`
    ).join('');
}

function escapeAssetHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function addAssetTransferItem(id, name, code) {
    const strId = String(id || '').trim();
    if (!strId) return false;
    if (assetTransferSelectedItems.some(item => item.id === strId)) {
        return false;
    }
    assetTransferSelectedItems.push({ id: strId, name: name || 'Asset', code: code || '' });
    renderAssetTransferSelectedList();
    return true;
}

function removeAssetTransferItem(id) {
    const strId = String(id || '');
    assetTransferSelectedItems = assetTransferSelectedItems.filter(item => item.id !== strId);
    renderAssetTransferSelectedList();
}

function openAssetTransferModal() {
    const assetSelect = document.getElementById('asset_transfer_id');
    const source = document.getElementById('asset_transfer_source');
    const destination = document.getElementById('asset_transfer_destination');
    stopAssetTransferCamera();
    document.getElementById('asset_transfer_scan').value = '';
    assetSelect.value = '';
    assetTransferSelectedItems = [];
    renderAssetTransferSelectedList();
    source.value = source.dataset.fixedConcernId || '';
    destination.value = '';
    setAssetTransferScanFeedback(
        source.value ? 'Scan or select one or more assets to dispatch.' : 'Choose a dispatching concern before scanning.',
        'muted'
    );
    filterAssetTransferOptions();
    const syncDestinationOptions = () => {
        Array.from(destination.options).forEach(option => {
            const isSameSource = Boolean(source.value) && option.value === source.value;
            option.disabled = isSameSource;
            option.hidden = isSameSource;
            if (isSameSource && option.selected) destination.value = '';
        });
    };
    assetSelect.onchange = updateAssetTransferSelection;
    source.onchange = () => {
        assetSelect.value = '';
        assetTransferSelectedItems = [];
        renderAssetTransferSelectedList();
        filterAssetTransferOptions();
        syncDestinationOptions();
        setAssetTransferScanFeedback(
            source.value ? 'Scan or select one or more assets to dispatch.' : 'Choose a dispatching concern before scanning.',
            'muted'
        );
    };
    syncDestinationOptions();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAssetTransfer')).show();
}

function filterAssetTransferOptions() {
    const sourceId = document.getElementById('asset_transfer_source').value;
    const assetSelect = document.getElementById('asset_transfer_id');
    Array.from(assetSelect.options).forEach(option => {
        if (!option.value) return;
        const assetConcernId = option.dataset.concernId || '';
        option.disabled = !sourceId || assetConcernId !== sourceId;
    });
    if (!sourceId) assetSelect.value = '';
}

function updateAssetTransferSelection() {
    const assetSelect = document.getElementById('asset_transfer_id');
    const selectedAsset = assetSelect.options[assetSelect.selectedIndex];
    if (!selectedAsset || !selectedAsset.value) return;
    const added = addAssetTransferItem(
        selectedAsset.value,
        selectedAsset.dataset.assetName || '',
        selectedAsset.dataset.assetCode || ''
    );
    setAssetTransferScanFeedback(
        added ? `Added ${selectedAsset.dataset.assetCode || selectedAsset.dataset.assetName}.` : 'This asset is already in the dispatch list.',
        added ? 'success' : 'muted'
    );
    assetSelect.value = '';
}

function setAssetTransferScanFeedback(message, type) {
    const feedback = document.getElementById('asset_transfer_scan_feedback');
    feedback.textContent = message;
    feedback.className = 'small mt-1 ' + (type === 'success' ? 'text-success' : type === 'error' ? 'text-danger' : 'text-muted');
}

function processAssetTransferScan(scannedValue = null) {
    const sourceId = document.getElementById('asset_transfer_source').value;
    const scanInput = document.getElementById('asset_transfer_scan');
    const scannedCode = String(scannedValue === null ? scanInput.value : scannedValue).trim();
    if (!sourceId) {
        setAssetTransferScanFeedback('Choose a dispatching concern before scanning.', 'error');
        return false;
    }
    if (!scannedCode) {
        setAssetTransferScanFeedback('Scan or enter an asset code first.', 'error');
        return false;
    }

    const assetSelect = document.getElementById('asset_transfer_id');
    const match = Array.from(assetSelect.options).find(option =>
        option.value && !option.disabled && (
            option.value === scannedCode ||
            String(option.dataset.assetCode || '').toUpperCase() === scannedCode.toUpperCase()
        )
    );
    if (!match) {
        setAssetTransferScanFeedback('No active asset with that code is available for the selected concern.', 'error');
        return false;
    }

    const added = addAssetTransferItem(match.value, match.dataset.assetName || '', match.dataset.assetCode || '');
    scanInput.value = '';
    scanInput.focus();
    setAssetTransferScanFeedback(
        added ? `Added ${match.dataset.assetCode || match.dataset.assetName}. Scan next asset or submit.` : 'This asset is already in the dispatch list.',
        added ? 'success' : 'muted'
    );
    return true;
}

function toggleAssetTransferCamera() {
    const reader = document.getElementById('asset_transfer_reader');
    const button = document.getElementById('asset_transfer_camera_button');
    if (assetTransferCameraRunning) {
        stopAssetTransferCamera();
        return;
    }
    if (typeof Html5Qrcode === 'undefined') {
        setAssetTransferScanFeedback('Camera scanning is unavailable. Use a barcode scanner or enter the asset code.', 'error');
        return;
    }

    reader.classList.remove('d-none');
    assetTransferScanner = new Html5Qrcode('asset_transfer_reader');
    assetTransferScanner.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 220, height: 180 } },
        decodedText => {
            if (processAssetTransferScan(decodedText)) stopAssetTransferCamera();
        },
        () => {}
    ).then(() => {
        assetTransferCameraRunning = true;
        button.innerHTML = '<i class="bi bi-stop-circle me-1"></i> Stop Camera';
    }).catch(error => {
        assetTransferCameraRunning = false;
        assetTransferScanner = null;
        reader.classList.add('d-none');
        button.innerHTML = '<i class="bi bi-camera-video me-1"></i> Camera';
        setAssetTransferScanFeedback('Could not start camera scanning: ' + error, 'error');
    });
}

function stopAssetTransferCamera() {
    if (!assetTransferCameraRunning || !assetTransferScanner) return;
    assetTransferScanner.stop().then(() => {
        assetTransferCameraRunning = false;
        assetTransferScanner.clear();
        assetTransferScanner = null;
        document.getElementById('asset_transfer_reader').classList.add('d-none');
        document.getElementById('asset_transfer_camera_button').innerHTML = '<i class="bi bi-camera-video me-1"></i> Camera';
    }).catch(error => {
        setAssetTransferScanFeedback('Could not stop camera scanning: ' + error, 'error');
    });
}

document.getElementById('modalAssetTransfer').addEventListener('hidden.bs.modal', stopAssetTransferCamera);
document.querySelector('#modalAssetTransfer form')?.addEventListener('submit', event => {
    if (assetTransferSelectedItems.length === 0) {
        event.preventDefault();
        setAssetTransferScanFeedback('Select or scan at least one asset to dispatch.', 'error');
        document.getElementById('asset_transfer_id')?.focus();
    }
});
document.getElementById('asset_transfer_scan').addEventListener('keydown', event => {
    if (event.key === 'Enter') {
        event.preventDefault();
        processAssetTransferScan();
    }
});

function updateAssetSelectionUi() {
    const checkboxes = Array.from(document.querySelectorAll('.asset-row-checkbox'));
    const checkedCount = checkboxes.filter(cb => cb.checked).length;
    const selectAll = document.getElementById('selectAllAssetsCheckbox');
    const printBtn = document.getElementById('btnPrintSelectedAssetLabels');
    const countSpan = document.getElementById('selectedAssetLabelCount');

    if (selectAll) {
        selectAll.checked = checkboxes.length > 0 && checkedCount === checkboxes.length;
        selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
    }
    if (countSpan) {
        countSpan.textContent = String(checkedCount);
    }
    if (printBtn) {
        printBtn.classList.toggle('d-none', checkedCount === 0);
    }
}

document.addEventListener('change', function(event) {
    if (event.target && event.target.id === 'selectAllAssetsCheckbox') {
        const checked = event.target.checked;
        document.querySelectorAll('.asset-row-checkbox').forEach(cb => {
            cb.checked = checked;
        });
        updateAssetSelectionUi();
    } else if (event.target && event.target.classList.contains('asset-row-checkbox')) {
        updateAssetSelectionUi();
    }
});

function printSelectedAssetLabels() {
    const selectedAssets = Array.from(document.querySelectorAll('.asset-row-checkbox:checked'))
        .map(cb => {
            try {
                return JSON.parse(cb.getAttribute('data-asset') || 'null');
            } catch (e) {
                return null;
            }
        })
        .filter(Boolean);

    if (selectedAssets.length === 0) {
        window.alert('Select at least one asset to print labels.');
        return;
    }
    printAssetLabels(selectedAssets);
}

function printAssetLabel(asset) {
    if (!asset) return;
    printAssetLabels([asset]);
}

function printAssetLabels(assets) {
    if (!Array.isArray(assets) || assets.length === 0) return;

    const printWindow = window.open('', '_blank', 'width=460,height=420');
    if (!printWindow) {
        window.alert('Allow pop-ups to print the asset labels.');
        return;
    }

    printWindow.document.open();
    printWindow.document.write('<!doctype html><html><head><title>Asset Labels</title><style>@page{<?= $assetPageSizeCss ?><?= $assetPageMarginCss ?>}*{box-sizing:border-box}html,body{font-family:Arial,sans-serif;margin:0;padding:0;color:#111}.asset-labels-grid{display:flex;flex-wrap:wrap;column-gap:<?= $assetCfgHGap ?>mm;row-gap:<?= $assetCfgRowBreak ? 0 : $assetCfgVGap ?>mm;width:<?= ($assetCfgCols * $assetCfgW) + (($assetCfgCols - 1) * $assetCfgHGap) ?>mm;align-items:flex-start}.asset-label{flex:0 0 <?= $assetCfgW ?>mm;width:<?= $assetCfgW ?>mm;height:<?= max(10, $assetCfgH - 2.5) ?>mm;border:none;padding:<?= $assetCfgPadMm ?>mm;display:grid;grid-template-columns:<?= $assetCfgQrW ?>px minmax(0,1fr);align-items:<?= ($assetPrinterCfg['vertical_align'] ?? 'top') === 'center' ? 'center' : (($assetPrinterCfg['vertical_align'] ?? 'top') === 'bottom' ? 'end' : 'start') ?>;gap:<?= $assetCfgQrGap ?>px;overflow:hidden<?= $assetCfgRowBreak ? '' : ';break-inside:avoid;page-break-inside:avoid' ?>}.asset-label>*{position:relative;left:<?= $assetCfgOffX ?>mm;top:<?= $assetCfgOffY ?>mm}.asset-qr{width:<?= $assetCfgQrW ?>px;height:<?= $assetCfgQrH ?>px;display:flex;align-items:center;justify-content:center;flex-shrink:0}.asset-qr canvas,.asset-qr img{width:<?= $assetCfgQrW ?>px!important;height:<?= $assetCfgQrH ?>px!important}.asset-label-details{min-width:0;display:flex;flex-direction:column;justify-content:center;gap:1px;line-height:<?= $assetCfgLineH ?>}.asset-code{font-family:monospace;font-size:<?= $assetCfgHeadFontPx ?>px;font-weight:700;border-bottom:1px solid #888;padding-bottom:1px;overflow-wrap:anywhere}.asset-name{font-size:<?= $assetCfgBodyFontPx ?>px;font-weight:700;overflow-wrap:anywhere}.asset-detail{font-size:<?= $assetCfgCodeFontPx ?>px;overflow-wrap:anywhere}@media print{html,body{margin:0!important;padding:0!important;background:#fff!important}<?php if ($assetCfgRowBreak): ?>.asset-label:nth-child(<?= $assetCfgCols ?>n){page-break-after:always;break-after:page}.asset-label:last-child{page-break-after:auto;break-after:auto}<?php endif; ?>}@media screen{body{padding:10px;background:#eee}.asset-label{background:#fff}}</style></head><body></body></html>');
    printWindow.document.close();

    const grid = printWindow.document.createElement('div');
    grid.className = 'asset-labels-grid';
    printWindow.document.body.appendChild(grid);

    const qrTargets = [];
    assets.forEach((asset, index) => {
        const label = printWindow.document.createElement('main');
        label.className = 'asset-label';
        const details = printWindow.document.createElement('section');
        details.className = 'asset-label-details';
        const addLine = (className, text) => {
            const element = printWindow.document.createElement('div');
            element.className = className;
            element.textContent = text;
            details.appendChild(element);
        };
        addLine('asset-code', asset.asset_code || '');
        addLine('asset-name', asset.name || '');
        addLine('asset-detail', asset.category || 'General');
        addLine('asset-detail', [asset.concern_name || 'Concern assignment required', asset.location || ''].filter(Boolean).join(' | '));
        const qr = printWindow.document.createElement('div');
        qr.className = 'asset-qr';
        qr.id = 'asset-label-qr-' + index;
        label.append(qr, details);
        grid.appendChild(label);
        qrTargets.push({ qr, asset });
    });

    const qrScript = printWindow.document.createElement('script');
    qrScript.src = <?= json_encode(\App\Core\Controller::url('/assets/js/qrcode.min.js'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    qrScript.onload = () => {
        if (typeof printWindow.QRCode !== 'function') {
            printWindow.close();
            window.alert('The QR code generator could not be loaded.');
            return;
        }
        qrTargets.forEach(({ qr, asset }) => {
            new printWindow.QRCode(qr, {
                text: String(asset.id || ''),
                width: <?= $assetCfgQrW ?>,
                height: <?= $assetCfgQrH ?>,
                colorDark: '#000000',
                colorLight: '#ffffff',
                correctLevel: printWindow.QRCode.CorrectLevel.M
            });
        });
        window.setTimeout(() => {
            printWindow.focus();
            printWindow.onafterprint = () => printWindow.close();
            printWindow.print();
        }, 120);
    };
    qrScript.onerror = () => {
        printWindow.close();
        window.alert('Could not load the local QR code generator.');
    };
    printWindow.document.head.appendChild(qrScript);
}

function assetCategoryPrefix(category) {
    const knownPrefixes = {
        'MACHINERY': 'MCH',
        'IT EQUIPMENT': 'ITE',
        'VEHICLES': 'VEH',
        'FURNITURE': 'FUR',
        'BUILDING': 'BLD',
        'BUILDING & FIXTURES': 'BLD'
    };
    const normalized = String(category || '').trim().toUpperCase();
    if (knownPrefixes[normalized]) return knownPrefixes[normalized];
    return normalized.replace(/[^A-Z0-9]/g, '').slice(0, 3) || 'GEN';
}

let assetCategoryReturnModal = null;

function selectAssetCategory(selectId, category) {
    const select = document.getElementById(selectId);
    if (!select) return;
    if (![...select.options].some(option => option.value === category)) {
        select.add(new Option(category, category));
    }
    select.value = category;
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

function openAssetCategoryManager(selectId, action, requestedCategory = null) {
    const select = document.getElementById(selectId);
    const category = requestedCategory || (select ? select.value : '');
    if (!category || category === '__add_new__') return;

    const editCategory = document.getElementById('manage_asset_category_edit');
    const deleteCategory = document.getElementById('manage_asset_category_delete');
    const newCategory = document.getElementById('manage_asset_category_new');
    const categoryLabel = document.getElementById('manage_asset_category_label');
    const editSection = document.getElementById('assetCategoryEditSection');
    const deleteSection = document.getElementById('assetCategoryDeleteSection');
    const editSubmit = document.getElementById('assetCategoryRenameSubmit');
    const deleteSubmit = document.getElementById('assetCategoryDeleteSubmit');
    const title = document.getElementById('manageAssetCategoryTitle');

    if (editCategory) editCategory.value = category;
    if (deleteCategory) deleteCategory.value = category;
    if (newCategory) newCategory.value = category;
    if (categoryLabel) categoryLabel.textContent = category;
    if (editSection) editSection.classList.toggle('d-none', action !== 'edit');
    if (deleteSection) deleteSection.classList.toggle('d-none', action !== 'delete');
    if (editSubmit) editSubmit.classList.toggle('d-none', action !== 'edit');
    if (deleteSubmit) deleteSubmit.classList.toggle('d-none', action !== 'delete');
    if (title) title.textContent = action === 'edit' ? 'Edit Asset Category' : 'Delete Asset Category';

    const managerModal = document.getElementById('modalManageAssetCategory');
    assetCategoryReturnModal = select.closest('.modal');
    if (assetCategoryReturnModal && assetCategoryReturnModal.classList.contains('show')) {
        assetCategoryReturnModal.addEventListener('hidden.bs.modal', function showCategoryManager() {
            bootstrap.Modal.getOrCreateInstance(managerModal).show();
        }, { once: true });
        bootstrap.Modal.getOrCreateInstance(assetCategoryReturnModal).hide();
    } else {
        assetCategoryReturnModal = null;
        bootstrap.Modal.getOrCreateInstance(managerModal).show();
    }
}

function closeAssetCategoryManager() {
    const modal = document.getElementById('modalManageAssetCategory');
    const instance = bootstrap.Modal.getInstance(modal);
    if (instance) instance.hide();
}

document.getElementById('modalManageAssetCategory').addEventListener('hidden.bs.modal', function () {
    const returnModal = assetCategoryReturnModal;
    assetCategoryReturnModal = null;
    if (returnModal) bootstrap.Modal.getOrCreateInstance(returnModal).show();
});

function bindAssetCategorySelect(selectId, hiddenId, wrapId, inputId, onCategoryChange) {
    const select = document.getElementById(selectId);
    const hidden = document.getElementById(hiddenId);
    const wrap = document.getElementById(wrapId);
    const input = document.getElementById(inputId);
    const dropdownButton = document.getElementById(selectId + '_button');
    const updateDropdownLabel = () => {
        if (!dropdownButton) return;
        const selectedOption = select.options[select.selectedIndex];
        dropdownButton.textContent = selectedOption ? selectedOption.textContent.trim() : 'Select category';
    };
    const sync = () => {
        const addingCategory = select.value === '__add_new__';
        wrap.classList.toggle('d-none', !addingCategory);
        input.required = addingCategory;
        hidden.value = addingCategory ? input.value.trim() : select.value;
        if (typeof onCategoryChange === 'function') onCategoryChange(hidden.value);
    };
    select.addEventListener('change', () => {
        sync();
        updateDropdownLabel();
    });
    input.addEventListener('input', sync);
    sync();
    updateDropdownLabel();
    return sync;
}

function updateAssetCodePreview(category) {
    const input = document.getElementById('add_asset_code');
    const nextId = Number(input.dataset.nextId || 1);
    input.value = 'AST-' + assetCategoryPrefix(category) + '-' + String(nextId).padStart(3, '0');
}

bindAssetCategorySelect(
    'add_asset_category_select',
    'add_asset_category',
    'add_asset_new_category_wrap',
    'add_asset_new_category',
    updateAssetCodePreview
);
bindAssetCategorySelect(
    'edit_asset_category_select',
    'edit_asset_category',
    'edit_asset_new_category_wrap',
    'edit_asset_new_category'
);

function openViewAssetModal(a) {
    if (!a) return;
    document.getElementById('view_asset_name').innerText = a.name || 'Asset';
    document.getElementById('view_asset_code').innerText = a.asset_code || '';
    document.getElementById('view_asset_category').innerText = a.category || 'General';
    document.getElementById('view_asset_concern').innerText = a.concern_name || 'Concern assignment required';
    document.getElementById('view_asset_location').innerText = a.location || '-';
    document.getElementById('view_asset_date').innerText = a.purchase_date || '-';
    document.getElementById('view_asset_notes').innerText = a.notes || 'None';
    document.getElementById('view_asset_cost').innerText = '₹' + parseFloat(a.purchase_cost || 0).toLocaleString('en-IN', {minimumFractionDigits: 2});
    document.getElementById('view_asset_current_val').innerText = '₹' + parseFloat(a.current_value || 0).toLocaleString('en-IN', {minimumFractionDigits: 2});

    const statusBadge = document.getElementById('view_asset_status');
    if (a.status === 'active') {
        statusBadge.className = 'badge bg-success';
        statusBadge.innerText = 'Active';
    } else if (a.status === 'maintenance') {
        statusBadge.className = 'badge bg-warning text-dark';
        statusBadge.innerText = 'Maintenance';
    } else {
        statusBadge.className = 'badge bg-secondary';
        statusBadge.innerText = 'Disposed';
    }

    const modal = new bootstrap.Modal(document.getElementById('modalViewAsset'));
    modal.show();
}
function openEditAssetModal(a) {
    if (!a) return;
    document.getElementById('edit_asset_id').value = a.id || '';
    document.getElementById('edit_asset_code').value = a.asset_code || '';
    document.getElementById('edit_asset_name').value = a.name || '';
    const categorySelect = document.getElementById('edit_asset_category_select');
    const category = a.category || 'Machinery';
    if (![...categorySelect.options].some(option => option.value === category)) {
        categorySelect.insertBefore(new Option(category, category), categorySelect.options[categorySelect.options.length - 1]);
    }
    categorySelect.value = category;
    document.getElementById('edit_asset_new_category').value = '';
    categorySelect.dispatchEvent(new Event('change'));
    document.getElementById('edit_asset_concern_id').value = a.concern_id || '';
    document.getElementById('edit_asset_purchase_cost').value = parseFloat(a.purchase_cost || 0).toFixed(2);
    document.getElementById('edit_asset_current_value').value = parseFloat(a.current_value || 0).toFixed(2);
    document.getElementById('edit_asset_purchase_date').value = a.purchase_date || '';
    document.getElementById('edit_asset_location').value = a.location || '';
    document.getElementById('edit_asset_status').value = a.status || 'active';
    document.getElementById('edit_asset_notes').value = a.notes || '';

    const modal = new bootstrap.Modal(document.getElementById('modalEditAsset'));
    modal.show();
}
</script>
