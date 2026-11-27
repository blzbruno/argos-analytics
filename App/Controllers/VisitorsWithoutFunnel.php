<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\FunnelsApi;
use App\Models\Tracking\VisitorsWithoutFunnelApi;

/**
 * Visitantes sem Funil — controller fino:
 * só orquestra request/response, toda a leitura/agregação fica em
 * App\Models\Tracking\VisitorsWithoutFunnelApi.
 *
 * PHP version 8.3
 */
class VisitorsWithoutFunnel extends \Core\Controller
{
    public function indexAction(){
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
            header("Location: /projetos/{$pid}");
            exit;
        }
        if(count($funnel['fases']) < 1){
            header("Location: /projetos/{$pid}/funis/{$funnelId}/editar");
            exit;
        }

        $arg = $this->route_params;
        $arg['project'] = $project['data'];
        $arg['funnel'] = $funnel;
        View::renderTemplate('VisitorsWithoutFunnel/index.html', $arg);
    }

    public function statsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim, $inicioAnterior, $fimAnterior] = $this->resolvePeriodo();

        $visitorsWithoutFunnelApi = new VisitorsWithoutFunnelApi();
        $response = $visitorsWithoutFunnelApi->getOverview((int) $this->route_params['id'], $inicio, $fim, $inicioAnterior, $fimAnterior);

        header('Content-Type: application/json');
        echo json_encode($response ?? ['status' => 'error', 'status-message' => 'Funil não encontrado']);
    }

    public function amostraAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim] = $this->resolvePeriodo();
        $criterio = trim($_POST['criterio'] ?? 'mais_longas');
        $origem = !empty($_POST['origem']) ? trim($_POST['origem']) : null;

        $visitorsWithoutFunnelApi = new VisitorsWithoutFunnelApi();
        $response = $visitorsWithoutFunnelApi->getAmostra((int) $this->route_params['id'], $inicio, $fim, $criterio, $origem);

        header('Content-Type: application/json');
        echo json_encode($response);
    }
}
