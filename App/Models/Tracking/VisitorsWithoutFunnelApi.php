<?php

namespace App\Models\Tracking;

/**
 * "Visitantes sem funil" — quem visita o
 * site mas nunca dispara o evento da fase 1 de um funil específico. Orquestra
 * App\Models\Tracking\EventsApi (Postgres) em dois níveis de custo bem diferentes:
 *
 * - getWidgetSummary(): só contagens (App\Models\Tracking\EventsApi::countActorsWithoutEvent,
 *   NOT EXISTS), barato o bastante pro card do dashboard do funil renderizar sempre.
 * - getOverview()/getAmostra(): análise por SESSÃO (duração, páginas, rage clicks, entrada —
 *   RF-VF05), só usada na página de detalhe dedicada. Isso exige os eventos brutos
 *   (pageview+rage_click) do período inteiro — é a query pesada que o próprio PRD já
 *   sinaliza (RNF-VF01) como precisando de validação de performance em produção antes do
 *   lançamento, dado que esse grupo costuma ser a maioria do tráfego.
 *
 * PHP version 8.3
 */
class VisitorsWithoutFunnelApi
{
    /** RF-VF07 — piso mínimo de visitantes no segmento antes de avaliar o callout. */
    private const MIN_VOLUME_CALLOUT = 10;
    /** RF-VF07 — desvio (pontos percentuais) acima do melhor segmento pra disparar o callout. */
    private const DESVIO_MINIMO_PP = 10.0;
    /** RF-VF08 — amostra pequena e fixa, nunca lista paginada completa. */
    private const TAMANHO_AMOSTRA = 8;

    private function chaveAtor(array $row): string
    {
        return $row['tracking_user_id'] !== null ? ('u:' . $row['tracking_user_id']) : ('a:' . $row['anonymous_id']);
    }

    /**
     * Payload leve pro card de KPI do dashboard do funil.
     * @param int $funnelId
     * @param string $start
     * @param string $end
     * @param string $prevStart
     * @param string $prevEnd
     * @return array - ['count','total_visitantes','pct','delta_pct']
     */
    public function getWidgetSummary(int $funnelId, string $start, string $end, string $prevStart, string $prevEnd): array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null || empty($funnel['fases'])) {
            return ['count' => 0, 'total_visitantes' => 0, 'pct' => 0.0, 'delta_pct' => null];
        }

        $projectId = (int) $funnel['project_id'];
        $fase1 = $funnel['fases'][0]['event_name'];
        $eventsApi = new EventsApi();

        $count = $eventsApi->countActorsWithoutEvent($projectId, 'pageview', $fase1, $start, $end, $funnelId);
        $totalVisitantes = $eventsApi->countActorsForEvent($projectId, 'pageview', $start, $end);
        $pct = $totalVisitantes > 0 ? round(($count / $totalVisitantes) * 100, 1) : 0.0;

        $countAnterior = $eventsApi->countActorsWithoutEvent($projectId, 'pageview', $fase1, $prevStart, $prevEnd, $funnelId);
        $deltaPct = $countAnterior > 0 ? round((($count - $countAnterior) / $countAnterior) * 100, 1) : null;

        return [
            'count' => $count,
            'total_visitantes' => $totalVisitantes,
            'pct' => $pct,
            'delta_pct' => $deltaPct,
        ];
    }

    /**
     * Payload completo da página de detalhe: KPIs, ranking de páginas de entrada (RF-VF05),
     * origem+callout (RF-VF06/07), dispositivo+callout (RF-VF07) e a amostra padrão
     * (critério "mais longas").
     * @param int $funnelId
     * @param string $start
     * @param string $end
     * @param string $prevStart
     * @param string $prevEnd
     * @return array|null - null se o funil não existir/não tiver fases
     */
    public function getOverview(int $funnelId, string $start, string $end, string $prevStart, string $prevEnd): ?array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null || empty($funnel['fases'])) {
            return null;
        }

        $projectId = (int) $funnel['project_id'];
        $fase1 = $funnel['fases'][0]['event_name'];
        $eventsApi = new EventsApi();

        $sessoes = $this->montarSessoesSemFunil($projectId, $fase1, $start, $end, $funnelId);

        $atoresUnicos = [];
        foreach ($sessoes as $s) {
            $atoresUnicos[$s['tracking_user_id'] !== null ? 'u:' . $s['tracking_user_id'] : 'a:' . $s['anonymous_id']] = true;
        }
        $countSemFunil = count($atoresUnicos);
        $totalVisitantes = $eventsApi->countActorsForEvent($projectId, 'pageview', $start, $end);
        $pct = $totalVisitantes > 0 ? round(($countSemFunil / $totalVisitantes) * 100, 1) : 0.0;

        $countAnterior = $eventsApi->countActorsWithoutEvent($projectId, 'pageview', $fase1, $prevStart, $prevEnd, $funnelId);
        $deltaPct = $countAnterior > 0 ? round((($countSemFunil - $countAnterior) / $countAnterior) * 100, 1) : null;

        $paginasPorVisita = !empty($sessoes) ? round(array_sum(array_column($sessoes, 'paginas')) / count($sessoes), 1) : 0.0;

        $kpis = [
            'count' => $countSemFunil,
            'total_visitantes' => $totalVisitantes,
            'pct' => $pct,
            'entraram_no_funil' => max(0, $totalVisitantes - $countSemFunil),
            'paginas_por_visita' => $paginasPorVisita,
            'delta_pct' => $deltaPct,
        ];

        [$origemRanking, $origemCallout] = $this->breakdownComCallout($projectId, $start, $end, $sessoes, 'canal');
        [$dispositivoRanking, $dispositivoCallout] = $this->breakdownComCallout($projectId, $start, $end, $sessoes, 'dispositivo');

        $ordenadas = $this->ordenarSessoes($sessoes, 'mais_longas');

        return [
            'status' => 'success',
            'kpis' => $kpis,
            'entradas' => $this->rankingEntradas($sessoes),
            'origem' => ['ranking' => $origemRanking, 'callout' => $origemCallout],
            'dispositivo' => ['ranking' => $dispositivoRanking, 'callout' => $dispositivoCallout],
            'amostra' => $this->formatarAmostra($projectId, $ordenadas),
        ];
    }

    /**
     * Amostra filtrada/ordenada pra tela de detalhe (RF-VF08), usada pelo refetch via AJAX
     * quando o usuário troca o critério/origem no `<select>`.
     * @param int $funnelId
     * @param string $start
     * @param string $end
     * @param string $criterio - mais_longas|com_rage_click|aleatorias|mais_paginas
     * @param string|null $origemFiltro
     * @return array
     */
    public function getAmostra(int $funnelId, string $start, string $end, string $criterio, ?string $origemFiltro): array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null || empty($funnel['fases'])) {
            return ['status' => 'success', 'amostra' => []];
        }

        $projectId = (int) $funnel['project_id'];
        $fase1 = $funnel['fases'][0]['event_name'];

        $sessoes = $this->montarSessoesSemFunil($projectId, $fase1, $start, $end, $funnelId);
        $sessoes = $this->filtrarPorOrigem($sessoes, $origemFiltro);
        $ordenadas = $this->ordenarSessoes($sessoes, $criterio);

        return ['status' => 'success', 'amostra' => $this->formatarAmostra($projectId, $ordenadas)];
    }

    /**
     * Busca os eventos brutos pageview+rage_click do período (App\Models\Tracking\EventsApi::getPhaseEvents,
     * já genérico) e monta uma sessão por `properties.clarity_session_id`, só pra atores que
     * NÃO dispararam o evento da fase 1 no mesmo período. Como getPhaseEvents já ordena por
     * created ASC, o primeiro pageview de cada sessão (que define entrada/origem/dispositivo)
     * é sempre o primeiro visto no loop — sem precisar reordenar.
     * @param int $projectId
     * @param string $fase1Evento
     * @param string $start
     * @param string $end
     * @param int|null $funnelId - ver App\Models\Tracking\EventsApi::countEventsForPhase();
     *   filtra só a busca da fase 1 (abaixo), nunca o pageview/rage_click de baseline
     * @return array - session_id => dados agregados da sessão
     */
    private function montarSessoesSemFunil(int $projectId, string $fase1Evento, string $start, string $end, ?int $funnelId = null): array
    {
        $eventsApi = new EventsApi();

        $atoresComFase1 = [];
        foreach ($eventsApi->getPhaseEvents($projectId, [$fase1Evento], $start, $end, $funnelId) as $row) {
            $atoresComFase1[$this->chaveAtor($row)] = true;
        }

        $sessoes = [];
        foreach ($eventsApi->getPhaseEvents($projectId, ['pageview', 'rage_click'], $start, $end) as $row) {
            $chave = $this->chaveAtor($row);
            if (isset($atoresComFase1[$chave])) {
                continue;
            }

            $props = !empty($row['properties']) ? json_decode($row['properties'], true) : [];
            $sessionId = $props['clarity_session_id'] ?? ('sem-sessao-' . $chave);

            if (!isset($sessoes[$sessionId])) {
                $sessoes[$sessionId] = [
                    'session_id' => $sessionId,
                    'tracking_user_id' => $row['tracking_user_id'] !== null ? (int) $row['tracking_user_id'] : null,
                    'anonymous_id' => $row['anonymous_id'],
                    'primeiro_evento' => $row['created'],
                    'ultimo_evento' => $row['created'],
                    'paginas' => 0,
                    'rage_clicks' => 0,
                    'entrada_url' => null,
                    'device' => null,
                    'so' => null,
                    'navegador' => null,
                    'utm_source' => null,
                    'utm_medium' => null,
                    'referrer' => null,
                    'gclid' => null,
                    'gbraid' => null,
                    'wbraid' => null,
                    'dclid' => null,
                    'fbclid' => null,
                    'msclkid' => null,
                    'ttclid' => null,
                    'twclid' => null,
                    'li_fat_id' => null,
                    'epik' => null,
                    'sccid' => null,
                ];
            }

            $sessoes[$sessionId]['ultimo_evento'] = $row['created'];

            if ($row['event_name'] === 'pageview') {
                $sessoes[$sessionId]['paginas']++;
                if ($sessoes[$sessionId]['entrada_url'] === null) {
                    // Primeiro pageview desta sessão (a fila já chega ordenada por created ASC).
                    $sessoes[$sessionId]['entrada_url'] = $props['url'] ?? null;
                    $sessoes[$sessionId]['device'] = $props['device'] ?? null;
                    $sessoes[$sessionId]['so'] = $props['so'] ?? null;
                    $sessoes[$sessionId]['navegador'] = $props['navegador'] ?? null;
                    $sessoes[$sessionId]['utm_source'] = $props['utm_source'] ?? null;
                    $sessoes[$sessionId]['utm_medium'] = $props['utm_medium'] ?? null;
                    $sessoes[$sessionId]['referrer'] = $props['referrer'] ?? null;
                    foreach (['gclid', 'gbraid', 'wbraid', 'dclid', 'fbclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'epik', 'sccid'] as $clickId) {
                        $sessoes[$sessionId][$clickId] = $props[$clickId] ?? null;
                    }
                }
            } elseif ($row['event_name'] === 'rage_click') {
                $sessoes[$sessionId]['rage_clicks']++;
            }
        }

        return $sessoes;
    }

    private function duracaoSegundos(array $sessao): int
    {
        return max(0, strtotime($sessao['ultimo_evento']) - strtotime($sessao['primeiro_evento']));
    }

    /**
     * Ranking de páginas de entrada (RF-VF05) — por SESSÃO (não por ator), top 3 + "outras".
     */
    private function rankingEntradas(array $sessoes): array
    {
        $contagem = [];
        foreach ($sessoes as $s) {
            $url = $s['entrada_url'] ?: 'desconhecida';
            $contagem[$url] = ($contagem[$url] ?? 0) + 1;
        }
        arsort($contagem);

        $total = count($sessoes);
        $ranking = [];
        $outros = 0;
        $i = 0;
        foreach ($contagem as $url => $qtd) {
            $i++;
            if ($i <= 3) {
                $ranking[] = ['url' => $url, 'qtd' => $qtd, 'pct' => $total > 0 ? round($qtd / $total * 100, 1) : 0.0];
            } else {
                $outros += $qtd;
            }
        }
        if ($outros > 0) {
            $ranking[] = ['url' => 'outras', 'qtd' => $outros, 'pct' => $total > 0 ? round($outros / $total * 100, 1) : 0.0];
        }

        return $ranking;
    }

    /**
     * Ranking de canal/dispositivo (RF-VF06) por primeiro toque de todos os tempos do ator
     * (App\Models\Tracking\EventsApi::getFirstPageviewContexts — mesma fonte de
     * FunnelStatsApi::getAcquisitionBreakdown), comparando TODOS os visitantes do período
     * contra o subconjunto "sem funil", pra montar a taxa por segmento e o callout (RF-VF07).
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @param array $sessoesSemFunil
     * @param string $tipo - 'canal'|'dispositivo'
     * @return array - [array $ranking, array|null $callout]
     */
    private function breakdownComCallout(int $projectId, string $start, string $end, array $sessoesSemFunil, string $tipo): array
    {
        $atoresSemFunil = [];
        foreach ($sessoesSemFunil as $s) {
            $atoresSemFunil[$s['tracking_user_id'] !== null ? 'u:' . $s['tracking_user_id'] : 'a:' . $s['anonymous_id']] = true;
        }

        $eventsApi = new EventsApi();
        $todosAtores = [];
        foreach ($eventsApi->getPhaseEvents($projectId, ['pageview'], $start, $end) as $row) {
            $todosAtores[$this->chaveAtor($row)] = true;
        }

        $contextos = [];
        foreach ($eventsApi->getFirstPageviewContexts($projectId) as $row) {
            $chave = $this->chaveAtor($row);
            $contextos[$chave] = !empty($row['properties']) ? json_decode($row['properties'], true) : [];
        }

        $grupos = [];
        foreach (array_keys($todosAtores) as $chave) {
            $ctx = $contextos[$chave] ?? [];
            $label = $tipo === 'canal'
                ? ChannelClassifier::classifyChannel($ctx)
                : ChannelClassifier::classifyDevice($ctx);

            if (!isset($grupos[$label])) {
                $grupos[$label] = ['label' => $label, 'total' => 0, 'sem_funil' => 0];
            }
            $grupos[$label]['total']++;
            if (isset($atoresSemFunil[$chave])) {
                $grupos[$label]['sem_funil']++;
            }
        }

        // Duas porcentagens bem diferentes, de propósito: pct_composicao é "desse grupo
        // sem-funil, quanto veio de cada canal" (as barras do ranking, somam 100%);
        // taxa_sem_funil_pct é "desse canal, que fração virou sem-funil" (só usada pro
        // callout comparar canais entre si — não é exibida como barra).
        $totalSemFunil = array_sum(array_column($grupos, 'sem_funil'));
        foreach ($grupos as &$g) {
            $g['taxa_sem_funil_pct'] = $g['total'] > 0 ? round($g['sem_funil'] / $g['total'] * 100, 1) : 0.0;
            $g['pct_composicao'] = $totalSemFunil > 0 ? round($g['sem_funil'] / $totalSemFunil * 100, 1) : 0.0;
        }
        unset($g);

        $ranking = array_values($grupos);
        usort($ranking, function ($a, $b) { return $b['sem_funil'] <=> $a['sem_funil']; });

        return [$ranking, $this->calcularCallout($ranking, $tipo)];
    }

    /**
     * RF-VF07 — dispara quando o pior segmento elegível (volume >= MIN_VOLUME_CALLOUT) tem
     * taxa_sem_funil_pct pelo menos DESVIO_MINIMO_PP acima do melhor segmento elegível.
     */
    private function calcularCallout(array $ranking, string $tipo): ?array
    {
        $elegiveis = array_values(array_filter($ranking, function ($g) { return $g['total'] >= self::MIN_VOLUME_CALLOUT; }));
        if (count($elegiveis) < 2) {
            return null;
        }

        $melhor = $elegiveis[0];
        foreach ($elegiveis as $g) {
            if ($g['taxa_sem_funil_pct'] < $melhor['taxa_sem_funil_pct']) {
                $melhor = $g;
            }
        }

        $pior = null;
        foreach ($elegiveis as $g) {
            if ($g['label'] === $melhor['label']) {
                continue;
            }
            if ($pior === null || $g['taxa_sem_funil_pct'] > $pior['taxa_sem_funil_pct']) {
                $pior = $g;
            }
        }
        if ($pior === null) {
            return null;
        }

        $diff = round($pior['taxa_sem_funil_pct'] - $melhor['taxa_sem_funil_pct'], 1);
        if ($diff < self::DESVIO_MINIMO_PP) {
            return null;
        }

        $texto = "\"{$pior['label']}\" tem taxa de \"sem funil\" {$diff}pp maior que \"{$melhor['label']}\".";
        if ($tipo === 'dispositivo') {
            $texto = "\"{$pior['label']}\" tem taxa de \"sem funil\" {$diff}pp maior que \"{$melhor['label']}\" — vale cruzar com Saúde & Anomalias.";
        }

        return ['segmento' => $pior['label'], 'referencia' => $melhor['label'], 'diferenca_pp' => $diff, 'texto' => $texto];
    }

    /**
     * @param array $sessoes
     * @param string|null $origemFiltro
     * @return array - sessões cuja origem DAQUELA SESSÃO (não first-touch do ator, ver
     *   decisão de design no plano — RF-VF05 é por sessão) bate com o filtro
     */
    private function filtrarPorOrigem(array $sessoes, ?string $origemFiltro): array
    {
        if (empty($origemFiltro)) {
            return $sessoes;
        }
        return array_filter($sessoes, function ($s) use ($origemFiltro) {
            return ChannelClassifier::classifyChannel($s) === $origemFiltro;
        });
    }

    /**
     * RNF-VF02 — "aleatorias" não é RAND() a cada chamada: ordena por crc32(session_id),
     * que devolve sempre o mesmo número pra mesma sessão, então o resultado "parece"
     * embaralhado mas é sempre o mesmo pro mesmo conjunto de dados.
     */
    private function ordenarSessoes(array $sessoes, string $criterio): array
    {
        $lista = array_values($sessoes);

        switch ($criterio) {
            case 'com_rage_click':
                $lista = array_values(array_filter($lista, function ($s) { return $s['rage_clicks'] > 0; }));
                usort($lista, function ($a, $b) { return $b['rage_clicks'] <=> $a['rage_clicks']; });
                break;
            case 'mais_paginas':
                usort($lista, function ($a, $b) { return $b['paginas'] <=> $a['paginas']; });
                break;
            case 'aleatorias':
                usort($lista, function ($a, $b) { return crc32($a['session_id']) <=> crc32($b['session_id']); });
                break;
            case 'mais_longas':
            default:
                $duracao = [$this, 'duracaoSegundos'];
                usort($lista, function ($a, $b) use ($duracao) { return $duracao($b) <=> $duracao($a); });
                break;
        }

        return $lista;
    }

    /**
     * Monta as linhas finais da amostra (RF-VF08/RF-VF09) — já com o link de gravação do
     * Clarity, no mesmo esquema já usado em FunnelStatsApi::getStuckLeads().
     */
    private function formatarAmostra(int $projectId, array $sessoesOrdenadas): array
    {
        $sessoesOrdenadas = array_slice($sessoesOrdenadas, 0, self::TAMANHO_AMOSTRA);
        if (empty($sessoesOrdenadas)) {
            return [];
        }

        $projectsApi = new ProjectsApi();
        $projectRow = $projectsApi->getById($projectId);
        $clarityProjectId = $projectRow['gotData'] ? ($projectRow['data']['clarity_project_id'] ?? null) : null;

        $trackingUserIds = [];
        foreach ($sessoesOrdenadas as $s) {
            if ($s['tracking_user_id'] !== null) {
                $trackingUserIds[] = $s['tracking_user_id'];
            }
        }
        $trackingUsersApi = new TrackingUsersApi();
        $usuariosPorId = !empty($trackingUserIds) ? $trackingUsersApi->findByIds($trackingUserIds) : [];

        $resultado = [];
        foreach ($sessoesOrdenadas as $s) {
            $usuario = $s['tracking_user_id'] !== null ? ($usuariosPorId[$s['tracking_user_id']] ?? null) : null;
            $customUserId = $usuario['email'] ?? $s['anonymous_id'];
            // Sessões sem clarity_session_id (eventos antigos, ou Clarity desligado) caem no
            // fallback 'sem-sessao-{ator}' montado em montarSessoesSemFunil() — não é um id
            // de sessão real do Clarity, então não faz sentido usar como CustomSessionId.
            $claritySessionId = str_starts_with($s['session_id'], 'sem-sessao-') ? null : $s['session_id'];

            $resultado[] = [
                'tracking_user_id' => $s['tracking_user_id'],
                'email' => $usuario['email'] ?? null,
                'nome' => $usuario['nome'] ?? null,
                'anonymous_id' => $s['anonymous_id'],
                'entrada_url' => $s['entrada_url'],
                'duracao_segundos' => $this->duracaoSegundos($s),
                'paginas' => $s['paginas'],
                'rage_clicks' => $s['rage_clicks'],
                'dispositivo' => ChannelClassifier::classifyDevice($s),
                'origem' => ChannelClassifier::classifyChannel($s),
                'sessao_url' => ($clarityProjectId && $claritySessionId)
                    ? ClarityLinkBuilder::build($clarityProjectId, $customUserId, $claritySessionId)
                    : null,
            ];
        }

        return $resultado;
    }
}
