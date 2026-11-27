<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\EventCatalogApi;

/**
 * Catálogo de eventos —
 * controller fino: só orquestra request/response, toda a leitura/classificação fica em
 * App\Models\Tracking\EventCatalogApi.
 *
 * PHP version 8.3
 */
class EventCatalog extends \Core\Controller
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
        View::renderTemplate('EventCatalog/index.html', $arg);
    }

    public function catalogAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        [$inicio, $fim] = $this->resolvePeriodo();
        $busca = trim($_POST['busca'] ?? '');

        $eventCatalogApi = new EventCatalogApi();
        $response = $eventCatalogApi->getCatalog((int) $this->route_params['pid'], $inicio, $fim, $busca !== '' ? $busca : null);

        header('Content-Type: application/json');
        echo json_encode($response);
    }
}
