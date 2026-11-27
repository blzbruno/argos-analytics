<?php

namespace App\Models\Tracking;

use App\Models\CrudInit;

/**
 * Usuários identificados (email/nome) dos SaaS monitorados pelo sistema de tracking.
 * Não confundir com `App\Models\User` (login do admin do próprio sistema).
 *
 * PHP version 8.3
 */
class TrackingUsersApi extends CrudInit
{
    /**
     * Busca um usuário rastreado pelo par (projeto, email).
     * @param int $projectId
     * @param string $email
     * @return array|null
     */
    public function findByEmail(int $projectId, string $email): ?array
    {
        $conditions['where']['project_id'] = $projectId;
        $conditions['where']['email'] = $email;
        $conditions['return_type'] = 'single';
        $result = $this->getRows('tracking_users', $conditions);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Busca um usuário rastreado pelo id interno.
     * @param int $id
     * @return array|null
     */
    public function findById(int $id): ?array
    {
        $conditions['where']['id'] = $id;
        $conditions['return_type'] = 'single';
        $result = $this->getRows('tracking_users', $conditions);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Localiza (por email) ou cria um usuário rastreado para o evento `identify` (RF15).
     * @param int $projectId
     * @param string $email
     * @param string|null $nome
     * @return int|false
     */
    public function findOrCreate(int $projectId, string $email, ?string $nome)
    {
        $existente = $this->findByEmail($projectId, $email);
        if ($existente !== null) {
            if (!empty($nome) && $nome !== $existente['nome']) {
                $this->update('tracking_users', ['nome' => $nome], ['id' => $existente['id']]);
            }
            return (int) $existente['id'];
        }

        $now = date('Y-m-d H:i:s');
        return $this->insert('tracking_users', [
            'project_id' => $projectId,
            'email' => $email,
            'nome' => $nome,
            'first_seen_at' => $now,
            'identified_at' => $now,
        ]);
    }

    /**
     * Busca usuários rastreados por nome OU e-mail (LIKE), com o anonymous_id mais recente
     * vinculado (via identity_links) — alimenta o autocomplete (Select2) de busca de usuário
     * na tela 6.3 (dashboard geral do projeto).
     * @param int $projectId
     * @param string $termo
     * @param int $limit
     * @return array
     */
    public function search(int $projectId, string $termo, int $limit = 20): array
    {
        $conditions['select'] = "tracking_users.id, tracking_users.nome, tracking_users.email, MAX(identity_links.anonymous_id) AS anonymous_id";
        $conditions['custom_where_query'] = "LEFT JOIN identity_links ON identity_links.tracking_user_id = tracking_users.id "
            . "WHERE tracking_users.project_id = :project_id "
            . "AND (tracking_users.nome LIKE :termo_nome OR tracking_users.email LIKE :termo_email)";
        $conditions['params'] = ['project_id' => $projectId, 'termo_nome' => "%{$termo}%", 'termo_email' => "%{$termo}%"];
        $conditions['group_by'] = 'tracking_users.id';
        $conditions['order_by'] = 'tracking_users.identified_at DESC';
        $conditions['limit'] = $limit;

        $result = $this->getRows('tracking_users', $conditions);
        return $result['gotData'] ? $result['data'] : [];
    }

    /**
     * Busca vários usuários rastreados pelos ids internos, indexado por id — usado para
     * exibir email/nome na lista de leads do dashboard sem uma consulta por linha.
     * @param array $ids
     * @return array
     */
    public function findByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) {
            return [];
        }

        $conditions['custom_where_query'] = 'WHERE id IN (' . implode(',', $ids) . ')';
        $result = $this->getRows('tracking_users', $conditions);
        if (!$result['gotData']) {
            return [];
        }

        $indexado = [];
        foreach ($result['data'] as $row) {
            $indexado[(int) $row['id']] = $row;
        }
        return $indexado;
    }
}
