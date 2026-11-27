<?php

namespace Core;

use PDO;
use App\Config;

/**
 * Base model
 *
 * PHP version 7.0
 */
abstract class Model
{

    /**
     * Get the PDO database connection
     *
     * @return mixed
     */
    protected static function getDB()
    {
        static $db = null;

        if ($db === null) {
            $dsn = 'mysql:host=' . Config::DB_HOST . ';dbname=' . Config::DB_NAME . ';charset=utf8';
            $db = new PDO($dsn, Config::DB_USER, Config::DB_PASSWORD, array(PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8"));

            // Throw an Exception when an error occurs
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $db->setAttribute(PDO::MYSQL_ATTR_MULTI_STATEMENTS, false);
            $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

        }

        return $db;
    }

    /**
     * Get the PDO Postgres database connection (dedicada à tabela `events` de tracking)
     *
     * @return mixed
     */
    protected static function getPgDB()
    {
        static $db = null;

        if ($db === null) {
            // gssencmode=disable evita a negociação GSSAPI do libpq — em ambientes macOS/Homebrew
            // isso carrega o libkrb5 do Homebrew dentro do processo, que conflita com o
            // Kerberos.framework/Heimdal nativo da Apple já presente em processos como
            // Apache/PHP-FPM e derruba o worker com SIGSEGV. Conexão local não depende de GSSAPI.
            $dsn = 'pgsql:host=' . Config::PG_DB_HOST . ';port=' . Config::PG_DB_PORT . ';dbname=' . Config::PG_DB_NAME . ';gssencmode=disable';
            $db = new PDO($dsn, Config::PG_DB_USER, Config::PG_DB_PASSWORD);

            // Throw an Exception when an error occurs
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        }

        return $db;
    }
}
