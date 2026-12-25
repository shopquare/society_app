<?php
// /society_app/api/register.php

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/channels/EmailProvider.php';
require_once __DIR__ . '/../includes/upload_helper.php';

initApi(['POST']);

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
checkRateLimit('register_' . $ip, 10, 600);

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$societyId = (int)($data['societyId'] ?? 0);
$email = trim((string)($data['email'] ?? ''));
$password = (string)($data['password'] ?? '');
$firstName = trim((string)($data['firstName'] ?? ''));
$lastName = trim((string)($data['lastName'] ?? ''));
$phone = trim((string)($data['phone'] ?? ''));
$occupancyType = trim((string)($data['occupancyType'] ?? ''));
$block = trim((string)($data['block'] ?? ''));
$unitNumber = trim((string)($data['unitNumber'] ?? ''));
$leaseExpiry = trim((string)($data['leaseExpiry'] ?? ''));

if (
    $societyId <= 0 ||
    $email === '' ||
    $password === '' ||
    $firstName === '' ||
    $lastName === '' ||
    $phone === '' ||
    $block === '' ||
    $unitNumber === ''
) {
    jsonError('Incomplete data provided. Please ensure all required fields are filled out.', 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonError('Please enter a valid email address.', 400);
}

if (strlen($password) < 8) {
    jsonError('Password must be at least 8 characters long.', 400);
}

if (!in_array($occupancyType, ['owner', 'tenant'], true)) {
    jsonError('Invalid occupancy type selected.', 400);
}

$leaseDocB64 = (string)($data['leaseDocumentBase64'] ?? '');
$panCardB64 = (string)($data['panCardBase64'] ?? '');
$aadhaarCardB64 = (string)($data['aadhaarCardBase64'] ?? '');

if ($occupancyType === 'tenant' && (trim($leaseDocB64) === '' || trim($panCardB64) === '' || trim($aadhaarCardB64) === '')) {
    jsonError('Tenants must upload Lease Agreement, PAN Card, and Aadhaar Card documents.', 400);
}

$moveOutDate = null;
if ($occupancyType === 'tenant' && $leaseExpiry !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $leaseExpiry);
    if (!$dt || $dt->format('Y-m-d') !== $leaseExpiry) {
        jsonError('Invalid lease expiry date format.', 400);
    }
    $moveOutDate = $leaseExpiry;
}

try {
    // Verify referenced society exists
    $socStmt = $conn->prepare('SELECT id FROM sms_societies WHERE id = :id LIMIT 1');
    $socStmt->execute([':id' => $societyId]);
    if (!$socStmt->fetch()) {
        jsonError('Invalid society selected.', 400);
    }

    // Prevent duplicate emails
    $checkStmt = $conn->prepare('SELECT id FROM sms_users WHERE email = :email LIMIT 1');
    $checkStmt->execute([':email' => $email]);
    if ($checkStmt->fetch()) {
        jsonError('This email address is already registered.', 409);
    }

    // Prevent duplicate phone numbers cleanly instead of 500 constraint error
    $phoneStmt = $conn->prepare('SELECT user_id FROM sms_user_profiles WHERE phone_number = :phone LIMIT 1');
    $phoneStmt->execute([':phone' => $phone]);
    if ($phoneStmt->fetch()) {
        jsonError('This phone number is already registered.', 409);
    }

    $conn->beginTransaction();

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $roleId = 3; // Standard resident

    $stmtUser = $conn->prepare(
        "INSERT INTO sms_users (society_id, email, password_hash, role_id, status)
         VALUES (:society_id, :email, :password_hash, :role_id, 'pending')"
    );
    $stmtUser->execute([
        ':society_id' => $societyId,
        ':email' => $email,
        ':password_hash' => $passwordHash,
        ':role_id' => $roleId,
    ]);

    $userId = (int)$conn->lastInsertId();

    $stmtProfile = $conn->prepare(
        'INSERT INTO sms_user_profiles (user_id, first_name, last_name, phone_number)
         VALUES (:user_id, :first_name, :last_name, :phone_number)'
    );
    $stmtProfile->execute([
        ':user_id' => $userId,
        ':first_name' => $firstName,
        ':last_name' => $lastName,
        ':phone_number' => $phone,
    ]);

    $formattedUnit = (stripos($unitNumber, $block . '-') === 0) ? $unitNumber : ($block . '-' . $unitNumber);

    // Validate against official flat registry when the society has configured sms_units (R2-BUG-011)
    $unitCfgCount = $conn->prepare('SELECT COUNT(*) FROM sms_units WHERE society_id = :sid');
    $unitCfgCount->execute([':sid' => $societyId]);
    if ((int)$unitCfgCount->fetchColumn() > 0) {
        $uRegStmt = $conn->prepare('SELECT unit_number FROM sms_units WHERE society_id = :sid AND (unit_number = :u1 OR unit_number = :u2) LIMIT 1');
        $uRegStmt->execute([':sid' => $societyId, ':u1' => $formattedUnit, ':u2' => $unitNumber]);
        $matchedUnit = $uRegStmt->fetchColumn();
        if (!$matchedUnit) {
            $conn->rollBack();
            jsonError("Flat / Unit '{$formattedUnit}' is not registered in this society's unit registry.", 400);
        }
        $formattedUnit = (string)$matchedUnit;
    }

    $stmtUnit = $conn->prepare(
        'INSERT INTO sms_user_units (society_id, user_id, unit_number, occupancy_type, move_in_date, move_out_date)
         VALUES (:society_id, :user_id, :unit_number, :occupancy_type, CURDATE(), :move_out_date)'
    );
    $stmtUnit->execute([
        ':society_id' => $societyId,
        ':user_id' => $userId,
        ':unit_number' => $formattedUnit,
        ':occupancy_type' => $occupancyType,
        ':move_out_date' => $moveOutDate,
    ]);

    if ($occupancyType === 'tenant') {
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        $tenantDocs = [
            ['b64' => $leaseDocB64, 'title' => "Tenant Lease Agreement ({$formattedUnit})", 'cat' => 'Lease_Agreement'],
            ['b64' => $panCardB64, 'title' => "Tenant PAN Card ({$formattedUnit})", 'cat' => 'Flat_KYC'],
            ['b64' => $aadhaarCardB64, 'title' => "Tenant Aadhaar Card ({$formattedUnit})", 'cat' => 'Flat_KYC'],
        ];
        $docIns = $conn->prepare(
            "INSERT INTO sms_documents (society_id, title, category, visibility, owner_user_id, unit_number, file_path, mime_type, file_size, uploaded_by)
             VALUES (:sid, :tt, :cat, 'Resident_Private', :oid, :un, :fp, :mt, :fs, :ub)"
        );
        foreach ($tenantDocs as $td) {
            $saved = saveBase64Upload($td['b64'], 'tenant_kyc', $allowedMimes, 10485760, true);
            $docIns->execute([
                ':sid' => $societyId,
                ':tt' => $td['title'],
                ':cat' => $td['cat'],
                ':oid' => $userId,
                ':un' => $formattedUnit,
                ':fp' => $saved['relative_path'],
                ':mt' => $saved['mime'],
                ':fs' => (int)$saved['size'],
                ':ub' => $userId,
            ]);
        }
    }

    $conn->commit();

    $socStmt = $conn->prepare('SELECT society_name, society_code FROM sms_societies WHERE id = :sid LIMIT 1');
    $socStmt->execute([':sid' => $societyId]);
    $socRow = $socStmt->fetch() ?: ['society_name' => 'Your Society', 'society_code' => ''];
    $fullName = trim("{$firstName} {$lastName}");
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com';
    $adminUrl = $scheme . $host . appBasePath() . '/admin/dashboard';

    $userHtml = buildSecureGateEmailHtml(
        'SecureGate',
        'Registration Request Received',
        "Dear {$fullName},",
        'Your registration request has been submitted and is pending review by your Society Committee.',
        [
            'Society' => $socRow['society_name'],
            'Flat / Unit' => $formattedUnit,
            'Occupancy' => ucfirst($occupancyType),
            'Login Email' => $email,
            'Status' => 'Pending Committee Approval',
        ],
        '',
        '',
        'You will receive an email as soon as your Society Admin approves your account.'
    );
    sendEmailMessage($email, $fullName, "Registration Pending Approval — {$socRow['society_name']}", $userHtml, true, 'onboarding');

    $admStmt = $conn->prepare(
        "SELECT u.email, TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS admin_name
         FROM sms_users u
         LEFT JOIN sms_user_profiles p ON u.id = p.user_id
         WHERE u.society_id = :sid AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0 AND u.status = 'active'"
    );
    $admStmt->execute([':sid' => $societyId]);
    $adminHtml = buildSecureGateEmailHtml(
        'SecureGate Admin Alert',
        $socRow['society_name'],
        'New Resident Access Request',
        'A resident has requested access to your society and is waiting for committee approval.',
        [
            'Applicant' => $fullName,
            'Email' => $email,
            'Phone' => $phone,
            'Flat / Unit' => $formattedUnit,
            'Occupancy' => ucfirst($occupancyType),
        ],
        'Review & Approve in Admin Portal →',
        $adminUrl
    );
    foreach ($admStmt->fetchAll() as $adm) {
        if (!empty($adm['email'])) {
            sendEmailMessage((string)$adm['email'], (string)($adm['admin_name'] ?: 'Society Admin'), "[SecureGate] New Access Request — {$fullName} ({$formattedUnit})", $adminHtml, true, 'onboarding');
        }
    }

    jsonSuccess(['message' => 'Registration successful. Waiting for committee approval.'], 201);
} catch (InvalidArgumentException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    jsonError($e->getMessage(), 400);
} catch (RuntimeException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Register runtime error: ' . $e->getMessage());
    jsonError($e->getMessage(), 500);
} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    if ((string)$e->getCode() === '23000') {
        jsonError('An account with this email or phone number already exists.', 409);
    }
    logAndFail($e, 'Database error while completing registration.');
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    logAndFail($e, 'Registration could not be completed.');
}
