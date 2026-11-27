<?php
/**
 * Removes the TOTP enrollment of a user (lost phone, new device...). On the next login the
 * user is asked to enroll an authenticator app again.
 *
 * Usage:
 *   php scripts/reset-2fa.php jane@example.com
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Models\Account;
use App\Models\TwoFactorApi;

$email = $argv[1] ?? '';
if ($email === '') {
    fwrite(STDERR, "Usage: php scripts/reset-2fa.php <email>" . PHP_EOL);
    exit(1);
}

$account = new Account();
$accountId = $account->getIdFromName($email);
if ($accountId === null) {
    fwrite(STDERR, "No enabled user with e-mail {$email}." . PHP_EOL);
    exit(1);
}

(new TwoFactorApi())->reset($accountId);
fwrite(STDOUT, "2FA reset for {$email}. The user will enroll a new authenticator app on the next login." . PHP_EOL);
