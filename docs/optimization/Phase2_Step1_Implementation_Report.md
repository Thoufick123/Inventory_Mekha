# Phase 2 Step 1: Implementation Report

## Modified & Created Files
1. **`app/core/Auth.php`**: Added `Auth::releaseSessionLock()` (`session_write_close()` when `session_status() === PHP_SESSION_ACTIVE`).
2. **`app/core/Router.php`**: Added `bool $readOnlySession = false` to `Router::get()` / `addRoute()`. In `Router::dispatch()`, after `ModuleGuard` enforcement, runs `Auth::check(); Csrf::token(); Auth::releaseSessionLock();` when `$method === 'GET' && !empty($route['read_only_session'])`.
3. **`app/routes.php`**: Marked 22 verified read-only JSON/AJAX GET routes with `readOnlySession = true`.
4. **`app/core/PerfMonitor.php`** *(new)*: Lightweight file-based profiler logging to `storage/logs/perf.log` (5 MB auto-rotation) with `.env` controls:
   - `PERF_LOG_ENABLED` (default `1`)
   - `PERF_LOG_ALL` (default `0`)
   - `PERF_SLOW_REQUEST_MS` (default `500`)
   - `PERF_SLOW_QUERY_MS` (default `100`)
5. **`app/core/DB.php`**: Timed `$stmt->execute($params)` in `DB::query()` and recorded SQL template + duration to `PerfMonitor::recordQuery()` (zero parameters logged, zero extra DB queries).
6. **`public/index.php`**: Initialized `PerfMonitor::startRequest()` after `Env::load()`.
