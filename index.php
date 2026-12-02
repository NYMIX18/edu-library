<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
$pageTitle = 'Edu Library | Learn. Explore. Grow.';
require __DIR__ . '/includes/header.php';
?>
<main>
    <section class="app-hero">
        <div class="app-container hero-layout">
            <div>
                <p class="eyebrow">Knowledge starts here</p>
                <h1>Open a book.<br><em>Open a world.</em></h1>
                <p class="hero-lead">Discover books, learn something new, and keep your library journey in one simple place.</p>
                <div class="button-row">
                    <a class="button button-primary" href="<?= $user ? 'catalog.php' : 'register.php' ?>"><?= $user ? 'Browse the catalog' : 'Start exploring' ?> <span>→</span></a>
                    <?php if (!$user): ?><a class="button button-light" href="login.php">Log in</a><?php endif; ?>
                </div>
                <div class="hero-note"><span class="note-mark">✦</span> A welcoming library, for every curious mind.</div>
            </div>
            <div class="hero-picture">
                <img src="library_assistant.jpg" alt="Students learning together in a library">
                <div class="picture-label"><strong>Learn without limits</strong><span>Find your next favorite book</span></div>
            </div>
        </div>
    </section>
    <section class="app-container home-features" id="about">
        <div class="section-intro">
            <p class="eyebrow">About Edu Library</p>
            <h2>A place where <em>curiosity becomes capability.</em></h2>
            <p class="about-intro">Edu Library brings students and library staff together around learning. Find useful resources, discover new books, and keep borrowing simple with one easy-to-use system.</p>
        </div>
        <div class="feature-list">
            <article><span class="feature-symbol">▤</span><h3>Explore the collection</h3><p>Search books by title, author, or category and find useful resources for your studies.</p></article>
            <article><span class="feature-symbol">↗</span><h3>Borrow with ease</h3><p>Request available books and keep track of your borrowing history from your account.</p></article>
            <article><span class="feature-symbol">✦</span><h3>Library, organized</h3><p>Library staff can maintain the catalog and handle requests in one secure dashboard.</p></article>
        </div>
    </section>
    <section class="app-container contact-panel" id="contact">
        <div><p class="eyebrow">Need a hand?</p><h2>We’re here to help.</h2></div>
        <div class="contact-links"><a href="tel:0797583976">Call <strong>0797 583 976</strong></a><a href="mailto:Edulibrary@biz.com">Email <strong>Edulibrary@biz.com</strong></a></div>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
