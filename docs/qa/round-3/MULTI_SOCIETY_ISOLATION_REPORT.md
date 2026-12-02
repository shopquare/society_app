# Multi-Society Isolation Report — Round 3

Tested across Sunshine Residency (`society_id = 10`), Green Valley Apartments (`society_id = 25`), and Royal Heights (`society_id = 42`).

| Target Resource | Attacker Context | Expected Result | Actual Result | Status |
|---|---|---|---|---|
| **Platform Admin API** | Soc A Admin (`id=1`, `is_platform_admin=0`) `GET /api/platform_admin.php` | `403 Forbidden` | `HTTP 403` | **PASS** |
| **Finance v2 (`record_payment`)** | Soc B Admin targets Soc A resident & invoice | `404 Not Found` | `HTTP 404` | **PASS** |
| **Ad Payment Verify** | Soc B Admin calls `verify_payment` on Soc A ad | `404 Not Found` | `HTTP 404` | **PASS** |
| **Global Ad Package** | Soc B Admin calls `save_package` | `403 Forbidden` | `HTTP 403` | **PASS** |
| **Ad Click Tracking** | Soc B Resident calls `track_ad_event.php` on Soc A ad | `403 Forbidden` | `HTTP 403` | **PASS** |
| **Emergency SOS Ack** | Soc B Guard calls `guard_acknowledge_emergency` on Soc A alert | `404 Not Found` | `HTTP 404` | **PASS** |
| **Targeted Notices** | Soc A Admin targets Soc B `building_id=2501` | `404 Not Found` | `HTTP 404` | **PASS** |
| **Buildings & Units** | Soc A Admin edits `2501` / creates flat under `2501` | `404 Not Found` | `HTTP 404` / `404` | **PASS** |
| **Guard Visitor Log** | Soc A Guard logs visitor to Soc B resident | `400/404` rejected | `HTTP 400` `Destination resident not found` | **PASS** |
| **Polls Export CSV** | Soc B Admin exports Soc A `poll_id` CSV | `404 Not Found` | `HTTP 404` | **PASS** |
| **Vehicle Lookup** | Soc B Guard searches Soc A plate `MH14R301` | `matched=false` | `matched=NO` | **PASS** |
| **Incidents Update** | Soc B Admin resolves Soc A `incident_id` | `403/404` rejected | `HTTP 403` | **PASS** |
| **Moderation Center KYC** | Soc B Admin calls `update_tenancy_verification` on Soc A `unit_link_id` | `404 Not Found` | **`HTTP 200`** `"Occupancy verification updated cleanly."` + audit log written in Soc B | **FAIL (`R3-BUG-005`)** |
| **Discussions Report** | Soc B Resident reports Soc A `discussion_id` | `404 Not Found` | **`HTTP 200`** inserts report referencing Soc A post into Soc B | **FAIL (`R3-BUG-006`)** |
| **Discussions Restrict User** | Soc B Admin executes `restrict_user` targeting Soc A `user_id` | `404 Not Found` | **`HTTP 200`** inserts restriction on Soc A user under Soc B | **FAIL (`R3-BUG-006`)** |
| **Discussions Moderate Pin** | Soc B Admin calls `pin_post` on Soc A `discussion_id` | `404 Not Found` | **`HTTP 200`** `"Moderation action completed."` + audit log | **FAIL (`R3-BUG-006`)** |
| **Accounting Vendor Payment** | Soc B Admin executes `record_vendor_payment` with Soc A `vendor_id` | `404 Not Found` | **`HTTP 201 Created`** links Soc A `vendor_id` into Soc B | **FAIL (`R3-BUG-007`)** |
| **Accounting Add Expense** | Soc B Admin executes `add_expense` with Soc A `vendor_id` | `404 Not Found` | **`HTTP 201 Created`** links Soc A `vendor_id` into Soc B | **FAIL (`R3-BUG-007`)** |
