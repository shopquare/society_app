# Multi-User & Role Permission Matrix Report — Round 3

Tested live authenticated sessions across Platform Super Admin, Society A Admin (`id=1`), Chairman, Treasurer, Security Manager, Facility Manager, Guard 1, Guard 2, Flat Owner, Flat Co-Occupant Tenant, Tower B Resident, and Unassigned Resident.

| Endpoint / Page | Required Authority | Platform Admin | Soc Admin (`id=1`) | Treasurer | Security Mgr | Facility Mgr | Guard 1 | Resident | Finding |
|---|---|---|---|---|---|---|---|---|---|
| `GET /api/platform_admin.php` | `saas.platform` | `200` | `403` | `403` | `403` | `403` | `401/403` | `401/403` | `BUG-001` fixed |
| `GET /api/migrate.php` | `saas.platform` | — | `403` | — | — | — | — | — | `BUG-002` fixed |
| `POST /api/admin_manage_company_ads.php` (`save_package`) | `isPlatformSuperAdmin()` | — | `403` | — | — | — | — | — | `BUG-004` fixed |
| `POST /api/admin_create_guard.php` | `guards.manage` | — | `201` | `403` | `201` | `403` | `401/403` | `401/403` | Fixed |
| `POST /api/admin_create_invoice.php` | `finance.manage` | — | `201` | `201` | `403` | `403` | `401/403` | `401/403` | Fixed |
| `GET /api/admin_get_users.php` | `residents.manage \| finance.*` | — | `200` | `200` | `403` | `403` | `401/403` | `401/403` | Works for billing dropdown + blocks Facility Mgr |
| `GET /api/admin_get_stats.php` | **Coarse `[1, 2]` (Gap!)** | — | `200` | `200` | `200` | **`200`** | `401/403` | `401/403` | **`BUG-012` Partial**: exposes financials & SOS PII to Facility Mgr |
| `GET /api/admin_get_society.php` | **Coarse `[1, 2]` (Gap!)** | — | `200` | `200` | `200` | **`200`** | `401/403` | `401/403` | **`BUG-012` Partial**: exposes invite `society_code` to Facility Mgr |
| `GET /api/admin_moderation_center.php` | `community.moderate` | — | `200` | `403` | — | `403` | — | — | Enforced |
| `GET /api/admin_manage_roles.php` | `roles.manage` | — | `200` | `403` | — | `403` | — | — | Excludes `platform@securegate.test`; `Super Admin` count `1` |
| `GET /api/guard_get_visitors.php?gate_id=102` | Assigned Gate (`101` only for Guard 1) | — | — | — | — | — | `403` on Gate 102 | — | `MG-01` isolated |
| `POST /api/resident_handle_visitor_approval.php` | Visitor flat occupant | — | — | — | — | — | — | Owner & Co-Tenant `200`; `TB` `404` | `R2-BUG-005` fixed |
