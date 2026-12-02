<?php
/**
 * includes/auth.php
 * Autoryzacja: uruchamia sesję i chroni strony.
 * Dołączaj na SAMEJ GÓRZE każdej chronionej strony:
 *
 *   require_once __DIR__ . '/includes/auth.php';
 *   require_login();
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

app_session_start();

/* ------------------------------------------------------------------ */
/*  „Zapamiętaj mnie" — PWA na telefonie nie wylogowuje co chwilę.     */
/*  Ciasteczko: id.wygaśnięcie.podpis (HMAC z APP_SECRET + hash hasła, */
/*  więc zmiana hasła unieważnia wszystkie zapamiętane urządzenia).    */
/* ------------------------------------------------------------------ */
const REMEMBER_COOKIE = 'RANDECZKOMAT_RM';
const REMEMBER_DAYS = 90;

function remember_sign(int $id, int $expires, string $passwordHash): string
{
    return hash_hmac('sha256', $id . '|' . $expires . '|' . $passwordHash, (string) env('APP_SECRET'));
}

function remember_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Ustawia ciasteczko po udanym logowaniu (gdy jest APP_SECRET). */
function remember_me(array $user): void
{
    if (env('APP_SECRET') === null) {
        return;
    }
    $expires = time() + REMEMBER_DAYS * 86400;
    $id = (int) $user['id'];
    remember_cookie($id . '.' . $expires . '.' . remember_sign($id, $expires, $user['password_hash']), $expires);
}

/** Loguje z ciasteczka, gdy sesja wygasła (np. hosting czyści sesje po kilkudziesięciu minutach). */
function login_from_cookie(): void
{
    if (!empty($_SESSION['user_id']) || empty($_COOKIE[REMEMBER_COOKIE]) || env('APP_SECRET') === null) {
        return;
    }
    $parts = explode('.', (string) $_COOKIE[REMEMBER_COOKIE]);
    if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1]) || (int) $parts[1] < time()) {
        return;
    }
    $stmt = db()->prepare('SELECT id, username, password_hash, display_name FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $parts[0]]);
    $user = $stmt->fetch();
    if ($user && hash_equals(remember_sign((int) $user['id'], (int) $parts[1], $user['password_hash']), $parts[2])) {
        login_user($user);
    }
}

/** Czy użytkownik jest zalogowany. */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/** ID zalogowanego użytkownika (albo null). */
function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/** Nazwa wyświetlana zalogowanego użytkownika. */
function current_display_name(): string
{
    return (string) ($_SESSION['display_name'] ?? '');
}

/**
 * Wymusza zalogowanie. Brak sesji → redirect do login.php.
 * Woływane na początku każdej chronionej strony.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

/**
 * Loguje użytkownika po poprawnej weryfikacji hasła.
 * Regeneruje ID sesji (ochrona przed session fixation).
 */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']      = (int) $user['id'];
    $_SESSION['display_name'] = (string) $user['display_name'];
    $_SESSION['username']     = (string) $user['username'];
}

/** Wylogowuje, niszczy sesję i zapomina urządzenie. */
function logout_user(): void
{
    remember_cookie('', time() - 3600);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

// Po zdefiniowaniu stałych: spróbuj zalogować z ciasteczka „zapamiętaj mnie".
login_from_cookie();
