# Pre-Merge Safety Audit & Validation Report

- **Branch Audited**: `perf/optimization-baseline`
- **Base `main` Commit**: `9d063c9` (verified untouched)
- **Commits Reviewed**: 8 (`3dad719`, `0a5e08a`, `8cce15f`, `900b538`, `02aa750`, `bac5201`, `59005a0`, `a20a08b`)
- **Audit Mode**: Strictly read-only (no source modifications, no DB changes, no merge, no push)

---

## 1. Git Validation — **PASS**
- **Current branch**: `perf/optimization-baseline`; `main` remains at `9d063c9`.
- **Diff scope**: `15` files changed (`+2558 / -2383` lines) across `.htaccess`, 8 PHP files, `assets/css/billing.css`, `assets/js/billing.js`, 2 SQL migration files, and `Performance_Optimization_Summary.md`.
- **Secrets / Backups**: Zero credentials, `.env` values, or backup archives in the diff (`backups/` is stored outside the Git repository at `../backups/`).

## 2. Database Migration Review — **PASS**
- **Files**: `database/migrations/2026_12_16_step3_additive_indexes_up.sql` and `2026_12_16_step3_additive_indexes_down.sql`.
- **Verification**:
  - `SHOW INDEX FROM label_jobs` and `SHOW INDEX FROM product_attributes` confirm all 4 additive indexes (`idx_lj_qr_payload`, `idx_lj_item_code`, `idx_lj_concern_type_ref`, `idx_pattr_type_sort`) are non-unique, have no duplicate names, and remove zero existing indexes.
  - Rollback SQL (`DROP INDEX` for the 4 indexes) matches the up migration 1:1.
  - **Note**: `up.sql` was applied only on local `invento_db`; production has not been modified.

## 3. SchemaGuard Review — **PASS (with minor condition)**
- **Modified methods**: `CatalogMappingController::ensureSchema()`, `CatalogMappingController::ensureComplementarySchema()`, `Auth::hasEditPricePermissionColumns()`, `Auth::loadPermissions()` (`concern_id` check), `Auth::hasUsersEmployeeIdColumn()`, `ConcernDashboardController::index()` (`sales_invoices` channel check).
- **Behavior**:
  - Cold-cache (`SchemaGuard::reset()`) → warm-cache (`cold=0`, `warm=1`) verified.
  - `ensureComplementarySchema()` only calls `SchemaGuard::markReady()` if all 5 tables succeed without exception.
  - **WARNING (Condition)**: Because `SchemaGuard` fingerprints `database/schema.sql` and `database/migrate_all_tables.php`, if a column is altered manually in production *without* updating those files or clearing `storage/cache/schema_ready.php`, `SchemaGuard::isReady()` will remain `true` until cache reset.

## 4. Authentication Review — **PASS**
- **Changes**:
  - `Auth::check()` merges two redundant `SELECT ... FROM users WHERE id = ?` queries into one (`SELECT role_id, concern_id, status`) while preserving active-user eviction, concern-status eviction, and per-request permission refresh.
  - `Auth::allConcerns()` and `Auth::concern()` use request-scoped `static` memoization (no cross-request or cross-user permission caching).

## 5. Billing Frontend Review — **PASS (Code/Syntax) / NOT TESTED (Authenticated E2E)**
- **PASS**: `billing.php` has `0` remaining `<style>` tags and `3` `<script>` tags (`POS_BILLING_CONFIG`, `billing.js`, and the small card script). `billing.js` has `0` unreplaced `<?` tags, passed `node --check` (`exit 0`), and `billing.css`/`billing.js` both return HTTP `200` with `Cache-Control: public, max-age=31536000, immutable`.
- **NOT TESTED**: Authenticated interactive POS checkout (barcode scan, GST, discounts, split payment, invoice save/print) was not executed via browser automation in this read-only audit.

## 6. Hot Query Review — **PASS**
- `RollRegistryService::syncSpecs()`: Caches `information_schema.tables` check for `purchase_stock_item_overrides` via `SchemaGuard` (marks ready only when table exists).
- `SalesController::storeOutward()`: Replaces N+1 `SELECT * FROM batches WHERE id = ?` with a single `WHERE id IN (...)` query selecting `id, total_boxes, batch_qty, variant_id` (exact fields used by `production_outward_batches` and `outward_items`).
- `StockService::consolidateLegacyLocations()`: Narrows `SELECT *` to `concern_id, variant_id, qty`.

## 7. Master Data Review — **PASS**
- Codebase search confirmed `$variants` is never referenced in `purchase_billing_create.php`; removing its unbounded query in `ProductAddingController::create()` and `PurchaseController::create()`/`edit()` has zero impact on dropdowns, variants, or form submission.

## 8. Regression & Test Results
- **PHP Syntax (`php -l`)**: **PASS** across all 9 modified PHP files.
- **JS Syntax (`node --check`)**: **PASS** on `assets/js/billing.js`.
- **HTTP Headers & Login Page**: **PASS** (`200 OK` on `/`, `health.php`, `billing.css`, `billing.js`; `403` on `.env`).
- **Authenticated E2E Flows (POS Save, Product Adding, Outward Dispatch)**: **NOT TESTED** in browser during this read-only audit.

## 9. Outstanding Risks
1. **WARNING**: `2026_12_16_step3_additive_indexes_up.sql` must be executed on staging/production DBs separately (and `storage/cache/schema_ready.php` cleared on deploy).
2. **WARNING**: Root `.htaccess` `mod_deflate` was not exercised locally because XAMPP Apache lacks `mod_deflate` in `httpd.conf`; verify `Content-Encoding: gzip` on Hostinger LiteSpeed after deploy.

---

## 10. Final Merge Recommendation

### **APPROVED WITH CONDITIONS**

1. Merge `perf/optimization-baseline` into `main` only after confirming you are ready to deploy.
2. Run a quick authenticated smoke test on `/m/billing` (add item, GST, payment, save) and `/m/outward` after merging.
3. Apply `database/migrations/2026_12_16_step3_additive_indexes_up.sql` to production DB during deployment and clear `storage/cache/schema_ready.php`.
