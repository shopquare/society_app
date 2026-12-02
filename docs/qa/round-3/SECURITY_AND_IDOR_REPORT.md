# Security & IDOR Audit Report — Round 3

| Security Category | Test Vector & Target | Outcome | Finding / Status |
|---|---|---|---|
| **Privilege Escalation** | Soc A Admin (`user_id=1`, `is_platform_admin=0`) calls `/api/platform_admin.php` & `/api/migrate.php` | `403` & `403` | **PASS** (`BUG-001` fixed) |
| **Unauthenticated Endpoints** | Anon `GET` across all `86` `api/*.php` files | `401`/`405` on all protected APIs; `get_visitor_photo.php` returns `400` without valid HMAC token | **PASS** |
| **CSRF Protection** | Missing/empty `csrf_token` on `resident_vehicles`, `guard_parcels`, `guard_lookup_vehicle`, `login`, `register` | `HTTP 403 Security validation failed.` | **PASS** |
| **SQL Injection** | `' OR 1=1 --` inside complaint, directory search, marketplace search | Prepared statements reject/escape cleanly; zero SQL syntax leaked *(note `:search` duplicate param bug on marketplace caused generic 500)* | **PASS (SQLi)** |
| **Stored XSS** | `<img src=x onerror=alert("R3XSS")>` stored in complaint; HTML rendered UI | API stores raw safe JSON; UI escapes via `escapeHtml()` / `htmlspecialchars()` | **PASS** |
| **Path Traversal** | `GET /api/get_visitor_photo.php?file=../../config/env.php` & invalid HMAC `stream_document.php` | `HTTP 400` & `HTTP 403`; zero `.env` exposure | **PASS** |
| **File Upload / MIME Validation** | `POST /api/resident_submit_ad.php` with `data:image/png;base64,<html><script>alert(1)</script></html>` | **`HTTP 200`** wrote raw HTML/JS payload to `uploads/ads/ad_*.jpg`! | **FAIL (`R3-BUG-003`)** |
| **Visitor Photo Validation** | `guard_log_visitor.php` validates `@getimagesizefromstring()` & re-encodes via GD | Rejects invalid images `400` | **PASS** |
| **Token Lifecycle** | `login.php` (`remember=false` / `remember=true`) & `logout.php` | `remember=false` creates `0` tokens; `logout.php` deletes token row | **PASS** (`BUG-018`) |
| **IDOR — Finance Overpay** | `resident_payments.php` (`amount=50000` on ₹500 bill) | **`HTTP 201`** records ₹50,000 in `sms_payments` while capping invoice paid at ₹500 | **FAIL (`R3-BUG-004`)** |
| **IDOR — Moderation KYC** | Soc B Admin calls `update_tenancy_verification` on Soc A `unit_link_id` | **`HTTP 200`** silent success + audit pollution | **FAIL (`R3-BUG-005`)** |
| **IDOR — Forum Moderation** | Soc B Resident reports Soc A thread (`200`); Soc B Admin calls `restrict_user` targeting Soc A `user_id` (`200`) | Accepted cross-society IDs! | **FAIL (`R3-BUG-006`)** |
| **IDOR — Accounting Vendor** | Soc B Admin links Soc A `vendor_id=1` in `record_vendor_payment` & `add_expense` | **`HTTP 201`** persisted cross-society FK link | **FAIL (`R3-BUG-007`)** |
| **Coarse RBAC Legacy APIs** | Facility Mgr reads `/api/admin_get_stats.php` & `/api/admin_get_society.php` | **`HTTP 200`** exposes financial totals, emergency phones & invite code | **FAIL (`BUG-012` Partial)** |
