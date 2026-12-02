<?php
/**
 * index.php — dashboard
 * Skrót: najbliższe zaplanowane randki + podgląd checklisty.
 * (Sekcja randek zyska pełnię w etapie modułu randek.)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();

// Najbliższe zaplanowane randki (od teraz w przód) — „teraz" w strefie aplikacji, nie serwera MySQL.
$upcomingStmt = $pdo->prepare(
    "SELECT id, title, date_time, status
     FROM dates
     WHERE status = 'planned' AND date_time >= ?
     ORDER BY date_time ASC
     LIMIT 3"
);
$upcomingStmt->execute([date('Y-m-d H:i:s')]);
$upcoming = $upcomingStmt->fetchAll();

// Kilka pomysłów do zrobienia.
$todo = $pdo->query(
    'SELECT id, title FROM ideas WHERE is_done = 0 ORDER BY created_at DESC LIMIT 4'
)->fetchAll();

$todoCount = (int) $pdo->query('SELECT COUNT(*) FROM ideas WHERE is_done = 0')->fetchColumn();

$pageTitle = 'Start';
$activeNav = 'home';
require __DIR__ . '/includes/header.php';
?>

<h1>Cześć, <?= e(current_display_name()) ?>! 👋</h1>

<h2>Najbliższe randki</h2>
<?php if (empty($upcoming)): ?>
    <div class="card empty">
        <p class="muted">Nie macie jeszcze zaplanowanej randki.</p>
        <a class="btn btn--primary" href="date_add.php">+ Zaplanuj randkę</a>
    </div>
<?php else: ?>
    <?php foreach ($upcoming as $d): ?>
        <a class="card date-mini" href="date_detail.php?id=<?= (int) $d['id'] ?>">
            <span class="date-mini__when"><?= e(format_datetime($d['date_time'])) ?></span>
            <span class="date-mini__title"><?= e($d['title']) ?></span>
        </a>
    <?php endforeach; ?>
    <a class="link-more" href="dates.php">Zobacz wszystkie randki →</a>
<?php endif; ?>

<h2>Pomysły do zrobienia <span class="pill"><?= $todoCount ?></span></h2>
<?php if (empty($todo)): ?>
    <div class="card empty">
        <p class="muted">Lista pomysłów jest pusta.</p>
        <a class="btn btn--primary" href="ideas.php">💡 Dodaj pomysł</a>
    </div>
<?php else: ?>
    <div class="card">
        <ul class="mini-list">
            <?php foreach ($todo as $i): ?>
                <li class="mini-list__item">💡 <?= e($i['title']) ?></li>
            <?php endforeach; ?>
        </ul>
        <a class="link-more" href="ideas.php">Cała checklista →</a>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
