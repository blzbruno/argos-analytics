<?php

namespace App\Models\Tracking;

/**
 * Monta o JS servido em GET /tag/:uid.js — a implementação real do SDK que o snippet
 * instalado no <head> do cliente carrega de forma assíncrona (RF27). Lê a fila (`.q`)
 * já acumulada pelo stub do snippet, substitui `window.argos` pela implementação real,
 * injeta o Microsoft Clarity de forma transparente (RF17/RF18) e dispara o pageview
 * automático (RF30). O endpoint de ingestão é resolvido no próprio browser a partir de
 * `document.currentScript.src`, então funciona em qualquer domínio que sirva esta aplicação.
 *
 * Sincronização com o Clarity (RF18) — cada carregamento de página gera um
 * customSessionId (sessionStorage) e chama window.clarity('identify', customId,
 * customSessionId, undefined, friendlyName). SEMPRE tagueia com o anonId primeiro
 * (garante 100% de cobertura por dispositivo, mesmo antes de qualquer identify) e, se a
 * pessoa já se identificou nesta visita OU numa anterior (e-mail/nome persistidos em
 * localStorage, não só na página exata onde argos('identify', ...) foi chamado), tagueia
 * TAMBÉM com o e-mail — é uma tag adicional na mesma sessão do Clarity, não substituição.
 * Sem essa persistência, só a página exata do identify ficaria marcada com o e-mail, e o
 * link "Ver gravação" (que filtra por e-mail) perderia a maior parte do histórico de
 * sessões da pessoa. O customSessionId também vai como properties.clarity_session_id em
 * todo evento gravado, pra permitir montar depois um link do Clarity filtrado por pessoa E
 * sessão específica (App\Models\Tracking\ClarityLinkBuilder).
 *
 * Origem e canal de aquisição — toda pageview manda os UTMs completos (utm_source/medium/
 * campaign/term/content) e os click IDs de plataformas de ads (gclid/gbraid/wbraid/dclid/
 * fbclid/msclkid/ttclid/twclid/li_fat_id/epik/sccid), todos lidos de window.location.search,
 * além de referrer (document.referrer), device/so/navegador (heurística simples por
 * user-agent) e o user_agent cru nas properties. É enviado em toda pageview (mais simples
 * e robusto que gatear client-side com uma flag em localStorage), mas só o PRIMEIRO
 * pageview de cada ator é usado pra atribuição — ver EventsApi::getFirstPageviewContexts()
 * e FunnelStatsApi::getAcquisitionBreakdown() (que usa so+navegador pra montar o rótulo de
 * "Dispositivo" exibido no dashboard, com fallback pro device grosso — desktop/mobile/
 * tablet — em eventos gravados antes dessa granularidade existir, e delega a classificação
 * de canal pago/orgânico pra App\Models\Tracking\ChannelClassifier).
 *
 * Detecção de anomalias — captura automática, sem
 * exigir nenhuma configuração do cliente: `rage_click` (3+ cliques no mesmo elemento/raio de
 * ~20px em <1,5s) e `js_error` (window.onerror + unhandledrejection, limitado a 5 por sessão
 * via sessionStorage). Reusa o mesmo device/so/navegador já calculado pro pageview. Nunca
 * captura conteúdo de formulário (RNF-A04) — só innerText de elementos clicáveis.
 *
 * Tracking entre subdomínios — quando o projeto tem `cookie_root_domain` configurado
 * (ex: "example.com"), o argos_anon_id passa a ser espelhado também num cookie com
 * Domain=.<cookie_root_domain>, compartilhado automaticamente pelo navegador entre apex e
 * qualquer subdomínio (ex: example.com e app.example.com), permitindo que o
 * mesmo visitante seja reconhecido nos dois sem repassar nada via querystring. localStorage
 * continua sendo gravado sempre, como fallback e para projetos sem esse campo preenchido —
 * nesse caso o comportamento é idêntico ao anterior (escopo isolado por origem).
 *
 * PHP version 8.3
 */
class SnippetApi
{
    /**
     * @param string $uid
     * @return string - conteúdo JS a ser servido (Content-Type: application/javascript)
     */
    public function build(string $uid): string
    {
        $projectsApi = new ProjectsApi();
        $project = $projectsApi->findActiveByUid($uid);
        if ($project === null) {
            return "// invalid tag\n";
        }

        $uidJs = json_encode($uid);
        $cookieDomainJs = json_encode((string) ($project['cookie_root_domain'] ?? ''));
        $clarityBlock = '';
        if (!empty($project['clarity_project_id'])) {
            $clarityIdJs = json_encode($project['clarity_project_id']);
            $clarityBlock = "
    (function(c,l,a,r,i,t,y){
        c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
        t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;
        y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
    })(window, document, 'clarity', 'script', {$clarityIdJs});
";
        }

        return <<<JS
(function(){
    var uid = {$uidJs};
    var scriptEl = document.currentScript || (function(){
        var scripts = document.getElementsByTagName('script');
        return scripts[scripts.length - 1];
    })();
    var endpoint = scriptEl.src.replace(/\\/tag\\/.*$/, '') + '/e/';

    // O stub síncrono instalado no <head> do cliente (SnippetApi::buildInstallSnippet())
    // já grava argos_anon_id (localStorage e, se configurado, cookie de domínio raiz) antes
    // mesmo de pedir este arquivo — o bloco abaixo é só um fallback idempotente pra sites
    // ainda com um snippet antigo em cache (sem essa etapa síncrona) ou com
    // localStorage/cookie bloqueado no momento do stub.
    //
    // cookieDomain (RF - tracking entre subdomínios): quando o projeto tem um domínio raiz
    // configurado (ex: "example.com"), o anon_id passa a ser espelhado também num
    // cookie com Domain=.<cookieDomain> — o navegador entrega esse cookie pra qualquer
    // subdomínio do mesmo domínio raiz, o que o localStorage (isolado por origem exata)
    // nunca conseguiria. Sem cookieDomain configurado, o comportamento é idêntico ao de
    // sempre: só localStorage, escopo isolado por domínio.
    var anonKey = 'argos_anon_id';
    var cookieDomain = {$cookieDomainJs};

    function getCookie(name){
        var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : null;
    }

    function setCookie(name, value){
        var attrs = 'path=/; max-age=31536000; samesite=lax';
        if(cookieDomain){ attrs += '; domain=.' + cookieDomain; }
        if(window.location.protocol === 'https:'){ attrs += '; secure'; }
        document.cookie = name + '=' + encodeURIComponent(value) + '; ' + attrs;
    }

    var anonId = null;
    try {
        if(cookieDomain){ anonId = getCookie(anonKey); }
        if(!anonId){ anonId = localStorage.getItem(anonKey); }
    } catch(e){}
    if(!anonId){
        anonId = 'a' + Date.now().toString(36) + Math.random().toString(36).slice(2);
    }
    try {
        localStorage.setItem(anonKey, anonId);
        if(cookieDomain){ setCookie(anonKey, anonId); }
    } catch(e){}

    // E-mail/nome da pessoa neste navegador, se ela já se identificou algum dia — persiste
    // entre visitas (localStorage), não só na carga de página exata do identify() — ver
    // docblock da classe.
    var identifiedKey = 'argos_identified';
    var identidadePersistida = null;
    try {
        var identidadeRaw = localStorage.getItem(identifiedKey);
        identidadePersistida = identidadeRaw ? JSON.parse(identidadeRaw) : null;
    } catch(e){}

    function salvarIdentidade(email, nome){
        identidadePersistida = { email: email, nome: nome || null };
        try { localStorage.setItem(identifiedKey, JSON.stringify(identidadePersistida)); } catch(e){}
    }

    // Um customSessionId por aba/sessão do navegador (sessionStorage, não persiste entre
    // sessões como o anonId) — permite depois filtrar recordings do Clarity por sessão
    // específica, além de por pessoa.
    var sessionKey = 'argos_clarity_session_id';
    var claritySessionId = null;
    try { claritySessionId = sessionStorage.getItem(sessionKey); } catch(e){}
    if(!claritySessionId){
        claritySessionId = 's' + Date.now().toString(36) + Math.random().toString(36).slice(2);
        try { sessionStorage.setItem(sessionKey, claritySessionId); } catch(e){}
    }

    // Enquanto um identify() está em voo, qualquer send() seguinte espera a resposta dele
    // (o servidor só responde depois de gravar o vínculo anonymous_id -> tracking_user_id)
    // antes de disparar o próprio fetch. Sem isso, um track()/pageview() disparado logo após
    // um identify() pode chegar no servidor antes do vínculo existir e fica permanentemente
    // órfão (sem tracking_user_id), já que o backfill só roda no momento em que o identify
    // original é processado.
    var identifyEmVoo = null;

    function send(eventName, properties, funnelId){
        properties = properties || {};
        properties.clarity_session_id = claritySessionId;

        var payload = { project_id: uid, event_name: eventName, anonymous_id: anonId, properties: properties };
        if(funnelId){ payload.funnel_id = funnelId; }

        var disparar = function(){
            try {
                return fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                    keepalive: true
                }).catch(function(){});
            } catch(e){ return Promise.resolve(); }
        };

        if(identifyEmVoo && eventName !== 'identify'){
            return identifyEmVoo.then(disparar);
        }

        var resultado = disparar();
        if(eventName === 'identify'){ identifyEmVoo = resultado; }
        return resultado;
    }

    function clarityIdentify(customId, friendlyName){
        if(window.clarity && customId){ window.clarity('identify', customId, claritySessionId, undefined, friendlyName); }
    }

    function coletarContextoAquisicao(){
        var params = {};
        try {
            new URLSearchParams(window.location.search).forEach(function(v, k){ params[k] = v; });
        } catch(e){}

        var ua = navigator.userAgent || '';

        var device = 'desktop';
        if(/tablet|ipad/i.test(ua)){ device = 'tablet'; }
        else if(/mobile|android|iphone/i.test(ua)){ device = 'mobile'; }

        // Heurística simples de SO/navegador via user-agent (sem lib externa) — ordem
        // importa: Edge/Opera/Chrome-iOS/Firefox-iOS têm "Chrome"/"Safari" no próprio UA,
        // então precisam ser checados antes desses.
        var so = 'Desconhecido';
        if(/windows/i.test(ua)){ so = 'Windows'; }
        else if(/android/i.test(ua)){ so = 'Android'; }
        else if(/iphone/i.test(ua)){ so = 'iPhone'; }
        else if(/ipad/i.test(ua)){ so = 'iPad'; }
        else if(/mac os/i.test(ua)){ so = 'Mac'; }
        else if(/linux/i.test(ua)){ so = 'Linux'; }

        var navegador = 'Desconhecido';
        if(/edg\//i.test(ua)){ navegador = 'Edge'; }
        else if(/opr\/|opera/i.test(ua)){ navegador = 'Opera'; }
        else if(/crios/i.test(ua)){ navegador = 'Chrome'; }
        else if(/fxios|firefox/i.test(ua)){ navegador = 'Firefox'; }
        else if(/chrome/i.test(ua)){ navegador = 'Chrome'; }
        else if(/safari/i.test(ua)){ navegador = 'Safari'; }

        return {
            utm_source: params.utm_source || null,
            utm_medium: params.utm_medium || null,
            utm_campaign: params.utm_campaign || null,
            utm_term: params.utm_term || null,
            utm_content: params.utm_content || null,
            // Click IDs de plataformas de ads — cada um só existe quando o clique veio de
            // um anúncio real daquela plataforma (o próprio Ads Manager anexa o parâmetro
            // na URL de destino). Capturados sempre, mesmo sem uso imediato no dashboard,
            // pra auditoria futura e pra não depender de mudança client-side quando uma
            // nova plataforma precisar entrar (ver App\Models\Tracking\ChannelClassifier).
            gclid: params.gclid || null,
            gbraid: params.gbraid || null,
            wbraid: params.wbraid || null,
            dclid: params.dclid || null,
            fbclid: params.fbclid || null,
            msclkid: params.msclkid || null,
            ttclid: params.ttclid || null,
            twclid: params.twclid || null,
            li_fat_id: params.li_fat_id || null,
            epik: params.epik || null,
            sccid: params.sccid || null,
            referrer: document.referrer || null,
            device: device,
            so: so,
            navegador: navegador,
            user_agent: ua
        };
    }

    // Calculado uma vez por carregamento de página — device/so/navegador são reusados nos
    // eventos de anomalia (rage_click/js_error) abaixo, sem duplicar a heurística de UA.
    var contextoAquisicao = coletarContextoAquisicao();

    // Rage click (detecção de anomalias, RF-A01 a RF-A04): 3+ cliques no mesmo elemento/raio
    // de ~20px em menos de 1,5s. Só considera alvos clicáveis (data-track/button/a) — nunca
    // input/textarea, e só captura innerText (nunca value) por design, RNF-A04.
    var cliqueBuffer = [];
    document.addEventListener('click', function(e){
        var agora = Date.now();
        var alvo = e.target.closest('[data-track], button, a');
        if(!alvo) return;

        cliqueBuffer.push({ time: agora, x: e.clientX, y: e.clientY });
        cliqueBuffer = cliqueBuffer.filter(function(c){ return agora - c.time < 1500; });

        var mesmoPonto = cliqueBuffer.filter(function(c){
            return Math.abs(c.x - e.clientX) < 20 && Math.abs(c.y - e.clientY) < 20;
        });

        if(mesmoPonto.length >= 3){
            send('rage_click', {
                element: alvo.tagName,
                id: alvo.id || null,
                classe: alvo.className || null,
                texto: (alvo.innerText || '').slice(0, 40),
                url: window.location.href,
                device: contextoAquisicao.device,
                so: contextoAquisicao.so,
                navegador: contextoAquisicao.navegador
            });
            cliqueBuffer = [];
        }
    });

    // Erros de JS (detecção de anomalias, RF-A05 a RF-A07) — limite de 5 por sessão de
    // navegador (sessionStorage, mesmo escopo do claritySessionId), evita flood em loop de erro.
    var jsErrorCount = 0;
    try { jsErrorCount = parseInt(sessionStorage.getItem('argos_js_error_count') || '0', 10) || 0; } catch(e){}

    function podeEnviarJsError(){
        if(jsErrorCount >= 5){ return false; }
        jsErrorCount++;
        try { sessionStorage.setItem('argos_js_error_count', String(jsErrorCount)); } catch(e){}
        return true;
    }

    window.addEventListener('error', function(e){
        // "Script error." é o placeholder padrão do browser pra erros cross-origin sem
        // atributo crossorigin (scripts de terceiros: extensões, ads, etc.) — sem
        // mensagem/linha real, só polui o ranking. Ver seção 11 do PRD de anomalias.
        if(e.message === 'Script error.'){ return; }
        if(!podeEnviarJsError()){ return; }
        send('js_error', {
            message: e.message,
            source: e.filename || null,
            line: e.lineno || null,
            col: e.colno || null,
            stack: (e.error && e.error.stack) ? String(e.error.stack).slice(0, 500) : null,
            url: window.location.href,
            device: contextoAquisicao.device,
            so: contextoAquisicao.so,
            navegador: contextoAquisicao.navegador
        });
    });

    window.addEventListener('unhandledrejection', function(e){
        if(!podeEnviarJsError()){ return; }
        var motivo = e.reason;
        send('js_error', {
            message: (motivo && motivo.message) ? motivo.message : String(motivo),
            type: 'unhandled_promise',
            url: window.location.href,
            device: contextoAquisicao.device,
            so: contextoAquisicao.so,
            navegador: contextoAquisicao.navegador
        });
    });

{$clarityBlock}
    // window.clarity precisa existir (mesmo que só como stub de fila do próprio Microsoft,
    // definido no bloco acima) ANTES de esvaziar nossa fila — senão um argos('identify', ...)
    // chamado antes deste script carregar (o uso normal do padrão de fila) nunca chegaria
    // no Clarity, porque window.clarity ainda seria undefined nesse momento.
    var queue = (window.argos && window.argos.q) ? window.argos.q : [];

    window.argos = function(){
        var args = Array.prototype.slice.call(arguments);
        var cmd = args[0];
        if(cmd === 'track'){
            // 4º argumento opcional: id do funil (exibido na tela de edição do funil, ao
            // lado do ID do projeto). Só é necessário quando dois funis do mesmo projeto
            // usam o mesmo nome de evento em fases diferentes — sem ele, o servidor atribui
            // o evento ao funil mais antigo do projeto (App\Models\Tracking\FunnelsApi::getFirstByProject()).
            send(args[1], args[2], args[3]);
        } else if(cmd === 'identify'){
            send('identify', args[1]);
            if(args[1] && args[1].email){ salvarIdentidade(args[1].email, args[1].nome); }
        }
    };

    for(var i = 0; i < queue.length; i++){ window.argos.apply(null, queue[i]); }

    // Tagueia sempre com o anonId (cobertura garantida por dispositivo) e, se já
    // conhecermos o e-mail desta pessoa (desta carga ou de uma visita anterior), tagueia
    // também com ele — ver docblock da classe.
    clarityIdentify(anonId);
    if(identidadePersistida && identidadePersistida.email){
        clarityIdentify(identidadePersistida.email, identidadePersistida.nome);
    }

    contextoAquisicao.url = window.location.href;
    send('pageview', contextoAquisicao);
})();
JS;
    }

    /**
     * Monta o texto do <script> que o cliente instala no <head> do site dele (RF27).
     *
     * Além do stub de fila de sempre (`window.argos`), gera/persiste o argos_anon_id de
     * forma SÍNCRONA aqui, antes até de pedir a tag assíncrona (`build()`, servida em
     * GET /tag/:uid.js). Isso evita uma corrida real: se a página dispara um
     * argos('track', ...) e navega para outra em seguida (ex: redirect de checkout logo
     * após um evento de lead), o navegador pode cancelar o download da tag assíncrona
     * antes dela terminar de carregar — e é só dentro dela que o anon_id era gerado antes
     * desta mudança. Sem o id já gravado, a página seguinte gera um novo, e o funil do
     * cliente "recomeça" ali, perdendo a ligação com os eventos anteriores.
     *
     * Propositalmente NÃO lida com o cookie de domínio raiz (tracking entre subdomínios,
     * ver docblock da classe) — isso fica só no `build()`, que já roda em toda pageview
     * normal e cobre o caso. Manter esse stub mínimo (só localStorage) é o que importa aqui,
     * já que é o único trecho literalmente copiado e colado no site do cliente.
     *
     * @param string $uid
     * @param string $baseUrl - ex: "https://argos.exemplo.com" (sem barra final)
     * @return string - HTML do <script> a ser exibido/copiado pelo cliente
     */
    public function buildInstallSnippet(string $uid, string $baseUrl): string
    {
        $uidJs = json_encode($uid, JSON_UNESCAPED_SLASHES);
        $baseUrlJs = json_encode($baseUrl, JSON_UNESCAPED_SLASHES);

        return <<<HTML
<script type="text/javascript">
    (function(w,d,s,q,i,b){
        w[q]=w[q]||function(){(w[q].q=w[q].q||[]).push(arguments)};
        try {
            if(!localStorage.getItem('argos_anon_id')){
                localStorage.setItem('argos_anon_id', 'a'+Date.now().toString(36)+Math.random().toString(36).slice(2));
            }
        } catch(e){}
        var t=d.createElement(s);t.async=1;t.src=b+"/tag/"+i+".js";
        var y=d.getElementsByTagName(s)[0];y.parentNode.insertBefore(t,y);
    })(window, document, "script", "argos", {$uidJs}, {$baseUrlJs});
</script>
HTML;
    }
}
