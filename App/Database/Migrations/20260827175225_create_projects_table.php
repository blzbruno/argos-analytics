<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `projects` — sistema de Product Analytics (tracking de fases da jornada).
 * `uid` é o identificador público único do projeto: serve tanto como write key do
 * endpoint de ingestão (POST /e/) quanto como id do snippet servido em GET /tag/:uid.js.
 */
final class CreateProjectsTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `projects` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `uid` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Identificador público = write key, usado no snippet e em /tag/:uid.js',
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `dominio` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `clarity_project_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `status` enum('ativo','arquivado') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ativo',
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_projects_uid` (`uid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `projects`");
    }
}
