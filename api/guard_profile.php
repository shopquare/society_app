<?php
// api/guard_profile.php
// Guard self-service profile and password update API (role_id = 4)

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';

initApi(['GET', 'POST']);
requireApiAuth([4]);

$userId = (int)$_SESSION['user_id'];
$societyId = (int)$_SESSION['society_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $conn->prepare(
            "SELECT u.email, p.first_name, p.last_name, p.phone_number, p.emergency_contact, s.society_name
             FROM sms_users u
             INNER JOIN sms_societies s ON u.society_id = s.id
             LEFT JOIN sms_user_profiles p ON u.id = p.user_id
             WHERE u.id = :uid AND u.society_id = :sid AND u.role_id = 4
             LIMIT 1"
        );
        $stmt->execute([':uid' => $userId, ':sid' => $societyId]);
        $profile = $stmt->fetch();
        if (!$profile) {
            jsonError('Guard profile not found.', 404);
        }
        jsonSuccess(['profile' => $profile]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load guard profile.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = getJsonInput();
    requireValidCsrfToken($data['csrf_token'] ?? '');
    $action = trim((string)($data['action'] ?? ''));

    try {
        if ($action === 'update_profile') {
            $firstName = trim((string)($data['first_name'] ?? ''));
            $lastName = trim((string)($data['last_name'] ?? ''));
            $phone = normalizeIndianPhoneNumber((string)($data['phone_number'] ?? '')) ?? trim((string)($data['phone_number'] ?? ''));
            $emergency = trim((string)($data['emergency_contact'] ?? ''));

            if ($firstName === '' || $lastName === '' || $phone === '') {
                jsonError('First name, last name, and phone number are required.', 400);
            }

            $dupStmt = $conn->prepare('SELECT user_id FROM sms_user_profiles WHERE phone_number = :ph AND user_id != :uid LIMIT 1');
            $dupStmt->execute([':ph' => $phone, ':uid' => $userId]);
            if ($dupStmt->fetch()) {
                jsonError('This phone number is already registered to another account.', 409);
            }

            $conn->prepare(
                'UPDATE sms_user_profiles SET first_name = :fn, last_name = :ln, phone_number = :ph, emergency_contact = :ec WHERE user_id = :uid'
            )->execute([
                ':fn' => $firstName,
                ':ln' => $lastName,
                ':ph' => $phone,
                ':ec' => $emergency !== '' ? $emergency : null,
                ':uid' => $userId,
            ]);
            $_SESSION['first_name'] = $firstName;
            logAudit($conn, $societyId, $userId, 'GUARD_PROFILE_UPDATED', 'user', $userId, ['first_name' => $firstName]);
            jsonSuccess(['message' => 'Profile updated successfully.']);
        } elseif ($action === 'change_password') {
            $current = (string)($data['current_password'] ?? '');
            $newPass = (string)($data['new_password'] ?? '');
            $confirm = (string)($data['confirm_password'] ?? '');

            if ($current === '' || strlen($newPass) < 8) {
                jsonError('Current password and a new password (min 8 characters) are required.', 400);
            }
            if ($newPass !== $confirm) {
                jsonError('New password and confirmation do not match.', 400);
            }

            $uStmt = $conn->prepare('SELECT password_hash FROM sms_users WHERE id = :uid AND society_id = :sid AND role_id = 4 LIMIT 1');
            $uStmt->execute([':uid' => $userId, ':sid' => $societyId]);
            $hash = (string)$uStmt->fetchColumn();
            if ($hash === '' || !password_verify($current, $hash)) {
                jsonError('Current password is incorrect.', 403);
            }

            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $conn->prepare('UPDATE sms_users SET password_hash = :ph WHERE id = :uid AND society_id = :sid')
                ->execute([':ph' => $newHash, ':uid' => $userId, ':sid' => $societyId]);
            // M16: Revoke existing remember-me tokens on password change
            $conn->prepare('DELETE FROM sms_persistent_tokens WHERE user_id = :uid')
                ->execute([':uid' => $userId]);
            logAudit($conn, $societyId, $userId, 'GUARD_PASSWORD_CHANGED', 'user', $userId, []);
            jsonSuccess(['message' => 'Password changed successfully.']);
        } else {
            jsonError('Invalid profile action.', 400);
        }
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to update guard profile.');
    }
}
