<?php
// /society_app/api/admin_get_society.php

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/razorpay_helper.php';

initApi(['GET']);
requireApiAuth([1, 2]);
requireApiPermission('admins.manage');

try {
    ensureSocietyRazorpayColumns($conn);
    $stmt = $conn->prepare(
        'SELECT id, society_name, society_code, address, city, state, zip_code, razorpay_key_id,
                (razorpay_key_id IS NOT NULL AND razorpay_key_id != "" AND razorpay_key_secret_enc IS NOT NULL AND razorpay_key_secret_enc != "") AS razorpay_configured
         FROM sms_societies
         WHERE id = :society_id
         LIMIT 1'
    );
    $stmt->execute([':society_id' => (int)$_SESSION['society_id']]);
    $society = $stmt->fetch();

    if ($society) {
        jsonSuccess(['data' => $society]);
    }

    jsonError('Society record not found.', 404);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to load society profile.');
}
