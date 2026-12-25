<?php
// api/migrate.php
// Platform-only JSON Endpoint to trigger or verify database migrations

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['POST']);
requireApiPermission('saas.platform');
$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? ($_POST['csrf_token'] ?? ''));

$result = runDatabaseMigration($conn);

echo json_encode([
    'status' => $result['success'] ? 'success' : 'error',
    'message' => $result['message'],
    'database' => defined('DB_NAME') ? DB_NAME : '',
    'tables_count' => count($result['tables']),
    'tables' => $result['tables'],
], JSON_PRETTY_PRINT);
