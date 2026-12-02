# Previous Bug Retest Report — Round 3 (All 32 Register Items)

Every item in `docs/bug-fixes/MASTER_BUG_REGISTER.md` was independently re-executed in Round 3.

| Original ID | Severity | Previous Fix Summary | Test Procedure & Actual Observed Result | Final Status |
|---|---|---|---|---|
| `BUG-001` | Critical | Removed `$userId === 1` platform fallback in `permissions.php` | Soc A Admin (`uid=1, is_platform_admin=0`) got `HTTP 403` on `/api/platform_admin.php`; navbar badge omitted `Platform Super Admin` | **VERIFIED_FIXED** |
| `BUG-002` | Critical | Locked `/api/migrate.php` & `/migrate` to `saas.platform`, removed leaks | Anon API `401`, Anon UI `302`, Soc A Admin API `403` | **VERIFIED_FIXED** |
| `BUG-003` | Critical | Scoped `record_payment` resident & invoice to `$societyId` | Soc B Admin targeting Soc A invoice/resident returned `HTTP 404` | **VERIFIED_FIXED** |
| `R2-BUG-001` | Critical | Locked `sms_invoices ... FOR UPDATE` before inserting `sms_payments` | Concurrent Admin + Treasurer ₹1000 pay on ₹1000 bill: `codes=[201, 409]`, `paid_amount=1000.00` | **VERIFIED_FIXED** |
| `BUG-004` | Critical | Scoped `verify_payment` to `society_id`; locked `save_package` to Platform | Cross verify_payment `404`, non-platform save_package `403` | **VERIFIED_FIXED** |
| `BUG-005` | Critical | Fixed `!checkRateLimit()` & `sms_gates`/`sms_buildings` columns | Anon `/api/register_society.php` returned `201 Created` (`society_id=44`) | **VERIFIED_FIXED** |
| `BUG-006` | High | Added `unit_number` lookup & `item_condition`/`contact_number` columns | `marketplace_create_listing.php` returned `HTTP 200` (`listing_id=2`) | **VERIFIED_FIXED** |
| `BUG-007` | High | Fixed `sms_discussion_reports` joins (`target_id`, `reporter_id`) | `GET /api/admin_moderation_center.php` `200`; Chrome UI loaded; `POST remove_post` `200` set status `'Removed'` | **VERIFIED_FIXED** |
| `BUG-008` | High | Fixed `security_activity` & `gate_handovers` report queries | `security_activity` `200`, `gate_handovers` `200` | **VERIFIED_FIXED** |
| `BUG-009` | High | Added `404` checks & fixed `logAudit()` parameter order | Soc B SOS ack on Soc A alert returned `404` | **VERIFIED_FIXED** |
| `BUG-010` | High | Null guard in `financials.php` JS + initialized `balance_amount` | `admin_create_invoice` set `balance_amount=600.00`; Chrome `/resident/financials` `hasNaN=false` | **VERIFIED_FIXED** |
| `BUG-011` | High | Transactional `resident_pay_invoice.php` inserts `sms_payments` | `resident_pay_invoice.php` returned `200`, `paid_amount=600.00`, `payRows=1` *(see new `R3-BUG-008` for v1 partial KPI)* | **VERIFIED_FIXED** |
| `BUG-012` | High | Migrated legacy admin APIs from `[1,2]` to `requireApiPermission()` | `RBAC-04` Treasurer `403`, `RBAC-06` Facility Mgr `403`, **BUT** `admin_get_stats.php` & `admin_get_society.php` still allow Facility Mgr `HTTP 200` | **PARTIALLY_FIXED** |
| `BUG-013` | High | Added CSRF checks on `resident_vehicles`, `guard_parcels`, `guard_lookup_vehicle` | Missing `csrf_token` rejected with `HTTP 403` on all 3 | **VERIFIED_FIXED** |
| `BUG-014` | Medium | Enforced active status, society match & rate limit in `track_ad_event.php` | Soc B Resident tracking Soc A ad returned `HTTP 403` | **VERIFIED_FIXED** |
| `BUG-015` | Medium | Scoped `login.php` rate limiter by `sha1($ip . '|' . strtolower($email))` | 16 rapid logins across 2 accounts never returned IP-global `429` | **VERIFIED_FIXED** |
| `BUG-016` | Medium | Set `Asia/Kolkata` timezone in `api/health.php` | `checks.environment.timezone === "Asia/Kolkata"` verified | **VERIFIED_FIXED** |
| `BUG-017` | Medium | Excluded `is_platform_admin=1` & counted `role_id=1` in `admin_manage_roles.php` | API & Chrome `/admin/roles`: `hasPlatform=false`, `Super Admin • 1 users assigned` | **VERIFIED_FIXED** |
| `BUG-018` | Medium | Used `APP_KEY` for docs + gated `issuePersistentToken` + fixed `logout.php` DB include | `remember=false` (`0` tokens), `remember=true` (`1` token), `logout` (`0` tokens) | **VERIFIED_FIXED** |
| `BUG-019` | Medium | Fixed guard default gate `'0'` fallback & dropdown validation | Chrome `/guard/dashboard` selected `101` (`Main Gate`), `0` 403 on steady state | **VERIFIED_FIXED** |
| `BUG-020` | Low | Upgraded SOS banner action buttons to high-contrast dark theme | Chrome DOM verified `bg-slate-950`, `bg-amber-300 text-slate-950`, `bg-emerald-800 text-white` | **VERIFIED_FIXED** |
| `BUG-021` | Low | Fixed `"1 gates"` copy & added facilities empty-state message | Chrome `/register-society` shows `1 gate`; `facilities.php` renders cleanly | **VERIFIED_FIXED** |
| `R2-BUG-002` | High | Validated `target_building_id` & filtered `get_notices.php` + pushes | Cross-soc target `404`; Tower B `tbSees=NO` | **VERIFIED_FIXED** |
| `R2-BUG-003` | High | Added `404` checks on `save_building` / `save_unit` updates | Editing Soc B building `2501` as Soc A returned `404` | **VERIFIED_FIXED** |
| `R2-BUG-004` | High | Enforced `is_active = 1` & `floor_number <= total_floors` | `floor=99` (`400`), inactive Tower C (`400`) | **VERIFIED_FIXED** |
| `R2-BUG-005` | High | Authorized shared-flat `sms_user_units` co-occupants for visitors | `5102` (`TA-101`) saw & approved `5101`'s visitor (`200`) | **VERIFIED_FIXED** |
| `R2-BUG-006` | High | Removed hardcoded `'101'` unit fallbacks | Unassigned preapproval `400`, SOS stored `'Unassigned'` | **VERIFIED_FIXED** |
| `R2-BUG-007` | High | Transactional `FOR UPDATE` + `409` on conflicting concurrent decision | Parallel Approve + Deny on `TA-101` visitor: `[200, 409]` | **VERIFIED_FIXED** |
| `R2-BUG-008` | Medium | Duplicate code/unit `409` + Edit/Deactivate/Filter controls in UI | `bDup=409`; Chrome `/admin/buildings` verified filter (`65->5`) & buttons | **VERIFIED_FIXED** |
| `R2-BUG-009` | Medium | Cached migration state via `sms_schema_versions` | SSR page loads dropped to `9.0ms–31.5ms` | **VERIFIED_FIXED** |
| `R2-BUG-010` | Medium | Batched directory family query + pagination metadata + Prev/Next UI | API returned `total`, `per_page`, `total_pages`, `has_more`; Chrome UI rendered buttons | **VERIFIED_FIXED** |
| `R2-BUG-011` | Medium | Validated `register.php` flat against `sms_units` | `ZZ-999` rejected cleanly (`HTTP 400`) | **VERIFIED_FIXED** |
