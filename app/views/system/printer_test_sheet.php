<?php
$cfg = $config;
$dims = $pageDims;
$cols = max(1, (int)$cfg['columns_per_row']);
$w = (float)$cfg['sticker_width_mm'];
$h = (float)$cfg['sticker_height_mm'];
$hGap = (float)$cfg['horizontal_gap_mm'];
$vGap = (float)$cfg['vertical_gap_mm'];
$qrW = (int)($cfg['qr_width_px'] ?? $cfg['qr_size_px']);
$qrH = (int)($cfg['qr_height_px'] ?? $cfg['qr_size_px']);
$qrGenSize = max(20, min($qrW, $qrH));
$qrGap = (float)($cfg['qr_text_gap_px'] ?? 4);
$padMm = (float)($cfg['content_padding_mm'] ?? 0.8);
$cW = (float)($cfg['content_width_mm'] ?? 0);
$cH = (float)($cfg['content_height_mm'] ?? 0);
$fontScale = (int)$cfg['font_scale'];
$headFontPx = round(((float)($cfg['heading_font_px'] ?? 8)) * $fontScale / 100, 1);
$bodyFontPx = round(((float)($cfg['body_font_px'] ?? 8)) * $fontScale / 100, 1);
$codeFontPx = round(((float)($cfg['code_font_px'] ?? 7.5)) * $fontScale / 100, 1);
$headGapPx = (float)($cfg['header_body_gap_px'] ?? 1);
$lineHeight = (float)($cfg['line_height'] ?? 1.15);
$wrapText = !isset($cfg['wrap_long_text']) || !empty($cfg['wrap_long_text']);
$showHeader = !isset($cfg['show_header']) || !empty($cfg['show_header']);
$showQrFrame = !isset($cfg['show_qr_frame']) || !empty($cfg['show_qr_frame']);
$showCode = !isset($cfg['show_code_under_qr']) || !empty($cfg['show_code_under_qr']);
$showBrand = !isset($cfg['show_brand']) || !empty($cfg['show_brand']);
$showProd = !isset($cfg['show_product_name']) || !empty($cfg['show_product_name']);
$showAttrs = !isset($cfg['show_attributes']) || !empty($cfg['show_attributes']);
$showMrp = !isset($cfg['show_mrp']) || !empty($cfg['show_mrp']);
$showDisc = !isset($cfg['show_discount_price']) || !empty($cfg['show_discount_price']);
$showExpiry = !isset($cfg['show_expiry_date']) || !empty($cfg['show_expiry_date']);
$vAlign = (string)($cfg['vertical_align'] ?? 'top');
$justifyCss = $vAlign === 'center' ? 'center' : ($vAlign === 'bottom' ? 'flex-end' : 'flex-start');
$rot = (int)($cfg['content_rotation'] ?? 0);
$borderCss = !empty($cfg['show_border']) ? '1px solid #000' : 'none';
$rowBreak = !empty($cfg['row_break_per_row']) && (($cfg['paper_mode'] ?? 'roll') === 'roll');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Sticker Printer Calibration Test Sheet</title>
    <style>
        @page {
            <?php if (!empty($dims['css_page_size'])): ?>
            size: <?= htmlspecialchars($dims['css_page_size']) ?>;
            <?php endif; ?>
            margin: <?= (float)$cfg['page_margin_top_mm'] ?>mm <?= (float)$cfg['page_margin_right_mm'] ?>mm <?= (float)$cfg['page_margin_bottom_mm'] ?>mm <?= (float)$cfg['page_margin_left_mm'] ?>mm;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px;
            font-family: Arial, Helvetica, sans-serif;
            background: #f1f5f9;
        }
        .toolbar {
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
        }
        .btn { padding: 6px 14px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; cursor: pointer; font-weight: 600; }
        .btn-primary { background: #881337; color: #fff; border-color: #881337; }
        .sheet {
            display: flex;
            flex-direction: column;
            gap: <?= $vGap ?>mm;
            width: max-content;
            background: #fff;
        }
        .sticker-row {
            display: flex;
            flex-direction: row;
            flex-wrap: nowrap;
            gap: <?= $hGap ?>mm;
            width: max-content;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .sticker {
            width: <?= $w ?>mm;
            height: <?= $h ?>mm;
            flex: 0 0 <?= $w ?>mm;
            border: 1px dashed #94a3b8;
            padding: <?= $padMm ?>mm;
            display: flex;
            flex-direction: column;
            justify-content: <?= $justifyCss ?>;
            position: relative;
            overflow: hidden;
            page-break-inside: avoid;
            break-inside: avoid;
            <?php if ($rot !== 0): ?>
            transform: rotate(<?= $rot ?>deg);
            <?php endif; ?>
        }
        .sticker-content {
            display: block;
            position: relative;
            left: <?= (float)$cfg['offset_x_mm'] ?>mm;
            top: <?= (float)$cfg['offset_y_mm'] ?>mm;
            width: <?= $cW > 0 ? ($cW . 'mm') : '100%' ?>;
            height: <?= $cH > 0 ? ($cH . 'mm') : 'auto' ?>;
            overflow: <?= ($cW > 0 || $cH > 0) ? 'hidden' : 'visible' ?>;
        }
        .top { position: relative; left: <?= (float)($cfg['header_offset_x_mm'] ?? 0) ?>mm; top: <?= (float)($cfg['header_offset_y_mm'] ?? 0) ?>mm; font-weight: 700; font-size: <?= $headFontPx ?>px; line-height: <?= $lineHeight ?>; margin-bottom: <?= $headGapPx ?>px; padding-bottom: 1px; border-bottom: 1px solid #e2e8f0; color: #475569; text-transform: uppercase; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .mid { display: flex; align-items: stretch; gap: <?= $qrGap ?>px; }
        .qr-col { display: flex; flex-direction: column; align-items: center; flex-shrink: 0; }
        .qr-frame { position: relative; left: <?= (float)($cfg['qr_offset_x_mm'] ?? 0) ?>mm; top: <?= (float)($cfg['qr_offset_y_mm'] ?? 0) ?>mm; }
        .qr-box { width: <?= $qrW ?>px; height: <?= $qrH ?>px; }
        .qr-box img, .qr-box canvas { width: <?= $qrW ?>px !important; height: <?= $qrH ?>px !important; display: block; }
        .qr-code-txt { position: relative; left: <?= (float)($cfg['code_offset_x_mm'] ?? 0) ?>mm; top: <?= (float)($cfg['code_offset_y_mm'] ?? 0) ?>mm; font-family: monospace; font-weight: 700; font-size: <?= $codeFontPx ?>px; line-height: <?= $lineHeight ?>; margin-top: 1px; color: #000; }
        .info { display: flex; flex-direction: column; min-width: 0; flex: 1; align-self: stretch; font-size: <?= $bodyFontPx ?>px; line-height: <?= $lineHeight ?>; }
        .info-line { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
        .price-row { display: flex; align-items: baseline; justify-content: space-between; gap: 4px; width: 100%; margin-top: auto; }
        @media print {
            body { background: #fff !important; padding: 0 !important; margin: 0 !important; }
            .toolbar { display: none !important; }
            .sheet { gap: <?= $rowBreak ? 0 : $vGap ?>mm !important; }
            <?php if ($rowBreak): ?>
            .sticker-row {
                max-height: <?= max(10, $h - 1) ?>mm !important;
                overflow: hidden !important;
                page-break-after: always;
                break-after: page;
            }
            .sticker-row:last-child {
                page-break-after: auto;
                break-after: auto;
            }
            <?php endif; ?>
            .sticker { height: <?= max(10, $h - 1.5) ?>mm !important; max-height: <?= $h ?>mm !important; border: <?= $borderCss ?> !important; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <strong>Calibration Test Sheet</strong> &bull; <?= $cols ?>-Up &bull; <?= $w ?>×<?= $h ?> mm &bull; QR: <?= $qrW ?>×<?= $qrH ?>px &bull; Mode: <?= htmlspecialchars(strtoupper($cfg['page_size_mode'] ?? 'driver')) ?>
        </div>
        <div>
            <button type="button" class="btn" onclick="window.close()">Close</button>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print Test Sheet</button>
        </div>
    </div>

    <div class="sheet">
        <?php for ($r = 0; $r < 2; $r++): ?>
            <div class="sticker-row">
                <?php for ($c = 1; $c <= $cols; $c++):
                    $i = ($r * $cols) + $c;
                ?>
                    <div class="sticker">
                        <div class="sticker-content">
                            <?php if ($showHeader): ?>
                                <div class="top">GRM MATERNITY #<?= $i ?></div>
                            <?php endif; ?>
                            <div class="mid">
                                <div class="qr-col">
                                    <div class="qr-frame">
                                        <div class="qr-box" data-code="COT-P-PR-<?= $i ?>"></div>
                                    </div>
                                    <?php if ($showCode): ?>
                                        <div class="qr-code-txt">COT-L-FO</div>
                                    <?php endif; ?>
                                </div>
                                <div class="info">
                                    <?php if ($showBrand): ?>
                                        <div class="info-line" style="position:relative; left:<?= (float)($cfg['brand_offset_x_mm'] ?? 0) ?>mm; top:<?= (float)($cfg['brand_offset_y_mm'] ?? 0) ?>mm; font-weight:800; color:#881337; font-size:<?= $headFontPx ?>px;">MANGALAM PRODUCTION</div>
                                    <?php endif; ?>
                                    <?php if ($showProd): ?>
                                        <div class="info-line" style="position:relative; left:<?= (float)($cfg['product_offset_x_mm'] ?? 0) ?>mm; top:<?= (float)($cfg['product_offset_y_mm'] ?? 0) ?>mm; font-weight:600;">COTTON</div>
                                    <?php endif; ?>
                                    <?php if ($showAttrs): ?>
                                        <div class="info-line" style="position:relative; left:<?= (float)($cfg['attrs_offset_x_mm'] ?? 0) ?>mm; top:<?= (float)($cfg['attrs_offset_y_mm'] ?? 0) ?>mm; font-weight:700;">LAVENDER / FOX L26</div>
                                    <?php endif; ?>
                                    <?php if ($showExpiry): ?>
                                        <div class="info-line" style="position:relative; left:<?= (float)($cfg['expiry_offset_x_mm'] ?? 0) ?>mm; top:<?= (float)($cfg['expiry_offset_y_mm'] ?? 0) ?>mm; font-weight:600; color:#475569;">L26</div>
                                    <?php endif; ?>
                                    <div class="price-row">
                                    <?php if ($showMrp): ?>
                                        <div style="position:relative; left:<?= (float)($cfg['mrp_offset_x_mm'] ?? 0) ?>mm; top:<?= (float)($cfg['mrp_offset_y_mm'] ?? 0) ?>mm; color:#64748b; text-decoration:line-through; white-space:nowrap;">MRP: ₹3,500</div>
                                    <?php else: ?>
                                        <div style="visibility:hidden;"></div>
                                    <?php endif; ?>
                                    <?php if ($showDisc): ?>
                                        <div style="position:relative; left:<?= (float)($cfg['discount_offset_x_mm'] ?? 0) ?>mm; top:<?= (float)($cfg['discount_offset_y_mm'] ?? 0) ?>mm; font-weight:800; color:#15803d; margin-left:auto; text-align:right; white-space:nowrap; flex-shrink:0;"><?= $showMrp ? '₹3,000' : 'MRP: ₹3,000' ?></div>
                                    <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endfor; ?>
            </div>
        <?php endfor; ?>
        <?php if (!empty($cfg['feed_after_print'])): ?>
            <div class="sticker-row" style="visibility:hidden;">
                <div class="sticker" style="border:none !important;"><div class="sticker-content">&nbsp;</div></div>
            </div>
        <?php endif; ?>
    </div>

    <script src="<?= \App\Core\Controller::url('/assets/js/qrcode.min.js') ?>"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.qr-box').forEach(el => {
                new QRCode(el, { text: el.dataset.code, width: <?= $qrGenSize ?>, height: <?= $qrGenSize ?> });
            });
        });
    </script>
</body>
</html>
