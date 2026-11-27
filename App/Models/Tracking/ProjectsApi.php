<?php

namespace App\Models\Tracking;

use App\Models\CrudInit;

/**
 * CRUD de projetos do sistema de tracking. `uid` é o identificador público único
 * (formato prj_XXXXXXXXXXXXXXXX) que serve simultaneamente como write key do
 * endpoint de ingestão (POST /e/) e como id do snippet (GET /tag/:uid.js).
 * Regenerar o uid (RF05) invalida o snippet antigo por completo.
 *
 * PHP version 8.3
 */
class ProjectsApi extends CrudInit
{
    /**
     * Gera um identificador público único, tentando algumas vezes em caso de colisão
     * (probabilidade desprezível com 16 chars base62, mas nunca confiamos apenas nisso).
     * @return string
     */
    private function generateUniqueUid(): string
    {
        $attempts = 0;
        do {
            $uid = 'prj_' . $this->randomBase62(16);
            $exists = $this->findByUidRaw($uid);
            $attempts++;
        } while ($exists !== null && $attempts < 5);

        return $uid;
    }

    private function randomBase62(int $length): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $result;
    }

    /**
     * Busca por uid sem checar status (uso interno, para checagem de unicidade).
     * @param string $uid
     * @return array|null
     */
    private function findByUidRaw(string $uid): ?array
    {
        $conditions['where']['uid'] = $uid;
        $conditions['return_type'] = 'single';
        $result = $this->getRows('projects', $conditions);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Busca um projeto ativo pelo uid público — usado pela ingestão (POST /e/) e pelo
     * distribuidor do snippet (GET /tag/:uid.js). Retorna null se não existir ou estiver arquivado.
     * @param string $uid
     * @return array|null
     */
    public function findActiveByUid(string $uid): ?array
    {
        $conditions['where']['uid'] = $uid;
        $conditions['where']['status'] = 'ativo';
        $conditions['return_type'] = 'single';
        $result = $this->getRows('projects', $conditions);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Busca um projeto pelo id interno.
     * @param int $id
     * @return array
     */
    public function getById(int $id)
    {
        $conditions['where']['id'] = $id;
        $conditions['return_type'] = 'single';
        return $this->getRows('projects', $conditions);
    }

    /**
     * Lista projetos (mais recentes primeiro) já trazendo o id do primeiro funil de cada um,
     * usado apenas pelo stub leve de /projetos (a tela completa de lista, 6.1, é fase futura).
     * @return array
     */
    public function listAll()
    {
        $conditions['select'] = "projects.id, projects.uid, projects.nome, projects.dominio, projects.status, projects.created, MIN(funnels.id) AS funil_id";
        $conditions['custom_where_query'] = "LEFT JOIN funnels ON funnels.project_id = projects.id WHERE projects.status = 'ativo'";
        $conditions['group_by'] = 'projects.id';
        $conditions['order_by'] = 'projects.id DESC';
        return $this->getRows('projects', $conditions);
    }

    /**
     * Cria um projeto novo + um funil vazio "Funil principal" associado, para que o
     * admin caia direto na tela de edição consolidada (projeto + funil) com o snippet já pronto.
     * @param array $data - ['nome' => string, 'dominio' => string|null]
     * @return array
     */
    public function create(array $data)
    {
        $response['status'] = 'error';

        $nome = trim($data['nome'] ?? '');
        if (empty($nome)) {
            $response['status-message'] = 'Nome do projeto é obrigatório';
            return $response;
        }

        $uid = $this->generateUniqueUid();
        $projectId = $this->insert('projects', [
            'uid' => $uid,
            'nome' => $nome,
            'dominio' => !empty($data['dominio']) ? trim($data['dominio']) : null,
            'status' => 'ativo',
        ]);

        if (!$projectId) {
            $response['status-message'] = 'Erro ao cadastrar projeto';
            return $response;
        }

        $funnelsApi = new FunnelsApi();
        $funnelId = $funnelsApi->create((int) $projectId, 'Funil principal');

        $response['status'] = 'success';
        $response['status-message'] = 'Projeto cadastrado com sucesso';
        $response['projeto_id'] = (int) $projectId;
        $response['funil_id'] = $funnelId ? (int) $funnelId : null;
        return $response;
    }

    /**
     * Atualiza nome/domínio/clarity_project_id/cookie_root_domain de um projeto.
     * @param array $data
     * @param int $id
     * @return array
     */
    public function edit(array $data, int $id)
    {
        $response['status'] = 'error';

        $nome = trim($data['nome'] ?? '');
        if (empty($nome)) {
            $response['status-message'] = 'Nome do projeto é obrigatório';
            return $response;
        }

        $updated = $this->update('projects', [
            'nome' => $nome,
            'dominio' => !empty($data['dominio']) ? trim($data['dominio']) : null,
            'clarity_project_id' => !empty($data['clarity_project_id']) ? trim($data['clarity_project_id']) : null,
            'cookie_root_domain' => !empty($data['cookie_root_domain']) ? trim($data['cookie_root_domain']) : null,
        ], ['id' => $id]);

        if ($updated) {
            $response['status'] = 'success';
            $response['status-message'] = 'Projeto atualizado com sucesso';
        } else {
            $response['status-message'] = 'Erro ao atualizar projeto';
        }
        return $response;
    }

    /**
     * Regenera o uid público do projeto (RF05) — invalida o snippet/write key anterior imediatamente.
     * @param int $id
     * @return array
     */
    public function regenerateUid(int $id)
    {
        $response['status'] = 'error';

        $novoUid = $this->generateUniqueUid();
        $updated = $this->update('projects', ['uid' => $novoUid], ['id' => $id]);

        if ($updated) {
            $response['status'] = 'success';
            $response['status-message'] = 'Código de instalação regenerado com sucesso';
            $response['uid'] = $novoUid;
        } else {
            $response['status-message'] = 'Erro ao regenerar código de instalação';
        }
        return $response;
    }
}
