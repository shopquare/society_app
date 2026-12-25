<?php
// /society_app/api/resident_get_delivery_preapprovals.php
// Returns active delivery pre-approvals for the resident

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['GET']);
requireApiAuth([3]);

try {
    $societyId = (int)$_SESSION['society_id'];
    $residentId = (int)$_SESSION['user_id'];

    $now = (new DateTime())->format('Y-m-d H:i:s');

    $unitStmt = $conn->prepare("SELECT unit_number FROM sms_user_units WHERE user_id = :uid AND society_id = :sid AND is_current_occupant = 1 LIMIT 1");
    $unitStmt->execute([':uid' => $residentId, ':sid' => $societyId]);
    $unitNumber = trim((string)($unitStmt->fetchColumn() ?: ''));
    $unitFilter = ($unitNumber !== '' && $unitNumber !== 'Unassigned') ? $unitNumber : '';

    $params = [
        ':society_id' => $societyId,
        ':resident_id' => $residentId,
        ':now' => $now,
    ];
    if ($unitFilter !== '') {
        $ownerClause = '(resident_id = :resident_id OR unit_number = :unit_number)';
        $params[':unit_number'] = $unitFilter;
    } else {
        $ownerClause = 'resident_id = :resident_id';
    }

    $stmt = $conn->prepare(
        "SELECT id, company, instruction, valid_until, status, created_at
         FROM sms_delivery_preapprovals
         WHERE society_id = :society_id
           AND {$ownerClause}
           AND status = 'Active' AND valid_until > :now
         ORDER BY created_at DESC"
    );
    $stmt->execute($params);
    $preapprovals = $stmt->fetchAll();

    jsonSuccess([
        'preapprovals' => $preapprovals,
        'count' => count($preapprovals)
    ]);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to retrieve delivery pre-approvals.');
}
