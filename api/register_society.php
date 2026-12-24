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

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com';
        $loginUrl = $scheme . $host . appBasePath() . '/login';
        $platformUrl = $scheme . $host . appBasePath() . '/platform/dashboard';

        $adminFullName = trim("{$firstName} {$lastName}");
        $eName = htmlspecialchars($adminFullName, ENT_QUOTES, 'UTF-8');
        $eSoc = htmlspecialchars($societyName, ENT_QUOTES, 'UTF-8');
        $eCode = htmlspecialchars($societyCode, ENT_QUOTES, 'UTF-8');
        $ePlan = htmlspecialchars($planRow['plan_name'], ENT_QUOTES, 'UTF-8');
        $eCycle = htmlspecialchars($billingCycle, ENT_QUOTES, 'UTF-8');
        $eLoc = htmlspecialchars("{$city}, {$state} - {$zip}", ENT_QUOTES, 'UTF-8');
        $eEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $ePhone = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
        $eLogin = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
        $ePlat = htmlspecialchars($platformUrl, ENT_QUOTES, 'UTF-8');

        $paySummaryHtml = $isPaidPlan
            ? "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Payment Status</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:700;color:#047857;'>Paid &mdash; &#8377;" . number_format((float)$planPrice, 2) . " (Razorpay)</td></tr>"
              . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Invoice Number</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-family:monospace;'>" . htmlspecialchars((string)($invNo ?? ''), ENT_QUOTES, 'UTF-8') . "</td></tr>"
              . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Razorpay Payment ID</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-family:monospace;'>" . htmlspecialchars((string)$rzpPaymentId, ENT_QUOTES, 'UTF-8') . "</td></tr>"
            : "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Payment Status</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:700;color:#047857;'>Free Tier Activated (&#8377;0.00)</td></tr>";

        $adminHtml = "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:24px;color:#0f172a;'>"
            . "<div style='max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>"
            . "<div style='background:#0f172a;color:#ffffff;padding:20px 24px;'>"
            . "<div style='font-size:20px;font-weight:700;'>SecureGate</div>"
            . "<div style='font-size:12px;color:#cbd5e1;margin-top:2px;'>Society Security &amp; Community Platform</div>"
            . "</div>"
            . "<div style='padding:24px;font-size:14px;line-height:1.6;'>"
            . "<p style='margin-top:0;'>Dear <strong>{$eName}</strong>,</p>"
            . "<p>Welcome to <strong>SecureGate</strong>! Your society workspace has been successfully created and activated.</p>"
            . "<table style='width:100%;border-collapse:collapse;margin:16px 0;font-size:13px;border:1px solid #e2e8f0;'>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;width:40%;'>Society Name</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:700;'>{$eSoc}</td></tr>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Unique Society Code</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-family:monospace;font-weight:700;color:#1e3a8a;'>{$eCode}</td></tr>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Location</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;'>{$eLoc}</td></tr>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Selected Plan</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:700;'>{$ePlan} ({$eCycle})</td></tr>"
            . $paySummaryHtml
            . "<tr><td style='padding:8px 12px;color:#64748b;'>Admin Login Email</td><td style='padding:8px 12px;'>{$eEmail}</td></tr>"
            . "</table>"
            . "<p style='margin:16px 0;'>Share your Unique Society Code (<strong>{$eCode}</strong>) with your residents and security guards so they can register under your society.</p>"
            . "<p style='margin:20px 0;'><a href='{$eLogin}' style='display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;padding:10px 20px;border-radius:8px;font-weight:700;font-size:13px;'>Sign In to Admin Portal &rarr;</a></p>"
            . "<p style='font-size:12px;color:#64748b;margin-bottom:0;'>Need help? Contact us at developer@nexaquare.com.</p>"
            . "</div></div></div>";

        $mailResult = sendEmailMessage($email, $adminFullName, "Welcome to SecureGate — {$societyName} ({$societyCode})", $adminHtml, true, 'onboarding');
        logAudit($conn, $newSocId, $newAdminId, 'EMAIL_ONBOARDING_ADMIN', 'email', $newAdminId, ['to' => $email, 'status' => $mailResult['status'] ?? 'Unknown', 'detail' => $mailResult['detail'] ?? '']);

        // Notify Platform Developer(s) of new society onboarding
        $devEmails = $conn->query("SELECT email FROM sms_users WHERE is_platform_admin = 1 AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $fallbackDev = trim((string)envValue('PLATFORM_ADMIN_EMAIL', 'developer@nexaquare.com'));
        if (empty($devEmails) && $fallbackDev !== '') {
            $devEmails = [$fallbackDev];
        }
        $devHtml = "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:24px;color:#0f172a;'>"
            . "<div style='max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>"
            . "<div style='background:#1e3a8a;color:#ffffff;padding:18px 24px;'>"
            . "<div style='font-size:18px;font-weight:700;'>New Society Onboarded — SecureGate SaaS</div>"
            . "<div style='font-size:12px;color:#dbeafe;margin-top:2px;'>Timestamp (IST): " . date('d M Y, h:i A') . "</div>"
            . "</div>"
            . "<div style='padding:24px;font-size:14px;line-height:1.6;'>"
            . "<table style='width:100%;border-collapse:collapse;font-size:13px;border:1px solid #e2e8f0;'>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;width:40%;'>Society ID &amp; Name</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:700;'>#{$newSocId} &mdash; {$eSoc} ({$eCode})</td></tr>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Location</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;'>{$eLoc}</td></tr>"
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Plan &amp; Cycle</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;font-weight:700;'>{$ePlan} ({$eCycle})</td></tr>"
            . $paySummaryHtml
            . "<tr><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;'>Society Admin</td><td style='padding:8px 12px;border-bottom:1px solid #e2e8f0;'>{$eName} ({$eEmail})</td></tr>"
            . "<tr><td style='padding:8px 12px;color:#64748b;'>Admin Phone</td><td style='padding:8px 12px;'>{$ePhone}</td></tr>"
            . "</table>"
            . "<p style='margin:20px 0 0;'><a href='{$ePlat}' style='display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:700;font-size:13px;'>Open Developer Console &rarr;</a></p>"
            . "</div></div></div>";
        foreach (array_unique($devEmails) as $devEm) {
            if (filter_var((string)$devEm, FILTER_VALIDATE_EMAIL)) {
                sendEmailMessage((string)$devEm, 'Platform Developer', "[SecureGate] New Society: {$societyName} ({$planRow['plan_name']})", $devHtml, true, 'onboarding');
            }
        }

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
