<?php
$pageTitle = $pageTitle ?? 'Edu Library';
$user = current_user();
$flash = take_flash();
$basePath = app_root_path();
$showUpgradePrompt = false;
if ($user && $user['role'] === 'student') {
    $activeSubscription = db()->prepare("SELECT 1 FROM subscriptions WHERE user_id = ? AND status = 'active' AND ends_at > NOW()");
    $activeSubscription->execute([$user['id']]);
    $showUpgradePrompt = !$activeSubscription->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Edu Library makes it easy to find books and manage your library activity.">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" href="logo.jpg">
    <link rel="stylesheet" href="<?= e($basePath) ?>app.css">
</head>
<body>
<header class="app-header">
    <div class="app-container nav-inner">
        <a class="app-brand" href="<?= e($basePath) ?>index.php"><span class="app-brand-icon"><img src="<?= e($basePath) ?>logo.jpg" alt=""></span><span><strong>Edu Library</strong><small>Learn without limits</small></span></a>
        <nav class="app-nav" aria-label="Main navigation">
            <a href="<?= e($basePath) ?>index.php">Home</a>
            <a href="<?= e($basePath) ?>index.php#about">About</a>
            <?php if ($user): ?>
                <a href="<?= e($basePath) ?>catalog.php">Catalog</a>
                <a href="<?= e($basePath) ?>dashboard.php">My account</a>
                <a href="<?= e($basePath) ?>support.php">Support</a>
                <?php if (is_staff()): ?><a href="<?= e($basePath) ?>admin/index.php">Staff</a><?php endif; ?>
                <form action="<?= e($basePath) ?>logout.php" method="post" class="nav-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="nav-logout" type="submit">Log out</button></form>
            <?php else: ?>
                <a href="<?= e($basePath) ?>index.php#contact">Contact</a>
                <a class="nav-cta" href="<?= e($basePath) ?>login.php">Log in</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<div class="app-container">
    <?php if ($flash): ?><div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
</div>
<?php if ($showUpgradePrompt): ?><aside class="app-container upgrade-reminder"><span><strong>Revision upgrade:</strong> unlock Gemini past-paper analysis with a 30-day test subscription.</span><a href="<?= e($basePath) ?>subscribe.php">Try Paystack demo · KES <?= (int) app_setting('SUBSCRIPTION_PRICE_KES', '3000') ?> →</a></aside><?php endif; ?>
