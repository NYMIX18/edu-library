<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';
$user = require_login();
$errors = [];
$subjectValue = '';
$messageValue = '';

function support_create_ticket(array $user, string $subject, string $message): int
{
    $stmt = db()->prepare('INSERT INTO support_tickets (user_id, subject, message) VALUES (?, ?, ?)');
    $stmt->execute([(int) $user['id'], $subject, $message]);
    return (int) db()->lastInsertId();
}

function support_notify_ticket_emails(array $user, int $ticketId, string $subject, string $message): bool
{
    $failed = false;
    try {
        $ticketLink = app_absolute_url('admin/support.php');
        $html = '<p>A new support ticket #' . $ticketId . ' was submitted by ' . e($user['full_name']) . ' (' . e($user['email']) . ').</p><p><strong>' . e($subject) . '</strong></p><p>' . nl2br(e($message)) . '</p><p style="margin:22px 0"><a href="' . e($ticketLink) . '" style="display:inline-block;padding:12px 19px;border-radius:8px;background-color:#204d3b;color:#ffffff;font-weight:bold;text-decoration:none">Open staff support dashboard</a></p>';
        send_brevo_email(app_setting('SUPPORT_EMAIL', 'Edulibrary@biz.com'), 'Edu Library Support', 'New support ticket #' . $ticketId, $html, 'New support ticket #' . $ticketId . ': ' . $subject);
    } catch (Throwable $exception) {
        error_log('Edu Library support staff notification failed: ' . $exception->getMessage());
        $failed = true;
    }

    try {
        send_brevo_email($user['email'], $user['full_name'], 'We received your support request', '<p>Hello ' . e($user['full_name']) . ',</p><p>Your support request #' . $ticketId . ' has been received. Our library team will follow up by email.</p>', 'Your support request #' . $ticketId . ' has been received.');
    } catch (Throwable $exception) {
        error_log('Edu Library support user notification failed: ' . $exception->getMessage());
        $failed = true;
    }

    return !$failed;
}

function support_ai_claim_usage(int $userId): bool
{
    $pdo = db();
    $pdo->exec('DELETE FROM support_ai_usage WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    $pdo->beginTransaction();
    try {
        $userLock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $userLock->execute([$userId]);
        if (!$userLock->fetchColumn()) {
            throw new RuntimeException('The signed-in user could not be found.');
        }

        $usageCount = $pdo->prepare('SELECT COUNT(*) FROM support_ai_usage WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $usageCount->execute([$userId]);
        if ((int) $usageCount->fetchColumn() >= 10) {
            $pdo->commit();
            return false;
        }

        $insert = $pdo->prepare('INSERT INTO support_ai_usage (user_id) VALUES (?)');
        $insert->execute([$userId]);
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function support_ai_transcript(array $messages): string
{
    $lines = ['Automatically escalated from the Edu Library support assistant.', ''];
    foreach ($messages as $message) {
        $speaker = $message['role'] === 'user' ? 'Student' : 'Assistant';
        $lines[] = $speaker . ': ' . $message['content'];
        $lines[] = '';
    }
    return implode("\n", $lines);
}

function support_ai_text_length(string $text): int
{
    $count = preg_match_all('/./us', $text, $matches);
    return $count === false ? strlen($text) : $count;
}

$chatState = $_SESSION['support_ai_chat'] ?? ['messages' => [], 'ticket_id' => null];
if (!is_array($chatState)) {
    $chatState = ['messages' => [], 'ticket_id' => null];
}
$chatMessages = isset($chatState['messages']) && is_array($chatState['messages']) ? $chatState['messages'] : [];
$chatTicketId = isset($chatState['ticket_id']) ? (int) $chatState['ticket_id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'create-ticket');

    if ($action === 'new-ai-chat') {
        $_SESSION['support_ai_chat'] = ['messages' => [], 'ticket_id' => null];
        redirect('support.php');
    }

    if ($action === 'ask-ai') {
        if ($chatTicketId !== null) {
            set_flash('error', 'This conversation has already been sent to staff. Start a new chat if you have another question.');
            redirect('support.php');
        }

        $question = trim((string) ($_POST['ai_question'] ?? ''));
        if ($question === '' || support_ai_text_length($question) > 1200) {
            set_flash('error', 'Enter a question of up to 1,200 characters.');
            redirect('support.php');
        }

        $chatMessages[] = ['role' => 'user', 'content' => $question];
        $chatMessages = array_slice($chatMessages, -8);
        $requestsStaff = preg_match('/\b(?:human|real person|person|staff|librarian|support agent|support team|talk to (?:a )?(?:person|human|staff|librarian)|speak to (?:a )?(?:person|human|staff|librarian)|escalate)\b/i', $question) === 1;
        $shouldEscalate = $requestsStaff;

        if (!$requestsStaff) {
            if (!support_ai_claim_usage((int) $user['id'])) {
                $_SESSION['support_ai_chat'] = ['messages' => $chatMessages, 'ticket_id' => null];
                set_flash('error', 'You have reached the 10-question daily AI limit. Use the support form below to contact staff.');
                redirect('support.php');
            }

            try {
                $response = gemini_support_response($chatMessages);
                $chatMessages[] = ['role' => 'assistant', 'content' => $response['reply']];
                $shouldEscalate = $response['escalate'];
            } catch (Throwable $exception) {
                error_log('Edu Library support assistant failed: ' . $exception->getMessage());
                $chatMessages[] = ['role' => 'assistant', 'content' => 'I cannot answer right now, so I am sending this conversation to library staff.'];
                $shouldEscalate = true;
            }
        } else {
            $chatMessages[] = ['role' => 'assistant', 'content' => 'I am forwarding this conversation to library staff.'];
        }

        if ($shouldEscalate) {
            $ticketSubject = 'AI support escalation';
            $transcript = support_ai_transcript($chatMessages);
            try {
                $ticketId = support_create_ticket($user, $ticketSubject, $transcript);
            } catch (Throwable $exception) {
                error_log('Edu Library AI support ticket creation failed: ' . $exception->getMessage());
                $_SESSION['support_ai_chat'] = ['messages' => $chatMessages, 'ticket_id' => null];
                set_flash('error', 'The assistant could not create a staff ticket. Please submit your question using the support form below.');
                redirect('support.php');
            }

            $chatMessages[] = ['role' => 'assistant', 'content' => 'Your conversation was sent to library staff as ticket #' . $ticketId . '.'];
            $_SESSION['support_ai_chat'] = ['messages' => array_slice($chatMessages, -10), 'ticket_id' => $ticketId];
            $emailsSent = support_notify_ticket_emails($user, $ticketId, $ticketSubject, $transcript);
            set_flash(
                $emailsSent ? 'success' : 'error',
                $emailsSent
                    ? 'Your conversation was sent to library staff as ticket #' . $ticketId . '.'
                    : 'Ticket #' . $ticketId . ' was saved, but one or more email notifications failed. Staff can still view it in the support dashboard.'
            );
            redirect('support.php');
        }

        $_SESSION['support_ai_chat'] = ['messages' => array_slice($chatMessages, -8), 'ticket_id' => null];
        redirect('support.php');
    }

    $subjectValue = trim((string) ($_POST['subject'] ?? ''));
    $messageValue = trim((string) ($_POST['message'] ?? ''));
    if ($subjectValue === '' || strlen($subjectValue) > 160) $errors[] = 'Enter a subject of up to 160 characters.';
    if (strlen($messageValue) < 10 || strlen($messageValue) > 5000) $errors[] = 'Your message must be between 10 and 5,000 characters.';
    if (!$errors) {
        $ticketId = support_create_ticket($user, $subjectValue, $messageValue);
        $emailsSent = support_notify_ticket_emails($user, $ticketId, $subjectValue, $messageValue);
        set_flash(
            $emailsSent ? 'success' : 'error',
            $emailsSent
                ? 'Support ticket #' . $ticketId . ' submitted. We’ll reply to your account email.'
                : 'Ticket #' . $ticketId . ' was saved, but one or more email notifications failed. Staff can still view it in the support dashboard.'
        );
        redirect('support.php');
    }
}

$stmt = db()->prepare('SELECT id, subject, message, status, staff_reply, created_at, updated_at FROM support_tickets WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$user['id']]);
$tickets = $stmt->fetchAll();
$nameParts = preg_split('/\s+/', trim((string) $user['full_name']));
$firstName = $nameParts[0] ?? 'there';
if ($firstName === '') $firstName = 'there';
$pageTitle = 'Account support | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Account help</p><h1>How can we help?</h1><p class="muted">Chat with the support assistant or send a private message directly to the library team.</p></div></div>
    <section class="panel support-assistant-panel">
        <header class="assistant-header">
            <div class="assistant-identity">
                <span class="assistant-avatar" aria-hidden="true">✦</span>
                <div><p class="assistant-kicker">EDU LIBRARY · AI SUPPORT</p><h2>Library assistant</h2><p class="assistant-subtitle"><span class="assistant-presence"></span>Here to help <span class="assistant-divider">·</span> Powered by Gemini</p></div>
            </div>
            <div class="assistant-header-badge"><span aria-hidden="true">✦</span> Support, made simple</div>
        </header>
        <div class="assistant-disclosure"><span class="disclosure-icon" aria-hidden="true">i</span><p>Messages are processed by Google Gemini. If the assistant is unsure or you ask for staff, we create a ticket with the recent chat. Never share passwords, card details, API keys, or reset links.</p></div>
        <div class="support-chat" id="support-chat" role="log" aria-live="polite" aria-relevant="additions text" aria-label="Conversation with the Edu Library assistant">
            <?php if (!$chatMessages): ?>
                <div class="chat-welcome">
                    <span class="chat-welcome-spark" aria-hidden="true">✦</span>
                    <p class="chat-welcome-eyebrow">YOUR LIBRARY SIDEKICK</p>
                    <h3>Hi <?= e($firstName) ?>, what can I help you with?</h3>
                    <p>Ask about finding books, borrowing, subscriptions, password recovery, or using Edu Library.</p>
                    <div class="chat-suggestions" aria-label="Suggested questions">
                        <button class="chat-suggestion" type="button" data-chat-suggestion="What are the borrowing rules?"><span aria-hidden="true">📚</span> Borrowing rules <b aria-hidden="true">↗</b></button>
                        <button class="chat-suggestion" type="button" data-chat-suggestion="How do I find a book in the catalog?"><span aria-hidden="true">⌕</span> Find a book <b aria-hidden="true">↗</b></button>
                        <button class="chat-suggestion" type="button" data-chat-suggestion="How do I reset my password?"><span aria-hidden="true">✉</span> Reset password <b aria-hidden="true">↗</b></button>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($chatMessages as $chatMessage): ?>
                    <?php if (!is_array($chatMessage) || !isset($chatMessage['role'], $chatMessage['content']) || !in_array($chatMessage['role'], ['user', 'assistant'], true) || !is_string($chatMessage['content'])) continue; ?>
                    <div class="chat-message-row chat-message-row-<?= e($chatMessage['role']) ?>">
                        <?php if ($chatMessage['role'] === 'assistant'): ?><span class="chat-message-avatar" aria-hidden="true">✦</span><?php endif; ?>
                        <article class="support-chat-message support-chat-<?= e($chatMessage['role']) ?>">
                            <div class="chat-message-meta"><strong><?= $chatMessage['role'] === 'user' ? 'You' : 'Library assistant' ?></strong><span><?= $chatMessage['role'] === 'user' ? 'Message' : 'Gemini AI' ?></span></div>
                            <p><?= nl2br(e($chatMessage['content'])) ?></p>
                        </article>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php if ($chatTicketId !== null): ?>
            <div class="chat-ticket-status"><span aria-hidden="true">✓</span><p><strong>Sent to the library team · Ticket #<?= $chatTicketId ?></strong><br>Staff will follow up at <?= e($user['email']) ?>.</p></div>
            <form method="post" class="chat-new-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="new-ai-chat"><button class="button button-light" type="submit">Start a new conversation</button></form>
        <?php else: ?>
            <form method="post" class="chat-composer" data-support-chat-form>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="ask-ai">
                <label class="sr-only" for="ai-question">Your question</label>
                <div class="chat-composer-box"><textarea id="ai-question" name="ai_question" rows="1" maxlength="1200" placeholder="Ask anything about your library..." required data-chat-input></textarea><button class="chat-send-button" type="submit" aria-label="Send question"><span>Send</span><b aria-hidden="true">↑</b></button></div>
                <div class="chat-composer-footer"><span>Enter to send · Shift + Enter for a new line</span><span>10 questions / 24h</span></div>
            </form>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-heading"><div><h2>Contact support directly</h2><p class="muted">A team member will reply to <?= e($user['email']) ?>.</p></div></div>
        <?php if ($errors): ?><div class="notice notice-error"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" class="stack-form support-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="create-ticket">
            <label>Subject<input name="subject" maxlength="160" value="<?= e($subjectValue) ?>" required></label>
            <label>Tell us what happened<textarea name="message" rows="5" maxlength="5000" required><?= e($messageValue) ?></textarea></label>
            <button class="button button-primary" type="submit">Send to support</button>
        </form>
    </section>
    <section class="panel"><div class="panel-heading"><div><h2>Your support requests</h2><p class="muted">Replies from library staff appear here.</p></div></div>
        <?php if (!$tickets): ?><div class="empty-state"><h3>No support requests yet.</h3></div><?php else: ?><div class="ticket-list"><?php foreach ($tickets as $ticket): ?><article class="ticket-card"><div class="ticket-heading"><h3>#<?= (int) $ticket['id'] ?> · <?= e($ticket['subject']) ?></h3><span class="status status-<?= e($ticket['status']) ?>"><?= e(str_replace('_', ' ', ucfirst($ticket['status']))) ?></span></div><p><?= nl2br(e($ticket['message'])) ?></p><small>Submitted <?= e(date('M j, Y H:i', strtotime($ticket['created_at']))) ?></small><?php if ($ticket['staff_reply']): ?><div class="staff-reply"><strong>Library team reply</strong><p><?= nl2br(e($ticket['staff_reply'])) ?></p></div><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?>
    </section>
</main>
<script src="support-chat.js" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
