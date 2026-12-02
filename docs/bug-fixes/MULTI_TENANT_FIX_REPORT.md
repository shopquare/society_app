# Multi-Tenant & Hierarchy Isolation Fix Report

This report documents remediation across the full residential hierarchy:
**Platform -> Society -> Building/Tower -> Floor -> Flat/Unit -> Resident & Co-Occupant Accounts**.

---

## 1. Platform vs. Society Boundary
- **Society Admin `user_id = 1` isolation (`BUG-001`)**: A Society Super Admin (`role_id = 1, is_platform_admin = 0`) is strictly bounded to their `$_SESSION['society_id']` and cannot view `/api/platform_admin.php` (`HTTP 403`) or `/migrate` (`HTTP 302`).
- **Platform Owner concealment (`BUG-017`)**: Platform owner accounts (`is_platform_admin = 1`) are excluded from society-level `/admin/roles` admin lists for non-platform admins and cannot be modified via `assign_user_role`.
- **Self-Service Onboarding (`BUG-005`)**: New societies onboarded via `/register-society` receive an isolated society record, `is_platform_admin = 0` Society Super Admin, subscription trial, valid `Main` gate, and starter `Tower A`.

## 2. Society-Level Isolation Fixes
- **Finance v2 (`BUG-003`)**: Cross-society `resident_id` and `invoice_id` parameters in `admin_financial_v2.php` fail with `HTTP 404` prior to transaction writes or notifications.
- **Advertising & Packages (`BUG-004`, `BUG-014`)**: Society B admins receive `404` when mutating Society A ads or approving payments, and `403` when attempting to alter global `sms_advertisement_packages`; cross-society click/impression tracking is blocked (`403`).
- **Emergency SOS & Notices (`BUG-009`, `R2-BUG-002`)**: Cross-society `emergency_alert` acknowledgment returns `404` without corrupting audit logs; `target_building_id` pointing to another society's building returns `404`.
- **Buildings & Flats Registry (`R2-BUG-003`)**: Updating a building or flat belonging to another society fails fast with `404 Building/Unit not found in your society.` instead of silent `HTTP 200`.

## 3. Building, Floor & Flat Integrity
- **Floor Capacity & Building Active Gate (`R2-BUG-004`, `api/admin_manage_buildings.php`)**:
  - Adding/updating a unit inside an inactive (`is_active = 0`) building is rejected (`400`).
  - Assigning `floor_number > building.total_floors` is rejected (`400`).
- **Registration Unit Validation (`R2-BUG-011`, `api/register.php`)**: When a society maintains units in `sms_units`, resident registration checks unit existence cleanly while staying backward-compatible with empty starter societies.
- **Building-Scoped Notices (`R2-BUG-002`, `api/admin_create_notice.php`, `api/get_notices.php`)**: Notices published with `target_building_id` trigger notifications only for residents assigned to units in that building and are filtered out of `GET /api/get_notices.php` for residents in other buildings.

## 4. Shared Flat Co-Occupants & Unassigned Users
- **Shared-Flat Co-Resident Visitors (`R2-BUG-005`)**:
  - `api/resident_get_pending_visitors.php`, `api/resident_handle_visitor_approval.php`, and `api/update_visitor_status.php` authorize any active `sms_user_units` co-occupant sharing `(society_id, unit_number)` with the visitor's target resident.
- **Safe Handling of Unassigned Residents (`R2-BUG-006`)**:
  - Replaced hardcoded `'101'` fallbacks across `resident_save_delivery_preapproval.php` (`400` required flat message), `resident_trigger_emergency.php` (logs `'Unassigned'`), and `includes/auth_middleware.php` (`$_SESSION['unit_number'] = null`).
