<?php

namespace App\Controllers;

use App\Models\Account;

/**
 * Account management endpoints.
 */
class AccountActions extends \Core\Controller
{
    // Creating users is restricted to admins.
    protected $admin_actions = ['addUser'];

    public function addUserAction()
    {
        $account = new Account();
        if(isset($_POST["name"], $_POST["username"], $_POST["passwd"], $_POST["cpasswd"], $_POST["level"])){
            $arg = $account->addAccount((string) $_POST['name'], (string) $_POST['username'], (string) $_POST['passwd'], (string) $_POST['cpasswd'], (string) $_POST['level']);
        }else{
            $arg = ['status' => 'error', 'status-message' => "Por Favor, preencha todos os campos."];
        }
        header('Content-Type: application/json');
        echo json_encode($arg);
    }

    /**
     * Logged-in user changes their own password.
     */
    public function editPassAccountAction()
    {
        $account = new Account();
        if(isset($_POST["currentpasswd"], $_POST["passwd"], $_POST["cpasswd"])){
            $arg = $account->editPassAccount((int) $_SESSION['account_id'], (string) $_POST['currentpasswd'], (string) $_POST['passwd'], (string) $_POST['cpasswd']);
        }else{
            $arg = ['status' => 'error', 'status-message' => "Por Favor, preencha todos os campos."];
        }
        header('Content-Type: application/json');
        echo json_encode($arg);
    }
}
