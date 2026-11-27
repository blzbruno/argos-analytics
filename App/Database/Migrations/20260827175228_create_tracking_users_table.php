<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Tabela `tracking_users` — usuários identificados (email/nome) dos SaaS monitorados
 * pelo sistema de tracking. NÃO deve ser confundida com a tabela `users` (login do
 * admin do próprio sistema) nem com `trackeamento` (atribuição de UTM/campanha ligada
 * a pedidos) — são conceitos diferentes.
 */
final class CreateTrackingUsersTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `tracking_users` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `project_id` int unsigned NOT NULL,
                `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `first_seen_at` datetime DEFAULT NULL,
                `identified_at` datetime DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_tracking_users_project_email` (`project_id`,`email`),
                CONSTRAINT `fk_tracking_users_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `tracking_users`");
    }
}
