<?php

namespace App\Controllers;

use \Core\View;
use App\Models\Account;
use App\Models\Filters;
use App\Models\TwoFactorApi;

/**
 * Login, two-factor authentication (TOTP) and password recovery. Public controller.
 */
class Login extends \Core\Controller
{
    public function indexAction()
    {
        View::renderTemplate('Login/index.html', $this->route_params);
    }

    public function authAction()
    {
        if($this->getIpLimite(20, 300)){
            throw new \Exception('Muitas tentativas de login, tente novamente em alguns minutos.', 429);
        }
        $account = new Account();
        if(isset($_POST["username"], $_POST["passwd"]) && is_string($_POST["username"]) && is_string($_POST["passwd"])){
            $arg = $account->login($_POST['username'], $_POST['passwd']);
        }else{
            $arg = ['status' => 'error', 'status-message' => "Por Favor, preencha todos os campos."];
        }
        header('Content-Type: application/json');
        echo json_encode($arg);
    }

    /**
     * Second factor: TOTP code or recovery code.
     */
    public function verifyCodeAction()
    {
        header('Content-Type: application/json');

        if($this->getIpLimite(5, 60)){
            $filters = new Filters();
            $filters->salvarLogAuthSecurity('Bloqueio por excesso de tentativas', [
                'tipo' => 'login_2fa',
                'account_id' => $_SESSION['pending_2fa_account_id'] ?? null,
                'motivo' => 'Limite de requisições por IP na validação do código 2FA',
            ]);
            echo json_encode(['status' => 'error', 'status-message' => 'Muitas tentativas, aguarde um momento e tente novamente.']);
            return;
        }

        $account = new Account();
        echo json_encode($account->verifyTwoFactor($this->postedCode()));
    }

    /**
     * Enrollment page (QR code) for accounts that still have no authenticator app.
     */
    public function twoFactorSetupAction()
    {
        $account = new Account();
        $pending = $account->getPendingTwoFactorAccount();
        $twoFactor = new TwoFactorApi();
        if(!$pending || $twoFactor->isEnrolled($pending)){
            header("location: /login");
            exit;
        }

        $arg = $this->route_params;
        $arg['totp'] = $twoFactor->beginSetup($pending);
        $arg['account_username'] = $pending['account_username'];
        View::renderTemplate('Login/two_factor_setup.html', $arg);
    }

    /**
     * Confirms the enrollment with the first code from the authenticator app.
     */
    public function confirmTwoFactorSetupAction()
    {
        header('Content-Type: application/json');
        if($this->getIpLimite(5, 60)){
            echo json_encode(['status' => 'error', 'status-message' => 'Muitas tentativas, aguarde um momento e tente novamente.']);
            return;
        }
        $account = new Account();
        echo json_encode($account->confirmTwoFactorSetup($this->postedCode()));
    }

    public function recoverPassAction()
    {
        $account = new Account();
        $arg = $this->route_params;
        $block_page = 1;
        if(!empty($_GET['account_id']) && !empty($_GET['key_access']) && is_numeric($_GET['account_id']) && is_string($_GET['key_access'])){
            $arg['account_id'] = $_GET['account_id'];
            $arg['key_access'] = $_GET['key_access'];
            $block_page = $account->getRecoverStatus($_GET['account_id'], $_GET['key_access']);
        }
        $arg['block_page'] = $block_page;
        View::renderTemplate('RecoverPass/index.html', $arg);
    }

    public function requestRecoverPassAction()
    {
        header('Content-Type: application/json');
        if($this->getIpLimite(5, 900)){
            echo json_encode(['status' => 'error', 'status-message' => 'Muitas solicitações, tente novamente mais tarde.']);
            return;
        }
        $status = ['status' => 'error', 'status-message' => "Insira um email válido"];
        if(isset($_POST['email']) && is_string($_POST['email']) && filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)){
            $account = new Account();
            $status = $account->requestRecoverPass($_POST['email']);
        }
        echo json_encode($status);
    }

    public function updatePassAction()
    {
        header('Content-Type: application/json');
        if($this->getIpLimite(10, 300)){
            echo json_encode(['status' => 'error', 'text-status' => 'Muitas tentativas, tente novamente em alguns minutos.']);
            return;
        }
        $account = new Account();
        echo json_encode($account->recoverPass(
            $_POST['account_id'] ?? null,
            $_POST['key_access'] ?? null,
            $_POST['password'] ?? '',
            $_POST['cpassword'] ?? ''
        ));
    }

    /**
     * Accepts the code as a single "code" field or as the legacy code[0..5] inputs.
     * @return string
     */
    private function postedCode(): string
    {
        $code = $_POST['code'] ?? '';
        if(is_array($code)){
            $code = implode('', array_map('strval', $code));
        }
        return is_string($code) ? $code : '';
    }
}
