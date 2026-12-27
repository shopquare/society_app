<?php
// modules/platform/dashboard.php
require_once __DIR__ . '/../../config/db.php';
requirePermission('saas.platform');
if (!isPlatformSuperAdmin()) {
    http_response_code(403);
    exit('Forbidden: Platform Super Admin required.');
}
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>SaaS Platform Command Center - SecureGate</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex flex-col">
    <?php $activeTab = 'platform'; require_once __DIR__ . '/../admin/navbar.php'; ?>
    <main class="flex-grow max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 font-serif">Multi-Society SaaS Platform Console</h1>
                <p class="text-sm text-slate-500 mt-1">Manage tenant societies, subscription tiers, quotas, users across societies, SaaS invoices, and support escalations.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select id="global-soc-filter" onchange="onGlobalSocietyFilterChange()" class="px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-700">
                    <option value="">All Societies (Global View)</option>
                </select>
                <a href="<?php echo $base; ?>/register-society" target="_blank" class="px-4 py-2 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg">+ Onboard New Society</a>
            </div>
        </div>

        <div id="saas-kpis" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4"></div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-6 h-fit">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Assign / Renew Society Plan</h2>
                <form onsubmit="event.preventDefault(); assignSub();" class="space-y-3 text-sm">
                    <select id="sub-soc" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white"></select>
                    <select id="sub-plan" required class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white"></select>
                    <div class="grid grid-cols-2 gap-2">
                        <select id="sub-cycle" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                            <option value="Monthly">Monthly</option>
                            <option value="Annual">Annual</option>
                        </select>
                        <select id="sub-status" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                            <option value="Active">Active</option>
                            <option value="Trial">14d Trial</option>
                            <option value="Grace_Period">Grace Period</option>
                            <option value="Expired">Expired (Read-Only)</option>
                        </select>
                    </div>
                    <label class="inline-flex items-center gap-1.5 text-xs"><input type="checkbox" id="sub-gen-inv" checked> Generate SaaS Billing Invoice</label>
                    <button type="submit" class="w-full py-2.5 bg-brand-900 text-white font-semibold rounded-lg cursor-pointer">Update Society Subscription</button>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 font-serif">Registered Tenant Societies</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Filter by Active, About to Expire (≤7d), or Expired • Auto-emails renewal + 2 follow-ups (2d gap).</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <select id="soc-health-filter" onchange="renderSocietiesTable()" class="px-2.5 py-1.5 border border-slate-300 rounded-lg bg-white font-semibold">
                            <option value="">All Subscriptions</option>
                            <option value="active">Active</option>
                            <option value="expiring_soon">About to Expire (≤7d)</option>
                            <option value="expired">Expired / Grace</option>
                        </select>
                        <button type="button" onclick="runRenewalRemindersNow()" class="px-3 py-1.5 rounded-lg bg-indigo-700 hover:bg-indigo-800 text-white font-bold cursor-pointer">Send Renewal Emails</button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs whitespace-nowrap">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Society &amp; Code</th>
                                <th class="px-4 py-3">Plan &amp; Cycle</th>
                                <th class="px-4 py-3">Usage (Flats/Users)</th>
                                <th class="px-4 py-3">Sub Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="saas-socs-tbody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Subscription Plans &amp; Pricing Tiers</h2>
                    <p class="text-xs text-slate-500">Edit pricing, flat/guard/gate quotas, feature flags, or create new tiers.</p>
                </div>
                <button type="button" onclick="openPlanModal(null)" class="px-3.5 py-2 text-xs font-bold bg-brand-900 hover:bg-brand-800 text-white rounded-lg cursor-pointer">+ New Plan Tier</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Pricing (Mo / Yr)</th>
                            <th class="px-4 py-3">Quotas (Flats / Guards / Gates)</th>
                            <th class="px-4 py-3">Features</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="saas-plans-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="font-bold text-slate-900 mb-3">SaaS Platform Billing Invoices</h2>
                <div id="saas-inv-list" class="space-y-2 text-xs">Loading...</div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-5">
                <h2 class="font-bold text-slate-900 mb-3">Society Support Tickets</h2>
                <div id="saas-tkt-list" class="space-y-2 text-xs">Loading...</div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">All Societies Users Directory</h2>
                    <p class="text-xs text-slate-500">View accounts across every society (Developer / Platform Super Admin belongs to no specific society).</p>
                </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                    <button type="button" onclick="openDevModal()" class="px-3 py-1.5 font-bold bg-indigo-700 hover:bg-indigo-800 text-white rounded-lg cursor-pointer">+ New Developer</button>
                    <select id="user-role-filter" onchange="renderPlatformUsers()" class="px-3 py-1.5 border border-slate-300 rounded-lg bg-white">
                        <option value="">All Roles</option>
                        <option value="1">Super Admin / Developer</option>
                        <option value="2">Committee</option>
                        <option value="3">Resident</option>
                        <option value="4">Guard</option>
                    </select>
                    <input type="text" id="user-search-filter" oninput="renderPlatformUsers()" placeholder="Search name or email..." class="px-3 py-1.5 border border-slate-300 rounded-lg bg-white">
                </div>
            </div>
            <div class="overflow-x-auto max-h-96 overflow-y-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                        <tr>
                            <th class="px-4 py-3">User</th>
                            <th class="px-4 py-3">Society Scope</th>
                            <th class="px-4 py-3">Role</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="saas-users-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-slate-200 p-6">
                <h2 class="text-lg font-bold text-slate-900 font-serif mb-1">Broadcast to Society Admins</h2>
                <p class="text-xs text-slate-500 mb-4">Send an urgent platform notice to all Society Super Admins (or only the currently filtered society).</p>
                <form onsubmit="event.preventDefault(); sendAdminBroadcast();" class="space-y-3 text-xs">
                    <input type="text" id="plat-bc-title" required placeholder="Announcement title (e.g. Scheduled Maintenance / APK v2.0.1)" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    <textarea id="plat-bc-msg" rows="3" required placeholder="Message to Society Super Admins..." class="w-full px-3 py-2 border border-slate-300 rounded-lg"></textarea>
                    <button type="submit" class="px-4 py-2.5 bg-brand-900 hover:bg-brand-800 text-white font-bold rounded-lg cursor-pointer">Send Broadcast</button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-lg font-bold text-slate-900 font-serif">System Health &amp; Migrations</h2>
                        <span class="px-2.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[11px] font-bold">Platform Runtime</span>
                    </div>
                    <div id="plat-health-grid" class="grid grid-cols-2 gap-3 text-xs"></div>
                </div>
                <div class="flex flex-wrap items-center gap-2 pt-4 mt-4 border-t border-slate-100">
                    <button type="button" onclick="runPlatformMigration()" class="px-3.5 py-2 text-xs font-bold bg-slate-900 hover:bg-slate-800 text-white rounded-lg cursor-pointer">Run DB Migrations</button>
                    <button type="button" id="btn-db-backup" onclick="downloadDatabaseBackup()" class="px-3.5 py-2 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg cursor-pointer">Download Full DB Backup (.sql)</button>
                    <a href="<?php echo $base; ?>/api/health.php" target="_blank" class="px-3.5 py-2 text-xs font-semibold border border-slate-300 rounded-lg text-slate-700 hover:bg-slate-50">View /api/health.php</a>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Outbound Email Buckets &amp; SMTP Verification</h2>
                    <p class="text-xs text-slate-500">Check active sender addresses for each notification category and send a live test email per bucket.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5">Bucket</th>
                            <th class="px-4 py-2.5">Active Sender (From)</th>
                            <th class="px-4 py-2.5">SMTP User</th>
                            <th class="px-4 py-2.5">Mode</th>
                            <th class="px-4 py-2.5 text-right">Verify</th>
                        </tr>
                    </thead>
                    <tbody id="plat-email-buckets-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Email &amp; Notification Delivery Logs</h2>
                    <p class="text-xs text-slate-500">Verify sent, failed, or skipped emails, push notifications, and alerts across all societies.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <select id="deliv-channel-filter" onchange="renderDeliveries()" class="px-3 py-1.5 border border-slate-300 rounded-lg bg-white">
                        <option value="">All Channels</option>
                        <option value="email">Email</option>
                        <option value="android">Android Push</option>
                        <option value="web_push">Web Push</option>
                        <option value="in_app">In-App</option>
                        <option value="whatsapp">WhatsApp</option>
                        <option value="sms">SMS</option>
                    </select>
                    <select id="deliv-status-filter" onchange="renderDeliveries()" class="px-3 py-1.5 border border-slate-300 rounded-lg bg-white">
                        <option value="">All Statuses</option>
                        <option value="Sent">Sent</option>
                        <option value="Failed">Failed</option>
                        <option value="Pending">Pending</option>
                        <option value="Skipped">Skipped</option>
                    </select>
                    <input type="text" id="deliv-search-filter" oninput="renderDeliveries()" placeholder="Search recipient, title, response..." class="px-3 py-1.5 border border-slate-300 rounded-lg bg-white">
                </div>
            </div>
            <div class="overflow-x-auto max-h-80 overflow-y-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                        <tr>
                            <th class="px-4 py-2.5">Time</th>
                            <th class="px-4 py-2.5">Society</th>
                            <th class="px-4 py-2.5">Recipient</th>
                            <th class="px-4 py-2.5">Channel</th>
                            <th class="px-4 py-2.5">Title</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5">Provider Response</th>
                        </tr>
                    </thead>
                    <tbody id="saas-deliveries-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Cross-Society Platform Audit Logs</h2>
                    <p class="text-xs text-slate-500">Security, billing, and administrative events across all tenant societies.</p>
                </div>
                <input type="text" id="audit-search-filter" oninput="renderPlatformAudits()" placeholder="Filter action, email, details..." class="px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
            </div>
            <div class="overflow-x-auto max-h-80 overflow-y-auto">
                <table class="w-full text-left text-xs whitespace-nowrap">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 sticky top-0">
                        <tr>
                            <th class="px-4 py-2.5">Time</th>
                            <th class="px-4 py-2.5">Society</th>
                            <th class="px-4 py-2.5">Actor</th>
                            <th class="px-4 py-2.5">Action</th>
                            <th class="px-4 py-2.5">Details</th>
                        </tr>
                    </thead>
                    <tbody id="saas-audits-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Platform Google AdSense (Free Plan Only)</h2>
                    <p class="text-xs text-slate-500">Only Developer / Platform Super Admin can configure AdSense. When enabled, ads appear only for societies on the Free Community plan.</p>
                </div>
                <span class="px-2.5 py-1 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-bold">Free Tier Monetization</span>
            </div>
            <form onsubmit="event.preventDefault(); savePlatformAdsense();" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end text-xs">
                <label class="inline-flex items-center gap-2 p-2.5 bg-slate-50 border border-slate-200 rounded-lg font-bold text-slate-800 cursor-pointer">
                    <input type="checkbox" id="plat-ads-en" class="w-4 h-4">
                    <span>Enable AdSense</span>
                </label>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Publisher ID</label>
                    <input type="text" id="plat-ads-pub" placeholder="ca-pub-XXXXXXXXXXXXXXXX" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Ad Slot ID</label>
                    <input type="text" id="plat-ads-slot" placeholder="1234567890" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <button type="submit" class="py-2.5 px-4 bg-brand-900 text-white font-bold rounded-lg cursor-pointer">Save AdSense Settings</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Platform Android AdMob (Free Plan Only)</h2>
                    <p class="text-xs text-slate-500">Only Developer / Platform Super Admin can control Android AdMob. Adaptive bottom banners show strictly to Residents on Free Community plans inside the APK (never on Login, Guard, Admin, or SOS screens).</p>
                </div>
                <span class="px-2.5 py-1 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold">Android APK &bull; Free Tier</span>
            </div>
            <div class="mb-3 text-[11px] text-slate-600 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2">
                <span><strong>Manifest App ID:</strong> <code class="font-mono text-slate-800">ca-app-pub-6326713976005779~7420503908</code></span>
                <span><strong>app-ads.txt:</strong> <a href="<?php echo $base; ?>/app-ads.txt" target="_blank" rel="noopener noreferrer" class="text-brand-900 font-semibold underline">/app-ads.txt</a></span>
            </div>
            <form onsubmit="event.preventDefault(); savePlatformAdmob();" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end text-xs">
                <label class="inline-flex items-center gap-2 p-2.5 bg-slate-50 border border-slate-200 rounded-lg font-bold text-slate-800 cursor-pointer">
                    <input type="checkbox" id="plat-admob-en" class="w-4 h-4">
                    <span>Enable Android AdMob</span>
                </label>
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-700 mb-1">Banner Ad Unit ID (Slash <code class="font-mono">/</code> format)</label>
                    <input type="text" id="plat-admob-unit" placeholder="ca-app-pub-6326713976005779/YYYYYYYYYY" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                </div>
                <button type="submit" class="py-2.5 px-4 bg-brand-900 text-white font-bold rounded-lg cursor-pointer">Save AdMob Settings</button>
            </form>
            <p class="text-[11px] text-slate-400 mt-2">Note: Debug APK builds automatically display Google's official test banner ID so you never risk invalid-traffic flags while testing.</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Free-Plan "Advertise With Us" &amp; Developer Contact</h2>
                    <p class="text-xs text-slate-500">Controls resident self-service ad submissions on <strong>Free Plan</strong> societies. When OFF, Free-Plan residents see your Developer contact details (not the Society Admin's).</p>
                </div>
                <span class="px-2.5 py-1 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 text-[11px] font-bold">Free Plan Control</span>
            </div>
            <form onsubmit="event.preventDefault(); savePlatformResidentAds();" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end text-xs">
                <label class="inline-flex items-center gap-2 p-2.5 bg-slate-50 border border-slate-200 rounded-lg font-bold text-slate-800 cursor-pointer lg:col-span-2">
                    <input type="checkbox" id="plat-res-ads-en" class="w-4 h-4">
                    <span>Allow Free-Plan Resident Ad Submissions</span>
                </label>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Developer Contact Name</label>
                    <input type="text" id="plat-res-cname" placeholder="Nexaquare Team" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Phone / WhatsApp</label>
                    <input type="tel" id="plat-res-cphone" placeholder="+91 9876543210" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Contact Email</label>
                    <input type="email" id="plat-res-cemail" placeholder="developer@nexaquare.com" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">UPI ID (when ON)</label>
                    <input type="text" id="plat-res-upi" placeholder="nexaquare@upi" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div class="sm:col-span-2 lg:col-span-6 flex justify-end">
                    <button type="submit" class="py-2.5 px-5 bg-brand-900 hover:bg-brand-800 text-white font-bold rounded-lg cursor-pointer">Save Free-Plan Ad Contact Settings</button>
                </div>
            </form>
        </div>
    </main>

    <!-- Support Ticket Reply Modal -->
    <div id="tkt-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-slate-900 font-serif">Update Support Ticket</h3>
                <button type="button" onclick="closeTicketModal()" class="text-slate-400 hover:text-slate-700 text-lg font-bold cursor-pointer">&times;</button>
            </div>
            <form onsubmit="event.preventDefault(); submitTicketReply();" class="space-y-3 text-xs">
                <input type="hidden" id="tm-id">
                <div id="tm-subject" class="font-bold text-slate-800 bg-slate-50 p-2.5 rounded-lg border border-slate-200"></div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Status</label>
                    <select id="tm-status" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option value="Open">Open</option>
                        <option value="In_Progress">In Progress</option>
                        <option value="Resolved">Resolved</option>
                        <option value="Closed">Closed</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Platform Response</label>
                    <textarea id="tm-resp" rows="3" placeholder="Write response to society..." class="w-full px-3 py-2 border border-slate-300 rounded-lg"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeTicketModal()" class="px-4 py-2 rounded-lg border border-slate-300 font-semibold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-brand-900 text-white font-semibold cursor-pointer">Save Ticket</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Create Developer Modal -->
    <div id="dev-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-slate-900 font-serif">Create Developer Account</h3>
                <button type="button" onclick="closeDevModal()" class="text-slate-400 hover:text-slate-700 text-lg font-bold cursor-pointer">&times;</button>
            </div>
            <form onsubmit="event.preventDefault(); createDeveloper();" class="space-y-3 text-xs">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">First Name</label>
                        <input type="text" id="dm-first" required value="Platform" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Last Name</label>
                        <input type="text" id="dm-last" required value="Developer" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Email *</label>
                    <input type="email" id="dm-email" required placeholder="dev2@nexaquare.com" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Password (min 8 chars) *</label>
                    <input type="password" id="dm-pass" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeDevModal()" class="px-4 py-2 rounded-lg border border-slate-300 font-semibold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-700 text-white font-semibold cursor-pointer">Create Developer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Subscription Plan Editor Modal -->
    <div id="plan-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 id="plan-modal-title" class="text-lg font-bold text-slate-900 font-serif">Edit Subscription Plan</h3>
                <button type="button" onclick="closePlanModal()" class="text-slate-400 hover:text-slate-700 text-lg font-bold cursor-pointer">&times;</button>
            </div>
            <form onsubmit="event.preventDefault(); savePlan();" class="space-y-3 text-xs">
                <input type="hidden" id="pm-id">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Plan Name *</label>
                        <input type="text" id="pm-name" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Slug *</label>
                        <input type="text" id="pm-slug" required placeholder="e.g. growth" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Monthly Price (₹)</label>
                        <input type="number" step="0.01" min="0" id="pm-mo" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Annual Price (₹)</label>
                        <input type="number" step="0.01" min="0" id="pm-ann" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Max Flats</label>
                        <input type="number" min="5" id="pm-flats" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Max Guards</label>
                        <input type="number" min="1" id="pm-guards" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">Max Gates</label>
                        <input type="number" min="1" id="pm-gates" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1.5">Enabled Features</label>
                    <div class="grid grid-cols-2 gap-2 bg-slate-50 p-3 rounded-lg border border-slate-200">
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-multi_gate"> Multi-Gate</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-community_suite"> Community Suite</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-financial_v2"> Financial v2</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-service_directory"> Service Directory</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-document_vault"> Document Vault</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-whatsapp_alerts"> WhatsApp Alerts</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-api_access"> API Access</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" id="pm-f-company_ads"> Company Ads</label>
                    </div>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Custom Plan Card Feature Lines <span class="font-normal text-slate-400">(optional, one per line)</span></label>
                    <textarea id="pm-display-features" rows="3" placeholder="Leave blank to auto-list enabled features, or enter custom lines e.g.:&#10;24/7 Visitor &amp; Delivery Gate Pass&#10;Online UPI Maintenance Dues" class="w-full px-3 py-2 border border-slate-300 rounded-lg"></textarea>
                </div>
                <label class="inline-flex items-center gap-2 font-semibold text-slate-700"><input type="checkbox" id="pm-active" checked> Plan Active (visible in registration)</label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closePlanModal()" class="px-4 py-2 rounded-lg border border-slate-300 font-semibold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-brand-900 text-white font-semibold cursor-pointer">Save Plan</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        let platformSocieties = [];
        let platformPlans = [];
        let platformUsers = [];
        let platformTickets = [];
        let platformAudits = [];
        let platformDeliveries = [];
        let selectedSocietyFilter = '';
        document.addEventListener('DOMContentLoaded', loadPlatform);

        function onGlobalSocietyFilterChange() {
            selectedSocietyFilter = document.getElementById('global-soc-filter').value;
            if (selectedSocietyFilter) {
                const subSoc = document.getElementById('sub-soc');
                if (subSoc) subSoc.value = selectedSocietyFilter;
            }
            loadPlatform();
        }

        function focusSocietyFilter(sid) {
            const sel = document.getElementById('global-soc-filter');
            if (!sel) return;
            sel.value = String(sid || '');
            onGlobalSocietyFilterChange();
        }

        async function loadPlatform() {
            const qs = selectedSocietyFilter ? `?society_id=${encodeURIComponent(selectedSocietyFilter)}` : '';
            const res = await fetch(appPath(`/api/platform_admin.php${qs}`));
            const r = await res.json();
            if (!res.ok || r.status !== 'success') return;
            const d = r.data || r;

            const k = d.kpis || {};
            document.getElementById('saas-kpis').innerHTML = `
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Total Societies</span><div class="text-2xl font-black text-slate-900 mt-1">${k.total_societies || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Active Subs</span><div class="text-2xl font-black text-emerald-700 mt-1">${k.sub_active ?? k.active_societies ?? 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-amber-200 bg-amber-50/30"><span class="text-xs font-bold text-amber-700 uppercase">About to Expire</span><div class="text-2xl font-black text-amber-700 mt-1">${k.sub_expiring_soon || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-rose-200 bg-rose-50/30"><span class="text-xs font-bold text-rose-700 uppercase">Expired Subs</span><div class="text-2xl font-black text-rose-600 mt-1">${k.sub_expired || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Collected SaaS</span><div class="text-2xl font-black text-emerald-700 mt-1">₹${parseFloat(k.collected_revenue || 0).toFixed(0)}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Pending Dues</span><div class="text-2xl font-black text-rose-600 mt-1">₹${parseFloat(k.pending_dues || 0).toFixed(0)}</div></div>`;

            const socs = d.societies || [];
            platformSocieties = socs;
            const plans = d.plans || [];
            platformPlans = plans;
            platformUsers = d.users || [];
            platformTickets = d.tickets || [];
            platformAudits = d.audit_logs || [];
            platformDeliveries = d.deliveries || [];

            const globalFilter = document.getElementById('global-soc-filter');
            if (globalFilter) {
                globalFilter.innerHTML = `<option value="">All Societies (Global View)</option>` +
                    socs.map(s => `<option value="${s.id}">${escapeHtml(s.society_name)} (${escapeHtml(s.society_code)})</option>`).join('');
                globalFilter.value = selectedSocietyFilter;
            }

            document.getElementById('sub-soc').innerHTML = socs.map(s => `<option value="${s.id}">${escapeHtml(s.society_name)} (${escapeHtml(s.society_code)})</option>`).join('');
            if (selectedSocietyFilter) {
                document.getElementById('sub-soc').value = selectedSocietyFilter;
            }
            document.getElementById('sub-plan').innerHTML = plans.map(p => `<option value="${p.id}">${escapeHtml(p.plan_name)} (₹${parseFloat(p.monthly_price).toFixed(0)}/mo)</option>`).join('');

            document.getElementById('saas-plans-tbody').innerHTML = plans.map(p => {
                let flags = {};
                try { flags = JSON.parse(p.features_json || '{}'); } catch (_) {}
                const enabled = Object.keys(flags).filter(k => flags[k]).map(k => `<span class="px-1.5 py-0.5 bg-slate-100 text-slate-700 rounded">${escapeHtml(k)}</span>`).join(' ');
                return `<tr class="hover:bg-slate-50">
                    <td class="px-4 py-3"><div class="font-bold text-slate-900">${escapeHtml(p.plan_name)}</div><div class="font-mono text-[11px] text-slate-400">${escapeHtml(p.plan_slug)}</div></td>
                    <td class="px-4 py-3 font-semibold">₹${parseFloat(p.monthly_price).toFixed(0)}/mo • ₹${parseFloat(p.annual_price).toFixed(0)}/yr</td>
                    <td class="px-4 py-3">${p.max_flats} Flats • ${p.max_guards} Guards • ${p.max_gates} Gates</td>
                    <td class="px-4 py-3 max-w-xs whitespace-normal"><div class="flex flex-wrap gap-1">${enabled || '<span class="text-slate-400">Basic</span>'}</div></td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded font-semibold ${Number(p.is_active) === 1 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'}">${Number(p.is_active) === 1 ? 'Active' : 'Hidden'}</span></td>
                    <td class="px-4 py-3 text-right"><button type="button" onclick="openPlanModal(${p.id})" class="px-2.5 py-1 rounded border border-slate-300 font-semibold hover:bg-slate-100 cursor-pointer">Edit</button></td>
                </tr>`;
            }).join('');

            renderSocietiesTable();

            renderPlatformUsers();
            renderDeliveries();
            renderPlatformAudits();

            const h = d.system_health || {};
            const healthEl = document.getElementById('plat-health-grid');
            if (healthEl) {
                healthEl.innerHTML = `
                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200"><div class="text-slate-400">PHP Version</div><div class="font-bold text-slate-900 mt-0.5">${escapeHtml(h.php_version || '')}</div></div>
                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200"><div class="text-slate-400">Timezone</div><div class="font-bold text-slate-900 mt-0.5">${escapeHtml(h.timezone || 'Asia/Kolkata')}</div></div>
                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200"><div class="text-slate-400">Uploads Disk</div><div class="font-bold text-slate-900 mt-0.5">${h.uploads_mb ?? 0} MB</div></div>
                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200"><div class="text-slate-400">Platform Razorpay</div><div class="font-bold mt-0.5 ${h.razorpay_configured ? 'text-emerald-700' : 'text-amber-700'}">${h.razorpay_configured ? 'Configured' : 'Manual UTR'}</div></div>
                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 col-span-2"><div class="text-slate-400">Outbound Email (SMTP)</div><div class="font-bold mt-0.5 ${h.smtp_configured ? 'text-emerald-700' : 'text-amber-700'}">${h.smtp_configured ? 'Authenticated SMTP Configured' : 'Using PHP mail() fallback — add SMTP_HOST/USER/PASS in .env'}</div></div>`;
            }

            const buckets = h.email_buckets || [];
            const bTbody = document.getElementById('plat-email-buckets-tbody');
            if (bTbody) {
                bTbody.innerHTML = buckets.length ? buckets.map(b => {
                    const badge = b.smtp_ready
                        ? (b.custom ? '<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold">Custom SMTP</span>' : '<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">Default SMTP</span>')
                        : '<span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 font-semibold">mail() Fallback</span>';
                    return `<tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 font-mono font-bold text-slate-900">${escapeHtml(b.bucket)}</td>
                        <td class="px-4 py-2.5 text-slate-700">${escapeHtml(b.from || '—')}</td>
                        <td class="px-4 py-2.5 text-slate-500">${escapeHtml(b.user || '—')}</td>
                        <td class="px-4 py-2.5">${badge}</td>
                        <td class="px-4 py-2.5 text-right"><button type="button" data-test-email-cat="${escapeHtml(b.category)}" class="px-2.5 py-1 rounded border border-brand-200 text-brand-900 font-semibold hover:bg-brand-50 cursor-pointer">Test ${escapeHtml(b.bucket)}</button></td>
                    </tr>`;
                }).join('') : '<tr><td colspan="5" class="px-4 py-4 text-center text-slate-400">No email buckets loaded.</td></tr>';
            }

            const invs = d.saas_invoices || [];
            document.getElementById('saas-inv-list').innerHTML = invs.length ? invs.map(i => `
                <div class="p-3 border border-slate-100 rounded-lg flex justify-between items-center">
                    <div><strong>${escapeHtml(i.invoice_number)}</strong> • ${escapeHtml(i.society_name)} (${escapeHtml(i.billing_period)})</div>
                    <div class="flex items-center gap-2"><span class="font-bold">₹${parseFloat(i.amount).toFixed(0)}</span>${i.status === 'Unpaid' ? `<button onclick="markPaid(${i.id})" class="px-2 py-1 bg-emerald-700 text-white rounded cursor-pointer">Mark Paid</button>` : `<span class="text-emerald-700 font-bold">${escapeHtml(i.status)}</span>`}<button onclick="resendSaasInvoice(${i.id})" class="px-2 py-1 rounded border border-indigo-200 text-indigo-800 font-semibold cursor-pointer">Resend Invoice</button></div>
                </div>`).join('') : '<p class="text-slate-400">No SaaS billing invoices generated yet.</p>';

            const tkts = d.tickets || [];
            document.getElementById('saas-tkt-list').innerHTML = tkts.length ? tkts.map(t => `
                <div class="p-3 border border-slate-100 rounded-lg flex justify-between items-center gap-2">
                    <div>
                        <div><strong>${escapeHtml(t.subject)}</strong> • ${escapeHtml(t.society_name)} <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">${escapeHtml(t.status)}</span></div>
                        ${t.platform_response ? `<div class="text-[11px] text-slate-500 mt-0.5">Reply: ${escapeHtml(t.platform_response)}</div>` : ''}
                    </div>
                    <button onclick="openTicketModal(${t.id})" class="px-2.5 py-1 bg-brand-900 text-white rounded cursor-pointer shrink-0">Reply / Update</button>
                </div>`).join('') : '<p class="text-slate-400">Zero open platform support tickets.</p>';

            if (d.adsense) {
                document.getElementById('plat-ads-en').checked = Boolean(Number(d.adsense.adsense_enabled));
                document.getElementById('plat-ads-pub').value = d.adsense.adsense_publisher_id || '';
                document.getElementById('plat-ads-slot').value = d.adsense.adsense_slot_id || '';
                const admEn = document.getElementById('plat-admob-en');
                const admUnit = document.getElementById('plat-admob-unit');
                if (admEn) admEn.checked = Boolean(Number(d.adsense.admob_enabled));
                if (admUnit) admUnit.value = d.adsense.admob_banner_unit_id || '';
                const resAdEn = document.getElementById('plat-res-ads-en');
                if (resAdEn) resAdEn.checked = Boolean(Number(d.adsense.platform_allow_resident_ads ?? 1));
                const rName = document.getElementById('plat-res-cname');
                const rPhone = document.getElementById('plat-res-cphone');
                const rEmail = document.getElementById('plat-res-cemail');
                const rUpi = document.getElementById('plat-res-upi');
                if (rName) rName.value = d.adsense.platform_ad_contact_name || '';
                if (rPhone) rPhone.value = d.adsense.platform_ad_contact_phone || '';
                if (rEmail) rEmail.value = d.adsense.platform_ad_contact_email || '';
                if (rUpi) rUpi.value = d.adsense.platform_ad_upi_id || '';
            }
        }

        async function downloadDatabaseBackup() {
            const btn = document.getElementById('btn-db-backup');
            const orig = btn ? btn.textContent : '';
            if (btn) { btn.disabled = true; btn.textContent = 'Generating SQL Backup...'; }
            try {
                const res = await fetch(appPath('/api/platform_db_backup.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf_token: csrfToken })
                });
                const ct = res.headers.get('content-type') || '';
                if (!res.ok || ct.includes('application/json')) {
                    const err = await res.json().catch(() => ({}));
                    showToast(err.message || 'Database backup failed.', 'error');
                    return;
                }
                const disp = res.headers.get('content-disposition') || '';
                const match = disp.match(/filename="?([^"]+)"?/i);
                const filename = match ? match[1] : `securegate_db_backup_${Date.now()}.sql`;
                const blob = await res.blob();
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 2000);
                showToast(`Downloaded ${filename}`, 'success');
            } catch (e) {
                showToast('Network error downloading database backup.', 'error');
            } finally {
                if (btn) { btn.disabled = false; btn.textContent = orig; }
            }
        }

        async function runRenewalRemindersNow() {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'run_renewal_reminders' }) });
            const r = await res.json();
            const ok = res.ok && r.status === 'success';
            showToast(r.message || (ok ? 'Processed' : 'Failed'), ok ? 'success' : 'error');
            if (ok) loadPlatform();
        }

        function renderSocietiesTable() {
            const tbody = document.getElementById('saas-socs-tbody');
            if (!tbody) return;
            const healthFilter = document.getElementById('soc-health-filter')?.value || '';
            let visibleSocs = selectedSocietyFilter ? platformSocieties.filter(s => String(s.id) === String(selectedSocietyFilter)) : platformSocieties;
            if (healthFilter) {
                visibleSocs = visibleSocs.filter(s => s.sub_health === healthFilter);
            }
            if (!visibleSocs.length) {
                tbody.innerHTML = '<tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">No societies match this subscription filter.</td></tr>';
                return;
            }
            tbody.innerHTML = visibleSocs.map(s => {
                const flatPct = Number(s.max_flats) > 0 ? Math.round((Number(s.total_flats || 0) / Number(s.max_flats)) * 100) : 0;
                const quotaBadge = flatPct >= 90 ? '<span class="ml-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 font-bold text-[10px]">Near Cap</span>' : '';
                const isResBlocked = Number(s.resident_blocked || 0) === 1;
                const health = s.sub_health || 'active';
                const expMs = s.expires_at_ms ? Number(s.expires_at_ms) : null;
                const expLabel = expMs ? new Date(expMs).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' }) : '';
                let statusBadge = `<span class="px-2 py-0.5 rounded font-semibold bg-emerald-50 text-emerald-700">${escapeHtml(s.subscription_status || s.status)}</span>`;
                if (health === 'expired' || s.status === 'Suspended') {
                    const fuCount = Number(s.expired_followup_count || 0);
                    statusBadge = `<span class="px-2 py-0.5 rounded font-semibold bg-rose-50 text-rose-700">${escapeHtml(s.subscription_status || 'Expired')}</span><span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">Mail ${fuCount}/2</span>`;
                } else if (health === 'expiring_soon') {
                    const dLeft = s.days_left !== null ? Math.max(0, Number(s.days_left)) : 0;
                    statusBadge = `<span class="px-2 py-0.5 rounded font-semibold bg-amber-50 text-amber-800 border border-amber-200">Expiring (${dLeft}d)</span>`;
                }
                return `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3"><div class="font-bold text-slate-900">${escapeHtml(s.society_name)}</div><div class="font-mono text-[11px] text-slate-400">${escapeHtml(s.society_code)} • ${escapeHtml(s.city || '')}</div></td>
                    <td class="px-4 py-3"><strong>${escapeHtml(s.plan_name || 'Enterprise')}</strong><div class="text-slate-400">${escapeHtml(s.billing_cycle || 'Annual')}${expLabel ? ` • Exp ${escapeHtml(expLabel)}` : ''}</div></td>
                    <td class="px-4 py-3"><div>${s.total_flats || 0}/${s.max_flats || 5000} Flats${quotaBadge} • ${s.total_users || 0} Users</div><div class="text-[11px] text-slate-400">${s.total_guards || 0}/${s.max_guards || 100} Guards • ${s.total_gates || 0}/${s.max_gates || 30} Gates</div></td>
                    <td class="px-4 py-3"><div class="flex flex-wrap items-center gap-1">${statusBadge}${isResBlocked ? '<span class="px-2 py-0.5 rounded font-semibold bg-rose-600 text-white">Residents Blocked</span>' : ''}</div></td>
                    <td class="px-4 py-3 text-right space-x-1"><button onclick="focusSocietyFilter('${selectedSocietyFilter && String(selectedSocietyFilter) === String(s.id) ? '' : Number(s.id)}')" class="px-2 py-1 rounded border border-brand-200 text-brand-900 font-semibold cursor-pointer">${selectedSocietyFilter && String(selectedSocietyFilter) === String(s.id) ? 'Show All' : 'Filter'}</button><button onclick="resendWelcomeEmail(${Number(s.id)})" class="px-2 py-1 rounded border border-indigo-200 text-indigo-800 font-semibold cursor-pointer">Resend Email</button><button onclick="toggleResidentBlock(${Number(s.id)}, ${isResBlocked ? 0 : 1})" class="px-2.5 py-1 rounded border font-semibold cursor-pointer ${isResBlocked ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-rose-300 bg-rose-50 text-rose-800'}">${isResBlocked ? 'Unblock Residents' : 'Block Residents'}</button>${s.id > 1 ? `<button onclick="extendTrial(${Number(s.id)}, 14)" class="px-2 py-1 rounded border border-amber-300 text-amber-800 font-semibold cursor-pointer">+14d Trial</button><button onclick="toggleSuspend(${Number(s.id)}, '${s.status === 'Suspended' ? 'Active' : 'Suspended'}')" class="px-2.5 py-1 rounded border border-slate-300 font-semibold cursor-pointer">${s.status === 'Suspended' ? 'Activate' : 'Suspend'}</button><button type="button" data-del-soc-id="${Number(s.id)}" data-del-soc-name="${escapeHtml(s.society_name)}" class="px-2 py-1 rounded border border-rose-200 text-rose-700 font-semibold cursor-pointer">Delete</button>` : '<span class="text-slate-400">Primary</span>'}</td>
                </tr>`;
            }).join('');
        }

        function renderPlatformUsers() {
            const tbody = document.getElementById('saas-users-tbody');
            if (!tbody) return;
            const roleVal = document.getElementById('user-role-filter')?.value || '';
            const q = (document.getElementById('user-search-filter')?.value || '').trim().toLowerCase();
            const filtered = platformUsers.filter(u => {
                if (roleVal && String(u.role_id) !== String(roleVal)) return false;
                if (q) {
                    const hay = `${u.full_name || ''} ${u.email || ''} ${u.society_name || ''}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
            tbody.innerHTML = filtered.length ? filtered.map(u => {
                const isPlat = Number(u.is_platform_admin) === 1;
                const socLabel = u.society_id ? `${escapeHtml(u.society_name || 'Society #' + u.society_id)} (${escapeHtml(u.society_code || '')})` : '<span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-800 font-bold">Platform (Global / No Society)</span>';
                const roleLabel = isPlat ? 'Developer / Platform Super Admin' : escapeHtml(u.role_name || ('Role #' + u.role_id));
                const nextSt = u.status === 'active' ? 'suspended' : 'active';
                return `<tr class="hover:bg-slate-50">
                    <td class="px-4 py-2.5"><div class="font-bold text-slate-900">${escapeHtml(u.full_name || u.email)}</div><div class="text-[11px] text-slate-500">${escapeHtml(u.email)}</div></td>
                    <td class="px-4 py-2.5">${socLabel}</td>
                    <td class="px-4 py-2.5 font-semibold">${roleLabel}</td>
                    <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded font-semibold ${u.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}">${escapeHtml(u.status)}</span></td>
                    <td class="px-4 py-2.5 text-right space-x-1">
                        <button type="button" onclick="toggleUserStatus(${Number(u.id)}, '${nextSt}')" class="px-2 py-1 rounded border border-slate-300 font-semibold cursor-pointer">${u.status === 'active' ? 'Suspend' : 'Activate'}</button>
                        <button type="button" data-reset-pw-id="${Number(u.id)}" data-reset-pw-email="${escapeHtml(u.email)}" class="px-2 py-1 rounded border border-amber-300 text-amber-800 font-semibold cursor-pointer">Reset PW</button>
                    </td>
                </tr>`;
            }).join('') : '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No users match the selected filters.</td></tr>';
        }

        function renderDeliveries() {
            const tbody = document.getElementById('saas-deliveries-tbody');
            if (!tbody) return;
            const ch = document.getElementById('deliv-channel-filter')?.value || '';
            const st = document.getElementById('deliv-status-filter')?.value || '';
            const q = (document.getElementById('deliv-search-filter')?.value || '').trim().toLowerCase();
            const rows = platformDeliveries.filter(r => {
                if (ch && String(r.channel) !== ch) return false;
                if (st && String(r.status) !== st) return false;
                if (q) {
                    const hay = `${r.recipient_email || ''} ${r.title || ''} ${r.provider_response || ''} ${r.society_name || ''}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
            tbody.innerHTML = rows.length ? rows.map(r => {
                const stCls = r.status === 'Sent' ? 'bg-emerald-50 text-emerald-700' : (r.status === 'Failed' ? 'bg-rose-50 text-rose-700' : (r.status === 'Skipped' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-600'));
                return `<tr class="hover:bg-slate-50">
                    <td class="px-4 py-2 text-slate-500">${escapeHtml(r.sent_at || r.created_at || '')}</td>
                    <td class="px-4 py-2 font-semibold">${escapeHtml(r.society_name || (r.society_id ? '#' + r.society_id : 'Global'))}</td>
                    <td class="px-4 py-2 text-slate-700">${escapeHtml(r.recipient_email || 'N/A')}</td>
                    <td class="px-4 py-2 font-mono text-[11px] uppercase">${escapeHtml(r.channel || '')}</td>
                    <td class="px-4 py-2 max-w-xs whitespace-normal text-slate-800">${escapeHtml(r.title || '')}</td>
                    <td class="px-4 py-2"><span class="px-2 py-0.5 rounded font-semibold ${stCls}">${escapeHtml(r.status || '')}</span></td>
                    <td class="px-4 py-2 max-w-xs whitespace-normal text-slate-500">${escapeHtml(r.provider_response || '')}</td>
                </tr>`;
            }).join('') : '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">No email or notification delivery logs found.</td></tr>';
        }

        function renderPlatformAudits() {
            const tbody = document.getElementById('saas-audits-tbody');
            if (!tbody) return;
            const q = (document.getElementById('audit-search-filter')?.value || '').trim().toLowerCase();
            const rows = platformAudits.filter(a => {
                if (!q) return true;
                return `${a.action || ''} ${a.actor_email || ''} ${a.details || ''} ${a.society_name || ''}`.toLowerCase().includes(q);
            });
            tbody.innerHTML = rows.length ? rows.map(a => `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-2 text-slate-500">${escapeHtml(a.created_at || '')}</td>
                    <td class="px-4 py-2 font-semibold">${escapeHtml(a.society_name || ('#' + a.society_id))}</td>
                    <td class="px-4 py-2 text-slate-600">${escapeHtml(a.actor_email || 'System')}</td>
                    <td class="px-4 py-2 font-mono text-[11px] text-brand-900">${escapeHtml(a.action || '')}</td>
                    <td class="px-4 py-2 max-w-md whitespace-normal text-slate-600">${escapeHtml(a.details || '')}</td>
                </tr>`).join('') : '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No audit events found.</td></tr>';
        }

        async function toggleUserStatus(userId, status) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'toggle_user_status', user_id: userId, status }) });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            if (res.ok) loadPlatform();
        }

        async function resetUserPassword(userId, email) {
            const newPassword = prompt(`Enter new temporary password (min 8 chars) for ${email}:`);
            if (!newPassword) return;
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'reset_user_password', user_id: userId, new_password: newPassword }) });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
        }

        function openDevModal() { document.getElementById('dev-modal').classList.remove('hidden'); }
        function closeDevModal() { document.getElementById('dev-modal').classList.add('hidden'); }

        async function createDeveloper() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'create_developer',
                    first_name: document.getElementById('dm-first').value.trim(),
                    last_name: document.getElementById('dm-last').value.trim(),
                    email: document.getElementById('dm-email').value.trim(),
                    password: document.getElementById('dm-pass').value
                })
            });
            const r = await res.json();
            showToast(r.message || 'Created', res.ok ? 'success' : 'error');
            if (res.ok) { closeDevModal(); loadPlatform(); }
        }

        async function deleteSociety(societyId, name) {
            if (!confirm(`Permanently delete society "${name}" and all its tenant data? This cannot be undone.`)) return;
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'delete_society', society_id: societyId }) });
            const r = await res.json();
            showToast(r.message || 'Deleted', res.ok ? 'success' : 'error');
            if (res.ok) { selectedSocietyFilter = ''; loadPlatform(); }
        }

        function openTicketModal(ticketId) {
            const t = platformTickets.find(x => Number(x.id) === Number(ticketId));
            if (!t) return;
            document.getElementById('tm-id').value = t.id;
            document.getElementById('tm-subject').textContent = `${t.subject} — ${t.society_name}`;
            document.getElementById('tm-status').value = t.status || 'Resolved';
            document.getElementById('tm-resp').value = t.platform_response || '';
            document.getElementById('tkt-modal').classList.remove('hidden');
        }
        function closeTicketModal() { document.getElementById('tkt-modal').classList.add('hidden'); }

        async function submitTicketReply() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'update_ticket',
                    ticket_id: Number(document.getElementById('tm-id').value),
                    status: document.getElementById('tm-status').value,
                    platform_response: document.getElementById('tm-resp').value.trim()
                })
            });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            if (res.ok) { closeTicketModal(); loadPlatform(); }
        }

        async function sendAdminBroadcast() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'broadcast_admins',
                    society_id: selectedSocietyFilter || '',
                    title: document.getElementById('plat-bc-title').value.trim(),
                    message: document.getElementById('plat-bc-msg').value.trim()
                })
            });
            const r = await res.json();
            showToast(r.message || 'Sent', res.ok ? 'success' : 'error');
            if (res.ok) {
                document.getElementById('plat-bc-title').value = '';
                document.getElementById('plat-bc-msg').value = '';
            }
        }

        async function resendWelcomeEmail(societyId) {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ csrf_token: csrfToken, action: 'resend_welcome_email', society_id: societyId })
            });
            const r = await res.json();
            showToast(r.message || 'Done', res.ok ? 'success' : 'error');
        }

        async function resendSaasInvoice(invoiceId) {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ csrf_token: csrfToken, action: 'resend_saas_invoice', invoice_id: invoiceId })
            });
            const r = await res.json();
            showToast(r.message || 'Done', res.ok ? 'success' : 'error');
        }

        async function runPlatformMigration() {
            const res = await fetch(appPath('/api/migrate.php'), { method: 'POST' });
            const r = await res.json();
            showToast(r.message || 'Migration check complete', res.ok && r.status === 'success' ? 'success' : 'error');
            if (res.ok) loadPlatform();
        }

        async function sendTestEmail(category = 'default') {
            const toEmail = prompt(`Enter recipient email to test [${String(category).toUpperCase()}] SMTP delivery:`);
            if (!toEmail) return;
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ csrf_token: csrfToken, action: 'send_test_email', to_email: toEmail.trim(), category })
            });
            const r = await res.json();
            showToast(r.message || 'Done', res.ok ? 'success' : 'error');
        }

        async function savePlatformAdsense() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'save_platform_adsense',
                    adsense_enabled: document.getElementById('plat-ads-en').checked ? 1 : 0,
                    adsense_publisher_id: document.getElementById('plat-ads-pub').value.trim(),
                    adsense_slot_id: document.getElementById('plat-ads-slot').value.trim()
                })
            });
            const r = await res.json();
            showToast(r.message || 'Saved', res.ok ? 'success' : 'error');
        }

        async function savePlatformAdmob() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'save_platform_admob',
                    admob_enabled: document.getElementById('plat-admob-en').checked ? 1 : 0,
                    admob_banner_unit_id: document.getElementById('plat-admob-unit').value.trim()
                })
            });
            const r = await res.json();
            showToast(r.message || 'Saved', res.ok ? 'success' : 'error');
        }

        async function savePlatformResidentAds() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'save_platform_resident_ads',
                    allow_resident_ads: document.getElementById('plat-res-ads-en').checked ? 1 : 0,
                    contact_name: document.getElementById('plat-res-cname').value.trim(),
                    contact_phone: document.getElementById('plat-res-cphone').value.trim(),
                    contact_email: document.getElementById('plat-res-cemail').value.trim(),
                    upi_id: document.getElementById('plat-res-upi').value.trim()
                })
            });
            const r = await res.json();
            showToast(r.message || 'Saved', res.ok ? 'success' : 'error');
        }

        async function assignSub() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ csrf_token: csrfToken, action: 'assign_subscription', society_id: document.getElementById('sub-soc').value, plan_id: document.getElementById('sub-plan').value, billing_cycle: document.getElementById('sub-cycle').value, status: document.getElementById('sub-status').value, generate_invoice: document.getElementById('sub-gen-inv').checked })
            });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            if (res.ok) loadPlatform();
        }

        document.addEventListener('click', (e) => {
            const delSoc = e.target.closest('[data-del-soc-id]');
            if (delSoc) { deleteSociety(Number(delSoc.dataset.delSocId), delSoc.dataset.delSocName || ''); return; }
            const testBtn = e.target.closest('[data-test-email-cat]');
            if (testBtn) { sendTestEmail(testBtn.dataset.testEmailCat || ''); return; }
            const resetBtn = e.target.closest('[data-reset-pw-id]');
            if (resetBtn) { resetUserPassword(Number(resetBtn.dataset.resetPwId), resetBtn.dataset.resetPwEmail || ''); return; }
        });

        async function toggleSuspend(societyId, status) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'toggle_society_suspend', society_id: societyId, status }) });
            const r = await res.json();
            const ok = res.ok && r.status === 'success';
            showToast(r.message || (ok ? 'Updated' : 'Action failed'), ok ? 'success' : 'error');
            if (ok) loadPlatform();
        }

        async function toggleResidentBlock(societyId, blocked) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'toggle_resident_block', society_id: societyId, blocked: Boolean(blocked) }) });
            const r = await res.json();
            const ok = res.ok && r.status === 'success';
            showToast(r.message || (ok ? 'Updated' : 'Action failed'), ok ? 'success' : 'error');
            if (ok) loadPlatform();
        }

        async function markPaid(invoiceId) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'mark_saas_invoice_paid', invoice_id: invoiceId }) });
            if (res.ok) loadPlatform();
        }

        async function resolveTkt(ticketId) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'update_ticket', ticket_id: ticketId, status: 'Resolved', platform_response: 'Resolved by Platform Operations' }) });
            if (res.ok) loadPlatform();
        }

        async function extendTrial(societyId, days) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'extend_trial', society_id: societyId, days }) });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            if (res.ok) loadPlatform();
        }

        const planFeatureKeys = ['multi_gate', 'community_suite', 'financial_v2', 'service_directory', 'document_vault', 'whatsapp_alerts', 'api_access', 'company_ads'];

        function openPlanModal(planId) {
            const p = planId ? platformPlans.find(x => Number(x.id) === Number(planId)) : null;
            document.getElementById('plan-modal-title').textContent = p ? `Edit Plan: ${p.plan_name}` : 'Create Subscription Plan';
            document.getElementById('pm-id').value = p ? p.id : '';
            document.getElementById('pm-name').value = p ? p.plan_name : '';
            const slugEl = document.getElementById('pm-slug');
            slugEl.value = p ? p.plan_slug : '';
            slugEl.readOnly = !!p;
            document.getElementById('pm-mo').value = p ? p.monthly_price : '0';
            document.getElementById('pm-ann').value = p ? p.annual_price : '0';
            document.getElementById('pm-flats').value = p ? p.max_flats : '100';
            document.getElementById('pm-guards').value = p ? p.max_guards : '4';
            document.getElementById('pm-gates').value = p ? p.max_gates : '2';
            document.getElementById('pm-active').checked = p ? Number(p.is_active) === 1 : true;
            let flags = {};
            try { flags = JSON.parse((p && p.features_json) || '{}'); } catch (_) {}
            planFeatureKeys.forEach(k => {
                const el = document.getElementById(`pm-f-${k}`);
                if (el) el.checked = !!flags[k];
            });
            const dispEl = document.getElementById('pm-display-features');
            if (dispEl) {
                dispEl.value = Array.isArray(flags.display_features) ? flags.display_features.join('\n') : '';
            }
            document.getElementById('plan-modal').classList.remove('hidden');
        }

        function closePlanModal() {
            document.getElementById('plan-modal').classList.add('hidden');
        }

        async function savePlan() {
            const id = document.getElementById('pm-id').value;
            const features = {};
            planFeatureKeys.forEach(k => {
                features[k] = !!document.getElementById(`pm-f-${k}`)?.checked;
            });
            const dispRaw = (document.getElementById('pm-display-features')?.value || '').split(/\r?\n/).map(s => s.trim()).filter(Boolean);
            if (dispRaw.length > 0) {
                features.display_features = dispRaw;
            }
            const payload = {
                csrf_token: csrfToken,
                action: id ? 'save_plan' : 'create_plan',
                id: id ? Number(id) : undefined,
                plan_slug: document.getElementById('pm-slug').value.trim(),
                plan_name: document.getElementById('pm-name').value.trim(),
                monthly_price: Number(document.getElementById('pm-mo').value),
                annual_price: Number(document.getElementById('pm-ann').value),
                max_flats: Number(document.getElementById('pm-flats').value),
                max_guards: Number(document.getElementById('pm-guards').value),
                max_gates: Number(document.getElementById('pm-gates').value),
                is_active: document.getElementById('pm-active').checked ? 1 : 0,
                features
            };
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(payload) });
            const r = await res.json();
            showToast(r.message || 'Saved', res.ok ? 'success' : 'error');
            if (res.ok) {
                closePlanModal();
                loadPlatform();
            }
        }
    </script>
</body>
</html>
