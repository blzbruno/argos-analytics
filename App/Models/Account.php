<?php

namespace App\Models;

use App\Config;
use Core\View;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Authentication of panel users (table `accounts`): password login, TOTP second factor,
 * session lifecycle and password recovery.
 *
 * Login flow:
 *  1. login() checks e-mail + password. When a second factor is needed, the account id is kept
 *     in $_SESSION['pending_2fa_account_id'] and the response status is "twofactors"
 *     (with "setup" = true when the user still has to enroll an authenticator app).
 *  2. verifyTwoFactor() / confirmTwoFactorSetup() validate the code and call startSession().
 */
class Account extends CrudInit
{
    private const RECOVERY_LINK_TTL_SECONDS = 3600;

    /**
     * Validates the session JWT cookie (and rotates it on page loads).
     * @return bool
     */
    public function checkSession(): bool
    {
        $valid = false;
        if (isset($_COOKIE['session_token'])) {
            $jwtApi = new JWTApi();
            $jwt_token = $jwtApi->validateTokenLogin($_COOKIE['session_token']);
            $valid = $jwt_token['validate'];
            // Rotates the token on page loads (not on API calls) to limit session hijacking.
            if ($valid && isset($_SESSION['account_id']) && (!isset($_SERVER['REDIRECT_URL']) || strpos($_SERVER['REDIRECT_URL'], "api") === false)) {
                $jwtApi->generateTokenLogin($_SESSION['account_id']);
            }
        }
        return $valid;
    }

    /**
     * Creates a new account.
     * @param string $name
     * @param string $username e-mail used to log in
     * @param string $passwd
     * @param string $cpasswd confirmation
     * @param string $level one of User::LEVELS
     * @return array
     */
    public function addAccount(string $name, string $username, string $passwd, string $cpasswd, string $level): array
    {
        $name = trim($name);
        $username = trim($username);
        $response['status'] = 'error';

        if (!$this->isLevelValid($level)) {
            $response['status-message'] = 'Nivel de usuário inválido';
            return $response;
        }
        if (!$this->isCPasswdValid($passwd, $cpasswd)) {
            $response['status-message'] = 'Senhas não coincidem';
            return $response;
        }
        if (!$this->isNameValid($name)) {
            $response['status-message'] = 'Nome Inválido';
            return $response;
        }
        if (!$this->isEmailValid($username)) {
            $response['status-message'] = 'E-mail inválido';
            return $response;
        }
        if (!$this->isPasswdValid($passwd)) {
            $response['status-message'] = 'Senha inválida, é necessário ter pelo menos 8 caracteres.';
            return $response;
        }
        if (!is_null($this->getIdFromName($username))) {
            $response['status-message'] = 'Este login já esta em uso';
            return $response;
        }

        $accountId = $this->insert('accounts', [
            'account_name' => $name,
            'account_username' => $username,
            'account_passwd' => password_hash($passwd, PASSWORD_DEFAULT),
            'account_level' => $level,
            'account_enabled' => 1,
        ]);

        if (!$accountId) {
            $response['status-message'] = 'Não foi possível criar o usuário.';
            return $response;
        }

        $response['status'] = 'success';
        $response['status-message'] = 'Usuário salvo com sucesso! Ele já pode fazer login.';
        $response['account_id'] = (int) $accountId;
        return $response;
    }

    /**
     * Changes the password of an account after checking the current one.
     * @param int $id
     * @param string $currentpasswd
     * @param string $passwd
     * @param string $cpasswd
     * @return array
     */
    public function editPassAccount(int $id, string $currentpasswd, string $passwd, string $cpasswd): array
    {
        $response['status'] = 'error';

        if ($id < 1 || $currentpasswd === '' || $passwd === '' || $cpasswd === '') {
            $response['status-message'] = 'Preencha todos os campos corretamente;';
            return $response;
        }
        if (!$this->isCPasswdValid($passwd, $cpasswd)) {
            $response['status-message'] = 'As senhas não coincidem!';
            return $response;
        }
        if (!$this->isCurrentPasswdValid($id, $currentpasswd)) {
            $response['status-message'] = 'A senha atual está incorreta!';
            return $response;
        }
        if (!$this->isPasswdValid($passwd)) {
            $response['status-message'] = 'Senha inválida, é necessário ter pelo menos 8 caracteres.';
            return $response;
        }

        $this->update('accounts', ['account_passwd' => password_hash($passwd, PASSWORD_DEFAULT)], ['account_id' => $id]);

        $response['status'] = 'success';
        $response['status-message'] = "Nova senha salva com sucesso!";
        return $response;
    }

    /**
     * First login step: e-mail + password.
     * @param string $username
     * @param string $passwd
     * @return array status "success" | "twofactors" | "error"
     */
    public function login(string $username, string $passwd): array
    {
        $response['status'] = 'error';
        $response['status-message'] = 'Dados de login incorretos, tente novamente.';

        $username = trim($username);
        if ($username === '' || $passwd === '') {
            $response['status-message'] = 'Preencha todos os campos corretamente';
            return $response;
        }
        if (!$this->isEmailValid($username)) {
            $response['status-message'] = 'E-mail inválido!';
            return $response;
        }

        $account = $this->getEnabledAccountBy('account_username', $username);
        if (!$account || empty($account['account_passwd']) || !password_verify($passwd, $account['account_passwd'])) {
            return $response;
        }

        $twoFactor = new TwoFactorApi();
        $enrolled = $twoFactor->isEnrolled($account);

        if (!$enrolled && !Config::TWO_FACTOR_REQUIRED) {
            $this->startSession($account);
            return ['status' => 'success', 'status-message' => 'Login realizado', 'account_id' => (int) $account['account_id']];
        }

        session_regenerate_id(true);
        $_SESSION['pending_2fa_account_id'] = (int) $account['account_id'];
        $_SESSION['two_factors'] = false;

        $response['status'] = 'twofactors';
        $response['status-message'] = 'Autenticação em dois fatores';
        $response['setup'] = !$enrolled;
        return $response;
    }

    /**
     * Account waiting for the second factor in this session, or null.
     * @return array|null
     */
    public function getPendingTwoFactorAccount(): ?array
    {
        $accountId = (int) ($_SESSION['pending_2fa_account_id'] ?? 0);
        if ($accountId < 1) {
            return null;
        }
        return $this->getEnabledAccountBy('account_id', $accountId) ?: null;
    }

    /**
     * Second login step for enrolled accounts: TOTP or recovery code.
     * @param string $code
     * @return array
     */
    public function verifyTwoFactor(string $code): array
    {
        $response = ['status' => 'error', 'status-message' => 'Código inválido'];

        $account = $this->getPendingTwoFactorAccount();
        if (!$account) {
            $response['status-message'] = 'Sessão expirada. Faça login novamente.';
            return $response;
        }

        $twoFactor = new TwoFactorApi();
        if (!$twoFactor->verify($account, $code)) {
            $filters = new Filters();
            $filters->salvarLogAuthSecurity('Código 2FA inválido', [
                'tipo' => 'login_2fa',
                'account_id' => $account['account_id'],
            ]);
            return $response;
        }

        $this->startSession($account);
        return ['status' => 'success', 'status-message' => 'Código válido', 'account_id' => (int) $account['account_id']];
    }

    /**
     * Second login step for accounts that still have to enroll: confirms the authenticator app
     * and opens the session. Returns the recovery codes (shown once).
     * @param string $code
     * @return array
     */
    public function confirmTwoFactorSetup(string $code): array
    {
        $account = $this->getPendingTwoFactorAccount();
        if (!$account) {
            return ['status' => 'error', 'status-message' => 'Sessão expirada. Faça login novamente.'];
        }

        $twoFactor = new TwoFactorApi();
        if ($twoFactor->isEnrolled($account)) {
            return ['status' => 'error', 'status-message' => 'A autenticação em dois fatores já está ativa para esta conta.'];
        }

        $response = $twoFactor->confirmSetup((int) $account['account_id'], $code);
        if ($response['status'] === 'success') {
            $this->startSession($account);
        }
        return $response;
    }

    /**
     * Opens the authenticated session (PHP session + JWT cookie).
     * @param array $account row from `accounts`
     * @return void
     */
    public function startSession(array $account): void
    {
        session_regenerate_id(true);
        unset($_SESSION['pending_2fa_account_id'], $_SESSION['totp_pending_secret']);

        $_SESSION["account_id"] = $account['account_id'];
        $_SESSION["account_name"] = $account['account_name'];
        $_SESSION["account_username"] = $account['account_username'];
        $_SESSION['account_level'] = $account['account_level'];
        $_SESSION['two_factors'] = true;

        $jwtApi = new JWTApi();
        $jwtApi->generateTokenLogin($account['account_id']);
    }

    /**
     * @param int $id
     * @param string $currentpasswd
     * @return bool
     */
    public function isCurrentPasswdValid(int $id, string $currentpasswd): bool
    {
        $account = $this->getEnabledAccountBy('account_id', $id);
        return $account && !empty($account['account_passwd']) && password_verify($currentpasswd, $account['account_passwd']);
    }

    public function isNameValid(string $name): bool
    {
        return mb_strlen(trim($name)) >= 1;
    }

    public function isEmailValid(string $email): bool
    {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    public function isLevelValid(string $level): bool
    {
        return in_array($level, User::LEVELS, true);
    }

    public function isPasswdValid(string $passwd): bool
    {
        return mb_strlen($passwd) >= 8;
    }

    public function isCPasswdValid(string $passwd, string $cpasswd): bool
    {
        return $passwd === $cpasswd;
    }

    /**
     * Ends the current session and revokes the JWT.
     * @return void
     */
    public function logout()
    {
        $token = $_SESSION['jwt_token'] ?? ($_COOKIE['session_token'] ?? null);
        if ($token) {
            $this->update('account_sessions_jwt', ['logout_time' => date('Y-m-d H:i:s')], ['token' => $token]);
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        setcookie('session_token', ' ', ['expires' => time() - (86400 * 30), 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'domain' => $_SERVER['HTTP_HOST'], 'samesite' => 'Lax']);

        session_destroy();
    }

    /**
     * Id of the enabled account with this e-mail, or null.
     * @param string $username
     * @return int|null
     */
    public function getIdFromName(string $username): ?int
    {
        $account = $this->getEnabledAccountBy('account_username', trim($username));
        return $account ? (int) $account['account_id'] : null;
    }

    /**
     * Whether a recovery link is still usable (returns 1/true when the page must be blocked).
     * @param mixed $account_id
     * @param mixed $key_access
     * @return int|bool
     */
    public function getRecoverStatus($account_id, $key_access)
    {
        return $this->getValidRecovery($account_id, $key_access) ? false : 1;
    }

    /**
     * Creates a recovery link and e-mails it. Always answers with the same message so the
     * endpoint cannot be used to find out which e-mails have an account.
     * @param string $email
     * @return array
     */
    public function requestRecoverPass($email)
    {
        $status['status'] = 'success';
        $status['status-message'] = "Se o e-mail estiver cadastrado, você receberá um link para redefinir a senha.";

        $account = $this->getEnabledAccountBy('account_username', trim((string) $email));
        if (!$account) {
            return $status;
        }

        $key_access = bin2hex(random_bytes(32));
        $inserted = $this->insert('recuperacao', [
            'account_id' => $account['account_id'],
            'key_access' => $key_access,
            'date_expire' => date('Y-m-d H:i:s', time() + self::RECOVERY_LINK_TTL_SECONDS),
            'type' => 'recuperacao',
            'inactive' => 0,
        ]);

        if (!$inserted || !$this->sendEmailRecover($key_access, $account)) {
            $status['status'] = 'error';
            $status['status-message'] = "Não foi possível enviar o e-mail agora. Tente novamente em alguns minutos.";
        }
        return $status;
    }

    /**
     * Sends the password recovery e-mail through SMTP (Config::SMTP_*).
     * @param string $key_access
     * @param array $account
     * @return bool
     */
    private function sendEmailRecover(string $key_access, array $account): bool
    {
        $link = rtrim(Config::APP_URL, '/') . '/recoverpass?' . http_build_query([
            'account_id' => $account['account_id'],
            'key_access' => $key_access,
        ]);

        $mail = new PHPMailer();
        $mail->isSMTP();
        $mail->Host = Config::SMTP_HOST;
        $mail->SMTPAuth = Config::SMTP_USER !== '';
        $mail->Username = Config::SMTP_USER;
        $mail->Password = Config::SMTP_PASS;
        $mail->SMTPSecure = Config::SMTP_SECURE;
        $mail->Port = Config::SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(Config::SMTP_FROM_EMAIL, Config::SMTP_FROM_NAME);
        $mail->addAddress($account['account_username'], $account['account_name']);
        $mail->isHTML(true);
        $mail->Subject = 'Redefinição de senha — ' . Config::APP_NAME;
        $mail->Body = View::fetchTemplate('Emails/RecoverPassword.html', [
            'app_name' => Config::APP_NAME,
            'name' => $account['account_name'],
            'email' => $account['account_username'],
            'link' => $link,
            'ttl_minutes' => (int) (self::RECOVERY_LINK_TTL_SECONDS / 60),
        ]);
        $mail->AltBody = "Olá {$account['account_name']},\n\nPara redefinir sua senha acesse: {$link}\n\nO link expira em " . (int) (self::RECOVERY_LINK_TTL_SECONDS / 60) . " minutos.";

        return $mail->send();
    }

    /**
     * Sets a new password using a recovery link.
     * @param mixed $account_id
     * @param mixed $key_access
     * @param mixed $newpassword
     * @param mixed $cpassword
     * @return array
     */
    public function recoverPass($account_id, $key_access, $newpassword, $cpassword)
    {
        $newpassword = (string) $newpassword;
        if ($newpassword === '' || $newpassword !== (string) $cpassword) {
            return ['status' => 'error', 'text-status' => "Por favor verifique se nova a senha foi digitada corretamente."];
        }
        if (!$this->isPasswdValid($newpassword)) {
            return ['status' => 'error', 'text-status' => "Sua senha deve possuir pelo menos 8 caracteres!"];
        }

        $recovery = $this->getValidRecovery($account_id, $key_access);
        if (!$recovery) {
            return ['status' => 'expired', 'status-notify' => 'error', 'text-status' => "O link expirou, por favor solicite um novo!"];
        }

        $this->update('accounts', ['account_passwd' => password_hash($newpassword, PASSWORD_DEFAULT)], ['account_id' => (int) $recovery['account_id']]);
        $this->update('recuperacao', ['date_used' => date('Y-m-d H:i:s'), 'inactive' => 1], ['id' => (int) $recovery['id']]);

        return ['status' => 'success', 'text-status' => "Senha salva com sucesso! Entre usando sua nova senha"];
    }

    /**
     * Unused, unexpired recovery row for this account/key, or null.
     * @param mixed $account_id
     * @param mixed $key_access
     * @return array|null
     */
    private function getValidRecovery($account_id, $key_access): ?array
    {
        if (!is_numeric($account_id) || !is_string($key_access) || !preg_match('/^[a-f0-9]{64}$/', $key_access)) {
            return null;
        }
        $result = $this->getRows('recuperacao', [
            'custom_where_query' => "WHERE account_id = :account_id AND key_access = :key_access AND type = 'recuperacao' AND inactive = 0 AND date_expire > NOW()",
            'params' => ['account_id' => (int) $account_id, 'key_access' => $key_access],
            'return_type' => 'single',
        ]);
        return $result['gotData'] ? $result['data'] : null;
    }

    /**
     * Enabled account by a unique column.
     * @param string $column account_id | account_username
     * @param mixed $value
     * @return array|false
     */
    private function getEnabledAccountBy(string $column, $value)
    {
        $result = $this->getRows('accounts', [
            'where' => [$column => $value, 'account_enabled' => 1],
            'limit' => 1,
        ]);
        return $result['gotData'] ? $result['data'][0] : false;
    }
}
