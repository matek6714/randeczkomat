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
<nav class="tabbar">
    <a href="index.php" class="tabbar__item<?= $activeNav === 'home' ? ' is-active' : '' ?>"><?= icon('home') ?>Start</a>
    <a href="dates.php" class="tabbar__item<?= $activeNav === 'dates' ? ' is-active' : '' ?>"><?= icon('calendar') ?>Randki</a>
    <a href="date_add.php" class="tabbar__item<?= $activeNav === 'add' ? ' is-active' : '' ?>"><?= icon('add') ?>Dodaj</a>
    <a href="ideas.php" class="tabbar__item<?= $activeNav === 'ideas' ? ' is-active' : '' ?>"><?= icon('bulb') ?>Pomysły</a>
</nav>
<?php endif; ?>

<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
</body>
</html>
