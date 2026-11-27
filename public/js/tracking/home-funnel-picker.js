/**
 * Seletor de funil da Home (App\Controllers\FunnelDashboard::indexAction() sem pid/id na
 * URL — rota raiz do sistema). Só roda quando #home-funil-select existe na página (nunca em
 * /projetos/{pid}/funis/{id}, que não tem seletor). Troca de funil via AJAX, sem reload:
 * atualiza o cabeçalho (breadcrumb/título/contagem de fases/links de ação) e delega o
 * recarregamento dos KPIs/widgets pra window.carregarFunilDashboard() (funnel-dashboard.js).
 *
 * O funil escolhido persiste em localStorage — na próxima visita à Home, carrega
 * automaticamente esse funil em vez do último cadastrado (fallback do servidor).
 */
$(function () {
    var $select = $('#home-funil-select');
    if (!$select.length) { return; }

    var CHAVE_LOCALSTORAGE = 'home_funil_selecionado_id';
    var $app = $('#app');
    var funilInicialId = String($app.data('funnel-id') || '');

    /**
     * Aplica os metadados de um funil (vindos de GET /api/funis/{id}/meta) no cabeçalho da
     * página e dispara o recarregamento dos widgets — usado tanto no boot (troca automática
     * pro funil salvo no localStorage) quanto na seleção manual no select2.
     * @param {Object} data - {funil: {id, nome, fases, project_id}, projeto: {id, nome}}
     */
    function aplicarFunil(data) {
        var funil = data.funil;
        var projeto = data.projeto;

        // Reflete a troca no próprio select2 — necessário no boot via localStorage, onde a
        // <option selected> inicial (vinda do servidor) ainda é a do funil antigo.
        if (!$select.find('option[value="' + funil.id + '"]').length) {
            $select.append(new Option(funil.nome + ' — ' + projeto.nome, funil.id, false, false));
        }
        $select.val(funil.id).trigger('change');

        $('#fd-breadcrumb-projeto').attr('href', '/projetos/' + projeto.id).text(projeto.nome);
        $('#fd-breadcrumb-funil').text(funil.nome);
        $('#fd-titulo').text('Funil — ' + funil.nome);

        var qtdFases = (funil.fases || []).length;
        $('#fd-fases-count').text(qtdFases + (qtdFases !== 1 ? ' fases configuradas' : ' fase configurada'));

        $('#fd-link-saude').attr('href', '/projetos/' + projeto.id + '/saude?funil=' + funil.id);
        $('#fd-link-editar').attr('href', '/projetos/' + projeto.id + '/funis/' + funil.id + '/editar');
        $('#fd-link-sem-funil').attr('href', '/projetos/' + projeto.id + '/funis/' + funil.id + '/sem-funil');

        $app.data('funnel-id', funil.id).data('project-id', projeto.id);

        if (window.carregarFunilDashboard) {
            window.carregarFunilDashboard(funil.id, projeto.id);
        }
    }

    /**
     * Busca os metadados completos de um funil e aplica — usada tanto pro id salvo no
     * localStorage quanto pra seleção feita no select2 (a busca do select2 só devolve
     * id/nome/projeto, não as fases, que o cabeçalho também precisa). Mostra o loading e
     * desabilita o select2 assim que a troca começa (não só quando os dados chegam) — sem
     * isso, o tempo entre o clique e a resposta de /api/funis/{id}/meta fica sem nenhum
     * feedback visual, dando a impressão de que a página travou.
     * @param {number|string} funilId
     * @param {Function} [aoFalhar] - chamado se o funil não existir mais (ex: apagado depois de salvo no localStorage)
     */
    function carregarPorId(funilId, aoFalhar) {
        if (window.mostrarCarregandoFunilDashboard) { window.mostrarCarregandoFunilDashboard(); }
        $select.prop('disabled', true);
        $('#home-funil-loading').removeClass('hidden');

        $.get('/api/funis/' + funilId + '/meta', function (resp) {
            if (resp.status !== 'success') {
                if (aoFalhar) { aoFalhar(); }
                return;
            }
            aplicarFunil(resp);
        }, 'json').fail(function () {
            if (aoFalhar) { aoFalhar(); }
        }).always(function () {
            $select.prop('disabled', false);
            $('#home-funil-loading').addClass('hidden');
        });
    }

    $select.select2({
        placeholder: 'Escolha um funil…',
        width: '100%',
        minimumInputLength: 0,
        language: {
            searching: function () { return 'Buscando…'; },
            noResults: function () { return 'Nenhum funil encontrado'; }
        },
        ajax: {
            url: '/api/funis/buscar',
            dataType: 'json',
            delay: 300,
            data: function (params) { return { q: params.term || '' }; },
            processResults: function (data) { return { results: data.results || [] }; },
            cache: true
        }
    }).on('select2:select', function (e) {
        var funilId = e.params.data.id;
        try { localStorage.setItem(CHAVE_LOCALSTORAGE, String(funilId)); } catch (err) {}
        carregarPorId(funilId);
    });

    // Boot: se há um funil salvo e é diferente do que o servidor já renderizou (o "último
    // cadastrado", usado como fallback), troca pra ele automaticamente. Um id inválido
    // (funil apagado depois de salvo) cai no fallback já renderizado e limpa a chave, sem
    // travar a página.
    var funilSalvoId = null;
    try { funilSalvoId = localStorage.getItem(CHAVE_LOCALSTORAGE); } catch (err) {}

    if (funilSalvoId && funilSalvoId !== funilInicialId) {
        carregarPorId(funilSalvoId, function () {
            try { localStorage.removeItem(CHAVE_LOCALSTORAGE); } catch (err) {}
        });
    }
});
