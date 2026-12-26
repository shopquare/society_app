<?php
// includes/policy_layout.php
// Shared public header, legal cross-navigation, and footer for SecureGate policy pages

function renderPolicyPageStart(string $pageTitle, string $activePath): void {
    require_once __DIR__ . '/../config/env.php';
    require_once __DIR__ . '/auth_middleware.php';
    $base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
    $safeTitle = htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8');
    $links = [
        '/privacy' => 'Privacy Policy',
        '/terms' => 'Terms of Use',
        '/acceptable-use' => 'Acceptable Use',
        '/refund-policy' => 'Refund Policy',
        '/data-retention' => 'Data Retention',
        '/grievance' => 'Contact & Grievance',
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/svg+xml" href="<?php echo $base; ?>/favicon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo $safeTitle; ?> - SecureGate</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="<?php echo $base; ?>/assets/js/tailwind-config.js"></script>
    <link rel="stylesheet" href="<?php echo $base; ?>/assets/css/style.css">
</head>
<body class="bg-slate-50 text-slate-800 font-sans min-h-screen flex flex-col">
    <header class="bg-brand-900 text-white py-5 px-4 shadow-sm" style="padding-top: max(1.25rem, env(safe-area-inset-top, 0px));">
        <div class="max-w-4xl mx-auto flex items-center justify-between gap-3">
            <a href="<?php echo $base; ?>/login" class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 bg-white/10 rounded-lg flex items-center justify-center border border-white/20 shrink-0">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                </div>
                <div class="min-w-0">
                    <div class="font-bold text-lg font-serif leading-tight truncate">SecureGate</div>
                    <div class="text-[11px] text-slate-300 truncate">Society Security &amp; Community Platform</div>
                </div>
            </a>
            <div class="flex items-center gap-2 shrink-0">
                <a href="<?php echo $base; ?>/download" class="hidden sm:inline-block text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 transition">Get App</a>
                <a href="<?php echo $base; ?>/login" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 transition">Sign In</a>
            </div>
        </div>
    </header>

    <nav aria-label="Legal &amp; Policy Navigation" class="bg-white border-b border-slate-200 px-4">
        <div class="max-w-4xl mx-auto flex flex-wrap gap-1.5 py-2.5 text-xs">
            <?php foreach ($links as $href => $label):
                $isActive = ($activePath === $href);
            ?>
                <a href="<?php echo $base . $href; ?>"
                   <?php echo $isActive ? 'aria-current="page"' : ''; ?>
                   class="px-3 py-1.5 rounded-lg font-semibold transition <?php echo $isActive ? 'bg-brand-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'; ?>">
                    <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>

    <main class="flex-grow max-w-4xl mx-auto w-full px-4 sm:px-6 py-8">
    <?php
}

function renderPolicyPageEnd(): void {
    $base = htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8');
    ?>
    </main>

    <footer class="bg-slate-900 text-slate-400 py-6 text-center text-xs mt-auto border-t border-slate-800 px-4">
        <div class="max-w-4xl mx-auto space-y-2">
            <p>&copy; <?php echo date('Y'); ?> SecureGate &bull; Nexaquare. All rights reserved.</p>
            <div class="flex flex-wrap justify-center gap-x-3 gap-y-1.5">
                <a href="<?php echo $base; ?>/privacy" class="hover:text-white transition">Privacy Policy</a>
                <span class="text-slate-600">&bull;</span>
                <a href="<?php echo $base; ?>/terms" class="hover:text-white transition">Terms of Use</a>
                <span class="text-slate-600">&bull;</span>
                <a href="<?php echo $base; ?>/acceptable-use" class="hover:text-white transition">Acceptable Use</a>
                <span class="text-slate-600">&bull;</span>
                <a href="<?php echo $base; ?>/refund-policy" class="hover:text-white transition">Refund Policy</a>
                <span class="text-slate-600">&bull;</span>
                <a href="<?php echo $base; ?>/data-retention" class="hover:text-white transition">Data Retention</a>
                <span class="text-slate-600">&bull;</span>
                <a href="<?php echo $base; ?>/grievance" class="hover:text-white transition">Contact &amp; Grievance</a>
                <span class="text-slate-600">&bull;</span>
                <a href="<?php echo $base; ?>/download" class="hover:text-white transition">Download App</a>
            </div>
        </div>
    </footer>
</body>
</html>
    <?php
}
