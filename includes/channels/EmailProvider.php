<?php
// includes/channels/EmailProvider.php
// Outbound SMTP (Authenticated SSL/TLS) & Shared-Hosting Email Dispatch Adapter

function sendSmtpEmail(
    string $host,
    int $port,
    string $user,
    string $pass,
    string $fromEmail,
    string $toEmail,
    string $subject,
    string $body,
    bool $isHtml = false,
    string $encryption = 'ssl'
): array {
    $enc = strtolower(trim($encryption));
    $target = ($enc === 'ssl' || $port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($target, $errno, $errstr, 12);
    if (!$fp) {
        return ['status' => 'Failed', 'detail' => "SMTP connect failed ({$errno}): {$errstr}"];
    }
    stream_set_timeout($fp, 12);

    $readResp = static function ($sock): array {
        $lines = '';
        while (($line = fgets($sock, 515)) !== false) {
            $lines .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int)substr(trim($lines), 0, 3);
        return [$code, trim($lines)];
    };

    $sendCmd = static function ($sock, string $cmd) use ($readResp): array {
        fwrite($sock, $cmd . "\r\n");
        return $readResp($sock);
    };

    [$code, $msg] = $readResp($fp);
    if ($code !== 220) {
        fclose($fp);
        return ['status' => 'Failed', 'detail' => "SMTP greeting error ({$code}): {$msg}"];
    }

    $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com')) ?: 'localhost';
    [$code, $msg] = $sendCmd($fp, "EHLO {$ehloHost}");
    if ($code !== 250) {
        fclose($fp);
        return ['status' => 'Failed', 'detail' => "SMTP EHLO failed ({$code}): {$msg}"];
    }

    if ($enc === 'tls' && $port !== 465) {
        [$code, $msg] = $sendCmd($fp, 'STARTTLS');
        if ($code !== 220) {
            fclose($fp);
            return ['status' => 'Failed', 'detail' => "SMTP STARTTLS failed ({$code}): {$msg}"];
        }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp);
            return ['status' => 'Failed', 'detail' => 'SMTP TLS handshake failed'];
        }
        [$code, $msg] = $sendCmd($fp, "EHLO {$ehloHost}");
        if ($code !== 250) {
            fclose($fp);
            return ['status' => 'Failed', 'detail' => "SMTP EHLO after TLS failed ({$code}): {$msg}"];
        }
    }

    if ($user !== '' && $pass !== '') {
        [$code, $msg] = $sendCmd($fp, 'AUTH LOGIN');
        if ($code !== 334) {
            fclose($fp);
            return ['status' => 'Failed', 'detail' => "SMTP AUTH LOGIN failed ({$code}): {$msg}"];
        }
        [$code, $msg] = $sendCmd($fp, base64_encode($user));
        if ($code !== 334) {
            fclose($fp);
            return ['status' => 'Failed', 'detail' => "SMTP username rejected ({$code}): {$msg}"];
        }
        [$code, $msg] = $sendCmd($fp, base64_encode($pass));
        if ($code !== 235) {
            fclose($fp);
            return ['status' => 'Failed', 'detail' => "SMTP password rejected ({$code}): {$msg}"];
        }
    }

    [$code, $msg] = $sendCmd($fp, "MAIL FROM:<{$fromEmail}>");
    if ($code !== 250) {
        fclose($fp);
        return ['status' => 'Failed', 'detail' => "SMTP MAIL FROM failed ({$code}): {$msg}"];
    }

    [$code, $msg] = $sendCmd($fp, "RCPT TO:<{$toEmail}>");
    if (!in_array($code, [250, 251], true)) {
        fclose($fp);
        return ['status' => 'Failed', 'detail' => "SMTP RCPT TO failed ({$code}): {$msg}"];
    }

    [$code, $msg] = $sendCmd($fp, 'DATA');
    if ($code !== 354) {
        fclose($fp);
        return ['status' => 'Failed', 'detail' => "SMTP DATA failed ({$code}): {$msg}"];
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $contentType = $isHtml ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8';
    $rawHeaders = implode("\r\n", [
        "From: SecureGate <{$fromEmail}>",
        "To: <{$toEmail}>",
        "Reply-To: {$fromEmail}",
        "Subject: {$encodedSubject}",
        'MIME-Version: 1.0',
        "Content-Type: {$contentType}",
        'Content-Transfer-Encoding: base64',
        'Date: ' . date('r')
    ]);
    $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
    $normalizedBody = str_replace("\n", "\r\n", $normalizedBody);
    $encodedBody = rtrim(chunk_split(base64_encode($normalizedBody), 76, "\r\n"));

    fwrite($fp, $rawHeaders . "\r\n\r\n" . $encodedBody . "\r\n.\r\n");
    [$code, $msg] = $readResp($fp);
    $sendCmd($fp, 'QUIT');
    fclose($fp);

    if ($code === 250) {
        return ['status' => 'Sent', 'detail' => 'Email delivered via authenticated SMTP'];
    }
    return ['status' => 'Failed', 'detail' => "SMTP send rejected ({$code}): {$msg}"];
}

function resolveEmailSenderConfig(?string $category = null): array {
    $cat = strtolower(trim((string)$category));
    $bucket = '';
    if (in_array($cat, ['onboarding', 'auth', 'welcome'], true)) {
        $bucket = 'ONBOARDING';
    } elseif (in_array($cat, ['payment_reminder', 'billing', 'saas', 'invoice'], true)) {
        $bucket = 'BILLING';
    } elseif (in_array($cat, ['emergency_sos', 'security_alert', 'visitor_arrival', 'gate_handover', 'emergency_broadcast', 'security'], true)) {
        $bucket = 'SECURITY';
    } elseif (in_array($cat, ['complaint_update', 'support', 'ticket'], true)) {
        $bucket = 'SUPPORT';
    } elseif (in_array($cat, ['society_notice', 'event_announcement', 'poll_reminder', 'facility_booking', 'marketplace_alert', 'notices'], true)) {
        $bucket = 'NOTICES';
    }

    $smtpUser = trim((string)envValue('SMTP_USER', ''));
    $smtpPass = (string)envValue('SMTP_PASS', '');
    $fromEmail = trim((string)envValue('SMTP_FROM', $smtpUser ?: 'noreply@nexaquare.com'));

    if ($bucket !== '') {
        $bUser = trim((string)envValue("SMTP_USER_{$bucket}", ''));
        $bPass = (string)envValue("SMTP_PASS_{$bucket}", '');
        $bFrom = trim((string)envValue("SMTP_FROM_{$bucket}", ''));
        if ($bUser !== '') $smtpUser = $bUser;
        if ($bPass !== '') $smtpPass = $bPass;
        if ($bFrom !== '') $fromEmail = $bFrom;
    }

    return [
        'user' => $smtpUser,
        'pass' => $smtpPass,
        'from' => $fromEmail ?: ($smtpUser ?: 'noreply@nexaquare.com'),
    ];
}

function sendEmailMessage(string $toEmail, string $toName, string $subject, string $body, bool $isHtml = false, ?string $category = null): array {
    $toEmail = trim($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['status' => 'Failed', 'detail' => 'Invalid recipient email address'];
    }

    $smtpHost = trim((string)envValue('SMTP_HOST', ''));
    $smtpPort = (int)envValue('SMTP_PORT', '465');
    $smtpEnc = trim((string)envValue('SMTP_ENCRYPTION', 'ssl'));
    $sender = resolveEmailSenderConfig($category);
    $smtpUser = $sender['user'];
    $smtpPass = $sender['pass'];
    $fromEmail = $sender['from'];
    $appEnv = strtolower(trim((string)envValue('APP_ENV', 'local')));

    $formattedBody = $isHtml
        ? $body
        : ("Hello " . ($toName ?: 'Resident') . ",\r\n\r\n" . $body . "\r\n\r\n-- SecureGate Notification Service");

    if ($smtpHost !== '') {
        $res = sendSmtpEmail($smtpHost, $smtpPort > 0 ? $smtpPort : 465, $smtpUser, $smtpPass, $fromEmail, $toEmail, $subject, $formattedBody, $isHtml, $smtpEnc);
        if ($res['status'] !== 'Sent') {
            error_log('EmailProvider SMTP error: ' . ($res['detail'] ?? 'unknown'));
        }
        return $res;
    }

    if ($appEnv !== 'production') {
        return ['status' => 'Skipped', 'detail' => 'SMTP_HOST unconfigured (sandbox dry-run OK for ' . $toEmail . ')'];
    }

    $contentType = $isHtml ? 'text/html; charset=UTF-8' : 'text/plain; charset=UTF-8';
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: ' . $contentType,
        'From: SecureGate <' . $fromEmail . '>',
        'Reply-To: ' . $fromEmail
    ];

    $ok = @mail($toEmail, $subject, $formattedBody, implode("\r\n", $headers));
    if ($ok) {
        return ['status' => 'Sent', 'detail' => 'Email handed off via PHP mail()'];
    }
    error_log('EmailProvider mail() failed for ' . $toEmail);
    return ['status' => 'Failed', 'detail' => 'PHP mail() rejected message; configure SMTP_HOST/SMTP_USER/SMTP_PASS in .env'];
}

/**
 * Sends a mobile-responsive HTML SaaS subscription invoice / payment receipt email via the 'billing' bucket.
 */
function sendSaasInvoiceEmail(array $inv, string $toEmail, string $toName = 'Society Admin'): array {
    $eName = htmlspecialchars($toName ?: 'Society Admin', ENT_QUOTES, 'UTF-8');
    $eSoc = htmlspecialchars((string)($inv['society_name'] ?? 'Society'), ENT_QUOTES, 'UTF-8');
    $eInvNo = htmlspecialchars((string)($inv['invoice_number'] ?? ''), ENT_QUOTES, 'UTF-8');
    $ePeriod = htmlspecialchars((string)($inv['billing_period'] ?? 'Subscription'), ENT_QUOTES, 'UTF-8');
    $eAmt = number_format((float)($inv['amount'] ?? 0), 2);
    $eRef = htmlspecialchars((string)($inv['payment_ref'] ?? 'Verified'), ENT_QUOTES, 'UTF-8');
    $eStatus = htmlspecialchars((string)($inv['status'] ?? 'Paid'), ENT_QUOTES, 'UTF-8');
    $eDate = htmlspecialchars((string)($inv['paid_at'] ?? date('d M Y, h:i A')), ENT_QUOTES, 'UTF-8');

    $tdL = "padding:9px 10px;border-bottom:1px solid #e2e8f0;color:#64748b;width:38%;vertical-align:top;word-wrap:break-word;";
    $tdV = "padding:9px 10px;border-bottom:1px solid #e2e8f0;width:62%;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;";

    $html = "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:12px;color:#0f172a;margin:0;'>\n"
        . "<div style='max-width:600px;width:100%;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>\n"
        . "<div style='background:#0f172a;color:#ffffff;padding:18px 20px;'>\n"
        . "<div style='font-size:19px;font-weight:700;'>SecureGate Billing &amp; Invoice</div>\n"
        . "<div style='font-size:12px;color:#cbd5e1;margin-top:2px;'>Invoice #{$eInvNo}</div>\n"
        . "</div>\n"
        . "<div style='padding:18px 16px;font-size:14px;line-height:1.5;'>\n"
        . "<p style='margin-top:0;'>Dear <strong>{$eName}</strong>,</p>\n"
        . "<p>Thank you for your payment. Here is the official SaaS subscription invoice receipt for <strong>{$eSoc}</strong>.</p>\n"
        . "<table style='width:100%;table-layout:fixed;border-collapse:collapse;margin:16px 0;font-size:13px;border:1px solid #e2e8f0;'>\n"
        . "<tr><td style='{$tdL}'>Invoice No</td><td style='{$tdV}font-family:monospace;font-weight:700;'>{$eInvNo}</td></tr>\n"
        . "<tr><td style='{$tdL}'>Society</td><td style='{$tdV}font-weight:700;'>{$eSoc}</td></tr>\n"
        . "<tr><td style='{$tdL}'>Plan / Period</td><td style='{$tdV}'>{$ePeriod}</td></tr>\n"
        . "<tr><td style='{$tdL}'>Amount Paid</td><td style='{$tdV}font-weight:700;color:#047857;'>&#8377;{$eAmt}</td></tr>\n"
        . "<tr><td style='{$tdL}'>Status</td><td style='{$tdV}font-weight:700;color:#047857;'>{$eStatus}</td></tr>\n"
        . "<tr><td style='{$tdL}'>Payment Ref</td><td style='{$tdV}font-family:monospace;'>{$eRef}</td></tr>\n"
        . "<tr><td style='padding:9px 10px;color:#64748b;width:38%;vertical-align:top;'>Paid On (IST)</td><td style='padding:9px 10px;width:62%;'>{$eDate}</td></tr>\n"
        . "</table>\n"
        . "<p style='font-size:12px;color:#64748b;margin-bottom:0;'>For billing queries, reply to this email or contact developer@nexaquare.com.</p>\n"
        . "</div></div></div>";

    return sendEmailMessage($toEmail, $toName, "Invoice #{$inv['invoice_number']} — SecureGate ({$inv['society_name']})", $html, true, 'billing');
}

/**
 * Sends SaaS subscription renewal reminder or expired follow-up email to Society Admin.
 */
function sendSaasRenewalNoticeEmail(array $info, string $toEmail, string $toName = 'Society Admin'): array {
    $kind = (string)($info['kind'] ?? 'expiring_soon');
    $socName = (string)($info['society_name'] ?? 'Your Society');
    $planName = (string)($info['plan_name'] ?? 'Subscription');
    $expiryStr = (string)($info['expires_at_display'] ?? '');
    $portalUrl = (string)($info['portal_url'] ?? 'https://society.nexaquare.com/admin/dashboard');

    if ($kind === 'expired_followup_2') {
        $subject = "Final Reminder: {$socName} Subscription Expired — Renew Now";
        $title = 'Final Subscription Expiry Reminder';
        $subtitle = 'Follow-up 2 of 2 • Action Required';
        $intro = "This is a final reminder that {$socName}'s {$planName} subscription has expired. Please renew or upgrade from your Admin Dashboard to restore full features and avoid resident access suspension.";
    } elseif ($kind === 'expired_followup_1') {
        $subject = "Action Required: {$socName} Subscription Has Expired";
        $title = 'Subscription Expired';
        $subtitle = 'Follow-up 1 of 2 • Renewal Required';
        $intro = "{$socName}'s {$planName} subscription expired on {$expiryStr}. Please renew or upgrade your plan on the Admin Dashboard to keep all society features active.";
    } else {
        $daysLeft = max(1, (int)($info['days_left'] ?? 1));
        $subject = "Renewal Reminder: {$socName} Plan Expires in {$daysLeft} Day(s)";
        $title = 'Subscription Renewal Reminder';
        $subtitle = "Expires in {$daysLeft} Day(s)";
        $intro = "{$socName}'s {$planName} subscription is about to expire on {$expiryStr}. Renew now from your Admin Dashboard to ensure uninterrupted service.";
    }

    $html = buildSecureGateEmailHtml(
        $title,
        $subtitle,
        'Hello ' . ($toName ?: 'Society Admin') . ',',
        $intro,
        [
            'Society' => $socName,
            'Current Plan' => $planName . (!empty($info['billing_cycle']) ? " ({$info['billing_cycle']})" : ''),
            'Expiry Date (IST)' => $expiryStr,
            'Status' => (string)($info['status_label'] ?? 'Renewal Due'),
        ],
        'Renew / Upgrade Plan →',
        $portalUrl,
        'You can renew instantly via Razorpay from your Admin Dashboard.'
    );

    return sendEmailMessage($toEmail, $toName, $subject, $html, true, 'billing');
}

/**
 * Builds a mobile-responsive HTML email using SecureGate's standard card layout.
 */
function buildSecureGateEmailHtml(
    string $title,
    string $subtitle,
    string $greeting,
    string $intro,
    array $rows,
    string $ctaText = '',
    string $ctaUrl = '',
    string $footer = 'Need help? Contact your society administrator or developer@nexaquare.com.'
): string {
    $eTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $eSub = htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8');
    $eGreet = htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8');
    $eIntro = htmlspecialchars($intro, ENT_QUOTES, 'UTF-8');
    $eFooter = htmlspecialchars($footer, ENT_QUOTES, 'UTF-8');

    $tdL = "padding:9px 10px;border-bottom:1px solid #e2e8f0;color:#64748b;width:38%;vertical-align:top;word-wrap:break-word;";
    $tdV = "padding:9px 10px;border-bottom:1px solid #e2e8f0;width:62%;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;";

    $rowsHtml = '';
    $total = count($rows);
    $idx = 0;
    foreach ($rows as $label => $val) {
        $idx++;
        $isLast = ($idx === $total);
        $lStyle = $isLast ? "padding:9px 10px;color:#64748b;width:38%;vertical-align:top;word-wrap:break-word;" : $tdL;
        $vStyle = $isLast ? "padding:9px 10px;width:62%;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;" : $tdV;
        $eL = htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8');
        $eV = htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
        $rowsHtml .= "<tr><td style='{$lStyle}'>{$eL}</td><td style='{$vStyle}font-weight:600;'>{$eV}</td></tr>\n";
    }

    $ctaHtml = ($ctaText !== '' && $ctaUrl !== '')
        ? "<p style='margin:20px 0;'><a href='" . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . "' style='display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;padding:11px 18px;border-radius:8px;font-weight:700;font-size:13px;'>" . htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8') . "</a></p>\n"
        : '';

    return "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:12px;color:#0f172a;margin:0;'>\n"
        . "<div style='max-width:600px;width:100%;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>\n"
        . "<div style='background:#0f172a;color:#ffffff;padding:18px 20px;'>\n"
        . "<div style='font-size:19px;font-weight:700;'>{$eTitle}</div>\n"
        . "<div style='font-size:12px;color:#cbd5e1;margin-top:2px;'>{$eSub}</div>\n"
        . "</div>\n"
        . "<div style='padding:18px 16px;font-size:14px;line-height:1.5;'>\n"
        . "<p style='margin-top:0;'><strong>{$eGreet}</strong></p>\n"
        . "<p>{$eIntro}</p>\n"
        . "<table style='width:100%;table-layout:fixed;border-collapse:collapse;margin:16px 0;font-size:13px;border:1px solid #e2e8f0;'>\n"
        . $rowsHtml
        . "</table>\n"
        . $ctaHtml
        . "<p style='font-size:12px;color:#64748b;margin-bottom:0;'>{$eFooter}</p>\n"
        . "</div></div></div>";
}
