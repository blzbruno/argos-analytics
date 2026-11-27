<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use App\Models\Tracking\EventCatalogApi;

final class EventCatalogApiTest extends TestCase{
    public function testFaseDeFunilEhMarco(){
        $this->assertSame('marco', EventCatalogApi::classificar('signup', ['signup' => 2]));
    }

    public function testMarcoTemPrioridadeSobrePrefixoInt(){
        $this->assertSame('marco', EventCatalogApi::classificar('int_abriu_faq', ['int_abriu_faq' => 1]));
    }

    public function testPrefixoIntEhInteracao(){
        $this->assertSame('interacao', EventCatalogApi::classificar('int_voltar_topo', []));
    }

    public function testEventosDoSdkSaoAutomaticos(){
        foreach (['pageview', 'rage_click', 'js_error'] as $evento) {
            $this->assertSame('automatico', EventCatalogApi::classificar($evento, []));
        }
    }

    public function testEventoForaDaConvencaoFicaSemTag(){
        $this->assertNull(EventCatalogApi::classificar('cliqueBotaoAzul', ['signup' => 1]));
    }

    public function testPrefixoIntSoValeNoInicioDoNome(){
        $this->assertNull(EventCatalogApi::classificar('clique_int_botao', []));
    }
}
