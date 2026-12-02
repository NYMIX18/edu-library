<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => false, 'message' => 'POST required.']);
    exit;
}

$rawBody = (string) file_get_contents('php://input');
if (strlen($rawBody) > 1048576) {
    http_response_code(413);
    echo json_encode(['status' => false, 'message' => 'Webhook payload too large.']);
    exit;
}
$signature = $_SERVER['HTTP_PAYSTACK_SIGNATURE'] ?? '';
if (!is_string($signature) || !paystack_verify_webhook_signature($rawBody, $signature)) {
    http_response_code(401);
    echo json_encode(['status' => false, 'message' => 'Invalid webhook signature.']);
    exit;
}

$event = json_decode($rawBody, true);
if (!is_array($event)) {
    http_response_code(400);
    echo json_encode(['status' => false, 'message' => 'Malformed webhook event.']);
    exit;
}
if (($event['event'] ?? '') !== 'charge.success') {
    http_response_code(200);
    echo json_encode(['status' => true]);
    exit;
}

$reference = $event['data']['reference'] ?? '';
if (!is_string($reference) || !preg_match('/^[A-Za-z0-9.=-]{1,100}$/', $reference)) {
    http_response_code(200);
    echo json_encode(['status' => true]);
    exit;
}

try {
    $response = paystack_api_request('GET', 'transaction/verify/' . rawurlencode($reference));
    $transaction = $response['data'] ?? [];
    if (($transaction['reference'] ?? '') === $reference) {
        paystack_apply_verified_transaction($transaction);
    }
    http_response_code(200);
    echo json_encode(['status' => true]);
} catch (Throwable $exception) {
    error_log('Edu Library Paystack webhook processing failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['status' => false, 'message' => 'Webhook processing failed.']);
}
