<?php
// modules/auth/data_retention.php
require_once __DIR__ . '/../../includes/policy_layout.php';
renderPolicyPageStart('Data Retention Policy', '/data-retention');
?>
<article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6 text-sm leading-relaxed text-slate-700">
    <div class="border-b border-slate-100 pb-4">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 font-serif">Data Retention Policy</h1>
        <p class="text-xs text-slate-500 mt-1">Effective Date: December 26, 2026 &bull; Aligned with India's Digital Personal Data Protection (DPDP) Act, 2023</p>
    </div>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">1. Retention Principles</h2>
        <p>Nexaquare and participating housing societies retain personal data only for as long as necessary to fulfill society security, community governance, and statutory accounting obligations under Indian law. Once the retention purpose is fulfilled or a valid erasure request is approved, data is deleted or anonymized.</p>
    </section>

    <section class="space-y-3">
        <h2 class="text-lg font-bold text-slate-900 font-serif">2. Category-Wise Retention Schedule</h2>
        <div class="overflow-x-auto border border-slate-200 rounded-xl">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-700">
                    <tr>
                        <th class="px-4 py-3 font-bold">Data Category</th>
                        <th class="px-4 py-3 font-bold">Purpose</th>
                        <th class="px-4 py-3 font-bold">Retention Period</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">Visitor Logs &amp; Entry Photos</td>
                        <td class="px-4 py-3">Gate security, incident investigation &amp; audit trail</td>
                        <td class="px-4 py-3">Up to 12 months (or as configured by the Society)</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">Guest Passes &amp; Delivery Pre-Approvals</td>
                        <td class="px-4 py-3">One-time / 48-hour gate access verification</td>
                        <td class="px-4 py-3">Active for 48h / until entry; historical log kept up to 12 months</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">Tenant KYC &amp; Lease Documents</td>
                        <td class="px-4 py-3">Residency verification &amp; society compliance</td>
                        <td class="px-4 py-3">Duration of active tenancy + up to 6 months post move-out</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">Invoices, Receipts &amp; Payment Ledgers</td>
                        <td class="px-4 py-3">RWA financial audit, GST &amp; statutory compliance</td>
                        <td class="px-4 py-3">8 years from the end of the financial year (statutory requirement)</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">Security Incidents &amp; Audit Logs</td>
                        <td class="px-4 py-3">Fraud prevention &amp; immutable security accountability</td>
                        <td class="px-4 py-3">Up to 3 years</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900">Push Tokens (FCM / Web Push)</td>
                        <td class="px-4 py-3">Delivering real-time gate &amp; notice alerts</td>
                        <td class="px-4 py-3">Cleared on logout, token expiry, or account deactivation</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">3. Erasure &amp; Account Offboarding</h2>
        <p>When a resident moves out or requests account deletion, their Society Administrator can deactivate occupancy and remove active access immediately. Where statutory retention applies (such as historical payment receipts), financial ledger entries are retained strictly for audit compliance without active portal access. To submit a data deletion request, visit our <a href="<?php echo htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8'); ?>/grievance" class="text-brand-900 font-semibold underline">Contact &amp; Grievance</a> page.</p>
    </section>
</article>
<?php
renderPolicyPageEnd();
