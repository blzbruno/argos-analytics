<?php

/**
 * Front controller: every route of the application is registered in this file.
 */

require dirname(__DIR__) . '/bootstrap.php';

// Session cookie lifetime (30 days). The authenticated session itself is a short-lived JWT
// (App\Models\JWTApi) that is rotated while the user is active.
const time_session = 3600 * 24 * 30;
ini_set('session.gc_maxlifetime', time_session);
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => time_session,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
]);
session_start();

/**
 * Error and Exception handling
 */
error_reporting(E_ALL);
set_error_handler('Core\Error::errorHandler');
set_exception_handler('Core\Error::exceptionHandler');


/**
 * Routing
 */
$router = new Core\Router();

// Add the routes

//Login
$router->add('login', ['controller' => 'Login', 'action' => 'index']);
$router->add('api/login/code', ['controller' => 'Login', 'action' => 'verifyCode']);
$router->add('login/2fa/setup', ['controller' => 'Login', 'action' => 'twoFactorSetup']);
$router->add('api/login/2fa/confirm', ['controller' => 'Login', 'action' => 'confirmTwoFactorSetup']);
$router->add('auth', ['controller' => 'Login', 'action' => 'auth']);

//Recuperação de Senhas
$router->add('recoverpass', ['controller' => 'Login', 'action' => 'recoverPass']);
$router->add('updatepass', ['controller' => 'Login', 'action' => 'updatePass']);
$router->add('requestpass', ['controller' => 'Login', 'action' => 'requestRecoverPass']);

// Home or Dashboard — mesma action de /projetos/{pid}/funis/{id} (FunnelDashboard::index):
// sem pid/id na URL, ela resolve o último funil cadastrado e mostra o seletor de funil no topo.
$router->add('',['controller' => 'FunnelDashboard', 'action' => 'index']);
$router->add('dashboard',['controller' => 'FunnelDashboard', 'action' => 'index']);
$router->add('home',['controller' => 'FunnelDashboard', 'action' => 'index']);
$router->add('index',['controller' => 'FunnelDashboard', 'action' => 'index']);

//Admin — usuários do painel
$router->add('admin/users',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'index']);
$router->add('admin/user/{id:\d+}',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'edit']);
$router->add('admin/users/new', ['controller' => 'Users', 'namespace' => 'Admin', 'action' => 'new']);
$router->add('api/users/add', ['controller' => 'AccountActions', 'action' => 'addUser']);
$router->add('api/users/disable',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'disable']);
$router->add('api/users/list',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'list']);
$router->add('api/users/simplelist',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'simpleList']);
$router->add('api/users/{id:\d+}/update',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'update']);
$router->add('api/users/{id:\d+}/reset-2fa',  ['controller' => 'Users', 'namespace' => 'Admin',  'action' => 'resetTwoFactor']);

//Perfil do usuário logado
$router->add('me', ['controller' => 'Me', 'action' => 'index']);
$router->add('api/me/update', ['controller' => 'Me', 'action' => 'update']);
$router->add('api/users/edit/pass', ['controller' => 'AccountActions', 'action' => 'editPassAccount']);

//Tracking / Analytics — Projetos e Funis (admin)
$router->add('projetos', ['controller' => 'Projects', 'action' => 'index']);
$router->add('projetos/{pid:\d+}/funis/{id:\d+}/editar', ['controller' => 'Projects', 'action' => 'edit']);
$router->add('projetos/{pid:\d+}/funis/{id:\d+}', ['controller' => 'FunnelDashboard', 'action' => 'index']);
$router->add('projetos/{pid:\d+}/usuarios/{tid:\d+}', ['controller' => 'TrackingUsers', 'action' => 'profile']);
$router->add('api/projetos/{pid:\d+}/usuarios/{tid:\d+}', ['controller' => 'TrackingUsers', 'action' => 'profileData']);
$router->add('projetos/{pid:\d+}', ['controller' => 'Projects', 'action' => 'overview']);

$router->add('api/projetos/add', ['controller' => 'Projects', 'action' => 'add']);
$router->add('api/projetos/{id:\d+}/update', ['controller' => 'Projects', 'action' => 'update']);
$router->add('api/projetos/{id:\d+}/regenerate-key', ['controller' => 'Projects', 'action' => 'regenerateUid']);
$router->add('api/projetos/{pid:\d+}/stats', ['controller' => 'Projects', 'action' => 'stats']);
$router->add('api/projetos/{pid:\d+}/buscar-usuario', ['controller' => 'Projects', 'action' => 'searchUser']);
$router->add('api/projetos/{pid:\d+}/atores/timeline', ['controller' => 'Projects', 'action' => 'timeline']);
$router->add('api/projetos/{pid:\d+}/funis/add', ['controller' => 'Funnels', 'action' => 'add']);
$router->add('api/projetos/{id:\d+}', ['controller' => 'Projects', 'action' => 'getById']);

$router->add('api/funis/{id:\d+}/update', ['controller' => 'Funnels', 'action' => 'update']);
$router->add('api/funis/{id:\d+}/clonar', ['controller' => 'Funnels', 'action' => 'clone']);
$router->add('api/funis/{id:\d+}/stats', ['controller' => 'FunnelDashboard', 'action' => 'stats']);
$router->add('api/funis/{id:\d+}/leads', ['controller' => 'FunnelDashboard', 'action' => 'leads']);
// Select2 de funil da Home (dashboard "/" com seletor) — busca todos os funis do sistema com
// o nome do projeto pai, e devolve os metadados completos de um funil ao trocar de seleção.
$router->add('api/funis/buscar', ['controller' => 'Funnels', 'action' => 'buscar']);
$router->add('api/funis/{id:\d+}/meta', ['controller' => 'Funnels', 'action' => 'meta']);

//Saúde & Anomalias (rage clicks, erros de JS)
$router->add('projetos/{pid:\d+}/saude/erro', ['controller' => 'Anomalies', 'action' => 'errorDetail']);
$router->add('projetos/{pid:\d+}/saude', ['controller' => 'Anomalies', 'action' => 'index']);
$router->add('api/projetos/{pid:\d+}/saude/stats', ['controller' => 'Anomalies', 'action' => 'stats']);
$router->add('api/projetos/{pid:\d+}/saude/erro/timeseries', ['controller' => 'Anomalies', 'action' => 'errorTimeseries']);

//Catálogo de eventos e Construtor de insights
$router->add('projetos/{pid:\d+}/eventos', ['controller' => 'EventCatalog', 'action' => 'index']);
$router->add('api/projetos/{pid:\d+}/eventos/catalogo', ['controller' => 'EventCatalog', 'action' => 'catalog']);
$router->add('projetos/{pid:\d+}/insights', ['controller' => 'Insights', 'action' => 'index']);
$router->add('api/projetos/{pid:\d+}/insights/eventos', ['controller' => 'Insights', 'action' => 'events']);
$router->add('api/projetos/{pid:\d+}/insights/dimensoes', ['controller' => 'Insights', 'action' => 'dimensions']);
$router->add('api/projetos/{pid:\d+}/insights/preview', ['controller' => 'Insights', 'action' => 'preview']);
$router->add('api/projetos/{pid:\d+}/insights/list', ['controller' => 'Insights', 'action' => 'list']);
$router->add('api/projetos/{pid:\d+}/insights/salvar', ['controller' => 'Insights', 'action' => 'save']);
$router->add('api/insights/{id:\d+}/excluir', ['controller' => 'Insights', 'action' => 'delete']);

//Visitantes sem Funil
$router->add('projetos/{pid:\d+}/funis/{id:\d+}/sem-funil', ['controller' => 'VisitorsWithoutFunnel', 'action' => 'index']);
$router->add('api/funis/{id:\d+}/sem-funil/stats', ['controller' => 'VisitorsWithoutFunnel', 'action' => 'stats']);
$router->add('api/funis/{id:\d+}/sem-funil/amostra', ['controller' => 'VisitorsWithoutFunnel', 'action' => 'amostra']);

//SDK público de tracking (sem "api/" no path — contrato fixo do snippet, ver docs/sdk.md)
$router->add('e', ['controller' => 'Ingest', 'action' => 'receive']);
$router->add('e/', ['controller' => 'Ingest', 'action' => 'receive']);
$router->add('tag/{uid:[a-zA-Z0-9_\-]+}\.js', ['controller' => 'Tag', 'action' => 'serve']);

//Logout
$router->add('logout', ['controller' => 'Me', 'action' => 'logout']);
$router->add('sair', ['controller' => 'Me', 'action' => 'logout']);

//Ferramentas (admin)
$router->add('tools/reprocessarAquisicao', ['controller' => 'Tools', 'action' => 'reprocessarAquisicao']);

//Crons (protegidas por Config::CRON_TOKEN — header X-Cron-Token ou ?token=)
$router->add('cronTrackingPartitions', ['controller' => 'Cron', 'action' => 'createTrackingPartition']);
$router->add('cronBackfillFunnelId', ['controller' => 'Cron', 'action' => 'backfillFunnelId']);

$router->dispatch($_SERVER['QUERY_STRING'] ?? '');
