<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$staff = require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $loanId = filter_input(INPUT_POST, 'loan_id', FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');
    if (!$loanId || !in_array($action, ['approve', 'reject', 'return'], true)) {
        set_flash('error', 'Invalid loan action.');
        redirect('index.php');
    }

    $pdo = db();
    if ($action === 'approve') {
        try {
            $pdo->beginTransaction();
            $loanQuery = $pdo->prepare("SELECT id, book_id, status FROM loans WHERE id = ? FOR UPDATE");
            $loanQuery->execute([$loanId]);
            $loan = $loanQuery->fetch();
            if (!$loan || $loan['status'] !== 'pending') {
                throw new RuntimeException('This request has already been handled.');
            }
            $bookQuery = $pdo->prepare('SELECT total_copies FROM books WHERE id = ? FOR UPDATE');
            $bookQuery->execute([$loan['book_id']]);
            $book = $bookQuery->fetch();
            $countQuery = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE book_id = ? AND status = 'borrowed'");
            $countQuery->execute([$loan['book_id']]);
            if (!$book || (int) $countQuery->fetchColumn() >= (int) $book['total_copies']) {
                throw new RuntimeException('No copies of this book are currently available.');
            }
            $update = $pdo->prepare("UPDATE loans SET status = 'borrowed', due_at = DATE_ADD(CURRENT_DATE, INTERVAL 14 DAY) WHERE id = ?");
            $update->execute([$loanId]);
            record_staff_activity((int) $staff['id'], 'loan.approved', 'Approved loan #' . $loanId);
            $pdo->commit();
            set_flash('success', 'Request approved. The book is now checked out for 14 days.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof RuntimeException) {
                set_flash('error', $exception->getMessage());
            } else {
                throw $exception;
            }
        }
    } else {
        $status = $action === 'reject' ? 'rejected' : 'returned';
        $whereStatus = $action === 'reject' ? 'pending' : 'borrowed';
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare("UPDATE loans SET status = ?, returned_at = CASE WHEN ? = 'returned' THEN NOW() ELSE returned_at END WHERE id = ? AND status = ?");
            $update->execute([$status, $status, $loanId, $whereStatus]);
            if ($update->rowCount()) {
                record_staff_activity(
                    (int) $staff['id'],
                    $action === 'reject' ? 'loan.rejected' : 'loan.returned',
                    ucfirst($action === 'reject' ? 'Rejected' : 'Returned') . ' loan #' . $loanId
                );
            }
            $pdo->commit();
            set_flash($update->rowCount() ? 'success' : 'error', $update->rowCount() ? 'Loan record updated.' : 'That loan could not be updated.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
    redirect('index.php');
}

$stats = [
    'books' => (int) db()->query('SELECT COUNT(*) FROM books')->fetchColumn(),
    'members' => (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn(),
    'pending' => (int) db()->query("SELECT COUNT(*) FROM loans WHERE status = 'pending'")->fetchColumn(),
    'borrowed' => (int) db()->query("SELECT COUNT(*) FROM loans WHERE status = 'borrowed'")->fetchColumn(),
    'overdue' => (int) db()->query("SELECT COUNT(*) FROM loans WHERE status = 'borrowed' AND due_at < CURRENT_DATE")->fetchColumn(),
];
$stmt = db()->query(
    "SELECT l.id, l.requested_at, l.due_at, l.status,
            CASE WHEN l.status = 'borrowed' AND l.due_at < CURRENT_DATE THEN 1 ELSE 0 END AS is_overdue,
            u.full_name, u.username, b.title
     FROM loans l JOIN users u ON u.id = l.user_id JOIN books b ON b.id = l.book_id
     WHERE l.status IN ('pending', 'borrowed') ORDER BY l.requested_at ASC"
);
$loans = $stmt->fetchAll();
$pageTitle = 'Staff dashboard | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
<div class="page-heading"><div><p class="eyebrow">Library operations</p><h1>Staff dashboard</h1><p class="muted">Review requests and keep the collection up to date.</p></div><div class="button-row"><?php if ($staff['role'] === 'administrator'): ?><a class="button button-light" href="users.php">Staff accounts</a><a class="button button-light" href="payments.php">Payments</a><a class="button button-light" href="reports.php">Reports</a><a class="button button-light" href="welcome_guides.php">Welcome guides</a><?php endif; ?><a class="button button-light" href="support.php">Support inbox</a><a class="button button-primary" href="books.php">Manage books <span>→</span></a></div></div>
<div class="stats-grid"><?php foreach (['books' => 'Books in catalog', 'members' => 'Student members', 'pending' => 'Pending requests', 'borrowed' => 'Books checked out', 'overdue' => 'Overdue loans'] as $key => $label): ?><div class="stat-card"><strong><?= $stats[$key] ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?></div>
    <section class="panel">
        <div class="panel-heading"><div><h2>Requests and active loans</h2><p class="muted">Approving a request checks the book out for 14 days.</p></div></div>
        <?php if (!$loans): ?><div class="empty-state"><h3>All caught up.</h3><p>There are no pending requests or active loans.</p></div><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>Member</th><th>Book</th><th>Requested</th><th>Due</th><th>Status</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($loans as $loan): $loanStatus = (int) $loan['is_overdue'] === 1 ? 'overdue' : $loan['status']; ?><tr><td><strong><?= e($loan['full_name']) ?></strong><small>@<?= e($loan['username']) ?></small></td><td><?= e($loan['title']) ?></td><td><?= e(date('M j, Y', strtotime($loan['requested_at']))) ?></td><td><?= $loan['due_at'] ? e(date('M j, Y', strtotime($loan['due_at']))) : '—' ?></td><td><span class="status status-<?= e($loanStatus) ?>"><?= e(ucfirst($loanStatus)) ?></span></td><td><div class="table-actions">
            <?php if ($loan['status'] === 'pending'): ?>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>"><button class="small-action approve" name="action" value="approve">Approve</button></form>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>"><button class="small-action reject" name="action" value="reject">Reject</button></form>
            <?php else: ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>"><button class="small-action approve" name="action" value="return">Mark returned</button></form><?php endif; ?>
        </div></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
