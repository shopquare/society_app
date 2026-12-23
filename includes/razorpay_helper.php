<?php
// includes/razorpay_helper.php
// Multi-Tenant Razorpay Helper:
//   - Platform/Developer Razorpay (.env): used for SaaS Subscription Invoices (sms_saas_invoices)
//   - Society Razorpay (sms_societies): used for Resident Maintenance Bills (sms_invoices)

function ensureSocietyRazorpayColumns(PDO $conn): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        $col = $conn->query("SHOW COLUMNS FROM sms_societies LIKE 'razorpay_key_id'")->fetch();
        if (!$col) {
            $conn->exec("ALTER TABLE sms_societies ADD COLUMN razorpay_key_id VARCHAR(100) NULL AFTER zip_code, ADD COLUMN razorpay_key_secret_enc TEXT NULL AFTER razorpay_key_id");
        }
    } catch (Throwable $e) {
        error_log('ensureSocietyRazorpayColumns notice: ' . $e->getMessage());
    }
}

function getRazorpayEncKey(): string {
    $appKey = (string)envValue('APP_KEY', '');
    if ($appKey === '') {
        $appKey = (string)envValue('DB_PASS', 'securegate-rzp-key');
    }
    return hash('sha256', 'rzp|' . $appKey, true);
}

function encryptSocietySecret(string $plain): string {
    if ($plain === '') {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', getRazorpayEncKey(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Unable to encrypt Razorpay secret.');
    }
    return base64_encode($iv . $tag . $cipher);
}

function decryptSocietySecret(string $encoded): string {
    if ($encoded === '') {
        return '';
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', getRazorpayEncKey(), OPENSSL_RAW_DATA, $iv, $tag);
    return ($plain === false) ? '' : $plain;
}

/**
 * Platform / Developer Razorpay credentials (from .env) for SaaS subscription billing.
 */
function getPlatformRazorpayCredentials(): array {
    $keyId = trim((string)envValue('RAZORPAY_KEY_ID', ''));
    $keySecret = trim((string)envValue('RAZORPAY_KEY_SECRET', ''));
    return [
        'scope' => 'saas',
        'key_id' => $keyId,
        'key_secret' => $keySecret,
        'configured' => ($keyId !== '' && $keySecret !== '' && !str_starts_with($keyId, 'REPLACE_')),
    ];
}

/**
 * Per-Society Razorpay credentials (from sms_societies) for Resident Maintenance Bills.
 * Never falls back to Platform .env keys so society funds stay isolated.
 */
function getSocietyRazorpayCredentials(PDO $conn, int $societyId): array {
    ensureSocietyRazorpayColumns($conn);
    $stmt = $conn->prepare("SELECT razorpay_key_id, razorpay_key_secret_enc FROM sms_societies WHERE id = :sid LIMIT 1");
    $stmt->execute([':sid' => $societyId]);
    $row = $stmt->fetch();
    $keyId = trim((string)($row['razorpay_key_id'] ?? ''));
    $keySecret = decryptSocietySecret((string)($row['razorpay_key_secret_enc'] ?? ''));
    return [
        'scope' => 'society',
        'key_id' => $keyId,
        'key_secret' => $keySecret,
        'configured' => ($keyId !== '' && $keySecret !== ''),
    ];
}

function createRazorpayOrder(array $creds, float $amountInr, string $receipt, array $notes = []): array {
    if (empty($creds['configured'])) {
        throw new RuntimeException('Razorpay gateway keys are not configured for this account.');
    }

    $amountPaise = (int)round($amountInr * 100);
    if ($amountPaise < 100) {
        throw new InvalidArgumentException('Minimum online payment amount is Rs. 1.00.');
    }

    $payload = json_encode([
        'amount' => $amountPaise,
        'currency' => 'INR',
        'receipt' => substr($receipt, 0, 40),
        'payment_capture' => 1,
        'notes' => $notes,
    ]);

    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_USERPWD => $creds['key_id'] . ':' . $creds['key_secret'],
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
        error_log("Razorpay order creation failed (HTTP {$httpCode}): {$curlErr} {$raw}");
        throw new RuntimeException('Unable to initiate Razorpay checkout order.');
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['id'])) {
        throw new RuntimeException('Invalid response received from Razorpay.');
    }

    return [
        'order_id' => (string)$decoded['id'],
        'amount_paise' => $amountPaise,
        'currency' => 'INR',
        'key_id' => $creds['key_id'],
        'receipt' => $receipt,
    ];
}

function verifyRazorpaySignature(array $creds, string $orderId, string $paymentId, string $signature): bool {
    if (empty($creds['configured']) || $orderId === '' || $paymentId === '' || $signature === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $creds['key_secret']);
    return hash_equals($expected, $signature);
}
