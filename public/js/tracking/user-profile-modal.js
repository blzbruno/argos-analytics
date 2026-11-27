/**
 * Modal de Perfil do Usuário Identificado (tela 6.7), reutilizada no dashboard geral do
 * projeto e no dashboard do funil. Todo texto vindo do servidor (nome/e-mail/properties)
 * é escapado manualmente antes de virar HTML — esses valores vêm originalmente do SDK
 * público (POST /e/), então nunca são confiáveis como HTML puro.
 */
function escaparHtml(valor) {
    if (valor === null || valor === undefined) { return ''; }
    return String(valor).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function formatarDataHora(valor) {
    if (!valor) { return '—'; }
    return new Date(valor.replace(' ', 'T')).toLocaleString('pt-BR', {
        day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
    });
}

/**
 * Lista "cada etapa do usuário" (eventos em ordem cronológica) — reaproveitada aqui (perfil
 * completo, 6.7, all-time) e em session-detail-modal.js (timeline recortada por período,
 * funciona pra ator anônimo também). Um único lugar pra manter o visual da timeline igual
 * nos dois casos.
 * @param {Array} timeline - [{event_name, properties, created}, ...]
 * @returns {string}
 */
/** Chaves que sempre carregam texto longo (mensagem de erro, stack trace, URLs, innerText de
 * rage click) — nunca viram badge nowrap, sempre ganham bloco de linha inteira própria. */
var CAMPOS_LINHA_UNICA = ['message', 'stack', 'source', 'url', 'texto'];
/** Qualquer outra chave cujo valor ultrapasse isso também vira bloco de linha inteira — cobre
 * properties futuras sem precisar listar cada uma manualmente. */
var LIMITE_BADGE = 40;

function montarHtmlTimeline(timeline) {
    if (!timeline || !timeline.length) {
        return '<p class="text-sm text-base-content/50 py-4">Nenhum evento registrado neste período.</p>';
    }

    var html = '<ul class="timeline timeline-vertical timeline-compact max-h-[26rem] overflow-y-auto overflow-x-hidden pr-2">';
    timeline.forEach(function (evento, i) {
        html += '<li>';
        if (i > 0) { html += '<hr/>'; }
        html += '<div class="timeline-middle"><span class="w-2.5 h-2.5 rounded-full bg-primary inline-block"></span></div>';
        html += '<div class="timeline-end timeline-box min-w-0">';
        html += '<div class="flex items-center gap-2"><span class="font-mono font-medium text-sm">' + escaparHtml(evento.event_name) + '</span><span class="text-xs text-base-content/50">' + formatarDataHora(evento.created) + '</span></div>';
        if (evento.properties) {
            var badges = [];
            var blocos = [];
            Object.keys(evento.properties).forEach(function (chave) {
                var valor = evento.properties[chave];
                // Muitas properties são específicas de plataforma de ads (gclid/fbclid/etc.)
                // e ficam null na maioria dos eventos — sem valor, a badge não informa nada,
                // só ocupa espaço e polui a timeline.
                if (valor === null || valor === undefined || valor === '') { return; }
                var ehLongo = CAMPOS_LINHA_UNICA.indexOf(chave) !== -1 || String(valor).length > LIMITE_BADGE;
                (ehLongo ? blocos : badges).push(chave);
            });

            if (badges.length) {
                html += '<div class="mt-1 flex flex-wrap gap-1">';
                badges.forEach(function (chave) {
                    html += '<span class="badge badge-ghost badge-sm">' + escaparHtml(chave) + ': ' + escaparHtml(evento.properties[chave]) + '</span>';
                });
                html += '</div>';
            }
            // Campos longos (mensagem de erro, stack trace, URLs) — cada um em bloco próprio,
            // linha inteira, empilhados (não lado a lado com badges) e com quebra de texto
            // real, mesmo motivo já documentado em anomalies-dashboard.js: não deixar o
            // conteúdo cortar/vazar pra fora do card.
            blocos.forEach(function (chave) {
                html += '<div class="mt-1 text-xs font-mono whitespace-pre-wrap break-words bg-base-200 rounded p-2">'
                    + '<span class="font-semibold">' + escaparHtml(chave) + ':</span> ' + escaparHtml(evento.properties[chave])
                    + '</div>';
            });
        }
        html += '</div>';
        if (i < timeline.length - 1) { html += '<hr/>'; }
        html += '</li>';
    });
    html += '</ul>';

    return html;
}

function montarHtmlPerfil(data) {
    var u = data.usuario;
    var iniciais = escaparHtml(u.email ? u.email.substring(0, 2).toUpperCase() : '●●');
    var nome = escaparHtml(u.nome || 'Sem nome informado');
    var email = escaparHtml(u.email);

    var html = '<div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4 mb-6">';
    html += '<div class="flex items-center gap-3">';
    html += '<div class="avatar placeholder"><div class="bg-neutral text-neutral-content rounded-full w-12 h-12 flex items-center justify-center"><span class="whitespace-nowrap">' + iniciais + '</span></div></div>';
    html += '<div><h3 class="text-lg font-bold">' + nome + '</h3><div class="text-sm text-base-content/60">' + email + '</div></div>';
    html += '</div>';
    if (data.clarity_url) {
        html += '<span class="inline-flex items-center gap-1">';
        html += '<a href="' + escaparHtml(data.clarity_url) + '" target="_blank" rel="noopener" class="btn btn-primary btn-sm gap-2"><i data-lucide="video" class="w-4 h-4"></i> Ver gravação de sessão</a>';
        html += '<i data-lucide="circle-help" class="js-tooltip-help w-3.5 h-3.5 text-base-content/40" data-tip="Abre no Clarity todo o histórico de sessões desta pessoa, sem recorte por sessão específica (diferente da modal de detalhes de sessão)."></i>';
        html += '</span>';
    } else {
        html += '<button class="btn btn-disabled btn-sm gap-2" disabled title="Configure o Clarity Project ID nas configurações do projeto"><i data-lucide="video-off" class="w-4 h-4"></i> Gravação indisponível</button>';
    }
    html += '</div>';

    html += '<div class="flex gap-4 mb-4 text-xs text-base-content/60">';
    html += '<span class="inline-flex items-center gap-1">Primeiro evento: <b class="text-base-content">' + formatarDataHora(u.first_seen_at) + '</b>'
        + '<i data-lucide="circle-help" class="js-tooltip-help w-3.5 h-3.5 text-base-content/40" data-tip="Data do primeiro identify() bem-sucedido deste e-mail — hoje sempre igual a &quot;Identificado em&quot;, já que os dois são gravados juntos e não são atualizados depois."></i></span>';
    html += '<span class="inline-flex items-center gap-1">Identificado em: <b class="text-base-content">' + formatarDataHora(u.identified_at) + '</b>'
        + '<i data-lucide="circle-help" class="js-tooltip-help w-3.5 h-3.5 text-base-content/40" data-tip="Mesmo instante de &quot;Primeiro evento&quot; — os dois campos são gravados juntos na primeira identificação."></i></span>';
    html += '</div>';

    html += '<h4 class="font-semibold text-sm mb-2 flex items-center gap-1.5">Linha do tempo'
        + '<i data-lucide="circle-help" class="js-tooltip-help w-3.5 h-3.5 text-base-content/40" data-tip="Todos os eventos desta pessoa desde sempre, sem filtro de período, em ordem cronológica."></i></h4>';
    html += montarHtmlTimeline(data.timeline);

    return html;
}

function abrirPerfilUsuario(projectId, trackingUserId) {
    var $modal = $('#modalPerfilUsuario');
    var $content = $('#perfil-modal-content');

    if (!$modal.length) {
        window.location.href = '/projetos/' + projectId + '/usuarios/' + trackingUserId;
        return;
    }

    $content.html('<div class="flex justify-center py-16"><span class="loading loading-spinner loading-lg"></span></div>');
    $modal[0].showModal();

    $.get('/api/projetos/' + projectId + '/usuarios/' + trackingUserId, function (resp) {
        if (resp.status !== 'success') {
            $content.html('<p class="text-error text-sm py-10 text-center">' + escaparHtml(resp['status-message'] || 'Erro ao carregar perfil') + '</p>');
            return;
        }
        $content.html(montarHtmlPerfil(resp));
        if (window.lucide) { lucide.createIcons(); }
    }, 'json').fail(function () {
        $content.html('<p class="text-error text-sm py-10 text-center">Erro ao carregar perfil</p>');
    });
}

window.abrirPerfilUsuario = abrirPerfilUsuario;
