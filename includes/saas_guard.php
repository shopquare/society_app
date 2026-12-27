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
