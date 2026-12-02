<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
verify_csrf();
$bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);
if (!$bookId || $bookId < 1) {
    set_flash('error', 'Choose a valid book.');
    redirect('catalog.php');
}

$pdo = db();
$book = $pdo->prepare('SELECT id, title FROM books WHERE id = ?');
$book->execute([$bookId]);
$book = $book->fetch();
if (!$book) {
    set_flash('error', 'That book could not be found.');
    redirect('catalog.php');
}
$active = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE user_id = ? AND book_id = ? AND status IN ('pending', 'borrowed')");
$active->execute([$user['id'], $bookId]);
if ((int) $active->fetchColumn() > 0) {
    set_flash('error', 'You already have an active request or loan for this book.');
    redirect('catalog.php');
}
$insert = $pdo->prepare('INSERT INTO loans (user_id, book_id) VALUES (?, ?)');
$insert->execute([$user['id'], $bookId]);
set_flash('success', 'Your request for "' . $book['title'] . '" has been sent to library staff.');
redirect('dashboard.php');
