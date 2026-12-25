<?php
// /society_app/api/get_visitor_photo.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonError('Method not allowed.', 405);
}

$rawFile = (string)($_GET['file'] ?? '');
$fileName = resolveVisitorPhotoFilename($rawFile);

if ($fileName === null) {
    http_response_code(400);
    exit('Invalid photo reference.');
}

$token = (string)($_GET['token'] ?? '');
$sessionSocietyId = (int)($_SESSION['society_id'] ?? 0);
if ($token !== '') {
    startSecureSession();
    $sessionSocietyId = (int)($_SESSION['society_id'] ?? 0);
}
$isTokenAuthorized = ($token !== '' && verifyVisitorPhotoToken($token, $fileName, $sessionSocietyId));

if (!$isTokenAuthorized) {
    startSecureSession();
    requireApiAuth([1, 2, 3, 4]);

    try {
        // Verify requester is authorized to view this visitor photo within their society (and own unit for residents)
        $societyId = (int)$_SESSION['society_id'];
        $escapedName = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $fileName);
        $likePattern = '%' . $escapedName;

        if ((int)$_SESSION['role_id'] === 3) {
            $residentId = (int)$_SESSION['user_id'];
            $stmt = $conn->prepare(
                "SELECT v.id
                 FROM sms_visitors v
                 WHERE v.society_id = :society_id
                   AND v.photo_path LIKE :photo ESCAPE '\\\\'
                   AND (
                       v.resident_id = :resident_id
                       OR EXISTS (
                           SELECT 1
                           FROM sms_user_units myu
                           INNER JOIN sms_user_units targetu
                               ON targetu.society_id = myu.society_id
                              AND targetu.unit_number = myu.unit_number
                              AND targetu.is_current_occupant = 1
                           WHERE myu.user_id = :co_resident_id
                             AND myu.society_id = :co_society_id
                             AND myu.is_current_occupant = 1
                             AND targetu.user_id = v.resident_id
                       )
                   )
                 LIMIT 1"
            );
            $stmt->execute([
                ':society_id' => $societyId,
                ':photo' => $likePattern,
                ':resident_id' => $residentId,
                ':co_resident_id' => $residentId,
                ':co_society_id' => $societyId,
            ]);
        } else {
            $stmt = $conn->prepare(
                "SELECT id FROM sms_visitors WHERE society_id = :society_id AND photo_path LIKE :photo ESCAPE '\\\\' LIMIT 1"
            );
            $stmt->execute([
                ':society_id' => $societyId,
                ':photo' => $likePattern,
            ]);
        }

        if (!$stmt->fetch()) {
            http_response_code(403);
            exit('Access denied.');
        }
    } catch (Throwable $e) {
        error_log('Visitor photo authorization error: ' . $e->getMessage());
        http_response_code(500);
        exit('Server error.');
    }
}

try {
    $uploadDir = realpath(dirname(__DIR__) . '/uploads/visitors');
    $fullPath = ($uploadDir !== false) ? ($uploadDir . DIRECTORY_SEPARATOR . $fileName) : '';

    if (!is_file($fullPath)) {
        // Return a sleek SVG avatar placeholder so the UI never displays an ugly broken image box
        header('Content-Type: image/svg+xml');
        header('Cache-Control: public, max-age=300');
        echo '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 24 24" fill="#CBD5E1"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/></svg>';
        exit();
    }

    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $mimeMap = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];
    $mime = $mimeMap[$ext] ?? 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($fullPath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    readfile($fullPath);
    exit();
} catch (Throwable $e) {
    error_log('Visitor photo fetch failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load photo.');
}
