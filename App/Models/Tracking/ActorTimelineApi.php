<?php

namespace App\Models\Tracking;

/**
 * Linha do tempo de eventos ("cada etapa do usuário") de UM ator dentro de um período —
 * alimenta a modal de Detalhes da Sessão (App\Views\common\_session_detail_modal.html),
 * reaproveitada em Leads do funil e Amostra de sessões. Diferente de
 * App\Models\Tracking\TrackingUserProfileApi (perfil 6.7: all-time, só usuário já
 * identificado), este aqui funciona com tracking_user_id OU anonymous_id, recortado pelo
 * mesmo período selecionado na tela — é justamente o caso que faltava pra visitante anônimo.
 *
 * PHP version 8.3
 */
class ActorTimelineApi
{
    /**
     * @param int $projectId
     * @param int|null $trackingUserId
     * @param string|null $anonymousId
     * @param string $start
     * @param string $end
     * @return array|null - null se o projeto não existir ou o tracking_user não pertencer a ele
     */
    public function getTimeline(int $projectId, ?int $trackingUserId, ?string $anonymousId, string $start, string $end): ?array
    {
        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById($projectId);
        if (!$project['gotData']) {
            return null;
        }

        $usuario = null;
        if ($trackingUserId !== null) {
            $trackingUsersApi = new TrackingUsersApi();
            $usuario = $trackingUsersApi->findById($trackingUserId);
            if ($usuario === null || (int) $usuario['project_id'] !== $projectId) {
                return null;
            }
        } elseif (empty($anonymousId)) {
            return null;
        }

        $eventsApi = new EventsApi();
        $timeline = $eventsApi->getTimelineForActor($projectId, $trackingUserId, $anonymousId, $start, $end);
        foreach ($timeline as &$evento) {
            $evento['properties'] = !empty($evento['properties']) ? json_decode($evento['properties'], true) : null;
        }
        unset($evento);

        return [
            'nome' => $usuario['nome'] ?? null,
            'email' => $usuario['email'] ?? null,
            'timeline' => $timeline,
        ];
    }
}
