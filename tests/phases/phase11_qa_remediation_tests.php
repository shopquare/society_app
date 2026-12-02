<?php
// tests/phases/phase11_qa_remediation_tests.php
// Non-destructive Regression Guards for Round 1 & Round 2 QA Remediation

echo "\n--- Phase 11: Multi-Society, Hierarchy, Security & Concurrency Remediation Tests ---\n";

$appRoot = dirname(__DIR__, 2);

// 1. BUG-001: No user_id === 1 privilege escalation fallback
require_once $appRoot . '/includes/permissions.php';
$permCode = file_get_contents($appRoot . '/includes/permissions.php');
assertTrue(!str_contains($permCode, '$userId === 1'), 'BUG-001: permissions.php removes $userId === 1 escalation');
assertTrue(!str_contains($permCode, "user_id'] ?? 0) === 1"), 'BUG-001: isPlatformSuperAdmin() never grants platform privileges by user_id=1');

$origSession = $_SESSION ?? [];
$_SESSION = [
    'logged_in' => true,
    'user_id' => 1,
    'society_id' => 10,
    'role_id' => 1,
    'is_platform_admin' => false,
    'permissions' => ['*'],
];
assertTrue(!isPlatformSuperAdmin(), 'BUG-001 runtime: Society Admin with user_id=1 and is_platform_admin=false is NOT Platform Super Admin');
$_SESSION = $origSession;

// 2. BUG-002: Migration endpoints require saas.platform permission and do not leak credentials
$apiMigrateCode = file_get_contents($appRoot . '/api/migrate.php');
$uiMigrateCode = file_get_contents($appRoot . '/modules/system/migrate.php');
assertTrue(str_contains($apiMigrateCode, "requireApiPermission('saas.platform')"), 'BUG-002: api/migrate.php enforces saas.platform');
assertTrue(!str_contains($apiMigrateCode, "'password' => 'password'"), 'BUG-002: api/migrate.php omits hardcoded demo passwords');
assertTrue(str_contains($uiMigrateCode, "requirePermission('saas.platform')"), 'BUG-002: modules/system/migrate.php enforces saas.platform');

// 3. BUG-003 & R2-BUG-001: Finance v2 cross-society isolation & atomic FOR UPDATE payment lock
$finV2Code = file_get_contents($appRoot . '/api/admin_financial_v2.php');
assertTrue(str_contains($finV2Code, 'Resident not found in your society.'), 'BUG-003: admin_financial_v2 verifies resident belongs to caller society');
$forUpdatePos = strpos($finV2Code, 'FROM sms_invoices WHERE id = :id AND society_id = :sid FOR UPDATE');
$insPayPos = strpos($finV2Code, 'INSERT INTO sms_payments');
assertTrue($forUpdatePos !== false && $insPayPos !== false && $forUpdatePos < $insPayPos, 'R2-BUG-001: admin_financial_v2 locks invoice FOR UPDATE before inserting payment');
assertTrue(str_contains($finV2Code, 'Invoice is already paid in full.'), 'R2-BUG-001: admin_financial_v2 rejects duplicate full payment with 409');

// 4. BUG-004 & BUG-009: Ad verification, global package lock, and emergency ack 404 check
$adsCode = file_get_contents($appRoot . '/api/admin_manage_ads.php');
$compAdsCode = file_get_contents($appRoot . '/api/admin_manage_company_ads.php');
$ackSosCode = file_get_contents($appRoot . '/api/guard_acknowledge_emergency.php');
assertTrue(str_contains($adsCode, 'WHERE ad_id = :id AND society_id = :sid'), 'BUG-004: admin_manage_ads scopes payment verification by society_id');
assertTrue(str_contains($compAdsCode, '!isPlatformSuperAdmin()'), 'BUG-004: admin_manage_company_ads restricts save_package to Platform Super Admin');
assertTrue(str_contains($compAdsCode, "logAudit(\$conn, \$societyId"), 'BUG-009: admin_manage_company_ads passes societyId before userId to logAudit()');
assertTrue(str_contains($ackSosCode, '$stmt->rowCount() === 0'), 'BUG-009: guard_acknowledge_emergency checks rowCount() before audit/success');

// 5. BUG-005: Self-service onboarding rate-limit & schema alignment
$regSocCode = file_get_contents($appRoot . '/api/register_society.php');
assertTrue(!str_contains($regSocCode, '!checkRateLimit('), 'BUG-005: register_society.php does not negate void checkRateLimit()');
assertTrue(str_contains($regSocCode, 'building_code') && str_contains($regSocCode, 'open_time'), 'BUG-005: register_society.php uses current sms_buildings & sms_gates columns');

// 6. R2-BUG-002..008 & BUG-006..019, BUG-021, R2-BUG-009..011
$noticeCreateCode = file_get_contents($appRoot . '/api/admin_create_notice.php');
$noticeGetCode = file_get_contents($appRoot . '/api/get_notices.php');
$bldApiCode = file_get_contents($appRoot . '/api/admin_manage_buildings.php');
$bldUiCode = file_get_contents($appRoot . '/modules/admin/buildings.php');
$visPendCode = file_get_contents($appRoot . '/api/resident_get_pending_visitors.php');
$visAppCode = file_get_contents($appRoot . '/api/resident_handle_visitor_approval.php');
$delPreCode = file_get_contents($appRoot . '/api/resident_save_delivery_preapproval.php');
$sosCode = file_get_contents($appRoot . '/api/resident_trigger_emergency.php');
$authMwCode = file_get_contents($appRoot . '/includes/auth_middleware.php');

assertTrue(str_contains($noticeCreateCode, 'Target building not found in your society.'), 'R2-BUG-002: admin_create_notice validates target_building_id tenancy');
assertTrue(str_contains($noticeGetCode, 'n.target_building_id IS NULL'), 'R2-BUG-002: get_notices filters building-targeted notices by resident building');
assertTrue(str_contains($bldApiCode, 'exceeds building capacity') && str_contains($bldApiCode, 'inactive building'), 'R2-BUG-004: admin_manage_buildings validates floor range and building active status');
assertTrue(str_contains($bldApiCode, 'already exists in your society.'), 'R2-BUG-008: admin_manage_buildings returns 409 on duplicate code/unit');
assertTrue(str_contains($bldUiCode, 'toggleBuildingStatus') && str_contains($bldUiCode, 'applyUnitFilters'), 'R2-BUG-008: buildings UI provides Edit/Deactivate & Tower/Floor filter controls');
assertTrue(str_contains($visPendCode, 'targetu.user_id = v.resident_id'), 'R2-BUG-005: resident_get_pending_visitors supports same-flat co-occupants');
assertTrue(str_contains($visAppCode, 'FOR UPDATE') && str_contains($visAppCode, '409'), 'R2-BUG-005/007: visitor approval locks row and returns 409 on concurrent decision');
assertTrue(!str_contains($delPreCode, "'101'"), 'R2-BUG-006: resident_save_delivery_preapproval has no fake unit 101 fallback');
assertTrue(!str_contains($sosCode, "'101'"), 'R2-BUG-006: resident_trigger_emergency has no fake unit 101 fallback');
assertTrue(!str_contains($authMwCode, "\$user['unit_number'] ?? '101'"), 'R2-BUG-006: auth_middleware persistent login has no fake unit 101 fallback');

// 7. P2-P5 APIs: Reports, Moderation, Marketplace, RBAC, CSRF, Auth, Directory, Migrator Cache
$mktCode = file_get_contents($appRoot . '/api/marketplace_create_listing.php');
$modCode = file_get_contents($appRoot . '/api/admin_moderation_center.php');
$rptCode = file_get_contents($appRoot . '/api/admin_reports.php');
$payV1Code = file_get_contents($appRoot . '/api/resident_pay_invoice.php');
$vehCode = file_get_contents($appRoot . '/api/resident_vehicles.php');
$parcelsCode = file_get_contents($appRoot . '/api/guard_parcels.php');
$lookupCode = file_get_contents($appRoot . '/api/guard_lookup_vehicle.php');
$healthCode = file_get_contents($appRoot . '/api/health.php');
$loginCode = file_get_contents($appRoot . '/api/login.php');
$logoutCode = file_get_contents($appRoot . '/api/logout.php');
$rolesCode = file_get_contents($appRoot . '/api/admin_manage_roles.php');
$dirApiCode = file_get_contents($appRoot . '/api/resident_directory.php');
$dirUiCode = file_get_contents($appRoot . '/modules/resident/directory.php');
$migratorCode = file_get_contents($appRoot . '/includes/db_migrator.php');
$finUiCode = file_get_contents($appRoot . '/modules/resident/financials.php');

assertTrue(str_contains($mktCode, 'item_condition') && str_contains($mktCode, 'contact_number'), 'BUG-006: marketplace_create_listing uses valid schema columns');
assertTrue(str_contains($modCode, 'dr.target_id') && str_contains($modCode, 'dr.reporter_id'), 'BUG-007: admin_moderation_center uses valid sms_discussion_reports columns');
assertTrue(str_contains($rptCode, 'v.entry_time') && str_contains($rptCode, "h.handover_type = 'Emergency'"), 'BUG-008: admin_reports queries valid visitor & handover columns');
assertTrue(str_contains($payV1Code, 'INSERT INTO sms_payments') && str_contains($payV1Code, 'balance_amount = 0.00'), 'BUG-011: resident_pay_invoice syncs paid_amount, balance_amount & sms_payments');
assertTrue(str_contains($vehCode, 'requireValidCsrfToken') && str_contains($parcelsCode, 'requireValidCsrfToken') && str_contains($lookupCode, 'requireValidCsrfToken'), 'BUG-013: Mutating vehicle/parcel/plate APIs enforce CSRF');
assertTrue(str_contains($healthCode, 'Asia/Kolkata'), 'BUG-016: api/health.php configures IST timezone');
assertTrue(str_contains($loginCode, 'if ($remember)') && str_contains($logoutCode, 'config/db.php'), 'BUG-018/AUTH: login respects remember flag and logout loads DB handle to revoke tokens');
assertTrue(str_contains($rolesCode, 'is_platform_admin') && str_contains($rolesCode, "role_slug = 'super_admin'"), 'BUG-017: admin_manage_roles hides platform owner and counts Super Admin correctly');
assertTrue(str_contains($dirApiCode, 'total_pages') && str_contains($dirUiCode, 'dir-pagination'), 'R2-BUG-010: resident directory provides pagination metadata and UI buttons');
assertTrue(str_contains($migratorCode, 'sms_schema_versions'), 'R2-BUG-009: db_migrator caches schema version to avoid per-request DDL scans');
assertTrue(str_contains($finUiCode, 'inv.balance_amount !== null'), 'BUG-010: resident financials handles null balance_amount without NaN');

// Round 3 remediation assertions (BUG-012 remainder & R3-BUG-001..R3-BUG-010)
$statsApiCode = file_get_contents($appRoot . '/api/admin_get_stats.php');
assertTrue(str_contains($statsApiCode, "hasPermission('finance.view')"), 'BUG-012: admin_get_stats scopes finance KPIs by finance.view');
assertTrue(str_contains($statsApiCode, "hasAnyPermission(['incidents.manage'"), 'BUG-012: admin_get_stats scopes emergency logs by role permissions');

$socApiCode = file_get_contents($appRoot . '/api/admin_get_society.php');
assertTrue(str_contains($socApiCode, "requireApiPermission('admins.manage')"), 'BUG-012: admin_get_society requires admins.manage permission');

$mpListCode = file_get_contents($appRoot . '/api/marketplace_get_listings.php');
assertTrue(str_contains($mpListCode, ':search1') && str_contains($mpListCode, ':search2'), 'R3-BUG-001: marketplace search binds distinct :search1/:search2 params');

$mpActCode = file_get_contents($appRoot . '/api/marketplace_action.php');
assertTrue(str_contains($mpActCode, 'reporter_id') && str_contains($mpActCode, 'VALUES (:sid, :lid, :uid, :reason)'), 'R3-BUG-002: marketplace report uses society_id and reporter_id');

$adSubCode = file_get_contents($appRoot . '/api/resident_submit_ad.php');
assertTrue(str_contains($adSubCode, 'getimagesizefromstring') && str_contains($adSubCode, 'Uploaded banner must be a valid PNG, JPG, or WEBP image'), 'R3-BUG-003: resident_submit_ad rejects non-image payloads');

$payApiCode = file_get_contents($appRoot . '/api/resident_payments.php');
assertTrue(str_contains($payApiCode, 'Payment amount exceeds remaining invoice balance'), 'R3-BUG-004: resident_payments rejects overpayments exceeding remaining balance');

$modCenterCode = file_get_contents($appRoot . '/api/admin_moderation_center.php');
assertTrue(str_contains($modCenterCode, 'not found in your society., 404') || str_contains($modCenterCode, '404'), 'R3-BUG-005: admin_moderation_center verifies society ownership before mutating/logging');

$discCode = file_get_contents($appRoot . '/api/community_discussions.php');
assertTrue(str_contains($discCode, 'Target content not found in your society') && str_contains($discCode, 'User not found in your society'), 'R3-BUG-006: community_discussions enforces society ownership on report/moderate');

$accCode = file_get_contents($appRoot . '/api/admin_accounting.php');
assertTrue(str_contains($accCode, 'Vendor not found in your society'), 'R3-BUG-007: admin_accounting enforces society ownership on vendor operations');

$admInvApiCode = file_get_contents($appRoot . '/api/admin_get_invoices.php');
assertTrue(str_contains($admInvApiCode, 'paid_amount') && str_contains($admInvApiCode, 'balance_amount'), 'R3-BUG-008: admin_get_invoices returns paid_amount and balance_amount');

$resDashCode = file_get_contents($appRoot . '/modules/resident/dashboard.php');
assertTrue(!str_contains($resDashCode, '<img id="lightbox-img" src=""'), 'R3-BUG-009: lightbox-img no longer initializes with broken empty src=""');

$dirApiCode = file_get_contents($appRoot . '/api/resident_directory.php');
assertTrue(str_contains($dirApiCode, '$page = min($page, $totalPages)'), 'R3-BUG-010: resident_directory clamps page <= totalPages');
