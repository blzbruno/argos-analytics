<?php

namespace App\Models\Tracking;

/**
 * Orquestra App\Models\Tracking\EventsApi (Postgres — KPIs do projeto inteiro) e
 * App\Models\Tracking\FunnelsApi/FunnelStatsApi (MySQL + Postgres — preview de cada
 * funil) para montar o payload da tela 6.3 (Dashboard geral do projeto).
 *
 * PHP version 8.3
 */
class ProjectStatsApi
{
    /**
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @return array
     */
    public function getProjectStats(int $projectId, string $start, string $end): array
    {
        $eventsApi = new EventsApi();

        $kpis = [
            'total_eventos' => $eventsApi->countProjectEvents($projectId, $start, $end),
            'usuarios_ativos' => $eventsApi->countProjectActiveActors($projectId, $start, $end),
            'usuarios_novos' => $eventsApi->countProjectNewActors($projectId, $start, $end),
        ];

        $funnelsApi = new FunnelsApi();
        $funnelStatsApi = new FunnelStatsApi();
        $funis = [];

        foreach ($funnelsApi->getByProject($projectId) as $funil) {
            $fases = $funnelsApi->getPhases((int) $funil['id']);

            if (count($fases) < 2) {
                $funis[] = [
                    'id' => (int) $funil['id'],
                    'nome' => $funil['nome'],
                    'tem_fases' => false,
                ];
                continue;
            }

            $stats = $funnelStatsApi->getFunnelStats((int) $funil['id'], $start, $end);
            $fasesResult = $stats['fases'] ?? [];

            $funis[] = [
                'id' => (int) $funil['id'],
                'nome' => $funil['nome'],
                'tem_fases' => true,
                'entradas' => $stats['kpis']['entradas'] ?? 0,
                'conversao_pct' => $stats['kpis']['conversao_ponta_a_ponta_pct'] ?? 0.0,
                'primeira_fase' => $fasesResult[0]['nome'] ?? null,
                'ultima_fase' => !empty($fasesResult) ? end($fasesResult)['nome'] : null,
            ];
        }

        return [
            'status' => 'success',
            'kpis' => $kpis,
            'funis' => $funis,
        ];
    }
}
