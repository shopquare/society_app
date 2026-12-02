<?php
// /society_app/api/resident_handle_visitor_approval.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['POST']);

$data = getJsonInput();
if (empty($data) && !empty($_POST)) {
    $data = $_POST;
}

$visitorId = (int)($data['visitor_id'] ?? 0);
$action = trim((string)($data['action'] ?? $data['status'] ?? $data['decision'] ?? ''));
$actionToken = trim((string)($data['action_token'] ?? ''));

// Normalize action values
$normalized = strtolower($action);
if (in_array($normalized, ['entered', 'approve', 'approved', 'allow', 'allow entry', 'admit', 'admitted'], true)) {
    $action = 'Approve';
} elseif (in_array($normalized, ['denied', 'deny', 'decline', 'declined', 'reject', 'rejected'], true)) {
    $action = 'Deny';
}

if ($visitorId <= 0 || !in_array($action, ['Approve', 'Deny'], true)) {
    jsonError('Invalid visitor approval request.', 400);
}

$newStatus = ($action === 'Approve') ? 'Entered' : 'Denied';

// Special-case simulated test alerts from the dashboard test button
if ($visitorId >= 900000) {
    jsonSuccess(['message' => 'Visitor ' . strtolower($newStatus) . ' successfully! (Test Mode)', 'visitor_status' => $newStatus]);
}

// Authorize via EITHER a valid HMAC action token OR an authenticated resident session
$authorizedResidentId = null;
$societyId = null;

if ($actionToken !== '') {
    $authorizedResidentId = verifyVisitorActionToken($actionToken, $visitorId);
}

if ($authorizedResidentId === null) {
    requireApiAuth([3]);
    $authorizedResidentId = (int)$_SESSION['user_id'];
    $societyId = (int)$_SESSION['society_id'];

    // If not a native app request, enforce CSRF token validation
    $reqWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    if ($reqWith !== 'com.shopquare.societyhub' && empty($data['action_token'])) {
        requireValidCsrfToken($data['csrf_token'] ?? '');
    }
}

try {
    $conn->beginTransaction();

    if ($societyId !== null) {
        $vStmt = $conn->prepare("SELECT id, society_id, resident_id, status FROM sms_visitors WHERE id = :id AND society_id = :sid FOR UPDATE");
        $vStmt->execute([':id' => $visitorId, ':sid' => $societyId]);
    } else {
        $vStmt = $conn->prepare("SELECT id, society_id, resident_id, status FROM sms_visitors WHERE id = :id FOR UPDATE");
        $vStmt->execute([':id' => $visitorId]);
    }
    $vis = $vStmt->fetch();

    if (!$vis) {
        $conn->rollBack();
        jsonError('Visitor request not found.', 404);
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
        jsonError('Visitor request not found.', 404);
    }

    if ($vis['status'] !== 'Pending') {
        $conn->rollBack();
        if ($vis['status'] !== $newStatus) {
            jsonError('Visitor decision conflict: already ' . strtolower((string)$vis['status']) . '.', 409);
        }
        jsonSuccess(['message' => 'Visitor already ' . strtolower((string)$vis['status']) . '.', 'visitor_status' => $vis['status']]);
    }

    $upStmt = $conn->prepare("UPDATE sms_visitors SET status = :status WHERE id = :id AND society_id = :sid AND status = 'Pending'");
    $upStmt->execute([
        ':status' => $newStatus,
        ':id' => $visitorId,
        ':sid' => (int)$vis['society_id'],
    ]);

    if ($upStmt->rowCount() === 0) {
        $conn->rollBack();
        jsonError('Visitor decision conflict: already processed by another action.', 409);
    }

    $conn->commit();
    jsonSuccess(['message' => 'Visitor ' . strtolower($newStatus) . '.', 'visitor_status' => $newStatus]);
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    logAndFail($e, 'Unable to process visitor decision.');
}
