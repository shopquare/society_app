<?php
// /society_app/api/admin_update_society.php

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/razorpay_helper.php';

initApi(['POST']);
requireApiPermission('admins.manage');

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$societyName = trim((string)($data['society_name'] ?? ''));
$address = trim((string)($data['address'] ?? ''));
$city = trim((string)($data['city'] ?? ''));
$state = trim((string)($data['state'] ?? ''));
$zipCode = trim((string)($data['zip_code'] ?? ''));
$rzpKeyId = trim((string)($data['razorpay_key_id'] ?? ''));
$rzpSecret = trim((string)($data['razorpay_key_secret'] ?? ''));
$clearRzp = !empty($data['clear_razorpay']);

if ($societyName === '' || $city === '') {
    jsonError('Society Name and City are required.', 400);
}

try {
    ensureSocietyRazorpayColumns($conn);
    $societyId = (int)$_SESSION['society_id'];

    $stmt = $conn->prepare(
        'UPDATE sms_societies
         SET society_name = :society_name,
             address = :address,
             city = :city,
             state = :state,
             zip_code = :zip_code
         WHERE id = :society_id'
    );
    $stmt->execute([
        ':society_name' => $societyName,
        ':address' => $address,
        ':city' => $city,
        ':state' => $state,
        ':zip_code' => $zipCode,
        ':society_id' => $societyId,
    ]);

    if ($clearRzp) {
        $conn->prepare('UPDATE sms_societies SET razorpay_key_id = NULL, razorpay_key_secret_enc = NULL WHERE id = :sid')
            ->execute([':sid' => $societyId]);
    } elseif ($rzpKeyId !== '' || $rzpSecret !== '') {
        if ($rzpKeyId !== '') {
            $conn->prepare('UPDATE sms_societies SET razorpay_key_id = :kid WHERE id = :sid')
                ->execute([':kid' => $rzpKeyId, ':sid' => $societyId]);
        }
        if ($rzpSecret !== '') {
            $enc = encryptSocietySecret($rzpSecret);
            $conn->prepare('UPDATE sms_societies SET razorpay_key_secret_enc = :sec WHERE id = :sid')
                ->execute([':sec' => $enc, ':sid' => $societyId]);
        }
    }

    jsonSuccess(['message' => 'Society profile & payment settings updated successfully.']);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to update society profile.');
}
