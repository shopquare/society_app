<?php
// api/admin_subscription.php
// Society Admin Plan Details, Quota Usage & SaaS Plan Upgrade API

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/saas_guard.php';
require_once __DIR__ . '/../includes/razorpay_helper.php';
require_once __DIR__ . '/../includes/audit_logger.php';

initApi(['GET', 'POST']);
requireApiAuth([1, 2]);

$societyId = (int)($_SESSION['society_id'] ?? 0);
$actorId = (int)($_SESSION['user_id'] ?? 0);
if ($societyId <= 0) {
    jsonError('Invalid society context.', 400);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $ctx = getSocietySubscriptionContext($conn, $societyId);

        $uFlats = $conn->prepare("SELECT COUNT(*) FROM sms_units WHERE society_id = :sid");
        $uFlats->execute([':sid' => $societyId]);
        $flatsUsed = (int)$uFlats->fetchColumn();

        $uGuards = $conn->prepare("SELECT COUNT(*) FROM sms_users WHERE society_id = :sid AND role_id = 4 AND status = 'active'");
        $uGuards->execute([':sid' => $societyId]);
        $guardsUsed = (int)$uGuards->fetchColumn();

        $uGates = $conn->prepare("SELECT COUNT(*) FROM sms_gates WHERE society_id = :sid AND is_active = 1");
        $uGates->execute([':sid' => $societyId]);
        $gatesUsed = (int)$uGates->fetchColumn();

        $plansStmt = $conn->query(
            "SELECT id, plan_slug, plan_name, monthly_price, annual_price, max_flats, max_guards, max_gates, features_json
             FROM sms_subscription_plans
             WHERE is_active = 1
             ORDER BY monthly_price ASC, id ASC"
        );
        $plans = $plansStmt->fetchAll();
        foreach ($plans as &$p) {
            $p['features'] = json_decode((string)($p['features_json'] ?? '{}'), true) ?: [];
            unset($p['features_json']);
        }
        unset($p);

        $invStmt = $conn->prepare(
            "SELECT si.id, si.invoice_number, si.plan_id, si.billing_period, si.amount, si.due_date, si.status, p.plan_name
             FROM sms_saas_invoices si
             INNER JOIN sms_subscription_plans p ON p.id = si.plan_id
             WHERE si.society_id = :sid AND si.status IN ('Pending', 'Overdue')
             ORDER BY si.id DESC
             LIMIT 5"
        );
        $invStmt->execute([':sid' => $societyId]);
        $pendingInvoices = $invStmt->fetchAll();

        $rzpCreds = getPlatformRazorpayCredentials();

        jsonSuccess([
            'current_plan' => $ctx,
            'usage' => [
                'flats' => $flatsUsed,
                'guards' => $guardsUsed,
                'gates' => $gatesUsed,
            ],
            'plans' => $plans,
            'pending_invoices' => $pendingInvoices,
            'platform_razorpay_enabled' => (bool)($rzpCreds['configured'] ?? false),
            'can_manage_plan' => hasPermission('admins.manage'),
        ]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load society plan details.');
    }
}

requireApiPermission('admins.manage');
$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');
$action = trim((string)($data['action'] ?? ''));

if ($action === 'initiate_upgrade') {
    $planId = (int)($data['plan_id'] ?? 0);
    $billingCycle = ($data['billing_cycle'] ?? 'Annual') === 'Monthly' ? 'Monthly' : 'Annual';
    if ($planId <= 0) {
        jsonError('Please select a valid plan.', 400);
    }

    try {
        $pStmt = $conn->prepare("SELECT * FROM sms_subscription_plans WHERE id = :id AND is_active = 1 LIMIT 1");
        $pStmt->execute([':id' => $planId]);
        $plan = $pStmt->fetch();
        if (!$plan) {
            jsonError('Selected plan is not available.', 404);
        }

        $amount = ($billingCycle === 'Annual') ? (float)$plan['annual_price'] : (float)$plan['monthly_price'];
        if ($amount <= 0) {
            jsonError('Please contact Platform Support to switch to a Free plan.', 400);
        }

        $invNo = 'SAAS-' . date('Ymd') . '-' . $societyId . '-' . strtoupper(bin2hex(random_bytes(3)));
        $dueDate = date('Y-m-d', strtotime('+7 days'));

        $ins = $conn->prepare(
            "INSERT INTO sms_saas_invoices (society_id, plan_id, invoice_number, billing_period, amount, due_date, status)
             VALUES (:sid, :pid, :inv, :bp, :amt, :due, 'Pending')"
        );
        $ins->execute([
            ':sid' => $societyId,
            ':pid' => $planId,
            ':inv' => $invNo,
            ':bp' => $billingCycle,
            ':amt' => $amount,
            ':due' => $dueDate,
        ]);
        $saasInvId = (int)$conn->lastInsertId();

        $rzpCreds = getPlatformRazorpayCredentials();
        $useRazorpay = !empty($rzpCreds['configured']);

        if (!$useRazorpay) {
            // Create a platform billing ticket so Developer can follow up for manual payment
            try {
                $conn->prepare(
                    "INSERT INTO sms_platform_tickets (society_id, created_by, subject, category, priority, description, status)
                     VALUES (:sid, :uid, :subj, 'Billing', 'High', :desc, 'Open')"
                )->execute([
                    ':sid' => $societyId,
                    ':uid' => $actorId,
                    ':subj' => "Plan Upgrade Request: {$plan['plan_name']} ({$billingCycle})",
                    ':desc' => "Admin requested upgrade to {$plan['plan_name']} ({$billingCycle}) for Rs. " . number_format($amount, 2) . ". Pending Invoice: {$invNo}.",
                ]);
            } catch (Throwable $_) {}
        }

        logAudit($conn, $societyId, $actorId, 'SAAS_UPGRADE_INITIATED', 'saas_invoice', $saasInvId, [
            'plan_id' => $planId,
            'plan_name' => $plan['plan_name'],
            'billing_cycle' => $billingCycle,
            'amount' => $amount,
            'invoice_number' => $invNo,
        ]);

        jsonSuccess([
            'use_razorpay' => $useRazorpay,
            'saas_invoice_id' => $saasInvId,
            'invoice_number' => $invNo,
            'plan_name' => $plan['plan_name'],
            'billing_cycle' => $billingCycle,
            'amount' => $amount,
            'message' => $useRazorpay
                ? 'Proceeding to Razorpay checkout...'
                : "Upgrade request ({$invNo}) sent to Platform Billing! Your plan will activate once payment is confirmed.",
        ], 201);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to initiate plan upgrade.');
    }
}

jsonError('Invalid subscription action.', 400);
