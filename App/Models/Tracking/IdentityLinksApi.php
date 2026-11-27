<?php

namespace App\Models\Tracking;

use App\Models\CrudInit;

/**
 * Vincula o `anonymous_id` gerado no client (antes do identify) ao `tracking_user_id`
 * real, permitindo reconstruir o histórico completo da pessoa (RF15).
 *
 * PHP version 8.3
 */
class IdentityLinksApi extends CrudInit
{
    /**
     * Busca o vínculo de identidade de um anonymous_id dentro de um projeto.
     * @param int $projectId
     * @param string $anonymousId
     * @return array|null
     */
    public function findByAnonymousId(int $projectId, string $anonymousId): ?array
    {
        $conditions['where']['project_id'] = $projectId;
        $conditions['where']['anonymous_id'] = $anonymousId;
        $conditions['return_type'] = 'single';
        $result = $this->getRows('identity_links', $conditions);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Cria (ou reaproveita) o vínculo anonymous_id -> tracking_user_id.
     * @param int $projectId
     * @param string $anonymousId
     * @param int $trackingUserId
     * @return int|false
     */
    public function link(int $projectId, string $anonymousId, int $trackingUserId)
    {
        $existente = $this->findByAnonymousId($projectId, $anonymousId);
        if ($existente !== null) {
            return (int) $existente['id'];
        }

        return $this->insert('identity_links', [
            'project_id' => $projectId,
            'anonymous_id' => $anonymousId,
            'tracking_user_id' => $trackingUserId,
            'identified_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
