# QA Test Data Guide (3 Societies, 40 Users)

This dataset was created in local MySQL (`DB_HOST=localhost`, `DB_NAME=securegate_v2`) to test non-sequential `society_id` multi-tenancy, role-based access control, and end-to-end workflows without altering source code.

---

## 1. Platform Account
- **Platform Super Admin:** `platform@securegate.test` (`user_id = 900`, `role_id = 1`, `is_platform_admin = 1`, linked `society_id = 10`)

---

## 2. Society Structure (Non-Sequential IDs: `10`, `25`, `42`)

| Society | `society_id` | Invite Code | City | Admin | Committee Sub-Roles (`role_id = 2`) | Guards (`role_id = 4`) | Residents (`role_id = 3`) |
|---|---|---|---|---|---|---|---|
| **Society A — Sunshine Residency** | `10` | `SUN010` | Pune | `admin@soca.test` (`id=1`, `is_platform_admin=0`) | `chairman@soca.test`, `secretary@soca.test`, `treasurer@soca.test`, `secmgr@soca.test`, `facmgr@soca.test` | `guard1@soca.test`, `guard2@soca.test` | `res1..res5@soca.test` (`A-101`..`A-105`) |
| **Society B — Green Valley Apartments** | `25` | `GRN025` | Bengaluru | `admin@socb.test` (`id=2501`, `is_platform_admin=0`) | `chairman@socb.test`, `secretary@socb.test`, `treasurer@socb.test`, `secmgr@socb.test`, `facmgr@socb.test` | `guard1@socb.test`, `guard2@socb.test` | `res1..res5@socb.test` (`B-101`..`B-105`) |
| **Society C — Royal Heights** | `42` | `ROY042` | Mumbai | `admin@socc.test` (`id=4201`, `is_platform_admin=0`) | `chairman@socc.test`, `secretary@socc.test`, `treasurer@socc.test`, `secmgr@socc.test`, `facmgr@socc.test` | `guard1@socc.test`, `guard2@socc.test` | `res1..res5@socc.test` (`C-101`..`C-105`) |

*(QA test password used locally for generated accounts: non-production synthetic credential `QaTest@2026`.)*

---

## 3. Clean-Up Procedure (Restoring Empty Local Database)

Because `APP_SEED_DEMO` defaults to `false`, truncating user/tenant tables while preserving the 5 system lookup tables (`sms_roles`, `sms_permissions`, `sms_admin_roles`, `sms_role_permissions`, `sms_subscription_plans`) returns `securegate_v2` cleanly to an empty state with zero automatic re-seeding (note: avoid calling unauthenticated `/api/migrate.php` until `BUG-002` is fixed).
