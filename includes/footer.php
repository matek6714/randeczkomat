<?php
/**
 * includes/footer.php
 * Zamyka <main>, renderuje dolną nawigację (mobile) i dołącza JS.
 * Wymaga ustawionego wcześniej $activeNav (z header.php).
 */

declare(strict_types=1);

$activeNav = $activeNav ?? '';
$isAuthed = function_exists('is_logged_in') && is_logged_in();
?>
<?php if (empty($bare)): ?>
</main>
<?php endif; ?>

<?php if ($isAuthed && empty($bare)): ?>
<?php $icon = static fn(string $d): string => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>'; ?>
<nav class="tabbar">
    <a href="index.php" class="tabbar__item<?= $activeNav === 'home' ? ' is-active' : '' ?>">
        <span class="tabbar__icon"><?= $icon('M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z') ?></span><span class="tabbar__label">Start</span>
    </a>
    <a href="dates.php" class="tabbar__item<?= $activeNav === 'dates' ? ' is-active' : '' ?>">
        <span class="tabbar__icon"><?= $icon('M6 5h12a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3zM3 10h18M8 3v4M16 3v4') ?></span><span class="tabbar__label">Randki</span>
    </a>
    <a href="date_add.php" class="tabbar__item tabbar__item--add">
        <span class="tabbar__icon"><?= $icon('M12 5v14M5 12h14') ?></span><span class="tabbar__label">Dodaj</span>
    </a>
    <a href="ideas.php" class="tabbar__item<?= $activeNav === 'ideas' ? ' is-active' : '' ?>">
        <span class="tabbar__icon"><?= $icon('M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.4 1 1.1 1 1.8V16h5v-.3c0-.7.4-1.4 1-1.8A6 6 0 0 0 12 3z') ?></span><span class="tabbar__label">Pomysły</span>
    </a>
    <a href="logout.php" class="tabbar__item">
        <span class="tabbar__icon"><?= $icon('M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3M16 17l5-5-5-5M21 12H9') ?></span><span class="tabbar__label">Wyloguj</span>
    </a>
</nav>
<?php endif; ?>

<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
