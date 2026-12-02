# Remaining Issues, Scope Notes & Manual Browser Verification Items

All Critical (`P0`), High (`P1`), Medium (`P2`), Database, Security, Concurrency, and Multi-Tenant Isolation bugs from Round 1 (`BUG-001`–`BUG-021`) and Round 2 (`R2-BUG-001`–`R2-BUG-011`) have been fixed in code and verified at the API/DB/SSR HTTP levels.

---

## Items Requiring Post-Fix Interactive Browser Walkthrough (Quota Constraint)
Automated headless Chromium visual verification (`browser` subagent on `Model: "flash"`) previously hit upstream Gemini quota limits (`429 RESOURCE_EXHAUSTED`), so while server-side HTTP 200 HTML rendering, DOM markup, and JSON endpoints were re-verified cleanly after all edits, **visual browser pixel/DOM click-through on the 5 UI-only patches should be spot-checked in a browser session**:

1. **`BUG-010` (`modules/resident/financials.php`)**: Confirm an invoice generated via `/api/admin_create_invoice.php` renders `Unpaid` badge, exact rupee balance (not `Bal: ₹NaN`), and active `Pay` / `UPI QR` controls. *(Server now initializes `base_amount`/`balance_amount` too, and JS null-guard has been patched & asserted in `phase11`).*
2. **`BUG-017` (`modules/admin/roles.php` + `api/admin_manage_roles.php`)**: Confirm `/admin/roles` as Society A Admin hides `platform@securegate.test` and displays non-zero user count under `Super Admin`.
3. **`BUG-019` & `BUG-020` (`modules/guard/dashboard.php`)**: Confirm switching guard accounts never sends stale `?gate_id=1`, and active SOS banner buttons (`Call Resident`, `Mark Responding`, `Resolve Incident`) display dark high-contrast styles.
4. **`R2-BUG-008` & `R2-BUG-010` UI (`modules/admin/buildings.php`, `modules/resident/directory.php`, `modules/resident/facilities.php`)**: Confirm Building Edit/Deactivate, Flat Edit, Tower/Floor filter dropdowns, and Directory Prev/Next pagination controls respond smoothly on desktop & mobile viewports.

---

## Intentional Test Suite Distinction (`tests/run_tests.php`)
- `tests/run_tests.php` in CI no-DB mode (`DB_HOST=127.0.0.1:33999`) runs **309 assertions (0 failures)** including all new `phase11_qa_remediation_tests.php` guards.
- Running `tests/run_tests.php` directly against a non-demo multi-society DB (where `APP_SEED_DEMO=false` and Society #1 demo seed rows like Zomato ad / user_id=2 are absent) skips/fails the legacy demo-seed checks in `phase0_tests.php` and `run_tests.php` lines 252–265 because those assertions expect `APP_SEED_DEMO=true` demo fixtures (`society_id = 1`). Production and multi-society test DBs intentionally run with `APP_SEED_DEMO=false`.
