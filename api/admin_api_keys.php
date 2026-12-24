<?php
// api/admin_api_keys.php
// Manage per-society External API Keys (gated by 'api_access' plan feature)

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';
require_once __DIR__ . '/../includes/saas_guard.php';

initApi(['GET', 'POST']);
requireApiAuth([1, 2]);
requireApiPermission('admins.manage');

$societyId = (int)$_SESSION['society_id'];
$actorId = (int)$_SESSION['user_id'];
requireSocietyFeature($conn, $societyId, 'api_access', 'External API Access');

function ensureApiKeysTable(PDO $conn): void {
    $conn->exec(
        "CREATE TABLE IF NOT EXISTS sms_api_keys (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            society_id INT NOT NULL,
            key_name VARCHAR(80) NOT NULL,
            key_prefix VARCHAR(20) NOT NULL,
            key_hash CHAR(64) NOT NULL UNIQUE,
            created_by BIGINT NOT NULL,
            last_used_at DATETIME NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_soc_active (society_id, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

try {
    ensureApiKeysTable($conn);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $conn->prepare(
            "SELECT id, key_name, key_prefix, is_active, last_used_at, created_at
             FROM sms_api_keys
             WHERE society_id = :sid
             ORDER BY is_active DESC, id DESC"
        );
        $stmt->execute([':sid' => $societyId]);
        jsonSuccess(['keys' => $stmt->fetchAll()]);
    }

    $data = getJsonInput();
    requireValidCsrfToken($data['csrf_token'] ?? '');
    $action = trim((string)($data['action'] ?? ''));

    if ($action === 'create_key') {
        $name = trim((string)($data['key_name'] ?? ''));
        if ($name === '') {
            jsonError('API key name is required.', 400);
        }
        $cntSt = $conn->prepare("SELECT COUNT(*) FROM sms_api_keys WHERE society_id = :sid AND is_active = 1");
        $cntSt->execute([':sid' => $societyId]);
        if ((int)$cntSt->fetchColumn() >= 5) {
            jsonError('Maximum 5 active API keys allowed per society. Revoke an unused key first.', 400);
        }

        $rawKey = 'sg_live_' . bin2hex(random_bytes(16));
        $prefix = substr($rawKey, 0, 14) . '...';
        $hash = hash('sha256', $rawKey);

        $conn->prepare(
            "INSERT INTO sms_api_keys (society_id, key_name, key_prefix, key_hash, created_by, is_active)
             VALUES (:sid, :kn, :kp, :kh, :cb, 1)"
        )->execute([
            ':sid' => $societyId,
            ':kn' => substr($name, 0, 80),
            ':kp' => $prefix,
            ':kh' => $hash,
            ':cb' => $actorId,
        ]);

        logAudit($conn, $societyId, $actorId, 'CREATE_API_KEY', 'api_key', (int)$conn->lastInsertId(), ['key_name' => $name]);
        jsonSuccess([
            'message' => 'API key generated! Copy it now — it will not be shown again.',
            'api_key' => $rawKey,
            'key_prefix' => $prefix,
        ], 201);
    } elseif ($action === 'revoke_key') {
        $id = (int)($data['key_id'] ?? 0);
        if ($id <= 0) {
            jsonError('Valid key ID required.', 400);
        }
        $upd = $conn->prepare("UPDATE sms_api_keys SET is_active = 0 WHERE id = :id AND society_id = :sid");
        $upd->execute([':id' => $id, ':sid' => $societyId]);
        if ($upd->rowCount() === 0) {
            jsonError('API key not found in your society.', 404);
        }
        logAudit($conn, $societyId, $actorId, 'REVOKE_API_KEY', 'api_key', $id, []);
        jsonSuccess(['message' => 'API key revoked.']);
    } else {
        jsonError('Invalid API key action.', 400);
    }
} catch (Throwable $e) {
    logAndFail($e, 'Unable to manage society API keys.');
}
