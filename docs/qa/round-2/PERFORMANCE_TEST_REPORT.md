# Performance & Scalability Test Report (236 Flats Dataset)

**Test Environment:** Localhost Windows + XAMPP Apache + PHP `8.2.12` + MySQL/MariaDB (`securegate_v2`)  
**Dataset Load:** `3` societies (`10`, `25`, `42`), `9` buildings, `236` new flats (`251` total units across 3 societies), `55` users, `127` visitors (Soc A), `108` invoices (Soc A).

---

## 1. Actual Measured API & Page Response Times (`curl`)

| Endpoint / Route | Payload / Records | HTTP Code | Payload Size | Measured Latency | Verdict |
|---|---|---:|---:|---:|---|
| `GET /api/admin_manage_buildings.php` (Soc A) | 3 towers, `65` units | `200` | `15,032 B` | `327.8 ms` (`433.7 ms` 2nd run) | **PASS** (`< 500ms`) |
| `GET /api/admin_manage_buildings.php` (Soc B) | 2 towers, `85` units | `200` | `19,503 B` | `386.0 ms` | **PASS** |
| `GET /api/admin_manage_buildings.php` (Soc C) | 4 blocks, `101` units | `200` | `23,431 B` | `331.7 ms` | **PASS** |
| `GET /api/admin_get_users.php` | Soc A residents | `200` | `2,553 B` | `359.8 ms` | **PASS** |
| `GET /api/admin_financial_v2.php` | `108` invoices | `200` | `40,294 B` | `324.0 ms` | **PASS** |
| `GET /api/guard_get_visitors.php?gate_id=101` | `127` visitors | `200` | `19,780 B` | `328.0 ms` | **PASS** |
| `GET /api/resident_directory.php?page=1` | Paginated `LIMIT 20` | `200` | `3,224 B` | `333.5 ms` | **PASS** |
| **HTML** `GET /admin/buildings` | SSR PHP page | `200` | `53,853 B` | **`1,523.4 ms`** | **SLOW (`R2-BUG-009`)** |
| **HTML** `GET /admin/financials` | SSR PHP page | `200` | `97,279 B` | **`2,794.1 ms`** | **SLOW (`R2-BUG-009`)** |
| **HTML** `GET /guard/dashboard` | SSR PHP page (54 `<option>`s) | `200` | `138,664 B` | **`2,546.5 ms`** | **SLOW (`R2-BUG-009`)** |
| **HTML** `GET /resident/directory` | SSR PHP page | `200` | `26,975 B` | **`3,866.8 ms`** | **SLOW (`R2-BUG-009`)** |

---

## 2. Scalability Observations & Bottlenecks Identified

1. **`R2-BUG-009` — Synchronous Per-Request Migration Overhead (`config/db.php` → `ensureDatabaseMigrated`):** Every single API (`~325ms`) and SSR HTML page (`1.5s–3.9s`) triggers `isDatabaseInitialized()`, `ensureSchemaUpgrades()`, and `runV2Migrations()`, executing `SHOW TABLES`, `SHOW COLUMNS`, and `CREATE TABLE IF NOT EXISTS` statements repeatedly on every request instead of caching schema version in a lightweight migration-version table/file.
2. **N+1 Query Pattern in `resident_directory.php`:** Line 74 executes `SELECT full_name, relation FROM sms_family_members WHERE resident_id = :rid` inside the `foreach ($residents as &$res)` loop (up to 20 extra SQL queries per page).
3. **Unpaginated Admin Tables (`admin_manage_buildings.php`, `admin_financial_v2.php`):** Currently `< 450ms` at `100` rows, but returns all flats/invoices in a single JSON payload without server pagination.
4. **Interactive Browser Render Note (`BLOCKED`):** Browser DOM render & scroll timing at `236` flats could not be measured interactively because `browser` subagent `5f932fd5-b5e3-4987-8248-a43f7372d77b` hit quota (`429 RESOURCE_EXHAUSTED`).
