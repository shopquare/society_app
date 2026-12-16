# Branch-Based CI/CD & Dual-APK Implementation Plan (SecureGate & SocietyHub)

> **Status:** Approved Plan — Ready for Implementation  
> **Rule:** Do not perform a live production deployment until all safeguards and the 5-item verification report are complete.

---

## 1. Deployment Architecture

| Branch | Hosting | URL | Target Path | Android Build |
| :--- | :--- | :--- | :--- | :--- |
| `dev` | InfinityFree | `https://society.infy.click/` | InfinityFree web root | Unsigned Debug APKs (`securegate`, `societyhub`) |
| `main` | Hostinger | `https://society.nexaquare.com/` | `/public_html/society_app` | Signed Release APKs (`SecureGate.apk`, `SocietyHub.apk`) |

---

## 2. Inspected Repository Structure & FTP Exclusions

- **Application files (deployed):**
  `api/`, `assets/`, `config/`, `includes/`, `modules/`, `scripts/`, `vendor/` (built via `composer install --no-dev --optimize-autoloader`), `.htaccess`, `composer.json`, `composer.lock`, `download.php`, `index.php`, `manifest.json`, `robots.txt`, `routes.php`, `sw.js`
- **Persistent data & environment files (STRICTLY EXCLUDED):**
  - `.env`
  - `.env.*` (`.env.main.backup`, `.env.v2.backup`, etc.) — `.env.example` may remain
  - `uploads/**` (`uploads/ads/`, `uploads/marketplace/`, `uploads/private_docs/`, `uploads/visitors/`)
- **Dev / CI / Repo-only files (EXCLUDED from web root sync):**
  - `.git/**`, `.github/**`, `android/**`, `apk/**`, `docs/**`, `tests/**`, `README.md`, `test.php`

### Critical Hosting Safeguards
- **Protect `.env` completely:** Provision and manage production `.env` directly on Hostinger. Never generate or upload a `.env` file to production from CI.
- **Preserve `uploads/`:** Exclude the entire `uploads/` tree and set `dangerous-clean-slate: false` so FTP sync never deletes existing remote files, user photos, or documents.
- **Dry-run / exclusion report:** Print the exclusion rules and file list before production FTP sync.

---

## 3. Android Dual-Flavor & Signing (`android/app/build.gradle.kts` + Kotlin)

1. Enable `buildConfig = true` in `buildFeatures`.
2. Add `flavorDimensions += "env"` and two `productFlavors`:
   - **`securegate`**
     - `applicationId = "com.nexaquare.societyhub"`
     - `buildConfigField("String", "BASE_URL", "\"https://society.nexaquare.com\"")`
     - `resValue("string", "app_name", "SecureGate")`
   - **`societyhub`**
     - `applicationIdSuffix = ".infy"` (unique package ID for side-by-side installation)
     - `buildConfigField("String", "BASE_URL", "\"https://society.infy.click\"")`
     - `resValue("string", "app_name", "SocietyHub")`
3. Replace hardcoded `https://society.infy.click` with `BuildConfig.BASE_URL` in:
   - `android/app/src/main/kotlin/com/nexaquare/societyhub/MainActivity.kt`
   - `android/app/src/main/kotlin/com/nexaquare/societyhub/GateAlertManager.kt`
   - `android/app/src/main/kotlin/com/nexaquare/societyhub/GatePollingService.kt`
4. **Release Signing:**
   - Configure `signingConfigs.release` in `android/app/build.gradle.kts` reading `ANDROID_KEYSTORE_FILE`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD` from environment variables.
   - Never auto-generate a keystore in CI.
   - On `main`, validate all 4 secrets exist before running release builds; decode `ANDROID_KEYSTORE_BASE64` into a temporary file and pass its path via `ANDROID_KEYSTORE_FILE`. Fail if any secret is missing — never publish unsigned release APKs.
   - On `dev`, build unsigned debug APKs (`assembleSecuregateDebug`, `assembleSocietyhubDebug`).

---

## 4. GitHub Actions Workflow (`.github/workflows/ci-cd.yml`)

- **Triggers:** `push` (`dev`, `main`), `pull_request` (`main`), `workflow_dispatch`.
- **Concurrency:** Separate groups (`deploy-dev` vs `deploy-production`) so dev and prod never interfere.
- **Jobs:**
  1. `ci`: PHP 8.2, `composer validate`, `composer install`, `composer audit --locked`, `php -l` across all `.php` files, `php tests/run_tests.php`, `php test.php`.
  2. `deploy-dev` (`needs: ci`, `if: github.event_name != 'pull_request' && github.ref == 'refs/heads/dev'`): Deploy to InfinityFree (`https://society.infy.click/`) with `dangerous-clean-slate: false` and exclusions. Never touches Hostinger.
  3. `deploy-production` (`needs: ci`, `if: github.event_name != 'pull_request' && github.ref == 'refs/heads/main'`, `environment: production`): Generate exclusion/dry-run report, deploy to Hostinger `/public_html/society_app` with `dangerous-clean-slate: false`, preserving `.env`, `uploads/`, and database.
  4. `build-android` (`needs: ci`, `if: github.event_name != 'pull_request' && (github.ref == 'refs/heads/dev' || github.ref == 'refs/heads/main')`):
     - `dev`: build debug APKs for both flavors and upload artifacts.
     - `main`: validate 4 signing secrets, decode `ANDROID_KEYSTORE_BASE64`, build signed `SecureGate.apk` and `SocietyHub.apk`, upload artifacts.
  5. Conditional health checks (only run when their corresponding deploy job ran and succeeded):
     - `health-check-dev` (`needs: deploy-dev`, `if: success()`): verify `https://society.infy.click/api/health.php`.
     - `health-check-prod` (`needs: deploy-production`, `if: success()`): verify `https://society.nexaquare.com/api/health.php`.

---

## 5. Health Check Verification (`api/health.php`)

Verified read-only:
- `api/health.php` exists and returns JSON (`200` when healthy).
- Does **not** expose database credentials, `.env` values, or server configuration secrets.

---

## 6. GitHub Secrets & Branch Protection Checklist

### Required GitHub Secrets
- **Hostinger Production:** `HOSTINGER_FTP_SERVER`, `HOSTINGER_FTP_USERNAME`, `HOSTINGER_FTP_PASSWORD`, `HOSTINGER_FTP_PORT` (optional, default 21)
- **InfinityFree Dev:** `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `APP_KEY`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `VAPID_*`, `FCM_*`
- **Android Release Signing:** `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`

### GitHub Settings
- Create GitHub **Environment** named `production` with required reviewers.
- Enable **Branch Protection** on `main` requiring Pull Requests from `dev` and passing `ci` status check.

---

## 7. Pre-Enablement Verification Deliverables (Required After Implementation)

1. Android signing configuration report.
2. Deployment exclusion report (confirming `.env`, `.env.*`, `uploads/**`, `tests/**`, `.git/**` excluded and `dangerous-clean-slate: false`).
3. Production backup and rollback procedure (`docs/DEPLOYMENT.md`).
4. GitHub Secrets checklist.
5. Confirmation that existing `uploads/` and `.env` remain untouched.
