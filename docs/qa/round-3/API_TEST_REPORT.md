# API Audit Report — Round 3 (All 86 Endpoints)

Executed via `scratch/r3_audit_part2_apis_conc_db.php` (`API_SWEEP` across all `86` PHP files in `api/`), `r3_audit_part1.php`, `r3_audit_part2b.php`, and `r3_audit_part2c.php`.

## 1. Global Sweep Results (`86` files in `api/`)
- **Unauthenticated `GET` safety:** `85/86` returned expected `401`/`405`/`403` (or public `200` on `health.php`, `get_advertisements.php`). `get_visitor_photo.php` returned `400 Signed token required` cleanly (public image endpoint gated by HMAC signature or session).
- **Malformed JSON / Wrong Method (`PATCH` + `{bad-json`):** Zero HTTP `500` responses, zero PHP `Warning`/`Notice`/`Fatal error`, and zero raw `SQLSTATE` leaks across all `86` endpoints.

## 2. Endpoint Defect Matrix (Failing or Partial APIs Only)
| Endpoint | Method / Action | HTTP Observed | Defect Summary | Issue ID |
|---|---|---|---|---|
| `api/marketplace_get_listings.php` | `GET ?search=Table` | **`500`** | Reuses `:search` placeholder twice in native PDO prepare (`SQLSTATE[HY093]`) | `R3-BUG-001` |
| `api/marketplace_action.php` | `POST action=report` | **`500`** | Inserts `reported_by` + omits required `society_id` (`sms_marketplace_reports`) | `R3-BUG-002` |
| `api/resident_submit_ad.php` | `POST` invalid base64 banner | **`200`** | Writes non-image bytes to `uploads/ads/` when `@getimagesizefromstring()` fails | `R3-BUG-003` |
| `api/resident_payments.php` | `POST` `amount > balance` | **`201`** | Records `₹50,000` in `sms_payments` for a `₹500` invoice | `R3-BUG-004` |
| `api/admin_moderation_center.php` | `POST` cross-society IDs | **`200`** | Missing `rowCount() === 0` `404` checks; pollutes audit log | `R3-BUG-005` |
| `api/community_discussions.php` | `POST report`, `moderate` | **`200`** | Cross-society `target_id` report, cross-soc `restrict_user`, silent-200 pin/remove | `R3-BUG-006` |
| `api/admin_accounting.php` | `POST record_vendor_payment`, `add_expense` | **`201`** | Accepts cross-society `vendor_id` without tenancy check | `R3-BUG-007` |
| `api/admin_get_invoices.php` | `GET` | **`200`** | Omits `paid_amount`, `balance_amount`, `penalty_amount`, desyncing v1 KPI cards | `R3-BUG-008` |
| `api/admin_get_stats.php` & `admin_get_society.php` | `GET` (Facility Manager) | **`200`** | Still uses `requireApiAuth([1, 2])` instead of granular permission checks | `BUG-012` (Partial) |
