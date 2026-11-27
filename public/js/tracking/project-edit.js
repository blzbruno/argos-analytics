$(function () {
    var $app = $('#app');
    var projectId = $app.data('project-id');
    var funnelId = $app.data('funnel-id');
    var tagBaseUrl = $app.data('tag-base-url');

    // ---------- Corrige o scheme do snippet quando HTTPS termina no proxy/CDN (ex: Cloudflare) ----------
    // $_SERVER['HTTPS'] no PHP só enxerga a conexão que chega no servidor — atrás de um proxy
    // que termina o TLS (Cloudflare, etc.) essa conexão é http mesmo com o visitante em https,
    // então o snippet pode vir renderizado com "http://" mesmo em produção. O navegador sempre
    // sabe o protocolo real que está usando pra ver esta própria página (e localmente, sem
    // proxy, ele reflete http de verdade) — então corrigimos aqui em vez de tentar confiar em
    // headers de proxy no servidor.
    (function corrigirSchemeSnippet() {
        var realBaseUrl = window.location.protocol + '//' + window.location.host;
        if (!tagBaseUrl || realBaseUrl === tagBaseUrl) { return; }
        $('#snippet-text').text(function (i, texto) {
            return texto.split(tagBaseUrl).join(realBaseUrl);
        });
        $app.data('tag-base-url', realBaseUrl);
        tagBaseUrl = realBaseUrl;
    })();

    // ---------- "último evento recebido há X" (formatado no client para não misturar apresentação no controller) ----------
    (function formatarUltimoEvento() {
        var $badge = $('#badge-ultimo-evento');
        if (!$badge.length) { return; }
        var ts = $badge.data('ts');
        if (!ts) { return; }
        var data = new Date(String(ts).replace(' ', 'T'));
        var diffSeg = Math.max(0, Math.floor((Date.now() - data.getTime()) / 1000));
        var texto;
        if (diffSeg < 60) { texto = 'agora mesmo'; }
        else if (diffSeg < 3600) { texto = 'há ' + Math.floor(diffSeg / 60) + ' min'; }
        else if (diffSeg < 86400) { texto = 'há ' + Math.floor(diffSeg / 3600) + 'h'; }
        else { texto = 'há ' + Math.floor(diffSeg / 86400) + ' dias'; }
        $badge.html('<span class="w-1.5 h-1.5 rounded-full bg-success"></span> último evento recebido ' + texto);
    })();

    // ---------- Copiar snippet ----------
    $('#btn-copiar-snippet').on('click', function () {
        var texto = $('#snippet-text').text();
        navigator.clipboard.writeText(texto).then(function () {
            toastr.success('Snippet copiado');
        }, function () {
            toastr.error('Não foi possível copiar automaticamente — selecione o texto manualmente');
        });
    });

    // ---------- Copiar exemplos de uso dos eventos ----------
    $('#btn-copiar-eventos-exemplo').on('click', function () {
        var texto = $('#eventos-exemplo-text').text().trim();
        navigator.clipboard.writeText(texto).then(function () {
            toastr.success('Exemplos copiados');
        }, function () {
            toastr.error('Não foi possível copiar automaticamente — selecione o texto manualmente');
        });
    });

    // ---------- Copiar prompt de instrumentação do funil (Claude Code no repo da landing/checkout) ----------
    var PROMPT_INSTRUMENTAR_FUNIL = [
        "Você vai instrumentar esta aplicação com o Argos Tracking (sistema de funil de eventos).",
        "",
        "API de tracking disponível globalmente via `argos(...)` (script já instalado, ou a instalar):",
        "",
        "  argos('track', 'nome_do_evento');",
        "  argos('track', 'nome_do_evento', { chave: 'valor' });                    // com dados extras, opcional",
        "  argos('track', 'nome_do_evento', { chave: 'valor' }, " + funnelId + ");           // com o ID deste funil — ver regra abaixo",
        "  argos('identify', { email: '...', nome: '...' });                        // liga histórico anônimo ao usuário identificado",
        "",
        "## Regra importante: quando incluir o 4º parâmetro (ID do funil)",
        "",
        "O ID deste funil é " + funnelId + ". Inclua esse 4º parâmetro numa chamada argos('track', ...)",
        "SÓ SE, ao investigar a codebase (Etapa 1), você descobrir que esta mesma aplicação também",
        "dispara eventos de OUTRO funil do Argos usando o mesmo event_name que você está inserindo",
        "agora — nesse caso o 4º parâmetro desambigua a qual funil aquele evento pertence. Se este",
        "for o único funil rastreado aqui, ou se os nomes de evento entre os funis nunca colidem,",
        "OMITA o 4º parâmetro — o evento cai automaticamente no funil mais antigo do projeto, o que",
        "já é o comportamento correto neste caso.",
        "",
        "Exemplo real de evento com dados extras — tela de seleção de produto/plano/preço:",
        "",
        "  argos('track', 'select_product', { sku: 'produto1' });",
        "  // ou, se o funil for de planos:",
        "  argos('track', 'select_plan', { plano: 'pro', ciclo: 'anual' });",
        "",
        "Pageview já é disparado automaticamente pelo script — nunca crie evento manual pra isso.",
        "Rage click e erros de JavaScript também já são capturados automaticamente pelo SDK —",
        "nunca instrumente isso manualmente, mesmo que pareça um \"evento comportamental\" válido.",
        "",
        "## Regra importante: evento com dado extra x fase nova do funil",
        "",
        "Quando existir uma tela com VÁRIAS opções (produtos, planos, métodos de pagamento, etc.),",
        "use UM ÚNICO event_name reaproveitado, diferenciando a opção escolhida via dado extra —",
        "NUNCA crie um event_name por produto/plano/opção (ex: não crie \"select_produto1\",",
        "\"select_produto2\"...; crie \"select_product\" com { sku: '...' } variando).",
        "Isso mantém o funil com fases estáveis mesmo que o catálogo de produtos/planos mude, e ainda",
        "preserva qual item foi escolhido nos dados do evento pra análise posterior.",
        "",
        "## Regra importante: o que vira fase de funil x o que é só evento comportamental",
        "",
        "Nem todo clique/ação do usuário deve virar fase de funil. Fase de funil é reservada para",
        "MARCOS DE NEGÓCIO — pontos onde, se a conversão cair, alguém do time agiria sobre isso.",
        "Use este teste antes de propor qualquer fase nova:",
        "",
        "  \"Se essa transição específica caísse 20%, alguém tomaria uma decisão de produto/negócio",
        "  por causa disso?\"",
        "",
        "- Se SIM → é candidata a fase de funil (ex: cadastro concluído, checkout iniciado, pagamento",
        "  aprovado).",
        "- Se NÃO → é um evento comportamental (ex: clicar para voltar ao topo da página, abrir um",
        "  item de FAQ, passar o mouse sobre um card de preço, expandir uma seção). Esses eventos",
        "  DEVEM ser instrumentados normalmente com `argos('track', ...)`, mas NUNCA entram no JSON",
        "  do funil (Etapa 2) — servem para filtragem e análise posterior fora do funil.",
        "",
        "Prefira manter o funil entre 3 e 6 fases. Se, ao final do levantamento (Etapa 1), você",
        "identificar mais de 6-7 candidatas a fase, é sinal de que algumas delas são na verdade",
        "eventos comportamentais disfarçados de marco — reavalie usando o teste acima antes de",
        "incluí-las no JSON.",
        "",
        "### Convenção de nome para eventos comportamentais",
        "",
        "Todo evento comportamental (que não vai para o JSON do funil) deve usar o prefixo `int_`",
        "no event_name, em snake_case — ex: `int_voltar_topo`, `int_abriu_faq`, `int_hover_precos`,",
        "`int_expandiu_secao`. Isso permite identificar visualmente, no catálogo de eventos do",
        "Argos, quais eventos são comportamentais sem precisar abrir cada um.",
        "",
        "## ETAPA 1 — Descobrir o funil e os eventos comportamentais, sozinho",
        "",
        "Percorra a codebase (rotas, views/templates, componentes de página, formulários) e reconstrua",
        "o caminho real do usuário desde a primeira página (landing/home) até a confirmação de",
        "pagamento/checkout concluído. Preste atenção especial a:",
        "- Página de entrada (landing, home, página de vendas)",
        "- CTAs que levam a cadastro/signup",
        "- Formulários de cadastro e login",
        "- Telas de onboarding/ativação (se existirem, ex: primeira ação relevante no produto)",
        "- Telas de seleção de produto/plano/preço (ver regra acima — não viram fase por SKU)",
        "- Início do checkout (clique em \"assinar\"/\"comprar\"/\"contratar\")",
        "- Preenchimento de dados de pagamento",
        "- Confirmação/sucesso do pagamento (página de obrigado, webhook de pagamento aprovado, redirect pós-checkout)",
        "",
        "Liste as fases que você identificou, em ordem, com nome sugerido e o arquivo/rota onde cada",
        "uma acontece — aplicando o teste de marco de negócio da seção acima antes de incluir",
        "qualquer uma. NÃO insira nada ainda — isso é só o levantamento.",
        "",
        "Além disso, durante o mesmo percurso pela codebase, identifique também interações que",
        "valham a pena capturar como eventos comportamentais (fora do funil), especialmente em",
        "telas de decisão (preços, FAQ, comparação de planos) onde entender o comportamento ajuda",
        "a explicar abandono depois. Não force a existência desses eventos se a aplicação não tiver",
        "nada relevante do tipo — é melhor listar poucos e genuinamente úteis do que encher de",
        "eventos triviais.",
        "",
        "Se o usuário já tiver indicado etapas manualmente no pedido, use as dele como base e apenas",
        "complemente com o que a codebase revelar (ex: ele pode não saber que existe uma etapa",
        "intermediária de \"verificação de e-mail\").",
        "",
        "Se em algum ponto do funil (ou de um evento comportamental relevante) o script do Argos",
        "(`argos(...)`) ainda não estiver instalado na página/template correspondente, PARE e avise",
        "isso antes de prosseguir — sem o snippet instalado naquela página, qualquer evento",
        "adicionado ali não vai disparar.",
        "",
        "## ETAPA 2 — Gerar o JSON do funil (só marcos de negócio)",
        "",
        "Para cada fase confirmada, defina:",
        "- \"nome\": rótulo legível e curto (ex: \"Cadastro concluído\")",
        "- \"event_name\": snake_case, minúsculo, sem acento, único e descritivo (ex: \"cadastro_concluido\")",
        "",
        "Monte o JSON final no formato exato abaixo (é o formato que a tela de edição de funil do",
        "Argos Tracking aceita para importação em massa):",
        "",
        "[",
        "  { \"nome\": \"...\", \"event_name\": \"...\" },",
        "  { \"nome\": \"...\", \"event_name\": \"...\" }",
        "]",
        "",
        "Eventos com dado extra (ex: select_product/select_plan) entram no JSON normalmente como UMA",
        "fase só — o dado extra (sku, plano, etc.) não aparece no JSON do funil, só na chamada",
        "argos('track', ...) inserida no código.",
        "",
        "Eventos comportamentais (prefixo `int_`) NUNCA entram neste JSON — eles são listados",
        "separadamente na Etapa 3, como uma tabela à parte, e instrumentados normalmente no código,",
        "mas ficam de fora da configuração de funil.",
        "",
        "## ETAPA 3 — Planejar onde inserir cada evento (funil + comportamentais)",
        "",
        "Para cada evento — tanto os do JSON do funil quanto os comportamentais levantados na Etapa 1",
        "— produza um plano de inserção, deixando explícito o tipo de cada um:",
        "",
        "- Tipo: \"Fase de funil\" ou \"Evento comportamental\"",
        "- Arquivo exato (caminho relativo)",
        "- Ponto exato do código (função/handler/linha aproximada)",
        "- Gatilho (ex: \"no submit bem-sucedido do formulário de cadastro\", \"no callback de sucesso",
        "  do gateway de pagamento\", \"ao montar a página de obrigado\", \"no clique do botão flutuante",
        "  de voltar ao topo\")",
        "- Linha de código a ser adicionada, literal — inclua o 4º parâmetro (" + funnelId + ") só se a",
        "  regra do funnel_id (seção acima) se aplicar a este evento específico; senão omita-o, ex:",
        "  argos('track', 'cadastro_concluido');",
        "  argos('track', 'select_product', { sku: produto.sku });",
        "  argos('track', 'int_abriu_faq', { pergunta: item.titulo });",
        "  // ou, só quando a regra do funnel_id se aplicar:",
        "  argos('track', 'cadastro_concluido', {}, " + funnelId + ");",
        "- Se for o ponto de identificação do usuário (email/nome conhecidos), inclua também a",
        "  chamada argos('identify', {...}) nesse mesmo ponto, com os dados reais disponíveis ali.",
        "",
        "Apresente esse plano completo (JSON do funil + tabela de inserção por arquivo, com a coluna",
        "de Tipo bem visível) e AGUARDE minha aprovação explícita antes de tocar em qualquer arquivo.",
        "Não implemente nada nesta etapa.",
        "",
        "## ETAPA 4 — Implementar (só após aprovação)",
        "",
        "Depois que eu aprovar:",
        "- Insira cada chamada argos(...) exatamente no ponto planejado, respeitando o estilo e as",
        "  convenções já existentes no arquivo (indentação, idioma dos comentários, etc.)",
        "- Não crie try/catch, console.log/error_log ou qualquer log de debug pra isso — são só",
        "  chamadas diretas de tracking, no fluxo normal do código",
        "- Não duplique eventos: se o mesmo gatilho já tiver uma chamada argos('track', ...)",
        "  equivalente, pule e avise em vez de inserir de novo",
        "- Não altere lógica de negócio nenhuma — só adiciona a chamada de tracking no ponto certo",
        "- Confirme que todo evento comportamental inserido usa o prefixo `int_` — se algum não",
        "  seguir a convenção, corrija antes de finalizar",
        "",
        "## ETAPA 5 — Entrega final",
        "",
        "Ao terminar, me devolva:",
        "1. O JSON final do funil (idêntico ao gerado na Etapa 2, ajustado se alguma fase mudou de",
        "   nome durante a implementação, e contendo APENAS marcos de negócio), pronto pra colar no",
        "   modal \"Preencher via JSON\" da tela de edição do funil no Argos Tracking",
        "2. Lista separada dos eventos comportamentais instrumentados (prefixo `int_`), com nome e",
        "   onde cada um foi inserido — para referência, já que eles não entram no funil",
        "3. Lista dos arquivos alterados"
    ].join('\n');

    $('#btn-copiar-prompt-funil').on('click', function () {
        navigator.clipboard.writeText(PROMPT_INSTRUMENTAR_FUNIL).then(function () {
            toastr.success('Prompt copiado');
        }, function () {
            toastr.error('Não foi possível copiar automaticamente — tente novamente');
        });
    });

    // ---------- Fases: mover, remover, adicionar ----------
    function renumerarFases() {
        var $rows = $('#phase-list .phase-row');
        $rows.each(function (i) {
            $(this).find('.phase-index').text(i + 1);
        });

        // Reconstrói os conectores entre fases do zero a cada mudança (mover/adicionar/
        // remover) — depois de reordenar, o "tempo médio" calculado no server-side (que
        // veio pareado com a ordem original) não corresponde mais aos pares certos, então
        // não faz sentido tentar preservá-lo; melhor mostrar o conector genérico.
        $('#phase-list .phase-connector').remove();
        $rows.each(function (i) {
            if (i === $rows.length - 1) { return; }
            $(
                '<div class="flex items-center gap-2 pl-14 text-xs text-base-content/50 phase-connector">' +
                    '<span class="w-px h-3 bg-base-300"></span>' +
                    'conectando à próxima fase' +
                '</div>'
            ).insertAfter($rows.eq(i));
        });
    }

    function novaLinhaFase() {
        return $(
            '<div class="flex items-center gap-3 bg-base-200 rounded-lg p-3 phase-row" data-phase-id="">' +
                '<div class="flex flex-col">' +
                    '<button type="button" class="btn btn-ghost btn-xs px-1 btn-move-up" title="Mover para cima"><i data-lucide="chevron-up" class="w-3 h-3"></i></button>' +
                    '<button type="button" class="btn btn-ghost btn-xs px-1 btn-move-down" title="Mover para baixo"><i data-lucide="chevron-down" class="w-3 h-3"></i></button>' +
                '</div>' +
                '<div class="badge badge-neutral phase-index">?</div>' +
                '<div class="flex-1 grid grid-cols-1 md:grid-cols-2 gap-2">' +
                    '<input type="text" class="input input-bordered input-sm phase-nome" placeholder="Nome da fase">' +
                    '<input type="text" class="input input-bordered input-sm font-mono phase-event" placeholder="nome_do_evento">' +
                '</div>' +
                '<span class="badge badge-ghost badge-sm whitespace-nowrap">nova fase</span>' +
                '<button type="button" class="btn btn-ghost btn-sm btn-square btn-remove-phase text-error" title="Remover fase"><i data-lucide="x" class="w-4 h-4"></i></button>' +
            '</div>'
        );
    }

    $('#btn-add-fase').on('click', function () {
        $('#phase-list').append(novaLinhaFase());
        renumerarFases();
        if (window.lucide) { lucide.createIcons(); }
    });

    $('#phase-list').on('click', '.btn-remove-phase', function () {
        $(this).closest('.phase-row').remove();
        renumerarFases();
    });

    $('#phase-list').on('click', '.btn-move-up', function () {
        var $row = $(this).closest('.phase-row');
        // .prev('.phase-row') só olha o irmão imediato — entre duas fases sempre existe um
        // .phase-connector no meio, então isso travava depois do primeiro movimento.
        // .prevAll('.phase-row').first() acha a fase anterior de verdade, pulando conectores.
        var $prev = $row.prevAll('.phase-row').first();
        if ($prev.length) { $row.insertBefore($prev); renumerarFases(); }
    });

    $('#phase-list').on('click', '.btn-move-down', function () {
        var $row = $(this).closest('.phase-row');
        var $next = $row.nextAll('.phase-row').first();
        if ($next.length) { $row.insertAfter($next); renumerarFases(); }
    });

    // ---------- Preencher fases via JSON ----------
    $('#btn-inserir-fases-json').on('click', function () {
        var texto = $('#json_fases').val().trim();
        if (!texto) {
            toastr.error('Cole um JSON antes de inserir');
            return;
        }

        var fases;
        try {
            fases = JSON.parse(texto);
        } catch (e) {
            toastr.error('JSON inválido — confira a formatação');
            return;
        }

        if (!Array.isArray(fases) || fases.length === 0) {
            toastr.error('O JSON precisa ser uma lista com pelo menos uma fase');
            return;
        }

        var invalido = fases.some(function (fase) {
            return !fase || typeof fase.nome !== 'string' || typeof fase.event_name !== 'string'
                || !fase.nome.trim() || !fase.event_name.trim();
        });
        if (invalido) {
            toastr.error('Cada item precisa ter "nome" e "event_name" preenchidos');
            return;
        }

        $('#phase-list').empty();
        fases.forEach(function (fase) {
            var $linha = novaLinhaFase();
            $linha.find('.phase-nome').val(fase.nome.trim());
            $linha.find('.phase-event').val(fase.event_name.trim());
            $('#phase-list').append($linha);
        });
        renumerarFases();
        if (window.lucide) { lucide.createIcons(); }

        $('#json_fases').val('');
        document.getElementById('modalImportarFasesJson').close();
        toastr.success(fases.length + ' fase(s) inserida(s) — clique em "Salvar alterações" para confirmar');
    });

    // ---------- Salvar (dados do projeto + fases do funil) ----------
    function coletarFases() {
        var fases = [];
        $('#phase-list .phase-row').each(function (i) {
            var id = $(this).data('phase-id');
            fases.push({
                id: id ? parseInt(id, 10) : null,
                nome: $(this).find('.phase-nome').val().trim(),
                event_name: $(this).find('.phase-event').val().trim(),
                ordem: i
            });
        });
        return fases;
    }

    $('#btn-salvar-projeto').on('click', function () {
        blockPage();

        $.post('/api/projetos/' + projectId + '/update', {
            nome: $('#pr_nome').val().trim(),
            dominio: $('#pr_dominio').val().trim(),
            clarity_project_id: $('#pr_clarity').val().trim(),
            cookie_root_domain: $('#pr_cookie_dominio').val().trim()
        }, null, 'json').then(function (respProjeto) {
            return $.ajax({
                url: '/api/funis/' + funnelId + '/update',
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({ nome: $('#fn_nome').val().trim(), fases: coletarFases() })
            }).then(function (respFunil) {
                return [respProjeto, respFunil];
            });
        }).done(function (respostas) {
            unblockPage();
            var respProjeto = respostas[0], respFunil = respostas[1];
            if (respProjeto.status === 'success' && respFunil.status === 'success') {
                toastr.success('Alterações salvas com sucesso');
                setTimeout(function () { window.location.reload(); }, 800);
            } else {
                toastr.error((respFunil.status !== 'success' ? respFunil['status-message'] : respProjeto['status-message']) || 'Erro ao salvar alterações');
            }
        }).fail(function () {
            unblockPage();
            toastr.error('Erro ao salvar alterações');
        });
    });

    // ---------- Clonar funil (nome + fases; eventos continuam sendo atribuídos ao funil mais
    // antigo do projeto até o site informar o novo funnel_id explicitamente nos track()) ----------
    $('#btn-clonar-funil').on('click', function () {
        var $btn = $(this).prop('disabled', true);
        $.post('/api/funis/' + funnelId + '/clonar', {}, function (resp) {
            if (resp.status === 'success') {
                toastr.success('Funil clonado com sucesso');
                window.location.href = '/projetos/' + projectId + '/funis/' + resp.funil_id + '/editar';
            } else {
                $btn.prop('disabled', false);
                toastr.error(resp['status-message'] || 'Erro ao clonar funil');
            }
        }, 'json').fail(function () {
            $btn.prop('disabled', false);
            toastr.error('Erro ao clonar funil');
        });
    });

    // ---------- Regenerar código de instalação ----------
    $('#btn-regenerar-uid').on('click', function () {
        Swal.fire({
            title: 'Regenerar código de instalação?',
            text: 'O snippet atual deixará de funcionar imediatamente — será preciso reinstalar o novo script no site.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Regenerar',
            cancelButtonText: 'Cancelar'
        }).then(function (result) {
            if (!result.isConfirmed) { return; }
            $.post('/api/projetos/' + projectId + '/regenerate-key', {}, function (resp) {
                if (resp.status === 'success') {
                    toastr.success('Código de instalação regenerado — atualize o snippet no site');
                    setTimeout(function () { window.location.reload(); }, 800);
                } else {
                    toastr.error(resp['status-message'] || 'Erro ao regenerar código de instalação');
                }
            }, 'json').fail(function () {
                toastr.error('Erro ao regenerar código de instalação');
            });
        });
    });
});
