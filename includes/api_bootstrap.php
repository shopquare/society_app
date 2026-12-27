<?php
// includes/api_bootstrap.php

// Ensure PHP timezone is always strictly Indian Standard Time (IST, UTC+05:30)
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth_middleware.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/csrf.php';

/**
 * Emits standard JSON + security headers, starts session, and enforces HTTP method.
 */
function initApi(array $allowedMethods = ['GET']): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Robots-Tag: noindex, nofollow');
        header('Access-Control-Allow-Methods: ' . implode(', ', $allowedMethods));
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowedMethods, true)) {
        jsonError('Method not allowed.', 405);
    }

    startSecureSession();
}

/**
 * Sends a JSON success payload and exits.
 */
function jsonSuccess(array $payload = [], int $statusCode = 200): void {
    http_response_code($statusCode);
    echo json_encode(array_merge(['status' => 'success'], $payload));
    exit();
}

/**
 * Sends a JSON error payload and exits.
 */
function jsonError(string $message, int $statusCode = 400, array $extra = []): void {
    http_response_code($statusCode);
    echo json_encode(array_merge(['status' => 'error', 'message' => $message], $extra));
    exit();
}

/**
 * Parses raw JSON request body safely as an associative array.
 */
function getJsonInput(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        jsonError('Invalid JSON payload.', 400);
    }
    return $decoded;
}

/**
 * Requires an authenticated session and (optionally) one of the allowed role IDs.
 */
function requireApiAuth(?array $allowedRoles = null): void {
    $isPlatform = function_exists('isPlatformSuperAdmin') && isPlatformSuperAdmin();
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || empty($_SESSION['user_id']) || (empty($_SESSION['society_id']) && !$isPlatform)) {
        if (!empty($_COOKIE['society_remember'])) {
            if (!attemptPersistentLogin((string)$_COOKIE['society_remember'])) {
                jsonError('Authentication required.', 401);
            }
        } else {
            jsonError('Authentication required.', 401);
        }
    }
    if ($allowedRoles !== null && !hasRole($allowedRoles)) {
        jsonError('Unauthorized access.', 403);
    }
    if ((int)($_SESSION['role_id'] ?? 0) === 3 && !$isPlatform) {
        global $conn;
        if ($conn instanceof PDO) {
            require_once __DIR__ . '/saas_guard.php';
            if (isSocietyResidentAccessBlocked($conn, (int)($_SESSION['society_id'] ?? 0))) {
                jsonError("Your society's resident access has been temporarily blocked due to an expired subscription. Please contact your Society Administrator.", 403);
            }
        }
    }
}

/**
 * Logs internal exception details and returns a safe generic error response.
 */
function logAndFail(Throwable $e, string $publicMessage = 'An internal server error occurred.'): void {
    error_log(sprintf('[%s] %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
    jsonError($publicMessage, 500);
}

/**
 * Derives a domain-separated 32-byte binary subkey from APP_KEY/APP_SECRET via HKDF-SHA256.
 * Fails closed (throws RuntimeException) if APP_KEY is missing or shorter than 32 characters.
 */
function deriveAppSubkey(string $purpose): string {
    $master = trim((string)(envValue('APP_KEY', '') ?: envValue('APP_SECRET', '')));
    if (strlen($master) < 32) {
        throw new RuntimeException('APP_KEY environment variable must be configured (minimum 32 characters).');
    }
    if (function_exists('hash_hkdf')) {
        return hash_hkdf('sha256', $master, 32, $purpose);
    }
    return hash('sha256', $purpose . '|' . $master, true);
}

/**
 * Generates an HMAC-SHA256 signed token for background Service Worker visitor actions.
 */
function signVisitorActionToken(int $visitorId, int $residentId, int $ttlSeconds = 86400): string {
    $secret = deriveAppSubkey('visitor-action-v1');
    $exp = time() + $ttlSeconds;
    $payload = $visitorId . '|' . $residentId . '|' . $exp;
    $sig = hash_hmac('sha256', $payload, $secret);
    return base64_encode($payload . '|' . $sig);
}

/**
 * Verifies a Service Worker visitor action token and returns the bound resident_id, or null if invalid.
 */
function verifyVisitorActionToken(string $token, int $expectedVisitorId): ?int {
    $secret = deriveAppSubkey('visitor-action-v1');
    if ($token === '') {
        return null;
    }
    $decoded = base64_decode($token, true);
    if ($decoded === false) {
        return null;
    }
    $parts = explode('|', $decoded);
    if (count($parts) !== 4) {
        return null;
    }
    [$vid, $rid, $exp, $sig] = $parts;
    if ((int)$vid !== $expectedVisitorId || (int)$exp < time()) {
        return null;
    }
    $expectedSig = hash_hmac('sha256', $vid . '|' . $rid . '|' . $exp, $secret);
    if (!hash_equals($expectedSig, $sig)) {
        return null;
    }
    return (int)$rid;
}

/**
 * Returns a deterministic HKDF-derived HMAC key for private document streaming.
 */
function getDocumentHmacSecret(): string {
    return bin2hex(deriveAppSubkey('document-stream-v2'));
}

/**
 * Generates an HMAC signed token specifically authorizing access to a visitor photo.
 */
function signVisitorPhotoToken(string $fileName, int $ttlSeconds = 86400, int $societyId = 0): string {
    $secret = deriveAppSubkey('visitor-photo-v1');
    $exp = time() + $ttlSeconds;
    $sid = $societyId > 0 ? $societyId : (int)($_SESSION['society_id'] ?? 0);
    $payload = $fileName . '|' . $sid . '|' . $exp;
    $sig = hash_hmac('sha256', $payload, $secret);
    return base64_encode($payload . '|' . $sig);
}

/**
 * Verifies an HMAC signed visitor photo token.
 */
function verifyVisitorPhotoToken(string $token, string $fileName, int $expectedSocietyId = 0): bool {
    $secret = deriveAppSubkey('visitor-photo-v1');
    if ($token === '' || $fileName === '') {
        return false;
    }
    $decoded = base64_decode($token, true);
    if ($decoded === false) {
        return false;
    }
    $parts = explode('|', $decoded);
    if (count($parts) === 4) {
        [$fn, $sid, $exp, $sig] = $parts;
        if ($fn !== $fileName || (int)$exp < time()) {
            return false;
        }
        if ($expectedSocietyId > 0 && (int)$sid !== $expectedSocietyId) {
            return false;
        }
        $expectedSig = hash_hmac('sha256', $fn . '|' . $sid . '|' . $exp, $secret);
        return hash_equals($expectedSig, $sig);
    }
    return false;
}

/**
 * Safely extracts and sanitizes the pure image filename from any photo path, URL, or legacy query string.
 */
function resolveVisitorPhotoFilename(?string $photoPath): ?string {
    if (empty($photoPath)) {
        return null;
    }
    $decoded = urldecode(urldecode($photoPath));
    if (strpos($decoded, 'file=') !== false) {
        $parts = explode('file=', $decoded);
        $lastPart = end($parts);
        $file = basename($lastPart);
    } else {
        $file = basename($decoded);
    }
    if (strpos($file, '?') !== false) {
        $file = explode('?', $file)[0];
    }
    $file = trim($file);
    return preg_match('/^[A-Za-z0-9_.-]+\.(png|jpg|jpeg|webp)$/i', $file) ? $file : null;
}

/**
 * Generates an authorized URL for rendering a visitor photo.
 */
function resolveVisitorPhotoUrl(?string $photoPath, bool $forceAbsolute = false): ?string {
    $fileName = resolveVisitorPhotoFilename($photoPath);
    if ($fileName === null) {
        return null;
    }
    $token = signVisitorPhotoToken($fileName);
    $rel = appBasePath() . '/api/get_visitor_photo.php?file=' . rawurlencode($fileName) . '&token=' . rawurlencode($token);
    if ($forceAbsolute) {
        return appUrl() . $rel;
    }
    return $rel;
}

/**
 * Simple file-backed fixed-window rate limiter keyed by client/action identifier.
 */
function checkRateLimit(string $bucketKey, int $maxAttempts = 10, int $windowSeconds = 300): void {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'society_app_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file = $dir . DIRECTORY_SEPARATOR . sha1($bucketKey) . '.json';
    $now = time();
    $attempts = [];

    // Check rate limit with atomic flock to prevent TOCTOU bypass (M10)
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return;
    }
    $raw = stream_get_contents($fp);
    $parsed = $raw ? json_decode($raw, true) : null;
    if (is_array($parsed)) {
        $attempts = array_values(array_filter($parsed, static fn($ts) => is_int($ts) && ($now - $ts) < $windowSeconds));
    }

    if (count($attempts) >= $maxAttempts) {
        flock($fp, LOCK_UN);
        fclose($fp);
        jsonError('Too many requests. Please wait a few minutes and try again.', 429);
    }

    $attempts[] = $now;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, (string)json_encode($attempts));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/**
 * Neutralizes CSV formula injection (CWE-1236) before passing values to fputcsv().
 */
function csvSafeCell(mixed $value): string {
    $s = (string)($value ?? '');
    if ($s !== '' && preg_match('/^[=+\-@\t\r]/', $s)) {
        return "'" . $s;
    }
    return $s;
}

/**
 * Normalizes and validates an Indian mobile number.
 * Accepts 10 digits starting with [6-9], with optional +91, 91, or 0 prefix.
 * Returns normalized 10-digit string (e.g. '9876543210') or null if invalid.
 */
function normalizeIndianPhoneNumber(?string $phone): ?string {
    if ($phone === null) {
        return null;
    }
    // Remove all whitespace, hyphens, parentheses, and dots
    $clean = preg_replace('/[\s\-\(\)\.]/', '', trim($phone));
    if ($clean === '') {
        return null;
    }
    // Check if starts with +91 or 91
    if (str_starts_with($clean, '+91')) {
        $clean = substr($clean, 3);
    } elseif (str_starts_with($clean, '91') && strlen($clean) === 12) {
        $clean = substr($clean, 2);
    } elseif (str_starts_with($clean, '0') && strlen($clean) === 11) {
        $clean = substr($clean, 1);
    }

    // Must be exactly 10 digits starting with 6, 7, 8, or 9
    if (preg_match('/^[6-9]\d{9}$/', $clean)) {
        return $clean;
    }
    return null;
}
