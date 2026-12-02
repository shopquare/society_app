# UI & Responsive Layout Test Report

**Verified Viewports:**
- Desktop: `1280 x 800`
- Tablet: `768 x 1024` (Resident pages)
- Mobile: `390 x 844`

**Method:** Live Chromium browser walkthrough (`browser` subagent) across public routes, Society A Admin (`admin@soca.test`), Resident (`res1@soca.test`), and Guard (`guard1@soca.test`).

---

## 1. Per-Portal Findings

### Public Pages (`/login`, `/register`, `/register-society`)
- **Desktop & Mobile:** `HTTP 200`, `0` JS console errors, `0` failed network requests, `0` broken images, `0` horizontal overflow.
- **Working Controls:** `/login` password toggle & `Forgot Password?` toast; `/register` invite code lookup (`SUN010` → `"Verified: Sunshine Residency, Pune"`).
- **UI Defect (`BUG-021`):** `/register-society` subscription dropdown contains pluralization typo `"1 gates"`.

### Admin Portal (`/admin/*`)
Tested routes: `/admin/dashboard`, `/admin/users`, `/admin/financials`, `/admin/gates`, `/admin/facilities`, `/admin/advertisements`, `/admin/moderation`, `/admin/staff`, `/admin/reports`, `/admin/roles`.
- **Desktop & Mobile Responsive:** `0` JS console errors and `0` page-level horizontal overflow across all 10 routes (wide tables wrap in horizontal scroll containers cleanly).
- **Network HTTP `500` Failures:**
  - `/admin/moderation` (`BUG-007`): `GET /api/admin_moderation_center.php` → `500`; all 4 cards remain stuck on `Loading...`.
  - `/admin/reports` (`BUG-008`): `security_activity` (initial load) & `gate_handovers` → `500` (`financial_collection` & `overdue_payments` pass `200`).
- **Data & Label Defects:**
  - Navbar shows `AdminA · Platform Super Admin` for non-platform `admin@soca.test` (`id=1`) (`BUG-001`).
  - `/admin/roles` displays `Platform Owner (platform@securegate.test)` inside Society A's account list and shows `"0 users assigned"` on `Super Admin` card (`BUG-017`).
  - `/admin/financials` shows `Total Collected: ₹0.00`, `Collection Efficiency: 0%` despite `Paid` v1 invoice (`BUG-011`).

### Resident Portal (`/resident/*`)
Tested routes: `/resident/dashboard`, `/resident/financials`, `/resident/community`, `/resident/facilities`, `/resident/services`, `/resident/documents`, `/resident/directory`.
- **Desktop, Tablet & Mobile Responsive:** `0` JS console errors, `0` HTTP `>=400` requests, `0` broken images, `0` page-level horizontal overflow across all 7 routes.
- **Modals & Tabs:** `Pre-approve Delivery`, `Emergency SOS`, `Guest Pass`, `Marketplace (Buy & Sell)`, all `/resident/community` tabs, and `Society Financial Transparency` rendered cleanly.
- **Critical UI Data Defect (`BUG-010`):** `/resident/financials` shows `Bal: ₹NaN` and erroneously displays a `Paid` badge (without Pay controls) on unpaid v1 invoice `Inv #2` (`Unauth Bill`, ₹500).
- **Minor UI Defect (`BUG-021`):** `/resident/facilities` displays an empty gray rounded container below the facility/date selector when no slots exist.

### Guard Terminal (`/guard/dashboard`)
- **Desktop & Mobile Responsive:** `0` JS console errors, `0` broken images, `0` horizontal overflow.
- **Gate Isolation:** Displays Society A's `"Sunshine Residency Main Gate (Main)"` (isolated from Society B). Note: stale `localStorage` `gate_id=1` from a prior society session caused an initial `403` before account/gate selection stabilized (`BUG-019`).
- **Accessibility Defect (`BUG-020`):** On active `FIRE EMERGENCY` alert card (`final_step_82.png`), `Call Resident`, `MARK RESPONDING`, and `RESOLVE INCIDENT` buttons have low text-to-background contrast.
