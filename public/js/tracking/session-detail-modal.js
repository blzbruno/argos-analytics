/**
 * Modal de Detalhes da Sessão — gatilho único ("Ver detalhes →") reaproveitado tanto em
 * Leads do funil (FunnelDashboard) quanto em Amostra de sessões (VisitorsWithoutFunnel),
 * pra funcionar igual com visitante anônimo ou identificado. O resumo (entrada/origem/
 * dispositivo/duração/páginas/rage clicks) já vem pronto na linha clicada, sem round-trip —
 * só a linha do tempo ("cada etapa do usuário") é buscada sob demanda em
 * POST /api/projetos/{pid}/atores/timeline (App\Models\Tracking\ActorTimelineApi), recortada
 * pelo mesmo período da tela, igual funciona pra ator anônimo (por anonymous_id) ou
 * identificado (por tracking_user_id). Depende de escaparHtml()/formatarDataHora()/
 * montarHtmlTimeline() (user-profile-modal.js, carregado antes) — o botão "Ver perfil
 * completo" delega pra abrirPerfilUsuario() do mesmo arquivo, pra abrir o histórico all-time
 * por trás desta modal.
 */
function formatarDuracaoSessao(segundos) {
    segundos = parseInt(segundos, 10) || 0;
    var min = Math.floor(segundos / 60);
    var seg = segundos % 60;
    return min > 0 ? (min + 'min ' + seg + 's') : (seg + 's');
}

function buscarTimelineDoAtor(s) {
    var $timeline = $('#mds-timeline');
    $timeline.html('<div class="flex justify-center py-8"><span class="loading loading-spinner loading-md"></span></div>');

    $.post('/api/projetos/' + s.project_id + '/atores/timeline', {
        periodo: s.periodo || '30',
        tracking_user_id: s.tracking_user_id || '',
        anonymous_id: s.anonymous_id || ''
    }, function (resp) {
        if (resp.status !== 'success') {
            $timeline.html('<p class="text-error text-sm py-4">' + escaparHtml(resp['status-message'] || 'Erro ao carregar linha do tempo') + '</p>');
            return;
        }
        $timeline.html(montarHtmlTimeline(resp.timeline));
    }, 'json').fail(function () {
        $timeline.html('<p class="text-error text-sm py-4">Erro ao carregar linha do tempo</p>');
    });
}

/**
 * @param {Object} s - dados da sessão/lead já carregados no front. Campos aceitos:
 *   email, nome, anonymous_id, tracking_user_id, project_id, periodo (7|30|90),
 *   entrada_url, origem, dispositivo, duracao_segundos, paginas, rage_clicks, sessao_url,
 *   fase_atual (opcional — só existe em Leads do funil), parado_em, parado_ha_dias.
 */
function abrirDetalhesSessao(s) {
    var $modal = $('#modalDetalhesSessao');
    if (!$modal.length) { return; }

    var quemE = s.email || s.nome || ('anônimo · ' + (s.anonymous_id || '').substring(0, 8));
    var iniciais = s.email ? s.email.substring(0, 2).toUpperCase() : '●●';

    $('#mds-nome').text(quemE);
    $('#mds-iniciais').text(iniciais);
    $('#mds-subtitulo').text(s.tracking_user_id ? 'Visitante identificado' : 'Visitante anônimo');

    if (s.fase_atual) {
        $('#mds-funil-bloco').removeClass('hidden');
        $('#mds-fase-atual').text('Fase atual: ' + s.fase_atual);
        $('#mds-parado-badge').html(s.parado_em
            ? '<span class="badge badge-error badge-outline badge-sm">parado há ' + s.parado_ha_dias + ' dias</span>'
            : '<span class="badge badge-ghost badge-sm">' + s.parado_ha_dias + ' dias sem atividade</span>');
    } else {
        $('#mds-funil-bloco').addClass('hidden');
    }

    $('#mds-entrada').text(s.entrada_url || '—');
    $('#mds-origem').text(s.origem || '—');
    $('#mds-dispositivo').text(s.dispositivo || '—');
    $('#mds-duracao').text(formatarDuracaoSessao(s.duracao_segundos));
    $('#mds-paginas').text(s.paginas !== undefined && s.paginas !== null ? s.paginas : '—');
    $('#mds-rage').text(s.rage_clicks !== undefined && s.rage_clicks !== null ? s.rage_clicks : 0);

    // Os botões vivem dentro de um <span> wrapper junto com o ícone de tooltip (ver
    // _session_detail_modal.html) — esconder/mostrar o wrapper esconde os dois juntos, senão
    // o ícone de ajuda ficaria visível sem nenhum botão ao lado quando oculto.
    var $btnPerfil = $('#mds-btn-perfil');
    var $perfilWrap = $('#mds-perfil-wrap');
    if (s.tracking_user_id && s.project_id) {
        $perfilWrap.show();
        $btnPerfil.off('click').on('click', function (e) {
            e.preventDefault();
            $modal[0].close();
            abrirPerfilUsuario(s.project_id, s.tracking_user_id);
        });
    } else {
        $perfilWrap.hide();
    }

    var $btnGravacao = $('#mds-btn-gravacao');
    var $gravacaoWrap = $('#mds-gravacao-wrap');
    if (s.sessao_url) {
        $btnGravacao.attr('href', s.sessao_url);
        $gravacaoWrap.show();
    } else {
        $gravacaoWrap.hide();
    }

    $modal[0].showModal();
    if (window.lucide) { lucide.createIcons(); }
    buscarTimelineDoAtor(s);
}

window.abrirDetalhesSessao = abrirDetalhesSessao;
window.formatarDuracaoSessao = formatarDuracaoSessao;
