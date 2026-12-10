<?php
$cfg = $config;
$activeVersion = $activeVersion ?? 'v1';
$editingVersion = $editingVersion ?? $activeVersion;
$versionsMeta = $versionsMeta ?? \App\Services\StickerPrinterConfigService::getVersionsMeta();
$versionsList = $versionsMeta['versions'] ?? [];
$editingMeta = $versionsList[$editingVersion] ?? ['label' => strtoupper($editingVersion)];
$isSuperAdminPrinter = \App\Core\Auth::isSuperAdmin();
$canAddPrinter = $isSuperAdminPrinter || \App\Core\Auth::can('printer_config', 'add');
$canEditPrinter = $isSuperAdminPrinter || \App\Core\Auth::can('printer_config', 'edit');
$canDeletePrinter = $isSuperAdminPrinter || \App\Core\Auth::can('printer_config', 'delete');
?>
<div class="container-fluid py-3">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark"><i class="bi bi-printer-fill text-danger me-2"></i>Sticker Printer Configuration</h4>
            <div class="text-muted small">Global printer-agnostic sticker dimensions &amp; alignment. Works with any USB, LAN, or Wi-Fi thermal/laser printer connected to your computer.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= \App\Core\Controller::url($basePath . '/test-print?v=' . rawurlencode($activeVersion) . '&_=' . time()) ?>" target="_blank" class="btn btn-outline-primary btn-sm fw-semibold">
                <i class="bi bi-upc-scan me-1"></i> Print Calibration Test Sheet
            </a>
            <?php if ($canEditPrinter): ?>
            <form method="POST" action="<?= \App\Core\Controller::url($basePath . '/reset') ?>" class="d-inline" onsubmit="return confirm('Reset <?= htmlspecialchars(strtoupper($editingVersion)) ?> sticker settings to 40 × 40 mm (2 stickers per row)?');">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="version" value="<?= htmlspecialchars($editingVersion) ?>">
                <button type="submit" class="btn btn-outline-secondary btn-sm fw-semibold">
                    <i class="bi bi-arrow-counterclockwise me-1"></i> Reset <?= htmlspecialchars(strtoupper($editingVersion)) ?>
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Version Profiles Switcher + Add Extra Version -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <span class="small fw-bold text-secondary text-uppercase" style="letter-spacing: 0.04em;">
            <i class="bi bi-layers me-1 text-primary"></i> Sticker Configuration Versions
        </span>
        <?php if ($canAddPrinter): ?>
        <form method="POST" action="<?= \App\Core\Controller::url($basePath . '/add-version') ?>" class="d-flex align-items-center gap-2">
            <?= \App\Core\Csrf::field() ?>
            <input type="text" name="version_label" class="form-control form-control-sm" style="width: 200px;" maxlength="80" placeholder="New version name (optional)">
            <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                <i class="bi bi-plus-circle me-1"></i> Add Version
            </button>
        </form>
        <?php endif; ?>
    </div>
    <div class="row g-3 mb-3">
        <?php foreach ($versionsList as $vKey => $vData):
            $vCfg = $vData['config'];
            $isActiveV = ($activeVersion === $vKey);
            $isEditingV = ($editingVersion === $vKey);
            $canDeleteV = count($versionsList) > 1;
        ?>
        <div class="col-md-6">
            <div class="card h-100 rounded-4 shadow-sm <?= $isEditingV ? 'border-2 border-primary' : 'border-0' ?>">
                <div class="card-body py-3 px-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge <?= $isActiveV ? 'bg-success' : 'bg-secondary bg-opacity-25 text-dark' ?>">
                                <?= $isActiveV ? 'ACTIVE' : strtoupper($vKey) ?>
                            </span>
                            <span class="fw-bold text-dark"><?= htmlspecialchars($vData['label']) ?></span>
                            <?php if ($isEditingV): ?>
                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Editing</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted mt-1">
                            <?= htmlspecialchars((string)$vCfg['sticker_width_mm']) ?> × <?= htmlspecialchars((string)$vCfg['sticker_height_mm']) ?> mm
                            · <?= (int)$vCfg['columns_per_row'] ?>-Up
                            · <?= ($vCfg['paper_mode'] ?? 'roll') === 'a4' ? 'A4 Sheet' : 'Thermal Roll' ?>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <a href="<?= \App\Core\Controller::url($basePath . '?version=' . $vKey) ?>" class="btn btn-sm <?= $isEditingV ? 'btn-primary' : 'btn-outline-primary' ?> fw-semibold">
                            <i class="bi bi-sliders me-1"></i> <?= $isEditingV ? ($canEditPrinter ? 'Editing' : 'Viewing') : ($canEditPrinter ? 'Edit' : 'View') ?>
                        </a>
                        <?php if (!$isActiveV && $canEditPrinter): ?>
                        <form method="POST" action="<?= \App\Core\Controller::url($basePath . '/activate') ?>" class="d-inline">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="hidden" name="version" value="<?= htmlspecialchars($vKey) ?>">
                            <button type="submit" class="btn btn-sm btn-success fw-semibold">
                                <i class="bi bi-check2-circle me-1"></i> Activate
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php if ($canDeleteV && $canDeletePrinter): ?>
                        <form method="POST" action="<?= \App\Core\Controller::url($basePath . '/delete-version') ?>" class="d-inline" onsubmit="return confirm('Delete <?= htmlspecialchars($vData['label']) ?> permanently?');">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="hidden" name="version" value="<?= htmlspecialchars($vKey) ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete version">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3">
        <!-- Left: Configuration Form -->
        <div class="col-lg-7">
            <form method="POST" action="<?= \App\Core\Controller::url($basePath . '/save') ?>" id="printerConfigForm" class="card border-0 shadow-sm rounded-4">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="version" value="<?= htmlspecialchars($editingVersion) ?>">
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-secondary">
                                Editing <?= htmlspecialchars(strtoupper($editingVersion)) ?> Profile Name
                                <?php if ($editingVersion === $activeVersion): ?>
                                    <span class="badge bg-success ms-1">Currently Active</span>
                                <?php endif; ?>
                            </label>
                            <input type="text" name="version_label" class="form-control form-control-sm" maxlength="80" value="<?= htmlspecialchars((string)($editingMeta['label'] ?? strtoupper($editingVersion))) ?>" placeholder="e.g. Version 1 (Roll Sticker) or Version 2 (Finished Goods)">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Paper / Roll Mode</label>
                            <select name="paper_mode" id="cfgPaperMode" class="form-select form-select-sm cfg-live">
                                <option value="roll" <?= $cfg['paper_mode'] === 'roll' ? 'selected' : '' ?>>Thermal / Die-Cut Sticker Roll</option>
                                <option value="a4" <?= $cfg['paper_mode'] === 'a4' ? 'selected' : '' ?>>A4 / Letter Sheet</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Page Size Mode (Rotation Fix)</label>
                            <select name="page_size_mode" id="cfgPageSizeMode" class="form-select form-select-sm cfg-live">
                                <option value="driver" <?= ($cfg['page_size_mode'] ?? 'driver') === 'driver' ? 'selected' : '' ?>>Use Printer Driver Paper (Prevents 90° Rotation)</option>
                                <option value="custom_mm" <?= ($cfg['page_size_mode'] ?? 'driver') === 'custom_mm' ? 'selected' : '' ?>>Force Exact mm @page Size</option>
                                <option value="a4" <?= ($cfg['page_size_mode'] ?? 'driver') === 'a4' ? 'selected' : '' ?>>A4 Portrait</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Content Rotation</label>
                            <select name="content_rotation" id="cfgRotation" class="form-select form-select-sm cfg-live">
                                <option value="0" <?= (int)($cfg['content_rotation'] ?? 0) === 0 ? 'selected' : '' ?>>0° (Normal Upright)</option>
                                <option value="90" <?= (int)($cfg['content_rotation'] ?? 0) === 90 ? 'selected' : '' ?>>90° Clockwise</option>
                                <option value="180" <?= (int)($cfg['content_rotation'] ?? 0) === 180 ? 'selected' : '' ?>>180°</option>
                                <option value="270" <?= (int)($cfg['content_rotation'] ?? 0) === 270 ? 'selected' : '' ?>>270° Counter-Clockwise</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-text" style="font-size:.72rem;">
                                For roll labels, match the TSC driver media to
                                <strong><?= htmlspecialchars((string)$pageDims['roll_page_width_mm']) ?> × <?= htmlspecialchars((string)$pageDims['roll_page_height_mm']) ?> mm</strong>
                                (calculated from sticker size, columns, gaps, and margins). For 90° rotation, check the driver orientation.
                                In Chrome, print at 100% scale with margins set to None.
                            </div>
                            <?php if (($cfg['paper_mode'] ?? 'roll') === 'roll' && (float)$pageDims['roll_page_width_mm'] > 108): ?>
                                <div class="text-danger small fw-semibold mt-1">
                                    This row needs <?= htmlspecialchars((string)$pageDims['roll_page_width_mm']) ?> mm of width, exceeding the TSC TE244's approximately 108 mm printable width. Set Stickers Per Row to 1.
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12"><hr class="my-1"></div>

                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Sticker Width (mm)</label>
                            <input type="number" step="0.01" min="15" max="150" name="sticker_width_mm" id="cfgWidth" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['sticker_width_mm']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Sticker Height (mm)</label>
                            <input type="number" step="0.01" min="15" max="150" name="sticker_height_mm" id="cfgHeight" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['sticker_height_mm']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-secondary">Stickers Per Row (Horizontal)</label>
                            <input type="number" step="1" min="1" max="8" name="columns_per_row" id="cfgCols" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['columns_per_row']) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Horizontal Gap Between Stickers (mm)</label>
                            <input type="number" step="0.01" min="0" max="20" name="horizontal_gap_mm" id="cfgHGap" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['horizontal_gap_mm']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Vertical Gap Between Rows (mm)</label>
                            <input type="number" step="0.01" min="0" max="20" name="vertical_gap_mm" id="cfgVGap" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['vertical_gap_mm']) ?>" required>
                        </div>

                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-12">
                            <div class="small fw-bold text-dark mb-1"><i class="bi bi-arrows-move text-danger me-1"></i> Page Margins &amp; Alignment Calibration (mm)</div>
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="form-label small text-muted mb-1">Top Margin</label>
                            <input type="number" step="0.01" min="0" max="25" name="page_margin_top_mm" id="cfgMTop" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['page_margin_top_mm']) ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small text-muted mb-1">Right Margin</label>
                            <input type="number" step="0.01" min="0" max="25" name="page_margin_right_mm" id="cfgMRight" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['page_margin_right_mm']) ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small text-muted mb-1">Bottom Margin</label>
                            <input type="number" step="0.01" min="0" max="25" name="page_margin_bottom_mm" id="cfgMBottom" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['page_margin_bottom_mm']) ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small text-muted mb-1">Left Margin</label>
                            <input type="number" step="0.01" min="0" max="25" name="page_margin_left_mm" id="cfgMLeft" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['page_margin_left_mm']) ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Horizontal Fine Offset X (mm)</label>
                            <input type="number" step="0.01" min="-15" max="15" name="offset_x_mm" id="cfgOffX" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['offset_x_mm']) ?>">
                            <div class="form-text" style="font-size:.72rem;">Negative shifts left (-), positive shifts right (+).</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Vertical Fine Offset Y (mm)</label>
                            <input type="number" step="0.01" min="-15" max="15" name="offset_y_mm" id="cfgOffY" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['offset_y_mm']) ?>">
                            <div class="form-text" style="font-size:.72rem;">Negative shifts up (-), positive shifts down (+).</div>
                        </div>

                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-12">
                            <div class="small fw-bold text-dark mb-1"><i class="bi bi-aspect-ratio text-danger me-1"></i> Dynamic QR, Content Box &amp; Extra Space Controls</div>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">QR Width (px)</label>
                            <input type="number" step="1" min="20" max="160" name="qr_width_px" id="cfgQrW" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['qr_width_px'] ?? $cfg['qr_size_px'])) ?>">
                            <input type="range" min="20" max="120" step="1" class="form-range cfg-slider mt-1" data-target="cfgQrW" value="<?= htmlspecialchars((string)($cfg['qr_width_px'] ?? $cfg['qr_size_px'])) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">QR Height (px)</label>
                            <input type="number" step="1" min="20" max="160" name="qr_height_px" id="cfgQrH" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['qr_height_px'] ?? $cfg['qr_size_px'])) ?>">
                            <input type="range" min="20" max="120" step="1" class="form-range cfg-slider mt-1" data-target="cfgQrH" value="<?= htmlspecialchars((string)($cfg['qr_height_px'] ?? $cfg['qr_size_px'])) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Content Width (mm, 0=Auto)</label>
                            <input type="number" step="0.01" min="0" max="150" name="content_width_mm" id="cfgContentW" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['content_width_mm'] ?? 0)) ?>">
                            <input type="range" min="0" max="80" step="0.01" class="form-range cfg-slider mt-1" data-target="cfgContentW" value="<?= htmlspecialchars((string)($cfg['content_width_mm'] ?? 0)) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Content Height (mm, 0=Auto)</label>
                            <input type="number" step="0.01" min="0" max="150" name="content_height_mm" id="cfgContentH" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['content_height_mm'] ?? 0)) ?>">
                            <input type="range" min="0" max="80" step="0.01" class="form-range cfg-slider mt-1" data-target="cfgContentH" value="<?= htmlspecialchars((string)($cfg['content_height_mm'] ?? 0)) ?>">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">QR-to-Text Space (px)</label>
                            <input type="number" step="0.01" min="0" max="24" name="qr_text_gap_px" id="cfgQrGap" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['qr_text_gap_px'] ?? 4)) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Inner Padding (mm)</label>
                            <input type="number" step="0.01" min="0" max="10" name="content_padding_mm" id="cfgPad" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['content_padding_mm'] ?? 0.8)) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Heading Font (px)</label>
                            <input type="number" step="0.01" min="5" max="24" name="heading_font_px" id="cfgHeadFont" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['heading_font_px'] ?? 8)) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Body Font (px)</label>
                            <input type="number" step="0.01" min="5" max="24" name="body_font_px" id="cfgBodyFont" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['body_font_px'] ?? 8)) ?>">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Line Height</label>
                            <input type="number" step="0.01" min="0.9" max="2.0" name="line_height" id="cfgLineH" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['line_height'] ?? 1.15)) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Global Font Scale (%)</label>
                            <input type="number" step="5" min="50" max="200" name="font_scale" id="cfgFont" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)$cfg['font_scale']) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Vertical Align Inside Box</label>
                            <select name="vertical_align" id="cfgVAlign" class="form-select form-select-sm cfg-live">
                                <option value="top" <?= ($cfg['vertical_align'] ?? 'top') === 'top' ? 'selected' : '' ?>>Top</option>
                                <option value="center" <?= ($cfg['vertical_align'] ?? 'top') === 'center' ? 'selected' : '' ?>>Center (Middle)</option>
                                <option value="bottom" <?= ($cfg['vertical_align'] ?? 'top') === 'bottom' ? 'selected' : '' ?>>Bottom</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end pb-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input cfg-live" type="checkbox" name="row_break_per_row" value="1" id="cfgRowBreak" <?= !empty($cfg['row_break_per_row']) ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="cfgRowBreak">Page Break Per Row</label>
                            </div>
                        </div>
                        <div class="col-md-3 d-flex align-items-end pb-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input cfg-live" type="checkbox" name="show_border" value="1" id="cfgBorder" <?= !empty($cfg['show_border']) ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="cfgBorder">Print Sticker Border</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Code Font Under QR (px)</label>
                            <input type="number" step="0.01" min="5" max="20" name="code_font_px" id="cfgCodeFont" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['code_font_px'] ?? 7.5)) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-secondary">Header-to-Body Gap (px)</label>
                            <input type="number" step="0.01" min="0" max="20" name="header_body_gap_px" id="cfgHeadGap" class="form-control form-control-sm cfg-live" value="<?= htmlspecialchars((string)($cfg['header_body_gap_px'] ?? 1)) ?>">
                        </div>
                        <div class="col-md-6 d-flex align-items-end pb-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="feed_after_print" value="1" id="cfgFeedAfter" <?= !empty($cfg['feed_after_print']) ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="cfgFeedAfter">Feed 1 Blank Row After Print (Push Sticker Out to Tear Bar)</label>
                            </div>
                        </div>

                        <div class="col-12"><hr class="my-1"></div>
                        <div class="col-12">
                            <div class="small fw-bold text-dark mb-1"><i class="bi bi-toggles text-danger me-1"></i> Sticker Element Visibility, X/Y Offset &amp; Text Wrapping</div>
                        </div>
                        <?php
                        $visToggles = [
                            'show_header'         => ['label' => 'Top Header', 'ox' => 'header_offset_x_mm', 'oy' => 'header_offset_y_mm'],
                            'show_qr_frame'       => ['label' => 'QR Box Frame', 'ox' => 'qr_offset_x_mm', 'oy' => 'qr_offset_y_mm'],
                            'show_code_under_qr'  => ['label' => 'Code Under QR', 'ox' => 'code_offset_x_mm', 'oy' => 'code_offset_y_mm'],
                            'show_brand'          => ['label' => 'Brand / Title', 'ox' => 'brand_offset_x_mm', 'oy' => 'brand_offset_y_mm'],
                            'show_product_name'   => ['label' => 'Product Name', 'ox' => 'product_offset_x_mm', 'oy' => 'product_offset_y_mm'],
                            'show_attributes'     => ['label' => 'Size / Color / Attrs', 'ox' => 'attrs_offset_x_mm', 'oy' => 'attrs_offset_y_mm'],
                            'show_mrp'            => ['label' => 'MRP Price', 'ox' => 'mrp_offset_x_mm', 'oy' => 'mrp_offset_y_mm'],
                            'show_discount_price' => ['label' => 'Discount / Sale Price', 'ox' => 'discount_offset_x_mm', 'oy' => 'discount_offset_y_mm'],
                            'wrap_long_text'      => ['label' => 'Wrap Long Text (No ...)', 'ox' => null, 'oy' => null],
                        ];
                        foreach ($visToggles as $vKey => $vMeta):
                            $vId = 'vis_' . $vKey;
                            $vChecked = !array_key_exists($vKey, $cfg) || !empty($cfg[$vKey]);
                            $oxKey = $vMeta['ox'];
                            $oyKey = $vMeta['oy'];
                        ?>
                        <div class="col-12 col-md-4">
                            <div class="border rounded-3 p-2 bg-light-subtle h-100">
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input cfg-live" type="checkbox" name="<?= htmlspecialchars($vKey) ?>" value="1" id="<?= htmlspecialchars($vId) ?>" <?= $vChecked ? 'checked' : '' ?>>
                                    <label class="form-check-label small fw-semibold" for="<?= htmlspecialchars($vId) ?>"><?= htmlspecialchars($vMeta['label']) ?></label>
                                </div>
                                <?php if ($oxKey && $oyKey): ?>
                                <div class="row g-1 mt-1">
                                    <div class="col-6">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text px-1" style="font-size:0.7rem;">X</span>
                                            <input type="number" step="0.01" min="-15" max="15" name="<?= htmlspecialchars($oxKey) ?>" id="cfg_<?= htmlspecialchars($oxKey) ?>" class="form-control form-control-sm px-1 cfg-live" value="<?= htmlspecialchars((string)($cfg[$oxKey] ?? 0)) ?>" title="X Offset (mm)">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text px-1" style="font-size:0.7rem;">Y</span>
                                            <input type="number" step="0.01" min="-15" max="15" name="<?= htmlspecialchars($oyKey) ?>" id="cfg_<?= htmlspecialchars($oyKey) ?>" class="form-control form-control-sm px-1 cfg-live" value="<?= htmlspecialchars((string)($cfg[$oyKey] ?? 0)) ?>" title="Y Offset (mm)">
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="card-footer bg-light px-4 py-3 d-flex justify-content-between align-items-center">
                    <div class="small text-muted">
                        Computed Roll Row Size: <strong id="computedRollDims"><?= htmlspecialchars($pageDims['roll_page_width_mm'] . ' × ' . $pageDims['roll_page_height_mm'] . ' mm') ?></strong>
                    </div>
                    <?php if ($canEditPrinter): ?>
                    <button type="submit" class="btn btn-danger fw-semibold px-4" style="background:#881337; border-color:#881337;">
                        <i class="bi bi-check2-circle me-1"></i> Save Global Printer Config
                    </button>
                    <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary border px-3 py-2">
                        <i class="bi bi-eye me-1"></i> View-only access
                    </span>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Right: Live 1:1 Alignment Preview -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold small text-dark"><i class="bi bi-eye me-1 text-danger"></i> Live Row Alignment Preview</span>
                    <span class="badge bg-secondary-subtle text-dark" id="previewBadge"><?= (int)$cfg['columns_per_row'] ?>-Up &bull; <?= (float)$cfg['sticker_width_mm'] ?>×<?= (float)$cfg['sticker_height_mm'] ?> mm</span>
                </div>
                <div class="card-body d-flex flex-column align-items-center justify-content-center bg-light p-4">
                    <div id="liveRollWrapper" style="background:#fff; border:1px dashed #94a3b8; box-shadow:0 2px 8px rgba(0,0,0,.08); overflow:hidden;">
                        <div id="liveRowGrid" style="display:grid;"></div>
                    </div>
                    <div class="mt-3 small text-muted text-center">
                        Tip: In your browser's Print dialog, set <strong>Scale = 100% (Default)</strong> and <strong>Margins = None</strong>. Select any connected printer—no code changes needed.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function updateLivePreview() {
        const w = parseFloat(document.getElementById('cfgWidth').value) || 40;
        const h = parseFloat(document.getElementById('cfgHeight').value) || 40;
        const cols = Math.max(1, parseInt(document.getElementById('cfgCols').value || '2', 10));
        const hGap = parseFloat(document.getElementById('cfgHGap').value) || 0;
        const mTop = parseFloat(document.getElementById('cfgMTop').value) || 0;
        const mRight = parseFloat(document.getElementById('cfgMRight').value) || 0;
        const mBottom = parseFloat(document.getElementById('cfgMBottom').value) || 0;
        const mLeft = parseFloat(document.getElementById('cfgMLeft').value) || 0;
        const offX = parseFloat(document.getElementById('cfgOffX').value) || 0;
        const offY = parseFloat(document.getElementById('cfgOffY').value) || 0;
        const qrW = parseInt(document.getElementById('cfgQrW').value || '44', 10);
        const qrH = parseInt(document.getElementById('cfgQrH').value || '44', 10);
        const qrGapRaw = parseFloat(document.getElementById('cfgQrGap').value);
        const qrGap = Number.isNaN(qrGapRaw) ? 4 : qrGapRaw;
        const cW = parseFloat(document.getElementById('cfgContentW').value) || 0;
        const cH = parseFloat(document.getElementById('cfgContentH').value) || 0;
        const pad = parseFloat(document.getElementById('cfgPad').value) || 0;
        const headFont = parseFloat(document.getElementById('cfgHeadFont').value) || 8;
        const bodyFont = parseFloat(document.getElementById('cfgBodyFont').value) || 8;
        const codeFont = parseFloat(document.getElementById('cfgCodeFont')?.value || '7.5') || 7.5;
        const headGapRaw = parseFloat(document.getElementById('cfgHeadGap')?.value);
        const headGap = Number.isNaN(headGapRaw) ? 1 : headGapRaw;
        const lineH = parseFloat(document.getElementById('cfgLineH').value) || 1.15;
        const vAlign = document.getElementById('cfgVAlign')?.value || 'top';
        const fontScale = parseInt(document.getElementById('cfgFont').value || '100', 10);
        const border = document.getElementById('cfgBorder').checked;
        const showHeader = document.getElementById('vis_show_header')?.checked ?? true;
        const showQrFrame = document.getElementById('vis_show_qr_frame')?.checked ?? true;
        const showCode = document.getElementById('vis_show_code_under_qr')?.checked ?? true;
        const showBrand = document.getElementById('vis_show_brand')?.checked ?? true;
        const showProd = document.getElementById('vis_show_product_name')?.checked ?? true;
        const showAttrs = document.getElementById('vis_show_attributes')?.checked ?? true;
        const showMrp = document.getElementById('vis_show_mrp')?.checked ?? true;
        const showDisc = document.getElementById('vis_show_discount_price')?.checked ?? true;
        const wrapText = document.getElementById('vis_wrap_long_text')?.checked ?? true;
        const elOff = (id) => parseFloat(document.getElementById(id)?.value || '0') || 0;
        const hX = elOff('cfg_header_offset_x_mm'), hY = elOff('cfg_header_offset_y_mm');
        const qX = elOff('cfg_qr_offset_x_mm'), qY = elOff('cfg_qr_offset_y_mm');
        const cX = elOff('cfg_code_offset_x_mm'), cY = elOff('cfg_code_offset_y_mm');
        const bX = elOff('cfg_brand_offset_x_mm'), bY = elOff('cfg_brand_offset_y_mm');
        const pX = elOff('cfg_product_offset_x_mm'), pY = elOff('cfg_product_offset_y_mm');
        const aX = elOff('cfg_attrs_offset_x_mm'), aY = elOff('cfg_attrs_offset_y_mm');
        const mX = elOff('cfg_mrp_offset_x_mm'), mY = elOff('cfg_mrp_offset_y_mm');
        const dX = elOff('cfg_discount_offset_x_mm'), dY = elOff('cfg_discount_offset_y_mm');

        const rowW = (cols * w) + ((cols - 1) * hGap) + mLeft + mRight;
        const rowH = h + mTop + mBottom;

        document.getElementById('computedRollDims').textContent = `${rowW.toFixed(1)} × ${rowH.toFixed(1)} mm`;
        document.getElementById('previewBadge').textContent = `${cols}-Up • ${w}×${h} mm`;

        const wrap = document.getElementById('liveRollWrapper');
        wrap.style.padding = `${mTop}mm ${mRight}mm ${mBottom}mm ${mLeft}mm`;

        const grid = document.getElementById('liveRowGrid');
        grid.style.gridTemplateColumns = `repeat(${cols}, ${w}mm)`;
        grid.style.columnGap = `${hGap}mm`;
        grid.style.transform = '';
        grid.innerHTML = '';

        const scaledHead = (headFont * fontScale / 100).toFixed(1);
        const scaledBody = (bodyFont * fontScale / 100).toFixed(1);
        const scaledCode = (codeFont * fontScale / 100).toFixed(1);
        const wrapCss = 'white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:100%;';
        for (let i = 1; i <= cols; i++) {
            const card = document.createElement('div');
            card.style.width = `${w}mm`;
            card.style.height = `${h}mm`;
            card.style.boxSizing = 'border-box';
            card.style.border = border ? '1px solid #0f172a' : '1px dotted #cbd5e1';
            card.style.padding = `${pad}mm`;
            card.style.display = 'flex';
            card.style.flexDirection = 'column';
            card.style.justifyContent = vAlign === 'center' ? 'center' : (vAlign === 'bottom' ? 'flex-end' : 'flex-start');
            card.style.overflow = 'hidden';
            card.style.background = '#fff';

            const innerW = cW > 0 ? `${cW}mm` : '100%';
            const innerH = cH > 0 ? `${cH}mm` : 'auto';
            const frameCss = '';
            const innerOverflow = (cW > 0 || cH > 0) ? 'overflow:hidden;' : 'overflow:visible;';
            card.innerHTML = `
                <div style="width:${innerW}; height:${innerH}; ${innerOverflow} position:relative; left:${offX}mm; top:${offY}mm;">
                    ${showHeader ? `<div style="position:relative; left:${hX}mm; top:${hY}mm; font-weight:700; font-size:${scaledHead}px; line-height:${lineH}; color:#475569; border-bottom:1px solid #e2e8f0; padding-bottom:1px; margin-bottom:${headGap}px; ${wrapCss}">GRM MATERNITY #${i}</div>` : ''}
                    <div style="display:flex; align-items:stretch; gap:${qrGap}px;">
                        <div style="display:flex; flex-direction:column; align-items:center; flex-shrink:0;">
                            <div style="position:relative; left:${qX}mm; top:${qY}mm; ${frameCss}">
                                <div style="width:${qrW}px; height:${qrH}px; background:#0f172a; color:#fff; display:flex; align-items:center; justify-content:center; font-size:8px;">QR</div>
                            </div>
                            ${showCode ? `<div style="position:relative; left:${cX}mm; top:${cY}mm; font-family:monospace; font-weight:700; font-size:${scaledCode}px; line-height:${lineH}; margin-top:2px; text-align:center;">COT-L-FO</div>` : ''}
                        </div>
                        <div style="display:flex; flex-direction:column; gap:2px; align-self:stretch; min-width:0; flex:1; font-size:${scaledBody}px; line-height:${lineH};">
                            ${showBrand ? `<div style="position:relative; left:${bX}mm; top:${bY}mm; font-weight:800; color:#881337; font-size:${scaledHead}px; ${wrapCss}">MANGALAM PRODUCTION</div>` : ''}
                            ${showProd ? `<div style="position:relative; left:${pX}mm; top:${pY}mm; font-weight:600; color:#1e293b; ${wrapCss}">COTTON</div>` : ''}
                            ${showAttrs ? `<div style="position:relative; left:${aX}mm; top:${aY}mm; font-weight:700; color:#0f172a; ${wrapCss}">LAVENDER / FOX L26</div>` : ''}
                            <div style="display:flex; align-items:baseline; justify-content:space-between; gap:4px; width:100%; margin-top:auto;">
                                ${showMrp ? `<div style="position:relative; left:${mX}mm; top:${mY}mm; color:#64748b; text-decoration:line-through; white-space:nowrap;">MRP: ₹3,500</div>` : '<div style="visibility:hidden;"></div>'}
                                ${showDisc ? `<div style="position:relative; left:${dX}mm; top:${dY}mm; font-weight:800; color:#15803d; margin-left:auto; text-align:right; white-space:nowrap; flex-shrink:0;">${showMrp ? '₹3,000' : 'MRP: ₹3,000'}</div>` : ''}
                            </div>
                        </div>
                    </div>
                </div>
            `;
            grid.appendChild(card);
        }
    }

    document.querySelectorAll('.cfg-slider').forEach(slider => {
        slider.addEventListener('input', () => {
            const target = document.getElementById(slider.dataset.target);
            if (target) {
                target.value = slider.value;
                updateLivePreview();
            }
        });
    });

    document.querySelectorAll('.cfg-live').forEach(el => {
        el.addEventListener('input', () => {
            const slider = document.querySelector(`.cfg-slider[data-target="${el.id}"]`);
            if (slider) slider.value = el.value;
            updateLivePreview();
        });
        el.addEventListener('change', updateLivePreview);
    });
    updateLivePreview();
});
</script>
