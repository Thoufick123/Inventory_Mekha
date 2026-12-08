# MySQL Database Optimization & Architecture Audit Report

> [!NOTE]
> **Audit Mode**: Strictly read-only inspection against live `10.4.32-MariaDB` (`invento_db`, 87 InnoDB tables) and the application PHP codebase (61 controller & service files). Zero schema modifications, zero data changes, and zero invented benchmarks. Measured facts, estimates, and unverified items are explicitly labeled throughout.

---

## A. Overall Database Optimization Scorecard

| Category | Weight | Obtained Score | Score /100 | Status |
|---|---:|---:|---:|---|
| 1. Database Normalization | 15 | **11.40** | 76.0% | Good core 3NF masters; JSON/CSV multi-value fields & minor 3NF duplicates |
| 2. Indexing Optimization | 15 | **8.70** | 58.0% | 100% PK & FK coverage; 15 redundant indexes; missing date/status/`*_id`/doc `UNIQUE` indexes |
| 3. SQL Query Optimization | 20 | **11.20** | 56.0% | Good PDO usage; 231 `SELECT *`, 109 loop queries, full-table `syncSpecs()`, `OFFSET` & filesorts |
| 4. Database Schema Design | 10 | **8.20** | 82.0% | 100% InnoDB, `utf8mb4`, `DECIMAL` money (0 `FLOAT`/`DOUBLE`); 13 missing doc `UNIQUE` keys |
| 5. Partitioning Suitability | 5 | **4.00** | 80.0% | Correctly avoided at current size (Suitability: 90/100; Readiness: 55/100 due to FKs) |
| 6. Storage Optimization | 10 | **5.20** | 52.0% | `16 MB` `innodb_buffer_pool_size` (critical); 57 `TEXT`/`LONGTEXT` cols; 2.54x index/data ratio |
| 7. Transaction & Data Integrity | 10 | **7.60** | 76.0% | Strict ACID, `FOR UPDATE` locking, atomic `StockService`; 0 deadlock retries; missing doc `UNIQUE` |
| 8. Database Scalability | 10 | **5.00** | 50.0% | `syncSpecs()` full rebuild & 16 MB buffer pool block 1M–10M scaling (load tests **UNVERIFIED**) |
| 9. Backup & Recovery | 5 | **1.75** | 35.0% | `BackupService` exists, but `auto_backup_enabled=0`, `0` archives on disk, `log_bin=OFF` (no PITR) |
| **TOTAL** | **100** | **63.05** | **63.1 / 100** | **Production-capable up to ~100K rows; requires targeted tuning for 1M–10M+ scale** |

---

## B. 1. Database Normalization Scorecard

| Standard | Score /100 | Assessment Summary |
|---|---:|---|
| **First Normal Form (1NF)** | **72 / 100** | Multi-value JSON/comma lists in transactional & catalog tables |
| **Second Normal Form (2NF)** | **84 / 100** | Surrogate PKs eliminate most partial deps; `purchase_bill_items` mixes sub-entity types |
| **Third Normal Form (3NF)** | **74 / 100** | Strong master separation; localized transitive redundancies & unlinked name/code copies |
| **BCNF Assessment** | **Partial** | Satisfied on core masters; violated by overlapping FDs on `catalogs` & `variants` |
| **Overall Normalization** | **76 / 100** | **11.40 / 15** |

### Normalization Evidence & Exact Findings
1. **1NF Multi-Value / JSON Columns (Measured)**:
   - `batches.additional_qc_batch_ids` (`text`), `batches.qr_codes` (`longtext`), `batch_items.qr_codes` (`longtext`) — stores multiple batch IDs/QR strings in single cells instead of normalized junction/piece rows (note `qc_piece_items` exists for QC, whereas `batches`/`batch_items` fall back to `LONGTEXT` arrays).
   - `catalogs.sizes` (`text`), `catalog_mappings.selected_sizes` (`text`), `program_rolls.selected_sizes` (`text`) — size lists packed as serialized/delimited strings.
   - `sales_invoice_items.scanned_codes` (`text`), `production_return_exchange_items.scanned_codes` (`text`) — multiple scanned barcodes stored inside line-item `TEXT` columns.
   - `purchase_bills.attachment_paths` (`longtext`) alongside `purchase_bills.attachment_path` (`varchar`) — duplicate single + multi-value attachment storage.
   - `variants.attributes` (`longtext CHECK (json_valid(attributes))`) — acceptable semi-structured EAV alternative for reporting/rendering performance, though not filterable via standard B-tree indexes.
   - *Acceptable snapshots (no normalization penalty)*: `audit_log.old_json` / `new_json`, `cashier_shifts.denominations_json` / `closing_denominations_json`, `purchase_stock_edit_history.before_data` / `after_data`.

2. **2NF / Entity Subtype Mixing (Measured)**:
   - `purchase_bill_items` (39 columns) combines 3 distinct line subtypes (`rolls`, `garment_other`, `finished_goods`) into a single table: roll-specific attributes (`gsm`, `dia`, `rolls_count`, `weight_per_roll`, `fabric_type`, `designs_count`, `rq_qty`, `gross_weight`, `net_weight`) depend on `(id, section_type = 'rolls')` and remain `NULL` for finished goods/accessories, while `mrp` and `selling_price` apply primarily to resale/finished items.

3. **3NF Transitive Dependencies (Measured)**:
   - `catalogs`: stores `(category_id, subcategory_id, sub_sub_category_id)` **and** `main_category_code`, `sub_category_code`, `sub_sub_category_code`, `hierarchy_path` (all functionally determined by the category FK chain).
   - `variants`: stores `catalog_id` **and** repeats `category_id`, `subcategory_id`, `sub_sub_category_id`, plus stores `creation_month` and `creation_year` alongside `creation_date` (directly derived from `creation_date`).
   - `expenses.category` (`varchar`) instead of referencing `expense_categories(id)`.
   - Redundant name copies alongside FKs: `production_units.manager_name` (`manager_id`), `outwards.warehouse_name` (`warehouse_id`), `batches.warehouse_name` (`warehouse_id`), `cutting_logs.cutting_master_name` (`cutting_master_id`), `stitching_logs.tailor_name` (`tailor_id`), `sales_invoices.applied_coupon_code` (`applied_coupon_id`).
   - *Intentional Historical Snapshots (kept for reporting/audit accuracy)*: `sales_invoices.billing_company_*`, `sales_invoice_items.unit_price` / `mrp_price`, `stock_ledger.unit_cost` / `mrp` / `selling_price`, `program_rolls.fabric_name`.

---

## C. 2. Database Indexing Scorecard

- **Index Coverage Score**: `70 / 100` (100% PK coverage on 87 tables; 158/158 FKs have a leading index; gaps on date, status, non-FK `*_id`, and document number columns)
- **Missing Recommended Indexes**: **32+ high-impact indexes** (16 date/status columns across major tables + key `*_id` lookups + 13 missing `UNIQUE` constraints on doc numbers)
- **Redundant Prefix Indexes**: **15** (measured from `information_schema.STATISTICS`)
- **Unused Indexes**: **UNVERIFIED** (`performance_schema = OFF`, `userstat = OFF` on MariaDB `10.4.32`)
- **Overall Indexing Optimization Score**: **58 / 100** (**8.70 / 15**)

### Measured Redundant Prefix Indexes (15 — Write Overhead Without Read Benefit)
Because InnoDB leftmost-prefix B-tree rules allow any composite index `(A, B, ...)` to satisfy lookups on `(A)`:
1. `audit_log.idx_audit_concern(concern_id)` $\subseteq$ `idx_al_concern_date(concern_id, created_at)`
2. `cashier_shift_denominations.idx_csd_shift_phase(shift_id, phase)` $\subseteq$ `uq_csd_shift_phase_kind_label(shift_id, phase, denomination_kind, denomination_label)`
3. `doc_sequences.idx_ds_concern(concern_id)` $\subseteq$ `uq_concern_doc_year(concern_id, doc_type, doc_year)`
4. `expense_categories.idx_exp_cat_concern(concern_id)` $\subseteq$ `uk_concern_exp_cat(concern_id, name)`
5. `fabric_roll_specs.idx_frs_concern(concern_id)` $\subseteq$ `uk_concern_color_design_qty_wt(concern_id, color, design_name, ...)`
6. `fabric_roll_spec_overrides.idx_frso_concern(concern_id)` $\subseteq$ `uk_frso_source(concern_id, source_color, ...)`
7. `hsn_masters.idx_hsn_concern(concern_id)` $\subseteq$ `idx_hsn_lookup(concern_id, code_type, hsn_code, is_active)`
8. `pos_coupons.idx_coupon_concern(concern_id)` $\subseteq$ `uk_coupon_concern_code(concern_id, code)`
9. `pos_customer_channels.idx_pcc_concern(concern_id)` $\subseteq$ `uk_pcc_concern_key(concern_id, channel_key)`
10. `stocks.idx_stocks_concern(concern_id)` $\subseteq$ `PRIMARY(concern_id, variant_id, location)` **and** `idx_stocks_concern_loc_qty(concern_id, location, qty)` (flagged twice in prefix scan)
11. `stock_ledger.idx_ledger_concern(concern_id)` $\subseteq$ `idx_sl_concern_var_date(concern_id, variant_id, created_at)`
12. `user_concerns.idx_uc_user(user_id)` $\subseteq$ `uk_user_concern(user_id, concern_id)`
13. `user_permissions.idx_up_user(user_id)` $\subseteq$ `uk_user_concern_module(user_id, concern_id, module_id)`
14. `variants.idx_var_concern(concern_id)` $\subseteq$ `uk_concern_product_code(concern_id, product_code)`

> [!NOTE]
> Verify FK backing before dropping any `idx_*_concern`: MariaDB requires *some* index starting with `concern_id` for the FK — once the composite index `(concern_id, ...)` exists, the single-column `idx_*_concern` can be safely dropped.

### Measured Missing Indexes on Critical Query Columns
- **Date / Status / Composite Filtering Gaps**:
  - `sales_invoices`: missing `(concern_id, voided_at, invoice_date, id)`, `(concern_id, payment_status)`, and `(created_at)`
  - `purchase_bills`: missing `(concern_id, bill_date)`, `(concern_id, payment_status)`, `(concern_id, source_module, inward_status)`
  - `stock_ledger`: missing `(concern_id, created_at, id)` (existing `idx_sl_concern_var_date` has `variant_id` in position 2, so date-range / latest-ledger queries on `concern_id` alone cannot use `created_at`!)
  - `inwards` / `outwards`: missing `(concern_id, inward_date)` / `(concern_id, outward_date)`, `(destination_concern_id, id)` on `outwards`, and `(outward_id)` on `inwards`
  - `expenses` / `cash_transactions`: missing `(concern_id, expense_date)` and `(concern_id, txn_date)`
  - `variants` / `batches` / `cutting_logs` / `stitching_logs` / `qc_inspections`: missing `(concern_id, status, created_at)`
- **63 `*_id` Columns Without Leading Index** (notably: `outwards.destination_concern_id`, `inwards.outward_id`, `inwards.production_unit_id`, `batches.program_id`, `batches.cutting_batch_id`, `batches.stitching_batch_id`, `batches.qc_batch_id`, `qc_inspections.cutting_batch_id`, `qc_inspections.stitching_batch_id`, `qc_inspections.program_id`, `sales_invoices.applied_coupon_id`, `stock_ledger.ref_id`, `cash_transactions.ref_id`).
- **13 of 15 Document Numbers Without `UNIQUE` Index**: Only `production_returns.return_no` and `production_stock_requests.request_no` have `UNIQUE` constraints; `sales_invoices.invoice_no`, `purchase_bills.bill_no`, `inwards.inward_no`, `outwards.outward_no`, `expenses.expense_no`, `cashier_shifts.shift_no`, `returns_exchanges.return_no`, `concern_damages.damage_no`, `production_programs.program_no`, `batches.batch_no`, `cutting_logs.log_no`, `stitching_logs.log_no`, and `qc_inspections.qc_no` have **no index at all** (`NONE`).

---

## D. 3. SQL Query Optimization Scorecard

- **SQL Query Optimization Score**: **56 / 100** (**11.20 / 20**)
- **Codebase Static Scan (`61` Controllers & Services)**:
  - `231` occurrences of `SELECT *`
  - `109` `DB::fetch*` calls inside loops (`foreach`/`for`/`while`)
  - `110` wildcard `LIKE` search patterns
  - `16` `OFFSET` pagination queries

### Major Query Audit with EXPLAIN Evidence

#### Issue 1: `RollRegistryService::syncSpecs()` Full-Table Rebuild + Non-SARGable `GROUP BY`
1. **Original Query**:
   `RollRegistryService.php` (`SELECT ... FROM purchase_bill_items pbi JOIN purchase_bills pb ... WHERE pbi.section_type = 'rolls' AND COALESCE(NULLIF(pbi.inward_status, ''), pb.inward_status, 'pending') = 'completed' ... GROUP BY pbi.concern_id, UPPER(TRIM(...)), ...`) preceded by `DELETE FROM fabric_roll_specs` on `/m/purchase_stocks` page loads!
2. **Execution Plan Evidence (`EXPLAIN`)**:
   `id=1 tbl=pbi type=ALL key=NULL Extra=Using where; Using temporary; Using filesort`
3. **Problem**: Executes a full table scan (`type=ALL`), temporary table, and filesort on **every page view** of `Purchase Stocks` while deleting and reinserting all `fabric_roll_specs` rows. Wrapping columns in `COALESCE(NULLIF(...))` and `UPPER(TRIM(...))` disables indexes.
4. **Optimized Query Proposal**: Store normalized uppercase `color`/`pattern` and materialized `pbi.inward_status` (`DEFAULT 'pending'`, no `COALESCE` fallback needed), add composite index `(concern_id, section_type, inward_status)`, and update `fabric_roll_specs` incrementally on stock inward/edit/damage rather than wiping & re-aggregating on every `GET /m/purchase_stocks`.
5. **Expected Benefit**: Eliminates full-table scan + lock contention on `GET /m/purchase_stocks` as `purchase_bill_items` scales past 100K–1M rows (unbenchmarked estimate; `EXPLAIN` should shift `pbi` from `type=ALL` to `type=ref`).
6. **Validation Method**: Run `EXPLAIN ANALYZE` after adding `(concern_id, section_type, inward_status)` and verify `pbi` reads only stocked roll rows with zero `Using temporary`.

#### Issue 2: `OutwardController` / `InwardController` Unindexed `outwards.destination_concern_id`
1. **Original Query (`Q12_Outwards_Dest_Concern`)**:
   `SELECT o.* FROM outwards o WHERE o.destination_concern_id = 1 ORDER BY o.id DESC`
2. **Execution Plan Evidence (`EXPLAIN`)**:
   `id=1 tbl=o type=index possible_keys=NULL key=PRIMARY Extra=Using where`
3. **Problem**: Because `destination_concern_id` has no index, MySQL scans the entire `PRIMARY` clustered index (`type=index`) of `outwards` in reverse order and filters rows one by one.
4. **Optimized Query Proposal**: Add `KEY idx_outw_dest_concern (destination_concern_id, id)` and select only needed columns instead of `o.*`.
5. **Expected Benefit**: Converts full clustered index scan into an indexed backward range scan (`type=ref`).
6. **Validation Method**: Re-run `EXPLAIN` and confirm `key=idx_outw_dest_concern`, `type=ref`, no full scan.

#### Issue 3: `AdminController::dashboard()` Correlated Subqueries per Concern (`Q1_AdminDashboard_Concerns`)
1. **Original Query**:
   `SELECT c.id, ..., (SELECT COUNT(*) FROM variants v ...), (SELECT COALESCE(SUM(s.qty),0) FROM stocks s ...), (SELECT COALESCE(SUM(s.qty * v.price),0) FROM stocks s JOIN variants v ...), (SELECT COALESCE(SUM(net_amount),0) FROM sales_invoices si ...), (SELECT COALESCE(SUM(net_amount),0) FROM purchase_bills pb WHERE pb.concern_id = c.id) FROM concerns c ...`
2. **Execution Plan Evidence (`EXPLAIN`)**:
   `id=6 tbl=pb type=ALL possible_keys=idx_pb_concern key=NULL Extra=Using where` (and 5 separate correlated subquery executions per concern).
3. **Problem**: Triggers full table access on `purchase_bills` (`type=ALL`) and separate multi-table passes per concern.
4. **Optimized Query Proposal**: Pre-aggregate once per table (`GROUP BY concern_id`) in derived tables joined to `concerns`, backed by `(concern_id, voided_at, net_amount)` covering index on `sales_invoices` and `(concern_id, net_amount)` on `purchase_bills`.
5. **Expected Benefit**: Reduces repeated per-concern passes to single-pass index/range aggregations.
6. **Validation Method**: Compare `EXPLAIN` `rows` & `type` before/after refactoring on populated test data (100K+ rows).

#### Issue 4: `SalesInvoices` Date Filtering & `OFFSET` Pagination (`Q2` & `Q10`)
1. **Original Query (`Q10_Sales_Invoice_Join`)**:
   `SELECT si.id, si.invoice_no, COUNT(sii.id) AS items_count FROM sales_invoices si LEFT JOIN sales_invoice_items sii ON sii.sales_invoice_id = si.id WHERE si.concern_id = 1 AND si.voided_at IS NULL GROUP BY si.id ORDER BY si.invoice_date DESC, si.id DESC LIMIT 20 OFFSET 40`
2. **Execution Plan Evidence (`EXPLAIN`)**:
   `tbl=si type=ref key=idx_si_concern Extra=Using where; Using temporary; Using filesort`
3. **Problem**: Missing composite index `(concern_id, voided_at, invoice_date, id)` forces `Using temporary; Using filesort` across all matching concern invoices before applying `LIMIT/OFFSET`, which degrades linearly (`O(N)`) on deep pages (`OFFSET 50000`).
4. **Optimized Query Proposal**: Add `KEY idx_si_concern_void_date_id (concern_id, voided_at, invoice_date, id)` and use keyset/seek pagination (`WHERE (invoice_date, id) < (?, ?)`) + deferred join for `COUNT(sii.id)` over only the 20 page IDs.
5. **Expected Benefit**: Eliminates `Using filesort` / `Using temporary` and keeps page N+1 constant-time at 1M+ rows.
6. **Validation Method**: Run `EXPLAIN` with seeded `sales_invoices` rows and verify `Using filesort` disappears.

#### Issue 5: `SalesController::customers()` Correlated Phone Subquery (`Q6_Customer_Aggregates`)
1. **Original Query**:
   `SELECT c.id, c.name, (SELECT COUNT(*) FROM sales_invoices si WHERE si.voided_at IS NULL AND (si.customer_id = c.id OR (c.phone != '' AND si.customer_id IN (SELECT c2.id FROM customers c2 WHERE c2.phone = c.phone)))) FROM customers c ...`
2. **Execution Plan Evidence (`EXPLAIN`)**:
   `id=1 tbl=c type=ref`; `id=2 tbl=si type=ref key=idx_si_voided_at Extra=Using index condition; Using where`; `id=3 tbl=c2 type=unique_subquery` — triggers `OR` + correlated `IN (SELECT ...)` across customers!
3. **Problem**: `c.phone` is unindexed (`customers` only has `idx_cust_concern`), and mixing `OR` + `IN (SELECT ...)` forces repeated evaluation per customer row and scans non-voided invoices via `idx_si_voided_at` across all concerns.
4. **Optimized Query Proposal**: Add `(concern_id, phone)` index on `customers`, deduplicate customers by `(concern_id, phone)` or join a pre-aggregated invoice CTE by `customer_id` (and optionally `phone`).
5. **Expected Benefit**: Eliminates O(customers × invoices) correlated scan degradation at scale.
6. **Validation Method**: Inspect `EXPLAIN` after adding `(concern_id, phone)` and rewriting as derived `GROUP BY` join.

#### Issue 6: `StockLedger` Latest-First Queries & `ExportCenterService` (`Q3` & `Q8`)
1. **Original Query (`Q3_StockLedger_Latest` / `Q8_AuditLog_Date`)**:
   `SELECT sl.*, ... FROM stock_ledger sl ... WHERE sl.concern_id = 1 ORDER BY sl.id DESC LIMIT 8`
2. **Execution Plan Evidence (`EXPLAIN`)**:
   `Q3`: chooses `idx_ledger_concern(concern_id)` rather than `idx_sl_concern_var_date`; `Q8`: chooses `idx_audit_concern(concern_id)` instead of `idx_al_concern_date(concern_id, created_at)`!
3. **Problem**: Single-column `idx_ledger_concern` and `idx_audit_concern` fool the optimizer into ignoring composite indexes or scanning all rows for `concern_id = 1` before ordering/date filtering.
4. **Optimized Query Proposal**: Drop redundant `idx_ledger_concern` & `idx_audit_concern`; add `idx_sl_concern_created_id (concern_id, created_at, id)` on `stock_ledger` and replace `SELECT *` with explicit column lists.
5. **Expected Benefit**: Enables backward index scans (`LIMIT 8` reads 8 rows instead of all concern history) and range scans for date filters.
6. **Validation Method**: `EXPLAIN` confirming `key=idx_sl_concern_created_id`, `Extra=Backward index scan` (or `Using index condition`).

---

## E. 4. Database Partitioning Scorecard

- **Partitioning Suitability Score**: **90 / 100** (Existing architecture **correctly avoids** premature partitioning at current volume; penalized slightly only because no archival policy exists yet for future millions-of-rows growth.)
- **Partitioning Readiness Score**: **55 / 100** (Partitioning `stock_ledger`, `sales_invoices`, or `audit_log` later requires schema changes due to active Foreign Keys & PK/UK rules.)
- **Combined Weighted Partitioning Score**: **80 / 100** (**4.00 / 5**)

| Candidate Table | Current Rows / Size (Measured) | Query Patterns | Suitability | Proposed Partition Key | Complexity, FKs & Backup Implications |
|---|---:|---|---|---|---|
| `stock_ledger` | `0` est. (`16 KB` data / `64 KB` idx) | `WHERE concern_id = ? AND created_at BETWEEN ...`, `ORDER BY id DESC` | **Unnecessary now**; Strong candidate at `>= 5M` rows | `RANGE (YEAR(created_at) * 100 + MONTH(created_at))` | **Blocked by FKs**: has `fk_sl_concern` & `fk_sl_variant` (InnoDB forbids FKs on partitioned tables). Must include `created_at` in `PRIMARY KEY (id, created_at)`. |
| `audit_log` | `1` row (`16 KB` data / `80 KB` idx) | `WHERE concern_id = ? AND created_at >= ?`, append-only | **Unnecessary now**; Ideal archival/partition candidate at `>= 5M` rows | `RANGE (TO_DAYS(created_at))` or yearly | **Blocked by FKs** (`fk_audit_concern`, `fk_audit_user`). Must move `created_at` into PK `(id, created_at)` and archive old `longtext` JSON payloads. |
| `sales_invoices` | `0` est. (`16 KB` data / `48 KB` idx) | `WHERE concern_id = ? AND invoice_date BETWEEN ...`, `invoice_no` lookup | **Unnecessary now**; Consider only at `>= 5M–10M` rows | `RANGE (YEAR(invoice_date))` (if FKs removed) | **Blocked by FKs** (`fk_si_concern`, `fk_si_cust`, plus child FKs in `sales_invoice_items`, `outwards`, `returns_exchanges`). Better served by composite indexing + cold archival tables. |
| `label_jobs` / `purchase_bills` | `0` est. (`16 KB` data) | Filtered by `concern_id` and date | **Not justified** below multi-million rows | N/A | Do not partition; optimize with composite `(concern_id, created_at/bill_date)` indexes. |

---

## F. 5. Database Schema Design Scorecard

- **Schema Design Score**: **82 / 100** (**8.20 / 10**)
- **Measured Highlights**:
  - **Storage Engine & Charset**: 87 / 87 tables use `InnoDB` (`utf8mb4_unicode_ci`).
  - **Monetary Precision**: **Zero** `FLOAT` or `DOUBLE` columns anywhere in `invento_db`! All monetary fields (`price`, `mrp`, `cost_price`, `net_amount`, `tax_amount`, `amount`, `balance`) properly use `DECIMAL(12,2)` (and weights use `DECIMAL(10,3)` / `DECIMAL(12,2)`).
  - **PK & FK Discipline**: Every table has a `PRIMARY KEY`; 158 FK constraints declared with explicit `CASCADE` / `SET NULL` / `RESTRICT` rules.
  - **Validation**: Uses `ENUM` for fixed statuses and MariaDB `CHECK (json_valid(attributes))` on `variants.attributes`.
- **Schema Design Gaps**:
  - Runtime DDL scatter across `Schema` helper classes (`SalesInvoiceSchema`, `ReturnExchangeSchema`, `CouponService`, `InwardController::ensureSchema`, `RollRegistryService::initTable`) — not all wrapped by `SchemaGuard`, causing `SHOW COLUMNS` / `DESCRIBE` checks on cold requests and subtle drift risks (e.g., `database/schema.sql` references `asset_categories` which is missing in live DB `invento_db`).
  - `INT(11)` signed auto-increment IDs on append-only ledgers (`stock_ledger`, `audit_log`) — adequate up to 2.14B rows, though `BIGINT UNSIGNED` is cleaner for long-lived multi-tenant audit/ledger logs.
  - Missing `UNIQUE (concern_id, <doc_no>)` on 13 document-number columns.

---

## G. 6. Database Storage and Data Growth Scorecard

- **Storage Optimization Score**: **52 / 100** (**5.20 / 10**)
- **Measured Baseline (`invento_db` & MariaDB Server)**:
  - `innodb_buffer_pool_size`: **`16,777,216` bytes (`16 MB`)** — critically low for production multi-million-row workloads!
  - `innodb_file_per_table`: `ON` (good — enables per-table space reclamation via `OPTIMIZE TABLE`).
  - `innodb_flush_log_at_trx_commit`: `1` (full ACID durability).
  - Current measured footprint: `1,458,176` bytes (`1.39 MiB`) data + `3,702,784` bytes (`3.53 MiB`) indexes (`5.16 MB` total across 87 tables; `DATA_FREE = 0`).
  - `57` `TEXT` / `LONGTEXT` columns across schema (`audit_log.old_json`/`new_json`, `variants.attributes`, `batches.qr_codes`, `batch_items.qr_codes`, `purchase_bills.attachment_paths`, `purchase_stock_edit_history.*_data`).

### Data Growth Projections *(Estimates — NOT Measured at Scale)*
Assuming typical ERP row proportions (~35% line items `purchase_bill_items` / `sales_invoice_items` / `stock_ledger`, ~20% `audit_log` / `label_jobs` with JSON/`TEXT`, ~45% header/master/production rows; est. `400–900 B` blended row + index overhead, higher where `LONGTEXT` triggers off-page 16 KB allocation):

| Total Records | Est. Data Size | Est. Index Size | Total Footprint (Data + Idx) | `16 MB` Buffer Pool Hit Risk |
|---:|---:|---:|---:|---|
| **100,000** | ~45–80 MB | ~25–50 MB | **~70–130 MB** | Working set > 4x–8x RAM |
| **500,000** | ~225–400 MB | ~125–250 MB | **~350–650 MB** | Heavy disk I/O thrashing |
| **1,000,000** | ~450–800 MB | ~250–500 MB | **~0.7–1.3 GB** | Severe read/write stall |
| **5,000,000** | ~2.25–4.0 GB | ~1.25–2.5 GB | **~3.5–6.5 GB** | Unusable without tuning (`>= 4–8 GB` pool) |
| **10,000,000** | ~4.5–8.0 GB | ~2.5–5.0 GB | **~7.0–13.0+ GB** | Requires dedicated DB server, archival, + `>= 8–16 GB` RAM |

---

## H. 7. Database Transaction & Data Integrity Scorecard

- **Transaction Safety & Data Integrity Score**: **76 / 100** (**7.60 / 10**)
- **Concurrency & Safety Checks (Measured in Code + DB Config)**:
  - **ACID & Isolation**: `REPEATABLE-READ` + `innodb_flush_log_at_trx_commit = 1` ensures durable commits.
  - **Explicit Transactions & Row Locking**: `125` `beginTransaction()` calls and `119` `SELECT ... FOR UPDATE` locks across controllers & services.
  - **Overselling & Lost Updates**: `StockService::move()` (the single stock mutation gateway) wraps updates in a transaction, locks `stocks (concern_id, variant_id, location) FOR UPDATE`, rejects `$newQty < 0`, atomically updates `stocks`, writes append-only `stock_ledger`, and logs `AuditLog`.
  - **Invoice, Coupon & Shift Consistency**: `SalesController` locks `sales_invoices`, `pos_coupons`, and `cashier_shifts` (`FOR UPDATE`) inside the checkout transaction; `DocumentNumberService` uses `FOR UPDATE` on `doc_sequences`.
- **Identified Integrity Risks**:
  - **Deadlock Handling (`0` retry handlers)**: Concurrent multi-item checkouts or transfers that lock multiple `stocks` rows in unsorted `(variant_id, location)` order can trigger InnoDB error `1213` (SQLSTATE `40001`), immediately failing the request with no automatic retry.
  - **Duplicate Document Numbers**: 13 of 15 document number columns (`sales_invoices.invoice_no`, `purchase_bills.bill_no`, etc.) lack `UNIQUE (concern_id, doc_no)` constraints in MySQL — if any caller passes a manual or stale number, duplicates silently succeed.
  - **Return / Reverse-Movement Edge Cases**: Direct DB deletes (`TRUNCATE` / admin reset) bypass `StockService`; `stocks.qty` has no DB-level `CHECK (qty >= 0)` safety net (supported on MariaDB 10.4).

---

## I. 8. Database Scalability Scorecard

- **Database Scalability Score**: **50 / 100** (**5.00 / 10**)
- **Capacity Readiness** *(Projected from schema, EXPLAIN plans, and MySQL config; 100K–10M load tests are **UNVERIFIED** without benchmark execution)*:
  - **100,000 products / variants**: Feasible with existing `uk_concern_product_code`, **after** increasing `innodb_buffer_pool_size` and fixing wildcard `LIKE '%...%'` lookups.
  - **500,000+ variants / billing / ledger records**: Degrades noticeably due to:
    1. **`RollRegistryService::syncSpecs()`**: deletes & re-aggregates ALL historical roll rows on every `GET /m/purchase_stocks`.
    2. **16 MB `innodb_buffer_pool_size`**: forces disk I/O on every B-tree traversal.
    3. **Missing composite indexes** on `sales_invoices`, `purchase_bills`, `stock_ledger`, `inwards`, `outwards`, `expenses`.
    4. **`OFFSET` pagination & `SELECT *`** loading wide rows + `LONGTEXT` columns.
    5. **`BackupService` PHP dump**: will hit HTTP timeout and the hardcoded `512 MB` (`MAX_ARCHIVE_BYTES`) ceiling well before 5M records.

---

## J. 9. Backup & Recovery Scorecard

- **Backup & Recovery Score**: **35 / 100** (**1.75 / 5**)
- **Measured Evidence**:
  - **Existing Tooling**: `BackupService` builds `.zip` archives (`database.sql` + optional `report.xlsx`/`report.pdf`), supports manual import/restore with **automatic pre-restore rollback snapshot**, and creates pre-wipe snapshots before concern resets.
  - **Measured Gaps (Critical)**:
    - `auto_backup_enabled = '0'`, `auto_backup_last_status = 'never'`, `auto_backup_last_run_at = ''`.
    - **`ARCHIVES_COUNT = 0`**: Zero backup ZIPs currently exist in `database/backups`.
    - **`log_bin = OFF`**: Binary logging is disabled — **Point-in-Time Recovery (PITR) is impossible** (transactions between snapshots cannot be replayed).
    - **Trigger & Frequency**: Scheduled backup (`runScheduledBackupIfDue`) is monthly-only (`auto_backup_day = '1'`) and triggers inside user web sessions rather than an OS cron/Task Scheduler using native `mysqldump`.
    - **Single Point of Failure & Cap**: Backups reside on local disk (`database/backups`) and fail above `512 MB`.
    - **Observability**: `slow_query_log = OFF` and `performance_schema = OFF`.

---

## K. Top 20 Database Optimization Issues

1. **Critically undersized `innodb_buffer_pool_size` (`16 MB`)** on MariaDB (`my.ini`).
2. **Zero active backups (`auto_backup_enabled = 0`, `ARCHIVES_COUNT = 0`) and `log_bin = OFF`** (no PITR, high data-loss exposure).
3. **`RollRegistryService::syncSpecs()` runs `DELETE` + full-table `GROUP BY` (`type=ALL; Using temporary; Using filesort`) on every `GET /m/purchase_stocks` load.**
4. **Missing composite index `(concern_id, voided_at, invoice_date, id)` on `sales_invoices`** (causes `filesort` on reports, POS history, and dashboards).
5. **Unindexed `outwards.destination_concern_id`** (`type=index` full clustered scan on Inward dashboard).
6. **13 of 15 document number columns (`sales_invoices.invoice_no`, `purchase_bills.bill_no`, `inwards.inward_no`, `outwards.outward_no`, etc.) lack `UNIQUE (concern_id, doc_no)` constraints.**
7. **Missing `created_at` / date indexes on 16 core tables** (`sales_invoices`, `purchase_bills`, `stock_ledger` without `variant_id`, `inwards`, `outwards`, `expenses`, `cash_transactions`, `production_returns`, etc.).
8. **15 redundant prefix indexes** (`idx_audit_concern`, `idx_stocks_concern`, `idx_ledger_concern`, `idx_var_concern`, `idx_coupon_concern`, etc.) adding unnecessary write overhead.
9. **231 occurrences of `SELECT *`** fetching wide `TEXT`/`LONGTEXT` columns and preventing covering-index scans.
10. **109 N+1 `DB::fetch*` calls inside loops** (`OutwardController`, `BatchController`, `DamageController`, `LabelController`, `AdminController`).
11. **`AdminController::dashboard()` executes 5 correlated subqueries per concern** (`purchase_bills` scanned `type=ALL`).
12. **`SalesController::customers()` correlated `OR` + `IN (SELECT ...)` subquery** with unindexed `customers.phone`.
13. **63 `*_id` columns lacking a leading index** (e.g., `inwards.outward_id`, `batches.program_id`, `qc_inspections.cutting_batch_id`, `sales_invoices.applied_coupon_id`).
14. **Zero deadlock (`1213` / `40001`) retry loops** and unsorted multi-row `stocks FOR UPDATE` locking in POS checkout.
15. **110 wildcard `LIKE '%...%'` queries** forcing full concern scans at 500K+ rows.
16. **16 `OFFSET`-based pagination queries** degrading linearly at deep page offsets.
17. **1NF multi-value `TEXT`/`LONGTEXT` arrays** (`batches.additional_qc_batch_ids`, `batches.qr_codes`, `catalogs.sizes`, `sales_invoice_items.scanned_codes`).
18. **Live DB schema drift vs `database/schema.sql`**: `database/schema.sql` contains `asset_categories` which does not exist in `invento_db`.
19. **`performance_schema = OFF` and `slow_query_log = OFF` (`long_query_time = 10s`)** — zero production query telemetry.
20. **`BackupService` PHP dump capped at 512 MB** with local-only storage and web-session monthly scheduling.

---

## L. Critical Issues That Must Be Fixed Immediately

1. **Enable & automate daily off-site backups + binary logging (`log_bin = ON`)**: Currently `0` backups exist, `auto_backup_enabled = 0`, and `log_bin = OFF`. Enable daily OS-scheduled `mysqldump` backups to external storage + test restores monthly.
2. **Increase `innodb_buffer_pool_size` in `my.ini` / production `my.cnf`**: Raise from `16M` to ~`50–70%` of dedicated DB RAM (e.g. `1G–8G` depending on host) and enable `slow_query_log = ON` (`long_query_time = 1`) + `performance_schema = ON`.
3. **Stop running `RollRegistryService::syncSpecs()` (`DELETE` + full scan) on every `GET /m/purchase_stocks`**: Only sync incrementally during write actions (`LabelController`, `PurchaseController`, `PurchaseDamageService`) and remove non-SARGable `COALESCE`/`UPPER(TRIM)` from hot paths.
4. **Add high-priority composite & FK indexes + document `UNIQUE` constraints**:
   - `outwards(destination_concern_id, id)`
   - `inwards(outward_id)`
   - `sales_invoices(concern_id, voided_at, invoice_date, id)` and `UNIQUE (concern_id, invoice_no)`
   - `purchase_bills(concern_id, bill_date)` and `UNIQUE (concern_id, bill_no)`
   - `stock_ledger(concern_id, created_at, id)`
5. **Sort `stocks FOR UPDATE` locks by `(concern_id, variant_id, location)` + add SQLSTATE `40001` deadlock retries** inside `SalesController` checkout and multi-item `OutwardController` transfers.

---

## M. Database Optimization Roadmap

| Phase | Scope | Key Actions |
|---|---|---|
| **Phase 1: Immediate Quick Wins (Week 1)** | Zero code-risk DB & Backup hardening | Tune `innodb_buffer_pool_size`, enable `log_bin`, `slow_query_log`, `performance_schema`; schedule daily `mysqldump` off-site; fix `schema.sql` vs live DB drift (`asset_categories`); add top composite indexes (`outwards.destination_concern_id`, `sales_invoices`, `purchase_bills`, `stock_ledger`, `inwards.outward_id`) and drop the 15 redundant prefix indexes. |
| **Phase 2: Query & Concurrency Refactor (Weeks 2–3)** | Eliminate N+1 & full scans | Remove `RollRegistryService::syncSpecs()` from `GET /m/purchase_stocks`; rewrite `AdminController::dashboard()` and `SalesController::customers()` correlated subqueries as pre-aggregated joins; sort `FOR UPDATE` cart locks + add 3x deadlock retry helper in `DB`; convert `OFFSET` lists (`sales_invoices`, `stock_ledger`, `audit_log`) to keyset pagination; replace hot `SELECT *` calls. |
| **Phase 3: Schema & Scale Hardening (Month 2+)** | Multi-million row readiness | Enforce `UNIQUE (concern_id, <doc_no>)` on all 13 remaining document tables; normalize `expenses.category` FK and split `catalogs` transitive codes; upgrade `stock_ledger.id` & `audit_log.id` to `BIGINT UNSIGNED`; plan cold archival tables for `audit_log` & `stock_ledger` beyond 5M rows; replace `512 MB` PHP backup dump with streaming `mysqldump` + cloud object storage. |

---

## N. Final Professional Verdict

Your database has a **solid transactional foundation** (`100% InnoDB`, `utf8mb4`, `100% PK & FK coverage`, strict `DECIMAL` monetary types, `SchemaGuard`, centralized `StockService::move()` with `FOR UPDATE` locking, and `DocumentNumberService` sequences), scoring **`63.05 / 100` (`63.1 / 100`)** overall.

However, in its **current measured state**, it is **well-suited for up to ~100,000 records** but is **NOT ready for 1M–10M+ records** without fixing:
1. the `16 MB` InnoDB buffer pool,
2. missing date/status/composite indexes & full-table `RollRegistryService::syncSpecs()` rebuilds on `GET`,
3. unindexed `outwards.destination_concern_id` and correlated subqueries,
4. missing `UNIQUE` constraints on 13 document-number columns & deadlock retry handling, and
5. disabled automated backups (`0` archives on disk) and `log_bin = OFF` (no PITR).

Executing **Phase 1 and Phase 2** of the roadmap above would bring this architecture cleanly into the **85–90+ / 100** production-grade tier for multi-million-row ERP scale without unnecessary over-normalization or premature partitioning.
