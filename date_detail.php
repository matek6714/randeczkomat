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
    'planned'   => ['Zaplanowana', 'is-planned'],
    'done'      => ['Odbyta',      'is-done'],
    'cancelled' => ['Odwołana',    'is-cancelled'],
];
[$statusLabel, $statusCls] = $statusMap[$date['status']] ?? ['—', ''];

$pageTitle = $date['title'];
$activeNav = 'dates';
require __DIR__ . '/includes/header.php';
?>

<?php if (isset($_GET['created'])): ?>
    <div class="alert alert--success">Randka zapisana! 🎉</div>
<?php endif; ?>

<a class="link-back" href="dates.php">← Kalendarz</a>

<div class="card detail">
    <div class="detail__head">
        <span class="badge <?= $statusCls ?>"><?= e($statusLabel) ?></span>
        <div class="detail__tools">
            <a class="icon-btn" href="date_edit.php?id=<?= $id ?>" title="Edytuj">✏️</a>
            <form method="post" class="js-confirm" data-confirm="Usunąć randkę wraz ze zdjęciami?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <button class="icon-btn" type="submit" title="Usuń">🗑️</button>
            </form>
        </div>
    </div>

    <h1 class="detail__title"><?= e($date['title']) ?></h1>

    <?php if ($mainPhoto !== null): ?>
        <a class="detail__hero js-lightbox" href="<?= e($mainPhoto['filepath']) ?>">
            <img src="<?= e($mainPhoto['filepath']) ?>" alt="Zdjęcie główne randki">
        </a>
    <?php else: ?>
        <div class="detail__hero detail__hero--placeholder">
            <?= heart_svg('detail__hero-heart') ?>
        </div>
    <?php endif; ?>

    <ul class="detail__meta">
        <li><span class="detail__meta-ico">🗓️</span><?= e(format_datetime($date['date_time'])) ?></li>
        <?php if (!empty($date['location'])): ?>
            <li><span class="detail__meta-ico">📍</span><?= e($date['location']) ?></li>
        <?php endif; ?>
        <?php if (!empty($date['idea_title'])): ?>
            <li><span class="detail__meta-ico">💡</span>
                Z pomysłu: <a href="ideas.php"><?= e($date['idea_title']) ?></a></li>
        <?php endif; ?>
    </ul>

    <?php if (!empty($date['description'])): ?>
        <div class="detail__desc"><?= nl2br(e($date['description'])) ?></div>
    <?php endif; ?>

    <!-- Szybka zmiana statusu -->
    <div class="status-switch">
        <?php foreach ($statusMap as $key => [$lbl, $c]): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_status">
                <input type="hidden" name="status" value="<?= e($key) ?>">
                <button class="chip <?= $date['status'] === $key ? 'chip--active' : '' ?>"
                        type="submit"><?= e($lbl) ?></button>
            </form>
        <?php endforeach; ?>
    </div>
</div>

<!-- Galeria wspomnień -->
<div class="page-head">
    <h2>Wspomnienia <span class="pill" id="photoCount"><?= count($photos) ?></span></h2>
</div>

<!-- Upload zdjęć -->
<form class="uploader" id="uploadForm" data-date-id="<?= $id ?>">
    <input type="file" id="photoInput" name="photos[]" accept="image/jpeg,image/png,image/webp"
           multiple hidden>
    <label for="photoInput" class="uploader__drop" id="uploadDrop">
        <span class="uploader__icon">📷</span>
        <span class="uploader__text">Dodaj zdjęcia z randki</span>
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
                <span class="gallery__main-badge" title="Zdjęcie główne">★</span>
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
                <button type="submit" class="gallery__del-btn" title="Usuń zdjęcie">✕</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
<p class="muted gallery__empty" id="galleryEmpty" <?= empty($photos) ? '' : 'hidden' ?>>
    Nie ma jeszcze zdjęć z tej randki.
</p>

<?php require __DIR__ . '/includes/footer.php'; ?>
