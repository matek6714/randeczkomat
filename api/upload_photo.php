<?php
/**
 * api/upload_photo.php
 * AJAX upload zdjęć do randki. Obsługuje wiele plików naraz (input photos[]).
 *
 * Bezpieczeństwo:
 *  - CSRF (nagłówek X-CSRF-Token),
 *  - prawdziwy MIME przez finfo (validate_image_upload), nie po rozszerzeniu,
 *  - limit rozmiaru 5 MB / plik,
 *  - unikalna nazwa pliku (uniqid),
 *  - zapis do uploads/dates/{date_id}/, ścieżka do tabeli date_photos.
 *
 * Wyjście JSON: {"ok":true,"uploaded":[{id,filepath}],"errors":[...]}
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

$dateId = (int) ($_POST['date_id'] ?? 0);
if ($dateId <= 0) {
    json_fail('Brak identyfikatora randki.');
}

$pdo = db();

// Randka musi istnieć.
$chk = $pdo->prepare('SELECT id FROM dates WHERE id = ? LIMIT 1');
$chk->execute([$dateId]);
if (!$chk->fetch()) {
    json_fail('Nie znaleziono randki.', 404);
}

if (empty($_FILES['photos'])) {
    json_fail('Nie przesłano żadnego pliku.');
}

$result = save_uploaded_photos($pdo, $dateId, $_FILES['photos']);

if (empty($result['uploaded'])) {
    json_fail($result['errors'][0] ?? 'Nie udało się dodać zdjęć.', 422);
}

json_ok(['uploaded' => $result['uploaded'], 'errors' => $result['errors']]);
