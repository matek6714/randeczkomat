<?php
/**
 * includes/functions.php
 * Wspólne helpery: sesja, CSRF, escaping (XSS), odpowiedzi JSON, walidacja uploadu.
 * Dołączany na początku każdej strony (przez auth.php lub bezpośrednio w api/).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

// „Dziś" w kalendarzu i porównania terminów liczymy w strefie pary, nie serwera.
date_default_timezone_set(env('APP_TIMEZONE', 'Europe/Warsaw'));

/** Czy żądanie przyszło po HTTPS (także za proxy, np. Cloudflare). */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * Startuje sesję z bezpiecznymi ustawieniami ciasteczka.
 * Po HTTPS ciasteczko jest „secure" automatycznie.
 */
function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,        // JS nie ma dostępu do ciasteczka sesji
        'samesite' => 'Lax',       // ochrona przed CSRF z innych domen
    ]);

    session_name('RANDKOWNIK_SID');
    session_start();
}

/** Czy aplikacja jest zainstalowana (jest .env, baza działa i istnieją konta). */
function app_installed(): bool
{
    if (!is_file(__DIR__ . '/../.env')) {
        return false;
    }
    try {
        return (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
    } catch (PDOException $e) {
        return false; // brak tabel → kreator
    }
}

/** Ścieżka do pliku statycznego z wersją — po aktualizacji telefon pobierze nowy CSS/JS. */
function asset(string $path): string
{
    return $path . '?v=' . (int) @filemtime(__DIR__ . '/../' . $path);
}

/**
 * htmlspecialchars — skrót do bezpiecznego wyświetlania danych użytkownika.
 * Używaj ZAWSZE przy echo danych z bazy / formularza.
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ------------------------------------------------------------------ */
/*  CSRF                                                               */
/* ------------------------------------------------------------------ */

/**
 * Zwraca token CSRF z sesji (generuje przy pierwszym wywołaniu).
 */
function csrf_token(): string
{
    app_session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Gotowe ukryte pole <input> do wstawienia w formularzu POST.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Weryfikuje token przysłany w żądaniu. Zwraca true/false.
 * Token szukany kolejno: POST['csrf_token'], nagłówek X-CSRF-Token (dla AJAX).
 */
function csrf_verify(): bool
{
    app_session_start();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }

    $sent = $_POST['csrf_token']
        ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    return is_string($sent) && hash_equals($sessionToken, $sent);
}

/**
 * Wymusza poprawny token CSRF — przerywa żądanie przy braku/niezgodności.
 * Dla zwykłych stron: 403. Dla API użyj json_fail() po csrf_verify().
 */
function require_csrf(): void
{
    if (!csrf_verify()) {
        http_response_code(403);
        exit('Nieprawidłowy token CSRF. Odśwież stronę i spróbuj ponownie.');
    }
}

/* ------------------------------------------------------------------ */
/*  Odpowiedzi JSON (dla api/)                                         */
/* ------------------------------------------------------------------ */

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_ok(array $data = []): void
{
    json_response(['ok' => true] + $data);
}

function json_fail(string $message, int $status = 400): void
{
    json_response(['ok' => false, 'error' => $message], $status);
}

/* ------------------------------------------------------------------ */
/*  Walidacja uploadu zdjęć                                            */
/* ------------------------------------------------------------------ */

/** Dozwolone typy MIME → rozszerzenie pliku. */
const ALLOWED_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

/** Maksymalny rozmiar pliku w bajtach (5 MB). */
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;

/**
 * Waliduje pojedynczy plik z $_FILES.
 * Zwraca ['ok'=>true,'ext'=>...,'mime'=>...] albo ['ok'=>false,'error'=>...].
 * MIME sprawdzany PRAWDZIWIE przez finfo_file (nie po rozszerzeniu ani nagłówku klienta).
 */
function validate_image_upload(array $file): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => 'Nieprawidłowe dane pliku.'];
    }

    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            return ['ok' => false, 'error' => 'Nie wybrano pliku.'];
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return ['ok' => false, 'error' => 'Plik jest za duży.'];
        default:
            return ['ok' => false, 'error' => 'Błąd uploadu (kod ' . $file['error'] . ').'];
    }

    if ($file['size'] > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'Plik przekracza limit 5 MB.'];
    }

    // Prawdziwy MIME z zawartości pliku.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!is_string($mime) || !isset(ALLOWED_IMAGE_TYPES[$mime])) {
        return ['ok' => false, 'error' => 'Dozwolone są tylko obrazy JPG, PNG i WEBP.'];
    }

    return ['ok' => true, 'ext' => ALLOWED_IMAGE_TYPES[$mime], 'mime' => $mime];
}

/**
 * Generuje unikalną, bezpieczną nazwę pliku dla zapisanego obrazu.
 */
function unique_filename(string $ext): string
{
    return uniqid('img_', true) . '.' . $ext;
}

/**
 * Zamienia $_FILES['photos'] (single lub multiple) na listę pojedynczych plików.
 */
function normalize_uploaded_files(array $input): array
{
    if (is_array($input['name'])) {
        $out = [];
        foreach ($input['name'] as $i => $name) {
            if (($input['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name'     => $name,
                'type'     => $input['type'][$i] ?? '',
                'tmp_name' => $input['tmp_name'][$i] ?? '',
                'error'    => $input['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size'     => $input['size'][$i] ?? 0,
            ];
        }
        return $out;
    }
    if (($input['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [];
    }
    return [$input];
}

/**
 * Waliduje i zapisuje wgrane zdjęcia do randki.
 * Wspólne dla api/upload_photo.php (AJAX) i date_add.php (przy tworzeniu).
 *
 * @param array $filesInput  wpis z $_FILES (np. $_FILES['photos'])
 * @return array{uploaded: array<int,array{id:int,filepath:string}>, errors: array<int,string>}
 */
function save_uploaded_photos(PDO $pdo, int $dateId, array $filesInput): array
{
    $files = normalize_uploaded_files($filesInput);
    $uploaded = [];
    $errors = [];
    if (empty($files)) {
        return ['uploaded' => $uploaded, 'errors' => $errors];
    }

    $relDir = 'uploads/dates/' . $dateId;
    $absDir = __DIR__ . '/../' . $relDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0775, true) && !is_dir($absDir)) {
        return ['uploaded' => [], 'errors' => ['Nie można utworzyć katalogu na zdjęcia.']];
    }

    $insert = $pdo->prepare(
        'INSERT INTO date_photos (date_id, filepath, uploaded_by) VALUES (?, ?, ?)'
    );

    foreach ($files as $file) {
        $check = validate_image_upload($file);
        if (!$check['ok']) {
            $errors[] = $check['error'];
            continue;
        }
        $filename = unique_filename($check['ext']);
        $relPath = $relDir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $absDir . '/' . $filename)) {
            $errors[] = 'Nie udało się zapisać pliku na serwerze.';
            continue;
        }
        $insert->execute([$dateId, $relPath, current_user_id()]);
        $uploaded[] = ['id' => (int) $pdo->lastInsertId(), 'filepath' => $relPath];
    }

    return ['uploaded' => $uploaded, 'errors' => $errors];
}

/* ------------------------------------------------------------------ */
/*  Drobne helpery                                                    */
/* ------------------------------------------------------------------ */

/** Bezpieczny redirect (kończy skrypt). */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Formatowanie daty randki do wyświetlenia (PL). */
function format_datetime(?string $mysqlDatetime): string
{
    if (!$mysqlDatetime) {
        return '';
    }
    $ts = strtotime($mysqlDatetime);
    return $ts ? date('d.m.Y, H:i', $ts) : e($mysqlDatetime);
}

/**
 * Serce jako inline SVG — domyślna ikona randki i element brandingu.
 * $class trafia do atrybutu class, dzięki czemu kolor/rozmiar sterujemy z CSS.
 * Wypełnienie korzysta z gradientu zdefiniowanego raz w heart_svg_defs().
 */
function heart_svg(string $class = 'heart'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" aria-hidden="true" '
         . 'xmlns="http://www.w3.org/2000/svg">'
         . '<path fill="url(#heartGrad)" d="M12 21C12 21 3 15.5 3 9.5 3 6.5 5.2 4.5 7.8 4.5 9.6 4.5 '
         . '11.1 5.5 12 7 12.9 5.5 14.4 4.5 16.2 4.5 18.8 4.5 21 6.5 21 9.5 21 15.5 12 21 12 21Z"/>'
         . '</svg>';
}

/**
 * Definicje gradientu dla serca — wstawić RAZ na stronie (np. w header.php).
 */
function heart_svg_defs(): string
{
    // Stałe kolory (paleta jest stała) — var() w atrybutach SVG bywa nieparsowane.
    return '<svg width="0" height="0" style="position:absolute" aria-hidden="true">'
         . '<defs><linearGradient id="heartGrad" x1="0" y1="0" x2="1" y2="1">'
         . '<stop offset="0%" stop-color="#f4a3c0"/>'
         . '<stop offset="100%" stop-color="#c9b6e4"/>'
         . '</linearGradient></defs></svg>';
}
