# Phase 2 Step 1: Performance Comparison & Test Results

## 1. Syntax & Unit Verification
- `php -l` passed (`No syntax errors detected`) on:
  - `app/core/PerfMonitor.php`
  - `app/core/DB.php`
  - `public/index.php`
  - `app/core/Auth.php`
  - `app/core/Router.php`
  - `app/routes.php`
- `PerfMonitor` CLI verification: `{"method":"GET","route":"\/test-route","total_ms":0.28,"sql_count":1,"sql_ms":12.34,"slowest_sql_ms":12.34,"peak_mem_mb":2}`.

## 2. Concurrency Test (`ab.exe -n 20 -c 5` on Local XAMPP)
- **Target**: `http://localhost/inventory-mekha/Inventory_Mekha/`
- **Concurrency Level**: `5`
- **Complete requests**: `20` (`0` failed)
- **Requests per second**: `46.03 req/sec`
- **Median (P50)**: `37 ms` | **Mean**: `108.6 ms` | **P95/P99**: `268 ms`

## 3. Remaining Risks / Untested Scenarios
- Authenticated multi-tab AJAX concurrency with an active logged-in session cookie was not executed via `ab.exe` (unauthenticated endpoints tested); requires manual/browser verification after login.
