<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/integrations.php';
$admin = require_administrator();
$errors = [];
$fullName = '';
$username = '';
$email = '';
$role = 'librarian';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $submittedRole = (string) ($_POST['role'] ?? '');
    $role = in_array($submittedRole, ['librarian', 'administrator'], true) ? $submittedRole : '';

    if ($fullName === '' || strlen($fullName) > 120) {
        $errors[] = 'Enter a name of up to 120 characters.';
    }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
        $errors[] = 'Username must be 3–40 characters and use letters, numbers, dots, underscores, or hyphens.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($role === '') {
        $errors[] = 'Choose a valid staff role.';
    }

    if (!$errors) {
        $pdo = db();
        $inviteToken = bin2hex(random_bytes(32));
        try {
            $pdo->beginTransaction();
            $createUser = $pdo->prepare(
                'INSERT INTO users (full_name, username, email, password_hash, role)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $createUser->execute([
                $fullName,
                $username,
                $email,
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                $role,
            ]);
            $userId = (int) $pdo->lastInsertId();
            $createReset = $pdo->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
            );
            $createReset->execute([$userId, hash('sha256', $inviteToken)]);
            record_staff_activity((int) $admin['id'], 'staff.created', 'Created ' . $role . ' account #' . $userId);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof PDOException && $exception->getCode() === '23000') {
                $errors[] = 'That username or email is already registered.';
            } else {
                throw $exception;
            }
        }

        if (!$errors) {
            try {
                $inviteLink = app_absolute_url('reset_password.php?token=' . rawurlencode($inviteToken));
                $safeName = e($fullName);
                $safeLink = e($inviteLink);
                $safeRole = e(ucfirst($role));
                $html = '<p>Hello ' . $safeName . ',</p><p>An Edu Library administrator created a ' . $safeRole . ' account for you. Use the secure link below to set your password and sign in.</p><p style="margin:22px 0"><a href="' . $safeLink . '" style="display:inline-block;padding:13px 22px;border-radius:8px;background-color:#e97150;color:#ffffff;font-weight:bold;text-decoration:none">Set up your account</a></p><p style="color:#6c756f;font-size:13px">This one-time link expires in one hour. If you were not expecting this invitation, contact the library team.</p>';
                $plain = "Hello " . $fullName . ",\n\nAn Edu Library administrator created a " . ucfirst($role) . " account for you. Set your password using this one-time link (expires in one hour):\n" . $inviteLink;
                send_brevo_email($email, $fullName, 'Set up your Edu Library staff account', $html, $plain);
                set_flash('success', ucfirst($role) . ' account created. A password setup link was emailed to ' . $email . '.');
            } catch (Throwable $exception) {
                error_log('Edu Library staff invitation email failed: ' . $exception->getMessage());
                set_flash('error', ucfirst($role) . ' account created, but the invitation email failed. Fix email/link settings, then ask the user to request a reset link after 15 minutes.');
            }
            redirect('users.php');
        }
    }
}

$staffQuery = db()->query(
    "SELECT full_name, username, email, role, created_at
     FROM users WHERE role IN ('librarian', 'administrator')
     ORDER BY CASE role WHEN 'administrator' THEN 0 ELSE 1 END, full_name"
);
$staffAccounts = $staffQuery->fetchAll();
$pageTitle = 'Staff accounts | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Administrator tools</p><h1>Staff accounts</h1><p class="muted">Register library staff and send them a secure link to set their password.</p></div><a class="button button-light" href="index.php">← Staff dashboard</a></div>
    <div class="staff-account-layout">
        <section class="panel staff-registration-panel">
            <div class="panel-heading"><div><h2>Register a staff member</h2><p class="muted">Only administrators can create staff accounts.</p></div></div>
            <div class="notice notice-info">The staff member receives a one-time password setup link that expires in one hour. Their account is not activated with a password chosen by the administrator.</div>
            <?php if ($errors): ?><div class="notice notice-error"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label>Full name<input name="full_name" value="<?= e($fullName) ?>" maxlength="120" autocomplete="name" required></label>
                <label>Username<input name="username" value="<?= e($username) ?>" minlength="3" maxlength="40" autocomplete="username" required></label>
                <label>Email address<input type="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="email" required></label>
                <label>Staff role<select name="role" required><option value="librarian" <?= $role === 'librarian' ? 'selected' : '' ?>>Librarian</option><option value="administrator" <?= $role === 'administrator' ? 'selected' : '' ?>>Administrator</option></select></label>
                <button class="button button-primary full-button" type="submit">Create staff account <span>→</span></button>
            </form>
        </section>
        <section class="panel staff-directory-panel">
            <div class="panel-heading"><div><h2>Current staff</h2><p class="muted"><?= count($staffAccounts) ?> staff account<?= count($staffAccounts) === 1 ? '' : 's' ?></p></div></div>
            <?php if (!$staffAccounts): ?>
                <div class="empty-state"><h3>No staff accounts yet.</h3></div>
            <?php else: ?>
                <div class="table-wrap"><table class="staff-account-table"><thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Added</th></tr></thead><tbody>
                    <?php foreach ($staffAccounts as $staffAccount): ?>
                        <tr><td><strong><?= e($staffAccount['full_name']) ?></strong></td><td><?= e($staffAccount['username']) ?></td><td><a href="mailto:<?= e($staffAccount['email']) ?>"><?= e($staffAccount['email']) ?></a></td><td><span class="staff-role-badge staff-role-<?= e($staffAccount['role']) ?>"><?= e(ucfirst($staffAccount['role'])) ?></span></td><td><?= e(date('M j, Y', strtotime($staffAccount['created_at']))) ?></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
