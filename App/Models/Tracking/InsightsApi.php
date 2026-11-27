<?php

namespace App\Models\Tracking;

use App\Models\CrudInit;

/**
 * CRUD dos insights salvos no Construtor de insights (tabela `insights`, MySQL) — só a
 * configuração (evento, comparação, quebra, agregação, tipo de gráfico); os dados são sempre
 * recalculados da tabela `events` por App\Models\Tracking\InsightStatsApi.
 *
 * PHP version 8.3
 */
class InsightsApi extends CrudInit
{
    public const AGREGACOES = ['total_eventos', 'usuarios_unicos'];
    public const TIPOS_GRAFICO = ['linha', 'barra'];

    /**
     * Valida e normaliza a configuração de um insight — usada tanto ao salvar quanto antes de
     * gerar o preview, pra que a chave de quebra nunca chegue arbitrária na query do Postgres.
     * @param array $data - nome, evento_principal, evento_comparacao, quebra_por, agregacao, tipo_grafico
     * @param bool $exigirNome - false no preview (o nome só é obrigatório ao salvar)
     * @return array - ['status' => 'success', 'config' => [...]] ou ['status' => 'error', 'status-message' => '...']
     */
    public static function validarConfig(array $data, bool $exigirNome = true): array
    {
        $nome = trim((string) ($data['nome'] ?? ''));
        $principal = trim((string) ($data['evento_principal'] ?? ''));
        $comparacao = trim((string) ($data['evento_comparacao'] ?? ''));
        $quebraPor = trim((string) ($data['quebra_por'] ?? ''));
        $agregacao = (string) ($data['agregacao'] ?? 'total_eventos');
        $tipoGrafico = (string) ($data['tipo_grafico'] ?? 'linha');

        if ($exigirNome && $nome === '') {
            return ['status' => 'error', 'status-message' => 'Informe um nome para o insight'];
        }
        if (mb_strlen($nome) > 255) {
            return ['status' => 'error', 'status-message' => 'Nome do insight muito longo (máx. 255 caracteres)'];
        }
        if ($principal === '' || mb_strlen($principal) > 150) {
            return ['status' => 'error', 'status-message' => 'Escolha um evento principal válido'];
        }
        if (mb_strlen($comparacao) > 150) {
            return ['status' => 'error', 'status-message' => 'Evento de comparação inválido'];
        }
        if ($quebraPor !== '' && !preg_match('/^[A-Za-z0-9_\-\.]{1,150}$/', $quebraPor)) {
            return ['status' => 'error', 'status-message' => 'Propriedade de quebra inválida'];
        }
        if (!in_array($agregacao, self::AGREGACOES, true)) {
            return ['status' => 'error', 'status-message' => 'Agregação inválida'];
        }
        if (!in_array($tipoGrafico, self::TIPOS_GRAFICO, true)) {
            return ['status' => 'error', 'status-message' => 'Tipo de gráfico inválido'];
        }

        return [
            'status' => 'success',
            'config' => [
                'nome' => $nome,
                'evento_principal' => $principal,
                'evento_comparacao' => ($comparacao !== '' && $comparacao !== $principal) ? $comparacao : null,
                'quebra_por' => $quebraPor !== '' ? $quebraPor : null,
                'agregacao' => $agregacao,
                'tipo_grafico' => $tipoGrafico,
            ],
        ];
    }

    /**
     * Insights salvos de um projeto, mais recentes primeiro.
     * @param int $projectId
     * @return array
     */
    public function listByProject(int $projectId): array
    {
        $conditions['where']['project_id'] = $projectId;
        $conditions['order_by'] = 'id DESC';
        $result = $this->getRows('insights', $conditions);
        return $result['gotData'] ? $result['data'] : [];
    }

    /**
     * Salva a configuração de um novo insight (edição fica fora de escopo — PRD seção 11).
     * @param int $projectId
     * @param array $data
     * @return array
     */
    public function create(int $projectId, array $data): array
    {
        $validacao = self::validarConfig($data);
        if ($validacao['status'] !== 'success') {
            return $validacao;
        }

        $config = $validacao['config'];
        $id = $this->insert('insights', [
            'project_id' => $projectId,
            'nome' => $config['nome'],
            'evento_principal' => $config['evento_principal'],
            'evento_comparacao' => $config['evento_comparacao'],
            'quebra_por' => $config['quebra_por'],
            'agregacao' => $config['agregacao'],
            'tipo_grafico' => $config['tipo_grafico'],
        ]);

        return $id
            ? ['status' => 'success', 'insight_id' => (int) $id]
            : ['status' => 'error', 'status-message' => 'Erro ao salvar insight'];
    }

    /**
     * Exclui um insight salvo.
     * @param int $id
     * @return array
     */
    public function deleteById(int $id): array
    {
        $deleted = $this->delete('insights', ['id' => $id]);
        return $deleted
            ? ['status' => 'success']
            : ['status' => 'error', 'status-message' => 'Insight não encontrado'];
    }
}
