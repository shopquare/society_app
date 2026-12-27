<?php
// api/register_society.php
// Self-Service SaaS Tenant Onboarding: Create New Society + Initial Super Admin + Subscription Plan

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';
require_once __DIR__ . '/../includes/razorpay_helper.php';
require_once __DIR__ . '/../includes/saas_guard.php';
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
            // Server-side verification directly against Razorpay API (C2)
            $rzpOrder = fetchRazorpayOrder($platformCreds, $rzpOrderId);
            $rzpPayment = fetchRazorpayPayment($platformCreds, $rzpPaymentId);
            $expectedPaise = (int)round($planPrice * 100);
            $orderNotes = is_array($rzpOrder['notes'] ?? null) ? $rzpOrder['notes'] : [];
            if (
                ($rzpPayment['order_id'] ?? '') !== $rzpOrderId ||
                strtoupper((string)($rzpPayment['currency'] ?? '')) !== 'INR' ||
                ($rzpPayment['status'] ?? '') !== 'captured' ||
                (int)($rzpPayment['amount'] ?? 0) !== $expectedPaise ||
                (int)($rzpOrder['amount'] ?? 0) !== $expectedPaise ||
                ($orderNotes['scope'] ?? '') !== 'saas_signup' ||
                (int)($orderNotes['plan_id'] ?? 0) !== $planId ||
                ($orderNotes['billing_cycle'] ?? '') !== $billingCycle ||
                strtoupper((string)($orderNotes['society_code'] ?? '')) !== $societyCode
            ) {
                jsonError('Payment verification failed: amount, plan, or billing cycle mismatch.', 403);
            }
        }

        $conn->beginTransaction();

        if ($isPaidPlan) {
            $refChk = $conn->prepare("SELECT id FROM sms_saas_invoices WHERE payment_ref = :pref LIMIT 1 FOR UPDATE");
            $refChk->execute([':pref' => $rzpPaymentId]);
            if ($refChk->fetch()) {
                $conn->rollBack();
                jsonError('This Razorpay payment reference has already been redeemed.', 409);
            }
        }

        $socStatus = 'Active';
        $subDays = $isPaidPlan ? (($billingCycle === 'Annual') ? 365 : 30) : 3650;
        $subWin = computeSubscriptionWindowMs($subDays);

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
            "INSERT INTO sms_society_subscriptions (society_id, plan_id, billing_cycle, status, starts_at, expires_at, grace_until, starts_at_ms, expires_at_ms, grace_until_ms)
             VALUES (:sid, :pid, :cyc, 'Active', :sa, :exp, :gr, :sams, :expms, :grms)"
        )->execute([
            ':sid' => $newSocId, ':pid' => $planId, ':cyc' => $billingCycle,
            ':sa' => $subWin['starts_at'], ':exp' => $subWin['expires_at'], ':gr' => $subWin['grace_until'],
            ':sams' => $subWin['starts_at_ms'], ':expms' => $subWin['expires_at_ms'], ':grms' => $subWin['grace_until_ms'],
        ]);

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

        $tdL = "padding:9px 10px;border-bottom:1px solid #e2e8f0;color:#64748b;width:38%;vertical-align:top;word-wrap:break-word;";
        $tdV = "padding:9px 10px;border-bottom:1px solid #e2e8f0;width:62%;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;";

        $paySummaryHtml = $isPaidPlan
            ? "<tr><td style='{$tdL}'>Payment Status</td><td style='{$tdV}font-weight:700;color:#047857;'>Paid &mdash; &#8377;" . number_format((float)$planPrice, 2) . " (Razorpay)</td></tr>\n"
              . "<tr><td style='{$tdL}'>Invoice No</td><td style='{$tdV}font-family:monospace;'>" . htmlspecialchars((string)($invNo ?? ''), ENT_QUOTES, 'UTF-8') . "</td></tr>\n"
              . "<tr><td style='{$tdL}'>Payment ID</td><td style='{$tdV}font-family:monospace;'>" . htmlspecialchars((string)$rzpPaymentId, ENT_QUOTES, 'UTF-8') . "</td></tr>\n"
            : "<tr><td style='{$tdL}'>Payment Status</td><td style='{$tdV}font-weight:700;color:#047857;'>Free Tier (&#8377;0.00)</td></tr>\n";

        $adminHtml = "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:12px;color:#0f172a;margin:0;'>\n"
            . "<div style='max-width:600px;width:100%;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>\n"
            . "<div style='background:#0f172a;color:#ffffff;padding:18px 20px;'>\n"
            . "<div style='font-size:20px;font-weight:700;'>SecureGate</div>\n"
            . "<div style='font-size:12px;color:#cbd5e1;margin-top:2px;'>Society Security &amp; Community Platform</div>\n"
            . "</div>\n"
            . "<div style='padding:18px 16px;font-size:14px;line-height:1.5;'>\n"
            . "<p style='margin-top:0;'>Dear <strong>{$eName}</strong>,</p>\n"
            . "<p>Welcome to <strong>SecureGate</strong>! Your society workspace has been successfully created and activated.</p>\n"
            . "<table style='width:100%;table-layout:fixed;border-collapse:collapse;margin:16px 0;font-size:13px;border:1px solid #e2e8f0;'>\n"
            . "<tr><td style='{$tdL}'>Society Name</td><td style='{$tdV}font-weight:700;'>{$eSoc}</td></tr>\n"
            . "<tr><td style='{$tdL}'>Society Code</td><td style='{$tdV}font-family:monospace;font-weight:700;color:#1e3a8a;'>{$eCode}</td></tr>\n"
            . "<tr><td style='{$tdL}'>Location</td><td style='{$tdV}'>{$eLoc}</td></tr>\n"
            . "<tr><td style='{$tdL}'>Selected Plan</td><td style='{$tdV}font-weight:700;'>{$ePlan} ({$eCycle})</td></tr>\n"
            . $paySummaryHtml
            . "<tr><td style='padding:9px 10px;color:#64748b;width:38%;vertical-align:top;'>Admin Email</td><td style='padding:9px 10px;width:62%;word-wrap:break-word;overflow-wrap:anywhere;'>{$eEmail}</td></tr>\n"
            . "</table>\n"
            . "<p style='margin:16px 0;'>Share your Unique Society Code (<strong>{$eCode}</strong>) with your residents and security guards so they can register under your society.</p>\n"
            . "<p style='margin:20px 0;'><a href='{$eLogin}' style='display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;padding:11px 18px;border-radius:8px;font-weight:700;font-size:13px;'>Sign In to Admin Portal &rarr;</a></p>\n"
            . "<p style='font-size:12px;color:#64748b;margin-bottom:0;'>Need help? Contact us at developer@nexaquare.com.</p>\n"
            . "</div></div></div>";

        $mailResult = sendEmailMessage($email, $adminFullName, "Welcome to SecureGate — {$societyName} ({$societyCode})", $adminHtml, true, 'onboarding');
        logAudit($conn, $newSocId, $newAdminId, 'EMAIL_ONBOARDING_ADMIN', 'email', $newAdminId, ['to' => $email, 'status' => $mailResult['status'] ?? 'Unknown', 'detail' => $mailResult['detail'] ?? '']);

        if ($isPaidPlan && !empty($invNo)) {
            $invMailRes = sendSaasInvoiceEmail([
                'invoice_number' => $invNo,
                'society_name' => $societyName,
                'billing_period' => "{$billingCycle} ({$planRow['plan_name']})",
                'amount' => $planPrice,
                'status' => 'Paid',
                'payment_ref' => $rzpPaymentId,
                'paid_at' => date('d M Y, h:i A'),
            ], $email, $adminFullName);
            logAudit($conn, $newSocId, $newAdminId, 'EMAIL_SAAS_INVOICE', 'email', $newAdminId, ['to' => $email, 'invoice' => $invNo, 'status' => $invMailRes['status'] ?? 'Unknown']);
        }

        // Notify Platform Developer(s) of new society onboarding
        $devEmails = $conn->query("SELECT email FROM sms_users WHERE is_platform_admin = 1 AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $fallbackDev = trim((string)envValue('PLATFORM_ADMIN_EMAIL', 'developer@nexaquare.com'));
        if (empty($devEmails) && $fallbackDev !== '') {
            $devEmails = [$fallbackDev];
        }
        $devHtml = "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:12px;color:#0f172a;margin:0;'>\n"
            . "<div style='max-width:600px;width:100%;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>\n"
            . "<div style='background:#1e3a8a;color:#ffffff;padding:16px 20px;'>\n"
            . "<div style='font-size:17px;font-weight:700;'>New Society Onboarded &mdash; SecureGate</div>\n"
            . "<div style='font-size:12px;color:#dbeafe;margin-top:2px;'>IST: " . date('d M Y, h:i A') . "</div>\n"
            . "</div>\n"
            . "<div style='padding:18px 16px;font-size:14px;line-height:1.5;'>\n"
            . "<table style='width:100%;table-layout:fixed;border-collapse:collapse;font-size:13px;border:1px solid #e2e8f0;'>\n"
            . "<tr><td style='{$tdL}'>Society</td><td style='{$tdV}font-weight:700;'>#{$newSocId} &mdash; {$eSoc} ({$eCode})</td></tr>\n"
            . "<tr><td style='{$tdL}'>Location</td><td style='{$tdV}'>{$eLoc}</td></tr>\n"
            . "<tr><td style='{$tdL}'>Plan &amp; Cycle</td><td style='{$tdV}font-weight:700;'>{$ePlan} ({$eCycle})</td></tr>\n"
            . $paySummaryHtml
            . "<tr><td style='{$tdL}'>Society Admin</td><td style='{$tdV}'>{$eName}<br>{$eEmail}</td></tr>\n"
            . "<tr><td style='padding:9px 10px;color:#64748b;width:38%;vertical-align:top;'>Admin Phone</td><td style='padding:9px 10px;width:62%;'>{$ePhone}</td></tr>\n"
            . "</table>\n"
            . "<p style='margin:18px 0 0;'><a href='{$ePlat}' style='display:inline-block;background:#0f172a;color:#ffffff;text-decoration:none;padding:11px 18px;border-radius:8px;font-weight:700;font-size:13px;'>Open Developer Console &rarr;</a></p>\n"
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
