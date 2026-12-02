# Security Audit Report

**Scope:** Localhost security verification across all 86 PHP APIs, authentication/session middleware, file uploads, RBAC enforcement, CSRF, XSS, SQL injection, and multi-tenant isolation.

---

## 1. Security Vulnerabilities Found

| ID | Category | Affected Component | Severity | Verified Evidence |
|---|---|---|---|---|
| `BUG-001` | Privilege Escalation | `includes/permissions.php` | **Critical** | User `id = 1` with `is_platform_admin = 0` granted full Platform Super Admin access (`GET /api/platform_admin.php` → `200 OK`) |
| `BUG-002` | Unauthenticated Access / Info Disclosure | `api/migrate.php`, `modules/system/migrate.php` | **Critical** | Anonymous `GET` dumps user emails/names/roles/societies and re-runs `config/db.sql` re-seeding demo records |
| `BUG-003` | Cross-Tenant Financial IDOR | `api/admin_financial_v2.php` (`record_payment`) | **Critical** | Soc B Treasurer inserts `sms_payments` row referencing Soc A `invoice_id` & `resident_id` (`201 Created`) |
| `BUG-004` | Cross-Tenant & Global Pricing IDOR | `api/admin_manage_ads.php` (`verify_payment`), `api/admin_manage_company_ads.php` (`save_package`) | **Critical** | Missing `society_id` check on `sms_advertisement_payments`; tenant admin edits global `sms_advertisement_packages` price (`499` → `1`) |
| `BUG-009` | Cross-Tenant Silent 200 & Audit Pollution | `api/guard_acknowledge_emergency.php`, `api/admin_manage_company_ads.php` | **High** | Returns `200 OK` and writes attacker-society audit logs when given cross-society IDs (`rowCount()` unchecked; `logAudit()` params swapped) |
| `BUG-012` | Broken RBAC (Legacy Admin APIs) | `api/admin_create_guard.php`, `api/admin_create_invoice.php`, `api/admin_update_status.php`, etc. | **High** | Enforce `requireApiAuth([1,2])` instead of `requireApiPermission(...)` — Treasurer created guards (`201`), Facility Mgr created invoices (`201`) |
| `BUG-013` | Missing CSRF Protection | `api/resident_vehicles.php`, `api/guard_parcels.php`, `api/guard_lookup_vehicle.php` | **High** | `POST`/`PUT`/`DELETE` mutations accepted with empty `csrf_token` (`200/201`) |
| `BUG-014` | Unauthenticated / Cross-Tenant Ad Metrics | `api/track_ad_event.php` | **Medium** | Cross-society/unauth requests increment ad click/impression counters (`200`) |
| `BUG-015` | Shared-NAT Rate Limit DoS | `api/login.php` | **Medium** | `login_$ip` key throttles legitimate multi-user logins behind shared residential/corporate IP (`429` after 15 attempts) |
| `BUG-018` | Weak Fallback HMAC Secret | `api/documents_office.php`, `api/stream_document.php` | **Medium** | Reads `APP_SECRET` (unset in `.env`), falling back to hardcoded `'securegate_v2_doc_hmac_key'` |

---

## 2. Security Controls Verified Passing

- **Password Hashing:** Uses `password_hash(..., PASSWORD_BCRYPT)` / `PASSWORD_DEFAULT` and `password_verify`.
- **SQL Injection:** Static audit confirmed parameterized PDO queries across mutating inputs; `raw_sql_var` scan (`17` lines) found only integer-cast `(int)$societyId` / `(int)$userId` session IDs (zero raw `$_GET`/`$_POST` SQL interpolation; recommendation: convert remaining `query("...{$societyId}...")` to prepared statements, especially `$residentId` on `admin_financial_v2.php:251`).
- **Upload Validation (`UPL-01`):** `guard_log_visitor.php` rejected PHP script disguised as `data:image/png;base64,...` (`HTTP 400`).
- **Private Documents (`DOC-01`):** `Committee_Only` documents hidden from residents and cross-society admins; cross-society NOC processing returned `404`.
- **Visitor Photo Isolation (`VIS-01`):** Society B resident fetching Society A visitor photo via `/api/get_visitor_photo.php` received `403 Access denied.`.
- **Account Deactivation (`AUTH-03`):** Suspended user blocked from accessing APIs via persistent remember-me token (`HTTP 401`).
- **Anonymous Cron Trigger (`NOT-01`):** `cron_dispatch.php` denied unauthenticated callers (`HTTP 401`).
