# Regression Test Report — Post-Remediation Verification

All checks below were executed on `http://localhost/society_app/` after the final code edit. Live production (`https://society.infy.click/`) was not touched.

---

## 1. PHP Syntax Lint Verification
- **Command:** `php -l` across all modified PHP files + new `tests/phases/phase11_qa_remediation_tests.php`.
- **Result:** `52` initial edited files checked -> `0` syntax errors; final follow-up files (`api/login.php`, `api/logout.php`, `api/resident_handle_visitor_approval.php`, `api/admin_manage_company_ads.php`, `tests/phases/phase11_qa_remediation_tests.php`) -> `0` syntax errors.

## 2. Automated Unit & Security-Invariant Suite (`tests/run_tests.php`)
- **CI No-DB Mode (`DB_HOST=127.0.0.1:33999`):** **`309 passed, 0 failed`**.
  - Includes all existing Phase 0–10 assertions plus `tests/phases/phase11_qa_remediation_tests.php` remediation regression guards.
- **Note on Live Multi-Society DB Mode:** Running `tests/run_tests.php` directly against the wiped/re-seeded 3-society multi-tenant DB (`APP_SEED_DEMO=false`, no demo `society_id=1`) skips/fails the 4 demo-seed assertions in `run_tests.php` lines 253–264 and `phase0_tests.php` line 48 (which assert demo Society #1 fixtures such as `Zomato` and `user_id=2`).

## 3. Round 1 Multi-Society Suite (`qa_master_3soc.php` — 3 Societies, 40 Users)
- **Result:** **`PASSED=42, FAILED=0, BLOCKED=0`**.
- Verified all P0/P1/P2/P3 fixes end-to-end over real HTTP + PDO sessions (`SEC-01..04`, `PLT-01`, `ONB-01`, `AUTH-01`, `AUTH-02`, `CSRF-01..03`, `SYS-01`, `RBAC-01..07`, `MT-01`, `FAC-01`, `FIN-01..02`, `PIN-01..02`, `VIS-01`, `CMP-01`, `POL-01`, `EVT-01`, `LF-01`, `DSC-01`, `SUG-01`, `DOC-01`, `HO-01`, `SOS-01`, `MKT-01`, `SVC-01`, `ADS-01..02`, `DIR-01`, `NOT-01`, `DB-01`).

## 4. Round 1 Extended & Reports Checks (`qa_extra_endpoints2.php`, `check_reports_cols.php`)
- `VIS-WALK`: **PASS** (`log=201`, cross-society approve `404`, own approve `200`, guard exit `200`).
- `FAM-01`: **PASS** (`HTTP 200`).
- `DEL-01`: **PASS** (`HTTP 201`).
- `REP-01` & `check_reports_cols.php`: **PASS** (`csv=200`, `pdf=200 %PDF-1.4`; all 5 report types `security_activity`, `gate_handovers`, `financial_collection`, `overdue_payments`, `staff_attendance` returned `HTTP 200`).
- `STF-RES`: **PASS** (`HTTP 200`).
- `AUD-CORR`: Note that script line 73 checks `WHERE society_id NOT IN (10,25,42,1)`; the single flagged row (`id=1`) is the legitimate `SOCIETY_ONBOARDED` audit record created for newly onboarded `society_id=43` (`QA Onboarding Check` from passing `ONB-01`), not a corrupted user ID.

## 5. Round 2 Full Hierarchy & Concurrency Suite (`r2_run_suite.php`, `r2_extra_checks.php`, `r2_ui_http_probe.php`)
- **Dataset Verified:** `3` societies, `9` buildings, `47` floors (`total_floors` sum), `236` Round-2 flats (`251` total units), `54` active test users (`3` societies), `126` Society A visitors, `107` Society A invoices.
- **`r2_run_suite.php`:** **`PASS=27, FAIL=0, BLOCKED=0`** (`BFF-01..07`, `USR-01`, `MR-01`, `CF-01..02`, `BLD-01..02`, `MG-01`, `CONC-01..04`, `SRCH-01..02`, `PERF-01..07`).
- **`r2_extra_checks.php`:** **`6/6 PASS`** (`CONC-05` `[409,200,409] db_votes=1`, `CF-03` `400`, `CF-04` `400`, `CF-05` `TB_sees_TA_private_doc=NO`, `RBAC-R2` `mod=403 bld=403`, `USR-02` `SOS HTTP=201 recorded_unit='Unassigned'`).
- **`r2_ui_http_probe.php` (SSR Latency Comparison):**
  - `/admin/buildings` (`admin@soca.test`): `HTTP 200`, `65.0 ms` (`0` PHP errors; previously `1,523 ms`).
  - `/admin/financials` (`admin@soca.test`): `HTTP 200`, `44.2 ms` (`0` PHP errors; previously `2,794 ms`).
  - `/resident/directory` (`r2_ta_owner1@soca.test`): `HTTP 200`, `43.5 ms` (`0` PHP errors; previously `3,867 ms`).
  - `/guard/dashboard` (`guard1@soca.test`): `HTTP 200`, `27.6 ms` (`0` PHP errors; previously `2,546 ms`).

## 6. Targeted Post-Edit Endpoint Retests (`retest_remaining_bugs.php`)
- `[PASS]` `BUG-007` `GET /api/admin_moderation_center.php`: `HTTP 200`.
- `[PASS]` `BUG-017` `GET /api/admin_manage_roles.php`: `HTTP 200`, `hasPlatform=NO`, `suCount=1`.
- `[PASS]` `BUG-004` `save_package` (`HTTP 403`) & cross-society `verify_payment` (`HTTP 404`).
- `[PASS]` `BUG-010/011` `admin_create_invoice.php` initialized `balance_amount=750.00`, and `resident_pay_invoice.php` returned `200` updating `paid_amount=750.00`, `balance_amount=0.00`, and inserting `1` `sms_payments` receipt row.
- `[PASS]` `R2-BUG-011` `POST /api/register.php` with unregistered unit `ZZ-9999` returned `HTTP 400`.

---

## 7. Round 3 Remediation Verification (`R3-BUG-001` – `R3-BUG-010` + `BUG-012` Remainder)
- **PHP Syntax Lint (`php -l`):** All 19 modified PHP files passed with `0` syntax errors.
- **Database Migration (`v2_migrations.php` / `db_migrator.php` `2026_11_27_v2_r3`):** Created composite index `idx_invoices_soc_due (society_id, due_date)` on `sms_invoices`; `EXPLAIN_INVOICE_IDX` verified `key = idx_invoices_soc_due` (`Using where; Using index`).
- **Round 3 Audit Probes (`r3_audit_part1.php`, `r3_audit_part2_apis_conc_db.php`, `r3_audit_part2c.php`):**
  - `HUNT-MKT-SRCH` (`R3-BUG-001`): `HTTP 200`
  - `HUNT-MKT-REP` (`R3-BUG-002`): `HTTP 200`
  - `HUNT-AD-MIME` (`R3-BUG-003`): `HTTP 400` (`Uploaded banner must be a valid PNG, JPG, or WEBP image.`)
  - `HUNT-PAY-OV` (`R3-BUG-004`): `HTTP 400` (`invPaid=0.00`, `receiptAmt=0`)
  - `kycCross=404` (`R3-BUG-005`)
  - `R3_DISC_CROSS` (`R3-BUG-006`): `reportCross=404 restrictCross=404 pinCross=404`
  - `R3_ACCT_CROSS` (`R3-BUG-007`): `payCross=404 expCross=404`
  - `BUG-012` remainder: `facStats=403`, `facSoc=403`
  - `R3-BUG-008`: `admin_get_invoices.php` returns `paid_amount` & `balance_amount`; `/admin/financials` shows `v1Collected=₹10750.00`
  - Concurrency & DB integrity: `CONC_VIS_EXIT=[200,400]`, `CONC_RES_PAY=[201,400] payments_created=1`, all 9 DB integrity checks `= 0`.
- **Headless Chromium UI Verification (`r3_chromium_ui2.py`):**
  - `brokenImgs = 0` (`broken_img_detail: []`) across all tested viewports (`360px`–`1920px`) on `/guard/dashboard`, `/admin/*`, and `/platform/dashboard`.
  - `http://localhost/favicon.ico` 404 eliminated.
