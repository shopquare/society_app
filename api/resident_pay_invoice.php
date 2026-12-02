<?php
// /society_app/api/resident_pay_invoice.php

require_once __DIR__ . '/../includes/api_bootstrap.php';

initApi(['POST']);
requireApiAuth([3]);

$data = getJsonInput();
requireValidCsrfToken($data['csrf_token'] ?? '');

$invoiceId = (int)($data['invoice_id'] ?? 0);
if ($invoiceId <= 0) {
    jsonError('Invalid invoice ID.', 400);
}

try {
    $residentId = (int)$_SESSION['user_id'];
    $societyId = (int)$_SESSION['society_id'];

    $conn->beginTransaction();

    $iStmt = $conn->prepare(
        "SELECT id, society_id, resident_id, unit_number, amount, COALESCE(penalty_amount, 0) AS penalty_amount, status
         FROM sms_invoices
         WHERE id = :invoice_id AND resident_id = :resident_id AND society_id = :society_id
         FOR UPDATE"
    );
    $iStmt->execute([
        ':invoice_id' => $invoiceId,
        ':resident_id' => $residentId,
        ':society_id' => $societyId,
    ]);
    $inv = $iStmt->fetch();

    if (!$inv) {
        $conn->rollBack();
        jsonError('Invoice not found.', 404);
    }
    if ($inv['status'] === 'Paid') {
        $conn->rollBack();
        jsonError('Invoice is already paid.', 409);
    }

    $totalDue = round((float)$inv['amount'] + (float)$inv['penalty_amount'], 2);
    $unitNum = (string)($inv['unit_number'] ?? '');
    if ($unitNum === '') {
        $uStmt = $conn->prepare("SELECT unit_number FROM sms_user_units WHERE user_id = :uid AND society_id = :sid AND is_current_occupant = 1 LIMIT 1");
        $uStmt->execute([':uid' => $residentId, ':sid' => $societyId]);
        $unitNum = (string)($uStmt->fetchColumn() ?: 'N/A');
    }

    $receiptNo = 'RCPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $txRef = 'PAY-' . strtoupper(bin2hex(random_bytes(4)));

    $conn->prepare(
        "INSERT INTO sms_payments (society_id, invoice_id, resident_id, unit_number, amount, payment_method, transaction_id, receipt_number, is_advance, is_refund, status, reconciled_by, reconciled_at, payment_date)
         VALUES (:sid, :iid, :rid, :unit, :amt, 'Online', :tx, :rcpt, 0, 0, 'Reconciled', :rec_by, NOW(), NOW())"
    )->execute([
        ':sid' => $societyId,
        ':iid' => $invoiceId,
        ':rid' => $residentId,
        ':unit' => $unitNum,
        ':amt' => $totalDue,
        ':tx' => $txRef,
        ':rcpt' => $receiptNo,
        ':rec_by' => $residentId,
    ]);

    $stmt = $conn->prepare(
        "UPDATE sms_invoices
         SET paid_amount = :paid, balance_amount = 0.00, status = 'Paid', updated_at = NOW()
         WHERE id = :invoice_id AND society_id = :society_id"
    );
    $stmt->execute([
        ':paid' => $totalDue,
        ':invoice_id' => $invoiceId,
        ':society_id' => $societyId,
    ]);

    $conn->commit();
    jsonSuccess(['message' => 'Payment recorded successfully. Thank you!', 'receipt_number' => $receiptNo]);
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    logAndFail($e, 'Unable to process invoice payment.');
}
