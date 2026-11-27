<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * A tabela `clientes` já existia fisicamente neste banco (veio do dump original do projeto),
 * mas nunca teve uma migration própria no Phinx. Esta migration formaliza o schema já existente
 * (capturado via SHOW CREATE TABLE) para que o projeto fique reproduzível só com `phinx migrate`
 * em qualquer ambiente novo, sem alterar a estrutura já em uso.
 */
final class CreateClientesTable extends AbstractMigration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        $this->execute("DROP TABLE IF EXISTS `clientes`");
    }
}
