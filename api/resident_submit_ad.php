<?php
// /society_app/api/resident_submit_ad.php

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/saas_guard.php';

initApi(['GET', 'POST']);
requireApiAuth([3]);

$societyId = (int)$_SESSION['society_id'];
$residentId = (int)$_SESSION['user_id'];

/**
 * Resolves Advertise With Us configuration:
 * - Free Plan societies: strictly Developer / Platform settings + Developer contact + Global packages
 * - Paid Plan societies: Society Admin settings + Society Admin contact (with Developer fallback if unset) + Society/Global packages
 */
function resolveResidentAdConfig(PDO $conn, int $societyId): array {
    $subCtx = getSocietySubscriptionContext($conn, $societyId);
    $isFreePlan = (($subCtx['plan_slug'] ?? 'free') === 'free');

    $platRow = $conn->query(
        "SELECT COALESCE(platform_allow_resident_ads, 1) AS platform_allow_resident_ads,
                platform_ad_contact_name, platform_ad_contact_phone, platform_ad_contact_email, platform_ad_upi_id
         FROM sms_ad_settings
         ORDER BY id ASC LIMIT 1"
    )->fetch() ?: [];

    if ($isFreePlan) {
        $pkgStmt = $conn->query(
            "SELECT id, package_name, duration_days, price, description
             FROM sms_advertisement_packages
             WHERE is_active = 1 AND society_id IS NULL
             ORDER BY price ASC, id ASC"
        );
        $packages = $pkgStmt->fetchAll();

        return [
            'plan_tier' => 'free',
            'allow_resident_ads' => !empty($platRow['platform_allow_resident_ads']),
            'contact_role_label' => 'Platform Developer',
            'contact' => [
                'name' => trim((string)($platRow['platform_ad_contact_name'] ?? '')) ?: 'Nexaquare Platform Team',
                'phone' => trim((string)($platRow['platform_ad_contact_phone'] ?? '')),
                'email' => trim((string)($platRow['platform_ad_contact_email'] ?? '')) ?: 'developer@nexaquare.com',
                'upi_id' => trim((string)($platRow['platform_ad_upi_id'] ?? '')) ?: 'securegate@upi',
            ],
            'packages' => $packages,
        ];
    }

    // Paid Plan: use Society Admin settings + Society Admin contact (never fall back to Developer contact when Admin set theirs)
    $socStmt = $conn->prepare(
        "SELECT COALESCE(allow_resident_ads, 1) AS allow_resident_ads,
                ad_contact_name, ad_contact_phone, ad_contact_email, ad_upi_id
         FROM sms_ad_settings
         WHERE society_id = :sid LIMIT 1"
    );
    $socStmt->execute([':sid' => $societyId]);
    $socRow = $socStmt->fetch() ?: [];

    $adminStmt = $conn->prepare(
        "SELECT CONCAT(COALESCE(p.first_name,''), ' ', COALESCE(p.last_name,'')) AS admin_name,
                p.phone_number AS admin_phone, u.email AS admin_email
         FROM sms_users u
         LEFT JOIN sms_user_profiles p ON p.user_id = u.id
         WHERE u.society_id = :sid AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0 AND u.status = 'active'
         ORDER BY u.id ASC LIMIT 1"
    );
    $adminStmt->execute([':sid' => $societyId]);
    $adminFallback = $adminStmt->fetch() ?: [];

    $socPkgStmt = $conn->prepare(
        "SELECT id, package_name, duration_days, price, description
         FROM sms_advertisement_packages
         WHERE is_active = 1 AND society_id = :sid
         ORDER BY price ASC, id ASC"
    );
    $socPkgStmt->execute([':sid' => $societyId]);
    $packages = $socPkgStmt->fetchAll();

    if (empty($packages)) {
        $globPkgStmt = $conn->query(
            "SELECT id, package_name, duration_days, price, description
             FROM sms_advertisement_packages
             WHERE is_active = 1 AND society_id IS NULL
             ORDER BY price ASC, id ASC"
        );
        $packages = $globPkgStmt->fetchAll();
    }

    return [
        'plan_tier' => 'paid',
        'allow_resident_ads' => array_key_exists('allow_resident_ads', $socRow) ? !empty($socRow['allow_resident_ads']) : true,
        'contact_role_label' => 'Society Admin',
        'contact' => [
            'name' => trim((string)($socRow['ad_contact_name'] ?? '')) ?: (trim((string)($adminFallback['admin_name'] ?? '')) ?: 'Society Admin'),
            'phone' => trim((string)($socRow['ad_contact_phone'] ?? '')) ?: trim((string)($adminFallback['admin_phone'] ?? '')),
            'email' => trim((string)($socRow['ad_contact_email'] ?? '')) ?: trim((string)($adminFallback['admin_email'] ?? '')),
            'upi_id' => trim((string)($socRow['ad_upi_id'] ?? '')) ?: (trim((string)($platRow['platform_ad_upi_id'] ?? '')) ?: 'securegate@upi'),
        ],
        'packages' => $packages,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        jsonSuccess(resolveResidentAdConfig($conn, $societyId));
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load promotion packages.');
    }
}

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$adCfg = resolveResidentAdConfig($conn, $societyId);
if (empty($adCfg['allow_resident_ads'])) {
    jsonError('Self-service resident advertising is currently disabled. Please contact ' . ($adCfg['contact_role_label'] ?? 'Administrator') . ' for promotions.', 403);
}

$packageId = (int)($data['package_id'] ?? 0);
$title = trim((string)($data['title'] ?? ''));
$targetUrl = trim((string)($data['target_url'] ?? ''));
$paymentMethod = trim((string)($data['payment_method'] ?? 'UPI'));
$paymentRef = trim((string)($data['payment_reference'] ?? ''));
$bannerBase64 = (string)($data['banner_base64'] ?? '');

if ($packageId <= 0 || $title === '') {
    jsonError('Package selection and ad title are required.', 400);
}

if ($targetUrl !== '') {
    $scheme = strtolower((string)(parse_url($targetUrl, PHP_URL_SCHEME) ?? ''));
    if (!filter_var($targetUrl, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
        jsonError('Please provide a valid destination URL starting with http:// or https://.', 400);
    }
}

try {
    // Look up package scoped to global or this society (and strict global-only for Free Plan)
    $isFree = ($adCfg['plan_tier'] === 'free');
    if ($isFree) {
        $pkgStmt = $conn->prepare("SELECT id, package_name, duration_days, price FROM sms_advertisement_packages WHERE id = :id AND is_active = 1 AND society_id IS NULL LIMIT 1");
        $pkgStmt->execute([':id' => $packageId]);
    } else {
        $pkgStmt = $conn->prepare("SELECT id, package_name, duration_days, price FROM sms_advertisement_packages WHERE id = :id AND is_active = 1 AND (society_id IS NULL OR society_id = :sid) LIMIT 1");
        $pkgStmt->execute([':id' => $packageId, ':sid' => $societyId]);
    }
    $package = $pkgStmt->fetch();

    if (!$package) {
        jsonError('Selected advertisement package is not available.', 400);
    }

    if ((float)$package['price'] > 0 && ($paymentRef === '' || strlen($paymentRef) < 4)) {
        jsonError('A valid manual payment reference (UPI Transaction ID, Bank Reference, or Cheque No.) is required.', 400);
    }

    $bannerFileName = null;
    if ($bannerBase64 !== '') {
        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/s', $bannerBase64, $matches)) {
            jsonError('Invalid banner image format. Please upload a PNG, JPG, or WEBP image.', 400);
        }
        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > 10 * 1024 * 1024) {
            jsonError('Invalid or oversized banner image (max 10MB).', 400);
        }
        $imgInfo = @getimagesizefromstring($binary);
        $extMap = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
        if (!$imgInfo || !isset($extMap[$imgInfo[2]])) {
            jsonError('Uploaded banner must be a valid PNG, JPG, or WEBP image.', 400);
        }
        $uploadDir = dirname(__DIR__) . '/uploads/ads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $ext = $extMap[$imgInfo[2]];
        $bannerFileName = 'ad_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        file_put_contents($uploadDir . $bannerFileName, $binary);
    }

    $startDate = date('Y-m-d');
    $endDate = date('Y-m-d', strtotime('+' . (int)$package['duration_days'] . ' days'));

    $conn->beginTransaction();

    // Normalize payment method enum to schema ('UPI_Transfer','Bank_Transfer','Cash','Cheque')
    $methodMap = ['UPI' => 'UPI_Transfer', 'Bank' => 'Bank_Transfer', 'UPI_Transfer' => 'UPI_Transfer', 'Bank_Transfer' => 'Bank_Transfer', 'Cash' => 'Cash', 'Cheque' => 'Cheque'];
    $normalizedMethod = $methodMap[$paymentMethod] ?? 'UPI_Transfer';

    // Resident ad stays in Pending_Approval until admin confirms manual payment
    $stmt = $conn->prepare(
        "INSERT INTO sms_advertisements (society_id, advertiser_name, user_id, ad_type, headline, target_url, banner_image_path, start_date, end_date, display_locations, status)
         VALUES (:sid, :adv_name, :uid, 'Resident_Paid', :title, :url, :banner, :sdate, :edate, 'dashboard_cards,offers_deals,marketplace', 'Pending_Approval')"
    );
    $stmt->execute([
        ':sid' => $societyId,
        ':adv_name' => 'Resident Ad (User #' . $residentId . ')',
        ':uid' => $residentId,
        ':title' => $title,
        ':url' => $targetUrl !== '' ? $targetUrl : null,
        ':banner' => $bannerFileName,
        ':sdate' => $startDate,
        ':edate' => $endDate
    ]);

    $adId = (int)$conn->lastInsertId();

    // Insert payment record pending admin verification
    $payStmt = $conn->prepare(
        "INSERT INTO sms_advertisement_payments (society_id, ad_id, user_id, package_id, amount, payment_method, transaction_ref, payment_status)
         VALUES (:sid, :ad_id, :uid, :pkg_id, :amount, :method, :ref, 'Pending_Approval')"
    );
    $payStmt->execute([
        ':sid' => $societyId,
        ':ad_id' => $adId,
        ':uid' => $residentId,
        ':pkg_id' => $packageId,
        ':amount' => $package['price'],
        ':method' => $normalizedMethod,
        ':ref' => $paymentRef !== '' ? $paymentRef : 'FREE_PROMO'
    ]);

    $conn->commit();

    jsonSuccess([
        'message' => 'Ad campaign submitted! It will go live after society administration verifies your payment reference: ' . htmlspecialchars($paymentRef, ENT_QUOTES, 'UTF-8') . '.',
        'advertisement_id' => $adId
    ]);
} catch (Throwable $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    logAndFail($e, 'Unable to submit advertisement campaign.');
}
