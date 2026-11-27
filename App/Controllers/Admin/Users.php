<?php

namespace App\Controllers\Admin;

use \Core\View;
use App\Models\TwoFactorApi;
use App\Models\User;

/**
 * Panel users administration (admin only).
 */
class Users extends \Core\Controller
{
    protected $admin_actions = ['*'];

    public function indexAction()
    {
        View::renderTemplate('Admin/Users/index.html', $this->route_params);
    }

    public function listAction()
    {
        $search = is_string($_POST['busca'] ?? null) ? $_POST['busca'] : "";
        $dateInicio = $_POST['data_inicio'] ?? false;
        $dateFim = $_POST['data_fim'] ?? false;
        $offset = !empty($_POST['start']) ? (int) $_POST['start'] : 0;
        $limit = !empty($_POST['length']) ? (int) $_POST['length'] : 15;
        $draw = !empty($_POST['draw']) ? (int) $_POST['draw'] : 1;

        $user = new User();
        $response = $user->list($search, $dateInicio, $dateFim, $offset, $limit);
        //CrudInit::getRows() só preenche recordsTotal/recordsFiltered quando há resultados.
        $response['recordsTotal'] = $response['recordsTotal'] ?? 0;
        $response['recordsFiltered'] = $response['recordsFiltered'] ?? 0;
        $response['draw'] = $draw;

        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function simpleListAction()
    {
        $offset = (int) ($_POST['start'] ?? 0);
        $limit = (int) ($_POST['length'] ?? 30);
        $query = is_string($_GET['q'] ?? null) ? $_GET['q'] : "";

        $usersApi = new User();
        header('Content-Type: application/json');
        echo json_encode($usersApi->simpleList($query, $offset, $limit));
    }

    public function newAction()
    {
        View::renderTemplate('Admin/Users/add.html', $this->route_params);
    }

    public function editAction()
    {
        $arg = $this->route_params;
        $usersApi = new User();
        $user_data = $usersApi->getUserByID((int) $this->route_params['id']);
        if(!$user_data){
            throw new \Exception('Usuário não encontrado', 404);
        }
        $twoFactor = new TwoFactorApi();

        $arg['account_level_user'] = $user_data['account_level'];
        $arg['account_name_user'] = $user_data['account_name'];
        $arg['account_username_user'] = $user_data['account_username'];
        $arg['account_phone_user'] = $user_data['account_phone'];
        $arg['totp_enabled_user'] = $twoFactor->isEnrolled($user_data);

        View::renderTemplate('Admin/Users/edit.html', $arg);
    }

    public function updateAction()
    {
        $usersApi = new User();
        $response = $usersApi->edit($_POST, (int) $this->route_params['id'], true);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    /**
     * Removes the TOTP enrollment of a user (lost phone): next login asks for a new one.
     */
    public function resetTwoFactorAction()
    {
        $twoFactor = new TwoFactorApi();
        $ok = $twoFactor->reset((int) $this->route_params['id']);
        header('Content-Type: application/json');
        echo json_encode($ok
            ? ['status' => 'success', 'status-message' => '2FA redefinido. O usuário vai cadastrar um novo app no próximo login.']
            : ['status' => 'error', 'status-message' => 'Não foi possível redefinir o 2FA.']);
    }

    public function disableAction()
    {
        $response = ['status' => 'error', 'status-message' => 'Missing Data'];
        if(!empty($_POST['account_id'])){
            $account_id = (int) $_POST['account_id'];
            if($account_id === (int) $_SESSION['account_id']){
                $response['status-message'] = 'Você não pode desativar a própria conta.';
            }else{
                $usersApi = new User();
                $response = $usersApi->disable($account_id);
            }
        }
        header('Content-Type: application/json');
        echo json_encode($response);
    }
}
