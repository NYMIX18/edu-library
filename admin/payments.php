<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/integrations.php';
$admin = require_administrator();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'grant-grace') {
        $studentId = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $returnSearch = trim((string) ($_POST['return_q'] ?? ''));
        $returnUrl = 'payments.php#student-access';
        if ($returnSearch !== '' && strlen($returnSearch) <= 100) {
            $returnUrl = 'payments.php?' . http_build_query(['q' => $returnSearch]) . '#student-access';
        }
        if (!$studentId || $studentId < 1 || $reason === '' || strlen($reason) > 500) {
            set_flash('error', 'Choose a student and enter a reason of up to 500 characters.');
            redirect($returnUrl);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $studentQuery = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'student' FOR UPDATE");
            $studentQuery->execute([$studentId]);
            if (!$studentQuery->fetch()) {
                throw new DomainException('That student account could not be found.');
            }

            $subscriptionQuery = $pdo->prepare(
                "SELECT status, provider, amount_kes, starts_at, ends_at,
                        CASE WHEN status = 'active' AND ends_at > NOW() THEN 1 ELSE 0 END AS is_currently_active
                 FROM subscriptions WHERE user_id = ? FOR UPDATE"
            );
            $subscriptionQuery->execute([$studentId]);
            $subscription = $subscriptionQuery->fetch();
            $previousEndsAt = $subscription && $subscription['ends_at'] ? $subscription['ends_at'] : null;
            $isCurrentlyActive = $subscription && (int) $subscription['is_currently_active'] === 1;

            if ($isCurrentlyActive) {
                $extend = $pdo->prepare(
                    "UPDATE subscriptions SET ends_at = DATE_ADD(ends_at, INTERVAL 3 DAY)
                     WHERE user_id = ? AND status = 'active' AND ends_at > NOW()"
                );
                $extend->execute([$studentId]);
                if ($extend->rowCount() !== 1) {
                    throw new DomainException('The student access changed before the grant could be applied. Refresh and try again.');
                }
            } else {
                $grant = $pdo->prepare(
                    "INSERT INTO subscriptions (user_id, status, provider, amount_kes, starts_at, ends_at)
                     VALUES (?, 'active', 'admin_grace', 0, NOW(), DATE_ADD(NOW(), INTERVAL 3 DAY))
                     ON DUPLICATE KEY UPDATE status = 'active', provider = 'admin_grace', amount_kes = 0,
                         starts_at = NOW(), ends_at = DATE_ADD(NOW(), INTERVAL 3 DAY)"
                );
                $grant->execute([$studentId]);
            }

            $newEndQuery = $pdo->prepare('SELECT ends_at FROM subscriptions WHERE user_id = ?');
            $newEndQuery->execute([$studentId]);
            $newEndsAt = $newEndQuery->fetchColumn();
            if (!is_string($newEndsAt)) {
                throw new RuntimeException('The new subscription end date could not be loaded.');
            }

            $grantHistory = $pdo->prepare(
                'INSERT INTO subscription_grants (student_id, granted_by, grace_days, reason, previous_ends_at, new_ends_at)
                 VALUES (?, ?, 3, ?, ?, ?)'
            );
            $grantHistory->execute([$studentId, $admin['id'], $reason, $previousEndsAt, $newEndsAt]);
            record_staff_activity(
                (int) $admin['id'],
                'subscription.grace_granted',
                'Granted 3 complimentary days to student #' . $studentId . '; access through ' . $newEndsAt
            );
            $pdo->commit();
            set_flash('success', 'Three complimentary days of revision access were granted through ' . date('M j, Y', strtotime($newEndsAt)) . '. No Paystack payment was created.');
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        redirect($returnUrl);
    }

    if (!in_array($action, ['verify', 'save-review'], true)) {
        set_flash('error', 'Invalid payment action.');
        redirect('payments.php');
    }
    $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
    if (!$paymentId || $paymentId < 1) {
        set_flash('error', 'Choose a valid payment.');
        redirect('payments.php');
    }

    $pdo = db();
    $paymentQuery = $pdo->prepare('SELECT id, reference, status FROM paystack_transactions WHERE id = ?');
    $paymentQuery->execute([$paymentId]);
    $payment = $paymentQuery->fetch();
    if (!$payment) {
        set_flash('error', 'That payment could not be found.');
        redirect('payments.php');
    }

    if ($action === 'save-review') {
        $reviewStatus = (string) ($_POST['review_status'] ?? '');
        $note = trim((string) ($_POST['note'] ?? ''));
        if (!in_array($reviewStatus, ['open', 'reviewed'], true) || $note === '' || strlen($note) > 5000) {
            set_flash('error', 'Choose a review status and enter a note of up to 5,000 characters.');
            redirect('payments.php');
        }

        $pdo->beginTransaction();
        try {
            $review = $pdo->prepare(
                'INSERT INTO payment_reviews (transaction_id, status, note, reviewed_by, reviewed_at)
                 VALUES (?, ?, ?, ?, CASE WHEN ? = "reviewed" THEN NOW() ELSE NULL END)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), note = VALUES(note),
                     reviewed_by = VALUES(reviewed_by), reviewed_at = VALUES(reviewed_at)'
            );
            $review->execute([$paymentId, $reviewStatus, $note, $admin['id'], $reviewStatus]);
            record_staff_activity((int) $admin['id'], 'payment.reviewed', 'Updated review for payment #' . $paymentId . ' to ' . $reviewStatus);
            $pdo->commit();
            set_flash('success', $reviewStatus === 'reviewed' ? 'Payment review marked as reviewed.' : 'Payment review saved as open.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        redirect('payments.php');
    }

    if ($action !== 'verify') {
        set_flash('error', 'Invalid payment action.');
        redirect('payments.php');
    }
    if ($payment['status'] === 'success') {
        set_flash('info', 'This payment is already recorded as confirmed.');
        redirect('payments.php');
    }

    try {
        $response = paystack_api_request('GET', 'transaction/verify/' . rawurlencode($payment['reference']));
        $transaction = $response['data'] ?? null;
        if (!is_array($transaction) || ($transaction['reference'] ?? '') !== $payment['reference']) {
            throw new RuntimeException('Paystack verification did not match the stored payment reference.');
        }
        $applied = paystack_apply_verified_transaction($transaction);
        $statusQuery = $pdo->prepare('SELECT status FROM paystack_transactions WHERE id = ?');
        $statusQuery->execute([$paymentId]);
        $currentStatus = $statusQuery->fetchColumn();
    } catch (Throwable $exception) {
        error_log('Edu Library admin Paystack verification failed for payment ' . $paymentId . ': ' . $exception->getMessage());
        set_flash('error', 'Paystack could not verify this transaction right now. Check the Paystack configuration and PHP error log, then retry.');
        redirect('payments.php');
    }

    record_staff_activity((int) $admin['id'], 'payment.verified', 'Checked payment #' . $paymentId . ' with Paystack; status is ' . $currentStatus);
    if ($currentStatus === 'success') {
        set_flash('success', 'Paystack confirmed the transaction and the subscription access was updated.');
    } elseif (($transaction['status'] ?? '') === 'success' && !$applied) {
        set_flash('error', 'Paystack reported a successful charge, but its details did not match this payment. The payment was not accepted; review the transaction and contact the member.');
    } elseif ($currentStatus === 'failed') {
        set_flash('error', 'Paystack reports that this transaction failed.');
    } else {
        set_flash('info', 'Paystack has not confirmed this payment yet. Its recorded status was not changed manually.');
    }
    redirect('payments.php');
}

$statusFilter = (string) ($_GET['status'] ?? 'all');
$where = '';
$params = [];
if (in_array($statusFilter, ['pending', 'success', 'failed'], true)) {
    $where = 'WHERE p.status = ?';
    $params[] = $statusFilter;
} else {
    $statusFilter = 'all';
}
$paymentsQuery = db()->prepare(
    'SELECT p.id, p.reference, p.amount_kes, p.status, p.gateway_response, p.created_at, p.completed_at,
            u.full_name, u.email, r.status AS review_status, r.note, r.reviewed_at,
            reviewer.full_name AS reviewer_name
     FROM paystack_transactions p
     JOIN users u ON u.id = p.user_id
     LEFT JOIN payment_reviews r ON r.transaction_id = p.id
     LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by
     ' . $where . '
     ORDER BY p.created_at DESC LIMIT 100'
);
$paymentsQuery->execute($params);
$payments = $paymentsQuery->fetchAll();
$counts = db()->query(
    "SELECT COUNT(*) AS total,
            SUM(status = 'pending') AS pending,
            SUM(status = 'success') AS successful,
            SUM(status = 'failed') AS failed
     FROM paystack_transactions"
)->fetch();

$studentSearch = trim((string) ($_GET['q'] ?? ''));
$studentPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$studentPage = $studentPage === false || $studentPage === null || $studentPage < 1 ? 1 : (int) $studentPage;
$studentLimit = 50;
$studentWhere = '';
$studentParams = [];
if ($studentSearch !== '') {
    $studentWhere = ' AND (u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
    $term = '%' . $studentSearch . '%';
    $studentParams = [$term, $term, $term];
}
$studentCountQuery = db()->prepare("SELECT COUNT(*) FROM users u WHERE u.role = 'student'" . $studentWhere);
$studentCountQuery->execute($studentParams);
$studentCount = (int) $studentCountQuery->fetchColumn();
$studentPages = max(1, (int) ceil($studentCount / $studentLimit));
$studentPage = min($studentPage, $studentPages);
$studentOffset = ($studentPage - 1) * $studentLimit;
$studentsQuery = db()->prepare(
    "SELECT u.id, u.full_name, u.username, u.email, s.status AS subscription_status,
            s.provider, s.ends_at,
            CASE
                WHEN s.user_id IS NULL THEN 'none'
                WHEN s.status = 'active' AND s.ends_at > NOW() THEN 'active'
                WHEN s.ends_at IS NOT NULL AND s.ends_at <= NOW() THEN 'expired'
                ELSE s.status
            END AS access_status
     FROM users u
     LEFT JOIN subscriptions s ON s.user_id = u.id
     WHERE u.role = 'student'" . $studentWhere . '
     ORDER BY u.full_name, u.id
     LIMIT ' . $studentLimit . ' OFFSET ' . $studentOffset
);
$studentsQuery->execute($studentParams);
$students = $studentsQuery->fetchAll();
$recentGrants = db()->query(
    'SELECT g.grace_days, g.reason, g.previous_ends_at, g.new_ends_at, g.created_at,
            student.full_name AS student_name, student.username AS student_username,
            admin.full_name AS admin_name
     FROM subscription_grants g
     JOIN users student ON student.id = g.student_id
     LEFT JOIN users admin ON admin.id = g.granted_by
     ORDER BY g.created_at DESC
     LIMIT 25'
)->fetchAll();
$pageTitle = 'Payment reviews | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Administrator tools</p><h1>Payment reviews</h1><p class="muted">Review subscription transactions and reconcile their status with Paystack.</p></div><a class="button button-light" href="index.php">← Staff dashboard</a></div>
    <div class="notice notice-info">Payment status is confirmed only by Paystack verification or a valid webhook. This area does not issue refunds or let staff override gateway status. Review notes are internal.</div>
    <div class="stats-grid">
        <div class="stat-card"><strong><?= (int) $counts['total'] ?></strong><span>Transactions</span></div>
        <div class="stat-card"><strong><?= (int) $counts['pending'] ?></strong><span>Pending confirmation</span></div>
        <div class="stat-card"><strong><?= (int) $counts['successful'] ?></strong><span>Confirmed by Paystack</span></div>
        <div class="stat-card"><strong><?= (int) $counts['failed'] ?></strong><span>Failed</span></div>
    </div>
    <section class="panel" id="student-access">
        <div class="panel-heading"><div><h2>Student access and grace grants</h2><p class="muted">Grant three complimentary days of Gemini revision access; active access is extended, otherwise access starts now. This does not create a payment.</p></div></div>
        <form class="search-form student-search-form" method="get"><label class="sr-only" for="student-search">Search students</label><input id="student-search" name="q" value="<?= e($studentSearch) ?>" maxlength="100" placeholder="Search students by name, username, or email"><button class="button button-primary" type="submit">Search</button><?php if ($studentSearch !== ''): ?><a class="clear-search" href="payments.php#student-access">Clear</a><?php endif; ?></form>
        <?php if (!$students): ?><div class="empty-state"><h3>No students found.</h3></div><?php else: ?>
            <div class="table-wrap"><table class="student-access-table"><thead><tr><th>Student</th><th>Current access</th><th>Source</th><th>Grant access</th></tr></thead><tbody>
                <?php foreach ($students as $student): ?><tr>
                    <td><strong><?= e($student['full_name']) ?></strong><small>@<?= e($student['username']) ?> · <?= e($student['email']) ?></small></td>
                    <td><span class="status status-<?= e($student['access_status']) ?>"><?= e(ucfirst($student['access_status'])) ?></span><?php if ($student['ends_at']): ?><small>Until <?= e(date('M j, Y', strtotime($student['ends_at']))) ?></small><?php endif; ?></td>
                    <td><?= $student['provider'] === 'admin_grace' ? 'Complimentary' : e($student['provider'] ? ucfirst($student['provider']) : '—') ?></td>
                    <td><form method="post" class="grace-grant-form" onsubmit="return confirm('Grant three complimentary days of revision access to this student?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="grant-grace"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><input type="hidden" name="return_q" value="<?= e($studentSearch) ?>"><label class="sr-only" for="grace-reason-<?= (int) $student['id'] ?>">Reason for complimentary access</label><input id="grace-reason-<?= (int) $student['id'] ?>" type="text" name="reason" maxlength="500" placeholder="Reason (required)" required><button class="small-action approve" type="submit">Give 3 days</button></form></td>
                </tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if ($studentPages > 1): ?><nav class="pagination-links" aria-label="Student pages"><?php if ($studentPage > 1): ?><a href="?<?= e(http_build_query(['q' => $studentSearch, 'page' => $studentPage - 1])) ?>#student-access">← Previous</a><?php endif; ?><span>Page <?= $studentPage ?> of <?= $studentPages ?></span><?php if ($studentPage < $studentPages): ?><a href="?<?= e(http_build_query(['q' => $studentSearch, 'page' => $studentPage + 1])) ?>#student-access">Next →</a><?php endif; ?></nav><?php endif; ?>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-heading"><div><h2>Recent complimentary grants</h2><p class="muted">The latest 25 grants, with the admin, reason, and dates for accountability.</p></div></div>
        <?php if (!$recentGrants): ?><div class="empty-state"><h3>No grace grants recorded yet.</h3></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Student</th><th>Granted by</th><th>Reason</th><th>Previous end</th><th>New end</th><th>Granted</th></tr></thead><tbody>
            <?php foreach ($recentGrants as $grant): ?><tr><td><strong><?= e($grant['student_name']) ?></strong><small>@<?= e($grant['student_username']) ?></small></td><td><?= e($grant['admin_name'] ?: 'Former administrator') ?></td><td><?= e($grant['reason']) ?></td><td><?= $grant['previous_ends_at'] ? e(date('M j, Y', strtotime($grant['previous_ends_at']))) : 'No active access' ?></td><td><?= e(date('M j, Y', strtotime($grant['new_ends_at']))) ?></td><td><?= e(date('M j, Y H:i', strtotime($grant['created_at']))) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <nav class="filter-links" aria-label="Filter payments"><?php foreach (['all' => 'All', 'pending' => 'Pending', 'success' => 'Successful', 'failed' => 'Failed'] as $value => $label): ?><a class="<?= $statusFilter === $value ? 'selected' : '' ?>" href="?status=<?= e($value) ?>"><?= e($label) ?></a><?php endforeach; ?></nav>
    <?php if (!$payments): ?><section class="panel empty-state"><h3>No matching payments.</h3><p>Paystack transactions will appear here after a member starts checkout.</p></section>
    <?php else: ?><div class="payment-review-list"><?php foreach ($payments as $payment): ?>
        <article class="panel payment-review-card">
            <div class="ticket-heading"><div><h2>Payment #<?= (int) $payment['id'] ?> · KES <?= number_format((int) $payment['amount_kes']) ?></h2><small><?= e($payment['full_name']) ?> · <a href="mailto:<?= e($payment['email']) ?>"><?= e($payment['email']) ?></a></small></div><span class="status status-<?= e($payment['status']) ?>"><?= e(ucfirst($payment['status'])) ?></span></div>
            <dl class="payment-details"><div><dt>Reference</dt><dd><?= e($payment['reference']) ?></dd></div><div><dt>Started</dt><dd><?= e(date('M j, Y H:i', strtotime($payment['created_at']))) ?></dd></div><div><dt>Completed</dt><dd><?= $payment['completed_at'] ? e(date('M j, Y H:i', strtotime($payment['completed_at']))) : '—' ?></dd></div><div><dt>Gateway response</dt><dd><?= e($payment['gateway_response'] ?: 'Awaiting Paystack') ?></dd></div><div><dt>Staff review</dt><dd><?= e($payment['review_status'] ? ucfirst($payment['review_status']) : 'Not reviewed') ?><?= $payment['reviewed_at'] ? ' · ' . e(date('M j, Y', strtotime($payment['reviewed_at']))) : '' ?></dd></div></dl>
            <?php if ($payment['reviewer_name']): ?><p class="muted payment-reviewer">Last reviewed by <?= e($payment['reviewer_name']) ?>.</p><?php endif; ?>
            <?php if ($payment['note']): ?><div class="staff-reply"><strong>Internal review note</strong><p><?= nl2br(e($payment['note'])) ?></p></div><?php endif; ?>
            <div class="payment-review-actions">
                <?php if ($payment['status'] !== 'success'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>"><input type="hidden" name="action" value="verify"><button class="button button-light" type="submit">Verify with Paystack</button></form><?php endif; ?>
                <form method="post" class="payment-note-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>"><input type="hidden" name="action" value="save-review"><label>Internal note<textarea name="note" rows="2" maxlength="5000" required><?= e($payment['note'] ?? '') ?></textarea></label><div class="payment-note-actions"><label>Review state<select name="review_status"><option value="open" <?= $payment['review_status'] !== 'reviewed' ? 'selected' : '' ?>>Open</option><option value="reviewed" <?= $payment['review_status'] === 'reviewed' ? 'selected' : '' ?>>Reviewed</option></select></label><button class="button button-primary" type="submit">Save review</button></div></form>
            </div>
        </article>
    <?php endforeach; ?></div><?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
