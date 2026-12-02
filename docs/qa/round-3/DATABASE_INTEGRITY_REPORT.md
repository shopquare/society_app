# Database Integrity Report — Round 3

Inspected live `securegate_v2` schemas and invariant counts (`scratch/r3_audit_part1.php` & `r3_audit_part2_apis_conc_db.php`).

## 1. Live Database Invariant Counts (`DB_STATE`: 4 Societies [10, 25, 42, 44], 13 Buildings, 251+ Units, 55+ Users)
| Integrity Check | SQL Condition Verified | Result | Status |
|---|---|---|---|
| **Orphan `sms_user_units` users** | `LEFT JOIN sms_users u ON uu.user_id=u.id WHERE u.id IS NULL` | `0` | **PASS** |
| **Orphan `sms_units` buildings** | `LEFT JOIN sms_buildings b ON un.building_id=b.id WHERE b.id IS NULL` | `0` | **PASS** |
| **Orphan `sms_invoices` residents** | `LEFT JOIN sms_users u ON i.resident_id=u.id WHERE u.id IS NULL` | `0` | **PASS** |
| **Cross-society `sms_user_units`** | `uu.society_id != u.society_id` | `0` | **PASS** |
| **Cross-society `sms_invoices`** | `i.society_id != u.society_id` | `0` | **PASS** |
| **Negative invoice balances/paid** | `balance_amount < 0 OR paid_amount < 0` | `0` | **PASS** |
| **Overpaid `sms_invoices` totals** | `paid_amount > amount + COALESCE(penalty_amount,0) + 0.01` | `0` | **PASS** |
| **`NULL` balance on unpaid bills** | `status IN ('Unpaid','Overdue') AND balance_amount IS NULL` | `0` | **PASS** |
| **Invoice vs Receipt `SUM(sms_payments)` mismatch** | `SUM(p.amount) > i.amount + penalty_amount` | **`1`** | **FAIL (`R3-BUG-004`)** |

## 2. Index & Schema Observations
- **Verified `EXPLAIN` (`sms_visitors`):** Query `WHERE society_id=10 AND entry_time BETWEEN ...` uses `key = idx_visitors_gate_entry` (`Using where; Using index`, `128` rows).
- **Missing Composite Index (`sms_invoices`):** `EXPLAIN SELECT id FROM sms_invoices WHERE society_id=10 ORDER BY due_date DESC LIMIT 100` reports `type: ALL`, `key: NULL`, `Extra: Using where; Using filesort` (`R3-BUG-010`).
- **Missing Vendor FK Scoping (`sms_vendor_payments` / `sms_society_expenses`):** Allows inserting `vendor_id` belonging to another `society_id` (`R3-BUG-007`).
- **Schema Mismatch (`marketplace_action.php` vs `sms_marketplace_reports`):** `sms_marketplace_reports` has `(id, society_id, listing_id, reporter_id, reason, status, created_at)` — `marketplace_action.php` attempts `reported_by` without `society_id` (`R3-BUG-002`).
