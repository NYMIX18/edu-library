<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/integrations.php';
$staff = require_staff();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $ticketId = filter_input(INPUT_POST, 'ticket_id', FILTER_VALIDATE_INT);
    $status = (string) ($_POST['status'] ?? '');
    $reply = trim((string) ($_POST['staff_reply'] ?? ''));
    if (!$ticketId || !in_array($status, ['open', 'in_progress', 'resolved'], true)) {
        $errors[] = 'Choose a valid ticket and status.';
    }
    if (strlen($reply) > 5000) {
        $errors[] = 'Replies must be 5,000 characters or fewer.';
    }
    if (!$errors) {
        $stmt = db()->prepare(
            'SELECT t.id, t.subject, u.full_name, u.email FROM support_tickets t JOIN users u ON u.id = t.user_id WHERE t.id = ?'
        );
        $stmt->execute([$ticketId]);
        $ticket = $stmt->fetch();
        if (!$ticket) {
            $errors[] = 'That support ticket no longer exists.';
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare(
                    'UPDATE support_tickets SET status = ?, staff_reply = ?, handled_by = ? WHERE id = ?'
                );
                $update->execute([$status, $reply !== '' ? $reply : null, $staff['id'], $ticketId]);
                record_staff_activity((int) $staff['id'], 'support.updated', 'Updated support ticket #' . $ticketId . ' to ' . $status);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            if ($reply !== '') {
                try {
                    $html = '<p>Hello ' . e($ticket['full_name']) . ',</p><p>The library team replied to your support request <strong>#' . (int) $ticketId . ' · ' . e($ticket['subject']) . '</strong>:</p><div style="margin:20px 0;padding:16px 18px;border-left:4px solid #204d3b;border-radius:4px;background-color:#f4f3ee">' . nl2br(e($reply)) . '</div><p>Sign in to your Edu Library account to view the full conversation.</p>';
                    send_brevo_email($ticket['email'], $ticket['full_name'], 'Reply to your Edu Library support request', $html, 'Library staff replied to support request #' . $ticketId . ': ' . $reply);
                    set_flash('success', 'Ticket updated and reply emailed to the student.');
                } catch (Throwable $exception) {
                    error_log('Edu Library ticket reply email failed: ' . $exception->getMessage());
                    set_flash('error', 'Ticket updated, but email delivery failed. Check Brevo configuration and retry the reply.');
                }
            } else {
                set_flash('success', 'Ticket status updated.');
            }
            redirect('support.php');
        }
    }
}

$statusFilter = (string) ($_GET['status'] ?? 'all');
$where = '';
$params = [];
if (in_array($statusFilter, ['open', 'in_progress', 'resolved'], true)) {
    $where = 'WHERE t.status = ?';
    $params[] = $statusFilter;
} else {
    $statusFilter = 'all';
}
$stmt = db()->prepare(
    'SELECT t.id, t.subject, t.message, t.status, t.staff_reply, t.created_at, t.updated_at,
            u.full_name, u.username, u.email
     FROM support_tickets t JOIN users u ON u.id = t.user_id ' . $where . '
     ORDER BY FIELD(t.status, "open", "in_progress", "resolved"), t.created_at ASC'
);
$stmt->execute($params);
$tickets = $stmt->fetchAll();
$pageTitle = 'Staff support | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Member care</p><h1>Support requests</h1><p class="muted">Reply to account issues and track their resolution.</p></div><a class="button button-light" href="index.php">← Staff dashboard</a></div>
    <?php if ($errors): ?><div class="notice notice-error"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <nav class="filter-links" aria-label="Filter support requests"><?php foreach (['all' => 'All', 'open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved'] as $value => $label): ?><a class="<?= $statusFilter === $value ? 'selected' : '' ?>" href="?status=<?= e($value) ?>"><?= e($label) ?></a><?php endforeach; ?></nav>
    <?php if (!$tickets): ?><section class="panel empty-state"><h3>No matching support requests.</h3></section>
    <?php else: ?><div class="ticket-list"><?php foreach ($tickets as $ticket): ?><article class="panel ticket-card">
        <div class="ticket-heading"><div><h2>#<?= (int) $ticket['id'] ?> · <?= e($ticket['subject']) ?></h2><small><?= e($ticket['full_name']) ?> (@<?= e($ticket['username']) ?>) · <a href="mailto:<?= e($ticket['email']) ?>"><?= e($ticket['email']) ?></a></small></div><span class="status status-<?= e($ticket['status']) ?>"><?= e(str_replace('_', ' ', ucfirst($ticket['status']))) ?></span></div>
        <p><?= nl2br(e($ticket['message'])) ?></p><small>Submitted <?= e(date('M j, Y H:i', strtotime($ticket['created_at']))) ?></small>
        <?php if ($ticket['staff_reply']): ?><div class="staff-reply"><strong>Previous reply</strong><p><?= nl2br(e($ticket['staff_reply'])) ?></p></div><?php endif; ?>
        <form method="post" class="ticket-reply-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>"><label>Staff reply <textarea name="staff_reply" rows="3" maxlength="5000" placeholder="Write a reply. Leave empty to change status only."></textarea></label><div class="ticket-reply-actions"><label>Status<select name="status"><?php foreach (['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $ticket['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><button class="button button-primary" type="submit">Save ticket</button></div></form>
    </article><?php endforeach; ?></div><?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
