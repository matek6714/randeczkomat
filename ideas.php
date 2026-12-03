<?php
/**
 * ideas.php
 * Checklista wspólnych pomysłów na randki (CRUD).
 * Każdy pomysł może mieć opcjonalną proponowaną datę oraz przycisk
 * „Stwórz randkę", który przenosi do kreatora z prefillem (tytuł/opis/data)
 * i po zapisaniu oznacza pomysł jako zrobiony.
 * Odznaczanie „zrobione" działa przez AJAX (api/toggle_idea.php).
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$flash = '';
$flashType = 'success';

/** datetime-local → MySQL DATETIME lub null. */
function idea_normalize_date(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i:s', $ts) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $suggested = idea_normalize_date((string) ($_POST['suggested_date'] ?? ''));
        if ($title === '') {
            $flash = 'Podaj tytuł pomysłu.';
            $flashType = 'error';
        } else {
            $stmt = db()->prepare(
                'INSERT INTO ideas (title, description, suggested_date, created_by) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                mb_substr($title, 0, 100),
                $description !== '' ? $description : null,
                $suggested,
                current_user_id(),
            ]);
            redirect('ideas.php?added=1');
        }
    } elseif ($action === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $suggested = idea_normalize_date((string) ($_POST['suggested_date'] ?? ''));
        if ($id > 0 && $title !== '') {
            $stmt = db()->prepare('UPDATE ideas SET title = ?, description = ?, suggested_date = ? WHERE id = ?');
            $stmt->execute([
                mb_substr($title, 0, 100),
                $description !== '' ? $description : null,
                $suggested,
                $id,
            ]);
            redirect('ideas.php?edited=1');
        } else {
            $flash = 'Nieprawidłowe dane pomysłu.';
            $flashType = 'error';
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            db()->prepare('DELETE FROM ideas WHERE id = ?')->execute([$id]);
            redirect('ideas.php?deleted=1');
        }
    }
}

if (isset($_GET['added']))   { $flash = 'Dodano pomysł.'; }
if (isset($_GET['edited']))  { $flash = 'Zapisano zmiany.'; }
if (isset($_GET['deleted'])) { $flash = 'Usunięto pomysł.'; }

$ideas = db()->query(
    'SELECT id, title, description, suggested_date, is_done, created_at
     FROM ideas
     ORDER BY is_done ASC, created_at DESC'
)->fetchAll();

$todo = array_filter($ideas, static fn($i) => (int) $i['is_done'] === 0);
$done = array_filter($ideas, static fn($i) => (int) $i['is_done'] === 1);

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;

$pageTitle = 'Pomysły';
$activeNav = 'ideas';
require __DIR__ . '/includes/header.php';
?>

<h1>Pomysły</h1>

<?php if ($flash !== ''): ?>
    <div class="alert alert--<?= e($flashType) ?>"><?= e($flash) ?></div>
<?php endif; ?>

<!-- Formularz dodawania -->
<form method="post" action="ideas.php" class="idea-add">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <div class="idea-add__row">
        <input class="form__input" type="text" name="title" maxlength="100"
               placeholder="Nowy pomysł, np. wieczór planszówek" aria-label="Nowy pomysł" required>
        <button class="btn btn--primary btn--icon" type="submit" aria-label="Dodaj pomysł"><?= icon('plus') ?></button>
    </div>
    <details class="idea-add__more">
        <summary>Dodaj opis lub datę</summary>
        <textarea class="form__textarea" name="description" aria-label="Opis"
                  placeholder="Opis, szczegóły"></textarea>
        <label class="form__label" for="add_suggested">Proponowana data</label>
        <input class="form__input" type="datetime-local" id="add_suggested" name="suggested_date">
    </details>
</form>

<!-- Lista do zrobienia -->
<h2 class="section-head">Do zrobienia <span class="pill"><?= count($todo) ?></span></h2>
<?php if (empty($todo)): ?>
    <p class="muted">Brak pomysłów. Dodaj pierwszy powyżej.</p>
<?php else: ?>
    <ul class="idea-list">
        <?php foreach ($todo as $idea): ?><?= render_idea_item($idea, $editId); ?><?php endforeach; ?>
    </ul>
<?php endif; ?>

<!-- Lista zrobionych -->
<?php if (!empty($done)): ?>
    <h2 class="section-head">Zrobione <span class="pill"><?= count($done) ?></span></h2>
    <ul class="idea-list idea-list--done">
        <?php foreach ($done as $idea): ?><?= render_idea_item($idea, $editId); ?><?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php
require __DIR__ . '/includes/footer.php';

/** Renderuje pojedynczy element checklisty (widok lub formularz edycji). */
function render_idea_item(array $idea, int $editId): string
{
    $id = (int) $idea['id'];
    $isDone = (int) $idea['is_done'] === 1;
    $suggestedLocal = !empty($idea['suggested_date'])
        ? date('Y-m-d\TH:i', strtotime($idea['suggested_date']))
        : '';

    // Tryb edycji.
    if ($editId === $id) {
        ob_start(); ?>
        <li class="idea-item idea-item--editing">
            <form method="post" action="ideas.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input class="form__input" type="text" name="title" maxlength="100"
                       value="<?= e($idea['title']) ?>" required>
                <textarea class="form__textarea" name="description"
                          placeholder="Opis (opcjonalnie)"><?= e($idea['description'] ?? '') ?></textarea>
                <label class="form__label" for="edit_suggested_<?= $id ?>">Proponowana data (opcjonalnie)</label>
                <input class="form__input" type="datetime-local" id="edit_suggested_<?= $id ?>"
                       name="suggested_date" value="<?= e($suggestedLocal) ?>">
                <div class="idea-item__actions">
                    <a class="btn btn--ghost" href="ideas.php">Anuluj</a>
                    <button class="btn btn--primary" type="submit">Zapisz</button>
                </div>
            </form>
        </li>
        <?php return (string) ob_get_clean();
    }

    // Widok normalny.
    ob_start(); ?>
    <li class="idea-item<?= $isDone ? ' is-done' : '' ?>" data-id="<?= $id ?>">
        <label class="idea-item__check">
            <input type="checkbox" class="js-toggle-idea" data-id="<?= $id ?>" <?= $isDone ? 'checked' : '' ?>>
            <span class="idea-item__box"></span>
        </label>
        <div class="idea-item__body">
            <span class="idea-item__title"><?= e($idea['title']) ?></span>
            <?php if (!empty($idea['description'])): ?>
                <span class="idea-item__desc"><?= nl2br(e($idea['description'])) ?></span>
            <?php endif; ?>
            <?php if (!empty($idea['suggested_date'])): ?>
                <span class="idea-item__date"><?= icon('calendar') ?><?= e(format_datetime($idea['suggested_date'])) ?></span>
            <?php endif; ?>
            <?php if (!$isDone): ?>
                <a class="idea-item__create" href="date_add.php?from_idea=<?= $id ?>">Zaplanuj randkę</a>
            <?php endif; ?>
        </div>
        <div class="idea-item__menu">
            <a class="icon-btn" href="ideas.php?edit=<?= $id ?>" aria-label="Edytuj"><?= icon('pencil') ?></a>
            <form method="post" action="ideas.php" class="js-confirm" data-confirm="Usunąć ten pomysł?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="icon-btn" type="submit" aria-label="Usuń"><?= icon('trash') ?></button>
            </form>
        </div>
    </li>
    <?php return (string) ob_get_clean();
}
