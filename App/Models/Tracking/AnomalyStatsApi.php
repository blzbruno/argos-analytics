<?php

namespace App\Models\Tracking;

/**
 * Orquestra App\Models\Tracking\EventsApi (Postgres — rage_click/js_error, que são só mais
 * event_name na tabela `events` já existente) pra montar o payload da tela "Saúde &
 * Anomalias" (visão geral) e da tela de detalhe de um erro de JS agrupado.
 *
 * Severidade (RF-A10) é calculada com limiares fixos direto dos exemplos do PRD — sem
 * tabela de configuração nesta fase (ver "Contexto" do plano: sem tela pra editar, uma
 * tabela `anomaly_thresholds` ficaria sem nenhum jeito de ser escrita).
 *
 * PHP version 8.3
 */
class AnomalyStatsApi
{
    private const LIMIAR_CRITICO_OCORRENCIAS = 100;
    private const LIMIAR_CRITICO_ATORES = 50;
    private const LIMIAR_AVISO_OCORRENCIAS = 10;

    /**
     * RF-A10 — crítico se ocorrências OU atores únicos passarem do limiar; aviso se só
     * ocorrências passarem de um piso mínimo; senão normal (não aparece no feed).
     */
    private function severidade(int $ocorrencias, int $atoresUnicos): string
    {
        if ($ocorrencias > self::LIMIAR_CRITICO_OCORRENCIAS || $atoresUnicos > self::LIMIAR_CRITICO_ATORES) {
            return 'crit';
        }
        if ($ocorrencias > self::LIMIAR_AVISO_OCORRENCIAS) {
            return 'warn';
        }
        return 'normal';
    }

    /**
     * RF-A11 — compara ocorrências do período atual com o mesmo grupo no período anterior
     * de mesma duração. >10% de variação conta como tendência, senão "estável".
     */
    private function tendencia(int $atual, int $anterior): string
    {
        if ($anterior === 0) {
            return $atual > 0 ? 'subindo' : 'estavel';
        }
        $variacaoPct = (($atual - $anterior) / $anterior) * 100;
        if ($variacaoPct > 10) {
            return 'subindo';
        }
        if ($variacaoPct < -10) {
            return 'caindo';
        }
        return 'estavel';
    }

    /**
     * Rótulo legível de um grupo de rage click, tipo "button#finalizar-compra" ou
     * "a.plano-anual" — fallback pra texto visível truncado quando falta id/classe (risco
     * documentado na seção 11 do PRD).
     */
    private function elementoLabel(array $grupo): string
    {
        $tag = strtolower($grupo['elemento_tag'] ?? '?');
        if (!empty($grupo['elemento_id'])) {
            return $tag . '#' . $grupo['elemento_id'];
        }
        if (!empty($grupo['elemento_classe'])) {
            $primeiraClasse = trim(explode(' ', $grupo['elemento_classe'])[0]);
            if ($primeiraClasse !== '') {
                return $tag . '.' . $primeiraClasse;
            }
        }
        if (!empty($grupo['elemento_texto'])) {
            return $tag . ' "' . mb_substr($grupo['elemento_texto'], 0, 24) . '"';
        }
        return $tag;
    }

    /**
     * Payload da tela "Saúde & Anomalias" (visão geral): KPIs, feed de alertas, ranking de
     * rage clicks e lista de erros de JS agrupados — todos já com severidade/tendência.
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @param string $prevStart
     * @param string $prevEnd
     * @param int|null $funnelId - quando informado, restringe tudo aos atores que dispararam
     *   pelo menos um evento de fase deste funil no respectivo período (ver atoresDoFunil()).
     * @return array
     */
    public function getOverview(int $projectId, string $start, string $end, string $prevStart, string $prevEnd, ?int $funnelId = null): array
    {
        $eventsApi = new EventsApi();

        [$tuidsAtual, $aidsAtual] = $funnelId !== null ? $this->atoresDoFunil($funnelId, $start, $end) : [null, null];
        [$tuidsAnterior, $aidsAnterior] = $funnelId !== null ? $this->atoresDoFunil($funnelId, $prevStart, $prevEnd) : [null, null];

        $rageClicksAtual = $eventsApi->getRageClickRanking($projectId, $start, $end, null, $tuidsAtual, $aidsAtual);
        $rageClicksAnterior = $eventsApi->getRageClickRanking($projectId, $prevStart, $prevEnd, null, $tuidsAnterior, $aidsAnterior);
        $jsErrorsAtual = $eventsApi->getJsErrorGroups($projectId, $start, $end, $tuidsAtual, $aidsAtual);
        $jsErrorsAnterior = $eventsApi->getJsErrorGroups($projectId, $prevStart, $prevEnd, $tuidsAnterior, $aidsAnterior);

        $indiceRageAnterior = [];
        foreach ($rageClicksAnterior as $g) {
            $indiceRageAnterior[$this->chaveRage($g)] = (int) $g['ocorrencias'];
        }
        $indiceErroAnterior = [];
        foreach ($jsErrorsAnterior as $g) {
            $indiceErroAnterior[$this->chaveErro($g)] = (int) $g['ocorrencias'];
        }

        $rageClicksResult = [];
        foreach ($rageClicksAtual as $g) {
            $ocorrencias = (int) $g['ocorrencias'];
            $sessoes = (int) $g['sessoes'];
            $anterior = $indiceRageAnterior[$this->chaveRage($g)] ?? 0;

            $rageClicksResult[] = [
                'elemento' => $this->elementoLabel($g),
                'url' => $g['url'],
                'ocorrencias' => $ocorrencias,
                'sessoes' => $sessoes,
                'severidade' => $this->severidade($ocorrencias, $sessoes),
                'tendencia' => $this->tendencia($ocorrencias, $anterior),
            ];
        }

        $jsErrorsResult = [];
        $navegadoresPorGrupo = [];
        foreach ($jsErrorsAtual as $g) {
            $ocorrencias = (int) $g['ocorrencias'];
            $usuarios = (int) $g['usuarios'];
            $anterior = $indiceErroAnterior[$this->chaveErro($g)] ?? 0;
            $source = (string) ($g['source'] ?? '');
            $line = (string) ($g['line'] ?? '');

            // Usado só pra montar o insight informativo de concentração por navegador, abaixo.
            $navegadores = $eventsApi->getJsErrorBrowserBreakdown($projectId, $g['message'], $source, $line, $start, $end);
            $navegadoresPorGrupo[$this->chaveErro($g)] = $navegadores;

            $jsErrorsResult[] = [
                'message' => $g['message'],
                'source' => $g['source'],
                'line' => $g['line'],
                'origem' => (!empty($g['source']) ? $g['source'] : '?') . (!empty($g['line']) ? ':' . $g['line'] : ''),
                'ocorrencias' => $ocorrencias,
                'usuarios' => $usuarios,
                'severidade' => $this->severidade($ocorrencias, $usuarios),
                'tendencia' => $this->tendencia($ocorrencias, $anterior),
                'primeira_ocorrencia' => $g['primeira_ocorrencia'],
                'ultima_ocorrencia' => $g['ultima_ocorrencia'],
            ];
        }

        $totalRageClicks = array_sum(array_column($rageClicksResult, 'ocorrencias'));
        $totalJsErrorsOcorrencias = array_sum(array_column($jsErrorsResult, 'ocorrencias'));
        $totalEventosProjeto = $eventsApi->countProjectEvents($projectId, $start, $end, $tuidsAtual, $aidsAtual);

        $kpis = [
            'rage_clicks_total' => $totalRageClicks,
            'js_errors_unicos' => count($jsErrorsResult),
            'js_errors_ocorrencias' => $totalJsErrorsOcorrencias,
            'taxa_erro_pct' => $totalEventosProjeto > 0 ? round(($totalJsErrorsOcorrencias / $totalEventosProjeto) * 100, 1) : 0.0,
        ];

        return [
            'status' => 'success',
            'kpis' => $kpis,
            'feed' => $this->buildFeed($rageClicksResult, $jsErrorsResult, $navegadoresPorGrupo),
            'rage_clicks' => $rageClicksResult,
            'js_errors' => $jsErrorsResult,
        ];
    }

    /**
     * Atores (tracking_user_id/anonymous_id) que dispararam pelo menos um evento de fase do
     * funil no período — é essa a definição de "está no funil" usada pro filtro "por funil"
     * das anomalias (rage_click/js_error não têm fase própria, então o filtro é por quem
     * está passando pelo funil, não por evento). Mesma fonte que já alimenta
     * FunnelStatsApi::getStuckLeads()/getAcquisitionBreakdown().
     * @param int $funnelId
     * @param string $start
     * @param string $end
     * @return array - [array $trackingUserIds, array $anonymousIds] (podem vir vazios — funil
     *   sem fases ou sem ninguém no período; a chamada ainda assim filtra pra nada, de propósito)
     */
    private function atoresDoFunil(int $funnelId, string $start, string $end): array
    {
        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if ($funnel === null || empty($funnel['fases'])) {
            return [[], []];
        }

        $eventNames = array_column($funnel['fases'], 'event_name');
        $eventsApi = new EventsApi();

        $trackingUserIds = [];
        $anonymousIds = [];
        foreach ($eventsApi->getPhaseEvents((int) $funnel['project_id'], $eventNames, $start, $end, $funnelId) as $row) {
            if ($row['tracking_user_id'] !== null) {
                $trackingUserIds[(int) $row['tracking_user_id']] = true;
            } else {
                $anonymousIds[$row['anonymous_id']] = true;
            }
        }

        return [array_keys($trackingUserIds), array_keys($anonymousIds)];
    }

    private function chaveRage(array $g): string
    {
        return ($g['elemento_tag'] ?? '') . '|' . ($g['elemento_id'] ?? '') . '|' . ($g['elemento_classe'] ?? '') . '|' . ($g['elemento_texto'] ?? '') . '|' . ($g['url'] ?? '');
    }

    private function chaveErro(array $g): string
    {
        return ($g['message'] ?? '') . '|' . ($g['source'] ?? '') . '|' . ($g['line'] ?? '');
    }

    /**
     * Feed de alertas (seção 7 do PRD): itens crítico/aviso/informativo, ordenados por
     * severidade e recência. O tipo "informativo" (ex: concentração de navegador) é uma
     * interpretação minha de uma parte do PRD sem RF numerado — reaproveita o breakdown por
     * navegador já calculado, sinalizando quando um navegador concentra ≥80% das ocorrências
     * de um erro aviso/crítico com volume mínimo (evita alerta de "concentração" com 2 de 2 casos).
     */
    private function buildFeed(array $rageClicks, array $jsErrors, array $navegadoresPorGrupo): array
    {
        $itens = [];

        foreach ($rageClicks as $r) {
            if ($r['severidade'] === 'normal') {
                continue;
            }
            $itens[] = [
                'tipo' => 'rage_click',
                'severidade' => $r['severidade'],
                'titulo' => 'Rage click concentrado em "' . $r['elemento'] . '"',
                'descricao' => $r['ocorrencias'] . ' ocorrências em ' . $r['url'] . ' — ' . $r['sessoes'] . ' sessões afetadas.',
                'meta' => $r['elemento'] . ' · ' . $r['url'],
                'referencia' => ['elemento' => $r['elemento'], 'url' => $r['url']],
                'data_referencia' => null,
            ];
        }

        foreach ($jsErrors as $e) {
            $chave = $e['message'] . '|' . $e['source'] . '|' . $e['line'];

            if ($e['severidade'] !== 'normal') {
                $itens[] = [
                    'tipo' => 'js_error',
                    'severidade' => $e['severidade'],
                    'titulo' => ($e['severidade'] === 'crit' ? 'Erro crítico: ' : 'Erro: ') . '"' . $e['message'] . '"',
                    'descricao' => 'Ocorreu ' . $e['ocorrencias'] . ' vezes no período' . (!empty($e['source']) ? ' em ' . $e['source'] : '') . ' — afeta ' . $e['usuarios'] . ' usuário(s).',
                    'meta' => $e['origem'],
                    'referencia' => ['message' => $e['message'], 'source' => $e['source'], 'line' => $e['line']],
                    'data_referencia' => $e['ultima_ocorrencia'],
                ];
            }

            $navegadores = $navegadoresPorGrupo[$chave] ?? [];
            if ($e['severidade'] !== 'normal' && !empty($navegadores)) {
                $totalNav = array_sum(array_column($navegadores, 'ocorrencias'));
                $top = $navegadores[0];
                if ($totalNav >= 10) {
                    $pct = round(((int) $top['ocorrencias'] / $totalNav) * 100, 0);
                    if ($pct >= 80) {
                        $itens[] = [
                            'tipo' => 'js_error',
                            'severidade' => 'info',
                            'titulo' => 'Padrão de navegador em "' . $e['message'] . '"',
                            'descricao' => $pct . '% das ocorrências vêm de ' . $top['navegador'] . '.',
                            'meta' => $e['origem'],
                            'referencia' => ['message' => $e['message'], 'source' => $e['source'], 'line' => $e['line']],
                            'data_referencia' => $e['ultima_ocorrencia'],
                        ];
                    }
                }
            }
        }

        usort($itens, function ($a, $b) {
            $ordem = ['crit' => 0, 'warn' => 1, 'info' => 2];
            $sa = $ordem[$a['severidade']] ?? 3;
            $sb = $ordem[$b['severidade']] ?? 3;
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            return strcmp((string) $b['data_referencia'], (string) $a['data_referencia']);
        });

        return array_slice($itens, 0, 20);
    }

    /**
     * Payload da tela de detalhe de um erro de JS agrupado específico.
     * @param int $projectId
     * @param string $message
     * @param string $source
     * @param string $line
     * @param string $start
     * @param string $end
     * @param string|null $prevStart
     * @param string|null $prevEnd
     * @return array|null - null se o grupo não existir/não tiver ocorrências no período
     */
    public function getErrorDetail(int $projectId, string $message, string $source, string $line, string $start, string $end, ?string $prevStart = null, ?string $prevEnd = null): ?array
    {
        $eventsApi = new EventsApi();

        $grupo = null;
        foreach ($eventsApi->getJsErrorGroups($projectId, $start, $end) as $g) {
            if (($g['message'] ?? '') === $message && (string) ($g['source'] ?? '') === $source && (string) ($g['line'] ?? '') === $line) {
                $grupo = $g;
                break;
            }
        }
        if ($grupo === null) {
            return null;
        }

        $ocorrencias = (int) $grupo['ocorrencias'];
        $usuarios = (int) $grupo['usuarios'];

        $anterior = 0;
        if ($prevStart !== null && $prevEnd !== null) {
            foreach ($eventsApi->getJsErrorGroups($projectId, $prevStart, $prevEnd) as $g) {
                if (($g['message'] ?? '') === $message && (string) ($g['source'] ?? '') === $source && (string) ($g['line'] ?? '') === $line) {
                    $anterior = (int) $g['ocorrencias'];
                    break;
                }
            }
        }

        $urlBreakdown = $eventsApi->getJsErrorUrlBreakdown($projectId, $message, $source, $line, $start, $end);
        $paginaMaisAfetada = $urlBreakdown[0] ?? null;
        $totalUrlOcorrencias = array_sum(array_column($urlBreakdown, 'ocorrencias'));
        $paginaMaisAfetadaPct = ($paginaMaisAfetada && $totalUrlOcorrencias > 0)
            ? round(((int) $paginaMaisAfetada['ocorrencias'] / $totalUrlOcorrencias) * 100, 1)
            : 0.0;

        $projectsApi = new ProjectsApi();
        $projectRow = $projectsApi->getById($projectId);
        $clarityProjectId = $projectRow['gotData'] ? ($projectRow['data']['clarity_project_id'] ?? null) : null;

        $atoresRaw = $eventsApi->getJsErrorAffectedActors($projectId, $message, $source, $line, $start, $end, 20);

        $trackingUserIds = [];
        foreach ($atoresRaw as $a) {
            if ($a['tracking_user_id'] !== null) {
                $trackingUserIds[] = (int) $a['tracking_user_id'];
            }
        }
        $trackingUsersApi = new TrackingUsersApi();
        $usuariosPorId = !empty($trackingUserIds) ? $trackingUsersApi->findByIds($trackingUserIds) : [];

        $sessoes = [];
        foreach ($atoresRaw as $a) {
            $trackingUserId = $a['tracking_user_id'] !== null ? (int) $a['tracking_user_id'] : null;
            $usuario = $trackingUserId !== null ? ($usuariosPorId[$trackingUserId] ?? null) : null;
            $customUserId = $usuario['email'] ?? $a['anonymous_id'];
            $claritySessionId = $clarityProjectId ? $eventsApi->getLastClaritySessionId($projectId, $trackingUserId, $a['anonymous_id']) : null;

            $sessoes[] = [
                'tracking_user_id' => $trackingUserId,
                'email' => $usuario['email'] ?? null,
                'nome' => $usuario['nome'] ?? null,
                'anonymous_id' => $a['anonymous_id'],
                'url' => $a['url'],
                'ultima_ocorrencia' => $a['ultima_ocorrencia'],
                'sessao_url' => $clarityProjectId ? ClarityLinkBuilder::build($clarityProjectId, $customUserId, $claritySessionId) : null,
            ];
        }

        return [
            'status' => 'success',
            'message' => $message,
            'source' => $source,
            'line' => $line,
            'origem' => (!empty($source) ? $source : '?') . (!empty($line) ? ':' . $line : ''),
            'severidade' => $this->severidade($ocorrencias, $usuarios),
            'kpis' => [
                'ocorrencias' => $ocorrencias,
                'usuarios' => $usuarios,
                'tendencia' => $this->tendencia($ocorrencias, $anterior),
                'pagina_mais_afetada' => $paginaMaisAfetada['url'] ?? null,
                'pagina_mais_afetada_pct' => $paginaMaisAfetadaPct,
                'primeira_ocorrencia' => $grupo['primeira_ocorrencia'],
                'ultima_ocorrencia' => $grupo['ultima_ocorrencia'],
            ],
            'timeline' => $eventsApi->getJsErrorTimeSeries($projectId, $message, $source, $line, $start, $end),
            'stack_trace' => $eventsApi->getJsErrorLatestStackTrace($projectId, $message, $source, $line),
            'navegadores' => $eventsApi->getJsErrorBrowserBreakdown($projectId, $message, $source, $line, $start, $end),
            'sessoes' => $sessoes,
        ];
    }
}
