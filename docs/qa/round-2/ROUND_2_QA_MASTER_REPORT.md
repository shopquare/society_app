# Second Round Master QA Report — Multi-Society, Multi-Building, Multi-Floor & Multi-Flat Audit

**Audit Date:** 2026-11-27  
**Target Environment:** Localhost (`http://localhost/society_app/`) — Windows + XAMPP + PHP `8.2.12` + MySQL/MariaDB (`securegate_v2`)  
**Audit Scope:** Full residential SaaS hierarchy (`Platform → Society → Building/Tower → Floor → Flat/Unit → Residents & Staff`), concurrent multi-user transactions, cross-building/cross-flat/cross-society isolation, scaled performance, and Round 1 regression verification (strict read-only source code/schema audit; existing Round 1 reports in `docs/qa/` preserved untouched).

---

## 1. Test Environment Totals Verified in Database

- **Societies Tested (Non-Sequential IDs):** `3` (`10` = Sunshine Residency, `25` = Green Valley Apartments, `42` = Royal Heights)
- **Buildings / Blocks Created:** `9` (`3` in Soc A, `2` in Soc B, `4` in Soc C)
- **Floors Tested:** `47` building-floors (`3×5 + 2×8 + 4×4`; `17` distinct floor tiers across towers)
- **Flats / Units Tested:** `236` (`60` in Soc A + `80` in Soc B + `96` in Soc C; plus existing Round-1 starter units)
- **Total Users Across 3 Societies:** `55` (Platform Admin, 3 Society Admins, 15 Committee Sub-Role Accounts, 6 Security Guards, distributed Owners/Tenants/Same-Flat Co-Residents, and Unassigned Resident Accounts)
- **Scaled Operational Rows (Society A):** `127` visitors, `108` invoices, family members, facilities, polls, notices

---

## 2. Executive Metrics Summary

| Metric | Count | Notes |
|---|---:|---|
| Round 2 Hierarchy / Isolation / Concurrency / Perf Cases Executed | 37 | 27 (`r2_run_suite.php`) + 6 (`r2_extra_checks.php`) + 4 scaled HTML probes (`r2_ui_http_probe.php`) |
| **Passed** | **23** | Multi-society DB isolation (`BFF-01/06`, `CF-01..05`, `MG-01`), 5-user concurrent slot lock (`CONC-02`), 3-user concurrent poll lock (`CONC-05`), API latency `< 750ms` |
| **Failed (Round 2 Defects Discovered)** | **14** | Mapped cleanly to `R2-BUG-001` through `R2-BUG-013` (+ Round-1 carryover) |
| **Blocked** | **7** | `1` scaled interactive Chromium walkthrough (`429 RESOURCE_EXHAUSTED` quota on `browser` subagent `5f932fd5-b5e3-4987-8248-a43f7372d77b`) + `6` external Push/Email/WhatsApp/SMS/UPI/Android runtime integrations |

---

## 3. Critical & High-Impact Round 2 Discoveries

1. **`R2-BUG-001` (Critical / P0 — Concurrent Financial Over-Collection):** Two simultaneous full payments of `₹1000` by Admin & Treasurer against the same `₹1000` invoice BOTH succeeded (`[201, 201]`), recording `₹2000.00` total `paid_amount` on a `₹1000.00` invoice (`admin_financial_v2.php`).
2. **`R2-BUG-002` (High / P1 — Building-Targeted Notice Cross-Society Injection & Zero Tower Isolation):** `admin_create_notice.php` allows Society A admin to target Society B's `building_id = 2501` (`HTTP 201`), AND `get_notices.php` exposes Tower A's targeted notices to Tower B & Tower C residents (`TowerB_sees=YES`).
3. **`R2-BUG-003` (High / P1 — Silent Cross-Society Building Update):** `admin_manage_buildings.php` (`save_building` / `save_unit`) returns `HTTP 200 "Building saved successfully."` when passed Society B's `id = 2501` because `$stmt->rowCount()` is never checked.
4. **`R2-BUG-004` (High / P1 — Floor Range Validation Missing & Inactive Building Bypass):** `save_unit` accepts `floor_number = 99` inside a 5-floor building (`total_floors = 5`) and allows inserting new units under deactivated buildings (`is_active = 0`).
5. **`R2-BUG-005` (High / P1 — Same-Flat Co-Residents Blocked From Flat Visitors):** When multiple residents share Flat `TA-101` (`5101` Owner + `5102` Tenant), visitors logged to `TA-101` are tied solely to `resident_id = 5101` — co-occupant `5102` cannot see (`seen=N`) or approve (`HTTP 404`) their own flat's visitors.
6. **`R2-BUG-006` (High / P1 — Unassigned Residents Fallback to Fake Flat `'101'`):** Residents without any unit (`r2_noflat@soca.test`) silently save delivery preapprovals and trigger **Medical SOS emergency alerts** mapped to hardcoded `'unit_number = 101'`, risking emergency dispatch to the wrong apartment.
7. **`R2-BUG-007` (High / P1 — Concurrent Approve/Deny Visitor Both Return HTTP 200):** Simultaneous `Approve` and `Deny` calls both return `HTTP 200` because fallback handling in `resident_handle_visitor_approval.php` emits `200` on already-processed rows.
8. **`R2-BUG-008` (Medium / P2 — Duplicate Building/Unit Returns HTTP 500 + No Edit/Delete/Floor UI):** Duplicate `building_code` or `unit_number` causes uncaught PDO integrity error (`HTTP 500`) instead of `409 Conflict`, and `modules/admin/buildings.php` provides no Edit, Deactivate, Delete, or Floor CRUD controls.
9. **`R2-BUG-009` (Medium / P2 — Per-Request Auto-Migrator Adds 1.5s–3.9s HTML Page Latency):** Every HTTP page load runs synchronous schema checks (`ensureDatabaseMigrated`), causing initial HTML page responses on localhost to take `1,523ms – 3,866ms`.
10. **`R2-BUG-010` (Medium / P2 — Resident Directory Lacks Pagination Controls/Metadata):** `api/resident_directory.php` hard-caps `LIMIT 20` without returning `total` / `has_more`, hiding residents past #20 in 60+ flat societies unless searched manually.

---

## 4. Report Directory (`docs/qa/round-2/`)

1. [ROUND_2_QA_MASTER_REPORT.md](ROUND_2_QA_MASTER_REPORT.md)
2. [SOCIETY_BUILDING_HIERARCHY_TESTS.md](SOCIETY_BUILDING_HIERARCHY_TESTS.md)
3. [MULTI_SOCIETY_ISOLATION_REPORT.md](MULTI_SOCIETY_ISOLATION_REPORT.md)
4. [BUILDING_FLOOR_FLAT_TEST_REPORT.md](BUILDING_FLOOR_FLAT_TEST_REPORT.md)
5. [MULTI_USER_PERMISSION_REPORT.md](MULTI_USER_PERMISSION_REPORT.md)
6. [MODULE_REGRESSION_REPORT.md](MODULE_REGRESSION_REPORT.md)
7. [CONCURRENT_USER_TEST_REPORT.md](CONCURRENT_USER_TEST_REPORT.md)
8. [DATABASE_RELATIONSHIP_REPORT.md](DATABASE_RELATIONSHIP_REPORT.md)
9. [SECURITY_AND_IDOR_REPORT.md](SECURITY_AND_IDOR_REPORT.md)
10. [PERFORMANCE_TEST_REPORT.md](PERFORMANCE_TEST_REPORT.md)
11. [ROUND_2_BUGS_AND_ISSUES.md](ROUND_2_BUGS_AND_ISSUES.md)
12. [ROUND_2_TEST_DATA_GUIDE.md](ROUND_2_TEST_DATA_GUIDE.md)
