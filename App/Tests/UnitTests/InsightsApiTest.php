<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Models\Tracking\InsightsApi;

final class InsightsApiTest extends TestCase{
    private function configValida(array $extra = []): array{
        return array_merge([
            'nome' => 'Hover em preços vs. checkout',
            'evento_principal' => 'int_hover_precos',
            'evento_comparacao' => 'checkout_iniciado',
            'quebra_por' => 'plano',
            'agregacao' => 'total_eventos',
            'tipo_grafico' => 'linha',
        ], $extra);
    }

    public function testConfigValidaENormalizada(){
        $resultado = InsightsApi::validarConfig($this->configValida(['nome' => '  Meu insight  ']));

        $this->assertSame('success', $resultado['status']);
        $this->assertSame([
            'nome' => 'Meu insight',
            'evento_principal' => 'int_hover_precos',
            'evento_comparacao' => 'checkout_iniciado',
            'quebra_por' => 'plano',
            'agregacao' => 'total_eventos',
            'tipo_grafico' => 'linha',
        ], $resultado['config']);
    }

    public function testNomeObrigatorioSoAoSalvar(){
        $this->assertSame('error', InsightsApi::validarConfig($this->configValida(['nome' => '']))['status']);
        $this->assertSame('success', InsightsApi::validarConfig($this->configValida(['nome' => '']), false)['status']);
    }

    public function testEventoPrincipalObrigatorio(){
        $this->assertSame('error', InsightsApi::validarConfig($this->configValida(['evento_principal' => ' ']))['status']);
    }

    public function testAgregacaoForaDaListaEhRecusada(){
        $this->assertSame('error', InsightsApi::validarConfig($this->configValida(['agregacao' => 'soma']))['status']);
    }

    public function testTipoDeGraficoForaDaListaEhRecusado(){
        $this->assertSame('error', InsightsApi::validarConfig($this->configValida(['tipo_grafico' => 'pizza']))['status']);
    }

    public function testChaveDeQuebraComCaracteresProibidosEhRecusada(){
        foreach (["plano' OR 1=1", 'plano;drop', 'chave com espaço', 'a->>b'] as $chave) {
            $this->assertSame('error', InsightsApi::validarConfig($this->configValida(['quebra_por' => $chave]))['status'], $chave);
        }
    }

    public function testChaveDeQuebraComPontoHifenESublinhadoEhAceita(){
        $this->assertSame('success', InsightsApi::validarConfig($this->configValida(['quebra_por' => 'utm_source.v-2']))['status']);
    }

    public function testCamposOpcionaisVaziosViramNull(){
        $config = InsightsApi::validarConfig($this->configValida(['evento_comparacao' => '', 'quebra_por' => '']))['config'];
        $this->assertNull($config['evento_comparacao']);
        $this->assertNull($config['quebra_por']);
    }

    public function testComparacaoIgualAoPrincipalEhDescartada(){
        $config = InsightsApi::validarConfig($this->configValida(['evento_comparacao' => 'int_hover_precos']))['config'];
        $this->assertNull($config['evento_comparacao']);
    }
}
