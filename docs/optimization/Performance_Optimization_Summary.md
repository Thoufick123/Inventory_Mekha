# Inventory_Mekha — Safe Performance & Database Optimization Report

- **Branch**: `perf/optimization-baseline` (branched from `main` at `9d063c9`)
- **Environment**: Local XAMPP (`PHP 8.1.25`, `Apache/2.4.58`, `10.4.32-MariaDB` `invento_db`) + Hostinger LiteSpeed compatibility
- **Backups**:
  - Source archive: `backups/Inventory_Mekha_src_20261216_153606.zip` (`2,700,524` bytes)
  - Database dump: `backups/invento_db_20261216_153634.sql` (`166,406` bytes)

---

## 1. Summary of Completed Phases

| Step | Scope | Commit | Key Result |
| :--- | :--- | :---: | :--- |
| **Step 0** | Backups, Git branch, HTTP/DB baseline | — | Source + DB backups created; `perf/optimization-baseline` branched |
| **Step 1** | Root `.htaccess` compression & static cache | `3dad719` | Added `mod_deflate`, `mod_expires`, `Cache-Control: public, max-age=31536000, immutable`, `Vary: Accept-Encoding` for static assets; PHP/API remain `no-store` |
| **Step 2** | `SchemaGuard` caching | `0a5e08a` | Cached unguarded schema/column checks in `CatalogMappingController`, `Auth`, and `ConcernDashboardController` (`cold=0 -> warm=1` verified) |
| **Step 3** | Additive DB indexes + rollback SQL | `8cce15f` | Added `idx_lj_qr_payload`, `idx_lj_item_code`, `idx_lj_concern_type_ref` on `label_jobs` and `idx_pattr_type_sort` on `product_attributes`; `EXPLAIN` improved `type=ALL` → `type=ref` |
| **Step 4** | `Auth` & `SettingsService` memoization | `900b538` | Merged duplicate `users` query in `Auth::check()` and memoized `Auth::allConcerns()` & `Auth::concern()` per request |
| **Step 5** | Hot query optimization | `02aa750` | Cached `information_schema` check in `RollRegistryService::syncSpecs()`, batched `batches` lookup in `SalesController::storeOutward()`, narrowed `StockService::consolidateLegacyLocations()` columns |
| **Step 6** | Frontend extraction (`billing.php`) | `bac5201` | Extracted inline CSS (`4,236 B`) → `assets/css/billing.css` and JS (`114,060 B`) → `assets/js/billing.js`; `billing.php` shrunk `235,918 B` → `118,722 B` (`-49.7%`) |
| **Step 7** | Master data optimization | `59005a0` | Removed unused unbounded `variants` full-table dumps in `ProductAddingController::create()` and `PurchaseController::create()`/`edit()` |

---

## 2. Before vs. After Measurements (Observed)

| Metric | Before | After |
| :--- | :--- | :--- |
| `billing.php` view size | `235,918 B` | **`118,722 B`** (`-49.7%`) |
| `assets/css/billing.css` / `assets/js/billing.js` | Inline (uncached) | **`200 OK`**, `max-age=31536000, immutable` (`5.1 ms` / `5.6 ms`) |
| `assets/css/bootstrap.min.css` cache header | *(none)* | **`max-age=31536000, immutable`**, `Vary: Accept-Encoding` |
| `/` (Login page) local HTTP | `498.4 ms` | **`218.5 ms`** |
| `label_jobs` `qr_payload` / `item_code` `EXPLAIN` | `type=ALL` (`key=NULL`) | **`type=ref`** (`idx_lj_qr_payload` / `idx_lj_item_code`) |
| `CatalogMappingController::ensureComplementarySchema()` | 5 `DESCRIBE` calls/invocation | **0 metadata queries** when `SchemaGuard` warm |

---

## 3. Regression & Verification Results

- **PHP Syntax (`php -l`)**: Passed (`No syntax errors detected`) on all 9 modified PHP files (`Auth.php`, `CatalogMappingController.php`, `ConcernDashboardController.php`, `ProductAddingController.php`, `PurchaseController.php`, `SalesController.php`, `RollRegistryService.php`, `StockService.php`, `billing.php`).
- **JS Syntax (`node --check`)**: Passed (`exit 0`) on `assets/js/billing.js`.
- **Browser Verification**: Verified login page (`Sign In - GRM Inventory`) rendered with HTTP `200` on all assets and zero console/network errors.
- **Security Check**: `.env` returned `403 Forbidden`.

---

## 4. Rollback Guide

- **Full Code Rollback**: `git checkout main` (or `git reset --hard 9d063c9`).
- **Per-Step Rollback**: `git revert <commit_hash>` for any individual step (`3dad719`, `0a5e08a`, `8cce15f`, `900b538`, `02aa750`, `bac5201`, `59005a0`).
- **Database Rollback**:
  - Run `database/migrations/2026_12_16_step3_additive_indexes_down.sql` to drop the 4 additive indexes, or restore full dump from `backups/invento_db_20261216_153634.sql`.
- **SchemaGuard Cache Reset**: Delete `storage/cache/schema_ready.php`.
