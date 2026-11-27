<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Base authentication tables (`accounts`, `recuperacao`) so a fresh installation works with
 * `phinx migrate` alone. Its timestamp is earlier than CreateAccountSessionsJwt because that
 * table has a foreign key to `accounts`.
 *
 * Installations that already have these tables are left untouched (hasTable guards).
 */
final class CreateAccountsAndRecoveryTables extends AbstractMigration
{
    public function up(): void
    {
        if (!$this->hasTable('accounts')) {
            $this->execute("
                CREATE TABLE `accounts` (
                    `account_id` int unsigned NOT NULL AUTO_INCREMENT,
                    `account_name` varchar(255) NOT NULL,
                    `account_username` varchar(255) NOT NULL,
                    `account_phone` varchar(30) DEFAULT NULL,
                    `account_passwd` varchar(255) DEFAULT NULL,
                    `account_level` varchar(30) NOT NULL DEFAULT 'cliente',
                    `account_enabled` tinyint unsigned NOT NULL DEFAULT 1,
                    `totp_secret` text DEFAULT NULL,
                    `totp_enabled_at` datetime DEFAULT NULL,
                    `totp_recovery_codes` text DEFAULT NULL,
                    `totp_last_timestamp` bigint DEFAULT NULL,
                    `created` datetime DEFAULT CURRENT_TIMESTAMP,
                    `modified` datetime DEFAULT NULL,
                    PRIMARY KEY (`account_id`),
                    KEY `idx_accounts_username` (`account_username`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }

        if (!$this->hasTable('recuperacao')) {
            $this->execute("
                CREATE TABLE `recuperacao` (
                    `id` int NOT NULL AUTO_INCREMENT,
                    `account_id` int NOT NULL,
                    `key_access` varchar(250) NOT NULL,
                    `type` varchar(30) NOT NULL,
                    `date_expire` datetime DEFAULT NULL,
                    `date_used` datetime DEFAULT NULL,
                    `inactive` int NOT NULL DEFAULT 0,
                    `created` datetime DEFAULT CURRENT_TIMESTAMP,
                    `modified` datetime DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_recuperacao_account_key` (`account_id`, `key_access`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `recuperacao`");
        $this->execute("DROP TABLE IF EXISTS `accounts`");
    }
}
