<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function app_root_path(): string
{
    return str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') ? '../' : '';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(403);
        exit('This form expired or could not be verified. Go back, refresh, and try again.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('error', 'Please log in to continue.');
        redirect(app_root_path() . 'login.php');
    }
    return $user;
}

function require_staff(): array
{
    $user = require_login();
    if (!in_array($user['role'], ['librarian', 'administrator'], true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
    return $user;
}

function require_administrator(): array
{
    $user = require_login();
    if (($user['role'] ?? '') !== 'administrator') {
        http_response_code(403);
        exit('Administrator access is required.');
    }
    return $user;
}

function record_staff_activity(int $actorId, string $action, string $summary): void
{
    if ($actorId < 1 || !preg_match('/^[a-z][a-z0-9_.-]{1,79}$/', $action) || $summary === '' || strlen($summary) > 255) {
        throw new InvalidArgumentException('Invalid staff activity record.');
    }

    $stmt = db()->prepare('INSERT INTO staff_activity (actor_id, action, summary) VALUES (?, ?, ?)');
    $stmt->execute([$actorId, $action, $summary]);
}

function is_staff(): bool
{
    $user = current_user();
    return $user !== null && in_array($user['role'], ['librarian', 'administrator'], true);
}
