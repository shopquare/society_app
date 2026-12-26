<?php
// modules/auth/grievance.php
require_once __DIR__ . '/../../includes/policy_layout.php';
renderPolicyPageStart('Contact & Grievance Redressal', '/grievance');
?>
<article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6 text-sm leading-relaxed text-slate-700">
    <div class="border-b border-slate-100 pb-4">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 font-serif">Contact &amp; Grievance Redressal</h1>
        <p class="text-xs text-slate-500 mt-1">Platform Support, Privacy Requests (DPDP Act 2023) &amp; IT Rules 2021 Grievance Officer</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="p-5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
            <h2 class="text-base font-bold text-slate-900 font-serif">Platform &amp; Technical Support</h2>
            <p class="text-xs text-slate-600">For society onboarding, billing queries, bug reports, or Android app assistance:</p>
            <div class="text-xs space-y-1 pt-1">
                <div><strong>Operator:</strong> Nexaquare (SecureGate Platform)</div>
                <div><strong>Email:</strong> <a href="mailto:developer@nexaquare.com" class="text-brand-900 font-semibold underline">developer@nexaquare.com</a></div>
                <div><strong>Portal:</strong> <a href="https://society.nexaquare.com" class="text-brand-900 underline">https://society.nexaquare.com</a></div>
            </div>
        </div>

        <div class="p-5 rounded-xl bg-brand-50/50 border border-brand-200 space-y-2">
            <h2 class="text-base font-bold text-slate-900 font-serif">Grievance &amp; Data Protection Officer</h2>
            <p class="text-xs text-slate-600">For privacy rights, account/data deletion, content takedowns, or regulatory complaints:</p>
            <div class="text-xs space-y-1 pt-1">
                <div><strong>Designation:</strong> Grievance Officer, Nexaquare</div>
                <div><strong>Email:</strong> <a href="mailto:developer@nexaquare.com?subject=Grievance%20%2F%20DPDP%20Request" class="text-brand-900 font-semibold underline">developer@nexaquare.com</a></div>
                <div><strong>Response SLA:</strong> Acknowledgment within 24 hours &bull; Resolution within 15 days</div>
            </div>
        </div>
    </div>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">Escalation Process</h2>
        <ol class="list-decimal pl-5 space-y-1.5">
            <li><strong>Level 1 — Your Housing Society Committee:</strong> For unit approvals, maintenance invoice corrections, society rules, or neighbor disputes, please raise a Helpdesk ticket or contact your Society Admin directly.</li>
            <li><strong>Level 2 — Nexaquare Grievance Officer:</strong> If your issue involves personal data access/correction/erasure, platform abuse, security vulnerabilities, or unresolved SaaS billing, write to <a href="mailto:developer@nexaquare.com" class="text-brand-900 font-semibold underline">developer@nexaquare.com</a> with your registered email, society name, and details.</li>
        </ol>
    </section>
</article>
<?php
renderPolicyPageEnd();
