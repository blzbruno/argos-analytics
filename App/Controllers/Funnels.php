<?php

namespace App\Controllers;

use App\Models\Tracking\FunnelsApi;
use App\Models\Tracking\ProjectsApi;

/**
 * CRUD das fases de um funil — controller fino: só orquestra request/response,
 * toda a regra de negócio (validação RF09/RF10, diff de fases) fica em
 * App\Models\Tracking\FunnelsApi.
 *
 * PHP version 8.3
 */
class Funnels extends \Core\Controller
{
    public function updateAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $body = json_decode(file_get_contents('php://input'), true) ?? [];

        $funnelsApi = new FunnelsApi();
        $response = $funnelsApi->save($body, (int) $this->route_params['id']);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    /**
     * Cria um funil vazio dentro de um projeto já existente — botão "+ Novo Funil"
     * da tela 6.3 (dashboard geral do projeto).
     */
    public function addAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $pid = (int) $this->route_params['pid'];
        $nome = trim($_POST['nome'] ?? '') ?: 'Novo funil';

        $funnelsApi = new FunnelsApi();
        $funnelId = $funnelsApi->create($pid, $nome);

        $response = $funnelId
            ? ['status' => 'success', 'funil_id' => (int) $funnelId]
            : ['status' => 'error', 'status-message' => 'Erro ao criar funil'];

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    /**
     * Clona um funil existente (nome + fases) dentro do mesmo projeto — botão "Clonar" das
     * telas de edição de funil (App\Views\Projects\edit.html) e de visão geral do projeto
     * (App\Views\Projects\overview.html).
     */
    public function cloneAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $funnelsApi = new FunnelsApi();
        $novoId = $funnelsApi->cloneFunnel((int) $this->route_params['id']);

        $response = $novoId
            ? ['status' => 'success', 'funil_id' => (int) $novoId]
            : ['status' => 'error', 'status-message' => 'Erro ao clonar funil'];

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    /**
     * Select2 de troca de funil da Home (public/js/tracking/home-funnel-picker.js) — todos os
     * funis do sistema com o nome do projeto pai, no formato que o Select2 espera ({results:[...]}).
     */
    public function buscarAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $funnelsApi = new FunnelsApi();
        $linhas = $funnelsApi->listAllWithProject($_GET['q'] ?? null);

        $results = array_map(function($linha){
            return [
                'id' => (int) $linha['id'],
                'text' => $linha['nome'] . ' — ' . $linha['proj_nome'],
                'project_id' => (int) $linha['proj_id'],
            ];
        }, $linhas);

        header('Content-Type: application/json');
        echo json_encode(['results' => $results]);
    }

    /**
     * Metadados de um funil (nome, fases, projeto pai) — usado pela Home pra atualizar o
     * cabeçalho da dashboard ao trocar de funil sem reload (localStorage ou seleção manual
     * no select2). {status: 'error'} quando o id não existe mais (ex: funil apagado depois
     * de salvo no localStorage do navegador).
     */
    public function metaAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases((int) $this->route_params['id']);

        header('Content-Type: application/json');
        if ($funnel === null) {
            echo json_encode(['status' => 'error']);
            return;
        }

        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById((int) $funnel['project_id']);
        echo json_encode(['status' => 'success', 'funil' => $funnel, 'projeto' => $project['data']]);
    }
}
