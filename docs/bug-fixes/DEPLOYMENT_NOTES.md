# Production Deployment Notes — SecureGate Remediation Release

> **Status:** All fixes verified on localhost (`http://localhost/society_app/`). **Production (`https://society.infy.click/`) has NOT been modified.** Follow these steps only when ready to deploy.

---

## 1. Environment Configuration Checklist (`.env`)
- Ensure `APP_KEY` is set to a strong 64-hex secret in production `.env` (`getDocumentHmacSecret()` and visitor tokens both derive from `APP_KEY`).
- Ensure `APP_SEED_DEMO=false` in production so demo societies/users (`db_migrator.php`) are never seeded.
- Ensure `APP_TIMEZONE=Asia/Kolkata` (defaulted in `api/health.php` and `config/env.php`).

## 2. Database Notes & First-Request Schema Version Stamp
- On first request after deploying `includes/db_migrator.php`, `ensureDatabaseMigrated($conn)` runs `isDatabaseInitialized()` + `ensureSchemaUpgrades()` once and creates `sms_schema_versions` with `version_key = '2026_11_27_v2_r2'`.
- All subsequent HTTP requests perform a single primary-key lookup (`<1ms`), eliminating the 1.5s–3.9s SSR latency spike (`R2-BUG-009`).
- **Backfill Check (Optional SQL for any pre-existing v1 unpaid invoices with `NULL` balance):**
  ```sql
  UPDATE sms_invoices
  SET base_amount = COALESCE(base_amount, amount),
      balance_amount = CASE
          WHEN status = 'Paid' THEN 0.00
          ELSE GREATEST(0.00, amount + COALESCE(penalty_amount, 0) - COALESCE(paid_amount, 0))
      END
  WHERE balance_amount IS NULL OR base_amount IS NULL;
  ```
- **Platform Admin Flag Check (CRITICAL before deploy):**
  Ensure real platform super admin account(s) have `is_platform_admin = 1` in `sms_users`, because `BUG-001` removed the implicit `$userId === 1` fallback:
  ```sql
  SELECT id, society_id, email, role_id, is_platform_admin FROM sms_users WHERE role_id = 1;
  ```

## 3. Post-Deployment Smoke Checks
1. Verify `GET /api/health.php` returns `timezone: "Asia/Kolkata"`, `initialized: true`.
2. Verify anonymous `GET /api/migrate.php` returns `HTTP 401` and `GET /migrate` redirects (`302`) to `/login`.
3. Verify `GET /api/admin_reports.php?report=security_activity` & `gate_handovers` return `HTTP 200` for an authenticated Society Admin.
4. Confirm self-service `/register-society` page loads plan options cleanly without pluralization glitches and can onboard a trial society (`201 Created`) when tested.
5. **Cleanup Reminder:** Before going live or after testing, truncate/clean test accounts in your staging/local DB as needed (`sms_schema_versions` will automatically re-initialize safely).
