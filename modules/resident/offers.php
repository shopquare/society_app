<?php
// modules/resident/offers.php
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
    <title>Offers &amp; Deals - Resident Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css?v=20261127">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">
    <?php $resActivePage = 'offers'; $resPageTitle = 'Offers & Deals'; require_once __DIR__ . '/navbar.php'; ?>

    <main id="main-content" class="flex-grow max-w-6xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div>
            <h1 class="text-2xl font-bold text-slate-900 font-serif">Offers &amp; Deals for Residents</h1>
            <p class="text-sm text-slate-500 mt-1">Curated discounts, food delivery perks &amp; neighborhood brand partnerships.</p>
        </div>

        <!-- Category Filter Pills -->
        <div class="flex items-center gap-2 overflow-x-auto pb-2 scrollbar-none text-xs">
            <button type="button" onclick="filterResidentOffers('all')" id="offer-pill-all" class="offer-pill-btn px-3.5 py-2 rounded-full font-bold bg-brand-900 text-white cursor-pointer transition whitespace-nowrap shrink-0">All Offers</button>
            <button type="button" onclick="filterResidentOffers('Food')" id="offer-pill-Food" class="offer-pill-btn px-3.5 py-2 rounded-full font-medium bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer transition whitespace-nowrap shrink-0">🍕 Food &amp; Dining</button>
            <button type="button" onclick="filterResidentOffers('Grocery')" id="offer-pill-Grocery" class="offer-pill-btn px-3.5 py-2 rounded-full font-medium bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer transition whitespace-nowrap shrink-0">🥦 10-Min Grocery</button>
            <button type="button" onclick="filterResidentOffers('Shopping')" id="offer-pill-Shopping" class="offer-pill-btn px-3.5 py-2 rounded-full font-medium bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer transition whitespace-nowrap shrink-0">🛍️ E-Commerce</button>
            <button type="button" onclick="filterResidentOffers('Healthcare')" id="offer-pill-Healthcare" class="offer-pill-btn px-3.5 py-2 rounded-full font-medium bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer transition whitespace-nowrap shrink-0">🏥 Healthcare</button>
            <button type="button" onclick="filterResidentOffers('Services')" id="offer-pill-Services" class="offer-pill-btn px-3.5 py-2 rounded-full font-medium bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer transition whitespace-nowrap shrink-0">🔧 Home Services</button>
        </div>

        <!-- Offers Cards Grid -->
        <div id="resident-offers-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            <div class="col-span-full py-12 text-center text-slate-400 text-sm">Loading offers...</div>
        </div>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        let allResidentOffers = [];

        async function loadOffersPage() {
            try {
                const res = await fetch(appPath('/api/get_advertisements.php?page=resident_dashboard'));
                const json = await res.json();
                if (res.ok && json.status === 'success') {
                    const adPayload = json.data || json;
                    allResidentOffers = adPayload.offers || adPayload.ads || [];
                    renderOffersGrid(allResidentOffers);
                } else {
                    renderOffersGrid([]);
                }
            } catch (_) {
                renderOffersGrid([]);
            }
        }

        function filterResidentOffers(category) {
            document.querySelectorAll('.offer-pill-btn').forEach(btn => {
                btn.classList.remove('bg-brand-900', 'text-white', 'font-bold');
                btn.classList.add('bg-white', 'border', 'border-slate-200', 'text-slate-700', 'font-medium');
            });
            const activeBtn = document.getElementById(`offer-pill-${category}`) || document.getElementById('offer-pill-all');
            if (activeBtn) {
                activeBtn.classList.remove('bg-white', 'border', 'border-slate-200', 'text-slate-700', 'font-medium');
                activeBtn.classList.add('bg-brand-900', 'text-white', 'font-bold');
            }
            if (category === 'all') {
                renderOffersGrid(allResidentOffers);
            } else {
                renderOffersGrid(allResidentOffers.filter(o => o.category === category));
            }
        }

        async function recordAdClickAndOpen(adId, url, placement) {
            try {
                await fetch(appPath('/api/track_ad_event.php'), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ csrf_token: csrfToken, ad_id: adId, event_type: 'click', placement: placement || 'offers_page' })
                });
            } catch (_) {}
            if (url && /^https?:\/\//i.test(url)) {
                window.open(url, '_blank', 'noopener,noreferrer');
            }
        }

        function renderOffersGrid(offers) {
            const grid = document.getElementById('resident-offers-grid');
            if (!grid) return;
            if (!offers || offers.length === 0) {
                grid.innerHTML = `
                    <div class="col-span-full py-12 text-center text-slate-400 bg-white rounded-2xl border border-slate-200">
                        <span class="text-3xl block mb-2">🏷️</span>
                        <span class="font-bold text-slate-600 block text-sm">No active promotions in this category</span>
                        <span class="text-xs text-slate-400 mt-1 block">Check back soon for exclusive society deals.</span>
                    </div>
                `;
                return;
            }

            grid.innerHTML = offers.map(ad => {
                const logoSrc = ad.logo_url || appPath('/assets/icon-192.svg');
                const bannerSrc = ad.banner_url || '';
                const badge = ad.offer_badge ? `<span class="bg-amber-400 text-amber-950 font-black text-[10px] px-2 py-0.5 rounded-full shadow uppercase">${escapeHtml(ad.offer_badge)}</span>` : '';
                const cleanPhone = String(ad.contact_phone || '').replace(/[^0-9+\- ]/g, '');
                const phoneBtn = cleanPhone ? `
                    <a href="tel:${escapeHtml(cleanPhone)}" data-ad-phone-id="${Number(ad.id)}" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-lg transition flex items-center gap-1 cursor-pointer">
                        <span>📞</span> Call
                    </a>
                ` : '';

                return `
                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm hover:shadow-md transition overflow-hidden flex flex-col justify-between">
                        ${bannerSrc ? `
                            <div class="relative w-full h-40 bg-slate-900 overflow-hidden">
                                <img src="${escapeHtml(bannerSrc)}" alt="${escapeHtml(ad.headline)}" class="w-full h-full object-cover">
                                ${badge ? `<div class="absolute top-2.5 left-2.5">${badge}</div>` : ''}
                                <span class="absolute top-2.5 right-2.5 bg-black/60 backdrop-blur-xs text-white text-[9px] font-semibold px-1.5 py-0.5 rounded">Sponsored</span>
                            </div>
                        ` : ''}
                        <div class="p-4 flex-1 flex flex-col justify-between space-y-3">
                            <div class="space-y-2">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-9 h-9 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center p-0.5 overflow-hidden shrink-0">
                                        <img src="${escapeHtml(logoSrc)}" alt="${escapeHtml(ad.company_name)}" onerror="this.src='${appPath('/assets/icon-192.svg')}'" class="w-full h-full object-contain">
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <span class="font-bold text-sm text-slate-900 block truncate">${escapeHtml(ad.company_name)}</span>
                                        <span class="text-[11px] text-slate-500 block">${escapeHtml(ad.category || 'Deals')}</span>
                                    </div>
                                    ${(!bannerSrc && badge) ? badge : ''}
                                </div>
                                <h4 class="font-bold text-sm text-slate-900 leading-snug">${escapeHtml(ad.headline)}</h4>
                                <p class="text-xs text-slate-600 line-clamp-2">${escapeHtml(ad.body_text || '')}</p>
                            </div>
                            <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                                <span class="text-[11px] text-slate-400">Valid until ${escapeHtml(ad.end_date || '')}</span>
                                <div class="flex items-center gap-1.5">
                                    ${phoneBtn}
                                    <button type="button" data-ad-open-id="${Number(ad.id)}" class="px-3.5 py-1.5 bg-brand-900 hover:bg-brand-800 text-white font-bold text-xs rounded-lg shadow-2xs transition cursor-pointer">
                                        ${escapeHtml(ad.cta_text || 'Claim Offer')} →
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        document.addEventListener('click', (e) => {
            const openBtn = e.target.closest('[data-ad-open-id]');
            if (openBtn) {
                const ad = allResidentOffers.find(o => Number(o.id) === Number(openBtn.dataset.adOpenId));
                if (ad) recordAdClickAndOpen(Number(ad.id), ad.target_url || '', 'offers_page');
                return;
            }
            const phoneLink = e.target.closest('[data-ad-phone-id]');
            if (phoneLink) {
                fetch(appPath('/api/track_ad_event.php'), {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ csrf_token: csrfToken, ad_id: Number(phoneLink.dataset.adPhoneId), event_type: 'click', placement: 'phone_call' })
                }).catch(() => {});
            }
        });

        document.addEventListener('DOMContentLoaded', loadOffersPage);
    </script>
</body>
</html>
