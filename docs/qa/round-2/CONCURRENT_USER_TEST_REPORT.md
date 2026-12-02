# Concurrent Multi-User Execution Report

All concurrency tests used simultaneous parallel HTTP `POST` execution via PHP `curl_multi_exec` against Apache/MySQL (`http://localhost/society_app/`).

---

| Test ID | Concurrent Scenario | Simultaneous Actors | Elapsed | Expected Outcome | Actual Outcome | Status |
|---|---|---|---|---|---|---|
| `CONC-01` | Two guards log visitors at different gates (`101` & `102`) simultaneously | `guard1@soca.test` (Gate `101`→`TA-101`) + `guard2@soca.test` (Gate `102`→`TB-201`) | `531.4 ms` | Both succeed (`201`, `201`) with correct `gate_id` & `resident_id` | `g1=201`, `g2=201`; 2 isolated rows created cleanly | **PASS** |
| `CONC-02` | **5 residents** book the **exact same exclusive facility slot** simultaneously (`16:00–17:00`) | 5 Society A residents (`TA-101`, `TA-302`, `TB-201`, `TB-404`, `TC-501`) | `732.0 ms` | Strictly 1 succeeds (`FOR UPDATE` row lock), 4 rejected (`409`) | `wins=1`, `db_rows=1` (zero double bookings!) | **PASS** |
| `CONC-05` | **3 simultaneous votes** by same resident on anonymous poll (`community_polls.php`) | `r2_tb_owner1@soca.test` × 3 parallel requests | `~400 ms` | Strictly 1 vote recorded (`200`), 2 blocked (`409` via `sms_poll_voters` PK/unique lock) | `codes=[200, 409, 409]`, `db_votes=1` | **PASS** |
| `CONC-03` | Simultaneous `Approve` + `Deny` requests on the SAME pending visitor | 2 parallel requests on `visitor_id` (`resident_handle_visitor_approval.php`) | `~400 ms` | Strictly 1 succeeds (`200`), loser receives `409 Conflict` | **Both returned `HTTP 200`** (`codes=[200, 200]`) because `rowCount()===0` branch emits `jsonSuccess(['message' => 'Visitor already ...'])` instead of `409`! | **FAIL (`R2-BUG-007`)** |
| `CONC-04` | Simultaneous `₹1000` full payments by Admin + Treasurer on the **SAME `₹1000` invoice** | `admin@soca.test` + `treasurer@soca.test` (`admin_financial_v2.php` `record_payment`) | `~500 ms` | Strictly 1 succeeds (`201`), second blocked (`409` already paid); `paid_amount = 1000.00` | **BOTH succeeded (`wins=2`, `201 Created`)!** Recorded **`paid_amount = 2000.00`** on a `₹1000.00` invoice (`balance_amount = 0.00`, 2 `sms_payments` rows = `₹1000` over-collection!) | **FAIL (`R2-BUG-001`)** |
