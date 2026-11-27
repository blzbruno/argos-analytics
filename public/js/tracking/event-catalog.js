$(function () {
    var $app = $('#app');
    var projectId = $app.data('project-id');
    var state = { periodo: '7', dataInicio: null, dataFim: null, busca: '' };
    var requisicao = null;
    var timerBusca = null;

    function escapar(valor) {
        if (valor === null || valor === undefined) { return ''; }
        return String(valor).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Texto com tooltip explicativo (public/js/help-tooltip.js) — dentro dos cards o próprio
    // texto vira o gatilho, sublinhado, em vez de mais um ícone por linha.
    function comAjuda(html, explicacao) {
        return '<span class="js-tooltip-help cursor-help underline decoration-dotted decoration-base-content/30 underline-offset-2" data-tip="' + escapar(explicacao) + '">' + html + '</span>';
    }

    function categoriaBadge(categoria) {
        return {
            marco: '<span class="badge badge-sm badge-success js-tooltip-help cursor-help" data-tip="Marco: usado como fase em pelo menos um funil deste projeto.">Marco</span>',
            interacao: '<span class="badge badge-sm badge-secondary js-tooltip-help cursor-help" data-tip="Interação: nome com prefixo int_ (evento comportamental, fora de funil).">Interação</span>',
            automatico: '<span class="badge badge-sm badge-warning js-tooltip-help cursor-help" data-tip="Automático: gerado pelo próprio SDK do Argos, sem código seu.">Automático</span>',
        }[categoria] || '<span class="badge badge-sm badge-ghost js-tooltip-help cursor-help" data-tip="Sem tag: não é fase de funil, não começa com int_ e não é gerado pelo SDK — vale revisar se o nome segue a convenção de instrumentação.">sem tag</span>';
    }

    function notaAjuda(evento) {
        if (evento.categoria === 'marco') {
            return 'Quantidade de funis deste projeto que usam este evento como fase.';
        }
        if (evento.saude) {
            return 'Este evento já tem análise própria (agrupamento, severidade, navegadores afetados) na tela Saúde & Anomalias — clique para abrir.';
        }
        return 'Este evento não é fase de nenhum funil do projeto. Para acompanhá-lo, salve um insight no Construtor ou adicione-o como fase de um funil.';
    }

    function tempoRelativo(valor) {
        if (!valor) { return '—'; }
        var segundos = Math.max(0, Math.round((Date.now() - new Date(valor.replace(' ', 'T')).getTime()) / 1000));
        if (segundos < 60) { return 'agora'; }
        if (segundos < 3600) { return 'há ' + Math.floor(segundos / 60) + ' min'; }
        if (segundos < 86400) { return 'há ' + Math.floor(segundos / 3600) + ' h'; }
        return 'há ' + Math.floor(segundos / 86400) + ' d';
    }

    // Sparkline em SVG inline (sem Chart.js por card) — polyline normalizada no viewBox.
    function sparkline(serie) {
        if (!serie || serie.length < 2) { return ''; }
        var largura = 120, altura = 32;
        var max = Math.max.apply(null, serie.concat([1]));
        var pontos = serie.map(function (valor, i) {
            var x = (i / (serie.length - 1)) * largura;
            var y = altura - 2 - (valor / max) * (altura - 4);
            return x.toFixed(1) + ',' + y.toFixed(1);
        }).join(' ');
        return '<svg viewBox="0 0 ' + largura + ' ' + altura + '" preserveAspectRatio="none" class="w-full h-8 text-primary">' +
            '<polyline fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke" points="' + pontos + '"/>' +
        '</svg>';
    }

    function renderCatalogo(resp) {
        var $grid = $('#catalogo-grid').empty();
        var $aviso = $('#catalogo-aviso');

        if (resp.total_distintos > resp.limite) {
            $aviso.html(comAjuda(
                'Exibindo os ' + resp.limite + ' eventos mais frequentes de ' + resp.total_distintos.toLocaleString('pt-BR') + ' — use a busca para encontrar os demais.',
                'Para a tela continuar rápida mesmo em projetos com muitos nomes de evento diferentes, só os ' + resp.limite + ' com mais ocorrências no período aparecem. Os demais continuam acessíveis pela busca por nome.'
            )).removeClass('hidden');
        } else {
            $aviso.addClass('hidden');
        }

        if (!resp.eventos.length) {
            $grid.append('<div class="text-sm text-base-content/50 py-4">' + (state.busca ? 'Nenhum evento encontrado para essa busca no período.' : 'Nenhum evento capturado no período.') + '</div>');
            return;
        }

        resp.eventos.forEach(function (evento) {
            var linkInsight = '/projetos/' + projectId + '/insights?evento=' + encodeURIComponent(evento.event_name);
            var nota = evento.saude
                ? '<span role="link" data-href="/projetos/' + projectId + '/saude" class="link link-hover js-link-saude js-tooltip-help" data-tip="' + escapar(notaAjuda(evento)) + '">' + escapar(evento.nota) + '</span>'
                : comAjuda(escapar(evento.nota), notaAjuda(evento));

            $grid.append(
                '<a href="' + linkInsight + '" class="card bg-base-100 shadow hover:shadow-md hover:bg-base-200/40 transition">' +
                    '<div class="card-body p-4 gap-2">' +
                        '<div class="flex items-start justify-between gap-2">' +
                            '<span class="font-mono text-sm font-semibold break-all">' + escapar(evento.event_name) + '</span>' +
                            categoriaBadge(evento.categoria) +
                        '</div>' +
                        '<div class="flex items-end justify-between gap-3">' +
                            '<div>' +
                                '<div class="text-2xl font-bold font-mono">' + evento.total.toLocaleString('pt-BR') + '</div>' +
                                '<div class="text-xs text-base-content/50">' + comAjuda('ocorrências no período', 'Quantas vezes o evento foi disparado no período escolhido, somando todos os visitantes. Não é o número de pessoas: quem dispara 3 vezes conta 3.') + '</div>' +
                            '</div>' +
                            '<div class="w-28 flex-shrink-0 js-tooltip-help cursor-help" data-tip="Tendência: ocorrências por dia ao longo do período, do dia mais antigo (esquerda) ao mais recente (direita). Serve para ver de relance se o evento está subindo, caindo ou parou de chegar.">' + sparkline(evento.serie) + '</div>' +
                        '</div>' +
                        '<div class="flex items-center justify-between text-xs text-base-content/50 pt-1 border-t border-base-200">' +
                            '<span>' + comAjuda('última: ' + tempoRelativo(evento.ultima), 'Quando o evento foi recebido pela última vez dentro do período' + (evento.ultima ? ' (' + new Date(evento.ultima.replace(' ', 'T')).toLocaleString('pt-BR') + ')' : '') + '. Se for um evento que deveria chegar sempre e está parado há muito tempo, a instrumentação pode ter quebrado.') + '</span>' +
                            '<span>' + nota + '</span>' +
                        '</div>' +
                    '</div>' +
                '</a>'
            );
        });
        lucide.createIcons();
    }

    function carregar() {
        if (requisicao) { requisicao.abort(); }
        $('#catalogo-grid').html('<div class="text-sm text-base-content/50 py-4 flex items-center gap-2"><span class="loading loading-spinner loading-sm"></span> Carregando…</div>');

        var parametros = { periodo: state.periodo, busca: state.busca };
        if (state.periodo === 'custom') {
            parametros.data_inicio = state.dataInicio;
            parametros.data_fim = state.dataFim;
        }

        requisicao = $.post('/api/projetos/' + projectId + '/eventos/catalogo', parametros, function (resp) {
            if (resp.status !== 'success') {
                $('#catalogo-grid').html('<div class="text-sm text-error py-4">Não foi possível carregar o catálogo — a consulta pode ter excedido o tempo limite. Reduza o período ou refine a busca.</div>');
                return;
            }
            renderCatalogo(resp);
        }, 'json').fail(function (xhr, status) {
            if (status === 'abort') { return; }
            $('#catalogo-grid').html('<div class="text-sm text-error py-4">Não foi possível carregar o catálogo — a consulta pode ter excedido o tempo limite. Reduza o período ou refine a busca.</div>');
        });
    }

    function marcarPeriodoAtivo($btn) {
        $('.periodo-btn, #btn-periodo-personalizado').removeClass('btn-active');
        $btn.addClass('btn-active');
    }

    function formatarData(ymd) {
        var partes = ymd.split('-');
        return partes[2] + '/' + partes[1] + '/' + partes[0];
    }

    $('.periodo-btn').on('click', function () {
        marcarPeriodoAtivo($(this));
        $('#periodo-personalizado-label').addClass('hidden').text('');
        state.periodo = String($(this).data('periodo'));
        state.dataInicio = null;
        state.dataFim = null;
        carregar();
    });

    // Período personalizado (dropdown do calendário) — mesmo contrato do dashboard do funil:
    // periodo=custom + data_inicio/data_fim, resolvido por Core\Controller::resolvePeriodo().
    $('#periodo-data-inicio, #periodo-data-fim').attr('max', new Date().toLocaleDateString('sv-SE'));
    $('#btn-aplicar-periodo-personalizado').on('click', function () {
        var dataInicio = $('#periodo-data-inicio').val();
        var dataFim = $('#periodo-data-fim').val();
        if (!dataInicio || !dataFim) {
            toastr.error('Selecione as duas datas para aplicar o período personalizado');
            return;
        }
        if (dataInicio > dataFim) {
            toastr.error('A data inicial não pode ser depois da data final');
            return;
        }
        marcarPeriodoAtivo($('#btn-periodo-personalizado'));
        $('#periodo-personalizado-label').text(formatarData(dataInicio) + ' – ' + formatarData(dataFim)).removeClass('hidden');
        state.periodo = 'custom';
        state.dataInicio = dataInicio + ' 00:00:00';
        state.dataFim = dataFim + ' 23:59:59';
        document.activeElement.blur();
        carregar();
    });

    // Busca só dispara depois que o usuário para de digitar — cada busca é uma varredura do período.
    $('#catalogo-busca').on('input', function () {
        var valor = $.trim($(this).val());
        clearTimeout(timerBusca);
        timerBusca = setTimeout(function () {
            if (valor === state.busca) { return; }
            state.busca = valor;
            carregar();
        }, 500);
    });

    // Link de Saúde dentro do card (que já é um <a> pro Construtor) — <a> aninhado é HTML
    // inválido, então é um <span> com o clique tratado aqui.
    $('#catalogo-grid').on('click', '.js-link-saude', function (e) {
        e.preventDefault();
        e.stopPropagation();
        window.location.href = $(this).data('href');
    });

    // Toque em tooltip dentro do card (mobile) mostra a explicação em vez de navegar.
    $('#catalogo-grid').on('click', '.js-tooltip-help:not(.js-link-saude)', function (e) {
        e.preventDefault();
    });

    carregar();
});
