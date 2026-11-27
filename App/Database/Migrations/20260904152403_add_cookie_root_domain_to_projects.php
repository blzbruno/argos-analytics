<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddCookieRootDomainToProjects extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            ALTER TABLE `projects`
            ADD COLUMN `cookie_root_domain` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `clarity_project_id`
        ");
    }

    public function down(): void
    {
        $this->execute("ALTER TABLE `projects` DROP COLUMN `cookie_root_domain`");
    }
}
