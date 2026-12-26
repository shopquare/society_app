<?php
// modules/auth/terms.php
require_once __DIR__ . '/../../includes/policy_layout.php';
renderPolicyPageStart('Terms of Use', '/terms');
?>
<article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6 text-sm leading-relaxed text-slate-700">
    <div class="border-b border-slate-100 pb-4">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 font-serif">Terms of Use</h1>
        <p class="text-xs text-slate-500 mt-1">Effective Date: December 26, 2026 &bull; Platform: SecureGate by Nexaquare (<a href="https://society.nexaquare.com" class="text-brand-900 underline">https://society.nexaquare.com</a>)</p>
    </div>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">1. Acceptance of Terms</h2>
        <p>By accessing or using the SecureGate web portal or Android application ("Platform"), operated by Nexaquare ("we", "our", "us"), you agree to be bound by these Terms of Use, our Privacy Policy, and our Acceptable Use Policy. If you use SecureGate on behalf of a Residential Welfare Association (RWA) or Housing Society, you confirm that you have authority to bind that society.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">2. Accounts &amp; Role Responsibilities</h2>
        <ul class="list-disc pl-5 space-y-1.5">
            <li><strong>Residents (Owners &amp; Tenants):</strong> Must provide accurate flat/unit details and valid verification documents (such as lease agreements or identity proofs where required by society rules). You are responsible for safeguarding your login credentials and 48-hour guest pass PINs.</li>
            <li><strong>Security Guards:</strong> Must use gate terminals strictly for authorized society security operations, visitor verification, parcel logging, and emergency response.</li>
            <li><strong>Society Administrators &amp; Committee Members:</strong> Act as the Data Fiduciary / society controller for their society's resident records, approvals, billing invoices, notices, and Razorpay merchant credentials.</li>
        </ul>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">3. Payments, Maintenance Dues &amp; SaaS Billing</h2>
        <p>Online maintenance and advance payments made by residents are processed directly through the society's configured payment gateway (Razorpay / UPI) or verified manual transfers. Nexaquare provides the software infrastructure and does not hold society maintenance funds in escrow. Platform SaaS subscriptions and sponsored advertisement packages are billed separately to societies or advertisers as applicable.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">4. Emergency SOS &amp; Gate Alerts Disclaimer</h2>
        <p>Emergency SOS and gate arrival alerts rely on internet connectivity, device permissions, and Firebase Cloud Messaging (FCM) / Web Push delivery. SecureGate is a community coordination tool and does <strong>not</strong> replace government emergency services (Police 100/112, Fire 101, Ambulance 102/108). Always contact official emergency responders in life-threatening situations.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">5. Intellectual Property &amp; Restrictions</h2>
        <p>All software, UI components, branding, and workflows of SecureGate remain the intellectual property of Nexaquare. Users may not reverse-engineer, scrape, bypass tenant isolation, or resell access to the Platform without written permission.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">6. Suspension, Termination &amp; Governing Law</h2>
        <p>We may suspend or terminate accounts that violate these Terms, compromise society security, or engage in fraud. These Terms are governed by the laws of India, including the Information Technology Act, 2000 and the Digital Personal Data Protection (DPDP) Act, 2023.</p>
    </section>
</article>
<?php
renderPolicyPageEnd();
