<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$validToken = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$unsubscribed = false;
if ($validToken && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = db()->prepare('UPDATE users SET marketing_opt_in = 0 WHERE marketing_unsubscribe_token = ?');
    $stmt->execute([$token]);
    $unsubscribed = $stmt->rowCount() > 0;
}
$accountExists = false;
if ($validToken) {
    $stmt = db()->prepare('SELECT 1 FROM users WHERE marketing_unsubscribe_token = ?');
    $stmt->execute([$token]);
    $accountExists = (bool) $stmt->fetchColumn();
}
$pageTitle = 'Email preferences | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container form-page"><section class="form-card">
    <p class="eyebrow">Email preferences</p>
    <?php if ($unsubscribed): ?><h1>You’re unsubscribed.</h1><p class="muted">You will no longer receive daily Edu Library promotional emails. You can update your preference again from your account.</p>
    <?php elseif ($accountExists): ?><h1>Stop daily emails?</h1><p class="muted">Confirm if you no longer want Edu Library learning tips and special offers.</p><form method="post" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="token" value="<?= e($token) ?>"><button class="button button-primary full-button" type="submit">Unsubscribe from daily emails</button></form>
    <?php else: ?><h1>Link not found.</h1><p class="muted">This unsubscribe link is invalid.</p><?php endif; ?>
    <p class="form-foot"><a href="index.php">Back to Edu Library</a></p>
</section></main>
<?php require __DIR__ . '/includes/footer.php'; ?>
