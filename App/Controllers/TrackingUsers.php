<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Tracking\TrackingUserProfileApi;

/**
 * Perfil do Usuário Identificado (tela 6.7) — controller fino: só orquestra
 * request/response, toda a leitura fica em App\Models\Tracking\TrackingUserProfileApi.
 * Só existe para usuários já identificados (com e-mail) — leads anônimos continuam
 * com o link direto pro Clarity na lista de leads do funil.
 *
 * Duas formas de acesso: página cheia (profileAction, link direto/compartilhável) e
 * endpoint JSON (profileDataAction, usado pela modal aberta a partir da busca do
 * dashboard geral do projeto e da lista de leads do dashboard do funil).
 *
 * PHP version 8.3
 */
class TrackingUsers extends \Core\Controller
{
    public function profileAction(){
        if($_SESSION['account_level'] != "admin"){
            header("Location: ".(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : "/"));
            exit;
        }

        $pid = (int) $this->route_params['pid'];
        $tid = (int) $this->route_params['tid'];

        $profileApi = new TrackingUserProfileApi();
        $data = $profileApi->getProfile($pid, $tid);
        if($data === null){
            header("Location: /projetos/{$pid}");
            exit;
        }

        $arg = array_merge($this->route_params, $data);
        View::renderTemplate('TrackingUsers/profile.html', $arg);
    }

    public function profileDataAction(){
        if($_SESSION['account_level'] != "admin"){
            throw new \Exception("Acesso negado", 403);
        }

        $pid = (int) $this->route_params['pid'];
        $tid = (int) $this->route_params['tid'];

        $profileApi = new TrackingUserProfileApi();
        $data = $profileApi->getProfile($pid, $tid);

        $response = $data !== null
            ? array_merge(['status' => 'success'], $data)
            : ['status' => 'error', 'status-message' => 'Usuário não encontrado'];

        header('Content-Type: application/json');
        echo json_encode($response);
    }
}
