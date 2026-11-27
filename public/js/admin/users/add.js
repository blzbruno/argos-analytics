$(document).ready(function () {
    $('#form-add-user').on('submit', function (e) {
        e.preventDefault();

        var passwd = $('#password').val();
        var cpasswd = $('#cpassword').val();
        if (passwd !== cpasswd) {
            toastr.error('As senhas não coincidem');
            return;
        }

        var btn = $('#btn-salvar-user');
        btn.prop('disabled', true);

        $.post('/api/users/add', {
            name: $('#nome').val(),
            username: $('#email').val(),
            passwd: passwd,
            cpasswd: cpasswd,
            level: $('#funcao').val()
        }, function (resp) {
            if (resp.status === 'success') {
                toastr.success(resp['status-message'] || 'Usuário adicionado com sucesso');
                setTimeout(function () {
                    window.location.href = '/admin/users';
                }, 1000);
            } else {
                toastr.error(resp['status-message'] || 'Erro ao adicionar usuário');
                btn.prop('disabled', false);
            }
        }).fail(function () {
            toastr.error('Erro de conexão. Tente novamente.');
            btn.prop('disabled', false);
        });
    });
});
