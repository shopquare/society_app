# Round 2 Bugs & Issues Register

*(Note: All Round 1 issues in `docs/qa/BUGS_AND_ISSUES.md` remain open per strict non-edit audit rule; new Round 2 hierarchy, concurrency, validation, and performance issues are cataloged below.)*

---

### R2-BUG-001 — Concurrent Invoice Payments Cause Double Collection (`paid_amount` Exceeds Invoice Total)
- **Module:** Finance & Accounting (`api/admin_financial_v2.php`, `action=record_payment`)
- **Society / Hierarchy:** Society A (`10`) / Tower A / Floor 3 / Flat `TA-302` (`resident_id=5103`)
- **User Role:** Society Admin + Treasurer concurrently
- **Severity / Priority:** Critical / P0
- **Test Case:** `CONC-04`
- **Expected Result:** Only one full payment of `₹1000` succeeds (`201`); concurrent duplicate payment rejects (`409` / already paid), keeping `paid_amount = 1000.00`.
- **Actual Result:** Both concurrent `POST` requests succeeded (`wins=2`), inserting two `sms_payments` records and updating `sms_invoices` to `{"amount":"1000.00","paid_amount":"2000.00","balance_amount":"0.00","status":"Paid"}`.
- **Reproduction Steps:** Run two parallel `POST /api/admin_financial_v2.php` (`action=record_payment`, `amount=1000`) calls on the same `₹1000` invoice.
- **Evidence:** `CONC-04` output (`wins=2`).
- **Root Cause:** Lines 254–275 insert into `sms_payments` **before** acquiring the `SELECT ... FROM sms_invoices ... FOR UPDATE` lock and never check if `$inv['status'] === 'Paid'` or if `$amount` exceeds remaining balance (when `!$isAdvance`).
- **Suggested Fix:** Lock `sms_invoices ... FOR UPDATE` **before** inserting `sms_payments`; verify resident & society match, reject if `status === 'Paid'` (when `!$isAdvance`), and reject overpayment cleanly.

---

### R2-BUG-002 — Building-Targeted Notice Cross-Society Injection & Missing Tower Filter
- **Module:** Notices & Announcements (`api/admin_create_notice.php`, `api/get_notices.php`)
- **Society / Hierarchy:** Society A (`10`) Tower A (`1101`) vs Tower B (`TB-201`) & Society B (`25`) Tower A (`2501`)
- **User Role:** Society Admin / Resident
- **Severity / Priority:** High / P1
- **Test Cases:** `BLD-01`, `BLD-02`
- **Expected Result:** (1) Soc A Admin targeting Soc B `building_id=2501` rejected (`404`); (2) Tower A-targeted notice hidden from Tower B residents.
- **Actual Result:** `admin_create_notice.php` returned `HTTP 201` storing `target_building_id = 2501` in Soc A (`BLD-02`), and `get_notices.php` returned Tower A notice to Tower B resident `r2_tb_owner1` (`TowerB_sees=YES`, `BLD-01`).
- **Root Cause:** `admin_create_notice.php` never checks `sms_buildings WHERE id = :tbid AND society_id = :sid`; `get_notices.php` never filters `WHERE (n.target_building_id IS NULL OR n.target_building_id = :resident_building_id)`. Also `dispatchNotification` notifies `role_ids => [3,4]` across all towers.
- **Suggested Fix:** Validate `target_building_id` belongs to `$societyId` on creation, filter `get_notices.php` by resident's building for non-admins, and restrict building-targeted notification recipients accordingly.

---

### R2-BUG-003 — Cross-Society Building Update Returns Silent `HTTP 200`
- **Module:** Buildings Registry (`api/admin_manage_buildings.php`)
- **Society / Hierarchy:** Society A (`10`) Admin targeting Society B (`25`) Building `2501`
- **Severity / Priority:** High / P1
- **Test Case:** `BFF-05`
- **Expected Result:** `404 Building not found in your society.`
- **Actual Result:** `HTTP 200 {"status":"success","message":"Building saved successfully.","id":2501}` (`0` rows modified). Same silent `200` pattern affects `save_unit` when `id` belongs to another society.
- **Root Cause:** `UPDATE ... WHERE id = :id AND society_id = :sid` does not verify existence or check `rowCount()`.
- **Suggested Fix:** Verify `SELECT id FROM sms_buildings WHERE id = :id AND society_id = :sid` (`save_unit` verify `sms_units`) and return `404` when missing.

---

### R2-BUG-004 — Missing Floor-Range Validation & Inactive Building Enforcement in Flat Registry
- **Module:** Building / Floor / Flat Management (`api/admin_manage_buildings.php`)
- **Society / Hierarchy:** Society A (`10`), Tower A (`1101`, `total_floors = 5`) & Tower C (`1103`, `is_active = 0`)
- **Severity / Priority:** High / P1
- **Test Cases:** `BFF-04`, `BFF-07`
- **Expected Result:** Reject flat `floor_number = 99` (`> total_floors = 5`) and reject adding flats to deactivated building `is_active = 0`.
- **Actual Result:** Both returned `HTTP 200 Flat / Unit saved successfully.` creating invalid `TA-9901` (Floor 99) and `TC-999` under inactive Tower C.
- **Root Cause:** `bChk` selects only `id`, ignoring `total_floors` and `is_active`.
- **Suggested Fix:** Fetch `total_floors, is_active`, return `400` if `(int)$bld['is_active'] !== 1` or `$floorNumber > (int)$bld['total_floors']`.

---

### R2-BUG-005 — Same-Flat Co-Residents Cannot View or Approve Visitors for Their Shared Flat
- **Module:** Visitor Management (`api/resident_get_pending_visitors.php`, `api/resident_handle_visitor_approval.php`)
- **Society / Hierarchy:** Society A (`10`), Tower A (`1101`), Floor 1, Flat `TA-101` (Co-residents `5101` & `5102`)
- **User Role:** Resident Co-occupant (`5102`)
- **Severity / Priority:** High / P1
- **Test Case:** `MR-01`
- **Expected Result:** Both co-occupants verified in Flat `TA-101` see pending visitors for `TA-101` and the first to decide approves/denies.
- **Actual Result:** Guard logged visitor for `5101` (`TA-101`); co-resident `5102` (`TA-101`) saw `seen=N` and received `HTTP 404` on approval.
- **Root Cause:** `sms_visitors` queries filter strictly by `v.resident_id = :resident_id` rather than flat unit (`unit_number`) or matching `sms_user_units` co-occupants.
- **Suggested Fix:** Store `unit_number` on `sms_visitors` and authorize pending visitor view/approval for any active `sms_user_units` occupant sharing `(society_id, unit_number)`.

---

### R2-BUG-006 — Unassigned Residents Fallback to Hardcoded Fake Flat `'101'` in Delivery & SOS APIs
- **Module:** Delivery Preapproval & Emergency SOS (`api/resident_save_delivery_preapproval.php`, `api/resident_trigger_emergency.php`, `includes/auth_middleware.php`)
- **Society / Hierarchy:** Society A (`10`), Unassigned Resident (`5107`, `r2_noflat@soca.test`)
- **Severity / Priority:** High / P1
- **Test Cases:** `USR-01`, `USR-02`
- **Expected Result:** Delivery preapprovals require a valid assigned unit (`400`), and Emergency SOS from an unassigned resident records `NULL`/`'Unassigned'` (never someone else's Flat `'101'`).
- **Actual Result:** `USR-01` returned `HTTP 201` storing `unit_number = '101'`; `USR-02` recorded `unit_number = '101'` in `sms_emergency_alerts`.
- **Root Cause:** Code falls back `$unitRow ? $unitRow['unit_number'] : '101'` when no `sms_user_units` row exists.
- **Suggested Fix:** Return `400` in `resident_save_delivery_preapproval.php` if no active unit exists; record `'Unassigned'`/`NULL` in `resident_trigger_emergency.php` and `attemptPersistentLogin()`.

---

### R2-BUG-007 — Concurrent Approve & Deny on Same Visitor Both Return `HTTP 200`
- **Module:** Visitor Approval (`api/resident_handle_visitor_approval.php` lines 87–93)
- **Severity / Priority:** High / P1
- **Test Case:** `CONC-03`
- **Actual Result:** Parallel `Approve` + `Deny` requests both returned `HTTP 200` (`codes=[200, 200]`) because the loser hits `rowCount() === 0` and still calls `jsonSuccess()`.
- **Suggested Fix:** Return `409 Conflict` when another actor/decision already processed the visitor (`visitor_status !== $newStatus`).

---

### R2-BUG-008 — Duplicate Building/Unit Causes HTTP 500 + Missing Edit/Deactivate/Floor UI Controls
- **Module:** Building & Flat Registry (`api/admin_manage_buildings.php`, `modules/admin/buildings.php`)
- **Severity / Priority:** Medium / P2
- **Test Cases:** `BFF-02`, `BFF-03`
- **Actual Result:** Duplicate `building_code` (`TA`) or `unit_number` (`TA-101`) throws uncaught SQL `1062` caught by `logAndFail()` returning **HTTP 500** instead of `409 Conflict`; `modules/admin/buildings.php` lacks UI buttons to edit, deactivate, or filter buildings/flats.
- **Suggested Fix:** Check duplicate code/unit before `INSERT` and return `409`; add Edit/Status controls and tower/floor filters to `modules/admin/buildings.php`.

---

### R2-BUG-009 — Per-Request Auto-Migrator Causes 1.5s–3.9s SSR Page Latency
- **Module:** Core Bootstrap (`config/db.php`, `includes/db_migrator.php`)
- **Severity / Priority:** Medium / P2
- **Evidence:** Scaled HTML page load times: `/admin/buildings` `1523ms`, `/guard/dashboard` `2546ms`, `/admin/financials` `2794ms`, `/resident/directory` `3867ms`.
- **Suggested Fix:** Cache migration check via version marker / APCu / lockfile so `ensureDatabaseMigrated()` does not run full schema inspection on every page load.

---

### R2-BUG-010 — Resident Directory Lacks Pagination Metadata & UI Page Controls
- **Module:** Resident Directory (`api/resident_directory.php`, `modules/resident/directory.php`)
- **Severity / Priority:** Medium / P2
- **Test Case:** `SRCH-01`
- **Actual Result:** Backend enforces `LIMIT 20` per page, but returns only `status, residents, buildings, page` (omitting `total` / `has_more`), and `modules/resident/directory.php` renders zero Prev/Next buttons.
- **Suggested Fix:** Return `total` & `total_pages` (and fix N+1 family query), and render pagination controls in UI.

---

### R2-BUG-011 — `sms_user_units` Lacks Foreign Key to `sms_units`
- **Module:** Database Schema (`sms_user_units` vs `sms_units`)
- **Severity / Priority:** Medium / P2
- **Actual Result:** Free-text `unit_number` in `sms_user_units` allows registering residents to non-existent flats with no `building_id` constraint.
- **Suggested Fix:** Validate `unit_number` against `sms_units` during onboarding/assignment or add `unit_id` FK.
