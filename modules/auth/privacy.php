<?php
// modules/auth/privacy.php
// Public Privacy Policy page for Google Play Store & Web (https://society.nexaquare.com/privacy)
require_once __DIR__ . '/../../config/env.php';
require_once __DIR__ . '/../../includes/auth_middleware.php';
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Privacy Policy - SecureGate</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex flex-col">
    <header class="bg-brand-900 text-white py-5 px-4 shadow-sm">
        <div class="max-w-4xl mx-auto flex items-center justify-between">
            <a href="<?php echo $base; ?>/login" class="flex items-center gap-3">
                <div class="w-9 h-9 bg-white/10 rounded-lg flex items-center justify-center border border-white/20">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                </div>
                <div>
                    <div class="font-bold text-lg font-serif leading-tight">SecureGate</div>
                    <div class="text-[11px] text-slate-300">Society Security &amp; Community Platform</div>
                </div>
            </a>
            <a href="<?php echo $base; ?>/login" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 transition">Back to Sign In</a>
        </div>
    </header>

    <main class="flex-grow max-w-4xl mx-auto w-full px-4 sm:px-6 py-8">
        <article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6 text-sm leading-relaxed text-slate-700">
            <div class="border-b border-slate-100 pb-4">
                <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 font-serif">Privacy Policy</h1>
                <p class="text-xs text-slate-500 mt-1">Effective Date: December 24, 2026 &bull; Package: <code class="bg-slate-100 px-1.5 py-0.5 rounded">com.nexaquare.societyhub</code> &bull; Website: <a href="https://society.nexaquare.com" class="text-brand-900 underline">https://society.nexaquare.com</a></p>
            </div>

            <section class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 font-serif">1. Overview</h2>
                <p>SecureGate ("we", "our", or "the App"), operated by Nexaquare, provides residential society security, visitor gate verification, emergency SOS alerts, and community billing management for registered housing societies, residents, committee members, and security guards.</p>
            </section>

            <section class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 font-serif">2. Information We Collect</h2>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li><strong>Account &amp; Profile Information:</strong> Name, email address, phone number, flat/unit number, and society membership role (Resident, Committee, Guard, or Admin).</li>
                    <li><strong>Visitor &amp; Gate Security Logs:</strong> Visitor name, phone number, purpose, vehicle number, entry/exit timestamps, and visitor verification photos captured by gate security guards using the device camera.</li>
                    <li><strong>Device &amp; Push Notification Tokens:</strong> Firebase Cloud Messaging (FCM) tokens and session cookies required to deliver real-time visitor arrival alerts, emergency SOS alerts, and maintain authenticated sessions.</li>
                    <li><strong>Billing &amp; Maintenance Records:</strong> Maintenance invoice details, payment status, and transaction reference IDs (processed via your society's configured Razorpay gateway or manual UPI/UTR verification). We do not store raw credit/debit card numbers.</li>
                </ul>
            </section>

            <section class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 font-serif">3. App Permissions &amp; How They Are Used</h2>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li><strong>Camera (<code class="text-xs bg-slate-100 px-1 rounded">CAMERA</code>):</strong> Used strictly by authorized security guards at society gates to capture visitor photos for resident approval and security records, and for optional document uploads.</li>
                    <li><strong>Notifications (<code class="text-xs bg-slate-100 px-1 rounded">POST_NOTIFICATIONS</code>):</strong> Used to notify residents of incoming visitors, deliveries, society notices, and emergency SOS alerts.</li>
                    <li><strong>Full-Screen Intent / Alert Display (<code class="text-xs bg-slate-100 px-1 rounded">USE_FULL_SCREEN_INTENT</code>):</strong> Used to display urgent incoming gate-call / visitor approval alerts so residents can promptly approve or deny gate entry even when the screen is locked.</li>
                </ul>
            </section>

            <section class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 font-serif">4. Data Sharing &amp; Tenant Isolation</h2>
                <p>Your society's data is strictly isolated per housing society. Visitor photos, gate logs, and resident records are accessible only to authorized members, guards, and committee administrators of your registered society. We do not sell personal data to third parties.</p>
            </section>

            <section class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 font-serif">5. Data Security &amp; Retention</h2>
                <p>All communication between the SecureGate app and our servers is encrypted in transit using HTTPS/TLS. Passwords are stored using secure bcrypt hashing, and private visitor photos and society documents are protected by signed access controls. Data is retained while your society account remains active or as required by society security/audit rules.</p>
            </section>

            <section class="space-y-2">
                <h2 class="text-lg font-bold text-slate-900 font-serif">6. Account Deletion &amp; Contact</h2>
                <p>Residents and staff can request account deactivation or data deletion through their Society Administrator, or by contacting our platform team directly at <a href="mailto:developer@nexaquare.com" class="text-brand-900 font-semibold underline">developer@nexaquare.com</a>.</p>
            </section>
        </article>
    </main>

    <footer class="py-6 text-center text-xs text-slate-400">
        &copy; <?php echo date('Y'); ?> SecureGate &bull; Nexaquare. All rights reserved.
    </footer>
</body>
</html>
