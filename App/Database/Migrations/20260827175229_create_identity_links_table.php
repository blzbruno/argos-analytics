<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `identity_links` — vincula o `anonymous_id` gerado no client (antes do login/identify)
 * ao `tracking_user_id` real, permitindo reconstruir o histórico completo da pessoa
 * (eventos anônimos + identificados) no Postgres.
 */
final class CreateIdentityLinksTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `identity_links` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `project_id` int unsigned NOT NULL,
                `anonymous_id` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
                `tracking_user_id` int unsigned NOT NULL,
                `identified_at` datetime NOT NULL,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_identity_links_project_anon` (`project_id`,`anonymous_id`),
                KEY `idx_identity_links_tracking_user` (`tracking_user_id`),
                CONSTRAINT `fk_identity_links_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_identity_links_user` FOREIGN KEY (`tracking_user_id`) REFERENCES `tracking_users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `identity_links`");
    }
}
