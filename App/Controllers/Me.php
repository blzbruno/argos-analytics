<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Account;
use App\Models\User;

/**
 * Logged-in user's own profile.
 */
class Me extends \Core\Controller
{
    public function indexAction()
    {
        $arg = $this->route_params;
        $usersApi = new User();
        $user_data = $usersApi->getUserByID($_SESSION['account_id']);

        $arg['account_name_user'] = $user_data['account_name'];
        $arg['account_username_user'] = $user_data['account_username'];
        $arg['account_phone_user'] = $user_data['account_phone'];
        $arg['id'] = $_SESSION['account_id'];
        View::renderTemplate('Me/edit.html', $arg);
    }

    public function updateAction()
    {
        $usersApi = new User();
        $response = $usersApi->edit($_POST, (int) $_SESSION['account_id'], false);
        header('Content-Type: application/json');
        echo json_encode($response);
    }

    public function logoutAction()
    {
        $account = new Account();
        $account->logout();
        header("location: /login");
        exit;
    }
}
