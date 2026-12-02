# API Endpoint Audit Report

Total endpoints in `api/`: **86 PHP files**

---

## Key Endpoint Verification Results

| Endpoint | Methods | Auth / Permission | CSRF | Society Scoped | Verified Status / Finding |
|---|---|---|---|---|---|
| `health.php` | `GET` | Public | N/A | N/A | `200`, **BUG-016:** timezone `Europe/Berlin` instead of `Asia/Kolkata` |
| `migrate.php` | `GET` | **NONE (BUG)** | N/A | **NO** | **`BUG-002`:** Dumps user emails/societies & re-seeds `db.sql` unauthenticated |
| `register_society.php` | `GET, POST` | Public | `Y` | `Y` | `GET 200`; `POST` always `429` + broken SQL (`BUG-005`) |
| `verify_society.php` | `POST` | Public | `N` | `Y` | `200` on `SUN010` |
| `register.php` | `POST` | Public | `Y` | `Y` | `201` creates `pending` resident cleanly |
| `login.php` | `POST` | Public | `Y` | `Y` | `200` on valid, `401` invalid; **`BUG-015`:** IP-global rate limit |
| `logout.php` | `POST, GET` | Session | `Y` (POST) | N/A | `POST` revokes `sms_persistent_tokens` cleanly |
| `platform_admin.php` | `GET, POST` | `Perm('saas.platform')` | `Y` | Platform | **`BUG-001`:** Allows non-platform `id=1` (`200`), blocks `id!=1` (`403`) |
| `admin_get_society.php` / `admin_update_society.php` | `GET, POST` | `Auth([1,2])` | `POST: Y` | `Y` | `200 OK` |
| `admin_get_users.php` / `admin_get_pending.php` / `admin_update_status.php` | `GET, POST` | `Auth([1,2])` | `POST: Y` | `Y` | `200 OK`, Soc B blocked from Soc A; missing granular permission (`BUG-012`) |
| `admin_create_guard.php` / `admin_get_guards.php` | `POST` / `GET` | `Auth([1,2])` | `POST: Y` | `Y` | Isolated per society, but missing `guards.manage` check (`BUG-012`) |
| `admin_create_invoice.php` / `admin_get_invoices.php` | `POST` / `GET` | `Auth([1,2])` | `POST: Y` | `Y` | Missing `finance.manage` (`BUG-012`), leaves `balance_amount = NULL` (`BUG-010`) |
| `admin_financial_v2.php` | `GET, POST` | `Perm('finance.view'/'manage')` | `Y` | **Partial (`BUG-003`)** | Rules & bulk billing `200/201`; **`record_payment` lacks `society_id` check on invoice/resident (`BUG-003`)** |
| `admin_accounting.php` | `GET, POST` | `Perm('finance.*'/'vendors.*'/'budgets.*')` | `Y` | `Y` | `200 / 201 OK` |
| `admin_reports.php` | `GET` | `Perm('reports.view')` | N/A | `Y` | `financial_collection`, `overdue_payments`, `staff_attendance` `200` (JSON/CSV/PDF); **`security_activity` & `gate_handovers` `HTTP 500` (`BUG-008`)** |
| `admin_moderation_center.php` | `GET, POST` | `Perm('community.moderate'/'residents.manage')` | `POST: Y` | `Y` | **`GET` returns `HTTP 500`** (`dr.discussion_id` unknown column, `BUG-007`) |
| `admin_manage_buildings.php` | `GET, POST` | `Perm('buildings.manage')` | `Y` | `Y` | `200 OK` |
| `admin_manage_gates.php` | `GET, POST` | `Perm('gates.*')` | `Y` | `Y` | `200`, blocks assigning Soc B guard (`400+`) |
| `admin_manage_roles.php` | `GET, POST` | `Perm('roles.manage')` | `Y` | `Y` | `200`, anti-escalation present, **`BUG-017`** UI leak of platform admin |
| `admin_manage_staff.php` | `GET, POST` | `Perm('guards.manage')` | `Y` | `Y` | `200`, `add_daily_staff` `201` |
| `admin_manage_facilities.php` | `GET, POST` | `Perm('facilities.*')` | `Y` | `Y` | `200` |
| `admin_manage_services.php` | `GET, POST` | `Perm('services.*')` | `Y` | `Y` | `200` |
| `admin_create_notice.php` / `get_notices.php` | `POST` / `GET, POST` | `Perm('notices.manage')` / `Auth([1..4])` | `Y` / `N` | `Y` | `201` / `200`, isolated across 3 societies |
| `admin_broadcast.php` / `notifications.php` / `cron_dispatch.php` | `GET, POST` | `Perm` / `Auth([1..4])` / `Perm` | `Y`/`Y`/`N` | `Y` | `200` authenticated; `cron_dispatch` returns `401` anon |
| `admin_manage_company_ads.php` | `GET, POST` | `Auth([1,2])` | `Y` | **Broken (`BUG-004B`, `BUG-009`)** | `save_package` edits global pricing (`499->1`); `toggle_status` returns `200` on other society IDs; `logAudit()` params swapped |
| `admin_manage_ads.php` | `GET, POST` | `Auth([1,2])` | `Y` | **Broken (`BUG-004A`)** | `verify_payment` updates `sms_advertisement_payments` without `society_id` |
| `track_ad_event.php` | `GET, POST` | Public (`NONE`) | `N` | **Broken (`BUG-014`)** | Increments clicks/impressions across societies without scoping |
| `marketplace_create_listing.php` | `POST` | `Auth([3])` | `Y` | `Y` | **Returns `HTTP 500` (`BUG-006`)** |
| `marketplace_get_listings.php` / `marketplace_action.php` | `GET` / `POST` | `Auth([1,2,3])` | `N` / `Y` | `Y` | `200 OK` |
| `community_polls.php` / `community_events.php` / `community_lost_found.php` / `community_discussions.php` / `community_suggestions.php` | `GET, POST` | `Auth([1..3/4])` + `Perm` | `Y` | `Y` | `200/201`, duplicate vote `409`, full event `409`, cross-society `400/404` |
| `resident_facility_booking.php` | `GET, POST` | `Auth([1,2,3])` | `Y` | `Y` | `201` book, `409` overlap lock, `400` cross-society |
| `documents_office.php` / `stream_document.php` | `GET, POST` / `GET` | `Auth([1,2,3])` + `Perm` | `Y` / `N` | `Y` | `201/200`, cross-proc `404`; uses `APP_SECRET` fallback (`BUG-018`) |
| `resident_generate_pin.php` / `guard_verify_pin.php` | `POST` | `Auth([3])` / `Auth([4])` | `Y` | `Y` | `200/201`, Soc B `404`, reuse `400` |
| `guard_log_visitor.php` / `resident_handle_visitor_approval.php` / `guard_visitor_exit.php` / `get_visitor_photo.php` | `POST` / `GET` | `Auth` / HMAC | `Y` / `N` | `Y` | Full walk-in & PIN flow `201->200->200`; cross-soc photo `403` |
| `guard_parcels.php` / `guard_lookup_vehicle.php` / `resident_vehicles.php` | `GET, POST, PUT, DELETE` | `Auth` | **`N` (`BUG-013`)** | `Y` | Functionally scoped, **missing CSRF checks on mutations** |
| `guard_handover.php` / `guard_incidents.php` | `GET, POST` | `Auth([4])` | `Y` | `Y` | `200/201`, unauthorized gate `403`, Soc B `404` |
| `resident_trigger_emergency.php` / `guard_acknowledge_emergency.php` | `POST` | `Auth([3])` / `Auth([1,2,4])` | `Y` | **Partial (`BUG-009`)** | Trigger `201` isolated; ack returns `200` + audit log on cross-society ID |
| `resident_pay_invoice.php` / `resident_payments.php` | `POST` / `GET, POST` | `Auth([3])` / `Auth([1,2,3])` | `Y` | `Y` | `resident_pay_invoice` fails to update `paid_amount` / `sms_payments` (`BUG-011`) |
| `resident_manage_family.php` / `resident_manage_staff.php` / `resident_save_delivery_preapproval.php` / `resident_directory.php` | `GET, POST` | `Auth([3])` / `Auth([1..3])` | `Y` | `Y` | `200/201` with society isolation |
