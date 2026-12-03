# 💕 Randeczkomat

Prywatna aplikacja dla pary: planujecie randki w kalendarzu, zbieracie pomysły na wspólną listę i zapisujecie wspomnienia ze zdjęciami. Wrzucasz pliki na swój hosting, przechodzisz krótki kreator i macie własną apkę na telefonie (PWA). Bez kont w chmurze, bez reklam, wszystkie dane zostają na Twoim serwerze.

<p>
  <img src="docs/start.jpg" width="250" alt="Ekran startowy z najbliższą randką">
  <img src="docs/kalendarz.jpg" width="250" alt="Kalendarz randek">
  <img src="docs/randka.jpg" width="250" alt="Szczegóły randki ze zdjęciem">
</p>

## Co potrafi

- **Kalendarz** z kropkami w dniach z randką. Kliknięcie dnia pokazuje randki z tego dnia.
- **Randki**: tytuł, data, miejsce, opis i status (zaplanowana / odbyta / odwołana).
- **Wspomnienia**: zdjęcia dodawane od razu przy tworzeniu randki albo później. Podgląd na pełnym ekranie, wybór zdjęcia głównego. Telefon zmniejsza zdjęcia przed wysłaniem i usuwa z nich dane GPS.
- **Pomysły**: wspólna checklista z opcjonalną datą. Jednym przyciskiem robisz z pomysłu randkę.
- **Aplikacja na telefonie**: dodajesz ją do ekranu początkowego i otwiera się bez paska przeglądarki.
- **Dwa konta** (po jednym dla każdej osoby), zakładane w kreatorze przy pierwszym uruchomieniu.

## Wymagania

- PHP 8.0 lub nowszy z rozszerzeniami `pdo_mysql` i `fileinfo` (standard na hostingach)
- MySQL 5.7+ lub MariaDB 10.3+
- Apache (plik `.htaccess` jest w paczce) albo nginx (patrz [Bezpieczeństwo](#bezpieczeństwo))
- HTTPS (darmowy certyfikat Let's Encrypt włączysz w panelu hostingu)

## Instalacja

1. **Pobierz kod**: zielony przycisk *Code → Download ZIP* na GitHubie (albo `git clone`).
2. **Załóż pustą bazę MySQL** w panelu hostingu i zanotuj: host, nazwę bazy, użytkownika i hasło.
3. **Wgraj wszystkie pliki** (razem z ukrytym `.htaccess`) na serwer: do katalogu domeny lub subdomeny, np. `randki.twojadomena.pl`.
4. **Otwórz adres strony.** Uruchomi się kreator:
   - krok 1: dane bazy. Kreator sprawdzi połączenie i sam zapisze plik `.env`;
   - krok 2: imiona, loginy i hasła dla Was dwojga. Kreator utworzy tabele i konta.
5. Gotowe. Zaloguj się. Kreator blokuje się na stałe, gdy konta już istnieją.

Zrób kroki 3 i 4 od razu po sobie: dopóki kreator nie jest skończony, może go dokończyć każdy, kto wejdzie na stronę.

Jeśli serwer nie pozwala PHP zapisać pliku `.env`, kreator wyświetli jego treść. Utwórz wtedy plik `.env` ręcznie w głównym katalogu aplikacji i odśwież stronę. Wszystkie dostępne ustawienia są opisane w [`.env.example`](.env.example).

## Aplikacja na telefonie

- **iPhone** (Safari): *Udostępnij → Do ekranu początkowego*.
- **Android** (Chrome): *menu ⋮ → Zainstaluj aplikację* (lub *Dodaj do ekranu głównego*).

Logowanie jest zapamiętywane na 90 dni, więc nie trzeba co chwilę wpisywać hasła.

## Bezpieczeństwo

- Hasła są hashowane (`password_hash`), wszystkie zapytania idą przez prepared statements, formularze i zapytania AJAX mają token CSRF.
- Zdjęcia są sprawdzane po prawdziwym typie pliku (JPEG, PNG, WebP, max 5 MB) i zapisywane pod losowymi nazwami.
- `.htaccess` blokuje dostęp do `.env`, `config/`, `includes/`, plików `.sql`/`.md` i do skryptów w `uploads/`. **Na Apache wgraj go razem z resztą plików.**
- **nginx** nie czyta `.htaccess`. Dodaj do konfiguracji serwera (przed blokiem obsługującym `.php`):

  ```nginx
  location ~ /\.(?!well-known) { deny all; }
  location ~ ^/(config|includes)/ { deny all; }
  location ~ \.(sql|md)$ { deny all; }
  location ~ ^/uploads/.*\.(php\d?|phtml|phar)$ { deny all; }
  location ~ ^/uploads/.*/$ { deny all; }
  ```

- Zdjęcia nie są schowane za logowaniem. Mają długie, losowe adresy, których nie da się zgadnąć, ale ktoś, komu wyślesz bezpośredni link do zdjęcia, je zobaczy.

## Aktualizacja

Pobierz nową wersję i nadpisz pliki na serwerze. **Nie nadpisuj ani nie usuwaj** pliku `.env` ani folderu `uploads/`: tam są Wasze ustawienia i zdjęcia.

## Kopia zapasowa

1. Eksport bazy (np. w phpMyAdmin: *Eksport → Szybki → SQL*).
2. Pobranie folderu `uploads/dates/` (zdjęcia).

Na nowym serwerze: zaimportuj bazę, wgraj pliki i zdjęcia, a `.env` uzupełnij nowymi danymi bazy.

## Zmiana zapomnianego hasła

W aplikacji nie ma resetu hasła. Wygeneruj hash nowego hasła:

```bash
php -r "echo password_hash('nowe-haslo', PASSWORD_DEFAULT), PHP_EOL;"
```

i wklej go w phpMyAdmin do kolumny `password_hash` w tabeli `users`.

## Uruchomienie lokalnie

```bash
php -S localhost:8000
```

Potrzebujesz lokalnego MySQL (np. MAMP, XAMPP lub Homebrew). Pustą bazę utwórz sam, resztę zrobi kreator pod `http://localhost:8000`.

## Struktura

```
├── setup.php          kreator pierwszego uruchomienia
├── login.php, index.php, dates.php, date_*.php, ideas.php
├── api/               endpointy AJAX (upload zdjęć, odhaczanie pomysłów)
├── includes/          sesja, logowanie, CSRF, helpery, nagłówek i stopka
├── config/db.php      wczytywanie .env i połączenie PDO
├── assets/            CSS, JS, ikony
├── uploads/dates/     zdjęcia (poza repozytorium)
├── schema.sql         struktura bazy (używana przez kreator)
└── manifest.json      ustawienia PWA
```

Czysty PHP bez frameworka i bez zależności: nie potrzeba Composera ani npm.

## Licencja

[MIT](LICENSE)
