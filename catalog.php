<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();

$search = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT b.id, b.title, b.author, b.category, b.description, b.total_copies,
        (b.total_copies - COUNT(CASE WHEN l.status = "borrowed" THEN 1 END)) AS available_copies
        FROM books b LEFT JOIN loans l ON l.book_id = b.id';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE b.title LIKE ? OR b.author LIKE ? OR b.category LIKE ?';
    $term = '%' . $search . '%';
    $params = [$term, $term, $term];
}
$sql .= ' GROUP BY b.id ORDER BY b.title';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$books = $stmt->fetchAll();

$pageTitle = 'Book catalog | Edu Library';
require __DIR__ . '/includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">The collection</p><h1>Find your next read.</h1><p class="muted">Search by title, author, or subject.</p></div></div>
    <form class="search-form" method="get"><label class="sr-only" for="q">Search books</label><input id="q" name="q" value="<?= e($search) ?>" placeholder="Try a title, author, or category"><button class="button button-primary" type="submit">Search</button><?php if ($search !== ''): ?><a class="clear-search" href="catalog.php">Clear</a><?php endif; ?></form>
    <section class="borrowing-guide" aria-labelledby="borrowing-guide-title">
        <div class="borrowing-guide-heading"><div><h2 id="borrowing-guide-title">Borrowing, made simple</h2><p>Here’s what happens after you find a book.</p></div><span aria-hidden="true">📚</span></div>
        <div class="borrow-steps">
            <article class="borrow-step"><span>1</span><h3>Request an available copy</h3><p>Choose a title marked available. You can have one pending request or active loan per title.</p></article>
            <article class="borrow-step"><span>2</span><h3>Wait for staff approval</h3><p>Your request stays pending until library staff review it. It does not reserve a copy; staff confirm stock when approving.</p></article>
            <article class="borrow-step"><span>3</span><h3>Enjoy a 14-day loan</h3><p>The loan begins when approved. Check your account for the due date and return the book to staff to update its status.</p></article>
        </div>
        <p class="borrowing-note"><strong>Need more time or have an overdue question?</strong> Renewals and fine calculations are not available in the app; contact library staff for help.</p>
    </section>
    <?php if (!$books): ?><div class="empty-state panel"><h3>No matching books found.</h3><p>Try a different title, author, or category.</p></div><?php else: ?>
        <div class="book-grid">
        <?php foreach ($books as $book): ?>
            <article class="book-card">
                <div class="book-cover"><span><?= e(strtoupper(substr($book['category'], 0, 1))) ?></span><small><?= e($book['category']) ?></small></div>
                <div class="book-info"><h2><?= e($book['title']) ?></h2><p class="book-author">by <?= e($book['author']) ?></p><p><?= e($book['description']) ?></p>
                    <div class="book-actions"><span class="<?= (int) $book['available_copies'] > 0 ? 'available' : 'unavailable' ?>"><?= (int) $book['available_copies'] ?> available</span>
                    <?php if ((int) $book['available_copies'] > 0): ?><form action="borrow.php" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>"><button type="submit" class="text-button">Request book →</button></form><?php else: ?><span class="text-button disabled">Currently unavailable</span><?php endif; ?></div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
