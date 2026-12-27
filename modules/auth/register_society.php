<?php
// modules/auth/register_society.php
require_once __DIR__ . '/../../config/db.php';
$csrfToken = generateCsrfToken();
$base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="app-base" content="<?php echo $base; ?>">
    <title>Register New Society - SecureGate SaaS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
    <script src="<?php echo $base; ?>/assets/js/app.js"></script>
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex items-center justify-center p-4 sm:p-6 antialiased">
    <main id="main-content" class="max-w-2xl w-full bg-white rounded-2xl shadow-lg border border-slate-200 overflow-hidden">
        <div class="bg-brand-900 px-6 py-6 sm:px-8 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="text-xl sm:text-2xl font-bold font-serif tracking-wide">Onboard Your Housing Society</h1>
                <p class="text-xs sm:text-sm text-brand-100 mt-1">Launch an isolated SecureGate workspace for your housing society.</p>
            </div>
            <a href="<?php echo $base; ?>/login" class="self-start sm:self-auto px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-semibold text-white transition shrink-0">← Back to Login</a>
        </div>

        <div class="p-6 sm:p-8 space-y-5">
            <form onsubmit="event.preventDefault(); submitSocietySignup();" class="space-y-4 text-sm">
                <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="rs-name" class="block font-medium text-slate-700 mb-1">Society Name *</label>
                        <input type="text" id="rs-name" required placeholder="Greenfield Heights CHS" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                    <div>
                        <label for="rs-code" class="block font-medium text-slate-700 mb-1">Unique Society Code *</label>
                        <input type="text" id="rs-code" required placeholder="GRN2026" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg uppercase tracking-wider focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="rs-city" class="block font-medium text-slate-700 mb-1">City *</label>
                        <input type="text" id="rs-city" value="Pune" required placeholder="City" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                    <div>
                        <label for="rs-state" class="block font-medium text-slate-700 mb-1">State *</label>
                        <input type="text" id="rs-state" value="Maharashtra" required placeholder="State" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                    <div>
                        <label for="rs-zip" class="block font-medium text-slate-700 mb-1">PIN Code *</label>
                        <input type="text" id="rs-zip" value="411001" required placeholder="PIN Code" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                </div>
                <div>
                    <label for="rs-plan" class="block font-medium text-slate-700 mb-1">Select Subscription Tier *</label>
                    <select id="rs-plan" onchange="updatePaidPlanOptions()" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900"></select>
                </div>
                <div id="rs-paid-options" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 p-3.5 rounded-xl border border-slate-200 items-center">
                    <div>
                        <label for="rs-cycle" class="block font-medium text-slate-700 mb-1">Billing Cycle</label>
                        <select id="rs-cycle" onchange="updatePaidPlanOptions()" class="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white">
                            <option value="Monthly">Monthly</option>
                            <option value="Annual">Annual</option>
                        </select>
                    </div>
                    <div id="rs-rzp-note" class="text-xs text-slate-600 font-medium">
                        Instant activation via Razorpay (UPI / Card / NetBanking).
                    </div>
                </div>

                <hr class="border-slate-200 my-2">
                <h2 class="text-base font-bold text-slate-900 font-serif">Primary Society Administrator Account</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="rs-fname" class="block font-medium text-slate-700 mb-1">First Name *</label>
                        <input type="text" id="rs-fname" required placeholder="First Name" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                    <div>
                        <label for="rs-lname" class="block font-medium text-slate-700 mb-1">Last Name *</label>
                        <input type="text" id="rs-lname" required placeholder="Last Name" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                    <div>
                        <label for="rs-email" class="block font-medium text-slate-700 mb-1">Official Email *</label>
                        <input type="email" id="rs-email" required placeholder="admin@yoursociety.com" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                    <div>
                        <label for="rs-phone" class="block font-medium text-slate-700 mb-1">Mobile Number *</label>
                        <input type="tel" id="rs-phone" required placeholder="10-Digit Mobile Number" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                    </div>
                </div>
                <div>
                    <label for="rs-pass" class="block font-medium text-slate-700 mb-1">Admin Password * (min 6 chars)</label>
                    <input type="password" id="rs-pass" required minlength="6" placeholder="••••••••" class="w-full px-3.5 py-2.5 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-900/20 focus:border-brand-900">
                </div>
                <button type="submit" id="rs-btn" class="w-full py-3 bg-brand-900 hover:bg-brand-800 text-white font-bold rounded-xl shadow-sm transition cursor-pointer">Launch Society Workspace →</button>
            </form>
            <div id="rs-msg" role="status" class="hidden p-4 rounded-xl text-sm font-medium border"></div>
        </div>
    </main>

    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        let signupPlans = [];
        let platformRzpConfigured = false;

        function updatePaidPlanOptions() {
            const planId = Number(document.getElementById('rs-plan').value);
            const plan = signupPlans.find(p => Number(p.id) === planId);
            const box = document.getElementById('rs-paid-options');
            const btn = document.getElementById('rs-btn');
            const note = document.getElementById('rs-rzp-note');
            const cycle = document.getElementById('rs-cycle').value;

            if (!plan || parseFloat(plan.monthly_price) <= 0) {
                box.classList.add('hidden');
                btn.disabled = false;
                btn.innerText = 'Launch Free Workspace →';
                return;
            }
            box.classList.remove('hidden');
            const price = cycle === 'Annual' ? parseFloat(plan.annual_price) : parseFloat(plan.monthly_price);
            if (platformRzpConfigured) {
                note.textContent = 'Instant activation via Razorpay (UPI / Card / NetBanking).';
                note.className = 'text-xs text-emerald-700 font-medium';
                btn.disabled = false;
                btn.innerText = `Pay ₹${price.toFixed(0)} & Launch Workspace →`;
            } else {
                const freePlan = (signupPlans || []).find(p => parseFloat(p.monthly_price) <= 0);
                const freePlanLabel = freePlan ? freePlan.plan_name : 'the Free plan';
                note.textContent = `Razorpay keys not configured in server .env. Select ${freePlanLabel} or configure RAZORPAY_KEY_ID.`;
                note.className = 'text-xs text-rose-700 font-medium';
                btn.disabled = true;
                btn.innerText = 'Razorpay Payment Required for Paid Plans';
            }
        }

        document.addEventListener('DOMContentLoaded', async () => {
            try {
                const res = await fetch(appPath('/api/register_society.php'));
                const r = await res.json();
                if (res.ok && r.status === 'success') {
                    const d = r.data || r;
                    const plans = d.plans || r.plans || [];
                    signupPlans = plans;
                    platformRzpConfigured = Boolean(d.razorpay_configured);
                    document.getElementById('rs-plan').innerHTML = plans.map(p => {
                        const fl = Number(p.max_flats);
                        const gt = Number(p.max_gates);
                        return `<option value="${p.id}">${escapeHtml(p.plan_name)} — ₹${parseFloat(p.monthly_price).toFixed(0)}/mo (Up to ${fl} ${fl === 1 ? 'flat' : 'flats'}, ${gt} ${gt === 1 ? 'gate' : 'gates'})</option>`;
                    }).join('');
                    updatePaidPlanOptions();
                }
            } catch (_) {
                showToast('Unable to load subscription tiers.', 'error');
            }
        });

        async function completeSignupRequest(payload) {
            const box = document.getElementById('rs-msg');
            const res = await fetch(appPath('/api/register_society.php'), {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload)
            });
            const r = await res.json();
            box.classList.remove('hidden', 'bg-emerald-50', 'text-emerald-800', 'border-emerald-200', 'bg-rose-50', 'text-rose-800', 'border-rose-200');
            if (res.ok) {
                const successMsg = r.message || 'Account created! Please sign in.';
                box.classList.add('bg-emerald-50', 'text-emerald-800', 'border-emerald-200');
                box.innerText = `${successMsg} Redirecting to login...`;
                setTimeout(() => {
                    window.location.href = appPath(`/login?registered=1&msg=${encodeURIComponent(successMsg)}`);
                }, 1200);
            } else {
                box.classList.add('bg-rose-50', 'text-rose-800', 'border-rose-200');
                box.innerText = r.message || 'Registration failed.';
            }
            return res.ok;
        }

        async function submitSocietySignup() {
            const btn = document.getElementById('rs-btn');
            const origText = btn.innerText;
            btn.disabled = true; btn.innerText = 'Processing...';
            const basePayload = {
                csrf_token: document.getElementById('csrf_token').value,
                society_name: document.getElementById('rs-name').value.trim(),
                society_code: document.getElementById('rs-code').value.trim(),
                city: document.getElementById('rs-city').value.trim(),
                state: document.getElementById('rs-state').value.trim(),
                zip_code: document.getElementById('rs-zip').value.trim(),
                plan_id: document.getElementById('rs-plan').value,
                billing_cycle: document.getElementById('rs-cycle').value,
                payment_mode: 'razorpay',
                first_name: document.getElementById('rs-fname').value.trim(),
                last_name: document.getElementById('rs-lname').value.trim(),
                email: document.getElementById('rs-email').value.trim(),
                phone_number: document.getElementById('rs-phone').value.trim(),
                password: document.getElementById('rs-pass').value
            };

            try {
                const plan = signupPlans.find(p => Number(p.id) === Number(basePayload.plan_id));
                const isPaidPlan = plan && parseFloat(plan.monthly_price) > 0;
                if (isPaidPlan) {
                    if (!platformRzpConfigured || typeof Razorpay !== 'function') {
                        showToast('Razorpay payment is required for paid plans.', 'error');
                        return;
                    }
                    const ordRes = await fetch(appPath('/api/register_society.php'), {
                        method: 'POST', headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ ...basePayload, action: 'create_signup_order' })
                    });
                    const ord = await ordRes.json();
                    if (!ordRes.ok || ord.status !== 'success') {
                        showToast(ord.message || 'Unable to start Razorpay checkout.', 'error');
                        return;
                    }
                    const od = ord.data || ord;
                    const rzp = new Razorpay({
                        key: od.key_id,
                        amount: od.amount_paise,
                        currency: od.currency || 'INR',
                        name: 'SecureGate SaaS',
                        description: `${plan.plan_name} (${basePayload.billing_cycle})`,
                        order_id: od.order_id,
                        prefill: { name: `${basePayload.first_name} ${basePayload.last_name}`, email: basePayload.email, contact: basePayload.phone_number },
                        handler: async function (resp) {
                            await completeSignupRequest({
                                ...basePayload,
                                action: 'complete_signup',
                                razorpay_order_id: resp.razorpay_order_id,
                                razorpay_payment_id: resp.razorpay_payment_id,
                                razorpay_signature: resp.razorpay_signature
                            });
                            btn.disabled = false; btn.innerText = origText;
                        },
                        modal: {
                            ondismiss: function () {
                                btn.disabled = false; btn.innerText = origText;
                            }
                        }
                    });
                    rzp.open();
                    return;
                }

                await completeSignupRequest({ ...basePayload, action: 'complete_signup' });
            } catch (_) {
                showToast('Network error submitting workspace registration.', 'error');
            } finally {
                btn.disabled = false; btn.innerText = origText;
            }
        }
    </script>
</body>
</html>
