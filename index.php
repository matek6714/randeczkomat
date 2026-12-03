<?php
/**
 * index.php — dashboard
 * Najbliższa randka (z odliczaniem), kolejne terminy, kilka pomysłów
 * oraz liczniki randek w miesiącu i wspomnień.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();

// Najbliższe zaplanowane randki (od teraz w przód) — „teraz" w strefie aplikacji, nie serwera MySQL.
$upcomingStmt = $pdo->prepare(
    "SELECT id, title, date_time, location
     FROM dates
     WHERE status = 'planned' AND date_time >= ?
     ORDER BY date_time ASC
     LIMIT 3"
);
$upcomingStmt->execute([date('Y-m-d H:i:s')]);
$upcoming = $upcomingStmt->fetchAll();
$next = array_shift($upcoming);

// Liczniki: randki w tym miesiącu (bez odwołanych) i wszystkie zdjęcia.
$monthStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM dates WHERE status <> 'cancelled' AND date_time >= ? AND date_time < ?"
);
$monthStmt->execute([date('Y-m-01 00:00:00'), date('Y-m-01 00:00:00', strtotime('first day of next month'))]);
$monthCount = (int) $monthStmt->fetchColumn();
$photoCount = (int) $pdo->query('SELECT COUNT(*) FROM date_photos')->fetchColumn();

$monthsLoc = [1 => 'styczniu', 'lutym', 'marcu', 'kwietniu', 'maju', 'czerwcu',
    'lipcu', 'sierpniu', 'wrześniu', 'październiku', 'listopadzie', 'grudniu'];

// Kilka pomysłów do zrobienia.
$todo = $pdo->query(
    'SELECT id, title FROM ideas WHERE is_done = 0 ORDER BY created_at DESC LIMIT 4'
)->fetchAll();

$todoCount = (int) $pdo->query('SELECT COUNT(*) FROM ideas WHERE is_done = 0')->fetchColumn();

$pageTitle = 'Start';
$activeNav = 'home';
require __DIR__ . '/includes/header.php';
?>

<h1 class="greeting">Cześć, <?= e(current_display_name()) ?></h1>
<p class="greeting__date"><?= e(format_day_pl(time())) ?></p>

<?php if ($next === null): ?>
    <div class="card empty">
        <p class="muted">Nie macie jeszcze zaplanowanej randki.</p>
        <a class="btn btn--primary" href="date_add.php">Zaplanuj randkę</a>
    </div>
<?php else: ?>
    <a class="next" href="date_detail.php?id=<?= (int) $next['id'] ?>">
        <span class="next__label">Najbliższa randka</span>
        <span class="next__when"><?= e(format_relative_pl($next['date_time'])) ?></span>
        <span class="next__title"><?= e($next['title']) ?></span>
        <span class="next__meta"><?= e(format_datetime($next['date_time'])) ?><?php if (!empty($next['location'])): ?> · <?= e($next['location']) ?><?php endif; ?></span>
    </a>
<?php endif; ?>

<div class="stats">
    <div class="stat"><span class="stat__num"><?= $monthCount ?></span>
        <span class="stat__label"><?= plural_pl($monthCount, 'randka', 'randki', 'randek') ?> w <?= $monthsLoc[(int) date('n')] ?></span></div>
    <div class="stat"><span class="stat__num"><?= $photoCount ?></span>
        <span class="stat__label"><?= plural_pl($photoCount, 'wspomnienie', 'wspomnienia', 'wspomnień') ?></span></div>
</div>

<?php if (!empty($upcoming)): ?>
    <h2 class="section-head">Wkrótce</h2>
    <ul class="rows">
        <?php foreach ($upcoming as $d): ?>
            <li><a class="row" href="date_detail.php?id=<?= (int) $d['id'] ?>">
                <span class="row__title"><?= e($d['title']) ?></span>
                <span class="row__meta"><?= e(format_relative_pl($d['date_time'])) ?></span>
            </a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<h2 class="section-head">Pomysły <span class="pill"><?= $todoCount ?></span>
    <a class="section-head__link" href="ideas.php">Wszystkie</a></h2>
<?php if (empty($todo)): ?>
    <p class="muted">Lista pomysłów jest pusta. <a href="ideas.php">Dodaj pierwszy</a></p>
<?php else: ?>
    <ul class="rows">
        <?php foreach ($todo as $i): ?>
            <li><a class="row" href="ideas.php"><span class="row__title"><?= e($i['title']) ?></span></a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
