<?php

namespace App\Services;

class SimplePurePdfWriter
{
    public static function render(array $lines): string
    {
        $normalized = [];
        foreach ($lines as $line) {
            $line = (string)$line;
            if (function_exists('iconv')) {
                $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $line);
                if ($converted !== false) {
                    $line = $converted;
                }
            }
            $line = preg_replace('/[^\x20-\x7E]/', '', $line) ?? '';
            foreach (explode("\n", wordwrap($line, 105, "\n", true)) as $wrappedLine) {
                $normalized[] = $wrappedLine;
            }
        }
        if ($normalized === []) {
            $normalized[] = 'No report data available.';
        }

        $pages = array_chunk($normalized, 48);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $pageIds = [];

        foreach ($pages as $index => $pageLines) {
            $pageId = 4 + ($index * 2);
            $contentId = $pageId + 1;
            $pageIds[] = $pageId . ' 0 R';
            $content = "BT\n/F1 10 Tf\n50 790 Td\n14 TL\n";
            foreach ($pageLines as $line) {
                $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
                $content .= '(' . $escaped . ") Tj\nT*\n";
            }
            $content .= "ET";

            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageIds) . '] /Count ' . count($pageIds) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($id = 1; $id < $count; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
