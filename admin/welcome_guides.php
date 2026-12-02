<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/integrations.php';
$admin = require_administrator();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') !== 'send-guide') {
        set_flash('error', 'Invalid welcome guide action.');
        redirect('welcome_guides.php');
    }
    $studentId = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
    $search = trim((string) ($_POST['return_q'] ?? ''));
    $filter = (string) ($_POST['return_status'] ?? 'all');
    if (!in_array($filter, ['all', 'not_sent', 'sent', 'failed'], true)) {
        $filter = 'all';
    }
    $returnUrl = 'welcome_guides.php?' . http_build_query(['q' => $search, 'status' => $filter]) . '#students';
    if (!$studentId || $studentId < 1) {
        set_flash('error', 'Choose a valid student account.');
        redirect($returnUrl);
    }

    try {
        $sent = send_welcome_guide($studentId, true);
    } catch (DomainException $exception) {
        set_flash('error', $exception->getMessage());
        redirect($returnUrl);
    }
    $deliveryQuery = db()->prepare('SELECT status FROM welcome_guide_deliveries WHERE user_id = ?');
    $deliveryQuery->execute([$studentId]);
    $deliveryStatus = $deliveryQuery->fetchColumn();
    if ($sent) {
        record_staff_activity((int) $admin['id'], 'welcome_guide.sent', 'Sent welcome guide to student #' . $studentId);
        set_flash('success', 'The welcome guide was sent to the student.');
    } elseif ($deliveryStatus === 'sending') {
        set_flash('info', 'A welcome guide is already being sent to that student. Refresh shortly to check its status.');
    } else {
        record_staff_activity((int) $admin['id'], 'welcome_guide.failed', 'Welcome guide delivery failed for student #' . $studentId);
        set_flash('error', 'The welcome guide could not be delivered. Check Brevo configuration and the PHP error log, then retry.');
    }
    redirect($returnUrl);
}

$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'not_sent', 'sent', 'failed'], true)) {
    $statusFilter = 'all';
}
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $page === false || $page === null || $page < 1 ? 1 : (int) $page;
$where = "u.role = 'student'";
$params = [];
if ($search !== '') {
    $where .= ' AND (u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
    $term = '%' . $search . '%';
    $params = [$term, $term, $term];
}
if ($statusFilter === 'not_sent') {
    $where .= " AND (d.user_id IS NULL OR d.status IN ('pending', 'sending', 'failed'))";
} elseif (in_array($statusFilter, ['sent', 'failed'], true)) {
    $where .= ' AND d.status = ?';
    $params[] = $statusFilter;
}
$countQuery = db()->prepare(
    'SELECT COUNT(*) FROM users u LEFT JOIN welcome_guide_deliveries d ON d.user_id = u.id WHERE ' . $where
);
$countQuery->execute($params);
$studentCount = (int) $countQuery->fetchColumn();
$perPage = 50;
$pageCount = max(1, (int) ceil($studentCount / $perPage));
$page = min($page, $pageCount);
$offset = ($page - 1) * $perPage;
$studentsQuery = db()->prepare(
    'SELECT u.id, u.full_name, u.username, u.email, u.created_at,
            d.status AS delivery_status, d.attempts, d.attempted_at, d.sent_at, d.last_error,
            CASE WHEN d.status = \'sending\' AND d.attempted_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE) THEN 1 ELSE 0 END AS is_sending
     FROM users u
     LEFT JOIN welcome_guide_deliveries d ON d.user_id = u.id
     WHERE ' . $where . '
     ORDER BY u.created_at DESC
     LIMIT ' . $perPage . ' OFFSET ' . $offset
);
$studentsQuery->execute($params);
$students = $studentsQuery->fetchAll();
$pageTitle = 'Welcome guides | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Administrator tools</p><h1>Welcome guides</h1><p class="muted">New student accounts receive the illustrated portal tour automatically. Find existing students here to send or retry it individually.</p></div><a class="button button-light" href="index.php">← Staff dashboard</a></div>
    <div class="notice notice-info">A guide includes portal previews and borrowing instructions. Resending delivers another copy; use it for students who say they did not receive the email.</div>
    <nav class="filter-links" aria-label="Filter welcome guide deliveries"><?php foreach (['all' => 'All students', 'not_sent' => 'Not sent / failed', 'sent' => 'Sent', 'failed' => 'Failed'] as $value => $label): ?><a class="<?= $statusFilter === $value ? 'selected' : '' ?>" href="?<?= e(http_build_query(['q' => $search, 'status' => $value])) ?>#students"><?= e($label) ?></a><?php endforeach; ?></nav>
    <section class="panel" id="students">
        <div class="panel-heading"><div><h2>Student delivery list</h2><p class="muted"><?= $studentCount ?> student account<?= $studentCount === 1 ? '' : 's' ?> match this filter.</p></div></div>
        <form class="search-form student-search-form" method="get"><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><label class="sr-only" for="welcome-student-search">Search students</label><input id="welcome-student-search" name="q" value="<?= e($search) ?>" maxlength="100" placeholder="Search name, username, or email"><button class="button button-primary" type="submit">Search</button><?php if ($search !== ''): ?><a class="clear-search" href="?status=<?= e($statusFilter) ?>#students">Clear</a><?php endif; ?></form>
        <?php if (!$students): ?><div class="empty-state"><h3>No students match this filter.</h3></div><?php else: ?>
            <div class="table-wrap"><table class="welcome-guide-table"><thead><tr><th>Student</th><th>Registered</th><th>Delivery status</th><th>Last sent</th><th>Action</th></tr></thead><tbody>
                <?php foreach ($students as $student): $deliveryStatus = $student['delivery_status'] ?: 'not_sent'; ?><tr>
                    <td><strong><?= e($student['full_name']) ?></strong><small>@<?= e($student['username']) ?> · <?= e($student['email']) ?></small></td>
                    <td><?= e(date('M j, Y', strtotime($student['created_at']))) ?></td>
                    <td><span class="status status-<?= e($deliveryStatus) ?>"><?= e(str_replace('_', ' ', ucfirst($deliveryStatus))) ?></span><?php if ((int) $student['attempts'] > 0): ?><small><?= (int) $student['attempts'] ?> attempt<?= (int) $student['attempts'] === 1 ? '' : 's' ?><?= $student['attempted_at'] ? ' · last tried ' . e(date('M j, Y H:i', strtotime($student['attempted_at']))) : '' ?></small><?php endif; ?><?php if ($student['last_error']): ?><small><?= e($student['last_error']) ?></small><?php endif; ?></td>
                    <td><?= $student['sent_at'] ? e(date('M j, Y H:i', strtotime($student['sent_at']))) : '—' ?></td>
                    <td><?php if ((int) $student['is_sending'] === 1): ?><span class="muted">Sending…</span><?php else: ?><form method="post" class="welcome-guide-send-form" onsubmit="return confirm('Send the illustrated welcome guide to this student?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="send-guide"><input type="hidden" name="student_id" value="<?= (int) $student['id'] ?>"><input type="hidden" name="return_q" value="<?= e($search) ?>"><input type="hidden" name="return_status" value="<?= e($statusFilter) ?>"><button class="small-action approve" type="submit"><?= $deliveryStatus === 'sent' ? 'Send again' : (in_array($deliveryStatus, ['failed', 'sending'], true) ? 'Retry guide' : 'Send guide') ?></button></form><?php endif; ?></td>
                </tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if ($pageCount > 1): ?><nav class="pagination-links" aria-label="Student pages"><?php if ($page > 1): ?><a href="?<?= e(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page - 1])) ?>#students">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pageCount ?></span><?php if ($page < $pageCount): ?><a href="?<?= e(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page + 1])) ?>#students">Next →</a><?php endif; ?></nav><?php endif; ?>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
