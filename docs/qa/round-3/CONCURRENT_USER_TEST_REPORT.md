# Concurrent Multi-User Test Report — Round 3

Executed simultaneous `curl_multi_exec` parallel HTTP races against Apache + MySQL (`securegate_v2`).

| Test ID | Scenario | Actors | Expected | Observed HTTP Codes | DB Integrity Outcome | Status |
|---|---|---|---|---|---|---|
| `CONC-FIN-V2` | Two simultaneous full ₹1000 payments via `admin_financial_v2.php` on same ₹1000 invoice (`R2-BUG-001` retest) | Admin + Treasurer | Winner `201`, loser `409`; `paid_amount = 1000.00` | `[201, 409]` | `amount=1000.00, paid_amount=1000.00, balance_amount=0.00, status='Paid'` | **PASS** |
| `CONC-VIS-DEC` | Simultaneous `Approve` & `Deny` on same pending visitor by flat co-residents (`R2-BUG-007` retest) | `5101` + `5102` (`TA-101`) | Winner `200`, loser `409` | `[200, 409]` | Single status transition persisted | **PASS** |
| `CONC-VIS-EXIT` | Two guards simultaneously call `guard_visitor_exit.php` on same `Entered` visitor | Guard 1 + Guard 2 | Strictly 1 exits (`200`), 1 rejected (`400`) | `[200, 400]` | Single `exit_time` recorded cleanly | **PASS** |
| `CONC-RES-PAY` | Two parallel ₹1000 resident UPI payments via `resident_payments.php` on same ₹1000 bill | `5101` × 2 parallel requests | Strictly 1 `201`, loser rejected (`400`) | `[201, 400]` | `payments_created=1`, zero duplicate receipts (`FOR UPDATE` held) | **PASS** |

*(Also note Round 2 concurrency checks `CONC-02` 5-way facility slot booking & `CONC-05` 3-way poll vote locking remain enforced at DB/row-lock level.)*
