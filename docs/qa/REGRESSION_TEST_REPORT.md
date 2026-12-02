# Regression Test Report

---

## 1. Existing Repository Unit & Security Invariant Suite (`tests/run_tests.php`)

- **No-DB / CI Simulation (`DB_HOST=127.0.0.1:33999`):**  
  - **Result:** `Summary: 273 passed, 0 failed.` (exit code `0`)
  - Covers environment config loading, role dashboard routing, CSRF generation/rotation, HMAC tokens, plate normalization, migrator checks, static security scans (`display_errors`, hardcoded DB passwords/VAPID private keys), IST timezone enforcement, ad safety exclusions, WhatsApp pass formatting, and multi-tenant regex invariants across phases 0–10.
- **Note on Live-DB Mode (`tests/run_tests.php` with connected MySQL):**
  - Existing DB integration assertions in `tests/run_tests.php` (lines 252–264) and `tests/phases/phase0..5_tests.php` **hardcode `society_id = 1`** (`sms_buildings WHERE society_id = 1`, `sms_gates WHERE society_id = 1`, `sms_society_facilities WHERE society_id = 1`, and demo `Zomato` ads in `sms_advertisements`), so they assume the `Sunshine Residency` (`society_id = 1`) demo seed is loaded. On an empty DB or non-`1` society IDs (`10`, `25`, `42`), those hardcoded fixture checks do not apply unless `APP_SEED_DEMO=true` fixtures exist. (When seeded prior to DB wipe, earlier run passed `367 passed, 0 failed`.)

---

## 2. New Multi-Society & Multi-User QA Coverage Added (This Audit)

Executed via automated HTTP + PDO scripts (`qa_master_3soc.php`, `qa_extra_endpoints2.php`, `check_reports_cols.php`) + Chromium browser audit (`1280x800`, `768x1024`, `390x844`):
- **52 E2E API / Isolation / DB / RBAC / Auth checks executed:** `31 PASS`, `21 FAIL` (mapped cleanly to `BUG-001` through `BUG-021`), `6 BLOCKED`.
- **35+ page routes verified in HTTP & Chromium:** `0` JS console errors, `0` broken images, `0` horizontal overflow issues; `3` server `HTTP 500` defects uncovered on `/admin/moderation` (`admin_moderation_center.php`), `/admin/reports` (`security_activity` & `gate_handovers`), and Marketplace creation (`marketplace_create_listing.php`).

---

## 3. Recommended Regression Additions After Fixing Bugs

Once fixes are approved and implemented, add automated regression tests covering:
1. Non-`1` user (`id = 1, is_platform_admin = 0`) denied `/api/platform_admin.php`.
2. Unauthenticated `/api/migrate.php` and `/migrate` denied (`401`/`403`/`302`).
3. Cross-society `record_payment`, `verify_payment`, `save_package`, `toggle_status`, and `guard_acknowledge_emergency` rejected with `403`/`404`.
4. `POST /api/register_society.php` happy path creates society, admin, gate, and building (`201`).
5. `POST /api/marketplace_create_listing.php`, `GET /api/admin_moderation_center.php`, and all 5 `GET /api/admin_reports.php` types return `200`/`201`.
6. Unpaid v1 invoices display accurate balance (never `NaN`) and `Unpaid` badge in `/resident/financials`.
