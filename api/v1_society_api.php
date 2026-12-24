<?php
// api/v1_society_api.php
// External Society REST API (Bearer / X-API-Key authenticated, gated by 'api_access' plan feature)

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/saas_guard.php';

initApi(['GET']);

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($authHeader === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $hName => $hVal) {
        if (strcasecmp($hName, 'Authorization') === 0) {
            $authHeader = (string)$hVal;
        } elseif (strcasecmp($hName, 'X-API-Key') === 0 && empty($_SERVER['HTTP_X_API_KEY'])) {
            $_SERVER['HTTP_X_API_KEY'] = (string)$hVal;
        }
    }
}
$rawKey = '';
if (preg_match('/Bearer\s+([a-zA-Z0-9_]+)/i', $authHeader, $m)) {
    $rawKey = trim($m[1]);
} elseif (!empty($_SERVER['HTTP_X_API_KEY'])) {
    $rawKey = trim((string)$_SERVER['HTTP_X_API_KEY']);
}

if ($rawKey === '' || !str_starts_with($rawKey, 'sg_live_')) {
    jsonError('Missing or invalid API key. Pass Authorization: Bearer sg_live_... or X-API-Key.', 401);
}

try {
    $keyHash = hash('sha256', $rawKey);
    $kStmt = $conn->prepare("SELECT id, society_id, is_active FROM sms_api_keys WHERE key_hash = :kh LIMIT 1");
    $kStmt->execute([':kh' => $keyHash]);
    $keyRow = $kStmt->fetch();

    if (!$keyRow || (int)$keyRow['is_active'] !== 1) {
        jsonError('Invalid or revoked API key.', 401);
    }

    $societyId = (int)$keyRow['society_id'];
    requireSocietyFeature($conn, $societyId, 'api_access', 'External API Access');

    $conn->prepare("UPDATE sms_api_keys SET last_used_at = NOW() WHERE id = :id")->execute([':id' => (int)$keyRow['id']]);

    $resource = trim((string)($_GET['resource'] ?? 'summary'));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 25)));

    if ($resource === 'summary') {
        $soc = $conn->prepare("SELECT id, society_name, society_code, city, state, status FROM sms_societies WHERE id = :sid LIMIT 1");
        $soc->execute([':sid' => $societyId]);
        $flats = (int)$conn->query("SELECT COUNT(*) FROM sms_units WHERE society_id = {$societyId}")->fetchColumn();
        $guards = (int)$conn->query("SELECT COUNT(*) FROM sms_users WHERE society_id = {$societyId} AND role_id = 4 AND status = 'active'")->fetchColumn();
        $gates = (int)$conn->query("SELECT COUNT(*) FROM sms_gates WHERE society_id = {$societyId} AND is_active = 1")->fetchColumn();
        $todayVis = $conn->prepare("SELECT COUNT(*) FROM sms_visitors WHERE society_id = :sid AND entry_time >= CURDATE()");
        $todayVis->execute([':sid' => $societyId]);

        jsonSuccess([
            'society' => $soc->fetch(),
            'metrics' => [
                'flats' => $flats,
                'active_guards' => $guards,
                'active_gates' => $gates,
                'visitors_today' => (int)$todayVis->fetchColumn(),
            ],
        ]);
    } elseif ($resource === 'visitors') {
        $stmt = $conn->prepare(
            "SELECT v.id, v.visitor_name, v.purpose, v.status, v.entry_time, v.exit_time, uu.unit_number
             FROM sms_visitors v
             LEFT JOIN sms_user_units uu ON v.resident_id = uu.user_id AND uu.is_current_occupant = 1
             WHERE v.society_id = :sid
             ORDER BY v.entry_time DESC LIMIT {$limit}"
        );
        $stmt->execute([':sid' => $societyId]);
        jsonSuccess(['visitors' => $stmt->fetchAll()]);
    } elseif ($resource === 'units') {
        $stmt = $conn->prepare(
            "SELECT u.id, u.unit_number, u.floor_number, u.flat_type, u.status, b.building_name, b.building_code
             FROM sms_units u
             INNER JOIN sms_buildings b ON u.building_id = b.id
             WHERE u.society_id = :sid
             ORDER BY b.building_code ASC, u.unit_number ASC LIMIT {$limit}"
        );
        $stmt->execute([':sid' => $societyId]);
        jsonSuccess(['units' => $stmt->fetchAll()]);
    } elseif ($resource === 'dues') {
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(paid_amount), 0) AS total_collected,
                    COALESCE(SUM(CASE WHEN status IN ('Unpaid','Partially_Paid','Overdue') THEN balance_amount ELSE 0 END), 0) AS total_outstanding,
                    COUNT(CASE WHEN status IN ('Unpaid','Partially_Paid','Overdue') THEN 1 END) AS open_invoices
             FROM sms_invoices WHERE society_id = :sid"
        );
        $stmt->execute([':sid' => $societyId]);
        jsonSuccess(['dues' => $stmt->fetch()]);
    } else {
        jsonError('Unknown resource. Supported: summary, visitors, units, dues.', 400);
    }
} catch (Throwable $e) {
    logAndFail($e, 'External API request failed.');
}
