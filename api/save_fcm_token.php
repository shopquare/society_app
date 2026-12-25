<?php
// api/save_fcm_token.php
// Registers or updates the current user's Android FCM device token

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/fcm_helper.php';

initApi(['POST']);
requireApiAuth([1, 2, 3, 4]);

$data = getJsonInput();
$xReq = trim((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
$isBrowserRequest = !empty($_SERVER['HTTP_ORIGIN']) || !empty($_SERVER['HTTP_REFERER']);
if ($isBrowserRequest || $xReq !== 'com.nexaquare.societyhub') {
    requireValidCsrfToken($data['csrf_token'] ?? '');
}

$fcmToken = trim((string)($data['fcm_token'] ?? ''));
$platform = trim((string)($data['platform'] ?? 'android'));
if ($fcmToken === '' || strlen($fcmToken) < 20 || strlen($fcmToken) > 255) {
    jsonError('Valid FCM token is required.', 400);
}

try {
    ensureFcmTable($conn);
    $userId = (int)$_SESSION['user_id'];
    $societyId = (int)$_SESSION['society_id'];

    $stmt = $conn->prepare(
        "INSERT INTO sms_fcm_tokens (society_id, user_id, fcm_token, platform)
         VALUES (:sid, :uid, :tok, :plat)
         ON DUPLICATE KEY UPDATE society_id = VALUES(society_id), user_id = VALUES(user_id), platform = VALUES(platform), updated_at = NOW()"
    );
    $stmt->execute([
        ':sid' => $societyId,
        ':uid' => $userId,
        ':tok' => $fcmToken,
        ':plat' => substr($platform, 0, 20),
    ]);

    jsonSuccess(['message' => 'FCM token registered cleanly.']);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to save FCM token.');
}
