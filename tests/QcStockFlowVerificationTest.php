<?php
// tests/QcStockFlowVerificationTest.php
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(__DIR__ . '/../.env');

use App\Core\DB;
use App\Core\Auth;
use App\Services\StockService;

Auth::startSession();

class QcStockFlowVerificationTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $cond, string $msg): void
    {
        if ($cond) {
            $this->passed++;
            echo "  [PASS] {$msg}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$msg}\n";
        }
    }

    public function run(): void
    {
        echo "=== Running QcStockFlowVerificationTest ===\n\n";

        $concern = DB::fetch("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        $cid = (int)($concern['id'] ?? 1);
        $cat = DB::fetch("SELECT id FROM categories WHERE concern_id = ? AND status = 'active' ORDER BY id ASC LIMIT 1", [$cid]);
        $createdCatId = null;
        if (!$cat) {
            DB::query("INSERT INTO categories (concern_id, name, code, status, created_at) VALUES (?, 'QC Test Cat', 'QTC', 'active', NOW())", [$cid]);
            $createdCatId = (int)DB::lastInsertId();
            $catId = $createdCatId;
        } else {
            $catId = (int)$cat['id'];
        }

        $suffix = (string)rand(10000, 99999);
        $variantId = 0;
        $stitchId = 0;
        $qcId = 0;

        try {
            $resVar = \App\Services\VariantService::findOrCreate($cid, [
                'name' => 'QC-FLOW-GARMENT-' . $suffix,
                'category_id' => $catId,
                'size' => 'M',
                'color' => 'Navy',
                'price' => 500.0,
                'mrp' => 700.0,
                'creation_date' => '2026-11-10',
            ]);
            $variantId = (int)$resVar['variant_id'];

            DB::query(
                "INSERT INTO stitching_logs (concern_id, log_no, batch_no, stitching_name, status, input_pieces, cut_pieces, stitched_pieces, stitching_date, created_at)
                 VALUES (?, ?, ?, 'QC FLOW TEST', 'in_progress', 5, 5, 5, '2026-11-10', NOW())",
                [$cid, 'STCH-QC-' . $suffix, 'STCH-QC-' . $suffix]
            );
            $stitchId = (int)DB::lastInsertId();

            DB::query(
                "INSERT INTO stitching_items (stitching_id, variant_id, size, color, product_code, variant_name, cut_qty, stitching_qty, per_pc_weight, total_weight, base_price, discount_price)
                 VALUES (?, ?, 'M', 'Navy', ?, ?, 5, 5, 0.25, 1.25, 700, 500)",
                [$stitchId, $variantId, (string)$variantId, 'QC-FLOW-GARMENT-' . $suffix]
            );
            $stitchItemId = (int)DB::lastInsertId();

            DB::query(
                "INSERT INTO qc_inspections (concern_id, qc_no, batch_no, variant_id, stitching_batch_id, inspected_qty, passed_qty, rework_qty, rejected_qty, location, status, inspector_id, created_at)
                 VALUES (?, ?, ?, ?, ?, 5, 3, 1, 1, 'Main Store', 'PENDING', 1, NOW())",
                [$cid, 'QC-TST-' . $suffix, 'STCH-QC-' . $suffix, $variantId, $stitchId]
            );
            $qcId = (int)DB::lastInsertId();

            DB::query(
                "INSERT INTO qc_inspection_items (qc_id, variant_id, stitching_item_id, size, color, product_code, variant_name, inspected_qty, passed_qty, rejected_qty, rework_qty)
                 VALUES (?, ?, ?, 'M', 'Navy', ?, ?, 5, 3, 1, 1)",
                [$qcId, $variantId, $stitchItemId, (string)$variantId, 'QC-FLOW-GARMENT-' . $suffix]
            );
            $qcItemId = (int)DB::lastInsertId();

            $verdicts = ['PASSED', 'PASSED', 'PASSED', 'REJECTED', 'REWORK'];
            foreach ($verdicts as $idx => $v) {
                DB::query(
                    "INSERT INTO qc_piece_items (qc_id, qc_item_id, variant_id, stitching_item_id, tag_code, piece_number, total_variant_pieces, size, color, catalog_name, verdict)
                     VALUES (?, ?, ?, ?, ?, ?, 5, 'M', 'Navy', 'QC Test', ?)",
                    [$qcId, $qcItemId, $variantId, $stitchItemId, 'GRMV' . $variantId, $idx + 1, $v]
                );
            }

            // Simulate completeQcInspection cleanly
            $prodCtrl = new class extends \App\Controllers\ProductionController {
                public string $lastRedirect = '';
                protected function validateCsrf(): void {}
                protected function redirect(string $path): void { $this->lastRedirect = $path; }
            };
            $superUser = DB::fetch("SELECT * FROM users WHERE concern_id IS NULL ORDER BY id ASC LIMIT 1");
            $_SESSION['user_id'] = (int)($superUser['id'] ?? 1);
            $_SESSION['user'] = $superUser;
            unset($_SESSION['super_admin_concern_id'], $_SESSION['concern_id']);
            $_POST = [
                'csrf_token' => Auth::csrfToken(),
                'qc_id' => $qcId,
                'location' => 'Main Store',
            ];
            $prodCtrl->completeQcInspection();
            if (!empty($_SESSION['flash_error'])) {
                echo "  [ERR] flash_error=" . $_SESSION['flash_error'] . "\n";
            }

            $qcRow = DB::fetch("SELECT status, passed_qty, rejected_qty, rework_qty FROM qc_inspections WHERE id = ?", [$qcId]);
            $stockQty = StockService::getQty($cid, $variantId, 'Main Store');
            $ledgerRow = DB::fetch("SELECT ref_module, qty_in FROM stock_ledger WHERE concern_id = ? AND variant_id = ? AND ref_id = ? AND ref_module = 'Production QC'", [$cid, $variantId, $qcId]);
            $varDates = DB::fetch("SELECT creation_date, creation_month, creation_year FROM variants WHERE id = ?", [$variantId]);

            $this->assert($qcRow && strtoupper($qcRow['status']) === 'REWORK' && (float)$qcRow['passed_qty'] === 3.0, 'completeQcInspection() updates QC status & passed_qty cleanly in ALL CONCERNS mode.');
            $this->assert($stockQty === 3.0, 'completeQcInspection() credits passed pieces (3.0) directly into stocks.');
            $this->assert($ledgerRow && (float)$ledgerRow['qty_in'] === 3.0, 'completeQcInspection() logs Production QC ledger entry.');
            $this->assert($varDates && $varDates['creation_date'] === '2026-11-10' && (int)$varDates['creation_month'] === 11, 'completeQcInspection() preserves Stitching Date (2026-11-10) on variant instead of overwriting with today.');

            // Simulate reinspecting the 1 REWORK piece -> PASSED in ALL CONCERNS mode
            $_POST = [
                'csrf_token' => Auth::csrfToken(),
                'id' => $qcId,
                'passed_add' => 1,
                'rejected_add' => 0,
                'variant_id' => $variantId,
                'rework_notes' => 'Repaired cleanly',
            ];
            $prodCtrl->reinspectQc();
            $stockAfterRework = StockService::getQty($cid, $variantId, 'Main Store');
            $this->assert($stockAfterRework === 4.0, 'reinspectQc() credits reworked passed piece (+1 => 4.0 total) into stocks.');

            $qcStockedQty = (float)(DB::fetchValue(
                "SELECT COALESCE(SUM(qty_in), 0)
                 FROM stock_ledger
                 WHERE concern_id = ? AND variant_id = ? AND qty_in > 0
                   AND ref_module IN ('Production QC', 'Production QC Rework', 'QC Inspection', 'Production Inward')",
                [$cid, $variantId]
            ) ?? 0);
            $this->assert($qcStockedQty === 4.0, 'QC List stocked ledger query totals 4.0 pcs across initial QC + rework.');

            $stockControllerSrc = (string)file_get_contents(__DIR__ . '/../app/controllers/StockController.php');
            $this->assert(
                str_contains($stockControllerSrc, "WHEN 'Production QC Rework' THEN 'own'"),
                'StockController classifies Production QC Rework ledger entries as own stock.'
            );

            // Verify QC List UI & Details UI offer direct Add Stock controls when PENDING and 0 pending pieces
            $qcStocksSrc = (string)file_get_contents(__DIR__ . '/../app/views/concern/qc_stocks.php');
            $qcDetailsSrc = (string)file_get_contents(__DIR__ . '/../app/views/concern/qc_details.php');
            $this->assert(
                str_contains($qcStocksSrc, '/production/qc/complete-inspection')
                && str_contains($qcStocksSrc, 'Add Stock')
                && str_contains($qcDetailsSrc, '/production/qc/complete-inspection')
                && str_contains($qcDetailsSrc, 'Add Passed Pieces to Stock'),
                'QC List and QC Details expose direct Add Stock controls for verdict-complete PENDING batches.'
            );
        } finally {
            if ($qcId > 0) {
                DB::query("DELETE FROM stock_ledger WHERE concern_id = ? AND variant_id = ? AND ref_id = ?", [$cid, $variantId, $qcId]);
                DB::query("DELETE FROM batches WHERE qc_batch_id = ?", [$qcId]);
                DB::query("DELETE FROM qc_piece_items WHERE qc_id = ?", [$qcId]);
                DB::query("DELETE FROM qc_inspection_items WHERE qc_id = ?", [$qcId]);
                DB::query("DELETE FROM qc_inspections WHERE id = ?", [$qcId]);
            }
            if ($variantId > 0) {
                DB::query("DELETE FROM stocks WHERE concern_id = ? AND variant_id = ?", [$cid, $variantId]);
                DB::query("DELETE FROM variants WHERE id = ?", [$variantId]);
            }
            if ($stitchId > 0) {
                DB::query("DELETE FROM stitching_items WHERE stitching_id = ?", [$stitchId]);
                DB::query("DELETE FROM stitching_logs WHERE id = ?", [$stitchId]);
            }
            if ($createdCatId !== null) {
                DB::query("DELETE FROM categories WHERE id = ?", [$createdCatId]);
            }
        }

        echo "\nSummary: {$this->passed} passed, {$this->failed} failed.\n";
        if ($this->failed > 0) {
            exit(1);
        }
    }
}

(new QcStockFlowVerificationTest())->run();
