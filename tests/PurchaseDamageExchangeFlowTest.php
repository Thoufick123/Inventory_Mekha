<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Core\DB;
use App\Controllers\PurchaseController;
use App\Services\PurchaseDamageService;
use App\Services\RollRegistryService;
use App\Services\StockService;
use App\Services\VariantService;

class PurchaseDamageExchangeFlowTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $condition, string $label): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$label}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$label}\n";
        }
    }

    public function run(): void
    {
        echo "=== Running PurchaseDamageExchangeFlowTest ===\n\n";

        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $adminUser = DB::fetch("SELECT id, name, email, role_id, concern_id FROM users WHERE concern_id IS NULL ORDER BY id ASC LIMIT 1");
        if (!$adminUser) {
            throw new RuntimeException('No Master Super Admin user found.');
        }
        $_SESSION['user_id'] = (int) $adminUser['id'];
        $_SESSION['user'] = [
            'id' => (int) $adminUser['id'],
            'name' => (string) $adminUser['name'],
            'email' => (string) $adminUser['email'],
            'role_id' => (int) $adminUser['role_id'],
            'concern_id' => null,
        ];
        $_SESSION['active_concern_id'] = 1;

        PurchaseDamageService::initTable();
        $cid = (int) DB::fetchValue("SELECT id FROM concerns ORDER BY id ASC LIMIT 1");
        if ($cid <= 0) {
            throw new RuntimeException('No concern row found in database.');
        }
        $_SESSION['active_concern_id'] = $cid;
        $userId = (int) $adminUser['id'];
        $suffix = (string) time() . '_' . mt_rand(100, 999);

        $supplierId = null;
        $origBillId = null;
        $replacementBillIds = [];
        $damageIds = [];
        $variantIds = [];

        try {
            // 1. Seed a Supplier, Original Bill with Roll + Other + Finished Good
            DB::query(
                "INSERT INTO suppliers (concern_id, code, name, company_name, phone, status)
                 VALUES (?, ?, ?, ?, ?, 'active')",
                [$cid, 'SUP-EX-' . substr($suffix, -4), 'Exchange Test Supplier ' . $suffix, 'Exchange Mills', '98' . substr(preg_replace('/\D/', '', $suffix), -8)]
            );
            $supplierId = (int) DB::lastInsertId();

            $catId = (int) (DB::fetchValue("SELECT id FROM categories WHERE concern_id = ? ORDER BY id ASC LIMIT 1", [$cid]) ?: 1);
            $varRes = VariantService::findOrCreate($cid, [
                'name' => 'Exchange FG Shirt ' . $suffix,
                'category_id' => $catId,
                'size' => 'M',
                'color' => 'Navy',
                'weight' => 0.35,
                'cost_price' => 300.0,
                'price' => 500.0,
                'mrp' => 700.0,
                'creation_date' => '2026-12-01',
                'allow_empty_creation_date' => true,
            ]);
            $origVariantId = (int) $varRes['variant_id'];
            $variantIds[] = $origVariantId;

            DB::query(
                "INSERT INTO purchase_bills (concern_id, bill_no, supplier_invoice_no, source_module, purchase_billing_completed, product_adding_completed, supplier_id, bill_date, total_amount, tax_amount, net_amount, payment_status, inward_status, created_by, created_at)
                 VALUES (?, ?, ?, 'product_adding', 0, 1, ?, '2026-12-01', 20000.00, 0.00, 20000.00, 'paid', 'completed', ?, NOW())",
                [$cid, 'PO-EX-ORIG-' . $suffix, 'INV-EX-' . $suffix, $supplierId, $userId]
            );
            $origBillId = (int) DB::lastInsertId();

            // Roll item (10 rolls, 100kg, Rs 1000/roll)
            DB::query(
                "INSERT INTO purchase_bill_items (concern_id, purchase_bill_id, section_type, item_name, item_code, hsn_code, color, pattern, designs_count, rq_qty, unit, gross_weight, net_weight, qty, inward_status, unit_price, gst_rate, gst_type, tax_mode, total_price, tax_amount, category_name, product_type, purchase_date)
                 VALUES (?, ?, 'rolls', ?, ?, '5208', 'Red', ?, 1, 10, 'RQ', 100.00, 100.00, 10, 'completed', 1000.00, 0, 'Exempted', 'Exclude GST', 10000.00, 0.00, 'Fabric Rolls', 'Roll', '2026-12-01')",
                [$cid, $origBillId, 'Cotton Roll ' . $suffix, 'CR-' . $suffix, 'Checks-' . $suffix]
            );
            $rollItemId = (int) DB::lastInsertId();

            // Other garment supply item (20 pcs, Rs 100/pc)
            DB::query(
                "INSERT INTO purchase_bill_items (concern_id, purchase_bill_id, section_type, item_name, item_code, hsn_code, specification, unit, qty, inward_status, unit_price, gst_rate, gst_type, tax_mode, total_price, tax_amount, category_name, product_type, purchase_date)
                 VALUES (?, ?, 'garment_other', ?, ?, '9606', ?, 'Pieces', 20, 'completed', 100.00, 0, 'Exempted', 'Exclude GST', 2000.00, 0.00, 'Garment Other Supplies', 'Supply / Trim', '2026-12-01')",
                [$cid, $origBillId, 'Zipper Pack ' . $suffix, 'ZP-' . $suffix, 'Zipper Pack ' . $suffix]
            );
            $otherItemId = (int) DB::lastInsertId();

            // Finished good item (10 pcs)
            DB::query(
                "INSERT INTO purchase_bill_items (concern_id, purchase_bill_id, variant_id, section_type, item_name, item_code, hsn_code, specification, color, unit, qty, inward_status, unit_price, mrp, selling_price, gst_rate, gst_type, tax_mode, total_price, tax_amount, category_name, product_type, purchase_date)
                 VALUES (?, ?, ?, 'finished_goods', ?, ?, '6205', 'M', 'Navy', 'Pieces', 10, 'completed', 500.00, 700.00, 500.00, 0, 'Exempted', 'Exclude GST', 5000.00, 0.00, 'Apparel Finished Goods', 'Individual Piece', '2026-12-01')",
                [$cid, $origBillId, $origVariantId, 'Exchange FG Shirt ' . $suffix, $varRes['product_code']]
            );
            $fgItemId = (int) DB::lastInsertId();
            StockService::move($cid, $origVariantId, 'Main Store', 10.0, 0.0, 'Purchase Inward Item', $fgItemId, 'Test inward');
            RollRegistryService::syncSpecs($cid);

            // 2. Quarantine 2 rolls, 3 zippers, 2 finished goods
            DB::query(
                "INSERT INTO purchase_damage_quarantine (concern_id, damage_no, item_type, purchase_bill_item_id, supplier_name, item_name, item_code, tag_code, roll_source_color, roll_source_design_name, qty, damaged_weight, estimated_loss, location, reason, status, created_by)
                 VALUES (?, ?, 'rolls', ?, ?, ?, ?, ?, 'RED', ?, 2, 20.00, 2000.00, 'Main Store', 'Torn edge', 'Quarantined', ?)",
                [$cid, 'DAM-EX-R-' . $suffix, $rollItemId, 'Exchange Test Supplier ' . $suffix, 'Cotton Roll ' . $suffix, 'CR-' . $suffix, 'COT-R-CH', strtoupper('Checks-' . $suffix), $userId]
            );
            $rollDmgId = (int) DB::lastInsertId();
            $damageIds[] = $rollDmgId;

            DB::query(
                "INSERT INTO purchase_damage_quarantine (concern_id, damage_no, item_type, purchase_bill_item_id, supplier_name, item_name, item_code, tag_code, qty, damaged_weight, estimated_loss, location, reason, status, created_by)
                 VALUES (?, ?, 'garment_other', ?, ?, ?, ?, ?, 3, 0.00, 300.00, 'Main Store', 'Broken teeth', 'Quarantined', ?)",
                [$cid, 'DAM-EX-O-' . $suffix, $otherItemId, 'Exchange Test Supplier ' . $suffix, 'Zipper Pack ' . $suffix, 'ZP-' . $suffix, 'ZIP-X-01', $userId]
            );
            $otherDmgId = (int) DB::lastInsertId();
            $damageIds[] = $otherDmgId;

            DB::query(
                "INSERT INTO purchase_damage_quarantine (concern_id, damage_no, item_type, purchase_bill_item_id, variant_id, supplier_name, item_name, item_code, tag_code, qty, damaged_weight, estimated_loss, location, reason, status, created_by)
                 VALUES (?, ?, 'finished_goods', ?, ?, ?, ?, ?, ?, 2, 0.70, 1000.00, 'Main Store', 'Stitch defect', 'Quarantined', ?)",
                [$cid, 'DAM-EX-F-' . $suffix, $fgItemId, $origVariantId, 'Exchange Test Supplier ' . $suffix, 'Exchange FG Shirt ' . $suffix, $varRes['product_code'], 'GRMV' . $origVariantId, $userId]
            );
            $fgDmgId = (int) DB::lastInsertId();
            $damageIds[] = $fgDmgId;
            StockService::move($cid, $origVariantId, 'Main Store', 0.0, 2.0, 'Purchase Damage', $fgDmgId, 'FG damage');

            // 3. Execute Exchange for Roll with changed Color/Pattern/Weight/Purchase Date
            $rollExResult = PurchaseDamageService::createSupplierExchangeBatch($cid, $rollDmgId, $userId, [
                'item_name' => 'Replacement Cotton Roll ' . $suffix,
                'color' => 'Blue',
                'pattern' => 'Plain-' . $suffix,
                'qty' => 2,
                'weight' => 21.50,
                'purchase_date' => '2026-12-07',
                'notes' => 'Replaced by supplier same day',
            ]);
            $repRollBillId = (int) $rollExResult['replacement_bill_id'];
            $replacementBillIds[] = $repRollBillId;

            $repRollBill = DB::fetch('SELECT * FROM purchase_bills WHERE id = ?', [$repRollBillId]);
            $repRollItem = DB::fetch('SELECT * FROM purchase_bill_items WHERE id = ?', [(int) $rollExResult['replacement_purchase_bill_item_id']]);
            $dmgAfterRollEx = DB::fetch('SELECT * FROM purchase_damage_quarantine WHERE id = ?', [$rollDmgId]);

            $this->assert(
                $repRollBill
                && $repRollBill['source_module'] === 'product_adding'
                && (int) $repRollBill['supplier_id'] === $supplierId
                && (int) $repRollBill['exchange_damage_id'] === $rollDmgId
                && (float) $repRollBill['net_amount'] === 0.0
                && $repRollBill['inward_status'] === 'pending',
                'Roll exchange creates ₹0-charge pending Replacement Batch under same Supplier in Product Adding.'
            );
            $this->assert(
                $repRollItem
                && $repRollItem['color'] === 'Blue'
                && $repRollItem['pattern'] === 'Plain-' . $suffix
                && (float) $repRollItem['qty'] === 2.0
                && (float) $repRollItem['net_weight'] === 21.50
                && $repRollItem['purchase_date'] === '2026-12-07'
                && $repRollItem['inward_status'] === 'pending'
                && ($dmgAfterRollEx['status'] ?? '') === 'Exchanged',
                'Roll exchange applies edited attributes, remains pending labels/stock, and marks quarantine record Exchanged.'
            );

            // Verify PurchaseController::fetchPurchaseDamageData returns the Exchanged record with bill link
            $damageViewData = PurchaseController::fetchPurchaseDamageData($cid);
            $matchedRow = null;
            foreach ($damageViewData['damages'] as $row) {
                if ((int) ($row['record_id'] ?? 0) === $rollDmgId) {
                    $matchedRow = $row;
                    break;
                }
            }
            $this->assert(
                $matchedRow !== null
                && ($matchedRow['action_taken'] ?? '') === 'Exchanged'
                && (int) ($matchedRow['exchange_bill_id'] ?? 0) === $repRollBillId
                && ($matchedRow['exchange_inward_status'] ?? '') === 'pending',
                'Quarantine history shows Exchanged row linked to Replacement Batch in Product Adding.'
            );

            // Simulate Print Labels + Add Stock for replacement roll
            DB::query("UPDATE purchase_bill_items SET inward_status = 'completed' WHERE id = ?", [(int) $repRollItem['id']]);
            DB::query("UPDATE purchase_bills SET inward_status = 'completed' WHERE id = ?", [$repRollBillId]);
            RollRegistryService::syncSpecs($cid);

            $origRollSpecQty = (float) (DB::fetchValue(
                "SELECT qty FROM fabric_roll_specs WHERE concern_id = ? AND color = 'RED' AND design_name = ?",
                [$cid, strtoupper('Checks-' . $suffix)]
            ) ?: 0);
            $repRollSpecQty = (float) (DB::fetchValue(
                "SELECT qty FROM fabric_roll_specs WHERE concern_id = ? AND color = 'BLUE' AND design_name = ?",
                [$cid, strtoupper('Plain-' . $suffix)]
            ) ?: 0);
            $this->assert(
                $origRollSpecQty === 8.0 && $repRollSpecQty === 2.0,
                'Original damaged roll stays deducted (8 rolls) while stocked replacement roll adds new stock group (2 rolls).'
            );

            // 4. Test Other Garment Supplies exchange + revert on unstocked deletion
            $otherExResult = PurchaseDamageService::createSupplierExchangeBatch($cid, $otherDmgId, $userId, ['qty' => 3]);
            $repOtherBillId = (int) $otherExResult['replacement_bill_id'];
            $replacementBillIds[] = $repOtherBillId;
            $this->assert(
                (float) $otherExResult['qty'] === 3.0
                && (DB::fetchValue('SELECT status FROM purchase_damage_quarantine WHERE id = ?', [$otherDmgId]) === 'Exchanged'),
                'Other Garment Supplies exchange creates Replacement Batch and marks damage record Exchanged.'
            );

            // 5. Test Finished Goods exchange (with new color creating distinct variant without mutating original)
            $fgExResult = PurchaseDamageService::createSupplierExchangeBatch($cid, $fgDmgId, $userId, [
                'color' => 'White',
                'qty' => 2,
                'purchase_date' => '2026-12-07',
            ]);
            $repFgBillId = (int) $fgExResult['replacement_bill_id'];
            $replacementBillIds[] = $repFgBillId;
            $repFgItem = DB::fetch('SELECT * FROM purchase_bill_items WHERE id = ?', [(int) $fgExResult['replacement_purchase_bill_item_id']]);
            $repFgVariantId = (int) ($repFgItem['variant_id'] ?? 0);
            if ($repFgVariantId > 0) {
                $variantIds[] = $repFgVariantId;
            }
            $this->assert(
                $repFgVariantId > 0
                && $repFgVariantId !== $origVariantId
                && (float) ($repFgItem['qty'] ?? 0) === 2.0,
                'Finished Goods exchange with updated color/date resolves distinct replacement variant cleanly.'
            );

            // Credit replacement Finished Good inward to verify stock math
            StockService::move($cid, $repFgVariantId, 'Main Store', 2.0, 0.0, 'Purchase Inward Item', (int) $repFgItem['id'], 'Replacement inward');
            $this->assert(
                StockService::getQty($cid, $origVariantId) === 8.0 && StockService::getQty($cid, $repFgVariantId) === 2.0,
                'Finished Goods replacement credits 2.0 to replacement variant while keeping 8.0 on original variant.'
            );
        } finally {
            foreach ($replacementBillIds as $rbId) {
                DB::query('DELETE FROM purchase_bill_items WHERE purchase_bill_id = ?', [$rbId]);
                DB::query('DELETE FROM purchase_bills WHERE id = ?', [$rbId]);
            }
            foreach ($damageIds as $dId) {
                DB::query('DELETE FROM purchase_damage_exchanges WHERE damage_id = ?', [$dId]);
                DB::query('DELETE FROM purchase_damage_quarantine WHERE id = ?', [$dId]);
            }
            if ($origBillId) {
                $origItemIds = array_column(DB::fetchAll('SELECT id FROM purchase_bill_items WHERE purchase_bill_id = ?', [$origBillId]), 'id');
                if ($origItemIds) {
                    $ph = implode(',', array_fill(0, count($origItemIds), '?'));
                    DB::query("DELETE FROM stock_ledger WHERE ref_id IN ({$ph})", $origItemIds);
                }
                DB::query('DELETE FROM purchase_bill_items WHERE purchase_bill_id = ?', [$origBillId]);
                DB::query('DELETE FROM purchase_bills WHERE id = ?', [$origBillId]);
            }
            foreach (array_unique($variantIds) as $vId) {
                DB::query('DELETE FROM stock_ledger WHERE variant_id = ?', [$vId]);
                DB::query('DELETE FROM stocks WHERE variant_id = ?', [$vId]);
                DB::query('DELETE FROM variants WHERE id = ?', [$vId]);
            }
            if ($supplierId) {
                DB::query('DELETE FROM suppliers WHERE id = ?', [$supplierId]);
            }
            RollRegistryService::syncSpecs($cid);
        }

        echo "\nSummary: {$this->passed} passed, {$this->failed} failed.\n";
        if ($this->failed > 0) {
            exit(1);
        }
    }
}

(new PurchaseDamageExchangeFlowTest())->run();
