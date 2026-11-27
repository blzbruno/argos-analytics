<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Models\Tracking\InsightStatsApi;

final class InsightStatsApiTest extends TestCase{
    public function testDiasDoPeriodoIncluiAsDuasPontas(){
        $dias = InsightStatsApi::diasDoPeriodo('2026-10-01 15:30:00', '2026-10-03 09:00:00');
        $this->assertSame(['2026-10-01', '2026-10-02', '2026-10-03'], $dias);
    }

    public function testDiasDoPeriodoAtravessaVirada(){
        $dias = InsightStatsApi::diasDoPeriodo('2026-12-31 10:00:00', '2027-01-01 10:00:00');
        $this->assertSame(['2026-12-31', '2027-01-01'], $dias);
    }

    public function testPreencherDiasCompletaDiasSemEventoComZero(){
        $dias = ['2026-10-01', '2026-10-02', '2026-10-03'];
        $this->assertSame([5, 0, 2], InsightStatsApi::preencherDias(['2026-10-01' => 5, '2026-10-03' => 2], $dias));
    }

    public function testPreencherDiasIgnoraDiasForaDoPeriodo(){
        $dias = ['2026-10-02'];
        $this->assertSame([3], InsightStatsApi::preencherDias(['2026-10-01' => 9, '2026-10-02' => 3], $dias));
    }

    public function testAgruparTopDimensoesOrdenaPorVolumeESomaORestoEmOutros(){
        $linhas = [
            ['dia' => '2026-10-01 00:00:00', 'dimensao' => 'mobile', 'valor' => 10],
            ['dia' => '2026-10-02 00:00:00', 'dimensao' => 'mobile', 'valor' => 5],
            ['dia' => '2026-10-01 00:00:00', 'dimensao' => 'desktop', 'valor' => 20],
            ['dia' => '2026-10-01 00:00:00', 'dimensao' => 'tablet', 'valor' => 2],
            ['dia' => '2026-10-02 00:00:00', 'dimensao' => 'tv', 'valor' => 1],
        ];

        $grupos = InsightStatsApi::agruparTopDimensoes($linhas, 2);

        $this->assertSame(['desktop', 'mobile', 'Outros'], array_keys($grupos));
        $this->assertSame(['2026-10-01' => 20], $grupos['desktop']);
        $this->assertSame(['2026-10-01' => 10, '2026-10-02' => 5], $grupos['mobile']);
        $this->assertSame(['2026-10-01' => 2, '2026-10-02' => 1], $grupos['Outros']);
    }

    public function testAgruparTopDimensoesRotulaValorNuloOuVazio(){
        $linhas = [
            ['dia' => '2026-10-01 00:00:00', 'dimensao' => null, 'valor' => 3],
            ['dia' => '2026-10-02 00:00:00', 'dimensao' => '', 'valor' => 4],
        ];

        $grupos = InsightStatsApi::agruparTopDimensoes($linhas, 8);

        $this->assertSame(['(vazio)' => ['2026-10-01' => 3, '2026-10-02' => 4]], $grupos);
    }

    public function testAgruparTopDimensoesSemSobraNaoCriaOutros(){
        $linhas = [['dia' => '2026-10-01 00:00:00', 'dimensao' => 'a', 'valor' => 1]];
        $this->assertArrayNotHasKey('Outros', InsightStatsApi::agruparTopDimensoes($linhas, 8));
    }
}
