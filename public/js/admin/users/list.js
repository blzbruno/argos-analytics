$(document).ready(function () {
    var table = $('#tabela-users').DataTable({
        serverSide: true,
        processing: true,
        searching: false,
        ordering: false,
        lengthChange: false,
        pageLength: 15,
        language: {
            url: 'https://cdn.datatables.net/plug-ins/1.13.8/i18n/pt-BR.json'
        },
        ajax: {
            url: '/api/users/list',
            type: 'POST',
            data: function (d) {
                d.busca = $('#busca').val();
                d.data_inicio = $('#data_inicio').val();
                d.data_fim = $('#data_fim').val();
            }
        },
        columns: [
            { data: 'account_id' },
            { data: 'account_name' },
            { data: 'account_username' },
            { data: 'account_phone', render: (data) => data || 'Não informado' },
            { data: 'created' },
            {
                data: 'account_id',
                render: function (data) {
                    return `
                        <a href="/admin/user/${data}" class="btn btn-xs btn-primary"><i class="fa-solid fa-pen"></i></a>
                        <button type="button" class="btn btn-xs btn-error btn-desativar-user" data-id="${data}"><i class="fa-solid fa-ban"></i></button>
                    `;
                }
            }
        ]
    });

    function buscar() {
        table.ajax.reload();
    }

    $('.filtro-users').on('change', buscar);
    $('#busca').on('keypress', function (e) {
        if (e.which === 13) {
            buscar();
        }
    });
    $('#btn-buscar-users').on('click', buscar);

    $('#tabela-users tbody').on('click', '.btn-desativar-user', function () {
        var id = $(this).data('id');
        Swal.fire({
            title: 'Desativar usuário?',
            text: 'O usuário não poderá mais acessar o sistema.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Desativar',
            cancelButtonText: 'Cancelar'
        }).then(function (result) {
            if (result.isConfirmed) {
                $.post('/api/users/disable', { account_id: id }, function (resp) {
                    if (resp.status === 'success') {
                        toastr.success(resp['status-message'] || 'Usuário desativado');
                        table.ajax.reload();
                    } else {
                        toastr.error(resp['status-message'] || 'Erro ao desativar usuário');
                    }
                });
            }
        });
    });
});
