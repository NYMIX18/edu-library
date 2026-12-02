<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_administrator();

$stats = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM books) AS books,
        (SELECT COUNT(*) FROM users WHERE role = 'student') AS members,
        (SELECT COUNT(*) FROM loans WHERE status = 'pending') AS pending_requests,
        (SELECT COUNT(*) FROM loans WHERE status = 'borrowed') AS active_loans,
        (SELECT COUNT(*) FROM loans WHERE status = 'borrowed' AND due_at < CURRENT_DATE) AS overdue_loans,
        (SELECT COALESCE(SUM(amount_kes), 0) FROM paystack_transactions WHERE status = 'success') AS successful_payment_total,
        (SELECT COUNT(*) FROM paystack_transactions WHERE status = 'success') AS successful_payment_count"
)->fetch();
$popularBooks = db()->query(
    "SELECT b.title, b.author, b.total_copies,
            COUNT(l.id) AS request_count,
            COUNT(CASE WHEN l.status = 'borrowed' THEN 1 END) AS active_loans
     FROM books b
     LEFT JOIN loans l ON l.book_id = b.id
     GROUP BY b.id
     ORDER BY request_count DESC, b.title
     LIMIT 10"
)->fetchAll();
$overdueLoans = db()->query(
    "SELECT l.id, l.due_at, DATEDIFF(CURRENT_DATE, DATE(l.due_at)) AS days_overdue,
            u.full_name, u.username, b.title
     FROM loans l
     JOIN users u ON u.id = l.user_id
     JOIN books b ON b.id = l.book_id
     WHERE l.status = 'borrowed' AND l.due_at < CURRENT_DATE
     ORDER BY l.due_at ASC
     LIMIT 50"
)->fetchAll();
$activity = db()->query(
    'SELECT a.action, a.summary, a.created_at, u.full_name, u.username
     FROM staff_activity a
     LEFT JOIN users u ON u.id = a.actor_id
     ORDER BY a.created_at DESC
     LIMIT 100'
)->fetchAll();
$pageTitle = 'Admin reports | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Administrator tools</p><h1>Library reports</h1><p class="muted">A snapshot of borrowing, inventory, subscription payments, and recent staff actions.</p></div><a class="button button-light" href="index.php">← Staff dashboard</a></div>
    <div class="stats-grid">
        <?php foreach ([
            'books' => 'Titles in catalog',
            'members' => 'Student members',
            'pending_requests' => 'Pending requests',
            'active_loans' => 'Active loans',
            'overdue_loans' => 'Overdue loans',
        ] as $key => $label): ?><div class="stat-card"><strong><?= (int) $stats[$key] ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?>
        <div class="stat-card"><strong>KES <?= number_format((int) $stats['successful_payment_total']) ?></strong><span><?= (int) $stats['successful_payment_count'] ?> confirmed Paystack subscription payments</span></div>
    </div>
    <section class="panel">
        <div class="panel-heading"><div><h2>Most requested books</h2><p class="muted">Counts include all borrowing requests, including rejected and returned records.</p></div></div>
        <?php if (!$popularBooks): ?><div class="empty-state"><h3>No books in the catalog.</h3></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Title</th><th>Requests</th><th>Active loans</th><th>Copies owned</th></tr></thead><tbody>
            <?php foreach ($popularBooks as $book): ?><tr><td><strong><?= e($book['title']) ?></strong><small>by <?= e($book['author']) ?></small></td><td><?= (int) $book['request_count'] ?></td><td><?= (int) $book['active_loans'] ?></td><td><?= (int) $book['total_copies'] ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-heading"><div><h2>Overdue loans</h2><p class="muted">Contact members to coordinate returns; this app does not calculate fines.</p></div></div>
        <?php if (!$overdueLoans): ?><div class="empty-state"><h3>No overdue books right now.</h3></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Member</th><th>Book</th><th>Due date</th><th>Days overdue</th></tr></thead><tbody>
            <?php foreach ($overdueLoans as $loan): ?><tr><td><strong><?= e($loan['full_name']) ?></strong><small>@<?= e($loan['username']) ?></small></td><td><?= e($loan['title']) ?></td><td><?= e(date('M j, Y', strtotime($loan['due_at']))) ?></td><td><span class="status status-overdue"><?= (int) $loan['days_overdue'] ?></span></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-heading"><div><h2>Recent staff activity</h2><p class="muted">Latest 100 logged operations.</p></div></div>
        <?php if (!$activity): ?><div class="empty-state"><h3>No staff actions recorded yet.</h3></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>When</th><th>Staff member</th><th>Action</th><th>Details</th></tr></thead><tbody>
            <?php foreach ($activity as $item): ?><tr><td><?= e(date('M j, Y H:i', strtotime($item['created_at']))) ?></td><td><strong><?= e($item['full_name'] ?: 'Former staff account') ?></strong><?php if ($item['username']): ?><small>@<?= e($item['username']) ?></small><?php endif; ?></td><td><?= e(str_replace('.', ' · ', $item['action'])) ?></td><td><?= e($item['summary']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
