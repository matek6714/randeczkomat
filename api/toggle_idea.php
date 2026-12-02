<?php
/**
 * api/toggle_idea.php
 * AJAX (POST, JSON) — przełącza status is_done pomysłu.
 * Wejście:  id (int)  + token CSRF (nagłówek X-CSRF-Token lub pole csrf_token)
 * Wyjście:  {"ok":true,"id":..,"is_done":0|1}
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_fail('Metoda niedozwolona.', 405);
}
if (!is_logged_in()) {
    json_fail('Nie zalogowano.', 401);
}
if (!csrf_verify()) {
    json_fail('Nieprawidłowy token CSRF.', 403);
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    json_fail('Brak identyfikatora pomysłu.');
}

$pdo = db();

// Odczyt aktualnego stanu.
$stmt = $pdo->prepare('SELECT is_done FROM ideas WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) {
    json_fail('Nie znaleziono pomysłu.', 404);
}

$new = ((int) $row['is_done'] === 1) ? 0 : 1;

$upd = $pdo->prepare('UPDATE ideas SET is_done = ? WHERE id = ?');
$upd->execute([$new, $id]);

json_ok(['id' => $id, 'is_done' => $new]);
