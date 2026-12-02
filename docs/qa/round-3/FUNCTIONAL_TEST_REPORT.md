# Round 3 Functional Test Report

Tested across Society A (`10`), Society B (`25`), and Society C (`42`) via `scratch/r3_audit_part1.php`, `scratch/r3_audit_part2_apis_conc_db.php`, `scratch/r3_audit_part2b.php`, `scratch/r3_audit_part2c.php`, and `scratch/r3_chromium_ui2.py`.

| Module | Workflow Tested | Result | HTTP / Observed Output | Notes |
|---|---|---|---|---|
| **Onboarding** | Self-service `/api/register_society.php` | **PASS** | `HTTP 201` (`society_id=44`, `R383024`) | Creates society, admin, gate, Tower A cleanly |
| **Auth** | `login.php` (`remember=false/true`) & `logout.php` | **PASS** | `tFalse=0`, `tTrue=1`, `tAfterLogout=0` | Session & persistent token lifecycle verified |
| **Auth Rate Limit** | 16 logins across 2 accounts from localhost | **PASS** | Zero `429` cross-user lockout | `sha1(ip\|email)` isolation works |
| **Verify Society** | `GET/POST /api/verify_society.php` | **PASS** | `GET=405`; valid `POST` verified in registration flow | Rejects non-POST methods |
| **Buildings/Flats** | Create/Edit Building & Unit (`TA` -> `R3T`) | **PASS** | `create=200`, `edit=200`, `unit=200` | `delete_building` / `delete_unit` unsupported (`400`, uses `is_active=0`) |
| **Notices** | Targeted building notice & resident read | **PASS** | `201` created; Tower B hidden (`tbSees=NO`) | Works across towers |
| **Visitors & PIN** | Walk-in log, co-resident view/approve, exit | **PASS** | `log=201`, `coSees=Y`, `exit=200` | Co-residents share approval workflow |
| **Delivery & SOS** | Unassigned preapproval & unassigned SOS | **PASS** | Preapproval rejected `400`; SOS stored `'Unassigned'` | Fake `'101'` eliminated |
| **Complaints** | Submit complaint + XSS/SQLi payload + admin list | **PASS** | `add=201`, `list=200` | Parameterized safely |
| **Polls** | Create poll + CSV export | **PASS** | `create=201`, `csvOk=200` | Results isolated per society |
| **Discussions** | Create topic -> Report -> Moderation remove | **PASS** | `create=201`, `report=200`, `modPost=200` (`Removed`) | `BUG-007` full lifecycle verified |
| **Moderation UI** | `/admin/moderation` page + JSON GET | **PASS** | `HTTP 200` (`stillLoading=false`) | Renders marketplace/forum/service/KYC queues |
| **Reports** | `security_activity`, `gate_handovers`, CSV/PDF | **PASS** | Both `HTTP 200` | All 5 report types operational |
| **Directory** | Search, building filter, Page 1 & Page 2 API | **PASS** | `200`, batched family members, pagination keys | UI pagination renders `Total 12 resident(s)` |
| **Marketplace (Create)** | `POST /api/marketplace_create_listing.php` | **PASS** | `HTTP 200`, `listing_id=2` | Fixed schema insert works |
| **Marketplace (Search)** | `GET /api/marketplace_get_listings.php?search=Table` | **FAIL** | **`HTTP 500`** `Unable to load marketplace listings.` | **`R3-BUG-001`** (`:search` bound twice) |
| **Marketplace (Report)** | `POST /api/marketplace_action.php` (`action=report`) | **FAIL** | **`HTTP 500`** `Unable to process marketplace action.` | **`R3-BUG-002`** (`reported_by` + missing `society_id`) |
| **Ad Submission (Upload)** | `POST /api/resident_submit_ad.php` with invalid image bytes | **FAIL** | **`HTTP 200`** accepted `<html><script>...` as `.jpg` | **`R3-BUG-003`** (non-image upload bypass) |
| **Resident Pay (Overpay)** | `POST /api/resident_payments.php` (`amount=50000` on `500` bill) | **FAIL** | **`HTTP 201`** `invPaid=500.00`, `receiptAmt=50000` | **`R3-BUG-004`** (receipt/ledger mismatch) |
| **Financial v1 vs v2 KPIs** | Partial pay ₹400 on ₹1000 bill; compare v1 & v2 KPI | **FAIL** | `v1Collected` omits ₹400 partial (`admin_get_invoices` lacks `paid_amount`) | **`R3-BUG-008`** |
| **Events/L&F/Sug/Fac/Doc/Svc** | Core GET/POST flows across Society A/B | **PASS** | All `HTTP 200/201` | Operational |
| **Incidents & Vehicles** | Report incident, register plate, lookup | **PASS** | `inc=201`, `veh=201` | Operational |
