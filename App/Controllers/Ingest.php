<?php

namespace App\Controllers;

use App\Models\Tracking\IngestApi;

/**
 * Endpoint de ingestão de eventos (POST /e/) — write-only, público, protegido por
 * write key (uid do projeto) e rate limit por IP. Controller fino: só trata a
 * requisição HTTP (CORS, rate limit, leitura do body) e delega tudo a
 * App\Models\Tracking\IngestApi. Nunca lança exceção para erros esperados (write key
 * inválida, payload malformado, rate limit) — sempre responde JSON controlado, pois
 * esta rota não tem "api/" no path e cairia no fallback HTML de Core\Error em caso
 * de exceção não tratada (mesma limitação pré-existente de App\Controllers\Webhook).
 *
 * PHP version 8.3
 */
class Ingest extends \Core\Controller
{
    public function receiveAction(){
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');

        if(($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS'){
            http_response_code(204);
            return;
        }

        header('Content-Type: application/json');

        if($this->getIpLimite(60, 10)){
            http_response_code(429);
            echo json_encode(['status' => 'error']);
            return;
        }

        $payload = json_decode(file_get_contents('php://input'), true);
        if(!is_array($payload)){
            http_response_code(400);
            echo json_encode(['status' => 'error']);
            return;
        }

        $ingestApi = new IngestApi();
        $response = $ingestApi->receive($payload, $_SERVER);

        http_response_code($response['http_code'] ?? 200);
        echo json_encode(['status' => $response['status']]);
    }
}
