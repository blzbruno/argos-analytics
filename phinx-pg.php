<?php
/**
 * Phinx configuration — PostgreSQL (tracked events).
 * Usage: ./vendor/bin/phinx migrate -c phinx-pg.php
 */
require __DIR__ . '/bootstrap.php';

use App\Config;

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/App/Database/MigrationsPostgres',
        'seeds' => '%%PHINX_CONFIG_DIR%%/App/Database/SeedsPostgres',
    ],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => 'production',
        'production' => [
            'adapter' => 'pgsql',
            'host' => Config::PG_DB_HOST,
            'name' => Config::PG_DB_NAME,
            'user' => Config::PG_DB_USER,
            'pass' => Config::PG_DB_PASSWORD,
            'port' => Config::PG_DB_PORT,
            'charset' => 'utf8',
        ],
    ],
    'version_order' => 'creation',
];
