<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateLogs extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE `logs` (
                `logs_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `table` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `action` enum('INSERT','UPDATE','DELETE') COLLATE utf8mb4_unicode_ci NOT NULL,
                `endpoint` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT 'external',
                `primary_key` int DEFAULT NULL,
                `account_id` int DEFAULT NULL,
                `date_action` datetime DEFAULT CURRENT_TIMESTAMP,
                `data_before` json DEFAULT NULL,
                `data_after` json DEFAULT NULL,
                PRIMARY KEY (`logs_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `logs`");
    }
}
