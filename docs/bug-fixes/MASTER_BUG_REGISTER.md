# Master Bug Register — SecureGate QA Remediation (Round 1 + Round 2)

**Audit & Remediation Target:** `http://localhost/society_app/` (MySQL `securegate_v2`, 3 Societies: `10`, `25`, `42`; 9 Buildings; 47 Floors; 236 Round-2 Flats / 251 total units; 54+ Users)  
**Consolidated From:**
- Round 1: `docs/qa/BUGS_AND_ISSUES.md` (`BUG-001` – `BUG-021`)
- Round 2: `docs/qa/round-2/ROUND_2_BUGS_AND_ISSUES.md` (`R2-BUG-001` – `R2-BUG-011`)

---

## Consolidated Remediation Register (Final Status)

| Master ID | Orig ID | Round | Module | Feature / Summary | Severity | Priority | Affected Files | Retest Result | Status |
| :--- | :--- | :---: | :--- | :--- | :--- | :---: | :--- | :--- | :--- |
| `BUG-001` | `BUG-001` | R1 | RBAC & SaaS | Society Admin `id=1` escalates to Platform Super Admin | Critical | **P0** | `includes/permissions.php` | `SEC-03` HTTP `403`, `phase11` runtime PASS | **Verified Fixed** |
| `BUG-002` | `BUG-002` | R1 | System | Unauthenticated `/api/migrate.php` & `/migrate` leak users & re-seed | Critical | **P0** | `api/migrate.php`, `modules/system/migrate.php` | `SEC-01` `401`, `SEC-02` `302`, no leaks | **Verified Fixed** |
| `BUG-003` | `BUG-003` | R1 | Finance v2 | Cross-society payment & resident IDOR injection in `admin_financial_v2.php` | Critical | **P0** | `api/admin_financial_v2.php` | `FIN-01` `bAdmPay=404` | **Verified Fixed** |
| `R2-BUG-001` | `R2-BUG-001` | R2 | Finance v2 | Concurrent payments cause double collection (`paid_amount > amount`) | Critical | **P0** | `api/admin_financial_v2.php` | `CONC-04` `wins=1`, `paid_amount=1000.00` | **Verified Fixed** |
| `BUG-004` | `BUG-004` | R1 | Ads & Packages | Cross-society ad payment verify & global package price tamper | Critical | **P0** | `api/admin_manage_ads.php`, `api/admin_manage_company_ads.php` | `verX=404`, `save_package=403` | **Verified Fixed** |
| `BUG-005` | `BUG-005` | R1 | Onboarding | Self-service `/register-society` always fails (`429` + SQL errors) | Critical | **P0** | `api/register_society.php` | `ONB-01` `201 Created` (`QAONB99`) | **Verified Fixed** |
| `R2-BUG-002` | `R2-BUG-002` | R2 | Notices | Building notice cross-society injection & missing tower filter | High | **P1** | `api/admin_create_notice.php`, `api/get_notices.php` | `BLD-01` `TowerB_sees=NO`, `BLD-02` `404` | **Verified Fixed** |
| `R2-BUG-003` | `R2-BUG-003` | R2 | Buildings | Cross-society building/unit update returns silent `HTTP 200` | High | **P1** | `api/admin_manage_buildings.php` | `BFF-05` `404`, `BFF-06` `404` | **Verified Fixed** |
| `R2-BUG-004` | `R2-BUG-004` | R2 | Buildings | Missing floor range check & inactive building enforcement | High | **P1** | `api/admin_manage_buildings.php` | `BFF-04` `400`, `BFF-07` `400` | **Verified Fixed** |
| `R2-BUG-005` | `R2-BUG-005` | R2 | Visitors | Co-residents in shared flat cannot view or approve visitors | High | **P1** | `api/resident_get_pending_visitors.php`, `api/resident_handle_visitor_approval.php`, `api/update_visitor_status.php` | `MR-01` `seen=Y`, `approveHTTP=200` | **Verified Fixed** |
| `R2-BUG-006` | `R2-BUG-006` | R2 | Unassigned User | Delivery & SOS APIs fallback to hardcoded fake flat `'101'` | High | **P1** | `api/resident_save_delivery_preapproval.php`, `api/resident_trigger_emergency.php`, `includes/auth_middleware.php` | `USR-01` `400`, `USR-02` `'Unassigned'` | **Verified Fixed** |
| `R2-BUG-007` | `R2-BUG-007` | R2 | Visitors | Concurrent Approve & Deny on same visitor both return `HTTP 200` | High | **P1** | `api/resident_handle_visitor_approval.php`, `api/update_visitor_status.php` | `CONC-03` `wins=1`, `codes=[200, 409]` | **Verified Fixed** |
| `BUG-006` | `BUG-006` | R1 | Marketplace | Marketplace listing creation always returns HTTP 500 | High | **P2** | `api/marketplace_create_listing.php` | `MKT-01` `HTTP 200` (`listing_id=1`) | **Verified Fixed** |
| `BUG-007` | `BUG-007` | R1 | Moderation | Admin Moderation Center returns HTTP 500 | High | **P2** | `api/admin_moderation_center.php` | Targeted retest `HTTP 200` | **Verified Fixed** |
| `BUG-008` | `BUG-008` | R1 | Reports | `security_activity` & `gate_handovers` exports return HTTP 500 | High | **P2** | `api/admin_reports.php` | `REP-01` `csv=200 pdf=200`, 5/5 `RPT` `200` | **Verified Fixed** |
| `BUG-009` | `BUG-009` | R1 | SOS / Ads | Cross-society silent `200`, false audit logs, swapped `logAudit()` args | High | **P2** | `api/guard_acknowledge_emergency.php`, `api/admin_manage_company_ads.php` | `SOS-01` `xB=404`, `ADS-01` `xMod=400` | **Verified Fixed** |
| `BUG-011` | `BUG-011` | R1 | Finance v1 | `resident_pay_invoice.php` marks `Paid` without amounts or `sms_payments` | High | **P2** | `api/resident_pay_invoice.php`, `api/admin_create_invoice.php` | Targeted retest `paidAfter=750`, `payRow=1` | **Verified Fixed** |
| `BUG-012` | `BUG-012` | R1 | RBAC APIs | Legacy `admin_*.php` APIs check `[1,2]` instead of granular permissions | High | **P2** | 14 `api/admin_*.php` endpoints | `RBAC-04` `403`, `RBAC-06` `403`, `RBAC-R2` `403` | **Verified Fixed** |
| `BUG-013` | `BUG-013` | R1 | CSRF | Mutating vehicle/parcel/plate APIs skip CSRF checks | High | **P2** | `api/resident_vehicles.php`, `api/guard_parcels.php`, `api/guard_lookup_vehicle.php` | `CSRF-01..03` all `HTTP 403` | **Verified Fixed** |
| `R2-BUG-008` | `R2-BUG-008` | R2 | Buildings | Duplicate code/unit SQL 500 -> 409 + Edit/Deactivate/Filter UI | Medium | **P2/P5** | `api/admin_manage_buildings.php`, `modules/admin/buildings.php` | `BFF-02` `409`, `BFF-03` `409`, SSR `200` | **Fixed (API Verified; UI SSR 200)** |
| `BUG-014` | `BUG-014` | R1 | Ad Tracking | `track_ad_event.php` permits cross-society click/impression inflation | Medium | **P2** | `api/track_ad_event.php` | `ADS-02` `HTTP 403`, `clicks_count=0` | **Verified Fixed** |
| `BUG-015` | `BUG-015` | R1 | Auth | IP-global `login_{$ip}` throttle blocks shared NAT logins | Medium | **P2** | `api/login.php` | `sha1(ip|email)` key, multi-user suite `42/42` | **Verified Fixed** |
| `BUG-016` | `BUG-016` | R1 | Health | `api/health.php` reports `Europe/Berlin` instead of `Asia/Kolkata` | Medium | **P2** | `api/health.php` | `SYS-01` `got=Asia/Kolkata` | **Verified Fixed** |
| `BUG-018` | `BUG-018` | R1 | Auth/Docs | Hardcoded `APP_SECRET` mismatch & persistent remember token lifecycle | Medium | **P3** | `includes/api_bootstrap.php`, `api/documents_office.php`, `api/stream_document.php`, `api/login.php`, `api/logout.php` | `AUTH-01` `0`, `AUTH-02` `0`, `APP_KEY` helper | **Verified Fixed** |
| `R2-BUG-009` | `R2-BUG-009` | R2 | Performance | Per-request schema migrator causes 1.5s–3.9s SSR latency | Medium | **P3** | `includes/db_migrator.php` | SSR latency `1.5–3.9s -> 27–65ms` | **Verified Fixed** |
| `R2-BUG-011` | `R2-BUG-011` | R2 | Schema / Onboarding | `sms_user_units` accepts non-existent flats without validation | Medium | **P3** | `api/register.php` | Rejected unregistered `ZZ-9999` (`HTTP 400`) | **Verified Fixed** |
| `BUG-010` | `BUG-010` | R1 | Financials UI | Unpaid v1 invoices render `Bal: ₹NaN` & false green `Paid` | High | **P5** | `modules/resident/financials.php`, `api/admin_create_invoice.php` | Backend `balance_amount=750`, JS `!== null` guard | **Fixed (Backend Verified; UI spot-check noted)** |
| `BUG-017` | `BUG-017` | R1 | RBAC UI | `/admin/roles` shows Platform Owner & `Super Admin` count `0` | Medium | **P5** | `api/admin_manage_roles.php` | `hasPlatform=NO`, `suCount=1` | **Verified Fixed** |
| `BUG-019` | `BUG-019` | R1 | Guard UI | Hardcoded/stale gate selection causes `403` on guard switch | Medium | **P5** | `modules/guard/dashboard.php` | SSR `200`, gate `'0'` fallback & validation | **Fixed (SSR Verified; JS spot-check noted)** |
| `R2-BUG-010` | `R2-BUG-010` | R2 | Directory UI/API | Resident Directory lacks pagination metadata, UI buttons & N+1 | Medium | **P5** | `api/resident_directory.php`, `modules/resident/directory.php` | `SRCH-01` keys verified, SSR `200` | **Verified Fixed (API + SSR)** |
| `BUG-020` | `BUG-020` | R1 | Guard UI | Low contrast on SOS Emergency Banner buttons | Low | **P5** | `modules/guard/dashboard.php` | Dark high-contrast classes applied, SSR `200` | **Fixed (Code & SSR Verified)** |
| `BUG-021` | `BUG-021` | R1 | Minor UI | `/register-society` `"1 gates"` typo & empty facilities box | Low | **P5** | `modules/auth/register_society.php`, `modules/resident/facilities.php` | Singular/plural copy & empty-state message | **Fixed (Code Verified)** |

---

## Round 3 Remediation Addendum (`R3-BUG-001` – `R3-BUG-010` + `BUG-012` Remainder)

| Master ID | Orig ID | Round | Module | Feature / Summary | Severity | Priority | Affected Files | Retest Result | Status |
| :--- | :--- | :---: | :--- | :--- | :--- | :---: | :--- | :--- | :--- |
| `R3-BUG-004` | `R3-BUG-004` | R3 | Payments | Overpayment receipt fraud (`50000` written on `500` invoice) | Critical | **P0** | `api/resident_payments.php` | `HUNT-PAY-OV` `HTTP 400`, `invPaid=0.00`, `receiptAmt=0` | **Verified Fixed** |
| `R3-BUG-003` | `R3-BUG-003` | R3 | Ads Upload | Non-image binary upload bypass in `uploads/ads/` | High | **P1** | `api/resident_submit_ad.php` | `HUNT-AD-MIME` `HTTP 400` (`getimagesizefromstring`) | **Verified Fixed** |
| `R3-BUG-001` | `R3-BUG-001` | R3 | Marketplace | `?search=` returns HTTP 500 (`:search` bound twice) | High | **P1** | `api/marketplace_get_listings.php` | `HUNT-MKT-SRCH` `HTTP 200` | **Verified Fixed** |
| `R3-BUG-002` | `R3-BUG-002` | R3 | Marketplace | `action=report` returns HTTP 500 (`reported_by` / missing `society_id`) | High | **P1** | `api/marketplace_action.php` | `HUNT-MKT-REP` `HTTP 200` | **Verified Fixed** |
| `R3-BUG-005` | `R3-BUG-005` | R3 | Moderation | Silent-200 + audit log pollution on cross-society moderation/KYC | High | **P1** | `api/admin_moderation_center.php` | `kycCross=404` | **Verified Fixed** |
| `R3-BUG-006` | `R3-BUG-006` | R3 | Discussions | Cross-society `report`, `restrict_user`, and silent-200 `moderate` | High | **P1** | `api/community_discussions.php` | `R3_DISC_CROSS` `reportCross=404 restrictCross=404 pinCross=404` | **Verified Fixed** |
| `R3-BUG-007` | `R3-BUG-007` | R3 | Accounting | Cross-society `vendor_id` linking & missing `404` on vendor edit | High | **P1** | `api/admin_accounting.php` | `R3_ACCT_CROSS` `payCross=404 expCross=404` | **Verified Fixed** |
| `BUG-012` (rem.) | `BUG-012` | R3 | RBAC APIs | `admin_get_stats.php` & `admin_get_society.php` exposed to Facility Manager | Medium | **P1** | `api/admin_get_stats.php`, `api/admin_get_society.php` | `facStats=403`, `facSoc=403` | **Verified Fixed** |
| `R3-BUG-008` | `R3-BUG-008` | R3 | Financials v1 | Legacy `/admin/financials` KPI cards ignore `Partially_Paid` `paid_amount` | Medium | **P2** | `api/admin_get_invoices.php`, `modules/admin/financials.php` | `v1InvCols` includes `paid_amount,balance_amount`; UI `v1Collected=₹10750.00` | **Verified Fixed** |
| `R3-BUG-009` | `R3-BUG-009` | R3 | UI / Assets | Empty `<img>` `src=""` (`brokenImgs: 1`) & missing `/favicon.ico` `404` | Medium | **P2** | `modules/resident/dashboard.php`, `modules/guard/dashboard.php`, `modules/resident/financials.php`, `modules/auth/login.php`, `routes.php` | `brokenImgs=0` across all viewports; `/favicon.ico` served `200` | **Verified Fixed** |
| `R3-BUG-010` | `R3-BUG-010` | R3 | Directory / DB / APIs | Directory page clamp, missing `idx_invoices_soc_due`, missing `404`s | Low | **P3** | `api/resident_directory.php`, `includes/migrations/v2_migrations.php`, `includes/db_migrator.php`, `api/admin_manage_services.php`, `api/admin_manage_staff.php` | `EXPLAIN_INVOICE_IDX` uses `idx_invoices_soc_due`; `page=min(page,totalPages)` | **Verified Fixed** |
