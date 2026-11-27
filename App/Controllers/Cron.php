<?php

namespace App\Controllers;

use App\Config;
use App\Models\Tracking\EventsApi;
use App\Models\Tracking\FunnelsApi;

/**
 * Scheduled maintenance tasks.
 *
 * Public controller (no session), protected by Config::CRON_TOKEN, sent either in the
 * X-Cron-Token header or in the ?token= query string.
 */
class Cron extends \Core\Controller
{
    /**
     * Aborts with 403 unless the request carries the configured cron token.
     */
    private function requireCronToken(): void
    {
        $token = $_SERVER['HTTP_X_CRON_TOKEN'] ?? ($_GET['token'] ?? '');
        if (!is_string($token) || $token === '' || !hash_equals(Config::CRON_TOKEN, $token)) {
            throw new \Exception('Access Denied', 403);
        }
    }

    /**
     * Idempotently ensures the monthly partitions (current and next month) of the Postgres `events` table.
     * Suggested schedule: daily.
     */
    public function createTrackingPartitionAction()
    {
        $this->requireCronToken();
        $eventsApi = new EventsApi();
        $partitions = $eventsApi->ensureNextPartition();
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok', 'partitions' => $partitions]);
    }

    /**
     * One-off backfill of funnel_id for events recorded before that column existed: each event is
     * assigned to the oldest funnel of its project. Idempotent (WHERE funnel_id IS NULL).
     */
    public function backfillFunnelIdAction()
    {
        $this->requireCronToken();
        $funnelsApi = new FunnelsApi();
        $eventsApi = new EventsApi();

        $mapa = $funnelsApi->getFirstFunnelIdsByProject();
        foreach ($mapa as $linha) {
            $eventsApi->backfillDefaultFunnelId((int) $linha['project_id'], (int) $linha['funnel_id']);
        }

        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok', 'projetos_processados' => count($mapa)]);
    }
}
