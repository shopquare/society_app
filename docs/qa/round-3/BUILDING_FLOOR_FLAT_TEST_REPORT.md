# Building, Floor & Flat Hierarchy Test Report — Round 3

Tested on Society A (`10`: 3 towers, 15 tower-floors, 65 total units), Society B (`25`: 2 towers, 16 tower-floors, 85 units), Society C (`42`: 4 blocks, 16 block-floors, 101 units), and temporary structure `R3T` (cleaned after test).

| Scenario | API / UI Tested | Expected | Actual Result | Status |
|---|---|---|---|---|
| **Create Building (`R3T`)** | `POST /api/admin_manage_buildings.php` (`save_building`) | `200`, `id` returned | `HTTP 200` (`id=4206`) | **PASS** |
| **Edit Building (`R3T`)** | `save_building` with `id=4206`, `total_floors=6` | `200` updated | `HTTP 200` | **PASS** |
| **Duplicate `building_code`** | `save_building` with `building_code='TA'` | `409 Conflict` | `HTTP 409` | **PASS** |
| **Deactivate Building** | `save_building` with `is_active=0` | `200`, blocks unit add | `HTTP 200`; subsequent unit add `HTTP 400` | **PASS** |
| **Delete Building / Unit** | `action='delete_building'` / `'delete_unit'` | Delete or explicit unsupported | `HTTP 400 Unknown building action.` (soft deactivation via `is_active=0` used) | **PASS (by design)** |
| **Create Flat (`R3T-501`)** | `save_unit` on `R3T` floor `5` | `200` | `HTTP 200` | **PASS** |
| **Edit Flat (`R3T-501`)** | `save_unit` changing `area_sqft=1500`, `status='Occupied'` | `200` | `HTTP 200` | **PASS** |
| **Duplicate `unit_number`** | `save_unit` with `'TA-101'` | `409 Conflict` | `HTTP 409` | **PASS** |
| **Floor > Building `total_floors`** | `save_unit` on Tower A (`total_floors=5`) floor `99` | `400 Bad Request` | `HTTP 400 Floor number (99) exceeds building capacity of 5` | **PASS** |
| **Cross-Society Building/Unit** | Soc A Admin edits `id=2501` / saves unit under `2501` | `404 Not Found` | `HTTP 404 Building not found in your society.` | **PASS** |
| **Building-Targeted Notices** | Tower A notice (`1101`) read by Tower B owner (`TB-201`) | Hidden from Tower B | `tbSees=NO` | **PASS** |
| **Shared-Flat Co-Residents** | `5102` (Tenant in `TA-101`) views & decides `5101`'s visitor | Allowed | `coSees=Y`, `approve=200` | **PASS** |
| **Unassigned User Safety** | `r2_noflat@soca.test` delivery & SOS | No fake `'101'` | Preapproval `HTTP 400`, SOS `unit_number='Unassigned'` | **PASS** |
| **Self-Registration Unit Check** | `POST /api/register.php` with `ZZ-999` in Soc 10 | `400` rejected | `HTTP 400` not registered in unit registry | **PASS** |
| **UI Filter & Edit Controls** | `/admin/buildings` Chromium DOM check | Tower filter changes count; Edit/Deactivate shown | `totalBefore=65` -> `afterTower=5`, `hasEditBld=true`, `hasEditUnit=true` | **PASS** |
| **Cross-Soc Tenancy KYC Update** | Soc B Admin targets Soc A `unit_link_id` | `404 Not Found` | **`HTTP 200`** silent success + audit entry | **FAIL (`R3-BUG-005`)** |
