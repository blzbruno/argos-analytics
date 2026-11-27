$(function () {
    var $app = $('#app');

    // funnelId/projectId moram em `state` (não em variáveis soltas) porque a Home
    // (App\Controllers\FunnelDashboard::indexAction() sem pid/id na URL) permite trocar de
    // funil via select2 sem reload — ver window.carregarFunilDashboard() mais abaixo e
    // public/js/tracking/home-funnel-picker.js. Em /projetos/{pid}/funis/{id} o funil nunca
    // muda depois do load, então nada aqui se comporta diferente do que já era.
    var state = {
        funnelId: $app.data('funnel-id'),
        projectId: $app.data('project-id'),
        periodo: '30', dataInicio: null, dataFim: null,
        leadsStart: 0, leadsLength: 8, filtrosPopulados: false, leadsCache: []
    };

    function renderKpis(kpis) {
        $('#kpi-entradas').text((kpis.entradas || 0).toLocaleString('pt-BR'));

        if (kpis.entradas_delta_pct !== undefined && kpis.entradas_delta_pct !== null) {
            var delta = kpis.entradas_delta_pct;
            $('#kpi-entradas-delta')
                .text((delta >= 0 ? '↑ ' : '↓ ') + Math.abs(delta) + '% vs. período anterior')
                .removeClass('text-success text-error')
                .addClass(delta >= 0 ? 'text-success' : 'text-error');
        } else {
            $('#kpi-entradas-delta').text('');
        }

        $('#kpi-conversao').text((kpis.conversao_ponta_a_ponta_pct || 0) + '%');

        if (kpis.maior_gargalo) {
            $('#kpi-gargalo-valor').text('-' + kpis.maior_gargalo.drop_off_pct + '%');
            $('#kpi-gargalo-desc').text(kpis.maior_gargalo.de + ' → ' + kpis.maior_gargalo.para);
        } else {
            $('#kpi-gargalo-valor').text('—');
            $('#kpi-gargalo-desc').text('');
        }

        $('#kpi-ativacao').text(kpis.tempo_ativacao_formatado || '—');
    }

    function renderSemFunil(semFunil) {
        if (!semFunil) {
            $('#kpi-sem-funil').text('—');
            $('#kpi-sem-funil-desc').text('');
            return;
        }
        $('#kpi-sem-funil').text((semFunil.count || 0).toLocaleString('pt-BR'));

        var desc = semFunil.pct + '% do tráfego';
        if (semFunil.delta_pct !== undefined && semFunil.delta_pct !== null) {
            desc += ' · ' + (semFunil.delta_pct >= 0 ? '↑ ' : '↓ ') + Math.abs(semFunil.delta_pct) + '% vs. período anterior';
        }
        $('#kpi-sem-funil-desc').text(desc);
    }

    function severityClasses(sev) {
        if (sev === 'high') { return { badge: 'badge-error' }; }
        if (sev === 'mid') { return { badge: 'badge-warning' }; }
        return { badge: 'badge-success' };
    }

    function renderFunnel(fases, transicoes) {
        var $flow = $('#funnel-flow').empty();
        if (!fases.length) {
            $flow.append('<div class="text-sm text-base-content/50 py-8">Nenhuma fase configurada ainda — edite o funil para adicionar fases.</div>');
            return;
        }

        var maxTotal = fases[0].total || 1;

        fases.forEach(function (fase, i) {
            var alturaPct = maxTotal > 0 ? Math.max(4, Math.round((fase.total / maxTotal) * 100)) : 4;
            var corBarra = i === fases.length - 1 ? 'bg-success' : 'bg-primary';

            var $col = $(
                '<div class="flex-1 min-w-[150px] flex flex-col items-center">' +
                    '<div class="w-full h-36 flex items-end justify-center mb-3">' +
                        '<div class="w-3/4 rounded-t-lg ' + corBarra + ' flex items-start justify-center relative" style="height:' + alturaPct + '%">' +
                            '<span class="badge badge-neutral badge-sm absolute -top-3 font-mono">' + fase.total.toLocaleString('pt-BR') + '</span>' +
                        '</div>' +
                    '</div>' +
                    '<div class="text-sm font-medium text-center">' + fase.nome + '</div>' +
                    '<div class="text-xs text-base-content/50 font-mono">evento: ' + fase.event_name + '</div>' +
                    '<div class="badge badge-ghost badge-sm mt-2">' + fase.pct_funil + '% do funil</div>' +
                '</div>'
            );
            $flow.append($col);

            if (i < transicoes.length) {
                var t = transicoes[i];
                var cls = severityClasses(t.severidade);
                $flow.append(
                    '<div class="flex flex-col items-center justify-center gap-1 px-1 min-w-[90px]">' +
                        '<span class="badge badge-outline badge-sm whitespace-nowrap font-mono">' + (t.tempo_medio_formatado || '—') + '</span>' +
                        '<span class="w-full border-t border-dashed border-base-300 my-1"></span>' +
                        '<span class="badge ' + cls.badge + ' badge-sm">-' + t.drop_off_pct + '%</span>' +
                    '</div>'
                );
            }
        });
    }

    // 'categoria' vem do backend (FunnelStatsApi::buildInsights()) — necessário porque dois
    // insights diferentes podem ter o mesmo 'tipo' ('info'), então não dá pra escolher o
    // tooltip certo só por ele.
    var tooltipPorCategoriaInsight = {
        gargalo: 'Maior gargalo: a transição entre duas fases consecutivas com a maior queda percentual no período — mesmo dado do card "Maior gargalo" no topo da página.',
        conversao: 'Melhor conversão: a transição entre duas fases consecutivas com a menor queda percentual no período.',
        total_fase: 'Total de usuários únicos que dispararam o evento da última fase configurada, no período selecionado — mesmo número da última barra do Fluxo do funil.'
    };

    function renderInsights(insights) {
        var $row = $('#insights-row').empty();
        var iconFor = { warn: 'triangle-alert', ok: 'check', info: 'info' };
        var colorFor = { warn: 'bg-error/10 text-error', ok: 'bg-success/10 text-success', info: 'bg-primary/10 text-primary' };

        insights.forEach(function (ins) {
            var tooltipTexto = tooltipPorCategoriaInsight[ins.categoria];
            var tooltipHtml = tooltipTexto
                ? '<i data-lucide="circle-help" class="js-tooltip-help w-3.5 h-3.5 text-base-content/40 flex-shrink-0" data-tip="' + escaparHtml(tooltipTexto) + '"></i>'
                : '';

            $row.append(
                '<div class="card bg-base-100 shadow"><div class="card-body flex-row items-start gap-3 py-4">' +
                    '<div class="p-2 rounded-lg ' + (colorFor[ins.tipo] || colorFor.info) + '"><i data-lucide="' + (iconFor[ins.tipo] || 'info') + '" class="w-4 h-4"></i></div>' +
                    '<div class="text-sm flex-1">' + ins.texto + '</div>' +
                    tooltipHtml +
                '</div></div>'
            );
        });

        if (window.lucide) { lucide.createIcons(); }
    }

    // escaparHtml vem de user-profile-modal.js (carregado antes deste arquivo na mesma
    // página) — necessário aqui porque "canal" deriva de utm_source, valor controlado
    // pelo visitante via query string do site do cliente.
    function renderTabelaAquisicao(seletor, linhas, chaveNome) {
        var $tbody = $(seletor).empty();
        if (!linhas || !linhas.length) {
            $tbody.append('<tr><td colspan="3" class="text-center text-base-content/50 py-4">Sem dados no período</td></tr>');
            return;
        }
        linhas.forEach(function (l) {
            $tbody.append(
                '<tr>' +
                    '<td class="font-medium">' + escaparHtml(l[chaveNome]) + '</td>' +
                    '<td>' + l.entradas.toLocaleString('pt-BR') + '</td>' +
                    '<td>' + l.conversao_pct + '% <span class="text-xs text-base-content/50">(' + l.conversoes + ')</span></td>' +
                '</tr>'
            );
        });
    }

    function renderAquisicao(aquisicao) {
        aquisicao = aquisicao || { canais: [], dispositivos: [] };
        renderTabelaAquisicao('#canais-tbody', aquisicao.canais, 'canal');
        renderTabelaAquisicao('#dispositivos-tbody', aquisicao.dispositivos, 'dispositivo');
    }

    function populaFiltros(fases) {
        if (state.filtrosPopulados) { return; }
        state.filtrosPopulados = true;

        var $pe = $('#f_parado_em'), $fa = $('#f_fase_atual');
        fases.forEach(function (fase) {
            $pe.append('<option value="' + fase.nome + '">Parados em: ' + fase.nome + '</option>');
            $fa.append('<option value="' + fase.nome + '">Fase atual: ' + fase.nome + '</option>');
        });
    }

    // "Hoje"/"Ontem"/período personalizado viram periodo=custom + data_inicio/data_fim —
    // Core\Controller::resolvePeriodo() (compartilhado por todos os dashboards de tracking)
    // já aceita esse formato, nenhuma mudança de backend foi necessária.
    function parametrosPeriodo() {
        if (state.periodo === 'custom') {
            return { periodo: 'custom', data_inicio: state.dataInicio, data_fim: state.dataFim };
        }
        return { periodo: state.periodo };
    }

    function fetchStats() {
        $.post('/api/funis/' + state.funnelId + '/stats', parametrosPeriodo(), function (resp) {
            if (resp.status !== 'success') {
                toastr.error(resp['status-message'] || 'Erro ao carregar dados do funil');
                return;
            }
            renderKpis(resp.kpis);
            renderSemFunil(resp.sem_funil);
            renderFunnel(resp.fases, resp.transicoes);
            renderInsights(resp.insights);
            renderAquisicao(resp.aquisicao);
            populaFiltros(resp.fases);
        }, 'json');
    }

    // escaparHtml vem de user-profile-modal.js (carregado antes deste arquivo na mesma
    // página) — necessário aqui porque email/nome vêm do identify() público (POST /e/),
    // controlável por qualquer visitante do site rastreado, então nunca são confiáveis
    // como HTML puro.
    // "Ver detalhes →" abre a modal compartilhada (session-detail-modal.js), que funciona
    // igual pra lead anônimo ou identificado — dentro dela, "Ver perfil completo" só
    // aparece quando há tracking_user_id. Índice em vez de objeto inline evita escaping
    // de aspas em atributo HTML.
    function renderLeadRow(lead, idx) {
        var quemE = lead.email ? escaparHtml(lead.email) : (lead.nome ? escaparHtml(lead.nome) : ('anônimo · ' + lead.anonymous_id.substring(0, 8)));
        var iniciais = lead.email ? escaparHtml(lead.email.substring(0, 2).toUpperCase()) : '●●';
        var sessaoLink = '<button type="button" class="btn-ver-detalhes-sessao link link-primary text-xs" data-idx="' + idx + '">Ver detalhes →</button>';
        var stuckBadge = lead.parado_em
            ? '<span class="badge badge-error badge-outline badge-sm">' + lead.parado_ha_dias + ' dias</span>'
            : '<span class="badge badge-ghost badge-sm">' + lead.parado_ha_dias + ' dias</span>';
        var dataFmt = new Date(lead.ultima_atividade.replace(' ', 'T')).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });

        return '<tr>' +
            '<td><div class="flex items-center gap-2">' +
                '<div class="avatar placeholder"><div class="bg-neutral text-neutral-content rounded-full w-6 h-6 flex items-center justify-center"><span class="text-[10px] whitespace-nowrap">' + iniciais + '</span></div></div>' +
                '<span class="font-medium">' + quemE + '</span>' +
            '</div></td>' +
            '<td>' + dataFmt + '</td>' +
            '<td>' + stuckBadge + '</td>' +
            '<td>' + sessaoLink + '</td>' +
        '</tr>';
    }

    function renderPager(total) {
        var totalPages = Math.max(1, Math.ceil(total / state.leadsLength));
        var paginaAtual = Math.floor(state.leadsStart / state.leadsLength) + 1;

        $('#leads-pager-info').text('Mostrando ' + (total === 0 ? 0 : state.leadsStart + 1) + '–' + Math.min(state.leadsStart + state.leadsLength, total) + ' de ' + total);

        var $pager = $('#leads-pager').empty();
        $pager.append('<button type="button" class="join-item btn btn-sm" id="btn-lead-prev" ' + (paginaAtual <= 1 ? 'disabled' : '') + '>‹</button>');
        $pager.append('<button type="button" class="join-item btn btn-sm btn-active">' + paginaAtual + ' / ' + totalPages + '</button>');
        $pager.append('<button type="button" class="join-item btn btn-sm" id="btn-lead-next" ' + (paginaAtual >= totalPages ? 'disabled' : '') + '>›</button>');
    }

    function fetchLeads() {
        $.post('/api/funis/' + state.funnelId + '/leads', $.extend(parametrosPeriodo(), {
            parado_em: $('#f_parado_em').val(),
            fase_atual: $('#f_fase_atual').val(),
            parado_ha_dias: $('#f_parado_ha').val(),
            busca: $('#f_busca').val(),
            start: state.leadsStart,
            length: state.leadsLength
        }), function (resp) {
            var $tbody = $('#leads-tbody').empty();
            state.leadsCache = resp.data;
            if (!resp.data.length) {
                $tbody.append('<tr><td colspan="4" class="text-center text-base-content/50 py-6">Nenhum lead encontrado com esses filtros</td></tr>');
            } else {
                resp.data.forEach(function (lead, idx) { $tbody.append(renderLeadRow(lead, idx)); });
            }
            $('#leads-total-badge').text(resp.recordsTotal + ' leads no total');
            $('#leads-resultados-count').text(resp.recordsFiltered + ' resultados');
            renderPager(resp.recordsFiltered);
        }, 'json');
    }

    // Zero-pad simples (sem moment.js aqui) — usado só pra montar "YYYY-MM-DD" a partir de
    // Date, tanto pra "Hoje"/"Ontem" quanto pro <input type="date"> do período personalizado.
    function pad2(n) { return n < 10 ? '0' + n : String(n); }
    function formatarDataYMD(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }

    function marcarPeriodoAtivo($botao) {
        $('.periodo-btn, #btn-periodo-personalizado').removeClass('btn-active');
        $botao.addClass('btn-active');
    }

    function aplicarPeriodo(dataInicio, dataFim) {
        state.periodo = 'custom';
        state.dataInicio = dataInicio;
        state.dataFim = dataFim;
        state.leadsStart = 0;
        fetchStats();
        fetchLeads();
    }

    $('.periodo-btn').on('click', function () {
        var $btn = $(this);
        var periodo = String($btn.data('periodo'));
        marcarPeriodoAtivo($btn);

        if (periodo === 'hoje') {
            var hoje = new Date();
            var agora = new Date();
            aplicarPeriodo(formatarDataYMD(hoje) + ' 00:00:00', formatarDataYMD(agora) + ' ' + pad2(agora.getHours()) + ':' + pad2(agora.getMinutes()) + ':' + pad2(agora.getSeconds()));
            return;
        }
        if (periodo === 'ontem') {
            var ontem = new Date();
            ontem.setDate(ontem.getDate() - 1);
            aplicarPeriodo(formatarDataYMD(ontem) + ' 00:00:00', formatarDataYMD(ontem) + ' 23:59:59');
            return;
        }

        state.periodo = periodo;
        state.dataInicio = null;
        state.dataFim = null;
        state.leadsStart = 0;
        fetchStats();
        fetchLeads();
    });

    // Período personalizado (dropdown do calendário) — os dois <input type="date"> já
    // limitam o formato a YYYY-MM-DD; cobre o dia inteiro em cada ponta (00:00:00/23:59:59),
    // igual ao critério usado em "Ontem".
    $('#btn-aplicar-periodo-personalizado').on('click', function () {
        var dataInicio = $('#periodo-data-inicio').val();
        var dataFim = $('#periodo-data-fim').val();
        if (!dataInicio || !dataFim) {
            toastr.error('Selecione as duas datas para aplicar o período personalizado');
            return;
        }
        if (dataInicio > dataFim) {
            toastr.error('A data de início não pode ser depois da data de fim');
            return;
        }
        marcarPeriodoAtivo($('#btn-periodo-personalizado'));
        aplicarPeriodo(dataInicio + ' 00:00:00', dataFim + ' 23:59:59');
        document.activeElement.blur(); // fecha o dropdown (daisyUI abre via :focus-within)
    });

    $('#f_parado_em, #f_fase_atual, #f_parado_ha').on('change', function () {
        state.leadsStart = 0;
        fetchLeads();
    });

    var buscaTimer;
    $('#f_busca').on('input', function () {
        clearTimeout(buscaTimer);
        buscaTimer = setTimeout(function () { state.leadsStart = 0; fetchLeads(); }, 400);
    });

    $('#btn-limpar-filtros').on('click', function () {
        $('#f_parado_em, #f_fase_atual, #f_parado_ha').val('');
        $('#f_busca').val('');
        state.leadsStart = 0;
        fetchLeads();
    });

    $('#leads-pager').on('click', '#btn-lead-prev', function () {
        state.leadsStart = Math.max(0, state.leadsStart - state.leadsLength);
        fetchLeads();
    });
    $('#leads-pager').on('click', '#btn-lead-next', function () {
        state.leadsStart += state.leadsLength;
        fetchLeads();
    });

    $('#leads-tbody').on('click', '.btn-ver-detalhes-sessao', function () {
        var lead = state.leadsCache[$(this).data('idx')];
        if (!lead) { return; }
        abrirDetalhesSessao($.extend({ project_id: state.projectId, periodo: state.periodo }, lead));
    });

    /**
     * Volta cada widget pro mesmo estado de "carregando" do primeiro load da página (spinner/
     * "—"/"Carregando…") — sem isso, ao trocar de funil os números do funil anterior ficam
     * parados na tela até a resposta chegar, dando a impressão de que a página travou em vez
     * de estar buscando os dados novos.
     */
    function mostrarEstadoCarregando() {
        var spinner = '<div class="flex justify-center py-8"><span class="loading loading-spinner loading-md"></span></div>';

        $('#kpi-entradas, #kpi-conversao, #kpi-gargalo-valor, #kpi-ativacao, #kpi-sem-funil').text('—');
        $('#kpi-entradas-delta, #kpi-gargalo-desc, #kpi-sem-funil-desc').text('');

        $('#funnel-flow').html(spinner);
        $('#insights-row').html(spinner);
        $('#canais-tbody, #dispositivos-tbody').html('<tr><td colspan="3" class="text-center text-base-content/50 py-4">Carregando…</td></tr>');

        $('#leads-total-badge').text('— leads');
        $('#leads-resultados-count').text('');
        $('#leads-pager-info').text('');
        $('#leads-pager').empty();
        $('#leads-tbody').html('<tr><td colspan="4" class="text-center text-base-content/50 py-6">Carregando…</td></tr>');
    }
    // Exposta pra home-funnel-picker.js poder mostrar o loading assim que o usuário troca de
    // funil no select2, sem esperar a resposta de /api/funis/{id}/meta chegar primeiro.
    window.mostrarCarregandoFunilDashboard = mostrarEstadoCarregando;

    /**
     * Troca o funil exibido sem recarregar a página — usado pela Home
     * (public/js/tracking/home-funnel-picker.js) quando o usuário escolhe outro funil no
     * select2, ou no bootstrap inicial (tanto na Home quanto em /projetos/{pid}/funis/{id},
     * onde só roda uma vez com o funil já resolvido no servidor). Reseta tudo que é
     * específico do funil anterior: filtros de fase (nomes só fazem sentido pro funil de
     * origem), paginação e cache de leads.
     * @param {number|string} novoFunnelId
     * @param {number|string} novoProjectId
     */
    function carregarFunil(novoFunnelId, novoProjectId) {
        state.funnelId = novoFunnelId;
        state.projectId = novoProjectId;
        state.filtrosPopulados = false;
        state.leadsStart = 0;
        state.leadsCache = [];
        $('#f_parado_em, #f_fase_atual').find('option:not(:first)').remove();
        mostrarEstadoCarregando();
        fetchStats();
        fetchLeads();
    }
    window.carregarFunilDashboard = carregarFunil;

    if (state.funnelId) {
        carregarFunil(state.funnelId, state.projectId);
    }
});
