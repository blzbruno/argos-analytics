<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\FunnelsApi;
use App\Models\Tracking\AnomalyStatsApi;
use App\Models\Tracking\EventsApi;

/**
 * Saúde & Anomalias — controller fino: só orquestra
 * request/response, toda a leitura/agregação fica em App\Models\Tracking\AnomalyStatsApi.
 *
 * PHP version 8.3
 */
class Anomalies extends \Core\Controller
{
    /**
     * Carrega o projeto da rota, checando posse — mesmo padrão usado em
     * Projects::overviewAction/FunnelDashboard::indexAction.
     * @return array|null - dados do projeto, ou null se não existir (já redireciona)
     */
    private function carregarProjeto(int $pid): ?array
    {
        $projectsApi = new ProjectsApi();
        $project = $projectsApi->getById($pid);
        if (!$project['gotData']) {
            header("Location: /projetos");
            exit;
        }
        return $project['data'];
    }

    public function indexAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $pid = (int) $this->route_params['pid'];
        $project = $this->carregarProjeto($pid);

        $funnelsApi = new FunnelsApi();
        $funis = $funnelsApi->getByProject($pid);

        $arg = $this->route_params;
        $arg['project'] = $project;
        $arg['funis'] = $funis;
        $arg['funil_inicial'] = !empty($_GET['funil']) ? (int) $_GET['funil'] : null;
        View::renderTemplate('Anomalies/index.html', $arg);
    }

    public function statsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim, $inicioAnterior, $fimAnterior] = $this->resolvePeriodo();
        $funnelId = !empty($_POST['funil_id']) ? (int) $_POST['funil_id'] : null;

        $anomalyStatsApi = new AnomalyStatsApi();
        $response = $anomalyStatsApi->getOverview((int) $this->route_params['pid'], $inicio, $fim, $inicioAnterior, $fimAnterior, $funnelId);

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function errorDetailAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $pid = (int) $this->route_params['pid'];
        $project = $this->carregarProjeto($pid);

        $message = trim($_GET['message'] ?? '');
        $source = trim($_GET['source'] ?? '');
        $line = trim($_GET['line'] ?? '');

        // Período padrão de 7d pro conteúdo server-side (KPIs/stack/navegadores/sessões);
        // só o gráfico de timeline tem seletor próprio, recarregado via errorTimeseriesAction.
        $agora = new \DateTime();
        $fim = $agora->format('Y-m-d H:i:s');
        $inicio = (clone $agora)->modify('-7 days')->format('Y-m-d H:i:s');
        $inicioAnterior = (clone $agora)->modify('-14 days')->format('Y-m-d H:i:s');
        $fimAnterior = (clone $agora)->modify('-7 days -1 second')->format('Y-m-d H:i:s');

        $anomalyStatsApi = new AnomalyStatsApi();
        $detalhe = $anomalyStatsApi->getErrorDetail($pid, $message, $source, $line, $inicio, $fim, $inicioAnterior, $fimAnterior);
        if($detalhe === null){
            header("Location: /projetos/{$pid}/saude");
            exit;
        }

        $arg = $this->route_params;
        $arg['project'] = $project;
        $arg['detalhe'] = $detalhe;
        View::renderTemplate('Anomalies/error_detail.html', $arg);
    }

    public function errorTimeseriesAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim] = $this->resolvePeriodo();

        $message = trim($_POST['message'] ?? '');
        $source = trim($_POST['source'] ?? '');
        $line = trim($_POST['line'] ?? '');

        $eventsApi = new EventsApi();
        $timeline = $eventsApi->getJsErrorTimeSeries((int) $this->route_params['pid'], $message, $source, $line, $inicio, $fim);

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'timeline' => $timeline]);
    }
}
