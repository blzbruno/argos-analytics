<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * TOTP two-factor columns (App\Models\TwoFactorApi) for installations whose `accounts` table
 * predates CreateAccountsAndRecoveryTables. `created`/`modified` stay as the last columns.
 */
final class AddTwoFactorColumnsToAccounts extends AbstractMigration
{
    private const COLUMNS = [
        'totp_secret' => 'text DEFAULT NULL',
        'totp_enabled_at' => 'datetime DEFAULT NULL',
        'totp_recovery_codes' => 'text DEFAULT NULL',
        'totp_last_timestamp' => 'bigint DEFAULT NULL',
    ];

    public function up(): void
    {
        $table = $this->table('accounts');
        $after = 'account_enabled';
        foreach (self::COLUMNS as $column => $definition) {
            if (!$table->hasColumn($column)) {
                $this->execute("ALTER TABLE `accounts` ADD COLUMN `{$column}` {$definition} AFTER `{$after}`");
            }
            $after = $column;
        }
    }

    public function down(): void
    {
        $table = $this->table('accounts');
        foreach (array_reverse(array_keys(self::COLUMNS)) as $column) {
            if ($table->hasColumn($column)) {
                $this->execute("ALTER TABLE `accounts` DROP COLUMN `{$column}`");
            }
        }
    }
}
