<?php
// includes/fcm_helper.php
// Pure-PHP Firebase Cloud Messaging (FCM HTTP v1) sender using Service Account JWT (RS256)

/**
 * Ensures the sms_fcm_tokens table exists (safe idempotent check).
 */
function ensureFcmTable(PDO $conn): void {
    static $done = false;
    if ($done) return;
    $conn->exec(
        "CREATE TABLE IF NOT EXISTS sms_fcm_tokens (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            society_id INT NOT NULL,
            user_id BIGINT NOT NULL,
            fcm_token VARCHAR(255) NOT NULL,
            platform VARCHAR(20) NOT NULL DEFAULT 'android',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fcm_token (fcm_token),
            INDEX idx_fcm_user (user_id, society_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $done = true;
}

/**
 * Base64URL encode helper for JWT.
 */
function fcmBase64UrlEncode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Obtains a Google OAuth2 access token for FCM v1, cached in memory/temp file for 50 mins.
 */
function getFcmAccessToken(): ?array {
    $projectId = trim((string)envValue('FCM_PROJECT_ID', ''));
    $clientEmail = trim((string)envValue('FCM_CLIENT_EMAIL', ''));
    $privateKeyRaw = (string)envValue('FCM_PRIVATE_KEY', '');
    if ($projectId === '' || $clientEmail === '' || $privateKeyRaw === '') {
        return null;
    }

    $privateKey = str_replace(['\\n', '\n'], "\n", $privateKeyRaw);
    $cacheDir = dirname(__DIR__) . '/logs/cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0700, true);
    }
    $cacheFile = $cacheDir . '/fcm_tok_' . hash('sha256', $clientEmail) . '.json';
    if (is_file($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['access_token']) && ($cached['expires_at'] ?? 0) > time() + 60) {
            return ['project_id' => $projectId, 'access_token' => $cached['access_token']];
        }
    }

    $now = time();
    $header = fcmBase64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = fcmBase64UrlEncode(json_encode([
        'iss' => $clientEmail,
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    ]));

    $signingInput = $header . '.' . $claims;
    $signature = '';
    $ok = @openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
    if (!$ok) {
        error_log('FCM JWT openssl_sign failed');
        return null;
    }
    $jwt = $signingInput . '.' . fcmBase64UrlEncode($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]),
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || !$resp) {
        error_log('FCM OAuth token exchange failed HTTP ' . $httpCode);
        return null;
    }
    $json = json_decode($resp, true);
    $token = $json['access_token'] ?? '';
    if ($token === '') return null;

    @file_put_contents($cacheFile, json_encode([
        'access_token' => $token,
        'expires_at' => $now + (int)($json['expires_in'] ?? 3500),
    ]), LOCK_EX);
    @chmod($cacheFile, 0600);

    return ['project_id' => $projectId, 'access_token' => $token];
}

/**
 * Sends an FCM push to all registered Android tokens for the given user IDs.
 *
 * Defaults to HIGH priority, 60s TTL, data-only payload (preserves Visitor Arrival & SOS loud ring behavior).
 * Pass $options = ['priority' => 'NORMAL'|'HIGH', 'ttl' => '86400s', 'notification' => ['title' => ..., 'body' => ..., 'channel_id' => ...]]
 * for soft OS-managed hybrid notifications (reliable even when killed by OEM battery savers).
 */
function sendFcmPushToUsers(PDO $conn, array $userIds, array $dataPayload, array $options = []): array {
    $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($v) => $v > 0)));
    if (empty($userIds)) {
        return ['sent' => 0, 'failed' => 0, 'no_tokens' => true];
    }

    $auth = getFcmAccessToken();
    if (!$auth) {
        return ['sent' => 0, 'failed' => 0, 'skipped' => 'FCM unconfigured'];
    }

    try {
        ensureFcmTable($conn);
        $ph = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $conn->prepare("SELECT id, fcm_token FROM sms_fcm_tokens WHERE user_id IN ({$ph})");
        $stmt->execute($userIds);
        $tokens = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('FCM token lookup error: ' . $e->getMessage());
        return ['sent' => 0, 'failed' => 0, 'error' => 'Token lookup failed'];
    }

    if (empty($tokens)) {
        return ['sent' => 0, 'failed' => 0, 'no_tokens' => true];
    }

    // FCM data values must all be strings
    $strData = [];
    foreach ($dataPayload as $k => $v) {
        if ($v !== null) {
            $strData[(string)$k] = (string)$v;
        }
    }

    $androidPriority = strtoupper((string)($options['priority'] ?? 'HIGH'));
    if (!in_array($androidPriority, ['HIGH', 'NORMAL'], true)) {
        $androidPriority = 'HIGH';
    }
    $ttl = trim((string)($options['ttl'] ?? '60s'));
    if (!preg_match('/^\d+s$/', $ttl)) {
        $ttl = '60s';
    }
    $notifSpec = is_array($options['notification'] ?? null) ? $options['notification'] : null;

    $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($auth['project_id']) . '/messages:send';
    $sent = 0;
    $failed = 0;
    $delStmt = $conn->prepare("DELETE FROM sms_fcm_tokens WHERE id = ?");

    foreach ($tokens as $row) {
        $androidBlock = [
            'priority' => $androidPriority,
            'ttl' => $ttl,
        ];
        $messageBlock = [
            'token' => $row['fcm_token'],
            'android' => $androidBlock,
            'data' => $strData,
        ];

        if ($notifSpec !== null) {
            $nTitle = (string)($notifSpec['title'] ?? '');
            $nBody = (string)($notifSpec['body'] ?? '');
            $nChan = (string)($notifSpec['channel_id'] ?? 'societyhub_general_notifications');
            $messageBlock['notification'] = [
                'title' => $nTitle,
                'body' => $nBody,
            ];
            $messageBlock['android']['notification'] = [
                'channel_id' => $nChan,
                'sound' => 'default',
                'default_vibrate_timings' => true,
            ];
        }

        $body = json_encode(['message' => $messageBlock]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $auth['access_token'],
                'Content-Type: application/json; charset=utf-8',
            ],
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300) {
            $sent++;
        } else {
            $failed++;
            if ($code === 404 || ($resp && (str_contains($resp, 'UNREGISTERED') || str_contains($resp, 'NOT_FOUND')))) {
                $delStmt->execute([(int)$row['id']]);
            }
        }
    }

    return ['sent' => $sent, 'failed' => $failed, 'no_tokens' => false];
}
