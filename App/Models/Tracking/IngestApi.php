<?php

namespace App\Models\Tracking;

/**
 * Orquestra a ingestão pública de eventos (POST /e/): resolve o uid público para o
 * projeto interno, resolve/objeto a identidade do ator (anonymous_id -> tracking_user_id)
 * e grava o evento no Postgres. Nunca confia em identificador cru vindo do client para
 * armazenamento — o SDK só envia anonymous_id e, no identify, {email, nome}; o
 * tracking_user_id é sempre resolvido aqui no servidor (RNF01/RNF02, prevenção de IDOR).
 * IP e geolocalização do Cloudflare (App\Models\Tracking\VisitorNetworkContext) também vêm
 * só do servidor, gravados em `properties` de todo evento — nunca do payload do client.
 *
 * PHP version 8.3
 */
class IngestApi
{
    /**
     * @param array $payload - decodificado do JSON recebido em POST /e/
     * @param array $server - $_SERVER da requisição (IP/headers do Cloudflare); vazio = sem dados de rede
     * @return array - ['status' => 'ok'|'error', 'http_code' => int, 'status-message'? => string]
     */
    public function receive(array $payload, array $server = []): array
    {
        $uid = trim((string) ($payload['project_id'] ?? ''));
        $eventName = trim((string) ($payload['event_name'] ?? ''));
        $anonymousId = trim((string) ($payload['anonymous_id'] ?? ''));
        $properties = is_array($payload['properties'] ?? null) ? $payload['properties'] : [];

        // Dados de rede vêm SEMPRE do servidor: remove do payload qualquer chave homônima antes
        // do merge, senão um POST forjado poderia gravar ip/pais arbitrários.
        $properties = array_diff_key($properties, array_flip(VisitorNetworkContext::CHAVES));
        $properties = array_merge($properties, VisitorNetworkContext::fromServer($server));

        if (empty($uid) || empty($eventName) || empty($anonymousId)) {
            return ['status' => 'error', 'http_code' => 400, 'status-message' => 'invalid payload'];
        }

        $projectsApi = new ProjectsApi();
        $project = $projectsApi->findActiveByUid($uid);
        if ($project === null) {
            return ['status' => 'error', 'http_code' => 400, 'status-message' => 'invalid project'];
        }
        $projectId = (int) $project['id'];

        $identityLinksApi = new IdentityLinksApi();
        $link = $identityLinksApi->findByAnonymousId($projectId, $anonymousId);
        $trackingUserId = isset($link['tracking_user_id']) ? (int) $link['tracking_user_id'] : null;

        if ($eventName === 'identify') {
            $email = trim((string) ($properties['email'] ?? ''));
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['status' => 'error', 'http_code' => 400, 'status-message' => 'invalid email'];
            }
            // strip_tags além do escape na exibição (renderLeadRow/user-profile-modal.js) — defesa
            // em profundidade contra o mesmo dado sendo reaproveitado cru em algum ponto futuro.
            $nome = !empty($properties['nome']) ? trim(strip_tags((string) $properties['nome'])) : null;
            $nome = $nome !== '' ? $nome : null;

            $trackingUsersApi = new TrackingUsersApi();
            $novoTrackingUserId = $trackingUsersApi->findOrCreate($projectId, $email, $nome);
            if ($novoTrackingUserId) {
                $trackingUserId = (int) $novoTrackingUserId;
                $identityLinksApi->link($projectId, $anonymousId, $trackingUserId);

                // Costura o histórico: eventos anônimos anteriores deste anonymous_id passam a
                // pertencer ao mesmo ator identificado (RF15) — ver EventsApi::backfillTrackingUser().
                (new EventsApi())->backfillTrackingUser($projectId, $anonymousId, $trackingUserId);
            }
        }

        $origin = !empty($properties['origin']) ? trim((string) $properties['origin']) : null;

        // Resolve o funil do evento: usa o funnel_id explícito do payload (argos('track', ...,
        // funilId) — App\Models\Tracking\SnippetApi::send()) só se ele realmente pertencer a
        // este projeto (nunca confia em id cru do client — mesmo espírito de RNF01/RNF02);
        // sem funnel_id válido, cai no funil mais antigo do projeto, pra sites com um único
        // funil continuarem funcionando sem precisar informar nada.
        $funnelsApi = new FunnelsApi();
        $funnelId = null;
        if (!empty($payload['funnel_id'])) {
            $funnelCandidato = $funnelsApi->getById((int) $payload['funnel_id']);
            if ($funnelCandidato['gotData'] && (int) $funnelCandidato['data']['project_id'] === $projectId) {
                $funnelId = (int) $funnelCandidato['data']['id'];
            }
        }
        if ($funnelId === null) {
            $primeiroFunil = $funnelsApi->getFirstByProject($projectId);
            $funnelId = $primeiroFunil !== null ? (int) $primeiroFunil['id'] : null;
        }

        $eventsApi = new EventsApi();
        $eventsApi->recordEvent($projectId, $trackingUserId, $anonymousId, $eventName, $properties, $origin, $funnelId);

        return ['status' => 'ok', 'http_code' => 200];
    }
}
