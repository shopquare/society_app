# Module Regression Report (Round 1 → Round 2)

Notice: Per Strict Execution Rule #2 (`Do not fix bugs during the initial test execution`), Round 1 bugs were intentionally **retested unchanged** to confirm reproducibility and verify zero regressions across working features.

---

## 1. Round 1 Automated CI Suite Status
- `tests/run_tests.php` offline/CI mode (`DB_HOST=127.0.0.1:33999`): **`273 passed, 0 failed`** (`exit 0`).

## 2. Previously Passing Workflows Re-Verified in Round 2 (With 236-Flat Hierarchy)

| Module | Round 2 Status | Evidence |
|---|---|---|
| Buildings & Flats GET Registry (`admin_manage_buildings.php`) | **PASS** | Loaded `65`/`85`/`101` units cleanly across Soc 10/25/42 (`327ms`–`433ms`) |
| Multi-Gate Guard Isolation (`MG-01`) | **PASS** | Guard 1 allowed Gate `101` (`200`), denied unassigned Gate `102` (`403`) |
| Cross-Flat Vehicles, Family, Payments, Bookings, Private Docs (`CF-01..05`) | **PASS** | Tower B resident blocked (`400`/`404`/hidden) on all 5 cross-flat operations |
| Facility Slot Locking (`CONC-02`) | **PASS** | 5 simultaneous bookings → strictly 1 winner (`wins=1`, `db_rows=1`) |
| Anonymous Poll Duplicate Lock (`CONC-05`) | **PASS** | 3 simultaneous votes → `[200, 409, 409]`, `db_votes=1` |
| Directory Filter (`SRCH-02`) | **PASS** | `building=A` cleanly excludes Tower B occupants |

## 3. Round 1 Bugs Still Confirmed Open (Awaiting Fix Authorization)

- `BUG-001` (`SEC-03`): User `id=1` with `is_platform_admin=0` still accesses `/api/platform_admin.php` (`HTTP 200`).
- `BUG-002` (`SEC-01/02`): `/api/migrate.php` and `/migrate` remain unauthenticated & re-seeded `society_id=1`.
- `BUG-003` (`FIN-01`), `BUG-004` (`ADS-03/04`), `BUG-005` (`ONB-01`), `BUG-006` (`MKT-01` HTTP 500), `BUG-007` (`admin_moderation_center.php` HTTP 500), `BUG-008` (`admin_reports.php` HTTP 500 on `security_activity` & `gate_handovers`), `BUG-010`/`BUG-011` (`Bal: ₹NaN` & `paid_amount` desync), `BUG-012` (legacy RBAC), `BUG-013` (missing CSRF on `resident_vehicles`/`guard_parcels`/`guard_lookup_vehicle`), `BUG-016` (`health.php` timezone).
