<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Models\Tracking\VisitorNetworkContext;

final class VisitorNetworkContextTest extends TestCase{
    private function servidorCloudflare(array $extra = []): array{
        return array_merge([
            'REMOTE_ADDR' => '172.70.1.1',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.7',
            'HTTP_CF_IPCITY' => 'Hong Kong',
            'HTTP_CF_IPCONTINENT' => 'AS',
            'HTTP_CF_IPLATITUDE' => '22.27832',
            'HTTP_CF_IPLONGITUDE' => '114.17469',
            'HTTP_CF_POSTAL_CODE' => '999077',
            'HTTP_CF_TIMEZONE' => 'Asia/Hong_Kong',
            'HTTP_CF_IPCOUNTRY' => 'HK',
        ], $extra);
    }

    public function testCloudflareCompleto(){
        $contexto = VisitorNetworkContext::fromServer($this->servidorCloudflare());

        $this->assertSame([
            'ip' => '203.0.113.7',
            'ip_conexao' => '172.70.1.1',
            'pais' => 'HK',
            'cidade' => 'Hong Kong',
            'continente' => 'AS',
            'cep' => '999077',
            'timezone' => 'Asia/Hong_Kong',
            'latitude' => 22.27832,
            'longitude' => 114.17469,
        ], $contexto);
    }

    public function testTodasAsChavesGravadasEstaoNaListaReservada(){
        $this->assertEqualsCanonicalizing(
            VisitorNetworkContext::CHAVES,
            array_keys(VisitorNetworkContext::fromServer($this->servidorCloudflare()))
        );
    }

    public function testSemCloudflareGravaSoOIpDaConexao(){
        $contexto = VisitorNetworkContext::fromServer(['REMOTE_ADDR' => '198.51.100.9']);

        $this->assertSame(['ip' => '198.51.100.9'], $contexto);
    }

    public function testIpConexaoSoQuandoDifereDoIpResolvido(){
        $this->assertArrayNotHasKey('ip_conexao', VisitorNetworkContext::fromServer([
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.7',
        ]));
        $this->assertSame('172.70.1.1', VisitorNetworkContext::fromServer($this->servidorCloudflare())['ip_conexao']);
    }

    public function testXForwardedForUsaOPrimeiroIpValido(){
        $ip = VisitorNetworkContext::resolveIp([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => 'lixo, 198.51.100.20, 10.0.0.5',
        ]);

        $this->assertSame('198.51.100.20', $ip);
    }

    public function testCfConnectingIpTemPrioridadeSobreXForwardedFor(){
        $ip = VisitorNetworkContext::resolveIp([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.7',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.20',
        ]);

        $this->assertSame('203.0.113.7', $ip);
    }

    public function testIpInvalidoNoCfCaiNoProximoCandidato(){
        $ip = VisitorNetworkContext::resolveIp([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_CF_CONNECTING_IP' => 'nao-e-ip',
        ]);

        $this->assertSame('10.0.0.1', $ip);
    }

    public function testIpv6(){
        $ip = VisitorNetworkContext::resolveIp(['HTTP_CF_CONNECTING_IP' => '2001:db8::1']);

        $this->assertSame('2001:db8::1', $ip);
    }

    public function testSemNenhumIpNaoGravaChaveDeIp(){
        $this->assertSame([], VisitorNetworkContext::fromServer([]));
    }

    public function testPaisDesconhecidoEDescartadoMasTorEMantido(){
        $this->assertArrayNotHasKey('pais', VisitorNetworkContext::fromServer(['HTTP_CF_IPCOUNTRY' => 'XX']));
        $this->assertSame('T1', VisitorNetworkContext::fromServer(['HTTP_CF_IPCOUNTRY' => 'T1'])['pais']);
    }

    public function testLatitudeELongitudeNaoNumericasSaoDescartadas(){
        $contexto = VisitorNetworkContext::fromServer([
            'HTTP_CF_IPLATITUDE' => 'abc',
            'HTTP_CF_IPLONGITUDE' => '',
        ]);

        $this->assertArrayNotHasKey('latitude', $contexto);
        $this->assertArrayNotHasKey('longitude', $contexto);
    }

    public function testTagHtmlNaCidadeERemovida(){
        $contexto = VisitorNetworkContext::fromServer(['HTTP_CF_IPCITY' => '<script>alert(1)</script>Rio']);

        $this->assertSame('alert(1)Rio', $contexto['cidade']);
    }

    public function testTextoMuitoLongoETruncado(){
        $contexto = VisitorNetworkContext::fromServer(['HTTP_CF_IPCITY' => str_repeat('a', 500)]);

        $this->assertSame(100, mb_strlen($contexto['cidade']));
    }

    public function testRateLimitIgnoraXForwardedFor(){
        $ip = VisitorNetworkContext::resolveIpParaRateLimit([
            'REMOTE_ADDR' => '172.70.1.1',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.20',
        ]);

        $this->assertSame('172.70.1.1', $ip);
    }

    public function testRateLimitUsaOIpRealDoCloudflare(){
        $this->assertSame('203.0.113.7', VisitorNetworkContext::resolveIpParaRateLimit($this->servidorCloudflare()));
    }

    public function testRateLimitSemIpNenhumUsaUnknown(){
        $this->assertSame('unknown', VisitorNetworkContext::resolveIpParaRateLimit([]));
    }
}
