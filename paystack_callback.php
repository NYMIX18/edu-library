<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';
$user = require_login();
$reference = $_GET['reference'] ?? '';

if (!is_string($reference) || !preg_match('/^[A-Za-z0-9.=-]{1,100}$/', $reference)) {
    set_flash('error', 'Paystack returned an invalid transaction reference.');
    redirect('dashboard.php');
}

$ownership = db()->prepare('SELECT status FROM paystack_transactions WHERE reference = ? AND user_id = ?');
$ownership->execute([$reference, $user['id']]);
$paymentStatus = $ownership->fetchColumn();
if ($paymentStatus === false) {
    set_flash('error', 'That Paystack checkout does not belong to your account.');
    redirect('dashboard.php');
}

try {
    $response = paystack_api_request('GET', 'transaction/verify/' . rawurlencode($reference));
    $transaction = $response['data'] ?? [];
    if (($transaction['reference'] ?? '') !== $reference) {
        throw new RuntimeException('Paystack verification returned a different transaction reference.');
    }
    if (paystack_apply_verified_transaction($transaction)) {
        set_flash('success', 'Paystack confirmed your test payment. Your 30-day revision access is active.');
    } else {
        $statusQuery = db()->prepare('SELECT status FROM paystack_transactions WHERE reference = ?');
        $statusQuery->execute([$reference]);
        $status = $statusQuery->fetchColumn();
        set_flash(
            $status === 'failed' ? 'error' : 'info',
            $status === 'failed'
                ? 'The Paystack test payment did not complete. You can try checkout again.'
                : 'Paystack is still processing this test payment. Your account will update after confirmation.'
        );
    }
} catch (Throwable $exception) {
    error_log('Edu Library Paystack return verification failed: ' . $exception->getMessage());
    set_flash('error', 'We could not verify the Paystack payment just yet. Please check your account again shortly.');
}

redirect('dashboard.php');
