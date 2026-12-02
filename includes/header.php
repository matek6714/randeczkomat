<?php
/**
 * includes/header.php
 * Wspólny <head> + górny pasek. Przed dołączeniem ustaw:
 *   $pageTitle  — tytuł karty,
 *   $activeNav  — aktywna zakładka dolnego menu (home/dates/ideas),
 *   $bare       — true = bez paska i <main> (logowanie, kreator),
 *   $bodyClass  — opcjonalna klasa <body>.
 */

declare(strict_types=1);

$pageTitle = $pageTitle ?? 'Randeczkomat';
$activeNav = $activeNav ?? '';
$bare = $bare ?? false;
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <!-- viewport-fit=cover → poprawne marginesy przy notchu/Dynamic Island iPhone -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#f4a3c0">
    <!-- CSRF token dla żądań AJAX (czytany przez app.js) -->
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · Randeczkomat</title>

    <!-- PWA: instalacja na ekranie głównym telefonu -->
    <link rel="manifest" href="manifest.json">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Randeczkomat">
    <link rel="icon" type="image/svg+xml" href="assets/img/heart.svg">
    <link rel="apple-touch-icon" href="assets/img/icon-180.png">

    <!-- Czcionki: Quicksand (UI, gładka i zaokrąglona) + Dancing Script (logo) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Quicksand:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body<?= isset($bodyClass) ? ' class="' . e($bodyClass) . '"' : '' ?>>
<?= heart_svg_defs() ?>
<?php if (!$bare): ?>
<header class="topbar">
    <a href="index.php" class="topbar__brand"><?= heart_svg('topbar__heart') ?> Randeczkomat</a>
    <?php if (function_exists('is_logged_in') && is_logged_in()): ?>
        <span class="topbar__user"><?= e(current_display_name()) ?></span>
    <?php endif; ?>
</header>

<main class="content">
<?php endif; ?>
