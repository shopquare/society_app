<?php
// /society_app/routes.php

$request_uri = $_SERVER['REQUEST_URI'] ?? '/';
$base_path = appBasePath();

// Remove query string first, then strip base path prefix cleanly
$path = strtok($request_uri, '?') ?: '/';
if ($base_path !== '' && str_starts_with($path, $base_path)) {
    $path = substr($path, strlen($base_path));
}
$path = '/' . trim($path, '/');

// Direct APK downloads (case-insensitive)
if (preg_match('#^/(apk(/.*)?|download/apk)$#i', $path)) {
    $apkFile = __DIR__ . '/apk/SecureGate.apk';
    if (!is_file($apkFile)) {
        $apkFile = __DIR__ . '/apk/SocietyHub.apk';
    }
    if (is_file($apkFile)) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Description: File Transfer');
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="SecureGate.apk"');
        header('Content-Length: ' . filesize($apkFile));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        readfile($apkFile);
        exit;
    }
    header('Location: https://github.com/shopquare/society_app/releases/latest', true, 302);
    exit;
}

// Serve app-ads.txt for Google AdMob verification
if ($path === '/app-ads.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo "google.com, pub-6326713976005779, DIRECT, f08c47fec0942fa0\n";
    exit;
}

// Serve clean SVG favicon so /favicon.ico never returns 404
if ($path === '/favicon.ico') {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    $favFile = __DIR__ . '/assets/favicon.svg';
    if (is_file($favFile)) {
        readfile($favFile);
    } else {
        echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#1e1b4b"/><path d="M32 12l16 7v13c0 10.5-6.8 19.8-16 22-9.2-2.2-16-11.5-16-22V19l16-7z" fill="#6366f1"/></svg>';
    }
    exit;
}

switch ($path) {
    // --- AUTHENTICATION & DOWNLOAD ROUTES ---
    case '/':
    case '/login':
        require __DIR__ . '/modules/auth/login.php';
        break;

    case '/download':
    case '/download/':
        require __DIR__ . '/download.php';
        break;

    case '/privacy':
    case '/privacy/':
    case '/privacy-policy':
        require __DIR__ . '/modules/auth/privacy.php';
        break;

    case '/terms':
    case '/terms/':
        require __DIR__ . '/modules/auth/terms.php';
        break;

    case '/acceptable-use':
    case '/acceptable-use/':
        require __DIR__ . '/modules/auth/acceptable_use.php';
        break;

    case '/refund-policy':
    case '/refund-policy/':
        require __DIR__ . '/modules/auth/refund_policy.php';
        break;

    case '/data-retention':
    case '/data-retention/':
        require __DIR__ . '/modules/auth/data_retention.php';
        break;

    case '/grievance':
    case '/grievance/':
        require __DIR__ . '/modules/auth/grievance.php';
        break;

    case '/register':
        require __DIR__ . '/modules/auth/register.php';
        break;

    case '/register-society':
        require __DIR__ . '/modules/auth/register_society.php';
        break;

    case '/migrate':
        require __DIR__ . '/modules/system/migrate.php';
        break;

    // --- RESIDENT ROUTES (Role 3) ---
    case '/resident/dashboard':
        requireRole(3);
        require __DIR__ . '/modules/resident/dashboard.php';
        break;

    case '/resident/financials':
        requireRole(3);
        require __DIR__ . '/modules/resident/financials.php';
        break;

    case '/resident/community':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/community.php';
        break;

    case '/resident/directory':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/directory.php';
        break;

    case '/resident/facilities':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/facilities.php';
        break;

    case '/resident/services':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/services.php';
        break;

    case '/resident/documents':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/documents.php';
        break;

    case '/resident/profile':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/profile.php';
        break;

    case '/resident/offers':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/offers.php';
        break;

    case '/resident/marketplace':
        requireRole([1, 2, 3]);
        require __DIR__ . '/modules/resident/marketplace.php';
        break;

    // --- ADMIN ROUTES (Roles 1 & 2) ---
    case '/admin/dashboard':
        requireAdmin();
        require __DIR__ . '/modules/admin/dashboard.php';
        break;

    case '/admin/users':
        requireAdmin();
        require __DIR__ . '/modules/admin/users.php';
        break;

    case '/admin/financials':
        requireAdmin();
        require __DIR__ . '/modules/admin/financials.php';
        break;

    case '/admin/vendors':
        requireAdmin();
        require __DIR__ . '/modules/admin/vendors.php';
        break;

    case '/admin/notices':
        requireAdmin();
        require __DIR__ . '/modules/admin/notices.php';
        break;

    case '/admin/guards':
        requireAdmin();
        require __DIR__ . '/modules/admin/guards.php';
        break;

    case '/admin/complaints':
        requireAdmin();
        require __DIR__ . '/modules/admin/complaints.php';
        break;

    case '/admin/settings':
        requireAdmin();
        require __DIR__ . '/modules/admin/settings.php';
        break;

    case '/admin/advertisements':
    case '/admin/monetization':
        requireAdmin();
        require __DIR__ . '/modules/admin/advertisements.php';
        break;

    case '/admin/roles':
        requireAdmin();
        require __DIR__ . '/modules/admin/roles.php';
        break;

    case '/admin/buildings':
        requireAdmin();
        require __DIR__ . '/modules/admin/buildings.php';
        break;

    case '/admin/gates':
        requireAdmin();
        require __DIR__ . '/modules/admin/gates.php';
        break;

    case '/admin/polls':
        requireAdmin();
        require __DIR__ . '/modules/admin/polls.php';
        break;

    case '/admin/events':
        requireAdmin();
        require __DIR__ . '/modules/admin/events.php';
        break;

    case '/admin/community':
        requireAdmin();
        require __DIR__ . '/modules/admin/community.php';
        break;

    case '/admin/facilities':
        requireAdmin();
        require __DIR__ . '/modules/admin/facilities.php';
        break;

    case '/admin/services':
        requireAdmin();
        require __DIR__ . '/modules/admin/services.php';
        break;

    case '/admin/moderation':
        requireAdmin();
        require __DIR__ . '/modules/admin/moderation.php';
        break;

    case '/admin/staff':
        requireAdmin();
        require __DIR__ . '/modules/admin/staff.php';
        break;

    case '/admin/reports':
    case '/admin/audit-logs':
        requireAdmin();
        require __DIR__ . '/modules/admin/reports.php';
        break;

    case '/admin/notifications':
        requireAdmin();
        require __DIR__ . '/modules/admin/notifications.php';
        break;

    case '/admin/documents':
        requireAdmin();
        require __DIR__ . '/modules/admin/documents.php';
        break;

    case '/admin/profile':
        requireAdmin();
        require __DIR__ . '/modules/admin/profile.php';
        break;

    // --- PLATFORM SAAS SUPER ADMIN ROUTE ---
    case '/platform/dashboard':
        requirePermission('saas.platform');
        require __DIR__ . '/modules/platform/dashboard.php';
        break;

    // --- GUARD ROUTES (Role 4) ---
    case '/guard/dashboard':
        requireRole(4);
        require __DIR__ . '/modules/guard/dashboard.php';
        break;

    case '/guard/profile':
        requireRole(4);
        require __DIR__ . '/modules/guard/profile.php';
        break;

    case '/guard/notifications':
        requireRole(4);
        require __DIR__ . '/modules/guard/notifications.php';
        break;

    // --- 404 FALLBACK ---
    default:
        http_response_code(404);
        echo "<!DOCTYPE html><html lang='en'><body style='font-family:sans-serif;text-align:center;margin-top:60px;'><h1>404 - Page Not Found</h1><p><a href='" . htmlspecialchars($base_path . '/login', ENT_QUOTES, 'UTF-8') . "'>Return to Login</a></p></body></html>";
        break;
}
