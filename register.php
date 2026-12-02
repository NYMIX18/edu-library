<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/integrations.php';

if (current_user()) {
    redirect('dashboard.php');
}

$errors = [];
$fullName = '';
$username = '';
$email = '';
$marketingOptIn = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $marketingOptIn = ($_POST['marketing_opt_in'] ?? '') === 'yes';
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');

    if ($fullName === '' || strlen($fullName) > 120) {
        $errors[] = 'Enter your name (up to 120 characters).';
    }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
        $errors[] = 'Username must be 3–40 characters and use letters, numbers, dots, underscores, or hyphens.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 10 || strlen($password) > 72) {
        $errors[] = 'Password must be between 10 and 72 characters.';
    }
    if ($password !== $confirmation) {
        $errors[] = 'The passwords do not match.';
    }

    if (!$errors) {
        $pdo = db();
        $userId = 0;
        try {
            $unsubscribeToken = bin2hex(random_bytes(32));
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, username, email, password_hash, marketing_opt_in, marketing_unsubscribe_token)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$fullName, $username, $email, password_hash($password, PASSWORD_DEFAULT), $marketingOptIn ? 1 : 0, $unsubscribeToken]);
            $userId = (int) $pdo->lastInsertId();
            $welcomeDelivery = $pdo->prepare("INSERT INTO welcome_guide_deliveries (user_id, status) VALUES (?, 'pending')");
            $welcomeDelivery->execute([$userId]);
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception->getCode() === '23000') {
                $errors[] = 'That username or email is already registered.';
            } else {
                throw $exception;
            }
        }

        if (!$errors && $userId > 0) {
            try {
                $guideSent = send_welcome_guide($userId);
            } catch (Throwable $exception) {
                error_log('Edu Library welcome guide setup failed for user ' . $userId . ': ' . $exception->getMessage());
                $guideSent = false;
            }
            if ($guideSent) {
                set_flash('success', 'Your account is ready. We sent your portal quick-start guide to your email. Please log in.');
            } else {
                set_flash('error', 'Your account is ready, but the quick-start guide could not be delivered. You can log in; an administrator can retry the guide from Staff → Welcome guides.');
            }
            redirect('login.php');
        }
    }
}

$pageTitle = 'Create account | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container form-page">
    <section class="form-card">
        <p class="eyebrow">Join the library</p>
        <h1>Create your account</h1>
        <p class="muted">Student accounts can search the collection and request available books.</p>
        <?php if ($errors): ?><div class="notice notice-error"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label>Full name<input name="full_name" value="<?= e($fullName) ?>" maxlength="120" autocomplete="name" required></label>
            <label>Username<input name="username" value="<?= e($username) ?>" minlength="3" maxlength="40" autocomplete="username" required></label>
            <label>Email<input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="email" required></label>
            <label>Password <small>At least 10 characters</small><input type="password" name="password" minlength="10" maxlength="72" autocomplete="new-password" required></label>
            <label>Confirm password<input type="password" name="password_confirmation" minlength="10" maxlength="72" autocomplete="new-password" required></label>
            <label class="checkbox-label"><input type="checkbox" name="marketing_opt_in" value="yes" <?= $marketingOptIn ? 'checked' : '' ?>> Email me daily Edu Library learning tips and special offers. I can unsubscribe at any time.</label>
            <button class="button button-primary full-button" type="submit">Create account <span>→</span></button>
        </form>
        <p class="form-foot">Already registered? <a href="login.php">Log in</a></p>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
