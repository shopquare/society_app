<?php
// api/stream_media.php
// Authenticated, society-scoped streamer for protected /uploads/ assets
// (events, notices, lost_found, vouchers) that are blocked from direct HTTP access.

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['GET']);
requireApiAuth([1, 2, 3, 4]);

$bucket = trim((string)($_GET['bucket'] ?? ''));
$file = basename(trim((string)($_GET['file'] ?? '')));

$allowedBuckets = ['events', 'notices', 'lost_found', 'vouchers', 'discussions'];
if (!in_array($bucket, $allowedBuckets, true) || !preg_match('/^[A-Za-z0-9_.-]+\.(png|jpe?g|webp|pdf)$/i', $file)) {
    jsonError('Invalid media reference.', 400);
}

$societyId = (int)$_SESSION['society_id'];
$roleId = (int)$_SESSION['role_id'];

// Financial vouchers are restricted to authorized admins/committee
if ($bucket === 'vouchers' && !in_array($roleId, [1, 2], true)) {
    jsonError('Forbidden.', 403);
}

// Verify file belongs to the caller's society in DB
$found = false;
$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $file) . '%';
try {
    if ($bucket === 'events') {
        $st = $conn->prepare("SELECT id FROM sms_events WHERE society_id = :sid AND banner_path LIKE :f ESCAPE '\\\\' LIMIT 1");
        $st->execute([':sid' => $societyId, ':f' => $like]);
        $found = (bool)$st->fetch();
        if (!$found) {
            $st2 = $conn->prepare("SELECT ep.id FROM sms_event_photos ep INNER JOIN sms_events e ON ep.event_id = e.id WHERE e.society_id = :sid AND ep.photo_path LIKE :f ESCAPE '\\\\' LIMIT 1");
            $st2->execute([':sid' => $societyId, ':f' => $like]);
            $found = (bool)$st2->fetch();
        }
    } elseif ($bucket === 'notices') {
        $st = $conn->prepare("SELECT id FROM sms_notices WHERE society_id = :sid AND attachment_path LIKE :f ESCAPE '\\\\' LIMIT 1");
        $st->execute([':sid' => $societyId, ':f' => $like]);
        $found = (bool)$st->fetch();
    } elseif ($bucket === 'lost_found') {
        $st = $conn->prepare("SELECT id FROM sms_lost_found WHERE society_id = :sid AND photo_path LIKE :f ESCAPE '\\\\' LIMIT 1");
        $st->execute([':sid' => $societyId, ':f' => $like]);
        $found = (bool)$st->fetch();
    } elseif ($bucket === 'vouchers') {
        $st = $conn->prepare("SELECT id FROM sms_vendor_payments WHERE society_id = :sid AND receipt_path LIKE :f ESCAPE '\\\\' LIMIT 1");
        $st->execute([':sid' => $societyId, ':f' => $like]);
        $found = (bool)$st->fetch();
    } elseif ($bucket === 'discussions') {
        $st = $conn->prepare("SELECT id FROM sms_discussions WHERE society_id = :sid AND image_path LIKE :f ESCAPE '\\\\' LIMIT 1");
        $st->execute([':sid' => $societyId, ':f' => $like]);
        $found = (bool)$st->fetch();
    }
} catch (Throwable $e) {
    logAndFail($e, 'Unable to verify media access.');
}

if (!$found) {
    jsonError('Media file not found or unauthorized.', 404);
}

$rootDir = realpath(__DIR__ . '/../uploads/' . $bucket);
$fullPath = ($rootDir !== false) ? realpath($rootDir . DIRECTORY_SEPARATOR . $file) : false;
if (!$rootDir || !$fullPath || strpos($fullPath, $rootDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullPath)) {
    jsonError('Media binary not found.', 404);
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mimeMap = [
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'webp' => 'image/webp',
    'pdf' => 'application/pdf',
];
$mime = $mimeMap[$ext] ?? 'application/octet-stream';

$disposition = !empty($_GET['download']) ? 'attachment' : 'inline';
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('Content-Disposition: ' . $disposition . '; filename="' . $file . '"');
header('Content-Length: ' . filesize($fullPath));
readfile($fullPath);
exit;
