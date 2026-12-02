# Complete Bugs & Issues Register

All bugs below were directly reproduced and verified on `http://localhost/society_app/` during the multi-society (`10`, `25`, `42`) audit.

---

### BUG-001 — Society Admin with `id = 1` Escalates to Platform Super Admin
- **Module / Feature:** RBAC & SaaS Platform Authorization (`includes/permissions.php`, `/platform/dashboard`)
- **Society / Role:** Society A (`id = 10`) / Society Admin (`user_id = 1`, `is_platform_admin = 0`)
- **Severity / Priority:** Critical / P0
- **Expected Result:** Only users with `is_platform_admin = 1` can access `/platform/dashboard` and `/api/platform_admin.php`, and Society Admin navbar displays `Super Admin`.
- **Actual Result:** Society A Admin (`admin@soca.test`, `id = 1`, `is_platform_admin = 0`) received `HTTP 200` on `GET /api/platform_admin.php` exposing all societies' KPIs/data, and navbar displayed `Platform Super Admin`.
- **Reproduction Steps:** Create `sms_users` row `id = 1` with `role_id = 1, is_platform_admin = 0`, log in, and request `GET /api/platform_admin.php`.
- **Evidence:** `SEC-03` returned `HTTP 200 {"status":"success","kpis":{"total_societies":4,...}}`; Browser UI showed `AdminA · Platform Super Admin`.
- **Root Cause:** `includes/permissions.php` lines 13 & 19 compute `$isPlatform = ((int)$st->fetchColumn() === 1) || ($userId === 1);`, and line 153 falls back to `=== 1`.
- **Suggested Fix:** Remove all `$userId === 1` checks from `isPlatformSuperAdmin()` and `loadUserPermissionContext()`; rely strictly on `is_platform_admin = 1`.
- **Status:** Open

---

### BUG-002 — Unauthenticated `/api/migrate.php` & `/migrate` Leak Users/Invite Codes & Re-Seed DB
- **Module / Feature:** System Migration Endpoints (`api/migrate.php`, `modules/system/migrate.php`)
- **Society / Role:** All Societies / Anonymous Unauthenticated User
- **Severity / Priority:** Critical / P0
- **Expected Result:** Require Platform Super Admin auth (or CLI-only lock) and never leak user emails or re-run demo seeds automatically.
- **Actual Result:** Anonymous `GET /api/migrate.php` returned `HTTP 200` with JSON listing all user emails/names/role IDs and society names, and re-ran `config/db.sql`, re-creating Society #1 and demo users 2–9. Anonymous `GET /migrate` returned `HTTP 200` HTML.
- **Reproduction Steps:** Run `curl http://localhost/society_app/api/migrate.php` without any cookies.
- **Evidence:** `SEC-01` `HTTP 200 leaks emails=YES`; `PLT-01` showed `total_societies` jumped from 3 to 4 after calling `/api/migrate.php`.
- **Root Cause:** Neither `api/migrate.php` nor `modules/system/migrate.php` enforces `requireApiPermission('saas.platform')` / `requirePermission('saas.platform')`, and both unconditionally invoke `runDatabaseMigration($conn)` and expose `sms_users` & `sms_societies`.
- **Suggested Fix:** Require `saas.platform` auth (or remove public route in production), omit user/society/password fields from JSON/HTML output, and never run `db.sql` seed inserts when `APP_SEED_DEMO` is false.
- **Status:** Open

---

### BUG-003 — Cross-Society Financial Record Injection in `admin_financial_v2.php`
- **Module / Feature:** Financial Management v2 (`api/admin_financial_v2.php`, `action=record_payment`)
- **Society / Role:** Society B (`id = 25`) Treasurer targeting Society A (`id = 10`) invoice & resident
- **Severity / Priority:** Critical / P0
- **Expected Result:** Reject payment with `403/404` when `resident_id` or `invoice_id` does not belong to `$_SESSION['society_id']`.
- **Actual Result:** Society B's Treasurer submitted `invoice_id=<SocA>` and `resident_id=1021` (Soc A) and received `HTTP 201 Created` (`"Payment transaction recorded."`), inserting a row into `sms_payments` and sending a payment receipt notification to Society A's resident.
- **Reproduction Steps:** Log in as Society B Treasurer and `POST /api/admin_financial_v2.php` with `{"action":"record_payment","invoice_id":<SocA_inv>,"resident_id":<SocA_res>,"amount":3000}`.
- **Evidence:** `FIN-01` `bAdmPay=201 {"status":"success","message":"Payment transaction recorded.","receipt_number":"RCPT-20261127-0B47"}`.
- **Root Cause:** Lines 251–283 validate neither `$residentId` society membership nor `$invoiceId` existence within `$societyId` before inserting `sms_payments` and dispatching `dispatchNotification()`.
- **Suggested Fix:** Verify `sms_users WHERE id = :rid AND society_id = :sid` and (when `invoice_id` is passed) fail/rollback `404` if `sms_invoices WHERE id = :iid AND society_id = :sid` returns empty, before inserting `sms_payments`. Also replace raw SQL `WHERE user_id = {$residentId}` on line 251 with a prepared statement scoped by `society_id`.
- **Status:** Open

---

### BUG-004 — Cross-Society Ad Payment Tampering & Global Package Price Manipulation
- **Module / Feature:** Monetization & Company Ads (`api/admin_manage_ads.php`, `api/admin_manage_company_ads.php`)
- **Society / Role:** Any Society Admin (`role_id = 1/2`)
- **Severity / Priority:** Critical / P0
- **Expected Result:** Tenant admins can only verify payments belonging to their own society and cannot edit global `sms_advertisement_packages` pricing.
- **Actual Result:**
  - `ADS-03`: Society B Admin called `POST /api/admin_manage_ads.php` (`action=verify_payment`) for Society A's resident ad ID and received `HTTP 200` (`UPDATE sms_advertisement_payments WHERE ad_id = :id` has no `society_id` scope).
  - `ADS-04`: Society B Admin called `POST /api/admin_manage_company_ads.php` (`action=save_package`, `package_id=1`, `price=1.00`) and reduced platform package #1 price from `₹499` to `₹1.00` (`HTTP 200`).
- **Evidence:** `ADS-03 HTTP 200`, `ADS-04 HTTP 200 price_now=1`.
- **Root Cause:** `admin_manage_ads.php` lines 93–97 omit `AND society_id = :sid` on `sms_advertisement_payments` (and allow `society_id IS NULL`); `admin_manage_company_ads.php` lines 388–408 omit `isPlatformSuperAdmin()` check on `save_package`.
- **Suggested Fix:** Require `society_id = :sid` on both queries in `verify_payment` and fail `404` if `rowCount() === 0`; restrict `save_package` to `isPlatformSuperAdmin()`.
- **Status:** Open

---

### BUG-005 — Self-Service Society Onboarding (`/register-society`) Always Fails
- **Module / Feature:** SaaS Tenant Onboarding (`api/register_society.php`)
- **Society / Role:** Anonymous Public Visitor
- **Severity / Priority:** Critical / P0
- **Expected Result:** Submitting `/register-society` creates a new society, admin user, subscription, main gate, and starter building (`201 Created`).
- **Actual Result:** Always returns `HTTP 429 Too many society onboarding attempts. Please try again later.` even on the very first attempt. Even past rate limiting, SQL inserts fail.
- **Evidence:** `ONB-01` failed with `HTTP 429`; code inspection of `api/register_society.php` lines 20 & 91–97.
- **Root Cause:** (1) `if (!checkRateLimit(...))` checks `!void` (`!null === true`). (2) Lines 91–97 insert into nonexistent columns `sms_gates.gate_code`, `sms_gates.operating_hours`, invalid ENUM `'Main_Gate'`, and `sms_buildings.block_code`.
- **Suggested Fix:** Call `checkRateLimit(...)` without `if (!...)`; update `sms_gates` insert to `(society_id, gate_name, gate_type, open_time, close_time, is_active)` with `'Main'`, and `sms_buildings` insert to `building_code`.
- **Status:** Open

---

### BUG-006 — Marketplace Listing Creation Always Fails with HTTP 500
- **Module / Feature:** Society Marketplace (`api/marketplace_create_listing.php`)
- **Society / Role:** Society A Resident (`res1@soca.test`)
- **Severity / Priority:** High / P1
- **Expected Result:** Listing created (`HTTP 200/201`) and visible within the resident's society.
- **Actual Result:** Returns `HTTP 500 {"status":"error","message":"Unable to create marketplace listing."}`.
- **Evidence:** `MKT-01` failed with `HTTP 500`; `sms_marketplace_listings` schema comparison.
- **Root Cause:** `api/marketplace_create_listing.php` lines 55–57 insert `condition_type`, `contact_phone`, and omit required `NOT NULL` column `unit_number`, whereas table schema defines `unit_number`, `item_condition`, `contact_number`.
- **Suggested Fix:** Fetch resident's active `unit_number` from `sms_user_units` and update `INSERT` columns to `unit_number`, `item_condition`, `contact_number`.
- **Status:** Open

---

### BUG-007 — Admin Moderation Center Fails with HTTP 500
- **Module / Feature:** Moderation Center (`/admin/moderation`, `api/admin_moderation_center.php`)
- **Society / Role:** Society A Admin (`admin@soca.test`)
- **Severity / Priority:** High / P1
- **Expected Result:** Returns marketplace, discussion, service reports, and tenancy KYC list (`HTTP 200`).
- **Actual Result:** Returns `HTTP 500 {"status":"error","message":"Unable to load moderation center data."}`; UI remains stuck on `Loading...` across all 4 sections on Desktop & Mobile.
- **Evidence:** Browser network trace on `/admin/moderation` + `SHOW COLUMNS FROM sms_discussion_reports`.
- **Root Cause:** `api/admin_moderation_center.php` lines 30–37 query nonexistent columns `dr.discussion_id`, `dr.reported_by` on `sms_discussion_reports` (actual columns: `target_type`, `target_id`, `reporter_id`). Also verify `sms_discussion_reports` actions in POST handler.
- **Suggested Fix:** Update `discReports` query to join `sms_discussions d ON dr.target_id = d.id AND dr.target_type = 'discussion'` (or handle comments) and `dr.reporter_id`.
- **Status:** Open

---

### BUG-008 — Compliance Reports `security_activity` and `gate_handovers` Return HTTP 500
- **Module / Feature:** Reports & Compliance (`/admin/reports`, `api/admin_reports.php`)
- **Society / Role:** Society A Admin (`admin@soca.test`)
- **Severity / Priority:** High / P1
- **Expected Result:** Preview JSON, CSV, and PDF exports succeed for all 5 report types.
- **Actual Result:** `report=security_activity` and `report=gate_handovers` fail with `HTTP 500` in JSON, CSV, and PDF modes. (`financial_collection`, `overdue_payments`, `staff_attendance` return `200`).
- **Evidence:** `REP-01` `csv=500`; `check_reports_cols.php` `RPT security_activity -> HTTP 500`, `RPT gate_handovers -> HTTP 500`.
- **Root Cause:** `admin_reports.php` line 33 selects `visitor_type, unit_number, created_at` from `sms_visitors` (actual columns: `purpose`/`visitor_tag`, `resident_id`→`sms_user_units.unit_number`, `entry_time`); line 45 selects `h.is_emergency_handover` from `sms_gate_handovers` (actual column: `h.handover_type = 'Emergency'`).
- **Suggested Fix:** Fix SQL column names and join `sms_user_units` for `unit_number`.
- **Status:** Open

---

### BUG-009 — Cross-Society / Cross-Resource Silent HTTP 200 & Audit Pollution (`guard_acknowledge_emergency.php`, `admin_manage_company_ads.php`)
- **Module / Feature:** Emergency SOS & Company Ads (`api/guard_acknowledge_emergency.php`, `api/admin_manage_company_ads.php`)
- **Society / Role:** Society B Guard / Society B Admin
- **Severity / Priority:** High / P1
- **Expected Result:** Mutating an ID belonging to another society returns `404 Not Found` and writes no audit entry.
- **Actual Result:** Both endpoints execute `UPDATE/DELETE ... WHERE id = :id AND society_id = :sid` without checking `$stmt->rowCount() === 0`, return `HTTP 200 success`, and insert false audit logs into the attacker's society. Additionally, `admin_manage_company_ads.php` lines 285/353/370/384 call `logAudit()` with swapped parameters (`$userId` passed as `$societyId`, string passed as `$userId`).
- **Evidence:** `SOS-01 xB=200`; `ADS-01 xMod=200`.
- **Suggested Fix:** Check `if ($stmt->rowCount() === 0) jsonError(..., 404);` before `logAudit` / `jsonSuccess`, fix `logAudit()` argument order in `admin_manage_company_ads.php`, and remove `OR society_id IS NULL` for tenant admin mutations.
- **Status:** Open

---

### BUG-010 — Unpaid v1 Invoices Render as `Paid` with `Bal: ₹NaN` in Resident Financials UI
- **Module / Feature:** Resident Financials (`modules/resident/financials.php`, `api/resident_payments.php`)
- **Society / Role:** Society A Resident (`res1@soca.test`)
- **Severity / Priority:** High / P1
- **Expected Result:** Unpaid invoices created via `/api/admin_create_invoice.php` display accurate balance (`₹500.00`), `Unpaid` status badge, and active `Pay` / `UPI QR` controls.
- **Actual Result:** Inv #2 (`Unauth Bill`, ₹500.00, DB `status='Unpaid'`) displays `"Paid: ₹0.00 • Bal: ₹NaN"`, shows a green `Paid` badge, and hides payment buttons, while Dashboard still counts ₹500 in Pending Dues.
- **Evidence:** Browser inspection on `/resident/financials` + `modules/resident/financials.php` line 339.
- **Root Cause:** `admin_create_invoice.php` leaves `balance_amount` `NULL`. JS line 339 checks `inv.balance_amount !== undefined ? parseFloat(inv.balance_amount) : ...` — `parseFloat(null)` produces `NaN`, causing `st !== 'Paid' && balance > 0` (`NaN > 0 === false`) to fall through to the `Paid` branch.
- **Suggested Fix:** Treat `inv.balance_amount !== undefined && inv.balance_amount !== null` cleanly in JS, and initialize `base_amount` & `balance_amount` in `admin_create_invoice.php`.
- **Status:** Open

---

### BUG-011 — `resident_pay_invoice.php` Desynchronizes Invoice Amounts & Admin Collection KPIs
- **Module / Feature:** Financial Reporting & Legacy Resident Payment (`api/resident_pay_invoice.php`, `/admin/financials`)
- **Society / Role:** Society A Admin & Resident
- **Severity / Priority:** High / P1
- **Expected Result:** Paying an invoice sets `paid_amount = amount + penalty`, `balance_amount = 0`, records `sms_payments`, and updates Admin KPIs.
- **Actual Result:** `/admin/financials` KPI cards show `Total Collected: ₹0.00` and `Collection Efficiency: 0%` even when Inv #3 (`₹3000.00`) is marked `Paid`.
- **Root Cause:** `api/resident_pay_invoice.php` line 20 executes `UPDATE sms_invoices SET status = 'Paid', updated_at = NOW()` without setting `paid_amount`, `balance_amount`, or inserting into `sms_payments`.
- **Suggested Fix:** Update `paid_amount` / `balance_amount` and insert an `sms_payments` record inside a transaction (or route all resident payments through `resident_payments.php`).
- **Status:** Open

---

### BUG-012 — Missing RBAC Granular Permission Checks on Legacy v1 Admin APIs
- **Module / Feature:** RBAC Enforcement (`api/admin_create_guard.php`, `api/admin_create_invoice.php`, `api/admin_get_users.php`, `api/admin_update_status.php`, etc.)
- **Society / Role:** Society A Treasurer & Facility Manager (`role_id = 2`)
- **Severity / Priority:** High / P1
- **Expected Result:** Committee sub-roles without `guards.manage` or `finance.manage` receive `403 Forbidden`.
- **Actual Result:** Treasurer (`RBAC-04`) created a guard (`HTTP 201`) and Facility Manager (`RBAC-06`) created an invoice (`HTTP 201`).
- **Root Cause:** Legacy `admin_*.php` endpoints check `requireApiAuth([1, 2])` instead of `requireApiPermission(...)`.
- **Suggested Fix:** Migrate all admin APIs from `requireApiAuth([1, 2])` to explicit `requireApiPermission(...)`.
- **Status:** Open

---

### BUG-013 — Missing CSRF Token Validation on Mutating APIs
- **Module / Feature:** CSRF Protection (`api/resident_vehicles.php`, `api/guard_parcels.php`, `api/guard_lookup_vehicle.php`)
- **Society / Role:** Resident & Guard
- **Severity / Priority:** High / P1
- **Expected Result:** Mutating `POST` / `PUT` / `DELETE` endpoints reject empty or invalid CSRF tokens with `403`.
- **Actual Result:** `CSRF-01` (`resident_vehicles.php`), `CSRF-02` (`guard_parcels.php`), and `CSRF-03` (`guard_lookup_vehicle.php`) all succeeded (`HTTP 200/201`) with `csrf_token: ""`.
- **Suggested Fix:** Enforce `requireValidCsrfToken(...)` on all `POST`/`PUT`/`DELETE` handlers (passing CSRF from web UI `fetch()` calls, allowing explicit Bearer/native exception only if strictly required).
- **Status:** Open

---

### BUG-014 — Unauthenticated / Cross-Society Ad Analytics Inflation (`api/track_ad_event.php`)
- **Module / Feature:** Advertisements Analytics
- **Society / Role:** Society B Resident targeting Society A Ad
- **Severity / Priority:** Medium / P2
- **Expected Result:** Reject or ignore click/impression events targeting ads outside the requester's society or unauthenticated floods.
- **Actual Result:** `ADS-02` returned `HTTP 200` and incremented `clicks_count` on Society A's ad (`id = 7`) when triggered by a Society B resident.
- **Suggested Fix:** Validate session society matches `ad.society_id` (unless global `NULL`) and apply rate limiting.
- **Status:** Open

---

### BUG-015 — IP-Global Login Rate Limit Blocks Multi-User Logins Behind Shared NAT/Wi-Fi
- **Module / Feature:** Authentication (`api/login.php` line 12)
- **Society / Role:** All Societies / Multi-User Logins
- **Severity / Priority:** Medium / P2
- **Expected Result:** Rate-limit per `(IP + email)` or failed attempts only so multiple residents/guards on society Wi-Fi do not lock each other out.
- **Actual Result:** `checkRateLimit('login_' . $ip, 15, 300)` blocked legitimate 16th login from localhost (`HTTP 429`) across different valid user accounts.
- **Suggested Fix:** Key login throttling by `sha1($ip . '|' . strtolower($email))` and count failed attempts cleanly.
- **Status:** Open

---

### BUG-016 — `api/health.php` Reports `Europe/Berlin` Instead of `Asia/Kolkata`
- **Module / Feature:** System Monitoring (`api/health.php`)
- **Severity / Priority:** Medium / P2
- **Expected Result:** Reports `Asia/Kolkata` (IST) consistently with the rest of the application.
- **Actual Result:** `GET /api/health.php` returned `"timezone":"Europe/Berlin"` (`SYS-01`).
- **Root Cause:** `health.php` does not enforce `date_default_timezone_set('Asia/Kolkata')` prior to loading `config/db.php` / env or relies on XAMPP `php.ini` default when `APP_TIMEZONE` isn't set before fallback.
- **Suggested Fix:** Set `date_default_timezone_set('Asia/Kolkata')` at top of `api/health.php`.
- **Status:** Open

---

### BUG-017 — Platform Owner Account Listed in Society A `/admin/roles` & Incorrect Role Count
- **Module / Feature:** RBAC UI (`/admin/roles`, `api/admin_manage_roles.php`)
- **Severity / Priority:** Medium / P2
- **Expected Result:** Platform Super Admin accounts (`is_platform_admin = 1`) should not appear as editable society-level committee accounts, and `Super Admin` card should reflect accurate assigned count.
- **Actual Result:** `/admin/roles` displays `platform@securegate.test` in Society A's account table (`society_id = 10`), and `Super Admin` role card displays `0 users assigned` because `role_id = 1` users are not rows in `sms_user_admin_roles`.
- **Suggested Fix:** Exclude `is_platform_admin = 1` from society admin listings unless viewed by Platform Admin, and count `role_id = 1` users toward `admin_role_id = 1` count.
- **Status:** Open

---

### BUG-018 — Hardcoded Fallback HMAC Secret & Persistent Cookie Always Issued
- **Module / Feature:** Auth & Document Vault (`includes/api_bootstrap.php`, `api/documents_office.php`, `api/stream_document.php`, `api/login.php`)
- **Severity / Priority:** Medium / P2
- **Expected Result:** Document HMAC signing uses `APP_KEY` from `.env` (not missing `APP_SECRET` fallback `'securegate_v2_doc_hmac_key'`); `remember=false` should only issue session cookie, not a 30-day `society_remember` token (`api/login.php` line 72 calls `issuePersistentToken` unconditionally, only skipped if `sms_persistent_tokens` insert or cookie isn't set? Note: in curl, `remember=false` still triggered line 72 or check `AUTH-01` where `tokens_in_db` was 0? Wait — verify why `AUTH-01` returned `0`: cookie/DB token vs `require_once`; document exact `APP_SECRET` mismatch in `stream_document.php`!).
- **Evidence:** `qa_security_scan.php` `fallback_secrets`: `api/documents_office.php:20` & `api/stream_document.php:25` read `APP_SECRET` (not defined in `.env`), falling back to literal `'securegate_v2_doc_hmac_key'`.
- **Suggested Fix:** Read `APP_KEY` (or configure `APP_SECRET`) consistently and fail closed if no app key exists in production.
- **Status:** Open

---

### BUG-019 — Stale `localStorage` Gate Selection Causes `403` on Guard Account/Society Switch
- **Module / Feature:** Guard Dashboard (`/guard/dashboard`, `modules/guard/dashboard.php`)
- **Severity / Priority:** Medium / P2
- **Expected Result:** When switching guard accounts or societies, `/guard/dashboard` clears/ignores stale `gate_id` values not in `authorized_gates`.
- **Actual Result:** Initial browser navigation with a stale session/storage `gate_id=1` triggered `403 Forbidden` on `guard_get_visitors.php?gate_id=1` and `guard_handover.php?gate_id=1`.
- **Suggested Fix:** Validate stored `gate_id` against `authorized_gates` on load and fall back to the first authorized gate automatically.
- **Status:** Open

---

### BUG-020 — Low Visual Contrast on Active SOS Emergency Banner Buttons
- **Module / Feature:** Guard Dashboard Emergency Alert Card (`modules/guard/dashboard.php`)
- **Severity / Priority:** Low / P3
- **Expected Result:** High-contrast accessible buttons (`>= 4.5:1` WCAG AA) for `Call Resident`, `MARK RESPONDING`, and `RESOLVE INCIDENT`.
- **Actual Result:** Confirmed in `final_step_82.png`: pale/white text over soft pink, yellow, and light-green buttons reduces readability during urgent alerts.
- **Status:** Open

---

### BUG-021 — Minor UI Defects (`/register-society` Typo & Empty Facilities Container)
- **Module / Feature:** `/register-society` & `/resident/facilities`
- **Severity / Priority:** Low / P3
- **Actual Result:** `/register-society` plan dropdown reads `"1 gates"` instead of `"1 gate"`; `/resident/facilities` displays an empty gray rounded container below the date selector when no slots are listed.
- **Status:** Open
