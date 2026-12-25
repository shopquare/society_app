<?php
// /society_app/api/save_push_subscription.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['POST']);
requireApiAuth([3]);

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$subscription = $data['subscription'] ?? null;
$endpoint = is_array($subscription) ? trim((string)($subscription['endpoint'] ?? '')) : '';
$epParts = $endpoint !== '' ? parse_url($endpoint) : false;
$epHost = is_array($epParts) ? strtolower((string)($epParts['host'] ?? '')) : '';
$epScheme = is_array($epParts) ? strtolower((string)($epParts['scheme'] ?? '')) : '';
$epIp = $epHost !== '' ? gethostbyname($epHost) : '';
$isPublicIp = $epIp !== '' && filter_var($epIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
if (!is_array($subscription) || $endpoint === '' || !filter_var($endpoint, FILTER_VALIDATE_URL) || $epScheme !== 'https' || !$isPublicIp) {
    jsonError('Invalid push subscription endpoint (HTTPS public endpoint required).', 400);
}

try {
    $userId = (int)$_SESSION['user_id'];
    $subJson = json_encode($subscription);
    if ($subJson === false) {
        jsonError('Invalid subscription payload.', 400);
    }

    $stmt = $conn->prepare(
        'INSERT INTO sms_user_push_subscriptions (user_id, subscription)
         VALUES (:user_id, :subscription)
         ON DUPLICATE KEY UPDATE subscription = :subscription2'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':subscription' => $subJson,
        ':subscription2' => $subJson,
    ]);

    jsonSuccess(['message' => 'Push subscription saved successfully.']);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to save push subscription.');
}
