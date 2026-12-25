<?php
// api/user_profile.php
// Self-service profile & password update API for Admin, Developer, Resident, and Guard accounts

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';

initApi(['GET', 'POST']);
requireApiAuth([1, 2, 3, 4]);

$userId = (int)$_SESSION['user_id'];
$societyId = isset($_SESSION['society_id']) ? (int)$_SESSION['society_id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $conn->prepare(
            "SELECT u.id, u.email, u.role_id, u.society_id,
                    p.first_name, p.last_name, p.phone_number, p.emergency_contact,
                    s.society_name, uu.unit_number
             FROM sms_users u
             LEFT JOIN sms_societies s ON u.society_id = s.id
             LEFT JOIN sms_user_profiles p ON u.id = p.user_id
             LEFT JOIN sms_user_units uu ON u.id = uu.user_id AND uu.is_current_occupant = 1
             WHERE u.id = :uid
             LIMIT 1"
        );
        $stmt->execute([':uid' => $userId]);
        $profile = $stmt->fetch();
        if (!$profile) {
            jsonError('User profile not found.', 404);
        }
        jsonSuccess(['profile' => $profile]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load profile.');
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
            $rawPhone = trim((string)($data['phone_number'] ?? ''));
            $phone = normalizeIndianPhoneNumber($rawPhone) ?? $rawPhone;
            $emergency = trim((string)($data['emergency_contact'] ?? ''));

            if ($firstName === '' || $lastName === '' || $phone === '') {
                jsonError('First name, last name, and phone number are required.', 400);
            }

            $dupStmt = $conn->prepare('SELECT user_id FROM sms_user_profiles WHERE phone_number = :ph AND user_id != :uid LIMIT 1');
            $dupStmt->execute([':ph' => $phone, ':uid' => $userId]);
            if ($dupStmt->fetch()) {
                jsonError('This phone number is already registered to another account.', 409);
            }

            $existsStmt = $conn->prepare('SELECT user_id FROM sms_user_profiles WHERE user_id = :uid LIMIT 1');
            $existsStmt->execute([':uid' => $userId]);
            if ($existsStmt->fetch()) {
                $conn->prepare(
                    'UPDATE sms_user_profiles SET first_name = :fn, last_name = :ln, phone_number = :ph, emergency_contact = :ec WHERE user_id = :uid'
                )->execute([
                    ':fn' => $firstName,
                    ':ln' => $lastName,
                    ':ph' => $phone,
                    ':ec' => $emergency !== '' ? $emergency : null,
                    ':uid' => $userId,
                ]);
            } else {
                $conn->prepare(
                    'INSERT INTO sms_user_profiles (user_id, first_name, last_name, phone_number, emergency_contact) VALUES (:uid, :fn, :ln, :ph, :ec)'
                )->execute([
                    ':uid' => $userId,
                    ':fn' => $firstName,
                    ':ln' => $lastName,
                    ':ph' => $phone,
                    ':ec' => $emergency !== '' ? $emergency : null,
                ]);
            }

            $_SESSION['first_name'] = $firstName;
            $_SESSION['last_name'] = $lastName;
            if ($societyId) {
                logAudit($conn, $societyId, $userId, 'USER_PROFILE_UPDATED', 'user', $userId, ['first_name' => $firstName]);
            }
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

            $uStmt = $conn->prepare('SELECT password_hash FROM sms_users WHERE id = :uid LIMIT 1');
            $uStmt->execute([':uid' => $userId]);
            $hash = (string)$uStmt->fetchColumn();
            if ($hash === '' || !password_verify($current, $hash)) {
                jsonError('Current password is incorrect.', 403);
            }

            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $conn->prepare('UPDATE sms_users SET password_hash = :ph WHERE id = :uid')
                ->execute([':ph' => $newHash, ':uid' => $userId]);
            // M16: Revoke existing remember-me tokens on password change
            $conn->prepare('DELETE FROM sms_persistent_tokens WHERE user_id = :uid')
                ->execute([':uid' => $userId]);
            if ($societyId) {
                logAudit($conn, $societyId, $userId, 'USER_PASSWORD_CHANGED', 'user', $userId, []);
            }
            jsonSuccess(['message' => 'Password changed successfully.']);
        } else {
            jsonError('Invalid profile action.', 400);
        }
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to update profile.');
    }
}
