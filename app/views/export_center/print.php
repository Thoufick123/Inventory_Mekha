<?php
/**
 * Printable Consolidated Export Center Report View
 * Variables expected: $printDatasets, $printMeta, $printTotalRows, $printMaxRows, $printOversized
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Export Center - Printable Report</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; font-size: 12px; color: #0f172a; margin: 20px; background: #fff; }
        .print-toolbar { display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; }
        .btn { display: inline-block; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; }
        .btn-primary { background: #881337; color: #fff; border-color: #881337; }
        .hdr { border-bottom: 2px solid #881337; padding-bottom: 12px; margin-bottom: 16px; }
        .hdr h1 { margin: 0 0 4px; font-size: 18px; color: #881337; }
        .meta-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px 16px; font-size: 11px; color: #334155; margin-top: 8px; }
        .meta-item strong { color: #0f172a; }
        .alert-warn { background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 12.5px; }
        .overview { margin: 0 0 22px; page-break-inside: avoid; }
        .overview-title { font-size: 14px; font-weight: 700; color: #0f172a; margin: 0 0 9px; }
        .overview-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 9px; margin-bottom: 12px; }
        .overview-card { border: 1px solid #cbd5e1; border-left: 4px solid #64748b; border-radius: 7px; padding: 10px 12px; background: #f8fafc; }
        .overview-card.success { border-left-color: #16a34a; background: #f0fdf4; }
        .overview-card.danger { border-left-color: #dc2626; background: #fef2f2; }
        .overview-card.primary { border-left-color: #2563eb; background: #eff6ff; }
        .overview-card.warning { border-left-color: #d97706; background: #fffbeb; }
        .overview-label { font-size: 9px; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: .04em; }
        .overview-value { font-size: 17px; font-weight: 700; margin: 3px 0; color: #0f172a; }
        .overview-detail, .overview-note { font-size: 10px; color: #64748b; }
        .overview-table { margin-bottom: 10px; }
        .overview-table th { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
        .mod-section { margin-bottom: 22px; page-break-inside: avoid; }
        .mod-title { background: #fdf2f8; border: 1px solid #fbcfe8; color: #881337; padding: 7px 10px; font-weight: 700; font-size: 12.5px; border-radius: 6px 6px 0 0; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; }
        .mod-note { background: #f8fafc; border-left: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; padding: 5px 10px; font-size: 11px; color: #475569; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th { background: #1e293b; color: #fff; text-align: left; padding: 6px 8px; border: 1px solid #334155; font-weight: 600; }
        td { padding: 5px 8px; border: 1px solid #cbd5e1; vertical-align: top; }
        tr:nth-child(even) td { background: #f8fafc; }
        .profit-loss-section { overflow-x: auto; }
        .profit-loss-table { min-width: 1000px; font-size: 9px; }
        .profit-loss-table td { white-space: pre-line; }
        .profit-loss-table .pnl-gross-row td { background: #e9f8ee !important; color: #166534; font-weight: 700; }
        .profit-loss-table .pnl-expense-row td { background: #fff7ed !important; color: #9a3412; font-weight: 650; }
        .profit-loss-table .pnl-net-row td { background: #eaf2ff !important; color: #1e3a8a; font-weight: 750; border-top: 2px solid #93c5fd; }
        .pnl-status { display: inline-block; padding: 3px 7px; border-radius: 999px; font-weight: 700; white-space: nowrap; }
        .pnl-status.profit { background: #dcfce7; color: #166534; }
        .pnl-status.loss { background: #fee2e2; color: #991b1b; }
        .pnl-status.neutral { background: #e2e8f0; color: #475569; }
        .pnl-status.warning { background: #fef3c7; color: #92400e; }
        .empty-row { color: #64748b; font-style: italic; text-align: center; padding: 10px; }
        @media print {
            .print-toolbar { display: none !important; }
            body { margin: 8mm; }
            .mod-section { page-break-inside: auto; }
            .profit-loss-section { overflow: visible; }
            .profit-loss-table { min-width: 0; width: 100%; table-layout: fixed; font-size: 8px; }
            .profit-loss-table th, .profit-loss-table td { padding: 3px 4px; overflow-wrap: anywhere; }
            tr { page-break-inside: avoid; }
        }
    </style>
    <?php if (!empty(array_filter($printDatasets, static fn(array $dataset): bool => ($dataset['key'] ?? '') === 'profit_loss'))): ?>
        <style>@media print { @page { size: landscape; margin: 8mm; } }</style>
    <?php endif; ?>
</head>
<body>
    <div class="print-toolbar">
        <div>
            <strong>Print Preview</strong> &bull; <?= number_format($printTotalRows) ?> total records across <?= count($printDatasets) ?> module(s)
        </div>
        <div>
            <button type="button" class="btn" onclick="window.close()">Close</button>
            <?php if (!$printOversized): ?>
                <button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="hdr">
        <h1>Data Export Center &mdash; Consolidated Report</h1>
        <div class="meta-grid">
            <div class="meta-item"><strong>Scope:</strong> <?= htmlspecialchars($printMeta['scope']) ?></div>
            <div class="meta-item"><strong>Warehouses:</strong> <?= htmlspecialchars($printMeta['warehouses']) ?></div>
            <div class="meta-item"><strong>Period:</strong> <?= htmlspecialchars($printMeta['period']) ?></div>
            <div class="meta-item"><strong>Detail Level:</strong> <?= htmlspecialchars($printMeta['detail_level']) ?></div>
            <div class="meta-item"><strong>Generated By:</strong> <?= htmlspecialchars($printMeta['generated_by']) ?></div>
            <div class="meta-item"><strong>Generated At:</strong> <?= htmlspecialchars($printMeta['generated_at']) ?></div>
        </div>
    </div>

    <?php if (!empty($printOverview['cards']) || !empty($printOverview['financial_rows']) || !empty($printOverview['operation_rows'])): ?>
        <section class="overview">
            <h2 class="overview-title">Live Summary of Selected Modules</h2>
            <?php if (!empty($printOverview['cards'])): ?>
                <div class="overview-cards">
                    <?php foreach ($printOverview['cards'] as $card): ?>
                        <?php
                            $cardFormat = $card['format'] ?? 'quantity';
                            $cardValue = (float)($card['value'] ?? 0);
                            if ($cardFormat === 'currency') {
                                $formattedCardValue = '₹' . number_format($cardValue, 2);
                            } elseif ($cardFormat === 'percentage') {
                                $formattedCardValue = number_format($cardValue, 2) . '%';
                            } else {
                                $formattedCardValue = number_format($cardValue, 2);
                            }
                        ?>
                        <div class="overview-card <?= htmlspecialchars($card['tone'] ?? '') ?>">
                            <div class="overview-label"><?= htmlspecialchars($card['label']) ?></div>
                            <div class="overview-value"><?= htmlspecialchars($formattedCardValue) ?></div>
                            <div class="overview-detail"><?= htmlspecialchars($card['detail']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($printOverview['financial_rows'])): ?>
                <h3 class="overview-title">Financial Breakdown</h3>
                <table class="overview-table">
                    <thead><tr><th>Source</th><th>Records</th><th>Amount</th></tr></thead>
                    <tbody>
                        <?php foreach ($printOverview['financial_rows'] as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['label']) ?></td>
                                <td><?= number_format((int)$row['records']) ?></td>
                                <td>₹<?= number_format((float)$row['amount'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="overview-note"><?= htmlspecialchars($printOverview['financial_note']) ?></div>
            <?php endif; ?>

            <?php if (!empty($printOverview['operation_rows'])): ?>
                <h3 class="overview-title">Production and Stock Overview</h3>
                <table class="overview-table">
                    <thead><tr><th>Process</th><th>Records / SKUs</th><th>Output</th><th>Additional</th></tr></thead>
                    <tbody>
                        <?php foreach ($printOverview['operation_rows'] as $row): ?>
                            <?php
                                $outputValue = (float)$row['output_qty'];
                                $outputFormat = $row['output_format'] ?? 'quantity';
                                $formattedOutput = $outputFormat === 'currency'
                                    ? '₹' . number_format($outputValue, 2)
                                    : number_format($outputValue, 2);
                                $secondaryValue = (float)($row['secondary_qty'] ?? 0);
                                $secondaryFormat = $row['secondary_format'] ?? 'quantity';
                                $formattedSecondary = $secondaryFormat === 'currency'
                                    ? '₹' . number_format($secondaryValue, 2)
                                    : number_format($secondaryValue, 2);
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($row['label']) ?></td>
                                <td><?= number_format((int)$row['records']) ?></td>
                                <td><?= htmlspecialchars($row['output_label']) ?>: <?= htmlspecialchars($formattedOutput) ?></td>
                                <td><?= $row['secondary_label'] !== ''
                                    ? htmlspecialchars($row['secondary_label']) . ': ' . htmlspecialchars($formattedSecondary)
                                    : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (array_filter($printOverview['operation_rows'], static fn(array $row): bool => $row['label'] === 'Live stock snapshot')): ?>
                    <div class="overview-note"><?= htmlspecialchars($printOverview['stock_note']) ?></div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($printOversized): ?>
        <div class="alert-warn">
            <strong>Oversized Print Export (<?= number_format($printTotalRows) ?> rows):</strong>
            Printable view is capped at <?= number_format($printMaxRows) ?> total rows to keep browser printing responsive.
            Please close this tab and use <strong>Export Consolidated CSV</strong> (or Excel) for full detailed/variant exports, or narrow your module/date selection.
        </div>
    <?php else: ?>
        <?php foreach ($printDatasets as $ds): ?>
            <?php
                $isProfitLoss = ($ds['key'] ?? '') === 'profit_loss';
                $headers = array_values($ds['headers'] ?? []);
                $headerIndexes = array_flip($headers);
                $rows = $ds['rows'] ?? [];
                $recordCount = (int)($ds['record_count'] ?? count($rows));
                if ($isProfitLoss && !isset($ds['record_count']) && count($rows) >= 3
                    && str_starts_with((string)($rows[count($rows) - 1][0] ?? ''), 'FINAL NET')) {
                    $recordCount = max(0, $recordCount - 3);
                }
            ?>
            <div class="mod-section <?= $isProfitLoss ? 'profit-loss-section' : '' ?>">
                <div class="mod-title">
                    <span><?= htmlspecialchars($ds['title']) ?> (<?= number_format($recordCount) ?> records)</span>
                    <span style="font-weight: 500; font-size: 11px;">Grain: <?= htmlspecialchars($ds['grain']) ?></span>
                </div>
                <?php if (!empty($ds['note'])): ?>
                    <div class="mod-note"><?= htmlspecialchars($ds['note']) ?></div>
                <?php endif; ?>
                <table class="<?= $isProfitLoss ? 'profit-loss-table' : '' ?>">
                    <?php if (!empty($ds['headers'])): ?>
                        <thead>
                            <tr>
                                <?php foreach ($ds['headers'] as $h): ?>
                                    <th><?= htmlspecialchars((string)$h) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                    <?php endif; ?>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="<?= max(1, count($headers)) ?>" class="empty-row">No records found for selected filters.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $row): ?>
                                <?php
                                    $cells = \App\Core\MoneyFormatter::formatExportRow($row, $headers);
                                    $rowLabel = (string)($cells[0] ?? '');
                                    $footer = null;
                                    if ($isProfitLoss && str_starts_with($rowLabel, 'TOTAL GROSS')) {
                                        $footer = ['pnl-gross-row', 'GEN / SOLD'];
                                    } elseif ($isProfitLoss && str_starts_with($rowLabel, 'LESS: OPERATING EXPENSES')) {
                                        $footer = ['pnl-expense-row', 'REALIZED P/L'];
                                    } elseif ($isProfitLoss && str_starts_with($rowLabel, 'FINAL NET PROFIT / LOSS')) {
                                        $footer = ['pnl-net-row', 'EXPECTED P/L'];
                                    }
                                    $statusIndex = $headerIndexes['STATUS'] ?? -1;
                                    $renderCell = static function ($cell, int $index) use ($isProfitLoss, $statusIndex): string {
                                        $value = htmlspecialchars((string)($cell ?? ''));
                                        if ($isProfitLoss && $index === $statusIndex && $value !== '') {
                                            $tone = stripos($value, 'cost not set') !== false || stripos($value, 'cost missing') !== false
                                                ? 'warning'
                                                : (stripos($value, 'loss') !== false
                                                    ? 'loss'
                                                    : (stripos($value, 'profit') !== false ? 'profit' : 'neutral'));
                                            return '<td><span class="pnl-status ' . $tone . '">' . $value . '</span></td>';
                                        }
                                        return '<td>' . $value . '</td>';
                                    };
                                ?>
                                <?php if ($footer !== null): ?>
                                    <?php $span = $headerIndexes[$footer[1]] ?? 1; ?>
                                    <tr class="<?= $footer[0] ?>">
                                        <td colspan="<?= $span ?>"><?= htmlspecialchars($rowLabel) ?></td>
                                        <?php for ($cellIndex = $span; $cellIndex < count($cells); $cellIndex++): ?>
                                            <?= $renderCell($cells[$cellIndex], $cellIndex) ?>
                                        <?php endfor; ?>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <?php foreach ($cells as $cellIndex => $cell): ?>
                                            <?= $renderCell($cell, (int)$cellIndex) ?>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
