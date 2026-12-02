<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
$staff = require_staff();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $author = trim((string) ($_POST['author'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $copies = filter_input(INPUT_POST, 'total_copies', FILTER_VALIDATE_INT);
        if ($title === '' || strlen($title) > 180) $errors[] = 'Enter a title of 1–180 characters.';
        if ($author === '' || strlen($author) > 140) $errors[] = 'Enter an author of 1–140 characters.';
        if ($category === '' || strlen($category) > 100) $errors[] = 'Enter a category of 1–100 characters.';
        if ($description === '') $errors[] = 'Enter a short description.';
        if (!$copies || $copies < 1 || $copies > 1000) $errors[] = 'Copies must be between 1 and 1,000.';
        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('INSERT INTO books (title, author, category, description, total_copies) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$title, $author, $category, $description, $copies]);
                record_staff_activity((int) $staff['id'], 'book.added', 'Added book #' . (int) $pdo->lastInsertId());
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            set_flash('success', 'Book added to the catalog.');
            redirect('books.php');
        }
    } elseif ($action === 'update-copies') {
        $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);
        $copies = filter_input(INPUT_POST, 'total_copies', FILTER_VALIDATE_INT);
        if (!$bookId || $bookId < 1 || $copies === false || $copies === null || $copies < 0 || $copies > 1000) {
            $errors[] = 'Choose a valid book and a stock count from 0 to 1,000.';
        } else {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $bookQuery = $pdo->prepare('SELECT id FROM books WHERE id = ? FOR UPDATE');
                $bookQuery->execute([$bookId]);
                if (!$bookQuery->fetch()) {
                    throw new DomainException('That book could not be found.');
                }
                $borrowedQuery = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE book_id = ? AND status = 'borrowed'");
                $borrowedQuery->execute([$bookId]);
                if ($copies < (int) $borrowedQuery->fetchColumn()) {
                    throw new DomainException('Stock cannot be lower than the number of copies currently checked out.');
                }
                $update = $pdo->prepare('UPDATE books SET total_copies = ? WHERE id = ?');
                $update->execute([$copies, $bookId]);
                record_staff_activity((int) $staff['id'], 'book.stock_updated', 'Updated stock for book #' . $bookId . ' to ' . $copies . ' copies');
                $pdo->commit();
                set_flash('success', 'Book stock updated.');
                redirect('books.php');
            } catch (DomainException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = $exception->getMessage();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }
    } elseif ($action === 'delete') {
        $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);
        if ($bookId) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('DELETE FROM books WHERE id = ?');
                $stmt->execute([$bookId]);
                if ($stmt->rowCount()) {
                    record_staff_activity((int) $staff['id'], 'book.removed', 'Removed book #' . $bookId);
                }
                $pdo->commit();
                set_flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Book removed.' : 'Book not found.');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($exception->getCode() !== '23000') throw $exception;
                set_flash('error', 'This book has borrowing history and cannot be deleted. You can leave it in the catalog instead.');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            redirect('books.php');
        }
        $errors[] = 'Choose a valid book.';
    } else {
        $errors[] = 'Invalid action.';
    }
}

$books = db()->query(
    'SELECT b.id, b.title, b.author, b.category, b.total_copies,
     COUNT(CASE WHEN l.status = "borrowed" THEN 1 END) AS checked_out,
     GREATEST(b.total_copies - COUNT(CASE WHEN l.status = "borrowed" THEN 1 END), 0) AS available_copies
     FROM books b LEFT JOIN loans l ON l.book_id = b.id
     GROUP BY b.id ORDER BY b.title'
)->fetchAll();
$pageTitle = 'Manage books | Edu Library';
require __DIR__ . '/../includes/header.php';
?>
<main class="app-container content-page">
    <div class="page-heading"><div><p class="eyebrow">Library collection</p><h1>Manage books</h1><p class="muted">Add new titles or review the collection and availability.</p></div><a class="button button-light" href="index.php">← Staff dashboard</a></div>
    <?php if ($errors): ?><div class="notice notice-error"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <section class="panel add-book-panel"><div class="panel-heading"><div><h2>Add a book</h2><p class="muted">New books appear immediately in the student catalog.</p></div></div>
        <form method="post" class="book-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add">
            <label>Title<input name="title" maxlength="180" required></label><label>Author<input name="author" maxlength="140" required></label><label>Category<input name="category" maxlength="100" required></label><label>Copies<input type="number" name="total_copies" min="1" max="1000" value="1" required></label><label class="wide-field">Description<textarea name="description" rows="2" required></textarea></label>
            <button class="button button-primary" type="submit">Add to catalog <span>→</span></button>
        </form>
    </section>
    <section class="panel"><div class="panel-heading"><div><h2>Current catalog</h2><p class="muted"><?= count($books) ?> title<?= count($books) === 1 ? '' : 's' ?></p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Title</th><th>Category</th><th>Total copies</th><th>Checked out</th><th>Available</th><th></th></tr></thead><tbody>
        <?php foreach ($books as $book): ?><tr><td><strong><?= e($book['title']) ?></strong><small>by <?= e($book['author']) ?></small></td><td><?= e($book['category']) ?></td><td><form method="post" class="stock-update-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update-copies"><input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>"><label class="sr-only" for="stock-<?= (int) $book['id'] ?>">Total copies for <?= e($book['title']) ?></label><input id="stock-<?= (int) $book['id'] ?>" type="number" name="total_copies" min="0" max="1000" value="<?= (int) $book['total_copies'] ?>" required><button class="small-action approve" type="submit">Save</button></form></td><td><?= (int) $book['checked_out'] ?></td><td><?= (int) $book['available_copies'] ?></td><td><form method="post" onsubmit="return confirm('Remove this book from the catalog?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="book_id" value="<?= (int) $book['id'] ?>"><button class="small-action reject" type="submit">Remove</button></form></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
