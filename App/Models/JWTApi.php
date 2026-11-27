<?php

namespace App\Models;

use App\Config;
use \Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use DomainException;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * Issues and validates the session JWT (HS256, HttpOnly cookie "session_token") and keeps the
 * matching row in account_sessions_jwt so sessions can be revoked server-side.
 */
class JWTApi  extends \App\Models\CrudInit
{
    private $site;
    private $secretKey;

    public $defautl_time_login_session; // 1 hora. Variavel esta pública caso outra parte do sistema queira configurar o tempo de sessão.

    // Intervalo mínimo entre rotações do token de sessão. Sem esse throttle, generateTokenLogin()
    // rotacionava o cookie a cada navegação, e requisições concorrentes (ex: página + AJAX + widgets)
    // podiam usar o cookie antigo já invalidado pela rotação de outra, deslogando o usuário.
    private const TOKEN_ROTATION_THROTTLE_SECONDS = 300;

    public function __construct($timeSession = 3600)
    {
        parent::__construct();
        $this->secretKey = Config::JWT_SECRET_KEY;
        $this->site = parse_url(Config::APP_URL, PHP_URL_HOST) ?: 'localhost';
        $days = 7; // Número de Dias da duração do token
        $this->defautl_time_login_session = time() + $timeSession + ($days * 86400);
    }

    //gera token JWT de login com Expiração
    public function generateTokenLogin($account_id){

        //Se já existe um cookie de sessão recente para essa mesma conta, reaproveita em vez de rotacionar.
        //Evita a corrida entre requisições concorrentes que invalidava o cookie de quem ainda estava navegando.
        $currentToken = $_COOKIE['session_token'] ?? null;
        if($currentToken){
            $currentPayload = JWT::decode($currentToken, new Key($this->secretKey, 'HS256'));
            if(isset($currentPayload->iat, $currentPayload->sub)
                && intval($currentPayload->sub) === intval($account_id)
                && (time() - $currentPayload->iat) < self::TOKEN_ROTATION_THROTTLE_SECONDS){
                $_SESSION['jwt_token'] = $currentToken;
                return $currentToken;
            }
        }

        $tokenPayload = array(
            "iss" => $this->site,
            "aud" => $this->site,
            "sub" => $account_id,
            "iat" => time(),
            "exp" => $this->defautl_time_login_session,
            "ip" => $_SERVER['REMOTE_ADDR'],
        );
    
        $token = JWT::encode($tokenPayload, $this->secretKey, "HS256");

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        setcookie('session_token', $token, ['expires' => $this->defautl_time_login_session, 'path' => '/', 'httponly' => true, 'secure' => $isHttps, 'samesite' => 'Lax', 'domain' => $_SERVER['HTTP_HOST']]);
        //setcookie('session_token', $token, ['expires' => $this->defautl_time_login_session]);
		
        $_SESSION['jwt_token'] = $token;
        //verifica token de login atual
        if(isset($_SESSION['jwt_session_id']) && $_SESSION['jwt_session_id'] != ''){
            $tokenOld = $this->getRows('account_sessions_jwt', [
                'custom_where_query' => "WHERE account_id = :account_id AND account_session_id = :session_id AND logout_time IS NULL AND expiration_time > NOW()",
                'params' => ['account_id' => (int) $account_id, 'session_id' => (int) $_SESSION['jwt_session_id']],
                'return_type' => "single"
            ]);
            if($tokenOld['gotData']){
                $this->update('account_sessions_jwt', ['token'=>$token, 'expiration_time'=>date('Y-m-d H:i:s', $this->defautl_time_login_session)], ['account_session_id'=>$_SESSION['jwt_session_id']]);
            }else{
                $_SESSION['jwt_session_id'] = $this->insert('account_sessions_jwt', ['account_id'=>$account_id, 'token'=>$token, 'login_time'=>date('Y-m-d H:i:s'), 'expiration_time'=>date('Y-m-d H:i:s', $this->defautl_time_login_session)]);
            }
        }else
            $_SESSION['jwt_session_id'] = $this->insert('account_sessions_jwt', ['account_id'=>$account_id, 'token'=>$token, 'login_time'=>date('Y-m-d H:i:s'), 'expiration_time'=>date('Y-m-d H:i:s', $this->defautl_time_login_session)]);
        
        return $token;
    }

    public function validateTokenLogin(string $token){
        // Recebe o token enviado pelo cliente
        $response = [];
        try {
            $tokenPayload = JWT::decode($token, new Key($this->secretKey, 'HS256'));
            // Access is granted. Add code of the operation here
            
            if($tokenPayload->exp < time()){
                $response['validate'] = false;
                $response['message'] = 'Token expirado';
            }else if(isset($_SESSION['jwt_token']) && $_SESSION['jwt_token'] === $token){
                $userApi = new User();
                if(!$userApi->getUserById($_SESSION['account_id'])){
                    $response['validate'] = false;
                    $response['message'] = 'Conta desativada.';
                }else{
                    $response['validate'] = true;
                    $response['message'] = 'Token válido';
                }
                
            }else if(($sessionRow = $this->getRows('account_sessions_jwt INNER JOIN accounts ON accounts.account_id = account_sessions_jwt.account_id AND accounts.account_enabled = 1', [
                'custom_where_query' => "WHERE account_sessions_jwt.token = :token AND account_sessions_jwt.logout_time IS NULL",
                'params' => ['token' => $token],
                'return_type' => 'single',
                'select' => 'account_sessions_jwt.account_id, accounts.account_name, accounts.account_username, accounts.account_level'
            ]))['gotData']){
                //Recria a sessão PHP com as variaveis.
                $row = $sessionRow['data'];
                if(!isset($tokenPayload->sub) || $tokenPayload->sub != $row['account_id']){
                    $response['validate'] = false;
                    $response['message'] = 'Token inválido';
                    $this->update('account_sessions_jwt', ['logout_time'=>date('Y-m-d H:i:s')], ['token'=>$token]);
                }else{
                    $response['validate'] = true;
                    $response['message'] = 'Token válido';
                    $_SESSION["account_id"] = $row['account_id'];
                    $_SESSION["account_name"] = $row['account_name'];
                    $_SESSION["account_username"] = $row['account_username'];
                    $_SESSION['account_level'] =  $row['account_level'];
                    $_SESSION['two_factors'] = true;
                }
            }else{
                $response['validate'] = false;
                $response['message'] = 'Token inválido';
            }

        } catch (InvalidArgumentException $e) {
            $response['validate'] = false;
            $response['message'] = 'Token inválido';
            // provided key/key-array is empty or malformed.
        } catch (DomainException $e) {
            // provided algorithm is unsupported OR
            // provided key is invalid OR
            // unknown error thrown in openSSL or libsodium OR
            // libsodium is required but not available.
            //http_response_code(401);
            $response['validate'] = false;
            $response['message'] = 'Token inválido';
        } catch (SignatureInvalidException $e) {
            // provided JWT signature verification failed.
            //http_response_code(401);
            $response['validate'] = false;
            $response['message'] = 'Token inválido';
        } catch (BeforeValidException $e) {
            //http_response_code(401);
            $response['validate'] = false;
            $response['message'] = 'Token inválido';

            // provided JWT is trying to be used before "nbf" claim OR
            // provided JWT is trying to be used before "iat" claim.
        } catch (ExpiredException $e) {
            // provided JWT is trying to be used after "exp" claim.
            //http_response_code(401);
            $response['validate'] = false;
            $response['message'] = 'Token inválido';

        } catch (UnexpectedValueException $e) {
            //http_response_code(401);
            $response['validate'] = false;
            $response['message'] = 'Token inválido';

            // provided JWT is malformed OR
            // provided JWT is missing an algorithm / using an unsupported algorithm OR
            // provided JWT algorithm does not match provided key OR
            // provided key ID in key/key-array is empty or invalid.
        }
        return $response;
    }
}
