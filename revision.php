<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';
$user = require_login();
$subscriptionQuery = db()->prepare("SELECT ends_at FROM subscriptions WHERE user_id = ? AND status = 'active' AND ends_at > NOW()");
$subscriptionQuery->execute([$user['id']]);
if (!$subscriptionQuery->fetchColumn()) {
    set_flash('error', 'AI past-paper revision is available to active premium subscribers.');
    redirect('dashboard.php');
}

$answer = '';
$error = '';
$question = '';
$paperText = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $question = trim((string) ($_POST['question'] ?? ''));
    $paperText = trim((string) ($_POST['paper_text'] ?? ''));
    if (strlen($question) > 4000 || strlen($paperText) > 50000) {
        $error = 'Your instructions must be under 4,000 characters and pasted paper text under 50,000 characters.';
    }

    $pdfPath = null;
    $upload = $_FILES['paper_pdf'] ?? null;
    if (!$error && is_array($upload) && (int) $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        if ((int) $upload['error'] !== UPLOAD_ERR_OK || (int) $upload['size'] > 10 * 1024 * 1024) {
            $error = 'Upload a PDF no larger than 10 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            if ($finfo->file($upload['tmp_name']) !== 'application/pdf') {
                $error = 'Only PDF past papers are accepted.';
            } else {
                $pdfPath = $upload['tmp_name'];
            }
        }
    }
    if (!$error && $pdfPath === null && $paperText === '') {
        $error = 'Upload a PDF past paper or paste its text to begin.';
    }

    if (!$error) {
        $pdo = db();
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $lock->execute([$user['id']]);
        $count = $pdo->prepare('SELECT COUNT(*) FROM gemini_usage WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $count->execute([$user['id']]);
        if ((int) $count->fetchColumn() >= 5) {
            $pdo->rollBack();
            $error = 'Daily AI limit reached (5 analyses per day). Please try again tomorrow.';
        } else {
            $record = $pdo->prepare('INSERT INTO gemini_usage (user_id) VALUES (?)');
            $record->execute([$user['id']]);
            $usageId = (int) $pdo->lastInsertId();
            $pdo->commit();

            $prompt = "You are Edu Library's revision tutor. Analyze this student-provided past paper for learning, not as an official marking scheme. Identify the topics, explain how to approach the questions step by step, point out common mistakes, and finish with three original practice questions (do not reproduce the whole paper). Clearly say when an answer depends on missing context. Be encouraging and concise.\n\nStudent instructions: " . ($question !== '' ? $question : 'Analyze the paper and make a revision guide.') . "\n\nPasted paper text:\n" . ($paperText !== '' ? $paperText : '[The PDF is attached.]');
            try {
                $answer = gemini_generate_text($prompt, $pdfPath);
            } catch (Throwable $exception) {
                $removeUsage = db()->prepare('DELETE FROM gemini_usage WHERE id = ?');
                $removeUsage->execute([$usageId]);
                error_log('Edu Library Gemini analysis failed: ' . $exception->getMessage());
                $error = 'The AI assistant could not complete this analysis. Please try again later.';
            }
        }
    }
}

$pageTitle = 'AI revision assistant | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Premium study tool</p><h1>Past-paper revision assistant</h1><p class="muted">Upload a PDF or paste paper text for topic analysis, worked guidance, and fresh practice questions.</p></div><a class="button button-light" href="dashboard.php">← My account</a></div>
    <div class="notice notice-info">Gemini processes the document for this request. Edu Library does not save uploaded PDFs or pasted paper text. Google’s free-tier data terms apply. Each account can make up to 5 analyses per day.</div>
    <?php if ($error): ?><div class="notice notice-error"><?= e($error) ?></div><?php endif; ?>
    <section class="panel"><form method="post" enctype="multipart/form-data" class="stack-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><label>Past paper PDF <small>Optional if you paste paper text · maximum 10 MB</small><input type="file" name="paper_pdf" accept="application/pdf"></label><label>Or paste past-paper text<textarea name="paper_text" rows="8" maxlength="50000" placeholder="Paste the question or paper text here…"><?= e($paperText) ?></textarea></label><label>What should Gemini focus on? <small>Optional</small><textarea name="question" rows="3" maxlength="4000" placeholder="For example: explain the algebra questions and make a 1-week revision plan."><?= e($question) ?></textarea></label><label class="checkbox-label"><input type="checkbox" required> I have the right to submit this material and understand Google processes it under its API terms.</label><button class="button button-primary" type="submit">Analyze for revision <span>→</span></button></form></section>
    <?php if ($answer !== ''): ?><section class="panel ai-answer"><p class="eyebrow">Your revision guide</p><div class="answer-content"><?= nl2br(e($answer)) ?></div><p class="muted answer-disclaimer">AI can make mistakes. Check answers against your course materials or ask your teacher.</p></section><?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
