# Round 3 Master QA Audit Report — SecureGate (Post-Remediation)

**Audit Target:** `http://localhost/society_app/` (MySQL `securegate_v2`, PHP 8.2.12, Windows XAMPP + Headless Chromium)  
**Audit Date:** 2026-11-27  
**Scope:** Independent black-box + gray-box verification of all 32 Round 1/2 bugs, all 86 files in `api/`, all 38 module pages in `modules/`, multi-society isolation (`10`, `25`, `42`), hierarchy CRUD, concurrency, DB integrity, responsive Chromium viewports (`360px`–`1920px`), Android integration, and PWA assets — **with zero application source edits**.

---

## 1. Final Round 3 QA Metrics Summary

| Metric | Actual Result |
|---|---|
| Total previous bugs retested | 32 (`BUG-001`–`BUG-021` + `R2-BUG-001`–`R2-BUG-011`) |
| Previously fixed bugs verified | 31 (`VERIFIED_FIXED`) |
| Previously fixed bugs still open | 0 *(1 `PARTIALLY_FIXED`: `BUG-012`)* |
| Regressions discovered | 0 *(no previously working behavior broke)* |
| New bugs discovered | 10 (`R3-BUG-001`–`R3-BUG-010`) |
| Critical issues | 1 (`R3-BUG-004`) |
| High-priority issues | 6 (`R3-BUG-001`, `R3-BUG-002`, `R3-BUG-003`, `R3-BUG-005`, `R3-BUG-006`, `R3-BUG-007`) |
| Medium-priority issues | 3 (`R3-BUG-008`, `R3-BUG-009`, plus `BUG-012` partial gap) |
| Low-priority issues | 1 (`R3-BUG-010`) |
| Functional tests passed | 48 *(R1 `qa_master` 42 + `part2b`/`2c` functional flows 6; excludes failing searches/reports below)* |
| Functional tests failed | 5 (`HUNT-MKT-SRCH`, `HUNT-MKT-REP`, `HUNT-PAY-OV`, `PartialPaySync`, `HIER_CRUD delBld/delUnit`) |
| Security tests passed | 28 |
| Security tests failed | 6 (`R3-BUG-003` upload, `R3-BUG-004` receipt, `R3-BUG-005` mod KYC, `R3-BUG-006` forum IDOR, `R3-BUG-007` vendor IDOR, `BUG-012` `admin_get_stats`/`admin_get_society`) |
| API tests passed | 85 / 86 endpoint sweep + module probes clean |
| API tests failed | 5 (`marketplace_get_listings?search=`, `marketplace_action report`, `resident_submit_ad` MIME, `resident_payments` overpay, `admin_get_stats`/`society` RBAC) |
| Database tests passed | 8 / 9 integrity invariants clean (`0` orphans, `0` negative/overpaid balances) |
| Database tests failed | 1 (`payment_receipt_mismatch: 1` triggered by `R3-BUG-004`; plus `EXPLAIN` filesort on `sms_invoices`) |
| Blocked tests | 3 (live Android APK execution on physical/AVD device, live SMTP/FCM/WhatsApp external delivery, real payment gateway webhook) |

*(Note: Count breakdown of new Round 3 bugs (`R3-BUG-001`–`R3-BUG-010`) = **1 Critical**, **6 High**, **2 Medium**, **1 Low** (`10` new bugs total) + **1** `PARTIALLY_FIXED` carryover (`BUG-012`). Corrected exact row: High-priority new issues = `6`.)*

---

## 2. Executive Assessment & Key Findings

- **Overall QA Assessment:** **CONDITIONAL HOLD (Remediate `R3-BUG-001`–`R3-BUG-007` before production rollout).**  
  The prior remediation phase successfully closed **31 of 32** previously tracked vulnerabilities (`BUG-001`–`BUG-011`, `BUG-013`–`BUG-021`, `R2-BUG-001`–`R2-BUG-011`) and improved SSR response latency from `1.5s–3.9s` down to `9ms–32ms`. However, deeper Round 3 auditing across un-probed parameters, upload paths, forum/accounting endpoints, and legacy routes uncovered **10 new bugs** (`1` Critical, `6` High, `2` Medium, `1` Low) plus **1 incomplete RBAC remediation** (`BUG-012`).
- **Critical Financial Finding (`R3-BUG-004`):** `api/resident_payments.php` caps `sms_invoices.paid_amount` at invoice total while writing the full untrusted `$amount` (`50000.00` on a `500.00` bill) into `sms_payments`, issuing a fraudulent ₹50,000 PDF receipt.
- **High Security / Isolation Findings:**
  - `api/resident_submit_ad.php` writes arbitrary non-image HTML/script bytes to `uploads/ads/` when `@getimagesizefromstring()` returns `false` (`R3-BUG-003`).
  - `api/community_discussions.php` permits cross-society post reporting, cross-society `restrict_user` bans, and silent-`200` cross-society moderation (`R3-BUG-006`).
  - `api/admin_accounting.php` allows linking another society's `vendor_id` in expenses and vendor payments (`R3-BUG-007`).
  - `api/admin_moderation_center.php` returns silent `HTTP 200` and writes false audit logs on cross-society IDs (`R3-BUG-005`).
  - Legacy `api/admin_get_stats.php` and `api/admin_get_society.php` still use `requireApiAuth([1, 2])` (`BUG-012` partial fix).
- **High Functional Bugs:** Marketplace search `?search=...` returns HTTP 500 due to duplicate PDO `:search` binding (`R3-BUG-001`), and marketplace `action=report` returns HTTP 500 due to `reported_by` vs `reporter_id` + missing `society_id` (`R3-BUG-002`).
- **UI & Mobile Responsive Findings (`r3_chromium_ui2.py`):** Zero horizontal overflow across all 8 viewports (`360px`–`1920px`) on tested resident, guard, admin, platform, and public pages; **1 broken `<img>`** (`#lightbox-img` with `src=""`) detected across Guard & Resident pages (`R3-BUG-009`).
- **Performance Findings:** Authenticated SSR & heavy multi-society API responses run in `9.0ms–31.5ms` (`EXPLAIN` shows `idx_visitors_gate_entry` active; `sms_invoices` missing `(society_id, due_date)` composite index causes filesort over `113` rows).

---

## 3. Recommended Remediation Priority Order
1. **Immediate (P0):** Fix `R3-BUG-004` (`resident_payments.php` overpayment cap/reject) and clean test receipt row.
2. **High Security & Multi-Tenant (P1):** Fix `R3-BUG-003` (`resident_submit_ad.php` fail-closed image validation), `R3-BUG-005` (`admin_moderation_center.php` `rowCount()`/`404` checks), `R3-BUG-006` (`community_discussions.php` tenancy & `404` checks), `R3-BUG-007` (`admin_accounting.php` `vendor_id` tenancy check + `admin_manage_services`/`staff` `rowCount()` parity), and finish `BUG-012` on `admin_get_stats.php` & `admin_get_society.php`.
3. **High Functional (P1/P2):** Fix `R3-BUG-001` (`marketplace_get_listings.php` `:search1`/`:search2`) and `R3-BUG-002` (`marketplace_action.php` `society_id` + `reporter_id`).
4. **Medium/Low UI & Perf (P2/P3):** Fix `R3-BUG-008` (sync `/admin/financials` legacy KPI with `paid_amount`), `R3-BUG-009` (`#lightbox-img` omit empty `src=""` until opened, add `/favicon.ico`), and `R3-BUG-010` (clamp `page` in `directory.php` + add `(society_id, due_date)` index on `sms_invoices`).
