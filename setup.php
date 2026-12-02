<?php
/**
 * setup.php — kreator pierwszego uruchomienia.
 *  Krok 1: dane bazy → test połączenia → zapis .env (z wygenerowanym APP_SECRET).
 *  Krok 2: tabele (schema.sql) + dwa konta pary.
 * Gdy konta już istnieją, kreator jest zablokowany i przekierowuje do logowania.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if (app_installed()) {
    redirect('login.php');
}

$envPath = __DIR__ . '/.env';
$hasEnv = is_file($envPath);
$errors = [];
$manualEnv = '';

$checks = [
    'PHP 8.0 lub nowszy'              => PHP_VERSION_ID >= 80000,
    'Rozszerzenie PDO MySQL'          => extension_loaded('pdo_mysql'),
    'Rozszerzenie fileinfo'           => extension_loaded('fileinfo'),
    'Zapis w folderze uploads/dates'  => is_writable(__DIR__ . '/uploads/dates'),
];
$failed = array_keys(array_filter($checks, static fn($ok) => !$ok));

$form = [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '',
    'u1_username' => '', 'u1_name' => '', 'u2_username' => '', 'u2_name' => '',
];
foreach ($form as $k => $v) {
    $form[$k] = trim((string) ($_POST[$k] ?? $v));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (!$hasEnv) {
        // --- Krok 1: baza danych ---
        $cfg = [
            'DB_HOST' => $form['db_host'],
            'DB_PORT' => $form['db_port'],
            'DB_NAME' => $form['db_name'],
            'DB_USER' => $form['db_user'],
            'DB_PASS' => (string) ($_POST['db_pass'] ?? ''),
        ];
        try {
            new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['DB_HOST'], $cfg['DB_PORT'], $cfg['DB_NAME']),
                $cfg['DB_USER'],
                $cfg['DB_PASS'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $e) {
            $errors[] = 'Nie udało się połączyć z bazą: ' . $e->getMessage();
        }

        if (!$errors) {
            $cfg['APP_SECRET'] = bin2hex(random_bytes(32));
            $cfg['APP_TIMEZONE'] = 'Europe/Warsaw';
            $manualEnv = "# Randeczkomat — wygenerowane przez setup.php\n";
            foreach ($cfg as $key => $value) {
                // Cudzysłowy: hasła z #, spacjami itp. przechodzą bez zmian (parser zdejmuje tylko skrajne).
                $manualEnv .= $key . '="' . str_replace(["\r", "\n"], '', $value) . "\"\n";
            }
            if (@file_put_contents($envPath, $manualEnv, LOCK_EX) !== false) {
                @chmod($envPath, 0600);
                redirect('setup.php');
            }
            // Brak prawa zapisu — pokażemy treść do ręcznego utworzenia pliku.
        }
    } else {
        // --- Krok 2: tabele + konta ---
        $people = [];
        foreach ([1, 2] as $n) {
            $people[] = [
                'username' => $form["u{$n}_username"],
                'name'     => $form["u{$n}_name"],
                'password' => (string) ($_POST["u{$n}_password"] ?? ''),
            ];
        }
        foreach ($people as $i => $p) {
            $who = 'Osoba ' . ($i + 1);
            if ($p['username'] === '' || $p['name'] === '') {
                $errors[] = "{$who}: podaj login i imię.";
            }
            if (mb_strlen($p['password']) < 8) {
                $errors[] = "{$who}: hasło musi mieć co najmniej 8 znaków.";
            }
        }
        if (strcasecmp($people[0]['username'], $people[1]['username']) === 0) {
            $errors[] = 'Loginy muszą się od siebie różnić.';
        }

        if (!$errors) {
            $pdo = db();
            // Tabele (DDL robi niejawny commit, więc przed transakcją).
            $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/schema.sql'));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                $pdo->exec($statement);
            }

            $insert = $pdo->prepare('INSERT INTO users (username, password_hash, display_name) VALUES (?, ?, ?)');
            $pdo->beginTransaction();
            foreach ($people as $p) {
                $insert->execute([
                    mb_substr($p['username'], 0, 50),
                    password_hash($p['password'], PASSWORD_DEFAULT),
                    mb_substr($p['name'], 0, 50),
                ]);
            }
            $pdo->commit();
            redirect('login.php?welcome=1');
        }
    }
}

$pageTitle = 'Pierwsze uruchomienie';
$bare = true;
$bodyClass = 'login-page';
require __DIR__ . '/includes/header.php';
?>
<div class="login-card setup-card">
    <div class="login-card__logo"><?= heart_svg('login-card__heart') ?></div>
    <h1 class="login-card__title">Randeczkomat</h1>
    <p class="login-card__subtitle">
        Pierwsze uruchomienie · krok <?= $hasEnv ? '2 z 2: wasze konta' : '1 z 2: baza danych' ?>
    </p>

    <?php if ($failed): ?>
        <div class="alert alert--error">
            Serwer nie spełnia wymagań: <?= e(implode(', ', $failed)) ?>.
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert--error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if ($manualEnv !== '' && !$errors): ?>
        <div class="alert alert--error">
            Połączenie działa, ale nie mogę zapisać pliku <strong>.env</strong> (brak uprawnień).
            Utwórz go ręcznie w głównym folderze aplikacji z poniższą treścią i odśwież stronę.
        </div>
        <textarea class="form__textarea setup-env" readonly><?= e($manualEnv) ?></textarea>
    <?php elseif (!$hasEnv): ?>
        <form method="post" action="setup.php" class="form" autocomplete="off">
            <?= csrf_field() ?>
            <p class="muted setup-hint">Dane znajdziesz w panelu hostingu (sekcja „Bazy danych"). Bazę trzeba wcześniej założyć — może być pusta.</p>

            <label class="form__label" for="db_host">Host</label>
            <input class="form__input" id="db_host" name="db_host" value="<?= e($form['db_host']) ?>" required>

            <label class="form__label" for="db_port">Port</label>
            <input class="form__input" id="db_port" name="db_port" value="<?= e($form['db_port']) ?>" inputmode="numeric" required>

            <label class="form__label" for="db_name">Nazwa bazy</label>
            <input class="form__input" id="db_name" name="db_name" value="<?= e($form['db_name']) ?>" autocapitalize="none" required>

            <label class="form__label" for="db_user">Użytkownik bazy</label>
            <input class="form__input" id="db_user" name="db_user" value="<?= e($form['db_user']) ?>" autocapitalize="none" required>

            <label class="form__label" for="db_pass">Hasło do bazy</label>
            <input class="form__input" type="password" id="db_pass" name="db_pass">

            <button class="btn btn--primary btn--block" type="submit">Połącz i dalej</button>
        </form>
    <?php else: ?>
        <form method="post" action="setup.php" class="form">
            <?= csrf_field() ?>
            <?php foreach ([1, 2] as $n): ?>
                <fieldset class="setup-person">
                    <legend>Osoba <?= $n ?></legend>
                    <label class="form__label" for="u<?= $n ?>_name">Imię (wyświetlane)</label>
                    <input class="form__input" id="u<?= $n ?>_name" name="u<?= $n ?>_name"
                           value="<?= e($form["u{$n}_name"]) ?>" maxlength="50" required>

                    <label class="form__label" for="u<?= $n ?>_username">Login</label>
                    <input class="form__input" id="u<?= $n ?>_username" name="u<?= $n ?>_username"
                           value="<?= e($form["u{$n}_username"]) ?>" maxlength="50"
                           autocapitalize="none" autocomplete="off" required>

                    <label class="form__label" for="u<?= $n ?>_password">Hasło (min. 8 znaków)</label>
                    <input class="form__input" type="password" id="u<?= $n ?>_password" name="u<?= $n ?>_password"
                           minlength="8" autocomplete="new-password" required>
                </fieldset>
            <?php endforeach; ?>

            <button class="btn btn--primary btn--block" type="submit">Utwórz nasze konta 💕</button>
        </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
