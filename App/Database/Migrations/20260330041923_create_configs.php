<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateConfigs extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE `configs` (
                `config_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` tinytext COLLATE utf8mb4_unicode_ci,
                `value` tinytext COLLATE utf8mb4_unicode_ci,
                `created` datetime DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`config_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `configs`");
    }
}
