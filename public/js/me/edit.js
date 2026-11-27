/**
 * Custom JavaScript for User Edit Page (Admin edit / Me edit) - DaisyUI
 * Handles password visibility toggle, form submit and account deactivation.
 */

document.addEventListener('DOMContentLoaded', function() {
    setupFormSubmit();
    setupPasswordToggles();
});

/**
 * Toggle password field visibility
 */
function setupPasswordToggles() {
    window.togglePassword = function(fieldId) {
        const field = document.getElementById(fieldId);
        const eyeIcon = document.getElementById(fieldId + '-eye');

        if (field && eyeIcon) {
            if (field.type === 'password') {
                field.type = 'text';
                eyeIcon.classList.remove('fa-eye');
                eyeIcon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                eyeIcon.classList.remove('fa-eye-slash');
                eyeIcon.classList.add('fa-eye');
            }
        }
    };
}

/**
 * Submit the edit form via AJAX
 */
function setupFormSubmit() {
    const form = document.getElementById('edit');
    if (!form || typeof $ === 'undefined') {
        return;
    }

    $(form).on('submit', function(e) {
        e.preventDefault();

        const formData = new FormData(form);
        const submitBtn = $('#save-btn');
        const originalText = submitBtn.html();
        submitBtn.prop('disabled', true).html('<span class="loading loading-spinner loading-sm"></span> Salvando...');

        $.ajax({
            url: form.action,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                submitBtn.prop('disabled', false).html(originalText);

                if (response.status === 'success') {
                    showAlert(response['status-message'] || 'Informações atualizadas com sucesso!', 'success');
                } else {
                    showAlert(response['status-message'] || 'Erro ao atualizar informações.', 'error');
                }
            },
            error: function() {
                submitBtn.prop('disabled', false).html(originalText);
                showAlert('Erro de conexão. Tente novamente.', 'error');
            }
        });

        return false;
    });
}

/**
 * Deactivate a user account (admin only)
 */
window.deletaUser = function(accountId) {
    showConfirmation('Confirmar Exclusão', 'Tem certeza que deseja excluir este usuário? Esta ação não pode ser desfeita.', function() {
        $.ajax({
            url: '../../../../../api/users/disable',
            type: 'POST',
            data: { account_id: accountId },
            success: function(response) {
                if (response.status === 'success') {
                    showAlert(response['status-message'] || 'Usuário excluído com sucesso!', 'success');
                    setTimeout(function() {
                        window.location.href = '../../../../../admin/users';
                    }, 1500);
                } else {
                    showAlert(response['status-message'] || 'Erro ao excluir usuário.', 'error');
                }
            },
            error: function() {
                showAlert('Erro de conexão. Tente novamente.', 'error');
            }
        });
    });
};

/**
 * Show a confirmation dialog (SweetAlert2 when available, browser confirm otherwise)
 */
function showConfirmation(title, message, onConfirm) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: title,
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Confirmar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        }).then(function(result) {
            if (result.isConfirmed) {
                onConfirm();
            }
        });
    } else if (confirm(title + '\n\n' + message)) {
        onConfirm();
    }
}

/**
 * Show a message (SweetAlert2 when available, browser alert otherwise)
 */
function showAlert(message, type) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: type === 'success' ? 'Sucesso!' : 'Erro!',
            text: message,
            icon: type,
            confirmButtonText: 'OK'
        });
    } else {
        alert(message);
    }
}
