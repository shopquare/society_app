# Blocked & Untested Features Report

In accordance with strict audit rules, features requiring unavailable external services, third-party credentials, or physical mobile devices were **not** marked as passing.

| ID | Feature / Integration | Reason Blocked | Required Environment / Credentials | Status |
|---|---|---|---|---|
| `BLK-01` | Browser Web Push Notification Delivery | VAPID keys / browser push service worker subscription delivery against real Push API endpoints not exercised end-to-end | Valid `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` + HTTPS origin + granted browser push permission | **BLOCKED** |
| `BLK-02` | Transactional Email Dispatch | Local XAMPP has no configured external SMTP relay credentials | Valid SMTP host, port, username, password in `.env` | **BLOCKED** |
| `BLK-03` | WhatsApp Cloud API & SMS Gateway Dispatch | No WhatsApp Business / Twilio / MSG91 API keys configured locally (`cron_dispatch` / notification queue cannot send real external messages) | Provider API tokens & sandbox phone numbers | **BLOCKED** |
| `BLK-04` | Live UPI / Payment Gateway Webhook Verification | No Razorpay/PayU/UPI merchant webhook secret or bank callback simulator; UPI QR flow relies on manual user confirmation | Payment gateway sandbox merchant keys & webhook endpoint | **BLOCKED** |
| `BLK-05` | Native Android APK Push & Lock-Screen Alarm Flow on Localhost | Requires Android device/emulator pointed at local LAN IP + FCM/background polling runtime (`http://localhost` inside emulator resolves to device loopback) | Configured Android build (`BuildConfig`), ADB/AVD device or physical handset | **NOT TESTED (Localhost)** |
| `BLK-06` | Multi-Society & 40-User Full Regression on Live `society.infy.click` | Production InfinityFree DB was emptied per earlier instruction and production data/users must not be mutated during localhost QA audit | Production-safe staging environment | **BLOCKED (Strict Non-Mutation Rule)** |
