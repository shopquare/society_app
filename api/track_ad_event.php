<?php
// /society_app/api/track_ad_event.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['GET', 'POST']);

$method = $_SERVER['REQUEST_METHOD'];
$data = ($method === 'POST') ? getJsonInput() : $_GET;
if ($method === 'POST') {
    requireValidCsrfToken($data['csrf_token'] ?? '');
}

$adId = (int)($data['ad_id'] ?? 0);
$eventType = strtolower(trim((string)($data['event_type'] ?? 'impression')));
$placement = trim((string)($data['placement'] ?? ''));
$doRedirect = !empty($data['redirect']);

if ($adId <= 0) {
    if ($doRedirect) {
        header('Location: ' . appBasePath() . '/resident/dashboard');
        exit;
    }
    jsonError('Valid advertisement ID is required.', 400);
}

if (!in_array($eventType, ['impression', 'click'], true)) {
    $eventType = 'impression';
}

try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    checkRateLimit("ad_event_{$ip}_{$adId}_{$eventType}", 30, 300);

    // 1. Fetch active advertisement within campaign schedule
    $today = date('Y-m-d');
    $stmt = $conn->prepare("SELECT id, society_id, target_url, status FROM sms_advertisements WHERE id = :id AND status IN ('Active', 'Approved') AND start_date <= :t1 AND end_date >= :t2 LIMIT 1");
    $stmt->execute([':id' => $adId, ':t1' => $today, ':t2' => $today]);
    $ad = $stmt->fetch();

    if (!$ad) {
        if ($doRedirect) {
            header('Location: ' . appBasePath() . '/resident/dashboard');
            exit;
        }
        jsonError('Advertisement not found or inactive.', 404);
    }

    // Enforce society isolation when requester is authenticated
    if (isset($_SESSION['logged_in'], $_SESSION['society_id']) && $_SESSION['logged_in']) {
        $sessionSocId = (int)$_SESSION['society_id'];
        if ($ad['society_id'] !== null && (int)$ad['society_id'] !== $sessionSocId) {
            if ($doRedirect) {
                header('Location: ' . appBasePath() . '/resident/dashboard');
                exit;
            }
            jsonError('Advertisement does not belong to your society.', 403);
        }
    }

    $societyId = (int)($ad['society_id'] ?? ($_SESSION['society_id'] ?? 1));
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

    // 2. Increment counter on sms_advertisements
    if ($eventType === 'click') {
        $up = $conn->prepare("UPDATE sms_advertisements SET clicks_count = clicks_count + 1 WHERE id = :id");
    } else {
        $up = $conn->prepare("UPDATE sms_advertisements SET impressions_count = impressions_count + 1 WHERE id = :id");
    }
    $up->execute([':id' => $adId]);

    // 3. Insert analytics log entry
    $logStmt = $conn->prepare(
        "INSERT INTO sms_advertisement_analytics (advertisement_id, society_id, event_type, placement, user_id, ip_address, user_agent)
         VALUES (:aid, :sid, :etype, :placement, :uid, :ip, :ua)"
    );
    $logStmt->execute([
        ':aid' => $adId,
        ':sid' => $societyId,
        ':etype' => $eventType,
        ':placement' => $placement ?: null,
        ':uid' => $userId,
        ':ip' => $ip,
        ':ua' => $ua
    ]);

    // 4. Handle Click Redirect (strictly allow http/https schemes only)
    if ($doRedirect && $eventType === 'click') {
        $targetUrl = trim((string)($ad['target_url'] ?? ''));
        $scheme = strtolower((string)(parse_url($targetUrl, PHP_URL_SCHEME) ?? ''));
        if ($targetUrl !== '' && filter_var($targetUrl, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true)) {
            header('Location: ' . $targetUrl, true, 302);
            exit;
        }
        header('Location: ' . appBasePath() . '/resident/dashboard', true, 302);
        exit;
    }

    jsonSuccess([
        'recorded' => true,
        'ad_id' => $adId,
        'event_type' => $eventType
    ]);
} catch (Throwable $e) {
    if ($doRedirect) {
        header('Location: ' . appBasePath() . '/resident/dashboard');
        exit;
    }
    logAndFail($e, 'Unable to track advertisement interaction.');
}
