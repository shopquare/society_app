# API Remediation Report

| Endpoint | Bug ID(s) | Change Summary | Status Codes Before -> After |
|---|---|---|---|
| `api/migrate.php` | `BUG-002` | Enforced `requireApiPermission('saas.platform')`; removed user email, society code & demo password dump | `200` (anon) -> `401` (anon) / `403` (non-platform) |
| `api/register_society.php` | `BUG-005` | Removed invalid `!checkRateLimit()` negation; fixed `sms_gates` and `sms_buildings` SQL columns | `429` always -> `201 Created` (`409` on duplicate) |
| `api/login.php` | `BUG-015`, `BUG-018` | Changed rate limiter key to `sha1($ip . '|' . $email)`; issued persistent token only if `remember=true` | IP lockout / unwanted token -> account-scoped & clean session |
| `api/logout.php` | `BUG-018` | Added `config/db.php` import so `logoutUser()` revokes `sms_persistent_tokens` row in DB | Left token in DB -> Token deleted on logout |
| `api/health.php` | `BUG-016` | Configured `Asia/Kolkata` timezone before reporting environment health | `Europe/Berlin` -> `Asia/Kolkata` |
| `api/admin_financial_v2.php` | `BUG-003`, `R2-BUG-001` | Tenant check on `resident_id`; `FOR UPDATE` before payment insert; `409` on Paid & `400` on overpayment; parameterized PDF exports | `201` cross-society / double collect -> `404` / `409` (`wins=1`) |
| `api/resident_pay_invoice.php` | `BUG-011` | Transactional `FOR UPDATE`, creates `sms_payments` row, updates `paid_amount` & `balance_amount = 0.00` | `200` desynced -> `200` synced + receipt (`409` dup) |
| `api/admin_create_invoice.php` | `BUG-010`, `BUG-012` | Enforced `finance.manage`; initialized `unit_number`, `base_amount`, `balance_amount` | `201` by non-finance & `NULL` balance -> `403` / initialized `balance_amount` |
| `api/admin_manage_ads.php` | `BUG-004`, `BUG-012` | Enforced `ads.manage`; scoped `verify_payment` to `society_id` across both tables | `200` cross-society -> `404` (`403` unauthorized) |
| `api/admin_manage_company_ads.php` | `BUG-004`, `BUG-009`, `BUG-012` | Enforced `ads.manage` + `requireApiAuth([1,2])`; restricted `save_package` to Platform Admin; fixed `logAudit()` args & removed tenant `IS NULL` access + added `404` checks | `200` / swapped logs -> `403` / `404` / proper audit |
| `api/track_ad_event.php` | `BUG-014` | Rate limit, active-ad check, and cross-society session block | `200` cross-society -> `403` / `429` |
| `api/admin_create_notice.php` & `api/get_notices.php` | `R2-BUG-002` | Validated `target_building_id` ownership; filtered `get_notices.php` & targeted notification recipients by building | `201` cross-soc & leaked across towers -> `404` / strict tower filter |
| `api/admin_manage_buildings.php` | `R2-BUG-003`, `R2-BUG-004`, `R2-BUG-008` | Duplicate code/unit -> `409`; missing cross-society ID -> `404`; inactive building or floor > `total_floors` -> `400` | `200`/`500` -> `404`/`409`/`400` |
| `api/resident_get_pending_visitors.php`, `api/resident_handle_visitor_approval.php`, `api/update_visitor_status.php` | `R2-BUG-005`, `R2-BUG-007` | Co-resident flat occupant authorization + `FOR UPDATE` + `409` on conflicting concurrent decisions | `404` co-resident & `200/200` race -> `200` co-resident & `[200, 409]` |
| `api/resident_save_delivery_preapproval.php`, `api/resident_trigger_emergency.php` | `R2-BUG-006` | Removed `'101'` unit fallback; unassigned preapproval rejected `400`, SOS uses `'Unassigned'` | Stored fake `'101'` -> `400` / `'Unassigned'` |
| `api/marketplace_create_listing.php` | `BUG-006` | Resolved `unit_number`; matched schema `item_condition` & `contact_number` | `500` -> `200` (`listing_id` returned) |
| `api/admin_moderation_center.php` | `BUG-007` | Fixed `sms_discussion_reports` joins/columns (`target_id`, `target_type`, `reporter_id`) | `500` -> `200` |
| `api/admin_reports.php` | `BUG-008` | Fixed `security_activity` and `gate_handovers` column names & joins | `500` -> `200` (JSON/CSV/PDF) |
| `api/guard_acknowledge_emergency.php` | `BUG-009` | Added `404` when `rowCount() === 0` and alert absent in caller society | `200` cross-soc -> `404` |
| `api/resident_vehicles.php`, `api/guard_parcels.php`, `api/guard_lookup_vehicle.php` | `BUG-013` | Enforced `requireValidCsrfToken()` on all state-mutating requests | `200/201` without CSRF -> `403` |
| `api/admin_manage_roles.php` | `BUG-017` | Excluded `is_platform_admin=1` from non-platform admin tables; fixed `super_admin` count | Leaked platform email & `0 users` -> Hidden & accurate count |
| `api/resident_directory.php` | `R2-BUG-010` | Batched family lookup + returned `total`, `per_page`, `total_pages`, `has_more` | Omitted totals & N+1 -> Paginated + 1 batched query |
| Legacy `api/admin_*.php` (`create_guard`, `get_guards`, `get_invoices`, `get_pending`, `update_status`, `get_users`, `get_complaints`, `update_complaint`, `get_audit_logs`, `reset_invite`, `update_society`) | `BUG-012` | Replaced coarse `requireApiAuth([1, 2])` with granular `requireApiPermission(...)` | `200/201` by wrong committee role -> `403 Forbidden` |
| `api/documents_office.php`, `api/stream_document.php` | `BUG-018` | Switched from hardcoded `'securegate_v2_doc_hmac_key'` fallback to `getDocumentHmacSecret()` using `APP_KEY` | Hardcoded secret -> Env `APP_KEY` backed |
| `api/register.php` | `R2-BUG-011` | Validates unit against `sms_units` when society has configured flats | Any arbitrary unit -> `400` if society uses flat registry |
