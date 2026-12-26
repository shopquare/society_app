<?php
// modules/resident/marketplace.php
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_middleware.php';
require_once __DIR__ . '/../../includes/csrf.php';

if (!isset($_SESSION['logged_in']) || !hasRole([1, 2, 3])) {
    header('Location: ' . appBasePath() . '/login');
    exit();
}
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
$societyName = $_SESSION['society_name'] ?? 'Your Society';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?php echo $base; ?>/favicon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Society Marketplace - Resident Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css?v=20261127">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">
    <?php $resActivePage = 'marketplace'; $resPageTitle = 'Society Marketplace'; require_once __DIR__ . '/navbar.php'; ?>

    <main id="main-content" class="flex-grow max-w-6xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">
        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <div>
            <h1 class="text-2xl font-bold text-slate-900 font-serif">Society Marketplace (Buy &amp; Sell)</h1>
            <p class="text-sm text-slate-500 mt-1">Exclusively for residents of <?php echo htmlspecialchars($societyName, ENT_QUOTES, 'UTF-8'); ?> • Intra-Society Verified</p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
            <div class="flex gap-4 text-sm font-bold">
                <button type="button" id="mkt-tab-browse-btn" onclick="switchMktTab('browse')" class="pb-2 border-b-2 border-brand-900 text-brand-900 cursor-pointer">All Items</button>
                <button type="button" id="mkt-tab-sell-btn" onclick="switchMktTab('sell')" class="pb-2 border-b-2 border-transparent text-slate-500 hover:text-slate-800 cursor-pointer">+ Post an Item</button>
                <button type="button" id="mkt-tab-my-btn" onclick="switchMktTab('my')" class="pb-2 border-b-2 border-transparent text-slate-500 hover:text-slate-800 cursor-pointer">My Listings</button>
            </div>
            <div id="mkt-search-bar" class="w-full sm:w-72">
                <input type="search" id="mkt-search-input" oninput="loadMarketplaceListings()" placeholder="Search items, furniture..." class="w-full px-3.5 py-2 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900">
            </div>
        </div>

        <div id="mkt-tab-browse" class="space-y-5">
            <div class="flex flex-wrap gap-2 text-xs">
                <button type="button" onclick="filterMktCategory('All', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-brand-900 text-white cursor-pointer">All</button>
                <button type="button" onclick="filterMktCategory('Furniture', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer">🛋️ Furniture</button>
                <button type="button" onclick="filterMktCategory('Electronics', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer">💻 Electronics</button>
                <button type="button" onclick="filterMktCategory('Vehicles', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer">🚗 Vehicles</button>
                <button type="button" onclick="filterMktCategory('Home Appliances', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer">🍳 Appliances</button>
                <button type="button" onclick="filterMktCategory('Books', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer">📚 Books</button>
                <button type="button" onclick="filterMktCategory('Kids & Toys', this)" class="mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer">🧸 Kids</button>
            </div>

            <div id="mkt-sponsor-slot" class="hidden"></div>

            <div id="mkt-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                <div class="col-span-full text-center py-12 text-slate-400">Loading marketplace items...</div>
            </div>
        </div>

        <div id="mkt-tab-sell" class="hidden">
            <form id="mkt-sell-form" onsubmit="event.preventDefault(); submitMarketplaceListing();" class="space-y-4 max-w-2xl mx-auto p-6 bg-white border border-slate-200 rounded-2xl shadow-2xs">
                <h2 class="font-bold text-base text-slate-900 border-b border-slate-100 pb-2">List an Item for Society Neighbors</h2>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Item Title *</label>
                    <input type="text" id="mkt_title" required placeholder="e.g. Solid Oak Dining Table (6 Seater)" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-brand-900">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Category *</label>
                        <select id="mkt_category" required class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                            <option value="Furniture">Furniture</option>
                            <option value="Electronics">Electronics</option>
                            <option value="Vehicles">Vehicles</option>
                            <option value="Home Appliances">Home Appliances</option>
                            <option value="Books">Books</option>
                            <option value="Sports & Fitness">Sports &amp; Fitness</option>
                            <option value="Kids & Toys">Kids &amp; Toys</option>
                            <option value="Fashion">Fashion</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Price (₹ INR) *</label>
                        <input type="number" id="mkt_price" required min="0" step="1" placeholder="e.g. 4500" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Item Condition</label>
                        <select id="mkt_condition" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                            <option value="Like New">Like New</option>
                            <option value="Good" selected>Good Condition</option>
                            <option value="Used">Used / Functional</option>
                            <option value="New">Brand New / Unopened</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Contact Phone</label>
                        <input type="tel" id="mkt_phone" placeholder="10-digit mobile number" class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Item Photos (Up to 5 images)</label>
                    <input type="file" id="mkt_photos" multiple accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-slate-800 hover:file:bg-slate-300 cursor-pointer">
                    <span class="text-[10px] text-slate-400">JPEG, PNG, WebP up to 10 MB per photo</span>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
                    <textarea id="mkt_desc" rows="3" placeholder="Condition details, reason for selling, dimensions..." class="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg"></textarea>
                </div>
                <button type="submit" id="mkt_submit_btn" class="w-full py-2.5 bg-brand-900 hover:bg-brand-800 text-white font-bold text-sm rounded-lg shadow-sm transition cursor-pointer">
                    Post Listing
                </button>
            </form>
        </div>

        <div id="mkt-tab-my" class="hidden">
            <div id="mkt-my-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                <div class="col-span-full text-center py-12 text-slate-400">Loading your listings...</div>
            </div>
        </div>
    </main>

    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        let currentMktCategory = 'All';

        function switchMktTab(tab) {
            const browseTab = document.getElementById('mkt-tab-browse');
            const sellTab = document.getElementById('mkt-tab-sell');
            const myTab = document.getElementById('mkt-tab-my');
            const searchBar = document.getElementById('mkt-search-bar');
            const browseBtn = document.getElementById('mkt-tab-browse-btn');
            const sellBtn = document.getElementById('mkt-tab-sell-btn');
            const myBtn = document.getElementById('mkt-tab-my-btn');

            [browseTab, sellTab, myTab].forEach(el => el.classList.add('hidden'));
            [browseBtn, sellBtn, myBtn].forEach(el => {
                el.className = 'pb-2 border-b-2 border-transparent text-slate-500 hover:text-slate-800 cursor-pointer';
            });

            if (tab === 'browse') {
                browseTab.classList.remove('hidden');
                if (searchBar) searchBar.classList.remove('hidden');
                browseBtn.className = 'pb-2 border-b-2 border-brand-900 text-brand-900 cursor-pointer';
                loadMarketplaceListings();
            } else if (tab === 'sell') {
                sellTab.classList.remove('hidden');
                if (searchBar) searchBar.classList.add('hidden');
                sellBtn.className = 'pb-2 border-b-2 border-brand-900 text-brand-900 cursor-pointer';
            } else if (tab === 'my') {
                myTab.classList.remove('hidden');
                if (searchBar) searchBar.classList.add('hidden');
                myBtn.className = 'pb-2 border-b-2 border-brand-900 text-brand-900 cursor-pointer';
                loadMyMarketplaceListings();
            }
        }

        function filterMktCategory(cat, btn) {
            currentMktCategory = cat;
            document.querySelectorAll('.mkt-cat-btn').forEach(b => {
                b.className = 'mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 cursor-pointer';
            });
            if (btn) btn.className = 'mkt-cat-btn px-3 py-1.5 rounded-full font-bold bg-brand-900 text-white cursor-pointer';
            loadMarketplaceListings();
        }

        async function loadMarketplaceListings() {
            const grid = document.getElementById('mkt-listings-grid');
            const search = (document.getElementById('mkt-search-input')?.value || '').trim();
            const url = appPath(`/api/marketplace_get_listings.php?category=${encodeURIComponent(currentMktCategory)}&search=${encodeURIComponent(search)}`);
            try {
                const res = await fetch(url);
                const json = await res.json();
                if (res.ok && json.status === 'success') {
                    const items = json.data || [];
                    if (!items.length) {
                        grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm bg-white rounded-2xl border border-slate-200">No items currently listed in this category.</div>';
                        return;
                    }
                    grid.innerHTML = items.map(item => `
                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-2xs hover:shadow-md transition flex flex-col justify-between">
                            <div>
                                <div class="relative bg-slate-100 aspect-video flex items-center justify-center overflow-hidden">
                                    ${item.image_url
                                        ? `<img src="${escapeHtml(item.image_url)}" alt="${escapeHtml(item.title)}" class="w-full h-full object-cover">`
                                        : `<span class="text-3xl text-slate-300">📦</span>`
                                    }
                                    <span class="absolute top-2 left-2 bg-slate-900/80 text-white text-[10px] font-bold px-2 py-0.5 rounded backdrop-blur-xs">${escapeHtml(item.category)}</span>
                                    <span class="absolute top-2 right-2 bg-emerald-600 text-white text-[10px] font-black px-2 py-0.5 rounded shadow">${escapeHtml(item.condition_type)}</span>
                                </div>
                                <div class="p-4">
                                    <div class="text-brand-900 font-black text-base mb-0.5">${escapeHtml(item.formatted_price)}</div>
                                    <h4 class="font-bold text-slate-900 text-sm line-clamp-1 mb-1">${escapeHtml(item.title)}</h4>
                                    <p class="text-xs text-slate-500 line-clamp-2 mb-2">${escapeHtml(item.description || 'No description provided.')}</p>
                                    <div class="text-[11px] text-slate-400">Seller: Flat ${escapeHtml(item.unit_number || 'Resident')} • ${escapeHtml(item.seller_name || '')}</div>
                                </div>
                            </div>
                            <div class="p-4 pt-0 flex items-center gap-1.5">
                                ${item.contact_phone
                                    ? `<a href="https://wa.me/91${escapeHtml(item.contact_phone.replace(/\D/g, ''))}?text=${encodeURIComponent('Hi neighbor! I am interested in your listing: ' + item.title)}" target="_blank" class="flex-1 py-1.5 bg-[#25D366] hover:bg-[#20bd5a] text-white font-bold text-xs rounded-lg text-center transition">Chat</a>`
                                    : ''
                                }
                                ${item.contact_phone
                                    ? `<a href="tel:${escapeHtml(item.contact_phone)}" class="py-1.5 px-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-lg text-center transition">📞</a>`
                                    : ''
                                }
                                <button type="button" onclick="saveMarketplaceListing(${item.id}, this)" class="py-1.5 px-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs rounded-lg cursor-pointer" title="Save Favorite">
                                    ${Number(item.is_saved) ? '❤️' : '🤍'}
                                </button>
                                <button type="button" onclick="reportMarketplaceListing(${item.id})" class="py-1.5 px-2.5 bg-slate-50 hover:bg-rose-50 text-slate-400 hover:text-rose-600 text-xs rounded-lg cursor-pointer" title="Report Inappropriate">
                                    🚩
                                </button>
                            </div>
                        </div>
                    `).join('');
                }
            } catch (_) {
                grid.innerHTML = '<div class="col-span-full text-center py-12 text-red-500 text-sm">Failed to load marketplace listings.</div>';
            }
        }

        async function loadMyMarketplaceListings() {
            const grid = document.getElementById('mkt-my-listings-grid');
            try {
                const res = await fetch(appPath('/api/marketplace_get_listings.php?my_listings=1'));
                const json = await res.json();
                if (res.ok && json.status === 'success') {
                    const items = json.data || [];
                    if (!items.length) {
                        grid.innerHTML = '<div class="col-span-full text-center py-12 text-slate-400 text-sm bg-white rounded-2xl border border-slate-200">You have no active listings. Post your first item!</div>';
                        return;
                    }
                    grid.innerHTML = items.map(item => `
                        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-2xs flex flex-col justify-between">
                            <div>
                                <div class="relative bg-slate-100 aspect-video flex items-center justify-center overflow-hidden">
                                    ${item.image_url
                                        ? `<img src="${escapeHtml(item.image_url)}" alt="${escapeHtml(item.title)}" class="w-full h-full object-cover">`
                                        : `<span class="text-3xl text-slate-300">📦</span>`
                                    }
                                </div>
                                <div class="p-4">
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <span class="text-brand-900 font-black text-base">${escapeHtml(item.formatted_price)}</span>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full ${item.status === 'Sold' ? 'bg-slate-200 text-slate-700' : 'bg-emerald-100 text-emerald-800'}">${escapeHtml(item.status || 'Active')}</span>
                                    </div>
                                    <h4 class="font-bold text-slate-900 text-sm line-clamp-1">${escapeHtml(item.title)}</h4>
                                </div>
                            </div>
                            <div class="p-4 pt-0 flex gap-2">
                                ${item.status !== 'Sold'
                                    ? `<button type="button" onclick="markMarketplaceSold(${item.id})" class="flex-1 py-1.5 bg-slate-800 hover:bg-slate-700 text-white font-bold text-xs rounded-lg cursor-pointer">Mark Sold</button>`
                                    : ''
                                }
                                <button type="button" onclick="deleteMarketplaceListing(${item.id})" class="py-1.5 px-3 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-xs rounded-lg cursor-pointer">Delete</button>
                            </div>
                        </div>
                    `).join('');
                }
            } catch (_) {
                grid.innerHTML = '<div class="col-span-full text-center py-12 text-red-500 text-sm">Error loading your listings.</div>';
            }
        }

        async function submitMarketplaceListing() {
            const btn = document.getElementById('mkt_submit_btn');
            btn.disabled = true;
            btn.textContent = 'Posting...';

            const photoFiles = document.getElementById('mkt_photos').files;
            const photoPromises = [];
            for (let i = 0; i < Math.min(photoFiles.length, 5); i++) {
                const f = photoFiles[i];
                photoPromises.push(new Promise((resolve) => {
                    const reader = new FileReader();
                    reader.onload = (e) => resolve(e.target.result);
                    reader.readAsDataURL(f);
                }));
            }
            const base64Photos = await Promise.all(photoPromises);

            try {
                const res = await fetch(appPath('/api/marketplace_create_listing.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        title: document.getElementById('mkt_title').value.trim(),
                        category: document.getElementById('mkt_category').value,
                        price: parseFloat(document.getElementById('mkt_price').value),
                        condition_type: document.getElementById('mkt_condition').value,
                        contact_phone: document.getElementById('mkt_phone').value.trim(),
                        description: document.getElementById('mkt_desc').value.trim(),
                        photos: base64Photos,
                        csrf_token: csrfToken
                    })
                });
                const json = await res.json();
                if (res.ok && json.status === 'success') {
                    showToast(json.message || 'Item listed on Society Marketplace!', 'success');
                    document.getElementById('mkt-sell-form').reset();
                    switchMktTab('browse');
                } else {
                    showToast(json.message || 'Failed to post listing.', 'error');
                }
            } catch (_) {
                showToast('Network error while posting item.', 'error');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Post Listing';
            }
        }

        async function markMarketplaceSold(id) {
            try {
                const res = await fetch(appPath('/api/marketplace_action.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'mark_sold', listing_id: id, csrf_token: csrfToken })
                });
                const json = await res.json();
                showToast(json.message || 'Marked as sold.', res.ok ? 'success' : 'error');
                if (res.ok) loadMyMarketplaceListings();
            } catch (_) {}
        }

        async function deleteMarketplaceListing(id) {
            if (!confirm('Delete this listing?')) return;
            try {
                const res = await fetch(appPath('/api/marketplace_action.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', listing_id: id, csrf_token: csrfToken })
                });
                const json = await res.json();
                showToast(json.message || 'Listing deleted.', res.ok ? 'success' : 'error');
                if (res.ok) loadMyMarketplaceListings();
            } catch (_) {}
        }

        async function saveMarketplaceListing(id, btn) {
            try {
                const res = await fetch(appPath('/api/marketplace_action.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'save', listing_id: id, csrf_token: csrfToken })
                });
                const json = await res.json();
                if (res.ok && btn) {
                    const isSaved = Boolean((json.data && json.data.saved !== undefined) ? json.data.saved : json.saved);
                    btn.textContent = isSaved ? '❤️' : '🤍';
                }
            } catch (_) {}
        }

        async function reportMarketplaceListing(id) {
            const reason = prompt('Reason for reporting this listing:');
            if (!reason || !reason.trim()) return;
            try {
                const res = await fetch(appPath('/api/marketplace_action.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'report', listing_id: id, reason: reason.trim(), csrf_token: csrfToken })
                });
                const json = await res.json();
                showToast(json.message || 'Reported.', res.ok ? 'success' : 'error');
            } catch (_) {}
        }

        async function loadMarketplaceSponsorAds() {
            const slot = document.getElementById('mkt-sponsor-slot');
            if (!slot) return;
            try {
                const res = await fetch(appPath('/api/get_advertisements.php?page=marketplace'));
                const json = await res.json();
                if (!res.ok || json.status !== 'success') return;
                const payload = json.data || json;
                const ads = payload.marketplace || [];
                if (!ads.length) {
                    slot.classList.add('hidden');
                    slot.innerHTML = '';
                    return;
                }
                const defaultLogo = appPath('/assets/icon-192.svg');
                const ad = ads[0];
                const badge = ad.offer_badge ? `<span class="bg-amber-400 text-slate-950 text-[9px] font-black px-2 py-0.5 rounded-full uppercase whitespace-nowrap">${escapeHtml(ad.offer_badge)}</span>` : '';
                const bgImg = ad.banner_url ? `<img src="${escapeHtml(ad.banner_url)}" alt="" onerror="this.classList.add('hidden')" class="absolute inset-0 w-full h-full object-cover object-top">` : '';
                slot.innerHTML = `
                    <div data-ad-id="${Number(ad.id)}" data-ad-url="${escapeHtml(ad.target_url || '')}" onclick="handleMktAdClick(Number(this.dataset.adId), this.dataset.adUrl)" class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white border border-indigo-500/30 shadow-md cursor-pointer p-4 flex items-center justify-between gap-3">
                        ${bgImg}
                        <div class="absolute inset-0 bg-gradient-to-r from-slate-950/90 via-slate-900/75 to-slate-950/50 pointer-events-none"></div>
                        <span class="hidden sm:inline-block absolute top-2 right-2.5 z-10 bg-black/45 text-white/90 text-[9px] font-semibold px-1.5 py-0.5 rounded uppercase">Sponsored</span>
                        <div class="relative z-10 flex items-center gap-3 min-w-0 flex-1">
                            <div class="w-11 h-11 rounded-xl bg-white border border-white/25 p-1 flex items-center justify-center overflow-hidden shrink-0">
                                <img src="${escapeHtml(ad.logo_url || defaultLogo)}" alt="${escapeHtml(ad.company_name || '')}" onerror="this.src='${escapeHtml(defaultLogo)}'" class="w-full h-full object-contain">
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-bold uppercase text-indigo-200">
                                    <span class="truncate">${escapeHtml(ad.company_name || 'Sponsor')}</span>
                                    ${badge}
                                </div>
                                <div class="font-bold text-white text-sm sm:text-base line-clamp-1">${escapeHtml(ad.headline || '')}</div>
                            </div>
                        </div>
                        <span class="relative z-10 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs rounded-lg shadow whitespace-nowrap shrink-0">${escapeHtml(ad.cta_text || 'View Offer')} →</span>
                    </div>
                `;
                slot.classList.remove('hidden');
                fetch(appPath('/api/track_ad_event.php'), {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ csrf_token: csrfToken, ad_id: Number(ad.id), event_type: 'impression', placement: 'marketplace' })
                }).catch(() => {});
            } catch (_) {}
        }

        function handleMktAdClick(adId, targetUrl) {
            fetch(appPath('/api/track_ad_event.php'), {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ csrf_token: csrfToken, ad_id: Number(adId), event_type: 'click', placement: 'marketplace' })
            }).catch(() => {});
            if (targetUrl && /^https?:\/\//i.test(targetUrl)) {
                window.open(targetUrl, '_blank', 'noopener,noreferrer');
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            loadMarketplaceListings();
            loadMarketplaceSponsorAds();
        });
    </script>
</body>
</html>
