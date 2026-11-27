<?php

namespace App\Models\Tracking;

/**
 * Orquestra App\Models\Tracking\ProjectsApi (MySQL — dados do projeto/Clarity),
 * TrackingUsersApi (MySQL — identificação) e EventsApi (Postgres — timeline) pra
 * montar o payload da tela/modal de Perfil do Usuário Identificado (6.7). Usado
 * tanto pela página cheia (TrackingUsers::profileAction) quanto pelo endpoint JSON
 * que alimenta a modal (TrackingUsers::profileDataAction), evitando duplicar a
 * checagem de propriedade (o tracking_user precisa pertencer ao projeto da rota).
 *
 * PHP version 8.3
 */
class TrackingUserProfileApi
{
    /**
     * @param int $projectId
     * @param int $trackingUserId
     * @return array|null - null se o projeto não existir ou o usuário não pertencer a ele
     */
    public function getProfile(int $projectId, int $trackingUserId): ?array
    {
        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById($projectId);
        if (!$project['gotData']) {
            return null;
        }

        $trackingUsersApi = new TrackingUsersApi();
        $usuario = $trackingUsersApi->findById($trackingUserId);
        if ($usuario === null || (int) $usuario['project_id'] !== $projectId) {
            return null;
        }

        $eventsApi = new EventsApi();
        $timeline = $eventsApi->getTimelineForTrackingUser($projectId, $trackingUserId);
        foreach ($timeline as &$evento) {
            $evento['properties'] = !empty($evento['properties']) ? json_decode($evento['properties'], true) : null;
        }
        unset($evento);

        // Link do perfil filtra só por CustomUserId (a pessoa inteira, todas as sessões dela) —
        // é a lista de leads do funil que estreita por sessão específica também, ver
        // FunnelStatsApi::getStuckLeads().
        $clarityUrl = !empty($project['data']['clarity_project_id'])
            ? ClarityLinkBuilder::build($project['data']['clarity_project_id'], $usuario['email'])
            : null;

        return [
            'project' => $project['data'],
            'usuario' => $usuario,
            'timeline' => $timeline,
            'clarity_url' => $clarityUrl,
        ];
    }
}
