<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateHelperFunctions extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE FUNCTION `get_current_endpoint`()
            RETURNS varchar(255)
            DETERMINISTIC
            RETURN IFNULL(@current_endpoint, 'external')
        ");

        $this->execute("
            CREATE FUNCTION `get_current_user_id`()
            RETURNS int
            DETERMINISTIC
            RETURN @current_user_id
        ");
    }

    public function down(): void
    {
        $this->execute("DROP FUNCTION IF EXISTS `get_current_user_id`");
        $this->execute("DROP FUNCTION IF EXISTS `get_current_endpoint`");
    }
}
