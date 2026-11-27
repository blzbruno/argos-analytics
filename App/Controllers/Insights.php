<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\InsightsApi;
use App\Models\Tracking\InsightStatsApi;

/**
 * Construtor de insights —
 * controller fino: só orquestra request/response; séries/KPIs ficam em
 * App\Models\Tracking\InsightStatsApi e a persistência dos insights salvos em InsightsApi.
 *
 * PHP version 8.3
 */
class Insights extends \Core\Controller
{
    /**
     * Carrega o projeto da rota — mesmo padrão de Anomalies::carregarProjeto().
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

        $arg = $this->route_params;
        $arg['project'] = $this->carregarProjeto((int) $this->route_params['pid']);
        $arg['evento_inicial'] = trim($_GET['evento'] ?? '');
        View::renderTemplate('Insights/index.html', $arg);
    }

    public function eventsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $insightStatsApi = new InsightStatsApi();
        $eventos = $insightStatsApi->getEventNames((int) $this->route_params['pid']);

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'eventos' => $eventos]);
    }

    public function dimensionsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $insightStatsApi = new InsightStatsApi();
        $dimensoes = $insightStatsApi->getDimensions((int) $this->route_params['pid'], trim($_POST['evento'] ?? ''));

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'dimensoes' => $dimensoes]);
    }

    public function previewAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim] = $this->resolvePeriodo();

        $insightStatsApi = new InsightStatsApi();
        $response = $insightStatsApi->getPreview((int) $this->route_params['pid'], $_POST, $inicio, $fim);

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function listAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $insightsApi = new InsightsApi();
        $insights = $insightsApi->listByProject((int) $this->route_params['pid']);

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'insights' => $insights]);
    }

    public function saveAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $insightsApi = new InsightsApi();
        $response = $insightsApi->create((int) $this->route_params['pid'], $_POST);

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function deleteAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $insightsApi = new InsightsApi();
        $response = $insightsApi->deleteById((int) $this->route_params['id']);

        header('Content-Type: application/json');
        echo json_encode($response);
    }
}
