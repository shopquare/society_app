<?php
// modules/guard/profile.php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_middleware.php';
require_once __DIR__ . '/../../includes/csrf.php';

if (!isset($_SESSION['logged_in']) || !hasRole(4)) {
    header('Location: ' . appBasePath() . '/login');
    exit();
}
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?php echo $base; ?>/favicon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Guard Profile &amp; Security - SecureGate</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css?v=20261127">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">
    <nav class="bg-slate-900 shadow-md border-b border-slate-800 sticky top-0 z-50" style="padding-top: env(safe-area-inset-top, 0px);">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 flex justify-between h-16 items-center gap-2">
            <a href="<?php echo $base; ?>/guard/dashboard" class="flex items-center gap-2 text-sm font-semibold text-white hover:text-slate-200">
                <span aria-hidden="true">&larr;</span>
                <span>Gatekeeper Terminal</span>
            </a>
            <div class="flex items-center gap-3">
                <button type="button" onclick="this.querySelector('svg').classList.add('animate-spin'); window.location.reload();" aria-label="Refresh page" title="Refresh" class="p-2 text-slate-300 hover:text-white hover:bg-white/10 rounded-lg transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                </button>
                <span class="text-xs text-slate-400 hidden sm:inline">Guard Account</span>
                <form action="<?php echo $base; ?>/api/logout.php" method="POST" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white cursor-pointer">Sign Out</button>
                </form>
            </div>
        </div>
    </nav>

    <main class="flex-grow max-w-4xl mx-auto w-full px-4 sm:px-6 py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div>
            <h1 class="text-2xl font-bold text-slate-900 font-serif">My Guard Profile &amp; Password</h1>
            <p class="text-sm text-slate-500 mt-1" id="gp-society">Update your personal contact details or change your login password.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <section class="bg-white rounded-xl border border-slate-200 p-6">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Profile Details</h2>
                <form onsubmit="event.preventDefault(); saveGuardProfile();" class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Email (Login ID)</label>
                        <input type="email" id="gp-email" disabled class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-slate-100 text-slate-500">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">First Name *</label>
                            <input type="text" id="gp-fname" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Last Name *</label>
                            <input type="text" id="gp-lname" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Phone Number *</label>
                        <input type="tel" id="gp-phone" required class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="10-digit mobile">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Emergency Contact (Optional)</label>
                        <input type="tel" id="gp-emerg" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="Alternate phone">
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-brand-900 hover:bg-brand-800 text-white font-semibold rounded-lg cursor-pointer">Save Profile</button>
                </form>
            </section>

            <section class="bg-white rounded-xl border border-slate-200 p-6">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Change Password</h2>
                <form onsubmit="event.preventDefault(); changeGuardPassword();" class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Current Password *</label>
                        <input type="password" id="gp-cur-pw" required autocomplete="current-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">New Password (min 8 chars) *</label>
                        <input type="password" id="gp-new-pw" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Confirm New Password *</label>
                        <input type="password" id="gp-conf-pw" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-semibold rounded-lg cursor-pointer">Update Password</button>
                </form>
            </section>
        </div>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        document.addEventListener('DOMContentLoaded', loadGuardProfile);

        async function loadGuardProfile() {
            const res = await fetch(appPath('/api/guard_profile.php'));
            const r = await res.json();
            if (!res.ok || r.status !== 'success') return;
            const p = (r.data && r.data.profile) || r.profile || {};
            document.getElementById('gp-email').value = p.email || '';
            document.getElementById('gp-fname').value = p.first_name || '';
            document.getElementById('gp-lname').value = p.last_name || '';
            document.getElementById('gp-phone').value = p.phone_number || '';
            document.getElementById('gp-emerg').value = p.emergency_contact || '';
            if (p.society_name) {
                document.getElementById('gp-society').textContent = `${p.society_name} — Update your personal contact details or change your login password.`;
            }
        }

        async function saveGuardProfile() {
            const res = await fetch(appPath('/api/guard_profile.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'update_profile',
                    first_name: document.getElementById('gp-fname').value.trim(),
                    last_name: document.getElementById('gp-lname').value.trim(),
                    phone_number: document.getElementById('gp-phone').value.trim(),
                    emergency_contact: document.getElementById('gp-emerg').value.trim()
                })
            });
            const r = await res.json();
            showToast(r.message || 'Saved', res.ok ? 'success' : 'error');
        }

        async function changeGuardPassword() {
            const newPw = document.getElementById('gp-new-pw').value;
            const confPw = document.getElementById('gp-conf-pw').value;
            if (newPw !== confPw) {
                showToast('New password and confirmation do not match.', 'error');
                return;
            }
            const res = await fetch(appPath('/api/guard_profile.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'change_password',
                    current_password: document.getElementById('gp-cur-pw').value,
                    new_password: newPw,
                    confirm_password: confPw
                })
            });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            if (res.ok) {
                document.getElementById('gp-cur-pw').value = '';
                document.getElementById('gp-new-pw').value = '';
                document.getElementById('gp-conf-pw').value = '';
            }
        }
    </script>
</body>
</html>
