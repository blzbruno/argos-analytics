<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `insights` — configuração (não dados) dos insights salvos no Construtor de Insights
 * (features/construtor/prd-explorador-eventos-insights.md, seção 8). Os dados de cada insight
 * são sempre recalculados a partir da tabela `events` do Postgres.
 */
final class CreateInsightsTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `insights` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `project_id` int unsigned NOT NULL,
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `evento_principal` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
                `evento_comparacao` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `quebra_por` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `agregacao` enum('total_eventos','usuarios_unicos') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'total_eventos',
                `tipo_grafico` enum('linha','barra') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'linha',
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_insights_project_id` (`project_id`),
                CONSTRAINT `fk_insights_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `insights`");
    }
}
