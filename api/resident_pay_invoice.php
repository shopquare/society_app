<?php
// /society_app/api/resident_pay_invoice.php
// RETIRED (C1): Unverified direct invoice discharge is permanently disabled.
// All resident online payments must go through verified Razorpay checkout (/api/razorpay_checkout.php).

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['POST']);
requireApiAuth([3]);

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

jsonError('Direct unverified invoice payment is disabled. Please pay via Razorpay online checkout.', 410);
