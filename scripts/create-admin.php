<?php
/**
 * Creates a panel administrator.
 *
 * Usage:
 *   php scripts/create-admin.php
 *   php scripts/create-admin.php --name="Jane Doe" --email=jane@example.com
 *
 * The password is always asked interactively (never pass it as an argument: it would end up
 * in the shell history). The admin enrolls an authenticator app (TOTP) on the first login.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Models\Account;

$options = getopt('', ['name:', 'email:']);

/**
 * Reads a line from STDIN, optionally without echo (passwords).
 */
function ask(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label);
    if ($hidden && DIRECTORY_SEPARATOR === '/') {
        shell_exec('stty -echo');
        $value = fgets(STDIN);
        shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    } else {
        $value = fgets(STDIN);
    }
    return trim((string) $value);
}

$name = $options['name'] ?? ask('Name: ');
$email = $options['email'] ?? ask('E-mail: ');
$password = ask('Password (min. 8 characters): ', true);
$confirm = ask('Confirm password: ', true);

$account = new Account();
$result = $account->addAccount($name, $email, $password, $confirm, 'admin');

if ($result['status'] !== 'success') {
    fwrite(STDERR, "Error: {$result['status-message']}" . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "Admin created (id {$result['account_id']}). Log in at " . App\Config::APP_URL . "/login" . PHP_EOL);
