<?php
/**
 * date_detail.php — Karta randki
 * Góra: tytuł + zdjęcie główne (pierwsze dodane lub wskazane ręcznie).
 * Dalej: opis, data, lokalizacja, status. Galeria z opcją „ustaw jako główne".
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    redirect('dates.php');
}

// --- Akcje POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'set_status') {
        $status = (string) ($_POST['status'] ?? '');
        if (in_array($status, ['planned', 'done', 'cancelled'], true)) {
            $pdo->prepare('UPDATE dates SET status = ? WHERE id = ?')->execute([$status, $id]);
        }
        redirect('date_detail.php?id=' . $id);

    } elseif ($action === 'set_main') {
        // Ustaw zdjęcie główne — tylko jeśli należy do tej randki.
        $photoId = (int) ($_POST['photo_id'] ?? 0);
        $q = $pdo->prepare('SELECT id FROM date_photos WHERE id = ? AND date_id = ? LIMIT 1');
        $q->execute([$photoId, $id]);
        if ($q->fetch()) {
            $pdo->prepare('UPDATE dates SET main_photo_id = ? WHERE id = ?')->execute([$photoId, $id]);
        }
        redirect('date_detail.php?id=' . $id);

    } elseif ($action === 'delete_photo') {
        $photoId = (int) ($_POST['photo_id'] ?? 0);
        if ($photoId > 0) {
            $q = $pdo->prepare('SELECT filepath FROM date_photos WHERE id = ? AND date_id = ? LIMIT 1');
            $q->execute([$photoId, $id]);
            $row = $q->fetch();
            if ($row) {
                $abs = __DIR__ . '/' . $row['filepath'];
                if (is_file($abs)) {
                    @unlink($abs);
                }
                $pdo->prepare('UPDATE dates SET main_photo_id = NULL WHERE id = ? AND main_photo_id = ?')
                    ->execute([$id, $photoId]);
                $pdo->prepare('DELETE FROM date_photos WHERE id = ?')->execute([$photoId]);
            }
        }
        redirect('date_detail.php?id=' . $id);

    } elseif ($action === 'delete') {
        $ph = $pdo->prepare('SELECT filepath FROM date_photos WHERE date_id = ?');
        $ph->execute([$id]);
        foreach ($ph->fetchAll() as $row) {
            $abs = __DIR__ . '/' . $row['filepath'];
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
        $pdo->prepare('DELETE FROM dates WHERE id = ?')->execute([$id]);
        redirect('dates.php?deleted=1');
    }
}

// --- Randka + powiązany pomysł ---
$stmt = $pdo->prepare(
    'SELECT d.*, i.title AS idea_title
     FROM dates d
     LEFT JOIN ideas i ON i.id = d.idea_id
     WHERE d.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$date = $stmt->fetch();

if (!$date) {
    http_response_code(404);
    $pageTitle = 'Nie znaleziono';
    require __DIR__ . '/includes/header.php';
    echo '<div class="card empty"><p class="muted">Nie znaleziono takiej randki.</p>'
       . '<a class="btn btn--primary" href="dates.php">Wróć do kalendarza</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// --- Zdjęcia + wyznaczenie głównego ---
$photos = $pdo->prepare('SELECT id, filepath FROM date_photos WHERE date_id = ? ORDER BY uploaded_at ASC, id ASC');
$photos->execute([$id]);
$photos = $photos->fetchAll();

$mainPhotoId = $date['main_photo_id'] !== null ? (int) $date['main_photo_id'] : 0;
$mainPhoto = null;
if (!empty($photos)) {
    foreach ($photos as $p) {
        if ((int) $p['id'] === $mainPhotoId) {
            $mainPhoto = $p;
            break;
        }
    }
    if ($mainPhoto === null) {
        $mainPhoto = $photos[0];          // fallback: pierwsze dodane
        $mainPhotoId = (int) $photos[0]['id'];
    }
}

$statusMap = [
    'planned'   => 'Zaplanowana',
    'done'      => 'Odbyta',
    'cancelled' => 'Odwołana',
];

$pageTitle = $date['title'];
$activeNav = 'dates';
require __DIR__ . '/includes/header.php';
?>

<?php if (isset($_GET['created'])): ?>
    <div class="alert alert--success">Randka zapisana.</div>
<?php endif; ?>

<div class="detail__bar">
    <a class="link-back" href="dates.php"><?= icon('back') ?>Kalendarz</a>
    <div class="detail__tools">
        <a class="icon-btn" href="date_edit.php?id=<?= $id ?>" aria-label="Edytuj"><?= icon('pencil') ?></a>
        <form method="post" class="js-confirm" data-confirm="Usunąć randkę wraz ze zdjęciami?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <button class="icon-btn" type="submit" aria-label="Usuń"><?= icon('trash') ?></button>
        </form>
    </div>
</div>

<?php if ($mainPhoto !== null): ?>
    <a class="detail__hero js-lightbox" href="<?= e($mainPhoto['filepath']) ?>">
        <img src="<?= e($mainPhoto['filepath']) ?>" alt="Zdjęcie główne randki">
    </a>
<?php endif; ?>

<h1 class="detail__title"><?= e($date['title']) ?></h1>

<ul class="detail__meta">
    <li><?= icon('calendar') ?><?= e(format_datetime($date['date_time'])) ?></li>
    <?php if (!empty($date['location'])): ?>
        <li><?= icon('pin') ?><?= e($date['location']) ?></li>
    <?php endif; ?>
    <?php if (!empty($date['idea_title'])): ?>
        <li><?= icon('bulb') ?><span>Z pomysłu: <a href="ideas.php"><?= e($date['idea_title']) ?></a></span></li>
    <?php endif; ?>
</ul>

<!-- Szybka zmiana statusu -->
<div class="segmented" role="group" aria-label="Status randki">
    <?php foreach ($statusMap as $key => $lbl): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_status">
            <input type="hidden" name="status" value="<?= e($key) ?>">
            <button class="segmented__btn<?= $date['status'] === $key ? ' is-active' : '' ?>" type="submit"
                    <?= $date['status'] === $key ? 'aria-pressed="true"' : '' ?>><?= e($lbl) ?></button>
        </form>
    <?php endforeach; ?>
</div>

<?php if (!empty($date['description'])): ?>
    <p class="detail__desc"><?= nl2br(e($date['description'])) ?></p>
<?php endif; ?>

<!-- Galeria wspomnień -->
<h2 class="section-head">Wspomnienia <span class="pill" id="photoCount"><?= count($photos) ?></span></h2>

<!-- Upload zdjęć -->
<form class="uploader" id="uploadForm" data-date-id="<?= $id ?>">
    <input type="file" id="photoInput" name="photos[]" accept="image/jpeg,image/png,image/webp"
           multiple hidden>
    <label for="photoInput" class="uploader__drop" id="uploadDrop">
        <?= icon('photo', 'ico uploader__icon') ?>
        <span class="uploader__text">Dodaj zdjęcia</span>
        <span class="uploader__hint">JPG, PNG lub WEBP · do 5 MB każde</span>
    </label>
    <div class="uploader__status" id="uploadStatus" hidden></div>
</form>

<div class="gallery" id="gallery" data-main-id="<?= $mainPhotoId ?>">
    <?php foreach ($photos as $ph):
        $isMain = ((int) $ph['id'] === $mainPhotoId); ?>
        <div class="gallery__item<?= $isMain ? ' is-main' : '' ?>" data-photo-id="<?= (int) $ph['id'] ?>">
            <a class="js-lightbox" href="<?= e($ph['filepath']) ?>">
                <img src="<?= e($ph['filepath']) ?>" alt="Zdjęcie z randki" loading="lazy">
            </a>
            <?php if ($isMain): ?>
                <span class="gallery__main-badge">Główne</span>
            <?php else: ?>
                <form method="post" class="gallery__setmain">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="set_main">
                    <input type="hidden" name="photo_id" value="<?= (int) $ph['id'] ?>">
                    <button type="submit" class="gallery__setmain-btn">Ustaw jako główne</button>
                </form>
            <?php endif; ?>
            <form method="post" class="gallery__del js-confirm" data-confirm="Usunąć to zdjęcie?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_photo">
                <input type="hidden" name="photo_id" value="<?= (int) $ph['id'] ?>">
                <button type="submit" class="gallery__del-btn" aria-label="Usuń zdjęcie"><?= icon('x') ?></button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
<p class="muted gallery__empty" id="galleryEmpty" <?= empty($photos) ? '' : 'hidden' ?>>
    Nie ma jeszcze zdjęć z tej randki.
</p>

<?php require __DIR__ . '/includes/footer.php'; ?>
