<?php

namespace App;

/**
 * Argos configuration.
 *
 * Copy this file to App/Config.php and fill in the values:
 *
 *     cp App/Config.example.php App/Config.php
 *
 * App/Config.php is ignored by git — never commit it. Every constant is documented in
 * docs/configuration.md.
 */
class Config
{
    /* ------------------------------------------------------------------
     * Application
     * ------------------------------------------------------------------ */

    /**
     * Name shown in the panel, page titles, e-mails and authenticator apps.
     */
    const APP_NAME = 'Argos';

    /**
     * Public URL of this installation, without trailing slash. Required.
     * Used in password recovery links and as the JWT issuer.
     * Example: 'https://analytics.example.com'
     */
    const APP_URL = 'http://localhost';

    /**
     * PHP timezone used for dates in the panel and in reports.
     * List: https://www.php.net/manual/en/timezones.php
     */
    const TIMEZONE = 'America/Sao_Paulo';

    /**
     * Show detailed errors (stack traces) in the browser. Keep false in production:
     * errors are written to logs/YYYY-MM-DD.txt instead.
     */
    const SHOW_ERRORS = false;

    /* ------------------------------------------------------------------
     * MySQL / MariaDB — users, projects, funnels and identities
     * ------------------------------------------------------------------ */

    const DB_HOST = '127.0.0.1';
    const DB_PORT = 3306;
    const DB_NAME = 'argos';
    const DB_USER = 'argos';
    const DB_PASSWORD = '';

    /* ------------------------------------------------------------------
     * PostgreSQL (>= 11) — tracked events, partitioned by month
     * ------------------------------------------------------------------ */

    const PG_DB_HOST = '127.0.0.1';
    const PG_DB_PORT = 5432;
    const PG_DB_NAME = 'argos';
    const PG_DB_USER = 'argos';
    const PG_DB_PASSWORD = '';

    /* ------------------------------------------------------------------
     * Security
     * ------------------------------------------------------------------ */

    /**
     * Secret used to sign session JWTs and to encrypt TOTP secrets. Required, at least 32
     * random characters. Changing it logs everybody out and invalidates 2FA enrollments.
     * Generate with: php -r "echo bin2hex(random_bytes(32));"
     */
    const JWT_SECRET_KEY = 'change-me';

    /**
     * Token required by the cron endpoints (header X-Cron-Token or ?token=). Required, at
     * least 32 random characters.
     * Generate with: php -r "echo bin2hex(random_bytes(32));"
     */
    const CRON_TOKEN = 'change-me';

    /**
     * Require TOTP two-factor authentication (Google Authenticator, 1Password, Authy...) for
     * every user. When true, users enroll an authenticator app on their first login.
     * Users that already enrolled are always asked for the code, even if this is false.
     */
    const TWO_FACTOR_REQUIRED = true;

    /* ------------------------------------------------------------------
     * SMTP — password recovery e-mails
     * ------------------------------------------------------------------ */

    const SMTP_HOST = 'smtp.example.com';
    const SMTP_PORT = 587;
    /** 'tls' (STARTTLS, usually port 587) or 'ssl' (port 465). */
    const SMTP_SECURE = 'tls';
    /** Leave empty for servers without authentication. */
    const SMTP_USER = '';
    const SMTP_PASS = '';
    const SMTP_FROM_EMAIL = 'no-reply@example.com';
    const SMTP_FROM_NAME = 'Argos';
}
