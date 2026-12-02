# Society → Building → Floor → Flat Hierarchy Test Report

## 1. Architecture Analysis

SecureGate represents the residential hierarchy across four tables:
1. `sms_societies` (`id`, `society_name`, `society_code`, `status`)
2. `sms_buildings` (`id`, `society_id`, `building_name`, `building_code`, `total_floors`, `is_active`)
3. `sms_units` (`id`, `society_id`, `building_id`, `unit_number`, `floor_number`, `flat_type`, `area_sqft`, `status`)
4. `sms_user_units` (`id`, `society_id`, `user_id`, `unit_number` [string], `occupancy_type`, `is_current_occupant`, `verification_status`)

**Structural Observation:**
- There is **no `sms_floors` table**; floors are represented by `sms_buildings.total_floors` + integer `sms_units.floor_number`.
- `sms_user_units.unit_number` stores a plain `VARCHAR(20)` string rather than a foreign key `unit_id` → `sms_units.id`. Consequently, resident onboarding (`api/register.php`) and preapprovals/invoices can reference unit strings that do not exist in `sms_units` or lack a `building_id` linkage.

---

## 2. Hierarchy Verification Results

| Case ID | Test Scenario | Society / Hierarchy Target | Expected | Actual | Result |
|---|---|---|---|---|---|
| `BFF-01` | Registry listing isolation across 3 scaled societies | Soc 10 (`65` units), Soc 25 (`85` units), Soc 42 (`101` units) | Strictly scoped per society | A=`65`, B=`85`, C=`101`, zero cross-leak | **PASS** |
| `BFF-04` | Floor exceeding `total_floors` (`floor=99` in 5-floor Tower A) | Soc 10 / `building_id=1101` (`total_floors=5`) | Reject (`400`) | Returned **`HTTP 200`** & created `TA-9901` on Floor `99` | **FAIL (`R2-BUG-004A`)** |
| `BFF-07` | Adding unit inside deactivated building (`is_active=0`) | Soc 10 / Tower C (`1103`) | Reject (`400`) | Returned **`HTTP 200`** & created `TC-999` under inactive tower | **FAIL (`R2-BUG-004B`)** |
| `BLD-01` | Building-targeted notice visibility (`target_building_id=1101` Tower A) | Tower B resident (`TB-201`) calling `get_notices.php` | Hidden from Tower B | **`TowerB_sees=YES`** (`get_notices.php` ignores `target_building_id`) | **FAIL (`R2-BUG-002A`)** |
| `BLD-02` | Targeting another society's `building_id=2501` in notice | Soc A Admin targeting Soc B building | Reject (`400/404`) | Returned **`HTTP 201`** & created notice targeting `2501` | **FAIL (`R2-BUG-002B`)** |
| `USR-01` | Unassigned resident (`r2_noflat@soca.test`) saving delivery preapproval | No `sms_user_units` row | Reject (`400`) | Returned **`HTTP 201`** with **`stored_unit=101`** | **FAIL (`R2-BUG-006A`)** |
| `USR-02` | Unassigned resident triggering Emergency SOS | No `sms_user_units` row | Null / `Unassigned`, not fake unit `101` | Recorded **`unit_number='101'`** in `sms_emergency_alerts` | **FAIL (`R2-BUG-006B`)** |
| `MR-01` | Same-flat co-resident (`5102` tenant in `TA-101`) sees visitor logged to `5101` (`TA-101`) | Soc 10 / Tower A / `TA-101` | Co-resident sees & can approve | `seen=N`, `approveHTTP=404` | **FAIL (`R2-BUG-005`)** |
| `SRCH-01` | Directory pagination metadata for 60+ flat societies | Soc 10 `resident_directory.php` | Include `total`/`has_more` | Returns only `status,residents,buildings,page` (`LIMIT 20` cutoff hides rows >20) | **FAIL (`R2-BUG-010`)** |
| `SRCH-02` | Exact building code filtering (`building=A` vs `TA`) | Soc 10 Tower A (`Kabir` in `TB-201` excluded) | Excluded | Exact match, `TB-201` excluded | **PASS** |
