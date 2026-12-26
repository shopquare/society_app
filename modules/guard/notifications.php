<?php
// modules/guard/notifications.php
// Dedicated Guard Notifications & Society Circulars Hub (/guard/notifications)
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_middleware.php';
require_once __DIR__ . '/../../includes/csrf.php';

if (!isset($_SESSION['logged_in']) || !hasRole(4)) {
    header('Location: ' . appBasePath() . '/login');
    exit();
}
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
$rawTab = strtolower(trim((string)($_GET['tab'] ?? 'circulars')));
$initTab = in_array($rawTab, ['circulars', 'alerts'], true) ? $rawTab : 'circulars';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?php echo $base; ?>/favicon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Circulars &amp; Alerts - SecureGate Guard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css?v=20261127">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">
    <a href="#main-content" class="sg-skip-link sr-only focus-visible:not-sr-only">Skip to main content</a>
    <nav class="bg-slate-900 shadow-md border-b border-slate-800 sticky top-0 z-50" style="padding-top: env(safe-area-inset-top, 0px);">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 flex justify-between h-16 items-center gap-2">
            <a href="<?php echo $base; ?>/guard/dashboard" class="flex items-center gap-2 text-sm font-semibold text-white hover:text-slate-200 min-w-0">
                <span aria-hidden="true">&larr;</span>
                <span class="truncate">Gatekeeper Terminal</span>
            </a>
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <button type="button" onclick="this.querySelector('svg').classList.add('animate-spin'); window.location.reload();" aria-label="Refresh page" title="Refresh" class="p-2 text-slate-300 hover:text-white hover:bg-white/10 rounded-lg transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                </button>
                <a href="<?php echo $base; ?>/guard/profile" class="text-xs font-bold text-slate-300 hover:text-white px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 transition-colors flex items-center gap-1" title="My Profile & Password">
                    <span>👤</span> <span class="hidden sm:inline">Profile</span>
                </a>
                <?php require_once __DIR__ . '/../../includes/notification_widget.php'; ?>
                <form action="<?php echo $base; ?>/api/logout.php" method="POST" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white cursor-pointer">Sign Out</button>
                </form>
            </div>
        </div>
    </nav>

    <main id="main-content" class="flex-grow max-w-5xl mx-auto w-full px-4 sm:px-6 py-6 sm:py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div>
            <h1 class="text-2xl font-bold text-slate-900 font-serif">Circulars &amp; Alerts</h1>
            <p class="text-sm text-slate-500 mt-1">Official society notices, security circulars, and broadcasts sent to the gate desk.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" id="gtab-btn-circulars" onclick="switchGuardNotifTab('circulars')" class="px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-white text-slate-700 border-slate-200">
                <span>📢 Circulars &amp; Notices</span>
            </button>
            <button type="button" id="gtab-btn-alerts" onclick="switchGuardNotifTab('alerts')" class="px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-white text-slate-700 border-slate-200">
                <span>🔔 Broadcasts &amp; Alerts</span>
                <span id="gn-unread-badge" class="hidden px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black leading-none">0</span>
            </button>
        </div>

        <!-- TAB 1: SOCIETY CIRCULARS & NOTICES -->
        <section id="gtab-circulars" class="hidden space-y-4 text-xs">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-2xs flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold font-serif text-slate-900">Society Circulars &amp; Notices</h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Published by the managing committee</p>
                    </div>
                    <button type="button" onclick="fetchGuardNotices()" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold cursor-pointer">↻ Refresh</button>
                </div>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input type="search" id="gn-notice-q" aria-label="Search circulars" oninput="fetchGuardNotices()" placeholder="Search circulars..." class="flex-1 px-3 py-2 border border-slate-300 rounded-lg bg-white">
                    <select id="gn-notice-cat" aria-label="Filter circulars by category" onchange="fetchGuardNotices()" class="px-3 py-2 border border-slate-300 rounded-lg bg-white">
                        <option value="all">All Categories</option>
                        <option>General</option>
                        <option>Maintenance</option>
                        <option>Security</option>
                        <option>Financial</option>
                        <option>Events</option>
                        <option>Emergency</option>
                        <option>Important Updates</option>
                    </select>
                </div>
            </div>
            <div id="gn-notices-list" class="space-y-3">Loading circulars...</div>
        </section>

        <!-- TAB 2: BROADCASTS & ALERTS -->
        <section id="gtab-alerts" class="hidden space-y-4 text-xs">
            <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-2xs flex flex-col gap-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold font-serif text-slate-900">Broadcasts &amp; Gate Alerts</h2>
                        <p id="gn-alerts-subtitle" class="text-[11px] text-slate-500 mt-0.5">Loading your latest alerts...</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" onclick="fetchGuardAlerts()" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 font-bold cursor-pointer">↻ Refresh</button>
                        <button type="button" onclick="markAllGuardAlertsRead()" class="px-3 py-1.5 rounded-lg bg-brand-900 hover:bg-brand-800 text-white font-bold cursor-pointer">✓ Mark All Read</button>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                    <input type="search" id="gn-alert-q" aria-label="Search alerts" oninput="renderGuardAlerts()" placeholder="Search alerts, titles, messages..." class="flex-1 px-3 py-2 border border-slate-300 rounded-lg bg-white">
                    <label class="inline-flex items-center gap-1.5 px-3 py-2 border border-slate-200 rounded-lg bg-slate-50 font-semibold text-slate-700 cursor-pointer shrink-0">
                        <input type="checkbox" id="gn-alert-unread" onchange="renderGuardAlerts()" class="rounded border-slate-300">
                        <span>Unread only</span>
                    </label>
                </div>
            </div>
            <div id="gn-alerts-list" class="space-y-3">Loading alerts...</div>
        </section>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        const startTab = <?php echo json_encode($initTab); ?>;
        let guardAlertsCache = [];

        document.addEventListener('DOMContentLoaded', () => {
            switchGuardNotifTab(startTab);
            if (startTab !== 'alerts') fetchGuardAlerts(true);
            const alertsEl = document.getElementById('gn-alerts-list');
            if (alertsEl) {
                alertsEl.addEventListener('click', (ev) => {
                    const markBtn = ev.target.closest('[data-gn-mark-id]');
                    if (markBtn) markGuardAlertRead(Number(markBtn.dataset.gnMarkId));
                });
            }
        });

        function switchGuardNotifTab(tab) {
            const valid = ['circulars', 'alerts'];
            if (!valid.includes(tab)) tab = 'circulars';
            try {
                const u = new URL(window.location.href);
                if (u.searchParams.get('tab') !== tab) {
                    u.searchParams.set('tab', tab);
                    window.history.replaceState({}, '', u.pathname + u.search + u.hash);
                }
            } catch (_) {}
            valid.forEach(t => {
                const sec = document.getElementById('gtab-' + t);
                if (sec) sec.classList.toggle('hidden', t !== tab);
                const btn = document.getElementById('gtab-btn-' + t);
                if (btn) {
                    btn.className = t === tab
                        ? 'px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-slate-900 text-white border-slate-900 shadow-xs'
                        : 'px-4 py-2 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 bg-white text-slate-700 border-slate-200 hover:bg-slate-100';
                }
            });
            if (tab === 'circulars') fetchGuardNotices();
            if (tab === 'alerts') fetchGuardAlerts(false);
        }

        function updateGuardBadge(count) {
            const c = Math.max(0, Number(count || 0));
            const badge = document.getElementById('gn-unread-badge');
            if (badge) {
                badge.textContent = c > 99 ? '99+' : String(c);
                badge.classList.toggle('hidden', c <= 0);
            }
        }

        async function fetchGuardNotices() {
            const listEl = document.getElementById('gn-notices-list');
            if (!listEl) return;
            try {
                const qs = new URLSearchParams();
                const q = (document.getElementById('gn-notice-q')?.value || '').trim();
                const cat = document.getElementById('gn-notice-cat')?.value || 'all';
                if (q) qs.set('q', q);
                if (cat && cat !== 'all') qs.set('category', cat);
                const res = await fetch(appPath('/api/get_notices.php' + (qs.toString() ? '?' + qs.toString() : '')), { credentials: 'same-origin' });
                const j = await res.json();
                if (!res.ok || j.status !== 'success') {
                    listEl.innerHTML = `<div class="bg-white rounded-xl border border-rose-200 p-6 text-center text-rose-700 font-semibold">${escapeHtml(j.message || 'Unable to load circulars.')}</div>`;
                    return;
                }
                const items = j.data || [];
                if (!items.length) {
                    listEl.innerHTML = '<div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No society circulars published yet.</div>';
                    return;
                }
                listEl.innerHTML = items.map(n => {
                    const pinned = Number(n.is_pinned) === 1;
                    return `
                        <article class="bg-white rounded-xl border ${pinned ? 'border-amber-400 bg-amber-50/20' : 'border-slate-200'} p-4 shadow-2xs space-y-2 min-w-0 overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    ${pinned ? '<span class="px-2 py-0.5 bg-amber-100 text-amber-900 rounded font-bold text-[10px]">📌 Pinned</span>' : ''}
                                    <span class="px-2 py-0.5 bg-blue-50 text-blue-800 rounded font-bold text-[10px]">${escapeHtml(n.category || 'General')}</span>
                                </div>
                                <span class="text-[11px] text-slate-400 shrink-0">${escapeHtml(formatDisplayDate(n.created_at))}</span>
                            </div>
                            <h3 class="text-sm font-bold text-slate-900 break-words [overflow-wrap:anywhere]">${escapeHtml(n.title || '')}</h3>
                            <p class="text-slate-600 whitespace-pre-wrap leading-relaxed break-words [overflow-wrap:anywhere]">${escapeHtml(n.content || '')}</p>
                            ${n.attachment_path ? `<a href="${appPath('/api/stream_media.php?bucket=notices&file=' + encodeURIComponent(String(n.attachment_path).split('/').pop()))}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-brand-900 font-bold underline">📎 Download Attachment</a>` : ''}
                        </article>
                    `;
                }).join('');
            } catch (_) {
                listEl.innerHTML = '<div class="bg-white rounded-xl border border-rose-200 p-6 text-center text-rose-700 font-semibold">Network error loading circulars.</div>';
            }
        }

        async function fetchGuardAlerts(silent = false) {
            const listEl = document.getElementById('gn-alerts-list');
            const subEl = document.getElementById('gn-alerts-subtitle');
            try {
                const res = await fetch(appPath('/api/notifications.php?limit=50'), { credentials: 'same-origin' });
                const j = await res.json();
                if (!res.ok || j.status !== 'success') {
                    if (!silent && listEl) {
                        listEl.innerHTML = `<div class="bg-white rounded-xl border border-rose-200 p-6 text-center text-rose-700 font-semibold">${escapeHtml(j.message || 'Unable to load alerts.')}</div>`;
                    }
                    return;
                }
                guardAlertsCache = j.notifications || [];
                const unread = Number(j.unread_count || 0);
                updateGuardBadge(unread);
                if (subEl) {
                    subEl.textContent = unread > 0
                        ? `${unread} unread alert(s) • Showing latest ${guardAlertsCache.length}`
                        : `All caught up • Showing latest ${guardAlertsCache.length} alert(s)`;
                }
                if (!silent) renderGuardAlerts();
            } catch (_) {
                if (!silent && listEl) {
                    listEl.innerHTML = '<div class="bg-white rounded-xl border border-rose-200 p-6 text-center text-rose-700 font-semibold">Network error loading alerts.</div>';
                }
            }
        }

        function renderGuardAlerts() {
            const listEl = document.getElementById('gn-alerts-list');
            if (!listEl) return;
            const q = (document.getElementById('gn-alert-q')?.value || '').trim().toLowerCase();
            const unreadOnly = Boolean(document.getElementById('gn-alert-unread')?.checked);
            const items = guardAlertsCache.filter(n => {
                if (unreadOnly && Number(n.is_read) !== 0) return false;
                if (q) {
                    const hay = `${n.title || ''} ${n.message || ''} ${n.category || ''}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });
            if (!items.length) {
                listEl.innerHTML = '<div class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No alerts match this filter.</div>';
                return;
            }
            const prioBorder = {
                Critical: 'border-l-4 border-l-rose-600 border-rose-200 bg-rose-50/40',
                High: 'border-l-4 border-l-amber-500 border-amber-200 bg-amber-50/30',
                Normal: 'border-l-4 border-l-blue-500 border-slate-200 bg-white',
                Low: 'border-l-4 border-l-slate-300 border-slate-200 bg-white'
            };
            listEl.innerHTML = items.map(n => {
                const isUnread = Number(n.is_read) === 0;
                const prio = n.priority || 'Normal';
                return `
                    <article class="rounded-xl border ${prioBorder[prio] || prioBorder.Normal} p-4 shadow-2xs space-y-2 min-w-0 overflow-hidden ${isUnread ? '' : 'opacity-85'}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                ${isUnread ? '<span class="inline-block w-2 h-2 rounded-full bg-rose-600" aria-label="Unread"></span>' : ''}
                                <span class="px-2 py-0.5 rounded font-bold text-[10px] ${prio === 'Critical' ? 'bg-rose-100 text-rose-800' : (prio === 'High' ? 'bg-amber-100 text-amber-900' : 'bg-blue-50 text-blue-800')}">${escapeHtml(prio)}</span>
                            </div>
                            <span class="text-[11px] text-slate-400 shrink-0">${escapeHtml(formatDisplayDateTime(n.created_at))}</span>
                        </div>
                        <h3 class="text-sm font-bold text-slate-900 break-words [overflow-wrap:anywhere]">${escapeHtml(n.title || '')}</h3>
                        <p class="text-slate-600 whitespace-pre-wrap leading-relaxed break-words [overflow-wrap:anywhere]">${escapeHtml(n.message || '')}</p>
                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            ${isUnread ? `<button type="button" data-gn-mark-id="${Number(n.id)}" class="px-3 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-bold cursor-pointer">✓ Mark Read</button>` : '<span class="text-[11px] text-emerald-700 font-semibold">Read</span>'}
                        </div>
                    </article>
                `;
            }).join('');
        }

        async function markGuardAlertRead(id) {
            if (!id) return;
            try {
                await fetch(appPath('/api/notifications.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'mark_read', id: id, csrf_token: csrfToken })
                });
                await fetchGuardAlerts(false);
                if (typeof window.refreshNotifications === 'function') window.refreshNotifications(true);
            } catch (_) {
                showToast('Could not update alert status.', 'error');
            }
        }

        async function markAllGuardAlertsRead() {
            try {
                const res = await fetch(appPath('/api/notifications.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'mark_all_read', csrf_token: csrfToken })
                });
                if (res.ok) {
                    await fetchGuardAlerts(false);
                    if (typeof window.refreshNotifications === 'function') window.refreshNotifications(true);
                    showToast('All alerts marked as read.', 'success');
                }
            } catch (_) {
                showToast('Could not mark alerts as read.', 'error');
            }
        }
    </script>
</body>
</html>
