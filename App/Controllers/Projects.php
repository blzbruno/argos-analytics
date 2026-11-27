<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\FunnelsApi;
use App\Models\Tracking\EventsApi;
use App\Models\Tracking\FunnelStatsApi;
use App\Models\Tracking\ProjectStatsApi;
use App\Models\Tracking\TrackingUsersApi;
use App\Models\Tracking\ActorTimelineApi;
use App\Models\Tracking\SnippetApi;

/**
 * Projeto + Funil (tela consolidada) do sistema de tracking — controller fino: só
 * orquestra request/response, toda a regra de negócio fica em
 * App\Models\Tracking\ProjectsApi / FunnelsApi / FunnelStatsApi.
 *
 * PHP version 8.3
 */
class Projects extends \Core\Controller
{
    /**
     * Stub leve de "/projetos": lista os projetos existentes (nome, domínio, status,
     * criado em), cada um linkando para a edição do seu funil principal — ou o estado
     * vazio "criar meu primeiro projeto" quando não há nenhum ainda. A lista completa
     * com métricas de eventos (tela 6.1 do PRD) é uma fase futura.
     */
    public function indexAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $projectsApi = new ProjectsApi();
        $lista = $projectsApi->listAll();

        $arg = $this->route_params;
        $arg['projetos'] = $lista['gotData'] ? $lista['data'] : [];
        View::renderTemplate('Projects/index.html', $arg);
    }

    /**
     * Tela 6.3 — Dashboard geral do projeto: esqueleto server-side (nome do projeto,
     * lista de funis) + KPIs e conversão de cada funil carregados via JS
     * (api/projetos/{pid}/stats), igual ao padrão já usado no dashboard do funil.
     */
    public function overviewAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $pid = (int) $this->route_params['pid'];

        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById($pid);
        if(!$project['gotData']){
            header("Location: /projetos");
            exit;
        }

        $funnelsApi = new FunnelsApi();
        $funis = $funnelsApi->getByProject($pid);

        $arg = $this->route_params;
        $arg['project'] = $project['data'];
        $arg['funis'] = $funis;
        View::renderTemplate('Projects/overview.html', $arg);
    }

    public function editAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $pid = (int) $this->route_params['pid'];
        $funnelId = (int) $this->route_params['id'];

        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById($pid);
        if(!$project['gotData']){
            header("Location: /projetos");
            exit;
        }

        $funnelsApi = new FunnelsApi();
        $funnel = $funnelsApi->getWithPhases($funnelId);
        if($funnel === null || (int) $funnel['project_id'] !== $pid){
            header("Location: /projetos");
            exit;
        }

        $eventsApi = new EventsApi();
        $since30d = date('Y-m-d H:i:s', strtotime('-30 days'));
        $desdeSempre = '1970-01-01 00:00:00';
        $agora = date('Y-m-d H:i:s');

        $eventosFunil30d = 0;
        foreach($funnel['fases'] as &$fase){
            $fase['eventos_30d'] = $eventsApi->countEventsForPhase($pid, $fase['event_name'], $since30d, $agora, $funnelId);
            $eventosFunil30d += $fase['eventos_30d'];
            $fase['nunca_recebido'] = $fase['eventos_30d'] === 0
                && $eventsApi->countEventsForPhase($pid, $fase['event_name'], $desdeSempre, $agora, $funnelId) === 0;
        }
        unset($fase);

        $transicoes = [];
        if(count($funnel['fases']) >= 2){
            $funnelStatsApi = new FunnelStatsApi();
            $stats = $funnelStatsApi->getFunnelStats($funnelId, $since30d, $agora);
            if($stats['status'] === 'success'){
                $transicoes = $stats['transicoes'];
            }
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'];
        $baseUrl = "{$scheme}://{$host}";
        $uid = $project['data']['uid'];

        $snippetApi = new SnippetApi();
        $snippet = $snippetApi->buildInstallSnippet($uid, $baseUrl);

        $arg = $this->route_params;
        $arg['project'] = $project['data'];
        $arg['funnel'] = $funnel;
        $arg['transicoes'] = $transicoes;
        $arg['eventos_30d'] = $eventosFunil30d;
        $arg['ultimo_evento_em'] = $eventsApi->lastEventAt($pid);
        $arg['snippet'] = $snippet;
        $arg['tag_base_url'] = $baseUrl;

        View::renderTemplate('Projects/edit.html', $arg);
    }

    //Api

    public function addAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }
        $projectsApi = new ProjectsApi();
        $response = $projectsApi->create($_POST);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function updateAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }
        $projectsApi = new ProjectsApi();
        $response = $projectsApi->edit($_POST, (int) $this->route_params['id']);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function regenerateUidAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }
        $projectsApi = new ProjectsApi();
        $response = $projectsApi->regenerateUid((int) $this->route_params['id']);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function getByIdAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }
        $projectsApi = new ProjectsApi();
        $response = $projectsApi->getById((int) $this->route_params['id']);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function statsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }
        [$inicio, $fim] = $this->resolvePeriodo();

        $projectStatsApi = new ProjectStatsApi();
        $response = $projectStatsApi->getProjectStats((int) $this->route_params['pid'], $inicio, $fim);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    /**
     * Autocomplete (Select2) de busca de usuário identificado por nome ou e-mail — tela 6.3.
     * Formato de resposta compatível com o transporte "ajax" do Select2 ({results: [...]}).
     */
    public function searchUserAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }
        $pid = (int) $this->route_params['pid'];
        $termo = trim($_GET['q'] ?? $_POST['q'] ?? '');

        $trackingUsersApi = new TrackingUsersApi();
        $resultados = strlen($termo) >= 2 ? $trackingUsersApi->search($pid, $termo) : [];

        header('Content-Type: application/json');
        echo json_encode(['results' => $resultados]);
    }

    /**
     * Timeline de eventos de UM ator (identificado por tracking_user_id OU anônimo por
     * anonymous_id) dentro do período — alimenta a modal de Detalhes da Sessão, reutilizada
     * em Leads do funil e Amostra de sessões (Visitantes sem Funil).
     */
    public function timelineAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim] = $this->resolvePeriodo();
        $pid = (int) $this->route_params['pid'];
        $trackingUserId = !empty($_POST['tracking_user_id']) ? (int) $_POST['tracking_user_id'] : null;
        $anonymousId = !empty($_POST['anonymous_id']) ? trim($_POST['anonymous_id']) : null;

        $actorTimelineApi = new ActorTimelineApi();
        $response = $actorTimelineApi->getTimeline($pid, $trackingUserId, $anonymousId, $inicio, $fim);

        header('Content-Type: application/json');
        echo json_encode($response !== null ? array_merge(['status' => 'success'], $response) : ['status' => 'error', 'status-message' => 'Ator não encontrado']);
    }
}
