<?php

namespace App\Services;

use App\Core\DB;
use Exception;
use SimpleXMLElement;
use ZipArchive;

/**
 * Parses multi-sheet .xlsx / .csv catalog workbooks, cross-checks against
 * existing Catalog Management tables, and imports only missing records.
 */
class CatalogExcelImportService
{
    /**
     * Parse an uploaded .xlsx or .csv file into per-sheet extracted catalog rows
     * annotated with live DB existence status.
     */
    public static function parseAndCrossCheck(string $filePath, string $originalName, ?int $concernId = null): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            $rawSheets = [
                ['name' => pathinfo($originalName, PATHINFO_FILENAME) ?: 'CSV', 'grid' => self::parseCsvToGrid($filePath)],
            ];
        } elseif ($ext === 'xlsx') {
            $rawSheets = self::parseXlsxToGrids($filePath);
        } else {
            throw new Exception('Unsupported file type. Please upload an .xlsx or .csv file.');
        }

        $lookup = self::loadExistingLookup();
        $sheets = [];

        foreach ($rawSheets as $sheet) {
            $extracted = self::extractRowsFromGrid($sheet['grid']);
            $annotated = [];
            $seenRowKeys = [];

            foreach ($extracted as $item) {
                $cat = trim($item['category']);
                $sub = trim($item['subcategory']);
                $itm = trim($item['item_name']);
                $hsn = self::normalizeHsn($item['hsn_code']);
                $gst = $item['gst_rate'];

                if ($cat === '' && $sub === '' && $itm === '' && $hsn === '') {
                    continue;
                }

                $rowKey = strtolower($cat . '|' . $sub . '|' . $itm . '|' . $hsn);
                if (isset($seenRowKeys[$rowKey])) {
                    continue;
                }
                $seenRowKeys[$rowKey] = true;

                $catKey = strtolower($cat);
                $catExists = $cat !== '' && isset($lookup['categories'][$catKey]);

                $subKey = $catKey . '|' . strtolower($sub);
                $subExists = $sub !== '' && $cat !== '' && isset($lookup['subcategories'][$subKey]);

                $itmKey = $subKey . '|' . strtolower($itm);
                $itmCatKey = $catKey . '|' . strtolower($itm);
                $itmNameKey = strtolower($itm);
                $itmExists = $itm !== '' && (
                    isset($lookup['items'][$itmKey])
                    || ($cat !== '' && isset($lookup['items_by_cat'][$itmCatKey]))
                    || isset($lookup['items_by_name'][$itmNameKey])
                );

                $hsnKey = strtoupper($hsn);
                $hsnExists = $hsn !== '' && isset($lookup['hsns'][$hsnKey]);

                $annotated[] = [
                    'row_num' => $item['row_num'],
                    'category' => $cat,
                    'subcategory' => $sub,
                    'item_name' => $itm,
                    'hsn_code' => $hsn,
                    'gst_rate' => $gst,
                    'cat_status' => $cat === '' ? 'empty' : ($catExists ? 'exists' : 'new'),
                    'sub_status' => $sub === '' ? 'empty' : ($subExists ? 'exists' : 'new'),
                    'item_status' => $itm === '' ? 'empty' : ($itmExists ? 'exists' : 'new'),
                    'hsn_status' => $hsn === '' ? 'empty' : ($hsnExists ? 'exists' : 'new'),
                ];
            }

            $sheets[] = [
                'name' => $sheet['name'],
                'rows' => $annotated,
                'stats' => self::computeSheetStats($annotated),
            ];
        }

        return [
            'file_name' => $originalName,
            'sheets' => $sheets,
        ];
    }

    /**
     * Commit extracted rows to Catalog Management tables, skipping any record
     * that already exists (case-insensitive).
     */
    public static function commitRows(array $rows, ?int $concernId = null): array
    {
        $targetConcernId = ($concernId && $concernId > 0) ? $concernId : 1;
        $lookup = self::loadExistingLookup();

        $counts = [
            'categories_added' => 0,
            'categories_skipped' => 0,
            'subcategories_added' => 0,
            'subcategories_skipped' => 0,
            'items_added' => 0,
            'items_skipped' => 0,
            'hsn_added' => 0,
            'hsn_skipped' => 0,
        ];

        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                $cat = trim((string)($row['category'] ?? ''));
                $sub = trim((string)($row['subcategory'] ?? ''));
                $itm = trim((string)($row['item_name'] ?? ''));
                $hsn = self::normalizeHsn((string)($row['hsn_code'] ?? ''));
                $gst = isset($row['gst_rate']) && $row['gst_rate'] !== '' && $row['gst_rate'] !== null
                    ? (float)$row['gst_rate']
                    : 0.0;

                // 1. HSN Master
                if ($hsn !== '') {
                    $hsnKey = strtoupper($hsn);
                    if (isset($lookup['hsns'][$hsnKey])) {
                        $counts['hsn_skipped']++;
                    } else {
                        $desc = $itm !== '' ? $itm : ($sub !== '' ? $sub : $cat);
                        DB::query(
                            "INSERT INTO hsn_masters (concern_id, code_type, hsn_code, description, category, gst_rate, is_active)
                             VALUES (?, 'HSN', ?, ?, ?, ?, 1)",
                            [$targetConcernId, $hsn, mb_substr($desc, 0, 255), mb_substr($cat ?: 'General', 0, 100), $gst]
                        );
                        $lookup['hsns'][$hsnKey] = (int)DB::lastInsertId();
                        $counts['hsn_added']++;
                    }
                }

                // 2. Category (Tier-1)
                $catId = null;
                if ($cat !== '') {
                    $catKey = strtolower($cat);
                    if (isset($lookup['categories'][$catKey])) {
                        $catId = $lookup['categories'][$catKey];
                        $counts['categories_skipped']++;
                    } else {
                        $catCode = self::makeCode($cat, 10);
                        DB::query(
                            "INSERT INTO categories (concern_id, name, code, default_hsn, status)
                             VALUES (?, ?, ?, ?, 'active')",
                            [$targetConcernId, mb_substr($cat, 0, 100), $catCode, $hsn !== '' ? $hsn : null]
                        );
                        $catId = (int)DB::lastInsertId();
                        $lookup['categories'][$catKey] = $catId;
                        $counts['categories_added']++;
                    }
                }

                // 3. Subcategory (Tier-2)
                $subId = null;
                if ($sub !== '' && $catId !== null) {
                    $subKey = strtolower($cat) . '|' . strtolower($sub);
                    if (isset($lookup['subcategories'][$subKey])) {
                        $subId = $lookup['subcategories'][$subKey]['id'];
                        // Link default_hsn only if currently blank
                        if ($hsn !== '' && empty($lookup['subcategories'][$subKey]['default_hsn'])) {
                            DB::query("UPDATE subcategories SET default_hsn = ? WHERE id = ?", [$hsn, $subId]);
                            $lookup['subcategories'][$subKey]['default_hsn'] = $hsn;
                        }
                        $counts['subcategories_skipped']++;
                    } else {
                        $subCode = self::makeCode($sub, 10);
                        DB::query(
                            "INSERT INTO subcategories (concern_id, category_id, name, code, default_hsn, status)
                             VALUES (?, ?, ?, ?, ?, 'active')",
                            [$targetConcernId, $catId, mb_substr($sub, 0, 100), $subCode, $hsn !== '' ? $hsn : null]
                        );
                        $subId = (int)DB::lastInsertId();
                        $lookup['subcategories'][$subKey] = ['id' => $subId, 'default_hsn' => $hsn];
                        $counts['subcategories_added']++;
                    }
                }

                // 4. Item Name (Tier-3 sub_subcategories)
                if ($itm !== '' && $subId !== null) {
                    $itmKey = strtolower($cat) . '|' . strtolower($sub) . '|' . strtolower($itm);
                    $itmCatKey = strtolower($cat) . '|' . strtolower($itm);
                    $itmNameKey = strtolower($itm);
                    if (
                        isset($lookup['items'][$itmKey])
                        || isset($lookup['items_by_cat'][$itmCatKey])
                        || isset($lookup['items_by_name'][$itmNameKey])
                    ) {
                        $counts['items_skipped']++;
                    } else {
                        $itmCode = self::makeCode($itm, 20);
                        DB::query(
                            "INSERT INTO sub_subcategories (concern_id, subcategory_id, name, code, status)
                             VALUES (?, ?, ?, ?, 'active')",
                            [$targetConcernId, $subId, mb_substr($itm, 0, 100), $itmCode]
                        );
                        $newItmId = (int)DB::lastInsertId();
                        $lookup['items'][$itmKey] = $newItmId;
                        $lookup['items_by_cat'][$itmCatKey] = $newItmId;
                        $lookup['items_by_name'][$itmNameKey] = $newItmId;
                        $counts['items_added']++;
                    }
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            if (DB::pdo()->inTransaction()) {
                DB::rollBack();
            }
            throw $e;
        }

        return $counts;
    }

    private static function loadExistingLookup(): array
    {
        $categories = [];
        foreach (DB::fetchAll('SELECT id, name FROM categories') as $c) {
            $k = strtolower(trim((string)($c['name'] ?? '')));
            if ($k !== '' && !isset($categories[$k])) {
                $categories[$k] = (int)$c['id'];
            }
        }

        $subcategories = [];
        foreach (DB::fetchAll(
            'SELECT s.id, s.name, s.default_hsn, c.name AS cat_name
             FROM subcategories s
             JOIN categories c ON c.id = s.category_id'
        ) as $s) {
            $k = strtolower(trim((string)($s['cat_name'] ?? ''))) . '|' . strtolower(trim((string)($s['name'] ?? '')));
            if (!isset($subcategories[$k])) {
                $subcategories[$k] = [
                    'id' => (int)$s['id'],
                    'default_hsn' => trim((string)($s['default_hsn'] ?? '')),
                ];
            }
        }

        $items = [];
        $itemsByCat = [];
        $itemsByName = [];
        foreach (DB::fetchAll(
            'SELECT ss.id, ss.name, s.name AS sub_name, c.name AS cat_name
             FROM sub_subcategories ss
             JOIN subcategories s ON s.id = ss.subcategory_id
             JOIN categories c ON c.id = s.category_id'
        ) as $it) {
            $catNorm = strtolower(trim((string)($it['cat_name'] ?? '')));
            $subNorm = strtolower(trim((string)($it['sub_name'] ?? '')));
            $itmNorm = strtolower(trim((string)($it['name'] ?? '')));
            if ($itmNorm === '') {
                continue;
            }
            $k = $catNorm . '|' . $subNorm . '|' . $itmNorm;
            if (!isset($items[$k])) {
                $items[$k] = (int)$it['id'];
            }
            $ck = $catNorm . '|' . $itmNorm;
            if (!isset($itemsByCat[$ck])) {
                $itemsByCat[$ck] = (int)$it['id'];
            }
            if (!isset($itemsByName[$itmNorm])) {
                $itemsByName[$itmNorm] = (int)$it['id'];
            }
        }

        $hsns = [];
        foreach (DB::fetchAll("SELECT id, hsn_code FROM hsn_masters WHERE code_type = 'HSN' AND is_active = 1") as $h) {
            $k = strtoupper(trim((string)($h['hsn_code'] ?? '')));
            if ($k !== '' && !isset($hsns[$k])) {
                $hsns[$k] = (int)$h['id'];
            }
        }

        return [
            'categories' => $categories,
            'subcategories' => $subcategories,
            'items' => $items,
            'items_by_cat' => $itemsByCat,
            'items_by_name' => $itemsByName,
            'hsns' => $hsns,
        ];
    }

    private static function computeSheetStats(array $rows): array
    {
        $newCats = [];
        $newSubs = [];
        $newItems = [];
        $newHsns = [];
        $skipped = 0;

        foreach ($rows as $r) {
            if ($r['cat_status'] === 'new') $newCats[strtolower($r['category'])] = true;
            if ($r['sub_status'] === 'new') $newSubs[strtolower($r['category'] . '|' . $r['subcategory'])] = true;
            if ($r['item_status'] === 'new') $newItems[strtolower($r['category'] . '|' . $r['subcategory'] . '|' . $r['item_name'])] = true;
            if ($r['hsn_status'] === 'new') $newHsns[strtoupper($r['hsn_code'])] = true;

            $hasNew = ($r['cat_status'] === 'new' || $r['sub_status'] === 'new' || $r['item_status'] === 'new' || $r['hsn_status'] === 'new');
            if (!$hasNew) {
                $skipped++;
            }
        }

        return [
            'total_rows' => count($rows),
            'new_categories' => count($newCats),
            'new_subcategories' => count($newSubs),
            'new_items' => count($newItems),
            'new_hsns' => count($newHsns),
            'fully_existing_rows' => $skipped,
        ];
    }

    /**
     * Detect one or more side-by-side header blocks on a sheet grid and extract
     * Category, Subcategory, Item Name, HSN Code, and GST Rate with parent carry-forward.
     */
    private static function extractRowsFromGrid(array $grid): array
    {
        if (empty($grid)) {
            return [];
        }

        $headerRowIdx = null;
        $blocks = [];

        foreach ($grid as $rIdx => $row) {
            if ($rIdx > 10) {
                break;
            }
            $detected = self::detectHeaderBlocks($row);
            if (!empty($detected)) {
                $headerRowIdx = $rIdx;
                $blocks = $detected;
                break;
            }
        }

        if ($headerRowIdx === null || empty($blocks)) {
            return [];
        }

        $results = [];
        $carry = [];
        foreach ($blocks as $bIdx => $_) {
            $carry[$bIdx] = ['category' => '', 'subcategory' => ''];
        }

        foreach ($grid as $rIdx => $row) {
            if ($rIdx <= $headerRowIdx) {
                continue;
            }

            foreach ($blocks as $bIdx => $b) {
                $rawCat = isset($b['category']) ? trim((string)($row[$b['category']]['val'] ?? '')) : '';
                $rawSub = isset($b['subcategory']) ? trim((string)($row[$b['subcategory']]['val'] ?? '')) : '';
                $rawItm = isset($b['item_name']) ? trim((string)($row[$b['item_name']]['val'] ?? '')) : '';
                $rawHsn = isset($b['hsn']) ? trim((string)($row[$b['hsn']]['val'] ?? '')) : '';
                $rawGstCell = isset($b['gst']) ? ($row[$b['gst']] ?? null) : null;

                if ($rawCat !== '') {
                    $carry[$bIdx]['category'] = $rawCat;
                    if ($rawSub === '') {
                        $carry[$bIdx]['subcategory'] = '';
                    }
                }
                if ($rawSub !== '') {
                    $carry[$bIdx]['subcategory'] = $rawSub;
                }

                // Skip rows that have no item name and no HSN (unless a new category/subcategory was explicitly given on this row)
                if ($rawItm === '' && $rawHsn === '' && $rawCat === '' && $rawSub === '') {
                    continue;
                }
                if ($rawItm === '' && $rawHsn === '') {
                    continue;
                }

                $cat = $rawCat !== '' ? $rawCat : $carry[$bIdx]['category'];
                $sub = $rawSub !== '' ? $rawSub : $carry[$bIdx]['subcategory'];
                $gst = self::parseGstValue($rawGstCell);

                $results[] = [
                    'row_num' => $rIdx,
                    'category' => $cat,
                    'subcategory' => $sub,
                    'item_name' => $rawItm,
                    'hsn_code' => $rawHsn,
                    'gst_rate' => $gst,
                ];
            }
        }

        return $results;
    }

    /**
     * Detect one or multiple table blocks in a header row (supports side-by-side tables
     * as well as Sheet2-style "SUB C | P | C" headers and typos like "Catergory").
     */
    private static function detectHeaderBlocks(array $row): array
    {
        if (empty($row)) {
            return [];
        }
        $maxCol = max(array_keys($row));
        $blocks = [];
        $current = [];

        for ($c = 0; $c <= $maxCol; $c++) {
            $raw = trim((string)($row[$c]['val'] ?? ''));
            $norm = preg_replace('/[^a-z0-9]+/', '', strtolower($raw));
            if ($norm === '') {
                continue;
            }

            $role = null;
            if (in_array($norm, ['category', 'catergory', 'c', 'maincategory'], true)) {
                $role = 'category';
            } elseif (in_array($norm, ['subcategory', 'subc', 'subcat'], true)) {
                $role = 'subcategory';
            } elseif (in_array($norm, ['itemname', 'item', 'p', 'product', 'productname'], true)) {
                $role = 'item_name';
            } elseif (in_array($norm, ['hsncode', 'hsn'], true)) {
                $role = 'hsn';
            } elseif (in_array($norm, ['gst', 'gstrate'], true)) {
                $role = 'gst';
            }

            if ($role !== null) {
                if (isset($current[$role])) {
                    if (isset($current['item_name']) || isset($current['category'])) {
                        $blocks[] = $current;
                    }
                    $current = [];
                }
                $current[$role] = $c;
            }
        }

        if (!empty($current) && (isset($current['item_name']) || isset($current['category']))) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    private static function parseGstValue(?array $cell): ?float
    {
        if (!$cell) {
            return null;
        }
        $raw = trim((string)($cell['val'] ?? ''));
        if ($raw === '') {
            return null;
        }

        $hasPercentSign = str_contains($raw, '%');
        $clean = str_replace(['%', ' '], '', $raw);
        if (!is_numeric($clean)) {
            return null;
        }

        $num = (float)$clean;
        // In Excel, 5% is often stored as 0.05 with a percentage number format
        if (!$hasPercentSign && !empty($cell['is_percent']) && $num > 0 && $num <= 1) {
            $num *= 100;
        } elseif (!$hasPercentSign && $num > 0 && $num < 1) {
            $num *= 100;
        }

        return round($num, 2);
    }

    private static function normalizeHsn(string $hsn): string
    {
        $hsn = trim($hsn);
        if ($hsn === '') {
            return '';
        }
        return preg_replace('/\s+/', '', $hsn);
    }

    private static function makeCode(string $name, int $maxLen): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]+/i', '', $name));
        return substr($clean ?: 'CAT', 0, $maxLen);
    }

    private static function parseCsvToGrid(string $filePath): array
    {
        $grid = [];
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            throw new Exception('Unable to open uploaded CSV file.');
        }
        $rowIdx = 1;
        while (($data = fgetcsv($handle)) !== false) {
            foreach ($data as $cIdx => $val) {
                $grid[$rowIdx][$cIdx] = ['val' => trim((string)$val), 'is_percent' => false];
            }
            $rowIdx++;
        }
        fclose($handle);
        return $grid;
    }

    private static function parseXlsxToGrids(string $filePath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new Exception('PHP ZipArchive extension is required to read .xlsx files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new Exception('Invalid or corrupted .xlsx file.');
        }

        // 1. Shared strings
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $ss = @simplexml_load_string($ssXml);
            if ($ss) {
                foreach ($ss->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string)$r->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        // 2. Styles (to detect percentage number formats)
        $percentStyleIds = self::extractPercentStyleIds($zip->getFromName('xl/styles.xml'));

        // 3. Workbook sheet list & relationships
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($workbookXml === false || $relsXml === false) {
            $zip->close();
            throw new Exception('Invalid .xlsx structure: missing workbook metadata.');
        }

        $wb = @simplexml_load_string($workbookXml);
        $rels = @simplexml_load_string($relsXml);
        if (!$wb || !$rels) {
            $zip->close();
            throw new Exception('Unable to parse .xlsx workbook XML.');
        }

        $relTargets = [];
        foreach ($rels->Relationship as $rel) {
            $id = (string)$rel['Id'];
            $target = ltrim((string)$rel['Target'], '/');
            if (!str_starts_with($target, 'xl/')) {
                $target = 'xl/' . $target;
            }
            $relTargets[$id] = $target;
        }

        $sheets = [];
        $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        foreach ($wb->sheets->sheet as $sheetNode) {
            $name = (string)$sheetNode['name'];
            $rId = (string)$sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $target = $relTargets[$rId] ?? null;
            if (!$target) {
                continue;
            }
            $sheetXml = $zip->getFromName($target);
            if ($sheetXml === false) {
                continue;
            }
            $sheets[] = [
                'name' => $name,
                'grid' => self::parseWorksheetXml($sheetXml, $sharedStrings, $percentStyleIds),
            ];
        }

        $zip->close();
        return $sheets;
    }

    private static function extractPercentStyleIds($stylesXml): array
    {
        if ($stylesXml === false) {
            return [];
        }
        $styles = @simplexml_load_string($stylesXml);
        if (!$styles) {
            return [];
        }

        $customPercentFmtIds = [9 => true, 10 => true];
        if (isset($styles->numFmts->numFmt)) {
            foreach ($styles->numFmts->numFmt as $nf) {
                $fmtId = (int)$nf['numFmtId'];
                $code = (string)$nf['formatCode'];
                if (str_contains($code, '%')) {
                    $customPercentFmtIds[$fmtId] = true;
                }
            }
        }

        $percentXf = [];
        if (isset($styles->cellXfs->xf)) {
            $idx = 0;
            foreach ($styles->cellXfs->xf as $xf) {
                $numFmtId = (int)$xf['numFmtId'];
                if (isset($customPercentFmtIds[$numFmtId])) {
                    $percentXf[$idx] = true;
                }
                $idx++;
            }
        }

        return $percentXf;
    }

    private static function parseWorksheetXml(string $xmlString, array $sharedStrings, array $percentStyleIds): array
    {
        $xml = @simplexml_load_string($xmlString);
        if (!$xml || !isset($xml->sheetData->row)) {
            return [];
        }

        $grid = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowIdx = (int)$rowNode['r'];
            foreach ($rowNode->c as $c) {
                $ref = (string)$c['r'];
                $colLetters = preg_replace('/[0-9]+/', '', $ref);
                $colIdx = self::colLettersToIndex($colLetters);
                $type = (string)$c['t'];
                $styleIdx = isset($c['s']) ? (int)$c['s'] : -1;
                $isPercent = $styleIdx >= 0 && isset($percentStyleIds[$styleIdx]);

                $val = '';
                if ($type === 's') {
                    $ssIdx = (int)$c->v;
                    $val = $sharedStrings[$ssIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($c->is->t)) {
                        $val = (string)$c->is->t;
                    } elseif (isset($c->is->r)) {
                        foreach ($c->is->r as $r) {
                            $val .= (string)$r->t;
                        }
                    }
                } elseif (isset($c->v)) {
                    $val = (string)$c->v;
                }

                $grid[$rowIdx][$colIdx] = [
                    'val' => trim($val),
                    'is_percent' => $isPercent,
                ];
            }
        }

        return $grid;
    }

    private static function colLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }
}
