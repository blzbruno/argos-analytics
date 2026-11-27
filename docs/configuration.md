# Configuration

All settings are PHP constants in `App/Config.php`. Create the file from the template:

```bash
cp App/Config.example.php App/Config.php
```

`App/Config.php` is listed in `.gitignore`. Never commit it.

If the file is missing, or a required secret still has a placeholder value, Argos stops with a message that explains what to fix. The web panel, Phinx and the CLI scripts all behave this way.

## Application

| Constant      | Required | Example | Description |
|---------------|----------|---------|-------------|
| `APP_NAME`    | yes | `'Argos'` | Name shown in the panel, page titles, e-mails and authenticator apps. |
| `APP_URL`     | yes | `'https://analytics.example.com'` | Public URL of the installation, without a trailing slash. Used in password recovery links and as the JWT issuer. |
| `TIMEZONE`    | yes | `'America/Sao_Paulo'` | [PHP timezone](https://www.php.net/manual/en/timezones.php) used for dates in the panel. |
| `SHOW_ERRORS` | yes | `false` | `true` shows stack traces in the browser (development only). With `false`, errors go to `logs/YYYY-MM-DD.txt`. |

## MySQL / MariaDB

Stores panel users, projects, funnels, identified people and saved insights.

| Constant      | Example |
|---------------|---------|
| `DB_HOST`     | `'127.0.0.1'` |
| `DB_PORT`     | `3306` |
| `DB_NAME`     | `'argos'` |
| `DB_USER`     | `'argos'` |
| `DB_PASSWORD` | `'…'` |

## PostgreSQL

Stores every tracked event in the `events` table, partitioned by month. Requires PostgreSQL 11 or newer.

| Constant         | Example |
|------------------|---------|
| `PG_DB_HOST`     | `'127.0.0.1'` |
| `PG_DB_PORT`     | `5432` |
| `PG_DB_NAME`     | `'argos'` |
| `PG_DB_USER`     | `'argos'` |
| `PG_DB_PASSWORD` | `'…'` |

## Security

| Constant              | Required | Description |
|-----------------------|----------|-------------|
| `JWT_SECRET_KEY`      | yes | Signs the session JWT and encrypts the TOTP secrets of users. At least 32 random characters. Changing it logs everyone out **and** invalidates every 2FA enrollment (see `scripts/reset-2fa.php`). |
| `CRON_TOKEN`          | yes | Token required by the cron endpoints, in the `X-Cron-Token` header or the `?token=` query string. At least 32 random characters. |
| `TWO_FACTOR_REQUIRED` | yes | `true` makes every user enroll an authenticator app (TOTP) on the first login. With `false`, 2FA is optional, but users who already enrolled are still asked for the code. |

Generate random values with:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

## SMTP

Used only for password recovery e-mails.

| Constant          | Example | Description |
|-------------------|---------|-------------|
| `SMTP_HOST`       | `'smtp.example.com'` | |
| `SMTP_PORT`       | `587` | |
| `SMTP_SECURE`     | `'tls'` | `'tls'` (STARTTLS, usually port 587) or `'ssl'` (port 465). |
| `SMTP_USER`       | `'…'` | Leave empty for servers without authentication. |
| `SMTP_PASS`       | `'…'` | |
| `SMTP_FROM_EMAIL` | `'no-reply@example.com'` | Sender address. |
| `SMTP_FROM_NAME`  | `'Argos'` | Sender name. |
