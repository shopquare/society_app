# Database & Transaction Fix Report

## 1. Concurrency & Locking Fixes
- **`R2-BUG-001` (`api/admin_financial_v2.php` — `record_payment`)**:
  - **Before:** Inserted into `sms_payments` first, then locked `sms_invoices ... FOR UPDATE`, permitting parallel `record_payment` calls on a single `₹1000` invoice to insert two receipts and set `paid_amount = 2000.00`.
  - **After:** Opens transaction, validates resident tenancy, locks `sms_invoices ... FOR UPDATE` **first**, verifies `!Paid` and `!overpayment`, then inserts `sms_payments` and updates `sms_invoices`. Verified by `CONC-04` (`wins=1`, `paid_amount=1000.00`, `balance_amount=0.00`, `status='Paid'`).
- **`R2-BUG-007` (`api/resident_handle_visitor_approval.php`, `api/update_visitor_status.php`)**:
  - **Before:** Parallel `Approve` + `Deny` calls both returned `HTTP 200` because losing thread fell through to `jsonSuccess()`.
  - **After:** Acquires transactional `SELECT ... FROM sms_visitors ... FOR UPDATE`; conflicting transitions (`visitor_status !== $newStatus`) fail with `HTTP 409 Conflict`. Verified by `CONC-03` (`wins=1`, `codes=[200, 409]`).

## 2. Financial Sync & Schema Mismatch Repairs
- **`BUG-011` & `BUG-010` (`api/resident_pay_invoice.php`, `api/admin_create_invoice.php`)**:
  - Legacy `admin_create_invoice.php` now populates `unit_number`, `base_amount`, and `balance_amount` upon bill generation instead of leaving `balance_amount = NULL`.
  - Legacy `resident_pay_invoice.php` wraps payment in a transaction with `FOR UPDATE`, creates a corresponding `sms_payments` receipt, and updates `paid_amount = amount + penalty_amount`, `balance_amount = 0.00`, and `status = 'Paid'`.
- **`BUG-006` (`api/marketplace_create_listing.php`)**: Fixed `INSERT` columns (`unit_number`, `item_condition`, `contact_number`) matching `sms_marketplace_listings` schema (`MKT-01` now creates listings cleanly).
- **`BUG-007` (`api/admin_moderation_center.php`)**: Replaced nonexistent `dr.discussion_id` / `dr.reported_by` with `dr.target_id` (+ `dr.target_type`) and `dr.reporter_id`.
- **`BUG-008` (`api/admin_reports.php`)**: Fixed `security_activity` (`visitor_tag`/`purpose`, joined `sms_user_units.unit_number`, `entry_time`) and `gate_handovers` (`handover_type = 'Emergency'`, `started_at`).
- **`BUG-005` (`api/register_society.php`)**: Fixed onboarding inserts into `sms_gates` (`gate_type='Main'`, `open_time`, `close_time`) and `sms_buildings` (`building_code`).
- **`R2-BUG-008` (`api/admin_manage_buildings.php`)**: Pre-checked unique `building_code` and `unit_number` within `society_id` to return `409 Conflict` instead of SQL `1062` HTTP 500.

## 3. Performance & Query Optimization
- **`R2-BUG-009` (`includes/db_migrator.php`)**:
  - Replaced unconditional per-request DDL/metadata scans (`~80` `SHOW TABLES`/`SHOW COLUMNS`/`CREATE TABLE IF NOT EXISTS` statements) with a fast primary-key version check in `sms_schema_versions` (`2026_11_27_v2_r2`) plus in-process flag.
  - Observed SSR latency improvements via `r2_ui_http_probe.php`: `/admin/buildings` `1523ms -> 58.6ms`, `/admin/financials` `2794ms -> 37.9ms`, `/resident/directory` `3867ms -> 23.8ms`, `/guard/dashboard` `2546ms -> 40.1ms`.
- **`R2-BUG-010` (`api/resident_directory.php`)**:
  - Eliminated N+1 per-resident `sms_family_members` query via one batched `IN (...)` query and added a `COUNT(*)` query for server-side pagination metadata (`total`, `per_page`, `total_pages`, `has_more`).
- **`R2-BUG-011` (`api/register.php`)**: Enforced unit membership check against `sms_units` for societies using configured units.
