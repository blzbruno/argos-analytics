<?php

namespace Core;
use App\Models\Account;
use App\Models\Filters;
use App\Models\Tracking\VisitorNetworkContext;

/**
 * Base controller: authentication gate, admin-only actions, basic WAF and rate limiting.
 */
abstract class Controller
{

    /**
     * Parameters from the matched route
     * @var array
     */
    protected $route_params = [];
    // Controllers reachable without a session. Cron protects itself with Config::CRON_TOKEN.
    protected $public_controllers = array("Login", "Cron", "Ingest", "Tag");
    //Ações restritas a admin (nome sem o sufixo Action). Use ['*'] para todas as ações do controller
    protected $admin_actions = [];

    /**
     * Class constructor
     *
     * @param array $route_params  Parameters from the route
     *
     * @return void
     */
    public function __construct($route_params)
    {
        $this->route_params = $route_params;
    }

    /**
     * Verifica se a ação está restrita a admin (case-insensitive, aceita '*')
     */
    protected function isAdminAction(string $name): bool
    {
        if (in_array('*', $this->admin_actions, true)) {
            return true;
        }
        return in_array(strtolower($name), array_map('strtolower', $this->admin_actions), true);
    }

    /**
     * Magic method called when a non-existent or inaccessible method is
     * called on an object of this class. Used to execute before and after
     * filter methods on action methods. Action methods need to be named
     * with an "Action" suffix, e.g. indexAction, showAction etc.
     *
     * @param string $name  Method name
     * @param array $args Arguments passed to the method
     *
     * @return void
     */
    public function __call($name, $args)
    {
        $method = $name . 'Action';
        if (method_exists($this, $method)) {
            ob_start();
            if ($this->before() !== false) {
                if ($this->isAdminAction($name) && ($_SESSION['account_level'] ?? '') !== 'admin') {
                    throw new \Exception('Access Denied', 403);
                }
                //Se o user esta logado e vai pra página de login ele é redirecionado para a home
                if($this->route_params['controller'] == "Login" && $this->route_params['action'] == "index" ){
                    header("location: /");
                }

                call_user_func_array([$this, $method], $args);
                $this->after();

            }else{

                //Lista de Controller Publicos E.g Login
                if (in_array($this->route_params['controller'], $this->public_controllers)) { 
                    call_user_func_array([$this, $method], $args);
                    $this->after();
                }else{
                    if(!isset($_SERVER['REDIRECT_URL']) || strpos($_SERVER['REDIRECT_URL'], "api") === false){//Se a requisição não vier de uma API ele redireciona para o login
                        header("location: /login");
                    }else{//Se a requisição vier de uma API ele retorna um erro 401.
                        throw new \Exception("Unauthorized", 401);
                    }
                    exit;
                }
            }
            ob_end_flush();
        } else {
            throw new \Exception("Method $method not found in controller " . get_class($this), 404);
        }
    }

    /**
     * Before filter - called before an action method. Returns true when the user is logged in
     * and passed the second factor.
     *
     * @return bool
     */
    protected function before()
    {
        //WAF básico: bloqueia padrões suspeitos de SQLi/XSS/path traversal/command injection.
        $filters = new Filters();
        if ($filters->detectarAtaques($_GET) || $filters->detectarAtaques($_POST)) {
            $filters->salvarLogAuthSecurity('Ataque detectado', [
                'tipo' => 'waf',
                'account_id' => $_SESSION['account_id'] ?? null,
                'motivo' => 'Padrão suspeito em requisição',
            ]);
            throw new \Exception('Acesso negado', 403);
        }

        if (empty($_SESSION['two_factors'])) {
            return false;
        }

        $account = new Account();
        $logged = $account->checkSession();
        if ($logged) {
            $this->route_params['account_name'] = $_SESSION['account_name'];
            $this->route_params['account_username'] = $_SESSION['account_username'];
            $this->route_params['account_id'] = $_SESSION['account_id'];
            $this->route_params['account_level'] = $_SESSION['account_level'];
        }
        return $logged;
    }

    /**
     * After filter - called after an action method.
     *
     * @return void
     */
    protected function after()
    {
    }

    /**
     * Verifica se o IP do cliente excedeu o limite de requisições para o endpoint atual,
     * numa janela de tempo deslizante. Sem dependência externa (arquivo em sys_get_temp_dir()).
     * @param int $limite Quantidade máxima de requisições permitidas na janela
     * @param int $tempo Janela de tempo em segundos
     * @return bool true se o limite foi excedido
     */
    protected function getIpLimite(int $limite, int $tempo): bool {
        // Obtém o IP do cliente — atrás do Cloudflare REMOTE_ADDR é o IP do edge (todos os
        // visitantes dividiriam o mesmo limite), então usa o IP real (CF-Connecting-IP).
        $ip = VisitorNetworkContext::resolveIpParaRateLimit($_SERVER);

        // Obtém o endpoint atual
        $endpoint = $_SERVER['REQUEST_URI'] ?? '';

        // Cria uma chave única para o IP + endpoint
        $chave = 'ip_' . md5($ip . '_' . $endpoint);

        // Define o caminho do arquivo temporário
        $arquivo = sys_get_temp_dir() . '/' . $chave . '.json';

        // Obtém o timestamp atual
        $agora = time();

        // Carrega ou cria o arquivo de controle
        if (file_exists($arquivo)) {
            $dados = json_decode(file_get_contents($arquivo), true);
        } else {
            $dados = [
                'requisicoes' => [],
                'primeira_requisicao' => $agora,
                'endpoint' => $endpoint,
                'ip' => $ip
            ];
        }

        // Remove requisições antigas
        $dados['requisicoes'] = array_values(array_filter(
            $dados['requisicoes'],
            function($timestamp) use ($agora, $tempo) {
                return ($agora - $timestamp) <= $tempo;
            }
        ));

        // Adiciona a nova requisição
        $dados['requisicoes'][] = $agora;

        // Salva os dados
        file_put_contents($arquivo, json_encode($dados));

        // Verifica se excedeu o limite
        $total_requisicoes = count($dados['requisicoes']);

        return $total_requisicoes > $limite;
    }

    /**
     * Traduz periodo=1|7|30|90|custom (+ data_inicio/data_fim) recebido via $_POST em
     * [inicio, fim, inicio_anterior, fim_anterior] — usado pelos dashboards de tracking
     * (App\Controllers\FunnelDashboard, App\Controllers\Projects, App\Controllers\Anomalies)
     * que compartilham o mesmo seletor de período. periodo=1 = "24h" (1 dia).
     * @return array
     */
    protected function resolvePeriodo(): array {
        $periodo = $_POST['periodo'] ?? '30';
        $agora = new \DateTime();
        $fim = (clone $agora)->format('Y-m-d H:i:s');

        if($periodo === 'custom' && !empty($_POST['data_inicio']) && !empty($_POST['data_fim'])){
            $inicioDt = new \DateTime($_POST['data_inicio']);
            $fimDt = new \DateTime($_POST['data_fim']);
            $dias = max(1, $inicioDt->diff($fimDt)->days);
        }else{
            $dias = in_array($periodo, ['1','7','30','90'], true) ? (int) $periodo : 30;
            $inicioDt = (clone $agora)->modify("-{$dias} days");
            $fimDt = $agora;
        }

        $inicioAnteriorDt = (clone $inicioDt)->modify("-{$dias} days");
        $fimAnteriorDt = (clone $inicioDt)->modify("-1 second");

        return [
            $inicioDt->format('Y-m-d H:i:s'),
            $fimDt->format('Y-m-d H:i:s'),
            $inicioAnteriorDt->format('Y-m-d H:i:s'),
            $fimAnteriorDt->format('Y-m-d H:i:s'),
        ];
    }

}
