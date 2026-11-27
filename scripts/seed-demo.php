<?php
/**
 * Fills the database with a fictitious project ("Acme Store") and ~30 days of synthetic
 * events, so the dashboards have something to show (local evaluation, screenshots, demos).
 *
 * Usage:
 *   php scripts/seed-demo.php            # ~2,500 visitors over the last 30 days
 *   php scripts/seed-demo.php 5000       # custom number of visitors
 *
 * Never run it against a production database: it only adds data, but the data is fake.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';

use App\Models\CrudInit;
use App\Models\CrudInitPg;
use App\Models\Tracking\EventsApi;
use App\Models\Tracking\FunnelsApi;
use App\Models\Tracking\IdentityLinksApi;
use App\Models\Tracking\ProjectsApi;
use App\Models\Tracking\TrackingUsersApi;

const DEMO_PROJECT = 'Acme Store (demo)';
const DEMO_HOST = 'https://shop.acme.example';

$visitors = max(100, (int) ($argv[1] ?? 2500));
mt_srand(42);

$mysql = new CrudInit();
$existing = $mysql->getRows('projects', ['where' => ['nome' => DEMO_PROJECT], 'limit' => 1]);
if ($existing['gotData']) {
    fwrite(STDERR, "A project named \"" . DEMO_PROJECT . "\" already exists (id {$existing['data'][0]['id']}). Delete it before seeding again." . PHP_EOL);
    exit(1);
}

/* ---------------------------------------------------------------- project and funnel */

$projects = new ProjectsApi();
$created = $projects->create(['nome' => DEMO_PROJECT, 'dominio' => 'shop.acme.example']);
$projectId = $created['projeto_id'];
$funnelId = $created['funil_id'];

$phases = [
    ['nome' => 'Visitou a landing', 'event_name' => 'view_landing'],
    ['nome' => 'Viu os planos', 'event_name' => 'view_pricing'],
    ['nome' => 'Escolheu um plano', 'event_name' => 'select_plan'],
    ['nome' => 'Iniciou o checkout', 'event_name' => 'checkout_started'],
    ['nome' => 'Comprou', 'event_name' => 'purchase'],
];
(new FunnelsApi())->save(['nome' => 'Funil de vendas', 'fases' => $phases], $funnelId);

/* ---------------------------------------------------------------- distributions */

/**
 * Picks a key from [key => weight].
 */
function weighted(array $weights): string
{
    $total = array_sum($weights);
    $roll = mt_rand(1, (int) $total);
    foreach ($weights as $key => $weight) {
        $roll -= $weight;
        if ($roll <= 0) {
            return (string) $key;
        }
    }
    return (string) array_key_first($weights);
}

function chance(float $probability): bool
{
    return mt_rand() / mt_getrandmax() < $probability;
}

function randomId(int $length = 16): string
{
    $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
    $id = '';
    for ($i = 0; $i < $length; $i++) {
        $id .= $chars[mt_rand(0, strlen($chars) - 1)];
    }
    return $id;
}

$channels = [
    'google_ads' => 30, 'meta_ads' => 22, 'organic' => 18, 'instagram' => 10, 'newsletter' => 8, 'direct' => 12,
];
// Conversion multiplier per channel (applied to every step after the landing).
$channelQuality = [
    'google_ads' => 1.05, 'meta_ads' => 0.8, 'organic' => 1.1, 'instagram' => 0.75, 'newsletter' => 1.35, 'direct' => 1.2,
];
$devices = [
    'iOS|Safari|mobile' => 30, 'Android|Chrome|mobile' => 28, 'Windows|Chrome|desktop' => 22,
    'macOS|Safari|desktop' => 10, 'macOS|Chrome|desktop' => 7, 'Windows|Edge|desktop' => 3,
];
$baseStepRates = [0.58, 0.45, 0.68, 0.52]; // landing->pricing->plan->checkout->purchase
$plans = ['mensal' => 55, 'anual' => 35, 'vitalicio' => 10];
$prices = ['mensal' => 49.0, 'anual' => 397.0, 'vitalicio' => 997.0];
$firstNames = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elisa', 'Felipe', 'Gabriela', 'Hugo', 'Isabela', 'João', 'Larissa', 'Marcos', 'Natália', 'Otávio', 'Paula', 'Rafael', 'Sofia', 'Tiago', 'Vitória', 'William'];
$lastNames = ['Almeida', 'Barbosa', 'Cardoso', 'Duarte', 'Esteves', 'Ferraz', 'Gomes', 'Haddad', 'Lima', 'Moraes', 'Nunes', 'Oliveira', 'Pereira', 'Queiroz', 'Rocha', 'Santos', 'Teixeira', 'Vieira'];

/**
 * Acquisition context sent with the first pageview (same keys as the JS SDK).
 */
function acquisition(string $channel, string $device): array
{
    [$so, $navegador, $type] = explode('|', $device);
    $ctx = [
        'utm_source' => null, 'utm_medium' => null, 'utm_campaign' => null, 'utm_term' => null, 'utm_content' => null,
        'gclid' => null, 'fbclid' => null, 'referrer' => null,
        'device' => $type, 'so' => $so, 'navegador' => $navegador,
        'user_agent' => "Mozilla/5.0 ({$so}) {$navegador}",
    ];
    switch ($channel) {
        case 'google_ads':
            $ctx['utm_source'] = 'google';
            $ctx['utm_medium'] = 'cpc';
            $ctx['utm_campaign'] = mt_rand(0, 1) ? 'brand' : 'black-friday';
            $ctx['gclid'] = 'EAIaIQob' . randomId(24);
            break;
        case 'meta_ads':
            $ctx['utm_source'] = 'facebook';
            $ctx['utm_medium'] = 'paid';
            $ctx['utm_campaign'] = 'remarketing';
            $ctx['fbclid'] = 'IwAR' . randomId(24);
            break;
        case 'organic':
            $ctx['referrer'] = 'https://www.google.com/';
            break;
        case 'instagram':
            $ctx['referrer'] = 'https://l.instagram.com/';
            break;
        case 'newsletter':
            $ctx['utm_source'] = 'newsletter';
            $ctx['utm_medium'] = 'email';
            $ctx['utm_campaign'] = 'novidades-novembro';
            break;
    }
    return $ctx;
}

/* ---------------------------------------------------------------- simulation */

$events = [];
$identified = [];
$now = time();
$windowSeconds = 30 * 86400;

$addEvent = function (string $anon, string $name, int $ts, array $props = []) use (&$events, $projectId, $funnelId) {
    $events[] = [
        'anon' => $anon,
        'event_name' => $name,
        'properties' => $props,
        'created' => date('Y-m-d H:i:s', $ts),
        'funnel_id' => $funnelId,
        'project_id' => $projectId,
    ];
};

for ($v = 0; $v < $visitors; $v++) {
    $anon = 'a' . randomId(15);
    $channel = weighted($channels);
    $device = weighted($devices);
    $ctx = acquisition($channel, $device);

    // More traffic in recent days (gentle growth) and during the day.
    $daysAgo = (int) floor(30 * pow(mt_rand() / mt_getrandmax(), 1.25));
    $ts = $now - $daysAgo * 86400 - mt_rand(0, 86399);
    $ts = min($ts, $now - 120);

    // ~28% only read the blog and never enter the funnel.
    $blogOnly = chance(0.28);
    $page = $blogOnly ? '/blog/' . ['como-escolher-um-plano', 'guia-de-precos', 'novidades'][mt_rand(0, 2)] : '/';
    $addEvent($anon, 'pageview', $ts, $ctx + ['url' => DEMO_HOST . $page]);

    if ($blogOnly) {
        if (chance(0.35)) {
            $addEvent($anon, 'pageview', $ts + mt_rand(20, 240), ['url' => DEMO_HOST . '/blog/', 'device' => $ctx['device'], 'so' => $ctx['so'], 'navegador' => $ctx['navegador']]);
        }
        continue;
    }

    $addEvent($anon, 'view_landing', $ts + 1, ['url' => DEMO_HOST . '/']);
    if (chance(0.4)) {
        $addEvent($anon, 'int_click_cta', $ts + mt_rand(5, 60), ['botao' => ['hero', 'rodape', 'menu'][mt_rand(0, 2)]]);
    }
    if (chance(0.18)) {
        $addEvent($anon, 'int_play_video', $ts + mt_rand(10, 90), ['video' => 'demo-produto']);
    }

    $quality = $channelQuality[$channel] * ($ctx['device'] === 'mobile' ? 0.92 : 1.08);
    $stepEvents = ['view_pricing', 'select_plan', 'checkout_started', 'purchase'];
    $cursor = $ts + 1;
    $plan = weighted($plans);
    $person = null;

    foreach ($stepEvents as $i => $eventName) {
        if (!chance(min(0.95, $baseStepRates[$i] * $quality))) {
            break;
        }
        $gap = [
            'view_pricing' => mt_rand(8, 180),
            'select_plan' => mt_rand(20, 900),
            'checkout_started' => mt_rand(15, 400),
            'purchase' => mt_rand(60, 1800),
        ][$eventName];
        if ($eventName === 'select_plan' && chance(0.2)) {
            $gap += mt_rand(3600, 3 * 86400); // came back another day
        }
        $cursor = min($cursor + $gap, $now - 60);

        if ($eventName === 'view_pricing') {
            $addEvent($anon, 'pageview', $cursor - 1, ['url' => DEMO_HOST . '/planos', 'device' => $ctx['device'], 'so' => $ctx['so'], 'navegador' => $ctx['navegador']]);
            if (chance(0.25)) {
                $addEvent($anon, 'int_faq_open', $cursor + mt_rand(5, 40), ['pergunta' => ['reembolso', 'formas-de-pagamento', 'suporte'][mt_rand(0, 2)]]);
            }
        }
        if ($eventName === 'checkout_started') {
            $first = $firstNames[mt_rand(0, count($firstNames) - 1)];
            $last = $lastNames[mt_rand(0, count($lastNames) - 1)];
            $person = [
                'nome' => "$first $last",
                'email' => strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $first)) . '.' . strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $last)) . $v . '@example.com',
                'ts' => $cursor - 2,
            ];
            $addEvent($anon, 'identify', $cursor - 2, ['email' => $person['email'], 'nome' => $person['nome']]);
            $addEvent($anon, 'pageview', $cursor - 1, ['url' => DEMO_HOST . '/checkout', 'device' => $ctx['device'], 'so' => $ctx['so'], 'navegador' => $ctx['navegador']]);

            // Checkout friction: rage clicks and a Safari-only JS error.
            if (chance(0.3)) {
                $addEvent($anon, 'rage_click', $cursor + mt_rand(10, 60), [
                    'element' => 'BUTTON', 'id' => 'finalizar-compra', 'classe' => 'btn btn-primary', 'texto' => 'Finalizar compra',
                    'url' => DEMO_HOST . '/checkout', 'device' => $ctx['device'], 'so' => $ctx['so'], 'navegador' => $ctx['navegador'],
                ]);
            }
            if ($ctx['navegador'] === 'Safari' && chance(0.6)) {
                $addEvent($anon, 'js_error', $cursor + mt_rand(1, 30), [
                    'message' => "TypeError: undefined is not an object (evaluating 'cart.coupon.code')",
                    'source' => DEMO_HOST . '/assets/checkout.js', 'line' => 214, 'col' => 31,
                    'stack' => "applyCoupon@" . DEMO_HOST . "/assets/checkout.js:214:31\nonSubmit@" . DEMO_HOST . "/assets/checkout.js:188:5",
                    'url' => DEMO_HOST . '/checkout', 'device' => $ctx['device'], 'so' => $ctx['so'], 'navegador' => $ctx['navegador'],
                ]);
            }
        }

        $props = ['url' => DEMO_HOST . (in_array($eventName, ['view_pricing', 'select_plan'], true) ? '/planos' : '/checkout')];
        if (in_array($eventName, ['select_plan', 'checkout_started', 'purchase'], true)) {
            $props['plano'] = $plan;
            $props['valor'] = $prices[$plan];
        }
        if ($eventName === 'purchase') {
            $props['forma_pagamento'] = weighted(['pix' => 55, 'cartao' => 40, 'boleto' => 5]);
        }
        $addEvent($anon, $eventName, $cursor, $props);
    }

    if (chance(0.05)) {
        $addEvent($anon, 'js_error', $ts + mt_rand(2, 30), [
            'message' => 'ReferenceError: gtag is not defined',
            'source' => DEMO_HOST . '/', 'line' => 12, 'col' => 3,
            'url' => DEMO_HOST . '/', 'device' => $ctx['device'], 'so' => $ctx['so'], 'navegador' => $ctx['navegador'],
        ]);
    }

    if ($person !== null) {
        $identified[$anon] = $person;
    }
}

/* ---------------------------------------------------------------- identities (MySQL) */

$trackingUsers = new TrackingUsersApi();
$identityLinks = new IdentityLinksApi();
$userIdByAnon = [];
foreach ($identified as $anon => $person) {
    $trackingUserId = (int) $trackingUsers->findOrCreate($projectId, $person['email'], $person['nome']);
    $identityLinks->link($projectId, $anon, $trackingUserId);
    $when = date('Y-m-d H:i:s', $person['ts']);
    $mysql->update('tracking_users', ['identified_at' => $when, 'first_seen_at' => $when], ['id' => $trackingUserId]);
    $mysql->update('identity_links', ['identified_at' => $when], ['project_id' => $projectId, 'anonymous_id' => $anon]);
    $userIdByAnon[$anon] = $trackingUserId;
}

/* ---------------------------------------------------------------- events (PostgreSQL) */

(new EventsApi())->ensureNextPartition();

$pg = new CrudInitPg();
usort($events, fn ($a, $b) => strcmp($a['created'], $b['created']));
foreach (array_chunk($events, 400) as $chunk) {
    $rows = [];
    $params = [];
    foreach ($chunk as $i => $event) {
        $rows[] = "(:p{$i}, :u{$i}, :a{$i}, :e{$i}, CAST(:j{$i} AS jsonb), :c{$i}, :f{$i})";
        $params[":p{$i}"] = $event['project_id'];
        $params[":u{$i}"] = $userIdByAnon[$event['anon']] ?? null;
        $params[":a{$i}"] = $event['anon'];
        $params[":e{$i}"] = $event['event_name'];
        $params[":j{$i}"] = json_encode(array_filter($event['properties'], fn ($value) => $value !== null));
        $params[":c{$i}"] = $event['created'];
        $params[":f{$i}"] = $event['funnel_id'];
    }
    $pg->execute(
        "INSERT INTO events (project_id, tracking_user_id, anonymous_id, event_name, properties, created, funnel_id) VALUES " . implode(', ', $rows),
        $params
    );
}

/* ---------------------------------------------------------------- saved insights */

$mysql->insert('insights', [
    'project_id' => $projectId, 'nome' => 'Compras por forma de pagamento', 'evento_principal' => 'purchase',
    'quebra_por' => 'forma_pagamento', 'agregacao' => 'total_eventos', 'tipo_grafico' => 'barra',
]);
$mysql->insert('insights', [
    'project_id' => $projectId, 'nome' => 'Checkout x compra por plano', 'evento_principal' => 'checkout_started',
    'evento_comparacao' => 'purchase', 'agregacao' => 'usuarios_unicos', 'tipo_grafico' => 'linha',
]);

fwrite(STDOUT, sprintf(
    "Demo project \"%s\" created (project %d, funnel %d): %d visitors, %d identified, %d events.\n",
    DEMO_PROJECT, $projectId, $funnelId, $visitors, count($identified), count($events)
));
