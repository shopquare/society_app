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
        $actorId = (int)$_SESSION['user_id'];
        $exp = time() + 1800;
        $secret = getDocumentHmacSecret();
        foreach ($dStmt->fetchAll() as $doc) {
            $docId = (int)$doc['id'];
            $sig = hash_hmac('sha256', "doc|{$docId}|{$actorId}|{$exp}", $secret);
            $docsByUser[(int)$doc['owner_user_id']][] = [
                'id' => $docId,
                'title' => $doc['title'],
                'category' => $doc['category'],
                'stream_url' => appBasePath() . "/api/stream_document.php?id={$docId}&exp={$exp}&sig={$sig}",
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
