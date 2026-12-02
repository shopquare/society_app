# Round 2 Multi-Society, Cross-Building & Cross-Flat Isolation Report

Tested using non-sequential society IDs (`10`, `25`, `42`), multiple towers (`1101–1103`, `2501–2502`, `4201–4204`), and multiple flats (`TA-101`, `TA-302`, `TB-201`, `TB-404`, `TC-501`, `GVA-101`, `RHA-101`).

---

## 1. Cross-Society Isolation Cases (Round 2 Additions + Regression)

| Case ID | Attack / Cross-Tenant Operation | Expected | Actual | Verdict |
|---|---|---|---|---|
| `BFF-05` | Soc A Admin edits `id=2501` (Soc B's Tower A) via `save_building` | `404 Not Found` | Returned **`HTTP 200 "Building saved successfully."`** (`0` DB rows touched; silent success) | **FAIL (`R2-BUG-003`)** |
| `BFF-06` | Soc A Admin creates flat under Soc B `building_id=2501` (`save_unit`) | `404 Not Found` | `HTTP 404 Building not found in your society.` | **PASS** |
| `BLD-02` | Soc A Admin creates notice with `target_building_id=2501` (Soc B) | `400/404` | Returned **`HTTP 201 Created`** (`notice_id=6` linked to Soc B building!) | **FAIL (`R2-BUG-002B`)** |
| `BFF-01` | `GET /api/admin_manage_buildings.php` across Soc 10, 25, 42 | Isolated registries | Soc A=`65`, B=`85`, C=`101` units cleanly isolated | **PASS** |
| Round 1 Carryover | `FIN-01` (cross-society payment), `ADS-03` (ad verify), `ADS-04` (package tamper), `SOS-01` (cross-soc ack), `SEC-03` (`id=1` escalation) | Denied (`403/404`) | **Unfixed (Open per non-edit audit rule)** | **FAIL (Carryover)** |

---

## 2. Same-Society Cross-Building & Cross-Flat Isolation Cases

| Case ID | Scenario (Inside Society A `id = 10`) | Expected | Actual | Verdict |
|---|---|---|---|---|
| `CF-01` | Tower B Owner (`TB-201`) calls `DELETE /api/resident_vehicles.php` with Tower A (`TA-101`) vehicle ID | `403 / 404` | `HTTP 404`; `stillExists=1` | **PASS** |
| `CF-02` | Tower B Owner (`TB-201`) calls `DELETE /api/resident_manage_family.php` with Tower A (`TA-101`) family member ID | `404 Not Found` | `HTTP 404 Family member not found or access denied.` | **PASS** |
| `CF-03` | Tower B Owner (`TB-201`) pays Tower A (`TA-101`) unpaid invoice (`resident_payments.php`) | `400 / 404` | `HTTP 400 Invoice not found or already paid.` | **PASS** |
| `CF-04` | Tower B Owner (`TB-201`) cancels Tower A (`TA-101`) facility booking (`resident_facility_booking.php`) | `400 / 404` | `HTTP 400 Booking cannot be cancelled.` | **PASS** |
| `CF-05` | Tower B Owner (`TB-201`) views Tower A (`TA-101`) `Resident_Private` document (`documents_office.php`) | Hidden | Not returned (`TB_sees_TA_private_doc=NO`) | **PASS** |
| `MG-01` | Guard 1 (Gate `101`) queries `guard_get_visitors.php?gate_id=102` (Guard 2's gate) | `403 Forbidden` | `HTTP 403` | **PASS** |
| `BLD-01` | Tower B Owner (`TB-201`) sees Tower A (`target_building_id=1101`) targeted notice | Excluded | **Visible to Tower B & C (`TowerB_sees=YES`)** | **FAIL (`R2-BUG-002A`)** |
| `MR-01` | Same-flat Co-resident (`5102` tenant in `TA-101`) views/approves visitor logged to `5101` (`TA-101`) | Flat-level visibility | `seen=N`, `approveHTTP=404` | **FAIL (`R2-BUG-005`)** |
