<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `phases` — fases ordenadas de um funil, cada uma ligada a um `event_name`
 * que deve corresponder ao evento disparado pelo SDK de tracking (argos('track', ...)).
 */
final class CreatePhasesTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `phases` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `funnel_id` int unsigned NOT NULL,
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `event_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
                `ordem` int unsigned NOT NULL DEFAULT 0,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_phases_funnel_id` (`funnel_id`),
                UNIQUE KEY `uk_phases_funnel_event` (`funnel_id`,`event_name`),
                CONSTRAINT `fk_phases_funnel` FOREIGN KEY (`funnel_id`) REFERENCES `funnels` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `phases`");
    }
}
