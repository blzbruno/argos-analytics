<?php

namespace App\Models\Tracking;

use App\Models\CrudInit;

/**
 * CRUD de funis e suas fases (funnels + phases). Fases ficam sempre dentro do mesmo
 * funil (1:N), por isso são administradas juntas aqui em vez de um model próprio.
 *
 * PHP version 8.3
 */
class FunnelsApi extends CrudInit
{
    /**
     * Busca um funil pelo id.
     * @param int $id
     * @return array
     */
    public function getById(int $id)
    {
        $conditions['where']['id'] = $id;
        $conditions['return_type'] = 'single';
        return $this->getRows('funnels', $conditions);
    }

    /**
     * Funis de um projeto (mais recentes primeiro) — usado na tela 6.3 (dashboard geral do projeto).
     * @param int $projectId
     * @return array
     */
    public function getByProject(int $projectId): array
    {
        $conditions['where']['project_id'] = $projectId;
        $conditions['order_by'] = 'id DESC';
        $result = $this->getRows('funnels', $conditions);
        return $result['gotData'] ? $result['data'] : [];
    }

    /**
     * Fases de um funil, ordenadas.
     * @param int $funnelId
     * @return array
     */
    public function getPhases(int $funnelId): array
    {
        $conditions['where']['funnel_id'] = $funnelId;
        $conditions['order_by'] = 'ordem ASC, id ASC';
        $result = $this->getRows('phases', $conditions);
        return $result['gotData'] ? $result['data'] : [];
    }

    /**
     * Quantos funis do projeto usam cada event_name como fase — base da categoria "Marco" do
     * Catálogo de eventos e da lista de eventos do Construtor de insights
     *.
     * @param int $projectId
     * @return array - mapa event_name => quantidade de funis
     */
    public function getPhaseEventUsageByProject(int $projectId): array
    {
        $projectId = (int) $projectId;
        $conditions['select'] = 'phases.event_name, COUNT(DISTINCT phases.funnel_id) AS funis';
        $conditions['custom_where_query'] = "INNER JOIN funnels ON phases.funnel_id = funnels.id WHERE funnels.project_id = " . (int) $projectId;
        $conditions['group_by'] = 'phases.event_name';
        $result = $this->getRows('phases', $conditions);
        if (!$result['gotData']) {
            return [];
        }
        return array_map('intval', array_column($result['data'], 'funis', 'event_name'));
    }

    /**
     * Funil + fases ordenadas, num único payload — usado nas telas de edição e dashboard.
     * @param int $funnelId
     * @return array|null
     */
    public function getWithPhases(int $funnelId): ?array
    {
        $funnel = $this->getById($funnelId);
        if (!$funnel['gotData']) {
            return null;
        }

        $funnel['data']['fases'] = $this->getPhases($funnelId);
        return $funnel['data'];
    }

    /**
     * Funil mais recentemente cadastrado no sistema inteiro (qualquer projeto), com fases
     * e dados do projeto pai — usado como fallback da Home (App\Controllers\FunnelDashboard)
     * quando o visitante nunca escolheu um funil antes (nada salvo no localStorage do
     * seletor). `id DESC` é o mesmo critério de "mais recente" já usado em getByProject().
     * @return array|null - ['funil' => array, 'projeto' => ['id' => int, 'nome' => string]], ou null se não há nenhum funil cadastrado
     */
    public function getLatest(): ?array
    {
        $conditions['select'] = 'funnels.id, funnels.project_id, projects.id AS proj_id, projects.nome AS proj_nome';
        $conditions['custom_where_query'] = 'INNER JOIN projects ON projects.id = funnels.project_id';
        $conditions['order_by'] = 'funnels.id DESC';
        $conditions['limit'] = 1;
        $conditions['return_type'] = 'single';
        $result = $this->getRows('funnels', $conditions);
        if (!$result['gotData'] || empty($result['data'])) {
            return null;
        }

        $funnel = $this->getWithPhases((int) $result['data']['id']);
        if ($funnel === null) {
            return null;
        }

        return [
            'funil' => $funnel,
            'projeto' => ['id' => (int) $result['data']['proj_id'], 'nome' => $result['data']['proj_nome']],
        ];
    }

    /**
     * Todos os funis do sistema com o nome do projeto pai — alimenta o select2 de troca de
     * funil da Home (App\Controllers\Funnels::buscarAction()). Sem multi-tenancy no projeto
     * (ver App\Models\Tracking\ProjectsApi::listAll()), então não há filtro de dono aqui.
     * @param string|null $busca - filtra por nome do funil OU do projeto (LIKE), quando informado
     * @return array
     */
    public function listAllWithProject(?string $busca = null): array
    {
        $where = 'INNER JOIN projects ON projects.id = funnels.project_id';
        if (!empty($busca)) {
            $where .= ' WHERE funnels.nome LIKE :busca_funil OR projects.nome LIKE :busca_projeto';
            $conditions['params'] = ['busca_funil' => "%{$busca}%", 'busca_projeto' => "%{$busca}%"];
        }

        $conditions['select'] = 'funnels.id, funnels.nome, projects.id AS proj_id, projects.nome AS proj_nome';
        $conditions['custom_where_query'] = $where;
        $conditions['order_by'] = 'projects.nome, funnels.nome';
        $result = $this->getRows('funnels', $conditions);
        return $result['gotData'] ? $result['data'] : [];
    }

    /**
     * Cria um funil vazio (sem fases) associado a um projeto.
     * @param int $projectId
     * @param string $nome
     * @return int|false
     */
    public function create(int $projectId, string $nome = 'Funil principal')
    {
        return $this->insert('funnels', [
            'project_id' => $projectId,
            'nome' => $nome,
        ]);
    }

    /**
     * Clona um funil existente (nome + fases) dentro do mesmo projeto. O funil clonado nasce
     * sem eventos próprios: eventos com o mesmo event_name das fases clonadas continuam sendo
     * atribuídos ao funil mais antigo do projeto até o site passar a informar explicitamente
     * o novo funnel_id nas chamadas argos('track', ...) que devem contar pra ele (ver
     * App\Models\Tracking\IngestApi::receive()).
     * @param int $funnelId - funil de origem
     * @param string|null $novoNome - nome do funil clonado; default: "<nome original> (cópia)"
     * @return int|false - id do novo funil, ou false se o funil de origem não existe
     */
    public function cloneFunnel(int $funnelId, ?string $novoNome = null)
    {
        $original = $this->getWithPhases($funnelId);
        if ($original === null) {
            return false;
        }

        $nome = trim($novoNome ?? '') ?: ($original['nome'] . ' (cópia)');

        $novoFunnelId = $this->insert('funnels', [
            'project_id' => $original['project_id'],
            'nome' => $nome,
        ]);
        if (!$novoFunnelId) {
            return false;
        }

        foreach ($original['fases'] as $fase) {
            $this->insert('phases', [
                'funnel_id' => $novoFunnelId,
                'nome' => $fase['nome'],
                'event_name' => $fase['event_name'],
                // string, não int — mesmo motivo do save(): CrudInit trata "0 == NULL" como
                // true em PHP, e 'ordem' é NOT NULL.
                'ordem' => (string) $fase['ordem'],
            ]);
        }

        return (int) $novoFunnelId;
    }

    /**
     * Funil mais antigo (primeiro criado) de um projeto — destino padrão de eventos que
     * chegam sem funnel_id explícito (App\Models\Tracking\IngestApi::receive()), pra sites
     * com um único funil continuarem funcionando sem precisar informar o funil em cada
     * argos('track', ...).
     * @param int $projectId
     * @return array|null
     */
    public function getFirstByProject(int $projectId): ?array
    {
        $conditions['where']['project_id'] = $projectId;
        $conditions['order_by'] = 'id ASC';
        $conditions['limit'] = 1;
        $conditions['return_type'] = 'single';
        $result = $this->getRows('funnels', $conditions);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Mapa project_id => id do funil mais antigo, para todos os projetos com pelo menos um
     * funil — usado uma única vez pelo backfill de funnel_id em eventos gravados antes dessa
     * coluna existir (App\Controllers\Cron::backfillFunnelIdAction()).
     * @return array - [['project_id' => int, 'funnel_id' => int], ...]
     */
    public function getFirstFunnelIdsByProject(): array
    {
        $conditions['select'] = 'project_id, MIN(id) AS funnel_id';
        $conditions['group_by'] = 'project_id';
        $result = $this->getRows('funnels', $conditions);
        return $result['gotData'] ? $result['data'] : [];
    }

    /**
     * Valida a lista de fases enviada (RF09/RF10): nomes e event_names obrigatórios,
     * sem event_name duplicado, mínimo de 2 fases.
     * @param array $fases
     * @return array - ['valid' => bool, 'message' => string]
     */
    private function validatePhases(array $fases): array
    {
        if (count($fases) < 2) {
            return ['valid' => false, 'message' => 'O funil precisa de pelo menos 2 fases'];
        }

        $eventNames = [];
        foreach ($fases as $fase) {
            $nome = trim($fase['nome'] ?? '');
            $eventName = trim($fase['event_name'] ?? '');
            if (empty($nome) || empty($eventName)) {
                return ['valid' => false, 'message' => 'Nome da fase e nome do evento são obrigatórios em todas as linhas'];
            }
            $eventNames[] = $eventName;
        }

        if (count($eventNames) !== count(array_unique($eventNames))) {
            return ['valid' => false, 'message' => 'Não é permitido repetir o mesmo nome de evento em duas fases'];
        }

        return ['valid' => true, 'message' => ''];
    }

    /**
     * Salva nome do funil + lista de fases, fazendo diff contra o que já existe no banco
     * (atualiza as existentes, insere as novas, remove as que saíram da lista).
     * @param array $data - ['nome' => string, 'fases' => [['id' => int|null, 'nome' => string, 'event_name' => string, 'ordem' => int], ...]]
     * @param int $funnelId
     * @return array
     */
    public function save(array $data, int $funnelId): array
    {
        $response['status'] = 'error';

        $funnel = $this->getById($funnelId);
        if (!$funnel['gotData']) {
            $response['status-message'] = 'Funil não encontrado';
            return $response;
        }

        $nome = trim($data['nome'] ?? '');
        if (empty($nome)) {
            $response['status-message'] = 'Nome do funil é obrigatório';
            return $response;
        }

        $fases = $data['fases'] ?? [];
        $validation = $this->validatePhases($fases);
        if (!$validation['valid']) {
            $response['status-message'] = $validation['message'];
            return $response;
        }

        $this->update('funnels', ['nome' => $nome], ['id' => $funnelId]);

        $existentes = $this->getPhases($funnelId);
        $idsExistentes = array_column($existentes, 'id');
        $idsRecebidos = [];

        foreach ($fases as $i => $fase) {
            $faseData = [
                'nome' => trim($fase['nome']),
                'event_name' => trim($fase['event_name']),
                // string, não int: CrudInit::update() faz "$val == NULL" (comparação solta) pra
                // decidir se grava NULL — e 0 == NULL é TRUE em PHP, então um int 0 aqui vira
                // NULL no SQL e quebra a constraint NOT NULL de 'ordem'. Como string '0', a
                // comparação com NULL dá false e o valor é gravado corretamente.
                'ordem' => (string) $i,
            ];

            if (!empty($fase['id']) && in_array((int) $fase['id'], $idsExistentes, true)) {
                $idsRecebidos[] = (int) $fase['id'];
                $this->update('phases', $faseData, ['id' => (int) $fase['id']]);
            } else {
                $faseData['funnel_id'] = $funnelId;
                $novoId = $this->insert('phases', $faseData);
                if ($novoId) {
                    $idsRecebidos[] = (int) $novoId;
                }
            }
        }

        $idsRemover = array_diff($idsExistentes, $idsRecebidos);
        foreach ($idsRemover as $idRemover) {
            $this->delete('phases', ['id' => $idRemover]);
        }

        $response['status'] = 'success';
        $response['status-message'] = 'Funil atualizado com sucesso';
        return $response;
    }
}
