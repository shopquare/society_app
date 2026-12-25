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
