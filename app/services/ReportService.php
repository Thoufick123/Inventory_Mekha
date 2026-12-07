<?php

namespace App\Services;

use App\Core\DB;
use RuntimeException;

final class ReportService
{
    public static function getOverviewPnlReport(?string $startDate = null, ?string $endDate = null): array
    {
        self::validateDateRange($startDate, $endDate);

        [$salesFilter, $salesParams] = self::dateFilter('invoice_date', $startDate, $endDate);
        [$purchaseFilter, $purchaseParams] = self::dateFilter('bill_date', $startDate, $endDate);
        [$expenseFilter, $expenseParams] = self::dateFilter('expense_date', $startDate, $endDate);
        [$wastageFilter, $wastageParams] = self::dateFilter('sale_date', $startDate, $endDate);

        $sales = DB::fetch(
            "SELECT COUNT(*) AS invoice_count,
                    COALESCE(SUM(total_amount), 0) AS gross_sales,
                    COALESCE(SUM(net_amount), 0) AS net_sales,
                    COALESCE(SUM(discount_amount + coupon_discount_amount), 0) AS discounts_coupons,
                    COALESCE(SUM(tax_amount), 0) AS gst_collected
             FROM sales_invoices
             WHERE voided_at IS NULL{$salesFilter}",
            $salesParams
        ) ?? [];
        $purchasesCost = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(net_amount), 0) FROM purchase_bills WHERE 1 = 1{$purchaseFilter}",
            $purchaseParams
        );
        $operatingExpenses = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE 1 = 1{$expenseFilter}",
            $expenseParams
        );
        $wastageSales = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0)
             FROM (
                 SELECT SUM(total_price) AS amount
                 FROM cutting_wastage_sales
                 WHERE 1 = 1{$wastageFilter}
                 UNION ALL
                 SELECT SUM(total_price) AS amount
                 FROM stitching_wastage_sales
                 WHERE 1 = 1{$wastageFilter}
             ) AS wastage_totals",
            array_merge($wastageParams, $wastageParams)
        );
        $stock = DB::fetch(
            "SELECT COALESCE(SUM(s.qty), 0) AS stock_qty,
                    COALESCE(SUM(s.qty * COALESCE(v.price, 0)), 0) AS stock_valuation
             FROM stocks s
             LEFT JOIN variants v ON v.id = s.variant_id"
        ) ?? [];

        $salesValue = (float)($sales['net_sales'] ?? 0);
        $summary = [
            'invoice_count' => (int)($sales['invoice_count'] ?? 0),
            'gross_sales' => (float)($sales['gross_sales'] ?? 0),
            'net_sales' => $salesValue,
            'discounts_coupons' => (float)($sales['discounts_coupons'] ?? 0),
            'gst_collected' => (float)($sales['gst_collected'] ?? 0),
            'purchases_cost' => $purchasesCost,
            'operating_expenses' => $operatingExpenses,
            'wastage_sales' => $wastageSales,
            'net_profit_loss' => $salesValue + $wastageSales - $purchasesCost - $operatingExpenses,
            'stock_qty' => (float)($stock['stock_qty'] ?? 0),
            'stock_valuation' => (float)($stock['stock_valuation'] ?? 0),
        ];

        return [
            'summary' => $summary,
            'concern_rows' => self::concernRows(
                $salesFilter,
                $salesParams,
                $purchaseFilter,
                $purchaseParams,
                $expenseFilter,
                $expenseParams,
                $wastageFilter,
                $wastageParams
            ),
            'payment_modes' => DB::fetchAll(
                "SELECT payment_method AS mode, COUNT(*) AS cnt, COALESCE(SUM(net_amount), 0) AS amount
                 FROM sales_invoices
                 WHERE voided_at IS NULL{$salesFilter}
                 GROUP BY payment_method
                 ORDER BY payment_method",
                $salesParams
            ),
            'daily_trend' => DB::fetchAll(
                "SELECT report_date AS date, SUM(sales) AS sales, SUM(expenses) AS expenses
                 FROM (
                     SELECT invoice_date AS report_date, SUM(net_amount) AS sales, 0 AS expenses
                     FROM sales_invoices
                     WHERE voided_at IS NULL{$salesFilter}
                     GROUP BY invoice_date
                     UNION ALL
                     SELECT expense_date AS report_date, 0 AS sales, SUM(amount) AS expenses
                     FROM expenses
                     WHERE 1 = 1{$expenseFilter}
                     GROUP BY expense_date
                 ) AS daily_totals
                 GROUP BY report_date
                 ORDER BY report_date",
                array_merge($salesParams, $expenseParams)
            ),
            'expense_categories' => DB::fetchAll(
                "SELECT category, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total
                 FROM expenses
                 WHERE 1 = 1{$expenseFilter}
                 GROUP BY category
                 ORDER BY category",
                $expenseParams
            ),
            'shifts' => self::shiftRows($startDate, $endDate),
        ];
    }

    private static function concernRows(
        string $salesFilter,
        array $salesParams,
        string $purchaseFilter,
        array $purchaseParams,
        string $expenseFilter,
        array $expenseParams,
        string $wastageFilter,
        array $wastageParams
    ): array {
        $concerns = DB::fetchAll("SELECT id, code, name FROM concerns ORDER BY name, id");
        $sales = self::indexByConcern(DB::fetchAll(
            "SELECT concern_id, COUNT(*) AS invoice_count, COALESCE(SUM(net_amount), 0) AS sales_net
             FROM sales_invoices
             WHERE voided_at IS NULL{$salesFilter}
             GROUP BY concern_id",
            $salesParams
        ));
        $purchases = self::indexByConcern(DB::fetchAll(
            "SELECT concern_id, COALESCE(SUM(net_amount), 0) AS purchases_net
             FROM purchase_bills
             WHERE 1 = 1{$purchaseFilter}
             GROUP BY concern_id",
            $purchaseParams
        ));
        $expenses = self::indexByConcern(DB::fetchAll(
            "SELECT concern_id, COALESCE(SUM(amount), 0) AS expenses
             FROM expenses
             WHERE 1 = 1{$expenseFilter}
             GROUP BY concern_id",
            $expenseParams
        ));
        $wastage = self::indexByConcern(DB::fetchAll(
            "SELECT concern_id, SUM(amount) AS wastage_sales
             FROM (
                 SELECT concern_id, SUM(total_price) AS amount
                 FROM cutting_wastage_sales
                 WHERE 1 = 1{$wastageFilter}
                 GROUP BY concern_id
                 UNION ALL
                 SELECT concern_id, SUM(total_price) AS amount
                 FROM stitching_wastage_sales
                 WHERE 1 = 1{$wastageFilter}
                 GROUP BY concern_id
             ) AS concern_wastage
             GROUP BY concern_id",
            array_merge($wastageParams, $wastageParams)
        ));
        $stocks = self::indexByConcern(DB::fetchAll(
            "SELECT s.concern_id,
                    COALESCE(SUM(s.qty), 0) AS stock_qty,
                    COALESCE(SUM(s.qty * COALESCE(v.price, 0)), 0) AS stock_valuation
             FROM stocks s
             LEFT JOIN variants v ON v.id = s.variant_id
             GROUP BY s.concern_id"
        ));

        $rows = [];
        foreach ($concerns as $concern) {
            $id = (int)$concern['id'];
            $salesNet = (float)($sales[$id]['sales_net'] ?? 0);
            $purchaseNet = (float)($purchases[$id]['purchases_net'] ?? 0);
            $expenseTotal = (float)($expenses[$id]['expenses'] ?? 0);
            $wastageTotal = (float)($wastage[$id]['wastage_sales'] ?? 0);
            $rows[] = [
                'code' => $concern['code'],
                'name' => $concern['name'],
                'invoice_count' => (int)($sales[$id]['invoice_count'] ?? 0),
                'sales_net' => $salesNet,
                'purchases_net' => $purchaseNet,
                'expenses' => $expenseTotal,
                'wastage_sales' => $wastageTotal,
                'net_pnl' => $salesNet + $wastageTotal - $purchaseNet - $expenseTotal,
                'stock_qty' => (float)($stocks[$id]['stock_qty'] ?? 0),
                'stock_valuation' => (float)($stocks[$id]['stock_valuation'] ?? 0),
            ];
        }
        return $rows;
    }

    private static function shiftRows(?string $startDate, ?string $endDate): array
    {
        [$filter, $params] = self::dateFilter('DATE(opened_at)', $startDate, $endDate);
        return DB::fetchAll(
            "SELECT cs.shift_no, COALESCE(u.name, '') AS cashier_name, cs.starting_float, cs.expected_closing_float,
                    cs.closing_float, cs.variance, cs.status, cs.opened_at
             FROM cashier_shifts cs
             LEFT JOIN users u ON cs.user_id = u.id
             WHERE 1 = 1{$filter}
             ORDER BY cs.opened_at",
            $params
        );
    }

    private static function indexByConcern(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(int)$row['concern_id']] = $row;
        }
        return $indexed;
    }

    private static function dateFilter(string $column, ?string $startDate, ?string $endDate): array
    {
        $filter = '';
        $params = [];
        if ($startDate !== null) {
            $filter .= " AND {$column} >= ?";
            $params[] = $startDate;
        }
        if ($endDate !== null) {
            $filter .= " AND {$column} <= ?";
            $params[] = $endDate;
        }
        return [$filter, $params];
    }

    private static function validateDateRange(?string $startDate, ?string $endDate): void
    {
        foreach ([$startDate, $endDate] as $date) {
            if ($date === null) {
                continue;
            }
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                throw new RuntimeException('Report dates must be valid calendar dates.');
            }
        }
        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            throw new RuntimeException('The report start date cannot be after its end date.');
        }
    }
}
