<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $now = time();
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'started' => $now];
    if ($now - (int) $attempts['started'] > 900) {
        $attempts = ['count' => 0, 'started' => $now];
    }

    if ((int) $attempts['count'] >= 8) {
        $error = 'Too many sign-in attempts. Please wait 15 minutes and try again.';
    } else {
        $stmt = db()->prepare('SELECT id, full_name, username, email, password_hash, role FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$username, $username]);
        $account = $stmt->fetch();
        if ($account && password_verify($password, $account['password_hash'])) {
            session_regenerate_id(true);
            unset($account['password_hash']);
            $_SESSION['user'] = $account;
            unset($_SESSION['login_attempts']);
            redirect('dashboard.php');
        }
        $attempts['count'] = (int) $attempts['count'] + 1;
        $_SESSION['login_attempts'] = $attempts;
        $error = 'The username/email or password is incorrect.';
    }
}

$pageTitle = 'Log in | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container form-page">
    <section class="form-card">
        <p class="eyebrow">Welcome back</p>
        <h1>Log in to Edu Library</h1>
        <p class="muted">Use your username or email address to access your account.</p>
        <?php if ($error): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label>Username or email<input name="username" value="<?= e($username) ?>" autocomplete="username" required autofocus></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="button button-primary full-button" type="submit">Log in <span>→</span></button>
        </form>
        <p class="form-foot"><a href="forgot_password.php">Forgot your password?</a></p>
        <p class="form-foot">New to Edu Library? <a href="register.php">Create an account</a></p>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
