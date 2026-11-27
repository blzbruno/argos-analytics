<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateOrdersTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("
            CREATE TABLE `orders` (
                `orders_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `hash` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
                `account_id` int UNSIGNED DEFAULT NULL,
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `telefone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `cpf` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `cod_sku` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `value` decimal(10,2) NOT NULL DEFAULT 0.00,
                `payment_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `reference_code` text COLLATE utf8mb4_unicode_ci,
                `origin` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'woovi',
                `payment_status` enum('pending','paid') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
                `payment_date` datetime DEFAULT NULL,
                `payer_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `payer_doc` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `status_nf` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `bling_nota_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `num_rps` text COLLATE utf8mb4_unicode_ci,
                `num_serie` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `link_nf` text COLLATE utf8mb4_unicode_ci,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`orders_id`),
                UNIQUE KEY `hash` (`hash`),
                UNIQUE KEY `payment_id` (`payment_id`),
                KEY `account_id` (`account_id`),
                KEY `payment_status` (`payment_status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `orders`");
    }
}
