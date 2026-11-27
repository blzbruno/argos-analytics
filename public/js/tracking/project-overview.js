$(function () {
    var $app = $('#app');
    var projectId = $app.data('project-id');
    var state = { periodo: '30' };

    function renderKpis(kpis) {
        $('#kpi-total-eventos').text((kpis.total_eventos || 0).toLocaleString('pt-BR'));
        $('#kpi-usuarios-ativos').text((kpis.usuarios_ativos || 0).toLocaleString('pt-BR'));
        $('#kpi-usuarios-novos').text((kpis.usuarios_novos || 0).toLocaleString('pt-BR'));
    }

    function renderFunilPreview(funil) {
        var $card = $('#funis-grid .card[data-funil-id="' + funil.id + '"] .funil-preview');
        if (!$card.length) { return; }

        if (!funil.tem_fases) {
            $card.html('<span class="badge badge-warning badge-sm">configure as fases</span>');
            return;
        }

        var conv = funil.conversao_pct + '%';
        var texto = (funil.primeira_fase || '?') + ' → ' + (funil.ultima_fase || '?') + ' · <b>' + conv + '</b> de conversão';
        $card.html(texto + '<div class="text-xs text-base-content/50 mt-1">' + (funil.entradas || 0).toLocaleString('pt-BR') + ' entradas no período</div>');
    }

    function fetchStats() {
        $.post('/api/projetos/' + projectId + '/stats', { periodo: state.periodo }, function (resp) {
            if (resp.status !== 'success') {
                toastr.error(resp['status-message'] || 'Erro ao carregar dados do projeto');
                return;
            }
            renderKpis(resp.kpis);
            (resp.funis || []).forEach(renderFunilPreview);
        }, 'json');
    }

    $('.periodo-btn').on('click', function () {
        $('.periodo-btn').removeClass('btn-active');
        $(this).addClass('btn-active');
        state.periodo = String($(this).data('periodo'));
        fetchStats();
    });

    // Autocomplete (Select2) de usuário identificado, por nome ou e-mail — digita 2+
    // caracteres, o resultado já mostra "Nome (email) · anonymous_id" pra desambiguar.
    $('#busca-usuario').select2({
        placeholder: 'Nome ou e-mail do usuário…',
        minimumInputLength: 2,
        width: '100%',
        language: {
            inputTooShort: function () { return 'Digite pelo menos 2 caracteres'; },
            searching: function () { return 'Buscando…'; },
            noResults: function () { return 'Nenhum usuário encontrado'; }
        },
        ajax: {
            url: '/api/projetos/' + projectId + '/buscar-usuario',
            dataType: 'json',
            delay: 300,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) {
                return {
                    results: (data.results || []).map(function (u) {
                        return { id: u.id, nome: u.nome, email: u.email, anonymous_id: u.anonymous_id };
                    })
                };
            },
            cache: true
        },
        templateResult: function (u) {
            if (!u.id) { return u.text; }
            var label = (u.nome || 'Sem nome') + ' (' + u.email + ')';
            if (u.anonymous_id) { label += ' · ' + u.anonymous_id; }
            return $('<span>' + label + '</span>');
        },
        templateSelection: function (u) {
            return u.id ? (u.nome || u.email) : (u.text || 'Nome ou e-mail do usuário…');
        }
    }).on('select2:select', function (e) {
        abrirPerfilUsuario(projectId, e.params.data.id);
    });

    // ---------- Clonar funil (nome + fases; eventos continuam sendo atribuídos ao funil mais
    // antigo do projeto até o site informar o novo funnel_id explicitamente nos track()) ----------
    $('#funis-grid').on('click', '.btn-clonar-funil', function () {
        var $btn = $(this).prop('disabled', true);
        var funilId = $btn.data('funil-id');
        $.post('/api/funis/' + funilId + '/clonar', {}, function (resp) {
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

    $('#btn-criar-funil').on('click', function () {
        var nome = $('#nf_nome').val().trim();
        var $btn = $(this).prop('disabled', true);
        $.post('/api/projetos/' + projectId + '/funis/add', { nome: nome }, function (resp) {
            $btn.prop('disabled', false);
            if (resp.status === 'success') {
                window.location.href = '/projetos/' + projectId + '/funis/' + resp.funil_id + '/editar';
            } else {
                toastr.error(resp['status-message'] || 'Erro ao criar funil');
            }
        }, 'json').fail(function () {
            $btn.prop('disabled', false);
            toastr.error('Erro ao criar funil');
        });
    });

    fetchStats();
});
