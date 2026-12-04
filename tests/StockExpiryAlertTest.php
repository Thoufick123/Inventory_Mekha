<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/core/Autoloader.php';
\App\Core\Env::load(__DIR__ . '/../.env');

use App\Core\DB;
use App\Services\PurchaseBillSourceService;
use App\Services\SettingsService;
use App\Services\StockExpiryAlertService;
use App\Services\StockService;
use App\Services\VariantService;

class StockExpiryAlertTest
{
    private int $passed = 0;
    private int $failed = 0;

    private function assert(bool $condition, string $message): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$message}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$message}\n";
        }
    }

    public function run(): void
    {
        echo "=== Running StockExpiryAlertTest ===\n\n";

        VariantService::ensureSchema();
        PurchaseBillSourceService::ensureSchema();
        SettingsService::ensureSchema();

        $concern = DB::fetch("SELECT id FROM concerns WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        if (!$concern) {
            throw new RuntimeException('An active concern is required for this test.');
        }
        $concernId = (int)$concern['id'];
        $category = DB::fetch(
            "SELECT id FROM categories WHERE concern_id = ? AND status = 'active' ORDER BY id ASC LIMIT 1",
            [$concernId]
        );
        $createdCategoryId = null;
        if (!$category) {
            $suffix = (string)random_int(10000, 99999);
            DB::query(
                "INSERT INTO categories (concern_id, name, code, status, created_at)
                 VALUES (?, ?, ?, 'active', NOW())",
                [$concernId, 'Expiry Alert Test ' . $suffix, 'EAT' . $suffix]
            );
            $createdCategoryId = (int)DB::lastInsertId();
            $category = ['id' => $createdCategoryId];
        }
        $categoryId = (int)$category['id'];

        $settingsBefore = SettingsService::getGroup('inventory_alerts');
        $hadPreviousSetting = array_key_exists('expiry_alert_days', $settingsBefore);
        $previousDays = $settingsBefore['expiry_alert_days'] ?? null;
        $suffix = 'EXP-ALERT-' . bin2hex(random_bytes(5));
        $variantIds = [];
        $billId = null;

        try {
            $soonDate = (string)DB::fetchValue("SELECT DATE_ADD(CURDATE(), INTERVAL 5 DAY)");
            $farDate = (string)DB::fetchValue("SELECT DATE_ADD(CURDATE(), INTERVAL 60 DAY)");
            $expiredDate = (string)DB::fetchValue("SELECT DATE_SUB(CURDATE(), INTERVAL 1 DAY)");

            $createVariant = static function (string $name, string $expiryDate, string $testKey) use ($concernId, $categoryId, &$variantIds): int {
                $result = VariantService::findOrCreate($concernId, [
                    'name' => $name,
                    'category_id' => $categoryId,
                    'size' => 'M',
                    'color' => 'Test',
                    'price' => 999.00,
                    'mrp' => 999.00,
                    'creation_date' => null,
                    'expiry_date' => $expiryDate,
                    'allow_empty_creation_date' => true,
                    'custom_attributes' => ['expiry_alert_test_case' => $testKey],
                ]);
                $variantId = (int)$result['variant_id'];
                if (!$result['reused']) {
                    $variantIds[] = $variantId;
                }
                return $variantId;
            };

            $soonVariantId = $createVariant($suffix . '-soon', $farDate, $suffix . '-soon');
            $expiredVariantId = $createVariant($suffix . '-expired', $expiredDate, $suffix . '-expired');
            $farVariantId = $createVariant($suffix . '-far', $farDate, $suffix . '-far');
            $noStockVariantId = $createVariant($suffix . '-no-stock', $soonDate, $suffix . '-no-stock');

            StockService::move($concernId, $soonVariantId, 'Main Store', 5.0, 0.0, 'Expiry Alert Test', null, 'Soon expiry');
            StockService::move($concernId, $expiredVariantId, 'Main Store', 3.0, 0.0, 'Expiry Alert Test', null, 'Expired stock');
            StockService::move($concernId, $farVariantId, 'Main Store', 2.0, 0.0, 'Expiry Alert Test', null, 'Far expiry');

            DB::query(
                "INSERT INTO purchase_bills (concern_id, bill_no, bill_date, total_amount, tax_amount, net_amount, payment_status, created_at)
                 VALUES (?, ?, CURDATE(), 50, 0, 50, 'unpaid', NOW())",
                [$concernId, $suffix]
            );
            $billId = (int)DB::lastInsertId();
            DB::query(
                "INSERT INTO purchase_bill_items (
                    concern_id, purchase_bill_id, variant_id, section_type, item_name, item_code, unit,
                    qty, inward_status, unit_price, total_price, tax_amount, expiry_date
                 ) VALUES (?, ?, ?, 'finished_goods', ?, ?, 'Pieces', 5, 'completed', 10, 50, 0, ?)",
                [$concernId, $billId, $soonVariantId, $suffix . ' soon item', $suffix, $soonDate]
            );

            StockExpiryAlertService::saveAlertDays(10);
            $stockExpiryProducts = StockExpiryAlertService::getInStockProductsWithExpiry($concernId);
            $stockExpiryProductsByVariant = [];
            foreach ($stockExpiryProducts as $stockExpiryProduct) {
                $stockExpiryProductsByVariant[(int)$stockExpiryProduct['variant_id']] = $stockExpiryProduct;
            }
            $alerts = StockExpiryAlertService::getExpiringProducts($concernId, StockExpiryAlertService::alertDays());
            $alertsByVariant = [];
            foreach ($alerts as $alert) {
                $alertsByVariant[(int)$alert['variant_id']] = $alert;
            }

            $this->assert(StockExpiryAlertService::alertDays() === 10, 'Global expiry warning window is saved and read back.');
            $this->assert(
                isset($alertsByVariant[$soonVariantId])
                && $alertsByVariant[$soonVariantId]['expiry_date'] === $soonDate
                && (int)$alertsByVariant[$soonVariantId]['days_to_expiry'] === 5,
                'In-stock product alerts use its purchase-line expiry date and include dates within the warning window.'
            );
            $this->assert(
                isset($alertsByVariant[$expiredVariantId])
                && (int)$alertsByVariant[$expiredVariantId]['days_to_expiry'] < 0,
                'Already-expired products with stock are included in the alert list.'
            );
            $this->assert(
                !isset($alertsByVariant[$farVariantId]) && !isset($alertsByVariant[$noStockVariantId]),
                'Products beyond the configured window and products with no current stock are excluded.'
            );
            $this->assert(
                isset($stockExpiryProductsByVariant[$farVariantId])
                && (int)$stockExpiryProductsByVariant[$farVariantId]['days_to_expiry'] === 60
                && !isset($stockExpiryProductsByVariant[$noStockVariantId]),
                'Stocks row data includes countdowns beyond the alert window for every stocked product with an expiry date.'
            );
        } finally {
            if ($billId !== null) {
                DB::query("DELETE FROM purchase_bill_items WHERE purchase_bill_id = ?", [$billId]);
                DB::query("DELETE FROM purchase_bills WHERE id = ?", [$billId]);
            }
            foreach (array_unique($variantIds) as $variantId) {
                DB::query("DELETE FROM stock_ledger WHERE concern_id = ? AND variant_id = ?", [$concernId, $variantId]);
                DB::query("DELETE FROM stocks WHERE concern_id = ? AND variant_id = ?", [$concernId, $variantId]);
                DB::query("DELETE FROM variants WHERE id = ? AND concern_id = ?", [$variantId, $concernId]);
            }
            if ($hadPreviousSetting) {
                SettingsService::setMany('inventory_alerts', ['expiry_alert_days' => (string)$previousDays]);
            } else {
                DB::query(
                    "DELETE FROM settings WHERE setting_group = ? AND setting_key = ?",
                    ['inventory_alerts', 'expiry_alert_days']
                );
            }
            if ($createdCategoryId !== null) {
                DB::query("DELETE FROM categories WHERE id = ?", [$createdCategoryId]);
            }
        }

        echo "\n=== Results: {$this->passed} Passed, {$this->failed} Failed ===\n";
        if ($this->failed > 0) {
            exit(1);
        }
    }
}

(new StockExpiryAlertTest())->run();
