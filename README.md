# CarRental

Aplikacja internetowa do obsługi wynajmu pojazdów pomiędzy osobami prywatnymi
(Symfony 6.4, Doctrine ORM, MySQL, Twig, Bootstrap, Dompdf).

## Wymagania

- PHP 8.1 lub nowszy z rozszerzeniami `ctype`, `iconv`, `intl`, `mbstring`, `pdo_mysql`, `dom`, `gd`
- Composer 2
- MySQL 8 (lub Docker, zob. `compose.yaml`)

## Uruchomienie

```bash
composer install --no-scripts
cp .env.example .env
cp .env.example .env.local        # uzupełnij APP_SECRET i DATABASE_URL
docker compose up -d database     # opcjonalnie: baza z compose.yaml
php bin/console doctrine:migrations:migrate
php bin/console importmap:install
php -S 127.0.0.1:8000 -t public
```

## Konta demonstracyjne

Polecenie pyta o hasła i tworzy konto użytkownika, właściciela z dodanym autem oraz administratora.
Można je uruchomić ponownie, aby ustawić nowe hasła.

```bash
php bin/console app:create-demo-accounts
```

Konto z rolą `ROLE_SUPER_ADMIN` (dostęp do logów) tworzy `php bin/console app:create-admin`.

## Zadanie cykliczne

Kończy zaakceptowane rezerwacje, których termin zwrotu minął (`--dry-run` tylko je liczy):

```bash
php bin/console app:reservations:complete --notify
```

## Testy

Testy używają osobnej bazy z przyrostkiem `_test`.

```bash
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate --env=test --no-interaction
php bin/phpunit
```

Te same testy uruchamia GitHub Actions po każdym wypchnięciu zmian (`.github/workflows/tests.yml`),
na PHP 8.1 i MySQL 8.0. Na serwerze produkcyjnym testów się nie uruchamia.
