# UI & Responsive Browser Test Report — Round 3

Executed using real **Google Chrome (`--headless=new`) via Chrome DevTools Protocol** (`scratch/r3_chromium_ui.py` & `scratch/r3_chromium_ui2.py`) across `360px`, `375px`, `390px`, `414px`, `768px`, `1024px`, `1366px`, and `1920px`.

## 1. Responsive Viewport & Overflow Matrix
| Route | Role Tested | Viewports Tested | Horizontal Overflow | Console Errors | Broken Images | Notes |
|---|---|---|---|---|---|---|
| `/login` | Public | `360`, `768`, `1366` | **0 / 3** (`NO`) | 1 (`404` on `360px` load) | `0` | Clean mobile/desktop layout |
| `/register` | Public | `360`, `768`, `1366` | **0 / 3** (`NO`) | `0` | `0` | Clean |
| `/register-society` | Public | `360`, `768`, `1366` | **0 / 3** (`NO`) | `0` | `0` | Displays `1 gate` cleanly (`BUG-021` fixed) |
| `/resident/dashboard` | Resident (`TA-101`) | All **8** (`360`–`1920`) | **0 / 8** (`NO`) | 2 (`navigator.vibrate`, `429`) | **`1`** | `#lightbox-img` has empty `src=""` (`R3-BUG-009`) |
| `/resident/financials` | Resident (`TA-101`) | `375`, `1366` | **0 / 2** (`NO`) | `0` | **`1`** | `#lightbox-img` `src=""`; zero `Bal: ₹NaN` (`BUG-010` fixed) |
| `/resident/directory` | Resident (`TA-101`) | All **8** (`360`–`1920`) | **0 / 8** (`NO`) | `0` | `0` | `#dir-pagination` Prev/Next buttons visible (`R2-BUG-010` fixed) |
| `/resident/facilities` | Resident (`TA-101`) | `375`, `1366` | **0 / 2** (`NO`) | `0` | `0` | Renders active banner cleanly (`BUG-021`) |
| `/resident/community`, `/resident/services`, `/resident/documents` | Resident (`TA-101`) | `375`, `1366` | **0 / 6** (`NO`) | `0` | `0` | Clean loading |
| `/guard/dashboard` | Guard 1 (Gate `101`) | All **8** (`360`–`1920`) | **0 / 8** (`NO`) | `0` on `375`–`1920` (4 initial auth switches before cookie settle) | **`1`** | `#lightbox-img` `src=""`; Gate dropdown = `101` (`BUG-019`); dark high-contrast SOS buttons verified (`BUG-020`) |
| `/admin/dashboard`, `/admin/buildings` | Admin Soc A | All **8** (`360`–`1920`) | **0 / 16** (`NO`) | `0` | `0` | Tower filter reduced `65 -> 5`; `Deactivate` & `editUnit()` buttons present (`R2-BUG-008`) |
| `/admin/roles`, `/admin/moderation`, `/admin/financials`, `/admin/reports`, `/admin/users`, `/admin/gates`, `/admin/advertisements`, `/admin/notices` | Admin Soc A | `375`, `1366` | **0 / 16** (`NO`) | `0` | `0` | `/admin/roles` excludes `platform@securegate.test`, shows `Super Admin • 1 users assigned` (`BUG-017`); `/admin/moderation` loaded cleanly (`BUG-007`) |
| `/platform/dashboard` | Platform Super Admin | `375`, `1366` | **0 / 2** (`NO`) | `0` | `0` | Clean SaaS overview |

## 2. UI/UX Defects Found in Round 3
- **`R3-BUG-009`:** Empty `<img id="lightbox-img" src="">` present on resident/guard portals registers as 1 broken image across every viewport.
- **`R3-BUG-008`:** `/admin/financials` legacy KPI (`stat-total-collected = ₹8250.00`) ignores `Partially_Paid` amounts (`admin_get_invoices.php` omits `paid_amount`).
- **`R3-BUG-010`:** Programmatically calling `loadDirectory(2)` when `total_pages=1` renders text `"Page 2 of 1"`.
