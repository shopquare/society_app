# Database Relationship & Hierarchy Integrity Report

**Database Inspected:** `securegate_v2` (82 tables, all `InnoDB`, 101 FK constraints).

---

## 1. Hierarchy Relationship Map & Structural Gaps

| Link | DB Mechanism | Integrity Finding |
|---|---|---|
| `sms_buildings.society_id → sms_societies.id` | InnoDB FK (`ON DELETE CASCADE`) + `UNIQUE (society_id, building_code)` | Solid at DB level; **API gap (`R2-BUG-008A`)**: duplicate `building_code` throws uncaught SQL `1062` → **HTTP 500** instead of `409` |
| `sms_units.building_id → sms_buildings.id` | InnoDB FK (`ON DELETE CASCADE`) + `UNIQUE (society_id, unit_number)` | **Missing validation (`R2-BUG-004`)**: DB allows `floor_number = 99` on `total_floors = 5` building and allows new units on `is_active = 0` building; **API gap (`R2-BUG-008B`)**: duplicate `unit_number` → **HTTP 500** |
| `sms_floors` | **No table exists** | Floors exist only as integer `sms_units.floor_number` (`0..150`) and `sms_buildings.total_floors` |
| `sms_user_units.unit_number → sms_units` | **NO FOREIGN KEY** (`VARCHAR(20)` free text) | Residents can hold arbitrary `unit_number` values with no matching `sms_units` / `building_id`; breaks strict floor/building reporting when unit strings differ (`'101'` vs `'TA-101'`) |
| `sms_notices.target_building_id → sms_buildings.id` | Nullable column, **no cross-society validation (`R2-BUG-002B`)** | Soc A admin inserted `notice_id=6` referencing Soc B's `building_id = 2501` (`HTTP 201`) |
| `sms_invoices` concurrent balance | No check constraint preventing `paid_amount > amount + penalty` | **`R2-BUG-001`**: Concurrent `record_payment` inserted `₹2000` paid against `₹1000` invoice |
| Unassigned resident unit fallback | Hardcoded `'101'` string in PHP | **`R2-BUG-006`**: `resident_save_delivery_preapproval.php` and `resident_trigger_emergency.php` wrote `unit_number = '101'` for resident `5107` who owns zero units |
| Co-resident visitor mapping | `sms_visitors.resident_id` (single user ID, not flat ID) | **`R2-BUG-005`**: Flat `TA-101` co-resident `5102` blocked from viewing/approving visitor logged to `5101` |

---

## 2. Live Dataset Counts Observed Post-Execution

- `societies_r2`: `3` (`10`, `25`, `42`)
- `buildings_r2`: `9` (`1101..1103`, `2501..2502`, `4201..4204`)
- `floors_r2_sum`: `47` (`3×5 + 2×8 + 4×4`)
- `units_r2`: `236` (`60 + 80 + 96`)
- `users_3soc`: `55`
- `visitors_socA`: `127`
- `invoices_socA`: `108`
