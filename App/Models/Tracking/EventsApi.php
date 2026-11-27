<?php

namespace App\Models\Tracking;

use App\Models\CrudInitPg;

/**
 * Leitura/escrita da tabela `events` (Postgres, particionada por mês). Toda query aqui
 * recebe `project_id` já resolvido no servidor (nunca aceito cru do client) e usa
 * `created BETWEEN :start AND :end` para aproveitar o partition pruning nativo.
 *
 * PHP version 8.3
 */
class EventsApi extends CrudInitPg
{
    /**
     * Grava um evento (usado pela ingestão pública, POST /e/).
     * @param int $projectId - id interno (MySQL) do projeto, já resolvido a partir do uid público
     * @param int|null $trackingUserId - id interno (MySQL) do usuário identificado, se houver
     * @param string $anonymousId
     * @param string $eventName
     * @param array $properties
     * @param string|null $origin
     * @param int|null $funnelId - id do funil (MySQL), já resolvido/validado em App\Models\Tracking\IngestApi
     * @return int|false
     */
    public function recordEvent(int $projectId, ?int $trackingUserId, string $anonymousId, string $eventName, array $properties = [], ?string $origin = null, ?int $funnelId = null)
    {
        return $this->insert('events', [
            'project_id' => $projectId,
            'tracking_user_id' => $trackingUserId,
            'anonymous_id' => $anonymousId,
            'event_name' => $eventName,
            'properties' => !empty($properties) ? json_encode($properties) : null,
            'origin' => $origin,
            'funnel_id' => $funnelId,
        ]);
    }

    /**
     * Backfill único (idempotente — só afeta linhas ainda sem funnel_id): atribui os eventos
     * já gravados antes desta coluna existir ao funil mais antigo do projeto. Chamado uma vez
     * por projeto por App\Controllers\Cron::backfillFunnelIdAction().
     * @param int $projectId
     * @param int $funnelId
     * @return void
     */
    public function backfillDefaultFunnelId(int $projectId, int $funnelId): void
    {
        $this->execute(
            "UPDATE events SET funnel_id = :fid, modified = now() WHERE project_id = :pid AND funnel_id IS NULL",
            [':fid' => $funnelId, ':pid' => $projectId]
        );
    }

    /**
     * "Costura" o histórico de identidade (RF15): quando um anonymous_id se identifica,
     * os eventos que ele disparou ANTES do identify já foram gravados com tracking_user_id
     * nulo — sem este backfill retroativo, a mesma pessoa apareceria como dois atores
     * diferentes no funil (um "anônimo" antes do identify, outro "identificado" depois).
     * Idempotente (só afeta linhas ainda não vinculadas).
     * @param int $projectId
     * @param string $anonymousId
     * @param int $trackingUserId
     * @return void
     */
    public function backfillTrackingUser(int $projectId, string $anonymousId, int $trackingUserId): void
    {
        $this->execute(
            "UPDATE events SET tracking_user_id = :tuid, modified = now()
             WHERE project_id = :pid AND anonymous_id = :aid AND tracking_user_id IS NULL",
            [':tuid' => $trackingUserId, ':pid' => $projectId, ':aid' => $anonymousId]
        );
    }

    /**
     * Total de eventos brutos de uma fase no período — usado no badge "X eventos" da tela de edição do funil.
     * @param int $projectId
     * @param string $eventName
     * @param string $start
     * @param string $end
     * @param int|null $funnelId - quando informado, restringe a eventos marcados para este funil
     *   (ou sem marcação — fallback seguro pra eventos legados/pré-backfill), pra não misturar
     *   com outro funil do mesmo projeto que use o mesmo event_name numa fase diferente
     * @return int
     */
    public function countEventsForPhase(int $projectId, string $eventName, string $start, string $end, ?int $funnelId = null): int
    {
        $sql = "SELECT COUNT(*) AS total FROM events WHERE project_id = :pid AND event_name = :evt AND created BETWEEN :start AND :end";
        $params = [':pid' => $projectId, ':evt' => $eventName, ':start' => $start, ':end' => $end];
        if ($funnelId !== null) {
            $sql .= " AND (funnel_id = :fid OR funnel_id IS NULL)";
            $params[':fid'] = $funnelId;
        }
        $row = $this->queryOne($sql, $params);
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Total de usuários/visitantes únicos (identificados ou anônimos) que dispararam um evento no período.
     * @param int $projectId
     * @param string $eventName
     * @param string $start
     * @param string $end
     * @param int|null $funnelId - ver App\Models\Tracking\EventsApi::countEventsForPhase()
     * @return int
     */
    public function countActorsForEvent(int $projectId, string $eventName, string $start, string $end, ?int $funnelId = null): int
    {
        $sql = "SELECT COUNT(DISTINCT COALESCE(tracking_user_id::text, 'a:'||anonymous_id)) AS total
             FROM events WHERE project_id = :pid AND event_name = :evt AND created BETWEEN :start AND :end";
        $params = [':pid' => $projectId, ':evt' => $eventName, ':start' => $start, ':end' => $end];
        if ($funnelId !== null) {
            $sql .= " AND (funnel_id = :fid OR funnel_id IS NULL)";
            $params[':fid'] = $funnelId;
        }
        $row = $this->queryOne($sql, $params);
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Conta atores únicos que dispararam $comEvento mas NENHUM $semEvento no período — ex.
     * quem teve pageview mas nunca disparou a fase 1 do funil ("visitantes sem funil",
     *). Via NOT EXISTS (mesmo
     * espírito da query de referência do PRD), barato o bastante pro widget do dashboard do
     * funil renderizar em toda carga — a análise pesada por sessão fica em
     * VisitorsWithoutFunnelApi::getOverview(), só na página de detalhe.
     * @param int $projectId
     * @param string $comEvento
     * @param string $semEvento
     * @param string $start
     * @param string $end
     * @param int|null $funnelIdSemEvento - quando informado, restringe o lado do $semEvento
     *   (tipicamente a fase 1 de um funil) a este funil (ou sem marcação) — o $comEvento
     *   (tipicamente 'pageview', baseline do projeto inteiro) nunca é filtrado por funil
     * @return int
     */
    public function countActorsWithoutEvent(int $projectId, string $comEvento, string $semEvento, string $start, string $end, ?int $funnelIdSemEvento = null): int
    {
        $filtroFunil = $funnelIdSemEvento !== null ? " AND (e2.funnel_id = :fid OR e2.funnel_id IS NULL)" : "";
        $sql = "
            SELECT COUNT(DISTINCT COALESCE(tracking_user_id::text, 'a:'||anonymous_id)) AS total
            FROM events e
            WHERE project_id = :pid AND event_name = :com_evento AND created BETWEEN :start AND :end
              AND NOT EXISTS (
                  SELECT 1 FROM events e2
                  WHERE e2.project_id = :pid AND e2.event_name = :sem_evento AND e2.created BETWEEN :start AND :end
                    AND COALESCE(e2.tracking_user_id::text, 'a:'||e2.anonymous_id) = COALESCE(e.tracking_user_id::text, 'a:'||e.anonymous_id){$filtroFunil}
              )
        ";

        $params = [
            ':pid' => $projectId, ':start' => $start, ':end' => $end,
            ':com_evento' => $comEvento, ':sem_evento' => $semEvento,
        ];
        if ($funnelIdSemEvento !== null) {
            $params[':fid'] = $funnelIdSemEvento;
        }

        $row = $this->queryOne($sql, $params);

        return (int) ($row['total'] ?? 0);
    }

    /**
     * Estatística de transição entre duas fases consecutivas (seção 10 do PRD): total na fase N,
     * quantos converteram para a fase N+1, tempo médio/mediano (em segundos) entre elas.
     * @param int $projectId
     * @param string $evtN
     * @param string $evtN1
     * @param string $start
     * @param string $end
     * @param int|null $funnelId - ver App\Models\Tracking\EventsApi::countEventsForPhase()
     * @return array
     */
    public function transitionStats(int $projectId, string $evtN, string $evtN1, string $start, string $end, ?int $funnelId = null): array
    {
        $filtroFunil = $funnelId !== null ? " AND (funnel_id = :fid OR funnel_id IS NULL)" : "";
        $sql = "
            WITH phase_n AS (
                SELECT COALESCE(tracking_user_id::text,'a:'||anonymous_id) actor, MIN(created) t_n
                FROM events WHERE project_id = :pid AND event_name = :evt_n AND created BETWEEN :start AND :end{$filtroFunil}
                GROUP BY actor
            ),
            phase_n1 AS (
                SELECT COALESCE(tracking_user_id::text,'a:'||anonymous_id) actor, MIN(created) t_n1
                FROM events WHERE project_id = :pid AND event_name = :evt_n1 AND created BETWEEN :start AND :end{$filtroFunil}
                GROUP BY actor
            )
            SELECT
                COUNT(*) AS total_fase_n,
                COUNT(p1.actor) FILTER (WHERE p1.t_n1 >= pn.t_n) AS convertidos,
                EXTRACT(EPOCH FROM AVG(p1.t_n1 - pn.t_n) FILTER (WHERE p1.t_n1 >= pn.t_n)) AS tempo_medio_segundos,
                EXTRACT(EPOCH FROM PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY (p1.t_n1 - pn.t_n)) FILTER (WHERE p1.t_n1 >= pn.t_n)) AS tempo_mediano_segundos
            FROM phase_n pn
            LEFT JOIN phase_n1 p1 ON p1.actor = pn.actor
        ";

        $params = [
            ':pid' => $projectId,
            ':evt_n' => $evtN,
            ':evt_n1' => $evtN1,
            ':start' => $start,
            ':end' => $end,
        ];
        if ($funnelId !== null) {
            $params[':fid'] = $funnelId;
        }

        $row = $this->queryOne($sql, $params);

        $totalFaseN = (int) ($row['total_fase_n'] ?? 0);
        $convertidos = (int) ($row['convertidos'] ?? 0);

        return [
            'total_fase_n' => $totalFaseN,
            'convertidos' => $convertidos,
            'tempo_medio_segundos' => $row['tempo_medio_segundos'] !== null ? (float) $row['tempo_medio_segundos'] : null,
            'tempo_mediano_segundos' => $row['tempo_mediano_segundos'] !== null ? (float) $row['tempo_mediano_segundos'] : null,
            'drop_off_pct' => $totalFaseN > 0 ? round((1 - ($convertidos / $totalFaseN)) * 100, 1) : 0.0,
        ];
    }

    /**
     * Eventos brutos (ator, nome do evento, properties, data) de um conjunto de event_name
     * no período — base para determinar "fase atual"/"parado em" por usuário (RF23,
     * FunnelStatsApi::getStuckLeads()) e, com a coluna properties, também pra análise por
     * sessão de qualquer outro grupo de eventos (ex: VisitorsWithoutFunnelApi, que passa
     * ['pageview','rage_click']) — tudo processado em PHP pra evitar window functions frágeis.
     * @param int $projectId
     * @param array $eventNames
     * @param string $start
     * @param string $end
     * @param int|null $funnelId - ver App\Models\Tracking\EventsApi::countEventsForPhase(); só
     *   faz sentido quando $eventNames são todos event_name de fases de UM funil (nunca passar
     *   junto com grupos genéricos como ['pageview','rage_click'])
     * @return array
     */
    public function getPhaseEvents(int $projectId, array $eventNames, string $start, string $end, ?int $funnelId = null): array
    {
        if (empty($eventNames)) {
            return [];
        }

        $params = [':pid' => $projectId, ':start' => $start, ':end' => $end];
        $placeholders = [];
        foreach (array_values($eventNames) as $i => $eventName) {
            $key = ':evt' . $i;
            $placeholders[] = $key;
            $params[$key] = $eventName;
        }

        $filtroFunil = '';
        if ($funnelId !== null) {
            $filtroFunil = " AND (funnel_id = :fid OR funnel_id IS NULL)";
            $params[':fid'] = $funnelId;
        }

        $sql = "SELECT tracking_user_id, anonymous_id, event_name, properties, created
                FROM events
                WHERE project_id = :pid AND event_name IN (" . implode(',', $placeholders) . ") AND created BETWEEN :start AND :end{$filtroFunil}
                ORDER BY created ASC";

        return $this->query($sql, $params);
    }

    /**
     * Data/hora do último evento recebido no projeto (qualquer fase) — usado no indicador
     * "último evento recebido há X" da tela de edição do projeto.
     * @param int $projectId
     * @return string|null
     */
    public function lastEventAt(int $projectId): ?string
    {
        $row = $this->queryOne("SELECT MAX(created) AS last_created FROM events WHERE project_id = :pid", [':pid' => $projectId]);
        return $row['last_created'] ?? null;
    }

    /**
     * Total de eventos recebidos desde uma data — usado no indicador "eventos recebidos nos últimos 30 dias".
     * @param int $projectId
     * @param string $since
     * @return int
     */
    public function countEventsSince(int $projectId, string $since): int
    {
        $row = $this->queryOne("SELECT COUNT(*) AS total FROM events WHERE project_id = :pid AND created >= :since", [':pid' => $projectId, ':since' => $since]);
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Total de eventos brutos do projeto inteiro no período (qualquer fase/evento) — KPI
     * "total de eventos" da tela 6.3 (dashboard geral do projeto), e denominador da "taxa de
     * erro" da tela de Saúde & Anomalias (com filtro de ator, quando "por funil").
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @param array|null $trackingUserIds - restringe aos atores destes ids (filtro por funil)
     * @param array|null $anonymousIds - idem, pro lado anônimo (mesmo filtro por funil)
     * @return int
     */
    public function countProjectEvents(int $projectId, string $start, string $end, ?array $trackingUserIds = null, ?array $anonymousIds = null): int
    {
        [$filtroAtor, $paramsAtor] = $this->filtroPorAtor($trackingUserIds, $anonymousIds);
        $row = $this->queryOne(
            "SELECT COUNT(*) AS total FROM events WHERE project_id = :pid AND created BETWEEN :start AND :end {$filtroAtor}",
            array_merge([':pid' => $projectId, ':start' => $start, ':end' => $end], $paramsAtor)
        );
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Usuários/visitantes únicos (identificados ou anônimos) ativos no projeto durante o
     * período, independente de fase/funil — KPI "usuários únicos ativos" da tela 6.3.
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @return int
     */
    public function countProjectActiveActors(int $projectId, string $start, string $end): int
    {
        $row = $this->queryOne(
            "SELECT COUNT(DISTINCT COALESCE(tracking_user_id::text, 'a:'||anonymous_id)) AS total
             FROM events WHERE project_id = :pid AND created BETWEEN :start AND :end",
            [':pid' => $projectId, ':start' => $start, ':end' => $end]
        );
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Usuários cujo PRIMEIRO evento de todos os tempos caiu dentro do período filtrado —
     * KPI "usuários novos" da tela 6.3 (não é "primeiro evento na janela", é primeiro
     * evento absoluto do ator, comparado contra o período).
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @return int
     */
    public function countProjectNewActors(int $projectId, string $start, string $end): int
    {
        $sql = "
            WITH first_seen AS (
                SELECT COALESCE(tracking_user_id::text,'a:'||anonymous_id) actor, MIN(created) primeiro
                FROM events WHERE project_id = :pid
                GROUP BY actor
            )
            SELECT COUNT(*) AS total FROM first_seen WHERE primeiro BETWEEN :start AND :end
        ";
        $row = $this->queryOne($sql, [':pid' => $projectId, ':start' => $start, ':end' => $end]);
        return (int) ($row['total'] ?? 0);
    }

    /**
     * Linha do tempo completa (todos os eventos, todas as fases) de uma pessoa já
     * identificada — tela 6.7 (perfil do usuário). Como App\Models\Tracking\IngestApi faz
     * o backfill do tracking_user_id em eventos anteriores ao identify (ver
     * backfillTrackingUser()), esta query já traz o histórico completo (antes e depois
     * de a pessoa se identificar, mesmo que tenha trocado de anonymous_id).
     * @param int $projectId
     * @param int $trackingUserId
     * @return array
     */
    public function getTimelineForTrackingUser(int $projectId, int $trackingUserId): array
    {
        return $this->query(
            "SELECT event_name, properties, created FROM events
             WHERE project_id = :pid AND tracking_user_id = :tid
             ORDER BY created ASC",
            [':pid' => $projectId, ':tid' => $trackingUserId]
        );
    }

    /**
     * Mesma ideia de App\Models\Tracking\EventsApi::getTimelineForTrackingUser, mas genérica
     * pra qualquer ator (identificado OU anônimo) e recortada por período — usada pela modal
     * de Detalhes da Sessão (App\Models\Tracking\ActorTimelineApi), que precisa funcionar
     * mesmo sem tracking_user_id. Perfil completo (6.7) continua all-time e só-identificado,
     * de propósito — são leituras diferentes, ver decisão de design documentada lá.
     * @param int $projectId
     * @param int|null $trackingUserId
     * @param string|null $anonymousId
     * @param string $start
     * @param string $end
     * @return array
     */
    public function getTimelineForActor(int $projectId, ?int $trackingUserId, ?string $anonymousId, string $start, string $end): array
    {
        if ($trackingUserId !== null) {
            return $this->query(
                "SELECT event_name, properties, created FROM events
                 WHERE project_id = :pid AND tracking_user_id = :tid AND created BETWEEN :start AND :end
                 ORDER BY created ASC",
                [':pid' => $projectId, ':tid' => $trackingUserId, ':start' => $start, ':end' => $end]
            );
        }
        if (!empty($anonymousId)) {
            return $this->query(
                "SELECT event_name, properties, created FROM events
                 WHERE project_id = :pid AND anonymous_id = :aid AND created BETWEEN :start AND :end
                 ORDER BY created ASC",
                [':pid' => $projectId, ':aid' => $anonymousId, ':start' => $start, ':end' => $end]
            );
        }
        return [];
    }

    /**
     * Último customSessionId do Clarity conhecido para um ator (identificado ou anônimo) —
     * gravado pelo SDK como `properties.clarity_session_id` em todo evento (ver
     * App\Models\Tracking\SnippetApi). Usado por App\Models\Tracking\ClarityLinkBuilder pra
     * estreitar o link de gravação a uma sessão específica, não só à pessoa inteira.
     * Evita o operador JSONB `?` do Postgres de propósito — colide com o placeholder
     * posicional do PDO quando PDO::ATTR_EMULATE_PREPARES está desligado (como aqui).
     * @param int $projectId
     * @param int|null $trackingUserId
     * @param string|null $anonymousId
     * @return string|null
     */
    public function getLastClaritySessionId(int $projectId, ?int $trackingUserId, ?string $anonymousId): ?string
    {
        if ($trackingUserId !== null) {
            $row = $this->queryOne(
                "SELECT properties->>'clarity_session_id' AS csid FROM events
                 WHERE project_id = :pid AND tracking_user_id = :tid AND properties->>'clarity_session_id' IS NOT NULL
                 ORDER BY created DESC LIMIT 1",
                [':pid' => $projectId, ':tid' => $trackingUserId]
            );
        } elseif ($anonymousId !== null) {
            $row = $this->queryOne(
                "SELECT properties->>'clarity_session_id' AS csid FROM events
                 WHERE project_id = :pid AND anonymous_id = :aid AND properties->>'clarity_session_id' IS NOT NULL
                 ORDER BY created DESC LIMIT 1",
                [':pid' => $projectId, ':aid' => $anonymousId]
            );
        } else {
            return null;
        }

        return $row['csid'] ?? null;
    }

    /**
     * Contexto de aquisição (utm_source/utm_medium/utm_campaign/referrer/device) do PRIMEIRO
     * pageview de cada ator, de todos os tempos — modelo de atribuição first-touch. O SDK
     * (App\Models\Tracking\SnippetApi) manda esses dados em toda pageview; aqui pegamos só a
     * mais antiga de cada ator via DISTINCT ON. Usado por
     * FunnelStatsApi::getAcquisitionBreakdown() pra cruzar canal/dispositivo com conversão.
     * @param int $projectId
     * @return array - cada linha com tracking_user_id, anonymous_id, properties (JSON cru)
     */
    public function getFirstPageviewContexts(int $projectId): array
    {
        $sql = "
            SELECT DISTINCT ON (COALESCE(tracking_user_id::text, 'a:'||anonymous_id))
                tracking_user_id, anonymous_id, properties
            FROM events
            WHERE project_id = :pid AND event_name = 'pageview'
            ORDER BY COALESCE(tracking_user_id::text, 'a:'||anonymous_id), created ASC
        ";
        return $this->query($sql, [':pid' => $projectId]);
    }

    /**
     * Ranking de rage clicks (RF-A04) — agrupa por elemento (tag + identificador, onde
     * identificador = COALESCE(id, classe, texto) pra nunca misturar elementos diferentes
     * quando faltam id/classe, ver seção 11 do PRD de anomalias) + url. Conta ocorrências e
     * sessões únicas afetadas.
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @param string|null $urlFiltro - filtra por uma URL específica, se informado
     * @param array|null $trackingUserIds - restringe aos atores destes ids (filtro por funil)
     * @param array|null $anonymousIds - idem, pro lado anônimo (mesmo filtro por funil)
     * @return array
     */
    public function getRageClickRanking(int $projectId, string $start, string $end, ?string $urlFiltro = null, ?array $trackingUserIds = null, ?array $anonymousIds = null): array
    {
        $params = [':pid' => $projectId, ':start' => $start, ':end' => $end];
        $filtroUrl = '';
        if (!empty($urlFiltro)) {
            $filtroUrl = "AND properties->>'url' = :url";
            $params[':url'] = $urlFiltro;
        }

        [$filtroAtor, $paramsAtor] = $this->filtroPorAtor($trackingUserIds, $anonymousIds);
        $params = array_merge($params, $paramsAtor);

        $sql = "
            SELECT
                properties->>'element' AS elemento_tag,
                properties->>'id' AS elemento_id,
                properties->>'classe' AS elemento_classe,
                properties->>'texto' AS elemento_texto,
                properties->>'url' AS url,
                COUNT(*) AS ocorrencias,
                COUNT(DISTINCT COALESCE(tracking_user_id::text, 'a:'||anonymous_id)) AS sessoes
            FROM events
            WHERE project_id = :pid AND event_name = 'rage_click' AND created BETWEEN :start AND :end {$filtroUrl} {$filtroAtor}
            GROUP BY 1, 2, 3, 4, 5
            ORDER BY ocorrencias DESC
        ";

        return $this->query($sql, $params);
    }

    /**
     * Erros de JS agrupados (RF-A08/RF-A09) — por (message, source, line), com contagem de
     * ocorrências, usuários/sessões únicas afetadas e primeira/última ocorrência.
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @param array|null $trackingUserIds - restringe aos atores destes ids (filtro por funil)
     * @param array|null $anonymousIds - idem, pro lado anônimo (mesmo filtro por funil)
     * @return array
     */
    public function getJsErrorGroups(int $projectId, string $start, string $end, ?array $trackingUserIds = null, ?array $anonymousIds = null): array
    {
        [$filtroAtor, $paramsAtor] = $this->filtroPorAtor($trackingUserIds, $anonymousIds);

        $sql = "
            SELECT
                properties->>'message' AS message,
                properties->>'source' AS source,
                properties->>'line' AS line,
                COUNT(*) AS ocorrencias,
                COUNT(DISTINCT COALESCE(tracking_user_id::text, 'a:'||anonymous_id)) AS usuarios,
                MIN(created) AS primeira_ocorrencia,
                MAX(created) AS ultima_ocorrencia
            FROM events
            WHERE project_id = :pid AND event_name = 'js_error' AND created BETWEEN :start AND :end {$filtroAtor}
            GROUP BY 1, 2, 3
            ORDER BY ocorrencias DESC
        ";

        return $this->query($sql, array_merge([':pid' => $projectId, ':start' => $start, ':end' => $end], $paramsAtor));
    }

    /**
     * Monta o fragmento SQL (e os parâmetros correspondentes) que restringe uma query de
     * `events` a um conjunto de atores — usado pelo filtro "por funil" das anomalias
     * (App\Models\Tracking\AnomalyStatsApi): quem entrou no funil = quem disparou pelo menos
     * um evento de fase dele (EventsApi::getPhaseEvents), separado em ids identificados e
     * anonymous_id anônimos. Mesmo padrão de placeholders dinâmicos de getPhaseEvents().
     * Os dois parâmetros null (não informados) = sem filtro nenhum, comportamento de sempre.
     * Arrays vazios (filtro pedido, mas nenhum ator casou — ex: funil sem participantes no
     * período) = não deve casar com nada, senão "filtrar por um funil vazio" mostraria tudo.
     * @param array|null $trackingUserIds
     * @param array|null $anonymousIds
     * @return array - [string $sqlFragment, array $params]
     */
    private function filtroPorAtor(?array $trackingUserIds, ?array $anonymousIds): array
    {
        if ($trackingUserIds === null && $anonymousIds === null) {
            return ['', []];
        }
        if (empty($trackingUserIds) && empty($anonymousIds)) {
            return ['AND FALSE', []];
        }

        $params = [];
        $condicoes = [];

        if (!empty($trackingUserIds)) {
            $placeholders = [];
            foreach (array_values($trackingUserIds) as $i => $id) {
                $key = ":ftuid{$i}";
                $placeholders[] = $key;
                $params[$key] = $id;
            }
            $condicoes[] = 'tracking_user_id IN (' . implode(',', $placeholders) . ')';
        }

        if (!empty($anonymousIds)) {
            $placeholders = [];
            foreach (array_values($anonymousIds) as $i => $id) {
                $key = ":faid{$i}";
                $placeholders[] = $key;
                $params[$key] = $id;
            }
            $condicoes[] = 'anonymous_id IN (' . implode(',', $placeholders) . ')';
        }

        return ['AND (' . implode(' OR ', $condicoes) . ')', $params];
    }

    /**
     * Ocorrências por dia de um erro de JS agrupado específico — gráfico de timeline da tela
     * de detalhe.
     * @param int $projectId
     * @param string $message
     * @param string $source
     * @param string $line
     * @param string $start
     * @param string $end
     * @return array - cada linha com dia (Y-m-d) e ocorrencias
     */
    public function getJsErrorTimeSeries(int $projectId, string $message, string $source, string $line, string $start, string $end): array
    {
        $sql = "
            SELECT DATE_TRUNC('day', created) AS dia, COUNT(*) AS ocorrencias
            FROM events
            WHERE project_id = :pid AND event_name = 'js_error' AND created BETWEEN :start AND :end
                AND properties->>'message' = :message AND COALESCE(properties->>'source','') = :source AND COALESCE(properties->>'line','') = :line
            GROUP BY dia
            ORDER BY dia ASC
        ";

        return $this->query($sql, [
            ':pid' => $projectId, ':start' => $start, ':end' => $end,
            ':message' => $message, ':source' => $source, ':line' => $line,
        ]);
    }

    /**
     * Quebra por navegador de um erro de JS agrupado específico — "Navegadores afetados" da
     * tela de detalhe.
     * @param int $projectId
     * @param string $message
     * @param string $source
     * @param string $line
     * @param string $start
     * @param string $end
     * @return array - cada linha com navegador e ocorrencias
     */
    public function getJsErrorBrowserBreakdown(int $projectId, string $message, string $source, string $line, string $start, string $end): array
    {
        $sql = "
            SELECT COALESCE(NULLIF(properties->>'navegador',''), 'Desconhecido') AS navegador, COUNT(*) AS ocorrencias
            FROM events
            WHERE project_id = :pid AND event_name = 'js_error' AND created BETWEEN :start AND :end
                AND properties->>'message' = :message AND COALESCE(properties->>'source','') = :source AND COALESCE(properties->>'line','') = :line
            GROUP BY 1
            ORDER BY ocorrencias DESC
        ";

        return $this->query($sql, [
            ':pid' => $projectId, ':start' => $start, ':end' => $end,
            ':message' => $message, ':source' => $source, ':line' => $line,
        ]);
    }

    /**
     * Quebra por URL de um erro de JS agrupado específico — KPI "página mais afetada" da
     * tela de detalhe.
     * @param int $projectId
     * @param string $message
     * @param string $source
     * @param string $line
     * @param string $start
     * @param string $end
     * @return array - cada linha com url e ocorrencias, ordenado por ocorrencias DESC
     */
    public function getJsErrorUrlBreakdown(int $projectId, string $message, string $source, string $line, string $start, string $end): array
    {
        $sql = "
            SELECT COALESCE(NULLIF(properties->>'url',''), 'desconhecida') AS url, COUNT(*) AS ocorrencias
            FROM events
            WHERE project_id = :pid AND event_name = 'js_error' AND created BETWEEN :start AND :end
                AND properties->>'message' = :message AND COALESCE(properties->>'source','') = :source AND COALESCE(properties->>'line','') = :line
            GROUP BY 1
            ORDER BY ocorrencias DESC
        ";

        return $this->query($sql, [
            ':pid' => $projectId, ':start' => $start, ':end' => $end,
            ':message' => $message, ':source' => $source, ':line' => $line,
        ]);
    }

    /**
     * Atores distintos (identificados ou anônimos) que dispararam um erro de JS agrupado
     * específico — "Sessões afetadas" da tela de detalhe. Uma linha por ator, com a página e
     * data da ocorrência mais recente dele.
     * @param int $projectId
     * @param string $message
     * @param string $source
     * @param string $line
     * @param string $start
     * @param string $end
     * @param int $limit
     * @return array - cada linha com tracking_user_id, anonymous_id, url, ultima_ocorrencia
     */
    public function getJsErrorAffectedActors(int $projectId, string $message, string $source, string $line, string $start, string $end, int $limit = 20): array
    {
        $sql = "
            SELECT DISTINCT ON (COALESCE(tracking_user_id::text, 'a:'||anonymous_id))
                tracking_user_id, anonymous_id, properties->>'url' AS url, created AS ultima_ocorrencia
            FROM events
            WHERE project_id = :pid AND event_name = 'js_error' AND created BETWEEN :start AND :end
                AND properties->>'message' = :message AND COALESCE(properties->>'source','') = :source AND COALESCE(properties->>'line','') = :line
            ORDER BY COALESCE(tracking_user_id::text, 'a:'||anonymous_id), created DESC
            LIMIT " . intval($limit) . "
        ";

        return $this->query($sql, [
            ':pid' => $projectId, ':start' => $start, ':end' => $end,
            ':message' => $message, ':source' => $source, ':line' => $line,
        ]);
    }

    /**
     * Stack trace da ocorrência mais recente de um erro de JS agrupado — bloco "Stack trace"
     * da tela de detalhe.
     * @param int $projectId
     * @param string $message
     * @param string $source
     * @param string $line
     * @return string|null
     */
    public function getJsErrorLatestStackTrace(int $projectId, string $message, string $source, string $line): ?string
    {
        $row = $this->queryOne(
            "SELECT properties->>'stack' AS stack
             FROM events
             WHERE project_id = :pid AND event_name = 'js_error'
                AND properties->>'message' = :message AND COALESCE(properties->>'source','') = :source AND COALESCE(properties->>'line','') = :line
             ORDER BY created DESC LIMIT 1",
            [':pid' => $projectId, ':message' => $message, ':source' => $source, ':line' => $line]
        );

        return $row['stack'] ?? null;
    }

    /**
     * Reprocessa pageviews antigos (gravados antes de App\Models\Tracking\SnippetApi passar a
     * capturar UTMs completos e click IDs de plataformas de ads) reextraindo a querystring de
     * properties.url — a URL completa (com querystring) sempre foi gravada em todo pageview
     * desde a criação do SnippetApi, só os campos individuais (gclid/fbclid/etc.) que ainda
     * não existiam como chaves próprias em properties. Chamado pela rota pública
     * /tools/reprocessarAquisicao (App\Controllers\Tools).
     *
     * Idempotente sem precisar de coluna/flag de controle: o client novo grava sempre as 13
     * chaves abaixo (mesmo com valor null quando ausentes na URL), então a chave 'gclid'
     * presente em properties já basta como marcador de "evento já tocado" — nem pageviews
     * antigos reprocessados aqui nem pageviews novos (já capturados nativamente) voltam a
     * aparecer no filtro em execuções seguintes. Usa jsonb_exists() em vez do operador `?`
     * de propósito — colide com o placeholder posicional do PDO quando
     * PDO::ATTR_EMULATE_PREPARES está desligado (mesmo motivo documentado em
     * getLastClaritySessionId()).
     * @param int $tamanhoLote
     * @return array - ['total_reprocessados' => int, 'lotes' => int]
     */
    public function reprocessarContextoAquisicao(int $tamanhoLote = 1000): array
    {
        $campos = ['utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'dclid', 'fbclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'epik', 'sccid'];

        $total = 0;
        $lotes = 0;
        do {
            $rows = $this->query(
                "SELECT id, created, properties FROM events
                 WHERE event_name = 'pageview' AND properties->>'url' IS NOT NULL AND NOT jsonb_exists(properties, 'gclid')
                 ORDER BY id ASC LIMIT :limit",
                [':limit' => $tamanhoLote]
            );

            foreach ($rows as $row) {
                $props = json_decode($row['properties'], true) ?? [];
                $query = parse_url($props['url'] ?? '', PHP_URL_QUERY) ?: '';
                parse_str($query, $params);

                $novosCampos = [];
                foreach ($campos as $c) {
                    $novosCampos[$c] = $params[$c] ?? null;
                }

                $this->execute(
                    "UPDATE events SET properties = properties || :novos::jsonb, modified = now() WHERE id = :id AND created = :created",
                    [':novos' => json_encode($novosCampos), ':id' => $row['id'], ':created' => $row['created']]
                );
            }

            $total += count($rows);
            $lotes++;
        } while (count($rows) === $tamanhoLote);

        return ['total_reprocessados' => $total, 'lotes' => $lotes];
    }

    /**
     * Roda um SELECT com teto de tempo (statement_timeout) — rede de segurança das consultas
     * analíticas abertas a qualquer período/evento (Catálogo de eventos e Construtor de
     * insights), pra que um projeto
     * de volume muito alto nunca segure o banco. A conexão PG é por requisição (não
     * persistente), então se a query estourar a exceção encerra a requisição e o SET não
     * vaza pra outras. SET não aceita placeholder — $ms é sempre int.
     * @param string $sql
     * @param array $params
     * @param int $ms
     * @return array
     */
    private function queryComTimeout(string $sql, array $params, int $ms): array
    {
        $this->execute("SET statement_timeout = " . (int) $ms);
        $rows = $this->query($sql, $params);
        $this->execute("RESET statement_timeout");
        return $rows;
    }

    /**
     * Catálogo de eventos (PRD seção 5 / seção 9) — numa única varredura, os `event_name` mais
     * frequentes do período com total, última ocorrência e contagem diária (sparkline). Só
     * lê colunas cobertas por idx_events_project_event_created (nunca `properties`), e o CTE
     * `diario` é referenciado duas vezes, então o Postgres o materializa e `events` é lido uma
     * vez só. Teto de itens (RNF-EX03) via $limite; total_distintos diz quantos ficaram de fora.
     * @param int $projectId
     * @param string $start
     * @param string $end
     * @param string|null $busca - trecho do event_name (ILIKE, curingas escapados)
     * @param int $limite
     * @return array - cada linha com event_name, dia, total, total_periodo, ultima, total_distintos
     */
    public function getEventCatalog(int $projectId, string $start, string $end, ?string $busca = null, int $limite = 50): array
    {
        $params = [':pid' => $projectId, ':start' => $start, ':end' => $end, ':limite' => $limite];

        $filtroBusca = '';
        if ($busca !== null && $busca !== '') {
            $filtroBusca = " AND event_name ILIKE :busca";
            $params[':busca'] = '%' . addcslashes($busca, '%_\\') . '%';
        }

        $sql = "
            WITH diario AS (
                SELECT event_name, DATE_TRUNC('day', created) AS dia, COUNT(*) AS total, MAX(created) AS ultima
                FROM events
                WHERE project_id = :pid AND created BETWEEN :start AND :end{$filtroBusca}
                GROUP BY 1, 2
            ), ranking AS (
                SELECT event_name, SUM(total) AS total_periodo, MAX(ultima) AS ultima
                FROM diario
                GROUP BY 1
                ORDER BY 2 DESC
                LIMIT :limite
            )
            SELECT d.event_name, d.dia, d.total, r.total_periodo, r.ultima,
                (SELECT COUNT(DISTINCT event_name) FROM diario) AS total_distintos
            FROM diario d
            JOIN ranking r USING (event_name)
            ORDER BY r.total_periodo DESC, d.event_name, d.dia
        ";

        return $this->queryComTimeout($sql, $params, 8000);
    }

    /**
     * Chaves de `properties` observadas num evento (RF-EX15), por amostragem dos últimos N
     * eventos daquele nome (RNF-EX02) — nunca varredura completa. A amostra vem por varredura
     * reversa de idx_events_project_event_created, barata mesmo em eventos de alto volume.
     * jsonb_object_keys() em vez do operador `?` (colide com o placeholder do PDO — ver
     * getLastClaritySessionId()).
     * @param int $projectId
     * @param string $eventName
     * @param int $amostra
     * @return array - lista de chaves (string), ordenada
     */
    public function getPropertyKeysSample(int $projectId, string $eventName, int $amostra = 1000): array
    {
        $sql = "
            SELECT DISTINCT chave
            FROM (
                SELECT jsonb_object_keys(properties) AS chave
                FROM (
                    SELECT properties
                    FROM events
                    WHERE project_id = :pid AND event_name = :evt AND created >= :desde
                        AND jsonb_typeof(properties) = 'object'
                    ORDER BY created DESC
                    LIMIT :amostra
                ) amostra
            ) chaves
            ORDER BY chave
        ";

        $rows = $this->query($sql, [
            ':pid' => $projectId, ':evt' => $eventName,
            ':desde' => (new \DateTime('-90 days'))->format('Y-m-d H:i:s'), ':amostra' => $amostra,
        ]);
        return array_column($rows, 'chave');
    }

    /**
     * Série diária de um evento (Construtor de insights, PRD seção 9) — contagem total ou de
     * atores únicos por dia, opcionalmente quebrada por uma chave de `properties`. Sempre
     * filtrada por um único event_name (usa o índice). A chave vai por bind com CAST pra text
     * — sem o cast o operador `->>` fica ambíguo (text/int) com parâmetro sem tipo.
     * @param int $projectId
     * @param string $eventName
     * @param string $start
     * @param string $end
     * @param string $agregacao - 'total_eventos' | 'usuarios_unicos'
     * @param string|null $quebraPor - chave de properties (já validada em InsightsApi::validarConfig())
     * @return array - cada linha com dia, dimensao (null sem quebra) e valor
     */
    public function getEventTimeSeries(int $projectId, string $eventName, string $start, string $end, string $agregacao, ?string $quebraPor = null): array
    {
        $params = [':pid' => $projectId, ':evt' => $eventName, ':start' => $start, ':end' => $end];

        $valor = $agregacao === 'usuarios_unicos'
            ? "COUNT(DISTINCT COALESCE(tracking_user_id::text, 'a:'||anonymous_id))"
            : "COUNT(*)";

        $dimensao = "NULL";
        $groupBy = "1";
        if ($quebraPor !== null && $quebraPor !== '') {
            $dimensao = "properties->>CAST(:chave AS text)";
            $groupBy = "1, 2";
            $params[':chave'] = $quebraPor;
        }

        $sql = "
            SELECT DATE_TRUNC('day', created) AS dia, {$dimensao} AS dimensao, {$valor} AS valor
            FROM events
            WHERE project_id = :pid AND event_name = :evt AND created BETWEEN :start AND :end
            GROUP BY {$groupBy}
            ORDER BY 1
        ";

        return $this->queryComTimeout($sql, $params, 8000);
    }

    /**
     * Garante (de forma idempotente) as partições mensais do mês atual e do seguinte.
     * Chamado pela rota /cronTrackingPartitions (App\Controllers\Cron), a ser agendada
     * diariamente ou mensalmente.
     *
     * Eventos gravados num mês sem partição caem em `events_default` (criada pela migration
     * AddEventsDefaultPartition); ao criar a partição do mês, essas linhas são movidas para ela.
     * @return string[] - nomes das partições garantidas
     */
    public function ensureNextPartition(): array
    {
        $garantidas = [];
        foreach (['first day of this month', 'first day of next month'] as $referencia) {
            $inicio = new \DateTime($referencia);
            $inicio->setTime(0, 0);
            $garantidas[] = $this->ensureMonthPartition($inicio);
        }
        return $garantidas;
    }

    /**
     * Cria a partição de um mês, movendo para ela eventos que tenham caído na partição default.
     * @param \DateTime $inicioMes - primeiro dia do mês
     * @return string - nome da partição
     */
    private function ensureMonthPartition(\DateTime $inicioMes): string
    {
        $fimMes = (clone $inicioMes)->modify('+1 month');
        $partitionName = 'events_y' . $inicioMes->format('Y') . 'm' . $inicioMes->format('m');
        $start = $inicioMes->format('Y-m-d');
        $end = $fimMes->format('Y-m-d');

        $existe = $this->queryOne("SELECT to_regclass(:nome) IS NOT NULL AS existe", [':nome' => $partitionName]);
        if (!empty($existe['existe'])) {
            return $partitionName;
        }

        $temDefault = $this->queryOne("SELECT to_regclass('events_default') IS NOT NULL AS existe");
        if (empty($temDefault['existe'])) {
            $this->execute("CREATE TABLE IF NOT EXISTS {$partitionName} PARTITION OF events FOR VALUES FROM ('{$start}') TO ('{$end}')");
            return $partitionName;
        }

        // Com partição default: cria a tabela solta, move as linhas do intervalo e anexa.
        $this->execute("BEGIN");
        $this->execute("CREATE TABLE {$partitionName} (LIKE events INCLUDING DEFAULTS INCLUDING CONSTRAINTS)");
        $this->execute("INSERT INTO {$partitionName} SELECT * FROM events_default WHERE created >= '{$start}' AND created < '{$end}'");
        $this->execute("DELETE FROM events_default WHERE created >= '{$start}' AND created < '{$end}'");
        $this->execute("ALTER TABLE events ATTACH PARTITION {$partitionName} FOR VALUES FROM ('{$start}') TO ('{$end}')");
        $this->execute("COMMIT");

        return $partitionName;
    }
}
