<?php

namespace App\Controllers;

use App\Models\Tracking\SnippetApi;

/**
 * Distribuição do snippet de tracking (GET /tag/:uid.js) — público. Controller fino:
 * só define os headers HTTP e delega a montagem do JS a App\Models\Tracking\SnippetApi.
 *
 * PHP version 8.3
 */
class Tag extends \Core\Controller
{
    public function serveAction(){
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: public, max-age=300');

        $snippetApi = new SnippetApi();
        echo $snippetApi->build((string) $this->route_params['uid']);
    }
}
