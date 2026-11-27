<?php
/**
 * Phinx configuration — MySQL/MariaDB (users, projects, funnels, identities).
 * Usage: ./vendor/bin/phinx migrate
 */
require __DIR__ . '/bootstrap.php';

use App\Config;

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/App/Database/Migrations',
        'seeds' => '%%PHINX_CONFIG_DIR%%/App/Database/Seeds',
    ],
    'environments' => [
        'default_migration_table' => 'phinxlog',
        'default_environment' => 'production',
        'production' => [
            'adapter' => 'mysql',
            'host' => Config::DB_HOST,
            'name' => Config::DB_NAME,
            'user' => Config::DB_USER,
            'pass' => Config::DB_PASSWORD,
            'port' => Config::DB_PORT,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],
    ],
    'version_order' => 'creation',
];
