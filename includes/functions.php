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

const HEART_PATH = 'M12 21C12 21 3 15.5 3 9.5 3 6.5 5.2 4.5 7.8 4.5 9.6 4.5 11.1 5.5 12 7 12.9 5.5 14.4 4.5 16.2 4.5 18.8 4.5 21 6.5 21 9.5 21 15.5 12 21 12 21Z';

/** Pełne serce (logo) — kolor z CSS przez currentColor. */
function heart_svg(string $class = 'heart'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" aria-hidden="true">'
         . '<path fill="currentColor" d="' . HEART_PATH . '"/></svg>';
}

/** Cienka ikona liniowa (jedyny rodzaj ikon w interfejsie). */
function icon(string $name, string $class = 'ico'): string
{
    static $paths = [
        'home'     => 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
        'calendar' => 'M6 5h12a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3zM3 10h18M8 3v4M16 3v4',
        'add'      => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 8v8M8 12h8',
        'plus'     => 'M12 5v14M5 12h14',
        'bulb'     => 'M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.4 1 1.1 1 1.8V16h5v-.3c0-.7.4-1.4 1-1.8A6 6 0 0 0 12 3z',
        'logout'   => 'M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3M16 17l5-5-5-5M21 12H9',
        'pencil'   => 'M4 20h4L18.5 9.5a2.8 2.8 0 0 0-4-4L4 16v4zM13.5 6.5l4 4',
        'trash'    => 'M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3',
        'pin'      => 'M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21zM12 7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
        'clock'    => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
        'photo'    => 'M15 8h.01M12.5 21H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3v6.5M3 16l5-5c.9-.9 2.1-.9 3 0l4 4M14 14l1-1c.7-.7 1.6-.8 2.4-.4M16 19h6M19 16v6',
        'left'     => 'M15 6l-6 6 6 6',
        'right'    => 'M9 6l6 6-6 6',
        'back'     => 'M19 12H5M11 18l-6-6 6-6',
        'x'        => 'M18 6 6 18M6 6l12 12',
        'heart'    => HEART_PATH,
    ];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" aria-hidden="true"><path d="'
         . ($paths[$name] ?? '') . '"/></svg>';
}

/** Polska odmiana: 1 randka, 2 randki, 5 randek. */
function plural_pl(int $n, string $one, string $few, string $many): string
{
    if ($n === 1) {
        return $one;
    }
    $mod10 = $n % 10;
    $mod100 = $n % 100;
    return ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) ? $few : $many;
}

/** „środa, 3 grudnia" (rok tylko gdy inny niż bieżący). */
function format_day_pl(int $ts): string
{
    static $days = ['niedziela', 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota'];
    static $months = [1 => 'stycznia', 'lutego', 'marca', 'kwietnia', 'maja', 'czerwca',
        'lipca', 'sierpnia', 'września', 'października', 'listopada', 'grudnia'];
    $out = $days[(int) date('w', $ts)] . ', ' . date('j', $ts) . ' ' . $months[(int) date('n', $ts)];
    return date('Y', $ts) === date('Y') ? $out : $out . ' ' . date('Y', $ts);
}

/** Termin względem dziś: „dziś, 16:00", „jutro, 18:00", „za 5 dni" albo pełna data. */
function format_relative_pl(string $mysqlDatetime): string
{
    $ts = strtotime($mysqlDatetime);
    $days = (int) round((strtotime(date('Y-m-d', $ts)) - strtotime(date('Y-m-d'))) / 86400);
    return match (true) {
        $days === 0 => 'dziś, ' . date('H:i', $ts),
        $days === 1 => 'jutro, ' . date('H:i', $ts),
        $days > 1 && $days < 7 => 'za ' . $days . ' dni',
        default => format_day_pl($ts),
    };
}
