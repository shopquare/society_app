<?php
// includes/db_migrator.php
// Automated Database Migrator for SocietyHub

/**
 * Check if all core and feature tables exist in the current database.
 */
function isDatabaseInitialized(PDO $conn): bool {
    try {
        $requiredTables = [
            'sms_users',
            'sms_roles',
            'sms_societies',
            'sms_user_profiles',
            'sms_user_units',
            'sms_visitors',
            'sms_visitor_passes',
            'sms_emergency_alerts',
            'sms_delivery_preapprovals',
            'sms_persistent_tokens',
            'sms_vehicles',
            'sms_gate_parcels',
            'sms_audit_logs',
            'sms_society_facilities',
            'sms_domestic_staff',
            'sms_family_members',
            'sms_marketplace_listings',
            'sms_ad_settings',
            'sms_advertisements'
        ];
        $stmt = $conn->query("SHOW TABLES");
        $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($requiredTables as $req) {
            if (!in_array($req, $existing, true)) {
                return false;
            }
        }
        return true;
    } catch (Throwable $e) {
        error_log('isDatabaseInitialized check failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Execute the database schema and seed script.
 * Supports both multi-query and statement-by-statement execution for maximum compatibility.
 *
 * @param PDO $conn
 * @param string|null $sqlFilePath Path to the .sql file (defaults to config/db.sql)
 * @return array ['success' => bool, 'tables' => array, 'message' => string]
 */
function runDatabaseMigration(PDO $conn, ?string $sqlFilePath = null, bool $allowDestructive = false): array {
    if ($sqlFilePath === null) {
        $prodBlank = dirname(__DIR__) . '/config/production_blank_with_developer.sql';
        $filePath = (!shouldSeedDemoData() && is_file($prodBlank))
            ? $prodBlank
            : dirname(__DIR__) . '/config/db.sql';
    } else {
        $filePath = $sqlFilePath;
    }

    if (!is_file($filePath)) {
        return [
            'success' => false,
            'tables' => [],
            'message' => 'Migration SQL file not found: ' . basename($filePath)
        ];
    }

    $sql = @file_get_contents($filePath);
    if ($sql === false || trim($sql) === '') {
        return [
            'success' => false,
            'tables' => [],
            'message' => 'Migration SQL file is empty or unreadable.'
        ];
    }

    if (!$allowDestructive) {
        // C3: Never execute DROP TABLE statements during runtime/auto-migration
        $sql = (string)preg_replace('/^\s*DROP\s+TABLE\s+IF\s+EXISTS\s+[^;]+;\s*$/im', '', $sql);
        $sql = (string)preg_replace('/\bCREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i', 'CREATE TABLE IF NOT EXISTS ', $sql);
        $sql = (string)preg_replace('/\bINSERT\s+INTO\s+/i', 'INSERT IGNORE INTO ', $sql);
    }

    execSqlStatementsWithFkFallback($conn, $sql);

    // Verify created tables
    try {
        $tables = $conn->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        return [
            'success' => in_array('sms_users', $tables, true),
            'tables' => $tables,
            'message' => 'Database migration completed. ' . count($tables) . ' tables present.'
        ];
    } catch (Throwable $e) {
        return [
            'success' => false,
            'tables' => [],
            'message' => 'Failed to verify tables: ' . $e->getMessage()
        ];
    }
}

/**
 * Ensures the database is migrated automatically on demand.
 */
function ensureDatabaseMigrated(PDO $conn): bool {
    static $verifiedInProcess = false;
    if ($verifiedInProcess) {
        return true;
    }

    $schemaVersion = '2026_12_27_v2_r14';
    try {
        if (!shouldSeedDemoData()) {
            $vStmt = $conn->prepare("SELECT version_key FROM sms_schema_versions WHERE version_key = :v LIMIT 1");
            $vStmt->execute([':v' => $schemaVersion]);
            if ($vStmt->fetchColumn() === $schemaVersion) {
                $verifiedInProcess = true;
                return true;
            }
        }
    } catch (Throwable $_) {
        // Fresh or legacy DB without sms_schema_versions; proceed with full verification/upgrade below
    }

    if (!isDatabaseInitialized($conn)) {
        $result = runDatabaseMigration($conn);
        if (empty($result['success'])) {
            return false;
        }
    }

    ensureRegisteredResidentsSeeded($conn);
    ensureSchemaUpgrades($conn);

    try {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS sms_schema_versions (
                version_key VARCHAR(64) PRIMARY KEY,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $insStmt = $conn->prepare("INSERT IGNORE INTO sms_schema_versions (version_key) VALUES (:v)");
        $insStmt->execute([':v' => $schemaVersion]);
    } catch (Throwable $_) {
        // Non-fatal
    }

    $verifiedInProcess = true;
    return true;
}

/**
 * Demo/sample data seeding is disabled by default so wiped/clean environments stay clean.
 * Set APP_SEED_DEMO=true to re-enable sample society/user seeding.
 */
function shouldSeedDemoData(): bool {
    if (function_exists('envValue')) {
        return strtolower(trim((string)envValue('APP_SEED_DEMO', 'false'))) === 'true';
    }
    return strtolower(trim((string)(getenv('APP_SEED_DEMO') ?: 'false'))) === 'true';
}

/**
 * Ensures all registered resident accounts (Units A-101, B-801, A-32, C-H, B-Ty)
 * exist across both local development and live production environments when demo seeding is enabled.
 */
function ensureRegisteredResidentsSeeded(PDO $conn): void {
    if (!shouldSeedDemoData()) {
        return;
    }
    try {
        $sql = "INSERT IGNORE INTO sms_users (id, society_id, email, password_hash, role_id, status, created_at) VALUES
            (5, 1, 'yarun520@gmail.com', '\$2y\$10\$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 3, 'active', '2026-08-06 22:36:11'),
            (6, 1, 'yarun037@gmail.com', '\$2y\$10\$fCzPYbrySVLnHHFSHj7QgOCXAcv0Oh0Iw6crtklGFVEhf/TAb6OWu', 3, 'active', '2026-08-06 22:39:22'),
            (7, 1, 'bosdikee@gmail.com', '\$2y\$10\$iAiYKIlLPNt4UoXY2b6Xu.fpfo/MDWU09WutnR0/DVXfO8Zut4QE2', 3, 'active', '2026-08-06 23:58:44'),
            (8, 1, 'laundarirani@gmail.com', '\$2y\$10\$Z2uyhQTQLDEzyt6BzIm7t.Ly16ON0D39uav04mM9AxhMIPrpq7gZK', 3, 'active', '2026-08-07 00:00:10'),
            (9, 1, 'ohhyehhbaby@ohh.com', '\$2y\$10\$Z0fvr8Zg7ox58t7EVAnDVe2PIaXp7xOSREooyfNRxC97nnxiQAW3.', 3, 'active', '2026-08-07 00:01:44');

        INSERT IGNORE INTO sms_user_profiles (user_id, first_name, last_name, phone_number) VALUES
            (5, 'Arun', 'Yadav', '9026521138'),
            (6, 'Fateh', 'Singh', '+91 9119810565'),
            (7, 'Bosdiee', 'Kee', '982536'),
            (8, 'Laundri', 'Rani', '2580'),
            (9, 'BABY', '', '258');

        INSERT IGNORE INTO sms_user_units (id, society_id, user_id, unit_number, occupancy_type, move_in_date, move_out_date, is_current_occupant) VALUES
            (13, 1, 5, 'A-101', 'owner', '2026-08-06', NULL, 1),
            (14, 1, 6, 'B-801', 'tenant', '2026-08-06', '2026-10-17', 1),
            (15, 1, 7, 'A-32', 'owner', '2026-08-06', NULL, 1),
            (16, 1, 8, 'C-H', 'owner', '2026-08-06', NULL, 1),
            (17, 1, 9, 'B-Ty', 'owner', '2026-08-06', NULL, 1);

        UPDATE sms_users SET status = 'active' WHERE id IN (5, 6, 7, 8, 9) AND status != 'active';
        UPDATE sms_user_units SET is_current_occupant = 1 WHERE user_id IN (5, 6, 7, 8, 9);";

        $statements = splitSqlStatements($sql);
        foreach ($statements as $stmt) {
            $trimmed = trim($stmt);
            if ($trimmed !== '') {
                try {
                    $conn->exec($trimmed);
                } catch (Throwable $e) {}
            }
        }
    } catch (Throwable $ex) {
        error_log('ensureRegisteredResidentsSeeded notice: ' . $ex->getMessage());
    }
}

/**
 * Automatically applies non-destructive schema upgrades, new tables, and column alterations.
 */
function ensureSchemaUpgrades(PDO $conn): void {
    try {
        // 1. Upgrade sms_visitor_passes (valid_until 48-hour expiration)
        $chkPasses = $conn->query("SHOW COLUMNS FROM sms_visitor_passes LIKE 'valid_until'")->fetch();
        if (!$chkPasses) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_visitor_passes ADD COLUMN valid_until DATETIME NULL AFTER valid_date; UPDATE sms_visitor_passes SET valid_until = DATE_ADD(created_at, INTERVAL 48 HOUR) WHERE valid_until IS NULL;");
        }

        // 2. Upgrade sms_visitors (visitor_tag separation & status ENUM consistency)
        $chkVisitorTag = $conn->query("SHOW COLUMNS FROM sms_visitors LIKE 'visitor_tag'")->fetch();
        if (!$chkVisitorTag) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_visitors ADD COLUMN visitor_tag VARCHAR(50) NOT NULL DEFAULT 'Guest' AFTER visitor_name");
        }
        $chkVisitorStatus = $conn->query("SHOW COLUMNS FROM sms_visitors LIKE 'status'")->fetch();
        $visStatusType = (string)($chkVisitorStatus['Type'] ?? '');
        if ($chkVisitorStatus && !str_contains($visStatusType, "'Pending'")) {
            execSqlStatementsWithFkFallback($conn, "
                ALTER TABLE sms_visitors MODIFY COLUMN status ENUM('Pending', 'Pending Approval', 'Entered', 'Denied', 'Exited') NOT NULL DEFAULT 'Pending';
                UPDATE sms_visitors SET status = 'Pending' WHERE (status = '' OR status = 'Pending Approval' OR status IS NULL) AND exit_time IS NULL AND entry_time >= DATE_SUB(NOW(), INTERVAL 1 DAY);
                UPDATE sms_visitors SET status = 'Exited' WHERE (status = '' OR status = 'Pending Approval' OR status IS NULL);
                ALTER TABLE sms_visitors MODIFY COLUMN status ENUM('Pending', 'Entered', 'Denied', 'Exited') NOT NULL DEFAULT 'Pending';
            ");
        }

        // 3. Upgrade sms_emergency_alerts (coordinates, description, personnel assignment, cancelled lifecycle)
        $chkAlertDesc = $conn->query("SHOW COLUMNS FROM sms_emergency_alerts LIKE 'description'")->fetch();
        if (!$chkAlertDesc) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_emergency_alerts ADD COLUMN description TEXT NULL AFTER status");
        }
        $chkAlertCoords = $conn->query("SHOW COLUMNS FROM sms_emergency_alerts LIKE 'latitude'")->fetch();
        if (!$chkAlertCoords) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_emergency_alerts ADD COLUMN latitude DECIMAL(10, 8) NULL AFTER description, ADD COLUMN longitude DECIMAL(11, 8) NULL AFTER latitude");
        }
        $chkAlertAssign = $conn->query("SHOW COLUMNS FROM sms_emergency_alerts LIKE 'assigned_to'")->fetch();
        if (!$chkAlertAssign) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_emergency_alerts ADD COLUMN assigned_to BIGINT NULL AFTER notes, ADD COLUMN resolved_by BIGINT NULL AFTER assigned_to, ADD COLUMN resolved_at DATETIME NULL AFTER resolved_by, ADD COLUMN cancelled_at DATETIME NULL AFTER resolved_at, ADD COLUMN cancellation_reason VARCHAR(255) NULL AFTER cancelled_at");
        }
        // Expand alert_type and status
        execSqlStatementsWithFkFallback($conn, "
            ALTER TABLE sms_emergency_alerts MODIFY alert_type VARCHAR(60) NOT NULL DEFAULT 'General SOS';
            ALTER TABLE sms_emergency_alerts MODIFY status ENUM('Active', 'Acknowledged', 'Responding', 'Resolved', 'Cancelled') DEFAULT 'Active';
        ");

        // 4. Create New Modules Tables (statement-by-statement with FK fallback for MyISAM legacy tables)
        execSqlStatementsWithFkFallback($conn, "
            CREATE TABLE IF NOT EXISTS sms_society_facilities (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                facility_name VARCHAR(100) NOT NULL,
                description TEXT NULL,
                location VARCHAR(100) NULL,
                capacity INT DEFAULT 20,
                open_time TIME DEFAULT '06:00:00',
                close_time TIME DEFAULT '22:00:00',
                rules TEXT NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_facilities_society (society_id, is_active),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_facility_bookings (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                facility_id BIGINT NOT NULL,
                resident_id BIGINT NOT NULL,
                booking_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                status ENUM('Confirmed', 'Cancelled') DEFAULT 'Confirmed',
                notes VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_bookings_lookup (society_id, facility_id, booking_date),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE,
                FOREIGN KEY (facility_id) REFERENCES sms_society_facilities(id) ON DELETE CASCADE,
                FOREIGN KEY (resident_id) REFERENCES sms_users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_family_members (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                resident_id BIGINT NOT NULL,
                unit_number VARCHAR(20) NOT NULL,
                full_name VARCHAR(100) NOT NULL,
                relation VARCHAR(50) NOT NULL,
                phone_number VARCHAR(20) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_family_resident (society_id, resident_id),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE,
                FOREIGN KEY (resident_id) REFERENCES sms_users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_domestic_staff (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                staff_name VARCHAR(100) NOT NULL,
                staff_type VARCHAR(50) NOT NULL,
                phone_number VARCHAR(20) NULL,
                photo_path VARCHAR(255) NULL,
                pass_code VARCHAR(20) NULL,
                rating DECIMAL(2, 1) DEFAULT 4.5,
                is_verified TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_staff_society (society_id, staff_type),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_resident_staff_mapping (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                resident_id BIGINT NOT NULL,
                staff_id BIGINT NOT NULL,
                unit_number VARCHAR(20) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_resident_staff (resident_id, staff_id),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE,
                FOREIGN KEY (resident_id) REFERENCES sms_users(id) ON DELETE CASCADE,
                FOREIGN KEY (staff_id) REFERENCES sms_domestic_staff(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_marketplace_listings (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                seller_id BIGINT NOT NULL,
                unit_number VARCHAR(20) NOT NULL,
                title VARCHAR(150) NOT NULL,
                description TEXT NOT NULL,
                category VARCHAR(50) NOT NULL,
                price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
                item_condition ENUM('New', 'Like New', 'Good', 'Used') NOT NULL DEFAULT 'Good',
                contact_preference ENUM('Phone', 'WhatsApp', 'In-Person') NOT NULL DEFAULT 'Phone',
                contact_number VARCHAR(20) NULL,
                status ENUM('Active', 'Sold', 'Archived') DEFAULT 'Active',
                views_count INT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL,
                INDEX idx_mkt_society_status (society_id, status, category),
                INDEX idx_mkt_seller (seller_id, created_at),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE,
                FOREIGN KEY (seller_id) REFERENCES sms_users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_marketplace_images (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                listing_id BIGINT NOT NULL,
                image_path VARCHAR(255) NOT NULL,
                is_primary TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_mkt_images_listing (listing_id),
                FOREIGN KEY (listing_id) REFERENCES sms_marketplace_listings(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_marketplace_saved (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT NOT NULL,
                listing_id BIGINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_user_saved (user_id, listing_id),
                FOREIGN KEY (user_id) REFERENCES sms_users(id) ON DELETE CASCADE,
                FOREIGN KEY (listing_id) REFERENCES sms_marketplace_listings(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_marketplace_reports (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                listing_id BIGINT NOT NULL,
                reporter_id BIGINT NOT NULL,
                reason VARCHAR(255) NOT NULL,
                status ENUM('Pending', 'Reviewed', 'Dismissed') DEFAULT 'Pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_reports_lookup (society_id, status),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE,
                FOREIGN KEY (listing_id) REFERENCES sms_marketplace_listings(id) ON DELETE CASCADE,
                FOREIGN KEY (reporter_id) REFERENCES sms_users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_ad_settings (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                ads_enabled TINYINT(1) DEFAULT 1,
                adsense_publisher_id VARCHAR(100) NULL,
                adsense_slot_id VARCHAR(100) NULL,
                admob_enabled TINYINT(1) NOT NULL DEFAULT 0,
                admob_banner_unit_id VARCHAR(120) NULL,
                allow_resident_ads TINYINT(1) DEFAULT 1,
                ad_contact_name VARCHAR(120) NULL,
                ad_contact_phone VARCHAR(30) NULL,
                ad_contact_email VARCHAR(150) NULL,
                ad_upi_id VARCHAR(120) NULL,
                platform_allow_resident_ads TINYINT(1) NOT NULL DEFAULT 1,
                platform_ad_contact_name VARCHAR(120) NULL,
                platform_ad_contact_phone VARCHAR(30) NULL,
                platform_ad_contact_email VARCHAR(150) NULL,
                platform_ad_upi_id VARCHAR(120) NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_ad_settings_society (society_id),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_advertisement_packages (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NULL DEFAULT NULL,
                package_name VARCHAR(100) NOT NULL,
                duration_days INT NOT NULL,
                price DECIMAL(10, 2) NOT NULL,
                description VARCHAR(255) NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ad_pkg_soc (society_id, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_advertisements (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NULL,
                advertiser_name VARCHAR(100) NOT NULL,
                company_name VARCHAR(100) NULL,
                company_logo_path VARCHAR(255) NULL,
                user_id BIGINT NULL,
                ad_type ENUM('Google_AdSense', 'Custom_Banner', 'Resident_Paid', 'Company_Sponsored') NOT NULL DEFAULT 'Company_Sponsored',
                headline VARCHAR(150) NOT NULL,
                body_text TEXT NULL,
                banner_image_path VARCHAR(255) NULL,
                target_url VARCHAR(500) NULL,
                contact_phone VARCHAR(25) NULL,
                category VARCHAR(50) DEFAULT 'Food',
                offer_badge VARCHAR(50) NULL,
                cta_text VARCHAR(50) DEFAULT 'View Offer',
                display_locations VARCHAR(255) DEFAULT 'dashboard_banner,carousel,offers_deals',
                target_audience ENUM('all', 'owners', 'tenants') DEFAULT 'all',
                priority INT DEFAULT 5,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                status ENUM('Draft', 'Pending_Approval', 'Active', 'Paused', 'Expired', 'Rejected') DEFAULT 'Active',
                impressions_count INT DEFAULT 0,
                clicks_count INT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ads_lookup (society_id, status, start_date, end_date),
                INDEX idx_ads_category (society_id, category, status),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_advertisement_analytics (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                advertisement_id BIGINT NOT NULL,
                society_id INT NOT NULL,
                event_type ENUM('impression', 'click') NOT NULL,
                placement VARCHAR(50) NULL,
                user_id BIGINT NULL,
                ip_address VARCHAR(45) NULL,
                user_agent VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ad_analytics_event (advertisement_id, event_type, created_at),
                INDEX idx_ad_analytics_society (society_id, created_at),
                FOREIGN KEY (advertisement_id) REFERENCES sms_advertisements(id) ON DELETE CASCADE,
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

            CREATE TABLE IF NOT EXISTS sms_advertisement_payments (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                society_id INT NOT NULL,
                ad_id BIGINT NOT NULL,
                user_id BIGINT NOT NULL,
                package_id BIGINT NOT NULL,
                amount DECIMAL(10, 2) NOT NULL,
                payment_method ENUM('UPI_Transfer', 'Bank_Transfer', 'Cash', 'Cheque') NOT NULL,
                transaction_ref VARCHAR(100) NOT NULL,
                payment_status ENUM('Pending_Approval', 'Approved', 'Rejected') DEFAULT 'Pending_Approval',
                approved_by BIGINT NULL,
                approved_at DATETIME NULL,
                notes TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ad_payments_lookup (society_id, payment_status),
                FOREIGN KEY (society_id) REFERENCES sms_societies(id) ON DELETE CASCADE,
                FOREIGN KEY (ad_id) REFERENCES sms_advertisements(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES sms_users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // 4b. Perform incremental column additions on sms_advertisements if already existing
        $chkCompany = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'company_name'")->fetch();
        if (!$chkCompany) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN company_name VARCHAR(100) NULL AFTER advertiser_name");
        }
        $chkLogo = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'company_logo_path'")->fetch();
        if (!$chkLogo) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN company_logo_path VARCHAR(255) NULL AFTER company_name");
        }
        $chkCategory = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'category'")->fetch();
        if (!$chkCategory) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN category VARCHAR(50) DEFAULT 'Food' AFTER target_url");
        }
        $chkPhone = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'contact_phone'")->fetch();
        if (!$chkPhone) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN contact_phone VARCHAR(25) NULL AFTER category");
        }
        $chkBadge = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'offer_badge'")->fetch();
        if (!$chkBadge) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN offer_badge VARCHAR(50) NULL AFTER contact_phone");
        }
        $chkCta = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'cta_text'")->fetch();
        if (!$chkCta) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN cta_text VARCHAR(50) DEFAULT 'View Offer' AFTER offer_badge");
        }
        $chkAudience = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'target_audience'")->fetch();
        if (!$chkAudience) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN target_audience ENUM('all', 'owners', 'tenants') DEFAULT 'all' AFTER display_locations");
        }
        $chkPlanTier = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'target_plan_tier'")->fetch();
        if (!$chkPlanTier) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN target_plan_tier ENUM('all', 'free', 'paid') NOT NULL DEFAULT 'all' AFTER target_audience");
        }
        // Discussion post multi-image support
        try {
            $chkDiscImg = $conn->query("SHOW COLUMNS FROM sms_discussions LIKE 'image_path'")->fetch();
            if (!$chkDiscImg) {
                execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_discussions ADD COLUMN image_path TEXT NULL AFTER content");
            } elseif (stripos((string)($chkDiscImg['Type'] ?? ''), 'varchar') !== false) {
                execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_discussions MODIFY COLUMN image_path TEXT NULL");
            }
        } catch (Throwable $discEx) {
            error_log('sms_discussions image_path migration notice: ' . $discEx->getMessage());
        }
        try {
            $saasIdx = $conn->query("SHOW INDEX FROM sms_saas_invoices WHERE Key_name = 'uq_saas_payment_ref'")->fetch();
            if (!$saasIdx) {
                $dupRef = (int)$conn->query("SELECT COUNT(*) FROM (SELECT payment_ref FROM sms_saas_invoices WHERE payment_ref IS NOT NULL AND payment_ref != '' GROUP BY payment_ref HAVING COUNT(*) > 1) d")->fetchColumn();
                if ($dupRef === 0) {
                    $conn->exec("ALTER TABLE sms_saas_invoices ADD UNIQUE KEY uq_saas_payment_ref (payment_ref)");
                }
            }
        } catch (Throwable $idxEx) {
            error_log('uq_saas_payment_ref migration notice: ' . $idxEx->getMessage());
        }
        try {
            $payIdx = $conn->query("SHOW INDEX FROM sms_payments WHERE Key_name = 'uq_payment_soc_tx'")->fetch();
            if (!$payIdx) {
                $dupTx = (int)$conn->query("SELECT COUNT(*) FROM (SELECT society_id, transaction_id FROM sms_payments WHERE transaction_id IS NOT NULL AND transaction_id != '' GROUP BY society_id, transaction_id HAVING COUNT(*) > 1) d")->fetchColumn();
                if ($dupTx === 0) {
                    $conn->exec("ALTER TABLE sms_payments ADD UNIQUE KEY uq_payment_soc_tx (society_id, transaction_id)");
                }
            }
        } catch (Throwable $idxEx) {
            error_log('uq_payment_soc_tx migration notice: ' . $idxEx->getMessage());
        }
        $chkPriority = $conn->query("SHOW COLUMNS FROM sms_advertisements LIKE 'priority'")->fetch();
        if (!$chkPriority) {
            execSqlStatementsWithFkFallback($conn, "ALTER TABLE sms_advertisements ADD COLUMN priority INT DEFAULT 5 AFTER target_audience");
        }
        try {
            if (!$conn->query("SHOW COLUMNS FROM sms_ad_settings LIKE 'admob_enabled'")->fetch()) {
                $conn->exec("ALTER TABLE sms_ad_settings ADD COLUMN admob_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER adsense_slot_id");
            }
            if (!$conn->query("SHOW COLUMNS FROM sms_ad_settings LIKE 'admob_banner_unit_id'")->fetch()) {
                $conn->exec("ALTER TABLE sms_ad_settings ADD COLUMN admob_banner_unit_id VARCHAR(120) NULL AFTER admob_enabled");
            }
            $adSettingCols = [
                'ad_contact_name' => "VARCHAR(120) NULL AFTER allow_resident_ads",
                'ad_contact_phone' => "VARCHAR(30) NULL AFTER ad_contact_name",
                'ad_contact_email' => "VARCHAR(150) NULL AFTER ad_contact_phone",
                'ad_upi_id' => "VARCHAR(120) NULL AFTER ad_contact_email",
                'platform_allow_resident_ads' => "TINYINT(1) NOT NULL DEFAULT 1 AFTER ad_upi_id",
                'platform_ad_contact_name' => "VARCHAR(120) NULL AFTER platform_allow_resident_ads",
                'platform_ad_contact_phone' => "VARCHAR(30) NULL AFTER platform_ad_contact_name",
                'platform_ad_contact_email' => "VARCHAR(150) NULL AFTER platform_ad_contact_phone",
                'platform_ad_upi_id' => "VARCHAR(120) NULL AFTER platform_ad_contact_email",
            ];
            foreach ($adSettingCols as $col => $def) {
                if (!$conn->query("SHOW COLUMNS FROM sms_ad_settings LIKE '{$col}'")->fetch()) {
                    $conn->exec("ALTER TABLE sms_ad_settings ADD COLUMN {$col} {$def}");
                }
            }
            if (!$conn->query("SHOW COLUMNS FROM sms_advertisement_packages LIKE 'society_id'")->fetch()) {
                $conn->exec("ALTER TABLE sms_advertisement_packages ADD COLUMN society_id INT NULL DEFAULT NULL AFTER id, ADD INDEX idx_ad_pkg_soc (society_id, is_active)");
            }
        } catch (Throwable $admobColEx) {
            error_log('sms_ad_settings admob columns migration notice: ' . $admobColEx->getMessage());
        }
        execSqlStatementsWithFkFallback($conn, "
            ALTER TABLE sms_advertisements MODIFY COLUMN ad_type ENUM('Google_AdSense', 'Custom_Banner', 'Resident_Paid', 'Company_Sponsored') NOT NULL DEFAULT 'Company_Sponsored';
            ALTER TABLE sms_advertisements MODIFY COLUMN status ENUM('Draft', 'Pending_Approval', 'Active', 'Paused', 'Expired', 'Rejected') DEFAULT 'Active';
        ");
        try {
            $subMsCols = [
                'starts_at_ms' => 'BIGINT NULL DEFAULT NULL AFTER starts_at',
                'expires_at_ms' => 'BIGINT NULL DEFAULT NULL AFTER expires_at',
                'grace_until_ms' => 'BIGINT NULL DEFAULT NULL AFTER grace_until',
                'renewal_reminder_sent_ms' => 'BIGINT NULL DEFAULT NULL AFTER grace_until_ms',
                'expired_followup_count' => 'TINYINT NOT NULL DEFAULT 0 AFTER renewal_reminder_sent_ms',
                'expired_followup_last_ms' => 'BIGINT NULL DEFAULT NULL AFTER expired_followup_count',
            ];
            foreach ($subMsCols as $col => $def) {
                if (!$conn->query("SHOW COLUMNS FROM sms_society_subscriptions LIKE '{$col}'")->fetch()) {
                    $conn->exec("ALTER TABLE sms_society_subscriptions ADD COLUMN {$col} {$def}");
                }
            }
            $conn->exec(
                "UPDATE sms_society_subscriptions
                 SET starts_at_ms = COALESCE(starts_at_ms, IF(starts_at IS NOT NULL, FLOOR(UNIX_TIMESTAMP(starts_at) * 1000), NULL)),
                     expires_at_ms = COALESCE(expires_at_ms, IF(expires_at IS NOT NULL, FLOOR(UNIX_TIMESTAMP(expires_at) * 1000), NULL)),
                     grace_until_ms = COALESCE(grace_until_ms, IF(grace_until IS NOT NULL, FLOOR(UNIX_TIMESTAMP(grace_until) * 1000), NULL))
                 WHERE starts_at_ms IS NULL OR expires_at_ms IS NULL OR grace_until_ms IS NULL"
            );
            if (!$conn->query("SHOW COLUMNS FROM sms_societies LIKE 'resident_blocked'")->fetch()) {
                $conn->exec("ALTER TABLE sms_societies ADD COLUMN resident_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
            }
        } catch (Throwable $subMsEx) {
            error_log('sms_society_subscriptions epoch ms migration notice: ' . $subMsEx->getMessage());
        }

        // 5. Demo/package seeding disabled by default unless APP_SEED_DEMO=true
        if (shouldSeedDemoData()) {
            execSqlStatementsWithFkFallback($conn, "
                INSERT IGNORE INTO sms_advertisement_packages (id, package_name, duration_days, price, description, is_active) VALUES
                (1, 'Basic Campaign', 7, 499.00, 'Display your business ad on the Resident Dashboard for 7 days', 1),
                (2, 'Standard Campaign', 15, 999.00, 'Featured across Resident Dashboard & Offers & Deals for 15 days', 1),
                (3, 'Premium Campaign', 30, 1499.00, 'Featured banner across Dashboard, Offers, Marketplace & Notice Board for 30 days', 1),
                (4, 'Featured Partner', 30, 2499.00, 'Maximum exposure across all community placements with top priority carousel position', 1);
            ");
        }

        if (shouldSeedDemoData()) {
            execSqlStatementsWithFkFallback($conn, "
                INSERT IGNORE INTO sms_society_facilities (id, society_id, facility_name, description, location, capacity, open_time, close_time) VALUES
                (1, 1, 'Clubhouse & Banquet', 'Multi-purpose hall for community gatherings, birthday celebrations and events', 'Ground Floor, Block A', 100, '08:00:00', '23:00:00'),
                (2, 1, 'Fitness Gymnasium', 'Fully equipped gym with cardio, weights and strength equipment', '1st Floor, Clubhouse', 30, '06:00:00', '22:00:00'),
                (3, 1, 'Swimming Pool', 'Olympic standard pool with baby splash pool and certified lifeguard', 'Central Garden Area', 40, '06:30:00', '20:30:00'),
                (4, 1, 'Badminton Court', 'Indoor wooden flooring court with night lighting', 'Sports Complex', 8, '06:00:00', '22:00:00');

                INSERT IGNORE INTO sms_domestic_staff (id, society_id, staff_name, staff_type, phone_number, is_verified) VALUES
                (1, 1, 'Sunita Devi', 'Maid', '9871122334', 1),
                (2, 1, 'Rajesh Kumar', 'Driver', '9872233445', 1),
                (3, 1, 'Meena Sharma', 'Cook', '9873344556', 1),
                (4, 1, 'Kailash Nath', 'Cleaner', '9874455667', 1);

                INSERT IGNORE INTO sms_ad_settings (id, society_id, ads_enabled, allow_resident_ads) VALUES
                (1, 1, 1, 1);

                INSERT IGNORE INTO sms_advertisements (id, society_id, advertiser_name, company_name, company_logo_path, ad_type, headline, body_text, banner_image_path, target_url, contact_phone, category, offer_badge, cta_text, display_locations, target_audience, priority, start_date, end_date, status, impressions_count, clicks_count) VALUES
                (1, 1, 'Zomato', 'Zomato', 'logos/zomato.svg', 'Company_Sponsored', 'Craving Delicious Food? Flat 50% OFF!', 'Order your favorite biryani, pizza, North Indian delicacies & desserts from top-rated restaurants near you. Use code SECURE50 at checkout.', 'banners/zomato_banner.svg', 'https://www.zomato.com', NULL, 'Food', 'FLAT 50% OFF', 'Order Now', 'dashboard_banner,carousel,offers_deals', 'all', 9, '2026-01-01', '2027-12-31', 'Active', 142, 28),
                (2, 1, 'Blinkit', 'Blinkit', 'logos/blinkit.svg', 'Company_Sponsored', 'Groceries at your Gate in 10 Minutes', 'Fresh milk, farm veggies, bread, eggs, baby care and household staples delivered right to your doorstep in 10 minutes.', 'banners/blinkit_banner.svg', 'https://blinkit.com', NULL, 'Grocery', '10-MIN DELIVERY', 'Order Groceries', 'dashboard_banner,carousel,offers_deals', 'all', 9, '2026-01-01', '2027-12-31', 'Active', 189, 34),
                (3, 1, 'Swiggy', 'Swiggy', 'logos/swiggy.svg', 'Company_Sponsored', 'Unlimited Free Delivery with Swiggy One', 'Enjoy delicious meals delivered hot and fast in under 30 mins from 1000+ handpicked neighborhood kitchens.', 'banners/swiggy_banner.svg', 'https://www.swiggy.com', NULL, 'Food', 'FREE DELIVERY', 'View Swiggy Deals', 'carousel,offers_deals,community', 'all', 8, '2026-01-01', '2027-12-31', 'Active', 95, 17),
                (4, 1, 'Amazon India', 'Amazon', 'logos/amazon.svg', 'Company_Sponsored', 'Great Indian Home & Kitchen Carnival – Up to 60% OFF', 'Upgrade your home with smart appliances, cookware, electronics, and daily home needs. Fast next-day Prime delivery for society residents.', 'banners/amazon_banner.svg', 'https://www.amazon.in', NULL, 'Shopping', 'UP TO 60% OFF', 'Shop Now', 'dashboard_cards,offers_deals,marketplace', 'all', 8, '2026-01-01', '2027-12-31', 'Active', 110, 22),
                (5, 1, 'Zepto', 'Zepto', 'logos/zepto.svg', 'Company_Sponsored', 'Superfast 10-Min Grocery Delivery – Flat ₹150 OFF', 'Get fresh fruits, groceries, snacks & cold drinks in 10 minutes. First 3 orders enjoy zero delivery fee and flat instant cashback.', 'banners/blinkit_banner.svg', 'https://www.zeptonow.com', NULL, 'Grocery', 'FLAT ₹150 OFF', 'Shop on Zepto', 'carousel,offers_deals', 'all', 7, '2026-01-01', '2027-12-31', 'Active', 78, 14),
                (6, 1, 'The Royal Spice Restaurant', 'The Royal Spice', 'logos/restaurant.svg', 'Company_Sponsored', 'Exclusive 20% Society Resident Dining & Home Delivery', 'Authentic Mughlai, Tandoor & Chinese cuisine right across Sector 14. Show your SecureGate resident badge or call directly for quick door delivery.', 'banners/restaurant_banner.svg', 'https://maps.google.com', '+91 9876543210', 'Food', '20% RESIDENT DISCOUNT', 'Call Restaurant', 'offers_deals,notice_board,community', 'all', 6, '2026-01-01', '2027-12-31', 'Active', 64, 11);
            ");
        }
    } catch (Throwable $e) {
        error_log('ensureSchemaUpgrades legacy block notice: ' . $e->getMessage());
    }

    try {
        require_once __DIR__ . '/migrations/v2_migrations.php';
        runV2Migrations($conn);
    } catch (Throwable $e) {
        error_log('ensureSchemaUpgrades v2 block notice: ' . $e->getMessage());
    }
}

/**
 * Split an SQL string into individual queries by semicolon, respecting quotes and comments.
 */
function splitSqlStatements(string $sql): array {
    $statements = [];
    $current = '';
    $inSingleQuote = false;
    $inDoubleQuote = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;
    $length = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

        // Comments handling
        if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
            if (!$inLineComment && !$inBlockComment) {
                if ($char === '-' && $next === '-') {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($char === '/' && $next === '*') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            } elseif ($inLineComment) {
                if ($char === "\n") {
                    $inLineComment = false;
                }
                continue;
            } elseif ($inBlockComment) {
                if ($char === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }
        }

        // Quotes handling
        if ($char === "'" && !$inDoubleQuote && !$inBacktick) {
            $inSingleQuote = !$inSingleQuote;
        } elseif ($char === '"' && !$inSingleQuote && !$inBacktick) {
            $inDoubleQuote = !$inDoubleQuote;
        } elseif ($char === '`' && !$inSingleQuote && !$inDoubleQuote) {
            $inBacktick = !$inBacktick;
        }

        // Statement separator
        if ($char === ';' && !$inSingleQuote && !$inDoubleQuote && !$inBacktick && !$inLineComment && !$inBlockComment) {
            $t = trim($current);
            if ($t !== '') {
                $statements[] = $t;
            }
            $current = '';
            continue;
        }

        $current .= $char;
    }

    $t = trim($current);
    if ($t !== '') {
        $statements[] = $t;
    }

    return $statements;
}

/**
 * Executes multi-statement SQL one statement at a time, automatically stripping FOREIGN KEY
 * clauses if a shared hosting MySQL server rejects FKs against legacy MyISAM parent tables.
 */
function execSqlStatementsWithFkFallback(PDO $conn, string $sql): void {
    foreach (splitSqlStatements($sql) as $stmt) {
        $trimmed = trim((string)preg_replace('/^(?:\s*(?:--[^\r\n]*|\/\*[\s\S]*?\*\/)\s*)*/', '', $stmt));
        if ($trimmed === '') {
            continue;
        }
        try {
            $conn->exec($trimmed);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            if (
                preg_match('/^CREATE\s+TABLE/i', $trimmed) &&
                (str_contains($msg, '150') || str_contains($msg, '1215') || str_contains($msg, '1824') || str_contains($msg, '3780') || stripos($msg, 'foreign key') !== false)
            ) {
                $noFk = preg_replace(
                    '/,\s*(?:CONSTRAINT\s+`?[^`\s]+`?\s+)?FOREIGN\s+KEY\s*\([^)]+\)\s*REFERENCES\s+[`a-zA-Z0-9_.]+\s*\([^)]+\)(?:\s+ON\s+(?:DELETE|UPDATE)\s+(?:CASCADE|SET\s+NULL|RESTRICT|NO\s+ACTION))*/i',
                    '',
                    $trimmed
                );
                if (is_string($noFk) && $noFk !== '' && $noFk !== $trimmed) {
                    try {
                        $conn->exec($noFk);
                        continue;
                    } catch (Throwable $e2) {
                        error_log('execSqlStatementsWithFkFallback retry notice: ' . $e2->getMessage());
                    }
                }
            }
            error_log('execSqlStatementsWithFkFallback notice: ' . $msg . ' | SQL: ' . substr($trimmed, 0, 120));
        }
    }
}
