<?php
// /society_app/api/resident_get_visitor_history.php
// Returns past and recent visitor records for the authenticated resident

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['GET']);
requireApiAuth([3]);

$search = trim((string)($_GET['search'] ?? ''));
$limit = min(50, max(1, (int)($_GET['limit'] ?? 5)));

try {
    $societyId = (int)$_SESSION['society_id'];
    $residentId = (int)$_SESSION['user_id'];

    $unitStmt = $conn->prepare("SELECT unit_number FROM sms_user_units WHERE user_id = :uid AND society_id = :sid AND is_current_occupant = 1 LIMIT 1");
    $unitStmt->execute([':uid' => $residentId, ':sid' => $societyId]);
    $unitNumber = trim((string)($unitStmt->fetchColumn() ?: ''));

    if ($unitNumber !== '' && $unitNumber !== 'Unassigned') {
        $sql = "SELECT v.id, v.visitor_name, v.visitor_tag, v.phone_number, v.vehicle_number, v.purpose, v.photo_path, v.status, v.entry_time, v.exit_time
                FROM sms_visitors v
                WHERE v.society_id = :society_id
                  AND (
                      v.resident_id = :resident_id
                      OR EXISTS (
                          SELECT 1 FROM sms_user_units uu
                          WHERE uu.user_id = v.resident_id
                            AND uu.society_id = v.society_id
                            AND uu.unit_number = :unit_number
                            AND uu.is_current_occupant = 1
                      )
                  )";
        $params = [
            ':society_id' => $societyId,
            ':resident_id' => $residentId,
            ':unit_number' => $unitNumber,
        ];
    } else {
        $sql = "SELECT v.id, v.visitor_name, v.visitor_tag, v.phone_number, v.vehicle_number, v.purpose, v.photo_path, v.status, v.entry_time, v.exit_time
                FROM sms_visitors v
                WHERE v.society_id = :society_id AND v.resident_id = :resident_id";
        $params = [
            ':society_id' => $societyId,
            ':resident_id' => $residentId,
        ];
    }

    if ($search !== '') {
        $sql .= " AND (v.visitor_name LIKE :search1 OR v.purpose LIKE :search2 OR v.visitor_tag LIKE :search3 OR v.vehicle_number LIKE :search4)";
        $likeSearch = '%' . $search . '%';
        $params[':search1'] = $likeSearch;
        $params[':search2'] = $likeSearch;
        $params[':search3'] = $likeSearch;
        $params[':search4'] = $likeSearch;
    }

    $sql .= " ORDER BY v.entry_time DESC LIMIT " . (int)$limit;

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $visitors = $stmt->fetchAll();

    foreach ($visitors as &$vis) {
        $vis['photo_url'] = resolveVisitorPhotoUrl($vis['photo_path'], true);
    }
    unset($vis);

    jsonSuccess([
        'visitors' => $visitors,
        'count' => count($visitors),
    ]);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to retrieve visitor history.');
}
