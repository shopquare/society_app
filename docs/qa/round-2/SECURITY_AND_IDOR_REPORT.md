# Round 2 Security & IDOR Assessment Report

Combines Round 2 hierarchy/concurrency IDOR checks with verified Round 1 security status.

---

## 1. Round 2 Security & Isolation Bugs Discovered

1. **`R2-BUG-001` (Critical — Financial Race / Over-Collection):** Concurrent `admin_financial_v2.php?action=record_payment` allows simultaneous payments on the same invoice (`paid_amount` doubled to `₹2000.00` on `₹1000.00` bill, zero check against `status = 'Paid'` or remaining `balance_amount`).
2. **`R2-BUG-002` (High — Cross-Society Building IDOR & Tower Notice Leak):**
   - `admin_create_notice.php` accepts arbitrary `target_building_id` belonging to another society (`id = 2501`, Soc B) without ownership verification.
   - `get_notices.php` omits `target_building_id` filtering completely, exposing Tower A-only notices to Tower B & Tower C residents.
3. **`R2-BUG-003` (High — Silent Cross-Society Building Update):** `admin_manage_buildings.php` returns `HTTP 200 "Building saved successfully."` when passed another society's `building_id` (`2501`) instead of `404`.
4. **`R2-BUG-006` (High — Unassigned Resident Spoofing Flat `'101'`):** Unassigned users (`5107`) bypass flat ownership check and attach delivery preapprovals and Emergency SOS alerts to `unit_number = '101'`.

---

## 2. Round 2 Security Checks Passed

- `BFF-06`: Creating a flat under another society's `building_id` denied (`404 Building not found in your society.`).
- `CF-01`: Cross-flat `DELETE /api/resident_vehicles.php` denied (`404`).
- `CF-02`: Cross-flat `DELETE /api/resident_manage_family.php` denied (`404`).
- `CF-03`: Cross-flat `POST /api/resident_payments.php` denied (`400`).
- `CF-04`: Cross-flat `POST /api/resident_facility_booking.php?action=cancel` denied (`400`).
- `CF-05`: Cross-flat `Resident_Private` document visibility blocked cleanly.
- `MG-01`: Guard denied accessing another gate within same society (`403`).
- `RBAC-R2`: Resident denied `admin_moderation_center.php` (`403`) & `admin_manage_buildings.php` (`403`) — cannot alter own flat assignment.

---

## 3. Round 1 Critical Security Carryover (Unfixed Pending Approval)
`BUG-001` (`id=1` Platform Admin escalation), `BUG-002` (unauthenticated `/api/migrate.php`), `BUG-003` (cross-society `record_payment`), `BUG-004` (`verify_payment` & global `save_package`), `BUG-012` (legacy RBAC bypass), `BUG-013` (missing CSRF on `resident_vehicles`/`guard_parcels`/`guard_lookup_vehicle`).
