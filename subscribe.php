<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';
$user = require_login();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $amount = (int) app_setting('SUBSCRIPTION_PRICE_KES', '3000');
    if ($amount < 3) {
        $error = 'The Paystack test amount must be at least KES 3.';
    } else {
        $pendingCheck = db()->prepare(
            "SELECT 1 FROM paystack_transactions
             WHERE user_id = ? AND status = 'pending' AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)
             LIMIT 1"
        );
        $pendingCheck->execute([$user['id']]);
        if ($pendingCheck->fetchColumn()) {
            $error = 'A Paystack test checkout is already pending. Complete it or wait two minutes before retrying.';
        } else {
            $userQuery = db()->prepare('SELECT email FROM users WHERE id = ?');
            $userQuery->execute([$user['id']]);
            $email = $userQuery->fetchColumn();
            if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'A valid email address is required for Paystack checkout.';
            } else {
                $reference = 'edulib-' . $user['id'] . '-' . bin2hex(random_bytes(12));
                $paymentId = null;
                try {
                    $insert = db()->prepare(
                        "INSERT INTO paystack_transactions (user_id, reference, amount_kes)
                         VALUES (?, ?, ?)"
                    );
                    $insert->execute([$user['id'], $reference, $amount]);
                    $paymentId = (int) db()->lastInsertId();

                    $response = paystack_api_request('POST', 'transaction/initialize', [
                        'email' => $email,
                        'amount' => (string) ($amount * 100),
                        'currency' => 'KES',
                        'reference' => $reference,
                        'callback_url' => app_absolute_url('paystack_callback.php'),
                        'metadata' => json_encode(
                            ['user_id' => (int) $user['id'], 'payment_reference' => $reference],
                            JSON_THROW_ON_ERROR
                        ),
                    ]);
                    $checkout = $response['data'] ?? [];
                    $authorizationUrl = $checkout['authorization_url'] ?? '';
                    $url = is_string($authorizationUrl) ? parse_url($authorizationUrl) : false;
                    if (
                        !is_array($url)
                        || ($url['scheme'] ?? '') !== 'https'
                        || ($url['host'] ?? '') !== 'checkout.paystack.com'
                        || ($checkout['reference'] ?? '') !== $reference
                    ) {
                        throw new RuntimeException('Paystack returned an invalid checkout response.');
                    }

                    $pending = db()->prepare(
                        "INSERT INTO subscriptions (user_id, status, provider, amount_kes)
                         VALUES (?, 'pending', 'paystack', ?)
                         ON DUPLICATE KEY UPDATE
                            status = IF(status = 'active' AND ends_at > NOW(), status, 'pending'),
                            provider = 'paystack', amount_kes = VALUES(amount_kes)"
                    );
                    $pending->execute([$user['id'], $amount]);
                    redirect($authorizationUrl);
                } catch (Throwable $exception) {
                    if ($paymentId !== null) {
                        $failed = db()->prepare(
                            "UPDATE paystack_transactions
                             SET status = 'failed', gateway_response = ?, completed_at = NOW()
                             WHERE id = ? AND status = 'pending'"
                        );
                        $failed->execute([substr($exception->getMessage(), 0, 255), $paymentId]);
                    }
                    error_log('Edu Library Paystack checkout initialization failed: ' . $exception->getMessage());
                    $error = 'Could not start the Paystack test checkout. Check the Paystack test key and public HTTPS site URL, then try again.';
                }
            }
        }
    }
}

$pageTitle = 'Subscribe | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container form-page"><section class="form-card">
    <p class="eyebrow">Student premium · Paystack test mode</p><h1>Unlock AI revision.</h1>
    <p class="muted">Try past-paper analysis and revision planning with Paystack’s secure hosted checkout. This is a test flow only: no real payment is collected.</p>
    <div class="demo-price"><strong>KES <?= (int) app_setting('SUBSCRIPTION_PRICE_KES', '3000') ?></strong><span>test amount · 30 days of test access</span></div>
    <?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="button button-primary full-button" type="submit">Continue to Paystack test checkout <span>→</span></button></form>
    <p class="form-foot">Your Gemini access activates only after the server verifies a successful Paystack transaction. Final subscription pricing is not configured yet.</p>
</section></main>
<?php require __DIR__ . '/includes/footer.php'; ?>
