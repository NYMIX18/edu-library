<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require_once __DIR__ . '/../includes/integrations.php';

function log_loan_reminders(string $message): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL);
}

$pdo = db();
$pdo->exec(
    "UPDATE loan_reminders
     SET status = 'failed', last_error = 'Previous delivery was interrupted.'
     WHERE status = 'sending' AND attempted_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
);
$pdo->exec(
    "INSERT IGNORE INTO loan_reminders (loan_id, reminder_type)
     SELECT id, 'due_soon' FROM loans
     WHERE status = 'borrowed'
       AND due_at >= DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY)
       AND due_at < DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY)"
);
$pdo->exec(
    "INSERT IGNORE INTO loan_reminders (loan_id, reminder_type)
     SELECT id, 'overdue' FROM loans
     WHERE status = 'borrowed' AND due_at < CURRENT_DATE"
);

$reminders = $pdo->query(
    "SELECT id, loan_id, reminder_type
     FROM loan_reminders
     WHERE status IN ('pending', 'failed')
     ORDER BY id"
)->fetchAll();

$sentCount = 0;
$failureCount = 0;
$skippedCount = 0;
$claim = $pdo->prepare(
    "UPDATE loan_reminders
     SET status = 'sending', attempts = attempts + 1, attempted_at = NOW(), last_error = NULL
     WHERE id = ? AND status IN ('pending', 'failed')"
);
$detailsQuery = $pdo->prepare(
    "SELECT l.status, l.due_at, u.full_name, u.email, b.title,
            CASE WHEN l.due_at >= CURRENT_DATE THEN 1 ELSE 0 END AS due_soon_valid,
            CASE WHEN l.due_at < CURRENT_DATE THEN 1 ELSE 0 END AS overdue_valid
     FROM loans l
     JOIN users u ON u.id = l.user_id
     JOIN books b ON b.id = l.book_id
     WHERE l.id = ?"
);

foreach ($reminders as $reminder) {
    $claim->execute([(int) $reminder['id']]);
    if ($claim->rowCount() !== 1) {
        continue;
    }

    $detailsQuery->execute([(int) $reminder['loan_id']]);
    $loan = $detailsQuery->fetch();
    $isDueSoon = $reminder['reminder_type'] === 'due_soon';
    $stillEligible = $loan
        && $loan['status'] === 'borrowed'
        && $loan['due_at']
        && ($isDueSoon ? (int) $loan['due_soon_valid'] === 1 : (int) $loan['overdue_valid'] === 1);
    if (!$stillEligible) {
        $skip = $pdo->prepare("UPDATE loan_reminders SET status = 'skipped' WHERE id = ? AND status = 'sending'");
        $skip->execute([(int) $reminder['id']]);
        $skippedCount++;
        continue;
    }

    try {
        $dueDate = date('F j, Y', strtotime($loan['due_at']));
        if ($isDueSoon) {
            $subject = 'Your Edu Library book is due soon';
            $message = 'Our records show that <strong>' . e($loan['title']) . '</strong> is due on ' . e($dueDate) . '. Please return it by the due date, or contact library staff if you need help.';
            $plainMessage = 'Our records show that "' . $loan['title'] . '" is due on ' . $dueDate . '. Please return it by the due date, or contact library staff if you need help.';
        } else {
            $subject = 'A book on your Edu Library account is overdue';
            $message = 'Our records show that <strong>' . e($loan['title']) . '</strong> was due on ' . e($dueDate) . '. Please return it or contact library staff. The app does not calculate overdue fines.';
            $plainMessage = 'Our records show that "' . $loan['title'] . '" was due on ' . $dueDate . '. Please return it or contact library staff. The app does not calculate overdue fines.';
        }
        $dashboardUrl = app_absolute_url('dashboard.php');
        $html = '<p>Hello ' . e($loan['full_name']) . ',</p><p>' . $message . '</p><p style="margin:22px 0"><a href="' . e($dashboardUrl) . '" style="display:inline-block;padding:12px 19px;border-radius:8px;background-color:#204d3b;color:#ffffff;font-weight:bold;text-decoration:none">View your library account</a></p>';
        $plain = 'Hello ' . $loan['full_name'] . ",\n\n" . $plainMessage . "\n\nView your library account: " . $dashboardUrl;
        send_brevo_email($loan['email'], $loan['full_name'], $subject, $html, $plain);
        $sent = $pdo->prepare("UPDATE loan_reminders SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = ? AND status = 'sending'");
        $sent->execute([(int) $reminder['id']]);
        $sentCount++;
    } catch (Throwable $exception) {
        error_log('Edu Library loan reminder failed for loan ' . (int) $reminder['loan_id'] . ': ' . $exception->getMessage());
        $failed = $pdo->prepare("UPDATE loan_reminders SET status = 'failed', last_error = 'Email delivery failed; see the PHP error log.' WHERE id = ? AND status = 'sending'");
        $failed->execute([(int) $reminder['id']]);
        $failureCount++;
    }
}

log_loan_reminders($sentCount . ' sent, ' . $failureCount . ' failed, ' . $skippedCount . ' skipped.');
if ($failureCount > 0) {
    exit(1);
}
