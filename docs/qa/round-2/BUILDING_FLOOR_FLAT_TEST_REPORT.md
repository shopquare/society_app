# Building, Floor & Flat CRUD Test Report

Tested `api/admin_manage_buildings.php` and `modules/admin/buildings.php` across all **9 buildings**, **47 building-floors**, and **236 flats**.

---

## 1. Functional CRUD Matrix

| Entity | Operation | API Support | UI Support (`modules/admin/buildings.php`) | Test Result & Notes |
|---|---|---|---|---|
| **Building / Tower** | Create (`save_building`, `id=0`) | Yes | Yes | **PASS** on valid input; **FAIL (`R2-BUG-008A`)** on duplicate `building_code` → returns **HTTP 500** instead of `409 Conflict` |
| **Building / Tower** | Edit (`save_building`, `id>0`) | Yes | **No UI controls** | API works for own society; **`R2-BUG-003`:** returns **silent `HTTP 200`** on other society's `id`; UI lacks Edit button |
| **Building / Tower** | Activate / Deactivate (`is_active=0/1`) | Yes | **No UI toggle** | Deactivated `Tower C` accepted new flat (`TC-999`) (`R2-BUG-004B`) |
| **Building / Tower** | Delete Building | **Not Implemented** | **Not Implemented** | No delete action exists |
| **Floor** | Dedicated Floor CRUD (`add/edit/delete`) | **No `sms_floors` entity** | **Not Implemented** | Modeled only as `total_floors` + unit `floor_number` |
| **Floor** | Floor Range Enforcement | Missing | HTML `min="0"` only | **`R2-BUG-004A`:** Server accepted `floor_number=99` on a 5-floor building (`total_floors=5`)! Ground floor `floor_number=0` allowed (`max(0, min(150, ...))`) |
| **Flat / Unit** | Create (`save_unit`, `id=0`) | Yes | Yes | Works for valid inputs; **FAIL (`R2-BUG-008B`)** on duplicate `unit_number` → **HTTP 500** instead of `409` |
| **Flat / Unit** | Edit / Status (`Occupied`/`Vacant`/`Maintenance`) | Yes (`id>0`) | **No Edit / Status UI** | UI form always creates (`id` omitted) and omits `status` selector |
| **Flat / Unit** | Reassign / Move-Out Occupant | `admin_moderation_center.php` (`update_tenancy_verification`) | `/admin/moderation` (broken by `BUG-007`) | API `update_tenancy_verification` supports `Moved_Out`, but `/admin/moderation` page crashes with HTTP 500 on load (`BUG-007`) |
| **Flat / Unit** | Flat Dropdowns & Table at Scale (`60`–`96` flats) | `GET /api/admin_manage_buildings.php` | Renders full list (`327–433ms` API) | Loads cleanly with zero pagination (`R2-BUG-011` minor scalability note for 500+ flats) |
