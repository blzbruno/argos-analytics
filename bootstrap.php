<?php

/**
 * Shared bootstrap for the web front controller, Phinx and CLI scripts: loads Composer and
 * validates that App/Config.php exists and does not use placeholder secrets.
 */

$autoload = __DIR__ . '/vendor/autoload.php';
$config = __DIR__ . '/App/Config.php';

$argosFail = static function (string $message): void {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "\n[Argos] " . $message . "\n\n");
    } else {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "[Argos] " . $message;
    }
    exit(1);
};

if (!is_file($autoload)) {
    $argosFail('Dependencies are missing. Run "composer install" in the project root.');
}
if (!is_file($config)) {
    $argosFail('App/Config.php not found. Copy App/Config.example.php to App/Config.php and fill it in (see docs/configuration.md).');
}

require $autoload;

foreach (['JWT_SECRET_KEY', 'CRON_TOKEN'] as $secret) {
    $value = (string) constant('App\\Config::' . $secret);
    if ($value === '' || $value === 'change-me' || strlen($value) < 32) {
        $argosFail("App\\Config::{$secret} must be a random value with at least 32 characters. Generate one with: php -r \"echo bin2hex(random_bytes(32));\"");
    }
}

date_default_timezone_set(App\Config::TIMEZONE);
