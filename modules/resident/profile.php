<?php
// modules/resident/profile.php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_middleware.php';
require_once __DIR__ . '/../../includes/csrf.php';

if (!isset($_SESSION['logged_in']) || !hasRole([1, 2, 3])) {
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
    <title>My Profile &amp; Password - Resident Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css?v=20261127">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">
    <?php $resActivePage = 'profile'; $resPageTitle = 'My Profile & Password'; require_once __DIR__ . '/navbar.php'; ?>

    <main id="main-content" class="flex-grow max-w-4xl mx-auto w-full px-4 sm:px-6 py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div>
            <h1 class="text-2xl font-bold text-slate-900 font-serif">My Profile &amp; Password</h1>
            <p class="text-sm text-slate-500 mt-1" id="up-meta">Update your contact details or change your login password.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-2xs">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Profile Details</h2>
                <form onsubmit="event.preventDefault(); saveUserProfile();" class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Email (Login ID)</label>
                        <input type="email" id="up-email" disabled class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-slate-100 text-slate-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Assigned Flat / Unit</label>
                        <input type="text" id="up-unit" disabled class="w-full px-3 py-2 border border-slate-200 rounded-lg bg-slate-100 text-slate-500">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">First Name *</label>
                            <input type="text" id="up-fname" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Last Name *</label>
                            <input type="text" id="up-lname" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Phone Number *</label>
                        <input type="tel" id="up-phone" required class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="10-digit mobile">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Emergency Contact (Optional)</label>
                        <input type="tel" id="up-emerg" class="w-full px-3 py-2 border border-slate-300 rounded-lg" placeholder="Alternate phone">
                    </div>
                    <button type="submit" id="up-save-btn" class="w-full py-2.5 bg-brand-900 hover:bg-brand-800 text-white font-semibold rounded-lg cursor-pointer">Save Profile</button>
                </form>
            </section>

            <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-2xs">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Change Password</h2>
                <form onsubmit="event.preventDefault(); changeUserPassword();" class="space-y-3 text-sm">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Current Password *</label>
                        <input type="password" id="up-cur-pw" required autocomplete="current-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">New Password (min 8 chars) *</label>
                        <input type="password" id="up-new-pw" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Confirm New Password *</label>
                        <input type="password" id="up-conf-pw" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <button type="submit" id="up-pw-btn" class="w-full py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-semibold rounded-lg cursor-pointer">Update Password</button>
                </form>
            </section>
        </div>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;

        async function loadUserProfile() {
            try {
                const res = await fetch(appPath('/api/user_profile.php'));
                const r = await res.json();
                if (!res.ok || r.status !== 'success') return showToast(r.message || 'Unable to load profile.', 'error');
                const p = (r.data && r.data.profile) || r.profile || {};
                document.getElementById('up-email').value = p.email || '';
                document.getElementById('up-unit').value = p.unit_number ? `Unit ${p.unit_number}` : 'Not Assigned';
                document.getElementById('up-fname').value = p.first_name || '';
                document.getElementById('up-lname').value = p.last_name || '';
                document.getElementById('up-phone').value = p.phone_number || '';
                document.getElementById('up-emerg').value = p.emergency_contact || '';
                if (p.society_name) {
                    document.getElementById('up-meta').textContent = `${p.society_name} — Update your contact details or change your login password.`;
                }
            } catch (_) {
                showToast('Unable to load profile.', 'error');
            }
        }

        async function saveUserProfile() {
            const btn = document.getElementById('up-save-btn');
            if (btn) { btn.disabled = true; btn.innerText = 'Saving...'; }
            try {
                const res = await fetch(appPath('/api/user_profile.php'), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        csrf_token: csrfToken,
                        action: 'update_profile',
                        first_name: document.getElementById('up-fname').value.trim(),
                        last_name: document.getElementById('up-lname').value.trim(),
                        phone_number: document.getElementById('up-phone').value.trim(),
                        emergency_contact: document.getElementById('up-emerg').value.trim(),
                    })
                });
                const r = await res.json();
                showToast(r.message || (res.ok ? 'Profile updated.' : 'Failed to update profile.'), res.ok ? 'success' : 'error');
            } catch (_) {
                showToast('Network error while saving profile.', 'error');
            } finally {
                if (btn) { btn.disabled = false; btn.innerText = 'Save Profile'; }
            }
        }

        async function changeUserPassword() {
            const btn = document.getElementById('up-pw-btn');
            if (btn) { btn.disabled = true; btn.innerText = 'Updating...'; }
            try {
                const res = await fetch(appPath('/api/user_profile.php'), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({
                        csrf_token: csrfToken,
                        action: 'change_password',
                        current_password: document.getElementById('up-cur-pw').value,
                        new_password: document.getElementById('up-new-pw').value,
                        confirm_password: document.getElementById('up-conf-pw').value,
                    })
                });
                const r = await res.json();
                showToast(r.message || (res.ok ? 'Password changed.' : 'Failed to change password.'), res.ok ? 'success' : 'error');
                if (res.ok) {
                    document.getElementById('up-cur-pw').value = '';
                    document.getElementById('up-new-pw').value = '';
                    document.getElementById('up-conf-pw').value = '';
                }
            } catch (_) {
                showToast('Network error while updating password.', 'error');
            } finally {
                if (btn) { btn.disabled = false; btn.innerText = 'Update Password'; }
            }
        }

        document.addEventListener('DOMContentLoaded', loadUserProfile);
    </script>
</body>
</html>
