<?php
/**
 * date_edit.php
 * Edycja istniejącej randki. Te same pola co przy dodawaniu.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    redirect('dates.php');
}

// Wczytaj bieżące dane.
$stmt = $pdo->prepare('SELECT * FROM dates WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$date = $stmt->fetch();
if (!$date) {
    redirect('dates.php');
}

$errors = [];
$values = [
    'title'       => $date['title'],
    'description' => $date['description'] ?? '',
    'location'    => $date['location'] ?? '',
    // Do <input datetime-local> potrzebny format Y-m-d\TH:i
    'date_time'   => date('Y-m-d\TH:i', strtotime($date['date_time'])),
    'idea_id'     => $date['idea_id'] !== null ? (string) $date['idea_id'] : '',
    'status'      => $date['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $values['title']       = trim((string) ($_POST['title'] ?? ''));
    $values['description'] = trim((string) ($_POST['description'] ?? ''));
    $values['location']    = trim((string) ($_POST['location'] ?? ''));
    $values['date_time']   = trim((string) ($_POST['date_time'] ?? ''));
    $values['idea_id']     = trim((string) ($_POST['idea_id'] ?? ''));
    $values['status']      = (string) ($_POST['status'] ?? 'planned');

    if ($values['title'] === '') {
        $errors[] = 'Podaj tytuł randki.';
    }
    $ts = strtotime($values['date_time']);
    $mysqlDateTime = $ts ? date('Y-m-d H:i:s', $ts) : null;
    if ($mysqlDateTime === null) {
        $errors[] = 'Podaj poprawny termin randki.';
    }
    if (!in_array($values['status'], ['planned', 'done', 'cancelled'], true)) {
        $values['status'] = 'planned';
    }
    $ideaId = ($values['idea_id'] !== '' && ctype_digit($values['idea_id']))
        ? (int) $values['idea_id']
        : null;

    if (empty($errors)) {
        $upd = $pdo->prepare(
            'UPDATE dates SET idea_id = ?, title = ?, description = ?, location = ?, date_time = ?, status = ?
             WHERE id = ?'
        );
        $upd->execute([
            $ideaId,
            mb_substr($values['title'], 0, 100),
            $values['description'] !== '' ? $values['description'] : null,
            $values['location'] !== '' ? mb_substr($values['location'], 0, 255) : null,
            $mysqlDateTime,
            $values['status'],
            $id,
        ]);
        redirect('date_detail.php?id=' . $id);
    }
}

$ideas = $pdo->query(
    'SELECT id, title, is_done FROM ideas ORDER BY is_done ASC, title ASC'
)->fetchAll();

$pageTitle = 'Edycja randki';
$activeNav = 'dates';
require __DIR__ . '/includes/header.php';
?>

<a class="link-back" href="date_detail.php?id=<?= $id ?>"><?= icon('back') ?>Wróć</a>
<h1>Edytuj randkę</h1>

<?php foreach ($errors as $err): ?>
    <div class="alert alert--error"><?= e($err) ?></div>
<?php endforeach; ?>

<form method="post" action="date_edit.php?id=<?= $id ?>" class="card form">
    <?= csrf_field() ?>

    <label class="form__label" for="title">Tytuł *</label>
    <input class="form__input" type="text" id="title" name="title" maxlength="100"
           value="<?= e($values['title']) ?>" required>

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

    <label class="form__label" for="description">Opis / notatki</label>
    <textarea class="form__textarea" id="description" name="description"><?= e($values['description']) ?></textarea>

    <div class="form__actions">
        <a class="btn btn--ghost" href="date_detail.php?id=<?= $id ?>">Anuluj</a>
        <button class="btn btn--primary" type="submit">Zapisz zmiany</button>
    </div>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
