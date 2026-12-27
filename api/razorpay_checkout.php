<?php
// api/razorpay_checkout.php
// Multi-Tenant Razorpay Checkout:
//   - scope=society (default): uses per-society Razorpay keys for resident maintenance bills (sms_invoices)
//   - scope=saas: uses Platform/Developer .env Razorpay keys for society SaaS subscription invoices (sms_saas_invoices)

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/razorpay_helper.php';
require_once __DIR__ . '/../includes/audit_logger.php';
require_once __DIR__ . '/../includes/channels/EmailProvider.php';
require_once __DIR__ . '/../includes/notification_service.php';

initApi(['GET', 'POST']);
requireApiAuth([1, 2, 3]);

$societyId = (int)$_SESSION['society_id'];
$userId = (int)$_SESSION['user_id'];
$roleId = (int)$_SESSION['role_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $scope = trim((string)($_GET['scope'] ?? 'society'));
    try {
        if ($scope === 'saas') {
            if (!in_array($roleId, [1, 2], true)) {
                jsonError('Forbidden.', 403);
            }
            $creds = getPlatformRazorpayCredentials();
        } else {
            $creds = getSocietyRazorpayCredentials($conn, $societyId);
        }
        jsonSuccess([
            'scope' => $creds['scope'],
            'configured' => $creds['configured'],
            'key_id' => $creds['configured'] ? $creds['key_id'] : null,
        ]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load payment gateway configuration.');
    }
}

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');
$action = trim((string)($data['action'] ?? ''));
$scope = trim((string)($data['scope'] ?? 'society'));
if (!in_array($scope, ['society', 'saas'], true)) {
    $scope = 'society';
}

if ($scope === 'saas' && !in_array($roleId, [1, 2], true)) {
    jsonError('Forbidden: Society Admin required for SaaS billing.', 403);
}

$creds = ($scope === 'saas')
    ? getPlatformRazorpayCredentials()
    : getSocietyRazorpayCredentials($conn, $societyId);

try {
    if ($action === 'create_order') {
        if ($scope === 'saas') {
            $saasInvId = (int)($data['saas_invoice_id'] ?? 0);
            if ($saasInvId <= 0) {
                jsonError('Valid SaaS invoice ID is required.', 400);
            }
            $sStmt = $conn->prepare("SELECT * FROM sms_saas_invoices WHERE id = :id AND society_id = :sid LIMIT 1");
            $sStmt->execute([':id' => $saasInvId, ':sid' => $societyId]);
            $sInv = $sStmt->fetch();
            if (!$sInv || $sInv['status'] === 'Paid') {
                jsonError('SaaS invoice not found or already paid.', 400);
            }
            $amount = (float)$sInv['amount'];
            $order = createRazorpayOrder($creds, $amount, (string)$sInv['invoice_number'], [
                'scope' => 'saas',
                'society_id' => (string)$societyId,
                'saas_invoice_id' => (string)$saasInvId,
            ]);
            jsonSuccess($order);
        }

        $invoiceId = !empty($data['invoice_id']) ? (int)$data['invoice_id'] : null;
        $amount = (float)($data['amount'] ?? 0);

        if ($invoiceId !== null) {
            $iStmt = $conn->prepare("SELECT * FROM sms_invoices WHERE id = :id AND resident_id = :uid AND society_id = :sid LIMIT 1");
            $iStmt->execute([':id' => $invoiceId, ':uid' => $userId, ':sid' => $societyId]);
            $inv = $iStmt->fetch();
            if (!$inv || $inv['status'] === 'Paid') {
                jsonError('Invoice not found or already paid.', 400);
            }
            $totalDue = (float)$inv['amount'] + (float)($inv['penalty_amount'] ?? 0);
            $alreadyPaid = (float)($inv['paid_amount'] ?? 0);
            $remainingBal = max(0.0, round($totalDue - $alreadyPaid, 2));
            if ($amount <= 0) {
                $amount = $remainingBal;
            }
            if ($amount > $remainingBal + 0.01) {
                jsonError('Payment amount exceeds remaining invoice balance of Rs. ' . number_format($remainingBal, 2) . '.', 400);
            }
        }

        if ($amount < 1.0) {
            jsonError('Minimum online payment amount is Rs. 1.00.', 400);
        }

        $uInfoStmt = $conn->prepare(
            "SELECT u.email, s.society_name,
                    TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS full_name,
                    p.phone_number, uu.unit_number
             FROM sms_users u
             INNER JOIN sms_societies s ON u.society_id = s.id
             LEFT JOIN sms_user_profiles p ON u.id = p.user_id
             LEFT JOIN sms_user_units uu ON u.id = uu.user_id AND uu.is_current_occupant = 1
             WHERE u.id = :uid AND u.society_id = :sid
             LIMIT 1"
        );
        $uInfoStmt->execute([':uid' => $userId, ':sid' => $societyId]);
        $uInfo = $uInfoStmt->fetch() ?: [];

        $rcpt = 'RCPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $order = createRazorpayOrder($creds, $amount, $rcpt, [
            'scope' => 'society',
            'society_id' => (string)$societyId,
            'resident_id' => (string)$userId,
            'invoice_id' => (string)($invoiceId ?? 0),
        ]);
        $order['society_name'] = (string)($uInfo['society_name'] ?? 'SecureGate Society');
        $order['unit_number'] = (string)($uInfo['unit_number'] ?? '');
        $order['prefill'] = [
            'name' => (string)($uInfo['full_name'] ?? ''),
            'email' => (string)($uInfo['email'] ?? ''),
            'contact' => (string)($uInfo['phone_number'] ?? ''),
        ];

        jsonSuccess($order);
    } elseif ($action === 'verify_payment') {
        $orderId = trim((string)($data['razorpay_order_id'] ?? ''));
        $paymentId = trim((string)($data['razorpay_payment_id'] ?? ''));
        $signature = trim((string)($data['razorpay_signature'] ?? ''));

        if (!verifyRazorpaySignature($creds, $orderId, $paymentId, $signature)) {
            jsonError('Razorpay payment signature verification failed.', 403);
        }

        // Server-side verification directly against Razorpay API (C2: never trust client amount/invoice/order notes)
        $rzpOrder = fetchRazorpayOrder($creds, $orderId);
        $rzpPayment = fetchRazorpayPayment($creds, $paymentId);

        if (($rzpPayment['order_id'] ?? '') !== $orderId) {
            jsonError('Payment does not belong to the specified order.', 403);
        }
        if (strtoupper((string)($rzpPayment['currency'] ?? '')) !== 'INR') {
            jsonError('Invalid payment currency.', 400);
        }
        if (($rzpPayment['status'] ?? '') !== 'captured') {
            jsonError('Payment has not been captured by Razorpay yet.', 400);
        }
        $paidPaise = (int)($rzpPayment['amount'] ?? 0);
        $orderPaise = (int)($rzpOrder['amount'] ?? -1);
        if ($paidPaise < 100 || $paidPaise !== $orderPaise) {
            jsonError('Captured payment amount does not match the Razorpay order amount.', 400);
        }
        $orderNotes = is_array($rzpOrder['notes'] ?? null) ? $rzpOrder['notes'] : [];
        if (($orderNotes['scope'] ?? '') !== $scope || (int)($orderNotes['society_id'] ?? 0) !== $societyId) {
            jsonError('Order scope or society mismatch.', 403);
        }
        $amount = round($paidPaise / 100, 2);

        if ($scope === 'saas') {
            $saasInvId = (int)($orderNotes['saas_invoice_id'] ?? 0);
            if ($saasInvId <= 0) {
                jsonError('Order is missing a valid SaaS invoice reference.', 400);
            }
            $conn->beginTransaction();
            $refDup = $conn->prepare("SELECT id FROM sms_saas_invoices WHERE payment_ref = :ref LIMIT 1 FOR UPDATE");
            $refDup->execute([':ref' => $paymentId]);
            if ($refDup->fetch()) {
                $conn->rollBack();
                jsonError('This Razorpay payment reference has already been used.', 409);
            }
            $sStmt = $conn->prepare("SELECT * FROM sms_saas_invoices WHERE id = :id AND society_id = :sid FOR UPDATE");
            $sStmt->execute([':id' => $saasInvId, ':sid' => $societyId]);
            $sInv = $sStmt->fetch();
            if (!$sInv || $sInv['status'] === 'Paid') {
                $conn->rollBack();
                jsonError('SaaS invoice not found or already paid.', 409);
            }
            $expectedPaise = (int)round(((float)$sInv['amount']) * 100);
            if ($paidPaise !== $expectedPaise) {
                $conn->rollBack();
                jsonError('Paid amount does not match the SaaS invoice total.', 400);
            }
            $conn->prepare("UPDATE sms_saas_invoices SET status = 'Paid', paid_at = NOW(), payment_ref = :ref WHERE id = :id")
                ->execute([':ref' => $paymentId, ':id' => $saasInvId]);
            $days = (($sInv['billing_period'] ?? 'Annual') === 'Monthly') ? 30 : 365;
            require_once __DIR__ . '/../includes/saas_guard.php';
            $subWin = computeSubscriptionWindowMs($days);
            $conn->prepare(
                "INSERT INTO sms_society_subscriptions (society_id, plan_id, billing_cycle, status, starts_at, expires_at, grace_until, starts_at_ms, expires_at_ms, grace_until_ms)
                 VALUES (:sid, :pid, :bc, 'Active', :sa, :exp, :gr, :sams, :expms, :grms)
                 ON DUPLICATE KEY UPDATE
                 plan_id = VALUES(plan_id),
                 billing_cycle = VALUES(billing_cycle),
                 status = 'Active',
                 starts_at = VALUES(starts_at),
                 expires_at = VALUES(expires_at),
                 grace_until = VALUES(grace_until),
                 starts_at_ms = VALUES(starts_at_ms),
                 expires_at_ms = VALUES(expires_at_ms),
                 grace_until_ms = VALUES(grace_until_ms),
                 renewal_reminder_sent_ms = NULL,
                 expired_followup_count = 0,
                 expired_followup_last_ms = NULL"
            )->execute([
                ':sid' => $societyId,
                ':pid' => (int)$sInv['plan_id'],
                ':bc' => ($sInv['billing_period'] === 'Monthly' ? 'Monthly' : 'Annual'),
                ':sa' => $subWin['starts_at'],
                ':exp' => $subWin['expires_at'],
                ':gr' => $subWin['grace_until'],
                ':sams' => $subWin['starts_at_ms'],
                ':expms' => $subWin['expires_at_ms'],
                ':grms' => $subWin['grace_until_ms'],
            ]);
            $conn->prepare("UPDATE sms_societies SET status = 'Active' WHERE id = :sid")
                ->execute([':sid' => $societyId]);
            $conn->commit();
            $socPlanStmt = $conn->prepare(
                "SELECT s.society_name, p.plan_name
                 FROM sms_societies s
                 LEFT JOIN sms_subscription_plans p ON p.id = :pid
                 WHERE s.id = :sid LIMIT 1"
            );
            $socPlanStmt->execute([':sid' => $societyId, ':pid' => (int)$sInv['plan_id']]);
            $spRow = $socPlanStmt->fetch() ?: [];
            $socName = (string)($spRow['society_name'] ?? "Society #{$societyId}");
            $planName = (string)($spRow['plan_name'] ?? 'Subscription');

            $emailPayload = [
                'invoice_number' => $sInv['invoice_number'],
                'society_name' => $socName,
                'billing_period' => "{$planName} ({$sInv['billing_period']})",
                'amount' => $sInv['amount'],
                'status' => 'Paid',
                'payment_ref' => $paymentId,
                'paid_at' => date('d M Y, h:i A'),
            ];

            // Notify paying admin, primary Society Super Admin, and all active Platform Developers
            $recStmt = $conn->prepare(
                "SELECT u.email, TRIM(CONCAT(COALESCE(p.first_name, ''), ' ', COALESCE(p.last_name, ''))) AS full_name,
                        COALESCE(u.is_platform_admin, 0) AS is_dev
                 FROM sms_users u
                 LEFT JOIN sms_user_profiles p ON u.id = p.user_id
                 WHERE u.status = 'active'
                   AND (
                       u.id = :uid
                       OR (u.society_id = :sid AND u.role_id = 1 AND COALESCE(u.is_platform_admin, 0) = 0)
                       OR COALESCE(u.is_platform_admin, 0) = 1
                   )
                 ORDER BY u.id ASC"
            );
            $recStmt->execute([':uid' => $userId, ':sid' => $societyId]);
            $sentEmails = [];
            foreach ($recStmt->fetchAll() as $rec) {
                $em = strtolower(trim((string)($rec['email'] ?? '')));
                if ($em === '' || isset($sentEmails[$em])) continue;
                $sentEmails[$em] = true;
                $recName = trim((string)($rec['full_name'] ?? '')) ?: (!empty($rec['is_dev']) ? 'Platform Developer' : 'Society Admin');
                sendSaasInvoiceEmail($emailPayload, $em, $recName);
            }
            jsonSuccess(['message' => 'SaaS subscription payment verified! Plan is now Active.', 'payment_ref' => $paymentId]);
        }

        if ((int)($orderNotes['resident_id'] ?? 0) !== $userId) {
            jsonError('Order does not belong to the signed-in resident.', 403);
        }
        $orderInvoiceId = (int)($orderNotes['invoice_id'] ?? 0);
        $invoiceId = $orderInvoiceId > 0 ? $orderInvoiceId : null;

        $conn->beginTransaction();

        $dupStmt = $conn->prepare("SELECT id FROM sms_payments WHERE society_id = :sid AND transaction_id = :tx LIMIT 1 FOR UPDATE");
        $dupStmt->execute([':sid' => $societyId, ':tx' => $paymentId]);
        if ($dupStmt->fetch()) {
            $conn->rollBack();
            jsonError('This Razorpay transaction has already been recorded.', 409);
        }

        $uStmt = $conn->prepare("SELECT unit_number FROM sms_user_units WHERE user_id = :uid AND society_id = :sid AND is_current_occupant = 1 LIMIT 1");
        $uStmt->execute([':uid' => $userId, ':sid' => $societyId]);
        $unitNum = (string)($uStmt->fetchColumn() ?: 'N/A');
        $rcpt = 'RCPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $isAdvance = ($invoiceId === null) ? 1 : 0;

        if ($invoiceId !== null) {
            $iStmt = $conn->prepare("SELECT * FROM sms_invoices WHERE id = :id AND resident_id = :uid AND society_id = :sid FOR UPDATE");
            $iStmt->execute([':id' => $invoiceId, ':uid' => $userId, ':sid' => $societyId]);
            $inv = $iStmt->fetch();
            if (!$inv || $inv['status'] === 'Paid') {
                $conn->rollBack();
                jsonError('Invoice not found or already paid.', 400);
            }
            $totalDue = (float)$inv['amount'] + (float)($inv['penalty_amount'] ?? 0);
            $alreadyPaid = (float)($inv['paid_amount'] ?? 0);
            $remainingBal = max(0.0, round($totalDue - $alreadyPaid, 2));
            if ($amount > $remainingBal + 0.01) {
                $conn->rollBack();
                jsonError('Payment amount exceeds remaining invoice balance.', 400);
            }
            $newPaid = min($totalDue, $alreadyPaid + $amount);
            $newBal = max(0, round($totalDue - $newPaid, 2));
            $newSt = ($newBal <= 0.01) ? 'Paid' : 'Partially_Paid';

            $conn->prepare("UPDATE sms_invoices SET paid_amount = :pa, balance_amount = :bal, status = :st, updated_at = NOW() WHERE id = :id")
                ->execute([':pa' => $newPaid, ':bal' => $newBal, ':st' => $newSt, ':id' => $invoiceId]);
        }

        $conn->prepare(
            "INSERT INTO sms_payments (society_id, invoice_id, resident_id, unit_number, amount, payment_method, transaction_id, receipt_number, is_advance, status, reconciled_by, reconciled_at, notes, payment_date)
             VALUES (:sid, :iid, :uid, :unit, :amt, 'Gateway', :tx, :rcpt, :adv, 'Reconciled', :rec_by, NOW(), :notes, NOW())"
        )->execute([
            ':sid' => $societyId,
            ':iid' => $invoiceId,
            ':uid' => $userId,
            ':unit' => $unitNum,
            ':amt' => $amount,
            ':tx' => $paymentId,
            ':rcpt' => $rcpt,
            ':adv' => $isAdvance,
            ':rec_by' => $userId,
            ':notes' => "Razorpay Order: {$orderId}",
        ]);
        $payId = (int)$conn->lastInsertId();
        $conn->commit();
        logAudit($conn, $societyId, $userId, 'RAZORPAY_PAYMENT_SUCCESS', 'payment', $payId, [
            'invoice_id' => $invoiceId,
            'amount' => $amount,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
        ]);

        dispatchNotification($conn, [
            'society_id' => $societyId,
            'user_ids' => [$userId],
            'category' => 'payment_reminder',
            'priority' => 'Normal',
            'title' => "Online Payment Verified: {$rcpt}",
            'message' => "Received Rs. " . number_format($amount, 2) . " via Razorpay ({$paymentId}). Receipt ready.",
            'action_url' => '/resident/financials',
            'channels' => ['in_app'],
        ]);

        jsonSuccess([
            'message' => 'Online payment verified & receipt generated!',
            'receipt_number' => $rcpt,
            'payment_id' => $payId,
        ], 201);
    } elseif ($action === 'record_failure') {
        if ($scope !== 'society') {
            jsonError('Failure logging is supported for society payments.', 400);
        }
        checkRateLimit('rzp_fail_' . $userId, 15, 300);

        $invoiceId = !empty($data['invoice_id']) ? (int)$data['invoice_id'] : null;
        $rawAmount = (float)($data['amount'] ?? 0);
        $amount = (is_finite($rawAmount) && $rawAmount >= 0 && $rawAmount <= 10000000) ? $rawAmount : 0.0;
        $orderId = trim((string)($data['razorpay_order_id'] ?? ''));
        if ($orderId !== '' && !preg_match('/^order_[A-Za-z0-9]+$/', $orderId)) {
            jsonError('Invalid Razorpay order reference.', 400);
        }
        $paymentId = trim((string)($data['razorpay_payment_id'] ?? ''));
        if ($paymentId !== '' && !preg_match('/^pay_[A-Za-z0-9]+$/', $paymentId)) {
            $paymentId = '';
        }
        $errCode = substr(trim((string)($data['error_code'] ?? 'PAYMENT_FAILED')), 0, 64);
        $errDesc = substr(trim((string)($data['error_description'] ?? 'Payment failed at gateway')), 0, 200);
        $errReason = substr(trim((string)($data['error_reason'] ?? '')), 0, 64);
        $txId = $paymentId !== '' ? $paymentId : ($orderId !== '' ? $orderId : ('FAIL-' . time()));

        $conn->beginTransaction();
        $dupStmt = $conn->prepare("SELECT id FROM sms_payments WHERE society_id = :sid AND transaction_id = :tx AND status = 'Failed' LIMIT 1 FOR UPDATE");
        $dupStmt->execute([':sid' => $societyId, ':tx' => $txId]);
        if ($dupStmt->fetch()) {
            $conn->rollBack();
            jsonSuccess(['message' => 'Failed payment attempt already recorded.']);
        }

        if ($invoiceId !== null) {
            $iChk = $conn->prepare("SELECT id FROM sms_invoices WHERE id = :id AND resident_id = :uid AND society_id = :sid LIMIT 1 FOR UPDATE");
            $iChk->execute([':id' => $invoiceId, ':uid' => $userId, ':sid' => $societyId]);
            if (!$iChk->fetch()) {
                $invoiceId = null;
            }
        }

        $uStmt = $conn->prepare("SELECT unit_number FROM sms_user_units WHERE user_id = :uid AND society_id = :sid AND is_current_occupant = 1 LIMIT 1");
        $uStmt->execute([':uid' => $userId, ':sid' => $societyId]);
        $unitNum = (string)($uStmt->fetchColumn() ?: 'N/A');
        $failRef = 'FAIL-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $noteStr = mb_substr("Failed [{$errCode}" . ($errReason !== '' ? "/{$errReason}" : '') . "]: {$errDesc}", 0, 250);

        $conn->prepare(
            "INSERT INTO sms_payments (society_id, invoice_id, resident_id, unit_number, amount, payment_method, transaction_id, receipt_number, is_advance, status, notes, payment_date)
             VALUES (:sid, :iid, :uid, :unit, :amt, 'Gateway', :tx, :rcpt, :adv, 'Failed', :notes, NOW())"
        )->execute([
            ':sid' => $societyId,
            ':iid' => $invoiceId,
            ':uid' => $userId,
            ':unit' => $unitNum,
            ':amt' => $amount,
            ':tx' => $txId,
            ':rcpt' => $failRef,
            ':adv' => ($invoiceId === null) ? 1 : 0,
            ':notes' => $noteStr,
        ]);
        $failId = (int)$conn->lastInsertId();
        $conn->commit();

        logAudit($conn, $societyId, $userId, 'RAZORPAY_PAYMENT_FAILED', 'payment', $failId, [
            'invoice_id' => $invoiceId,
            'amount' => $amount,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'code' => $errCode,
            'reason' => $errReason,
        ]);

        jsonSuccess(['message' => 'Failed payment attempt recorded.', 'payment_id' => $failId]);
    } else {
        jsonError('Unknown checkout action.', 400);
    }
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    logAndFail($e, 'Unable to process Razorpay checkout.');
}
