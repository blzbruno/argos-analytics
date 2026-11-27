<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\FunnelsApi;
use App\Models\Tracking\FunnelStatsApi;

/**
 * Dashboard do Funil — controller fino: só orquestra request/response e traduz os
 * parâmetros de período (periodo=7|30|90|custom) recebidos do front em datas concretas;
 * todo o cálculo de funil fica em App\Models\Tracking\FunnelStatsApi.
 *
 * PHP version 8.3
 */
class FunnelDashboard extends \Core\Controller
{
    /**
     * Atende duas rotas com a mesma action, pra nunca duplicar o dashboard em duas
     * páginas quase idênticas: /projetos/{pid}/funis/{id} (pid/id vêm na URL, resolve
     * exatamente como sempre) e a raiz do sistema (''/dashboard/home/index, sem pid/id —
     * cai no "último funil cadastrado" e a view mostra o seletor de funil no topo, pra
     * trocar via AJAX sem reload; ver public/js/tracking/home-funnel-picker.js).
     */
    public function indexAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $pid = isset($this->route_params['pid']) ? (int) $this->route_params['pid'] : null;
        $funnelId = isset($this->route_params['id']) ? (int) $this->route_params['id'] : null;
        $mostrarSeletor = $funnelId === null;

        $funnelsApi = new FunnelsApi();

        if (!$mostrarSeletor) {
            $projectsApi = new ProjectsApi();
            $project = $projectsApi->getById($pid);
            if(!$project['gotData']){
                header("Location: /projetos");
                exit;
            }

            $funnel = $funnelsApi->getWithPhases($funnelId);
            if($funnel === null || (int) $funnel['project_id'] !== $pid){
                header("Location: /projetos");
                exit;
            }
            $project = $project['data'];
        } else {
            $ultimo = $funnelsApi->getLatest();
            $funnel = $ultimo['funil'] ?? null;
            $project = $ultimo['projeto'] ?? null;
        }

        $arg = $this->route_params;
        $arg['project'] = $project;
        $arg['funnel'] = $funnel;
        $arg['mostrar_seletor_funil'] = $mostrarSeletor;
        View::renderTemplate('FunnelDashboard/index.html', $arg);
    }

    public function statsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim, $inicioAnterior, $fimAnterior] = $this->resolvePeriodo();

        $funnelStatsApi = new FunnelStatsApi();
        $response = $funnelStatsApi->getFunnelStats((int) $this->route_params['id'], $inicio, $fim, $inicioAnterior, $fimAnterior);

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function leadsAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim] = $this->resolvePeriodo();

        $filtros = [
            'parado_em' => $_POST['parado_em'] ?? '',
            'fase_atual' => $_POST['fase_atual'] ?? '',
            'parado_ha_dias' => $_POST['parado_ha_dias'] ?? '',
            'busca' => $_POST['busca'] ?? '',
        ];
        $start = !empty($_POST['start']) ? (int) $_POST['start'] : 0;
        $length = !empty($_POST['length']) ? (int) $_POST['length'] : 8;
        $draw = !empty($_POST['draw']) ? (int) $_POST['draw'] : 1;

        $funnelStatsApi = new FunnelStatsApi();
        $response = $funnelStatsApi->getStuckLeads((int) $this->route_params['id'], $filtros, $start, $length, $inicio, $fim);
        $response['draw'] = $draw;

        header('Content-Type: application/json');
        echo json_encode($response);
    }
}
