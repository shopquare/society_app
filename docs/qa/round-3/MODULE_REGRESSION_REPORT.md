# Module Regression Report — Round 3

Comprehensive status across all SecureGate modules after remediation:

| # | Module | Create / Trigger | View / Read | Search / Filter / Paging | Isolation / RBAC | Status |
|---|---|---|---|---|---|---|
| 1 | Authentication & Session Tokens | PASS (`login`/`logout`/`remember`) | PASS | — | PASS (`sha1(ip\|email)` throttle) | **PASS** |
| 2 | Society Onboarding (`/register-society`) | PASS (`HTTP 201`) | PASS (`1 gate`) | — | PASS (code uniqueness `409`) | **PASS** |
| 3 | Resident Self-Registration (`/register`) | PASS (`ZZ-999` rejected `400`) | PASS | — | PASS (`verify_society`) | **PASS** |
| 4 | Platform Command Center | — | PASS (`HTTP 200` Chrome) | — | PASS (`saas.platform` enforced) | **PASS** |
| 5 | Buildings, Floors & Flats | PASS (`create`/`edit`/`deactivate`) | PASS (Chrome filters work) | PASS (`Tower`/`Floor`/`Unit` filter) | PASS (`404`/`409`/`400`) | **PASS** |
| 6 | Roles & Permissions | PASS (`admins` list hides platform) | PASS (`Super Admin: 1`) | — | **PARTIAL** (`admin_get_stats` / `admin_get_society` `[1,2]`) | **PARTIAL (`BUG-012`)** |
| 7 | Notices & Announcements | PASS | PASS | PASS (`target_building_id` filter) | PASS | **PASS** |
| 8 | Visitors, Co-Residents & PIN Passes | PASS | PASS (co-residents share) | PASS | PASS (`CONC` `[200,409]`) | **PASS** |
| 9 | Multi-Gate & Guard Terminal | PASS (`log_visitor`, `exit`) | PASS (no `403` stale gate) | PASS | PASS (`guard` restricted to gate) | **PASS** |
| 10 | Gate Handover & Security Incidents | PASS (`create`/`update`) | PASS | — | PASS (`403`/`404` cross-soc) | **PASS** |
| 11 | Emergency SOS Alerts | PASS (`'Unassigned'` safe) | PASS | — | PASS (`404` cross-soc ack) | **PASS** |
| 12 | Complaints & Suggestions | PASS | PASS | — | PASS (`community.moderate`) | **PASS** |
| 13 | Polls & Voting + CSV | PASS | PASS | — | PASS (`404` cross-soc export) | **PASS** |
| 14 | Events & Lost & Found | PASS | PASS | — | PASS | **PASS** |
| 15 | Society Discussions & Moderation | PASS (`BUG-007` verified) | PASS | — | **FAIL** (`R3-BUG-005`, `R3-BUG-006`) | **FAIL** |
| 16 | Resident Directory | — | PASS (`12` residents) | PASS (pagination UI + batched query) | PASS | **PASS** |
| 17 | Facilities & Slot Booking | PASS | PASS | — | PASS | **PASS** |
| 18 | Finance v2 & Accounting | PASS (v2 `CONC` fixed) | **PARTIAL** (`R3-BUG-008` v1 KPI) | — | **FAIL** (`R3-BUG-004` receipt, `R3-BUG-007` vendor IDOR) | **FAIL** |
| 19 | Marketplace | Create PASS (`listing_id=2`) | **FAIL** (`R3-BUG-001` search 500) | **FAIL** (`R3-BUG-001`) | **FAIL** (`R3-BUG-002` report 500) | **FAIL** |
| 20 | Local Services Directory | PASS | PASS | — | Minor missing `rowCount()` on updates (`R3-BUG-010`) | **PASS (minor)** |
| 21 | Advertisements & Analytics | **FAIL** (`R3-BUG-003` upload) | PASS | — | PASS (`verify_payment`/`save_package`/`track` secured) | **FAIL** |
| 22 | Digital Document Office & Vault | PASS | PASS | — | PASS (`APP_KEY` HMAC, `403` traversal) | **PASS** |
| 23 | Reports & Exports | PASS (`5/5` JSON, CSV, PDF) | PASS | PASS | PASS (`reports.view`) | **PASS** |
| 24 | Notifications & Broadcast | PASS | PASS | — | PASS | **PASS** |
| 25 | PWA (`manifest.json` & `sw.js`) | — | PASS (`200`, valid JSON & 3.5 KB SW) | — | — | **PASS** |
| 26 | Android App (`android/` Kotlin WebView) | Verified code (`GatePollingService.kt`, `NotificationActionReceiver.kt`) calls `resident_handle_visitor_approval` cleanly | — | — | Runtime emulator execution blocked (no AVD running) | **BLOCKED (runtime)** |
