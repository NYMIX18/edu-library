<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'marketing-preference') {
    verify_csrf();
    $optIn = ($_POST['marketing_opt_in'] ?? '') === 'yes';
    $unsubscribeToken = bin2hex(random_bytes(32));
    $stmt = db()->prepare(
        'UPDATE users SET marketing_opt_in = ?, marketing_unsubscribe_token = COALESCE(marketing_unsubscribe_token, ?) WHERE id = ?'
    );
    $stmt->execute([$optIn ? 1 : 0, $unsubscribeToken, $user['id']]);
    set_flash('success', $optIn ? 'Daily learning emails are now enabled.' : 'You are unsubscribed from promotional emails.');
    redirect('dashboard.php');
}

$preference = db()->prepare('SELECT marketing_opt_in FROM users WHERE id = ?');
$preference->execute([$user['id']]);
$marketingOptIn = (bool) $preference->fetchColumn();

$stmt = db()->prepare(
    'SELECT l.id, l.status, l.requested_at, l.due_at,
            CASE WHEN l.status = "borrowed" AND l.due_at < CURRENT_DATE THEN 1 ELSE 0 END AS is_overdue,
            b.title, b.author
     FROM loans l JOIN books b ON b.id = l.book_id
     WHERE l.user_id = ? ORDER BY l.requested_at DESC'
);
$stmt->execute([$user['id']]);
$loans = $stmt->fetchAll();

$pageTitle = 'My account | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Your learning space</p><h1>Welcome, <?= e($user['full_name']) ?>.</h1><p class="muted">Manage your library requests and borrowed books here.</p></div><a class="button button-primary" href="catalog.php">Browse catalog <span>→</span></a></div>
    <?php
    $subscriptionQuery = db()->prepare('SELECT status, ends_at FROM subscriptions WHERE user_id = ?');
    $subscriptionQuery->execute([$user['id']]);
    $subscription = $subscriptionQuery->fetch();
    $isSubscribed = $subscription && $subscription['status'] === 'active' && $subscription['ends_at'] && strtotime($subscription['ends_at']) > time();
    $paymentQuery = db()->prepare('SELECT status, amount_kes, reference, created_at FROM paystack_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $paymentQuery->execute([$user['id']]);
    $latestPayment = $paymentQuery->fetch();
    ?>
    <section class="subscription-card <?= $isSubscribed ? 'subscription-active' : '' ?>">
        <div><p class="eyebrow"><?= $isSubscribed ? 'Premium member' : 'Unlock your study assistant' ?></p><h2><?= $isSubscribed ? 'Your revision tools are ready.' : 'Go further with Gemini AI.' ?></h2><p><?= $isSubscribed ? 'Your subscription is active until ' . e(date('M j, Y', strtotime($subscription['ends_at']))) . '.' : 'Subscribe to analyze past papers, get worked explanations, and create revision plans.' ?></p></div>
        <?php if ($isSubscribed): ?><a class="button button-light" href="revision.php">Open AI revision →</a><?php else: ?><a class="button button-primary" href="subscribe.php">Subscribe with Paystack · KES <?= (int) app_setting('SUBSCRIPTION_PRICE_KES', '3000') ?> / 30 days</a><?php endif; ?>
    </section>
    <?php if ($latestPayment && $latestPayment['status'] === 'pending'): ?><div class="notice notice-info">Paystack test payment KES <?= (int) $latestPayment['amount_kes'] ?> is waiting for confirmation.</div><?php elseif ($latestPayment && $latestPayment['status'] === 'failed'): ?><div class="notice notice-error">The last Paystack test payment did not complete. You can try checkout again.</div><?php elseif ($latestPayment && $latestPayment['status'] === 'success'): ?><p class="payment-note">Last Paystack test payment: <?= (int) $latestPayment['amount_kes'] ?> KES · reference <?= e($latestPayment['reference']) ?> · <?= e(date('M j, Y', strtotime($latestPayment['created_at']))) ?></p><?php endif; ?>
    <section class="panel preference-panel"><div><h2>Daily library emails</h2><p class="muted">AI-crafted study tips, book picks, and a little library humor. Includes unsubscribe controls.</p></div><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="marketing-preference"><input type="hidden" name="marketing_opt_in" value="<?= $marketingOptIn ? 'no' : 'yes' ?>"><button class="small-action <?= $marketingOptIn ? 'reject' : 'approve' ?>" type="submit"><?= $marketingOptIn ? 'Unsubscribe' : 'Opt in to daily emails' ?></button></form></section>
    <section class="panel">
        <div class="panel-heading"><div><h2>Your borrowing activity</h2><p class="muted">Requests, current loans, and returned books.</p></div></div>
        <?php if (!$loans): ?>
            <div class="empty-state"><span>▤</span><h3>Your reading list starts here.</h3><p>Browse the catalog and request a book you’d like to read.</p><a href="catalog.php">Explore books →</a></div>
        <?php else: ?>
            <div class="table-wrap"><table><thead><tr><th>Book</th><th>Requested</th><th>Due date</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($loans as $loan): $loanStatus = (int) $loan['is_overdue'] === 1 ? 'overdue' : $loan['status']; ?><tr><td><strong><?= e($loan['title']) ?></strong><small>by <?= e($loan['author']) ?></small></td><td><?= e(date('M j, Y', strtotime($loan['requested_at']))) ?></td><td><?= $loan['due_at'] ? e(date('M j, Y', strtotime($loan['due_at']))) : '—' ?></td><td><span class="status status-<?= e($loanStatus) ?>"><?= e(ucfirst($loanStatus)) ?></span></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
