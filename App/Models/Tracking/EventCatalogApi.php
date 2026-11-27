<?php

namespace App\Models\Tracking;

/**
 * Orquestra App\Models\Tracking\EventsApi (Postgres) + FunnelsApi (MySQL) pra montar o
 * Catálogo de eventos — um card por event_name do período, com classificação automática
 * (Marco / Interação / Automático) calculada em tempo de consulta, nunca armazenada (RF-EX02).
 *
 * PHP version 8.3
 */
class EventCatalogApi
{
    /** Teto de cards exibidos (RNF-EX03) — o resto fica acessível pela busca. */
    public const LIMITE = 50;

    /** Eventos gerados pelo próprio SDK (App\Models\Tracking\SnippetApi), não pelo código do cliente. */
    public const EVENTOS_AUTOMATICOS = ['pageview', 'rage_click', 'js_error'];

    /** Automáticos que já têm tela própria em Saúde & Anomalias. */
    private const EVENTOS_SAUDE = ['rage_click', 'js_error'];

    /**
     * Categoria de um event_name (PRD seção 4). Marco tem prioridade: um `int_` usado como fase
     * de funil é tratado como marco de negócio.
     * @param string $eventName
     * @param array $marcos - mapa event_name => quantidade de funis (FunnelsApi::getPhaseEventUsageByProject())
     * @return string|null - 'marco' | 'interacao' | 'automatico' | null (não classificado)
     */
    public static function classificar(string $eventName, array $marcos): ?string
    {
        if (isset($marcos[$eventName])) {
            return 'marco';
        }
        if (str_starts_with($eventName, 'int_')) {
            return 'interacao';
        }
        if (in_array($eventName, self::EVENTOS_AUTOMATICOS, true)) {
            return 'automatico';
        }
        return null;
    }

    /**
     * Cards do catálogo no período, do mais frequente pro menos.
     * @param int $projectId
     * @param string $inicio
     * @param string $fim
     * @param string|null $busca
     * @return array
     */
    public function getCatalog(int $projectId, string $inicio, string $fim, ?string $busca = null): array
    {
        $eventsApi = new EventsApi();
        $linhas = $eventsApi->getEventCatalog($projectId, $inicio, $fim, $busca, self::LIMITE);

        $funnelsApi = new FunnelsApi();
        $marcos = $funnelsApi->getPhaseEventUsageByProject($projectId);

        $porEvento = [];
        foreach ($linhas as $linha) {
            $nome = $linha['event_name'];
            if (!isset($porEvento[$nome])) {
                $porEvento[$nome] = ['total' => (int) $linha['total_periodo'], 'ultima' => $linha['ultima'], 'por_dia' => []];
            }
            $porEvento[$nome]['por_dia'][substr($linha['dia'], 0, 10)] = (int) $linha['total'];
        }

        $dias = InsightStatsApi::diasDoPeriodo($inicio, $fim);
        $eventos = [];
        foreach ($porEvento as $nome => $dados) {
            $categoria = self::classificar($nome, $marcos);
            $eventos[] = [
                'event_name' => $nome,
                'total' => $dados['total'],
                'ultima' => $dados['ultima'],
                'categoria' => $categoria,
                'nota' => $this->nota($nome, $categoria, $marcos),
                'saude' => in_array($nome, self::EVENTOS_SAUDE, true),
                'serie' => InsightStatsApi::preencherDias($dados['por_dia'], $dias),
            ];
        }

        return [
            'status' => 'success',
            'eventos' => $eventos,
            'total_distintos' => (int) ($linhas[0]['total_distintos'] ?? 0),
            'limite' => self::LIMITE,
        ];
    }

    /**
     * Nota contextual do card (PRD seção 5).
     */
    private function nota(string $eventName, ?string $categoria, array $marcos): string
    {
        if ($categoria === 'marco') {
            $funis = $marcos[$eventName];
            return 'usado em ' . $funis . ($funis === 1 ? ' funil' : ' funis');
        }
        if (in_array($eventName, self::EVENTOS_SAUDE, true)) {
            return 'ver em Saúde & Anomalias';
        }
        return 'não usado em funil';
    }
}
