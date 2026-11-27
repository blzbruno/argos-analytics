<?php
namespace App\Models;

/**
 * Basic request WAF (App\Core\Controller::before()) and security event log.
 * Has no database dependency.
 */
class Filters{

    /**
     * Varre recursivamente um array de dados de entrada (ex: $_GET/$_POST) em busca de
     * padrões suspeitos de SQL Injection, XSS, Path Traversal, Command Injection e NoSQL Injection.
     * @param array $dados
     * @return bool true se algum padrão suspeito for encontrado
     */
    function detectarAtaques(array $dados):bool{

        $padroesSuspeitos = [
            // SQL Injection - comandos SQL com contexto
            '/(\bSELECT\s+.+\s+FROM\s+)/i',
            '/(\bSELECT\s+FROM\s+)/i',  // SELECT FROM direto (sem campos)
            '/(\bINSERT\s+INTO\s+)/i',
            '/(\bUPDATE\s+.+\s+SET\s+)/i',
            '/(\bDELETE\s+FROM\s+)/i',
            '/(\bDROP\s+(TABLE|DATABASE|INDEX|VIEW))/i',
            '/(\bCREATE\s+(TABLE|DATABASE|INDEX|VIEW))/i',
            '/(\bEXEC\s*\()/i',
            '/(\bUNION\s+(ALL\s+)?SELECT)/i',

            // ALTER com contexto SQL específico
            '/(\bALTER\s+(TABLE|DATABASE|USER|INDEX|VIEW|PROCEDURE|FUNCTION)\s+\w+)/i',

            // OR/AND com comandos SQL (início de string ou após espaço)
            '/^(OR|AND)\s+(SELECT|INSERT|UPDATE|DELETE|DROP|EXEC)\s+/i',
            '/\s+(OR|AND)\s+(SELECT|INSERT|UPDATE|DELETE|DROP|EXEC)\s+/i',

            // OR/AND com operadores SQL (mais específico)
            '/[\'"\s](OR|AND)\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+[\'"]?/i',
            '/[\'"\s](OR|AND)\s+1\s*=\s*1/i',
            '/\'\s+(OR|AND)\s+\'/i',
            '/"\s+(OR|AND)\s+"/i',

            // SQL Injection com aspas e comandos SQL
            '/\'\s+(OR|AND)\s+(SELECT|INSERT|UPDATE|DELETE|DROP|EXEC)\s+/i',
            '/"\s+(OR|AND)\s+(SELECT|INSERT|UPDATE|DELETE|DROP|EXEC)\s+/i',

            // XSS
            '/<script[^>]*>.*?<\/script>/is',
            '/javascript\s*:/i',
            '/on(load|error|click|mouse)\s*=/i',
            '/<iframe[^>]*>/i',
            '/<object[^>]*>/i',
            '/<embed[^>]*>/i',

            // Path Traversal
            '/\.\.\//',
            '/\.\.\\\\/',
            '/%2e%2e%2f/i',
            '/%2e%2e%5c/i',

            // Command Injection (mais específico - comandos com separadores)
            '/[;&|]\s*(cat|ls|pwd|whoami|uname|ps|netstat|rm|chmod|chown)\s/i',

            // NoSQL Injection
            '/\$where\s*:/i',
            '/\$ne\s*:/i',
            '/\$gt\s*:/i',
            '/\$lt\s*:/i',
            '/\$regex\s*:/i'
        ];

        foreach ($dados as $chave => $valor) {

            if (is_array($valor)) {
                if ($this->detectarAtaques($valor)) {
                    return true;
                }
            } else {
                foreach ($padroesSuspeitos as $padrao) {
                    if (preg_match($padrao, (string) $valor)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Grava um evento de segurança (2FA, WAF, rate limit) em logs/{data}-log-de-acessos.txt
     * @param string $evento
     * @param array $contexto
     */
    public function salvarLogAuthSecurity(string $evento, array $contexto = []): void
    {
        if (!isset($contexto['ip'])) {
            $contexto['ip'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        }
        if (!isset($contexto['endpoint'])) {
            $contexto['endpoint'] = $_SERVER['REQUEST_URI'] ?? '';
        }

        $log = dirname(__DIR__, 2) . '/logs/' . date('Y-m-d') . '-log-de-acessos.txt';
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $evento . $this->formatarContextoLogAuthSecurity($contexto);
        ini_set('error_log', $log);
        error_log($line . PHP_EOL);
    }

    private function formatarContextoLogAuthSecurity(array $contexto): string
    {
        if ($contexto === []) {
            return '';
        }

        $parts = [];
        $order = ['tipo', 'account_id', 'account_ids', 'telefone', 'ip', 'endpoint', 'motivo'];

        foreach ($order as $key) {
            if (!array_key_exists($key, $contexto) || $contexto[$key] === null || $contexto[$key] === '') {
                continue;
            }
            $value = $contexto[$key];
            if (is_array($value)) {
                $value = implode(',', $value);
            }
            $parts[] = $key . '=' . $value;
        }

        foreach ($contexto as $key => $value) {
            if (in_array($key, $order, true) || $value === null || $value === '') {
                continue;
            }
            if (is_array($value)) {
                $value = implode(',', $value);
            }
            $parts[] = $key . '=' . $value;
        }

        return $parts === [] ? '' : ' | ' . implode(' | ', $parts);
    }
}
