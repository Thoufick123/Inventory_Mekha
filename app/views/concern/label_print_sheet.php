<?php
$printerVersionsMeta = \App\Services\StickerPrinterConfigService::getVersionsMeta();
$activePrinterVersion = $printerVersionsMeta['active_version'];
$printerProfileOptions = [];
foreach ($printerVersionsMeta['versions'] as $versionKey => $versionData) {
    if (!empty($versionData['saved']) || $versionKey === $activePrinterVersion) {
        $printerProfileOptions[$versionKey] = $versionData;
    }
}
if (empty($printerProfileOptions)) {
    $printerProfileOptions[$activePrinterVersion] = [
        'key' => $activePrinterVersion,
        'label' => strtoupper($activePrinterVersion),
        'config' => \App\Services\StickerPrinterConfigService::getConfig(),
        'saved' => false,
    ];
}
$printerCfg = $printerProfileOptions[$activePrinterVersion]['config']
    ?? \App\Services\StickerPrinterConfigService::getConfig();
$globalPrinterCfg = \App\Services\StickerPrinterConfigService::getConfig();
$printerProfilePayload = [];
foreach ($printerProfileOptions as $versionKey => $versionData) {
    $versionConfig = \App\Services\StickerPrinterConfigService::normalize($versionData['config']);
    $versionConfig['show_header'] = !empty($globalPrinterCfg['show_header']) ? 1 : 0;
    $printerProfileOptions[$versionKey]['config']['show_header'] = $versionConfig['show_header'];
    $printerProfilePayload[$versionKey] = [
        'label' => (string) $versionData['label'],
        'config' => $versionConfig,
        'dimensions' => \App\Services\StickerPrinterConfigService::getComputedPageDimensions($versionConfig),
    ];
}
$cfgCols = max(1, (int) $printerCfg['columns_per_row']);
$cfgW = (float) $printerCfg['sticker_width_mm'];
$cfgH = (float) $printerCfg['sticker_height_mm'];
$printerConfigUrl = \App\Core\Controller::url(\App\Core\Auth::isSuperAdmin() ? '/admin/printer-config' : '/m/printer-config');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Print Labels - GRM Inventory') ?></title>
    <link rel="stylesheet" href="<?= \App\Core\Controller::url('/assets/css/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= \App\Core\Controller::url('/assets/css/bootstrap-icons.min.css') ?>">
    <style>
        body {
            background-color: #f1f5f9;
            margin: 0;
            padding: 1.5rem;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #0f172a;
        }
        .print-toolbar {
            background: #ffffff;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }
        .label-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            max-width: 980px;
            margin: 0 auto;
        }
        .label-grid.thermal-mode {
            grid-template-columns: 1fr;
            max-width: 420px;
            gap: 16px;
        }
        <?php
        foreach ($printerProfileOptions as $profileKey => $profileData):
            $profileCfg = $profileData['config'];
            $profileCols = max(1, (int) $profileCfg['columns_per_row']);
            $profileW = (float) $profileCfg['sticker_width_mm'];
            $profileH = (float) $profileCfg['sticker_height_mm'];
            $profileHGap = (float) $profileCfg['horizontal_gap_mm'];
            $profileVGap = (float) $profileCfg['vertical_gap_mm'];
            $profileQrW = (int) ($profileCfg['qr_width_px'] ?? $profileCfg['qr_size_px']);
            $profileQrH = (int) ($profileCfg['qr_height_px'] ?? $profileCfg['qr_size_px']);
            $profileQrGap = (float) $profileCfg['qr_text_gap_px'];
            $profilePadMm = (float) $profileCfg['content_padding_mm'];
            $profileCW = (float) $profileCfg['content_width_mm'];
            $profileCH = (float) $profileCfg['content_height_mm'];
            $profileScale = (int) $profileCfg['font_scale'];
            $profileHeadFontPx = round((float) $profileCfg['heading_font_px'] * $profileScale / 100, 1);
            $profileBodyFontPx = round((float) $profileCfg['body_font_px'] * $profileScale / 100, 1);
            $profileCodeFontPx = round((float) $profileCfg['code_font_px'] * $profileScale / 100, 1);
            $profileHeadGapPx = (float) $profileCfg['header_body_gap_px'];
            $profileLineH = (float) $profileCfg['line_height'];
            $profileJustify = $profileCfg['vertical_align'] === 'center'
                ? 'center'
                : ($profileCfg['vertical_align'] === 'bottom' ? 'flex-end' : 'flex-start');
            $profileSelector = '.label-grid.configured-mode[data-printer-version="' . htmlspecialchars((string) $profileKey, ENT_QUOTES, 'UTF-8') . '"]';
            ?>
        <?= $profileSelector ?> {
            grid-template-columns: repeat(<?= $profileCols ?>, <?= $profileW ?>mm);
            column-gap: <?= $profileHGap ?>mm;
            row-gap: <?= $profileVGap ?>mm;
            max-width: max-content;
            margin: 0 auto;
        }
        <?= $profileSelector ?> .label-sticker {
            width: <?= $profileW ?>mm !important;
            height: <?= $profileH ?>mm !important;
            min-height: <?= $profileH ?>mm !important;
            padding: <?= $profilePadMm ?>mm !important;
            justify-content: <?= $profileJustify ?> !important;
            border-radius: 4px !important;
            overflow: hidden;
            font-size: <?= $profileBodyFontPx ?>px;
            line-height: <?= $profileLineH ?>;
        }
        <?= $profileSelector ?> .label-sticker > * {
            position: relative;
            left: <?= (float) $profileCfg['offset_x_mm'] ?>mm;
            top: <?= (float) $profileCfg['offset_y_mm'] ?>mm;
        }
        <?= $profileSelector ?> .pa-label-concern-header,
        <?= $profileSelector ?> .pa-label-header,
        <?= $profileSelector ?> .label-header-bar {
            <?php if (empty($profileCfg['show_header'])): ?>display: none !important;<?php endif; ?>
        }
        <?= $profileSelector ?> .pa-label-concern-header,
        <?= $profileSelector ?> .pa-label-header,
        <?= $profileSelector ?> .label-header-bar {
            position: relative !important;
            left: <?= (float) $profileCfg['header_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['header_offset_y_mm'] ?>mm !important;
            font-size: <?= $profileHeadFontPx ?>px !important;
            line-height: <?= $profileLineH ?> !important;
            text-align: left !important;
            letter-spacing: normal !important;
            padding-bottom: 1px !important;
            margin-bottom: <?= $profileHeadGapPx ?>px !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            max-width: 100% !important;
        }
        <?= $profileSelector ?> .label-divider {
            <?php if (empty($profileCfg['show_header'])): ?>display: none !important;<?php endif; ?>
            margin: <?= $profileHeadGapPx ?>px 0 !important;
        }
        <?= $profileSelector ?> .pa-label-qr-frame {
            padding: 0 !important;
            border: <?= !empty($profileCfg['show_qr_frame']) ? '1px solid #000000' : 'none' ?> !important;
            position: relative !important;
            left: <?= (float) $profileCfg['qr_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['qr_offset_y_mm'] ?>mm !important;
        }
        <?= $profileSelector ?> .pa-label-qr-frame .label-qr-box,
        <?= $profileSelector ?> .pa-label-qr-frame .label-qr-box img,
        <?= $profileSelector ?> .pa-label-qr-frame .label-qr-box canvas,
        <?= $profileSelector ?> .qr-container,
        <?= $profileSelector ?> .qr-container img,
        <?= $profileSelector ?> .qr-container canvas {
            width: <?= $profileQrW ?>px !important;
            height: <?= $profileQrH ?>px !important;
        }
        <?= $profileSelector ?> .pa-label-body,
        <?= $profileSelector ?> .label-body-content {
            flex: 0 0 auto !important;
            justify-content: flex-start !important;
            gap: <?= $profileQrGap ?>px !important;
            padding: 0 !important;
            border-bottom: none !important;
            <?php if ($profileCW > 0): ?>width: <?= $profileCW ?>mm !important;<?php endif; ?>
            <?php if ($profileCH > 0): ?>height: <?= $profileCH ?>mm !important;<?php endif; ?>
            align-items: stretch !important;
        }
        <?= $profileSelector ?> .pa-label-info-col {
            display: flex !important;
            flex-direction: column !important;
            min-width: 0 !important;
            flex: 1 !important;
            align-self: stretch !important;
        }
        <?= $profileSelector ?> .pa-label-price-row {
            display: flex !important;
            align-items: baseline !important;
            justify-content: space-between !important;
            gap: 4px !important;
            width: 100% !important;
            margin-top: auto !important;
        }
        <?= $profileSelector ?> .pa-label-code-text {
            <?php if (empty($profileCfg['show_code_under_qr'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['code_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['code_offset_y_mm'] ?>mm !important;
            margin-top: 2px !important;
            font-size: <?= $profileCodeFontPx ?>px !important;
            line-height: <?= $profileLineH ?> !important;
        }
        <?= $profileSelector ?> .pa-label-brand,
        <?= $profileSelector ?> .concern-name-text {
            <?php if (empty($profileCfg['show_brand'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['brand_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['brand_offset_y_mm'] ?>mm !important;
            font-size: <?= $profileHeadFontPx ?>px !important;
            line-height: <?= $profileLineH ?> !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            max-width: 100% !important;
        }
        <?= $profileSelector ?> .pa-label-product {
            <?php if (empty($profileCfg['show_product_name'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['product_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['product_offset_y_mm'] ?>mm !important;
        }
        <?= $profileSelector ?> .pa-label-attrs {
            <?php if (empty($profileCfg['show_attributes'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['attrs_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['attrs_offset_y_mm'] ?>mm !important;
        }
        <?= $profileSelector ?> .pa-label-mrp {
            <?php if (empty($profileCfg['show_mrp'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['mrp_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['mrp_offset_y_mm'] ?>mm !important;
        }
        <?= $profileSelector ?> .pa-label-disc {
            <?php if (empty($profileCfg['show_discount_price'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['discount_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['discount_offset_y_mm'] ?>mm !important;
            margin-left: auto !important;
            text-align: right !important;
            flex-shrink: 0 !important;
        }
        <?= $profileSelector ?> .pa-label-expiry {
            <?php if (empty($profileCfg['show_expiry_date'])): ?>display: none !important;<?php endif; ?>
            position: relative !important;
            left: <?= (float) $profileCfg['expiry_offset_x_mm'] ?>mm !important;
            top: <?= (float) $profileCfg['expiry_offset_y_mm'] ?>mm !important;
            font-weight: 600;
            color: #475569;
        }
        <?= $profileSelector ?> .pa-label-product,
        <?= $profileSelector ?> .pa-label-attrs,
        <?= $profileSelector ?> .pa-label-expiry,
        <?= $profileSelector ?> .pa-label-disc,
        <?= $profileSelector ?> .pa-label-mrp,
        <?= $profileSelector ?> .detail-label,
        <?= $profileSelector ?> .detail-val {
            font-size: <?= $profileBodyFontPx ?>px !important;
            line-height: <?= $profileLineH ?> !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            max-width: 100% !important;
        }
        <?php endforeach; ?>
        .label-sticker {
            background: #ffffff;
            border: 1.5px solid #0f172a;
            border-radius: 10px;
            padding: 8px 12px;
            display: flex;
            flex-direction: column;
            page-break-inside: avoid;
            break-inside: avoid;
            box-sizing: border-box;
            min-height: 140px;
            position: relative;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .label-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            padding-bottom: 4px;
        }
        .concern-check-icon {
            background-color: var(--primary);
            color: #ffffff;
            width: 17px;
            height: 17px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            margin-right: 6px;
            flex-shrink: 0;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .concern-name-text {
            font-weight: 800;
            font-size: 0.82rem;
            color: #0f172a;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 170px;
        }
        .ref-pill-badge {
            background-color: #e0f2fe;
            color: #0284c7;
            border: 1px solid #bae6fd;
            font-family: monospace;
            font-size: 0.70rem;
            font-weight: 600;
            padding: 1px 7px;
            border-radius: 12px;
            white-space: nowrap;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .size-pill-badge {
            background-color: #fbbf24;
            color: #0f172a;
            font-family: monospace;
            font-size: 0.65rem;
            font-weight: 700;
            padding: 1px 6px;
            border-radius: 8px;
            white-space: nowrap;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .label-divider {
            border-top: 1px dashed #cbd5e1;
            margin: 4px 0 6px 0;
        }
        .label-body-content {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
        }
        .label-qr-wrapper {
            width: 76px;
            height: 76px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #ffffff;
        }
        .label-qr-box {
            width: 76px;
            height: 76px;
        }
        .label-details-stack {
            flex: 1;
            overflow: hidden;
            line-height: 1.35;
            font-size: 0.76rem;
        }
        .label-item-title {
            font-size: 0.72rem;
            font-weight: 700;
            color: #0f172a;
            text-transform: uppercase;
            margin-bottom: 3px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.25;
            letter-spacing: 0.02em;
        }
        .label-detail-row {
            color: #334155;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 0.75rem;
        }
        .label-detail-row .detail-label {
            color: #64748b;
            font-weight: 500;
            margin-right: 3px;
        }
        .label-detail-row .detail-val {
            color: #0f172a;
            font-weight: 600;
        }
        <?php include __DIR__ . '/partials/pa_label_styles.php'; ?>

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .sidebar, .top-navbar, .mobile-overlay, .print-toolbar {
                display: none !important;
            }
            .main-content, .content-wrapper, .container-fluid {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
            }
            .label-grid {
                max-width: 100% !important;
                gap: 8px !important;
            }
            .label-sticker {
                border: 1.2px solid #000000 !important;
                box-shadow: none !important;
                break-inside: avoid;
            }
            #printerAlignmentOverlay {
                display: none !important;
            }
            <?php
            foreach ($printerProfileOptions as $profileKey => $profileData):
                $profileCfg = $profileData['config'];
                $profileCols = max(1, (int) $profileCfg['columns_per_row']);
                $profileW = (float) $profileCfg['sticker_width_mm'];
                $profileH = (float) $profileCfg['sticker_height_mm'];
                $profileHGap = (float) $profileCfg['horizontal_gap_mm'];
                $profileVGap = (float) $profileCfg['vertical_gap_mm'];
                $profileRowBreak = !empty($profileCfg['row_break_per_row']) && $profileCfg['paper_mode'] === 'roll';
                $profileSelector = '.label-grid.configured-mode[data-printer-version="' . htmlspecialchars((string) $profileKey, ENT_QUOTES, 'UTF-8') . '"]';
                ?>
            <?= $profileSelector ?> {
                <?php if ($profileRowBreak): ?>
                display: flex !important;
                flex-wrap: wrap !important;
                width: <?= ($profileCols * $profileW) + (($profileCols - 1) * $profileHGap) ?>mm !important;
                row-gap: 0 !important;
                <?php else: ?>
                display: grid !important;
                grid-template-columns: repeat(<?= $profileCols ?>, <?= $profileW ?>mm) !important;
                row-gap: <?= $profileVGap ?>mm !important;
                <?php endif; ?>
                max-width: max-content !important;
                margin: 0 !important;
                column-gap: <?= $profileHGap ?>mm !important;
            }
            <?= $profileSelector ?> .label-sticker {
                height: <?= max(10, $profileH - 0.5) ?>mm !important;
                min-height: <?= max(10, $profileH - 0.5) ?>mm !important;
                flex: 0 0 <?= $profileW ?>mm !important;
                border: <?= !empty($profileCfg['show_border']) ? '1px solid #000000' : 'none' ?> !important;
                border-radius: 0 !important;
                <?php if ((int) $profileCfg['content_rotation'] !== 0): ?>
                transform: rotate(<?= (int) $profileCfg['content_rotation'] ?>deg) !important;
                <?php endif; ?>
            }
            <?php if ($profileRowBreak): ?>
            <?= $profileSelector ?> .label-sticker:nth-child(<?= $profileCols ?>n) {
                page-break-after: always;
                break-after: page;
            }
            <?= $profileSelector ?> .label-sticker:last-child {
                page-break-after: auto;
                break-after: auto;
            }
            <?php endif; ?>
            <?php endforeach; ?>
            .concern-check-icon {
                background-color: #000000 !important;
                color: #ffffff !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .ref-pill-badge {
                border: 1px solid #000000 !important;
                color: #000000 !important;
                background-color: #f1f5f9 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }
    </style>
    <style id="printerPageStyle"></style>
</head>
<body>

<?php
$concern = \App\Core\Auth::concern();
$concernName = $labelData['concern_name'] ?? ($concern['name'] ?? 'GRM Inventory');
$refNo = $labelData['ref_no'] ?? ($labelData['cost_or_ref'] ?? 'REF-001');
$headerTitle = $labelData['header_title'] ?? ($labelData['item_title'] ?? 'Garment Item');
$label1Name = $labelData['label_1_name'] ?? 'Item';
$label1Val = $labelData['label_1_val'] ?? ($labelData['item_title'] ?? '-');
$label2Name = $labelData['label_2_name'] ?? 'Color';
$withoutStandardPlaceholder = static function ($value): string {
    $value = trim((string) $value);
    return strcasecmp($value, 'STANDARD') === 0 ? '' : $value;
};
$label2Val = $withoutStandardPlaceholder($labelData['label_2_val'] ?? ($labelData['color_or_spec'] ?? ''));
$designVal = $labelData['design'] ?? ($labelData['label_3_val'] ?? ($labelData['pattern'] ?? 'STANDARD'));
$variantAttributes = $labelData['variant_attributes'] ?? [];
$variantAttributes = is_array($variantAttributes) ? $variantAttributes : [];
$priceVal = (float) ($labelData['price'] ?? ($labelData['price_mrp'] ?? 0));
$tagCode = $labelData['tag_code'] ?? ($labelData['item_code'] ?? 'Product Code');
$qrText = $qrCodeText ?? ($labelData['qr_payload'] ?? $tagCode);
$badge = $labelData['section_badge'] ?? 'STANDARD';
$viewOnly = !empty($viewOnly);
$isFinishedGoods = in_array((string) ($labelType ?? ''), ['purchase_fg', 'production'], true) ||
    in_array((string) ($labelData['stock_tab'] ?? ''), ['finished_goods', 'production'], true);
$finishedGoodsCode = static function (array $data): string {
    $variantId = (int) ($data['variant_id'] ?? 0);
    if ($variantId <= 0) {
        return '';
    }

    $currentCode = trim((string) ($data['tag_code'] ?? $data['qr_payload'] ?? ''));
    $parsedCode = \App\Services\QrService::parseFinishedGoodsCode($currentCode);
    if ($parsedCode && (int) $parsedCode['variant_id'] === $variantId) {
        return strtoupper($currentCode);
    }

    $code = \App\Services\QrService::generateFinishedGoodsCode($variantId);
    if ($code !== null) {
        return $code;
    }

    return \App\Services\QrService::formatFinishedGoodsCode(
        $variantId,
        $data['main_category_code'] ?? $data['category_code'] ?? null,
        $data['sub_category_code'] ?? $data['subcategory_code'] ?? null,
        $data['sub_sub_category_code'] ?? $data['sub_subcategory_code'] ?? null,
        $data['category_name'] ?? null,
        $data['subcategory_name'] ?? null,
        $data['sub_subcategory_name'] ?? null
    );
};
if ($isFinishedGoods && !empty($labelData['variant_id']) && ($labelLayout ?? '') !== 'product_adding') {
    $tagCode = $finishedGoodsCode($labelData);
    $qrText = $tagCode;
}
$displaySingleProductCode = !empty($labelData['variant_id']) ? (string) (int) $labelData['variant_id'] : $tagCode;
$isProduction = ($labelType === 'production') ||
    (($labelData['section_title'] ?? '') === 'PRODUCTION FINISHED GARMENT') ||
    (($labelData['stock_tab'] ?? '') === 'production');
$isPurchaseFinishedGoods = $isFinishedGoods && !$isProduction;
$multiLabelUnit = ($labelType ?? '') === 'product_adding' ? 'bill lines' : 'variants';
$isProductAddingLabel = ($labelType ?? '') === 'product_adding' ||
    (($labelLayout ?? '') === 'product_adding' && !empty($labelData['variant_id']));

// Precalculate variant summary for batch mode
$variantSummary = [];
if (!empty($multiLabels)) {
    foreach ($multiLabels as $_lbl) {
        $sz = $withoutStandardPlaceholder($_lbl['variant_size'] ?? '');
        $clr = $withoutStandardPlaceholder($_lbl['variant_color'] ?? ($_lbl['label_2_val'] ?? ''));
        $summaryKey = implode(' / ', array_filter([$sz, $clr], static fn($value) => $value !== '')) ?: '—';
        if (!isset($variantSummary[$summaryKey])) {
            $variantSummary[$summaryKey] = ['sku' => $_lbl['product_code'] ?? '', 'count' => 0];
        }
        $variantSummary[$summaryKey]['count']++;
    }
}
?>

<div class="print-toolbar">
    <!-- Top Row: Title + Action buttons in one clean, un-wrapped row -->
    <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2">
        <h5 class="mb-0 fw-bold d-flex align-items-center gap-2 text-dark">
            <i class="bi <?= $viewOnly ? 'bi-eye' : 'bi-printer' ?> text-primary"></i>
            <span><?= $viewOnly ? 'Finished Goods Label' : 'Print Sheet Preview' ?></span>
            <?php if (!$viewOnly): ?>
                <span class="badge bg-primary-subtle text-primary border border-primary fs-6">Job #<?= (int) ($jobId ?? 1) ?></span>
            <?php endif; ?>
        </h5>
        <div class="d-flex align-items-center gap-2 flex-wrap" style="white-space: nowrap;">
            <?php if (!$viewOnly): ?>
                <select id="printerProfileSelect" class="form-select form-select-sm" aria-label="Saved printer configuration" style="width:auto; min-width:190px;">
                    <?php foreach ($printerProfileOptions as $versionKey => $versionData): ?>
                        <option value="<?= htmlspecialchars((string) $versionKey, ENT_QUOTES, 'UTF-8') ?>" <?= $versionKey === $activePrinterVersion ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $versionData['label']) ?> (<?= htmlspecialchars(strtoupper((string) $versionKey)) ?>)<?= $versionKey === $activePrinterVersion ? ' · Active' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="btn-group btn-group-sm" role="group">
                    <button type="button" class="btn btn-outline-secondary active" id="btnLayoutConfigured" onclick="setLayout('configured')">
                        <i class="bi bi-printer"></i> <span id="configuredLayoutLabel">Configured (<?= $cfgW ?>×<?= $cfgH ?>mm · <?= $cfgCols ?>-Up)</span>
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="btnLayoutA4" onclick="setLayout('a4')">
                        <i class="bi bi-grid-3x3"></i> A4 Grid (3 Col)
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="btnLayoutThermal" onclick="setLayout('thermal')">
                        <i class="bi bi-card-text"></i> Thermal Roll (1 Col)
                    </button>
                </div>
                <button type="button" class="btn btn-outline-dark btn-sm" onclick="openPrinterAlignmentModal('<?= htmlspecialchars($printerConfigUrl, ENT_QUOTES) ?>')" title="Configure global sticker size & alignment">
                    <i class="bi bi-sliders me-1"></i> Printer Alignment
                </button>
                <button class="btn btn-primary btn-sm fw-bold px-3 shadow-sm" onclick="window.print()">
                    <i class="bi bi-printer-fill me-1"></i> Print Labels Now
                </button>
            <?php endif; ?>
            <?php if (($labelType ?? '') !== 'product_adding'): ?>
                <button class="btn btn-outline-secondary btn-sm" onclick="window.close()">Close</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$viewOnly): ?>
        <div class="alert alert-warning py-2 mb-0 small" id="rollWidthWarning" hidden>
            This layout is <span id="rollWidthWarningValue"></span> mm wide, beyond the TSC TE244's approximately 108 mm printable width.
            Set Stickers Per Row to 1 in <a href="javascript:void(0)" onclick="openPrinterAlignmentModal('<?= htmlspecialchars($printerConfigUrl, ENT_QUOTES) ?>')">Printer Alignment</a> before printing.
        </div>
    <?php endif; ?>

    <!-- Search & Category Filter for QR Labels (hidden during print) -->
    <div class="d-flex flex-wrap align-items-center gap-2 pt-2 border-top d-print-none" id="qrLabelSearchToolbar">
        <div class="input-group input-group-sm" style="max-width: 300px;">
            <span class="input-group-text bg-light"><i class="bi bi-search text-muted"></i></span>
            <input type="text" id="qrLabelSearchInput" class="form-control" placeholder="Search item name, category, QR code...">
        </div>
        <select id="qrLabelCatFilter" class="form-select form-select-sm" style="max-width: 200px;">
            <option value="">All Categories</option>
        </select>
        <button type="button" id="qrLabelClearBtn" class="btn btn-outline-secondary btn-sm d-none">Clear</button>
        <span id="qrLabelCountBadge" class="badge bg-light text-dark border"></span>
    </div>

    <!-- Bottom Row: Batch details and variant pills spanning full width -->
    <div class="d-flex align-items-center justify-content-between w-100 flex-wrap gap-2 pt-2 border-top text-muted small">
        <div class="d-flex align-items-center gap-1 flex-wrap">
            <span class="badge bg-light text-dark border"><?= htmlspecialchars($labelData['section_title'] ?? 'PRODUCT LABEL') ?></span>
            <span class="badge bg-primary-subtle text-primary border"><?= htmlspecialchars($badge) ?></span>
            <?php if (!empty($multiLabels)): ?>
                <span>
                    <?= $viewOnly ? 'Viewing' : 'Printing' ?>
                    <strong><?= (int) $qty ?> <?= $viewOnly ? 'label' : 'labels' ?></strong>
                    <?php if (!$viewOnly || ($variantCount ?? count($multiLabels)) !== 1): ?>
                        across <strong><?= (int) ($variantCount ?? count($multiLabels)) ?> <?= htmlspecialchars($multiLabelUnit) ?></strong>
                    <?php endif; ?>
                    <?php if (($labelType ?? '') === 'production'): ?>
                        for Batch <strong>#<?= htmlspecialchars($batchNo ?? 'BATCH') ?></strong>
                    <?php elseif (($labelType ?? '') === 'purchase_fg'): ?>
                        for Bill <strong>#<?= htmlspecialchars($batchNo ?: ($labelData['ref_no'] ?? '')) ?></strong>
                    <?php endif; ?>
                    &bull; Concern: <strong><?= htmlspecialchars($concernName) ?></strong>
                </span>
            <?php else: ?>
                <span><?= $viewOnly ? 'Viewing' : 'Printing' ?> <strong><?= (int) $qty ?> <?= $viewOnly ? 'label' : 'copies' ?></strong> of <strong><?= htmlspecialchars(!empty($headerTitle) ? $headerTitle : $label1Val) ?></strong> (<?= htmlspecialchars($tagCode) ?>) &bull; Concern: <strong><?= htmlspecialchars($concernName) ?></strong></span>
            <?php endif; ?>
        </div>
        <?php if (!empty($multiLabels) && !empty($variantSummary) && ($labelType ?? '') !== 'product_adding'): ?>
            <div class="d-flex align-items-center gap-1 flex-wrap">
                <span class="text-secondary small fw-semibold me-1">Variants:</span>
                <?php foreach ($variantSummary as $sz => $info): ?>
                    <span class="size-pill-badge" style="font-size:0.68rem;padding:2px 7px;">
                        <?= strtoupper(htmlspecialchars($sz)) ?> &times;<?= $info['count'] ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="label-grid <?= !$viewOnly ? 'configured-mode' : '' ?>" id="labelGrid" data-printer-version="<?= htmlspecialchars((string) $activePrinterVersion, ENT_QUOTES, 'UTF-8') ?>">
    <?php
    $renderLabels = is_array($multiLabels ?? null) ? $multiLabels : [];
    if (!$renderLabels && $isProduction) {
        $renderLabels = array_fill(0, max(0, (int) $qty), $labelData);
    }
    ?>
    <?php if (!empty($renderLabels)): ?>
        <?php
        foreach ($renderLabels as $lbl):
            $isLabelFinishedGoods = ($lbl['stock_tab'] ?? '') === 'finished_goods';
            $isPurchaseFinishedGoodsLabel = $isLabelFinishedGoods && !$isProduction;
            $cName = $lbl['concern_name'] ?? $concernName;
            $rNo = $lbl['ref_no'] ?? 'REF-001';
            $hTitle = $lbl['header_title'] ?? ($lbl['item_title'] ?? '');
            $l1Name = $lbl['label_1_name'] ?? 'Program';
            $l1Val = $lbl['label_1_val'] ?? '-';
            $l2Name = $lbl['label_2_name'] ?? 'Color';
            $l2Val = $withoutStandardPlaceholder($lbl['label_2_val'] ?? '');
            $dVal = $lbl['design'] ?? ($lbl['label_3_val'] ?? 'STANDARD');
            $lblVariantAttributes = $lbl['variant_attributes'] ?? [];
            $lblVariantAttributes = is_array($lblVariantAttributes) ? $lblVariantAttributes : [];
            $pVal = (float) ($lbl['price'] ?? ($lbl['price_mrp'] ?? 0));
            $labelMrpVal = (float) ($lbl['price_mrp'] ?? $pVal);
            $hasLabelDiscount = $labelMrpVal > $pVal && $labelMrpVal > 0;
            $tCode = $isLabelFinishedGoods && !empty($lbl['variant_id'])
                ? $finishedGoodsCode($lbl)
                : ($lbl['tag_code'] ?? ($lbl['item_code'] ?? 'Product Code'));
            $displayCode = $isProduction && !empty($lbl['variant_id'])
                ? \App\Services\QrService::formatBrandVariantCode((int) $lbl['variant_id'])
                : ($isPurchaseFinishedGoodsLabel
                    ? $tCode
                    : (!empty($lbl['variant_id']) ? (string) (int) $lbl['variant_id'] : $tCode));
            $iQr = $isProduction && !empty($lbl['variant_id'])
                ? $displayCode
                : ($isLabelFinishedGoods && !empty($lbl['variant_id'])
                    ? $tCode
                    : ($lbl['qr_payload'] ?? $tCode));
            $basePriceVal = (float) ($lbl['base_price'] ?? ($lbl['price_mrp'] ?? $pVal));
            $discPriceVal = (float) ($lbl['discount_price'] ?? $pVal);
            $vSize = !empty($lbl['variant_size'])
                ? $lbl['variant_size']
                : ($isPurchaseFinishedGoodsLabel
                    ? ($lblVariantAttributes['Size'] ?? '')
                    : preg_replace('/^SIZE:\s*/i', '', $dVal));
            $vSize = $withoutStandardPlaceholder($vSize);
            if ($vSize === '' && !$isProductAddingLabel) {
                $vSize = 'Free';
            }
            ?>
            <?php
            if ($isProductAddingLabel || $isProduction):
                $paBrandTag = strtoupper(trim((string) ($lbl['brand_name'] ?? '')));
                $paDateRaw = trim((string) ($isProduction
                    ? ($lbl['stitching_date'] ?? $lbl['purchase_date'] ?? '')
                    : ($lbl['purchase_date'] ?? '')));
                $paMonthYear = '';
                if ($paDateRaw !== '') {
                    $paDateTs = strtotime($paDateRaw);
                    if ($paDateTs !== false) {
                        $paMonthLetter = chr(64 + (int) date('n', $paDateTs));
                        $paMonthYear = $paMonthLetter . date('y', $paDateTs);
                    }
                }
                $paExpiryRaw = trim((string) ($lbl['expiry_date'] ?? $lbl['variant_expiry_date'] ?? ''));
                $paExpiryMonthYear = '';
                $paExpiryDisplay = '';
                if ($paExpiryRaw !== '') {
                    $paExpTs = strtotime($paExpiryRaw);
                    if ($paExpTs !== false) {
                        $paExpiryMonthYear = chr(64 + (int) date('n', $paExpTs)) . date('y', $paExpTs);
                        $paExpiryDisplay = $paExpiryMonthYear;
                    } else {
                        $paExpiryDisplay = $paExpiryRaw;
                    }
                }
                $paDateCode = $paMonthYear;
                if ($isProduction) {
                    $paCatalogLabelName = trim((string) ($lbl['catalog_label_name'] ?? ''));
                    $paSubcategory = trim((string) ($lbl['subcategory_name'] ?? ''));
                    $paLabelMode = (($lbl['label_name_mode'] ?? 'subcategory') === 'product') ? 'product' : 'subcategory';
                    $paProductTitle = strtoupper(trim(
                        ($paLabelMode === 'product' && $paCatalogLabelName !== '')
                            ? $paCatalogLabelName
                            : ($paSubcategory ?: ($hTitle ?: 'PRODUCT'))
                    ));
                    $paProdSize = implode(' / ', array_filter(
                        [$vSize, $paDateCode],
                        static fn($value) => trim((string) $value) !== ''
                    ));
                    $paProdColor = $withoutStandardPlaceholder($lbl['variant_color'] ?? $l2Val);
                    $paAttrParts = [$paProdSize, $paProdColor];
                } else {
                    $paProductTitle = strtoupper(trim((string) ($hTitle ?: $l1Val ?: 'PRODUCT')));
                    $numberSize = '';
                    foreach ($lblVariantAttributes as $attrKey => $attrVal) {
                        if (in_array(strtolower(trim((string) $attrKey)), ['number size', 'number_size'], true)) {
                            $numberSize = trim((string) $attrVal);
                            break;
                        }
                    }
                    $sizeParts = [];
                    if ($vSize !== '' && strcasecmp($vSize, 'Free Size') !== 0) {
                        $sizeParts[] = $vSize;
                    }
                    if ($numberSize !== '' && strcasecmp($numberSize, $vSize) !== 0) {
                        $sizeParts[] = $numberSize;
                    }
                    if (empty($sizeParts) && $vSize !== '') {
                        $sizeParts[] = $vSize;
                    }
                    $paAttrParts = $isPurchaseFinishedGoodsLabel
                        ? array_merge($sizeParts, [$l2Val])
                        : [$l2Val, $dVal !== '' && strtoupper($dVal) !== 'STANDARD' ? $dVal : ''];
                }
                $paBaseAttrs = implode(' / ', array_map(
                    static fn($value) => strtoupper(trim((string) $value)),
                    array_filter($paAttrParts, static fn($value) => trim((string) $value) !== '')
                ));
                $paAttrLine = $isProduction
                    ? $paBaseAttrs
                    : implode(' ', array_filter(
                        [$paBaseAttrs, $paDateCode],
                        static fn($value) => trim((string) $value) !== ''
                    ));
                $paMrpVal = (float) ($isProduction
                    ? ($lbl['base_price'] ?? $lbl['price_mrp'] ?? $pVal)
                    : ($lbl['price_mrp'] ?? $pVal));
                $paSellVal = (float) ($isProduction
                    ? ($lbl['discount_price'] ?? $lbl['price'] ?? $pVal)
                    : ($lbl['price'] ?? $pVal));
                $paHasDiscount = $paMrpVal > $paSellVal && $paMrpVal > 0;
                $paCodeDisplay = $isPurchaseFinishedGoodsLabel
                    ? $displayCode
                    : (trim((string) ($lbl['product_code'] ?? '')) ?: $displayCode);
                $lblCat = trim((string) ($lbl['category_name'] ?? ''));
                $lblSub = trim((string) ($lbl['subcategory_name'] ?? ''));
                $lblSearchText = strtolower(trim(implode(' ', [
                    $paProductTitle,
                    $hTitle,
                    $lblCat,
                    $lblSub,
                    $paCodeDisplay,
                    $iQr,
                    $paBrandTag,
                    $vSize,
                ])));
                ?>
            <div class="label-sticker pa-label-sticker"
                 data-category="<?= htmlspecialchars(strtolower($lblCat), ENT_QUOTES, 'UTF-8') ?>"
                 data-category-label="<?= htmlspecialchars($lblCat, ENT_QUOTES, 'UTF-8') ?>"
                 data-search="<?= htmlspecialchars($lblSearchText, ENT_QUOTES, 'UTF-8') ?>">
                <div class="pa-label-concern-header"><?= htmlspecialchars($cName) ?></div>
                <div class="pa-label-body">
                    <div class="pa-label-qr-col">
                        <div class="pa-label-qr-frame">
                            <div class="label-qr-box qr-container" data-code="<?= htmlspecialchars($iQr) ?>"></div>
                        </div>
                        <div class="pa-label-code-text"><?= htmlspecialchars($paCodeDisplay) ?></div>
                    </div>
                    <div class="pa-label-info-col">
                        <?php if ($paBrandTag !== ''): ?>
                            <div class="pa-label-brand"><?= htmlspecialchars($paBrandTag) ?></div>
                        <?php else: ?>
                            <div class="pa-label-brand" aria-hidden="true">&nbsp;</div>
                        <?php endif; ?>
                        <div class="pa-label-product"><?= htmlspecialchars($paProductTitle) ?></div>
                        <?php if ($paAttrLine !== ''): ?>
                            <div class="pa-label-attrs"><?= htmlspecialchars($paAttrLine) ?></div>
                        <?php endif; ?>
                        <?php if ($paExpiryDisplay !== ''): ?>
                            <div class="pa-label-expiry"><?= htmlspecialchars($paExpiryDisplay) ?></div>
                        <?php endif; ?>
                        <div class="pa-label-price-row">
                        <?php if (($isPurchaseFinishedGoodsLabel || $isProduction) && ($paHasDiscount || $paSellVal > 0)): ?>
                            <div class="pa-label-mrp">MRP: ₹<?= number_format($paMrpVal, 0) ?></div>
                            <div class="pa-label-disc">₹<?= number_format($paSellVal, 0) ?></div>
                        <?php else: ?>
                            <div class="pa-label-mrp" style="text-decoration:none !important; visibility:hidden;" aria-hidden="true"></div>
                            <div class="pa-label-disc">MRP: ₹<?= number_format($paMrpVal, 0) ?></div>
                        <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php else: ?>
                $nonPaCat = trim((string) ($lbl['category_name'] ?? ''));
                $nonPaSearch = strtolower(trim(implode(' ', [
                    $hTitle,
                    $nonPaCat,
                    $lbl['subcategory_name'] ?? '',
                    $displayCode,
                    $tCode,
                    $l1Val,
                    $l2Val,
                ])));
                ?>
            <div class="label-sticker<?= $isPurchaseFinishedGoodsLabel ? ' finished-goods-label' : '' ?>"
                 data-category="<?= htmlspecialchars(strtolower($nonPaCat), ENT_QUOTES, 'UTF-8') ?>"
                 data-category-label="<?= htmlspecialchars($nonPaCat, ENT_QUOTES, 'UTF-8') ?>"
                 data-search="<?= htmlspecialchars($nonPaSearch, ENT_QUOTES, 'UTF-8') ?>">
                <div class="label-header-bar">
                    <div class="d-flex align-items-center">
                        <?php if (!$isProduction): ?><span class="concern-check-icon"><i class="bi bi-check-lg"></i></span><?php endif; ?>
                        <span class="concern-name-text"><?= htmlspecialchars($cName) ?></span>
                    </div>
                </div>
                <div class="label-divider"></div>
                <div class="label-body-content">
                    <div class="label-qr-wrapper">
                        <div class="label-qr-box qr-container" data-code="<?= htmlspecialchars($iQr) ?>"></div>
                    </div>
                    <div class="label-details-stack">
                        <?php if (!empty($hTitle) && !$isProduction): ?>
                            <div class="label-item-title"><?= htmlspecialchars($hTitle) ?></div>
                        <?php endif; ?>
                        <?php if ($isPurchaseFinishedGoodsLabel): ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($l1Name) ?>:</span>
                                <span class="detail-val"><?= htmlspecialchars($l1Val) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-label">Design:</span>
                                <span class="detail-val text-uppercase"><?= htmlspecialchars($dVal) ?></span>
                            </div>
                            <?php if ($l2Val !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($l2Name) ?>:</span>
                                <span class="detail-val text-uppercase"><?= htmlspecialchars($l2Val) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">Size:</span>
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($vSize) ?></span>
                            </div>
                            <?php if ($hasLabelDiscount): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">MRP:</span>
                                    <span class="detail-val fw-semibold text-muted text-decoration-line-through">₹<?= number_format($labelMrpVal, 2) ?></span>
                                </div>
                                <div class="label-detail-row">
                                    <span class="detail-val fw-bold text-success">₹<?= number_format($pVal, 2) ?></span>
                                </div>
                            <?php else: ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">MRP:</span>
                                    <span class="detail-val fw-bold">₹<?= number_format($labelMrpVal, 2) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">Product Code:</span>
                                <span class="detail-val font-monospace text-primary fw-bold"><?= htmlspecialchars($displayCode) ?></span>
                            </div>
                            <?php if (!empty($lbl['purchase_date'])): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">Pur Date:</span>
                                    <span class="detail-val"><?= htmlspecialchars(date('M Y', strtotime((string) $lbl['purchase_date']))) ?></span>
                                </div>
                            <?php endif; ?>
                        <?php
                elseif ($isProduction):
                    $prodBrand = trim((string) ($lbl['brand_name'] ?? ''));
                    $prodCatalogLabelName = trim((string) ($lbl['catalog_label_name'] ?? ''));
                    $prodSubcategory = trim((string) ($lbl['subcategory_name'] ?? ''));
                    $prodLabelMode = (($lbl['label_name_mode'] ?? 'subcategory') === 'product') ? 'product' : 'subcategory';
                    $prodPrefixName = ($prodLabelMode === 'product' && $prodCatalogLabelName !== '') ? $prodCatalogLabelName : $prodSubcategory;
                    $prodColor = $withoutStandardPlaceholder($lbl['variant_color'] ?? ($l2Val ?? ''));
                    $prodDateRaw = trim((string) ($lbl['stitching_date'] ?? $lbl['purchase_date'] ?? ''));
                    $prodMonthYear = '';
                    if ($prodDateRaw !== '') {
                        $prodDateTs = strtotime($prodDateRaw);
                        if ($prodDateTs !== false) {
                            $prodMonthYear = chr(64 + (int) date('n', $prodDateTs)) . date('y', $prodDateTs);
                        }
                    }
                    $prodSizeWithMonth = implode(' / ', array_filter([$vSize, $prodMonthYear], static fn($value) => trim((string) $value) !== ''));
                    $prodSubcatAndSize = implode(' • ', array_filter([$prodPrefixName, $prodSizeWithMonth], static fn($value) => trim((string) $value) !== ''));
                        ?>
                            <?php if ($prodBrand !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($prodBrand) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($prodSubcatAndSize !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($prodSubcatAndSize) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($prodColor !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($prodColor) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">MRP:</span>
                                <span class="detail-val fw-semibold text-muted text-decoration-line-through">₹<?= number_format($basePriceVal, 2) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-val fw-bold text-success">₹<?= number_format($discPriceVal, 2) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-val font-monospace text-primary fw-bold"><?= htmlspecialchars($displayCode) ?></span>
                            </div>
                        <?php else: ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($l1Name) ?>:</span>
                                <span class="detail-val"><?= htmlspecialchars($l1Val) ?></span>
                            </div>
                            <?php if ($l2Val !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($l2Name) ?>:</span>
                                <span class="detail-val text-uppercase"><?= htmlspecialchars($l2Val) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php foreach ($lblVariantAttributes as $attributeName => $attributeValue): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label"><?= htmlspecialchars((string) $attributeName) ?>:</span>
                                    <span class="detail-val text-uppercase"><?= htmlspecialchars((string) $attributeValue) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (empty($lblVariantAttributes) || ($dVal !== '' && strtoupper($dVal) !== 'STANDARD')): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">Design:</span>
                                    <span class="detail-val text-uppercase"><?= htmlspecialchars($dVal) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">Price:</span>
                                <span class="detail-val fw-bold text-success">₹<?= number_format($pVal, 2) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= $isLabelFinishedGoods ? 'Product Code:' : 'Code:' ?></span>
                                <span class="detail-val font-monospace text-primary fw-bold"><?= htmlspecialchars($displayCode) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php else: ?>
        <?php
        $singleMrpVal = (float) ($labelData['price_mrp'] ?? $priceVal);
        $singleHasDiscount = $singleMrpVal > $priceVal && $singleMrpVal > 0;
        $sSize = !empty($labelData['variant_size'])
            ? $labelData['variant_size']
            : ($isPurchaseFinishedGoods
                ? ($variantAttributes['Size'] ?? '')
                : preg_replace('/^SIZE:\s*/i', '', $designVal));
        $sSize = $withoutStandardPlaceholder($sSize);
        if ($sSize === '' && !$isProductAddingLabel) {
            $sSize = 'Free';
        }
        ?>
        <?php for ($i = 0; $i < $qty; $i++): ?>
            <?php
            if ($isProductAddingLabel):
                $singlePaBrand = strtoupper(trim((string) ($labelData['brand_name'] ?? '')));
                $singlePaDateRaw = trim((string) ($labelData['purchase_date'] ?? ''));
                $singlePaMonthYear = '';
                if ($singlePaDateRaw !== '') {
                    $singlePaDateTs = strtotime($singlePaDateRaw);
                    if ($singlePaDateTs !== false) {
                        $singlePaMonthYear = chr(64 + (int) date('n', $singlePaDateTs)) . date('y', $singlePaDateTs);
                    }
                }
                $singlePaExpiryRaw = trim((string) ($labelData['expiry_date'] ?? $labelData['variant_expiry_date'] ?? ''));
                $singlePaExpiryMonthYear = '';
                $singlePaExpiryDisplay = '';
                if ($singlePaExpiryRaw !== '') {
                    $singlePaExpTs = strtotime($singlePaExpiryRaw);
                    if ($singlePaExpTs !== false) {
                        $singlePaExpiryMonthYear = chr(64 + (int) date('n', $singlePaExpTs)) . date('y', $singlePaExpTs);
                        $singlePaExpiryDisplay = $singlePaExpiryMonthYear;
                    } else {
                        $singlePaExpiryDisplay = $singlePaExpiryRaw;
                    }
                }
                $singlePaDateCode = $singlePaMonthYear;
                $singlePaProduct = strtoupper(trim((string) ($headerTitle ?: $label1Val ?: 'PRODUCT')));
                $singleNumberSize = '';
                foreach ($variantAttributes as $attrKey => $attrVal) {
                    if (in_array(strtolower(trim((string) $attrKey)), ['number size', 'number_size'], true)) {
                        $singleNumberSize = trim((string) $attrVal);
                        break;
                    }
                }
                $singleSizeParts = [];
                if ($sSize !== '' && strcasecmp($sSize, 'Free Size') !== 0) {
                    $singleSizeParts[] = $sSize;
                }
                if ($singleNumberSize !== '' && strcasecmp($singleNumberSize, $sSize) !== 0) {
                    $singleSizeParts[] = $singleNumberSize;
                }
                if (empty($singleSizeParts) && $sSize !== '') {
                    $singleSizeParts[] = $sSize;
                }
                $singlePaAttributes = $isPurchaseFinishedGoods
                    ? array_merge($singleSizeParts, [$label2Val])
                    : [$label2Val, $designVal !== '' && strtoupper($designVal) !== 'STANDARD' ? $designVal : ''];
                $singlePaBaseAttributes = implode(' / ', array_map(
                    static fn($value) => strtoupper(trim((string) $value)),
                    array_filter($singlePaAttributes, static fn($value) => trim((string) $value) !== '')
                ));
                $singlePaAttributeLine = implode(' ', array_filter(
                    [$singlePaBaseAttributes, $singlePaDateCode],
                    static fn($value) => trim((string) $value) !== ''
                ));
                $singlePaMrp = (float) ($labelData['price_mrp'] ?? $priceVal);
                if ($singlePaMrp <= 0) {
                    $singlePaMrp = $priceVal;
                }
                $singlePaHasDiscount = $singlePaMrp > $priceVal;
                ?>
                <div class="label-sticker pa-label-sticker">
                    <div class="pa-label-concern-header"><?= htmlspecialchars($concernName) ?></div>
                    <div class="pa-label-body">
                        <div class="pa-label-qr-col">
                            <div class="pa-label-qr-frame">
                                <div class="label-qr-box qr-container" data-code="<?= htmlspecialchars($qrText) ?>"></div>
                            </div>
                            <div class="pa-label-code-text"><?= htmlspecialchars($qrText) ?></div>
                        </div>
                        <div class="pa-label-info-col">
                            <?php if ($singlePaBrand !== ''): ?>
                                <div class="pa-label-brand"><?= htmlspecialchars($singlePaBrand) ?></div>
                            <?php else: ?>
                                <div class="pa-label-brand" aria-hidden="true">&nbsp;</div>
                            <?php endif; ?>
                            <div class="pa-label-product"><?= htmlspecialchars($singlePaProduct) ?></div>
                            <?php if ($singlePaAttributeLine !== ''): ?>
                                <div class="pa-label-attrs"><?= htmlspecialchars($singlePaAttributeLine) ?></div>
                            <?php endif; ?>
                            <?php if ($singlePaExpiryDisplay !== ''): ?>
                                <div class="pa-label-expiry"><?= htmlspecialchars($singlePaExpiryDisplay) ?></div>
                            <?php endif; ?>
                            <div class="pa-label-price-row">
                                <?php if ($isPurchaseFinishedGoods && ($singlePaHasDiscount || $priceVal > 0)): ?>
                                    <div class="pa-label-mrp">MRP: ₹<?= number_format($singlePaMrp, 0) ?></div>
                                    <div class="pa-label-disc">₹<?= number_format($priceVal, 0) ?></div>
                                <?php else: ?>
                                    <div class="pa-label-mrp" style="visibility:hidden;" aria-hidden="true"></div>
                                    <div class="pa-label-disc">MRP: ₹<?= number_format($singlePaMrp, 0) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
            <div class="label-sticker<?= $isPurchaseFinishedGoods ? ' finished-goods-label' : '' ?>">
                <!-- Top Header: Concern Name Dynamically -->
                <div class="label-header-bar">
                    <div class="d-flex align-items-center">
                        <?php if (!$isProduction): ?><span class="concern-check-icon"><i class="bi bi-check-lg"></i></span><?php endif; ?>
                        <span class="concern-name-text"><?= htmlspecialchars($concernName) ?></span>
                    </div>
                </div>

                <!-- Dashed Separator Line -->
                <div class="label-divider"></div>

                <!-- Body: QR on Left, Details Stack on Right -->
                <div class="label-body-content">
                    <div class="label-qr-wrapper">
                        <div class="label-qr-box qr-container" data-code="<?= htmlspecialchars($qrText) ?>"></div>
                    </div>

                    <div class="label-details-stack">
                        <?php if (!empty($headerTitle) && !$isProduction): ?>
                            <div class="label-item-title"><?= htmlspecialchars($headerTitle) ?></div>
                        <?php endif; ?>
                        <?php if ($isPurchaseFinishedGoods): ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($label1Name) ?>:</span>
                                <span class="detail-val"><?= htmlspecialchars($label1Val) ?></span>
                            </div>
                            <?php if ($label2Val !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($label2Name) ?>:</span>
                                <span class="detail-val text-uppercase"><?= htmlspecialchars($label2Val) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($sSize !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-label">Size:</span>
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($sSize) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($singleHasDiscount): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">MRP:</span>
                                    <span class="detail-val fw-semibold text-muted text-decoration-line-through">₹<?= number_format($singleMrpVal, 2) ?></span>
                                </div>
                                <div class="label-detail-row">
                                    <span class="detail-val fw-bold text-success">₹<?= number_format($priceVal, 2) ?></span>
                                </div>
                            <?php else: ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">MRP:</span>
                                    <span class="detail-val fw-bold">₹<?= number_format($singleMrpVal, 2) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">Product Code:</span>
                                <span class="detail-val font-monospace text-primary fw-bold"><?= htmlspecialchars($displaySingleProductCode) ?></span>
                            </div>
                            <?php if (!empty($labelData['purchase_date'])): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">Pur Date:</span>
                                    <span class="detail-val"><?= htmlspecialchars(date('M Y', strtotime((string) $labelData['purchase_date']))) ?></span>
                                </div>
                            <?php endif; ?>
                        <?php
                elseif ($isProduction):
                    $sBasePrice = (float) ($labelData['base_price'] ?? ($labelData['price_mrp'] ?? $priceVal));
                    $sDiscPrice = (float) ($labelData['discount_price'] ?? $priceVal);
                    $sBrandCode = !empty($labelData['variant_id']) ? \App\Services\QrService::formatBrandVariantCode((int) $labelData['variant_id']) : $displaySingleProductCode;
                    $sProdBrand = trim((string) ($labelData['brand_name'] ?? ''));
                    $sProdCatalogLabelName = trim((string) ($labelData['catalog_label_name'] ?? ''));
                    $sProdItemName = trim((string) ($labelData['sub_subcategory_name'] ?? ''));
                    $sProdSubcategory = trim((string) ($labelData['subcategory_name'] ?? ''));
                    $sProdPrefixName = $sProdItemName !== '' ? $sProdItemName : ($sProdCatalogLabelName !== '' ? $sProdCatalogLabelName : $sProdSubcategory);
                    $sProdColor = $withoutStandardPlaceholder($labelData['variant_color'] ?? ($label2Val ?? ''));
                    $sSizeClean = $withoutStandardPlaceholder($sSize ?? '');
                    $sProdDateRaw = trim((string) ($labelData['stitching_date'] ?? $labelData['purchase_date'] ?? ''));
                    $sProdMonthYear = '';
                    if ($sProdDateRaw !== '') {
                        $sProdDateTs = strtotime($sProdDateRaw);
                        if ($sProdDateTs !== false) {
                            $sProdMonthYear = chr(64 + (int) date('n', $sProdDateTs)) . date('y', $sProdDateTs);
                        }
                    }
                    $sProdSizeWithMonth = implode(' / ', array_filter([$sSizeClean, $sProdMonthYear], static fn($value) => trim((string) $value) !== ''));
                    $sProdSubcatAndSize = implode(' • ', array_filter([$sProdPrefixName, $sProdSizeWithMonth], static fn($value) => trim((string) $value) !== ''));
                        ?>
                            <?php if ($sProdBrand !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($sProdBrand) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($sProdSubcatAndSize !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($sProdSubcatAndSize) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($sProdColor !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-val text-uppercase fw-bold"><?= htmlspecialchars($sProdColor) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">MRP:</span>
                                <span class="detail-val fw-semibold text-muted text-decoration-line-through">₹<?= number_format($sBasePrice, 2) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-val fw-bold text-success">₹<?= number_format($sDiscPrice, 2) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-val font-monospace text-primary fw-bold"><?= htmlspecialchars($sBrandCode) ?></span>
                            </div>
                        <?php else: ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($label1Name) ?>:</span>
                                <span class="detail-val"><?= htmlspecialchars($label1Val) ?></span>
                            </div>
                            <?php if ($label2Val !== ''): ?>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= htmlspecialchars($label2Name) ?>:</span>
                                <span class="detail-val text-uppercase"><?= htmlspecialchars($label2Val) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php foreach ($variantAttributes as $attributeName => $attributeValue): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label"><?= htmlspecialchars((string) $attributeName) ?>:</span>
                                    <span class="detail-val text-uppercase"><?= htmlspecialchars((string) $attributeValue) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <?php if (empty($variantAttributes) || ($designVal !== '' && strtoupper($designVal) !== 'STANDARD')): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">Design:</span>
                                    <span class="detail-val text-uppercase"><?= htmlspecialchars($designVal) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="label-detail-row">
                                <span class="detail-label">Price:</span>
                                <span class="detail-val fw-bold text-success">₹<?= number_format($priceVal, 2) ?></span>
                            </div>
                            <div class="label-detail-row">
                                <span class="detail-label"><?= $isFinishedGoods ? 'Product Code:' : 'Code:' ?></span>
                                <span class="detail-val font-monospace text-primary fw-bold"><?= htmlspecialchars($displaySingleProductCode) ?></span>
                            </div>
                            <?php if (!empty($labelData['purchase_date'])): ?>
                                <div class="label-detail-row">
                                    <span class="detail-label">Pur Date:</span>
                                    <span class="detail-val"><?= htmlspecialchars(date('M Y', strtotime((string) $labelData['purchase_date']))) ?></span>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        <?php endfor; ?>
    <?php endif; ?>
    <?php if (!$viewOnly): ?>
        <div class="label-sticker" id="feedAfterPrintSpacer" style="display:none; grid-column: 1 / -1; visibility: hidden; border: none !important;">&nbsp;</div>
    <?php endif; ?>
</div>

<script src="<?= \App\Core\Controller::url('/assets/js/qrcode.min.js') ?>"></script>
<script>
const printerProfiles = <?= json_encode($printerProfilePayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const activePrinterVersion = <?= json_encode($activePrinterVersion, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

document.addEventListener('DOMContentLoaded', function() {
    const profileSelect = document.getElementById('printerProfileSelect');
    profileSelect?.addEventListener('change', function() {
        applyPrinterProfile(this.value);
    });
    applyPrinterProfile(profileSelect ? profileSelect.value : activePrinterVersion);

    <?php if (($labelType ?? '') === 'product_adding'): ?>
    const generatedItemCounts = <?= json_encode($generatedItemCounts ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_FORCE_OBJECT) ?>;
    window.__productAddingGeneratedItemCounts = generatedItemCounts;
    if (window.parent !== window) {
        window.parent.postMessage({
            type: 'product-adding-labels-generated',
            itemCounts: generatedItemCounts
        }, window.location.origin);
    } else if (window.opener && !window.opener.closed) {
        window.opener.location.reload();
    }
    <?php endif; ?>
});

function applyPrinterProfile(version) {
    const profile = printerProfiles[version] || printerProfiles[activePrinterVersion];
    if (!profile) return;

    const config = profile.config;
    const dimensions = profile.dimensions;
    const grid = document.getElementById('labelGrid');
    const profileSelect = document.getElementById('printerProfileSelect');
    if (grid) {
        const selectedVersion = Object.prototype.hasOwnProperty.call(printerProfiles, version)
            ? version
            : activePrinterVersion;
        grid.dataset.printerVersion = selectedVersion;
    }
    if (profileSelect) {
        setLayout('configured');
    }

    const configuredLayoutLabel = document.getElementById('configuredLayoutLabel');
    if (configuredLayoutLabel) {
        configuredLayoutLabel.textContent = 'Configured (' + config.sticker_width_mm + '×' + config.sticker_height_mm + 'mm · ' + config.columns_per_row + '-Up)';
    }

    const pageStyle = document.getElementById('printerPageStyle');
    if (pageStyle) {
        const pageSize = dimensions.css_page_size ? 'size: ' + dimensions.css_page_size + ';' : '';
        const margins = [
            config.page_margin_top_mm,
            config.page_margin_right_mm,
            config.page_margin_bottom_mm,
            config.page_margin_left_mm
        ].map(value => Number(value) || 0).join('mm ') + 'mm';
        pageStyle.textContent = '@page {' + pageSize + 'margin: ' + margins + ';}';
    }

    const warning = document.getElementById('rollWidthWarning');
    const warningValue = document.getElementById('rollWidthWarningValue');
    const showWidthWarning = config.paper_mode === 'roll' && Number(dimensions.roll_page_width_mm) > 108;
    if (warning) warning.hidden = !showWidthWarning;
    if (warningValue) warningValue.textContent = dimensions.roll_page_width_mm;

    const feedSpacer = document.getElementById('feedAfterPrintSpacer');
    if (feedSpacer) {
        feedSpacer.style.display = config.feed_after_print ? '' : 'none';
        feedSpacer.style.height = config.sticker_height_mm + 'mm';
        feedSpacer.style.minHeight = config.sticker_height_mm + 'mm';
    }

    document.querySelectorAll('.qr-container').forEach(function(container) {
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }
        const code = container.getAttribute('data-code') || '';
        if (code) {
            new QRCode(container, {
                text: code,
                width: Number(config.qr_width_px || config.qr_size_px) || 44,
                height: Number(config.qr_height_px || config.qr_size_px) || 44,
                colorDark: '#000000',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.L
            });
        }
    });
}

window.addEventListener('beforeprint', function() {
    const profileSelect = document.getElementById('printerProfileSelect');
    applyPrinterProfile(profileSelect ? profileSelect.value : activePrinterVersion);
});

function setLayout(mode) {
    const grid = document.getElementById('labelGrid');
    const btnConfigured = document.getElementById('btnLayoutConfigured');
    const btnA4 = document.getElementById('btnLayoutA4');
    const btnThermal = document.getElementById('btnLayoutThermal');
    grid.classList.remove('thermal-mode', 'configured-mode');
    btnConfigured?.classList.remove('active');
    btnA4?.classList.remove('active');
    btnThermal?.classList.remove('active');

    if (mode === 'configured') {
        grid.classList.add('configured-mode');
        btnConfigured?.classList.add('active');
    } else if (mode === 'thermal') {
        grid.classList.add('thermal-mode');
        btnThermal?.classList.add('active');
    } else {
        btnA4?.classList.add('active');
    }
}

function openPrinterAlignmentModal(url) {
    const overlay = document.getElementById('printerAlignmentOverlay');
    const frame = document.getElementById('printerAlignmentFrame');
    if (!overlay || !frame) return;
    frame.src = url + (url.indexOf('?') >= 0 ? '&' : '?') + '_modal=' + Date.now();
    overlay.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closePrinterAlignmentModal(reloadAfter) {
    const overlay = document.getElementById('printerAlignmentOverlay');
    const frame = document.getElementById('printerAlignmentFrame');
    if (overlay) overlay.style.display = 'none';
    if (frame) frame.src = 'about:blank';
    document.body.style.overflow = '';
    if (reloadAfter) {
        window.location.reload();
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const overlay = document.getElementById('printerAlignmentOverlay');
        if (overlay && overlay.style.display === 'flex') {
            closePrinterAlignmentModal(false);
        }
    }
});
</script>

<div id="printerAlignmentOverlay" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(15,23,42,0.55); align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:12px; width:min(1260px, 96vw); height:90vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 20px 50px rgba(0,0,0,0.3);">
        <div style="display:flex; align-items:center; justify-content:space-between; padding:10px 16px; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
            <strong style="font-size:14px; color:#0f172a;"><i class="bi bi-sliders me-1"></i> Sticker Printer Alignment</strong>
            <div style="display:flex; gap:8px;">
                <button type="button" class="btn btn-primary btn-sm fw-semibold" onclick="closePrinterAlignmentModal(true)">
                    <i class="bi bi-arrow-clockwise me-1"></i> Apply &amp; Close
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="closePrinterAlignmentModal(false)">Close</button>
            </div>
        </div>
        <iframe id="printerAlignmentFrame" src="about:blank" style="flex:1; width:100%; border:0; background:#fff;"></iframe>
    </div>
</div>

</body>
<script>
(function () {
    const searchInput = document.getElementById('qrLabelSearchInput');
    const catSelect = document.getElementById('qrLabelCatFilter');
    const clearBtn = document.getElementById('qrLabelClearBtn');
    const countBadge = document.getElementById('qrLabelCountBadge');
    const stickers = Array.from(document.querySelectorAll('.label-sticker[data-search]'));
    if (!stickers.length) return;

    const cats = new Set();
    stickers.forEach((el) => {
        const label = (el.getAttribute('data-category-label') || '').trim();
        if (label) cats.add(label);
    });
    if (catSelect) {
        Array.from(cats).sort((a, b) => a.localeCompare(b)).forEach((c) => {
            const opt = document.createElement('option');
            opt.value = c.toLowerCase();
            opt.textContent = c;
            catSelect.appendChild(opt);
        });
    }

    function applyQrFilter() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const cat = (catSelect?.value || '').trim().toLowerCase();
        let shown = 0;
        stickers.forEach((el) => {
            const sCat = el.getAttribute('data-category') || '';
            const sText = el.getAttribute('data-search') || '';
            const ok = (!cat || sCat === cat) && (!q || sText.includes(q));
            el.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        if (clearBtn) clearBtn.classList.toggle('d-none', q === '' && cat === '');
        if (countBadge) countBadge.textContent = `Showing ${shown} / ${stickers.length} labels`;
    }

    if (searchInput) searchInput.addEventListener('input', applyQrFilter);
    if (catSelect) catSelect.addEventListener('change', applyQrFilter);
    if (clearBtn) clearBtn.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (catSelect) catSelect.value = '';
        applyQrFilter();
    });
    applyQrFilter();
})();
</script>
</html>
