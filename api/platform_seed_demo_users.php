<?php
// api/platform_seed_demo_users.php
// CLI-only idempotent seeder for @demo.com role profiles.
// Never executable over HTTP.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['status' => 'error', 'message' => 'Forbidden: CLI execution only.']);
    exit(1);
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/db_migrator.php';

$seedPassword = trim((string)(getenv('DEMO_SEED_PASSWORD') ?: ''));
if ($seedPassword === '') {
    $seedPassword = bin2hex(random_bytes(8));
    $generatedPwd = true;
} else {
    $generatedPwd = false;
}

try {
    ensureDatabaseMigrated($conn);
    $conn->exec("INSERT IGNORE INTO sms_roles (id, role_name) VALUES (1, 'Super Admin'), (2, 'Committee'), (3, 'Resident'), (4, 'Guard')");
    $conn->exec("INSERT IGNORE INTO sms_admin_roles (id, society_id, role_slug, role_name, base_role_id, is_system, is_active) VALUES
        (1, NULL, 'super_admin', 'Super Admin', 1, 1, 1),
        (2, NULL, 'chairman', 'Society Chairman', 2, 1, 1),
        (3, NULL, 'secretary', 'Secretary', 2, 1, 1),
        (4, NULL, 'treasurer', 'Treasurer', 2, 1, 1),
        (5, NULL, 'security_manager', 'Security Manager', 2, 1, 1),
        (6, NULL, 'facility_manager', 'Facility Manager', 2, 1, 1)");

    $societyId = (int)$conn->query("SELECT id FROM sms_societies WHERE status = 'Active' ORDER BY (id = 10) DESC, id ASC LIMIT 1")->fetchColumn();
    if ($societyId <= 0) {
        $conn->prepare("INSERT INTO sms_societies (society_name, society_code, address, city, state, zip_code, status) VALUES ('Sunshine Residency', 'SUN010', '100 Main Road', 'Pune', 'Maharashtra', '411001', 'Active')")
            ->execute();
        $societyId = (int)$conn->lastInsertId();
    }

    $bStmt = $conn->prepare("SELECT id FROM sms_buildings WHERE society_id = :sid AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $bStmt->execute([':sid' => $societyId]);
    $bId = (int)$bStmt->fetchColumn();
    if ($bId <= 0) {
        $conn->prepare("INSERT INTO sms_buildings (society_id, building_name, building_code, total_floors, is_active) VALUES (?, 'Tower A', 'TA', 5, 1)")
            ->execute([$societyId]);
        $bId = (int)$conn->lastInsertId();
    }
    $uChk = $conn->prepare("SELECT id FROM sms_units WHERE society_id = ? AND unit_number = 'TA-101' LIMIT 1");
    $uChk->execute([$societyId]);
    if (!$uChk->fetch()) {
        $conn->prepare("INSERT INTO sms_units (society_id, building_id, unit_number, floor_number, flat_type, status) VALUES (?, ?, 'TA-101', 1, '2BHK', 'Occupied')")
            ->execute([$societyId, $bId]);
    }
    $gStmt = $conn->prepare("SELECT id FROM sms_gates WHERE society_id = :sid AND is_active = 1 ORDER BY id ASC LIMIT 1");
    $gStmt->execute([':sid' => $societyId]);
    $gateId = (int)$gStmt->fetchColumn();
    if ($gateId <= 0) {
        $conn->prepare("INSERT INTO sms_gates (society_id, gate_name, gate_type, open_time, close_time, is_active) VALUES (?, 'Main Gate', 'Main', '00:00:00', '23:59:59', 1)")
            ->execute([$societyId]);
        $gateId = (int)$conn->lastInsertId();
    }

    $passwordHash = password_hash($seedPassword, PASSWORD_BCRYPT);
    $accounts = [
        ['email' => 'platform@demo.com',  'role_id' => 1, 'is_platform_admin' => 1, 'admin_role_id' => 1,    'first' => 'Platform',  'last' => 'Owner',     'phone' => '9700000001', 'unit' => null],
        ['email' => 'admin@demo.com',     'role_id' => 1, 'is_platform_admin' => 0, 'admin_role_id' => 1,    'first' => 'Society',   'last' => 'Admin',     'phone' => '9700000002', 'unit' => null],
        ['email' => 'committee@demo.com', 'role_id' => 2, 'is_platform_admin' => 0, 'admin_role_id' => 2,    'first' => 'Committee', 'last' => 'Member',    'phone' => '9700000003', 'unit' => null],
        ['email' => 'chairman@demo.com',  'role_id' => 2, 'is_platform_admin' => 0, 'admin_role_id' => 2,    'first' => 'Society',   'last' => 'Chairman',  'phone' => '9700000004', 'unit' => null],
        ['email' => 'secretary@demo.com', 'role_id' => 2, 'is_platform_admin' => 0, 'admin_role_id' => 3,    'first' => 'Society',   'last' => 'Secretary', 'phone' => '9700000005', 'unit' => null],
        ['email' => 'treasurer@demo.com', 'role_id' => 2, 'is_platform_admin' => 0, 'admin_role_id' => 4,    'first' => 'Society',   'last' => 'Treasurer', 'phone' => '9700000006', 'unit' => null],
        ['email' => 'security@demo.com',  'role_id' => 2, 'is_platform_admin' => 0, 'admin_role_id' => 5,    'first' => 'Security',  'last' => 'Manager',   'phone' => '9700000007', 'unit' => null],
        ['email' => 'facility@demo.com',  'role_id' => 2, 'is_platform_admin' => 0, 'admin_role_id' => 6,    'first' => 'Facility',  'last' => 'Manager',   'phone' => '9700000008', 'unit' => null],
        ['email' => 'resident@demo.com',  'role_id' => 3, 'is_platform_admin' => 0, 'admin_role_id' => null, 'first' => 'Demo',      'last' => 'Resident',  'phone' => '9700000009', 'unit' => 'TA-101'],
        ['email' => 'guard@demo.com',     'role_id' => 4, 'is_platform_admin' => 0, 'admin_role_id' => null, 'first' => 'Demo',      'last' => 'Guard',     'phone' => '9700000010', 'unit' => null],
    ];

    $seeded = [];
    foreach ($accounts as $acc) {
        $targetSocietyId = !empty($acc['is_platform_admin']) ? null : $societyId;
        $stmt = $conn->prepare("SELECT id FROM sms_users WHERE email = ? LIMIT 1");
        $stmt->execute([$acc['email']]);
        $uid = (int)$stmt->fetchColumn();

        if ($uid > 0) {
            $conn->prepare("UPDATE sms_users SET society_id = ?, password_hash = ?, role_id = ?, is_platform_admin = ?, status = 'active' WHERE id = ?")
                ->execute([$targetSocietyId, $passwordHash, $acc['role_id'], $acc['is_platform_admin'], $uid]);
        } else {
            $conn->prepare("INSERT INTO sms_users (society_id, email, password_hash, role_id, is_platform_admin, status) VALUES (?, ?, ?, ?, ?, 'active')")
                ->execute([$targetSocietyId, $acc['email'], $passwordHash, $acc['role_id'], $acc['is_platform_admin']]);
            $uid = (int)$conn->lastInsertId();
        }

        $pChk = $conn->prepare("SELECT user_id FROM sms_user_profiles WHERE user_id = ? LIMIT 1");
        $pChk->execute([$uid]);
        if ($pChk->fetch()) {
            $conn->prepare("UPDATE sms_user_profiles SET first_name = ?, last_name = ?, phone_number = ? WHERE user_id = ?")
                ->execute([$acc['first'], $acc['last'], $acc['phone'], $uid]);
        } else {
            $conn->prepare("INSERT INTO sms_user_profiles (user_id, first_name, last_name, phone_number) VALUES (?, ?, ?, ?)")
                ->execute([$uid, $acc['first'], $acc['last'], $acc['phone']]);
        }

        if ($acc['admin_role_id'] !== null && empty($acc['is_platform_admin'])) {
            $conn->prepare("INSERT IGNORE INTO sms_user_admin_roles (user_id, admin_role_id, society_id) VALUES (?, ?, ?)")
                ->execute([$uid, $acc['admin_role_id'], $societyId]);
        }

        if ($acc['unit'] !== null) {
            $uLink = $conn->prepare("SELECT id FROM sms_user_units WHERE user_id = ? AND society_id = ? LIMIT 1");
            $uLink->execute([$uid, $societyId]);
            if (!$uLink->fetch()) {
                $conn->prepare("INSERT INTO sms_user_units (society_id, user_id, unit_number, occupancy_type, is_current_occupant, verification_status) VALUES (?, ?, ?, 'owner', 1, 'Verified')")
                    ->execute([$societyId, $uid, $acc['unit']]);
            }
        }

        if ($acc['role_id'] === 4 && $gateId > 0) {
            $conn->prepare("INSERT IGNORE INTO sms_gate_assignments (society_id, gate_id, guard_id, shift_name, is_active) VALUES (?, ?, ?, 'Morning', 1)")
                ->execute([$societyId, $gateId, $uid]);
        }
        $seeded[] = $acc['email'];
    }

    echo "Seeded " . count($seeded) . " demo role profiles in society_id={$societyId}\n";
    if ($generatedPwd) {
        echo "Generated random password (set DEMO_SEED_PASSWORD env var to choose one): {$seedPassword}\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
