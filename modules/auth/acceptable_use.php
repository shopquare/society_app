<?php
// modules/auth/acceptable_use.php
require_once __DIR__ . '/../../includes/policy_layout.php';
renderPolicyPageStart('Acceptable Use Policy', '/acceptable-use');
?>
<article class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-10 space-y-6 text-sm leading-relaxed text-slate-700">
    <div class="border-b border-slate-100 pb-4">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 font-serif">Acceptable Use Policy</h1>
        <p class="text-xs text-slate-500 mt-1">Effective Date: December 26, 2026 &bull; Applies to all Residents, Guards, Admins &amp; Advertisers</p>
    </div>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">1. Purpose</h2>
        <p>SecureGate powers daily gate security, neighbor discussions, marketplace listings, and society governance. This Acceptable Use Policy ensures a safe, respectful, and lawful environment for every housing society on the Platform.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">2. Prohibited Activities</h2>
        <ul class="list-disc pl-5 space-y-1.5">
            <li><strong>False Gate &amp; Emergency Actions:</strong> Triggering false Emergency SOS alarms, fabricating visitor entries, sharing guest PINs for unauthorized commercial access, or tampering with guard shift logs.</li>
            <li><strong>Harassment &amp; Abusive Content:</strong> Posting defamatory, hateful, threatening, obscene, or harassing content in Community Discussions, Comments, Suggestions, or Marketplace listings.</li>
            <li><strong>Prohibited Marketplace &amp; Ad Content:</strong> Listing illegal items, counterfeit goods, weapons, controlled substances, misleading financial schemes, or unverified third-party promotions outside authorized sponsorship channels.</li>
            <li><strong>Privacy &amp; Data Misuse:</strong> Harvesting resident phone numbers, unit details, or visitor photos from the directory or gate logs for unsolicited marketing, spamming, or external sharing.</li>
            <li><strong>Security &amp; Technical Abuse:</strong> Attempting SQL injection, XSS, CSRF bypass, automated scraping, brute-force logins, or accessing data belonging to another housing society.</li>
        </ul>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">3. Moderation &amp; Reporting</h2>
        <p>Residents can report inappropriate discussions or marketplace listings directly inside the app using the <strong>Report</strong> action. Society Committee Moderators and Nexaquare Platform Admins reserve the right to hide, lock, or remove violating content and suspend offending accounts.</p>
    </section>

    <section class="space-y-2">
        <h2 class="text-lg font-bold text-slate-900 font-serif">4. Enforcement</h2>
        <p>Violations may result in content removal, temporary account suspension, permanent ban from community features, or escalation to the Society Managing Committee and relevant law enforcement authorities where required by law.</p>
    </section>
</article>
<?php
renderPolicyPageEnd();
