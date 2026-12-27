<?php
// api/platform_admin.php
// SaaS Platform Super Admin Console API: Societies, Plans, Billing & Support Tickets

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/audit_logger.php';
require_once __DIR__ . '/../includes/notification_service.php';
require_once __DIR__ . '/../includes/channels/EmailProvider.php';

initApi(['GET', 'POST']);
requireApiPermission('saas.platform');
if (!isPlatformSuperAdmin()) {
    jsonError('Forbidden: SaaS Platform Super Admin privileges strictly required.', 403);
}

$actorId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $filterSid = isset($_GET['society_id']) && $_GET['society_id'] !== '' ? (int)$_GET['society_id'] : 0;

        $societies = $conn->query(
            "SELECT s.*,
                    COALESCE(sub.status, 'Active') AS subscription_status,
                    sub.expires_at, sub.grace_until, sub.starts_at_ms, sub.expires_at_ms, sub.grace_until_ms, sub.billing_cycle,
                    sub.renewal_reminder_sent_ms, COALESCE(sub.expired_followup_count, 0) AS expired_followup_count, sub.expired_followup_last_ms,
                    p.id AS plan_id, p.plan_name, p.monthly_price, p.annual_price, p.max_flats, p.max_guards, p.max_gates,
                    (SELECT COUNT(*) FROM sms_users u WHERE u.society_id = s.id) AS total_users,
                    (SELECT COUNT(*) FROM sms_units un WHERE un.society_id = s.id) AS total_flats,
                    (SELECT COUNT(*) FROM sms_users ug WHERE ug.society_id = s.id AND ug.role_id = 4 AND ug.status = 'active') AS total_guards,
                    (SELECT COUNT(*) FROM sms_gates gt WHERE gt.society_id = s.id AND gt.is_active = 1) AS total_gates
             FROM sms_societies s
             LEFT JOIN sms_society_subscriptions sub ON s.id = sub.society_id
             LEFT JOIN sms_subscription_plans p ON sub.plan_id = p.id
             ORDER BY s.id ASC"
        )->fetchAll();
        require_once __DIR__ . '/../includes/saas_guard.php';
        processSaasSubscriptionReminders($conn, true);
        $nowMs = epochMsNow();
        $sevenDaysMs = 7 * 86400 * 1000;
        $subSummary = ['active' => 0, 'expiring_soon' => 0, 'expired' => 0];
        foreach ($societies as &$socRow) {
            $expMs = isset($socRow['expires_at_ms']) && $socRow['expires_at_ms'] !== null ? (int)$socRow['expires_at_ms'] : null;
            $graceMs = isset($socRow['grace_until_ms']) && $socRow['grace_until_ms'] !== null ? (int)$socRow['grace_until_ms'] : null;
            if (($socRow['subscription_status'] ?? '') !== 'Expired' && $expMs !== null && $expMs < $nowMs) {
                $socRow['subscription_status'] = ($graceMs !== null && $nowMs <= $graceMs) ? 'Grace_Period' : 'Expired';
            }
            $daysLeft = ($expMs !== null) ? (int)ceil(($expMs - $nowMs) / (86400 * 1000)) : null;
            $socRow['days_left'] = $daysLeft;
            if (($socRow['subscription_status'] ?? '') === 'Expired' || ($expMs !== null && $expMs <= $nowMs)) {
                $socRow['sub_health'] = 'expired';
                $subSummary['expired']++;
            } elseif ($expMs !== null && ($expMs - $nowMs) <= $sevenDaysMs) {
                $socRow['sub_health'] = 'expiring_soon';
                $subSummary['expiring_soon']++;
            } else {
                $socRow['sub_health'] = 'active';
                $subSummary['active']++;
            }
        }
        unset($socRow);

        $plans = $conn->query("SELECT * FROM sms_subscription_plans ORDER BY monthly_price ASC")->fetchAll();

        $invWhere = $filterSid > 0 ? "WHERE si.society_id = :fsid" : "";
        $invStmt = $conn->prepare(
            "SELECT si.*, s.society_name, p.plan_name
             FROM sms_saas_invoices si
             INNER JOIN sms_societies s ON si.society_id = s.id
             INNER JOIN sms_subscription_plans p ON si.plan_id = p.id
             {$invWhere}
             ORDER BY si.created_at DESC LIMIT 80"
        );
        if ($filterSid > 0) {
            $invStmt->bindValue(':fsid', $filterSid, PDO::PARAM_INT);
        }
        $invStmt->execute();
        $invoices = $invStmt->fetchAll();

        $tktWhere = $filterSid > 0 ? "WHERE t.society_id = :fsid" : "";
        $tktStmt = $conn->prepare(
            "SELECT t.*, s.society_name
             FROM sms_platform_tickets t
             INNER JOIN sms_societies s ON t.society_id = s.id
             {$tktWhere}
             ORDER BY FIELD(t.status, 'Open', 'In_Progress', 'Resolved', 'Closed'), t.created_at DESC LIMIT 80"
        );
        if ($filterSid > 0) {
            $tktStmt->bindValue(':fsid', $filterSid, PDO::PARAM_INT);
        }
        $tktStmt->execute();
        $tickets = $tktStmt->fetchAll();

        $userWhere = $filterSid > 0 ? "WHERE u.society_id = :fsid" : "";
        $userStmt = $conn->prepare(
            "SELECT u.id, u.society_id, u.email, u.role_id, COALESCE(u.is_platform_admin, 0) AS is_platform_admin, u.status, u.last_login,
                    r.role_name, s.society_name, s.society_code,
                    TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS full_name,
                    p.phone_number
             FROM sms_users u
             LEFT JOIN sms_roles r ON u.role_id = r.id
             LEFT JOIN sms_societies s ON u.society_id = s.id
             LEFT JOIN sms_user_profiles p ON u.id = p.user_id
             {$userWhere}
             ORDER BY COALESCE(u.is_platform_admin, 0) DESC, u.society_id ASC, u.role_id ASC, u.id ASC
             LIMIT 300"
        );
        if ($filterSid > 0) {
            $userStmt->bindValue(':fsid', $filterSid, PDO::PARAM_INT);
        }
        $userStmt->execute();
        $users = $userStmt->fetchAll();

        $auditWhere = $filterSid > 0 ? "WHERE al.society_id = :fsid" : "";
        $auditStmt = $conn->prepare(
            "SELECT al.id, al.society_id, al.user_id, al.action, al.entity_type, al.details, al.ip_address, al.created_at,
                    s.society_name, u.email AS actor_email
             FROM sms_audit_logs al
             LEFT JOIN sms_societies s ON al.society_id = s.id
             LEFT JOIN sms_users u ON al.user_id = u.id
             {$auditWhere}
             ORDER BY al.created_at DESC
             LIMIT 100"
        );
        if ($filterSid > 0) {
            $auditStmt->bindValue(':fsid', $filterSid, PDO::PARAM_INT);
        }
        $auditStmt->execute();
        $auditLogs = $auditStmt->fetchAll();

        $delivWhere = $filterSid > 0 ? "WHERE COALESCE(nd.society_id, n.society_id) = :fsid" : "";
        $delivStmt = $conn->prepare(
            "SELECT nd.id, COALESCE(nd.society_id, n.society_id) AS society_id, nd.channel, nd.priority, nd.status,
                    nd.attempts, nd.provider_response, nd.sent_at, nd.created_at,
                    n.title, n.category, u.email AS recipient_email, s.society_name
             FROM sms_notification_deliveries nd
             INNER JOIN sms_notifications n ON nd.notification_id = n.id
             LEFT JOIN sms_users u ON nd.user_id = u.id
             LEFT JOIN sms_societies s ON COALESCE(nd.society_id, n.society_id) = s.id
             {$delivWhere}
             ORDER BY nd.created_at DESC
             LIMIT 120"
        );
        if ($filterSid > 0) {
            $delivStmt->bindValue(':fsid', $filterSid, PDO::PARAM_INT);
        }
        $delivStmt->execute();
        $deliveries = $delivStmt->fetchAll();

        $mrr = 0.0;
        foreach ($societies as $soc) {
            if (in_array($soc['subscription_status'], ['Active', 'Grace_Period'], true)) {
                $mrr += (float)($soc['monthly_price'] ?? 0);
            }
        }

        $revRow = $conn->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'Paid' THEN amount ELSE 0 END), 0) AS collected_revenue,
                COALESCE(SUM(CASE WHEN status = 'Unpaid' THEN amount ELSE 0 END), 0) AS pending_dues
             FROM sms_saas_invoices"
        )->fetch() ?: ['collected_revenue' => 0, 'pending_dues' => 0];

        $uploadsBytes = 0;
        $uploadsDir = __DIR__ . '/../uploads';
        if (is_dir($uploadsDir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $uploadsBytes += $file->getSize();
                }
            }
        }

        $smtpHost = trim((string)envValue('SMTP_HOST', ''));
        $bucketMap = [
            'DEFAULT' => null,
            'ONBOARDING' => 'onboarding',
            'BILLING' => 'billing',
            'SECURITY' => 'security',
            'SUPPORT' => 'support',
            'NOTICES' => 'notices',
        ];
        $emailBuckets = [];
        foreach ($bucketMap as $bName => $bCat) {
            $cfg = resolveEmailSenderConfig($bCat);
            $hasCustom = $bName !== 'DEFAULT' && (
                trim((string)envValue("SMTP_FROM_{$bName}", '')) !== '' ||
                trim((string)envValue("SMTP_USER_{$bName}", '')) !== ''
            );
            $emailBuckets[] = [
                'bucket' => $bName,
                'category' => $bCat ?? 'default',
                'from' => $cfg['from'],
                'user' => $cfg['user'],
                'custom' => $hasCustom,
                'smtp_ready' => $smtpHost !== '' && $cfg['user'] !== '' && $cfg['pass'] !== '',
            ];
        }

        $adsenseRow = $conn->query("SELECT ads_enabled AS adsense_enabled, adsense_publisher_id, adsense_slot_id, COALESCE(admob_enabled, 0) AS admob_enabled, admob_banner_unit_id, COALESCE(platform_allow_resident_ads, 1) AS platform_allow_resident_ads, platform_ad_contact_name, platform_ad_contact_phone, platform_ad_contact_email, platform_ad_upi_id FROM sms_ad_settings ORDER BY id ASC LIMIT 1")->fetch() ?: [
            'adsense_enabled' => 0,
            'adsense_publisher_id' => '',
            'adsense_slot_id' => '',
            'admob_enabled' => 0,
            'admob_banner_unit_id' => '',
            'platform_allow_resident_ads' => 1,
            'platform_ad_contact_name' => '',
            'platform_ad_contact_phone' => '',
            'platform_ad_contact_email' => '',
            'platform_ad_upi_id' => ''
        ];

        jsonSuccess([
            'kpis' => [
                'total_societies' => count($societies),
                'active_societies' => count(array_filter($societies, fn($s) => ($s['status'] ?? 'Active') === 'Active')),
                'trial_societies' => count(array_filter($societies, fn($s) => ($s['subscription_status'] ?? '') === 'Trial')),
                'estimated_mrr' => $mrr,
                'collected_revenue' => (float)$revRow['collected_revenue'],
                'pending_dues' => (float)$revRow['pending_dues'],
                'sub_active' => $subSummary['active'],
                'sub_expiring_soon' => $subSummary['expiring_soon'],
                'sub_expired' => $subSummary['expired'],
            ],
            'societies' => $societies,
            'plans' => $plans,
            'saas_invoices' => $invoices,
            'tickets' => $tickets,
            'users' => $users,
            'audit_logs' => $auditLogs,
            'deliveries' => $deliveries,
            'system_health' => [
                'php_version' => PHP_VERSION,
                'timezone' => date_default_timezone_get(),
                'uploads_mb' => round($uploadsBytes / 1048576, 2),
                'razorpay_configured' => trim((string)envValue('RAZORPAY_KEY_ID', '')) !== '' && trim((string)envValue('RAZORPAY_KEY_SECRET', '')) !== '',
                'smtp_configured' => trim((string)envValue('SMTP_HOST', '')) !== '' && trim((string)envValue('SMTP_USER', '')) !== '',
                'email_buckets' => $emailBuckets
            ],
            'adsense' => $adsenseRow
        ]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load SaaS platform console.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = getJsonInput();
    requireValidCsrfToken($data['csrf_token'] ?? '');
    $action = trim((string)($data['action'] ?? ''));

    try {
        if ($action === 'assign_subscription') {
            $sid = (int)($data['society_id'] ?? 0);
            $pid = (int)($data['plan_id'] ?? 0);
            $cycle = trim((string)($data['billing_cycle'] ?? 'Monthly'));
            $status = trim((string)($data['status'] ?? 'Active'));
            $socStatus = ($status === 'Expired') ? 'Grace_Period' : (($status === 'Trial') ? 'Trial' : 'Active');

            if ($sid <= 0 || $pid <= 0) jsonError('Society and Plan IDs required.', 400);

            $plan = $conn->prepare("SELECT * FROM sms_subscription_plans WHERE id = :pid LIMIT 1");
            $plan->execute([':pid' => $pid]);
            $pRow = $plan->fetch();
            if (!$pRow) jsonError('Subscription plan not found.', 404);

            require_once __DIR__ . '/../includes/saas_guard.php';
            $nowMs = epochMsNow();
            $isFreePlan = ((float)($pRow['monthly_price'] ?? 0) <= 0 && (float)($pRow['annual_price'] ?? 0) <= 0);
            $days = $isFreePlan ? 180 : (($cycle === 'Annual') ? 365 : 30);
            if ($status === 'Expired') {
                $expMs = $nowMs - 86400000;
                $subWin = [
                    'starts_at_ms' => $nowMs,
                    'expires_at_ms' => $expMs,
                    'grace_until_ms' => $expMs,
                    'starts_at' => date('Y-m-d H:i:s', intdiv($nowMs, 1000)),
                    'expires_at' => date('Y-m-d H:i:s', intdiv($expMs, 1000)),
                    'grace_until' => date('Y-m-d H:i:s', intdiv($expMs, 1000)),
                ];
            } else {
                $subWin = computeSubscriptionWindowMs($days, $nowMs);
            }

            $conn->beginTransaction();
            $socChk = $conn->prepare("SELECT id FROM sms_societies WHERE id = :sid LIMIT 1 FOR UPDATE");
            $socChk->execute([':sid' => $sid]);
            if (!$socChk->fetch()) {
                $conn->rollBack();
                jsonError('Society not found.', 404);
            }

            $conn->prepare(
                "INSERT INTO sms_society_subscriptions (society_id, plan_id, billing_cycle, status, starts_at, expires_at, grace_until, starts_at_ms, expires_at_ms, grace_until_ms)
                 VALUES (:sid, :pid, :cyc, :st, :sa, :exp, :gr, :sams, :expms, :grms)
                 ON DUPLICATE KEY UPDATE plan_id = VALUES(plan_id), billing_cycle = VALUES(billing_cycle), status = VALUES(status), starts_at = VALUES(starts_at), expires_at = VALUES(expires_at), grace_until = VALUES(grace_until), starts_at_ms = VALUES(starts_at_ms), expires_at_ms = VALUES(expires_at_ms), grace_until_ms = VALUES(grace_until_ms), renewal_reminder_sent_ms = NULL, expired_followup_count = 0, expired_followup_last_ms = NULL"
            )->execute([
                ':sid' => $sid, ':pid' => $pid, ':cyc' => $cycle, ':st' => $status,
                ':sa' => $subWin['starts_at'], ':exp' => $subWin['expires_at'], ':gr' => $subWin['grace_until'],
                ':sams' => $subWin['starts_at_ms'], ':expms' => $subWin['expires_at_ms'], ':grms' => $subWin['grace_until_ms'],
            ]);

            $conn->prepare("UPDATE sms_societies SET status = :ss WHERE id = :sid")->execute([':ss' => $socStatus, ':sid' => $sid]);

            $price = ($cycle === 'Annual') ? (float)$pRow['annual_price'] : (float)$pRow['monthly_price'];
            if ($price > 0 && !empty($data['generate_invoice'])) {
                $invNo = 'SAAS-' . date('Ym') . '-' . $sid . '-' . strtoupper(bin2hex(random_bytes(2)));
                $conn->prepare(
                    "INSERT INTO sms_saas_invoices (invoice_number, society_id, plan_id, amount, billing_period, status) VALUES (:ino, :sid, :pid, :amt, :bp, 'Unpaid')"
                )->execute([':ino' => $invNo, ':sid' => $sid, ':pid' => $pid, ':amt' => $price, ':bp' => "{$cycle} ({$pRow['plan_name']})"]);
            }
            $conn->commit();
            jsonSuccess(['message' => 'Society subscription plan updated cleanly.']);
        } elseif ($action === 'toggle_society_suspend') {
            $sid = (int)($data['society_id'] ?? 0);
            $newSt = trim((string)($data['status'] ?? 'Active'));
            if ($sid <= 1 && $newSt === 'Suspended') jsonError('Primary flagship tenant cannot be suspended.', 400);
            if (!in_array($newSt, ['Active', 'Grace_Period', 'Suspended', 'Trial'], true)) jsonError('Invalid society status.', 400);
            $conn->prepare("UPDATE sms_societies SET status = :st WHERE id = :sid")->execute([':st' => $newSt, ':sid' => $sid]);
            jsonSuccess(['message' => "Society status set to {$newSt}."]);
        } elseif ($action === 'run_renewal_reminders') {
            require_once __DIR__ . '/../includes/saas_guard.php';
            $remStats = processSaasSubscriptionReminders($conn, false);
            $totalSent = (int)$remStats['renewal_sent'] + (int)$remStats['followup_1_sent'] + (int)$remStats['followup_2_sent'];
            jsonSuccess([
                'stats' => $remStats,
                'message' => $totalSent > 0
                    ? "Sent {$remStats['renewal_sent']} renewal reminder(s), {$remStats['followup_1_sent']} expired follow-up #1, {$remStats['followup_2_sent']} expired follow-up #2."
                    : 'No societies currently need renewal or 2-day follow-up emails.',
            ]);
        } elseif ($action === 'toggle_resident_block') {
            $sid = (int)($data['society_id'] ?? 0);
            $blocked = !empty($data['blocked']) ? 1 : 0;
            if ($sid <= 0) jsonError('Valid society ID required.', 400);
            $conn->prepare("UPDATE sms_societies SET resident_blocked = :rb WHERE id = :sid")->execute([':rb' => $blocked, ':sid' => $sid]);
            logAudit($conn, $sid, $actorId, $blocked ? 'RESIDENT_ACCESS_BLOCKED' : 'RESIDENT_ACCESS_UNBLOCKED', 'society', $sid, $blocked ? "Platform Admin blocked resident portal & login for society #{$sid}" : "Platform Admin unblocked resident portal & login for society #{$sid}");
            jsonSuccess(['message' => $blocked ? 'Resident login & portal access blocked for this society.' : 'Resident login & portal access restored for this society.']);
        } elseif ($action === 'mark_saas_invoice_paid') {
            $iid = (int)($data['invoice_id'] ?? 0);
            if ($iid <= 0) jsonError('Valid invoice ID required.', 400);
            $ref = trim((string)($data['payment_ref'] ?? ('SAAS-PAY-' . time())));

            $conn->beginTransaction();
            $invStmt = $conn->prepare("SELECT id, society_id, status FROM sms_saas_invoices WHERE id = :id LIMIT 1 FOR UPDATE");
            $invStmt->execute([':id' => $iid]);
            $inv = $invStmt->fetch();
            if (!$inv) {
                $conn->rollBack();
                jsonError('SaaS invoice not found.', 404);
            }
            if ($inv['status'] === 'Paid') {
                $conn->rollBack();
                jsonError('SaaS invoice is already marked Paid.', 409);
            }

            $conn->prepare("UPDATE sms_saas_invoices SET status = 'Paid', paid_at = NOW(), payment_ref = :ref WHERE id = :id")
                ->execute([':ref' => $ref, ':id' => $iid]);
            $conn->commit();
            logAudit($conn, (int)$inv['society_id'], $actorId, 'saas_invoice_paid', 'saas_invoice', $iid, "Marked SaaS invoice #{$iid} Paid ({$ref})");

            $invInfo = $conn->prepare(
                "SELECT si.invoice_number, si.amount, si.billing_period, s.society_name,
                        u.email AS admin_email, TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS admin_name
                 FROM sms_saas_invoices si
                 INNER JOIN sms_societies s ON si.society_id = s.id
                 LEFT JOIN sms_users u ON u.society_id = s.id AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0
                 LEFT JOIN sms_user_profiles p ON u.id = p.user_id
                 WHERE si.id = :id ORDER BY u.id ASC LIMIT 1"
            );
            $invInfo->execute([':id' => $iid]);
            if ($ii = $invInfo->fetch()) {
                if (!empty($ii['admin_email'])) {
                    sendSaasInvoiceEmail([
                        'invoice_number' => $ii['invoice_number'],
                        'society_name' => $ii['society_name'],
                        'billing_period' => $ii['billing_period'],
                        'amount' => $ii['amount'],
                        'status' => 'Paid',
                        'payment_ref' => $ref,
                        'paid_at' => date('d M Y, h:i A'),
                    ], $ii['admin_email'], $ii['admin_name'] ?: 'Society Admin');
                }
            }
            jsonSuccess(['message' => 'SaaS platform invoice marked Paid.']);
        } elseif ($action === 'update_ticket') {
            $tid = (int)($data['ticket_id'] ?? 0);
            $st = trim((string)($data['status'] ?? 'Resolved'));
            $resp = trim((string)($data['platform_response'] ?? ''));
            $conn->prepare("UPDATE sms_platform_tickets SET status = :st, platform_response = :resp WHERE id = :id")
                ->execute([':st' => $st, ':resp' => $resp ?: null, ':id' => $tid]);
            jsonSuccess(['message' => 'Support ticket updated cleanly.']);
        } elseif ($action === 'save_plan') {
            $id = (int)($data['id'] ?? 0);
            $name = trim((string)($data['plan_name'] ?? ''));
            $mo = max(0, (float)($data['monthly_price'] ?? 0));
            $ann = max(0, (float)($data['annual_price'] ?? 0));
            $flats = max(5, (int)($data['max_flats'] ?? 50));
            $guards = max(1, (int)($data['max_guards'] ?? 2));
            $gates = max(1, (int)($data['max_gates'] ?? 1));
            $isActive = isset($data['is_active']) ? ((int)$data['is_active'] ? 1 : 0) : 1;
            if ($id <= 0 || $name === '') {
                jsonError('Valid plan ID and plan name are required.', 400);
            }

            $features = $data['features'] ?? null;
            if (is_array($features)) {
                $allowedFlags = ['multi_gate', 'community_suite', 'financial_v2', 'service_directory', 'document_vault', 'whatsapp_alerts', 'api_access', 'company_ads'];
                $cleanFlags = [];
                foreach ($allowedFlags as $fk) {
                    $cleanFlags[$fk] = !empty($features[$fk]);
                }
                if (isset($features['display_features']) && is_array($features['display_features'])) {
                    $cleanDisplay = [];
                    foreach ($features['display_features'] as $line) {
                        $txt = trim(strip_tags((string)$line));
                        if ($txt !== '') {
                            $cleanDisplay[] = mb_substr($txt, 0, 100);
                        }
                        if (count($cleanDisplay) >= 20) break;
                    }
                    if (!empty($cleanDisplay)) {
                        $cleanFlags['display_features'] = $cleanDisplay;
                    }
                }
                $featuresJson = json_encode($cleanFlags);
                $conn->prepare("UPDATE sms_subscription_plans SET plan_name=:pn, monthly_price=:mo, annual_price=:an, max_flats=:mf, max_guards=:mg, max_gates=:mt, features_json=:fj, is_active=:ia WHERE id=:id")
                    ->execute([':pn' => $name, ':mo' => $mo, ':an' => $ann, ':mf' => $flats, ':mg' => $guards, ':mt' => $gates, ':fj' => $featuresJson, ':ia' => $isActive, ':id' => $id]);
            } else {
                $conn->prepare("UPDATE sms_subscription_plans SET plan_name=:pn, monthly_price=:mo, annual_price=:an, max_flats=:mf, max_guards=:mg, max_gates=:mt, is_active=:ia WHERE id=:id")
                    ->execute([':pn' => $name, ':mo' => $mo, ':an' => $ann, ':mf' => $flats, ':mg' => $guards, ':mt' => $gates, ':ia' => $isActive, ':id' => $id]);
            }
            logAudit($conn, 1, $actorId, 'platform_plan_updated', 'subscription_plan', $id, "Updated plan #{$id} ({$name})");
            jsonSuccess(['message' => 'Subscription tier parameters updated.']);
        } elseif ($action === 'create_plan') {
            $slug = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)($data['plan_slug'] ?? '')));
            $name = trim((string)($data['plan_name'] ?? ''));
            $mo = max(0, (float)($data['monthly_price'] ?? 0));
            $ann = max(0, (float)($data['annual_price'] ?? 0));
            $flats = max(5, (int)($data['max_flats'] ?? 50));
            $guards = max(1, (int)($data['max_guards'] ?? 2));
            $gates = max(1, (int)($data['max_gates'] ?? 1));
            $isActive = isset($data['is_active']) ? ((int)$data['is_active'] ? 1 : 0) : 1;
            if ($slug === '' || $name === '') {
                jsonError('Plan slug and plan name are required.', 400);
            }
            $features = is_array($data['features'] ?? null) ? $data['features'] : [];
            $allowedFlags = ['multi_gate', 'community_suite', 'financial_v2', 'service_directory', 'document_vault', 'whatsapp_alerts', 'api_access', 'company_ads'];
            $cleanFlags = [];
            foreach ($allowedFlags as $fk) {
                $cleanFlags[$fk] = !empty($features[$fk]);
            }
            if (isset($features['display_features']) && is_array($features['display_features'])) {
                $cleanDisplay = [];
                foreach ($features['display_features'] as $line) {
                    $txt = trim(strip_tags((string)$line));
                    if ($txt !== '') {
                        $cleanDisplay[] = mb_substr($txt, 0, 100);
                    }
                    if (count($cleanDisplay) >= 20) break;
                }
                if (!empty($cleanDisplay)) {
                    $cleanFlags['display_features'] = $cleanDisplay;
                }
            }
            $conn->prepare(
                "INSERT INTO sms_subscription_plans (plan_slug, plan_name, monthly_price, annual_price, max_flats, max_guards, max_gates, features_json, is_active)
                 VALUES (:ps, :pn, :mo, :an, :mf, :mg, :mt, :fj, :ia)"
            )->execute([
                ':ps' => $slug,
                ':pn' => $name,
                ':mo' => $mo,
                ':an' => $ann,
                ':mf' => $flats,
                ':mg' => $guards,
                ':mt' => $gates,
                ':fj' => json_encode($cleanFlags),
                ':ia' => $isActive,
            ]);
            $newPlanId = (int)$conn->lastInsertId();
            logAudit($conn, 1, $actorId, 'platform_plan_created', 'subscription_plan', $newPlanId, "Created plan {$name} ({$slug})");
            jsonSuccess(['message' => "Subscription plan '{$name}' created."], 201);
        } elseif ($action === 'extend_trial') {
            $sid = (int)($data['society_id'] ?? 0);
            $days = max(1, min(90, (int)($data['days'] ?? 14)));
            if ($sid <= 0) jsonError('Valid society ID required.', 400);
            require_once __DIR__ . '/../includes/saas_guard.php';
            $curSubStmt = $conn->prepare("SELECT expires_at, expires_at_ms FROM sms_society_subscriptions WHERE society_id = :sid LIMIT 1");
            $curSubStmt->execute([':sid' => $sid]);
            $curSub = $curSubStmt->fetch();
            $nowMs = epochMsNow();
            $curExpMs = $curSub && !empty($curSub['expires_at_ms'])
                ? (int)$curSub['expires_at_ms']
                : ($curSub && !empty($curSub['expires_at']) ? (int)strtotime($curSub['expires_at']) * 1000 : $nowMs);
            $baseMs = max($nowMs, $curExpMs);
            $newExpMs = $baseMs + ($days * 86400 * 1000);
            $newGraceMs = $newExpMs + (7 * 86400 * 1000);
            $conn->prepare("UPDATE sms_society_subscriptions SET expires_at = :exp, grace_until = :gr, expires_at_ms = :expms, grace_until_ms = :grms, status = 'Trial', renewal_reminder_sent_ms = NULL, expired_followup_count = 0, expired_followup_last_ms = NULL WHERE society_id = :sid")
                ->execute([
                    ':exp' => date('Y-m-d H:i:s', intdiv($newExpMs, 1000)),
                    ':gr' => date('Y-m-d H:i:s', intdiv($newGraceMs, 1000)),
                    ':expms' => $newExpMs,
                    ':grms' => $newGraceMs,
                    ':sid' => $sid,
                ]);
            $conn->prepare("UPDATE sms_societies SET status = 'Trial', trial_ends_at = DATE_ADD(GREATEST(COALESCE(trial_ends_at, NOW()), NOW()), INTERVAL :d DAY) WHERE id = :sid")
                ->execute([':d' => $days, ':sid' => $sid]);
            logAudit($conn, $sid, $actorId, 'platform_trial_extended', 'society', $sid, "Extended trial by {$days} days for society #{$sid}");
            jsonSuccess(['message' => "Extended trial by {$days} days."]);
        } elseif ($action === 'save_platform_adsense') {
            $enabled = !empty($data['adsense_enabled']) ? 1 : 0;
            $pubId = trim((string)($data['adsense_publisher_id'] ?? ''));
            $slotId = trim((string)($data['adsense_slot_id'] ?? ''));
            $primarySid = (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            $conn->prepare(
                "INSERT INTO sms_ad_settings (society_id, ads_enabled, adsense_publisher_id, adsense_slot_id, allow_resident_ads)
                 VALUES (:sid, :en, :pub, :slot, 1)
                 ON DUPLICATE KEY UPDATE
                 ads_enabled = VALUES(ads_enabled),
                 adsense_publisher_id = VALUES(adsense_publisher_id),
                 adsense_slot_id = VALUES(adsense_slot_id)"
            )->execute([':sid' => $primarySid, ':en' => $enabled, ':pub' => $pubId ?: null, ':slot' => $slotId ?: null]);
            logAudit($conn, $primarySid, $actorId, 'platform_adsense_updated', 'ad_settings', $primarySid, "Updated platform AdSense (enabled={$enabled})");
            jsonSuccess(['message' => 'Platform Google AdSense settings saved (applies to Free Plan societies only).']);
        } elseif ($action === 'save_platform_admob') {
            $enabled = !empty($data['admob_enabled']) ? 1 : 0;
            $unitId = trim((string)($data['admob_banner_unit_id'] ?? ''));
            if ($unitId !== '' && !preg_match('#^ca-app-pub-\d{16}/\d{10}$#', $unitId)) {
                jsonError('Invalid AdMob Banner Ad Unit ID format. Expected: ca-app-pub-XXXXXXXXXXXXXXXX/YYYYYYYYYY', 400);
            }
            if ($enabled === 1 && $unitId === '') {
                jsonError('Please enter your AdMob Banner Ad Unit ID before enabling Android AdMob.', 400);
            }
            $primarySid = (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            $conn->prepare(
                "INSERT INTO sms_ad_settings (society_id, ads_enabled, admob_enabled, admob_banner_unit_id, allow_resident_ads)
                 VALUES (:sid, 0, :en, :uid, 1)
                 ON DUPLICATE KEY UPDATE
                 admob_enabled = VALUES(admob_enabled),
                 admob_banner_unit_id = VALUES(admob_banner_unit_id)"
            )->execute([':sid' => $primarySid, ':en' => $enabled, ':uid' => $unitId ?: null]);
            logAudit($conn, $primarySid, $actorId, 'platform_admob_updated', 'ad_settings', $primarySid, "Updated platform Android AdMob (enabled={$enabled})");
            jsonSuccess(['message' => 'Platform Android AdMob settings saved (applies to Free Plan resident app users only).']);
        } elseif ($action === 'save_platform_resident_ads') {
            $allowResAds = !empty($data['allow_resident_ads']) ? 1 : 0;
            $cName = mb_substr(trim((string)($data['contact_name'] ?? '')), 0, 120);
            $cPhone = mb_substr(trim((string)($data['contact_phone'] ?? '')), 0, 30);
            $cEmail = mb_substr(trim((string)($data['contact_email'] ?? '')), 0, 150);
            $upiId = mb_substr(trim((string)($data['upi_id'] ?? '')), 0, 120);
            if ($cEmail !== '' && !filter_var($cEmail, FILTER_VALIDATE_EMAIL)) {
                jsonError('Please enter a valid contact email address.', 400);
            }
            $primarySid = (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            $conn->prepare(
                "INSERT INTO sms_ad_settings (society_id, ads_enabled, allow_resident_ads, platform_allow_resident_ads, platform_ad_contact_name, platform_ad_contact_phone, platform_ad_contact_email, platform_ad_upi_id)
                 VALUES (:sid, 0, 1, :en, :cn, :cp, :ce, :upi)
                 ON DUPLICATE KEY UPDATE
                 platform_allow_resident_ads = VALUES(platform_allow_resident_ads),
                 platform_ad_contact_name = VALUES(platform_ad_contact_name),
                 platform_ad_contact_phone = VALUES(platform_ad_contact_phone),
                 platform_ad_contact_email = VALUES(platform_ad_contact_email),
                 platform_ad_upi_id = VALUES(platform_ad_upi_id)"
            )->execute([
                ':sid' => $primarySid,
                ':en' => $allowResAds,
                ':cn' => $cName ?: null,
                ':cp' => $cPhone ?: null,
                ':ce' => $cEmail ?: null,
                ':upi' => $upiId ?: null,
            ]);
            logAudit($conn, $primarySid, $actorId, 'platform_resident_ads_updated', 'ad_settings', $primarySid, "Updated Free-Plan Advertise With Us (enabled={$allowResAds})");
            jsonSuccess(['message' => 'Free-Plan "Advertise With Us" & Developer contact settings saved.']);
        } elseif ($action === 'toggle_user_status') {
            $uid = (int)($data['user_id'] ?? 0);
            $newSt = trim((string)($data['status'] ?? 'active'));
            if ($uid <= 0 || !in_array($newSt, ['active', 'suspended'], true)) {
                jsonError('Valid user ID and status (active/suspended) required.', 400);
            }
            if ($uid === $actorId) {
                jsonError('You cannot suspend your own Developer account.', 400);
            }
            $uRow = $conn->prepare("SELECT id, society_id, email FROM sms_users WHERE id = :id LIMIT 1");
            $uRow->execute([':id' => $uid]);
            $target = $uRow->fetch();
            if (!$target) jsonError('User not found.', 404);
            $conn->prepare("UPDATE sms_users SET status = :st WHERE id = :id")->execute([':st' => $newSt, ':id' => $uid]);
            $auditSid = (int)($target['society_id'] ?: ($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1));
            logAudit($conn, $auditSid, $actorId, 'platform_user_status', 'user', $uid, "Set {$target['email']} status to {$newSt}");
            jsonSuccess(['message' => "User {$target['email']} marked {$newSt}."]);
        } elseif ($action === 'reset_user_password') {
            $uid = (int)($data['user_id'] ?? 0);
            $newPass = (string)($data['new_password'] ?? '');
            if ($uid <= 0 || strlen($newPass) < 8) {
                jsonError('Valid user ID and password (min 8 chars) required.', 400);
            }
            $uRow = $conn->prepare("SELECT id, society_id, email FROM sms_users WHERE id = :id LIMIT 1");
            $uRow->execute([':id' => $uid]);
            $target = $uRow->fetch();
            if (!$target) jsonError('User not found.', 404);
            $hash = password_hash($newPass, PASSWORD_BCRYPT);
            $conn->prepare("UPDATE sms_users SET password_hash = :ph WHERE id = :id")->execute([':ph' => $hash, ':id' => $uid]);
            $conn->prepare("DELETE FROM sms_persistent_tokens WHERE user_id = :id")->execute([':id' => $uid]);
            $auditSid = (int)($target['society_id'] ?: ($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1));
            logAudit($conn, $auditSid, $actorId, 'platform_user_password_reset', 'user', $uid, "Reset password for {$target['email']}");
            jsonSuccess(['message' => "Password updated for {$target['email']}."]);
        } elseif ($action === 'create_developer') {
            $email = trim((string)($data['email'] ?? ''));
            $first = trim((string)($data['first_name'] ?? 'Platform'));
            $last = trim((string)($data['last_name'] ?? 'Developer'));
            $pass = (string)($data['password'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
                jsonError('Valid email and password (min 8 chars) required.', 400);
            }
            $chk = $conn->prepare("SELECT id FROM sms_users WHERE email = :em LIMIT 1");
            $chk->execute([':em' => $email]);
            if ($chk->fetch()) jsonError('An account with this email already exists.', 409);

            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $conn->prepare("INSERT INTO sms_users (society_id, email, password_hash, role_id, is_platform_admin, status) VALUES (NULL, :em, :ph, 1, 1, 'active')")
                ->execute([':em' => $email, ':ph' => $hash]);
            $newUid = (int)$conn->lastInsertId();
            $conn->prepare("INSERT INTO sms_user_profiles (user_id, first_name, last_name) VALUES (:uid, :fn, :ln)")
                ->execute([':uid' => $newUid, ':fn' => $first ?: 'Platform', ':ln' => $last ?: 'Developer']);
            $primarySid = (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            logAudit($conn, $primarySid, $actorId, 'platform_developer_created', 'user', $newUid, "Created Developer account {$email}");
            jsonSuccess(['message' => "Developer account {$email} created."], 201);
        } elseif ($action === 'delete_society') {
            $sid = (int)($data['society_id'] ?? 0);
            if ($sid <= 1) jsonError('Primary flagship society cannot be deleted.', 400);
            $sRow = $conn->prepare("SELECT society_name FROM sms_societies WHERE id = :sid LIMIT 1");
            $sRow->execute([':sid' => $sid]);
            $socName = $sRow->fetchColumn();
            if (!$socName) jsonError('Society not found.', 404);
            $conn->prepare("DELETE FROM sms_societies WHERE id = :sid")->execute([':sid' => $sid]);
            $primarySid = (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            logAudit($conn, $primarySid, $actorId, 'platform_society_deleted', 'society', $sid, "Deleted society #{$sid} ({$socName})");
            jsonSuccess(['message' => "Society '{$socName}' deleted."]);
        } elseif ($action === 'broadcast_admins') {
            $title = trim((string)($data['title'] ?? ''));
            $message = trim((string)($data['message'] ?? ''));
            $targetSid = isset($data['society_id']) && $data['society_id'] !== '' ? (int)$data['society_id'] : 0;
            if ($title === '' || $message === '') jsonError('Title and message are required.', 400);

            $sql = "SELECT id, society_id FROM sms_users WHERE role_id = 1 AND COALESCE(is_platform_admin, 0) = 0 AND status = 'active' AND society_id IS NOT NULL";
            if ($targetSid > 0) {
                $sql .= " AND society_id = :sid";
            }
            $st = $conn->prepare($sql);
            if ($targetSid > 0) $st->bindValue(':sid', $targetSid, PDO::PARAM_INT);
            $st->execute();
            $admins = $st->fetchAll();

            $bySoc = [];
            foreach ($admins as $a) {
                $bySoc[(int)$a['society_id']][] = (int)$a['id'];
            }
            $sent = 0;
            foreach ($bySoc as $socId => $uids) {
                $res = dispatchNotification($conn, [
                    'society_id' => $socId,
                    'user_ids' => $uids,
                    'category' => 'society_notice',
                    'priority' => 'High',
                    'title' => $title,
                    'message' => $message,
                    'action_url' => '/admin/notifications?tab=inbox',
                    'channels' => ['in_app', 'web_push']
                ]);
                $sent += (int)($res['dispatched'] ?? 0);
            }
            $primarySid = $targetSid > 0 ? $targetSid : (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            logAudit($conn, $primarySid, $actorId, 'platform_admin_broadcast', 'broadcast', $primarySid, "Broadcast '{$title}' to {$sent} society admin(s)");
            jsonSuccess(['message' => "Announcement delivered to {$sent} Society Admin(s)."]);
        } elseif ($action === 'send_test_email') {
            $to = trim((string)($data['to_email'] ?? ''));
            $bucketCat = trim((string)($data['category'] ?? 'default'));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                jsonError('Please enter a valid recipient email address.', 400);
            }
            $sender = resolveEmailSenderConfig($bucketCat === 'default' ? null : $bucketCat);
            if ($bucketCat === 'billing') {
                $res = sendSaasInvoiceEmail([
                    'invoice_number' => 'SAAS-TEST-' . date('YmdHis'),
                    'society_name' => 'Demo Test Society',
                    'billing_period' => 'Monthly (Basic Guard)',
                    'amount' => 999.00,
                    'status' => 'Paid (Test)',
                    'payment_ref' => 'pay_test_' . substr(bin2hex(random_bytes(5)), 0, 10),
                    'paid_at' => date('d M Y, h:i A'),
                ], $to, 'Platform Developer');
            } else {
                $res = sendEmailMessage(
                    $to,
                    'Platform Developer',
                    'SecureGate SMTP Test [' . strtoupper($bucketCat) . '] — ' . date('d M Y H:i:s'),
                    '<p>Live SMTP test from <strong>SecureGate</strong> (' . htmlspecialchars((string)($_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com'), ENT_QUOTES, 'UTF-8') . ').</p>'
                    . '<p><strong>Bucket:</strong> ' . htmlspecialchars(strtoupper($bucketCat), ENT_QUOTES, 'UTF-8')
                    . '<br><strong>From:</strong> ' . htmlspecialchars($sender['from'], ENT_QUOTES, 'UTF-8') . '</p>',
                    true,
                    $bucketCat === 'default' ? null : $bucketCat
                );
            }
            if ($res['status'] !== 'Sent') {
                jsonError($res['detail'] ?? 'Email send failed.', 500);
            }
            jsonSuccess(['message' => "Test email [{$bucketCat}] sent from {$sender['from']} to {$to} ({$res['detail']})."]);
        } elseif ($action === 'resend_welcome_email') {
            $sid = (int)($data['society_id'] ?? 0);
            if ($sid <= 0) jsonError('Valid society ID required.', 400);
            $sStmt = $conn->prepare(
                "SELECT s.*, COALESCE(p.plan_name, 'Free Community') AS plan_name,
                        COALESCE(sub.billing_cycle, 'Monthly') AS billing_cycle,
                        COALESCE(p.monthly_price, 0) AS monthly_price,
                        u.email AS admin_email,
                        TRIM(CONCAT(COALESCE(pr.first_name, ''), ' ', COALESCE(pr.last_name, ''))) AS admin_name
                 FROM sms_societies s
                 LEFT JOIN sms_society_subscriptions sub ON s.id = sub.society_id
                 LEFT JOIN sms_subscription_plans p ON sub.plan_id = p.id
                 LEFT JOIN sms_users u ON u.society_id = s.id AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0
                 LEFT JOIN sms_user_profiles pr ON u.id = pr.user_id
                 WHERE s.id = :sid
                 ORDER BY u.id ASC LIMIT 1"
            );
            $sStmt->execute([':sid' => $sid]);
            $row = $sStmt->fetch();
            if (!$row || empty($row['admin_email'])) {
                jsonError('Society or primary admin email not found.', 404);
            }

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $host = $_SERVER['HTTP_HOST'] ?? 'society.nexaquare.com';
            $loginUrl = $scheme . $host . appBasePath() . '/login';
            $eName = htmlspecialchars($row['admin_name'] ?: 'Society Admin', ENT_QUOTES, 'UTF-8');
            $eSoc = htmlspecialchars($row['society_name'], ENT_QUOTES, 'UTF-8');
            $eCode = htmlspecialchars($row['society_code'], ENT_QUOTES, 'UTF-8');
            $eLoc = htmlspecialchars(trim(($row['city'] ?? '') . ', ' . ($row['state'] ?? '') . ' - ' . ($row['zip_code'] ?? ''), ' ,-'), ENT_QUOTES, 'UTF-8');
            $ePlan = htmlspecialchars($row['plan_name'], ENT_QUOTES, 'UTF-8');
            $eCycle = htmlspecialchars($row['billing_cycle'], ENT_QUOTES, 'UTF-8');
            $eEmail = htmlspecialchars($row['admin_email'], ENT_QUOTES, 'UTF-8');
            $eLogin = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
            $tdL = "padding:9px 10px;border-bottom:1px solid #e2e8f0;color:#64748b;width:38%;vertical-align:top;word-wrap:break-word;";
            $tdV = "padding:9px 10px;border-bottom:1px solid #e2e8f0;width:62%;vertical-align:top;word-wrap:break-word;overflow-wrap:anywhere;";

            $html = "<div style='font-family:Inter,Arial,sans-serif;background:#f8fafc;padding:12px;color:#0f172a;margin:0;'>\n"
                . "<div style='max-width:600px;width:100%;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;'>\n"
                . "<div style='background:#0f172a;color:#ffffff;padding:18px 20px;'>\n"
                . "<div style='font-size:20px;font-weight:700;'>SecureGate</div>\n"
                . "<div style='font-size:12px;color:#cbd5e1;margin-top:2px;'>Society Security &amp; Community Platform</div>\n"
                . "</div>\n"
                . "<div style='padding:18px 16px;font-size:14px;line-height:1.5;'>\n"
                . "<p style='margin-top:0;'>Dear <strong>{$eName}</strong>,</p>\n"
                . "<p>Welcome to <strong>SecureGate</strong>! Your society workspace is active and ready.</p>\n"
                . "<table style='width:100%;table-layout:fixed;border-collapse:collapse;margin:16px 0;font-size:13px;border:1px solid #e2e8f0;'>\n"
                . "<tr><td style='{$tdL}'>Society Name</td><td style='{$tdV}font-weight:700;'>{$eSoc}</td></tr>\n"
                . "<tr><td style='{$tdL}'>Society Code</td><td style='{$tdV}font-family:monospace;font-weight:700;color:#1e3a8a;'>{$eCode}</td></tr>\n"
                . "<tr><td style='{$tdL}'>Location</td><td style='{$tdV}'>{$eLoc}</td></tr>\n"
                . "<tr><td style='{$tdL}'>Selected Plan</td><td style='{$tdV}font-weight:700;'>{$ePlan} ({$eCycle})</td></tr>\n"
                . "<tr><td style='padding:9px 10px;color:#64748b;width:38%;vertical-align:top;'>Admin Email</td><td style='padding:9px 10px;width:62%;word-wrap:break-word;overflow-wrap:anywhere;'>{$eEmail}</td></tr>\n"
                . "</table>\n"
                . "<p style='margin:16px 0;'>Share your Unique Society Code (<strong>{$eCode}</strong>) with residents and guards so they can register under your society.</p>\n"
                . "<p style='margin:20px 0;'><a href='{$eLogin}' style='display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;padding:11px 18px;border-radius:8px;font-weight:700;font-size:13px;'>Sign In to Admin Portal &rarr;</a></p>\n"
                . "<p style='font-size:12px;color:#64748b;margin-bottom:0;'>Need help? Contact us at developer@nexaquare.com.</p>\n"
                . "</div></div></div>";

            $res = sendEmailMessage($row['admin_email'], $row['admin_name'] ?: 'Society Admin', "Welcome to SecureGate — {$row['society_name']} ({$row['society_code']})", $html, true, 'onboarding');
            if ($res['status'] !== 'Sent') {
                jsonError($res['detail'] ?? 'Failed to resend welcome email.', 500);
            }
            logAudit($conn, $sid, $actorId, 'EMAIL_RESEND_WELCOME', 'email', $sid, ['to' => $row['admin_email']]);
            jsonSuccess(['message' => "Welcome email resent to {$row['admin_email']}."]);
        } elseif ($action === 'resend_saas_invoice') {
            $iid = (int)($data['invoice_id'] ?? 0);
            if ($iid <= 0) jsonError('Valid invoice ID required.', 400);
            $invInfo = $conn->prepare(
                "SELECT si.id, si.society_id, si.invoice_number, si.amount, si.billing_period, si.status, si.payment_ref, si.paid_at,
                        s.society_name, u.email AS admin_email,
                        TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS admin_name
                 FROM sms_saas_invoices si
                 INNER JOIN sms_societies s ON si.society_id = s.id
                 LEFT JOIN sms_users u ON u.society_id = s.id AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0
                 LEFT JOIN sms_user_profiles p ON u.id = p.user_id
                 WHERE si.id = :id ORDER BY u.id ASC LIMIT 1"
            );
            $invInfo->execute([':id' => $iid]);
            $ii = $invInfo->fetch();
            if (!$ii || empty($ii['admin_email'])) {
                jsonError('SaaS invoice or Society Admin email not found.', 404);
            }
            $res = sendSaasInvoiceEmail([
                'invoice_number' => $ii['invoice_number'],
                'society_name' => $ii['society_name'],
                'billing_period' => $ii['billing_period'],
                'amount' => $ii['amount'],
                'status' => $ii['status'],
                'payment_ref' => $ii['payment_ref'] ?: 'Pending',
                'paid_at' => $ii['paid_at'] ? date('d M Y, h:i A', strtotime($ii['paid_at'])) : date('d M Y, h:i A'),
            ], $ii['admin_email'], $ii['admin_name'] ?: 'Society Admin');
            if ($res['status'] !== 'Sent') {
                jsonError($res['detail'] ?? 'Failed to resend invoice email.', 500);
            }
            logAudit($conn, (int)$ii['society_id'], $actorId, 'EMAIL_RESEND_SAAS_INVOICE', 'email', $iid, ['to' => $ii['admin_email'], 'invoice' => $ii['invoice_number']]);
            jsonSuccess(['message' => "Invoice #{$ii['invoice_number']} resent to {$ii['admin_email']}."]);
        } else {
            jsonError('Invalid platform action.', 400);
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        logAndFail($e, 'SaaS platform action failed.');
    }
}
