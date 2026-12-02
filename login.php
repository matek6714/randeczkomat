<?php
/**
 * login.php
 * Jedyny punkt logowania. Konta zakłada kreator (setup.php) przy pierwszym uruchomieniu.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

// Świeża instalacja → kreator.
if (!app_installed()) {
    redirect('setup.php');
}

// Zalogowany? Prosto na dashboard.
if (is_logged_in()) {
    redirect('index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Sesja wygasła. Odśwież stronę i spróbuj ponownie.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Podaj login i hasło.';
        } else {
            $stmt = db()->prepare('SELECT id, username, password_hash, display_name FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                login_user($user);
                remember_me($user);
                redirect('index.php');
            }
            sleep(1); // spowalnia zgadywanie haseł
            // Ten sam komunikat niezależnie czy zły login czy hasło (nie zdradzamy, co).
            $error = 'Nieprawidłowy login lub hasło.';
        }
    }
}

$pageTitle = 'Logowanie';
$bare = true;
$bodyClass = 'login-page';
require __DIR__ . '/includes/header.php';
?>
<div class="login-card">
    <div class="login-card__logo"><?= heart_svg('login-card__heart') ?></div>
    <h1 class="login-card__title">Randeczkomat</h1>
    <p class="login-card__subtitle">Wasze randki i wspomnienia w jednym miejscu.</p>

    <?php if (isset($_GET['welcome'])): ?>
        <div class="alert alert--success">Gotowe! Zaloguj się swoim kontem. 💕</div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert--error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" class="form" autocomplete="on">
        <?= csrf_field() ?>
        <label class="form__label" for="username">Login</label>
        <input class="form__input" type="text" id="username" name="username"
               value="<?= e($_POST['username'] ?? '') ?>"
               autocapitalize="none" autocomplete="username" required autofocus>

        <label class="form__label" for="password">Hasło</label>
        <input class="form__input" type="password" id="password" name="password"
               autocomplete="current-password" required>

        <button class="btn btn--primary btn--block" type="submit">Zaloguj się</button>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
