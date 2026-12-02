<?php
// api/migrate.php
// Platform-only JSON Endpoint to trigger or verify database migrations

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['GET', 'POST']);
requireApiPermission('saas.platform');

$result = runDatabaseMigration($conn);

echo json_encode([
    'status' => $result['success'] ? 'success' : 'error',
    'message' => $result['message'],
    'database' => defined('DB_NAME') ? DB_NAME : '',
    'tables_count' => count($result['tables']),
    'tables' => $result['tables'],
], JSON_PRETTY_PRINT);
