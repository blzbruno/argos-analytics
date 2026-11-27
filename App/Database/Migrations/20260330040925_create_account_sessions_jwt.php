<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAccountSessionsJwt extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE `account_sessions_jwt` (
                `account_session_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `token` text COLLATE utf8mb4_unicode_ci,
                `account_id` int UNSIGNED NOT NULL,
                `login_time` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `logout_time` datetime DEFAULT NULL,
                `expiration_time` datetime NOT NULL,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`account_session_id`),
                KEY `account_id` (`account_id`),
                KEY `idx_token` (`token`(255)),
                CONSTRAINT `account_sessions_jwt_ibfk_1` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`account_id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->execute("
            CREATE TRIGGER `log_account_sessions_jwt_insert`
            AFTER INSERT ON `account_sessions_jwt`
            FOR EACH ROW BEGIN
                INSERT INTO logs (
                    `table`,
                    `action`,
                    `endpoint`,
                    `primary_key`,
                    `account_id`,
                    `data_before`,
                    `data_after`
                ) VALUES (
                    'account_sessions_jwt',
                    'INSERT',
                    get_current_endpoint(),
                    NEW.account_session_id,
                    get_current_user_id(),
                    NULL,
                    CONCAT('{',
                        CONCAT('\"account_session_id\":\"', COALESCE(NEW.account_session_id, ''), '\"'), ',',
                        CONCAT('\"token\":\"', COALESCE(NEW.token, ''), '\"'), ',',
                        CONCAT('\"account_id\":\"', COALESCE(NEW.account_id, ''), '\"'), ',',
                        CONCAT('\"login_time\":\"', COALESCE(NEW.login_time, ''), '\"'), ',',
                        CONCAT('\"logout_time\":\"', COALESCE(NEW.logout_time, ''), '\"'), ',',
                        CONCAT('\"expiration_time\":\"', COALESCE(NEW.expiration_time, ''), '\"'), ',',
                        CONCAT('\"created\":\"', COALESCE(NEW.created, ''), '\"'), ',',
                        CONCAT('\"modified\":\"', COALESCE(NEW.modified, ''), '\"'),
                    '}')
                );
            END
        ");

        $this->execute("
            CREATE TRIGGER `log_account_sessions_jwt_update`
            AFTER UPDATE ON `account_sessions_jwt`
            FOR EACH ROW BEGIN
                INSERT INTO logs (
                    `table`,
                    `action`,
                    `endpoint`,
                    `primary_key`,
                    `account_id`,
                    `data_before`,
                    `data_after`
                ) VALUES (
                    'account_sessions_jwt',
                    'UPDATE',
                    get_current_endpoint(),
                    NEW.account_session_id,
                    get_current_user_id(),
                    CONCAT('{',
                        CONCAT('\"account_session_id\":\"', COALESCE(OLD.account_session_id, ''), '\"'), ',',
                        CONCAT('\"token\":\"', COALESCE(OLD.token, ''), '\"'), ',',
                        CONCAT('\"account_id\":\"', COALESCE(OLD.account_id, ''), '\"'), ',',
                        CONCAT('\"login_time\":\"', COALESCE(OLD.login_time, ''), '\"'), ',',
                        CONCAT('\"logout_time\":\"', COALESCE(OLD.logout_time, ''), '\"'), ',',
                        CONCAT('\"expiration_time\":\"', COALESCE(OLD.expiration_time, ''), '\"'), ',',
                        CONCAT('\"created\":\"', COALESCE(OLD.created, ''), '\"'), ',',
                        CONCAT('\"modified\":\"', COALESCE(OLD.modified, ''), '\"'),
                    '}'),
                    CONCAT('{',
                        CONCAT('\"account_session_id\":\"', COALESCE(NEW.account_session_id, ''), '\"'), ',',
                        CONCAT('\"token\":\"', COALESCE(NEW.token, ''), '\"'), ',',
                        CONCAT('\"account_id\":\"', COALESCE(NEW.account_id, ''), '\"'), ',',
                        CONCAT('\"login_time\":\"', COALESCE(NEW.login_time, ''), '\"'), ',',
                        CONCAT('\"logout_time\":\"', COALESCE(NEW.logout_time, ''), '\"'), ',',
                        CONCAT('\"expiration_time\":\"', COALESCE(NEW.expiration_time, ''), '\"'), ',',
                        CONCAT('\"created\":\"', COALESCE(NEW.created, ''), '\"'), ',',
                        CONCAT('\"modified\":\"', COALESCE(NEW.modified, ''), '\"'),
                    '}')
                );
            END
        ");

        $this->execute("
            CREATE TRIGGER `log_account_sessions_jwt_delete`
            AFTER DELETE ON `account_sessions_jwt`
            FOR EACH ROW BEGIN
                INSERT INTO logs (
                    `table`,
                    `action`,
                    `endpoint`,
                    `primary_key`,
                    `account_id`,
                    `data_before`,
                    `data_after`
                ) VALUES (
                    'account_sessions_jwt',
                    'DELETE',
                    get_current_endpoint(),
                    OLD.account_session_id,
                    get_current_user_id(),
                    CONCAT('{',
                        CONCAT('\"account_session_id\":\"', COALESCE(OLD.account_session_id, ''), '\"'), ',',
                        CONCAT('\"token\":\"', COALESCE(OLD.token, ''), '\"'), ',',
                        CONCAT('\"account_id\":\"', COALESCE(OLD.account_id, ''), '\"'), ',',
                        CONCAT('\"login_time\":\"', COALESCE(OLD.login_time, ''), '\"'), ',',
                        CONCAT('\"logout_time\":\"', COALESCE(OLD.logout_time, ''), '\"'), ',',
                        CONCAT('\"expiration_time\":\"', COALESCE(OLD.expiration_time, ''), '\"'), ',',
                        CONCAT('\"created\":\"', COALESCE(OLD.created, ''), '\"'), ',',
                        CONCAT('\"modified\":\"', COALESCE(OLD.modified, ''), '\"'),
                    '}'),
                    NULL
                );
            END
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TRIGGER IF EXISTS `log_account_sessions_jwt_delete`");
        $this->execute("DROP TRIGGER IF EXISTS `log_account_sessions_jwt_update`");
        $this->execute("DROP TRIGGER IF EXISTS `log_account_sessions_jwt_insert`");
        $this->execute("DROP TABLE IF EXISTS `account_sessions_jwt`");
    }
}
