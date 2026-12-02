# Performance Test Report — Round 3

Measured with `scratch/r3_perf_check.php` (`3` sequential HTTP runs per endpoint, averaging real response time & payload size on `http://localhost/society_app/`).

## 1. Benchmark Measurements (Localhost XAMPP)
| Target | Dataset Scale | HTTP | Payload Size | Run Times (ms) | Average (ms) | Round 2 Pre-Fix Latency |
|---|---|---|---|---|---:|---:|
| `SSR /admin/dashboard` | Soc A (`65` units, `126` vis, `108` inv) | `200` | `73,887 B` | `41.2 / 39.1 / 14.1` | **31.5 ms** | — |
| `SSR /admin/buildings` | Soc A (`65` units, `3` towers) | `200` | `61,755 B` | `6.0 / 20.8 / 8.2` | **11.7 ms** | `1,523 ms` |
| `SSR /admin/financials` | Soc A (`108` invoices) | `200` | `96,430 B` | `40.8 / 9.4 / 13.2` | **21.1 ms** | `2,794 ms` |
| `SSR /resident/directory` | Soc A active owners/tenants | `200` | `28,496 B` | `8.3 / 26.1 / 13.7` | **16.0 ms** | `3,867 ms` |
| `SSR /resident/financials` | `TA-101` resident ledger | `200` | `60,823 B` | `6.5 / 7.2 / 13.4` | **9.0 ms** | — |
| `SSR /guard/dashboard` | Guard 1 (`126` visitors) | `200` | `139,327 B` | `37.7 / 36.2 / 16.4` | **30.1 ms** | `2,546 ms` |
| `API /api/admin_manage_buildings.php` | Soc C (`101` units, `4` blocks) | `200` | `23,431 B` | `20.4 / 16.4 / 30.7` | **22.5 ms** | — |
| `API /api/admin_financial_v2.php` | Soc A (`100+` invoices) | `200` | `42,905 B` | `33.8 / 28.9 / 10.8` | **24.5 ms** | — |
| `API /api/guard_get_visitors.php` | Soc A (`120+` visitors) | `200` | `22,334 B` | `30.8 / 26.8 / 28.6` | **28.7 ms** | — |
| `API /api/resident_directory.php?page=1` | Paginated + batched family query | `200` | `3,282 B` | `30.3 / 28.9 / 28.1` | **29.1 ms** | — |
| `API /api/admin_reports.php?report=security_activity` | `126` visitors JSON report | `200` | `9,774 B` | `11.0 / 11.0 / 31.7` | **17.9 ms** | — |
| `API /api/health.php` | Environment + DB health | `200` | `635 B` | `27.1 / 26.5 / 9.0` | **20.9 ms** | — |

- **Peak PHP CLI benchmark script memory:** `2,048 KB`.

## 2. MySQL `EXPLAIN` Findings
- `sms_visitors (society_id, entry_time)`: Uses `idx_visitors_gate_entry` (`type: ref`, `Extra: Using where; Using index`) — optimal.
- `sms_invoices WHERE society_id=10 ORDER BY due_date DESC LIMIT 100`: Reports `type: ALL`, `key: NULL`, `Extra: Using where; Using filesort` across `113` rows (`R3-BUG-010`). Adding composite index `(society_id, due_date)` is recommended for multi-thousand-invoice societies.
