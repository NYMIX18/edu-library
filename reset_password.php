<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$tokenHash = hash('sha256', $token);
$lookup = db()->prepare(
    'SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1'
);
$lookup->execute([$tokenHash]);
$reset = preg_match('/^[a-f0-9]{64}$/', $token) ? $lookup->fetch() : false;
$error = '';
$success = false;

if (!$reset) {
    $error = 'This reset link is invalid or has expired. Request a new one.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');
    if (strlen($password) < 10 || strlen($password) > 72) {
        $error = 'Password must be between 10 and 72 characters.';
    } elseif ($password !== $confirmation) {
        $error = 'The passwords do not match.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id, user_id FROM password_resets WHERE id = ? AND used_at IS NULL AND expires_at > NOW() FOR UPDATE');
        $lock->execute([$reset['id']]);
        $lockedReset = $lock->fetch();
        if (!$lockedReset) {
            $pdo->rollBack();
            $error = 'This reset link has already been used or has expired.';
        } else {
            $updateUser = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $updateUser->execute([password_hash($password, PASSWORD_DEFAULT), $lockedReset['user_id']]);
            $updateReset = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
            $updateReset->execute([$lockedReset['user_id']]);
            $pdo->commit();
            $success = true;
        }
    }
}

$pageTitle = 'Choose a new password | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container form-page"><section class="form-card">
    <p class="eyebrow">Account recovery</p><h1>Choose a new password</h1>
    <?php if ($success): ?><div class="notice notice-success">Password updated. <a href="login.php"><strong>Log in</strong></a></div>
    <?php else: ?>
        <?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($reset): ?><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="token" value="<?= e($token) ?>"><label>New password <small>At least 10 characters</small><input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required></label><label>Confirm new password<input type="password" name="password_confirmation" minlength="10" maxlength="72" autocomplete="new-password" required></label><button class="button button-primary full-button" type="submit">Update password</button></form><?php else: ?><p class="form-foot"><a href="forgot_password.php">Request another reset link</a></p><?php endif; ?>
    <?php endif; ?>
</section></main>
<?php require __DIR__ . '/includes/footer.php'; ?>
