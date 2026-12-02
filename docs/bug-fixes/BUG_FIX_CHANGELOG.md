# Bug Fix Changelog — SecureGate QA Remediation

All changes below were applied strictly to the local workspace cleanly (`53` modified files + `1` new test phase module) preserving existing API contracts and backward compatibility.

---

## Summary by Priority Layer

### Priority 0 — Critical Security, Isolation & Onboarding Blockers
- **`BUG-001` (`includes/permissions.php`)**: Removed `($userId === 1)` escalation fallback in `loadUserPermissionContext()` and `isPlatformSuperAdmin()`. Platform privileges now depend exclusively on `sms_users.is_platform_admin = 1`.
- **`BUG-002` (`api/migrate.php`, `modules/system/migrate.php`)**: Added `requireApiPermission('saas.platform')` and `requirePermission('saas.platform')` authorization gates; removed unauthenticated user email, password literal (`'password'`), and society invite-code dumps.
- **`BUG-003` & `R2-BUG-001` (`api/admin_financial_v2.php`)**: Verified target `resident_id` belongs to `$_SESSION['society_id']` before recording payments; replaced inline `$residentId` / `$societyId` string interpolation with prepared statements across `record_payment` and `income_expense_pdf`; acquired `SELECT ... FROM sms_invoices ... FOR UPDATE` **before** inserting `sms_payments`; rejected already-paid (`409 Conflict`) and over-balance payments (`400`, unless advance/refund).
- **`BUG-004` (`api/admin_manage_ads.php`, `api/admin_manage_company_ads.php`)**: Added `society_id` check on `sms_advertisements` before approving `sms_advertisement_payments` (scoped both tables with `AND society_id = :sid`); restricted `save_package` to `isPlatformSuperAdmin()` (`403`); removed `OR society_id IS NULL` for non-platform admins during ad edits/toggles/deletes.
- **`BUG-005` (`api/register_society.php`)**: Removed `!` negation on void `checkRateLimit(...)` call; aligned `sms_gates` (`gate_type='Main'`, `open_time`, `close_time`) and `sms_buildings` (`building_code`) inserts to actual table columns.

### Priority 1 — Multi-Society & Residential Hierarchy Integrity
- **`R2-BUG-002` (`api/admin_create_notice.php`, `api/get_notices.php`)**: Validated `target_building_id` against `sms_buildings WHERE id = :bid AND society_id = :sid` (`404`); scoped building-targeted notice pushes strictly to residents in that building; filtered `get_notices.php` (`role_id = 3`) by occupant's active `building_id`; verified notice tenancy on view `POST`.
- **`R2-BUG-003` & `R2-BUG-004` (`api/admin_manage_buildings.php`)**: Added `404` existence checks within `$societyId` for `save_building` / `save_unit` updates; enforced `is_active = 1` and `floor_number <= total_floors` on unit creation/updates (`400`).
- **`R2-BUG-005` & `R2-BUG-007` (`api/resident_get_pending_visitors.php`, `api/resident_handle_visitor_approval.php`, `api/update_visitor_status.php`)**: Expanded pending visitor visibility and approval authority to active co-occupants sharing `(society_id, unit_number)` in `sms_user_units`; wrapped decisions in transactions with `FOR UPDATE` row locks returning `409 Conflict` on conflicting concurrent decisions (`visitor_status !== $newStatus`).
- **`R2-BUG-006` (`api/resident_save_delivery_preapproval.php`, `api/resident_trigger_emergency.php`, `includes/auth_middleware.php`)**: Eliminated hardcoded `'101'` unit fallbacks; unassigned residents receive `400` on delivery preapproval, `'Unassigned'` on SOS alerts, and `null` session unit on persistent login.

### Priority 2 — Functional, API, RBAC, CSRF, Report & Health Fixes
- **`BUG-006` (`api/marketplace_create_listing.php`)**: Added `unit_number` lookup and aligned column names (`item_condition`, `contact_number`) while accepting both legacy and schema field names.
- **`BUG-007` (`api/admin_moderation_center.php`)**: Fixed `sms_discussion_reports` joins/columns (`target_id`, `target_type`, `reporter_id`).
- **`BUG-008` (`api/admin_reports.php`)**: Fixed `security_activity` (`v.visitor_tag`/`v.purpose`, joined `uu.unit_number`, `v.entry_time`) and `gate_handovers` (`h.handover_type = 'Emergency'`, `h.started_at`) SQL queries.
- **`BUG-009` (`api/guard_acknowledge_emergency.php`, `api/admin_manage_company_ads.php`)**: Returned `404` on zero affected rows when alert/ad doesn't belong to caller society; fixed `logAudit($conn, $societyId, $userId, ...)` argument ordering across all 4 company-ad audit calls.
- **`BUG-011` & `BUG-010` Backend (`api/resident_pay_invoice.php`, `api/admin_create_invoice.php`)**: Wrapped `resident_pay_invoice.php` in transaction inserting `sms_payments` and updating `paid_amount`/`balance_amount`; initialized `base_amount`, `balance_amount`, and `unit_number` in `admin_create_invoice.php`.
- **`BUG-012` (`api/admin_*.php`)**: Migrated legacy admin endpoints (`admin_create_guard`, `admin_get_guards`, `admin_create_invoice`, `admin_get_invoices`, `admin_get_pending`, `admin_update_status`, `admin_get_users`, `admin_get_complaints`, `admin_update_complaint`, `admin_manage_ads`, `admin_manage_company_ads`, `admin_get_audit_logs`, `admin_reset_invite`, `admin_update_society`) from coarse `requireApiAuth([1, 2])` to explicit `requireApiPermission(...)` / `hasAnyPermission(...)` enforcement.
- **`BUG-013` (`api/resident_vehicles.php`, `api/guard_parcels.php`, `api/guard_lookup_vehicle.php`)**: Added `requireValidCsrfToken(...)` validation on mutating `POST`, `PUT`, and `DELETE` requests.
- **`R2-BUG-008` (`api/admin_manage_buildings.php`, `modules/admin/buildings.php`)**: Returned `409 Conflict` cleanly on duplicate `building_code` / `unit_number` instead of SQL `500`.
- **`BUG-014` (`api/track_ad_event.php`)**: Added `checkRateLimit`, active-status requirement, and same-society validation (`403` on cross-society session).
- **`BUG-015` (`api/login.php`)**: Keyed login throttling by `sha1($ip . '|' . strtolower($email))` rather than global IP so shared Wi-Fi / multi-user logins are not locked out.
- **`BUG-016` (`api/health.php`)**: Loaded `config/env.php` and enforced `date_default_timezone_set('Asia/Kolkata')` (overridable via `APP_TIMEZONE`).

### Priority 3–5 — Auth Lifecycle, Performance, Schema Validation & UI/UX
- **`BUG-018` (`includes/api_bootstrap.php`, `api/documents_office.php`, `api/stream_document.php`, `api/login.php`, `api/logout.php`)**: Introduced `getDocumentHmacSecret()` preferring `APP_KEY` over `APP_SECRET` without hardcoded literal fallback; issued persistent remember tokens only when `remember=true`; included `config/db.php` in `api/logout.php` so `logoutUser()` deletes persistent tokens from DB.
- **`R2-BUG-009` (`includes/db_migrator.php`)**: Added `sms_schema_versions` marker + in-process flag so `ensureDatabaseMigrated()` exits in `<1ms` once schema is current.
- **`R2-BUG-011` (`api/register.php`)**: Validated self-registration flat against `sms_units` whenever the target society has registered flats.
- **`BUG-010` UI (`modules/resident/financials.php`)**: Fixed `null` vs `undefined` check on `inv.balance_amount` preventing `Bal: ₹NaN` & false `Paid` status.
- **`BUG-017` (`api/admin_manage_roles.php`)**: Filtered `is_platform_admin = 1` out of non-platform tenant admin lists and accurately counted `role_id = 1` users toward `super_admin` count.
- **`R2-BUG-010` (`api/resident_directory.php`, `modules/resident/directory.php`)**: Eliminated N+1 family query via single batched `IN (...)` lookup; added `total`, `per_page`, `total_pages`, `has_more` JSON fields and Prev/Next pagination controls.
- **`BUG-019` & `BUG-020` (`modules/guard/dashboard.php`)**: Replaced hardcoded fallback gate `'1'` with `'0'` (`All Authorized Gates`), validated selected gate against DOM options, cleared invalid stored gate keys, and darkened SOS banner action button contrast.
- **`BUG-021` & `R2-BUG-008` UI (`modules/auth/register_society.php`, `modules/resident/facilities.php`, `modules/admin/buildings.php`)**: Fixed `"1 gates"` pluralization, added explicit empty-amenities state, and added Building Edit/Deactivate, Unit Edit, and Tower/Floor filter controls to `/admin/buildings`.
