# New Bugs & Issues Discovered — Round 3

*(All findings below were reproduced directly against `http://localhost/society_app/` during Round 3. Per QA rules, no application code was modified.)*

---

### R3-BUG-004 — `resident_payments.php` Overpayment Generates Inflated PDF Receipt Amount (Financial Fraud)
- **Module / Feature:** Financials & Resident Payments (`api/resident_payments.php`)
- **Severity / Priority:** Critical / P0
- **Reproduction Steps:**
  1. Create an unpaid invoice of `₹500.00` for `r2_ta_owner1@soca.test`.
  2. Resident submits `POST /api/resident_payments.php` with `{"invoice_id": <id>, "amount": 50000, "payment_method": "UPI"}`.
- **Expected Result:** Reject overpayment exceeding remaining invoice balance (`400 Bad Request`), or clamp recorded payment row strictly to remaining balance (`500.00`).
- **Actual Result:** Returned `HTTP 201 Created`. Database recorded `sms_invoices.paid_amount = 500.00`, `balance_amount = 0.00`, **AND** inserted `sms_payments.amount = 50000.00`. `GET /api/resident_payments.php?action=receipt_pdf&payment_id=...` generates an official PDF receipt claiming `Amount Paid: Rs. 50000.00`.
- **Root Cause:** Lines 139–144 clamp `$newPaid = min($totalDue, ...)` on `sms_invoices`, while line 152 inserts the raw `$amount` (`50000`) into `sms_payments`.
- **Affected Files:** `api/resident_payments.php`
- **Recommended Fix:** Reject `$amount > $remainingBalance + 0.01` with `400 Bad Request` when `$invoiceId !== null`, matching `admin_financial_v2.php`.

---

### R3-BUG-001 — Marketplace Listing Search Always Fails with HTTP 500 (`SQLSTATE[HY093]`)
- **Module / Feature:** Marketplace (`api/marketplace_get_listings.php`)
- **Severity / Priority:** High / P1
- **Reproduction Steps:** Call `GET /api/marketplace_get_listings.php?search=Table` as an authenticated resident.
- **Expected Result:** Returns filtered marketplace listings (`HTTP 200`).
- **Actual Result:** Returns `HTTP 500 {"status":"error","message":"Unable to load marketplace listings."}`.
- **Root Cause:** Line 53 binds named placeholder `:search` twice (`AND (m.title LIKE :search OR m.description LIKE :search)`) under native PDO prepares (`ATTR_EMULATE_PREPARES => false`).
- **Affected Files:** `api/marketplace_get_listings.php`
- **Recommended Fix:** Use `:search1` and `:search2` parameters cleanly.

---

### R3-BUG-002 — Marketplace Listing Reporting Fails with HTTP 500
- **Module / Feature:** Marketplace Moderation (`api/marketplace_action.php`, `action=report`)
- **Severity / Priority:** High / P1
- **Reproduction Steps:** Resident calls `POST /api/marketplace_action.php` with `{"listing_id": <id>, "action": "report", "reason": "Spam listing"}`.
- **Expected Result:** Report persisted in `sms_marketplace_reports` (`HTTP 200`).
- **Actual Result:** Returns `HTTP 500 {"status":"error","message":"Unable to process marketplace action."}`.
- **Root Cause:** Lines 64–72 execute `INSERT INTO sms_marketplace_reports (listing_id, reported_by, reason)`, whereas actual schema (`SHOW COLUMNS`) defines `(id, society_id, listing_id, reporter_id, reason, status, created_at)` with `society_id NOT NULL` and no `reported_by` column.
- **Affected Files:** `api/marketplace_action.php`
- **Recommended Fix:** Update insert to `(society_id, listing_id, reporter_id, reason)`.

---

### R3-BUG-003 — `resident_submit_ad.php` Accepts Arbitrary Non-Image Payloads as Valid Ad Banners
- **Module / Feature:** Resident Advertisements Upload (`api/resident_submit_ad.php`)
- **Severity / Priority:** High / P1
- **Reproduction Steps:** Submit `POST /api/resident_submit_ad.php` with `banner_base64 = "data:image/png;base64," . base64_encode('<html><script>alert(1)</script></html>')`.
- **Expected Result:** Reject corrupted/non-image file (`HTTP 400`).
- **Actual Result:** Returns `HTTP 200` and writes untrusted HTML/script bytes to `uploads/ads/ad_*.jpg`.
- **Root Cause:** Lines 50–56 treat `@getimagesizefromstring($binary)` check as optional (`if ($imgInfo)`), defaulting `$ext = 'jpg'` and still calling `file_put_contents()` when `$imgInfo === false`.
- **Affected Files:** `api/resident_submit_ad.php`
- **Recommended Fix:** Reject `$imgInfo === false` (`jsonError('Uploaded banner is not a valid image.', 400)`) or delegate to `saveBase64Upload()`.

---

### R3-BUG-005 — `admin_moderation_center.php` Returns Silent `HTTP 200` & False Audit Logs on Cross-Society IDs
- **Module / Feature:** Moderation Center & Tenant KYC (`api/admin_moderation_center.php`)
- **Severity / Priority:** High / P1
- **Reproduction Steps:** Log in as Society B Admin (`admin@socb.test`) and submit `POST /api/admin_moderation_center.php` with `{"action": "update_tenancy_verification", "unit_link_id": <SocA_id>, "verification_status": "Moved_Out"}`.
- **Expected Result:** `404 Not Found` and zero audit records.
- **Actual Result:** Returns `HTTP 200 {"status":"success","message":"Occupancy verification updated cleanly."}` and inserts `UPDATE_TENANCY_KYC` into Society B's `sms_audit_logs`. Same missing `rowCount()` pattern affects `moderate_marketplace`, `moderate_discussion_report`, and `moderate_service_report`.
- **Affected Files:** `api/admin_moderation_center.php`
- **Recommended Fix:** Verify record existence/affected `rowCount() > 0` within `$societyId` before `logAudit()` / `jsonSuccess()`.

---

### R3-BUG-006 — `community_discussions.php` Permits Cross-Society Reporting, Cross-Society User Bans & Silent-200 Moderation
- **Module / Feature:** Community Forum (`api/community_discussions.php`)
- **Severity / Priority:** High / P1
- **Reproduction Steps:**
  1. Society B Resident submits `action=report`, `target_type=discussion`, `target_id=<SocA_post_id>`.
  2. Society B Admin submits `action=moderate`, `mod_action=restrict_user`, `user_id=<SocA_resident_id>`.
  3. Society B Admin submits `action=moderate`, `mod_action=pin_post`, `target_id=<SocA_post_id>`.
- **Expected Result:** All rejected with `404 Not Found`.
- **Actual Result:** All 3 returned **`HTTP 200`**, inserting cross-society `target_id` reports, inserting a restriction row targeting Society A's user under Society B, and logging fake `MODERATE_FORUM` audit entries.
- **Affected Files:** `api/community_discussions.php`
- **Recommended Fix:** Verify `target_id` (discussion/comment) and `user_id` exist in `$societyId` before mutating, and check `rowCount() === 0` (`404`) on `pin_post`/`remove_post`/`dismiss_report`.

---

### R3-BUG-007 — `admin_accounting.php` Links Cross-Society `vendor_id` in Expenses & Vendor Payments
- **Module / Feature:** Financial Accounting & Vendors (`api/admin_accounting.php`)
- **Severity / Priority:** High / P1
- **Reproduction Steps:** Society B Admin submits `POST /api/admin_accounting.php` with `action=record_vendor_payment` or `add_expense` referencing Society A's `vendor_id=1`.
- **Expected Result:** `404 Vendor not found in your society.`
- **Actual Result:** Both returned **`HTTP 201 Created`**, inserting rows into `sms_vendor_payments` and `sms_society_expenses` linking Society A's vendor into Society B. (`save_vendor` edit also lacks `rowCount()` `404` check).
- **Affected Files:** `api/admin_accounting.php`
- **Recommended Fix:** Verify `SELECT id FROM sms_vendors WHERE id = :vid AND society_id = :sid LIMIT 1` before inserts and add `404` checks on edits.

---

### R3-BUG-008 — Legacy `/admin/financials` v1 KPI Cards Underreport Partial Payments
- **Module / Feature:** Admin Financials Dashboard (`api/admin_get_invoices.php`, `modules/admin/financials.php`)
- **Severity / Priority:** Medium / P2
- **Reproduction Steps:** Partially pay `₹400` on a `₹1,000` invoice via `resident_payments.php`; compare v2 KPI vs top legacy KPI card on `/admin/financials`.
- **Expected Result:** Top `Total Collected` card includes `₹400` and `Total Pending` decreases by `₹400`.
- **Actual Result:** `admin_get_invoices.php` omits `paid_amount`, `balance_amount`, and `penalty_amount`, and `updateFinancialKPIs()` credits collected revenue only when `inv.status === 'Paid'`.
- **Affected Files:** `api/admin_get_invoices.php`, `modules/admin/financials.php`
- **Recommended Fix:** Include `paid_amount`, `balance_amount`, `penalty_amount` in `admin_get_invoices.php` and sum `paid_amount` / `balance_amount` in `updateFinancialKPIs()`.

---

### R3-BUG-009 — `<img id="lightbox-img" src="">` Causes Broken Image & `/login` Missing Favicon `404`
- **Module / Feature:** Resident & Guard Portals (`modules/resident/dashboard.php`, `modules/resident/financials.php`, `modules/guard/dashboard.php`, `/favicon.ico`)
- **Severity / Priority:** Medium / P2
- **Reproduction Steps:** Load `/resident/dashboard`, `/resident/financials`, or `/guard/dashboard` in Chrome DevTools and evaluate `[...document.images].filter(i => i.complete && i.naturalWidth === 0)`.
- **Expected Result:** `0` broken images and `0` 404 console errors.
- **Actual Result:** All 3 pages report `brokenImgs: 1` (`id="lightbox-img"`, `src=""`), firing a redundant request to the current page URL; `/login` logs 1 `404 Not Found` (`favicon.ico`).
- **Recommended Fix:** Remove empty `src=""` on `#lightbox-img` (set dynamically when opening lightbox) and serve a clean favicon/icon link.

---

### R3-BUG-010 — Minor UI Paging Label Edge Case, Unindexed `sms_invoices` Sort & Missing `rowCount()` Checks in `admin_manage_services` / `admin_manage_staff`
- **Module / Feature:** Directory UI, Database Indexes, Services & Staff APIs
- **Severity / Priority:** Low / P3
- **Details:**
  1. `modules/resident/directory.php`: Calling `loadDirectory(2)` when `total_pages = 1` prints `"Page 2 of 1"`.
  2. `sms_invoices`: `EXPLAIN SELECT id FROM sms_invoices WHERE society_id=10 ORDER BY due_date DESC LIMIT 100` performs `type: ALL` + `Using filesort` (add composite index `(society_id, due_date)`).
  3. `api/admin_manage_services.php` (`save_provider`/`moderate_provider`) & `api/admin_manage_staff.php` (`toggle_staff_status`/`log_attendance` checkout) update by `id AND society_id` without checking `rowCount() === 0` (`404`).

---

### Carryover Partial Fix (`BUG-012`)
- `api/admin_get_stats.php` and `api/admin_get_society.php` still call `requireApiAuth([1, 2])`, allowing a `Facility Manager` without financial or admin permissions to read society billing totals, emergency alert phone numbers, and the society invite code (`HTTP 200`).
