<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Removes the tables of the old e-commerce/CRM boilerplate (orders, clientes, configs), which
 * are no longer used by Argos.
 *
 * A table is only dropped when it is EMPTY, so installations that still hold data in them keep
 * it (drop those manually after exporting what you need). down() recreates the empty tables.
 */
final class DropLegacyCommerceTables extends AbstractMigration
{
    private const TABLES = ['orders', 'clientes', 'configs'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (!$this->hasTable($table)) {
                continue;
            }
            $row = $this->fetchRow("SELECT COUNT(*) AS total FROM `{$table}`");
            if ((int) $row['total'] === 0) {
                $this->execute("DROP TABLE `{$table}`");
            }
        }
    }

    public function down(): void
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS `orders` (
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
        $this->execute("
            CREATE TABLE IF NOT EXISTS `clientes` (
                `clientes_id` int NOT NULL AUTO_INCREMENT,
                `tipo_cadastro` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'PF ou PJ',
                `cons_final` tinyint NOT NULL DEFAULT 0,
                `nome` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `cpf` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `nome_fantasia` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `razao_social` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `cnpj` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `cep` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `endereco` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `endereco_n` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `endereco_complemento` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `endereco_bairro` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `cidade` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `uf` varchar(2) COLLATE utf8mb4_unicode_ci NOT NULL,
                `nome_responsavel` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `celular` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `telefone` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
                `enabled` int NOT NULL DEFAULT 1,
                `indicador_ie` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `protesto` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `inscricao_estadual` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `inscricao_municipal` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `tipo_contribuinte` varchar(16) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `tipo_contribuinte_federal` varchar(16) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `email_relatorios` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `email_nf` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `email_cobranca` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`clientes_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $this->execute("
            CREATE TABLE IF NOT EXISTS `configs` (
                `config_id` int UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` tinytext COLLATE utf8mb4_unicode_ci,
                `value` tinytext COLLATE utf8mb4_unicode_ci,
                `created` datetime DEFAULT CURRENT_TIMESTAMP,
                `modified` datetime DEFAULT NULL,
                PRIMARY KEY (`config_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}
