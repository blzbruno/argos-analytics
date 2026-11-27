<?php

namespace App\Controllers;

use App\Models\Tracking\EventsApi;

/**
 * Maintenance tools (admin only).
 */
class Tools extends \Core\Controller
{
    protected $admin_actions = ['*'];

    /**
     * Reprocesses old pageviews to extract full UTMs / click IDs that were already present in
     * properties.url but had no dedicated field yet (see EventsApi::reprocessarContextoAquisicao).
     * @return void
     */
    public function reprocessarAquisicaoAction()
    {
        set_time_limit(0);
        $eventsApi = new EventsApi();
        $data = $eventsApi->reprocessarContextoAquisicao();
        header('Content-Type: application/json');
        echo json_encode($data);
    }
}
