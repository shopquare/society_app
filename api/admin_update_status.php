<?php
// /society_app/api/admin_update_status.php

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/channels/EmailProvider.php';

initApi(['POST']);
requireApiPermission('residents.manage');

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$targetUserId = (int)($data['user_id'] ?? 0);
$newStatus = trim((string)($data['status'] ?? ''));

if ($targetUserId <= 0 || !in_array($newStatus, ['active', 'rejected'], true)) {
    jsonError('Invalid user ID or status provided.', 400);
}

if ($targetUserId === (int)$_SESSION['user_id']) {
    jsonError('You cannot modify your own account status.', 400);
}

try {
    // Restrict updates to resident accounts within the admin's society
    $stmt = $conn->prepare(
        "UPDATE sms_users
         SET status = :status
         WHERE id = :user_id AND society_id = :society_id AND role_id = 3"
    );
    $stmt->execute([
        ':status' => $newStatus,
        ':user_id' => $targetUserId,
        ':society_id' => (int)$_SESSION['society_id'],
    ]);

    if ($stmt->rowCount() > 0) {
        if ($newStatus === 'active') {
            $uStmt = $conn->prepare(
                "SELECT u.email, s.society_name, uu.unit_number,
                        TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS full_name
                 FROM sms_users u
                 INNER JOIN sms_societies s ON u.society_id = s.id
                 LEFT JOIN sms_user_profiles p ON u.id = p.user_id
                 LEFT JOIN sms_user_units uu ON u.id = uu.user_id AND uu.is_current_occupant = 1
                 WHERE u.id = :uid LIMIT 1"
            );
            $uStmt->execute([':uid' => $targetUserId]);
            if ($uRow = $uStmt->fetch()) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                $host = $_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com';
                $loginUrl = $scheme . $host . appBasePath() . '/login';
                $fullName = $uRow['full_name'] ?: 'Resident';
                $html = buildSecureGateEmailHtml(
                    'SecureGate',
                    'Account Approved',
                    "Dear {$fullName},",
                    'Great news! Your society registration request has been approved. You can now sign in using your registered email and password.',
                    [
                        'Society' => $uRow['society_name'],
                        'Flat / Unit' => $uRow['unit_number'] ?: 'Assigned',
                        'Login Email' => $uRow['email'],
                        'Status' => 'Active / Approved',
                    ],
                    'Sign In to SecureGate →',
                    $loginUrl
                );
                sendEmailMessage((string)$uRow['email'], $fullName, "Account Approved — {$uRow['society_name']}", $html, true, 'onboarding');
            }
        }
        jsonSuccess(['message' => 'User status updated successfully.']);
    }

    jsonError('User not found or already updated.', 404);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to update user status.');
}
