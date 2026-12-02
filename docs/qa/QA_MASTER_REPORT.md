# SecureGate — Master QA Audit Report (Multi-Society & Multi-User)

**Audit Date:** 2026-11-27  
**Target Environment:** Localhost (`http://localhost/society_app/`) — Windows + XAMPP + PHP `8.2.12` + MySQL/MariaDB (`securegate_v2`, 82 tables)  
**Test Mode:** Strict read-only code/schema audit (no application source code modified during audit)

---

## 1. Executive Summary

A full end-to-end functional, multi-tenant isolation, RBAC permission, API security, database integrity, and responsive UI audit was executed against SecureGate across **3 non-sequential test societies** (`Society A = 10` Sunshine Residency, `Society B = 25` Green Valley Apartments, `Society C = 42` Royal Heights) and **40 multi-role user accounts** (Platform Super Admin, Society Admins, Chairman, Secretary, Treasurer, Security Manager, Facility Manager, Security Guards, and Residents).

### Overall Metrics
| Metric | Count | Notes |
|---|---:|---|
| Application Modules / Portals Audited | 17 | Auth/Onboarding, Platform SaaS, Admin Core, RBAC, Buildings/Units, Gates/Handover/Incidents, Visitors/Guest Passes, SOS, Notices/Broadcast, Complaints/Suggestions, Polls/Events, Lost & Found/Discussions, Facilities, Financials/Accounting, Marketplace/Services, Ads/Monetization, Documents/Directory |
| Total PHP API Files Inventoried | 86 | Audited static & HTTP surface across `api/*.php` |
| Total Web Routes Audited | 35 | Verified across Admin, Committee, Resident, Guard, Platform, and Public routes |
| Automated Multi-Society API + Isolation + DB Checks Executed | 52 | Combining HTTP E2E runs (`qa_master_3soc.php` & `qa_extra_endpoints2.php` + report matrix) |
| **Passed** | **31** | Verified working end-to-end with society isolation |
| **Failed (Bugs & Vulnerabilities)** | **21** | Confirmed defects across Security, Cross-Tenant IDOR, RBAC, Broken HTTP 500 endpoints, Onboarding, Finance UI, and UX |
| **Blocked / External Integration Dependencies** | **6** | Real Web Push VAPID delivery, SMTP Email, WhatsApp/SMS Cloud gateways, Live UPI Gateway webhook, Production InfinityFree parity, Live Android APK push against localhost |

---

## 2. Critical Risks Requiring Immediate Action (Before Production Use)

1. **BUG-001 (Critical / P0) — SaaS Platform Super Admin Escalation (`includes/permissions.php`):**  
   Any Society Admin assigned `user_id = 1` (even with `is_platform_admin = 0`) is forcibly granted `saas.platform` privileges (`|| ($userId === 1)`), allowing full cross-tenant read/write access to `/platform/dashboard` and `/api/platform_admin.php`.
2. **BUG-002 (Critical / P0) — Unauthenticated DB Dump & Demo Re-Seed Endpoint (`api/migrate.php`, `modules/system/migrate.php`):**  
   `/api/migrate.php` and `/migrate` require zero authentication, dump user emails, names, roles, and society registration invite codes (`society_code`), and invoke `runDatabaseMigration($conn)` (which executes `config/db.sql`, re-creating Society #1 and default demo accounts even when `APP_SEED_DEMO=false`).
3. **BUG-003 (Critical / P0) — Cross-Society Financial Record Injection (`api/admin_financial_v2.php` `action=record_payment`):**  
   Society B's Treasurer can record a payment referencing Society A's `invoice_id` and `resident_id`, inserting an orphan/cross-tenant row into `sms_payments`, triggering notifications to Society A's resident, and returning `HTTP 201 Created`.
4. **BUG-004 (Critical / P0) — Cross-Society Ad Payment Tampering & Global Pricing Tampering (`api/admin_manage_ads.php`, `api/admin_manage_company_ads.php`):**  
   `admin_manage_ads.php` (`verify_payment`) updates `sms_advertisement_payments` by `ad_id` without a `society_id` predicate, and `admin_manage_company_ads.php` (`save_package`) allows any tenant admin (`role_id = 1/2`) to modify global `sms_advertisement_packages` pricing (`₹499` altered to `₹1` during test).
5. **BUG-005 (Critical / P0) — Society Onboarding Completely Broken (`api/register_society.php`):**  
   `POST /api/register_society.php` always fails with `HTTP 429` (`!checkRateLimit(...)` evaluates `!null === true`), and the downstream `INSERT` queries reference nonexistent columns (`sms_gates.gate_code`, `sms_gates.operating_hours`, `'Main_Gate'` enum, `sms_buildings.block_code`).

---

## 3. Broken Features & High-Severity Functional Summary

- **Marketplace Creation Crashes (`HTTP 500`):** `POST /api/marketplace_create_listing.php` fails with `HTTP 500` due to missing `unit_number` and mismatched column names (`condition_type`/`contact_phone` vs `item_condition`/`contact_number`).
- **Admin Moderation Center Crashes (`HTTP 500`):** `GET /api/admin_moderation_center.php` crashes on `/admin/moderation` because `sms_discussion_reports` uses `target_id` / `reporter_id`, not `discussion_id` / `reported_by`.
- **Admin Security & Handover Reports Crash (`HTTP 500`):** `GET /api/admin_reports.php?report=security_activity` and `report=gate_handovers` crash in JSON, CSV, and PDF modes due to nonexistent column queries (`visitor_type`, `unit_number`, `created_at` on `sms_visitors`; `is_emergency_handover` on `sms_gate_handovers`).
- **Financial Calculation & Unpaid Invoice Status Bugs:** `resident_pay_invoice.php` marks status `'Paid'` without updating `paid_amount` / `balance_amount` or inserting `sms_payments` (leaving Admin KPIs at `0% Collected`), and `/resident/financials` evaluates `parseFloat(null)` → `NaN` on v1 invoices so unpaid bills (`balance_amount = NULL`) render as `Paid` (`Bal: ₹NaN`) with no Pay button.
- **RBAC Bypass on v1 Admin Endpoints:** `admin_create_guard.php`, `admin_create_invoice.php`, `admin_get_users.php`, `admin_get_invoices.php`, `admin_update_status.php`, etc. check only `requireApiAuth([1, 2])`, allowing Treasurer/Facility Manager accounts to execute actions outside their granted permissions.
- **Missing CSRF Validation:** `resident_vehicles.php` (`POST`/`DELETE`), `guard_parcels.php` (`POST`/`PUT`), and `guard_lookup_vehicle.php` (`POST`) accept mutations without CSRF validation.

---

## 4. Document Index

- [FEATURE_TEST_CHECKLIST.md](FEATURE_TEST_CHECKLIST.md)
- [MULTI_SOCIETY_TEST_REPORT.md](MULTI_SOCIETY_TEST_REPORT.md)
- [ROLE_PERMISSION_MATRIX.md](ROLE_PERMISSION_MATRIX.md)
- [BUGS_AND_ISSUES.md](BUGS_AND_ISSUES.md)
- [API_TEST_REPORT.md](API_TEST_REPORT.md)
- [DATABASE_INTEGRITY_REPORT.md](DATABASE_INTEGRITY_REPORT.md)
- [SECURITY_TEST_REPORT.md](SECURITY_TEST_REPORT.md)
- [UI_RESPONSIVE_TEST_REPORT.md](UI_RESPONSIVE_TEST_REPORT.md)
- [BLOCKED_TESTS.md](BLOCKED_TESTS.md)
- [TEST_DATA_GUIDE.md](TEST_DATA_GUIDE.md)
- [REGRESSION_TEST_REPORT.md](REGRESSION_TEST_REPORT.md)
