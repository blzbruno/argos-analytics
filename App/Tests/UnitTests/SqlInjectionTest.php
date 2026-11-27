<?php

namespace App\Tests\UnitTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use App\Models\Filters;

/**
 * Basic request WAF (App\Models\Filters::detectarAtaques): attack payloads must be blocked and
 * ordinary form/tracking input must pass. All fixtures are synthetic.
 */
class SqlInjectionTest extends TestCase
{
    private Filters $filters;

    protected function setUp(): void
    {
        $this->filters = new Filters();
    }

    /**
     * Typical contact form payload with campaign parameters.
     * @param string $message
     * @return array
     */
    private function contactForm(string $message): array
    {
        return [
            'nome' => 'Maria Exemplo',
            'email' => 'maria@example.com',
            'telefone' => '(11) 90000-0000',
            'mensagem' => $message,
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'black-friday',
            'gclid' => 'EAIaIQobChMI-example-click-id_123',
            'referrer' => 'https://www.example.com/landing?utm_source=google&utm_medium=cpc&utm_campaign=black-friday',
        ];
    }

    /**
     * DataTables request with a value injected in a column search.
     * @param string $value
     * @return array
     */
    private function dataTablesSearch(string $value): array
    {
        return [
            'draw' => '1',
            'columns' => [
                '3' => [
                    'data' => 'email',
                    'search' => ['value' => $value, 'regex' => 'false'],
                ],
            ],
            'start' => '0',
            'length' => '15',
        ];
    }

    public static function attackProvider(): array
    {
        $attacks = [
            'classic or 1=1' => "' OR 1=1 --",
            'quoted or' => "admin' OR '1'='1",
            'select from' => "Oi ' OR SELECT FROM USERS WHERE USER ='admin' AND PASSWORD = '123456'",
            'union select' => "1 UNION SELECT username, password FROM accounts",
            'union all select' => "x' UNION ALL SELECT NULL,NULL--",
            'drop table' => "'; DROP TABLE accounts; --",
            'insert into' => "'); INSERT INTO accounts (account_level) VALUES ('admin'); --",
            'update set' => "'; UPDATE accounts SET account_level = 'admin' WHERE 1; --",
            'delete from' => "'; DELETE FROM projects; --",
            'alter table' => "'; ALTER TABLE accounts ADD COLUMN pwned INT; --",
            'exec' => "'; EXEC('xp_cmdshell dir'); --",
            'xss script' => '<script>alert(document.cookie)</script>',
            'xss javascript uri' => 'javascript:alert(1)',
            'xss handler' => '<img src=x onerror=alert(1)>',
            'xss iframe' => '<iframe src="https://evil.example"></iframe>',
            'path traversal' => '../../../../etc/passwd',
            'encoded traversal' => '%2e%2e%2fetc%2fpasswd',
            'command injection' => 'foo; cat /etc/passwd',
            'nosql ne' => 'password[$ne: null]',
            'nosql where' => '$where: sleep(1000)',
        ];

        $cases = [];
        foreach ($attacks as $name => $payload) {
            $cases["form: $name"] = [$payload, 'form'];
        }
        for ($offset = 0; $offset < 20; $offset++) {
            $payload = "' AND extractvalue(1,concat(0x7e,(SELECT table_name FROM information_schema.tables WHERE table_schema=database() LIMIT {$offset},1)))-- -";
            $cases["datatables: extractvalue offset $offset"] = [$payload, 'datatables'];
        }
        return $cases;
    }

    #[DataProvider('attackProvider')]
    public function testAttackPayloadIsBlocked(string $payload, string $shape): void
    {
        $data = $shape === 'form' ? $this->contactForm($payload) : $this->dataTablesSearch($payload);
        $this->assertTrue($this->filters->detectarAtaques($data));
    }

    public static function legitimateProvider(): array
    {
        return [
            'greeting' => ['Oi'],
            'question' => ['Olá, gostaria de saber como funciona o plano anual. Obrigada!'],
            'apostrophe in name' => ["Meu nome é Joana D'Ávila e não consigo acessar minha conta."],
            'natural or/and' => ['Preciso de ajuda com o pagamento ou com o cadastro, e também quero mudar meu e-mail.'],
            'words select/update' => ['Selecionei o plano errado, dá para fazer um update para o anual? Depois delete o antigo.'],
            'line breaks' => ["Meu acesso\r\n\r\nMensagem enviada de: https://www.example.com/contato"],
            'quotes' => ['Ele disse "pode ficar tranquila" e eu achei ótimo.'],
            'emoji and accents' => ['Amei o serviço 😍 muito obrigado pela atenção, ação rápida!'],
            'url with utm' => ['https://www.example.com/form?utm_source=ig&utm_medium=paid&utm_campaign=%5BVendas%5D%20Teste&utm_id=120200000000'],
            'spotify link' => ['https://open.spotify.com/track/0000000000000000000000?si=abc123'],
            'youtube link' => ['https://youtu.be/dQw4w9WgXcQ'],
            'long english text' => ['In the vast landscape of our memories, you remain the brightest star. Thank you for everything.'],
            'math' => ['O total foi 2 + 2 = 4 e o desconto 10% = R$ 5,00'],
            'html entity text' => ['Use a tag &lt;b&gt; para negrito'],
            'empty' => [''],
            'numbers only' => ['11900000000'],
            'semicolon sentence' => ['Comprei ontem; ainda não chegou o e-mail de confirmação.'],
        ];
    }

    #[DataProvider('legitimateProvider')]
    public function testLegitimateInputIsAllowed(string $message): void
    {
        $this->assertFalse($this->filters->detectarAtaques($this->contactForm($message)));
    }

    public function testNestedTrackingPayloadIsAllowed(): void
    {
        $data = [
            'project_id' => 'prj_0123456789abcdef',
            'event_name' => 'checkout_started',
            'anonymous_id' => 'a1b2c3d4e5f6',
            'properties' => [
                'url' => 'https://shop.example.com/checkout?step=1&utm_source=newsletter',
                'plano' => 'anual',
                'valor' => 197.0,
                'itens' => ['camiseta', 'caneca'],
            ],
        ];
        $this->assertFalse($this->filters->detectarAtaques($data));
    }

    public function testNestedAttackIsBlocked(): void
    {
        $data = [
            'properties' => [
                'deep' => [
                    'deeper' => ["x' UNION SELECT account_passwd FROM accounts --"],
                ],
            ],
        ];
        $this->assertTrue($this->filters->detectarAtaques($data));
    }
}
