# Phase 2 Step 1: Session Lifecycle Audit

- **Branch**: `perf/phase-2-advanced-optimization`
- **Session Initialization**: `Auth::startSession()` called in `public/index.php` (`L75`).
- **Session Writes Identified**:
  - `Auth::check()`: refreshes `$_SESSION['user']['role_id']`, `$_SESSION['user']['concern_id']`, `$_SESSION['role_permissions']`, `$_SESSION['user_permissions']`, `$_SESSION['enabled_modules']`, `$_SESSION['super_admin_concern_id']`.
  - `Csrf::token()`: initializes `$_SESSION['csrf_token']` if absent.
  - `Controller::render()`: reads and `unset()`s `$_SESSION['flash_success']`, `$_SESSION['flash_warning']`, `$_SESSION['flash_error']`, `$_SESSION['flash_warning_cancel_url']`.
  - Specific HTML GET controllers (`StaffController`, `ProductAddingController`, `PurchaseController`) also write form/filter state to `$_SESSION`.
- **Safe Opt-In Strategy**:
  - HTML GET pages and all POST routes keep the session open until request end.
  - Only **22 explicitly opted-in read-only JSON/AJAX GET routes** (`readOnlySession = true` in `app/routes.php`) release the session file lock via `Auth::releaseSessionLock()` (`session_write_close()`) immediately after `ModuleGuard::enforce()`, `Auth::check()`, and `Csrf::token()` complete.

### Opted-In Read-Only GET Routes (`app/routes.php`)
- `/admin/export-center/counts`, `/m/export-center/counts`
- `/m/product_adding/roll_photo_lookup`, `/m/purchase_billing/roll_photo_lookup`
- `/m/product_adding/brands`, `/m/stitching/brands`
- `/api/product-adding/subcategories`, `/api/product-adding/sub-subcategories`
- `/api/qr/lookup`, `/api/qr-finder/trace`
- `/api/customers/details`
- `/api/pos/variant-lookup`, `/api/pos/customer-lookup`, `/api/pos/production-batches`, `/api/pos/invoice-details`, `/api/pos/coupons`
- `/api/categories/subcategories`, `/api/categories/subsubcategories`, `/api/hsn/search`
- `/api/staff/role-permissions`, `/api/staff/user-permissions`
