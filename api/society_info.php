<?php
// api/society_info.php
// Per-society Gate Intercom Directory & Rules/Guidelines API

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';

initApi(['GET', 'POST']);
requireApiAuth([1, 2, 3, 4]);

$societyId = (int)($_SESSION['society_id'] ?? 0);
$actorId = (int)($_SESSION['user_id'] ?? 0);

if ($societyId <= 0) {
    jsonError('Society context required.', 400);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $iStmt = $conn->prepare(
            'SELECT id, label, subtitle, phone_number, icon, sort_order FROM sms_society_intercom WHERE society_id = :sid ORDER BY sort_order ASC, id ASC'
        );
        $iStmt->execute([':sid' => $societyId]);
        $intercom = $iStmt->fetchAll();

        $rStmt = $conn->prepare(
            'SELECT id, title, description, icon, sort_order FROM sms_society_rules WHERE society_id = :sid ORDER BY sort_order ASC, id ASC'
        );
        $rStmt->execute([':sid' => $societyId]);
        $rules = $rStmt->fetchAll();

        jsonSuccess([
            'intercom' => $intercom,
            'rules' => $rules,
        ]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load society intercom and rules.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireApiPermission('admins.manage');
    $data = getJsonInput();
    requireValidCsrfToken($data['csrf_token'] ?? '');
    $action = trim((string)($data['action'] ?? ''));

    try {
        if ($action === 'save_intercom') {
            $id = (int)($data['id'] ?? 0);
            $label = trim((string)($data['label'] ?? ''));
            $subtitle = trim((string)($data['subtitle'] ?? ''));
            $phone = preg_replace('/[^0-9+\-\s]/', '', trim((string)($data['phone_number'] ?? '')));
            $icon = mb_substr(trim((string)($data['icon'] ?? '📞')) ?: '📞', 0, 8);
            $sort = max(1, (int)($data['sort_order'] ?? 1));

            if ($label === '' || $phone === '') {
                jsonError('Contact label and phone number are required.', 400);
            }

            if ($id > 0) {
                $stmt = $conn->prepare(
                    'UPDATE sms_society_intercom SET label = :lb, subtitle = :sub, phone_number = :ph, icon = :ic, sort_order = :so WHERE id = :id AND society_id = :sid'
                );
                $stmt->execute([':lb' => $label, ':sub' => $subtitle ?: null, ':ph' => $phone, ':ic' => $icon, ':so' => $sort, ':id' => $id, ':sid' => $societyId]);
                if ($stmt->rowCount() === 0) {
                    $chk = $conn->prepare('SELECT id FROM sms_society_intercom WHERE id = :id AND society_id = :sid LIMIT 1');
                    $chk->execute([':id' => $id, ':sid' => $societyId]);
                    if (!$chk->fetch()) jsonError('Intercom entry not found.', 404);
                }
            } else {
                $conn->prepare(
                    'INSERT INTO sms_society_intercom (society_id, label, subtitle, phone_number, icon, sort_order) VALUES (:sid, :lb, :sub, :ph, :ic, :so)'
                )->execute([':sid' => $societyId, ':lb' => $label, ':sub' => $subtitle ?: null, ':ph' => $phone, ':ic' => $icon, ':so' => $sort]);
            }
            logAudit($conn, $societyId, $actorId, 'SOCIETY_INTERCOM_SAVED', 'intercom', $id ?: (int)$conn->lastInsertId(), ['label' => $label]);
            jsonSuccess(['message' => 'Intercom contact saved.']);
        } elseif ($action === 'delete_intercom') {
            $id = (int)($data['id'] ?? 0);
            if ($id <= 0) jsonError('Valid contact ID required.', 400);
            $stmt = $conn->prepare('DELETE FROM sms_society_intercom WHERE id = :id AND society_id = :sid');
            $stmt->execute([':id' => $id, ':sid' => $societyId]);
            if ($stmt->rowCount() === 0) jsonError('Intercom contact not found.', 404);
            jsonSuccess(['message' => 'Intercom contact removed.']);
        } elseif ($action === 'save_rule') {
            $id = (int)($data['id'] ?? 0);
            $title = trim((string)($data['title'] ?? ''));
            $desc = trim((string)($data['description'] ?? ''));
            $icon = mb_substr(trim((string)($data['icon'] ?? '📜')) ?: '📜', 0, 8);
            $sort = max(1, (int)($data['sort_order'] ?? 1));

            if ($title === '' || $desc === '') {
                jsonError('Rule title and description are required.', 400);
            }

            if ($id > 0) {
                $stmt = $conn->prepare(
                    'UPDATE sms_society_rules SET title = :tt, description = :ds, icon = :ic, sort_order = :so WHERE id = :id AND society_id = :sid'
                );
                $stmt->execute([':tt' => $title, ':ds' => $desc, ':ic' => $icon, ':so' => $sort, ':id' => $id, ':sid' => $societyId]);
                if ($stmt->rowCount() === 0) {
                    $chk = $conn->prepare('SELECT id FROM sms_society_rules WHERE id = :id AND society_id = :sid LIMIT 1');
                    $chk->execute([':id' => $id, ':sid' => $societyId]);
                    if (!$chk->fetch()) jsonError('Rule not found.', 404);
                }
            } else {
                $conn->prepare(
                    'INSERT INTO sms_society_rules (society_id, title, description, icon, sort_order) VALUES (:sid, :tt, :ds, :ic, :so)'
                )->execute([':sid' => $societyId, ':tt' => $title, ':ds' => $desc, ':ic' => $icon, ':so' => $sort]);
            }
            logAudit($conn, $societyId, $actorId, 'SOCIETY_RULE_SAVED', 'rule', $id ?: (int)$conn->lastInsertId(), ['title' => $title]);
            jsonSuccess(['message' => 'Society rule saved.']);
        } elseif ($action === 'delete_rule') {
            $id = (int)($data['id'] ?? 0);
            if ($id <= 0) jsonError('Valid rule ID required.', 400);
            $stmt = $conn->prepare('DELETE FROM sms_society_rules WHERE id = :id AND society_id = :sid');
            $stmt->execute([':id' => $id, ':sid' => $societyId]);
            if ($stmt->rowCount() === 0) jsonError('Rule not found.', 404);
            jsonSuccess(['message' => 'Society rule removed.']);
        } else {
            jsonError('Invalid action.', 400);
        }
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to update society intercom or rules.');
    }
}
