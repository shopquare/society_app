# Role & Permission Matrix Audit

Roles defined in `sms_roles` (base `role_id`) and `sms_admin_roles` (granular sub-roles):
- **Role 1 (`super_admin`):** Platform Super Admin (`is_platform_admin = 1`) vs Society Admin (`is_platform_admin = 0`)
- **Role 2 (`committee`):** Mapped via `sms_user_admin_roles` to `Society Chairman (2)`, `Secretary (3)`, `Treasurer (4)`, `Security Manager (5)`, `Facility Manager (6)`
- **Role 3 (`resident`):** Standard flat occupant
- **Role 4 (`guard`):** Gatekeeper security staff

---

## Verified Access & Authorization Matrix

| Action / Endpoint | Platform Admin (`is_platform_admin=1`) | Society Admin (`role_id=1`) | Chairman (`ar=2`) | Secretary (`ar=3`) | Treasurer (`ar=4`) | Security Mgr (`ar=5`) | Facility Mgr (`ar=6`) | Guard (`role_id=4`) | Resident (`role_id=3`) | Audit Finding |
|---|---|---|---|---|---|---|---|---|---|---|
| `/platform/dashboard` & `platform_admin.php` | Allow (`200`) | **BUG: Allow if `id=1` (`200`), Deny if `id!=1` (`403`)** | Deny (`403`/`302`) | Deny | Deny | Deny | Deny | Deny | Deny | **`BUG-001` Privilege Escalation** |
| `admin_financial_v2.php` (`finance.view`/`manage`) | Allow | Allow | Allow | Deny | Allow (`200`) | Deny | Deny | Deny (`403`) | Deny (`403`) | Works for v2 API |
| `admin_create_invoice.php` (v1 endpoint) | Allow | Allow | **Allow** | **Allow** | Allow | **Allow (BUG)** | **Allow (`201` BUG)** | Deny | Deny | **`BUG-011A` No `finance.manage` check** |
| `admin_create_guard.php` (v1 endpoint) | Allow | Allow | **Allow** | **Allow** | **Allow (`201` BUG)** | Allow | **Allow (BUG)** | Deny | Deny | **`BUG-011B` No `guards.manage` check** |
| `admin_manage_staff.php` (`guards.manage`) | Allow | Allow | Allow | Deny | Deny (`403`) | Allow | Deny | Deny | Deny | Properly enforces `guards.manage` |
| `admin_manage_facilities.php` (`facilities.manage`) | Allow | Allow | Allow | Deny | Deny (`403`) | Deny | Allow (`200`) | Deny | Deny | Properly enforces `facilities.manage` |
| `community_polls.php` `create_poll` (`polls.manage`) | Allow | Allow | Allow | Allow | Deny | Deny (`403`) | Deny | Deny | Deny | Properly enforces `polls.manage` |
| `admin_manage_ads.php` / `admin_manage_company_ads.php` | Allow | Allow | **Allow** | **Allow** | **Allow** | **Allow** | **Allow** | Deny | Deny | Only checks `role_id IN (1,2)` instead of `ads.manage` |
| `admin_update_status.php` / `admin_get_users.php` | Allow | Allow | **Allow** | **Allow** | **Allow** | **Allow** | **Allow** | Deny | Deny | Missing `residents.manage` permission enforcement |
| `/guard/dashboard` & `guard_log_visitor.php` | Deny (`302`/`403`) | Deny | Deny | Deny | Deny | Deny | Deny | Allow (`200`/`201`) | Deny (`302`/`403`) | Isolated to `role_id = 4` |
| `/resident/dashboard` & resident APIs | Deny (`302`/`403`) | Mixed (`[1,2,3]` on community/docs/facilities) | Same | Same | Same | Same | Same | Deny (`302`/`403`) | Allow (`200`) | Guard/Admin boundaries enforced |
| `/api/migrate.php` & `/migrate` | Allow | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **Anon Allow (BUG)** | **`BUG-002` Zero auth** |
