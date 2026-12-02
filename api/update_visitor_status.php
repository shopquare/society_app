<?php
// /society_app/api/update_visitor_status.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['POST']);

$data = getJsonInput();
$visitorId = (int)($data['visitor_id'] ?? 0);
$rawStatus = trim((string)($data['status'] ?? ''));
$actionToken = (string)($data['action_token'] ?? '');

// Normalize 'Approved' from legacy SW payloads to 'Entered'
$normalizedStatus = $rawStatus === 'Approved' ? 'Entered' : $rawStatus;
if ($visitorId <= 0 || !in_array($normalizedStatus, ['Entered', 'Denied'], true)) {
    jsonError('Invalid visitor ID or status.', 400);
}

// Authorize via EITHER a valid resident session (+ CSRF if provided) OR a valid HMAC action token
$authorizedResidentId = null;
if ($actionToken !== '') {
    $authorizedResidentId = verifyVisitorActionToken($actionToken, $visitorId);
}

if ($authorizedResidentId === null) {
    requireApiAuth([3]);
    requireValidCsrfToken($data['csrf_token'] ?? '');
    $authorizedResidentId = (int)$_SESSION['user_id'];
}

try {
    $conn->beginTransaction();

    $vStmt = $conn->prepare("SELECT id, society_id, resident_id, status FROM sms_visitors WHERE id = :id FOR UPDATE");
    $vStmt->execute([':id' => $visitorId]);
    $vis = $vStmt->fetch();

    if (!$vis) {
        $conn->rollBack();
        jsonError('Visitor entry not found or already processed.', 404);
    }

    $isAuthorized = ((int)$vis['resident_id'] === $authorizedResidentId);
    if (!$isAuthorized) {
        $coStmt = $conn->prepare(
            "SELECT 1
             FROM sms_user_units myu
             INNER JOIN sms_user_units targetu
                 ON targetu.society_id = myu.society_id
                AND targetu.unit_number = myu.unit_number
                AND targetu.is_current_occupant = 1
             WHERE myu.user_id = :uid
               AND myu.society_id = :sid
               AND myu.is_current_occupant = 1
               AND targetu.user_id = :target_uid
             LIMIT 1"
        );
        $coStmt->execute([
            ':uid' => $authorizedResidentId,
            ':sid' => (int)$vis['society_id'],
            ':target_uid' => (int)$vis['resident_id']
        ]);
        $isAuthorized = (bool)$coStmt->fetch();
    }

    if (!$isAuthorized) {
        $conn->rollBack();
        jsonError('Visitor entry not found or unauthorized.', 404);
    }

    if ($vis['status'] !== 'Pending') {
        $conn->rollBack();
        jsonError('Visitor entry already processed (' . strtolower((string)$vis['status']) . ').', 409);
    }

    $stmt = $conn->prepare("UPDATE sms_visitors SET status = :status WHERE id = :id AND society_id = :sid AND status = 'Pending'");
    $stmt->execute([
        ':status' => $normalizedStatus,
        ':id' => $visitorId,
        ':sid' => (int)$vis['society_id'],
    ]);
    $conn->commit();

    echo json_encode(['status' => 'success', 'success' => true, 'visitor_status' => $normalizedStatus]);
    exit();
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    logAndFail($e, 'Unable to update visitor status.');
}
