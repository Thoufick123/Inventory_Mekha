# Inventory Management System — Database Scalability, Load Handling & Performance Audit Report

> [!IMPORTANT]
> **Audit Scope & Integrity**: Strictly **audit-only** technical inspection of `Inventory_Mekha` (PHP 8 codebase, `PDO` layer, `10.4.32-MariaDB` `invento_db` with `87` InnoDB tables, XAMPP runtime configs, `.htaccess`, and live `EXPLAIN` plans). Zero code files, configs, or database structures were modified. No execution timings or concurrent load-test metrics were fabricated; unexecuted tests and inaccessible Hostinger hPanel quotas are marked **`NOT TESTED`** / **`UNVERIFIED`**.

---

## A. Executive Summary

- **Overall Scalability Score (Code Inspection + Schema + `EXPLAIN`)**: **`45.55 / 100`** (**Poor – Major optimization required**)
- **Actual Load Test Performance Score**: **`NOT TESTED / UNVERIFIED`** (no `k6` or `Apache JMeter` run executed)
- **Confidence Level**: **High** for code/query/locking bottleneck identification (backed by file/line inspection and live `EXPLAIN`); **Low / Unverified** for exact Hostinger LVE throughput ceilings until `k6` and hPanel metrics are captured.
- **Category Breakdown Highlights**:
  - **Database Architecture**: `10.50 / 15` (`70.0%`) — solid InnoDB/FK/DECIMAL foundation, weakened by missing `UNIQUE` doc keys, 15 redundant prefix indexes, and missing lookup indexes (`label_jobs.qr_payload`, `outwards.destination_concern_id`, `customers.phone`, 16 date/status columns).
  - **Data Storage & Retrieval**: `7.60 / 20` (`38.0%`) — heavy reliance on client-side DOM pagination (`assets/js/pagination.js`) leaves core modules (`variants`, `stocks`, `stock_ledger`, `purchase_bills`, `purchase_stocks`, `inwards`, `customers`, `production_programs`, and POS `$variants`) **unbounded without SQL `LIMIT`**.
  - **SQL Query Optimization**: `6.90 / 15` (`46.0%`) — `231` `SELECT *` calls, `109` loop queries, `110` wildcard `LIKE`s, `~11` auth/permission queries (`+3 SHOW COLUMNS/DESCRIBE`) on every request in `Auth::check()`, and `EXPLAIN`-confirmed `Using temporary; Using filesort` / `type=ALL` / `type=index` scans.
  - **Concurrent User Handling**: `8.25 / 15` (`55.0%` code; `UNVERIFIED` under 50 VUs) — strong `StockService::move()` `FOR UPDATE` + `ksort()` checkout locking, undermined by **zero `session_write_close()` calls**, **zero deadlock retries**, and `doc_series` single-row serialization in `NumberSeries::getNext()`.
  - **Hosting Suitability (Hostinger Shared Hosting)**: `3.50 / 10` (`35.0%`) — **Not suitable as-is** for 50 concurrent users at 100K–1M+ rows due to unpaginated memory dumps, 11-query per-request auth overhead, and missing caching; specific Hostinger hPanel quotas remain **UNVERIFIED**.
  - **Production Readiness**: **Not ready for 50 concurrent users or multi-million-row scale** in current condition (viable only for low-concurrency, small-dataset operation up to ~10K–50K rows).

---

## B. Performance Scorecard

| Category | Weight | Obtained Score | Percentage | Status / Confidence |
|---|---:|---:|---:|---|
| 1. Database Architecture | 15 | **10.50** | 70.0% | Verified via `information_schema` & `SHOW INDEX` |
| 2. Data Storage and Retrieval | 20 | **7.60** | 38.0% | Verified via code & pagination audit |
| 3. SQL Query Optimization | 15 | **6.90** | 46.0% | Verified via static scan & live `EXPLAIN` |
| 4. Concurrent User Handling | 15 | **8.25** | 55.0% | Code verified (`50-user load`: **UNVERIFIED / NOT TESTED**) |
| 5. PHP Application Performance | 10 | **4.80** | 48.0% | Code + XAMPP verified (`Hostinger OPcache`: **UNVERIFIED**) |
| 6. Load Balancing & Request Distribution | 5 | **1.00** | 20.0% | Single-node stateful local disk (`storage/sessions`, `storage/cache`) |
| 7. Hosting and Infrastructure | 10 | **3.50** | 35.0% | Code/XAMPP verified (`Hostinger hPanel limits`: **UNVERIFIED**) |
| 8. Backup and Data Reliability | 5 | **1.75** | 35.0% | Verified: `auto_backup_enabled=0`, `0` archives, `log_bin=OFF` |
| 9. Monitoring and Observability | 5 | **1.25** | 25.0% | Verified: `slow_query_log=OFF`, `performance_schema=OFF` |
| **TOTAL (Code & Architecture)** | **100** | **45.55** | **45.6%** | **Poor – Major optimization required** |
| **Actual Load / Benchmark Score** | — | **NOT TESTED** | **UNVERIFIED** | Pending `k6` execution against staging/production clone |

---

## C. Database Audit

### Table Mapping (Prompt Reference $\rightarrow$ Actual `invento_db` Tables)
| Domain | Actual `invento_db` Table(s) | Engine & Charset | Assessment |
|---|---|---|---|
| Inventory / Stock | `stocks` (`PK(concern_id, variant_id, location)`) | InnoDB, `utf8mb4` | Clustered composite PK; good location modeling |
| Product Variants | `variants`, `catalogs`, `variant_attributes` | InnoDB, `utf8mb4` | `uk_concern_product_code`; `DECIMAL(12,2)` prices |
| QR / Labels / Pieces | `label_jobs`, `qc_piece_items` | InnoDB, `utf8mb4` | **CRITICAL GAP**: `label_jobs.qr_payload` & `item_code` unindexed |
| Production Batches | `batches`, `batch_items` | InnoDB, `utf8mb4` | 1NF issue: `batches.qr_codes`, `batch_items.qr_codes`, `additional_qc_batch_ids` stored in `LONGTEXT`/`TEXT` |
| Purchases | `purchase_bills`, `purchase_bill_items`, `suppliers` | InnoDB, `utf8mb4` | `bill_no` lacks `UNIQUE`; `purchase_bill_items` mixes 3 subtypes (39 cols) |
| Billing / POS | `sales_invoices`, `sales_invoice_items`, `customers` | InnoDB, `utf8mb4` | `invoice_no` unindexed; `customers.phone` unindexed; missing `(concern_id, voided_at, invoice_date, id)` |
| Price History | `variant_label_price_snapshots`, `purchase_stock_edit_history` | InnoDB, `utf8mb4` | Snapshots stored cleanly; edit history uses JSON `LONGTEXT` |
| Stock Movements | `stock_ledger` | InnoDB, `utf8mb4` | Append-only ledger; missing `(concern_id, created_at, id)` for date/latest queries |
| Audit Logs | `audit_log` | InnoDB, `utf8mb4` | Has `idx_al_concern_date(concern_id, created_at)` + redundant `idx_audit_concern` |

### Key Structural Findings (Measured)
1. **Indexes Present vs Missing**:
   - **Present**: `87/87` tables have Primary Keys; `158/158` Foreign Keys have a leading index; `variants(concern_id, product_code)` is `UNIQUE`.
   - **Missing**: `label_jobs.qr_payload`, `outwards.destination_concern_id`, `inwards.outward_id`, `customers.phone`, `63` `*_id` columns without leading index, `16` date/status composite indexes (`sales_invoices`, `purchase_bills`, `stock_ledger`, `expenses`, `cash_transactions`), and **`13/15` document numbers** (`sales_invoices.invoice_no`, `purchase_bills.bill_no`, `inwards.inward_no`, `outwards.outward_no`, `batches.batch_no`, etc.) lack `UNIQUE` constraints.
   - **Redundant**: `15` prefix indexes (`idx_audit_concern`, `idx_stocks_concern`, `idx_ledger_concern`, `idx_var_concern`, `idx_coupon_concern`, `idx_up_user`, etc.) add write overhead without read benefit.
2. **Data Types & Integrity**: Zero `FLOAT`/`DOUBLE` monetary columns (`DECIMAL(12,2)` used uniformly). `stock_ledger.id` and `audit_log.id` use signed `INT(11)` (adequate to 2.14B rows; `BIGINT UNSIGNED` preferred for long-term append-only logs). `database/schema.sql` references `asset_categories` which is missing from live `invento_db`.
3. **Transactions**: `125` `beginTransaction()` and `119` `FOR UPDATE` usages across services/controllers (`StockService::move()`, `SalesController::completePosSale()`, `NumberSeries::getNext()`).

---

## D. Large Data Handling (Storage & Retrieval)

1. **Client-Side Pagination Trap (`assets/js/pagination.js`)**:
   - `window.initClientPagination` renders all rows into server-side HTML `<tr>` elements and hides inactive pages via CSS (`el.style.display = 'none'`).
   - Consequently, **9 core high-volume endpoints fetch unbounded result sets (`DB::fetchAll` with zero SQL `LIMIT`)**:
     - `app/models/Variant.php:12-44` (`Variant::allWithDetails()`, called by `/m/variants` & `/m/label_generation`)
     - `app/controllers/StockController.php:163-366` (`/m/stocks`) and `1719-1752` (`/m/stock_ledger`)
     - `app/controllers/SalesController.php:28-62` (`/m/customers`) and `1115-1132` (`/m/billing/create` preloading ALL active variants!)
     - `app/controllers/PurchaseController.php:414-453` (`/m/purchase_billing`)
     - `app/controllers/PurchaseStockController.php:68-165` (`/m/purchase_stocks`)
     - `app/controllers/InwardController.php:190-273` (`/m/inward`)
     - `app/controllers/ProductionController.php:410-454` (`/production/catalog_program`)
2. **Server-Side Pagination Flaws**:
   - Only `AuditLogController::index()`, `BatchController::index()`, `OutwardController::index()`, and `SalesController::billingOverview()` use SQL `LIMIT/OFFSET`.
   - `BatchController::index()` and `OutwardController::index()` wrap the entire multi-join query inside `SELECT COUNT(*) FROM (...) AS cnt_tbl`. Deep pages use `OFFSET`, which scales linearly (`O(N)`).
3. **Bulk Insertion & Export Handling**:
   - `PurchaseController::storeBill()` (`1904-1950`) inserts `purchase_bill_items` one row at a time inside a transaction and follows each `INSERT` with a separate `UPDATE purchase_bill_items SET catalog_id = ? WHERE id = ?`.
   - `LabelController::generateProductAddingLabels()` (`916-948`) inserts `label_jobs` one row per loop iteration (`max 100 lines`), issuing `Snapshot` + `INSERT` + `AuditLog` per line.
   - `ExportCenterService::streamExport()` (`app/services/ExportCenterService.php:2937-3066`) buffers 100% of rows across all selected modules into PHP memory (`$datasets`) before emitting CSV/XLS. `BackupService` caps `.zip` archives at `512 MB` via pure PHP dumps.

---

## E. Concurrent User Analysis (50 Concurrent Users & Scenarios A–G)

### Cross-Cutting Concurrency Findings
- **Session File Locking (`0` `session_write_close()` calls)**: `Auth::startSession()` (`app/core/Auth.php:93-117`) stores PHP sessions on disk (`storage/sessions`) and holds an exclusive file lock for the entire HTTP request lifecycle. Parallel AJAX requests from the same browser/terminal (e.g., POS scanning + customer lookup + dashboard widgets) queue sequentially.
- **No Persistent Connection Pooling (`0` `ATTR_PERSISTENT`)**: `app/core/DB.php` creates a fresh MySQL connection per PHP request; on shared hosting, `auth` + `slow queries` keep connections open longer, risking `max_user_connections` exhaustion.
- **Zero Deadlock Retries (`0` handlers for SQLSTATE `40001` / error `1213`)**: Any deadlock immediately aborts the HTTP request with a rollback error flash.

### Scenario Analysis
- **Scenario A — 50 users accessing the Dashboard**:
  - `ConcernDashboardController::index()` (`app/controllers/ConcernDashboardController.php:13-152`) executes **12+ uncached queries** (`COUNT`, `SUM(s.qty * v.price)`, `SHOW COLUMNS FROM sales_invoices`, full-history `SUM(net_amount)` on `sales_invoices` & `purchase_bills`, and `GROUP BY DATE(invoice_date)` causing `Using temporary; Using filesort`). Combined with `Auth::check()` running `~11` queries per request (`~22` total queries/user = **~1,100 queries per burst**), CPU and `16 MB` buffer pool thrashing will spike immediately.
- **Scenario B — 20 users searching inventory simultaneously**:
  - `/m/stocks`, `/m/variants`, and `/m/purchase_stocks` load **every** row without `LIMIT` and run `NOT LIKE '%:...%'` / `LIKE '%search%'` (`110` wildcard searches across `app/`). At 100K+ variants, 20 concurrent PHP workers each allocating 50–200 MB HTML/arrays will cause OOM crashes (`512M` / shared RAM limits) and Apache/LiteSpeed worker starvation.
- **Scenario C — 10 billing counters processing transactions simultaneously**:
  - **Good**: `SalesController::completePosSale()` (`2326-2353`) sorts variant IDs (`ksort($requestedQtyByVariant)`) before locking `stocks ... FOR UPDATE` and rejects negative balances inside `StockService::move()`. **Overselling and lost stock updates on `stocks` are well-protected at the variant row level.**
  - **Bottleneck**: Inside the same transaction (`SalesController.php:2420-2490`), `NumberSeries::getNext($cid, 'INVOICE')` (`app/services/NumberSeries.php:21-24`) locks `doc_series WHERE concern_id = ? AND doc_type = ? FOR UPDATE` and holds that **single row lock** until all `sales_invoice_items` inserts, `StockService::move()` calls, `reconcilePosInvoiceCash()`, and `AuditLog::log()` finish and `COMMIT`. All 10 counters in the same concern serialize through that one row! Worse, opening `/m/billing/create` (`SalesController::billing():1115-1132`) dumps ALL active variants into memory without `LIMIT` and calls `StockService::consolidateLegacyLocations()`.
- **Scenario D — Multiple users scanning the same Variant ID**:
  - Read-only `SalesController::variantLookup()` (`1581-1711`) and `LabelController::lookup()` (`2225-2356`) are safe from write contention, **but**:
    1. `LabelController::lookup()` searches `label_jobs WHERE qr_payload = ?` **without an index on `qr_payload`** (`EXPLAIN`: `key=idx_label_concern`, scans all concern label jobs).
    2. `SalesController::variantLookup()` uses `LOWER(v.product_code) = LOWER(?) OR LOWER(v.name) = LOWER(?)`, preventing an index range lookup on `uk_concern_product_code`, plus a derived `stocks` `GROUP BY`.
    3. Both hold the session file lock while querying.
- **Scenario E — Multiple users updating stock quantities simultaneously**:
  - `StockService::move()` locks `(concern_id, variant_id, location) FOR UPDATE`, preventing lost updates on single rows.
  - **Deadlock / Lock-Timeout Risk**: Unlike `completePosSale()` (`ksort`), `OutwardController` / `StockService::transferBatch()` processes lines in submission order (locking `from_location` then `to_location` per line). Two concurrent transfers touching the same two variants in reverse order can trigger Error `1213` deadlocks with **zero retry logic**.
- **Scenario F — Bulk QR generation while billing operations run**:
  - `LabelController::generateProductAddingLabels()` (`609-970`) enforces a safety cap (`<= 100` lines, `<= 2,000` copies/request) and delegates QR matrix drawing to the browser (`assets/js/qrcode.min.js`), avoiding heavy server-side PNG generation. **However**:
    - Batch views `batch.php:496` and `batch_label.php:21` rely on external `https://api.qrserver.com/v1/create-qr-code/` (external latency/SPOF).
    - `generateProductAddingLabels()` inserts `label_jobs` in a transaction loop alongside `VariantLabelPriceSnapshotService::captureLabelPrices()`, briefly touching `variants` rows.
    - **Duplicate QR Risk**: `label_jobs` has no unique constraint preventing concurrent double-clicks on `Generate` from logging duplicate jobs, and `PurchaseController::storeCustomer()` / `ProductionController::storeProgram()` use `COUNT(*) + 1` sequences (race condition under concurrency).
- **Scenario G — Multiple users generating large reports simultaneously**:
  - `ExportCenterService::streamExport()` and `ReportService::getOverviewPnlReport()` execute full-period aggregations across `sales_invoices`, `purchase_bills`, `expenses`, and `stocks` with `Using temporary; Using filesort` and buffer entire datasets in PHP RAM (`$datasets`) while holding the user's PHP session lock and running without `set_time_limit` protection. Concurrent heavy exports can saturate Hostinger PHP workers and `max_user_connections`.

---

## F. Bottleneck Identification

### Critical
1. **Unpaginated `DB::fetchAll` + Client-Side Pagination** across `variants`, `stocks`, `stock_ledger`, `customers`, `purchase_bills`, `purchase_stocks`, `inwards`, `production_programs`, and POS `/m/billing/create` (`$variants`).
2. **Per-Request Auth & Introspection Overhead (`Auth::check()` + `loadPermissions()`)**: ~11 queries including `SHOW COLUMNS`/`DESCRIBE` on **every authenticated HTTP request** (`app/core/Auth.php:119-203, 417-520`).
3. **PHP Session File Locking (`0` `session_write_close()` calls)**: Serializes concurrent requests/AJAX scans from the same user/counter.
4. **Severely Undersized Local Buffer Pool (`16 MB`) & Unknown Hostinger Shared Limits**: `innodb_buffer_pool_size = 16777216` (`my.ini:144`) causes severe disk thrashing above ~50K–100K rows.
5. **Unindexed Hot Lookups**: `label_jobs.qr_payload` (`EXPLAIN`: concern-wide scan), `outwards.destination_concern_id` (`EXPLAIN`: `type=index` PK scan), `customers.phone`, and missing `sales_invoices(concern_id, voided_at, invoice_date, id)`.
6. **Zero Active Backups & Binary Logging (`log_bin = OFF`)**: `auto_backup_enabled = '0'`, `0` ZIP archives on disk.

### High
7. **`doc_series` Serialization in `NumberSeries::getNext()`**: Single-row `FOR UPDATE` lock held across the entire POS checkout / Purchase Bill save.
8. **81 `SHOW COLUMNS` / `DESCRIBE` & 49 `CREATE TABLE IF NOT EXISTS` Calls**: Uncached metadata calls in hot paths like `ConcernDashboardController::index():137` (`SHOW COLUMNS FROM sales_invoices`).
9. **Non-SARGable Predicates & Correlated Subqueries**: `SalesController::variantLookup()` (`LOWER(v.product_code)`), `SalesController::customerLookup()` (`OR` + `IN (SELECT ...)`), `StockController::index()` (correlated `EXISTS` & `stock_ledger` derived `MAX(id)`), `OutwardController::index()` & `BatchController::index()` (`BNL join` + `type=ALL`).
10. **Zero Deadlock Retry Handlers (`40001`/`1213`)** and unsorted multi-line locks in `StockService::transferBatch()`.
11. **Missing `UNIQUE (concern_id, <doc_no>)`** on 13 document-number columns (`invoice_no`, `bill_no`, `inward_no`, `outward_no`, etc.).
12. **In-Memory Unchunked Exports (`ExportCenterService`)** & **`512 MB` Backup Cap (`BackupService`)**.

### Medium & Low
13. **OPcache Disabled Locally (`opcache=none` in XAMPP)**; no query/KPI caching (`APCu`/file cache).
14. **231 `SELECT *` usages** preventing covering-index scans and pulling `TEXT`/`LONGTEXT` blobs (`variants.attributes`, `audit_log.*_json`).
15. **109 `DB::fetch*` calls inside PHP loops** and row-by-row `INSERT` + `UPDATE` in `PurchaseController::storeBill()`.
16. **Synchronous Cloudinary cURL Uploads** (`CloudinaryService::uploadFile()`) inside web request workers; external `api.qrserver.com` calls in `batch.php`/`batch_label.php`.
17. **`15` Redundant Prefix Indexes** adding write overhead on `stocks`, `stock_ledger`, `variants`, `audit_log`, `user_permissions`, etc.
18. **`OFFSET` Pagination (`16` queries)** degrading linearly on deep history pages (`audit_logs`, `billing`).
19. **Publicly Exposed `health.php`**: Exposes environment details and `?migrate=1` without auth.
20. **`slow_query_log = OFF` (`10s`) and `performance_schema = OFF`**: Blind production query monitoring.

---

## G. Query Optimization Report (Top 20 Most Expensive Queries / Operations)

*(Note: Execution times are NOT invented; all plans below are from static SQL inspection and live `EXPLAIN` against `invento_db`.)*

| # | File Location | SQL Query / Operation | Identified Problem & `EXPLAIN` Evidence | Performance Impact | Recommended Optimization | Priority |
|---:|---|---|---|---|---|---|
| 1 | `app/core/Auth.php:130-200, 417-520` | `Auth::check()` & `loadPermissions()` (11 queries/request incl. `SHOW COLUMNS` & `DESCRIBE user_permissions`) | Runs 3 schema DDL queries + 2 `users` lookups + 4 permission/module queries on **every** authenticated request | **Critical**: 550+ auth/metadata queries/burst under 50 VUs; causes metadata lock contention | Cache resolved permissions + module list in `$_SESSION` with short TTL (`60s` or version stamp) and remove `SHOW COLUMNS`/`DESCRIBE` into `SchemaGuard` | **Critical** |
| 2 | `app/models/Variant.php:12-44` | `Variant::allWithDetails()` | Zero `LIMIT`; derived `stocks` uses 4 `NOT LIKE '%:...%'` without `concern_id`; `EXPLAIN`: `v type=index key=PRIMARY`, `stocks type=index Using temporary; Using filesort` | **Critical**: OOM & multi-second stalls at 100K–500K variants across `/m/variants` & `/m/label_generation` | Replace with server-side paginated query (`LIMIT 25`), index-friendly `stocks` state filter, and `concern_id` inside derived table | **Critical** |
| 3 | `app/controllers/StockController.php:171-366` | `StockController::index()` main stock grid | Zero `LIMIT`; 5 correlated `EXISTS`; 3 full-table `stock_ledger` derived `MAX(id)` aggregations; `NOT LIKE '%:...%'` | **Critical**: Memory exhaustion and full ledger scans as `stock_ledger` reaches 1M+ rows | Paginate server-side; move `stock_source` & `resolved_mrp` into materialized columns on `variants`/`stocks`; remove correlated `MAX(id)` subqueries | **Critical** |
| 4 | `app/controllers/StockController.php:1722-1752` | `StockController::ledger()` | Zero `LIMIT`; joins full `stocks` aggregation without `concern_id`; `EXPLAIN`: `sl` uses `idx_ledger_concern`, `stocks` uses `Using temporary; Using filesort` | **Critical**: Unbounded read of millions of `stock_ledger` rows into HTML DOM | Add keyset/LIMIT pagination (`50`/page), drop `idx_ledger_concern`, add `(concern_id, created_at, id)` | **Critical** |
| 5 | `app/controllers/SalesController.php:1115-1132` | `SalesController::billing()` POS `$variants` preload | Loads **every active variant** in concern without `LIMIT` on every `/m/billing/create` open | **Critical**: Blocks all 10 POS counters at 100K–500K variants | Remove full preload; load via AJAX autocomplete (`LIMIT 20`) + barcode scan lookup | **Critical** |
| 6 | `app/controllers/LabelController.php:2288-2291` | `SELECT * FROM label_jobs WHERE qr_payload = ? AND concern_id = ? ORDER BY id DESC LIMIT 1` | `label_jobs` has **no index on `qr_payload`**; `EXPLAIN`: `key=idx_label_concern, Extra=Using where` | **Critical**: Scans every historical label job for the concern on every QR scan (Scenario D) | Add `KEY idx_lj_concern_qr (concern_id, qr_payload, id)` and select only required columns | **Critical** |
| 7 | `app/controllers/InwardController.php:190-273` | `InwardController::index()` | Zero `LIMIT`; `outwards.destination_concern_id` unindexed (`EXPLAIN`: `type=index key=PRIMARY`); 7 correlated subqueries per row | **Critical**: Full clustered scan of `outwards` + O(N) subqueries on every Inward page load | Add `KEY idx_outw_dest_concern (destination_concern_id, id)`, `KEY idx_inw_outward (outward_id)`, and add SQL pagination | **Critical** |
| 8 | `app/services/RollRegistryService.php:137-159` & `syncSpecs()` | `RollRegistryService::syncSpecs()` / `PurchaseBill` non-SARGable filter | `COALESCE(NULLIF(pbi.inward_status,''), pb.inward_status, 'pending') = 'completed'` + `UPPER(TRIM(...))` (`EXPLAIN`: `type=ALL; Using temporary; Using filesort`) | **High**: Full table scan & rebuild lock contention when `fabric_roll_specs` syncs | Materialize `inward_status` (`NOT NULL DEFAULT 'pending'`) and uppercase normalized keys on write; index `(concern_id, section_type, inward_status)` | **High** |
| 9 | `app/controllers/SalesController.php:1625-1660` | `SalesController::variantLookup()` | `LOWER(v.product_code) = LOWER(?) OR LOWER(v.name) = LOWER(?)` disables unique index prefix; runs derived `stocks` `GROUP BY` | **High**: `OR` + `LOWER()` degrades barcode lookup to scanning all concern variants | Use exact SARGable `v.product_code = ?` first (`uk_concern_product_code`), fallback to `v.name` with dedicated `(concern_id, name)` index | **High** |
| 10 | `app/controllers/SalesController.php:1774-1790` & `customers():28-62` | `SalesController::customerLookup()` & `customers()` | `customers.phone` unindexed; correlated `OR` + `IN (SELECT c2.id ...)` across `sales_invoices`; `customers()` has zero `LIMIT` + full `GROUP_CONCAT` | **High**: Slow POS billing lookup & CRM timeout at 100K+ customers / 1M+ invoices | Index `customers(concern_id, phone)` & `customers(phone)`; paginate `customers()`; pre-aggregate or query by `customer_id` directly | **High** |
| 11 | `app/controllers/SalesController.php:689-712, 845-886` | `SalesController::billingOverview()` summary & paginated list | Missing `(concern_id, voided_at, invoice_date, id)`; deep `OFFSET` + 3 `EXISTS` + `COUNT(*)` correlated subquery + `notes LIKE '%...%'` | **High**: `Using temporary; Using filesort` on invoice list & full concern aggregation on every load | Add `(concern_id, voided_at, invoice_date, id)` & `(concern_id, voided_at, is_direct_bill)`; switch `invoice_date` & `id` to keyset pagination | **High** |
| 12 | `app/controllers/PurchaseStockController.php:69-165` | `PurchaseStockController::index()` (3 unpaginated tabs) | Zero `LIMIT`; fetches `rolls`, `garment_other`, and `finished_goods` + full derived aggregations on `program_rolls` & `purchase_damage_quarantine` | **High**: Loads all 3 purchase sections even when viewing only 1 tab | Only query active `$activeTab`, add SQL `LIMIT/OFFSET` (or keyset), and add `(concern_id, section_type, inward_status, id)` | **High** |
| 13 | `app/controllers/PurchaseController.php:419-452` | `PurchaseController::billing()` | Zero `LIMIT`; 3 correlated subqueries (`COUNT`, `SUM`, `GROUP_CONCAT` on `pbi`) + loads ALL `suppliers` & ALL `variants` | **High**: Unbounded memory & query fan-out on `/m/purchase_billing` | Add SQL pagination; replace correlated subqueries with derived join on paginated 25 IDs; lazy-load `$variants` | **High** |
| 14 | `app/controllers/ConcernDashboardController.php:18-152` | `ConcernDashboardController::index()` | `SHOW COLUMNS FROM sales_invoices` + 12 aggregations (`SUM(s.qty * v.price)`, unindexed `invoice_date` `GROUP BY`; `EXPLAIN`: `Using temporary; Using filesort`) | **High**: Scenario A crash/stall when 50 users hit `/dashboard` concurrently | Remove `SHOW COLUMNS`; add `(concern_id, voided_at, invoice_date, net_amount)` covering index; cache dashboard KPIs for 60s | **High** |
| 15 | `app/controllers/AdminController.php:260-270` | `AdminController::dashboard()` concern chart query | 5 correlated subqueries per concern; `EXPLAIN` shows `pb type=ALL key=NULL` | **High**: Linear scan across `purchase_bills`, `sales_invoices`, `stocks` per concern | Rewrite as 5 `GROUP BY concern_id` derived joins; index `purchase_bills(concern_id, net_amount)` | **High** |
| 16 | `app/controllers/OutwardController.php:277-325` | `OutwardController::index()` | `LEFT JOIN variants` uses `OR (SELECT oi.variant_id ... LIMIT 1)` (`EXPLAIN`: `type=ALL` on `pob` & `oi`, `BNL join`, `Using filesort`) + `SELECT COUNT(*) FROM ($sql)` | **High**: Quadratic join degradation & full temp-table count before `LIMIT 10` | Split `COUNT(*)` cleanly on `outwards` only; resolve primary variant via deferred join on 10 page IDs | **High** |
| 17 | `app/controllers/BatchController.php:110-158` | `BatchController::index()` | `LEFT JOIN outwards ON (b.outward_id = o.id OR (SELECT ...)=o.id)` (`EXPLAIN`: `pob type=ALL`, `Using filesort`, `BNL join`) + `COUNT(*) FROM ($sql)` | **High**: Full `production_outward_batches` scan & temp table filesort | Index `pob(batch_id, outward_id)`; separate count query; use `COALESCE(b.outward_id, pob_first.outward_id)` | **High** |
| 18 | `app/services/ReportService.php:19-145` & `ExportCenterService.php` | `ReportService::getOverviewPnlReport()` & `ExportCenterService` | `EXPLAIN`: `sales_invoices type=ref key=idx_si_voided_at Using filesort` (no date index); `stocks` valuation joins entire table; unchunked CSV/XLS buffers | **Medium-High**: Scenario G report contention & memory spikes at 1M+ sales rows | Add `(voided_at, invoice_date, concern_id, net_amount)` covering index; stream CSV/XLS rows via unbuffered PDO cursor | **Medium** |
| 19 | `app/controllers/AuditLogController.php:39-89` | `AuditLogController::index()` (`COUNT`, `OFFSET`, KPI `SUM`) | `audit_log` KPI runs `SUM(CASE WHEN DATE(al.created_at) = CURDATE() ...)` (full concern scan) + `OFFSET` pagination + `SELECT al.*` (`longtext` JSON) | **Medium**: Reading `longtext` `old_json`/`new_json` and scanning all rows slows down at 5M+ logs | Use `created_at >= CURDATE()` SARGable range; drop redundant `idx_audit_concern`; switch to keyset pagination & omit `longtext` in list view | **Medium** |
| 20 | `app/controllers/PurchaseController.php:1904-1950` & `LabelController.php:916-948` | Row-by-row `INSERT` + `UPDATE` loops inside transactions | `storeBill()` runs `INSERT` + `UPDATE catalog_id` per item while holding `doc_series` lock; `generateProductAddingLabels()` runs 3 queries/line in loop | **Medium**: Extended transaction & lock hold duration under bulk billing/label imports | Include `catalog_id` in initial `INSERT`; batch multi-row `INSERT`s; acquire `NumberSeries` / write locks as late as possible | **Medium** |

---

## H. Infrastructure Assessment (Hostinger Shared Hosting)

| Parameter | 1. Verified (Repo / Local XAMPP) | 2. Industry Estimate (Hostinger Shared Plans) | 3. Must Verify in Hostinger hPanel / Live Probe |
|---|---|---|---|
| **PHP Runtime** | PHP `8.0.30` local; `health.php` checks `8.1+`; `memory_limit=512M` (XAMPP), `max_execution_time=120` (Apache) | Shared plans typically allow `128M–512M` RAM, `max_execution_time` `30s–120s` | Exact active PHP version, `memory_limit`, `max_execution_time`, & `opcache.enable` in hPanel PHP Configuration |
| **PHP Workers / Entry Processes** | Apache/mod_php locally (`httpd-mpm.conf`); Hostinger `.htaccess` notes LiteSpeed | Entry Processes typically **10–40** (Single/Premium) up to **40–100** (Business/Cloud Shared) | Exact **Entry Processes** & **Active Processes** limit in Hostinger *Resources Usage* |
| **CPU & RAM (LVE)** | Local host only | Shared plans: typically **1–2 vCPU cores**, **512 MB–3 GB RAM** | Exact CPU & Physical Memory ceiling + historical LVE fault count in hPanel |
| **MySQL Connections** | XAMPP: `max_connections=151`, `max_user_connections=0` | Shared Hostinger MySQL typically caps `max_user_connections` around **25–50** concurrent connections per DB user | Exact `SHOW VARIABLES LIKE 'max_user_connections'` & `innodb_buffer_pool_size` on live Hostinger MySQL |
| **Storage, I/O & Inodes** | `invento_db` currently `5.16 MB`; local `storage/` sessions, backups, uploads | Shared SSD storage `50–200 GB`, IOPS `1–20 MB/s`, Inodes `200K–600K` (risk if `storage/sessions` / `uploads` accumulate) | Disk I/O throttling graphs & current **Inode** usage in hPanel (especially `storage/sessions` GC) |
| **Cron & Backups** | `cron/backup.php` (CLI-only) exists; `auto_backup_enabled=0` | Shared Hostinger supports hPanel Cron Jobs; `mysqldump` shell access varies by plan | Whether `exec`/`mysqldump` or Cron Jobs are configured in hPanel |

### Shared Hosting vs VPS Verdict
- **Current Workload Fit**: Hostinger shared hosting **can run low-concurrency workloads** (< 10–15 simultaneous active users, < 50K variants/rows) **if** unpaginated endpoints, `Auth::check()` query bloat, and OPcache/indexes are fixed.
- **50 Concurrent Users + 500K–10M Records**: **Shared hosting is NOT recommended once approaching 50 concurrent active users or 500K+ rows**, because shared `max_user_connections` (typically 25–50), shared InnoDB buffer pool, LVE Entry Process caps, and inability to tune `my.cnf` (`innodb_buffer_pool_size`, `log_bin`, `slow_query_log`) create hard ceilings that code tuning alone cannot bypass at multi-million-row scale. **Measurable trigger to move to a VPS (e.g., 4 vCPU / 8–16 GB RAM)**: once load tests show > 70% LVE Entry Process / `max_user_connections` saturation or dataset footprint exceeds ~2–4 GB.

---

## I. Scalability Forecast (10,000 to 10,000,000 Records)

*(All dataset projections below are architectural forecasts based on schema inspection and `EXPLAIN`, **NOT** benchmarked measurements.)*

| Dataset Tier | Expected DB / App Challenges | Required Indexes & Queries | Storage & Pagination Strategy | Hosting / Bottleneck Risk |
|---|---|---|---|---|
| **10,000 products** | Minor latency except unindexed `label_jobs.qr_payload` & `Auth::check()` 11-query burst | Index `label_jobs(concern_id, qr_payload, id)` & `outwards(destination_concern_id, id)` | ~5–15 MB DB; server-side `LIMIT` recommended | Manageable on Hostinger shared if OPcache is on |
| **100,000 products** | `/m/variants`, `/m/stocks`, `/m/billing/create`, & `PurchaseController::billing()` fail/hang loading 100K DOM rows | All missing composite indexes + fix `LOWER()` / `COALESCE()` non-SARGable filters | ~70–130 MB DB; **mandatory** server-side pagination + AJAX POS search | Local `16 MB` buffer pool thrashes; `Auth` + dashboard queries saturate shared PHP workers |
| **500,000 variants** | `Variant::allWithDetails()`, `StockController::index()`, and `RollRegistryService::syncSpecs()` hit PHP memory/timeout limits | Incremental `fabric_roll_specs` updates; materialized `stock_source`; drop 15 redundant prefix indexes | ~350–650 MB DB; strict column projection (ban `SELECT *` on `TEXT`/`LONGTEXT`) | Hostinger shared `memory_limit` & LVE I/O throttles trigger `503`/`508` errors |
| **1M inventory / 1M billing records** | `OFFSET` pagination degrades; `ReportService` & `ExportCenterService` buffer huge joins in RAM; `BackupService` approaches `512 MB` ZIP cap | Composite `(concern_id, voided_at, invoice_date, id)`, `(concern_id, created_at, id)`; rewrite correlated subqueries | ~0.7–1.3 GB DB; **keyset pagination** (`WHERE id < ? LIMIT 25`) + streaming CSV exports | `max_user_connections` exhausted during reporting; PHP dump backups timeout |
| **5M transaction records** | `stock_ledger`, `sales_invoices`, `audit_log` working set outgrows shared MySQL buffer pool; `doc_series` lock contention under 10+ POS counters | Pre-aggregated daily summary tables; `BIGINT UNSIGNED` PKs on ledger/audit; decoupled invoice number sequences | ~3.5–6.5 GB DB; pre-warmed InnoDB pool ($\ge 4\text{–}8\text{ GB}$ RAM) + cold archive strategy | Shared hosting unusable; requires dedicated VPS / managed MySQL |
| **10M historical records** | Altering live tables blocks writes; `BackupService` PHP exports impossible; full-year reports scan tens of millions of rows | **Time-based archival** (move >2-year `audit_log` / `stock_ledger` to archive tables) or `RANGE` partitioning (after removing FKs where required) | ~7.0–13.0+ GB DB; streaming `mysqldump` / physical snapshots (`mariabackup`) + `log_bin` PITR | Dedicated VPS / DB server ($\ge 8\text{–}16\text{ GB}$ RAM) + async background job queue |

---

## J. Recommended Architecture (Retaining PHP 8 & MySQL)

1. **Application & Session Layer**:
   - **Call `session_write_close()` immediately** after `Auth::check()` / flash reads on all GET and read-only API endpoints (`/api/qr/lookup`, `/m/billing/variant-lookup`, `/dashboard`), unlocking concurrent AJAX requests per user.
   - **Cache Auth & Lookup Metadata**: Cache `Auth::loadPermissions()` and `concern_modules` inside `$_SESSION` with a `60s` timestamp or DB permission-version key (`11` queries $\rightarrow$ `0–1` query/request). Enable **OPcache** (`opcache.enable=1`, `validate_timestamps=0` in prod). Use file/APCu cache (`60s` TTL) for dashboard KPIs & `hsn_masters` (no Redis required on single-node Hostinger shared hosting; Redis is only justified if scaling horizontally to multiple stateless PHP nodes or moving sessions/locks off disk).
   - **Move All `SHOW COLUMNS`/`DESCRIBE`/`CREATE TABLE` Checks** into CLI/migration scripts or strict `SchemaGuard` flags (zero runtime `SHOW COLUMNS` in controllers like `ConcernDashboardController`).
2. **Database & Query Layer**:
   - Enforce **server-side keyset / SQL `LIMIT` pagination** across every list endpoint; convert POS `/m/billing/create` variant selection to AJAX search (`LIMIT 20`).
   - Add missing composite & `UNIQUE` indexes; drop the 15 redundant prefix indexes; remove `LOWER()` / `COALESCE(NULLIF())` from indexed predicates.
   - Add a **3-attempt SQLSTATE `40001` / `1213` deadlock retry wrapper** in `DB::transaction()` and enforce consistent `ksort()` entity locking across `StockService::transferBatch()` and `OutwardController`.
3. **Async & Operational Layer**:
   - Move `BackupService`, `ExportCenterService` large multi-module exports, and `CloudinaryService` image uploads off blocking PHP workers (streaming exports via `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false` / chunked cursors; daily cron `mysqldump`).

---

## K. Load Testing Design (`k6` Script — Status: `NOT TESTED`)

> [!WARNING]
> **Status: `NOT TESTED`**. Neither `k6` nor `Apache JMeter` is installed in the workspace, and no load test was executed. Do **not** run stress tests against live production Hostinger without prior permission and backups; execute against an isolated staging clone populated with realistic row volumes (e.g., 100K+ variants, 500K+ stock_ledger/sales rows).

Save as `loadtest.js` and run e.g. `k6 run -e BASE_URL=https://staging.example.com loadtest.js`:

```javascript
import http from 'k6/http';
import { check, sleep, group } from 'k6';
import { Trend, Rate } from 'k6/metrics';

const dashboardTrend = new Trend('dashboard_duration');
const qrLookupTrend = new Trend('qr_lookup_duration');
const posCheckoutTrend = new Trend('pos_checkout_duration');
const errorRate = new Rate('errors');

export const options = {
  scenarios: {
    // 1. Normal Load (25 -> 50 VUs)
    normal_50_vus: {
      executor: 'ramping-vus',
      startVUs: 5,
      stages: [
        { duration: '1m', target: 25 },
        { duration: '3m', target: 50 },
        { duration: '1m', target: 0 },
      ],
      exec: 'mixedWorkload',
    },
    // 2. Spike / Stress Test (50 -> 75 -> 100 VUs)
    spike_100_vus: {
      executor: 'ramping-vus',
      startTime: '5m30s',
      stages: [
        { duration: '30s', target: 75 },
        { duration: '1m', target: 100 },
        { duration: '30s', target: 0 },
      ],
      exec: 'mixedWorkload',
    },
    // 3. Scenario C & D: 10 Concurrent POS Counters + QR Scans
    pos_billing_burst: {
      executor: 'constant-vus',
      vus: 10,
      duration: '3m',
      startTime: '8m',
      exec: 'posBillingFlow',
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<1500', 'p(99)<3000'],
    qr_lookup_duration: ['p(95)<300'],
    pos_checkout_duration: ['p(95)<1000'],
  },
};

const BASE = __ENV.BASE_URL || 'http://localhost:8000';
const USER = __ENV.TEST_USER || 'cashier@example.com';
const PASS = __ENV.TEST_PASS || 'Password123';

function loginAndGetCsrf() {
  const loginPage = http.get(`${BASE}/login`);
  const csrfMatch = loginPage.body.match(/name="csrf_token"\s+value="([^"]+)"/);
  const csrf = csrfMatch ? csrfMatch[1] : '';
  http.post(`${BASE}/login`, { email: USER, password: PASS, csrf_token: csrf });
  return csrf;
}

export function mixedWorkload() {
  const csrf = loginAndGetCsrf();

  group('Scenario A: Dashboard', () => {
    const res = http.get(`${BASE}/dashboard`);
    dashboardTrend.add(res.timings.duration);
    const ok = check(res, { 'dashboard 200': (r) => r.status === 200 });
    errorRate.add(!ok);
  });

  sleep(1);

  group('Scenario B: Inventory & Variant Browse', () => {
    const res1 = http.get(`${BASE}/m/stocks`);
    const res2 = http.get(`${BASE}/m/variants`);
    check(res1, { 'stocks 200': (r) => r.status === 200 });
    check(res2, { 'variants 200': (r) => r.status === 200 });
  });

  sleep(1);

  group('Scenario D & F: QR Lookup & Label Preview', () => {
    const code = __ENV.TEST_QR || 'GRMV001';
    const res = http.get(`${BASE}/api/qr/lookup?code=${encodeURIComponent(code)}`);
    qrLookupTrend.add(res.timings.duration);
    check(res, { 'qr lookup ok': (r) => r.status === 200 || r.status === 404 });
  });

  sleep(1);
}

export function posBillingFlow() {
  loginAndGetCsrf();
  const billingPage = http.get(`${BASE}/m/billing/create`);
  const csrfMatch = billingPage.body.match(/name="csrf_token"\s+value="([^"]+)"/);
  const csrf = csrfMatch ? csrfMatch[1] : '';

  const scanRes = http.get(`${BASE}/m/billing/variant-lookup?q=${encodeURIComponent(__ENV.TEST_QR || 'GRMV001')}`);
  qrLookupTrend.add(scanRes.timings.duration);

  if (scanRes.status === 200) {
    const parsed = JSON.parse(scanRes.body);
    if (parsed.variant) {
      const cart = JSON.stringify([{
        id: parsed.variant.id,
        qty: 1,
        gst_pct: parsed.variant.gst_pct || 0,
        discount_pct: 0,
      }]);
      const saleRes = http.post(`${BASE}/m/billing/complete`, {
        csrf_token: csrf,
        billing_party_type: 'customer',
        customer_mobile: '9876543210',
        customer_name: 'Load Test Customer',
        customer_address: 'Test Address',
        payment_method: 'cash',
        gst_type: 'exempt',
        gst_price_mode: 'exclude',
        cart_items_json: cart,
      });
      posCheckoutTrend.add(saleRes.timings.duration);
      check(saleRes, { 'pos sale completed': (r) => r.status === 200 || r.status === 302 });
    }
  }
  sleep(1);
}
```
*For **Endurance** (30–60 min at 35 VUs) and **Scenario G (Reports)**, add a separate `constant-vus` scenario hitting `/m/export-center/counts` & `/m/export-center/download` (`format=csv`), plus monitor server CPU, RAM, `SHOW STATUS LIKE 'Threads_connected'`, `Innodb_row_lock_waits`, and MariaDB `slow_query_log`.*

---

## L. Optimization Roadmap

| Timeframe | Actions |
|---|---|
| **Immediate Fixes (Days 1–3)** | 1. Add missing indexes (`label_jobs(concern_id, qr_payload, id)`, `outwards(destination_concern_id, id)`, `inwards(outward_id)`, `sales_invoices(concern_id, voided_at, invoice_date, id)`, `stock_ledger(concern_id, created_at, id)`, `customers(concern_id, phone)`).<br>2. Add `session_write_close()` right after `Auth::check()` on GET/API routes and cache `Auth` permissions in session (`60s` TTL).<br>3. Remove `SHOW COLUMNS` from `ConcernDashboardController::index()`.<br>4. Restrict or remove public `health.php` and enable daily off-site backups + `slow_query_log`. |
| **Short-Term Improvements (Weeks 1–2)** | 1. Replace client-side pagination with SQL `LIMIT/OFFSET` + AJAX search on `/m/variants`, `/m/stocks`, `/m/stock_ledger`, `/m/purchase_billing`, `/m/purchase_stocks`, `/m/inward`, `/m/customers`, and `/m/billing/create` (`$variants`).<br>2. Fix `SalesController::variantLookup()` (`LOWER()`) and `RollRegistryService::syncSpecs()` (`COALESCE`/`UPPER`).<br>3. Add `UNIQUE (concern_id, <doc_no>)` on the 13 missing document columns & drop the 15 redundant prefix indexes.<br>4. Add 3x deadlock retry helper (`40001`/`1213`) and sorted `FOR UPDATE` locking in `StockService::transferBatch()`. |
| **Medium-Term Improvements (Weeks 3–6)** | 1. Move `NumberSeries::getNext()` sequence lock to avoid holding `doc_series` across entire checkouts (or use atomic `LAST_INSERT_ID(next_no + 1)` separate short transaction).<br>2. Stream CSV/XLS exports row-by-row via unbuffered queries instead of building full `$datasets` arrays; remove external `api.qrserver.com` calls from batch views.<br>3. Pre-aggregate dashboard KPIs / rewrite correlated subqueries in `AdminController::dashboard()`, `SalesController::customers()`, `OutwardController::index()`, `BatchController::index()`.<br>4. Verify Hostinger hPanel limits and run the `k6` load test suite (5–100 VUs) on a populated staging dataset (100K–1M rows). |
| **Long-Term Scalability (Month 2+)** | 1. Migrate to a managed VPS (`>= 8 GB` RAM, `innodb_buffer_pool_size` 50–70% RAM, `log_bin=ON`) once dataset exceeds ~500K–1M rows or concurrent users hit 50+.<br>2. Introduce `BIGINT UNSIGNED` ledger/audit IDs + cold archival (`audit_log`, `stock_ledger` > 2 years) and background workers for heavy exports/backups. |

---

## M. Final Verdict — Direct Answers (Questions 1–10)

1. **Is my database optimized?**
   **Partially.** Table engines (`100%` InnoDB), monetary types (`DECIMAL`), and FKs are clean, **but** indexing (`label_jobs.qr_payload`, `outwards.destination_concern_id`, `customers.phone`, 16 date/status composite indexes, 13 missing `UNIQUE` document keys, 15 redundant indexes) and local `16 MB` buffer pool tuning are **not** optimized.
2. **Can my application handle large datasets?**
   **No, not above ~50K–100K rows in its current state.** At least 9 major pages/endpoints fetch entire tables with zero SQL `LIMIT` and render them via client-side JS pagination (`assets/js/pagination.js`), causing memory and timeout failures at 100K–1M+ rows.
3. **Can it handle 50 concurrent users?**
   **Unlikely in its current state, and officially `NOT TESTED` under load.** Zero `session_write_close()` calls serialize user requests, `Auth::check()` fires ~11 queries/request, `NumberSeries::getNext()` serializes counters on one `doc_series` row, and unpaginated queries saturate PHP RAM/workers.
4. **Is the current hosting sufficient?**
   **Unknown/Unverified for Hostinger hPanel exact limits, and insufficient for 50 concurrent users + 1M+ rows.** Hostinger shared plans typically cap `max_user_connections` (~25–50) and Entry Processes; without fixing query/pagination overhead first, shared hosting will throttle or fail under burst load.
5. **Are database indexes properly implemented?**
   **Partially (`58/100`).** Primary keys (`100%`) and FK leading indexes (`100%`) exist, **but** critical search/filter/uniqueness indexes are missing (`label_jobs.qr_payload`, `outwards.destination_concern_id`, `customers.phone`, `sales_invoices` date/voided composite, `stock_ledger` date composite, `13` document `UNIQUE` keys) and `15` redundant indexes waste write I/O.
6. **Are queries optimized?**
   **No (`46/100`).** `231` `SELECT *`, `109` loop queries, `110` wildcard `LIKE`s, `81` `SHOW COLUMNS`/`DESCRIBE` calls, non-SARGable `LOWER()`/`COALESCE()` filters, and `EXPLAIN`-verified `Using temporary; Using filesort` / `type=ALL` / `type=index` scans degrade throughput as tables grow.
7. **Is pagination implemented efficiently?**
   **No.** Only 4 controllers (`AuditLog`, `Batch`, `Outward`, `Sales::billingOverview`) paginate in SQL (using linear `OFFSET`), while 9 core modules dump entire tables and paginate in the browser (`assets/js/pagination.js`).
8. **Are concurrent stock updates safe?**
   **Mostly safe against overselling/lost updates, but vulnerable to deadlocks/timeouts.** `StockService::move()` + `SalesController::completePosSale()` use `FOR UPDATE` + sorted variant locks (`ksort()`), **however** `StockService::transferBatch()` does not sort locks, `doc_series` creates checkout lock contention, and there are **zero deadlock retry handlers (`40001`/`1213`)**.
9. **Is the application production-ready?**
   **Not for 50 concurrent users or multi-million-row scale (`45.55 / 100` — Poor).** It is only ready for small-scale/low-concurrency usage once automated backups, `log_bin`, OPcache, and public `health.php` protection are enabled.
10. **What are the top 10 improvements needed?**
    1. Replace client-side pagination with server-side SQL `LIMIT` / keyset pagination across all 9 unbounded views + POS `/m/billing/create`.
    2. Add critical missing indexes (`label_jobs.qr_payload`, `outwards.destination_concern_id`, `inwards.outward_id`, `sales_invoices(concern_id, voided_at, invoice_date, id)`, `stock_ledger(concern_id, created_at, id)`, `customers(concern_id, phone)`) & drop the 15 redundant prefix indexes.
    3. Cache `Auth::loadPermissions()` + `concern_modules` (`60s` session/TTL) and remove runtime `SHOW COLUMNS`/`DESCRIBE` from request paths.
    4. Call `session_write_close()` right after auth checks on GET and read-only AJAX endpoints.
    5. Eliminate `LOWER()`/`COALESCE()` non-SARGable filters in `SalesController::variantLookup()` and `RollRegistryService::syncSpecs()`.
    6. Add `UNIQUE (concern_id, <doc_no>)` constraints on the 13 unindexed document numbers and shorten `NumberSeries::getNext()` lock duration.
    7. Add `SQLSTATE 40001 / 1213` deadlock retry handling and sorted locking in `StockService::transferBatch()` / `OutwardController`.
    8. Stream `ExportCenterService` exports incrementally instead of buffering full datasets in PHP RAM, and rewrite `AdminController::dashboard()` / `ConcernDashboardController` with pre-aggregated cached queries.
    9. Enable PHP OPcache, MariaDB `slow_query_log`, `performance_schema`, `log_bin`, and daily off-site automated `mysqldump` backups (plus restrict/remove `health.php`).
    10. Verify Hostinger hPanel quotas and execute the `k6` load test suite (5–100 VUs) on a realistic 100K–1M row staging clone before scaling to 50 users or upgrading to a VPS.
