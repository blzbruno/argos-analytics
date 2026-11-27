<?php

namespace App\Models\Tracking;

/**
 * Orquestra App\Models\Tracking\FunnelsApi (MySQL — fases configuradas) e
 * App\Models\Tracking\EventsApi (Postgres — eventos brutos) para montar o payload
 * completo da tela de Dashboard do Funil (visualização de funil, KPIs, insights e
 * lista de leads/usuários parados). Implementa o fluxo de cálculo descrito na
 * seção 10 do PRD.
 *
 * PHP version 8.3
 */
class FunnelStatsApi
{
    private function severity(float $dropOffPct): string
    {
        if ($dropOffPct > 30) {
            return 'high';
        }
        if ($dropOffPct >= 15) {
            return 'mid';
        }
        return 'low';
    }

    private function formatDuration(?float $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }
        $seconds = (int) round($seconds);
        $dias = intdiv($seconds, 86400);
        $horas = intdiv($seconds % 86400, 3600);
        $minutos = intdiv($seconds % 3600, 60);

        if ($dias > 0) {
            return $dias . 'd ' . $horas . 'h';
        }
        if ($horas > 0) {
            return $horas . 'h ' . $minutos . 'min';
        }
        if ($minutos > 0) {
            return $minutos . 'min';
        }
        return $seconds . 's';
    }

    /**
     * Monta o payload de estatísticas do funil (barras, % de conversão, tempo entre
     * fases, KPIs e insights automáticos) para um período.
     * @param int $funnelId
     * @param string $start - 'Y-m-d H:i:s'
     * @param string $end - 'Y-m-d H:i:s'
     * @param string|null $prevStart - início do período anterior, para comparação de KPIs
     * @param string|null $prevEnd
     * @return array
     */
    public function getFunnelStats(int $funnelId, string $start, string $end, ?string $prevStart = null, ?string $prevEnd = null): array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null) {
            return ['status' => 'error', 'status-message' => 'Funil não encontrado'];
        }

        $projectId = (int) $funnel['project_id'];
        $fases = $funnel['fases'];
        $eventsApi = new EventsApi();

        $fasesResult = [];
        $primeiraContagem = 0;
        foreach ($fases as $i => $fase) {
            $total = $eventsApi->countActorsForEvent($projectId, $fase['event_name'], $start, $end, $funnelId);
            if ($i === 0) {
                $primeiraContagem = $total;
            }
            $fasesResult[] = [
                'id' => (int) $fase['id'],
                'nome' => $fase['nome'],
                'event_name' => $fase['event_name'],
                'total' => $total,
                'pct_funil' => $primeiraContagem > 0 ? round(($total / $primeiraContagem) * 100, 1) : 0.0,
                'pct_conversao_fase_anterior' => $i === 0 ? 100.0 : 0.0,
            ];
        }

        $transicoes = [];
        $maiorGargalo = null;
        for ($i = 0; $i < count($fases) - 1; $i++) {
            $stats = $eventsApi->transitionStats($projectId, $fases[$i]['event_name'], $fases[$i + 1]['event_name'], $start, $end, $funnelId);

            $transicao = [
                'de' => $fases[$i]['nome'],
                'para' => $fases[$i + 1]['nome'],
                'tempo_medio_segundos' => $stats['tempo_medio_segundos'],
                'tempo_medio_formatado' => $this->formatDuration($stats['tempo_medio_segundos']),
                'tempo_mediano_segundos' => $stats['tempo_mediano_segundos'],
                'tempo_mediano_formatado' => $this->formatDuration($stats['tempo_mediano_segundos']),
                'drop_off_pct' => $stats['drop_off_pct'],
                'severidade' => $this->severity($stats['drop_off_pct']),
            ];
            $transicoes[] = $transicao;

            if ($fasesResult[$i]['total'] > 0) {
                $fasesResult[$i + 1]['pct_conversao_fase_anterior'] = round(($fasesResult[$i + 1]['total'] / $fasesResult[$i]['total']) * 100, 1);
            }

            if ($maiorGargalo === null || $transicao['drop_off_pct'] > $maiorGargalo['drop_off_pct']) {
                $maiorGargalo = $transicao;
            }
        }

        $entradas = $fasesResult[0]['total'] ?? 0;
        $ultimaFase = !empty($fasesResult) ? end($fasesResult) : null;
        $conversaoPontaAPonta = ($entradas > 0 && $ultimaFase) ? round(($ultimaFase['total'] / $entradas) * 100, 1) : 0.0;

        // Tempo médio "até ativação": soma dos tempos médios de cada transição configurada
        // (proxy simples — a "ativação" é a última fase do funil configurado pelo admin).
        $tempoAtivacaoSegundos = null;
        if (!empty($transicoes)) {
            $soma = 0.0;
            $temAlgum = false;
            foreach ($transicoes as $t) {
                if ($t['tempo_medio_segundos'] !== null) {
                    $soma += $t['tempo_medio_segundos'];
                    $temAlgum = true;
                }
            }
            $tempoAtivacaoSegundos = $temAlgum ? $soma : null;
        }

        $kpis = [
            'entradas' => $entradas,
            'conversao_ponta_a_ponta_pct' => $conversaoPontaAPonta,
            'maior_gargalo' => $maiorGargalo,
            'tempo_ativacao_segundos' => $tempoAtivacaoSegundos,
            'tempo_ativacao_formatado' => $this->formatDuration($tempoAtivacaoSegundos),
        ];

        if ($prevStart !== null && $prevEnd !== null && !empty($fases)) {
            $entradasAnterior = $eventsApi->countActorsForEvent($projectId, $fases[0]['event_name'], $prevStart, $prevEnd, $funnelId);
            $kpis['entradas_delta_pct'] = $entradasAnterior > 0 ? round((($entradas - $entradasAnterior) / $entradasAnterior) * 100, 1) : null;
        }

        // "Visitantes sem funil" — card de KPI
        // leve, só contagens; a análise pesada por sessão fica na página de detalhe dedicada.
        $semFunil = null;
        if ($prevStart !== null && $prevEnd !== null && !empty($fases)) {
            $visitorsWithoutFunnelApi = new VisitorsWithoutFunnelApi();
            $semFunil = $visitorsWithoutFunnelApi->getWidgetSummary($funnelId, $start, $end, $prevStart, $prevEnd);
        }

        return [
            'status' => 'success',
            'funil' => ['id' => (int) $funnel['id'], 'nome' => $funnel['nome'], 'project_id' => $projectId],
            'kpis' => $kpis,
            'fases' => $fasesResult,
            'transicoes' => $transicoes,
            'insights' => $this->buildInsights($fasesResult, $transicoes, $maiorGargalo),
            'aquisicao' => $this->getAcquisitionBreakdown($funnelId, $start, $end),
            'sem_funil' => $semFunil,
        ];
    }

    /**
     * Cruza a origem/canal de aquisição (primeiro pageview de cada ator, ver
     * EventsApi::getFirstPageviewContexts) com quem entrou e quem converteu no funil no
     * período — "Origem e canal de aquisição" no dashboard do funil.
     * @param int $funnelId
     * @param string $start
     * @param string $end
     * @return array - ['canais' => [...], 'dispositivos' => [...]], cada linha com entradas/conversoes/conversao_pct
     */
    public function getAcquisitionBreakdown(int $funnelId, string $start, string $end): array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null || count($funnel['fases']) < 2) {
            return ['canais' => [], 'dispositivos' => []];
        }

        $projectId = (int) $funnel['project_id'];
        $fases = $funnel['fases'];
        $primeiraFase = $fases[0]['event_name'];
        $ultimaFase = end($fases)['event_name'];

        $eventsApi = new EventsApi();

        $chaveAtor = function (array $row): string {
            return $row['tracking_user_id'] !== null ? ('u:' . $row['tracking_user_id']) : ('a:' . $row['anonymous_id']);
        };

        $entrantes = [];
        foreach ($eventsApi->getPhaseEvents($projectId, [$primeiraFase], $start, $end, $funnelId) as $row) {
            $entrantes[$chaveAtor($row)] = true;
        }
        if (empty($entrantes)) {
            return ['canais' => [], 'dispositivos' => []];
        }

        $convertidos = [];
        foreach ($eventsApi->getPhaseEvents($projectId, [$ultimaFase], $start, $end, $funnelId) as $row) {
            $convertidos[$chaveAtor($row)] = true;
        }

        $contextos = [];
        foreach ($eventsApi->getFirstPageviewContexts($projectId) as $row) {
            $contextos[$chaveAtor($row)] = !empty($row['properties']) ? json_decode($row['properties'], true) : [];
        }

        $canais = [];
        $dispositivos = [];
        foreach (array_keys($entrantes) as $chave) {
            $ctx = $contextos[$chave] ?? [];
            $converteu = isset($convertidos[$chave]);

            $canal = ChannelClassifier::classifyChannel($ctx);
            if (!isset($canais[$canal])) {
                $canais[$canal] = ['canal' => $canal, 'entradas' => 0, 'conversoes' => 0];
            }
            $canais[$canal]['entradas']++;
            if ($converteu) { $canais[$canal]['conversoes']++; }

            $device = ChannelClassifier::classifyDevice($ctx);
            if (!isset($dispositivos[$device])) {
                $dispositivos[$device] = ['dispositivo' => $device, 'entradas' => 0, 'conversoes' => 0];
            }
            $dispositivos[$device]['entradas']++;
            if ($converteu) { $dispositivos[$device]['conversoes']++; }
        }

        return [
            'canais' => $this->finalizarBreakdown($canais),
            'dispositivos' => $this->finalizarBreakdown($dispositivos),
        ];
    }

    /**
     * Calcula conversao_pct e ordena por volume de entradas (maior primeiro).
     * @param array $grupos
     * @return array
     */
    private function finalizarBreakdown(array $grupos): array
    {
        $resultado = array_values($grupos);
        foreach ($resultado as &$g) {
            $g['conversao_pct'] = $g['entradas'] > 0 ? round(($g['conversoes'] / $g['entradas']) * 100, 1) : 0.0;
        }
        unset($g);

        usort($resultado, function ($a, $b) { return $b['entradas'] <=> $a['entradas']; });
        return $resultado;
    }

    private function buildInsights(array $fasesResult, array $transicoes, ?array $maiorGargalo): array
    {
        $insights = [];

        if ($maiorGargalo !== null && $maiorGargalo['drop_off_pct'] > 0) {
            $insights[] = [
                'tipo' => $maiorGargalo['drop_off_pct'] > 30 ? 'warn' : 'info',
                // 'categoria' identifica o widget pro tooltip explicativo do front (JS não
                // consegue diferenciar pelo 'tipo' sozinho — este e o insight de total da
                // última fase podem ambos ser 'info').
                'categoria' => 'gargalo',
                'texto' => "\"{$maiorGargalo['de']}\" é o maior gargalo até \"{$maiorGargalo['para']}\", com {$maiorGargalo['drop_off_pct']}% de queda.",
            ];
        }

        if (count($transicoes) > 1) {
            $melhor = null;
            foreach ($transicoes as $t) {
                if ($melhor === null || $t['drop_off_pct'] < $melhor['drop_off_pct']) {
                    $melhor = $t;
                }
            }
            if ($melhor !== null) {
                $convPct = round(100 - $melhor['drop_off_pct'], 1);
                $insights[] = [
                    'tipo' => 'ok',
                    'categoria' => 'conversao',
                    'texto' => "Quem chega em \"{$melhor['de']}\" converte para \"{$melhor['para']}\" em {$convPct}% dos casos.",
                ];
            }
        }

        if (!empty($fasesResult)) {
            $ultima = end($fasesResult);
            $insights[] = [
                'tipo' => 'info',
                'categoria' => 'total_fase',
                'texto' => "{$ultima['total']} usuários alcançaram a última fase (\"{$ultima['nome']}\") no período.",
            ];
        }

        return $insights;
    }

    /**
     * Monta a lista paginada de leads do funil, com a fase atual e "parado em" de cada
     * um (RF23). A determinação de fase atual/parado é feita aqui em PHP, cruzando os
     * eventos brutos do período com a lista ordenada de fases — evita window functions
     * frágeis e mantém a regra de negócio testável no Model.
     * @param int $funnelId
     * @param array $filtros - ['parado_em','fase_atual','parado_ha_dias','busca']
     * @param int $start - offset de paginação
     * @param int $length - tamanho de página
     * @param string $periodoInicio
     * @param string $periodoFim
     * @return array
     */
    public function getStuckLeads(int $funnelId, array $filtros, int $start, int $length, string $periodoInicio, string $periodoFim): array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null || empty($funnel['fases'])) {
            return ['recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []];
        }

        $projectId = (int) $funnel['project_id'];

        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById($projectId);
        $clarityProjectId = $project['gotData'] ? ($project['data']['clarity_project_id'] ?? null) : null;

        $fases = $funnel['fases'];
        $eventNames = array_column($fases, 'event_name');

        $ordemPorEvento = [];
        $nomePorEvento = [];
        foreach ($fases as $i => $fase) {
            $ordemPorEvento[$fase['event_name']] = $i;
            $nomePorEvento[$fase['event_name']] = $fase['nome'];
        }

        $eventsApi = new EventsApi();
        $rows = $eventsApi->getPhaseEvents($projectId, $eventNames, $periodoInicio, $periodoFim, $funnelId);

        $atores = [];
        foreach ($rows as $row) {
            $trackingUserId = $row['tracking_user_id'] !== null ? (int) $row['tracking_user_id'] : null;
            $anonymousId = $row['anonymous_id'];
            $actorKey = $trackingUserId !== null ? ('u:' . $trackingUserId) : ('a:' . $anonymousId);

            if (!isset($atores[$actorKey])) {
                $atores[$actorKey] = [
                    'tracking_user_id' => $trackingUserId,
                    'anonymous_id' => $anonymousId,
                    'fases_alcancadas' => [],
                    'ultima_atividade' => $row['created'],
                ];
            }

            $eventName = $row['event_name'];
            if (!isset($atores[$actorKey]['fases_alcancadas'][$eventName])) {
                $atores[$actorKey]['fases_alcancadas'][$eventName] = $row['created'];
            }
            if ($row['created'] > $atores[$actorKey]['ultima_atividade']) {
                $atores[$actorKey]['ultima_atividade'] = $row['created'];
            }
        }

        // Segunda fonte, por ator: página de entrada/dispositivo/origem/páginas/rage clicks
        // pro modal de detalhes da sessão (front). Passada única sobre pageview+rage_click do
        // período inteiro — mesmo princípio de App\Models\Tracking\VisitorsWithoutFunnelApi
        // (nunca N+1 query por linha). getPhaseEvents já ordena por created ASC, então o
        // primeiro pageview visto de cada ator é sempre o primeiro cronologicamente.
        $atividadePorAtor = [];
        foreach ($eventsApi->getPhaseEvents($projectId, ['pageview', 'rage_click'], $periodoInicio, $periodoFim) as $row) {
            $trackingUserId = $row['tracking_user_id'] !== null ? (int) $row['tracking_user_id'] : null;
            $actorKey = $trackingUserId !== null ? ('u:' . $trackingUserId) : ('a:' . $row['anonymous_id']);

            if (!isset($atividadePorAtor[$actorKey])) {
                $atividadePorAtor[$actorKey] = [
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
            if ($row['created'] > $atividadePorAtor[$actorKey]['ultimo_evento']) {
                $atividadePorAtor[$actorKey]['ultimo_evento'] = $row['created'];
            }

            if ($row['event_name'] === 'pageview') {
                $atividadePorAtor[$actorKey]['paginas']++;
                if ($atividadePorAtor[$actorKey]['entrada_url'] === null) {
                    $props = !empty($row['properties']) ? json_decode($row['properties'], true) : [];
                    $atividadePorAtor[$actorKey]['entrada_url'] = $props['url'] ?? null;
                    $atividadePorAtor[$actorKey]['device'] = $props['device'] ?? null;
                    $atividadePorAtor[$actorKey]['so'] = $props['so'] ?? null;
                    $atividadePorAtor[$actorKey]['navegador'] = $props['navegador'] ?? null;
                    $atividadePorAtor[$actorKey]['utm_source'] = $props['utm_source'] ?? null;
                    $atividadePorAtor[$actorKey]['utm_medium'] = $props['utm_medium'] ?? null;
                    $atividadePorAtor[$actorKey]['referrer'] = $props['referrer'] ?? null;
                    foreach (['gclid', 'gbraid', 'wbraid', 'dclid', 'fbclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'epik', 'sccid'] as $clickId) {
                        $atividadePorAtor[$actorKey][$clickId] = $props[$clickId] ?? null;
                    }
                }
            } elseif ($row['event_name'] === 'rage_click') {
                $atividadePorAtor[$actorKey]['rage_clicks']++;
            }
        }

        $trackingUserIds = array_filter(array_column($atores, 'tracking_user_id'));
        $trackingUsersApi = new TrackingUsersApi();
        $usuariosPorId = !empty($trackingUserIds) ? $trackingUsersApi->findByIds($trackingUserIds) : [];

        $agora = new \DateTime();
        $leads = [];
        foreach ($atores as $actorKey => $ator) {
            $maiorOrdem = -1;
            $faseAtualEvento = null;
            foreach (array_keys($ator['fases_alcancadas']) as $eventName) {
                $ordem = $ordemPorEvento[$eventName] ?? -1;
                if ($ordem > $maiorOrdem) {
                    $maiorOrdem = $ordem;
                    $faseAtualEvento = $eventName;
                }
            }
            if ($faseAtualEvento === null) {
                continue;
            }

            $proximaOrdem = $maiorOrdem + 1;
            $proximoEvento = array_search($proximaOrdem, $ordemPorEvento, true);
            $parado = $proximoEvento === false || !isset($ator['fases_alcancadas'][$proximoEvento]);

            $ultimaAtividadeDt = new \DateTime($ator['ultima_atividade']);
            $paradoHaDias = $agora->diff($ultimaAtividadeDt)->days;

            $usuario = $ator['tracking_user_id'] !== null ? ($usuariosPorId[$ator['tracking_user_id']] ?? null) : null;
            $faseAtualNome = $nomePorEvento[$faseAtualEvento] ?? $faseAtualEvento;

            // CustomUserId precisa ser exatamente o mesmo valor cru que o SDK passou ao
            // window.clarity('identify', ...): o e-mail depois de identificado, o
            // anonymous_id antes disso (App\Models\Tracking\SnippetApi tagueia os dois casos).
            $customUserId = $usuario['email'] ?? $ator['anonymous_id'];
            $claritySessionId = $clarityProjectId
                ? $eventsApi->getLastClaritySessionId($projectId, $ator['tracking_user_id'], $ator['anonymous_id'])
                : null;

            $atividade = $atividadePorAtor[$actorKey] ?? null;
            $primeiroEvento = $atividade['primeiro_evento'] ?? $ator['ultima_atividade'];
            $ultimoEventoGeral = ($atividade !== null && $atividade['ultimo_evento'] > $ator['ultima_atividade'])
                ? $atividade['ultimo_evento']
                : $ator['ultima_atividade'];

            $lead = [
                'actor_key' => $actorKey,
                // Presente só quando o lead já se identificou (RF15) — o front usa isso pra
                // oferecer "Ver perfil completo" dentro da modal de detalhes da sessão.
                'tracking_user_id' => $ator['tracking_user_id'],
                'email' => $usuario['email'] ?? null,
                'nome' => $usuario['nome'] ?? null,
                'anonymous_id' => $ator['anonymous_id'],
                'fase_atual' => $faseAtualNome,
                'parado_em' => $parado ? $faseAtualNome : null,
                'ultima_atividade' => $ator['ultima_atividade'],
                'parado_ha_dias' => $paradoHaDias,
                // Campos de sessão (pageview+rage_click do período) pro modal de detalhes —
                // mesmo formato usado por App\Models\Tracking\VisitorsWithoutFunnelApi::formatarAmostra.
                'entrada_url' => $atividade['entrada_url'] ?? null,
                'duracao_segundos' => max(0, strtotime($ultimoEventoGeral) - strtotime($primeiroEvento)),
                'paginas' => $atividade['paginas'] ?? 0,
                'rage_clicks' => $atividade['rage_clicks'] ?? 0,
                'dispositivo' => ChannelClassifier::classifyDevice($atividade ?? []),
                'origem' => ChannelClassifier::classifyChannel($atividade ?? []),
                // Usado pela modal de detalhes da sessão pro botão "Ver gravação →" — já
                // estreita por CustomUserId + CustomSessionId, a sessão específica em que o
                // lead ficou parado, quando conhecida.
                'sessao_url' => $clarityProjectId ? ClarityLinkBuilder::build($clarityProjectId, $customUserId, $claritySessionId) : null,
            ];

            if (!empty($filtros['parado_em']) && $lead['parado_em'] !== $filtros['parado_em']) {
                continue;
            }
            if (!empty($filtros['fase_atual']) && $lead['fase_atual'] !== $filtros['fase_atual']) {
                continue;
            }
            if (!empty($filtros['parado_ha_dias']) && $paradoHaDias < (int) $filtros['parado_ha_dias']) {
                continue;
            }
            if (!empty($filtros['busca'])) {
                $busca = mb_strtolower($filtros['busca']);
                $alvo = mb_strtolower(($lead['email'] ?? '') . ' ' . ($lead['nome'] ?? '') . ' ' . $lead['anonymous_id']);
                if (strpos($alvo, $busca) === false) {
                    continue;
                }
            }

            $leads[] = $lead;
        }

        usort($leads, function ($a, $b) {
            return strcmp($b['ultima_atividade'], $a['ultima_atividade']);
        });

        $total = count($leads);
        $pagina = array_slice($leads, $start, $length);

        return [
            'recordsTotal' => $total,
            'recordsFiltered' => $total,
            'data' => $pagina,
        ];
    }
}
