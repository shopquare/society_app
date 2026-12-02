# Database Integrity & Schema Audit Report

**Database:** `securegate_v2` (MySQL/MariaDB on `localhost`, 82 tables)  
**Engines & Constraints Audited:** All **82 tables** run `InnoDB` on localhost (`0` MyISAM tables), with **101 Foreign Key constraints**.

---

## 1. Schema & Column Mismatch Defects (Verified)

| Table / Query Location | Defect | Impact |
|---|---|---|
| `sms_marketplace_listings` vs `api/marketplace_create_listing.php` | API inserts `condition_type` and `contact_phone`, omitting required `unit_number` (`NOT NULL`). Schema uses `item_condition`, `contact_number`, `unit_number`. | **HTTP 500** on every marketplace listing creation (`BUG-006`) |
| `sms_discussion_reports` vs `api/admin_moderation_center.php` | API queries `dr.discussion_id`, `dr.reported_by`; actual table columns are `target_type`, `target_id`, `reporter_id`. | **HTTP 500** loading Admin Moderation Center (`BUG-007`) |
| `sms_visitors` & `sms_gate_handovers` vs `api/admin_reports.php` | API queries `visitor_type, unit_number, created_at` on `sms_visitors` (actual: `purpose`/`visitor_tag`, `resident_id`→units, `entry_time`) and `h.is_emergency_handover` on `sms_gate_handovers` (actual: `handover_type`). | **HTTP 500** on `security_activity` and `gate_handovers` reports (`BUG-008`) |
| `sms_gates` & `sms_buildings` vs `api/register_society.php` | API inserts `gate_code`, `operating_hours`, `'Main_Gate'` enum into `sms_gates` and `block_code` into `sms_buildings`. | SQL failure / rollback during society onboarding (`BUG-005`) |

---

## 2. Referential & Financial Consistency Checks

- **Orphan Record Verification (`DB-01`):**
  - `sms_user_units` without matching `sms_users`: **`0`**
  - `sms_invoices` without matching `sms_societies`: **`0`**
- **Cross-Tenant Foreign Key / Logical Corruption Found:**
  - **`sms_payments` (`BUG-003`):** `admin_financial_v2.php` (`record_payment`) accepted Society B Treasurer's request referencing Society A's `invoice_id` and `resident_id`, storing `society_id = 25` alongside `invoice_id` belonging to `society_id = 10` (mismatched tenant row).
  - **`sms_invoices` Desync (`BUG-010`, `BUG-011`):**
    - `admin_create_invoice.php` leaves `base_amount`, `balance_amount`, and `invoice_number` as `NULL`.
    - `resident_pay_invoice.php` sets `status = 'Paid'` without updating `paid_amount`, `balance_amount`, or creating an `sms_payments` receipt row, breaking Admin Collection KPI totals (`0% Collected` on paid v1 bills).
  - **`sms_audit_logs` Parameter Inversion (`BUG-009`):** `admin_manage_company_ads.php` calls `logAudit($conn, $userId, 'ACTION', ...)` instead of `logAudit($conn, $societyId, $userId, ...)` (silently ignored when FK or type mismatches occur, or logs corrupted IDs).
  - **`sms_advertisement_packages` Global Overwrite (`BUG-004`):** Tenant admin (`role_id = 1/2`) altered shared platform pricing (`id = 1`, `₹499.00` → `₹1.00`).

---

## 3. Timestamp & Timezone Audit

- `config/db.php` sets PHP timezone `Asia/Kolkata` and MySQL `SET time_zone = '+05:30'`.
- Exception found (`BUG-016`): `api/health.php` reports `"timezone":"Europe/Berlin"` due to `php.ini` XAMPP default.
