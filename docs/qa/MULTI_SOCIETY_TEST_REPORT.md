# Multi-Society & Cross-Tenant Isolation Test Report

**Test Dataset (Non-Sequential IDs):**
- **Society A (`id = 10`):** Sunshine Residency (`SUN010`) — Pune
- **Society B (`id = 25`):** Green Valley Apartments (`GRN025`) — Bengaluru
- **Society C (`id = 42`):** Royal Heights (`ROY042`) — Mumbai

Testing intentionally avoided sequential `id = 1` / `2` / `3` assumptions (assigning `id = 1` to Society A's non-platform Admin and `id = 900` to Platform Super Admin) to surface hardcoded ID assumptions and cross-tenant IDOR bugs.

---

## Cross-Society Attack & Isolation Test Matrix

| Test ID | Attacker (Actor / Society) | Target Resource (Society) | Vector / Payload | Expected | Actual Result | Verdict |
|---|---|---|---|---|---|---|
| `SEC-03` | Society A Admin (`id=1`, `is_platform_admin=0`, Soc A) | Platform Admin (`platform_admin.php`) | `GET /api/platform_admin.php` | `403 Forbidden` | Returned **`200 OK`** with KPIs & all societies (`permissions.php` hardcodes `userId===1`) | **FAIL (Critical)** |
| `SEC-04` | Society B Admin (`id=2501`, `is_platform_admin=0`, Soc B) | Platform Admin (`platform_admin.php`) | `GET /api/platform_admin.php` | `403 Forbidden` | `HTTP 403` | **PASS** |
| `FIN-01` | Society B Treasurer (`id=2504`, Soc B) | Soc A Invoice & Resident (`admin_financial_v2.php`) | `POST action=record_payment` with `invoice_id=<SocA>`, `resident_id=1021` | `403 / 404 Rejected` | Returned **`201 Created`**, inserted payment in `sms_payments` & notified Soc A resident | **FAIL (Critical)** |
| `FIN-RES` | Society B Resident (`res1@socb.test`) | Soc A Invoice (`resident_pay_invoice.php`) | `POST invoice_id=<SocA>` | `400 / 404` | `HTTP 400` (blocked cleanly) | **PASS** |
| `ADS-03` | Society B Admin (`admin@socb.test`) | Soc A Resident Paid Ad (`admin_manage_ads.php`) | `POST action=verify_payment`, `ad_id=<SocA>`, `decision=Rejected` | `404 / 403` | Returned **`200 OK`**; `UPDATE sms_advertisement_payments WHERE ad_id = :id` lacks `society_id` | **FAIL (Critical)** |
| `ADS-04` | Society B Admin (`admin@socb.test`) | Global SaaS Packages (`admin_manage_company_ads.php`) | `POST action=save_package`, `package_id=1`, `price=1.00` | `403 Forbidden` | Returned **`200 OK`** and altered platform price to `₹1.00` | **FAIL (Critical)** |
| `ADS-01` | Society B Admin (`admin@socb.test`) | Soc A Company Ad (`admin_manage_company_ads.php`) | `POST action=toggle_status`, `ad_id=7`, `new_status=Paused` | `404 Not Found` | Returned **`200 OK`** & logged audit under Soc B (zero `rowCount()` check) | **FAIL (High)** |
| `ADS-02` | Society B Resident (`res1@socb.test`) | Soc A Ad Analytics (`track_ad_event.php`) | `POST ad_id=7`, `event_type=click` | `403 / Ignored` | Returned **`200 OK`** and incremented `clicks_count=1` on Soc A's ad | **FAIL (Medium)** |
| `SOS-01` | Society B Guard (`guard1@socb.test`) | Soc A Fire Emergency (`guard_acknowledge_emergency.php`) | `POST alert_id=<SocA>`, `status=Acknowledged` | `404 Not Found` | Returned **`200 OK`** + wrote fake audit log under Soc B (`rowCount()` unchecked) | **FAIL (High)** |
| `ROLE-UI` | Society A Admin (`admin@soca.test`) | Platform Owner (`id=900`, `platform@securegate.test`) | `GET /admin/roles` (`api/admin_manage_roles.php`) | Hidden or scoped safely | `platform@securegate.test` listed inside Society A's Committee & Admin table (`society_id=10`) | **FAIL (Medium)** |
| `ADM-USR` | Society B Admin (`admin@socb.test`) | Soc A Pending User (`admin_update_status.php`) | `POST user_id=<SocA>` | `403 / 404` | Blocked cleanly | **PASS** |
| `GATE-01` | Society A Admin (`admin@soca.test`) | Assign Soc B Guard to Soc A Gate | `POST admin_manage_gates.php?action=assign_guard` | `400 / 404` | Blocked cleanly (`HTTP 400+`) | **PASS** |
| `NOTC-01` | Soc A / B / C Residents | Society Notices (`get_notices.php`) | `GET` across 3 societies | Strictly scoped | Each society sees only own notices | **PASS** |
| `CMP-01` | Society B Admin | Soc A Complaint (`admin_update_complaint.php`) | `POST complaint_id=<SocA>` | `404 Not Found` | `HTTP 404` | **PASS** |
| `FAC-01` | Society B Resident | Soc A Facility (`resident_facility_booking.php`) | `POST facility_id=<SocA>` | `400 / 404` | `HTTP 400` | **PASS** |
| `POL-01` | Society B Resident | Soc A Poll (`community_polls.php`) | `POST cast_vote poll_id=<SocA>` | `400 / 404` | `HTTP 400` | **PASS** |
| `EVT-01` | Society B Resident | Soc A Event (`community_events.php`) | `POST register event_id=<SocA>` | `400 / 404` | `HTTP 400` | **PASS** |
| `LF-01` | Society B Resident | Soc A Lost Item (`community_lost_found.php`) | `POST submit_claim item_id=<SocA>` | `404 Not Found` | `HTTP 404` | **PASS** |
| `DOC-01` | Society B Admin & Soc A Resident | Soc A `Committee_Only` Doc (`documents_office.php`) | `GET` & `POST process_request` | Hidden / `404` | Hidden from both; `404` on cross-society request | **PASS** |
| `PIN-01` | Society B Guard | Soc A 6-digit Guest PIN (`guard_verify_pin.php`) | `POST pin_code=<SocA>` | `404 Not Found` | `HTTP 404` | **PASS** |
| `VIS-01` | Society B Resident & Soc A Res2 | Soc A Visitor Approval & Photo (`get_visitor_photo.php`) | `GET file=<SocA>`, `POST approve/exit` | `403 / 400 / 404` | Photo `403`, Approval `400/404`, Exit `400` | **PASS** |
| `HO-01` | Society B Guard & Soc A Guard 2 | Soc A Gate Handover (`guard_handover.php`) | `POST acknowledge_handover` | `403 / 404` | `HTTP 404` (Soc B) & `403` (Guard 2 on Guard 1's gate) | **PASS** |
| `DIR-01` | Society A / B Residents | Resident Directory (`resident_directory.php`) | `GET` | Strictly scoped | Zero cross-society directory leakage | **PASS** |
