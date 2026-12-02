<?php
/**
 * config/db.php
 * Ładuje zmienne z .env i tworzy współdzielone połączenie PDO do MySQL.
 *
 * Użycie:  require_once __DIR__ . '/../config/db.php';  $pdo = db();
 *
 * Zasada: żadnych danych dostępowych na sztywno w kodzie — wszystko z .env.
 * Dzięki temu migracja na VPS = podmiana .env, bez ruszania kodu.
 */

declare(strict_types=1);

/**
 * Prosty parser pliku .env (KEY=VALUE, komentarze #, puste linie).
 * Wynik zapisuje do statycznej pamięci — czytany raz na request.
 */
function env(string $key, ?string $default = null): ?string
{
    static $vars = null;

    if ($vars === null) {
        $vars = [];
        $path = __DIR__ . '/../.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                $pos = strpos($line, '=');
                if ($pos === false) {
                    continue;
                }
                $name = trim(substr($line, 0, $pos));
                $value = trim(substr($line, $pos + 1));
                // Zdejmij ewentualne otaczające cudzysłowy.
                if (strlen($value) >= 2) {
                    $first = $value[0];
                    $last = $value[strlen($value) - 1];
                    if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                        $value = substr($value, 1, -1);
                    }
                }
                $vars[$name] = $value;
            }
        }
    }

    if (array_key_exists($key, $vars) && $vars[$key] !== '') {
        return $vars[$key];
    }
    return $default;
}

/**
 * Zwraca współdzielone połączenie PDO (singleton na request).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $name   = env('DB_NAME', 'randki_app');
    $user   = env('DB_USER', 'root');
    $pass   = env('DB_PASS', '');
    $socket = env('DB_SOCKET');

    // Gniazdo UNIX ma pierwszeństwo (typowe dla MAMP), inaczej host+port (TCP).
    if ($socket !== null && $socket !== '') {
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $name);
    } else {
        $host = env('DB_HOST', '127.0.0.1');
        $port = env('DB_PORT', '3306');
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // wyjątki zamiast cichych błędów
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,          // wygodne tablice asocjacyjne
        PDO::ATTR_EMULATE_PREPARES   => false,                     // prawdziwe prepared statements
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        // Nie ujawniamy szczegółów połączenia użytkownikowi.
        http_response_code(500);
        error_log('DB connection failed: ' . $e->getMessage());
        exit('Błąd połączenia z bazą danych. Popraw dane w pliku .env albo usuń go i otwórz setup.php.');
    }

    return $pdo;
}
