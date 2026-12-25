<?php
// /society_app/modules/resident/financials.php

if (!isset($_SESSION['logged_in']) || !hasRole(3)) {
    header('Location: ' . appBasePath() . '/login');
    exit();
}
require_once __DIR__ . '/../../includes/csrf.php';
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>My Dues & Receipts - Resident Portal</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
    <style>
        @media print {
            body * { visibility: hidden; }
            #receipt-printable-area, #receipt-printable-area * { visibility: visible; }
            #receipt-printable-area { position: absolute; left: 0; top: 0; width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased font-sans flex flex-col min-h-screen">

    <?php $resActivePage = 'financials'; $resPageTitle = 'My Dues & Receipts'; require_once __DIR__ . '/navbar.php'; ?>

    <main id="main-content" class="flex-grow max-w-5xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8">

        <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

        <!-- Header & Summary Cards -->
        <div class="mb-8">
            <h1 class="text-2xl font-bold text-slate-900 font-serif">Maintenance & Society Dues</h1>
            <p class="text-sm text-slate-500 mt-1">Pay society dues instantly via UPI and download official verified tax receipts.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Pending Dues</span>
                <div class="text-2xl font-black text-rose-700 mt-1" id="stat-pending-amount">₹0.00</div>
                <span class="text-xs text-rose-500 font-medium" id="stat-pending-count">0 unpaid bill(s)</span>
            </div>
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Paid (This Year)</span>
                <div class="text-2xl font-black text-emerald-700 mt-1" id="stat-paid-amount">₹0.00</div>
                <span class="text-xs text-emerald-600 font-medium" id="stat-paid-count">0 bill(s) completed</span>
            </div>
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Online Payment Gateway</span>
                <div class="flex items-center gap-2 mt-2" id="rzp-status-badges">
                    <span class="px-2 py-0.5 bg-slate-100 text-slate-600 text-xs font-bold rounded border border-slate-200">Checking Razorpay...</span>
                </div>
                <span class="text-xs text-slate-400 block mt-1" id="rzp-status-note">Instant digital receipt issued</span>
            </div>
        </div>

        <!-- Section Tabs -->
        <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3 mb-6">
            <button type="button" onclick="switchResTab('bills')" id="res-btn-bills" class="px-4 py-2 text-sm font-semibold rounded-lg bg-brand-900 text-white cursor-pointer">My Bills &amp; Receipts</button>
            <button type="button" onclick="switchResTab('transparency')" id="res-btn-transparency" class="px-4 py-2 text-sm font-semibold rounded-lg bg-white text-slate-700 border border-slate-200 hover:bg-slate-50 cursor-pointer">🏛 Society Financial Transparency</button>
        </div>

        <div id="res-tab-bills" class="space-y-6">
            <!-- Quick Advance Payment Card -->
            <div class="bg-white rounded-xl border border-slate-200 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Make Advance / Custom Payment</h2>
                    <p class="text-xs text-slate-500">Pay upcoming maintenance in advance via Payment Gateway (Razorpay) with instant PDF receipt.</p>
                </div>
                <form onsubmit="event.preventDefault(); submitAdvancePayment();" class="flex flex-wrap items-center gap-2">
                    <input type="number" id="adv-amount" min="1" step="0.01" placeholder="Amount (₹)" required class="w-36 px-3 py-1.5 text-sm border border-slate-300 rounded-lg">
                    <button type="submit" id="adv-pay-btn" class="px-4 py-1.5 text-xs font-bold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg cursor-pointer">Pay Advance</button>
                </form>
            </div>

        <!-- Invoices Ledger -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 font-serif">Billing History</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Supports partial payments, full payments, and official printable/PDF receipts.</p>
                </div>
                <button type="button" onclick="fetchMyInvoices()" class="text-xs font-semibold text-brand-900 hover:text-brand-800 inline-flex items-center gap-1 cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                    Refresh
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-slate-50 text-slate-600 font-medium border-b border-slate-200">
                        <tr>
                            <th class="px-6 py-4">Bill Title</th>
                            <th class="px-6 py-4">Due Date</th>
                            <th class="px-6 py-4">Amount &amp; Balance</th>
                            <th class="px-6 py-4">Status</th>
                            <th class="px-6 py-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="resident-invoices" class="divide-y divide-slate-100 text-slate-700">
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-slate-500">Loading your bills...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Payment Transaction & Official PDF Receipts -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="p-5 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900 font-serif">My Payment Transactions &amp; Official PDF Receipts</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-slate-50 text-slate-600 font-medium border-b border-slate-200">
                        <tr>
                            <th class="px-5 py-3">Receipt #</th>
                            <th class="px-5 py-3">Date &amp; Method</th>
                            <th class="px-5 py-3">Amount</th>
                            <th class="px-5 py-3 text-right">PDF</th>
                        </tr>
                    </thead>
                    <tbody id="resident-payments-tbody" class="divide-y divide-slate-100 text-slate-700">
                        <tr><td colspan="4" class="px-5 py-6 text-center text-slate-400">Loading payment receipts...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        </div>

        <!-- Society Financial Transparency Panel -->
        <div id="res-tab-transparency" class="hidden space-y-6">
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 text-xs text-emerald-900">
                <strong>Transparency &amp; Privacy Notice:</strong> Figures below display aggregated society-wide income, expenditure, and approved category budgets only. Individual unit or member financial records are never exposed.
            </div>
            <div id="transparency-kpis" class="grid grid-cols-2 sm:grid-cols-4 gap-4"></div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-white rounded-xl border border-slate-200 p-5">
                    <h3 class="font-bold text-slate-900 mb-3">Expense Breakdown by Category</h3>
                    <div id="transparency-expenses" class="space-y-3 text-sm text-slate-600">Loading...</div>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-5">
                    <h3 class="font-bold text-slate-900 mb-3">Approved Society Budgets vs. Utilized</h3>
                    <div id="transparency-budgets" class="space-y-3 text-sm text-slate-600">Loading...</div>
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100"><h3 class="font-bold text-slate-900">Major Recent Society Expenditures</h3></div>
                <div id="transparency-major" class="divide-y divide-slate-100 text-sm"></div>
            </div>
        </div>
    </main>

    <!-- Official Maintenance Receipt Modal -->
    <div id="receipt-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-2xl max-w-xl w-full p-6 sm:p-8 shadow-2xl border border-slate-100 relative sg-modal-panel max-h-full overflow-y-auto my-auto sg-scroll-thin">
            <div class="no-print flex justify-between items-center pb-4 mb-4 border-b border-slate-100">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Official Payment Proof</span>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-brand-900 hover:bg-brand-800 text-white text-xs font-bold rounded-lg shadow transition cursor-pointer flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                        Print Receipt
                    </button>
                    <button type="button" onclick="closeReceiptModal()" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
            </div>

            <div id="receipt-printable-area" class="p-6 bg-slate-50/50 rounded-xl border border-slate-200">
                <!-- Receipt Header -->
                <div class="flex justify-between items-start border-b border-slate-200 pb-5">
                    <div>
                        <div class="text-xs font-black text-brand-900 uppercase tracking-widest">SOCIETY MAINTENANCE RECEIPT</div>
                        <h2 class="text-2xl font-bold text-slate-900 font-serif mt-1" id="receipt-society-name">Sunshine Residency</h2>
                        <p class="text-xs text-slate-500 mt-0.5" id="receipt-society-address">100 Palm Avenue, Pune</p>
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-slate-400 font-mono">RECEIPT NO.</div>
                        <div class="text-sm font-black text-slate-800 font-mono" id="receipt-number">REC-0000</div>
                        <div class="text-xs text-slate-500 mt-1" id="receipt-date">Date: 25/11/2026</div>
                    </div>
                </div>

                <!-- Resident Details -->
                <div class="grid grid-cols-2 gap-4 my-5 text-xs">
                    <div>
                        <span class="text-slate-400 block font-medium">Billed To (Resident):</span>
                        <span class="text-slate-900 font-bold text-sm block mt-0.5" id="receipt-resident-name">John Resident</span>
                        <span class="text-slate-600 font-semibold" id="receipt-unit">Flat 101</span>
                    </div>
                    <div class="text-right">
                        <span class="text-slate-400 block font-medium">Payment Mode:</span>
                        <span class="text-slate-900 font-bold text-sm block mt-0.5">Online Digital UPI</span>
                        <span class="text-emerald-700 font-semibold font-mono text-xs" id="receipt-txnid">TXN-ONLINE-VERIFIED</span>
                    </div>
                </div>

                <!-- Line Item Details -->
                <table class="w-full text-xs text-left mb-6 border border-slate-200 rounded-lg overflow-hidden">
                    <thead class="bg-slate-100 text-slate-700 font-bold border-b border-slate-200">
                        <tr>
                            <th class="p-3">Description</th>
                            <th class="p-3 text-right">Amount (INR)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        <tr>
                            <td class="p-3 font-medium text-slate-800" id="receipt-bill-title">Maintenance Charges</td>
                            <td class="p-3 text-right font-bold text-slate-900" id="receipt-amount-row">₹2,500.00</td>
                        </tr>
                        <tr class="bg-slate-50/50 font-bold text-slate-900">
                            <td class="p-3 uppercase">Total Amount Paid</td>
                            <td class="p-3 text-right text-base text-brand-900" id="receipt-total-amount">₹2,500.00</td>
                        </tr>
                    </tbody>
                </table>

                <!-- Stamp and Signature -->
                <div class="flex justify-between items-end pt-4 border-t border-slate-200">
                    <div class="inline-flex items-center gap-2 border-2 border-emerald-600 px-3.5 py-1.5 rounded-lg text-emerald-700 font-black uppercase text-xs tracking-wider transform -rotate-3">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                        PAID & VERIFIED
                    </div>
                    <div class="text-right text-xs text-slate-400">
                        <div class="border-t border-slate-300 w-32 ml-auto mb-1"></div>
                        <span>Authorized Signatory</span>
                        <div class="font-bold text-slate-700">Society Management</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        const csrfToken = document.getElementById('csrf_token').value;
        let currentInvoices = [];
        let activeUpiInvoiceId = null;
        let transparencyLoaded = false;
        let razorpayConfig = { configured: false, key_id: null };

        document.addEventListener('DOMContentLoaded', async () => {
            try {
                const cfgRes = await fetch(appPath('/api/razorpay_checkout.php'));
                const cfg = await cfgRes.json();
                if (cfgRes.ok && cfg.status === 'success') {
                    razorpayConfig = cfg.data || cfg;
                }
            } catch (_) {}
            updateRazorpayUiState();
            fetchMyInvoices();
        });

        function updateRazorpayUiState() {
            const badges = document.getElementById('rzp-status-badges');
            const note = document.getElementById('rzp-status-note');
            const advBtn = document.getElementById('adv-pay-btn');
            const advInput = document.getElementById('adv-amount');
            if (razorpayConfig.configured) {
                if (badges) badges.innerHTML = '<span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 text-xs font-bold rounded border border-emerald-200">Razorpay Enabled</span><span class="px-2 py-0.5 bg-indigo-50 text-indigo-700 text-xs font-bold rounded border border-indigo-200">UPI / Cards</span>';
                if (note) note.textContent = 'Instant digital receipt issued';
                if (advInput) {
                    advInput.disabled = false;
                    advInput.classList.remove('bg-slate-100', 'cursor-not-allowed');
                }
                if (advBtn) {
                    advBtn.disabled = false;
                    advBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                }
            } else {
                if (badges) badges.innerHTML = '<span class="px-2 py-0.5 bg-rose-50 text-rose-700 text-xs font-bold rounded border border-rose-200">Online Pay Disabled</span>';
                if (note) note.textContent = 'Society Admin has not configured Razorpay API keys';
                if (advInput) {
                    advInput.disabled = true;
                    advInput.classList.add('bg-slate-100', 'cursor-not-allowed');
                }
                if (advBtn) {
                    advBtn.disabled = true;
                    advBtn.title = 'Online payment disabled until Society Admin enables Razorpay';
                    advBtn.classList.add('opacity-50', 'cursor-not-allowed');
                }
            }
        }

        function switchResTab(tab) {
            document.getElementById('res-tab-bills').classList.toggle('hidden', tab !== 'bills');
            document.getElementById('res-tab-transparency').classList.toggle('hidden', tab !== 'transparency');
            document.getElementById('res-btn-bills').className = tab === 'bills'
                ? 'px-4 py-2 text-sm font-semibold rounded-lg bg-brand-900 text-white cursor-pointer'
                : 'px-4 py-2 text-sm font-semibold rounded-lg bg-white text-slate-700 border border-slate-200 hover:bg-slate-50 cursor-pointer';
            document.getElementById('res-btn-transparency').className = tab === 'transparency'
                ? 'px-4 py-2 text-sm font-semibold rounded-lg bg-brand-900 text-white cursor-pointer'
                : 'px-4 py-2 text-sm font-semibold rounded-lg bg-white text-slate-700 border border-slate-200 hover:bg-slate-50 cursor-pointer';
            if (tab === 'transparency' && !transparencyLoaded) loadTransparencyDashboard();
        }

        async function fetchMyInvoices() {
            const tbody = document.getElementById('resident-invoices');
            const pTbody = document.getElementById('resident-payments-tbody');
            try {
                const [legacyRes, v2Res] = await Promise.all([
                    fetch(appPath('/api/resident_get_invoices.php')),
                    fetch(appPath('/api/resident_payments.php'))
                ]);
                const result = await legacyRes.json();
                const v2Result = await v2Res.json();

                if (legacyRes.ok && result.status === 'success') {
                    const baseList = result.data || [];
                    const v2Data = v2Result ? (v2Result.data || v2Result) : {};
                    const v2Invoices = (v2Result && v2Result.status === 'success' && v2Data.invoices) ? v2Data.invoices : [];
                    const v2Map = new Map(v2Invoices.map(x => [Number(x.id), x]));

                    currentInvoices = baseList.map(inv => ({ ...inv, ...(v2Map.get(Number(inv.id)) || {}) }));
                    updateFinancialStats(currentInvoices);

                    if (currentInvoices.length === 0) {
                        tbody.innerHTML = `<tr><td colspan="5" class="px-6 py-12 text-center text-slate-500">You have no maintenance bills at this time.</td></tr>`;
                    } else {
                        tbody.innerHTML = currentInvoices.map(inv => {
                            const penalty = parseFloat(inv.penalty_amount || 0);
                            const baseAmt = parseFloat(inv.amount || 0);
                            const paidAmt = parseFloat(inv.paid_amount || 0);
                            const st = inv.computed_status || inv.status;
                            const hasExplicitBalance = inv.balance_amount !== undefined && inv.balance_amount !== null && inv.balance_amount !== '';
                            const balance = hasExplicitBalance ? parseFloat(inv.balance_amount) : (st === 'Paid' ? 0 : Math.max(0, baseAmt + penalty - paidAmt));
                            let statusBadge = '';
                            let actionBtn = '';

                            if (st !== 'Paid' && balance > 0) {
                                const isOverdue = st === 'Overdue';
                                const isPartial = st === 'Partially_Paid';
                                const badgeCls = isOverdue ? 'bg-red-50 text-red-700 border-red-200' : (isPartial ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-amber-50 text-amber-700 border-amber-200');
                                statusBadge = `<span class="${badgeCls} px-2.5 py-1 rounded-full text-xs font-semibold border">${escapeHtml(st.replace('_', ' '))}</span>`;
                                actionBtn = razorpayConfig.configured
                                    ? `
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <input type="number" id="pay-amt-${inv.id}" step="0.01" min="1" max="${balance.toFixed(2)}" value="${balance.toFixed(2)}" class="w-24 px-2 py-1 text-xs border border-slate-300 rounded-lg text-right font-semibold" title="Full or partial payment amount">
                                        <button type="button" onclick="submitResidentPayment(${Number(inv.id)}, this)" class="px-3 py-1.5 text-xs font-bold text-white bg-brand-900 hover:bg-brand-800 rounded-lg transition cursor-pointer">Pay</button>
                                    </div>`
                                    : `
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <button type="button" disabled title="Online payment is disabled until Society Admin enables Razorpay" class="px-3 py-1.5 text-xs font-bold text-slate-400 bg-slate-100 border border-slate-200 rounded-lg cursor-not-allowed">Pay (Disabled)</button>
                                    </div>`;
                            } else {
                                statusBadge = `<span class="bg-emerald-50 text-emerald-700 px-2.5 py-1 rounded-full text-xs font-semibold border border-emerald-200">Paid</span>`;
                                actionBtn = `<button type="button" onclick="viewReceipt(${inv.id})" class="px-3 py-1.5 text-xs font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg inline-flex items-center gap-1.5 cursor-pointer"><span>🧾</span> Receipt</button>`;
                            }

                            return `
                                <tr class="hover:bg-slate-50 transition-colors">
                                    <td class="px-6 py-4 font-medium text-slate-800">
                                        <div class="font-bold text-slate-900">${escapeHtml(inv.title)}</div>
                                        <div class="text-xs text-slate-400 mt-0.5">${escapeHtml(inv.invoice_number || ('Inv #' + inv.id))}</div>
                                    </td>
                                    <td class="px-6 py-4 text-slate-500">${escapeHtml(formatDisplayDate(inv.due_date))}</td>
                                    <td class="px-6 py-4">
                                        <div class="font-black text-slate-900 text-base">₹${(baseAmt + penalty).toFixed(2)}</div>
                                        <div class="text-xs text-slate-500">Paid: ₹${paidAmt.toFixed(2)} • Bal: <strong class="${balance > 0 ? 'text-rose-700' : 'text-emerald-700'}">₹${balance.toFixed(2)}</strong>${penalty > 0 ? ` • Penalty: ₹${penalty.toFixed(2)}` : ''}</div>
                                    </td>
                                    <td class="px-6 py-4">${statusBadge}</td>
                                    <td class="px-6 py-4 text-right">${actionBtn}</td>
                                </tr>`;
                        }).join('');
                    }
                } else {
                    tbody.innerHTML = `<tr><td colspan="5" class="px-6 py-12 text-center text-red-500">${escapeHtml(result.message || 'Error loading data.')}</td></tr>`;
                }

                if (pTbody && v2Result && v2Result.status === 'success') {
                    const v2Data = v2Result.data || v2Result;
                    const pays = v2Data.payments || [];
                    pTbody.innerHTML = pays.length ? pays.map(p => {
                        const st = p.status || 'Completed';
                        const badge = st === 'Pending'
                            ? '<span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 font-semibold">Pending Verify</span>'
                            : (st === 'Failed'
                                ? '<span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-semibold">Failed</span>'
                                : (st === 'Refunded'
                                    ? '<span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-semibold">Rejected / Refunded</span>'
                                    : '<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold">Verified</span>'));
                        const pdfLink = (st === 'Reconciled' || st === 'Completed')
                            ? `<a target="_blank" href="${appPath('/api/resident_payments.php?action=receipt_pdf&payment_id=' + p.id)}" class="px-3 py-1 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg border border-indigo-200">⬇ PDF Receipt</a>`
                            : `<span class="text-[11px] text-slate-400">${escapeHtml(p.notes || ('Ref: ' + (p.transaction_id || '')))}</span>`;
                        return `
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono text-xs font-bold text-slate-800">${escapeHtml(p.receipt_number)}</td>
                            <td class="px-5 py-3 text-xs text-slate-600">${escapeHtml(formatDisplayDate(p.payment_date))} • ${escapeHtml(p.payment_method)} ${Number(p.is_advance) ? '<span class="text-indigo-700 font-semibold">(Advance)</span>' : ''} ${badge}</td>
                            <td class="px-5 py-3 font-bold text-emerald-700">₹${parseFloat(p.amount).toFixed(2)}</td>
                            <td class="px-5 py-3 text-right">${pdfLink}</td>
                        </tr>`;
                    }).join('') : '<tr><td colspan="4" class="px-5 py-6 text-center text-slate-400">No payment receipts recorded yet.</td></tr>';
                }
            } catch (error) {
                tbody.innerHTML = `<tr><td colspan="5" class="px-6 py-12 text-center text-red-500">Error loading data.</td></tr>`;
            }
        }

        async function startRazorpayOrManual(invoiceId, amt, method, btnElement) {
            const originalLabel = btnElement ? (btnElement.dataset.originalLabel || (btnElement.innerText === 'Processing...' ? 'Pay' : btnElement.innerText) || 'Pay') : 'Pay';
            if (btnElement && !btnElement.dataset.originalLabel) btnElement.dataset.originalLabel = originalLabel;
            const resetBtn = () => {
                if (btnElement) {
                    btnElement.innerText = originalLabel;
                    btnElement.disabled = false;
                }
            };
            if (!razorpayConfig.configured || typeof Razorpay !== 'function') {
                showToast('Online payments are disabled until your Society Admin configures Razorpay.', 'warning');
                resetBtn();
                return;
            }
            if (razorpayConfig.configured && typeof Razorpay === 'function') {
                try {
                    const ordRes = await fetch(appPath('/api/razorpay_checkout.php'), {
                        method: 'POST', headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ csrf_token: csrfToken, action: 'create_order', invoice_id: invoiceId, amount: amt })
                    });
                    const ord = await ordRes.json();
                    if (!ordRes.ok || ord.status !== 'success') {
                        showToast(ord.message || 'Unable to start Razorpay checkout.', 'error');
                        resetBtn();
                        return;
                    }
                    const od = ord.data || ord;
                    const rzp = new Razorpay({
                        key: od.key_id,
                        amount: od.amount_paise,
                        currency: od.currency || 'INR',
                        name: od.society_name || 'SecureGate Society',
                        description: invoiceId ? `Maintenance Invoice #${invoiceId}` : 'Maintenance Advance Payment',
                        order_id: od.order_id,
                        prefill: {
                            name: (od.prefill && od.prefill.name) || '',
                            email: (od.prefill && od.prefill.email) || '',
                            contact: (od.prefill && od.prefill.contact) || ''
                        },
                        notes: {
                            unit_number: od.unit_number || '',
                            invoice_id: invoiceId ? String(invoiceId) : 'advance'
                        },
                        handler: async function (resp) {
                            const verRes = await fetch(appPath('/api/razorpay_checkout.php'), {
                                method: 'POST', headers: {'Content-Type': 'application/json'},
                                body: JSON.stringify({
                                    csrf_token: csrfToken, action: 'verify_payment',
                                    invoice_id: invoiceId, amount: amt,
                                    razorpay_order_id: resp.razorpay_order_id,
                                    razorpay_payment_id: resp.razorpay_payment_id,
                                    razorpay_signature: resp.razorpay_signature
                                })
                            });
                            const ver = await verRes.json();
                            showToast(ver.message || 'Payment verified!', verRes.ok ? 'success' : 'error');
                            if (verRes.ok) {
                                if (!invoiceId) {
                                    const advInput = document.getElementById('adv-amount');
                                    if (advInput) advInput.value = '';
                                }
                                resetBtn();
                                fetchMyInvoices();
                            } else {
                                resetBtn();
                            }
                        },
                        modal: {
                            ondismiss: function () {
                                resetBtn();
                            }
                        }
                    });
                    rzp.on('payment.failed', async function (resp) {
                        const err = (resp && resp.error) || {};
                        try {
                            await fetch(appPath('/api/razorpay_checkout.php'), {
                                method: 'POST', headers: {'Content-Type': 'application/json'},
                                body: JSON.stringify({
                                    csrf_token: csrfToken, action: 'record_failure',
                                    invoice_id: invoiceId, amount: amt,
                                    razorpay_order_id: (err.metadata && err.metadata.order_id) || od.order_id || '',
                                    razorpay_payment_id: (err.metadata && err.metadata.payment_id) || '',
                                    error_code: err.code || 'PAYMENT_FAILED',
                                    error_reason: err.reason || '',
                                    error_description: err.description || 'Payment failed'
                                })
                            });
                        } catch (_) {}
                        showToast(err.description || 'Payment failed. Attempt logged.', 'error');
                        resetBtn();
                        fetchMyInvoices();
                    });
                    rzp.open();
                    return;
                } catch (e) {
                    showToast('Gateway checkout failed.', 'error');
                    resetBtn();
                    return;
                }
            }
        }

        async function submitResidentPayment(invoiceId, btnElement) {
            const customInput = document.getElementById('pay-amt-' + invoiceId);
            const amt = customInput ? parseFloat(customInput.value) : 0;
            if (!amt || amt <= 0) return showToast('Enter a valid payment amount.', 'error');
            if (btnElement) {
                if (!btnElement.dataset.originalLabel) btnElement.dataset.originalLabel = btnElement.innerText || 'Pay';
                btnElement.innerText = 'Processing...';
                btnElement.disabled = true;
            }
            await startRazorpayOrManual(invoiceId, amt, 'Gateway', btnElement);
        }

        async function submitAdvancePayment() {
            const advInput = document.getElementById('adv-amount');
            const advBtn = document.getElementById('adv-pay-btn');
            const amt = advInput ? parseFloat(advInput.value) : 0;
            if (!amt || amt <= 0) return showToast('Enter a positive advance amount.', 'error');
            if (advBtn) {
                if (!advBtn.dataset.originalLabel) advBtn.dataset.originalLabel = advBtn.innerText || 'Pay Advance';
                advBtn.innerText = 'Processing...';
                advBtn.disabled = true;
            }
            await startRazorpayOrManual(null, amt, 'Gateway', advBtn);
        }

        async function loadTransparencyDashboard() {
            try {
                const res = await fetch(appPath('/api/resident_payments.php?action=transparency'));
                const r = await res.json();
                if (!res.ok || r.status !== 'success') return;
                transparencyLoaded = true;
                const d = r.data || r;
                const s = d.summary || {};
                document.getElementById('transparency-kpis').innerHTML = `
                    <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Maintenance Collected</span><div class="text-xl font-black text-emerald-700 mt-1">₹${parseFloat(s.maintenance_collected || 0).toFixed(0)}</div></div>
                    <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Other Society Income</span><div class="text-xl font-black text-indigo-700 mt-1">₹${parseFloat(s.other_income || 0).toFixed(0)}</div></div>
                    <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Total Expenses</span><div class="text-xl font-black text-rose-700 mt-1">₹${parseFloat(s.total_expenses || 0).toFixed(0)}</div></div>
                    <div class="bg-white p-4 rounded-xl border border-slate-200"><span class="text-xs font-bold text-slate-400 uppercase">Society Pending Dues</span><div class="text-xl font-black text-amber-700 mt-1">₹${parseFloat(s.total_outstanding || 0).toFixed(0)}</div></div>`;

                const cats = d.expense_categories || [];
                const maxCat = Math.max(1, ...cats.map(c => parseFloat(c.total) || 0));
                document.getElementById('transparency-expenses').innerHTML = cats.length ? cats.map(c => `
                    <div><div class="flex justify-between font-medium"><span>${escapeHtml(c.category)}</span><span>₹${parseFloat(c.total).toFixed(0)}</span></div><div class="w-full h-2 bg-slate-100 rounded-full mt-1"><div class="h-full bg-rose-500 rounded-full" style="width:${Math.round((parseFloat(c.total)/maxCat)*100)}%"></div></div></div>`).join('') : '<p class="text-slate-400">No expenses logged yet.</p>';

                const buds = d.approved_budgets || [];
                document.getElementById('transparency-budgets').innerHTML = buds.length ? buds.map(b => {
                    const lim = parseFloat(b.annual_limit) || 1;
                    const util = parseFloat(b.utilized) || 0;
                    const pct = Math.min(100, Math.round((util / lim) * 100));
                    return `<div><div class="flex justify-between font-medium"><span>${escapeHtml(b.category)}</span><span>₹${util.toFixed(0)} / ₹${lim.toFixed(0)} (${pct}%)</span></div><div class="w-full h-2 bg-slate-100 rounded-full mt-1"><div class="h-full bg-brand-900 rounded-full" style="width:${pct}%"></div></div></div>`;
                }).join('') : '<p class="text-slate-400">No budgets published.</p>';

                const maj = d.major_expenditures || [];
                document.getElementById('transparency-major').innerHTML = maj.length ? maj.map(m => `
                    <div class="px-5 py-3 flex justify-between items-center"><div><div class="font-semibold text-slate-800">${escapeHtml(m.title)}</div><div class="text-xs text-slate-400">${escapeHtml(m.category)} • ${escapeHtml(formatDisplayDate(m.expense_date))}</div></div><span class="font-bold text-rose-700">₹${parseFloat(m.amount).toFixed(2)}</span></div>`).join('') : '<p class="p-5 text-slate-400">No expenditures recorded.</p>';
            } catch (e) {}
        }

        function updateFinancialStats(invoices) {
            let pendingAmount = 0;
            let pendingCount = 0;
            let paidAmount = 0;
            let paidCount = 0;

            invoices.forEach(inv => {
                const amt = parseFloat(inv.amount) || 0;
                if (inv.status === 'Paid') {
                    paidAmount += amt;
                    paidCount++;
                } else {
                    pendingAmount += amt;
                    pendingCount++;
                }
            });

            document.getElementById('stat-pending-amount').innerText = `₹${pendingAmount.toFixed(2)}`;
            document.getElementById('stat-pending-count').innerText = `${pendingCount} unpaid bill(s)`;
            document.getElementById('stat-paid-amount').innerText = `₹${paidAmount.toFixed(2)}`;
            document.getElementById('stat-paid-count').innerText = `${paidCount} bill(s) completed`;
        }

        function openUpiModal(invoiceId) {
            const inv = currentInvoices.find(i => Number(i.id) === Number(invoiceId));
            if (!inv) return;
            activeUpiInvoiceId = inv.id;

            const amt = parseFloat(inv.amount).toFixed(2);
            document.getElementById('upi-modal-title').innerText = `${inv.title} (Bill #${inv.id})`;
            document.getElementById('upi-modal-amount').innerText = `₹${amt}`;

            // Generate UPI Intent URL
            const upiUrl = `upi://pay?pa=societyhub@upi&pn=${encodeURIComponent(inv.society_name || 'SocietyHub')}&am=${amt}&cu=INR&tn=${encodeURIComponent('Inv ' + inv.id)}`;
            const qrApi = `https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=${encodeURIComponent(upiUrl)}`;
            document.getElementById('upi-qr-image').src = qrApi;

            document.getElementById('upi-modal').classList.remove('hidden');
        }

        function closeUpiModal() {
            document.getElementById('upi-modal').classList.add('hidden');
            activeUpiInvoiceId = null;
        }

        async function confirmUpiPayment() {
            if (!activeUpiInvoiceId) return;
            const btn = document.getElementById('btn-upi-confirm');
            btn.innerText = 'Verifying Payment...';
            btn.disabled = true;

            await processPayment(activeUpiInvoiceId, btn);
            closeUpiModal();
            btn.innerText = '✓ I Have Completed Payment';
            btn.disabled = false;
        }

        function viewReceipt(invoiceId) {
            const inv = currentInvoices.find(i => Number(i.id) === Number(invoiceId));
            if (!inv) return;

            const amtFormatted = `₹${parseFloat(inv.amount).toFixed(2)}`;
            document.getElementById('receipt-society-name').innerText = inv.society_name || 'Sunshine Residency';
            document.getElementById('receipt-society-address').innerText = inv.society_address || 'Pune, Maharashtra';
            document.getElementById('receipt-number').innerText = `REC-${new Date().getFullYear()}-${String(inv.id).padStart(4, '0')}`;
            document.getElementById('receipt-date').innerText = `Date: ${new Date().toLocaleDateString('en-GB')}`;
            document.getElementById('receipt-resident-name').innerText = inv.resident_name || 'Resident';
            document.getElementById('receipt-unit').innerText = `Unit ${inv.unit_number || '101'}`;
            document.getElementById('receipt-txnid').innerText = `TXN-UPI-${inv.id}-${Date.now().toString().slice(-6)}`;
            document.getElementById('receipt-bill-title').innerText = inv.title;
            document.getElementById('receipt-amount-row').innerText = amtFormatted;
            document.getElementById('receipt-total-amount').innerText = amtFormatted;

            document.getElementById('receipt-modal').classList.remove('hidden');
        }

        function closeReceiptModal() {
            document.getElementById('receipt-modal').classList.add('hidden');
        }

        async function processPayment(invoiceId, btnElement) {
            if (btnElement) {
                btnElement.innerText = 'Processing...';
                btnElement.disabled = true;
                btnElement.classList.add('opacity-50');
            }

            try {
                const response = await fetch(appPath('/api/resident_pay_invoice.php'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ invoice_id: invoiceId, csrf_token: csrfToken })
                });

                const result = await response.json();

                if (response.ok) {
                    showToast(result.message || 'Payment successful! Receipt generated.', 'success');
                    fetchMyInvoices();
                } else {
                    showToast(result.message || 'Payment failed.', 'error');
                    if (btnElement) {
                        btnElement.innerText = 'Pay Now';
                        btnElement.disabled = false;
                        btnElement.classList.remove('opacity-50');
                    }
                }
            } catch (error) {
                showToast('Payment error.', 'error');
                if (btnElement) {
                    btnElement.innerText = 'Pay Now';
                    btnElement.disabled = false;
                    btnElement.classList.remove('opacity-50');
                }
            }
        }
    </script>
</body>
</html>