<?php

namespace App\Models\Tracking;

/**
 * Dados de rede do visitante (IP + geolocalização) extraídos da requisição de ingestão
 * (POST /e/). Só existem no servidor — o browser nunca vê os headers que o Cloudflare
 * injeta (CF-Connecting-IP, CF-IPCountry, CF-IPCity...) — então a captura é feita aqui e
 * gravada junto das outras chaves de `properties` (user_agent, so, navegador), sem coluna
 * nova em `events`. Recebe `$_SERVER` por parâmetro pra ser testável sem superglobal.
 *
 * Os headers CF-* são aceitos como vêm (a origem confia no Cloudflare); pra permitir auditar
 * um header forjado por quem acessa o servidor direto, o REMOTE_ADDR cru vai junto como
 * `ip_conexao` sempre que difere do IP resolvido.
 *
 * PHP version 8.3
 */
class VisitorNetworkContext
{
    /**
     * Chaves de `properties` gravadas por este helper — reservadas ao servidor: o IngestApi
     * remove qualquer uma delas do payload do client antes de mesclar, senão um POST forjado
     * poderia gravar ip/pais arbitrários.
     */
    public const CHAVES = ['ip', 'ip_conexao', 'pais', 'cidade', 'continente', 'latitude', 'longitude', 'cep', 'timezone'];

    private const TAMANHO_MAXIMO_TEXTO = 100;

    /**
     * IP do visitante pra analytics. Ordem: CF-Connecting-IP (o Cloudflare sempre sobrescreve),
     * primeiro IP válido de X-Forwarded-For (o mais à esquerda é o cliente original), X-Real-IP
     * e por fim REMOTE_ADDR. Candidato que não é IP válido é ignorado.
     * @param array $server - normalmente $_SERVER
     * @return string|null
     */
    public static function resolveIp(array $server): ?string
    {
        $cfIp = self::ipValido($server['HTTP_CF_CONNECTING_IP'] ?? null);
        if ($cfIp !== null) {
            return $cfIp;
        }

        foreach (explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')) as $candidato) {
            $ip = self::ipValido($candidato);
            if ($ip !== null) {
                return $ip;
            }
        }

        return self::ipValido($server['HTTP_X_REAL_IP'] ?? null) ?? self::ipValido($server['REMOTE_ADDR'] ?? null);
    }

    /**
     * IP do visitante pro rate limit (Core\Controller::getIpLimite). Só CF-Connecting-IP e
     * REMOTE_ADDR, de propósito sem X-Forwarded-For: o primeiro elemento dele é forjável por
     * qualquer cliente (o Cloudflare só anexa ao final da lista), e usá-lo aqui deixaria trocar
     * de "IP" a cada requisição pra escapar do limite.
     * @param array $server - normalmente $_SERVER
     * @return string
     */
    public static function resolveIpParaRateLimit(array $server): string
    {
        return self::ipValido($server['HTTP_CF_CONNECTING_IP'] ?? null)
            ?? self::ipValido($server['REMOTE_ADDR'] ?? null)
            ?? 'unknown';
    }

    /**
     * Chaves de rede pra mesclar em `properties`. Só entram as que têm valor — nunca chave nula.
     * @param array $server - normalmente $_SERVER
     * @return array
     */
    public static function fromServer(array $server): array
    {
        $contexto = [];

        $ip = self::resolveIp($server);
        if ($ip !== null) {
            $contexto['ip'] = $ip;
        }

        // REMOTE_ADDR igual ao IP resolvido seria ruído (sem proxy); diferente é justamente o
        // sinal de que há um proxy na frente e permite auditar um CF-Connecting-IP forjado.
        $ipConexao = self::ipValido($server['REMOTE_ADDR'] ?? null);
        if ($ipConexao !== null && $ipConexao !== $ip) {
            $contexto['ip_conexao'] = $ipConexao;
        }

        $pais = self::texto($server['HTTP_CF_IPCOUNTRY'] ?? null);
        if ($pais !== null && strtoupper($pais) !== 'XX') { // XX = país desconhecido; T1 (Tor) é mantido, é útil
            $contexto['pais'] = $pais;
        }

        $textos = [
            'cidade' => 'HTTP_CF_IPCITY',
            'continente' => 'HTTP_CF_IPCONTINENT',
            'cep' => 'HTTP_CF_POSTAL_CODE',
            'timezone' => 'HTTP_CF_TIMEZONE',
        ];
        foreach ($textos as $chave => $header) {
            $valor = self::texto($server[$header] ?? null);
            if ($valor !== null) {
                $contexto[$chave] = $valor;
            }
        }

        foreach (['latitude' => 'HTTP_CF_IPLATITUDE', 'longitude' => 'HTTP_CF_IPLONGITUDE'] as $chave => $header) {
            $valor = $server[$header] ?? null;
            if (is_numeric($valor)) {
                $contexto[$chave] = (float) $valor;
            }
        }

        return $contexto;
    }

    private static function ipValido(mixed $valor): ?string
    {
        $valor = trim((string) $valor);
        return filter_var($valor, FILTER_VALIDATE_IP) !== false ? $valor : null;
    }

    /**
     * Texto vindo de header, com defesa em profundidade contra header forjado — a exibição
     * (escaparHtml) já escapa, isto só evita gravar tag/lixo enorme no JSONB.
     */
    private static function texto(mixed $valor): ?string
    {
        $valor = trim(strip_tags((string) $valor));
        if ($valor === '') {
            return null;
        }
        return mb_substr($valor, 0, self::TAMANHO_MAXIMO_TEXTO);
    }
}
