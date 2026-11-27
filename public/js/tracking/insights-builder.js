$(function () {
    var $app = $('#app');
    var projectId = $app.data('project-id');
    var state = {
        periodo: '30',
        data_inicio: '',
        data_fim: '',
        evento_principal: '',
        evento_comparacao: '',
        quebra_por: '',
        agregacao: 'total_eventos',
        tipo_grafico: 'linha',
    };
    var chart = null;
    var ultimoPreview = null;
    var requisicaoPreview = null;
    var timerPreview = null;
    var dimensoesDoEvento = null;

    var CORES_TEMA = ['--color-primary', '--color-secondary', '--color-accent', '--color-info', '--color-success', '--color-warning', '--color-error', '--color-neutral'];

    function escapar(valor) {
        if (valor === null || valor === undefined) { return ''; }
        return String(valor).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // daisyUI 5 define as cores em oklch — o Chart.js não sabe aplicar transparência nesse
    // formato, então cada variável é convertida pra rgb pintando 1px num canvas.
    var canvasCor = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    function corDoTema(variavel, alpha) {
        var valor = getComputedStyle(document.documentElement).getPropertyValue(variavel).trim() || '#888';
        canvasCor.clearRect(0, 0, 1, 1);
        canvasCor.fillStyle = valor;
        canvasCor.fillRect(0, 0, 1, 1);
        var p = canvasCor.getImageData(0, 0, 1, 1).data;
        return 'rgba(' + p[0] + ',' + p[1] + ',' + p[2] + ',' + (alpha === undefined ? 1 : alpha) + ')';
    }

    function formatarDia(dia) {
        var partes = dia.split('-');
        return partes[2] + '/' + partes[1];
    }

    function rotuloAgregacao() {
        return state.agregacao === 'usuarios_unicos' ? 'usuários únicos' : 'total';
    }

    function mostrarEstado(html) {
        $('#preview-estado').html(html).removeClass('hidden');
    }

    function ajuda(explicacao) {
        return '<i data-lucide="circle-help" class="js-tooltip-help w-3.5 h-3.5 text-base-content/40 flex-shrink-0" data-tip="' + escapar(explicacao) + '"></i>';
    }

    function renderKpis(resp) {
        var $kpis = $('#preview-kpis').empty();
        var unicos = state.agregacao === 'usuarios_unicos';
        resp.kpis.forEach(function (kpi) {
            var explicacao = unicos
                ? 'Pessoas distintas que dispararam ' + kpi.evento + ' pelo menos uma vez no período inteiro. Não é a soma dos pontos do gráfico: quem voltou em vários dias conta uma vez só aqui.'
                : 'Quantas vezes ' + kpi.evento + ' foi disparado no período — soma de todos os pontos do gráfico. Quem dispara várias vezes conta várias vezes.';
            $kpis.append(
                '<div class="stat py-3">' +
                    '<div class="stat-title text-xs font-mono break-all whitespace-normal flex items-start gap-1">' + escapar(kpi.evento) + ' — ' + rotuloAgregacao() + ' ' + ajuda(explicacao) + '</div>' +
                    '<div class="stat-value text-2xl font-mono">' + kpi.total.toLocaleString('pt-BR') + '</div>' +
                '</div>'
            );
        });
        if (resp.taxa !== null) {
            $kpis.append(
                '<div class="stat py-3">' +
                    '<div class="stat-title text-xs flex items-center gap-1">Taxa entre os dois ' + ajuda('Total do evento de comparação dividido pelo total do evento principal, no período. É uma proporção de volumes, não uma conversão de funil: não verifica se foi a mesma pessoa que fez os dois eventos nem em que ordem. Para conversão real passo a passo, use um funil.') + '</div>' +
                    '<div class="stat-value text-2xl font-mono text-success">' + resp.taxa.toLocaleString('pt-BR') + '%</div>' +
                '</div>'
            );
        }
        lucide.createIcons();
    }

    function renderChart(resp) {
        if (chart) { chart.destroy(); }

        var barra = state.tipo_grafico === 'barra';
        var corTexto = corDoTema('--color-base-content', 0.6);
        var corGrade = corDoTema('--color-base-content', 0.08);

        var datasets = resp.datasets.map(function (ds, i) {
            var cor = ds.label === 'Outros' || /· Outros$/.test(ds.label)
                ? corDoTema('--color-base-content', 0.35)
                : corDoTema(CORES_TEMA[i % CORES_TEMA.length]);
            var comparacao = state.evento_comparacao && ds.evento === state.evento_comparacao;
            return {
                label: ds.label,
                data: ds.data,
                stack: ds.evento,
                borderColor: cor,
                backgroundColor: barra ? cor.replace(/,[\d.]+\)$/, ',0.75)') : cor,
                borderWidth: barra ? 0 : 2,
                borderDash: comparacao && !barra ? [6, 4] : [],
                pointRadius: 0,
                pointHoverRadius: 4,
                cubicInterpolationMode: 'monotone',
            };
        });

        chart = new Chart(document.getElementById('insight-chart'), {
            type: barra ? 'bar' : 'line',
            data: { labels: resp.labels.map(formatarDia), datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { color: corTexto, boxWidth: 10, boxHeight: 10, font: { size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) { return ' ' + ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString('pt-BR'); }
                        }
                    }
                },
                scales: {
                    // Barras empilham os valores de dimensão de um mesmo evento (stack = evento)
                    // e ficam lado a lado entre o evento principal e o de comparação.
                    x: { stacked: barra, ticks: { color: corTexto, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 }, grid: { display: false } },
                    y: { stacked: barra, beginAtZero: true, ticks: { color: corTexto, precision: 0 }, grid: { color: corGrade } }
                }
            }
        });
    }

    function renderPreview(resp) {
        renderKpis(resp);
        renderChart(resp);
        var semDados = resp.datasets.every(function (ds) { return ds.data.every(function (v) { return v === 0; }); });
        if (semDados) {
            mostrarEstado('Nenhuma ocorrência no período para essa configuração.');
        } else {
            $('#preview-estado').addClass('hidden');
        }
    }

    function atualizarTitulo() {
        var titulo = state.evento_principal || '—';
        if (state.evento_comparacao) { titulo += ' vs. ' + state.evento_comparacao; }
        if (state.quebra_por) { titulo += ' · por ' + state.quebra_por; }
        $('#preview-titulo').text(titulo);
    }

    function carregarPreview() {
        atualizarTitulo();
        if (!state.evento_principal) {
            mostrarEstado('Escolha um evento principal para ver o gráfico.');
            return;
        }
        if (requisicaoPreview) { requisicaoPreview.abort(); }
        mostrarEstado('<span class="loading loading-spinner loading-md"></span>');

        requisicaoPreview = $.post('/api/projetos/' + projectId + '/insights/preview', state, function (resp) {
            if (resp.status !== 'success') {
                mostrarEstado('<span class="text-error">' + escapar(resp['status-message'] && resp['status-message'] !== 'Ocorreu um erro desconhecido'
                    ? resp['status-message']
                    : 'Não foi possível gerar o gráfico — a consulta pode ter excedido o tempo limite. Reduza o período ou remova a quebra.') + '</span>');
                return;
            }
            ultimoPreview = resp;
            renderPreview(resp);
        }, 'json').fail(function (xhr, status) {
            if (status === 'abort') { return; }
            mostrarEstado('<span class="text-error">Não foi possível gerar o gráfico — a consulta pode ter excedido o tempo limite. Reduza o período ou remova a quebra.</span>');
        });
    }

    // Toda mudança de configuração atualiza o preview, com debounce pra não disparar uma
    // consulta por tecla/clique em sequência.
    function agendarPreview() {
        clearTimeout(timerPreview);
        timerPreview = setTimeout(carregarPreview, 350);
    }

    function carregarDimensoes(evento, quebraDesejada) {
        var $select = $('#cfg-quebra');
        $select.html('<option value="">Nenhuma</option>');
        state.quebra_por = '';
        if (!evento) { agendarPreview(); return; }

        $.post('/api/projetos/' + projectId + '/insights/dimensoes', { evento: evento }, function (resp) {
            if (resp.status !== 'success') { return; }
            dimensoesDoEvento = evento;
            resp.dimensoes.forEach(function (chave) {
                $select.append('<option value="' + escapar(chave) + '">propriedade: ' + escapar(chave) + '</option>');
            });
            if (quebraDesejada && resp.dimensoes.indexOf(quebraDesejada) === -1) {
                $select.append('<option value="' + escapar(quebraDesejada) + '">propriedade: ' + escapar(quebraDesejada) + '</option>');
            }
            if (quebraDesejada) {
                $select.val(quebraDesejada);
                state.quebra_por = quebraDesejada;
            }
            agendarPreview();
        }, 'json');
    }

    function definirPrincipal(evento, quebraDesejada) {
        state.evento_principal = evento;
        $('#cfg-principal').val(evento);
        if (evento !== dimensoesDoEvento || quebraDesejada !== undefined) {
            carregarDimensoes(evento, quebraDesejada);
        } else {
            agendarPreview();
        }
    }

    function definirComparacao(evento) {
        state.evento_comparacao = evento || '';
        $('#cfg-comparacao').val(state.evento_comparacao);
        var aberto = !!state.evento_comparacao || !!$('#cfg-comparacao-wrap').data('aberto');
        $('#cfg-comparacao-wrap').toggleClass('hidden', !aberto);
        $('#btn-add-comparacao').toggleClass('hidden', aberto);
    }

    function marcarJoin(seletor, valor) {
        $(seletor).removeClass('btn-active').filter('[data-valor="' + valor + '"]').addClass('btn-active');
    }

    // --- Combobox de eventos (evento principal e comparação) ---
    // Ao clicar no campo abre a lista inteira; ao digitar filtra (contém, sem diferenciar
    // maiúsculas). Aceita qualquer nome digitado — eventos fora da lista (mais antigos) também
    // valem. A escolha dispara o 'change' do input, já tratado pelos handlers de configuração.

    var eventosDisponiveis = [];

    function abrirCombo($input, filtrar) {
        var $combo = $input.closest('.js-combo');
        var $lista = $combo.find('.js-combo-lista').empty();
        var termo = filtrar ? $.trim($input.val()).toLowerCase() : '';
        var atual = $.trim($input.val());

        var ehComparacao = $input.is('#cfg-comparacao');
        var itens = eventosDisponiveis.filter(function (nome) {
            if (ehComparacao && nome === state.evento_principal) { return false; }
            return !termo || nome.toLowerCase().indexOf(termo) !== -1;
        });

        itens.forEach(function (nome) {
            $lista.append(
                '<li role="option"><a class="font-mono js-combo-item' + (nome === atual ? ' menu-active' : '') + '" data-valor="' + escapar(nome) + '">' + escapar(nome) + '</a></li>'
            );
        });
        if (termo && eventosDisponiveis.indexOf($.trim($input.val())) === -1) {
            $lista.append('<li role="option"><a class="js-combo-item" data-valor="' + escapar(atual) + '">Usar <span class="font-mono">' + escapar(atual) + '</span></a></li>');
        }
        if (!$lista.children().length) {
            $lista.append('<li class="menu-disabled"><span class="text-base-content/50">' + (eventosDisponiveis.length ? 'Nenhum evento encontrado' : 'Nenhum evento sugerido — digite o nome') + '</span></li>');
        }

        $lista.removeClass('hidden');
        $input.attr('aria-expanded', 'true');
        var $ativo = $lista.find('.menu-active');
        if ($ativo.length) { $lista.scrollTop($ativo.parent().position().top - $lista.height() / 2); }
    }

    function fecharCombo($input) {
        $input.closest('.js-combo').find('.js-combo-lista').addClass('hidden');
        $input.attr('aria-expanded', 'false');
    }

    function escolherNoCombo($input, valor) {
        $input.val(valor);
        fecharCombo($input);
        $input.trigger('change');
    }

    function moverDestaque($input, direcao) {
        var $lista = $input.closest('.js-combo').find('.js-combo-lista');
        var $itens = $lista.find('.js-combo-item');
        if (!$itens.length) { return; }
        var indice = $itens.index($itens.filter('.menu-focus'));
        $itens.removeClass('menu-focus');
        indice = indice === -1 ? (direcao > 0 ? 0 : $itens.length - 1) : (indice + direcao + $itens.length) % $itens.length;
        var $alvo = $itens.eq(indice).addClass('menu-focus');
        $alvo[0].scrollIntoView({ block: 'nearest' });
    }

    $('.js-combo-input')
        .on('focus click', function () { abrirCombo($(this), false); })
        .on('input', function () { abrirCombo($(this), true); })
        .on('blur', function () { fecharCombo($(this)); })
        .on('keydown', function (e) {
            var $input = $(this);
            var $lista = $input.closest('.js-combo').find('.js-combo-lista');
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if ($lista.hasClass('hidden')) { abrirCombo($input, false); }
                moverDestaque($input, e.key === 'ArrowDown' ? 1 : -1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                var $foco = $lista.find('.js-combo-item.menu-focus');
                escolherNoCombo($input, $foco.length ? String($foco.data('valor')) : $.trim($input.val()));
            } else if (e.key === 'Escape') {
                fecharCombo($input);
            }
        });

    // mousedown (não click) pra escolher antes do blur do input fechar a lista.
    $('.js-combo-lista').on('mousedown', '.js-combo-item', function (e) {
        e.preventDefault();
        escolherNoCombo($(this).closest('.js-combo').find('.js-combo-input'), String($(this).data('valor')));
    });

    function carregarEventos() {
        $.post('/api/projetos/' + projectId + '/insights/eventos', {}, function (resp) {
            if (resp.status !== 'success') { return; }
            eventosDisponiveis = resp.eventos.map(String);
            $('#cfg-principal').attr('placeholder', 'Clique para escolher ou digite um evento');

            if (!state.evento_principal && resp.eventos.length) {
                definirPrincipal(resp.eventos[0]);
            }
        }, 'json').fail(function () {
            $('#cfg-principal').attr('placeholder', 'Digite o nome do evento');
        });
    }

    function carregarSalvos() {
        $.post('/api/projetos/' + projectId + '/insights/list', {}, function (resp) {
            var $lista = $('#insights-salvos').empty();
            if (resp.status !== 'success' || !resp.insights.length) {
                $lista.append('<div class="text-sm text-base-content/50 py-2">Nenhum insight salvo ainda.</div>');
                return;
            }
            resp.insights.forEach(function (insight) {
                var descricao = [insight.evento_comparacao ? 'vs. ' + insight.evento_comparacao : null, insight.quebra_por ? 'quebra por ' + insight.quebra_por : null, insight.agregacao === 'usuarios_unicos' ? 'usuários únicos' : 'total de eventos']
                    .filter(Boolean).join(' · ');
                var $item = $(
                    '<div class="flex items-center justify-between gap-3 py-3">' +
                        '<div class="flex items-center gap-3 min-w-0">' +
                            '<div class="p-2 bg-primary/10 text-primary rounded-lg flex-shrink-0"><i data-lucide="' + (insight.tipo_grafico === 'barra' ? 'chart-column' : 'chart-line') + '" class="w-3.5 h-3.5"></i></div>' +
                            '<div class="min-w-0">' +
                                '<div class="text-sm font-medium truncate">' + escapar(insight.nome) + '</div>' +
                                '<div class="text-xs text-base-content/50 truncate"><span class="font-mono">' + escapar(insight.evento_principal) + '</span> ' + escapar(descricao) + '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="flex items-center gap-1 flex-shrink-0">' +
                            '<button type="button" class="btn btn-xs btn-ghost text-primary js-abrir-insight">Abrir</button>' +
                            '<button type="button" class="btn btn-xs btn-ghost btn-square text-error js-excluir-insight" title="Excluir"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>' +
                        '</div>' +
                    '</div>'
                );
                $item.find('.js-abrir-insight').data('insight', insight);
                $item.find('.js-excluir-insight').data('insight', insight);
                $lista.append($item);
            });
            lucide.createIcons();
        }, 'json');
    }

    // --- Eventos de UI ---

    $('#cfg-principal').on('change', function () {
        var valor = $.trim($(this).val());
        if (valor === state.evento_principal) { return; }
        definirPrincipal(valor);
    });

    $('#btn-add-comparacao').on('click', function () {
        $('#cfg-comparacao-wrap').data('aberto', true);
        definirComparacao(state.evento_comparacao);
        $('#cfg-comparacao').trigger('focus');
    });

    $('#cfg-comparacao').on('change', function () {
        var valor = $.trim($(this).val());
        if (valor === state.evento_comparacao) { return; }
        state.evento_comparacao = valor;
        agendarPreview();
    });

    $('#btn-remover-comparacao').on('click', function () {
        $('#cfg-comparacao-wrap').data('aberto', false);
        definirComparacao('');
        agendarPreview();
    });

    $('#cfg-quebra').on('change', function () {
        state.quebra_por = $(this).val();
        agendarPreview();
    });

    $('.agregacao-btn').on('click', function () {
        state.agregacao = String($(this).data('valor'));
        marcarJoin('.agregacao-btn', state.agregacao);
        agendarPreview();
    });

    // Tipo de gráfico só muda a renderização — não precisa consultar de novo.
    $('.tipo-btn').on('click', function () {
        state.tipo_grafico = String($(this).data('valor'));
        marcarJoin('.tipo-btn', state.tipo_grafico);
        if (ultimoPreview) { renderPreview(ultimoPreview); }
    });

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
        state.data_inicio = '';
        state.data_fim = '';
        agendarPreview();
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
        state.data_inicio = dataInicio + ' 00:00:00';
        state.data_fim = dataFim + ' 23:59:59';
        document.activeElement.blur();
        agendarPreview();
    });

    $('#btn-salvar-insight').on('click', function () {
        var nome = $.trim($('#insight-nome').val());
        if (!nome) { toastr.error('Informe um nome para o insight'); return; }
        if (!state.evento_principal) { toastr.error('Escolha um evento principal'); return; }

        var $btn = $(this).prop('disabled', true);
        $.post('/api/projetos/' + projectId + '/insights/salvar', $.extend({}, state, { nome: nome }), function (resp) {
            if (resp.status !== 'success') {
                toastr.error(resp['status-message'] || 'Erro ao salvar insight');
                return;
            }
            toastr.success('Insight salvo');
            $('#insight-nome').val('');
            carregarSalvos();
        }, 'json').always(function () {
            $btn.prop('disabled', false);
        });
    });

    $('#insights-salvos').on('click', '.js-abrir-insight', function () {
        var insight = $(this).data('insight');
        state.agregacao = insight.agregacao;
        state.tipo_grafico = insight.tipo_grafico;
        marcarJoin('.agregacao-btn', state.agregacao);
        marcarJoin('.tipo-btn', state.tipo_grafico);
        $('#cfg-comparacao-wrap').data('aberto', !!insight.evento_comparacao);
        definirComparacao(insight.evento_comparacao);
        $('#insight-nome').val(insight.nome);
        definirPrincipal(insight.evento_principal, insight.quebra_por || '');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    $('#insights-salvos').on('click', '.js-excluir-insight', function () {
        var insight = $(this).data('insight');
        Swal.fire({
            title: 'Excluir insight?',
            text: '"' + insight.nome + '" será removido da lista. Os eventos não são afetados.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Excluir',
            cancelButtonText: 'Cancelar',
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            $.post('/api/insights/' + insight.id + '/excluir', {}, function (resp) {
                if (resp.status !== 'success') {
                    toastr.error(resp['status-message'] || 'Erro ao excluir insight');
                    return;
                }
                toastr.success('Insight excluído');
                carregarSalvos();
            }, 'json');
        });
    });

    // Toggle claro/escuro do header troca o data-theme do <html> — redesenha o gráfico com as
    // cores do novo tema.
    new MutationObserver(function () {
        if (ultimoPreview) { renderPreview(ultimoPreview); }
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

    // Evento vindo do Catálogo (?evento=) entra direto, sem depender da lista de sugestões.
    var eventoInicial = String($app.data('evento-inicial') || '');
    if (eventoInicial) {
        definirPrincipal(eventoInicial);
    } else {
        mostrarEstado('Escolha um evento principal para ver o gráfico.');
    }
    carregarEventos();
    carregarSalvos();
});
