<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT id, full_name, email FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $account = $stmt->fetch();
        if ($account) {
            $recent = db()->prepare(
                'SELECT 1 FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE) LIMIT 1'
            );
            $recent->execute([$account['id']]);
            if (!$recent->fetchColumn()) {
                $token = bin2hex(random_bytes(32));
                $reset = db()->prepare(
                    'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
                );
                $reset->execute([$account['id'], hash('sha256', $token)]);
                try {
                    $link = app_absolute_url('reset_password.php?token=' . rawurlencode($token));
                    $safeName = e($account['full_name']);
                    $safeLink = e($link);
                    $html = '<p>Hello ' . $safeName . ',</p><p>Use the secure link below to choose a new password. It expires in one hour and can only be used once.</p><p style="margin:24px 0"><a href="' . $safeLink . '" style="display:inline-block;padding:13px 22px;border-radius:8px;background-color:#e97150;color:#ffffff;font-weight:bold;text-decoration:none">Reset my password</a></p><p style="color:#6c756f;font-size:13px">If you did not request this, you can safely ignore this message.</p>';
                    send_brevo_email($account['email'], $account['full_name'], 'Reset your Edu Library password', $html, 'Reset your password: ' . $link . ' (expires in one hour).');
                } catch (Throwable $exception) {
                    error_log('Edu Library password reset email failed: ' . $exception->getMessage());
                }
            }
        }
        $message = 'If an account matches that email, a password-reset link will be sent. Check your inbox and spam folder.';
    }
}

$pageTitle = 'Reset password | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container form-page"><section class="form-card">
    <p class="eyebrow">Account recovery</p><h1>Reset your password</h1><p class="muted">We’ll email you a secure, one-time link if the address belongs to an account.</p>
    <?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($message): ?><div class="notice notice-success"><?= e($message) ?></div><?php endif; ?>
    <form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><label>Email address<input type="email" name="email" autocomplete="email" maxlength="190" required></label><button class="button button-primary full-button" type="submit">Send reset link</button></form>
    <p class="form-foot"><a href="login.php">Back to login</a></p>
</section></main>
<?php require __DIR__ . '/includes/footer.php'; ?>
