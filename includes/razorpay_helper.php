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
    $appKey = trim((string)(envValue('APP_KEY', '') ?: envValue('APP_SECRET', '')));
    if (strlen($appKey) < 32) {
        throw new RuntimeException('APP_KEY environment variable must be set and at least 32 characters long.');
    }
    if (function_exists('hash_hkdf')) {
        return hash_hkdf('sha256', $appKey, 32, 'razorpay-secret-encryption-v1');
    }
    return hash('sha256', 'rzp|' . $appKey, true);
}

/**
 * Legacy pre-HKDF key derived from the same APP_KEY so existing society secrets remain readable.
 * Never falls back to DB_PASS or any hardcoded string.
 */
function getLegacyRazorpayEncKey(): string {
    $appKey = trim((string)(envValue('APP_KEY', '') ?: envValue('APP_SECRET', '')));
    if (strlen($appKey) < 32) {
        return '';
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

function decryptSocietySecretWithMeta(string $encoded): array {
    if ($encoded === '') {
        return ['plain' => '', 'used_legacy' => false];
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) {
        return ['plain' => '', 'used_legacy' => false];
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);

    // 1. Try current HKDF-derived key
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', getRazorpayEncKey(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($plain !== false) {
        return ['plain' => $plain, 'used_legacy' => false];
    }

    // 2. Fallback to legacy SHA-256('rzp|' . APP_KEY) key for secrets saved prior to HKDF upgrade
    $legacyKey = getLegacyRazorpayEncKey();
    if ($legacyKey !== '') {
        $legacyPlain = openssl_decrypt($cipher, 'aes-256-gcm', $legacyKey, OPENSSL_RAW_DATA, $iv, $tag);
        if ($legacyPlain !== false) {
            return ['plain' => $legacyPlain, 'used_legacy' => true];
        }
    }

    return ['plain' => '', 'used_legacy' => false];
}

function decryptSocietySecret(string $encoded): string {
    return decryptSocietySecretWithMeta($encoded)['plain'];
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
    $dec = decryptSocietySecretWithMeta((string)($row['razorpay_key_secret_enc'] ?? ''));
    $keySecret = $dec['plain'];

    // Transparently re-encrypt legacy SHA-256 ciphertext with HKDF key on first successful read
    if ($keySecret !== '' && !empty($dec['used_legacy'])) {
        try {
            $newEnc = encryptSocietySecret($keySecret);
            $conn->prepare("UPDATE sms_societies SET razorpay_key_secret_enc = :enc WHERE id = :sid")
                ->execute([':enc' => $newEnc, ':sid' => $societyId]);
        } catch (Throwable $reEncEx) {
            error_log('Razorpay secret HKDF re-encryption notice: ' . $reEncEx->getMessage());
        }
    }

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
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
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
    if (!preg_match('/^order_[A-Za-z0-9]+$/', $orderId) || !preg_match('/^pay_[A-Za-z0-9]+$/', $paymentId)) {
        return false;
    }
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $creds['key_secret']);
    return hash_equals($expected, $signature);
}

function razorpayApiGet(array $creds, string $path): array {
    if (empty($creds['configured'])) {
        throw new RuntimeException('Razorpay gateway keys are not configured.');
    }
    $ch = curl_init('https://api.razorpay.com' . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_USERPWD => $creds['key_id'] . ':' . $creds['key_secret'],
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $httpCode < 200 || $httpCode >= 300) {
        error_log("Razorpay GET {$path} failed (HTTP {$httpCode}): {$curlErr}");
        throw new RuntimeException('Unable to verify transaction details with Razorpay.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid response received from Razorpay.');
    }
    return $decoded;
}

function fetchRazorpayOrder(array $creds, string $orderId): array {
    if (!preg_match('/^order_[A-Za-z0-9]+$/', $orderId)) {
        throw new InvalidArgumentException('Invalid Razorpay order ID format.');
    }
    return razorpayApiGet($creds, '/v1/orders/' . rawurlencode($orderId));
}

function fetchRazorpayPayment(array $creds, string $paymentId): array {
    if (!preg_match('/^pay_[A-Za-z0-9]+$/', $paymentId)) {
        throw new InvalidArgumentException('Invalid Razorpay payment ID format.');
    }
    return razorpayApiGet($creds, '/v1/payments/' . rawurlencode($paymentId));
}
