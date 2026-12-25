<?php
// modules/system/migrate.php
// Visual Database Migration & Diagnostic Console (Platform Super Admin Only)

require_once __DIR__ . '/../../config/env.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_middleware.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/db_migrator.php';

require_once __DIR__ . '/../../includes/csrf.php';
requirePermission('saas.platform');

$csrfToken = generateCsrfToken();
$migrationResult = null;
$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $error = 'Invalid CSRF token.';
    } else {
        $migrationResult = runDatabaseMigration($conn);
    }
}
$tables = [];
$societiesCount = 0;
$usersCount = 0;

try {
    $tables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $societiesCount = (int)$conn->query("SELECT COUNT(*) FROM sms_societies")->fetchColumn();
    $usersCount = (int)$conn->query("SELECT COUNT(*) FROM sms_users")->fetchColumn();
} catch (Throwable $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup & Migration — SocietyHub</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-slate-50 min-h-screen text-slate-800">
    <div class="max-w-4xl mx-auto px-4 py-12">
        <!-- Header -->
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-indigo-600 text-white shadow-lg shadow-indigo-200 mb-4">
                <i class="fa-solid fa-database text-2xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight">Production Database Setup</h1>
            <p class="text-slate-500 mt-2">Automated schema creation and seed verification</p>
        </div>

        <!-- Status Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6 mb-6">
            <div class="flex items-center justify-between pb-6 border-b border-slate-100">
                <div class="flex items-center space-x-3">
                    <span class="flex h-3 w-3 relative">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                    </span>
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">Database Status: Ready</h2>
                        <p class="text-sm text-slate-500">Connected to <code class="bg-slate-100 px-2 py-0.5 rounded text-indigo-600 font-mono text-xs"><?= htmlspecialchars(defined('DB_NAME') ? DB_NAME : 'database') ?></code> on <code class="bg-slate-100 px-2 py-0.5 rounded text-indigo-600 font-mono text-xs"><?= htmlspecialchars(defined('DB_HOST') ? DB_HOST : 'localhost') ?></code></p>
                    </div>
                </div>
                <a href="<?= appBasePath() ?>/login" class="inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-medium text-sm rounded-xl shadow-sm transition">
                    Go to Login <i class="fa-solid fa-arrow-right ml-2 text-xs"></i>
                </a>
            </div>

            <!-- Society Banner -->
            <div class="mt-6 bg-indigo-50/60 rounded-xl p-4 border border-indigo-100 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <span class="text-xs font-semibold text-indigo-600 uppercase tracking-wider">Platform Overview</span>
                    <h3 class="text-base font-bold text-slate-900"><?= $societiesCount ?> Active Societies Registered</h3>
                    <p class="text-xs text-slate-500">Total Users: <?= $usersCount ?></p>
                </div>
            </div>
        </div>

        <!-- Tables Grid -->
        <div class="grid grid-cols-1 gap-6">
            <!-- Tables Section -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-base font-bold text-slate-900 flex items-center">
                        <i class="fa-solid fa-table-cells text-indigo-600 mr-2"></i> Created Tables
                    </h3>
                    <span class="text-xs font-semibold bg-emerald-100 text-emerald-700 px-2.5 py-1 rounded-full"><?= count($tables) ?> Tables Active</span>
                </div>
                <div class="space-y-2 max-h-80 overflow-y-auto pr-1">
                    <?php foreach ($tables as $t): ?>
                    <div class="flex items-center justify-between py-2 px-3 bg-slate-50 rounded-lg text-sm border border-slate-100">
                        <span class="font-mono text-xs text-slate-700"><?= htmlspecialchars($t) ?></span>
                        <i class="fa-solid fa-check text-emerald-500 text-xs"></i>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Footer Action -->
        <div class="mt-8 text-center">
            <a href="<?= appBasePath() ?>/login" class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-base shadow-lg shadow-indigo-200 transition">
                <i class="fa-solid fa-right-to-bracket mr-2"></i> Launch Application Login
            </a>
        </div>
    </div>
</body>
</html>
