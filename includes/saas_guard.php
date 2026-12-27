<?php
// includes/saas_guard.php
// Multi-Tenant SaaS Subscription Enforcement, Grace Period & Plan Quota Helpers

/**
 * Returns current Unix timestamp in milliseconds.
 */
function epochMsNow(): int {
    return (int)floor(microtime(true) * 1000);
}

/**
 * Computes subscription start, expiry, and +7 day grace timestamps (both DATETIME and epoch ms).
 */
function computeSubscriptionWindowMs(int $durationDays, ?int $startMs = null): array {
    $start = $startMs ?? epochMsNow();
    $exp = $start + ($durationDays * 86400 * 1000);
    $grace = $exp + (7 * 86400 * 1000);
    return [
        'starts_at_ms' => $start,
        'expires_at_ms' => $exp,
        'grace_until_ms' => $grace,
        'starts_at' => date('Y-m-d H:i:s', intdiv($start, 1000)),
        'expires_at' => date('Y-m-d H:i:s', intdiv($exp, 1000)),
        'grace_until' => date('Y-m-d H:i:s', intdiv($grace, 1000)),
    ];
}

/**
 * Fetches active plan & subscription state for a society.
 * Preserves full data read access even if subscription enters Expired state.
 */
function getSocietySubscriptionContext(PDO $conn, int $societyId): array {
    $stmt = $conn->prepare(
        "SELECT sub.*, p.plan_slug, p.plan_name, p.max_flats, p.max_guards, p.max_gates, p.features_json, s.status AS society_status
         FROM sms_society_subscriptions sub
         INNER JOIN sms_subscription_plans p ON sub.plan_id = p.id
         INNER JOIN sms_societies s ON sub.society_id = s.id
         WHERE sub.society_id = :sid
         LIMIT 1"
    );
    $stmt->execute([':sid' => $societyId]);
    $row = $stmt->fetch();

    if (!$row) {
        // M9: Fail closed to read-only free tier when no active subscription row exists
        return [
            'plan_slug' => 'free',
            'plan_name' => 'No Active Plan',
            'status' => 'Expired',
            'is_writable' => false,
            'max_flats' => 25,
            'max_guards' => 2,
            'max_gates' => 1,
            'features' => ['multi_gate' => false, 'community_suite' => false, 'financial_v2' => false, 'service_directory' => false, 'document_vault' => false, 'whatsapp_alerts' => false, 'api_access' => false, 'company_ads' => false]
        ];
    }

    $features = json_decode((string)($row['features_json'] ?? '{}'), true) ?: [];
    $effectiveStatus = (string)$row['status'];
    $nowMs = epochMsNow();
    $startsAtMs = isset($row['starts_at_ms']) && $row['starts_at_ms'] !== null
        ? (int)$row['starts_at_ms']
        : (!empty($row['starts_at']) ? (int)strtotime($row['starts_at']) * 1000 : null);
    $expiresAtMs = isset($row['expires_at_ms']) && $row['expires_at_ms'] !== null
        ? (int)$row['expires_at_ms']
        : (!empty($row['expires_at']) ? (int)strtotime($row['expires_at']) * 1000 : null);
    $graceUntilMs = isset($row['grace_until_ms']) && $row['grace_until_ms'] !== null
        ? (int)$row['grace_until_ms']
        : (!empty($row['grace_until']) ? (int)strtotime($row['grace_until']) * 1000 : ($expiresAtMs !== null ? $expiresAtMs + (7 * 86400 * 1000) : null));

    if ($effectiveStatus !== 'Expired' && $expiresAtMs !== null && $expiresAtMs < $nowMs) {
        $effectiveStatus = ($graceUntilMs !== null && $nowMs <= $graceUntilMs) ? 'Grace_Period' : 'Expired';
    }

    $isWritable = !in_array($effectiveStatus, ['Expired', 'Cancelled'], true) && (($row['society_status'] ?? 'Active') !== 'Suspended');

    return [
        'plan_id' => (int)$row['plan_id'],
        'plan_slug' => (string)$row['plan_slug'],
        'plan_name' => (string)$row['plan_name'],
        'billing_cycle' => (string)($row['billing_cycle'] ?? ''),
        'status' => $effectiveStatus,
        'is_writable' => $isWritable,
        'max_flats' => (int)$row['max_flats'],
        'max_guards' => (int)$row['max_guards'],
        'max_gates' => (int)$row['max_gates'],
        'features' => $features,
        'starts_at' => $row['starts_at'] ?? null,
        'expires_at' => $row['expires_at'] ?? null,
        'grace_until' => $row['grace_until'] ?? null,
        'starts_at_ms' => $startsAtMs,
        'expires_at_ms' => $expiresAtMs,
        'grace_until_ms' => $graceUntilMs,
    ];
}

/**
 * Canonical feature key -> display label catalog for subscription plans.
 */
function getSubscriptionFeatureCatalog(): array {
    return [
        'multi_gate' => 'Multi-Gate Control',
        'community_suite' => 'Community Hub & Polls',
        'financial_v2' => 'Billing & Online Dues',
        'service_directory' => 'Service Directory',
        'document_vault' => 'Document Vault',
        'whatsapp_alerts' => 'WhatsApp Alerts',
        'api_access' => 'REST API Access',
        'company_ads' => 'Ad-Free / Company Ads',
    ];
}

/**
 * Evaluates subscription expiry & dispatches:
 *  - 1 renewal reminder email when a paid plan is about to expire (<= 7 days left)
 *  - Up to 2 expired follow-up emails spaced by at least 2 days (48 hours)
 */
function processSaasSubscriptionReminders(PDO $conn, bool $respectThrottle = true): array {
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'securegate_saas_reminder_last.txt';
    $nowMs = epochMsNow();
    if ($respectThrottle && is_file($lockFile)) {
        $lastRun = (int)@file_get_contents($lockFile);
        if ($lastRun > 0 && ($nowMs - $lastRun) < 600000) {
            return ['throttled' => true, 'renewal_sent' => 0, 'followup_1_sent' => 0, 'followup_2_sent' => 0];
        }
    }
    @file_put_contents($lockFile, (string)$nowMs, LOCK_EX);

    require_once __DIR__ . '/channels/EmailProvider.php';
    $stats = ['throttled' => false, 'renewal_sent' => 0, 'followup_1_sent' => 0, 'followup_2_sent' => 0];
    $sevenDaysMs = 7 * 86400 * 1000;
    $twoDaysMs = 2 * 86400 * 1000;
    $appUrl = rtrim((string)(envValue('APP_URL', '') ?: 'https://society.nexaquare.com'), '/');
    $portalUrl = $appUrl . '/admin/dashboard';

    try {
        $rows = $conn->query(
            "SELECT sub.society_id, sub.plan_id, sub.billing_cycle, sub.status,
                    sub.starts_at_ms, sub.expires_at, sub.expires_at_ms, sub.grace_until_ms,
                    sub.renewal_reminder_sent_ms, sub.expired_followup_count, sub.expired_followup_last_ms,
                    s.society_name, p.plan_name, p.monthly_price, p.annual_price
             FROM sms_society_subscriptions sub
             INNER JOIN sms_societies s ON s.id = sub.society_id
             INNER JOIN sms_subscription_plans p ON p.id = sub.plan_id
             WHERE (p.monthly_price > 0 OR p.annual_price > 0)
               AND s.status <> 'Suspended'"
        )->fetchAll();

        $admStmt = $conn->prepare(
            "SELECT u.email, TRIM(CONCAT(COALESCE(pr.first_name, ''), ' ', COALESCE(pr.last_name, ''))) AS full_name
             FROM sms_users u
             LEFT JOIN sms_user_profiles pr ON pr.user_id = u.id
             WHERE u.society_id = :sid AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0 AND u.status = 'active'
             ORDER BY u.id ASC"
        );

        foreach ($rows as $r) {
            $sid = (int)$r['society_id'];
            $expMs = isset($r['expires_at_ms']) && $r['expires_at_ms'] !== null
                ? (int)$r['expires_at_ms']
                : (!empty($r['expires_at']) ? (int)strtotime($r['expires_at']) * 1000 : null);
            if ($expMs === null) continue;

            $startsMs = isset($r['starts_at_ms']) && $r['starts_at_ms'] !== null ? (int)$r['starts_at_ms'] : 0;
            $remSentMs = isset($r['renewal_reminder_sent_ms']) && $r['renewal_reminder_sent_ms'] !== null ? (int)$r['renewal_reminder_sent_ms'] : 0;
            $fuCount = (int)($r['expired_followup_count'] ?? 0);
            $fuLastMs = isset($r['expired_followup_last_ms']) && $r['expired_followup_last_ms'] !== null ? (int)$r['expired_followup_last_ms'] : 0;
            $expDisplay = date('d M Y, h:i A', intdiv($expMs, 1000));

            $kind = null;
            $statusLabel = '';
            $daysLeft = 0;

            if ($expMs > $nowMs && ($expMs - $nowMs) <= $sevenDaysMs) {
                if ($remSentMs <= $startsMs) {
                    $kind = 'expiring_soon';
                    $daysLeft = (int)ceil(($expMs - $nowMs) / (86400 * 1000));
                    $statusLabel = "Expiring in {$daysLeft} day(s)";
                }
            } elseif ($expMs <= $nowMs) {
                if ($fuCount === 0) {
                    $kind = 'expired_followup_1';
                    $statusLabel = 'Expired (Follow-up 1 of 2)';
                } elseif ($fuCount === 1 && ($nowMs - $fuLastMs) >= $twoDaysMs) {
                    $kind = 'expired_followup_2';
                    $statusLabel = 'Expired (Final Follow-up 2 of 2)';
                }
            }

            if ($kind === null) continue;

            $admStmt->execute([':sid' => $sid]);
            $admins = $admStmt->fetchAll();
            if (empty($admins)) continue;

            $sentAny = false;
            foreach ($admins as $adm) {
                $em = trim((string)($adm['email'] ?? ''));
                if ($em === '') continue;
                $res = sendSaasRenewalNoticeEmail([
                    'kind' => $kind,
                    'society_name' => $r['society_name'],
                    'plan_name' => $r['plan_name'],
                    'billing_cycle' => $r['billing_cycle'],
                    'expires_at_display' => $expDisplay,
                    'days_left' => $daysLeft,
                    'status_label' => $statusLabel,
                    'portal_url' => $portalUrl,
                ], $em, trim((string)($adm['full_name'] ?? '')) ?: 'Society Admin');
                if (!empty($res['sent'])) {
                    $sentAny = true;
                }
            }

            if ($sentAny) {
                if ($kind === 'expiring_soon') {
                    $conn->prepare("UPDATE sms_society_subscriptions SET renewal_reminder_sent_ms = :ms WHERE society_id = :sid")
                        ->execute([':ms' => $nowMs, ':sid' => $sid]);
                    $stats['renewal_sent']++;
                } elseif ($kind === 'expired_followup_1') {
                    $conn->prepare("UPDATE sms_society_subscriptions SET expired_followup_count = 1, expired_followup_last_ms = :ms WHERE society_id = :sid")
                        ->execute([':ms' => $nowMs, ':sid' => $sid]);
                    $stats['followup_1_sent']++;
                } elseif ($kind === 'expired_followup_2') {
                    $conn->prepare("UPDATE sms_society_subscriptions SET expired_followup_count = 2, expired_followup_last_ms = :ms WHERE society_id = :sid")
                        ->execute([':ms' => $nowMs, ':sid' => $sid]);
                    $stats['followup_2_sent']++;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('processSaasSubscriptionReminders error: ' . $e->getMessage());
    }

    return $stats;
}

/**
 * Checks if a society's resident portal & login access has been manually blocked by Platform Admin (or suspended).
 */
function isSocietyResidentAccessBlocked(PDO $conn, int $societyId): bool {
    if ($societyId <= 0) {
        return false;
    }
    try {
        $stmt = $conn->prepare("SELECT status, COALESCE(resident_blocked, 0) AS resident_blocked FROM sms_societies WHERE id = :sid LIMIT 1");
        $stmt->execute([':sid' => $societyId]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        return ((int)($row['resident_blocked'] ?? 0) === 1) || (($row['status'] ?? 'Active') === 'Suspended');
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Checks whether a society's subscription plan enables a specific feature key.
 */
function hasSocietyFeature(PDO $conn, int $societyId, string $featureKey): bool {
    $ctx = getSocietySubscriptionContext($conn, $societyId);
    if (in_array($ctx['status'], ['Expired', 'Cancelled'], true) || (($ctx['is_writable'] ?? false) === false)) {
        return false;
    }
    return !empty($ctx['features'][$featureKey]);
}

/**
 * Requires a subscription plan feature flag; terminates with HTTP 403 JSON error if disabled.
 */
function requireSocietyFeature(PDO $conn, int $societyId, string $featureKey, string $featureLabel): void {
    $ctx = getSocietySubscriptionContext($conn, $societyId);
    if ($ctx['status'] === 'Expired' || (($ctx['is_writable'] ?? true) === false)) {
        jsonError("Your {$ctx['plan_name']} subscription has expired. Please renew or upgrade your plan to access {$featureLabel}.", 403);
    }
    if (empty($ctx['features'][$featureKey])) {
        jsonError("{$featureLabel} is not included in your {$ctx['plan_name']} plan. Please upgrade your plan to unlock this feature.", 403);
    }
}

/**
 * Returns active plan names (ordered lowest price first) that enable a given feature key.
 */
function getPlanNamesSupportingFeature(PDO $conn, string $featureKey): array {
    try {
        $rows = $conn->query(
            "SELECT plan_name, features_json FROM sms_subscription_plans WHERE is_active = 1 ORDER BY monthly_price ASC, id ASC"
        )->fetchAll();
        $names = [];
        foreach ($rows as $r) {
            $feats = json_decode((string)($r['features_json'] ?? '{}'), true) ?: [];
            if (!empty($feats[$featureKey])) {
                $names[] = (string)$r['plan_name'];
            }
        }
        return $names;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Renders an Upgrade Plan lock card in UI pages when a feature flag is disabled.
 * Returns true if blocked (caller should close </main></body></html> and exit).
 */
function renderPlanUpgradeGateIfLocked(PDO $conn, int $societyId, string $featureKey, string $featureLabel): bool {
    $ctx = getSocietySubscriptionContext($conn, $societyId);
    $isExpired = ($ctx['status'] === 'Expired' || (($ctx['is_writable'] ?? true) === false));
    $isMissing = empty($ctx['features'][$featureKey]);
    if (!$isExpired && !$isMissing) {
        return false;
    }
    $planName = htmlspecialchars((string)$ctx['plan_name'], ENT_QUOTES, 'UTF-8');
    $label = htmlspecialchars($featureLabel, ENT_QUOTES, 'UTF-8');
    $eligiblePlans = getPlanNamesSupportingFeature($conn, $featureKey);
    $upgradeHint = !empty($eligiblePlans)
        ? 'Please upgrade to <strong>' . htmlspecialchars($eligiblePlans[0], ENT_QUOTES, 'UTF-8') . '</strong> or higher.'
        : 'Please upgrade your plan.';
    $msg = $isExpired
        ? "Your <strong>{$planName}</strong> subscription has expired. Renew or upgrade your plan to unlock <strong>{$label}</strong>."
        : "<strong>{$label}</strong> is not included in your current <strong>{$planName}</strong> plan. {$upgradeHint}";
    echo '<div class="max-w-xl mx-auto my-12 bg-white rounded-2xl border border-amber-200 shadow-sm p-8 text-center space-y-4">';
    echo '<div class="w-12 h-12 mx-auto rounded-full bg-amber-100 text-amber-800 flex items-center justify-center text-xl font-bold">🔒</div>';
    echo "<h2 class=\"text-xl font-bold text-slate-900 font-serif\">Upgrade Required: {$label}</h2>";
    echo "<p class=\"text-sm text-slate-600\">{$msg}</p>";
    echo '</div>';
    return true;
}

/**
 * Verifies society quota before adding flats, guards, or gates.
 */
function canSocietyAddEntity(PDO $conn, int $societyId, string $entityType): array {
    $ctx = getSocietySubscriptionContext($conn, $societyId);
    if (!$ctx['is_writable']) {
        return ['allowed' => false, 'message' => 'Society subscription expired beyond grace period. Existing data is preserved in read-only mode; renew or upgrade your plan to create new records.'];
    }

    if ($entityType === 'flats') {
        $st = $conn->prepare("SELECT COUNT(*) FROM sms_units WHERE society_id = :sid");
        $st->execute([':sid' => $societyId]);
        $curr = (int)$st->fetchColumn();
        if ($curr >= $ctx['max_flats']) {
            return ['allowed' => false, 'message' => "Flat limit ({$ctx['max_flats']}) reached on {$ctx['plan_name']} plan. Please upgrade your plan to add more flats."];
        }
    } elseif ($entityType === 'guards') {
        $st = $conn->prepare("SELECT COUNT(*) FROM sms_users WHERE society_id = :sid AND role_id = 4 AND status = 'active'");
        $st->execute([':sid' => $societyId]);
        $curr = (int)$st->fetchColumn();
        if ($curr >= $ctx['max_guards']) {
            return ['allowed' => false, 'message' => "Guard quota ({$ctx['max_guards']}) reached on {$ctx['plan_name']} plan. Please upgrade your plan to add more guards."];
        }
    } elseif ($entityType === 'gates') {
        $st = $conn->prepare("SELECT COUNT(*) FROM sms_gates WHERE society_id = :sid AND is_active = 1");
        $st->execute([':sid' => $societyId]);
        $curr = (int)$st->fetchColumn();
        if ($curr >= 1 && empty($ctx['features']['multi_gate'])) {
            return ['allowed' => false, 'message' => "Multi-gate is not enabled on your {$ctx['plan_name']} plan (limit: 1 gate). Please upgrade your plan to add more gates."];
        }
        if ($curr >= $ctx['max_gates']) {
            return ['allowed' => false, 'message' => "Active gate limit ({$ctx['max_gates']}) reached on {$ctx['plan_name']} plan. Please upgrade your plan to add more gates."];
        }
    }

    return ['allowed' => true, 'message' => 'Within plan quota'];
}
