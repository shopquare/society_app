# Branch-Based CI/CD, Dual-APK & Rollback Guide

## 1. Branch & Hosting Architecture

| Branch | Environment | Hosting | URL | Target Directory | Android Build |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `dev` | Testing / QA | InfinityFree | `https://society.infy.click/` | `/htdocs/` | Unsigned Debug APKs (`securegate`, `societyhub`) |
| `main` | Production | Hostinger | `https://society.nexaquare.com/` | `/public_html/society_app/` | Signed Release APKs (`SecureGate.apk`, `SocietyHub.apk`) |

---

## 2. Standard Development & Release Workflow

```bash
# 1. Work on dev
git checkout dev
git add .
git commit -m "feat: describe change"
git push origin dev
# -> Automatically runs CI, deploys to InfinityFree, builds debug APKs, runs health-check-dev

# 2. Verify on https://society.infy.click/

# 3. Promote via Pull Request (recommended) or merge into main
git checkout main
git merge dev
git push origin main
# -> Runs CI, waits for GitHub 'production' Environment approval, deploys to Hostinger, builds signed APKs, runs health-check-prod
```

---

## 3. GitHub Repository Setup Checklist

### A. Branch Protection (`main`)
1. Go to **Settings → Branches → Add branch protection rule** for `main`.
2. Enable **Require a pull request before merging**.
3. Enable **Require status checks to pass before merging** and select `Lint, Dependency Check & Unit Tests`.

### B. GitHub Environment (`production`)
1. Go to **Settings → Environments → New environment** named `production`.
2. Enable **Required reviewers** and add yourself/maintainers so production deployments require explicit approval.

### C. GitHub Actions Secrets
- **Hostinger Production:**
  - `HOSTINGER_FTP_SERVER` (FTP/SFTP host)
  - `HOSTINGER_FTP_USERNAME` (FTP username)
  - `HOSTINGER_FTP_PASSWORD` (FTP password)
  - Optional Variables (`Settings → Secrets and variables → Actions → Variables`): `HOSTINGER_FTP_PORT` (`21` or `22`), `HOSTINGER_FTP_PROTOCOL` (`ftp` or `ftps`), `HOSTINGER_FTP_DIR` (`/public_html/society_app/`)
- **InfinityFree Dev (`dev` branch):**
  - `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`
  - `APP_KEY`, `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
  - `VAPID_SUBJECT`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`
  - `FCM_PROJECT_ID`, `FCM_CLIENT_EMAIL`, `FCM_PRIVATE_KEY`
- **Android Release Signing (`main` branch):**
  - `ANDROID_KEYSTORE_BASE64` (Base64-encoded `.jks` keystore; keep an offline backup!)
  - `ANDROID_KEYSTORE_PASSWORD`
  - `ANDROID_KEY_ALIAS`
  - `ANDROID_KEY_PASSWORD`

> **Important:** Production `.env` on Hostinger (`/public_html/society_app/.env`) must be created/managed directly on the server with `APP_URL=https://society.nexaquare.com` and Hostinger DB credentials. CI never generates or overwrites production `.env`.

---

## 4. Android Flavors & Local Builds

| Flavor | App Name | Application ID | Target URL | Local Build Command |
| :--- | :--- | :--- | :--- | :--- |
| `securegate` | SecureGate | `com.nexaquare.societyhub` | `https://society.nexaquare.com` | `./gradlew assembleSecuregateDebug` |
| `societyhub` | SocietyHub | `com.nexaquare.societyhub.infy` | `https://society.infy.click` | `./gradlew assembleSocietyhubDebug` |

*(Note: Both APKs can be installed side-by-side on the same device. For FCM push notifications on `SocietyHub`, register `com.nexaquare.societyhub.infy` in Firebase Console and replace `android/app/src/societyhub/google-services.json`.)*

---

## 5. Production Backup & Rollback Procedure

### Before Every Production Deployment
1. **Database backup:** In Hostinger hPanel → **Databases → phpMyAdmin → Export** (Quick/SQL) or **Backups** → download a snapshot of the production database.
2. **Application files backup:** In Hostinger hPanel → **Files → Backups** (or zip `/public_html/society_app` excluding `uploads/`).
3. Verify `/public_html/society_app/.env` and `/public_html/society_app/uploads/` are intact.

### Rollback Procedure (If a Deployment Breaks Production)
1. **Code rollback via Git:**
   ```bash
   git checkout main
   git revert <bad-commit-sha>
   git push origin main
   ```
   Approve the `production` environment in GitHub Actions to re-deploy the previous working state.
2. **Database rollback (only if a schema/data migration caused an issue):**
   - Restore the pre-deployment SQL backup via Hostinger hPanel → **phpMyAdmin → Import** (or Hostinger **Restore Backup**).
3. **Verify recovery:**
   - Check `https://society.nexaquare.com/api/health.php` returns HTTP `200` and `"status": "connected"`.
   - Smoke-test login, Guard Terminal, and Resident Dashboard.
