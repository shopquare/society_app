<?php
// api/register_society.php
// Self-Service SaaS Tenant Onboarding: Create New Society + Initial Super Admin + Subscription Plan

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';
require_once __DIR__ . '/../includes/razorpay_helper.php';
require_once __DIR__ . '/../includes/channels/EmailProvider.php';

initApi(['GET', 'POST']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $plans = $conn->query("SELECT id, plan_slug, plan_name, monthly_price, annual_price, max_flats, max_guards, max_gates, features_json FROM sms_subscription_plans WHERE is_active = 1 ORDER BY monthly_price ASC")->fetchAll();
    $rzpCreds = getPlatformRazorpayCredentials();
    jsonSuccess([
        'plans' => $plans,
        'razorpay_configured' => $rzpCreds['configured'],
        'razorpay_key_id' => $rzpCreds['configured'] ? $rzpCreds['key_id'] : null,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = getJsonInput();
    requireValidCsrfToken($data['csrf_token'] ?? '');

    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    checkRateLimit("register_society_{$ip}", 15, 3600);

    $societyName = trim((string)($data['society_name'] ?? ''));
    $societyCode = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim((string)($data['society_code'] ?? ''))));
    $city = trim((string)($data['city'] ?? 'Pune'));
    $state = trim((string)($data['state'] ?? 'Maharashtra'));
    $zip = trim((string)($data['zip_code'] ?? '411001'));
    $address = trim((string)($data['address'] ?? ''));
    $planId = max(1, (int)($data['plan_id'] ?? 1));
    $action = trim((string)($data['action'] ?? 'complete_signup'));
    $billingCycle = trim((string)($data['billing_cycle'] ?? 'Monthly'));
    if (!in_array($billingCycle, ['Monthly', 'Annual'], true)) {
        $billingCycle = 'Monthly';
    }
    $paymentMode = trim((string)($data['payment_mode'] ?? 'trial'));

    $firstName = trim((string)($data['first_name'] ?? ''));
    $lastName = trim((string)($data['last_name'] ?? 'Admin'));
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $phone = normalizeIndianPhoneNumber((string)($data['phone_number'] ?? ''));
    $password = (string)($data['password'] ?? '');

    if ($societyName === '' || strlen($societyCode) < 3 || $firstName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6 || $phone === '') {
        jsonError('Please fill all required society and administrator fields cleanly (password min 6 chars, valid email & phone).', 400);
    }

    try {
        $chkSoc = $conn->prepare("SELECT id FROM sms_societies WHERE society_code = :sc LIMIT 1");
        $chkSoc->execute([':sc' => $societyCode]);
        if ($chkSoc->fetch()) {
            jsonError('Society invite code is already taken. Choose another unique code.', 409);
        }

        $chkMail = $conn->prepare("SELECT id FROM sms_users WHERE email = :em LIMIT 1");
        $chkMail->execute([':em' => $email]);
        if ($chkMail->fetch()) {
            jsonError('Administrator email address is already registered.', 409);
        }

        $plan = $conn->prepare("SELECT * FROM sms_subscription_plans WHERE id = :pid AND is_active = 1 LIMIT 1");
        $plan->execute([':pid' => $planId]);
        $planRow = $plan->fetch();
        if (!$planRow) {
            jsonError('Selected subscription plan not found.', 400);
        }

        $planPrice = ($billingCycle === 'Annual') ? (float)$planRow['annual_price'] : (float)$planRow['monthly_price'];

        if ($action === 'create_signup_order') {
            if ($planPrice < 1.0) {
                jsonError('Selected plan is free and does not require online payment.', 400);
            }
            $platformCreds = getPlatformRazorpayCredentials();
            $order = createRazorpayOrder($platformCreds, $planPrice, 'SIGNUP-' . $societyCode, [
                'scope' => 'saas_signup',
                'society_code' => $societyCode,
                'plan_id' => (string)$planId,
                'billing_cycle' => $billingCycle,
            ]);
            jsonSuccess($order);
        }

        $isPaidPlan = ($planPrice > 0);
        $rzpPaymentId = trim((string)($data['razorpay_payment_id'] ?? ''));
        if ($isPaidPlan) {
            $rzpOrderId = trim((string)($data['razorpay_order_id'] ?? ''));
            $rzpSignature = trim((string)($data['razorpay_signature'] ?? ''));
            $platformCreds = getPlatformRazorpayCredentials();
            if (!$platformCreds['configured']) {
                jsonError('Online payment gateway (Razorpay) is not configured for paid plans.', 400);
            }
            if (!verifyRazorpaySignature($platformCreds, $rzpOrderId, $rzpPaymentId, $rzpSignature)) {
                jsonError('Razorpay payment signature verification failed. Paid plans require completed payment.', 403);
            }
        }

        $conn->beginTransaction();

        $socStatus = 'Active';
        $subDays = $isPaidPlan ? (($billingCycle === 'Annual') ? 365 : 30) : 3650;
        $subEnd = date('Y-m-d H:i:s', strtotime("+{$subDays} days"));

        $conn->prepare(
            "INSERT INTO sms_societies (society_name, society_code, address, city, state, zip_code, status, trial_ends_at)
             VALUES (:sn, :sc, :ad, :ct, :st, :zp, :ss, NULL)"
        )->execute([
            ':sn' => $societyName, ':sc' => $societyCode, ':ad' => $address ?: $city,
            ':ct' => $city, ':st' => $state, ':zp' => $zip, ':ss' => $socStatus
        ]);
        $newSocId = (int)$conn->lastInsertId();

        // Create initial Society Super Admin (role_id = 1, NOT platform super admin)
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $conn->prepare(
            "INSERT INTO sms_users (society_id, email, password_hash, role_id, is_platform_admin, status)
             VALUES (:sid, :em, :pw, 1, 0, 'active')"
        )->execute([':sid' => $newSocId, ':em' => $email, ':pw' => $hash]);
        $newAdminId = (int)$conn->lastInsertId();

        $conn->prepare("INSERT INTO sms_user_profiles (user_id, first_name, last_name, phone_number) VALUES (:uid, :fn, :ln, :ph)")
            ->execute([':uid' => $newAdminId, ':fn' => $firstName, ':ln' => $lastName, ':ph' => $phone]);

        // Seed starter subscription, main gate & starter building block
        $conn->prepare(
            "INSERT INTO sms_society_subscriptions (society_id, plan_id, billing_cycle, status, starts_at, expires_at, grace_until)
             VALUES (:sid, :pid, :cyc, 'Active', NOW(), :exp, DATE_ADD(:exp2, INTERVAL 7 DAY))"
        )->execute([':sid' => $newSocId, ':pid' => $planId, ':cyc' => $billingCycle, ':exp' => $subEnd, ':exp2' => $subEnd]);

        if ($isPaidPlan) {
            $invNo = 'SAAS-' . date('Ym') . '-' . $newSocId . '-' . strtoupper(bin2hex(random_bytes(2)));
            $conn->prepare(
                "INSERT INTO sms_saas_invoices (invoice_number, society_id, plan_id, amount, billing_period, status, paid_at, payment_ref)
                 VALUES (:ino, :sid, :pid, :amt, :bp, 'Paid', NOW(), :pref)"
            )->execute([
                ':ino' => $invNo,
                ':sid' => $newSocId,
                ':pid' => $planId,
                ':amt' => $planPrice,
                ':bp' => "{$billingCycle} ({$planRow['plan_name']})",
                ':pref' => $rzpPaymentId,
            ]);
        }

        $conn->prepare(
            "INSERT INTO sms_gates (society_id, gate_name, gate_type, open_time, close_time, is_active)
             VALUES (:sid, 'Main Entrance Gate', 'Main', '00:00:00', '23:59:59', 1)"
        )->execute([':sid' => $newSocId]);

        $conn->prepare("INSERT INTO sms_buildings (society_id, building_name, building_code, total_floors) VALUES (:sid, 'Tower A', 'A', 10)")
            ->execute([':sid' => $newSocId]);

        $conn->commit();
        logAudit($conn, $newSocId, $newAdminId, 'SOCIETY_ONBOARDED', 'society', $newSocId, ['plan' => $planRow['plan_name'], 'mode' => $isPaidPlan ? 'razorpay' : 'free']);

        $loginUrl = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://')
            . ($_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com')
            . appBasePath() . '/login';
        $mailBody = "Your society workspace has been created on SecureGate.\r\n\r\n"
            . "Society Name: {$societyName}\r\n"
            . "Unique Society Code: {$societyCode}\r\n"
            . "Subscription Plan: {$planRow['plan_name']} ({$billingCycle})\r\n"
            . "Admin Login Email: {$email}\r\n"
            . "Sign In URL: {$loginUrl}\r\n\r\n"
            . "Share your Unique Society Code ({$societyCode}) with residents and guards so they can register under your society.";
        $mailResult = sendEmailMessage($email, trim("{$firstName} {$lastName}"), "Welcome to SecureGate — {$societyName} ({$societyCode})", $mailBody);

        $msg = $isPaidPlan
            ? "Payment verified! Society '{$societyName}' is now Active on {$planRow['plan_name']} (Code: {$societyCode}). Please sign in."
            : "Account created! Society '{$societyName}' is now Active on {$planRow['plan_name']} (Code: {$societyCode}). Please sign in.";

        jsonSuccess([
            'message' => $msg,
            'society_id' => $newSocId,
            'society_code' => $societyCode,
            'email_status' => $mailResult['status'] ?? 'Skipped'
        ], 201);
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        logAndFail($e, 'Unable to complete society registration.');
    }
}
