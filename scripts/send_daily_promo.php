<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require_once __DIR__ . '/../includes/integrations.php';

function log_promo(string $message): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL);
}

$today = date('Y-m-d');
$campaignQuery = db()->prepare('SELECT id, subject, message FROM promo_campaigns WHERE campaign_date = ?');
$campaignQuery->execute([$today]);
$campaign = $campaignQuery->fetch();
if (!$campaign) {
    $generated = gemini_generate_text(
        'Create a cheerful, concise daily learning email for students of a library. Be friendly and gently funny, never insulting, and include one practical study tip plus one reading suggestion. Do not invent a specific book title or make a factual claim that needs verification. Return only valid JSON with exactly two string properties: "subject" (a short email subject) and "message" (70 to 110 words of plain text). Do not include HTML, markdown, image URLs, or unsubscribe text. The message should sound warm and encouraging, with one small, school-safe joke.'
    );
    $generated = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($generated)) ?? trim($generated);
    $content = json_decode($generated, true);
    if (!is_array($content) || !is_string($content['subject'] ?? null) || !is_string($content['message'] ?? null)) {
        throw new RuntimeException('Gemini returned an invalid daily email format.');
    }
    $subject = trim($content['subject']);
    $message = trim($content['message']);
    if ($subject === '' || strlen($subject) > 160 || $message === '' || strlen($message) > 3000) {
        throw new RuntimeException('Gemini returned a daily email outside the allowed length.');
    }
    try {
        $insert = db()->prepare('INSERT INTO promo_campaigns (campaign_date, subject, message) VALUES (?, ?, ?)');
        $insert->execute([$today, $subject, $message]);
        $campaign = ['id' => (int) db()->lastInsertId(), 'subject' => $subject, 'message' => $message];
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '23000') throw $exception;
        $campaignQuery->execute([$today]);
        $campaign = $campaignQuery->fetch();
        if (!$campaign) throw new RuntimeException('Daily campaign was created concurrently but could not be loaded.');
    }
}

$studentIds = db()->query("SELECT id FROM users WHERE role = 'student' AND marketing_opt_in = 1 AND marketing_unsubscribe_token IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
$insertDelivery = db()->prepare("INSERT IGNORE INTO promo_deliveries (campaign_id, user_id, status) VALUES (?, ?, 'pending')");
foreach ($studentIds as $studentId) {
    $insertDelivery->execute([$campaign['id'], $studentId]);
}

$deliveries = db()->prepare(
    "SELECT d.id AS delivery_id, u.id AS user_id, u.full_name, u.email, u.marketing_unsubscribe_token, u.marketing_opt_in
     FROM promo_deliveries d JOIN users u ON u.id = d.user_id
     WHERE d.campaign_id = ? AND d.status IN ('pending', 'failed') AND u.role = 'student'
     ORDER BY d.id"
);
$deliveries->execute([$campaign['id']]);
$imageUrl = e(app_absolute_url('student.jpg'));
$logoUrl = e(app_absolute_url('logo.jpg'));
$successCount = 0;
$failureCount = 0;
foreach ($deliveries as $recipient) {
    if (!(bool) $recipient['marketing_opt_in'] || !$recipient['marketing_unsubscribe_token']) {
        $skip = db()->prepare("UPDATE promo_deliveries SET status = 'skipped', error_message = NULL WHERE id = ?");
        $skip->execute([$recipient['delivery_id']]);
        continue;
    }

    $unsubscribeUrl = e(app_absolute_url('unsubscribe.php?token=' . rawurlencode($recipient['marketing_unsubscribe_token'])));
    $safeMessage = nl2br(e($campaign['message']));
    $html = '<!doctype html><html><body style="margin:0;background:#f7f5ef;font-family:Arial,sans-serif;color:#17231e"><div style="max-width:620px;margin:20px auto;background:#fffefb;border-radius:16px;overflow:hidden"><img src="' . $imageUrl . '" alt="A student learning at Edu Library" style="display:block;width:100%;max-height:280px;object-fit:cover"><div style="padding:26px"><img src="' . $logoUrl . '" alt="Edu Library" width="48" height="48" style="border-radius:50%"><h1 style="font-size:24px">Hello ' . e($recipient['full_name']) . '!</h1><div style="font-size:15px;line-height:1.75">' . $safeMessage . '</div><p style="margin-top:24px"><a href="' . e(app_absolute_url('catalog.php')) . '" style="display:inline-block;padding:13px 20px;border-radius:24px;background:#e97150;color:white;text-decoration:none;font-weight:bold">Explore the library</a></p><p style="font-size:11px;color:#6c756f">You opted in to daily Edu Library learning emails. <a href="' . $unsubscribeUrl . '">Unsubscribe any time</a>.</p></div></div></body></html>';
    $plain = "Hello " . $recipient['full_name'] . "\n\n" . $campaign['message'] . "\n\nExplore the library: " . app_absolute_url('catalog.php') . "\nUnsubscribe: " . app_absolute_url('unsubscribe.php?token=' . rawurlencode($recipient['marketing_unsubscribe_token']));
    try {
        send_brevo_email($recipient['email'], $recipient['full_name'], $campaign['subject'], $html, $plain);
        $sent = db()->prepare("UPDATE promo_deliveries SET status = 'sent', error_message = NULL, sent_at = NOW() WHERE id = ?");
        $sent->execute([$recipient['delivery_id']]);
        $successCount++;
    } catch (Throwable $exception) {
        $failed = db()->prepare("UPDATE promo_deliveries SET status = 'failed', error_message = ? WHERE id = ?");
        $failed->execute([substr($exception->getMessage(), 0, 250), $recipient['delivery_id']]);
        error_log('Edu Library daily promo delivery failed for user ' . $recipient['user_id'] . ': ' . $exception->getMessage());
        $failureCount++;
    }
}

log_promo('Campaign ' . $campaign['id'] . ' complete: ' . $successCount . ' sent, ' . $failureCount . ' failed.');
if ($failureCount > 0) exit(1);
