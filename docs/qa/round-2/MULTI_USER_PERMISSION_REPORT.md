# Multi-User & Hierarchy Permission Test Report

Tested permissions across Platform Admin (`900`), Society Admins (`1`, `2501`, `4201`), Committee Sub-Roles (`Chairman`, `Secretary`, `Treasurer`, `Security Mgr`, `Facility Mgr`), Security Guards (`2` per society), Owners, Tenants, Same-Flat Co-Residents, and Unassigned Residents (`NoFlat`).

---

## 1. Hierarchy & Role Checks Executed

| Case ID | Scenario | User / Role / Location | Expected | Actual | Status |
|---|---|---|---|---|---|
| `RBAC-R2` | Resident tries calling `admin_moderation_center.php` (`update_tenancy_verification`) and `admin_manage_buildings.php` (`save_unit`) | `r2_ta_owner1@soca.test` (Owner, `TA-101`) | `403` / `403` | `mod=403`, `bld=403` (cannot self-modify flat assignment) | **PASS** |
| `USR-01` | Unassigned resident (`r2_noflat@soca.test`, no unit) creates delivery preapproval | Soc 10 Resident (`id=5107`, unit `NULL`) | `400` Rejected cleanly | **`HTTP 201`** stored **`unit_number='101'`** | **FAIL (`R2-BUG-006A`)** |
| `USR-02` | Unassigned resident triggers Medical Emergency SOS | Soc 10 Resident (`id=5107`, unit `NULL`) | `NULL` / `'Unassigned'` | **`HTTP 201`** stored **`unit_number='101'`** | **FAIL (`R2-BUG-006B`)** |
| `MR-01` | Same-flat Tenant (`5102`) approves visitor logged for Flat `TA-101` (`5101`) | Soc 10 Tenant (`TA-101`) | Permitted on shared flat OR explicit single-resident routing | Visitor invisible (`seen=N`) & `HTTP 404` | **FAIL (`R2-BUG-005`)** |
| `CF-01` | Tenant (`TB-404` / `TB-201`) vs Owner (`TA-101`) vehicle deletion | Soc 10 Tower B vs Tower A | Denied (`404`) | `HTTP 404` | **PASS** |
| Owner vs Tenant | Tenant permission separation in `sms_users` (`role_id=3`) | Tenants in `TA-101`, `TB-404`, `GVB-605`, `RHC-305` | Notice: `role_id=3` gives identical permissions to Owner and Tenant; **no owner-only vs tenant-only RBAC distinction exists in code** (`sms_user_units.occupancy_type` is informational/KYC only) | Observed by design — documented cleanly | **INFO / BY DESIGN** |
| `SEC-03` (R1 Carryover) | `admin@soca.test` (`id=1`, `is_platform_admin=0`) accesses Platform Admin | Soc 10 Admin (`id=1`) | Denied (`403`) | Allowed (`HTTP 200`) due to `userId === 1` hardcode | **FAIL (Carryover)** |
| `RBAC-04/06` (R1 Carryover) | Treasurer creating guards / Facility Mgr creating invoices via v1 endpoints | Soc 10 Treasurer / Facility Mgr | Denied (`403`) | Allowed (`HTTP 201`) via `requireApiAuth([1,2])` | **FAIL (Carryover)** |
