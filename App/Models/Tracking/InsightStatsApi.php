<?php

namespace App\Models\Tracking;

/**
 * Orquestra App\Models\Tracking\EventsApi (Postgres) + FunnelsApi (MySQL) pra montar o
 * payload do Construtor de insights — lista de eventos, dimensões de quebra e o preview do
 * gráfico (séries diárias + KPIs).
 *
 * PHP version 8.3
 */
class InsightStatsApi
{
    /** Quantos valores de dimensão viram série própria por evento — o resto vira "Outros". */
    private const TOP_DIMENSOES = 8;
    private const TOP_DIMENSOES_COMPARANDO = 5;

    /**
     * Dias (Y-m-d) do período, inclusive nas duas pontas — eixo X do gráfico e das sparklines.
     * @param string $inicio
     * @param string $fim
     * @return array
     */
    public static function diasDoPeriodo(string $inicio, string $fim): array
    {
        $dia = new \DateTime(substr($inicio, 0, 10));
        $ultimo = new \DateTime(substr($fim, 0, 10));

        $dias = [];
        while ($dia <= $ultimo) {
            $dias[] = $dia->format('Y-m-d');
            $dia->modify('+1 day');
        }
        return $dias;
    }

    /**
     * Alinha um mapa dia => valor aos dias do período, com 0 nos dias sem evento.
     * @param array $valoresPorDia - ['Y-m-d' => int]
     * @param array $dias - saída de diasDoPeriodo()
     * @return array - lista de int, um por dia
     */
    public static function preencherDias(array $valoresPorDia, array $dias): array
    {
        return array_map(function ($dia) use ($valoresPorDia) {
            return (int) ($valoresPorDia[$dia] ?? 0);
        }, $dias);
    }

    /**
     * Agrupa as linhas de uma série quebrada por dimensão, mantendo só as $n dimensões de maior
     * volume no período e somando o resto em "Outros" (valor nulo/vazio vira "(vazio)").
     * Com agregação de usuários únicos, "Outros" é soma de únicos por dimensão — aproximação
     * aceitável pra uma série de cauda longa.
     * @param array $linhas - cada uma com dia, dimensao, valor (saída de EventsApi::getEventTimeSeries())
     * @param int $n
     * @return array - ['rótulo da dimensão' => ['Y-m-d' => int]], da maior pra menor
     */
    public static function agruparTopDimensoes(array $linhas, int $n): array
    {
        $porDimensao = [];
        $totais = [];
        foreach ($linhas as $linha) {
            $dimensao = ($linha['dimensao'] === null || $linha['dimensao'] === '') ? '(vazio)' : (string) $linha['dimensao'];
            $dia = substr($linha['dia'], 0, 10);
            $porDimensao[$dimensao][$dia] = ($porDimensao[$dimensao][$dia] ?? 0) + (int) $linha['valor'];
            $totais[$dimensao] = ($totais[$dimensao] ?? 0) + (int) $linha['valor'];
        }

        arsort($totais);
        $grupos = [];
        foreach (array_keys($totais) as $i => $dimensao) {
            if ($i < $n) {
                $grupos[$dimensao] = $porDimensao[$dimensao];
                continue;
            }
            foreach ($porDimensao[$dimensao] as $dia => $valor) {
                $grupos['Outros'][$dia] = ($grupos['Outros'][$dia] ?? 0) + $valor;
            }
        }
        return $grupos;
    }

    /**
     * Eventos oferecidos nos selects do Construtor sem varredura pesada: os 50 mais frequentes
     * dos últimos 7 dias (mesma query do Catálogo) + os usados em fases de funil (MySQL). O
     * select aceita digitar qualquer outro nome (eventos mais antigos).
     * @param int $projectId
     * @return array - lista de event_name
     */
    public function getEventNames(int $projectId): array
    {
        $agora = new \DateTime();
        $eventsApi = new EventsApi();
        $linhas = $eventsApi->getEventCatalog($projectId, (clone $agora)->modify('-7 days')->format('Y-m-d H:i:s'), $agora->format('Y-m-d H:i:s'));

        $funnelsApi = new FunnelsApi();
        $nomes = array_merge(array_column($linhas, 'event_name'), array_keys($funnelsApi->getPhaseEventUsageByProject($projectId)));

        return array_values(array_unique(array_map('strval', $nomes)));
    }

    /**
     * Chaves de properties disponíveis pra quebra de um evento (RF-EX15).
     * @param int $projectId
     * @param string $eventName
     * @return array
     */
    public function getDimensions(int $projectId, string $eventName): array
    {
        $eventsApi = new EventsApi();
        return $eventsApi->getPropertyKeysSample($projectId, $eventName);
    }

    /**
     * Preview do gráfico (RF-EX10 a RF-EX13): uma ou mais séries diárias por evento (uma por
     * valor de dimensão quando há quebra) + KPIs de total por evento e taxa entre os dois.
     * O total de usuários únicos do período vem de uma contagem própria — somar os únicos
     * diários contaria a mesma pessoa várias vezes.
     * @param int $projectId
     * @param array $data - configuração crua do request, validada por InsightsApi::validarConfig()
     * @param string $inicio
     * @param string $fim
     * @return array
     */
    public function getPreview(int $projectId, array $data, string $inicio, string $fim): array
    {
        $validacao = InsightsApi::validarConfig($data, false);
        if ($validacao['status'] !== 'success') {
            return $validacao;
        }
        $config = $validacao['config'];

        $eventsApi = new EventsApi();
        $dias = self::diasDoPeriodo($inicio, $fim);
        $comparando = $config['evento_comparacao'] !== null;

        $eventos = [$config['evento_principal']];
        if ($comparando) {
            $eventos[] = $config['evento_comparacao'];
        }

        $datasets = [];
        $kpis = [];
        foreach ($eventos as $evento) {
            $linhas = $eventsApi->getEventTimeSeries($projectId, $evento, $inicio, $fim, $config['agregacao'], $config['quebra_por']);

            if ($config['quebra_por'] !== null) {
                $grupos = self::agruparTopDimensoes($linhas, $comparando ? self::TOP_DIMENSOES_COMPARANDO : self::TOP_DIMENSOES);
                foreach ($grupos as $dimensao => $valoresPorDia) {
                    $datasets[] = [
                        'evento' => $evento,
                        'label' => $comparando ? $evento . ' · ' . $dimensao : (string) $dimensao,
                        'data' => self::preencherDias($valoresPorDia, $dias),
                    ];
                }
            } else {
                $valoresPorDia = [];
                foreach ($linhas as $linha) {
                    $valoresPorDia[substr($linha['dia'], 0, 10)] = (int) $linha['valor'];
                }
                $datasets[] = ['evento' => $evento, 'label' => $evento, 'data' => self::preencherDias($valoresPorDia, $dias)];
            }

            $total = $config['agregacao'] === 'usuarios_unicos'
                ? $eventsApi->countActorsForEvent($projectId, $evento, $inicio, $fim)
                : array_sum(array_column($linhas, 'valor'));
            $kpis[] = ['evento' => $evento, 'total' => (int) $total];
        }

        $taxa = null;
        if ($comparando && $kpis[0]['total'] > 0) {
            $taxa = round(($kpis[1]['total'] / $kpis[0]['total']) * 100, 1);
        }

        return [
            'status' => 'success',
            'labels' => $dias,
            'datasets' => $datasets,
            'kpis' => $kpis,
            'taxa' => $taxa,
        ];
    }
}
