<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `funnels` — funis de conversão configuráveis por projeto (sistema de tracking).
 */
final class CreateFunnelsTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `funnels` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `project_id` int unsigned NOT NULL,
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_funnels_project_id` (`project_id`),
                CONSTRAINT `fk_funnels_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `funnels`");
    }
}
