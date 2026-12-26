<?php
// modules/auth/refund_policy.php
require_once __DIR__ . '/../../includes/policy_layout.php';
renderPolicyPageStart('Refund & Cancellation Policy', '/refund-policy');
?>
<article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6 text-sm leading-relaxed text-slate-700">
    <div class="border-b border-slate-100 pb-4">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 font-serif">Refund &amp; Cancellation Policy</h1>
        <p class="text-xs text-slate-500 mt-1">Effective Date: December 26, 2026 &bull; Covers Society Maintenance Payments, SaaS Plans &amp; Paid Ads</p>
    </div>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">1. Society Maintenance, Utility &amp; Advance Payments</h2>
        <p>Maintenance bills, facility booking fees, and advance deposits paid by residents go <strong>directly to your Housing Society's linked Razorpay / bank account</strong>. Nexaquare does not receive or retain these society funds.</p>
        <ul class="list-disc pl-5 space-y-1.5">
            <li><strong>Duplicate or Excess Payments:</strong> If a transaction was debited twice due to a network or gateway timeout, the society administrator can reconcile and adjust it against future dues or initiate a refund through the society's Razorpay dashboard.</li>
            <li><strong>Failed Transactions:</strong> If money is debited from your bank/UPI account for a failed payment without a generated receipt, Razorpay/your bank automatically reverses the amount within <strong>5–7 business days</strong>.</li>
            <li><strong>Disputes:</strong> Please share your Receipt / Payment Reference ID with your Society Treasurer or Admin first for fastest resolution.</li>
        </ul>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">2. Society SaaS Subscriptions (Paid Plans)</h2>
        <ul class="list-disc pl-5 space-y-1.5">
            <li><strong>Cancellation:</strong> A society administrator may cancel or downgrade a paid subscription before the next renewal cycle. Access to paid features continues until the end of the active billing period.</li>
            <li><strong>Refund Eligibility:</strong> Subscription fees for active or partially used billing periods are generally non-refundable, except in cases of verified duplicate billing or technical billing errors reported within <strong>7 days</strong> of payment.</li>
        </ul>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">3. Sponsored Company Advertisements</h2>
        <p>Approved advertisement campaigns that have already started serving impressions are non-refundable. If a submitted ad campaign is rejected during moderation prior to going live, any pre-paid campaign fee is eligible for a full refund within 5–7 business days.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">4. How to Request Support</h2>
        <p>For billing errors or SaaS refund inquiries, email <a href="mailto:developer@nexaquare.com" class="text-brand-900 font-semibold underline">developer@nexaquare.com</a> with your society name, payment reference ID, and date of transaction.</p>
    </section>
</article>
<?php
renderPolicyPageEnd();
