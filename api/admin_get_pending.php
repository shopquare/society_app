<?php
// /society_app/api/admin_get_pending.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['GET']);
requireApiPermission('residents.manage');

try {
    $query = "SELECT u.id, u.email, u.created_at,
                     p.first_name, p.last_name, p.phone_number,
                     un.unit_number, un.occupancy_type
              FROM sms_users u
              INNER JOIN sms_user_profiles p ON u.id = p.user_id
              LEFT JOIN sms_user_units un ON u.id = un.user_id AND un.is_current_occupant = 1
              WHERE u.status = 'pending' AND u.society_id = :society_id
              ORDER BY u.created_at ASC";

    $stmt = $conn->prepare($query);
    $stmt->execute([':society_id' => (int)$_SESSION['society_id']]);
    $pendingUsers = $stmt->fetchAll();

    if (!empty($pendingUsers)) {
        $dStmt = $conn->prepare(
            "SELECT id, owner_user_id, title, category
             FROM sms_documents
             WHERE society_id = :sid AND owner_user_id IN (SELECT id FROM sms_users WHERE society_id = :sid2 AND status = 'pending')
             ORDER BY id ASC"
        );
        $dStmt->execute([':sid' => (int)$_SESSION['society_id'], ':sid2' => (int)$_SESSION['society_id']]);
        $docsByUser = [];
        foreach ($dStmt->fetchAll() as $doc) {
            $docsByUser[(int)$doc['owner_user_id']][] = [
                'id' => (int)$doc['id'],
                'title' => $doc['title'],
                'category' => $doc['category'],
            ];
        }
        foreach ($pendingUsers as &$pu) {
            $pu['documents'] = $docsByUser[(int)$pu['id']] ?? [];
        }
        unset($pu);
    }

    jsonSuccess(['data' => $pendingUsers]);
} catch (Throwable $e) {
    logAndFail($e, 'Unable to load pending requests.');
}
