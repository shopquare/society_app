<?php
// modules/admin/notifications.php
// Admin Notifications Center: Personal Inbox (all Admins/Committee) + Broadcast & Queue (notifications.broadcast)
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/permissions.php';
if (!isset($_SESSION['logged_in']) || !hasRole([1, 2])) {
    header('Location: ' . appBasePath() . '/login');
    exit();
}
$canBroadcast = hasPermission('notifications.broadcast');
$rawTab = strtolower(trim((string)($_GET['tab'] ?? '')));
$initTab = ($rawTab === 'inbox' || !$canBroadcast) ? 'inbox' : 'broadcast';
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Notifications &amp; Broadcasts - SecureGate Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex flex-col">
    <?php $activeTab = 'notifications'; require_once __DIR__ . '/navbar.php'; ?>
    <main id="main-content" class="flex-grow max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 font-serif">Notifications &amp; Broadcasts</h1>
                <p class="text-sm text-slate-500 mt-1">View your admin alerts and manage society-wide multi-channel broadcasts.</p>
            </div>
            <?php if ($canBroadcast): ?>
                <button type="button" id="btn-run-queue" onclick="runQueueNow()" class="<?php echo $initTab === 'broadcast' ? '' : 'hidden '; ?>px-4 py-2 text-xs font-bold bg-indigo-700 hover:bg-indigo-800 text-white rounded-lg cursor-pointer self-start sm:self-auto">⚡ Process Pending Queue Now</button>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" id="atab-btn-inbox" onclick="switchAdminNotifTab('inbox')" class="px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-white text-slate-700 border-slate-200">
                <span>📥 My Notifications</span>
                <span id="adm-notifs-badge" class="hidden px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black leading-none">0</span>
            </button>
            <?php if ($canBroadcast): ?>
                <button type="button" id="atab-btn-broadcast" onclick="switchAdminNotifTab('broadcast')" class="px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-white text-slate-700 border-slate-200">
                    <span>📣 Broadcast &amp; Delivery Queue</span>
                </button>
            <?php endif; ?>
        </div>

        <!-- TAB 1: ADMIN PERSONAL INBOX -->
        <section id="atab-inbox" class="hidden space-y-4 text-xs">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-2xs flex flex-col gap-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold font-serif text-slate-900">Your Notifications &amp; Alerts</h2>
                        <p id="adm-ntf-summary" class="text-[11px] text-slate-500 mt-0.5">Loading your latest admin notifications...</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" onclick="loadAdminNotifs()" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold cursor-pointer transition">↻ Refresh</button>
                        <button type="button" onclick="markAllAdminNotifsRead()" class="px-3 py-1.5 rounded-lg bg-brand-900 hover:bg-brand-800 text-white font-bold cursor-pointer transition">✓ Mark All Read</button>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                    <input type="search" id="adm-ntf-q" aria-label="Search notifications" oninput="renderAdminNotifs()" placeholder="Search alerts, titles, messages..." class="flex-1 px-3 py-2 border border-slate-300 rounded-lg bg-white">
                    <select id="adm-ntf-cat" aria-label="Filter notifications by category" onchange="loadAdminNotifs()" class="px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option value="all">All Categories</option>
                        <option value="emergency_sos">Emergency SOS</option>
                        <option value="security_alert">Gate Security Incidents</option>
                        <option value="gate_handover">Shift Handovers</option>
                        <option value="payment_reminder">Payments</option>
                        <option value="society_notice">Broadcasts &amp; Notices</option>
                        <option value="emergency_broadcast">Emergency Broadcasts</option>
                        <option value="general">General &amp; Moderation</option>
                    </select>
                    <label class="inline-flex items-center gap-1.5 px-3 py-2 border border-slate-200 rounded-lg bg-slate-50 font-semibold text-slate-700 cursor-pointer shrink-0">
                        <input type="checkbox" id="adm-ntf-unread" onchange="renderAdminNotifs()" class="rounded border-slate-300">
                        <span>Unread only</span>
                    </label>
                </div>
            </div>
            <div id="adm-notifs-list" class="space-y-3">Loading notifications...</div>
        </section>

        <?php if ($canBroadcast): ?>
        <!-- TAB 2: BROADCAST COMPOSER & DELIVERY MONITOR -->
        <section id="atab-broadcast" class="hidden space-y-6">
            <div id="deliv-kpis" class="grid grid-cols-2 sm:grid-cols-4 gap-4"></div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="bg-white rounded-xl border border-slate-200 p-6 h-fit">
                    <h2 class="text-lg font-bold text-slate-900 font-serif mb-4">Broadcast Composer</h2>
                    <form onsubmit="event.preventDefault(); sendBroadcast();" class="space-y-3 text-sm">
                        <label class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-900 flex items-center gap-2 font-semibold cursor-pointer">
                            <input type="checkbox" id="bc-emergency"> 🚨 Critical Emergency Broadcast (Bypasses Opt-Outs)
                        </label>
                        <div>
                            <label class="block font-medium text-slate-700 mb-1">Target Audience</label>
                            <select id="bc-audience" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                                <option value="all">All Society Members (Residents, Guards, Admins)</option>
                                <option value="residents">Residents Only</option>
                                <option value="guards">Security Guards Only</option>
                                <option value="committee">Committee &amp; Admins</option>
                            </select>
                        </div>
                        <input type="text" id="bc-title" required placeholder="Broadcast Title" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        <textarea id="bc-msg" required rows="3" placeholder="Alert message content..." class="w-full px-3 py-2 border border-slate-300 rounded-lg"></textarea>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Optional Schedule Date/Time (Blank = Immediate)</label>
                            <input type="datetime-local" id="bc-schedule" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Delivery Channels</label>
                            <div class="grid grid-cols-2 gap-1.5 text-xs">
                                <label><input type="checkbox" class="bc-chan" value="in_app" checked> In-App Bell</label>
                                <label><input type="checkbox" class="bc-chan" value="web_push" checked> Web Push</label>
                                <label><input type="checkbox" class="bc-chan" value="android" checked> Android App</label>
                                <label><input type="checkbox" class="bc-chan" value="whatsapp"> WhatsApp</label>
                                <label><input type="checkbox" class="bc-chan" value="sms"> SMS</label>
                                <label><input type="checkbox" class="bc-chan" value="email"> Email</label>
                            </div>
                        </div>
                        <button type="submit" class="w-full py-2.5 bg-brand-900 hover:bg-brand-800 text-white font-semibold rounded-lg cursor-pointer">Send Society Broadcast</button>
                    </form>
                </div>

                <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 overflow-hidden">
                    <div class="p-5 border-b border-slate-100"><h2 class="text-lg font-bold text-slate-900 font-serif">Channel Delivery Status Log</h2></div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs whitespace-nowrap">
                            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                <tr>
                                    <th class="px-4 py-3">Recipient &amp; Title</th>
                                    <th class="px-4 py-3">Channel</th>
                                    <th class="px-4 py-3">Status &amp; Response</th>
                                    <th class="px-4 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody id="deliv-tbody" class="divide-y divide-slate-100"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        const canBroadcast = <?php echo $canBroadcast ? 'true' : 'false'; ?>;
        const startTab = <?php echo json_encode($initTab); ?>;
        let admNotifsCache = [];
        let admNotifsUnread = 0;

        document.addEventListener('DOMContentLoaded', () => {
            switchAdminNotifTab(startTab);
            if (startTab !== 'inbox') loadAdminNotifs(true);
            const listEl = document.getElementById('adm-notifs-list');
            if (listEl) {
                listEl.addEventListener('click', (ev) => {
                    const markBtn = ev.target.closest('[data-adm-mark-id]');
                    if (markBtn) markAdminNotifRead(Number(markBtn.dataset.admMarkId));
                });
            }
        });

        function switchAdminNotifTab(tab) {
            const allowed = canBroadcast ? ['inbox', 'broadcast'] : ['inbox'];
            if (!allowed.includes(tab)) tab = 'inbox';
            try {
                const u = new URL(window.location.href);
                if (u.searchParams.get('tab') !== tab) {
                    u.searchParams.set('tab', tab);
                    window.history.replaceState({}, '', u.pathname + u.search + u.hash);
                }
            } catch (_) {}
            allowed.forEach(t => {
                const sec = document.getElementById('atab-' + t);
                if (sec) sec.classList.toggle('hidden', t !== tab);
                const btn = document.getElementById('atab-btn-' + t);
                if (btn) {
                    btn.className = t === tab
                        ? 'px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-slate-900 text-white border-slate-900 shadow-xs'
                        : 'px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-white text-slate-700 border-slate-200 hover:bg-slate-100';
                }
            });
            const qBtn = document.getElementById('btn-run-queue');
            if (qBtn) qBtn.classList.toggle('hidden', tab !== 'broadcast');
            if (tab === 'inbox') loadAdminNotifs();
            if (tab === 'broadcast' && canBroadcast) loadDeliveryLogs();
        }

        function updateAdminNotifsBadge(count) {
            admNotifsUnread = Math.max(0, Number(count || 0));
            const badge = document.getElementById('adm-notifs-badge');
            if (badge) {
                badge.textContent = admNotifsUnread > 99 ? '99+' : String(admNotifsUnread);
                badge.classList.toggle('hidden', admNotifsUnread <= 0);
            }
        }

        async function loadAdminNotifs(silent = false) {
            const listEl = document.getElementById('adm-notifs-list');
            const summaryEl = document.getElementById('adm-ntf-summary');
            try {
                const cat = document.getElementById('adm-ntf-cat')?.value || 'all';
                const qs = new URLSearchParams({ limit: '50' });
                if (cat && cat !== 'all') qs.set('category', cat);
                const res = await fetch(appPath('/api/notifications.php?' + qs.toString()), { credentials: 'same-origin' });
                const j = await res.json();
                if (!res.ok || j.status !== 'success') {
                    if (!silent && listEl) {
                        listEl.innerHTML = `<div class="bg-white rounded-xl border border-rose-200 p-6 text-center text-rose-700 font-semibold">${escapeHtml(j.message || 'Unable to load notifications.')}</div>`;
                    }
                    return;
                }
                admNotifsCache = j.notifications || [];
                updateAdminNotifsBadge(j.unread_count || 0);
                if (summaryEl) {
                    summaryEl.textContent = admNotifsUnread > 0
                        ? `${admNotifsUnread} unread notification(s) • Showing latest ${admNotifsCache.length}`
                        : `All caught up • Showing latest ${admNotifsCache.length} notification(s)`;
                }
                if (!silent) renderAdminNotifs();
            } catch (_) {
                if (!silent && listEl) {
                    listEl.innerHTML = '<div class="bg-white rounded-xl border border-rose-200 p-6 text-center text-rose-700 font-semibold">Network error loading notifications.</div>';
                }
            }
        }

        function renderAdminNotifs() {
            const listEl = document.getElementById('adm-notifs-list');
            if (!listEl) return;
            const q = (document.getElementById('adm-ntf-q')?.value || '').trim().toLowerCase();
            const unreadOnly = Boolean(document.getElementById('adm-ntf-unread')?.checked);
            const items = admNotifsCache.filter(n => {
                if (unreadOnly && Number(n.is_read) !== 0) return false;
                if (q) {
                    const hay = `${n.title || ''} ${n.message || ''} ${n.category || ''}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
            if (!items.length) {
                listEl.innerHTML = '<div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No notifications match this filter.</div>';
                return;
            }
            const prioBorder = {
                Critical: 'border-l-4 border-l-rose-600 border-rose-200',
                High: 'border-l-4 border-l-amber-500 border-amber-200',
                Normal: 'border-l-4 border-l-blue-500 border-slate-200',
                Low: 'border-l-4 border-l-slate-300 border-slate-200'
            };
            const prioBadge = {
                Critical: 'bg-rose-100 text-rose-800',
                High: 'bg-amber-100 text-amber-900',
                Normal: 'bg-blue-50 text-blue-800',
                Low: 'bg-slate-100 text-slate-600'
            };
            const catLabels = {
                emergency_sos: 'Emergency SOS',
                security_alert: 'Gate Incident',
                gate_handover: 'Shift Handover',
                payment_reminder: 'Payment',
                society_notice: 'Broadcast / Notice',
                emergency_broadcast: 'Emergency Broadcast',
                general: 'General'
            };
            listEl.innerHTML = items.map(n => {
                const isUnread = Number(n.is_read) === 0;
                const prio = n.priority || 'Normal';
                const timeStr = typeof formatDisplayDateTime === 'function' ? formatDisplayDateTime(n.created_at) : (n.created_at || '');
                return `
                    <article class="bg-white rounded-xl border ${prioBorder[prio] || prioBorder.Normal} p-4 shadow-2xs space-y-2 ${isUnread ? 'ring-1 ring-brand-900/10' : 'opacity-85'}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                ${isUnread ? '<span class="inline-block w-2 h-2 rounded-full bg-rose-600" aria-label="Unread"></span>' : ''}
                                <span class="px-2 py-0.5 rounded font-bold text-[10px] ${prioBadge[prio] || prioBadge.Normal}">${escapeHtml(prio)}</span>
                                <span class="px-2 py-0.5 rounded font-semibold text-[10px] bg-slate-100 text-slate-700">${escapeHtml(catLabels[n.category] || n.category || 'Alert')}</span>
                            </div>
                            <span class="text-[11px] text-slate-400">${escapeHtml(timeStr)}</span>
                        </div>
                        <h3 class="text-sm font-bold text-slate-900">${escapeHtml(n.title || '')}</h3>
                        <p class="text-slate-600 whitespace-pre-wrap leading-relaxed">${escapeHtml(n.message || '')}</p>
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            ${isUnread ? `<button type="button" data-adm-mark-id="${Number(n.id)}" class="px-3 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold cursor-pointer">✓ Mark Read</button>` : '<span class="text-[11px] text-emerald-700 font-semibold">Read</span>'}
                        </div>
                    </article>
                `;
            }).join('');
        }

        async function markAdminNotifRead(id) {
            if (!id) return;
            try {
                await fetch(appPath('/api/notifications.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'mark_read', id: id, csrf_token: csrfToken })
                });
                await loadAdminNotifs();
                if (typeof window.refreshNotifications === 'function') window.refreshNotifications(true);
            } catch (_) {
                showToast('Could not update notification status.', 'error');
            }
        }

        async function markAllAdminNotifsRead() {
            try {
                const res = await fetch(appPath('/api/notifications.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'mark_all_read', csrf_token: csrfToken })
                });
                if (res.ok) {
                    await loadAdminNotifs();
                    if (typeof window.refreshNotifications === 'function') window.refreshNotifications(true);
                    showToast('All notifications marked as read.', 'success');
                }
            } catch (_) {
                showToast('Could not mark notifications as read.', 'error');
            }
        }

        async function loadDeliveryLogs() {
            if (!canBroadcast) return;
            const res = await fetch(appPath('/api/admin_broadcast.php'));
            const r = await res.json();
            if (!res.ok || r.status !== 'success') return;
            const d = r.data || r;
            const s = d.summary || {};
            document.getElementById('deliv-kpis').innerHTML = `
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs text-slate-400 font-bold uppercase">Sent</span><div class="text-2xl font-black text-emerald-700 mt-1">${s.Sent || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs text-slate-400 font-bold uppercase">Pending Queue</span><div class="text-2xl font-black text-amber-600 mt-1">${s.Pending || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs text-slate-400 font-bold uppercase">Failed (Retry)</span><div class="text-2xl font-black text-rose-700 mt-1">${s.Failed || 0}</div></div>
                <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs text-slate-400 font-bold uppercase">Skipped / Sandbox</span><div class="text-2xl font-black text-slate-600 mt-1">${s.Skipped || 0}</div></div>`;

            const rows = d.deliveries || [];
            document.getElementById('deliv-tbody').innerHTML = rows.length ? rows.map(d => `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3"><div class="font-bold text-slate-900">${escapeHtml(d.recipient_name || ('User #' + d.user_id))}</div><div class="text-slate-500">${escapeHtml(d.title)}</div></td>
                    <td class="px-4 py-3 uppercase font-mono">${escapeHtml(d.channel)} <span class="text-[10px] text-slate-400">(${Number(d.attempts)}/${Number(d.max_attempts)})</span></td>
                    <td class="px-4 py-3"><span class="px-2 py-0.5 rounded font-semibold ${d.status === 'Sent' ? 'bg-emerald-50 text-emerald-700' : (d.status === 'Failed' ? 'bg-rose-50 text-rose-700' : (d.status === 'Pending' ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600'))}">${escapeHtml(d.status)}</span> <span class="text-slate-400 ml-1">${escapeHtml((d.provider_response || '').slice(0, 50))}</span></td>
                    <td class="px-4 py-3 text-right">${(d.status === 'Failed' || d.status === 'Pending') ? `<button onclick="retryDeliv(${Number(d.id)})" class="px-2.5 py-1 bg-indigo-50 text-indigo-700 rounded font-semibold cursor-pointer">Retry</button>` : '—'}</td>
                </tr>`).join('') : '<tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">No delivery logs recorded yet.</td></tr>';
        }

        async function sendBroadcast() {
            const channels = Array.from(document.querySelectorAll('.bc-chan:checked')).map(c => c.value);
            const res = await fetch(appPath('/api/admin_broadcast.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    csrf_token: csrfToken, action: 'send_broadcast',
                    is_emergency: document.getElementById('bc-emergency').checked,
                    audience: document.getElementById('bc-audience').value,
                    title: document.getElementById('bc-title').value.trim(),
                    message: document.getElementById('bc-msg').value.trim(),
                    scheduled_at: document.getElementById('bc-schedule').value,
                    channels
                })
            });
            const r = await res.json();
            showToast(r.message || 'Broadcast sent', res.ok ? 'success' : 'error');
            if (res.ok) { document.getElementById('bc-title').value = ''; document.getElementById('bc-msg').value = ''; loadDeliveryLogs(); }
        }

        async function runQueueNow() {
            const res = await fetch(appPath('/api/admin_broadcast.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'run_queue_now' }) });
            const r = await res.json();
            showToast(r.message || 'Processed', res.ok ? 'success' : 'error');
            loadDeliveryLogs();
        }

        async function retryDeliv(id) {
            const res = await fetch(appPath('/api/admin_broadcast.php'), { method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({ csrf_token: csrfToken, action: 'retry_delivery', delivery_id: id }) });
            const r = await res.json();
            showToast(r.message || 'Retried', res.ok ? 'success' : 'error');
            loadDeliveryLogs();
        }
    </script>
</body>
</html>
