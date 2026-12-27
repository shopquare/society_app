<?php
// api/platform_db_backup.php
// Full Database SQL Backup & Download (Platform Super Admin / Developer Only)

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';

initApi(['POST']);
requireApiPermission('saas.platform');
if (!isPlatformSuperAdmin()) {
    jsonError('Forbidden: SaaS Platform Super Admin privileges strictly required.', 403);
}

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$actorId = (int)($_SESSION['user_id'] ?? 0);

try {
    @set_time_limit(300);
    @ini_set('memory_limit', '256M');

    $dbName = (string)$conn->query('SELECT DATABASE()')->fetchColumn();
    $tables = [];
    $views = [];
    $tblStmt = $conn->query('SHOW FULL TABLES');
    while ($row = $tblStmt->fetch(PDO::FETCH_NUM)) {
        $name = (string)($row[0] ?? '');
        $type = strtoupper((string)($row[1] ?? 'BASE TABLE'));
        if ($name === '') continue;
        if ($type === 'VIEW') {
            $views[] = $name;
        } else {
            $tables[] = $name;
        }
    }

    logAudit($conn, 1, $actorId, 'PLATFORM_DB_BACKUP_DOWNLOADED', 'database', 0, [
        'database' => $dbName,
        'table_count' => count($tables),
        'view_count' => count($views),
    ]);

    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    $filename = 'securegate_db_backup_' . date('Ymd_His') . '.sql';
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');

    echo "-- SecureGate Full Database Backup\n";
    echo "-- Database: `{$dbName}`\n";
    echo "-- Generated (IST): " . date('Y-m-d H:i:s') . "\n\n";
    echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    echo "SET time_zone = \"+05:30\";\n";
    echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $table) {
        $quotedTable = '`' . str_replace('`', '``', $table) . '`';
        $createRow = $conn->query("SHOW CREATE TABLE {$quotedTable}")->fetch(PDO::FETCH_NUM);
        $createSql = (string)($createRow[1] ?? '');
        if ($createSql === '') continue;

        echo "-- --------------------------------------------------------\n";
        echo "-- Table structure for {$quotedTable}\n";
        echo "-- --------------------------------------------------------\n";
        echo "DROP TABLE IF EXISTS {$quotedTable};\n";
        echo $createSql . ";\n\n";

        $count = (int)$conn->query("SELECT COUNT(*) FROM {$quotedTable}")->fetchColumn();
        if ($count <= 0) continue;

        $colStmt = $conn->query("SHOW COLUMNS FROM {$quotedTable}");
        $cols = [];
        while ($c = $colStmt->fetch(PDO::FETCH_ASSOC)) {
            $cols[] = '`' . str_replace('`', '``', (string)$c['Field']) . '`';
        }
        $colList = implode(', ', $cols);

        $batchSize = 250;
        for ($offset = 0; $offset < $count; $offset += $batchSize) {
            $dataStmt = $conn->query("SELECT * FROM {$quotedTable} LIMIT {$batchSize} OFFSET {$offset}");
            $rows = $dataStmt->fetchAll(PDO::FETCH_NUM);
            if (empty($rows)) break;

            $valueGroups = [];
            foreach ($rows as $r) {
                $escapedVals = [];
                foreach ($r as $val) {
                    if ($val === null) {
                        $escapedVals[] = 'NULL';
                    } else {
                        $escapedVals[] = $conn->quote((string)$val);
                    }
                }
                $valueGroups[] = '(' . implode(', ', $escapedVals) . ')';
            }
            echo "INSERT INTO {$quotedTable} ({$colList}) VALUES\n" . implode(",\n", $valueGroups) . ";\n";
        }
        echo "\n";
    }

    foreach ($views as $view) {
        $quotedView = '`' . str_replace('`', '``', $view) . '`';
        $createRow = $conn->query("SHOW CREATE VIEW {$quotedView}")->fetch(PDO::FETCH_NUM);
        $createSql = (string)($createRow[1] ?? '');
        if ($createSql === '') continue;
        echo "-- View {$quotedView}\n";
        echo "DROP VIEW IF EXISTS {$quotedView};\n";
        echo $createSql . ";\n\n";
    }

    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
    exit();
} catch (Throwable $e) {
    logAndFail($e, 'Unable to generate database backup.');
}
