# Self-hosting

This guide installs Argos on a Linux server with Apache, MySQL/MariaDB and PostgreSQL. The commands are for Debian/Ubuntu; adapt the package names to your distribution.

- [Requirements](#requirements)
- [1. Get the code](#1-get-the-code)
- [2. Create the databases](#2-create-the-databases)
- [3. Configure](#3-configure)
- [4. Run the migrations](#4-run-the-migrations)
- [5. Create the first admin](#5-create-the-first-admin)
- [6. Configure Apache](#6-configure-apache)
- [7. Schedule the cron](#7-schedule-the-cron)
- [8. First login](#8-first-login)
- [Behind Cloudflare](#behind-cloudflare)
- [Backups](#backups)
- [Updating](#updating)
- [Troubleshooting](#troubleshooting)

## Requirements

| Component | Version |
|-----------|---------|
| PHP | 8.3 or newer, with `pdo_mysql`, `pdo_pgsql`, `mbstring`, `curl`, `json`, `openssl`, `sodium` (`intl` recommended) |
| Composer | 2.x |
| MySQL / MariaDB | MySQL 8 or MariaDB 10.6+ |
| PostgreSQL | 11 or newer (native partitioning with primary keys) |
| Web server | Apache 2.4 with `mod_rewrite` (`mod_headers` recommended) |

```bash
sudo apt install apache2 libapache2-mod-php8.3 php8.3-{mysql,pgsql,mbstring,curl,intl,xml} \
                 mariadb-server postgresql composer
sudo a2enmod rewrite headers
```

## 1. Get the code

```bash
cd /var/www
git clone https://github.com/blzbruno/argos-analytics.git argos
cd argos
composer install --no-dev --optimize-autoloader
```

## 2. Create the databases

MySQL / MariaDB:

```sql
CREATE DATABASE argos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'argos'@'localhost' IDENTIFIED BY 'a-strong-password';
GRANT ALL PRIVILEGES ON argos.* TO 'argos'@'localhost';
```

One migration creates two small SQL functions used by the session audit triggers. On servers with binary logging enabled, MySQL/MariaDB may refuse it; in that case, enable `log_bin_trust_function_creators` before migrating:

```sql
SET GLOBAL log_bin_trust_function_creators = 1;
```

PostgreSQL:

```bash
sudo -u postgres psql -c "CREATE USER argos WITH PASSWORD 'another-strong-password';"
sudo -u postgres psql -c "CREATE DATABASE argos OWNER argos;"
```

## 3. Configure

```bash
cp App/Config.example.php App/Config.php
```

Fill in `App/Config.php`. Every constant is described in [configuration.md](configuration.md). At minimum, set:

- `APP_URL`, the public URL, for example `https://analytics.example.com`;
- the `DB_*` and `PG_DB_*` credentials;
- `JWT_SECRET_KEY` and `CRON_TOKEN`, each generated with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`;
- the `SMTP_*` settings, used for password recovery.

## 4. Run the migrations

```bash
./vendor/bin/phinx migrate                    # MySQL / MariaDB
./vendor/bin/phinx migrate -c phinx-pg.php    # PostgreSQL
```

The PostgreSQL migrations create the partitioned `events` table, the partitions for the current and next month, and a default partition. Events for a month without a partition are kept in the default partition until the cron creates that month's partition.

## 5. Create the first admin

```bash
php scripts/create-admin.php
```

The script asks for name, e-mail and password. Create more users later in **Usuários** in the panel.

## 6. Configure Apache

The document root **must** be the `public/` directory. Everything else (configuration, source code, logs) stays outside the web root.

```apache
<VirtualHost *:443>
    ServerName analytics.example.com
    DocumentRoot /var/www/argos/public

    <Directory /var/www/argos/public>
        AllowOverride All
        Require all granted
    </Directory>

    # SSLEngine on, certificates… (e.g. certbot --apache)
</VirtualHost>
```

The application writes logs to `logs/`. Give the web server user write access:

```bash
mkdir -p logs && sudo chown -R www-data:www-data logs
```

Use HTTPS in production. The session cookie is marked `Secure` automatically when the request arrives over HTTPS, including behind a proxy that sends `X-Forwarded-Proto: https`.

## 7. Schedule the cron

One endpoint keeps the monthly partitions of `events` ready. Run it daily:

```cron
15 3 * * * curl -fsS -H "X-Cron-Token: YOUR_CRON_TOKEN" https://analytics.example.com/cronTrackingPartitions > /dev/null
```

It is idempotent: it creates the partitions of the current and next month when missing, and moves any rows stored in the default partition into them.

## 8. First login

1. Open `https://analytics.example.com/login` and sign in with the admin you created.
2. Scan the QR code with an authenticator app (Google Authenticator, 1Password, Authy, Bitwarden…) and type the 6-digit code.
3. Save the 8 recovery codes in a safe place. Each code works once if you lose the phone.
4. Create your first project in **Novo projeto**, copy the snippet into your site's `<head>` and add the funnel steps. See [sdk.md](sdk.md).

If a user loses access to the authenticator app and has no recovery codes left:

```bash
php scripts/reset-2fa.php jane@example.com
```

An admin can also click **Redefinir 2FA** on the user's page. Either way, the user enrolls again on the next login.

## Behind Cloudflare

Argos reads the real visitor IP from `CF-Connecting-IP` (then `X-Forwarded-For` and `X-Real-IP`). With Cloudflare's *IP Geolocation* / *Visitor location headers* enabled, it also stores country, city, continent, coordinates, postal code and timezone with every event. These properties can be used as breakdowns in the Insights builder.

Rate limiting of the public endpoints uses the same real IP.

## Backups

- MySQL/MariaDB: back up with your usual tool, for example `mysqldump --single-transaction argos`.
- PostgreSQL: run `scripts/backup-postgres.sh [destination]`. It reads the credentials from `App/Config.php` and writes a compressed `pg_dump -Fc` file. Without a destination, it writes to `backups/`, which is ignored by git.

## Updating

```bash
git pull
composer install --no-dev --optimize-autoloader
./vendor/bin/phinx migrate
./vendor/bin/phinx migrate -c phinx-pg.php
```

## Troubleshooting

| Symptom | Fix |
|---------|-----|
| `[Argos] App/Config.php not found` | Copy `App/Config.example.php` to `App/Config.php`. |
| `[Argos] App\Config::JWT_SECRET_KEY must be a random value…` | Generate the secrets as shown in step 3. |
| Every URL returns 404 | `mod_rewrite` is disabled or `AllowOverride` is not `All` for `public/`. |
| Events are not recorded and `/e/` returns 400 | The project is archived or the snippet uses an old public key. Copy the snippet again. |
| `This function has none of DETERMINISTIC…` while migrating | Enable `log_bin_trust_function_creators` (step 2). |
| Users are asked for 2FA after changing `JWT_SECRET_KEY` and the code is rejected | The TOTP secrets were encrypted with the old key. Reset 2FA with `scripts/reset-2fa.php`. |
| Detailed errors | Set `SHOW_ERRORS = true` temporarily, or read `logs/YYYY-MM-DD.txt`. |
