# Security Fix Report — SecureGate QA Remediation

This report summarizes all security, access-control, CSRF, multi-tenant isolation, and secret-handling fixes implemented across Round 1 and Round 2 remediation.

---

## 1. Privilege Escalation & Authentication Hardening
| Issue ID | Vulnerability | Affected Components | Security Fix Applied | Verification Result |
|---|---|---|---|---|
| `BUG-001` | Society Admin with `id=1` (`is_platform_admin=0`) escalated to Platform Super Admin via hardcoded `$userId === 1` checks | `includes/permissions.php` | Removed all `$userId === 1` fallbacks in `loadUserPermissionContext()` and `isPlatformSuperAdmin()`. Platform access requires `sms_users.is_platform_admin = 1`. | `SEC-03` **PASS** (`HTTP 403` for `id=1` Society Admin on `/api/platform_admin.php`). `phase11` runtime assertion **PASS**. |
| `BUG-002` | Anonymous `/api/migrate.php` & `/migrate` ran migrations and dumped user emails, names, society codes, and plaintext `'password'` | `api/migrate.php`, `modules/system/migrate.php` | Added `requireApiPermission('saas.platform')` and `requirePermission('saas.platform')`; stripped user lists and demo password output. | `SEC-01` **PASS** (`HTTP 401`, no leaks). `SEC-02` **PASS** (`HTTP 302` redirect). |
| `BUG-018` (Tokens) | `api/login.php` created 30-day persistent tokens even when `remember=false`; `api/logout.php` never loaded `$conn` so `logoutUser()` left DB tokens active | `api/login.php`, `api/logout.php` | Gated `issuePersistentToken()` on `if ($remember)` and included `config/db.php` in `api/logout.php`. | `AUTH-01` **PASS** (`tokens_in_db=0`). `AUTH-02` **PASS** (`tokens_remaining=0`). |
| `BUG-018` (HMAC) | `documents_office.php` and `stream_document.php` read unset `APP_SECRET` falling back to literal `'securegate_v2_doc_hmac_key'` | `includes/api_bootstrap.php`, `api/documents_office.php`, `api/stream_document.php` | Created `getDocumentHmacSecret()` preferring `.env` `APP_KEY` (with DB-derived key fallback when unset). | Token signing & streaming work uniformly without hardcoded literal fallback. |

---

## 2. Cross-Society Data Isolation & IDOR Remediation
- **`BUG-003` & `R2-BUG-001` (`api/admin_financial_v2.php`)**: Enforced `SELECT id FROM sms_users WHERE id = :rid AND society_id = :sid` + `SELECT * FROM sms_invoices WHERE id = :id AND society_id = :sid FOR UPDATE` before writing `sms_payments` receipts or notifications. Parameterized GET `income_expense_pdf` export queries. (`FIN-01` **PASS**, `CONC-04` **PASS**).
- **`BUG-004` (`api/admin_manage_ads.php`, `api/admin_manage_company_ads.php`)**: Closed cross-society ad payment verification (`AND society_id = :sid`), removed tenant access to `society_id IS NULL` platform ads, and blocked non-platform admins from editing global `sms_advertisement_packages` pricing (`403`).
- **`BUG-009` (`api/guard_acknowledge_emergency.php`, `api/admin_manage_company_ads.php`)**: Prevented silent `HTTP 200` & false audit entries on cross-society IDs (`404 Not Found`); fixed `logAudit()` parameter swap. (`SOS-01` **PASS**, `ADS-01` **PASS**).
- **`BUG-014` (`api/track_ad_event.php`)**: Blocked cross-society ad click/impression inflation (`403`) for authenticated sessions and applied rate limiting per IP/ad/event. (`ADS-02` **PASS**).
- **`R2-BUG-002` (`api/admin_create_notice.php`, `api/get_notices.php`)**: Validated `target_building_id` tenancy (`404`), restricted building-targeted notices strictly to building residents, and verified notice society ownership on `POST` view tracking. (`BLD-01` **PASS**, `BLD-02` **PASS**).
- **`R2-BUG-003` (`api/admin_manage_buildings.php`)**: Added `404` existence checks scoped to `$societyId` before updating buildings/units. (`BFF-05` **PASS**, `BFF-06` **PASS**).

---

## 3. Granular RBAC & CSRF Enforcement
- **`BUG-012` (`api/admin_*.php`)**: Replaced coarse `requireApiAuth([1, 2])` across 14 legacy admin endpoints with explicit `requireApiPermission(...)` checks (`guards.manage`, `finance.view`, `finance.manage`, `residents.manage`, `community.moderate`, `ads.manage`, `audit.view`, `admins.manage`). `RBAC-04` (Treasurer denied `admin_create_guard.php`) & `RBAC-06` (Facility Mgr denied `admin_create_invoice.php`) now return `HTTP 403`.
- **`BUG-013` (`api/resident_vehicles.php`, `api/guard_parcels.php`, `api/guard_lookup_vehicle.php`)**: Enforced `requireValidCsrfToken(...)` on all `POST`, `PUT`, and `DELETE` requests (aligned with existing web `csrf_token` payloads). `CSRF-01..03` **PASS** (`HTTP 403`).
- **`BUG-015` (`api/login.php`)**: Scoped login throttling per `sha1($ip . '|' . strtolower($email))` so brute-force limits protect individual accounts without locking legitimate users behind shared society NAT/Wi-Fi.
