<?php
/**
 * date_add.php
 * Formularz dodania nowej randki (wydarzenia).
 * Pola: tytuł, opis, lokalizacja, termin, powiązany pomysł, status.
 *
 * Prefill przez GET:
 *   ?date=YYYY-MM-DD           → ustawia termin (z kalendarza)
 *   ?from_idea=ID              → wczytuje pomysł: tytuł/opis/data; po zapisie
 *                                 wiąże randkę z pomysłem i oznacza go jako zrobiony
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();

$errors = [];
$values = [
    'title'       => '',
    'description' => '',
    'location'    => '',
    'date_time'   => '',
    'idea_id'     => '',
    'status'      => 'planned',
];

// „Stwórz randkę" z pomysłu — powiązanie oznaczane po zapisie.
$fromIdea = isset($_GET['from_idea']) ? (int) $_GET['from_idea'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $fromIdea = (int) ($_POST['from_idea'] ?? 0);

    $values['title']       = trim((string) ($_POST['title'] ?? ''));
    $values['description'] = trim((string) ($_POST['description'] ?? ''));
    $values['location']    = trim((string) ($_POST['location'] ?? ''));
    $values['date_time']   = trim((string) ($_POST['date_time'] ?? ''));
    $values['idea_id']     = trim((string) ($_POST['idea_id'] ?? ''));
    $values['status']      = (string) ($_POST['status'] ?? 'planned');

    if ($values['title'] === '') {
        $errors[] = 'Podaj tytuł randki.';
    }
    $mysqlDateTime = normalize_datetime_local($values['date_time']);
    if ($mysqlDateTime === null) {
        $errors[] = 'Podaj poprawny termin randki.';
    }
    if (!in_array($values['status'], ['planned', 'done', 'cancelled'], true)) {
        $values['status'] = 'planned';
    }

    // Powiązany pomysł: jawnie wybrany w select albo „z pomysłu".
    $ideaId = ($values['idea_id'] !== '' && ctype_digit($values['idea_id']))
        ? (int) $values['idea_id']
        : null;
    if ($ideaId === null && $fromIdea > 0) {
        $ideaId = $fromIdea;
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO dates (idea_id, title, description, location, date_time, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $ideaId,
            mb_substr($values['title'], 0, 100),
            $values['description'] !== '' ? $values['description'] : null,
            $values['location'] !== '' ? mb_substr($values['location'], 0, 255) : null,
            $mysqlDateTime,
            $values['status'],
            current_user_id(),
        ]);
        $newId = (int) $pdo->lastInsertId();

        // Zdjęcia dodane od razu w formularzu (opcjonalnie).
        if (!empty($_FILES['photos'])) {
            save_uploaded_photos($pdo, $newId, $_FILES['photos']);
        }

        // Randka powstała z pomysłu → oznacz pomysł jako zrobiony.
        if ($fromIdea > 0) {
            $pdo->prepare('UPDATE ideas SET is_done = 1 WHERE id = ?')->execute([$fromIdea]);
        }

        redirect('date_detail.php?id=' . $newId . '&created=1');
    }
} else {
    // --- Prefill z GET (pierwsze wejście na formularz) ---
    if ($fromIdea > 0) {
        $ideaStmt = $pdo->prepare('SELECT title, description, suggested_date FROM ideas WHERE id = ? LIMIT 1');
        $ideaStmt->execute([$fromIdea]);
        if ($idea = $ideaStmt->fetch()) {
            $values['title']       = (string) $idea['title'];
            $values['description'] = (string) ($idea['description'] ?? '');
            $values['idea_id']     = (string) $fromIdea;
            if (!empty($idea['suggested_date'])) {
                $values['date_time'] = date('Y-m-d\TH:i', strtotime($idea['suggested_date']));
            }
        } else {
            $fromIdea = 0;
        }
    }

    // Data z kalendarza (?date=YYYY-MM-DD) — jeśli nie ustawiono z pomysłu.
    if ($values['date_time'] === '' && isset($_GET['date'])) {
        $ts = strtotime((string) $_GET['date']);
        if ($ts) {
            $values['date_time'] = date('Y-m-d\T', $ts) . '18:00';
        }
    }
}

// Lista pomysłów do powiązania (niezrobione u góry).
$ideas = $pdo->query(
    'SELECT id, title, is_done FROM ideas ORDER BY is_done ASC, title ASC'
)->fetchAll();

$pageTitle = 'Nowa randka';
$activeNav = 'add';
require __DIR__ . '/includes/header.php';
?>

<a class="link-back" href="dates.php"><?= icon('back') ?>Kalendarz</a>
<h1>Nowa randka</h1>

<?php if ($fromIdea > 0): ?>
    <div class="alert alert--info">Tworzysz randkę z pomysłu. Po zapisie pomysł zostanie oznaczony jako zrobiony.</div>
<?php endif; ?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert--error"><?= e($err) ?></div>
<?php endforeach; ?>

<form method="post" action="date_add.php" class="card form" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="from_idea" value="<?= $fromIdea ?>">

    <label class="form__label" for="title">Tytuł *</label>
    <input class="form__input" type="text" id="title" name="title" maxlength="100"
           value="<?= e($values['title']) ?>" placeholder="np. Kolacja we włoskiej" required autofocus>

    <label class="form__label" for="date_time">Termin *</label>
    <input class="form__input" type="datetime-local" id="date_time" name="date_time"
           value="<?= e($values['date_time']) ?>" required>

    <label class="form__label" for="location">Lokalizacja (opcjonalnie)</label>
    <input class="form__input" type="text" id="location" name="location" maxlength="255"
           value="<?= e($values['location']) ?>" placeholder="np. ulubiona kawiarnia w centrum">

    <label class="form__label" for="idea_id">Powiązany pomysł (opcjonalnie)</label>
    <select class="form__select" id="idea_id" name="idea_id">
        <option value="">— brak —</option>
        <?php foreach ($ideas as $idea): ?>
            <option value="<?= (int) $idea['id'] ?>"
                <?= (string) $idea['id'] === $values['idea_id'] ? 'selected' : '' ?>>
                <?= e($idea['title']) ?><?= (int) $idea['is_done'] === 1 ? ' (zrobione)' : '' ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label class="form__label" for="status">Status</label>
    <select class="form__select" id="status" name="status">
        <option value="planned"   <?= $values['status'] === 'planned'   ? 'selected' : '' ?>>Zaplanowana</option>
        <option value="done"      <?= $values['status'] === 'done'      ? 'selected' : '' ?>>Odbyta</option>
        <option value="cancelled" <?= $values['status'] === 'cancelled' ? 'selected' : '' ?>>Odwołana</option>
    </select>

    <label class="form__label" for="description">Opis / notatki (opcjonalnie)</label>
    <textarea class="form__textarea" id="description" name="description"
              placeholder="Szczegóły, plan…"><?= e($values['description']) ?></textarea>

    <label class="form__label">Zdjęcia (opcjonalnie)</label>
    <label for="addPhotos" class="uploader__drop uploader__drop--inline">
        <?= icon('photo', 'ico uploader__icon') ?>
        <span class="uploader__text" id="addPhotosText">Dodaj zdjęcia od razu</span>
        <span class="uploader__hint">JPG, PNG lub WEBP · do 5 MB każde</span>
    </label>
    <input type="file" id="addPhotos" name="photos[]" accept="image/jpeg,image/png,image/webp"
           multiple hidden>

    <div class="form__actions">
        <a class="btn btn--ghost" href="dates.php">Anuluj</a>
        <button class="btn btn--primary" type="submit">Zapisz randkę</button>
    </div>
</form>

<?php
require __DIR__ . '/includes/footer.php';

/**
 * Zamienia wartość z <input type="datetime-local"> (Y-m-dTH:i) na MySQL DATETIME.
 * Zwraca null gdy pusto/niepoprawnie.
 */
function normalize_datetime_local(string $value): ?string
{
    if ($value === '') {
        return null;
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i:s', $ts) : null;
}
