<?php
/**
 * dates.php — Kalendarz randek
 * Widok miesięczny (tydzień = wiersz, dzień tygodnia = kolumna, poniedziałek pierwszy).
 * Strzałki przełączają miesiące. Dni z randką mają kropkę. Kliknięcie dnia
 * pokazuje listę randek z tego dnia (renderowaną w JS z danych osadzonych na stronie).
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();

// --- Który miesiąc pokazujemy (Y-m), domyślnie bieżący ---
$monthParam = (string) ($_GET['m'] ?? date('Y-m'));
$monthDt = DateTime::createFromFormat('!Y-m', $monthParam) ?: new DateTime('first day of this month');
$monthDt->modify('first day of this month');

$year  = (int) $monthDt->format('Y');
$month = (int) $monthDt->format('n');

$daysInMonth  = (int) $monthDt->format('t');
$firstWeekday = (int) $monthDt->format('N');      // 1=Pon … 7=Niedz
$leading      = $firstWeekday - 1;                 // puste komórki przed 1. dniem

// Zakres widocznej siatki (z „doklejkami" z sąsiednich miesięcy).
$totalCells = (int) (ceil(($leading + $daysInMonth) / 7) * 7);
$gridStart = (clone $monthDt)->modify('-' . $leading . ' days');
$gridEnd   = (clone $gridStart)->modify('+' . ($totalCells - 1) . ' days');

// Nawigacja.
$prevMonth = (clone $monthDt)->modify('-1 month')->format('Y-m');
$nextMonth = (clone $monthDt)->modify('+1 month')->format('Y-m');
$thisMonth = date('Y-m');

// --- Randki w widocznym zakresie + zdjęcie główne każdej ---
$stmt = $pdo->prepare(
    "SELECT d.id, d.title, d.date_time, d.status, d.location,
            (SELECT p.filepath FROM date_photos p
              WHERE p.date_id = d.id
              ORDER BY (p.id = d.main_photo_id) DESC, p.uploaded_at ASC, p.id ASC
              LIMIT 1) AS main_photo
     FROM dates d
     WHERE d.date_time >= ? AND d.date_time < ?
     ORDER BY d.date_time ASC"
);
$stmt->execute([
    $gridStart->format('Y-m-d 00:00:00'),
    (clone $gridEnd)->modify('+1 day')->format('Y-m-d 00:00:00'),
]);
$rows = $stmt->fetchAll();

// Grupowanie po dniu (Y-m-d) — do kropek i do JS.
$byDay = [];
foreach ($rows as $r) {
    $day = substr($r['date_time'], 0, 10);
    $byDay[$day][] = [
        'id'    => (int) $r['id'],
        'title' => $r['title'],
        'time'  => date('H:i', strtotime($r['date_time'])),
        'photo' => $r['main_photo'],       // ścieżka lub null
        'status'=> $r['status'],
        'place' => $r['location'],
    ];
}

$monthNames = [1=>'Styczeń','Luty','Marzec','Kwiecień','Maj','Czerwiec',
               'Lipiec','Sierpień','Wrzesień','Październik','Listopad','Grudzień'];
$today = date('Y-m-d');

$pageTitle = 'Randki';
$activeNav = 'dates';
require __DIR__ . '/includes/header.php';
?>

<div class="cal">
    <div class="cal__head">
        <a class="cal__nav" href="dates.php?m=<?= e($prevMonth) ?>" aria-label="Poprzedni miesiąc"><?= icon('left') ?></a>
        <h1 class="cal__title"><?= e($monthNames[$month]) ?> <span class="cal__year"><?= $year ?></span></h1>
        <a class="cal__nav" href="dates.php?m=<?= e($nextMonth) ?>" aria-label="Następny miesiąc"><?= icon('right') ?></a>
    </div>

    <?php if ($monthParam !== $thisMonth): ?>
        <a class="cal__today-link" href="dates.php?m=<?= e($thisMonth) ?>">Wróć do dziś</a>
    <?php endif; ?>

    <div class="cal__weekdays">
        <?php foreach (['Pn','Wt','Śr','Cz','Pt','So','Nd'] as $wd): ?>
            <span><?= $wd ?></span>
        <?php endforeach; ?>
    </div>

    <div class="cal__grid">
        <?php
        $cursor = clone $gridStart;
        for ($i = 0; $i < $totalCells; $i++):
            $dStr    = $cursor->format('Y-m-d');
            $dNum    = (int) $cursor->format('j');
            $inMonth = ((int) $cursor->format('n') === $month);
            $isToday = ($dStr === $today);
            $isPast  = ($dStr < $today);
            $hasDate = !empty($byDay[$dStr]);

            $classes = ['cal__day'];
            if (!$inMonth) { $classes[] = 'is-out'; }
            if ($isToday)  { $classes[] = 'is-today'; }
            elseif ($isPast) { $classes[] = 'is-past'; }
            if ($hasDate)  { $classes[] = 'has-date'; }
        ?>
            <button type="button"
                    class="<?= implode(' ', $classes) ?>"
                    data-date="<?= $dStr ?>"
                    <?= $hasDate ? '' : 'data-empty="1"' ?>>
                <span class="cal__num"><?= $dNum ?></span>
                <?php if ($hasDate): ?><span class="cal__dot"></span><?php endif; ?>
            </button>
        <?php
            $cursor->modify('+1 day');
        endfor;
        ?>
    </div>
</div>

<!-- Panel z listą randek wybranego dnia (wypełniany przez JS) -->
<section class="day-panel" id="dayPanel" hidden>
    <div class="day-panel__head">
        <h2 class="day-panel__title" id="dayPanelTitle"></h2>
        <a class="day-panel__add" id="dayPanelAdd" href="date_add.php"><?= icon('plus') ?>Randka</a>
    </div>
    <div id="dayPanelList" class="day-list"></div>
</section>

<!-- Dane kalendarza dla JS + szablon serca (domyślna ikona) -->
<script type="application/json" id="calData"><?= json_encode($byDay, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<template id="heartIconTpl"><?= icon('heart') ?></template>
<template id="chevIconTpl"><?= icon('right') ?></template>

<?php require __DIR__ . '/includes/footer.php'; ?>
