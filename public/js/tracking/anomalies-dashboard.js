$(function () {
    var $app = $('#app');
    var projectId = $app.data('project-id');
    var state = { periodo: '7', funilId: '', rageClicks: [], jsErrors: [] };

    var funilInicial = $app.data('funil-inicial');
    if (funilInicial) {
        state.funilId = String(funilInicial);
        $('#filtro-funil').val(state.funilId);
    }

    function renderKpis(kpis) {
        $('#kpi-rage-clicks').text((kpis.rage_clicks_total || 0).toLocaleString('pt-BR'));
        $('#kpi-erros-unicos').text(kpis.js_errors_unicos || 0);
        $('#kpi-erros-ocorrencias').text((kpis.js_errors_ocorrencias || 0).toLocaleString('pt-BR') + ' ocorrências no total');
        $('#kpi-taxa-erro').text((kpis.taxa_erro_pct || 0) + '%');
    }

    function severidadeIcone(sev) {
        return { crit: '✕', warn: '◉', info: 'i' }[sev] || 'i';
    }
    function severidadeClasse(sev) {
        return {
            crit: 'bg-error/10 text-error',
            warn: 'bg-warning/10 text-warning',
            info: 'bg-info/10 text-info',
        }[sev] || 'bg-info/10 text-info';
    }
    function severidadeBadge(sev) {
        return {
            crit: 'badge-error',
            warn: 'badge-warning',
            info: 'badge-info',
        }[sev] || 'badge-info';
    }
    function severidadeLabel(sev) {
        return { crit: 'Crítico', warn: 'Aviso', info: 'Info' }[sev] || sev;
    }
    function tipoLabel(tipo) {
        return tipo === 'rage_click' ? 'Rage click' : 'Erro JS';
    }

    function renderFeed(feed) {
        var $lista = $('#feed-list').empty();
        if (!feed || !feed.length) {
            $lista.append('<div class="text-sm text-base-content/50 py-4">Nenhum alerta relevante no período — tudo tranquilo.</div>');
            return;
        }

        feed.forEach(function (item) {
            if (item.tipo === 'js_error') {
                var url = '/projetos/' + projectId + '/saude/erro?message=' + encodeURIComponent(item.referencia.message)
                    + '&source=' + encodeURIComponent(item.referencia.source || '')
                    + '&line=' + encodeURIComponent(item.referencia.line || '');

                // Erro JS empilhado (um bloco abaixo do outro, não lado a lado) — mensagem e
                // código-fonte costumam ser longos, então título/descrição/meta ganham a
                // largura inteira do card em vez de disputar espaço com o ícone e a ação.
                $lista.append(
                    '<div class="card bg-base-100 shadow">' +
                        '<div class="card-body py-4">' +
                            '<div class="flex items-center gap-2 flex-wrap mb-1">' +
                                '<div class="w-6 h-6 rounded-lg flex items-center justify-center flex-shrink-0 text-xs ' + severidadeClasse(item.severidade) + '">' + severidadeIcone(item.severidade) + '</div>' +
                                '<span class="badge badge-sm ' + severidadeBadge(item.severidade) + '">' + tipoLabel(item.tipo) + '</span>' +
                            '</div>' +
                            '<div class="font-medium text-sm font-mono break-all">' + escaparHtml(item.titulo) + '</div>' +
                            '<div class="text-sm text-base-content/70 break-words mt-1">' + escaparHtml(item.descricao) + '</div>' +
                            '<div class="text-xs text-base-content/40 font-mono break-all mt-1">' + escaparHtml(item.meta) + '</div>' +
                            '<div class="mt-2"><a href="' + url + '" class="link link-primary text-xs">Ver detalhes →</a></div>' +
                        '</div>' +
                    '</div>'
                );
                return;
            }

            var acaoRage = '<a href="#" class="link link-primary text-xs whitespace-nowrap js-ver-rage-click" data-elemento="' + escaparHtml(item.referencia.elemento) + '" data-url="' + escaparHtml(item.referencia.url) + '">Ver detalhes →</a>';

            $lista.append(
                '<div class="card bg-base-100 shadow">' +
                    '<div class="card-body flex-row items-start gap-3 py-4">' +
                        '<div class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 ' + severidadeClasse(item.severidade) + '">' + severidadeIcone(item.severidade) + '</div>' +
                        '<div class="flex-1 min-w-0">' +
                            '<div class="flex items-center gap-2 flex-wrap mb-1">' +
                                '<span class="font-medium text-sm">' + escaparHtml(item.titulo) + '</span>' +
                                '<span class="badge badge-sm ' + severidadeBadge(item.severidade) + '">' + tipoLabel(item.tipo) + '</span>' +
                            '</div>' +
                            '<div class="text-sm text-base-content/70">' + escaparHtml(item.descricao) + '</div>' +
                            '<div class="text-xs text-base-content/40 font-mono mt-1">' + escaparHtml(item.meta) + '</div>' +
                        '</div>' +
                        acaoRage +
                    '</div>' +
                '</div>'
            );
        });
    }

    function tendenciaTexto(t) {
        return { subindo: '↑ subindo', caindo: '↓ caindo', estavel: 'estável' }[t] || t;
    }
    function tendenciaClasse(t) {
        return t === 'subindo' ? 'text-error' : (t === 'caindo' ? 'text-success' : 'text-base-content/50');
    }

    function renderRageClicks() {
        var filtroUrl = $('#rc-filtro-url').val();
        var ordenarPor = $('#rc-ordenar').val();

        var linhas = state.rageClicks.slice();
        if (filtroUrl) { linhas = linhas.filter(function (r) { return r.url === filtroUrl; }); }
        linhas.sort(function (a, b) { return (b[ordenarPor] || 0) - (a[ordenarPor] || 0); });

        var maxOcorrencias = Math.max.apply(null, [1].concat(linhas.map(function (r) { return r.ocorrencias; })));
        var $tbody = $('#rage-clicks-tbody').empty();

        if (!linhas.length) {
            $tbody.append('<tr><td colspan="3" class="text-center text-base-content/50 py-4">Nenhum rage click no período</td></tr>');
            return;
        }

        linhas.forEach(function (r) {
            var intensidade = Math.round((r.ocorrencias / maxOcorrencias) * 100);
            $tbody.append(
                '<tr data-elemento="' + escaparHtml(r.elemento) + '" data-url="' + escaparHtml(r.url) + '">' +
                    '<td><span class="font-mono text-xs bg-base-200 px-1.5 py-0.5 rounded">' + escaparHtml(r.elemento) + '</span><div class="text-xs text-base-content/40 font-mono mt-1">' + escaparHtml(r.url) + '</div></td>' +
                    '<td><div class="flex items-center gap-2"><progress class="progress progress-warning w-14" value="' + intensidade + '" max="100"></progress><span class="font-mono font-semibold">' + r.ocorrencias + '</span></div></td>' +
                    '<td>' + r.sessoes + '</td>' +
                '</tr>'
            );
        });
    }

    function renderJsErrors() {
        var filtroSev = $('#err-filtro-severidade').val();
        var ordenarPor = $('#err-ordenar').val();

        var linhas = state.jsErrors.slice();
        if (filtroSev) { linhas = linhas.filter(function (e) { return e.severidade === filtroSev; }); }
        linhas.sort(function (a, b) {
            if (ordenarPor === 'ultima_ocorrencia') { return (b.ultima_ocorrencia || '').localeCompare(a.ultima_ocorrencia || ''); }
            return (b.ocorrencias || 0) - (a.ocorrencias || 0);
        });

        var $tbody = $('#js-errors-tbody').empty();
        if (!linhas.length) {
            $tbody.append('<tr><td colspan="3" class="text-center text-base-content/50 py-4">Nenhum erro no período</td></tr>');
            return;
        }

        linhas.forEach(function (e) {
            var url = '/projetos/' + projectId + '/saude/erro?message=' + encodeURIComponent(e.message)
                + '&source=' + encodeURIComponent(e.source || '') + '&line=' + encodeURIComponent(e.line || '');
            var badge = e.severidade === 'crit' ? 'badge-error' : (e.severidade === 'warn' ? 'badge-warning' : 'badge-ghost');

            $tbody.append(
                '<tr>' +
                    '<td>' +
                        '<a href="' + url + '" class="text-sm font-medium hover:underline">' + escaparHtml(e.message) + '</a>' +
                        '<div class="text-xs text-base-content/40 font-mono">' + escaparHtml(e.origem) + '</div>' +
                        '<div class="text-xs ' + tendenciaClasse(e.tendencia) + '">' + tendenciaTexto(e.tendencia) + '</div>' +
                    '</td>' +
                    '<td><span class="badge ' + badge + '">' + e.ocorrencias + '</span></td>' +
                    '<td>' + e.usuarios + '</td>' +
                '</tr>'
            );
        });
    }

    function popularFiltroUrl() {
        // Reconstrói sempre (não só na primeira vez) — trocar o filtro de funil muda o
        // conjunto de URLs disponível, então as opções antigas ficariam desatualizadas.
        var selecionado = $('#rc-filtro-url').val();
        var urls = [];
        state.rageClicks.forEach(function (r) { if (urls.indexOf(r.url) === -1) { urls.push(r.url); } });

        var $select = $('#rc-filtro-url').empty().append('<option value="">Página: Todas</option>');
        urls.forEach(function (u) { $select.append('<option value="' + escaparHtml(u) + '">' + escaparHtml(u) + '</option>'); });

        if (urls.indexOf(selecionado) !== -1) { $select.val(selecionado); }
    }

    function fetchStats() {
        $.post('/api/projetos/' + projectId + '/saude/stats', { periodo: state.periodo, funil_id: state.funilId }, function (resp) {
            if (resp.status !== 'success') {
                toastr.error(resp['status-message'] || 'Erro ao carregar dados de saúde');
                return;
            }
            renderKpis(resp.kpis);
            renderFeed(resp.feed);
            state.rageClicks = resp.rage_clicks || [];
            state.jsErrors = resp.js_errors || [];
            popularFiltroUrl();
            renderRageClicks();
            renderJsErrors();
        }, 'json');
    }

    $('.periodo-btn').on('click', function () {
        $('.periodo-btn').removeClass('btn-active');
        $(this).addClass('btn-active');
        state.periodo = String($(this).data('periodo'));
        fetchStats();
    });

    $('#filtro-funil').on('change', function () {
        state.funilId = $(this).val();
        fetchStats();
    });

    $('#rc-filtro-url, #rc-ordenar').on('change', renderRageClicks);
    $('#err-filtro-severidade, #err-ordenar').on('change', renderJsErrors);

    $('#feed-list').on('click', '.js-ver-rage-click', function (e) {
        e.preventDefault();
        var elemento = $(this).data('elemento');
        var url = $(this).data('url');
        var $linha = $('#rage-clicks-tbody tr').filter(function () {
            return $(this).data('elemento') === elemento && $(this).data('url') === url;
        });
        if ($linha.length) {
            $linha[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            $linha.addClass('bg-warning/10');
            setTimeout(function () { $linha.removeClass('bg-warning/10'); }, 2000);
        }
    });

    fetchStats();
});
