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

        <div id="saas-kpis" class="grid grid-cols-2 sm:grid-cols-4 gap-4"></div>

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
                <div class="p-5 border-b border-slate-100"><h2 class="text-lg font-bold text-slate-900 font-serif">Registered Tenant Societies</h2></div>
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
                        </tr>
                    </thead>
                    <tbody id="saas-users-tbody" class="divide-y divide-slate-100"></tbody>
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
    </main>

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
        let platformPlans = [];
        let platformUsers = [];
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
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Active Tenants</span><div class="text-2xl font-black text-emerald-700 mt-1">${k.active_societies || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">On Trial</span><div class="text-2xl font-black text-amber-600 mt-1">${k.trial_societies || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Estimated MRR</span><div class="text-2xl font-black text-brand-900 mt-1">₹${parseFloat(k.estimated_mrr || 0).toFixed(0)}</div></div>`;

            const socs = d.societies || [];
            const plans = d.plans || [];
            platformPlans = plans;
            platformUsers = d.users || [];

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

            const visibleSocs = selectedSocietyFilter ? socs.filter(s => String(s.id) === String(selectedSocietyFilter)) : socs;
            document.getElementById('saas-socs-tbody').innerHTML = visibleSocs.map(s => `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3"><div class="font-bold text-slate-900">${escapeHtml(s.society_name)}</div><div class="font-mono text-[11px] text-slate-400">${escapeHtml(s.society_code)} • ${escapeHtml(s.city || '')}</div></td>
                    <td class="px-4 py-3"><strong>${escapeHtml(s.plan_name || 'Enterprise')}</strong><div class="text-slate-400">${escapeHtml(s.billing_cycle || 'Annual')}</div></td>
                    <td class="px-4 py-3">${s.total_flats || 0} / ${s.max_flats || 5000} Flats • ${s.total_users || 0} Users</td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded font-semibold ${s.status === 'Suspended' || s.subscription_status === 'Expired' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'}">${escapeHtml(s.subscription_status || s.status)}</span></td>
                    <td class="px-4 py-3 text-right space-x-1"><button onclick="focusSocietyFilter('${selectedSocietyFilter && String(selectedSocietyFilter) === String(s.id) ? '' : s.id}')" class="px-2 py-1 rounded border border-brand-200 text-brand-900 font-semibold cursor-pointer">${selectedSocietyFilter && String(selectedSocietyFilter) === String(s.id) ? 'Show All' : 'Filter'}</button>${s.id > 1 ? `<button onclick="extendTrial(${s.id}, 14)" class="px-2 py-1 rounded border border-amber-300 text-amber-800 font-semibold cursor-pointer">+14d Trial</button><button onclick="toggleSuspend(${s.id}, '${s.status === 'Suspended' ? 'Active' : 'Suspended'}')" class="px-2.5 py-1 rounded border border-slate-300 font-semibold cursor-pointer">${s.status === 'Suspended' ? 'Activate' : 'Suspend'}</button>` : '<span class="text-slate-400">Primary</span>'}</td>
                </tr>`).join('');

            renderPlatformUsers();

            const invs = d.saas_invoices || [];
            document.getElementById('saas-inv-list').innerHTML = invs.length ? invs.map(i => `
                <div class="p-3 border border-slate-100 rounded-lg flex justify-between items-center">
                    <div><strong>${escapeHtml(i.invoice_number)}</strong> • ${escapeHtml(i.society_name)} (${escapeHtml(i.billing_period)})</div>
                    <div class="flex items-center gap-2"><span class="font-bold">₹${parseFloat(i.amount).toFixed(0)}</span>${i.status === 'Unpaid' ? `<button onclick="markPaid(${i.id})" class="px-2 py-1 bg-emerald-700 text-white rounded cursor-pointer">Mark Paid</button>` : `<span class="text-emerald-700 font-bold">${escapeHtml(i.status)}</span>`}</div>
                </div>`).join('') : '<p class="text-slate-400">No SaaS billing invoices generated yet.</p>';

            const tkts = d.tickets || [];
            document.getElementById('saas-tkt-list').innerHTML = tkts.length ? tkts.map(t => `
                <div class="p-3 border border-slate-100 rounded-lg flex justify-between items-center">
                    <div><strong>${escapeHtml(t.subject)}</strong> • ${escapeHtml(t.society_name)} (${escapeHtml(t.status)})</div>
                    ${t.status !== 'Resolved' ? `<button onclick="resolveTkt(${t.id})" class="px-2 py-1 bg-brand-900 text-white rounded cursor-pointer">Resolve</button>` : '<span class="text-emerald-700">Resolved</span>'}
                </div>`).join('') : '<p class="text-slate-400">Zero open platform support tickets.</p>';

            if (d.adsense) {
                document.getElementById('plat-ads-en').checked = Boolean(Number(d.adsense.adsense_enabled));
                document.getElementById('plat-ads-pub').value = d.adsense.adsense_publisher_id || '';
                document.getElementById('plat-ads-slot').value = d.adsense.adsense_slot_id || '';
            }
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
                return `<tr class="hover:bg-slate-50">
                    <td class="px-4 py-2.5"><div class="font-bold text-slate-900">${escapeHtml(u.full_name || u.email)}</div><div class="text-[11px] text-slate-500">${escapeHtml(u.email)}</div></td>
                    <td class="px-4 py-2.5">${socLabel}</td>
                    <td class="px-4 py-2.5 font-semibold">${roleLabel}</td>
                    <td class="px-4 py-2.5"><span class="px-2 py-0.5 rounded font-semibold ${u.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}">${escapeHtml(u.status)}</span></td>
                </tr>`;
            }).join('') : '<tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">No users match the selected filters.</td></tr>';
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

        async function assignSub() {
            const res = await fetch(appPath('/api/platform_admin.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ csrf_token: csrfToken, action: 'assign_subscription', society_id: document.getElementById('sub-soc').value, plan_id: document.getElementById('sub-plan').value, billing_cycle: document.getElementById('sub-cycle').value, status: document.getElementById('sub-status').value, generate_invoice: document.getElementById('sub-gen-inv').checked })
            });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            if (res.ok) loadPlatform();
        }

        async function toggleSuspend(societyId, status) {
            const res = await fetch(appPath('/api/platform_admin.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'toggle_society_suspend', society_id: societyId, status }) });
            const r = await res.json();
            showToast(r.message || 'Updated', res.ok ? 'success' : 'error');
            loadPlatform();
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
