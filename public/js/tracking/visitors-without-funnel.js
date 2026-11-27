$(function () {
    var $app = $('#app');
    var funnelId = $app.data('funnel-id');
    var projectId = $app.data('project-id');
    var state = { periodo: '30', amostraCache: [] };

    // escaparHtml vem de user-profile-modal.js e formatarDuracaoSessao vem de
    // session-detail-modal.js (ambos carregados antes deste arquivo) — necessário porque
    // url de entrada/origem derivam de dados que passaram pelo navegador do visitante.

    function renderKpis(kpis) {
        $('#kpi-count').text((kpis.count || 0).toLocaleString('pt-BR'));
        $('#kpi-pct').text(kpis.pct + '% do tráfego total');
        $('#kpi-total').text((kpis.total_visitantes || 0).toLocaleString('pt-BR'));
        $('#kpi-entraram').text((kpis.entraram_no_funil || 0).toLocaleString('pt-BR') + ' entraram no funil');
        $('#kpi-paginas').text(String(kpis.paginas_por_visita || 0).replace('.', ','));

        if (kpis.delta_pct === null || kpis.delta_pct === undefined) {
            $('#kpi-delta').text('—');
            $('#kpi-delta-desc').text('sem dados do período anterior');
        } else {
            var subindo = kpis.delta_pct >= 0;
            $('#kpi-delta').text((subindo ? '+' : '') + kpis.delta_pct + '%').toggleClass('text-error', subindo).toggleClass('text-success', !subindo);
            $('#kpi-delta-desc').text(subindo ? 'mais visitantes sem converter' : 'menos visitantes sem converter');
        }
    }

    function renderBarList(seletor, itens, chaveLabel, chavePct) {
        var $el = $(seletor).empty();
        if (!itens || !itens.length) {
            $el.append('<span class="text-sm text-base-content/50">Sem dados no período.</span>');
            return;
        }
        itens.forEach(function (item) {
            $el.append(
                '<div>' +
                    '<div class="flex justify-between text-xs mb-1"><span class="truncate mr-2">' + escaparHtml(item[chaveLabel]) + '</span><span class="font-mono flex-shrink-0">' + item[chavePct] + '%</span></div>' +
                    '<div class="h-1.5 bg-base-200 rounded overflow-hidden"><div class="h-full bg-primary" style="width:' + item[chavePct] + '%"></div></div>' +
                '</div>'
            );
        });
    }

    function renderDispositivos(itens) {
        var $el = $('#dispositivo-grid').empty();
        if (!itens || !itens.length) {
            $el.append('<span class="text-sm text-base-content/50 col-span-2">Sem dados no período.</span>');
            return;
        }
        itens.slice(0, 4).forEach(function (item) {
            $el.append(
                '<div class="bg-base-200 rounded-lg p-3 text-center">' +
                    '<div class="text-xs text-base-content/60 truncate">' + escaparHtml(item.label) + '</div>' +
                    '<div class="font-mono text-lg font-semibold mt-1">' + item.pct_composicao + '%</div>' +
                '</div>'
            );
        });
    }

    function renderCallout(seletor, callout) {
        var $el = $(seletor).empty();
        if (!callout) { return; }
        $el.append(
            '<div class="alert alert-warning alert-soft mt-3 text-xs py-2">' +
                '<span>' + escaparHtml(callout.texto) + '</span>' +
            '</div>'
        );
    }

    function popularFiltroOrigem(itens) {
        if ($('#amostra-origem option').length > 1) { return; }
        var $select = $('#amostra-origem');
        (itens || []).forEach(function (item) {
            $select.append('<option value="' + escaparHtml(item.label) + '">' + escaparHtml(item.label) + '</option>');
        });
    }

    // Clique em "Ver detalhes →" abre a modal compartilhada (session-detail-modal.js), que
    // funciona igual pra sessão anônima ou identificada — não guardamos objeto nenhum em
    // atributo HTML (evita escaping de aspas), só um índice pro cache em memória.
    function renderAmostraRow(s, idx) {
        var quemE = s.email ? s.email : (s.nome || ('anônimo · ' + s.anonymous_id.substring(0, 8)));
        var iniciais = s.email ? s.email.substring(0, 2).toUpperCase() : '●●';

        var badge = '';
        if (s.rage_clicks > 0) {
            badge = '<span class="badge badge-warning badge-sm">' + s.rage_clicks + ' rage click' + (s.rage_clicks > 1 ? 's' : '') + '</span>';
        } else {
            badge = '<span class="badge badge-ghost badge-sm">' + formatarDuracaoSessao(s.duracao_segundos) + '</span>';
        }

        return (
            '<div class="flex items-center gap-3 py-3 border-b border-base-200 last:border-0">' +
                '<div class="avatar placeholder"><div class="bg-neutral text-neutral-content rounded-full w-8 h-8 flex items-center justify-center"><span class="text-xs whitespace-nowrap">' + iniciais + '</span></div></div>' +
                '<div class="flex-1 min-w-0">' +
                    '<div class="flex items-center gap-2"><span class="font-mono text-sm">' + escaparHtml(quemE) + '</span>' + badge + '</div>' +
                    '<div class="text-xs text-base-content/50 mt-0.5">Entrou em ' + escaparHtml(s.entrada_url || '—') + ' · ' + escaparHtml(s.dispositivo) + ' · ' + escaparHtml(s.origem) + '</div>' +
                '</div>' +
                '<div class="hidden sm:flex gap-4 text-xs text-base-content/60 flex-shrink-0">' +
                    '<span><b class="text-base-content font-mono">' + s.paginas + '</b> páginas</span>' +
                    '<span><b class="text-base-content font-mono">' + s.rage_clicks + '</b> rage clicks</span>' +
                '</div>' +
                '<button type="button" class="btn-ver-detalhes-sessao link link-primary text-xs whitespace-nowrap" data-idx="' + idx + '">Ver detalhes →</button>' +
            '</div>'
        );
    }

    function renderAmostra(amostra) {
        var $el = $('#amostra-list').empty();
        state.amostraCache = amostra || [];
        if (!amostra || !amostra.length) {
            $el.append('<span class="text-sm text-base-content/50 py-4">Nenhuma sessão encontrada com esse filtro.</span>');
            return;
        }
        amostra.forEach(function (s, idx) { $el.append(renderAmostraRow(s, idx)); });
    }

    function fetchStats() {
        $.post('/api/funis/' + funnelId + '/sem-funil/stats', { periodo: state.periodo }, function (resp) {
            if (resp.status !== 'success') {
                toastr.error(resp['status-message'] || 'Erro ao carregar dados');
                return;
            }
            renderKpis(resp.kpis);
            renderBarList('#entradas-list', resp.entradas, 'url', 'pct');
            renderBarList('#origem-list', resp.origem.ranking, 'label', 'pct_composicao');
            renderCallout('#origem-callout', resp.origem.callout);
            renderDispositivos(resp.dispositivo.ranking);
            renderCallout('#dispositivo-callout', resp.dispositivo.callout);
            popularFiltroOrigem(resp.origem.ranking);
            renderAmostra(resp.amostra);
        }, 'json');
    }

    function fetchAmostra() {
        $.post('/api/funis/' + funnelId + '/sem-funil/amostra', {
            periodo: state.periodo,
            criterio: $('#amostra-criterio').val(),
            origem: $('#amostra-origem').val()
        }, function (resp) {
            if (resp.status === 'success') { renderAmostra(resp.amostra); }
        }, 'json');
    }

    $('.periodo-btn').on('click', function () {
        $('.periodo-btn').removeClass('btn-active');
        $(this).addClass('btn-active');
        state.periodo = String($(this).data('periodo'));
        fetchStats();
    });

    $('#amostra-criterio, #amostra-origem').on('change', fetchAmostra);

    $('#amostra-list').on('click', '.btn-ver-detalhes-sessao', function () {
        var s = state.amostraCache[$(this).data('idx')];
        if (!s) { return; }
        abrirDetalhesSessao($.extend({ project_id: projectId, periodo: state.periodo }, s));
    });

    fetchStats();
});
